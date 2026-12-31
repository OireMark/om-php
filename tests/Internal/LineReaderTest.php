<?php

declare(strict_types=1);

namespace OireMark\Tests\Internal;

use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Internal\LineReader;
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

final class LineReaderTest extends TestCase
{
    /**
     * @param array<int, string> $expected
     */
    #[DataProvider('provideDocuments')]
    public function testReadsLines(string $input, array $expected): void
    {
        self::assertSame($expected, iterator_to_array(LineReader::read($input)));
    }

    /**
     * @return iterable<string, array{string, array<int, string>}>
     */
    public static function provideDocuments(): iterable
    {
        yield 'nothing' => ['', []];
        yield 'only blank lines' => ["\n \r\n\t\r", []];
        yield 'all line ends' => ["a\nb\rc\r\nd", [1 => 'a', 'b', 'c', 'd']];
        yield 'LF and CR are two line ends' => ["a\n\rb", [1 => 'a', '', 'b']];
        yield 'blank lines and indentation inside' => ["\n  a \n \n b", [1 => '', '  a ', ' ', ' b']];
        yield 'blank lines at the end' => ["a\n\n \n", [1 => 'a']];
        yield 'characters of several bytes' => ["\u{439}\n\u{1F4DD}", [1 => "\u{439}", "\u{1F4DD}"]];
        yield 'only the first byte order mark is removed' => ["\u{FEFF}\u{FEFF}a", [1 => "\u{FEFF}a"]];
        yield 'a no-break space at the end is text' => ["a\u{A0}\n\u{A0}", [1 => "a\u{A0}", "\u{A0}"]];
    }

    #[DataProvider('provideInvalidDocuments')]
    public function testReportsLineOfFirstInvalidByte(string $input, int $line): void
    {
        try {
            iterator_to_array(LineReader::read($input));
            self::fail('There was no exception.');
        } catch (OireMarkException $exception) {
            self::assertSame(ErrorId::InvalidUtf8, $exception->id);
            self::assertSame($line, $exception->documentLine);
        }
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideInvalidDocuments(): iterable
    {
        yield 'after LF' => ["a\n\n\xFF\n\xFF", 3];
        yield 'after CR' => ["a\r\r\xFF", 3];
        yield 'after CRLF' => ["a\r\n\r\n\xFF", 3];
        yield 'character cut off by a line end' => ["a\n\xE2\x82\n\xAC", 2];
        yield 'character cut off by the end' => ["a\n\xD0", 2];
        yield 'after a byte order mark' => ["\u{FEFF}\xFF", 1];
        yield 'above U+10FFFF' => ["\xF4\x90\x80\x80", 1];
    }

    public function testEarlierLinesAreReadBeforeAnInvalidOne(): void
    {
        $lines = LineReader::read("a\n\xFF");

        self::assertSame('a', $lines->current());

        $this->expectException(OireMarkException::class);
        $lines->next();
    }
}
