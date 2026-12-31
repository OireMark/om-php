<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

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
final class HtmlComparerTest extends TestCase
{
    #[DataProvider('provideEqualHtml')]
    public function testEqual(string $first, string $second): void
    {
        self::assertSame(HtmlComparer::describe($first), HtmlComparer::describe($second));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEqualHtml(): iterable
    {
        yield 'order of attributes' => ['<a href="x" id="y">z</a>', '<a id="y" href="x">z</a>'];
        yield 'attribute without a value' => ['<input checked>', '<input checked="">'];
        yield 'case of names' => ['<P ID="a">x</P>', '<p id="a">x</p>'];
        yield 'indentation between elements' => ["<ul>\n  <li>x</li>\n\n\t<li>y</li>\n</ul>\n", '<ul><li>x</li><li>y</li></ul>'];
        yield 'line break inside text' => ["<p>a<br>\n  b</p>", '<p>a<br>b</p>'];
        yield 'spaces before a line break' => ["<li>a  \r\n  <ul></ul></li>", '<li>a<ul></ul></li>'];
        yield 'named reference' => ['<p>10&nbsp;000</p>', "<p>10\u{A0}000</p>"];
        yield 'numeric references' => ['<p>&#9;&#xFEFF;&#60;</p>', "<p>\t\u{FEFF}&lt;</p>"];
        yield 'reference in an attribute' => ['<a title="&quot;&nbsp;&amp;">x</a>', "<a title='\"\u{A0}&'>x</a>"];
        yield 'nothing but line breaks' => ["\n", ''];
    }

    #[DataProvider('provideDifferentHtml')]
    public function testDifferent(string $first, string $second): void
    {
        self::assertNotSame(HtmlComparer::describe($first), HtmlComparer::describe($second));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDifferentHtml(): iterable
    {
        yield 'value of an attribute' => ['<p id="a">x</p>', '<p id="b">x</p>'];
        yield 'case of a value' => ['<p id="a">x</p>', '<p id="A">x</p>'];
        yield 'whitespace in a value' => ['<p title="a b">x</p>', '<p title="a  b">x</p>'];
        yield 'line break in a value' => ["<p title=\"a\nb\">x</p>", '<p title="ab">x</p>'];
        yield 'extra attribute' => ['<p>x</p>', '<p id="a">x</p>'];
        yield 'element' => ['<b>x</b>', '<strong>x</strong>'];
        yield 'text' => ['<p>x</p>', '<p>X</p>'];
        yield 'nesting' => ['<b><i>x</i></b>', '<i><b>x</b></i>'];
        yield 'place of the text' => ['<p><b>x</b>y</p>', '<p><b>xy</b></p>'];
        yield 'order' => ['<p>a</p><p>b</p>', '<p>b</p><p>a</p>'];
        yield 'space without a line break' => ['<b>a</b> <b>b</b>', '<b>a</b><b>b</b>'];
        yield 'number of spaces' => ['<p>a  b</p>', '<p>a b</p>'];
        yield 'no-break space and space' => ['<p>a&nbsp;b</p>', '<p>a b</p>'];
        yield 'no-break space at a line break' => ["<p>a&nbsp;\n</p>", '<p>a</p>'];
        yield 'text that looks like a tag' => ['<p>&lt;b&gt;</p>', '<p><b></b></p>'];
        yield 'text that looks like an escape' => ['<p>\\u00a0</p>', '<p>&nbsp;</p>'];
        yield 'line break in pre' => ["<pre>a\nb</pre>", '<pre>ab</pre>'];
        yield 'last line break in pre' => ["<pre><code>a\n</code></pre>", '<pre><code>a</code></pre>'];
        yield 'indentation in pre' => ["<pre><code>a\n  b</code></pre>", "<pre><code>a\nb</code></pre>"];
    }

    public function testDescriptionShowsTheTree(): void
    {
        self::assertSame(
            <<<'TREE'
                <p id="x" lang="uk">
                  "Їжак\u00a0"
                  <b>
                    "a"
                <pre>
                  "b\n"

                TREE,
            HtmlComparer::describe("<p lang=uk id=x>Їжак&nbsp;<b>a</b>\n</p>\n<pre>b\n</pre>"),
        );
    }

    public function testCommentIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        HtmlComparer::describe('<p>a<!-- b --></p>');
    }
}
