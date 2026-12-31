<?php

declare(strict_types=1);

namespace OireMark\Internal;

use Generator;
use OireMark\Exception\OireMarkException;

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
 * Splits a document into lines.
 *
 * @internal
 */
final class LineReader
{
    /**
     * Yields the lines without their line ends, by their numbers. LF, CR and CRLF each end a line. Blank lines at
     * the end of the document are left out, and so is whitespace at the end of its last line.
     *
     * The encoding of a line is checked when its turn comes, and not for the whole document in advance. So an
     * error on an earlier line is found first, as the spec asks (Section 22, "Errors").
     *
     * @throws OireMarkException If a line is not valid UTF-8
     *
     * @return Generator<int, string>
     */
    public static function read(string $input): Generator
    {
        $text = mb_rtrim(Decoder::removeByteOrderMark($input), " \t\r\n", '8bit');
        $length = mb_strlen($text, '8bit');
        $offset = 0;

        for ($number = 1; $offset < $length; ++$number) {
            $lineLength = strcspn($text, "\r\n", $offset);
            $line = mb_substr($text, $offset, $lineLength, '8bit');
            Decoder::checkLine($line, $number);

            yield $number => $line;

            $offset += $lineLength;
            $offset += mb_substr($text, $offset, 2, '8bit') === "\r\n" ? 2 : 1;
        }
    }
}
