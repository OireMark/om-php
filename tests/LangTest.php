<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Internal\TextDirection;
use OireMark\Node\Direction;
use OireMark\Node\Heading;
use OireMark\Node\LangBlock;
use OireMark\Node\LangSpan;
use OireMark\Node\Link;
use OireMark\Node\Paragraph;
use OireMark\OireMarkFeature;
use OireMark\OireMarkParser;
use OireMark\Tests\Support\CaseReader;
use OireMark\Tests\Support\Growth;
use OireMark\Tests\Support\Reports;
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
 * What the conformance suite does not cover for language spans and blocks: the tree, tags that meet links, code and
 * table cells, the complete lists of languages and scripts, several errors at once, and speed.
 */
final class LangTest extends TestCase
{
    public function testBuildsTreeWithLines(): void
    {
        $blocks = (new OireMarkParser())->parse("A\n\n[lang he]\nh2. B\n\nC [lang en]*D*[/lang]\n[/lang]")->blocks;

        self::assertCount(2, $blocks);
        $block = $blocks[1];
        self::assertInstanceOf(LangBlock::class, $block);
        self::assertSame(3, $block->line);
        self::assertSame('he', $block->language);
        self::assertSame(Direction::RightToLeft, $block->direction);
        self::assertCount(2, $block->blocks);

        [$heading, $paragraph] = $block->blocks;
        self::assertInstanceOf(Heading::class, $heading);
        self::assertSame('b', $heading->generatedId);
        self::assertInstanceOf(Paragraph::class, $paragraph);
        self::assertCount(2, $paragraph->content);

        $span = $paragraph->content[1];
        self::assertInstanceOf(LangSpan::class, $span);
        self::assertSame(6, $span->line);
        self::assertSame('en', $span->language);
        self::assertSame(Direction::LeftToRight, $span->direction);
        self::assertCount(1, $span->content);
    }

    public function testNamesAreResolvedInSpansAndBlocks(): void
    {
        $blocks = (new OireMarkParser())
            ->parse("[lang fr]\n[lang de][a]:[b][/lang]\n[/lang]\n[links]\nb: /c\n[/links]")
            ->blocks;

        self::assertCount(1, $blocks);
        self::assertInstanceOf(LangBlock::class, $blocks[0]);
        self::assertCount(1, $blocks[0]->blocks);
        $paragraph = $blocks[0]->blocks[0];
        self::assertInstanceOf(Paragraph::class, $paragraph);
        self::assertCount(1, $paragraph->content);
        $span = $paragraph->content[0];
        self::assertInstanceOf(LangSpan::class, $span);
        self::assertCount(1, $span->content);
        self::assertInstanceOf(Link::class, $span->content[0]);
        self::assertSame('/c', $span->content[0]->url);
    }

    #[DataProvider('provideLines')]
    public function testConvertsLine(string $line, string $html): void
    {
        self::assertSame("<p>{$html}</p>", (new OireMarkParser())->toHtml($line)->html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideLines(): iterable
    {
        yield 'span without text' => ['a [lang fr][/lang]', 'a <span lang="fr"></span>'];
        yield 'code is escaped' => ['[lang a"&]b[/lang]', '<span lang="a&quot;&amp;">b</span>'];
        yield 'several words are no code' => ['[lang fr de]a[/lang]', '[lang fr de]a[/lang]'];
        yield 'several words alone on the line' => ['[lang fr de]', '[lang fr de]'];
        yield 'no-break space in a code' => ["[lang fr\u{A0}de]a[/lang]", "[lang fr\u{A0}de]a[/lang]"];
        yield 'no-break space in a code alone on the line' => ["[lang fr\u{A0}de]", "[lang fr\u{A0}de]"];
        yield 'escaped opening tag' => ['\\[lang fr]a[/lang]', '[lang fr]a[/lang]'];
        yield 'escaped closing tag' => ['[lang fr]a\\[/lang] b[/lang]', '<span lang="fr">a[/lang] b</span>'];
        yield 'closing tag in code' => ['[lang fr]a `[/lang]`', '[lang fr]a <code>[/lang]</code>'];
        yield 'closing tag before text' => ['[/lang] a', '[/lang] a'];
        yield 'closing tag too many' => ['[lang fr]a[/lang]b[/lang]', '<span lang="fr">a</span>b[/lang]'];
        yield 'opening tag too many' => ['[lang fr]a [lang de]b[/lang]', '[lang fr]a <span lang="de">b</span>'];
        yield 'markers around a span' => ['*[lang fr]a[/lang]*', '<strong><span lang="fr">a</span></strong>'];
        yield 'markers across an unclosed tag' => ['*a [lang fr]b*', '<strong>a [lang fr]b</strong>'];

        yield 'span in brackets that are text' => ['[a [lang fr]b] c[/lang]', '[a <span lang="fr">b] c</span>'];
        yield 'span in the text of a link' => ['[a [lang fr]b[/lang]]:/c', '<a href="/c">a <span lang="fr">b</span></a>'];
        yield 'mention in a span' => ['[[lang fr]@a[/lang]]:/b', '<a href="/b" class="mention"><span lang="fr">@a</span></a>'];
        yield 'tags on two sides of a link text' => [
            '[a [lang fr]b]:/c d[/lang]',
            '<a href="/c">a [lang fr]b</a> d[/lang]',
        ];
        yield 'closing tag in the text of a link' => [
            '[lang fr]a [b[/lang]]:/c d[/lang]',
            '<span lang="fr">a <a href="/c">b[/lang]</a> d</span>',
        ];
        yield 'closing tag right after a link with a closing tag in its text' => [
            '[lang fr][b[/lang]]:/c[/lang]',
            '<span lang="fr"><a href="/c">b[/lang]</a></span>',
        ];
        yield 'span in an alt text' => ['![a [lang fr]*b*[/lang]]:/c', '<img src="/c" alt="a b">'];

        yield 'closing tag in brackets with an address' => [
            'a [lang fr]b [https://c.d[/lang]] e',
            'a <span lang="fr">b [https://c.d</span>] e',
        ];
        yield 'closing tag in brackets with an email address' => ['a [lang fr]b [c@d.e[/lang]] f', 'a <span lang="fr">b [c@d.e</span>] f'];
        yield 'closing tag in brackets with an address in two spans' => [
            'a [lang fr]b [lang de]c [www.d.e[/lang]] f[/lang]',
            'a <span lang="fr">b <span lang="de">c [www.d.e</span>] f</span>',
        ];
        yield 'closing tag in brackets with an address in an alt text' => [
            'a ![b [lang fr]c [www.d.e[/lang]]]:/f g',
            'a <img src="/f" alt="b c [www.d.e]"> g',
        ];
        yield 'closing tag in an address without a span' => [
            '[www.a.b[/lang]]',
            '<a href="https://www.a.b[/lang]">www.a.b[/lang]</a>',
        ];
        yield 'self-link in a span' => ['[lang fr][www.a.b][/lang]', '<span lang="fr"><a href="https://www.a.b">www.a.b</a></span>'];
    }

    #[DataProvider('provideDocuments')]
    public function testConvertsDocument(string $input, string $html): void
    {
        self::assertSame($html, (new OireMarkParser())->toHtml($input)->html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDocuments(): iterable
    {
        yield 'opening tags at the end of cells' => [
            '| [lang fr] | b [lang de] |',
            "<table>\n<tbody>\n<tr><td>[lang fr]</td><td>b [lang de]</td></tr>\n</tbody>\n</table>",
        ];
        yield 'direction of a span in an unclosed tag' => [
            '[lang he]a [lang ar]b[/lang]',
            '<p>[lang he]a <span lang="ar" dir="rtl">b</span></p>',
        ];
        yield 'direction after a span' => [
            '[lang he]a[/lang] [lang ar]b[/lang]',
            '<p><span lang="he" dir="rtl">a</span> <span lang="ar" dir="rtl">b</span></p>',
        ];
        yield 'direction after a block' => [
            "[lang he]\n[lang ar]\n[/lang]\n[lang fr]\n[/lang]\n[/lang]\n[lang ar]\n[/lang]",
            "<div lang=\"he\" dir=\"rtl\">\n<div lang=\"ar\"></div>\n<div lang=\"fr\" dir=\"ltr\"></div>\n</div>\n"
                . '<div lang="ar" dir="rtl"></div>',
        ];
        yield 'direction after a block with another one' => [
            "[lang he]\na\n[/lang]\n[lang ar]b[/lang]",
            "<div lang=\"he\" dir=\"rtl\">\n<p>a</p>\n</div>\n<p><span lang=\"ar\" dir=\"rtl\">b</span></p>",
        ];
        yield 'closing tag as text after a block' => [
            "[lang fr]\na\n[/lang]\nb [/lang] c",
            "<div lang=\"fr\">\n<p>a</p>\n</div>\n<p>b [/lang] c</p>",
        ];
        yield 'block directly after a paragraph' => [
            "a\n[lang fr]\nb\n[/lang]",
            "<p>a</p>\n<div lang=\"fr\">\n<p>b</p>\n</div>",
        ];
        yield 'block directly after a list' => [
            "* a\n[lang fr]\n* b\n[/lang]",
            "<ul>\n<li>a</li>\n</ul>\n<div lang=\"fr\">\n<ul>\n<li>b</li>\n</ul>\n</div>",
        ];
        yield 'direction in a title and a cell' => [
            "[lang he]\n[more [lang en]a[/lang]]\n| [lang ar]b[/lang] |\n[/more]\n[/lang]",
            "<div lang=\"he\" dir=\"rtl\">\n<details>\n<summary><span lang=\"en\" dir=\"ltr\">a</span></summary>\n"
                . "<table>\n<tbody>\n<tr><td><span lang=\"ar\">b</span></td></tr>\n</tbody>\n</table>\n</details>\n</div>",
        ];
    }

    public function testParserForgetsLanguageOfDocument(): void
    {
        $parser = new OireMarkParser();
        $parser->parse("[meta]\nlang: he\n[/meta]");

        self::assertSame('<p><span lang="ar" dir="rtl">a</span></p>', $parser->toHtml('[lang ar]a[/lang]')->html);
    }

    #[DataProvider('provideCodes')]
    public function testDirectionOfCode(string $code, Direction $direction): void
    {
        self::assertSame($direction, TextDirection::of($code));
    }

    /**
     * @return iterable<string, array{string, Direction}>
     */
    public static function provideCodes(): iterable
    {
        yield 'script in another case' => ['AZ-aRAB', Direction::RightToLeft];
        yield 'script after another subtag' => ['zh-yue-Hebr', Direction::RightToLeft];
        yield 'script and region' => ['he-Latn-IL', Direction::LeftToRight];
        yield 'four letters in an extension' => ['en-a-arab', Direction::LeftToRight];
        yield 'four letters in a private subtag' => ['he-x-latn', Direction::RightToLeft];
        yield 'private code' => ['x-arab', Direction::LeftToRight];
        yield 'variant of four characters' => ['he-1996', Direction::RightToLeft];
        yield 'language named like a script' => ['arab', Direction::LeftToRight];
        yield 'longer language' => ['heb', Direction::LeftToRight];
        yield 'empty' => ['', Direction::LeftToRight];
    }

    public function testListsAreThoseOfTheSpec(): void
    {
        $spec = CaseReader::readFile(__DIR__ . '/../spec/specs/v1.0.0.md');

        foreach (self::readCodes($spec, 'scripts') as $script) {
            self::assertSame(Direction::RightToLeft, TextDirection::of("en-{$script}"), $script);
        }

        $languages = self::readCodes($spec, 'languages');

        // Every other code of two or three letters is written from left to right.
        for ($code = 'aa'; $code !== 'aaaa'; $code = str_increment($code)) {
            $expected = in_array($code, $languages, true) ? Direction::RightToLeft : Direction::LeftToRight;
            self::assertSame($expected, TextDirection::of($code), $code);
        }
    }

    #[DataProvider('provideErrors')]
    public function testReportsError(string $input, string $error): void
    {
        self::assertSame($error, Reports::findError($input));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'closing tag alone' => ['[/lang]', 'mismatched-tag 1'];
        yield 'closing tag of another block' => ["[lang fr]\n[/note]", 'mismatched-tag 2'];
        yield 'block in a note' => ["[note]\n[lang fr]", 'invalid-nesting 2'];
        yield 'block without a code in a note' => ["[note]\n[lang]", 'invalid-nesting 2'];
        yield 'addresses in a block' => ["[lang fr]\n[links]", 'invalid-nesting 2'];
        yield 'metadata in a block' => ["[lang fr]\n[meta]", 'meta-not-first 2'];
        yield 'seventeenth level' => [str_repeat("[lang fr]\n", 17), 'nesting-too-deep 17'];
        yield 'block after a term' => ["; a\n[lang fr]\n[/lang]", 'term-without-definition 1'];
        yield 'block without a code after a term' => ["; a\n[lang]", 'lang-without-code 2'];

        yield 'opening tag at the end of an item' => ['* [lang fr]', 'block-tag-mid-line 1'];
        yield 'opening tag at the end of a heading' => ['h2. a [lang fr]', 'block-tag-mid-line 1'];
        yield 'opening tag at the end of a row' => ['| a | [lang fr]', 'block-tag-mid-line 1'];
        yield 'opening tag after a span' => ['[lang fr]a[/lang] [lang de]', 'block-tag-mid-line 1'];
        yield 'closing tag before text in a block' => ["[lang fr]\n[/lang] a", 'block-tag-mid-line 2'];
        yield 'closing tag after text in a note in a block' => [
            "[lang fr]\n[more a]\nb[/lang]\n[/more]\n[/lang]",
            'block-tag-mid-line 3',
        ];
        yield 'closing tag too many in a block' => ["[lang fr]\n[lang de]a[/lang][/lang]\n[/lang]", 'block-tag-mid-line 2'];
        yield 'no code within a line' => ['a [lang] b', 'lang-without-code 1'];
        yield 'no code at the end of a line' => ['a [lang]', 'lang-without-code 1'];
        yield 'no code and another tag' => ['[lang]a[/lang] [note]', 'block-tag-mid-line 1'];
        yield 'link in a span in a link' => ['[a [lang fr][b]:/c[/lang]]:/d', 'nested-link 1'];
        yield 'image without a name in a span in a link' => ['[[lang fr]![]:/a[/lang]]:/b', 'unnamed-linked-image 1'];
        yield 'seventeenth span' => [
            str_repeat('[lang fr]', 17) . str_repeat('[/lang]', 17),
            'nesting-too-deep 1',
        ];
    }

    public function testTagsThatAreTextAreNoErrors(): void
    {
        self::assertNull(Reports::findError(str_repeat('[lang fr]', 16) . str_repeat('[/lang]', 16)));
        self::assertNull(Reports::findError(str_repeat('[lang fr]', 100) . 'a[/lang]'));
        self::assertNull(Reports::findError('h2. a [lang fr] {#b}'));
        self::assertNull(Reports::findError("[note a [lang fr]]\n[/note]"));
        self::assertNull(Reports::findError("[def a [lang fr]]\n[/def]"));
        // Without the feature, the tags are text only if they would be text anyway.
        self::assertNull(Reports::findError('a [lang fr]b', new OireMarkParser(features: [])));
        self::assertSame(
            'feature-not-in-profile 1',
            Reports::findError('a [lang]b[/lang]', new OireMarkParser(features: [OireMarkFeature::Links])),
        );
    }

    public function testEmptyBlockIsWorthWarning(): void
    {
        $warnings = (new OireMarkParser())->parse("A\n\n[lang fr]\n[/lang]")->warnings;

        self::assertSame(['empty-block 3'], Reports::describeWarnings($warnings));
    }

    /**
     * @param string $end What stands once after all parts
     */
    #[DataProvider('provideHostileText')]
    public function testTimeGrowsWithLength(string $start, string $part, string $end = ''): void
    {
        $write = static fn(int $count): string => $start . str_repeat($part, $count) . $end;

        self::assertNull(Reports::findError($write(1_000)));
        self::assertLessThan(Growth::LIMIT, Growth::measure($write, Reports::findError(...), 16_000));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: string}>
     */
    public static function provideHostileText(): iterable
    {
        yield 'spans' => ['', '[lang a]b[/lang] '];
        yield 'opening tags with one closing tag' => ['', '[lang a]b ', '[/lang]'];
        yield 'closing tags with one opening tag' => ['[lang a]', 'b[/lang] '];
        yield 'opening tags in links' => ['[lang a]', '[[lang a]b]:/c ', '[/lang]'];
        yield 'closing tags in links' => ['[lang a]', '[b[/lang]]:/c ', '[/lang]'];
        yield 'links in a span' => ['[lang a]', '[b]:/c', '[/lang]'];
        yield 'long codes' => ['[lang ', 'a-', 'a]b[/lang]'];
        yield 'blocks' => ['', "[lang a]\nb\n[/lang]\n"];
    }

    /**
     * Reads the codes that the spec lists as written from right to left.
     *
     * @return list<string>
     */
    private static function readCodes(string $spec, string $kind): array
    {
        self::assertSame(1, preg_match("/These {$kind} are right-to-left: ([^.]+)\\./", $spec, $list));
        $codes = array_map(static fn(string $code): string => mb_trim($code, '`'), explode(', ', $list[1] ?? ''));
        self::assertGreaterThan(10, count($codes));

        return $codes;
    }
}
