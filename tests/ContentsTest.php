<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\Node\ContentsEntry;
use OireMark\Node\LangBlock;
use OireMark\Node\TableOfContents;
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
 * What the conformance suite does not cover for tables of contents: the tree, unusual ranges, headings that are not
 * listed but shape the hierarchy, what is left of a heading in its entry, several errors at once, and speed.
 */
final class ContentsTest extends TestCase
{
    public function testBuildsTreeWithLines(): void
    {
        $blocks = (new OireMarkParser())->parse("[toc  2-4 \t A]\nh1. B\nh2. C {#d}\nh4. E")->blocks;

        self::assertCount(4, $blocks);
        $contents = $blocks[0];
        self::assertInstanceOf(TableOfContents::class, $contents);
        self::assertSame(
            [1, 2, 4, 'toc-1'],
            [$contents->line, $contents->firstLevel, $contents->lastLevel, $contents->id],
        );
        self::assertCount(1, $contents->title ?? []);
        self::assertSame([[3, 2, 'd', [[4, 4, 'e', []]]]], self::describeEntries($contents->entries));
    }

    public function testTreeWithoutRangeAndTitle(): void
    {
        $blocks = (new OireMarkParser())->parse('[toc]')->blocks;

        self::assertCount(1, $blocks);
        self::assertInstanceOf(TableOfContents::class, $blocks[0]);
        self::assertNull($blocks[0]->firstLevel);
        self::assertNull($blocks[0]->lastLevel);
        self::assertNull($blocks[0]->title);
        self::assertNull($blocks[0]->id);
        self::assertSame([], $blocks[0]->entries);
    }

    public function testListsHeadingsFromEveryDepthInLanguageBlock(): void
    {
        $blocks = (new OireMarkParser())
            ->parse("[lang fr]\n[toc]\nh2. a\n[more b]\n[lang de]\nh3. c\n[/lang]\n[/more]\n[/lang]\nh2. d")
            ->blocks;

        self::assertCount(2, $blocks);
        self::assertInstanceOf(LangBlock::class, $blocks[0]);
        $contents = $blocks[0]->blocks[0] ?? null;
        self::assertInstanceOf(TableOfContents::class, $contents);
        self::assertSame(
            [[3, 2, 'a', [[6, 3, 'c', []]]], [10, 2, 'd', []]],
            self::describeEntries($contents->entries),
        );
    }

    #[DataProvider('provideTitles')]
    public function testSeparatesRangeAndTitle(string $tag, ?string $range, string $html): void
    {
        $document = (new OireMarkParser())->parse($tag);
        $contents = $document->blocks[0] ?? null;

        self::assertInstanceOf(TableOfContents::class, $contents);
        self::assertSame($range, $contents->firstLevel === null ? null : "{$contents->firstLevel}-{$contents->lastLevel}");
        self::assertSame(
            $html === ''
                ? '<nav class="toc" role="doc-toc"></nav>'
                : "<nav class=\"toc\" role=\"doc-toc\" aria-labelledby=\"toc-1\">\n<p class=\"toc-title\" id=\"toc-1\">{$html}</p>\n</nav>",
            (new OireMarkParser())->toHtml($tag)->html,
        );
    }

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function provideTitles(): iterable
    {
        yield 'one level' => ['[toc 3-3]', '3-3', ''];
        yield 'leading zeros' => ['[toc 02-004]', '2-4', ''];
        yield 'spaces and tabs' => ["  [toc \t 2-4  \t a  b]", '2-4', 'a  b'];
        yield 'title that looks like a range' => ['[toc 2-4 3-1]', '2-4', '3-1'];
        yield 'one number' => ['[toc 2]', null, '2'];
        yield 'date' => ['[toc 2026-12-31]', null, '2026-12-31'];
        yield 'hyphen' => ['[toc - a]', null, '- a'];
        yield 'dash' => ['[toc 2–4]', null, '2–4'];
        yield 'other character after the range' => ['[toc 2-4: a]', null, '2-4: a'];
        yield 'escaped hyphen' => ['[toc 2025\\-2026]', null, '2025-2026'];
        yield 'escaped space' => ['[toc 2-4\\ a]', null, "2-4\u{A0}a"];
        yield 'digits of another script' => ['[toc ٢-٤]', null, '٢-٤'];
        yield 'link' => ['[toc [a]:/b]', null, '<a href="/b">a</a>'];
        yield 'opening language tag' => ['[toc [lang fr]]', null, '[lang fr]'];
    }

    /**
     * @param string $entries The names of the headings that are listed, with those nested under each in brackets
     */
    #[DataProvider('provideHierarchies')]
    public function testNestsHeadings(string $tag, string $headings, string $entries): void
    {
        $lines = preg_replace('/([1-6])([a-z]) ?/', "h\$1. \$2\n", $headings);
        $contents = (new OireMarkParser())->parse("{$tag}\n{$lines}")->blocks[0] ?? null;

        self::assertInstanceOf(TableOfContents::class, $contents);
        self::assertSame($entries, self::outline($contents->entries));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideHierarchies(): iterable
    {
        yield 'levels that are not adjacent' => ['[toc]', '3a 6b 5c 3d', 'a(c)d'];
        yield 'one level' => ['[toc]', '4a 4b', 'ab'];
        yield 'levels under the title' => ['[toc]', '1a 3b 5c 6d', 'b(c)'];
        yield 'second h1 deep in the document' => ['[toc]', '1a 2b 3c 1d', 'a(b)d'];
        yield 'title with a range' => ['[toc 1-2]', '1a 2b', 'a(b)'];
        yield 'back to a level between two others' => ['[toc 2-4]', '2a 4b 3c 4d 2e', 'a(bc(d))e'];
        yield 'deeper headings first' => ['[toc 1-6]', '4a 3b 4c 2d 3e', 'ab(c)d(e)'];
        yield 'heading that is not listed ends the section' => ['[toc 3-4]', '2a 3b 2c 4d 3e 4f', 'bde(f)'];
        yield 'deeper heading that is not listed' => ['[toc 2-3]', '2a 4b 3c 4d 3e', 'a(ce)'];
        yield 'no level of the range' => ['[toc 5-6]', '1a 2b', ''];
    }

    public function testTitleInContainerCounts(): void
    {
        $contents = (new OireMarkParser())->parse("[toc]\n[more x]\nh1. a\n[/more]\nh2. b\nh3. c\nh4. d")->blocks[0] ?? null;

        self::assertInstanceOf(TableOfContents::class, $contents);
        self::assertSame('b(c)', self::outline($contents->entries));
    }

    #[DataProvider('provideHeadings')]
    public function testEntryHasTextOfHeading(string $heading, string $html): void
    {
        self::assertStringStartsWith(
            "<nav class=\"toc\" role=\"doc-toc\">\n<ol>\n<li><a href=\"#a\">{$html}</a></li>\n</ol>\n</nav>\n",
            (new OireMarkParser())->toHtml("[toc]\nh2. {$heading} {#a}\n\n[fn]\n1. x\n[/fn]\n[links]\ny: /y\n[/links]")->html,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHeadings(): iterable
    {
        yield 'link in formatted text' => ['*b _[c `d`]:/e_* & f', '<strong>b <em>c <code>d</code></em></strong> &amp; f'];
        yield 'name that is not defined' => ['b [*c*]:[z]', 'b <strong>c</strong>'];
        yield 'address in brackets' => ['[https://example.com]', 'https://example.com'];
        yield 'mention' => ['[@b]:/c', '@b'];
        yield 'linked image' => ['[![b]{3}:[y]]:/c', '<img src="/y" alt="b" width="3">'];
        yield 'image whose name is not defined' => ['![*b*]:[z]', '![<strong>b</strong>]:[z]'];
        yield 'footnote reference in formatted text' => ['*b[fn1]* c', '<strong>b</strong> c'];
        yield 'footnote reference without a footnote' => ['b[fn2], c', 'b, c'];
        yield 'language span' => ['b [lang he][c]:/d[fn1][/lang]', 'b <span lang="he" dir="rtl">c</span>'];
        yield 'nothing but a footnote reference' => ['[fn1]', ''];
        yield 'text that looks like a reference' => ['b \\[fn1] `[fn1]`', 'b [fn1] <code>[fn1]</code>'];
    }

    public function testEntriesAddNoWarningsAndNoReferences(): void
    {
        $result = (new OireMarkParser())->toHtml(
            "[toc a[fn1]]\n[toc]\nh2. b[fn1] [c]:[d] [e]:[f][fn2]\n[fn]\n1. x\n[/fn]\n[links]\nd: /\n[/links]",
        );

        self::assertSame(
            ['footnote-undefined 3', 'link-undefined 3'],
            self::sorted(array_map(
                static fn(OireMarkWarning $warning): string => $warning->id->value . ' ' . $warning->line,
                $result->warnings,
            )),
        );
        preg_match_all('/ id="([^"]+)"/', $result->html, $matches, PREG_SET_ORDER);
        self::assertSame(['toc-1', 'fnref1', 'b-c-e', 'fnref1-2', 'fn1'], array_column($matches, 1));
    }

    public function testIdsAreGivenInOrderOfDocument(): void
    {
        $html = (new OireMarkParser())->toHtml(
            "h2. toc 1\n[toc a]\n[lang fr]\n[toc b]\n[/lang]\nh2. x {#toc-2}\n[toc]\n[toc c]\nh2. toc 3",
        )->html;
        preg_match_all('/<(?:h2|p class="toc-title") id="([^"]+)"/', $html, $matches, PREG_SET_ORDER);

        self::assertSame(['toc-1', 'toc-1-2', 'toc-2-2', 'toc-2', 'toc-3', 'toc-3-2'], array_column($matches, 1));
        self::assertStringContainsString('aria-labelledby="toc-2-2"', $html);
        self::assertSame(4, mb_substr_count($html, '<li><a href="#toc-3-2">toc 3</a></li>'));
    }

    public function testAddressOfEntryIsEscaped(): void
    {
        self::assertStringContainsString(
            '<a href="#&quot;&lt;&amp;">a</a>',
            (new OireMarkParser())->toHtml("[toc]\nh2. a {#\"<&}")->html,
        );
    }

    public function testClosesBlockAbove(): void
    {
        self::assertSame(
            "<p>a</p>\n<nav class=\"toc\" role=\"doc-toc\"></nav>\n<p>b</p>",
            (new OireMarkParser())->toHtml("a\n[toc]\nb")->html,
        );
    }

    #[DataProvider('provideErrors')]
    public function testReportsError(string $input, string $error): void
    {
        try {
            (new OireMarkParser())->parse($input);
            self::fail('There is no error.');
        } catch (OireMarkException $exception) {
            self::assertSame($error, $exception->id->value . ' ' . $exception->documentLine);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'range without its end' => ["a\n[toc 2-]", 'invalid-toc-range 2'];
        yield 'range without its start' => ['[toc -4 a]', 'invalid-toc-range 1'];
        yield 'two years' => ['[toc 2025-2026]', 'invalid-toc-range 1'];
        yield 'number too large for an integer' => ['[toc 2-99999999999999999999]', 'invalid-toc-range 1'];
        yield 'wrong range in a note' => ["[note]\n[toc 4-2]", 'invalid-nesting 2'];
        yield 'wrong range with a tag in the title' => ['[toc 4-2 a [note]]', 'block-tag-mid-line 1'];
        yield 'wrong range with a reserved tag in the title' => ['[toc 4-2 a [video]]', 'invalid-toc-range 1'];
        yield 'wrong range with a wrong address in the title' => ['[toc 4-2 [a]:data:b]', 'invalid-toc-range 1'];
        yield 'wrong address in the title' => ['[toc [a]:data:b]', 'unsafe-url 1'];
        yield 'after a term' => ["; a\n[toc]", 'term-without-definition 1'];
        yield 'wrong range after a term' => ["; a\n[toc 4-2]", 'invalid-toc-range 2'];
        yield 'after the footnotes' => ["[fn]\n1. a\n[/fn]\n[toc]", 'footnote-block-misplaced 4'];
        yield 'wrong range after the addresses' => ["[links]\n[/links]\n[toc 4-2]", 'invalid-toc-range 3'];
        yield 'in the footnotes' => ["[fn]\n[toc]", 'invalid-nesting 2'];
    }

    /**
     * Only parses. The HTML repeats the headings in every table of contents, so many of both make it long.
     */
    #[DataProvider('provideManyHeadings')]
    public function testTimeGrowsWithLength(string $start, string $part, string $end = ''): void
    {
        self::assertLessThan(Growth::LIMIT, Growth::measure(
            static fn(int $count): string => $start . str_repeat($part, $count) . $end,
            static function(string $text): void {
                (new OireMarkParser())->parse($text);
            },
            8_000,
        ));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: string}>
     */
    public static function provideManyHeadings(): iterable
    {
        yield 'headings' => ["[toc]\n", "h2. a\n"];
        yield 'headings of all levels' => ["[toc 1-6]\n", "h1. a\nh2. a\nh3. a\nh4. a\nh5. a\nh6. a\n"];
        yield 'headings under some that are not listed' => ["[toc 6-6]\n", "h1. a\nh6. a\nh5. a\nh6. a\n"];
        yield 'headings in blocks' => ["[toc]\n", "[more a]\nh2. a\n[/more]\n"];
        yield 'as many tables as headings' => ['', "[toc]\n[toc 1-3 a]\nh2. a\n"];
        yield 'one long heading' => ["[toc]\nh2. ", '[a]:/b [fn1] *c* '];
        yield 'one long title' => ['[toc ', '[a]:/b *c* ', 'd]'];
        yield 'one long range' => ['[toc ', '0', '1-2]'];
    }

    /**
     * @param list<ContentsEntry> $entries
     *
     * @return list<array{int, int, string, array<array-key, mixed>}>
     */
    private static function describeEntries(array $entries): array
    {
        return array_map(
            static fn(ContentsEntry $entry): array => [
                $entry->line,
                $entry->level,
                $entry->headingId,
                self::describeEntries($entry->entries),
            ],
            $entries,
        );
    }

    /**
     * @param list<ContentsEntry> $entries
     */
    private static function outline(array $entries): string
    {
        return implode('', array_map(
            static fn(ContentsEntry $entry): string => $entry->headingId
                . ($entry->entries === [] ? '' : '(' . self::outline($entry->entries) . ')'),
            $entries,
        ));
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
