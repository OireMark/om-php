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
 * Tells what kind of block a line belongs to, by its beginning alone.
 *
 * The tests run in the order of the table "Line Classification" in the parser guide, and the first match wins.
 *
 * @internal
 */
final class LineClassifier
{
    private const string WHITESPACE = " \t";

    /**
     * @param string $line A line outside code blocks and comments
     */
    public static function classify(int $number, string $line): Line
    {
        $text = mb_trim($line, self::WHITESPACE, '8bit');

        if ($text === '') {
            return new Line($number, LineKind::Blank, '');
        }

        if (preg_match('/^h[1-6]\\.(?=[ \\t])/', $text, $matches) === 1) {
            return self::splitMarker($number, LineKind::Heading, $text, $matches[0]);
        }

        return new Line($number, LineKind::Text, $text);
    }

    /**
     * Tells whether a text begins like a heading, but without the space that would make it one.
     */
    public static function isHeadingWithoutSpace(string $text): bool
    {
        return preg_match('/^h[1-6]\\.(?![ \\t])/', $text) === 1;
    }

    /**
     * Takes a marker off a line, with all spaces and tabs after it.
     */
    private static function splitMarker(int $number, LineKind $kind, string $text, string $marker): Line
    {
        $rest = mb_substr($text, mb_strlen($marker, '8bit'), null, '8bit');

        return new Line($number, $kind, mb_ltrim($rest, self::WHITESPACE, '8bit'), $marker);
    }
}
