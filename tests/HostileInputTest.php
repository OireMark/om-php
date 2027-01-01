<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\OireMarkParser;
use OireMark\Tests\Support\Growth;
use OireMark\Tests\Support\HtmlChecker;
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
 * Converts whole documents that are made to be slow or to nest too deep, from the text to the HTML.
 *
 * The tests of the single parts of the language have more such texts, for the parser alone.
 */
final class HostileInputTest extends TestCase
{
    /** More levels than PHP could walk through by calling a function for each. */
    private const int MANY = 100_000;

    #[DataProvider('provideHostileDocuments')]
    public function testTimeGrowsWithLength(string $start, string $part, string $end = ''): void
    {
        self::assertLessThan(Growth::LIMIT, Growth::measure(
            static fn(int $count): string => $start . str_repeat($part, $count) . $end,
            static function(string $text): void {
                (new OireMarkParser())->toHtml($text);
            },
            8_000,
        ));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: string}>
     */
    public static function provideHostileDocuments(): iterable
    {
        yield 'brackets that nothing closes, in cells' => ['', '| [a ![b]{ '];
        yield 'brackets that nothing closes, in list items' => ['', "* [[a ![b\n"];
        yield 'backticks that nothing closes, in cells' => ['', '| ` a `` b ``` ', '| ````'];
        yield 'backticks that nothing closes, in a quote' => ['', "> ` a `` b\n"];
        yield 'markers in cells' => ['', '| *a _b* c_ ==d '];
        yield 'markers in a heading and its entry' => ["[toc]\nh2. ", '*a _b* c_ ==d== '];
        yield 'rows with all kinds of cells' => ['', "|| *a* |{2} `|` | \\| |\n"];
        yield 'items with links by name' => ['', "* [x] *[a]:[b]*\n** ![c]:[d]\n", "\n[links]\nb: /b\n[/links]"];
        yield 'headings with references' => ["[toc]\n", "h2. *[a]:/b*[fn1]\n", "[fn]\n1. c\n[/fn]"];
        yield 'blocks at the deepest level' => [str_repeat("[more a]\n", 15), "[note b]\nc\n[/note]\n", str_repeat("[/more]\n", 15)];
        yield 'lines with a warning each' => ['', "h2.a\n[b]:[c] [fn1]\n"];
        yield 'blank lines' => ['a', "\n \n", 'b'];
    }

    #[DataProvider('provideDeepNesting')]
    public function testDeepNestingIsRefused(string $input, int $line): void
    {
        self::assertSame("nesting-too-deep {$line}", Reports::findError($input));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideDeepNesting(): iterable
    {
        yield 'expandable blocks' => [str_repeat("[more a]\n", self::MANY), 17];
        yield 'language blocks' => [str_repeat("[lang fr]\n", self::MANY), 17];
        yield 'blocks of two kinds' => [str_repeat("[lang fr]\n[more a]\n", self::MANY), 17];
        yield 'lists' => [implode("\n", array_map(static fn(int $depth): string => str_repeat('*', $depth) . ' a', range(1, 200))), 17];
        yield 'one list marker' => [str_repeat('*#', self::MANY) . ' a', 1];
        yield 'language spans' => [str_repeat('[lang fr]', self::MANY) . 'a' . str_repeat('[/lang]', self::MANY), 1];
    }

    /**
     * Brackets and markers have no limit, because only a few of them can form elements inside each other.
     */
    #[DataProvider('provideDeepText')]
    public function testDeepTextIsConverted(string $input, string $html): void
    {
        $actual = (new OireMarkParser())->toHtml($input)->html;

        // PHPUnit would write out both texts if they were not the same.
        self::assertTrue($actual === $html, 'The text is not converted as expected.');
        self::assertNull(HtmlChecker::findProblem($actual));
    }

    /**
     * @return iterable<string, array{string, string}> The line and its HTML
     */
    public static function provideDeepText(): iterable
    {
        $brackets = self::nest('[', ']', self::MANY);
        $braces = self::nest('{', '}', self::MANY);

        yield 'brackets' => [$brackets, "<p>{$brackets}</p>"];
        yield 'images' => [
            self::nest('![', ']:/a', self::MANY),
            // An image in an alt text is only text.
            '<p><img src="/a" alt="' . self::nest('![', ']:/a', self::MANY - 1) . '"></p>',
        ];
        yield 'markers' => [
            self::nest('*a ', ' a*', self::MANY),
            // The first marker that can close belongs to the first one that is open.
            '<p><strong>a ' . str_repeat('*a ', self::MANY - 1) . 'a a</strong>' . str_repeat(' a*', self::MANY - 1) . '</p>',
        ];
        yield 'markers of several kinds' => [
            self::nest('*_', '_*', self::MANY),
            // Each group of three overlaps, so its markers are literal. Only the innermost two are left.
            '<p>' . str_repeat('*_', self::MANY - 1) . '<strong><em>a</em></strong>' . str_repeat('_*', self::MANY - 1) . '</p>',
        ];
        yield 'braces' => [$braces, "<p>{$braces}</p>"];
    }

    private static function nest(string $opening, string $closing, int $count): string
    {
        return str_repeat($opening, $count) . 'a' . str_repeat($closing, $count);
    }

    public function testEverythingThatCanNestIsConvertedAtItsDeepest(): void
    {
        // Markers made of the same character must not stand side by side.
        $markers = ['*', '_', '-', '__', '+', '=', '~', '==', '^'];
        $text = 'a';

        for ($i = 0; $i < 16; ++$i) {
            $text = '[lang fr]' . implode('', $markers) . $text . implode('', array_reverse($markers)) . '[/lang]';
        }

        $html = (new OireMarkParser())->toHtml(
            str_repeat("[more {$text}]\n", 15) . "* [{$text}]:/a\n" . str_repeat("[/more]\n", 15),
        )->html;

        self::assertNull(HtmlChecker::findProblem($html));
        self::assertSame(15, mb_substr_count($html, '<details>'));
        // Each of the 16 texts has 16 spans, and each of these has all markers.
        self::assertSame(16 * 16, mb_substr_count($html, '<span lang="fr">'));
        self::assertSame(16 * 16, mb_substr_count($html, '<mark>'));
    }
}
