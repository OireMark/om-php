<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use OireMark\OireMarkProfile;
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
final class CaseReaderTest extends TestCase
{
    public function testReadsTextInputAndHtml(): void
    {
        $cases = CaseReader::read(
            <<<'OM'
                [meta]
                lang: en
                [/meta]

                h1. Title

                h2. Section

                h3. First case {#first-case}
                An explanation: with a colon.
                [code om]
                h3. Not a case {#inside}

                  ; profile
                [/code]
                [code html]
                <p>a</p>
                <p>b</p>
                [/code]

                h2. Another section

                h3. Second case {#second-case}
                [code om]
                [/code]
                [code html]
                [/code]

                OM,
            'file.om',
        );

        self::assertCount(2, $cases);
        self::assertSame(['first-case', 'second-case'], array_column($cases, 'id'));
        self::assertSame(['file.om:9', 'file.om:23'], array_column($cases, 'location'));
        self::assertSame(["h3. Not a case {#inside}\n\n  ; profile", ''], array_column($cases, 'input'));
        self::assertSame(
            ["<p>a</p>\n<p>b</p>", ''],
            array_map(static fn(ConformanceCase $case): ?string => $case->expected->html, $cases),
        );
        self::assertNull($cases[0]->expected->error);
        self::assertSame([], $cases[0]->expected->warnings);
        self::assertSame(OireMarkProfile::Full, $cases[0]->profile);
        self::assertNull($cases[0]->backLinkSymbol);
        self::assertNull($cases[0]->taskLabel);
    }

    public function testReadsHexadecimalInputAndError(): void
    {
        $case = self::readOne("[code hex]\nEF bb BF\n0D 0A  FF\n[/code]\n[code error]\ninvalid-utf8 2\n[/code]");

        self::assertSame("\xEF\xBB\xBF\r\n\xFF", $case->input);
        self::assertSame('invalid-utf8 2', $case->expected->error);
        self::assertNull($case->expected->html);
    }

    public function testReadsOptions(): void
    {
        $case = self::readOne(
            "; profile\n: basic\n; backlink\n: ↑\n; task-label\n: All done\n"
            . "[code om]\na\n[/code]\n[code html]\n<p>a</p>\n[/code]",
        );

        self::assertSame(OireMarkProfile::Basic, $case->profile);
        self::assertSame('↑', $case->backLinkSymbol);
        self::assertSame('All done', $case->taskLabel);
    }

    public function testOptionsAreNotCarriedOverToTheNextCase(): void
    {
        $blocks = "[code om]\na\n[/code]\n[code html]\n<p>a</p>\n[/code]\n";
        $cases = CaseReader::read("h3. A {#a}\n; profile\n: inline\n{$blocks}h3. B {#b}\n{$blocks}", 'file.om');

        self::assertSame(
            [OireMarkProfile::Inline, OireMarkProfile::Full],
            array_column($cases, 'profile'),
        );
    }

    public function testReadsWarnings(): void
    {
        $case = self::readOne(
            "[code om]\na\n[/code]\n[code html]\n<p>a</p>\n[/code]\n[code warnings]\nlink-unused 4\nlink-undefined 1\n[/code]",
        );

        self::assertSame(['link-unused 4', 'link-undefined 1'], $case->expected->warnings);
    }

    public function testFenceEndsAtAFenceOfAtLeastItsLength(): void
    {
        $case = self::readOne("````om\n[code]\n[/code]\n```\n````om\n`````\n```html\n<pre></pre>\n```");

        self::assertSame("[code]\n[/code]\n```\n````om", $case->input);
        self::assertSame('<pre></pre>', $case->expected->html);
    }

    #[DataProvider('provideMalformedCases')]
    public function testMalformedCaseIsAnException(string $text, string $message): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains($message);

        CaseReader::read($text, 'file.om');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMalformedCases(): iterable
    {
        $heading = "h3. Case {#case}\n";
        $input = "[code om]\na\n[/code]\n";
        $html = "[code html]\n<p>a</p>\n[/code]\n";

        yield 'no blocks' => [$heading, 'no input or no expected result'];
        yield 'no expected result' => [$heading . $input, 'no input or no expected result'];
        yield 'no result before the next case' => [$heading . $input . "h3. B {#b}\n" . $input . $html, 'file.om:1:'];
        yield 'no input' => [$heading . $html, 'a "html" block cannot stand here'];
        yield 'two inputs' => [$heading . $input . $input . $html, 'a "om" block cannot stand here'];
        yield 'HTML and an error' => [$heading . $input . $html . "[code error]\na 1\n[/code]", 'a "error" block cannot'];
        yield 'unknown block' => [$heading . "[code php]\na\n[/code]\n" . $input . $html, 'a "php" block cannot'];
        yield 'block without a kind' => [$heading . "[code]\na\n[/code]\n" . $input . $html, 'a "" block cannot'];
        yield 'block without a case' => [$input . $heading . $input . $html, 'file.om:1: the block belongs to no case'];
        yield 'heading without an ID' => [$heading . $input . $html . "h3. B\n" . $input . $html, 'cannot stand here'];
        yield 'bad ID' => ["h3. Case {#A b}\n" . $input . $html, 'not a case ID'];
        yield 'unclosed block' => [$heading . "[code om]\na\n", 'file.om:2: the block is never closed'];
        yield 'unclosed fence' => [$heading . "````om\na\n```\n", 'file.om:2: the block is never closed'];
        yield 'unknown option' => [$heading . "; color\n: red\n" . $input . $html, 'the option "color"'];
        yield 'repeated option' => [$heading . "; profile\n: basic\n; profile\n: full\n" . $input . $html, 'repeated'];
        yield 'option after the input' => [$heading . $input . "; profile\n: basic\n" . $html, 'after the input'];
        yield 'option without a value' => [$heading . "; profile\n" . $input . $html, 'has no value'];
        yield 'unknown profile' => [$heading . "; profile\n: huge\n" . $input . $html, 'unknown profile'];
        yield 'bad hexadecimal byte' => [$heading . "[code hex]\n61 6\n[/code]\n" . $html, 'hexadecimal'];
        yield 'error without a line' => [$heading . $input . "[code error]\nunclosed-block\n[/code]", 'not an ID and a line'];
        yield 'two errors' => [$heading . $input . "[code error]\na 1\nb 2\n[/code]", 'not an ID and a line'];
        yield 'empty warnings' => [$heading . $input . $html . "[code warnings]\n[/code]", 'not an ID and a line'];
    }

    public function testDirectoryWithoutCasesIsAnException(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('git submodule update --init');

        CaseReader::readDirectory(__DIR__);
    }

    private static function readOne(string $body): ConformanceCase
    {
        $cases = CaseReader::read("h3. Case {#case}\n" . $body, 'file.om');
        self::assertCount(1, $cases);

        return $cases[0];
    }
}
