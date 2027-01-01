<?php

declare(strict_types=1);

namespace OireMark\Tests;

use Closure;
use OireMark\Node\CellAlignment;
use OireMark\Node\Document;
use OireMark\Node\HeaderScope;
use OireMark\Node\More;
use OireMark\Node\Table;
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
 * What the conformance suite does not cover for tables: the tree, unusual delimiters and spans, several errors at
 * once, and speed.
 */
final class TableTest extends TestCase
{
    public function testBuildsTreeWithLines(): void
    {
        $blocks = (new OireMarkParser())->parse("A\n||>{2} B || ||\n[comment]\n[/comment]\n|| C |{2x2} d |\n| e |")->blocks;

        self::assertCount(2, $blocks);
        $table = $blocks[1];
        self::assertInstanceOf(Table::class, $table);
        self::assertSame(2, $table->line);
        self::assertNull($table->caption);
        self::assertSame(1, $table->headerRows);
        self::assertCount(3, $table->rows);
        self::assertSame([2, 5, 6], array_column($table->rows, 'line'));

        self::assertCount(2, $table->rows[0]->cells);
        [$header, $empty] = $table->rows[0]->cells;
        self::assertSame(2, $header->line);
        self::assertSame(HeaderScope::Column, $header->scope);
        self::assertSame(CellAlignment::Right, $header->alignment);
        self::assertSame(2, $header->columnSpan);
        self::assertSame(1, $header->rowSpan);
        self::assertCount(1, $header->content);
        self::assertNull($empty->scope);
        self::assertNull($empty->alignment);
        self::assertSame([], $empty->content);

        self::assertCount(2, $table->rows[1]->cells);
        [$rowHeader, $cell] = $table->rows[1]->cells;
        self::assertSame(HeaderScope::Row, $rowHeader->scope);
        self::assertNull($cell->scope);
        self::assertSame(CellAlignment::Right, $cell->alignment);
        self::assertSame(2, $cell->columnSpan);
        self::assertSame(2, $cell->rowSpan);
    }

    public function testTableWithCaptionStartsAtItsTag(): void
    {
        $blocks = (new OireMarkParser())->parse("[more A]\n[table *B* c]\n\n| d |\n[/table]\n[/more]")->blocks;

        self::assertCount(1, $blocks);
        self::assertInstanceOf(More::class, $blocks[0]);
        self::assertCount(1, $blocks[0]->blocks);
        $table = $blocks[0]->blocks[0];
        self::assertInstanceOf(Table::class, $table);
        self::assertSame(2, $table->line);
        self::assertNotNull($table->caption);
        self::assertCount(2, $table->caption);
        self::assertCount(1, $table->rows);
        self::assertSame(4, $table->rows[0]->line);
    }

    #[DataProvider('provideDocuments')]
    public function testConvertsDocument(string $input, string $html): void
    {
        self::assertSame($html, str_replace("\n", '', (new OireMarkParser())->toHtml($input)->html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDocuments(): iterable
    {
        yield 'only a delimiter' => ['|', self::body('<td></td>')];
        yield 'only a header delimiter' => ['||', self::head('<td></td>')];
        yield 'one empty cell' => ['| |', self::body('<td></td>')];
        yield 'three delimiters at the start' => ['||| a |', self::body('<td></td><td>a</td>')];
        yield 'three delimiters within a row' => ['| a ||| b |', self::body('<td>a</td><td></td><td>b</td>')];
        yield 'three delimiters at the end' => ['| a |||', self::body('<td>a</td><td></td>')];
        yield 'header row closed by a single delimiter' => ['|| A || B |', self::head(self::header('A') . self::header('B'))];
        yield 'header row without a delimiter at its end' => ['|| A || B', self::head(self::header('A') . self::header('B'))];
        yield 'delimiters without spaces' => ['|a|b|', self::body('<td>a</td><td>b</td>')];
        yield 'tabs around content' => ["|\ta\t|", self::body('<td>a</td>')];

        yield 'code span across a delimiter' => ['| a `b | c` | d |', self::body('<td>a <code>b | c</code></td><td>d</td>')];
        yield 'backticks without a partner' => ['| `a | ``b |', self::body('<td>`a</td><td>``b</td>')];
        yield 'escaped backtick before a delimiter' => ['| \\`a | b` |', self::body('<td>`a</td><td>b`</td>')];
        yield 'escaped backslash before a delimiter' => ['| a \\\\| b |', self::body('<td>a \\</td><td>b</td>')];
        yield 'backslash at the end of a row' => ['| a | \\', self::body('<td>a</td><td>\\</td>')];
        yield 'marker in two cells' => ['| *a | b* |', self::body('<td>*a</td><td>b*</td>')];
        yield 'delimiter in brackets' => ['| [a | b]:/c |', self::body('<td>[a</td><td>b]:/c</td>')];
        yield 'escaped delimiter in link text' => ['| [a \\| b]:/c |', self::body('<td><a href="/c">a | b</a></td>')];
        yield 'escaped delimiter in an address' => ['| [a]:/b\\|c |', self::body('<td><a href="/b\\|c">a</a></td>')];
        yield 'address before a delimiter' => ['|[a]:/b|c|', self::body('<td><a href="/b">a</a></td><td>c</td>')];
        yield 'markup is escaped' => ['| <b> & |', self::body('<td>&lt;b&gt; &amp;</td>')];

        yield 'content directly after a span' => ['|{1}a|', self::body('<td>a</td>')];
        yield 'zeros at the start of a span' => ['|{02x01} a |', self::body('<td colspan="2">a</td>')];
        yield 'span of one' => ['|{1x1} a |', self::body('<td>a</td>')];
        yield 'empty cell with a span' => ['|{2}|', self::body('<td colspan="2"></td>')];
        yield 'brace that nothing closes' => ['|{2 a | b} |', self::body('<td>{2 a</td><td>b}</td>')];
        yield 'escaped opening brace' => ['|\\{2} a |', self::body('<td>{2} a</td>')];
        yield 'escaped closing brace' => ['|{2\\} a |', self::body('<td>{2} a</td>')];
        yield 'closing brace in a code span' => ['|{2 `}` |', self::body('<td>{2 <code>}</code></td>')];
        yield 'very wide cells' => [
            "|{999999999} a |{999999999} b |\n|{999999998} c |{999999999} d | e |",
            self::body(
                '<td colspan="999999999">a</td><td colspan="999999999">b</td>',
                '<td colspan="999999998">c</td><td colspan="999999999">d</td><td>e</td>',
            ),
        ];

        yield 'alignment of an empty header cell' => [
            "||> || A ||\n| b | c |",
            '<table><thead><tr><td style="text-align: right"></td><th scope="col">A</th></tr></thead>'
                . '<tbody><tr><td style="text-align: right">b</td><td>c</td></tr></tbody></table>',
        ];
        yield 'alignment marker after a span' => ['||{2}> A ||', self::head('<th scope="col" colspan="2">&gt; A</th>')];
        yield 'text directly after an alignment marker' => [
            '||<A ||<>B ||',
            self::head('<th scope="col" style="text-align: left">A</th><th scope="col" style="text-align: justify">B</th>'),
        ];
        yield 'braces after a marker that is content' => [
            "| a |\n||>{2} b |",
            self::body('<td>a</td>', '<th scope="row">&gt;{2} b</th>'),
        ];
        yield 'alignment under a row span' => [
            "||{x2} A ||>{2} B ||\n|| C ||< D ||\n|{2} e | f |",
            '<table><thead><tr><th scope="col" rowspan="2">A</th>'
                . '<th scope="col" style="text-align: right" colspan="2">B</th></tr>'
                . '<tr><th scope="col" style="text-align: right">C</th><th scope="col" style="text-align: left">D</th></tr>'
                . '</thead><tbody><tr><td colspan="2">e</td><td style="text-align: left">f</td></tr></tbody></table>',
        ];

        yield 'row spans that end in different rows' => [
            "|{x3} a |{x2} b | c |\n| d |\n| e | f |\n| g | h | i |",
            self::body(
                '<td rowspan="3">a</td><td rowspan="2">b</td><td>c</td>',
                '<td>d</td>',
                '<td>e</td><td>f</td>',
                '<td>g</td><td>h</td><td>i</td>',
            ),
        ];
        yield 'column span over places that become free together' => [
            "|{x2} a | b |{x3} c |\n| d |\n|{2} e |",
            self::body('<td rowspan="2">a</td><td>b</td><td rowspan="3">c</td>', '<td>d</td>', '<td colspan="2">e</td>'),
        ];
        yield 'column span under a row span in a later column' => [
            "| a |{x2} b |\n| c |\n|{2} d |",
            self::body('<td>a</td><td rowspan="2">b</td>', '<td>c</td>', '<td colspan="2">d</td>'),
        ];
        yield 'alignments under a row span in a later column' => [
            "||< A ||>{x2} B ||\n||< C ||\n| d | e |",
            '<table><thead><tr><th scope="col" style="text-align: left">A</th>'
                . '<th scope="col" style="text-align: right" rowspan="2">B</th></tr>'
                . '<tr><th scope="col" style="text-align: left">C</th></tr></thead>'
                . '<tbody><tr><td style="text-align: left">d</td><td style="text-align: right">e</td></tr></tbody></table>',
        ];

        yield 'blank line between tables' => ["| a |\n\n| b | c |", self::body('<td>a</td>') . self::body('<td>b</td><td>c</td>')];
        yield 'table after a definition' => ["; A\n: b\n| c |", '<dl><dt>A</dt><dd>b</dd></dl>' . self::body('<td>c</td>')];
        yield 'table after a short quote' => ["> a\n| b |", '<blockquote><p>a</p></blockquote>' . self::body('<td>b</td>')];
        yield 'comment between the rows in a block' => [
            "[table A]\n| b |\n[comment]\n\n[/comment]\n| c |\n[/table]",
            '<table><caption>A</caption><tbody><tr><td>b</td></tr><tr><td>c</td></tr></tbody></table>',
        ];
        yield 'link in a caption' => [
            "[table [a]:/b]\n| c |\n[/table]",
            '<table><caption><a href="/b">a</a></caption><tbody><tr><td>c</td></tr></tbody></table>',
        ];
        yield 'escaped delimiter at the start of a line' => ['\\| a |', '<p>| a |</p>'];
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
        yield 'empty braces' => ['|{} a |', 'invalid-span 1'];
        yield 'braces with a space' => ['|{ 2 } a |', 'invalid-span 1'];
        yield 'span without rows after the separator' => ['|{2x} a |', 'invalid-span 1'];
        yield 'code span in the braces' => ['|{`2`} a |', 'invalid-span 1'];
        yield 'number of ten digits' => ['|{1000000000} a |', 'invalid-span 1'];
        yield 'words in the braces after an alignment marker' => ['||>{a} A ||', 'invalid-span 1'];

        yield 'row spans in every column' => ['|{x2} a |{x2} b |', 'invalid-span 1'];
        yield 'row spans in every column with rows below' => ["|{x3} a |{x2} b |\n| c |", 'invalid-span 1'];
        yield 'row span that takes the last free place' => ["|{x3} a | b |\n|{x2} c |\n| d | e |", 'invalid-span 2'];
        yield 'column span over a filled place' => ["| a |{x2} b | c |\n|{2} d |", 'invalid-span 2'];
        yield 'column span over a filled place in a row that is too wide' => [
            "| a |{x2} b | c |\n|{3} d |",
            'uneven-table-row 2',
        ];
        yield 'first of several row spans past the end' => ["| a |{x3} b | c |\n|{x3} d | e |", 'invalid-span 1'];
        yield 'first of several row spans past the header' => [
            "||{x3} A || B || C ||\n||{x2} D || E ||\n| f |",
            'invalid-span 1',
        ];

        yield 'span and a tag in the same row' => ['|{0} a | [note] |', 'block-tag-mid-line 1'];
        yield 'width and a span in the same row' => ["| a |\n| b |{0} c |", 'invalid-span 2'];
        yield 'width and an unsafe address in the same row' => ["| a |\n| b | [c]:data:d |", 'uneven-table-row 2'];
        yield 'width and a reserved tag in the same row' => ["| a |\n| b | [video] |", 'uneven-table-row 2'];
        yield 'header span and a tag in the first other row' => ["||{x2} A || B ||\n| [note] | b |", 'block-tag-mid-line 2'];
        yield 'header span and a wrong width in the first other row' => ["||{x2} A || B ||\n| a | b |", 'invalid-span 1'];
        yield 'header span and another span in the first other row' => ["||{x2} A || B ||\n|{0} a |", 'invalid-span 1'];

        yield 'row span past the end and text with a tag' => ["|{x2} a | b |\nC [note]", 'block-tag-mid-line 2'];
        yield 'row span past the end and an unsafe address' => ["|{x2} a | b |\n[c]:data:d", 'invalid-span 1'];
        yield 'row span past the end and a reserved tag' => ["|{x2} a | b |\n[video]", 'invalid-span 1'];
        yield 'row span past the end and a wrong closing tag' => ["|{x2} a | b |\n[/note]", 'mismatched-tag 2'];
        yield 'row span past the end and a blank line' => ["|{x2} a | b |\n\n[note]", 'invalid-span 1'];
        yield 'row span past the end of an open block' => ["[table A]\n|{x2} a | b |", 'unclosed-block 1'];
        yield 'row span past the end of a block' => ["[table A]\n|{x2} a | b |\n[/table]", 'invalid-span 2'];
        yield 'row span and an open comment' => ["|{x2} a | b |\n[comment]", 'unclosed-block 2'];

        yield 'tag in a cell' => ['| [comment] |', 'block-tag-mid-line 1'];
        yield 'tag in a caption' => ['[table [note]]', 'block-tag-mid-line 1'];
        yield 'row in a definition' => ["[def A]\n| b |", 'invalid-nesting 2'];
        yield 'row with an error in a note' => ["[note]\n|{0} a |", 'invalid-nesting 2'];
        yield 'block without a caption in a note' => ["[note]\n[table]", 'invalid-nesting 2'];
        yield 'block in a block' => ["[table A]\n[table B]", 'invalid-nesting 2'];
        yield 'code in a block' => ["[table A]\n[code]", 'invalid-nesting 2'];
        yield 'list in a block' => ["[table A]\n| b |\n* c", 'invalid-nesting 3'];
        yield 'second table with an error' => ["[table A]\n| b |\n\n|{0} c |", 'invalid-nesting 4'];
        yield 'only a comment in a block' => ["[table A]\n[comment]\n[/comment]\n[/table]", 'table-without-rows 1'];
        yield 'block at the seventeenth level' => [str_repeat("[more A]\n", 16) . '[table B]', 'nesting-too-deep 17'];
        yield 'closing tag without a block' => ["| a |\n[/table]", 'mismatched-tag 2'];
        yield 'term before a table' => ["; A\n| b |", 'term-without-definition 1'];
        yield 'term before a row with an error' => ["; A\n|{0} b |", 'invalid-span 2'];
        yield 'table after the links' => ["[links]\na: /b\n[/links]\n| c |", 'links-block-misplaced 4'];
    }

    public function testTableWithoutCaptionIsNoLevel(): void
    {
        self::assertCount(1, (new OireMarkParser())->parse(
            str_repeat("[more A]\n", 16) . "| b |\n" . str_repeat("[/more]\n", 16),
        )->blocks);
    }

    /**
     * Only parses, because a long table takes much memory.
     *
     * @param Closure(int): string $write
     * @param string|null          $error The error that has to be found in proportional time too. With any other one,
     *                                    the test would measure only the rows before it
     */
    #[DataProvider('provideHostileText')]
    public function testTimeGrowsWithLength(Closure $write, ?string $error = null): void
    {
        self::assertSame($error, Reports::findError($write(1_000)));
        self::assertLessThan(Growth::LIMIT, Growth::measure(
            $write,
            static fn(string $text): ?string => Reports::catchError(static fn(): Document => (new OireMarkParser())->parse($text)),
            16_000,
        ));
    }

    /**
     * @return iterable<string, array{0: Closure(int): string, 1?: string}>
     */
    public static function provideHostileText(): iterable
    {
        yield 'delimiters' => [static fn(int $count): string => str_repeat('|', $count)];
        yield 'cells' => [static fn(int $count): string => str_repeat('| a ', $count)];
        yield 'rows' => [static fn(int $count): string => str_repeat("| a | b |\n", $count)];
        yield 'code spans that nothing closes' => [static fn(int $count): string => str_repeat('| ` `` ', $count)];
        yield 'braces that nothing closes' => [static fn(int $count): string => str_repeat('|{2 ', $count)];
        yield 'rows below many row spans' => [
            static fn(int $count): string => '| a ' . str_repeat('|{x99999} b ', $count) . str_repeat("\n| c |", $count),
            'invalid-span 1',
        ];
        yield 'row spans that end one after the other' => [
            static fn(int $count): string => '| a ' . implode('', array_map(
                static fn(int $rows): string => "|{x{$rows}} b ",
                range(2, $count + 1),
            )) . "\n| c |" . implode('', array_map(
                static fn(int $columns): string => "\n|{{$columns}} d |",
                range(2, $count + 1),
            )),
        ];
        yield 'alignments below many row spans' => [
            static fn(int $count): string => '||< A ' . str_repeat('||<{x99999} B ||>{x99999} C ', $count)
                . str_repeat("\n||> D", $count),
            'invalid-span 1',
        ];
        yield 'wide cells below many alignments' => [
            static fn(int $count): string => str_repeat('||< A ||> B ', $count)
                . str_repeat("\n| c |{" . ($count * 2 - 1) . '} d |', $count),
        ];
    }

    /**
     * Returns a table of ordinary rows.
     */
    private static function body(string ...$rows): string
    {
        return '<table><tbody><tr>' . implode('</tr><tr>', $rows) . '</tr></tbody></table>';
    }

    /**
     * Returns a table of one header row.
     */
    private static function head(string $cells): string
    {
        return "<table><thead><tr>{$cells}</tr></thead></table>";
    }

    private static function header(string $content): string
    {
        return "<th scope=\"col\">{$content}</th>";
    }
}
