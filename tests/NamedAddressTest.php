<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\Node\Link;
use OireMark\Node\LinkDefinition;
use OireMark\Node\More;
use OireMark\Node\Paragraph;
use OireMark\Node\Quote;
use OireMark\Node\Text;
use OireMark\OireMarkParser;
use OireMark\OireMarkWarning;
use OireMark\Tests\Support\Growth;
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
 * What the conformance suite does not cover for named addresses: the tree, names in every kind of block, unusual lines
 * in the [links] block, several errors at once, the order of warnings, and speed.
 */
final class NamedAddressTest extends TestCase
{
    public function testTreeKnowsNamesAndAddresses(): void
    {
        $document = (new OireMarkParser())->parse("[a]:[1] [b]:[x]\n\n[links]\n1: www.c.d\ne: /f\n[/links]");

        self::assertSame([[4, '1', 'https://www.c.d'], [5, 'e', '/f']], array_map(
            static fn(LinkDefinition $link): array => [$link->line, $link->name, $link->url],
            $document->links,
        ));
        self::assertCount(1, $document->blocks);
        self::assertInstanceOf(Paragraph::class, $document->blocks[0]);
        self::assertCount(3, $document->blocks[0]->content);
        [$defined, , $undefined] = $document->blocks[0]->content;
        self::assertInstanceOf(Link::class, $defined);
        self::assertSame('https://www.c.d', $defined->url);
        self::assertSame('1', $defined->name);
        self::assertInstanceOf(Link::class, $undefined);
        self::assertNull($undefined->url);
        self::assertSame('x', $undefined->name);
    }

    public function testQuoteKeepsNameOfItsSource(): void
    {
        $blocks = (new OireMarkParser())->parse("[quote A]:[b]\n[/quote]\n[links]\nb: /c\n[/links]")->blocks;

        self::assertCount(1, $blocks);
        self::assertInstanceOf(Quote::class, $blocks[0]);
        self::assertSame('/c', $blocks[0]->url);
        self::assertSame('b', $blocks[0]->name);
    }

    public function testLinkInTitleOfMoreBecomesTextIfNameIsDefined(): void
    {
        $blocks = (new OireMarkParser())->parse("[more See [a]:[b] or [c]:[d].]\n[/more]\n[links]\nb: /b\n[/links]")->blocks;

        self::assertCount(1, $blocks);
        self::assertInstanceOf(More::class, $blocks[0]);
        self::assertCount(3, $blocks[0]->title);
        [$text, $link] = $blocks[0]->title;
        self::assertInstanceOf(Text::class, $text);
        self::assertSame('See a or ', $text->text);
        self::assertInstanceOf(Link::class, $link);
    }

    /**
     * Uses the same name for an address in a kind of block, and without one.
     */
    #[DataProvider('providePlaces')]
    public function testResolvesNameEverywhere(string $input, string $html): void
    {
        $parser = new OireMarkParser();
        $defined = $parser->toHtml("{$input}\n[links]\nn: /u\n[/links]");

        self::assertSame(sprintf($html, '<a href="/u">a</a>'), $defined->html);
        self::assertNotContains('link-unused', array_column(self::describe($defined->warnings), 0));

        self::assertSame(sprintf($html, '[a]:[n]'), $parser->toHtml($input)->html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providePlaces(): iterable
    {
        yield 'second line of a paragraph' => ["A\n[a]:[n]", "<p>A<br>\n%s</p>"];
        yield 'formatted text' => ['*A _[a]:[n]_*', '<p><strong>A <em>%s</em></strong></p>'];
        yield 'heading' => ['h2. [a]:[n] {#x}', '<h2 id="x">%s</h2>'];
        yield 'heading with a generated ID' => ['h2. [a]:[n]', '<h2 id="a">%s</h2>'];
        yield 'list item' => ['* [a]:[n]', "<ul>\n<li>%s</li>\n</ul>"];
        yield 'nested list item' => ["# A\n#* [a]:[n]", "<ol>\n<li>A\n<ul>\n<li>%s</li>\n</ul>\n</li>\n</ol>"];
        yield 'short quote' => ['> [a]:[n]', "<blockquote>\n<p>%s</p>\n</blockquote>"];
        yield 'term' => ["; [a]:[n]\n: A", "<dl>\n<dt>%s</dt>\n<dd>A</dd>\n</dl>"];
        yield 'definition' => ["; A\n: [a]:[n]", "<dl>\n<dt>A</dt>\n<dd>%s</dd>\n</dl>"];
        yield 'long definition' => ["[def A]\n[a]:[n]\n[/def]", "<dl>\n<dt>A</dt>\n<dd>\n<p>%s</p>\n</dd>\n</dl>"];
        yield 'table cell' => ['|{2} [a]:[n] |', "<table>\n<tbody>\n<tr><td colspan=\"2\">%s</td></tr>\n</tbody>\n</table>"];
        yield 'header cell' => [
            '||> [a]:[n] ||',
            "<table>\n<thead>\n<tr><th scope=\"col\" style=\"text-align: right\">%s</th></tr>\n</thead>\n</table>",
        ];
        yield 'caption of a table' => [
            "[table [a]:[n]]\n| b |\n[/table]",
            "<table>\n<caption>%s</caption>\n<tbody>\n<tr><td>b</td></tr>\n</tbody>\n</table>",
        ];
        yield 'block in a block' => [
            "[more A]\n[quote]\n[a]:[n]\n[/quote]\n[/more]",
            "<details>\n<summary>A</summary>\n<blockquote>\n<p>%s</p>\n</blockquote>\n</details>",
        ];
        yield 'title of a note' => [
            "[note [a]:[n]]\n[/note]",
            "<div role=\"note\" class=\"note\" aria-labelledby=\"note-1\">\n<p class=\"note-title\" id=\"note-1\">%s</p>\n</div>",
        ];
        yield 'author of a quote' => [
            "[quote [a]:[n]]\nA\n[/quote]",
            "<figure class=\"quote\">\n<blockquote>\n<p>A</p>\n</blockquote>\n<figcaption>%s</figcaption>\n</figure>",
        ];
    }

    #[DataProvider('provideDefinitions')]
    public function testReadsAddress(string $line, string $url): void
    {
        $links = (new OireMarkParser())->parse("[links]\n{$line}\n[/links]")->links;

        self::assertCount(1, $links);
        self::assertSame($url, $links[0]->url);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDefinitions(): iterable
    {
        yield 'spaces and tabs' => ["\t a: \t /b \t", '/b'];
        yield 'markers and an escape' => ['a: /_b_\\*`c`', '/_b_\\*`c`'];
        yield 'brackets' => ['a: http://[::1]/[note]', 'http://[::1]/[note]'];
        yield 'colon' => ['a::', ':'];
        yield 'hyphens as a name' => ['--: /b', '/b'];
        yield 'name that starts like a footnote' => ['fn1-a: /b', '/b'];
        yield 'name of a tag for notes' => ['fn: /b', '/b'];
        yield 'letters of any script' => ["a: /\u{44F}", "/\u{44F}"];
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
        $block = "[links]\na: /a\n[/links]\n";

        yield 'space before the colon' => ["[links]\na : /b", 'invalid-nesting 2'];
        yield 'uppercase name' => ["[links]\nA: /b", 'invalid-nesting 2'];
        yield 'name of an endnote' => ["[links]\nen12: /b", 'invalid-nesting 2'];
        yield 'another name as the address' => ["[links]\na: /b\nc: [a]", 'invalid-nesting 3'];
        yield 'no-break space in an address' => ["[links]\na: /b\u{A0}c", 'invalid-nesting 2'];
        yield 'list item' => ["[links]\n* a", 'invalid-nesting 2'];
        yield 'code' => ["[links]\n[code]\n[/code]", 'invalid-nesting 2'];
        yield 'fence' => ["[links]\n```\n```", 'invalid-nesting 2'];
        yield 'block in the block' => ["[links]\n[links]", 'invalid-nesting 2'];
        yield 'reserved tag' => ["[links]\n[video]", 'invalid-nesting 2'];
        yield 'reserved closing tag' => ["[links]\n[/video]", 'invalid-nesting 2'];
        yield 'text before the closing tag' => ["[links]\nA [/links]", 'invalid-nesting 2'];
        yield 'closing tag of another block' => ["[links]\n[/note]", 'mismatched-tag 2'];
        yield 'block that is never closed' => ["A\n[links]\na: /b", 'unclosed-block 2'];
        yield 'closing tag directly after an address' => ["[links]\na: /b[/links]", 'unclosed-block 1'];
        yield 'block at the seventeenth level' => [str_repeat("[more A]\n", 16) . '[links]', 'invalid-nesting 17'];
        yield 'unsafe address of a second definition' => ["[links]\na: /b\na: data:c", 'unsafe-url 3'];
        yield 'control character' => ["[links]\na: /b\x01", 'unsafe-url 2'];
        yield 'block after a term' => ["; A\n[links]\n[/links]", 'term-without-definition 1'];

        yield 'heading after the block' => [$block . 'h2. A', 'links-block-misplaced 4'];
        yield 'code after the block' => [$block . "\n[code]\nA", 'links-block-misplaced 5'];
        yield 'container after a comment after the block' => [
            $block . "[comment]\nA\n[/comment]\n[note]",
            'links-block-misplaced 7',
        ];
        yield 'second closing tag' => [$block . '[/links]', 'mismatched-tag 4'];
        yield 'text with another error after the block' => [$block . '[a]:data:b', 'unsafe-url 4'];
        yield 'comment after the block that is never closed' => [$block . '[comment]', 'unclosed-block 4'];
    }

    public function testCommentCanFollowBlock(): void
    {
        self::assertSame(
            '<p>A</p>',
            (new OireMarkParser())->toHtml("A\n[links]\n[/links]\n\n[comment]\nB\n[/comment]")->html,
        );
    }

    /**
     * @param list<array{string, int}> $warnings
     */
    #[DataProvider('provideWarnings')]
    public function testWarns(string $input, array $warnings): void
    {
        self::assertSame($warnings, self::describe((new OireMarkParser())->toHtml($input)->warnings));
    }

    /**
     * @return iterable<string, array{string, list<array{string, int}>}>
     */
    public static function provideWarnings(): iterable
    {
        yield 'order of the document' => [
            "[a]:[x]\n\n[note]\n[/note]\n[quote]:[y]\nA\n[/quote]\nh2.B\n![c]:[z]",
            [
                ['link-undefined', 1],
                ['empty-block', 3],
                ['link-undefined', 5],
                ['heading-missing-space', 8],
                ['link-undefined', 9],
            ],
        ];
        yield 'one name twice in a line' => ['[a]:[x] [b]:[x]', [['link-undefined', 1], ['link-undefined', 1]]];
        yield 'names that are only used where they do not count' => [
            "`[a]:[b]` \\[a]:[c] ![[a]:[d]]:/e\n[links]\nb: /\nc: /\nd: /\n[/links]",
            [['link-unused', 3], ['link-unused', 4], ['link-unused', 5]],
        ];
        yield 'name used in the title of an expandable block' => [
            "[more [a]:[b]]\nA\n[/more]\n[links]\nb: /\n[/links]",
            [],
        ];
        yield 'empty block' => ["A\n[links]\n\n[/links]", [['empty-block', 2]]];
    }

    #[DataProvider('provideManyNames')]
    public function testTimeGrowsWithLength(string $reference, string $definition): void
    {
        self::assertLessThan(Growth::LIMIT, Growth::measure(
            static fn(int $count): string => self::repeat($reference, $count) . "\n[links]\n"
                . self::repeat($definition, $count) . '[/links]',
            static function(string $text): void {
                (new OireMarkParser())->parse($text);
            },
            8_000,
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideManyNames(): iterable
    {
        yield 'names in one line' => ['[a]:[n%d] ', "n%d: /a\n"];
        yield 'names in many lines' => ["[a]:[n%d]\n", "n%d: /a\n"];
        yield 'names that are not defined' => ["![a]:[n%d]\n", ''];
        yield 'names that are not used' => ['', "%d: /a\n"];
    }

    /**
     * Repeats a text with another number in each copy.
     */
    private static function repeat(string $text, int $count): string
    {
        return implode('', array_map(
            static fn(int $number): string => str_replace('%d', (string) $number, $text),
            range(1, $count),
        ));
    }

    /**
     * @param list<OireMarkWarning> $warnings
     *
     * @return list<array{string, int}>
     */
    private static function describe(array $warnings): array
    {
        return array_map(
            static fn(OireMarkWarning $warning): array => [$warning->id->value, $warning->line],
            $warnings,
        );
    }
}
