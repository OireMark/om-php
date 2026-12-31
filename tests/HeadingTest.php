<?php

declare(strict_types=1);

namespace OireMark\Tests;

use Closure;
use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Node\Heading;
use OireMark\Node\Strong;
use OireMark\OireMarkParser;
use OireMark\OireMarkWarning;
use OireMark\Tests\Support\Growth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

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
 * What the conformance suite does not cover: the tree, details of custom IDs, the application's own function for
 * IDs, optional warnings, and speed.
 */
final class HeadingTest extends TestCase
{
    public function testTreeKnowsLevelAndBothKindsOfId(): void
    {
        $blocks = (new OireMarkParser())->parse("\nh2. One *two*\nh3. Three {#custom}")->blocks;

        self::assertCount(2, $blocks);
        [$first, $second] = $blocks;
        self::assertInstanceOf(Heading::class, $first);
        self::assertSame(2, $first->line);
        self::assertSame(2, $first->level);
        self::assertNull($first->customId);
        self::assertSame('one-two', $first->generatedId);
        self::assertSame('one-two', $first->id());
        self::assertCount(2, $first->content);
        self::assertInstanceOf(Strong::class, $first->content[1]);

        self::assertInstanceOf(Heading::class, $second);
        self::assertSame(3, $second->level);
        self::assertSame('custom', $second->customId);
        self::assertNull($second->generatedId);
        self::assertSame('custom', $second->id());
    }

    #[DataProvider('provideLines')]
    public function testConvertsLine(string $line, string $html): void
    {
        self::assertSame($html, (new OireMarkParser())->toHtml($line)->html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideLines(): iterable
    {
        yield 'spaces and tabs after the marker' => ["h2. \t  A", '<h2 id="a">A</h2>'];
        yield 'tab after the marker' => ["h2.\tA", '<h2 id="a">A</h2>'];
        yield 'no-break space after the marker' => ["h2.\u{A0}A", "<p>h2.\u{A0}A</p>"];
        yield 'escaped space after the marker' => ['h2. \\ A', "<h2 id=\"a\">\u{A0}A</h2>"];
        yield 'marker alone' => ['h2. ', '<p>h2.</p>'];
        yield 'text of nested markup' => [
            'h2. *a _b_* `c d`',
            '<h2 id="a-b-c-d"><strong>a <em>b</em></strong> <code>c d</code></h2>',
        ];
        yield 'no-break space in the text' => ['h2. 10\\ 000', "<h2 id=\"10-000\">10\u{A0}000</h2>"];
        yield 'text that is a number' => ["h2. 7\nh2. 7", "<h2 id=\"7\">7</h2>\n<h2 id=\"7-2\">7</h2>"];

        yield 'several spaces before the ID' => ["h2. A \t {#x}  ", '<h2 id="x">A</h2>'];
        yield 'no space before the ID' => ['h2. A{#x}', '<h2 id="x">A</h2>'];
        yield 'markers in the ID' => ['h2. A_ {#x_y-z}', '<h2 id="x_y-z">A_</h2>'];
        yield 'letters of any script in the ID' => ["h2. A {#\u{44F}}", "<h2 id=\"\u{44F}\">A</h2>"];
        yield 'escaped space before the ID' => ['h2. A\\  {#x}', "<h2 id=\"x\">A\u{A0}</h2>"];
        yield 'escaped backslash before the ID' => ['h2. A\\\\ {#x}', '<h2 id="x">A\\</h2>'];
        yield 'escaped backslash directly before the ID' => ['h2. A\\\\{#x}', '<h2 id="x">A\\</h2>'];
        yield 'escaped brace' => ['h2. A \\{#x}', '<h2 id="a-x">A {#x}</h2>'];
        yield 'escaped closing brace' => ['h2. A {#x\\}', '<h2 id="a-x">A {#x}</h2>'];
        yield 'code span that ends in the braces' => ['h2. `A {#x`}', '<h2 id="a-x"><code>A {#x</code>}</h2>'];
        yield 'space in the braces' => ['h2. A {#x y}', '<h2 id="a-x-y">A {#x y}</h2>'];
        yield 'no-break space in the braces' => ["h2. A {#x\u{A0}y}", "<h2 id=\"a-x-y\">A {#x\u{A0}y}</h2>"];
        yield 'nothing in the braces' => ['h2. A {#}', '<h2 id="a">A {#}</h2>'];
        yield 'braces before other text' => ['h2. A {#x} b', '<h2 id="a-x-b">A {#x} b</h2>'];
        yield 'two IDs' => ['h2. A {#x} {#y}', '<h2 id="y">A {#x}</h2>'];
        yield 'ID in a paragraph' => ['A {#x}', '<p>A {#x}</p>'];
    }

    /**
     * The IDs of footnotes are kept for them even in a document without footnotes.
     */
    #[DataProvider('provideFootnoteIds')]
    public function testCustomIdCannotBeThatOfFootnote(string $id): void
    {
        try {
            (new OireMarkParser())->parse("h2. A\nh2. B {#{$id}}");
        } catch (OireMarkException $exception) {
            self::assertSame(ErrorId::DuplicateId, $exception->id);
            self::assertSame(2, $exception->documentLine);

            return;
        }

        self::fail('There is no error.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideFootnoteIds(): iterable
    {
        yield 'footnote' => ['fn1'];
        yield 'footnote with several digits' => ['fn120'];
        yield 'first reference' => ['fnref3'];
        yield 'later reference' => ['fnref3-12'];
    }

    #[DataProvider('provideIdsLikeThoseOfFootnotes')]
    public function testCustomIdCanResembleThatOfFootnote(string $id): void
    {
        self::assertSame("<h2 id=\"{$id}\">A</h2>", (new OireMarkParser())->toHtml("h2. A {#{$id}}")->html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideIdsLikeThoseOfFootnotes(): iterable
    {
        yield 'no number' => ['fn'];
        yield 'no number of a reference' => ['fnref'];
        yield 'uppercase letters' => ['Fn1'];
        yield 'suffix of a footnote' => ['fn1-2'];
        yield 'letter after the number' => ['fn1a'];
        yield 'text before it' => ['my-fn1'];
        yield 'two suffixes' => ['fnref1-2-3'];
    }

    public function testSluggerGetsTextWithoutMarkup(): void
    {
        $parser = new OireMarkParser(slugger: static fn(string $text): string => 'x' . bin2hex($text));

        self::assertSame(
            '<h2 id="x' . bin2hex("A, B! \u{418}\u{306}") . "\"><strong>A,</strong> <code>B!</code> \u{418}\u{306}</h2>",
            $parser->toHtml("h2. *A,* `B!` \u{418}\u{306}")->html,
        );
    }

    public function testEmptyResultOfSluggerBecomesSection(): void
    {
        self::assertSame(['section', 'section-2'], self::readIds("h2. A\nh2. B", static fn(): string => ''));
    }

    public function testWhitespaceInResultOfSluggerBecomesHyphens(): void
    {
        self::assertSame(
            ['A-b-C.d'],
            self::readIds('h2. Title', static fn(): string => "A \t\nb\u{A0}\u{2003}C.d"),
        );
    }

    public function testEqualResultsOfSluggerGetSuffixes(): void
    {
        self::assertSame(['x-3', 'x', 'x-2', 'x-4'], self::readIds(
            "h2. A\nh2. B {#x}\nh2. C {#x-2}\nh2. D",
            static fn(): string => 'x',
        ));
    }

    public function testCustomIdIsNotPassedToSlugger(): void
    {
        $texts = [];
        $ids = self::readIds("h2. A {#Custom}\nh2. B", static function(string $text) use (&$texts): string {
            $texts[] = $text;

            return 'made';
        });

        self::assertSame(['Custom', 'made'], $ids);
        self::assertSame(['B'], $texts);
    }

    public function testSluggerGetsNoLanguageWithoutMetadata(): void
    {
        self::assertSame([null], self::readLanguages('h2. A'));
    }

    public function testSluggerGetsLanguageOfDocument(): void
    {
        $languages = self::readLanguages("[meta]\nlang: uk\n[/meta]\n\nh2. A");

        if ($languages === [null]) {
            self::markTestIncomplete('Belongs to Task 12 of the plan: [meta] is not read yet.');
        }

        self::assertSame(['uk'], $languages);
    }

    public function testInvalidUtf8FromSluggerIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        self::readIds('h2. A', static fn(): string => "\xFF");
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
        yield 'valid headings' => ["h2. A\nh3. B {#b}", []];
        yield 'no space after the marker' => ["Text\nh2.Title", ['heading-missing-space 2']];
        yield 'marker alone' => ["h2.\n\nText", ['heading-missing-space 1']];
        yield 'escaped marker' => ['h2\\.Title', []];
        yield 'no level seven' => ['h7.Title', []];
        yield 'marker inside the line' => ['See h2.Title', []];
        yield 'heading with nothing but an ID' => ["\nh2. {#x}", ['empty-heading 2']];
    }

    #[DataProvider('provideHostileText')]
    public function testTimeGrowsWithLength(string $start, string $part): void
    {
        self::assertLessThan(Growth::LIMIT, Growth::measure(
            static fn(int $count): string => $start . str_repeat($part, $count),
            static function(string $text): void {
                (new OireMarkParser())->parse($text);
            },
            16_000,
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHostileText(): iterable
    {
        yield 'equal headings' => ['', "h2. A\n"];
        yield 'headings that take the suffixes of others' => ['', "h2. A\nh2. A-2\n"];
        yield 'braces' => ['h2. ', '{#'];
        yield 'backslashes before an ID' => ['h2. ', '\\\\{#a}'];
    }

    /**
     * @param Closure(string, string|null): string $slugger
     *
     * @return list<string|null> The IDs of all headings
     */
    private static function readIds(string $input, Closure $slugger): array
    {
        $ids = [];

        foreach ((new OireMarkParser(slugger: $slugger))->parse($input)->blocks as $block) {
            self::assertInstanceOf(Heading::class, $block);
            $ids[] = $block->id();
        }

        return $ids;
    }

    /**
     * @return list<string|null> The languages that the slugger gets, one for each heading
     */
    private static function readLanguages(string $input): array
    {
        $languages = [];
        (new OireMarkParser(slugger: static function(string $text, ?string $language) use (&$languages): string {
            $languages[] = $language;

            return $text;
        }))->parse($input);

        return $languages;
    }
}
