<?php

declare(strict_types=1);

namespace OireMark\Tests\Internal;

use OireMark\Internal\FeatureSet;
use OireMark\Internal\InlineParser;
use OireMark\Internal\LanguageContext;
use OireMark\Node\Code;
use OireMark\Node\Emphasis;
use OireMark\Node\InlineNode;
use OireMark\Node\Strong;
use OireMark\Node\Text;
use OireMark\OireMarkFeature;
use OireMark\OireMarkParser;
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
 * What the conformance suite does not cover: the tree, rare characters, unusual backticks, and speed.
 */
final class InlineParserTest extends TestCase
{
    public function testBuildsTreeWithLines(): void
    {
        $content = self::parse(7, 'a *b _c_* `d`');

        self::assertCount(4, $content);
        [$text, $strong, $space, $code] = $content;
        self::assertInstanceOf(Text::class, $text);
        self::assertSame('a ', $text->text);
        self::assertInstanceOf(Strong::class, $strong);
        self::assertSame(7, $strong->line);
        self::assertInstanceOf(Text::class, $space);
        self::assertInstanceOf(Code::class, $code);
        self::assertSame(7, $code->line);
        self::assertSame('d', $code->code);

        self::assertCount(2, $strong->content);
        self::assertInstanceOf(Emphasis::class, $strong->content[1]);
        self::assertSame(7, $strong->content[1]->line);
    }

    public function testLiteralTextIsOneNode(): void
    {
        $content = self::parse(1, '*a \\* _b `c\\ d* e');

        self::assertCount(1, $content);
        self::assertInstanceOf(Text::class, $content[0]);
        self::assertSame("*a * _b `c\u{A0}d* e", $content[0]->text);
    }

    public function testEmptyTextHasNoNodes(): void
    {
        self::assertSame([], self::parse(1, ''));
    }

    #[DataProvider('provideLines')]
    public function testConvertsLine(string $line, string $html): void
    {
        self::assertSame('<p>' . $html . '</p>', (new OireMarkParser())->toHtml($line)->html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideLines(): iterable
    {
        yield 'letter of four bytes before an opener' => ["\u{10400}*a*", "\u{10400}*a*"];
        yield 'letter of four bytes after a closer' => ["*a*\u{10400}", "*a*\u{10400}"];
        yield 'letters of several bytes inside' => ["*\u{10400}\u{44F}*", "<strong>\u{10400}\u{44F}</strong>"];
        yield 'emoji is neither letter nor space' => ["\u{1F4DD}*a*\u{1F4DD}", "\u{1F4DD}<strong>a</strong>\u{1F4DD}"];
        yield 'number that is not a digit' => ["\u{BD}*a*", "\u{BD}*a*"];
        yield 'ideographic space' => ["*\u{3000}a*", "*\u{3000}a*"];
        yield 'next line character is whitespace' => ["*\u{85}a*", "*\u{85}a*"];
        yield 'Mongolian vowel separator is not whitespace' => ["*\u{180E}a*", "<strong>\u{180E}a</strong>"];
        yield 'zero width space is not whitespace' => ["*\u{200B}a*", "<strong>\u{200B}a</strong>"];

        yield 'escaped space before a closer' => ['*a\\ *', "*a\u{A0}*"];
        yield 'escaped backslash and a space after an opener' => ['*\\\\ a*', '<strong>\\ a</strong>'];
        yield 'escaped marker beside a marker' => ['\\**a*', '*<strong>a</strong>'];
        yield 'escaped marker inside at the end' => ['*a\\**', '<strong>a*</strong>'];
        yield 'marker of another length does not close' => ['__a_ b__', '<u>a_ b</u>'];
        yield 'opener before an overlap stays open' => ['=a *b _c* d=', '<kbd>a *b _c* d</kbd>'];
        yield 'all kinds inside each other' => [
            '*_-+~^=(__==a==__)=^~+-_*',
            '<strong><em><del><ins><sub><sup><kbd>(<u><mark>a</mark></u>)</kbd></sup></sub></ins></del></em></strong>',
        ];

        yield 'escaped backtick before a longer run' => ['\\```a``', '`<code>a</code>'];
        yield 'backslash before the closing backtick' => ['`a\\` b`', '<code>a\\</code> b`'];
        yield 'unmatched run before a span' => ['``a `b`', '``a <code>b</code>'];
        yield 'run of another length inside' => ['`a``b```c`', '<code>a``b```c</code>'];
        yield 'single space as code' => ['` `', '<code> </code>'];
        yield 'tab is no padding' => ["`\ta\t`", "<code>\ta\t</code>"];
        yield 'HTML in code' => ['`<b>&amp;`', '<code>&lt;b&gt;&amp;amp;</code>'];
    }

    /**
     * @param string|null $error The error that has to be found in proportional time too
     */
    #[DataProvider('provideHostileText')]
    public function testTimeGrowsWithLength(
        string $part,
        string $start = '',
        string $end = '',
        string $middle = '',
        ?string $error = null,
    ): void {
        $write = static fn(int $count): string => $start . str_repeat($part, $count) . $middle . str_repeat($end, $count);
        $read = static fn(string $text): ?string => Reports::catchError(static fn(): array => self::parse(1, $text));

        self::assertSame($error, $read($write(1_000)));
        self::assertLessThan(Growth::LIMIT, Growth::measure($write, $read, 16_000));
    }

    /**
     * @return iterable<string, array{0: string, 1?: string, 2?: string, 3?: string, error?: string}>
     */
    public static function provideHostileText(): iterable
    {
        yield 'openers' => ['*a '];
        yield 'openers of several kinds' => ['*a _b =c __d ==e ~f ^g +h -i '];
        yield 'closers' => ['a* '];
        yield 'overlapping spans' => ['*a _b c* d_ '];
        yield 'openers after letters of several bytes' => ["\u{44F} *\u{44F} "];
        yield 'escaped backticks, each before one that nothing closes' => ['\\`` '];
        yield 'code spans' => ['`a` '];
        yield 'backslashes' => ['\\'];
        yield 'one run of markers' => ['*'];
        yield 'links' => ['[a]:/b '];
        yield 'links that nothing separates' => ['[a]:/b'];
        yield 'links with much to remove' => ['[a]:/b).*'];
        yield 'one address with parentheses' => [')', '[a]:/b'];
        yield 'one address with balanced parentheses' => ['()', '[a]:/b'];
        yield 'self-links' => ['[a:b] [c@d.e] '];
        yield 'openers of self-links' => ['[a:'];
        yield 'openers of email addresses' => ['[a@'];
        yield 'at signs without a dot after them' => ['[a]@'];
        yield 'brackets inside each other before an email address' => ['[', '', ']', 'a@b '];
        yield 'schemes inside each other' => ['[a:', '', ']', ' '];
        yield 'email addresses inside each other' => ['[a@b.c', '', ']'];
        yield 'links inside each other' => ['[a', '', ']:/b', 'error' => 'nested-link 1'];
        yield 'images inside each other' => ['![a', '', ']:/b'];
        yield 'images' => ['![a]{1x2}:/b '];
        yield 'sizes that nothing closes' => ['![a]{'];
        yield 'names' => ['[a]:[b]'];
        yield 'names that nothing closes' => ['[a]:[b'];
        yield 'language tags as links' => ['[lang a]:/b '];
        yield 'language spans inside each other' => ['[lang a]', '', '[/lang]', 'error' => 'nesting-too-deep 1'];
        yield 'blank brackets' => ['[ '];
    }

    /**
     * @return list<InlineNode>
     */
    private static function parse(int $line, string $text): array
    {
        return (new InlineParser(new FeatureSet(OireMarkFeature::cases()), LanguageContext::ofDocument()))->parse($line, $text);
    }
}
