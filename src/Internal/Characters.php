<?php

declare(strict_types=1);

namespace OireMark\Internal;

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
 * Finds and classifies single characters in valid UTF-8 by byte offsets.
 *
 * @internal
 */
final class Characters
{
    /**
     * A pattern for one character with the Unicode property White_Space. It works on bytes, for long texts in which
     * PCRE should not have to check the UTF-8 at every call.
     */
    public const string WHITESPACE = '(?:[\\x09-\\x0D\\x20]|\\xC2[\\x85\\xA0]|\\xE1\\x9A\\x80'
        . '|\\xE2\\x80[\\x80-\\x8A\\xA8\\xA9\\xAF]|\\xE2\\x81\\x9F|\\xE3\\x80\\x80)';

    /**
     * The same characters for use inside square brackets, in patterns with the option "u".
     *
     * Not \s: in PCRE it also matches U+180E, which has not been whitespace since Unicode 6.3.
     */
    public const string WHITESPACE_CLASS = '\\p{Z}\\x{9}-\\x{D}\\x{85}';

    /**
     * Returns the character that ends right before an offset, or an empty string at the start of the text.
     */
    public static function before(string $text, int $offset): string
    {
        $start = max(0, $offset - 1);

        // The bytes of a character after its first one are 10xxxxxx.
        while ($start > 0 && (ord($text[$start]) & 0xC0) === 0x80) {
            --$start;
        }

        return mb_substr($text, $start, $offset - $start, '8bit');
    }

    /**
     * Returns the character that starts at an offset, or an empty string at the end of the text.
     */
    public static function at(string $text, int $offset): string
    {
        if ($offset >= mb_strlen($text, '8bit')) {
            return '';
        }

        $firstByte = ord($text[$offset]);
        $length = match (true) {
            $firstByte < 0x80 => 1,
            $firstByte < 0xE0 => 2,
            $firstByte < 0xF0 => 3,
            default => 4,
        };

        return mb_substr($text, $offset, $length, '8bit');
    }

    /**
     * Tells whether a character has the Unicode property White_Space.
     */
    public static function isWhitespace(string $character): bool
    {
        return preg_match('/^[' . self::WHITESPACE_CLASS . ']/u', $character) === 1;
    }

    /**
     * Tells whether a text is empty or consists of characters with the Unicode property White_Space.
     */
    public static function isBlank(string $text): bool
    {
        return preg_match('/^[' . self::WHITESPACE_CLASS . ']*+$/Du', $text) === 1;
    }

    /**
     * Tells whether a character is a letter, a combining mark or a number in any script.
     */
    public static function isLetterOrDigit(string $character): bool
    {
        return preg_match('/^[\\p{L}\\p{M}\\p{N}]/u', $character) === 1;
    }
}
