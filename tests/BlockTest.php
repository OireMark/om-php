<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\Node\BlockNode;
use OireMark\Node\CodeBlock;
use OireMark\Node\Heading;
use OireMark\Node\HorizontalRule;
use OireMark\Node\More;
use OireMark\Node\Note;
use OireMark\Node\Paragraph;
use OireMark\Node\Quote;
use OireMark\Node\ShortQuote;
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
 * What the conformance suite does not cover for containers and simple blocks: the tree, unusual tags and fences,
 * several errors at once, optional warnings, and speed.
 */
final class BlockTest extends TestCase
{
    public function testBuildsTreeWithLines(): void
    {
        $blocks = self::parse("---\n\n[more A]\n[note *B*]\nText\n[/note]\nh2. C\n[/more]\n> D\n>\n> E");

        self::assertCount(3, $blocks);
        [$rule, $more, $quote] = $blocks;
        self::assertInstanceOf(HorizontalRule::class, $rule);
        self::assertSame(1, $rule->line);

        self::assertInstanceOf(More::class, $more);
        self::assertSame(3, $more->line);
        self::assertCount(1, $more->title);
        self::assertCount(2, $more->blocks);
        [$note, $heading] = $more->blocks;
        self::assertInstanceOf(Note::class, $note);
        self::assertSame(4, $note->line);
        self::assertSame('note-1', $note->id);
        self::assertNotNull($note->title);
        self::assertCount(1, $note->blocks);
        self::assertInstanceOf(Paragraph::class, $note->blocks[0]);
        self::assertSame(5, $note->blocks[0]->line);
        self::assertInstanceOf(Heading::class, $heading);
        self::assertSame('c', $heading->generatedId);

        self::assertInstanceOf(ShortQuote::class, $quote);
        self::assertSame(9, $quote->line);
        self::assertCount(2, $quote->paragraphs);
        self::assertSame(11, $quote->paragraphs[1]->line);
    }

    public function testTreeKnowsWhatIsMissing(): void
    {
        $blocks = self::parse("[note]\nA\n[/note]\n[quote]\nB\n[/quote]\n[code]\nC\n\n[/code]");

        self::assertCount(3, $blocks);
        [$note, $quote, $code] = $blocks;
        self::assertInstanceOf(Note::class, $note);
        self::assertNull($note->title);
        self::assertNull($note->id);
        self::assertInstanceOf(Quote::class, $quote);
        self::assertNull($quote->author);
        self::assertInstanceOf(CodeBlock::class, $code);
        self::assertSame(7, $code->line);
        self::assertNull($code->language);
        self::assertSame("C\n\n", $code->code);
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
        yield 'language in a fence after spaces' => ["```  c++\nx\n```", self::code('x', 'c++')];
        yield 'language in a tag after spaces and a tab' => ["[code \t c#]\nx\n[/code]", self::code('x', 'c#')];
        yield 'language is escaped' => ["[code a\"b]\nx\n[/code]", self::code('x', 'a&quot;b')];
        yield 'spaces around the closing tag' => ["[code]\nx\n [/code] \t\n\nA", self::code('x') . "\n<p>A</p>"];
        yield 'spaces around the closing fence' => ["```\nx\n ``` \t\n\nA", self::code('x') . "\n<p>A</p>"];
        yield 'indented opening fence' => ["  ```\n  x\n```", self::code('  x')];
        yield 'closing tag in a fence' => ["```\n[/code]\n```", self::code('[/code]')];
        yield 'fence in the bracket form' => ["[code]\n```\n[/code]", self::code('```')];
        yield 'blank line at the start of code' => ["[code]\n\nx\n[/code]", self::code("\nx")];
        yield 'code span of three backticks at the start' => ['```a``` b', '<p><code>a</code> b</p>'];
        yield 'code span of three backticks alone' => ['```a```', '<p><code>a</code></p>'];
        yield 'several words after a fence' => ['``` a b', '<p>``` a b</p>'];
        yield 'two backticks' => ['``', '<p>``</p>'];

        yield 'several words in a code tag' => ['The [code of conduct] applies.', '<p>The [code of conduct] applies.</p>'];
        yield 'code tag with several words alone' => ['[code of conduct]', '<p>[code of conduct]</p>'];
        yield 'argument of a tag that takes none' => ["[comment on this]\n[fn 1]", "<p>[comment on this]<br>\n[fn 1]</p>"];
        yield 'argument of a closing tag' => ['[/note that]', '<p>[/note that]</p>'];
        yield 'closing tag that does not exist' => ['[/toc]', '<p>[/toc]</p>'];
        yield 'name with a digit' => ['[note1]', '<p>[note1]</p>'];
        yield 'longer name' => ['[notes] [en1x]', '<p>[notes] [en1x]</p>'];
        yield 'tag without its closing bracket' => ['See [note that', '<p>See [note that</p>'];
        yield 'closing bracket in a code span' => ['See [note `a]` b', '<p>See [note <code>a]</code> b</p>'];
        yield 'escaped closing bracket' => ['See [note a\\]', '<p>See [note a]</p>'];
        yield 'tag in a code span' => ['See `[note]`.', '<p>See <code>[note]</code>.</p>'];
        yield 'tag after an escaped backtick' => ['\\`\\[note]`', '<p>`[note]`</p>'];
        yield 'tab before the closing bracket' => ["[note a\t]", "<p>[note a\t]</p>"];

        yield 'brackets in a title' => ["[quote A [1] `]` \\]]\nB\n[/quote]", self::quote('A [1] <code>]</code> ]')];
        yield 'escaped space as a title' => ["[quote \\ ]\nB\n[/quote]", self::quote("\u{A0}")];

        yield 'only a quote marker' => ['>', '<blockquote></blockquote>'];
        yield 'quote markers without text around a line' => [">\n> A\n>\n>", "<blockquote>\n<p>A</p>\n</blockquote>"];
        yield 'blank line between short quotes' => [
            "> A\n\n> B",
            "<blockquote>\n<p>A</p>\n</blockquote>\n<blockquote>\n<p>B</p>\n</blockquote>",
        ];
        yield 'comment in a short quote' => [
            "> A\n[comment]\n[/comment]\n> B",
            "<blockquote>\n<p>A<br>\nB</p>\n</blockquote>",
        ];
        yield 'heading marker in a short quote' => ['> h2. A', "<blockquote>\n<p>h2. A</p>\n</blockquote>"];
        yield 'two hyphens' => ['--', '<p>--</p>'];
        yield 'hyphens with a space' => ['--- -', '<p>--- -</p>'];
        yield 'rule after a paragraph line' => ["A\n---", "<p>A</p>\n<hr>"];
        yield 'ID of a note before those of its content' => [
            "[more A]\n[note B]\n[/note]\nh2. Note 1\n[/more]\n[note C]\n[/note]",
            "<details>\n<summary>A</summary>\n"
                . "<div role=\"note\" class=\"note\" aria-labelledby=\"note-1\">\n"
                . "<p class=\"note-title\" id=\"note-1\">B</p>\n</div>\n"
                . "<h2 id=\"note-1-2\">Note 1</h2>\n</details>\n"
                . "<div role=\"note\" class=\"note\" aria-labelledby=\"note-2\">\n"
                . "<p class=\"note-title\" id=\"note-2\">C</p>\n</div>",
        ];
    }

    #[DataProvider('provideErrors')]
    public function testReportsError(string $input, string $error): void
    {
        try {
            self::parse($input);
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
        $deep = str_repeat("[more A]\n", 15);

        yield 'innermost open block' => ["[more A]\n[note]\nText", 'unclosed-block 2'];
        yield 'open code in an open block' => ["[more A]\n[code]\n[/more]", 'unclosed-block 2'];
        yield 'open comment after a paragraph' => ["A\n[comment]\nB", 'unclosed-block 2'];
        yield 'closing tag of a comment' => ['[/comment]', 'mismatched-tag 1'];
        yield 'closing tag of code after a fence' => ["```\n```\n[/code]", 'mismatched-tag 3'];
        yield 'tag in the title of a tag' => ['[more A [note]]', 'block-tag-mid-line 1'];
        yield 'tag in a heading' => ['h2. A [note]', 'block-tag-mid-line 1'];
        yield 'tag in a short quote' => ['> [note]', 'block-tag-mid-line 1'];
        yield 'two tags in a line' => ['[note] [note]', 'block-tag-mid-line 1'];
        yield 'code tag with a language after text' => ['A [code php]', 'block-tag-mid-line 1'];

        yield 'reserved tag with an argument' => ['[figure A]', 'reserved-tag 1'];
        yield 'reserved closing tag' => ['[/alert]', 'reserved-tag 1'];
        yield 'reserved tag where few blocks are allowed' => ["[note]\n[verse]", 'reserved-tag 2'];
        yield 'reserved tag before a block tag' => ['A [video] [note]', 'block-tag-mid-line 1'];
        yield 'reserved tag after a block tag' => ['A [note] [video]', 'block-tag-mid-line 1'];

        yield 'forbidden block with an error in its title' => ["[note]\n[more]", 'invalid-nesting 2'];
        yield 'forbidden heading with a tag' => ["[note]\nh2. [note]", 'invalid-nesting 2'];
        yield 'rule in a note' => ["[note]\n---", 'invalid-nesting 2'];
        yield 'fence in a note' => ["[note]\nA\n```", 'invalid-nesting 3'];
        yield 'short quote in a note' => ["[note]\n> A", 'invalid-nesting 2'];
        yield 'sixteenth level is checked for nesting' => [$deep . "[note]\n---", 'invalid-nesting 17'];
        yield 'forbidden block that is too deep' => [$deep . "[note]\n[note]", 'nesting-too-deep 17'];
        yield 'too deep and without a title' => [$deep . "[more A]\n[more]", 'nesting-too-deep 17'];
    }

    public function testClosedBlocksDoNotCountAsDepth(): void
    {
        self::assertCount(20, self::parse(str_repeat("[more A]\nB\n[/more]\n", 20)));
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
        yield 'empty containers' => [
            "[more A]\n[note]\n\n[/note]\n[quote B]\n[/quote]\n[/more]\n[more C]\n[/more]",
            ['empty-block 2', 'empty-block 5', 'empty-block 8'],
        ];
        yield 'only a comment inside' => ["[note]\n[comment]\nA\n[/comment]\n[/note]", ['empty-block 1']];
        yield 'empty code in both forms' => ["[code]\n[/code]\n```\n```", ['empty-block 1', 'empty-block 3']];
        yield 'blank line as code' => ["[code]\n\n[/code]", []];
        yield 'empty comment' => ["[comment]\n[/comment]", []];
    }

    /**
     * Eight times the text may take about eight times as long. If the time grew with the square of the length, it
     * would be 64 times, so the limit leaves room for a busy machine.
     */
    #[DataProvider('provideHostileText')]
    public function testTimeGrowsWithLength(string $start, string $part, string $end = ''): void
    {
        $short = self::measure($start . str_repeat($part, 4_000) . str_repeat($end, 4_000));
        $long = self::measure($start . str_repeat($part, 32_000) . str_repeat($end, 32_000));

        self::assertLessThan(24.0, $long / $short);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: string}>
     */
    public static function provideHostileText(): iterable
    {
        yield 'opening brackets' => ['', '['];
        yield 'nested brackets' => ['', '[', ']'];
        yield 'tags that nothing closes' => ['', '[note '];
        yield 'code tags that nothing closes' => ['', '[code a'];
        yield 'nested tags' => ['A ', '[note a', ']'];
        yield 'tags' => ['A ', '[note]'];
        yield 'brackets and backticks' => ['', '[`` ]\\`'];
        yield 'lines of code' => ["[code]\n", "a\n"];
        yield 'fences that are too short' => ["````\n", "```\n"];
        yield 'lines of a short quote' => ['', "> a\n>\n"];
        yield 'blocks with an ID' => ['', "[note a]\n[/note]\n"];
        yield 'long list marker' => ['', '*', ' a'];
        yield 'long number of a list item' => ['', '1.', ' a'];
        yield 'long digits of a list item' => ['', '1', '. a'];
        yield 'list items' => ['', "1. a\nb\n"];
        yield 'nested list items' => ['', "* a\n** b\n*# c\n"];
        yield 'lists of different types' => ['', "* a\n# b\n"];
        yield 'task box that nothing closes' => ['* [', ' '];
        yield 'lines with a misplaced style hint' => ["# a\n", "#(A) b\n"];
        yield 'terms' => ['', "; a\n"];
        yield 'definitions' => ["; a\n", ": b\nc\n"];
        yield 'definitions in the long form' => ['', "[def a]\nb\n[/def]\n"];
        yield 'comments in a paragraph' => ['', "a\n[comment]\n[/comment]\n"];
    }

    /**
     * Returns the shortest of several times in nanoseconds, because other processes can only add to it.
     */
    private static function measure(string $text): float
    {
        // PHP keeps the memory of earlier trees for small blocks, and a long line may then exceed the limit.
        gc_mem_caches();
        $times = [];

        for ($i = 0; $i < 5; ++$i) {
            $start = hrtime(true);

            try {
                self::parse($text);
            } catch (OireMarkException) {
                // An error at the end of a long line has to be found in proportional time too.
            }

            $times[] = (float) (hrtime(true) - $start);
        }

        return max(1.0, min($times));
    }

    /**
     * @return list<BlockNode>
     */
    private static function parse(string $input): array
    {
        return (new OireMarkParser())->parse($input)->blocks;
    }

    private static function code(string $code, string $language = ''): string
    {
        $attributes = $language === '' ? '' : " class=\"language-{$language}\"";

        return "<pre><code{$attributes}>{$code}\n</code></pre>";
    }

    private static function quote(string $author): string
    {
        return "<figure class=\"quote\">\n<blockquote>\n<p>B</p>\n</blockquote>\n"
            . "<figcaption>{$author}</figcaption>\n</figure>";
    }
}
