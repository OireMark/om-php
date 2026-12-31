<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\Node\ItemList;
use OireMark\Node\ListItem;
use OireMark\Node\TaskState;
use OireMark\OireMarkParser;
use OireMark\OireMarkWarning;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * OmPHP, a parser for the OireMark markup language
 * Copyright © 2026 André Polykanine, Oire Software, https://oire.org/
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

/**
 * What the conformance suite does not cover for lists: the tree, unusual markers, changes of type between nested
 * items, several errors at once, and optional warnings.
 */
final class ListTest extends TestCase
{
    public function testBuildsTreeWithLines(): void
    {
        $blocks = (new OireMarkParser())->parse("A\n3.  [ ] B\nC\n##(a) D\n#* [x] E\n7. F")->blocks;

        self::assertCount(2, $blocks);
        $list = $blocks[1];
        self::assertInstanceOf(ItemList::class, $list);
        self::assertSame([2, true, 3, null], self::describe($list));
        self::assertCount(2, $list->items);

        [$first, $last] = $list->items;
        self::assertSame([2, null, TaskState::Open], [$first->line, $first->value, $first->task]);
        self::assertCount(3, $first->content);
        self::assertSame([6, 7, null], [$last->line, $last->value, $last->task]);
        self::assertSame([], $last->lists);

        self::assertCount(2, $first->lists);
        self::assertSame([4, true, 1, 'a'], self::describe($first->lists[0]));
        self::assertSame([5, false, 1, null], self::describe($first->lists[1]));
        self::assertSame([TaskState::Done], array_map(
            static fn(ListItem $item): ?TaskState => $item->task,
            $first->lists[1]->items,
        ));
    }

    #[DataProvider('provideDocuments')]
    public function testConvertsDocument(string $input, string $html): void
    {
        self::assertSame($html, str_replace("\n", '', (new OireMarkParser())->toHtml($input)->html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDocuments(): iterable
    {
        yield 'type of nested items changes' => [
            "* a\n** b\n*# c\n** d\n* e",
            '<ul><li>a<ul><li>b</li></ul><ol><li>c</li></ol><ul><li>d</li></ul></li><li>e</li></ul>',
        ];
        yield 'number under a hash and hash under a number' => [
            "# a\n1.1. b\n## c\n2. d",
            '<ol><li>a<ol><li>b</li><li>c</li></ol></li><li>d</li></ol>',
        ];
        yield 'nested list starts again in the next item' => [
            "# a\n## b\n## c\n# d\n## e\n1.2. f",
            '<ol><li>a<ol><li>b</li><li>c</li></ol></li><li>d<ol><li>e</li><li>f</li></ol></li></ol>',
        ];
        yield 'bullets under a hyphen' => ["- a\n** b", '<ul><li>a<ul><li>b</li></ul></li></ul>'];

        yield 'hint after the first item' => ["# a\n#(A)  b", '<ol><li>a<br>#(A)  b</li></ol>'];
        yield 'hint after the first nested item' => [
            "# a\n##(i) b\n##(i) c",
            '<ol><li>a<ol type="i"><li>b<br>##(i) c</li></ol></li></ol>',
        ];
        yield 'outer hint after a nested item' => [
            "#(I) a\n## b\n#(I) c",
            '<ol type="I"><li>a<ol><li>b<br>#(I) c</li></ol></li></ol>',
        ];
        yield 'hint after a list of another type' => [
            "* a\n#(A) b",
            '<ul><li>a</li></ul><ol type="A"><li>b</li></ol>',
        ];
        yield 'hint on the first item of each nested list' => [
            "# a\n##(a) b\n# c\n##(A) d",
            '<ol><li>a<ol type="a"><li>b</li></ol></li><li>c<ol type="A"><li>d</li></ol></li></ol>',
        ];
        yield 'hint on a numbered list in a bulleted one' => [
            "* a\n*#(i) b",
            '<ul><li>a<ol type="i"><li>b</li></ol></li></ul>',
        ];
        yield 'hint on a bullet' => ['*(A) a', '<p>*(A) a</p>'];
        yield 'hint after a number' => ['1.(A) a', '<p>1.(A) a</p>'];
        yield 'unknown hint' => ['#(B) a', '<p>#(B) a</p>'];

        yield 'largest number' => ['999999999. a', '<ol start="999999999"><li>a</li></ol>'];
        yield 'leading zeros do not count' => ['0000000000007. a', '<ol start="7"><li>a</li></ol>'];
        yield 'number that is too long' => ['1000000000. a', '<p>1000000000. a</p>'];
        yield 'number that no integer holds' => ["1. a\n99999999999999999999. b", '<ol><li>a<br>99999999999999999999. b</li></ol>'];
        yield 'empty number' => ['1..1. a', '<p>1..1. a</p>'];
        yield 'dot before a number' => ['.1. a', '<p>.1. a</p>'];
        yield 'number and bullet in one marker' => ['1.* a', '<p>1.* a</p>'];

        yield 'marker as the text of an item' => ['* * a', '<ul><li>* a</li></ul>'];
        yield 'comment before a continuation line' => ["* a\n[comment]\n[/comment]\nb", '<ul><li>a<br>b</li></ul>'];
        yield 'list in a quote' => ["[quote]\n* a\n[/quote]", '<blockquote><ul><li>a</li></ul></blockquote>'];
    }

    #[DataProvider('provideErrors')]
    public function testReportsError(string $input, string $error): void
    {
        try {
            (new OireMarkParser())->parse($input);
        } catch (OireMarkException $exception) {
            self::assertSame($error, $exception->id->value . ' ' . $exception->documentLine);

            return;
        }

        self::fail('There is no error.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'item after a blank line has no parent' => ["* a\n\n** b", 'invalid-nesting 3'];
        yield 'path through an item that is closed' => ["* a\n** b\n* c\n*** d", 'invalid-nesting 4'];
        yield 'path through another type' => ["* a\n** b\n*#* c", 'invalid-nesting 3'];
        yield 'hint without a parent' => ['##(a) b', 'invalid-nesting 1'];
        yield 'no parent and a tag in the text' => ['** [note]', 'invalid-nesting 1'];
        yield 'too deep and without a parent' => [str_repeat('*', 17) . ' a', 'nesting-too-deep 1'];
        yield 'too many numbers' => [str_repeat('1.', 17) . ' a', 'nesting-too-deep 1'];
        yield 'tag in an item' => ['* [note]', 'block-tag-mid-line 1'];
        yield 'tag after a task box' => ["* a\n* [x] [note]", 'block-tag-mid-line 2'];
        yield 'list in sixteen containers' => [str_repeat("[more A]\n", 16) . '* a', 'nesting-too-deep 17'];
    }

    /**
     * @param list<string> $warnings
     */
    #[DataProvider('provideWarnings')]
    public function testWarns(string $input, array $warnings): void
    {
        self::assertSame($warnings, array_map(
            static fn(OireMarkWarning $warning): string => $warning->id->value . ' ' . $warning->line,
            (new OireMarkParser())->toHtml($input)->warnings,
        ));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideWarnings(): iterable
    {
        yield 'numbers that match' => ["3. a\n3.1. b\n3.1.5. c\n3.2. d\n# e\n4.1. f", []];
        yield 'leading zeros in a prefix' => ["1. a\n01.1. b", []];
        yield 'wrong prefix' => ["1. a\n2.1. b\n1.2. c", ['list-number-prefix 2']];
        yield 'wrong prefix in the middle' => ["1. a\n1.1. b\n1.2.1. c", ['list-number-prefix 3']];
        yield 'wrong prefix and a jump' => ["1. a\n1.1. b\n2.3. c", ['list-number-jump 3', 'list-number-prefix 3']];
        yield 'jump back to zero' => ["1. a\n0. b\n1. c", ['list-number-jump 2']];
    }

    /**
     * @return array{int, bool, int, string|null}
     */
    private static function describe(ItemList $list): array
    {
        return [$list->line, $list->isOrdered, $list->start, $list->style];
    }
}
