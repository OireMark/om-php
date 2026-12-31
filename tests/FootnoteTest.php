<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\Node\FootnoteDefinition;
use OireMark\Node\FootnoteReference;
use OireMark\Node\Paragraph;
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
 * What the conformance suite does not cover for footnotes: the tree, references in every kind of block and their order,
 * unusual labels, what may stand in the [fn] block and after it, IDs that collide, warnings, and speed.
 */
final class FootnoteTest extends TestCase
{
    public function testTreeKnowsReferencesAndFootnotes(): void
    {
        $document = (new OireMarkParser())->parse("a[fn2][fn02][fn3]\n\n[fn]\n2. b\n1. c\n[/fn]");

        self::assertCount(1, $document->blocks);
        self::assertInstanceOf(Paragraph::class, $document->blocks[0]);
        $references = array_values(array_filter(
            $document->blocks[0]->content,
            static fn(object $node): bool => $node instanceof FootnoteReference,
        ));
        self::assertSame(
            [[1, 2, '[fn2]', 'fnref2'], [1, 2, '[fn02]', 'fnref2-2'], [1, 3, '[fn3]', null]],
            array_map(
                static fn(FootnoteReference $reference): array => [$reference->line, $reference->label, $reference->source, $reference->id],
                $references,
            ),
        );
        self::assertSame([[5, 1, 'fn1', null], [4, 2, 'fn2', 'fnref2']], array_map(
            static fn(FootnoteDefinition $footnote): array => [$footnote->line, $footnote->label, $footnote->id(), $footnote->backLinkId],
            $document->footnotes,
        ));
    }

    /**
     * The IDs of references are numbered in the order of the document, also where a title comes before the content.
     */
    #[DataProvider('providePlaces')]
    public function testNumbersReferencesInOrderOfDocument(string $input): void
    {
        $result = (new OireMarkParser())->toHtml("{$input}\n\n[fn]\n1. x\n[/fn]");
        $pattern = '~([a-z])<sup><a href="#fn1" id="([^"]+)" role="doc-noteref">1</a></sup>~';
        preg_match_all($pattern, $result->html, $matches, PREG_SET_ORDER);

        // The author of a quote comes after its content in the HTML.
        $ids = array_column($matches, 2, 1);
        ksort($ids);

        self::assertSame(['a' => 'fnref1', 'b' => 'fnref1-2'], $ids);
        self::assertSame([], $result->warnings);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePlaces(): iterable
    {
        yield 'lines of a paragraph' => ["a[fn1]\nb[fn1]"];
        yield 'formatted text' => ['*a[fn1] _b[fn1]_*'];
        yield 'language span' => ['[lang fr]a[fn1][/lang] b[fn1]'];
        yield 'language block' => ["[lang fr]\na[fn1]\n[/lang]\nb[fn1]"];
        yield 'before a colon' => ['a[fn1]:/c b[fn1]'];
        yield 'headings' => ["h2. a[fn1]\nh2. b[fn1] {#c}"];
        yield 'nested list' => ["* a[fn1]\n** b[fn1]\n* c"];
        yield 'short quote' => ["> a[fn1]\n>\n> b[fn1]"];
        yield 'term and definition' => ["; a[fn1]\n: b[fn1]"];
        yield 'long definition' => ["[def a[fn1]]\nb[fn1]\n[/def]"];
        yield 'table cells' => ["|| a[fn1] ||\n| b[fn1] |"];
        yield 'caption' => ["[table a[fn1]]\n| b[fn1] |\n[/table]"];
        yield 'title of a note' => ["[note a[fn1]]\nb[fn1]\n[/note]"];
        yield 'author of a quote' => ["[quote a[fn1]]\nb[fn1]\n[/quote]"];
        yield 'expandable content' => ["[more c]\na[fn1]\n[/more]\nb[fn1]"];
    }

    #[DataProvider('provideReferences')]
    public function testReadsReference(string $input, string $html): void
    {
        self::assertSame(
            '<p>' . sprintf($html, '<sup><a href="#fn1" id="fnref1" role="doc-noteref">1</a></sup>') . '</p>',
            mb_strstr((new OireMarkParser())->toHtml("{$input}\n\n[fn]\n1. x\n[/fn]")->html, "\n", true),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideReferences(): iterable
    {
        yield 'leading zeros' => ['a[fn001]', 'a%s'];
        yield 'after an exclamation mark' => ['a![fn1]', 'a!%s'];
        yield 'markers beside it' => ['*[fn1]*_a_', '<strong>%s</strong><em>a</em>'];
        yield 'in brackets' => ['[see [fn1]]', '[see %s]'];
        yield 'after a named address' => ['[a]:[b][fn1]', '[a]:[b]%s'];
        yield 'escaped' => ['\\[fn1]', '[fn1]'];
        yield 'in a code span' => ['`[fn1]`', '<code>[fn1]</code>'];
        yield 'space in the brackets' => ['[fn 1] [ fn1]', '[fn 1] [ fn1]'];
        yield 'uppercase letters' => ['[Fn1]', '[Fn1]'];
        yield 'only in an alt text' => ['![a[fn1]]:/b', '<img src="/b" alt="a[fn1]">'];
        yield 'not defined, with markers beside it' => ['*[fn2]*_a_', '<strong>[fn2]</strong><em>a</em>'];
        yield 'number that no footnote can have' => ['a[fn1234567890]', 'a[fn1234567890]'];
        yield 'number too large for an integer' => ['a[fn99999999999999999999]', 'a[fn99999999999999999999]'];
    }

    #[DataProvider('provideFootnotes')]
    public function testRendersFootnotes(string $input, string $items): void
    {
        self::assertSame(
            "<section class=\"footnotes\" role=\"doc-endnotes\">\n<ol>\n{$items}\n</ol>\n</section>",
            (new OireMarkParser())->toHtml("[fn]\n{$input}\n[/fn]")->html,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFootnotes(): iterable
    {
        $reference = static fn(int $label, string $id): string => "<sup><a href=\"#fn{$label}\" id=\"{$id}\" role=\"doc-noteref\">{$label}</a></sup>";
        $backLink = static fn(int $label): string => " <a href=\"#fnref{$label}\" role=\"doc-backlink\">↩</a>";

        yield 'zero as the label' => ['0. a', '<li id="fn0" value="0">a</li>'];
        yield 'first label that is not one' => ["3. a\n4. b", "<li id=\"fn3\" value=\"3\">a</li>\n<li id=\"fn4\">b</li>"];
        yield 'leading zeros and spaces' => ["  01. \t a", '<li id="fn1">a</li>'];
        yield 'comment between footnotes' => ["1. a\n[comment]\nx\n[/comment]\n2. b", "<li id=\"fn1\">a</li>\n<li id=\"fn2\">b</li>"];
        yield 'line that looks like another marker' => ['1. # a', '<li id="fn1"># a</li>'];
        yield 'references between footnotes, numbered as they are written' => [
            "2. a[fn3]\n1. b[fn3]\n3. c",
            '<li id="fn1">b' . $reference(3, 'fnref3-2') . "</li>\n<li id=\"fn2\">a" . $reference(3, 'fnref3')
                . "</li>\n<li id=\"fn3\">c" . $backLink(3) . '</li>',
        ];
        yield 'footnote that refers to itself' => ['1. a[fn1]', '<li id="fn1">a' . $reference(1, 'fnref1') . $backLink(1) . '</li>'];
        yield 'references in a footnote that is replaced' => [
            "1. a[fn2]\n2. b\n1. c[fn2]",
            '<li id="fn1">c' . $reference(2, 'fnref2') . "</li>\n<li id=\"fn2\">b" . $backLink(2) . '</li>',
        ];
    }

    #[DataProvider('provideCollisions')]
    public function testGeneratedIdsAvoidThoseOfFootnotes(string $input, string $id): void
    {
        self::assertStringContainsString(" id=\"{$id}\">", (new OireMarkParser())->toHtml($input)->html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideCollisions(): iterable
    {
        yield 'first reference' => ["h2. Fnref1\na[fn1]\n[fn]\n1. b\n[/fn]", 'fnref1-2'];
        yield 'suffix that a reference has' => ["h2. Fnref1\na[fn1][fn1]\n[fn]\n1. b\n[/fn]", 'fnref1-3'];
        yield 'reference in a footnote' => ["h2. Fnref2\n[fn]\n1. b[fn2]\n2. c\n[/fn]", 'fnref2-2'];
        yield 'footnote that is not used' => ["h2. Fn1\n[fn]\n1. b\n[/fn]", 'fn1-2'];
        yield 'reference without a footnote' => ["h2. Fnref1\na[fn1]", 'fnref1-2'];
        yield 'footnote that does not exist' => ["h2. Fn1\na[fn1]", 'fn1'];
    }

    public function testEmptyBlockHasNoOutput(): void
    {
        $result = (new OireMarkParser())->toHtml("a\n[fn]\n\n[/fn]");

        self::assertSame('<p>a</p>', $result->html);
        self::assertSame([['empty-block', 2]], self::describe($result->warnings));
    }

    #[DataProvider('provideBackLinkSymbols')]
    public function testBackLinkSymbol(?string $symbol, string $html): void
    {
        $parser = new OireMarkParser(backLinkSymbol: $symbol);

        self::assertStringContainsString(
            "<a href=\"#fnref1\" role=\"doc-backlink\">{$html}</a>",
            $parser->toHtml("[meta]\ntask-label: b\n[/meta]\na[fn1]\n[fn]\n1. c\n[/fn]")->html,
        );
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function provideBackLinkSymbols(): iterable
    {
        yield 'nothing is set' => [null, '↩'];
        yield 'blank' => [" \u{A0}", '↩'];
        yield 'text' => ['<Back> & up', '&lt;Back&gt; &amp; up'];
    }

    #[DataProvider('provideErrors')]
    public function testReportsError(string $input, string $error): void
    {
        self::assertSame($error, self::findError($input));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideErrors(): iterable
    {
        $footnotes = "[fn]\n1. a\n[/fn]\n";
        $links = "[links]\na: /a\n[/links]\n";

        yield 'footnote without text' => ["[fn]\n1.", 'invalid-nesting 2'];
        yield 'label with two numbers' => ["[fn]\n1.1. a", 'invalid-nesting 2'];
        yield 'label with too many digits' => ["[fn]\n1234567890. a", 'invalid-nesting 2'];
        yield 'reference as a label' => ["[fn]\n[fn1] a", 'invalid-nesting 2'];
        yield 'bullet' => ["[fn]\n* a", 'invalid-nesting 2'];
        yield 'code' => ["[fn]\n[code]\n[/code]", 'invalid-nesting 2'];
        yield 'block in the block' => ["[fn]\n[fn]", 'invalid-nesting 2'];
        yield 'reserved tag' => ["[fn]\n[video]", 'invalid-nesting 2'];
        yield 'text before the closing tag' => ["[fn]\na [/fn]", 'invalid-nesting 2'];
        yield 'footnote before the closing tag' => ["[fn]\n1. a [/fn]", 'block-tag-mid-line 2'];
        yield 'metadata in the block' => ["[fn]\n[meta]", 'meta-not-first 2'];
        yield 'closing tag of another block' => ["[fn]\n[/links]", 'mismatched-tag 2'];
        yield 'block that is never closed' => ["a\n[fn]\n1. b", 'unclosed-block 2'];
        yield 'block in another block' => ["[more a]\n[fn]", 'invalid-nesting 2'];
        yield 'block at the seventeenth level' => [str_repeat("[more a]\n", 16) . '[fn]', 'invalid-nesting 17'];
        yield 'block after a term' => ["; a\n[fn]\n[/fn]", 'term-without-definition 1'];
        yield 'error in a footnote that is replaced' => ["[fn]\n1. [a]:data:b\n1. c", 'unsafe-url 2'];

        yield 'reference in the text of a link' => ['[a[fn1]]:/b', 'nested-link 1'];
        yield 'formatted reference in an expandable title' => ["[more a *b[fn1]*]\n[/more]", 'nested-link 1'];
        yield 'reference in a language span in an expandable title' => [
            "[more [lang fr]a[fn1][/lang]]\n[/more]",
            'nested-link 1',
        ];

        yield 'heading after the block' => [$footnotes . 'h2. a', 'footnote-block-misplaced 4'];
        yield 'code after the block' => [$footnotes . "\n[code]\na", 'footnote-block-misplaced 5'];
        yield 'text after a comment after the block' => [
            $footnotes . "[comment]\na\n[/comment]\nb",
            'footnote-block-misplaced 7',
        ];
        yield 'second closing tag' => [$footnotes . '[/fn]', 'mismatched-tag 4'];
        yield 'text with another error after the block' => [$footnotes . '[a]:data:b', 'unsafe-url 4'];
        yield 'second block after an empty one' => ["[fn]\n[/fn]\n[fn]", 'footnote-block-misplaced 3'];
        yield 'text after both blocks' => [$footnotes . $links . 'a', 'footnote-block-misplaced 7'];
        yield 'text after both blocks in the other order' => [$links . $footnotes . 'a', 'footnote-block-misplaced 7'];
        yield 'second block after the addresses' => [$footnotes . $links . $footnotes, 'footnote-block-misplaced 7'];
        yield 'second addresses after the footnotes' => [$links . $footnotes . $links, 'links-block-misplaced 7'];
        yield 'wrong line in the footnotes after the addresses' => [$links . "[fn]\na", 'invalid-nesting 5'];
        yield 'wrong line in the addresses after the footnotes' => [$footnotes . "[links]\na", 'invalid-nesting 5'];
    }

    public function testCommentsAndBlankLinesCanStandAroundBothBlocks(): void
    {
        $comment = "\n[comment]\nx\n[/comment]\n\n";
        $footnotes = "[fn]\n{$comment}1. a\n{$comment}[/fn]\n";
        $links = "[links]\n{$comment}a: /a\n{$comment}[/links]\n";

        self::assertNull(self::findError($footnotes . $comment . $links . $comment));
        self::assertNull(self::findError($links . $comment . $footnotes . $comment));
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
        yield 'each reference without a footnote' => [
            "a[fn1][fn1]\nb[fn2]",
            [['footnote-undefined', 1], ['footnote-undefined', 1], ['footnote-undefined', 2]],
        ];
        yield 'reference without a footnote in a footnote' => [
            "a[fn1]\n[fn]\n1. b[fn2]\n[/fn]",
            [['footnote-undefined', 3]],
        ];
        yield 'number that no footnote can have' => ['a[fn1234567890]', [['footnote-undefined', 1]]];
        yield 'order of the document' => [
            "a[fn4]\n[fn]\n3. a\n2. b\n3. c\n[/fn]",
            [['footnote-undefined', 1], ['footnote-unused', 4], ['footnote-duplicate', 5], ['footnote-unused', 5]],
        ];
        yield 'same label with leading zeros' => ["a[fn1]\n[fn]\n1. b\n01. c\n[/fn]", [['footnote-duplicate', 4]]];
        yield 'reference and address only in a footnote that is replaced' => [
            "a[fn1]\n[fn]\n1. b[fn2][fn3][c]:[d]\n1. c\n2. d\n[/fn]\n[links]\nd: /\n[/links]",
            [['footnote-duplicate', 4], ['footnote-unused', 5], ['link-unused', 8]],
        ];
        yield 'heading of nothing but a reference' => ["h2. [fn1]\n[fn]\n1. a\n[/fn]", [['empty-heading', 1]]];
        yield 'numbers that are not in order' => ["a[fn1][fn5]\n[fn]\n5. a\n1. b\n[/fn]", []];
    }

    #[DataProvider('provideManyFootnotes')]
    public function testTimeGrowsWithLength(string $reference, string $definition): void
    {
        self::assertLessThan(Growth::LIMIT, Growth::measure(
            static fn(int $count): string => self::repeat($reference, $count) . "\n[fn]\n"
                . self::repeat($definition, $count) . '[/fn]',
            static function(string $text): void {
                (new OireMarkParser())->toHtml($text);
            },
            8_000,
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideManyFootnotes(): iterable
    {
        yield 'references in one line' => ['a[fn%d] ', "%d. a\n"];
        yield 'references in many lines' => ["a[fn%d]\n", "%d. a\n"];
        yield 'references to one footnote' => ['[fn1]', "1. a\n"];
        yield 'references that are not defined' => ["a[fn%d]\n", ''];
        yield 'footnotes that refer to the next one' => ['', "%d. a[fn1%d]\n"];
        yield 'headings like the IDs of references' => ["h2. Fnref1[fn1]\n", "1. a\n"];
        yield 'references without their ends' => ['[fn1', "%d. a\n"];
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

    private static function findError(string $input): ?string
    {
        try {
            (new OireMarkParser())->parse($input);
        } catch (OireMarkException $exception) {
            return $exception->id->value . ' ' . $exception->documentLine;
        }

        return null;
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
