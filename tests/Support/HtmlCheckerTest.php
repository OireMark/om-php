<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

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

final class HtmlCheckerTest extends TestCase
{
    public function testSoundHtmlHasNoProblem(): void
    {
        self::assertNull(HtmlChecker::findProblem(''));
        self::assertNull(HtmlChecker::findProblem(
            '<nav class="toc" role="doc-toc" aria-labelledby="toc-1"><p class="toc-title" id="toc-1"><a href="#author">A</a></p>'
            . "<ol>\n<li><a href=\"#a\">A &amp; &lt;b&gt;</a></li>\n</ol></nav><h2 id=\"a\">A<br>\n<img src=\"/?a&amp;b\" alt=\"\"></h2>"
            . '<p><input type="checkbox" disabled> <a href="#nowhere">B</a></p>',
        ));
    }

    #[DataProvider('provideUnsoundHtml')]
    public function testProblemIsFound(string $html, string $problem): void
    {
        self::assertStringContainsString($problem, HtmlChecker::findProblem($html) ?? 'None');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUnsoundHtml(): iterable
    {
        yield 'invalid UTF-8' => ["<p>\xFF</p>", 'UTF-8'];
        yield 'angle bracket' => ['<p>a < b</p>', 'not escaped'];
        yield 'ampersand' => ['<p>a & b</p>', 'not escaped'];
        yield 'reference from the document' => ['<p>&copy;</p>', 'not escaped'];
        yield 'quote in an attribute' => ['<a href="/"b">a</a>', 'not escaped'];
        yield 'ampersand in an attribute' => ['<a href="/?a&b">a</a>', 'not escaped'];
        yield 'overlapping elements' => ['<p><em><strong>a</em></strong></p>', 'innermost'];
        yield 'closing tag too many' => ['<p>a</p></p>', 'innermost'];
        yield 'element without an end' => ['<p>a', '<p> is not closed'];
        yield 'same ID twice' => ['<h2 id="a">a</h2><h2 id="a">b</h2>', 'not unique'];
        yield 'empty ID' => ['<h2 id="">a</h2>', 'not valid'];
        yield 'ID with a space' => ['<h2 id="a b">a</h2>', 'not valid'];
        yield 'label that is missing' => ['<div aria-labelledby="note-1"></div>', '#note-1'];
        yield 'reference to no footnote' => ['<p><a href="#fn1" role="doc-noteref">1</a></p>', '#fn1'];
        yield 'entry without a heading' => ['<nav><ol><li><a href="#a">A</a></li></ol></nav>', '#a'];
        yield 'block in a paragraph' => ['<p>a<ul><li>b</li></ul></p>', 'browser'];
        yield 'link in a link' => ['<p><a href="/a">a <a href="/b">b</a></a></p>', 'browser'];
    }
}
