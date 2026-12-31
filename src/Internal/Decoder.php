<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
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
 * Makes sure that the bytes of a document are UTF-8.
 *
 * @internal
 */
final class Decoder
{
    private const string BYTE_ORDER_MARK = "\u{FEFF}";

    /**
     * Removes the byte order mark at the start of a document. Anywhere else, U+FEFF is an ordinary character.
     */
    public static function removeByteOrderMark(string $input): string
    {
        return str_starts_with($input, self::BYTE_ORDER_MARK)
            ? mb_substr($input, mb_strlen(self::BYTE_ORDER_MARK, '8bit'), null, '8bit')
            : $input;
    }

    /**
     * Checks one line. No character of several bytes contains the byte of a line end, so the document is valid
     * if each of its lines is.
     *
     * @throws OireMarkException
     */
    public static function checkLine(string $line, int $number): void
    {
        if (!mb_check_encoding($line, 'UTF-8')) {
            throw new OireMarkException(ErrorId::InvalidUtf8, $number, 'The text is not valid UTF-8.');
        }
    }
}
