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
    private const int MIN_FENCE_LENGTH = 3;

    /**
     * @param string $line A line outside code blocks and comments
     */
    public static function classify(int $number, string $line): Line
    {
        $text = mb_trim($line, self::WHITESPACE, '8bit');

        if ($text === '') {
            return new Line($number, LineKind::Blank, '', '');
        }

        $tagLine = self::readTagLine($number, $text);

        if ($tagLine !== null) {
            return $tagLine;
        }

        $fenceLength = strspn($text, '`');

        if ($fenceLength >= self::MIN_FENCE_LENGTH) {
            $fence = self::splitMarker($number, LineKind::Fence, $text, mb_substr($text, 0, $fenceLength, '8bit'));

            // With anything else after the backticks, the line is text that begins with a code span, for example.
            if (CodeLanguage::isValid($fence->text, 0, mb_strlen($fence->text, '8bit'))) {
                return $fence;
            }
        }

        if (preg_match('/^h[1-6]\\.(?=[ \\t])/', $text, $matches) === 1) {
            return self::splitMarker($number, LineKind::Heading, $text, $matches[0]);
        }

        if (preg_match('/^-{3,}+$/D', $text) === 1) {
            return new Line($number, LineKind::HorizontalRule, '', $text, $text);
        }

        $listMarker = ListMarker::find($text);

        if ($listMarker !== null) {
            return self::splitMarker($number, LineKind::ListItem, $text, $listMarker);
        }

        if (preg_match('/^[;:](?=[ \\t])/', $text, $matches) === 1) {
            $kind = $matches[0] === ';' ? LineKind::Term : LineKind::Definition;

            return self::splitMarker($number, $kind, $text, $matches[0]);
        }

        if ($text[0] === '|') {
            return new Line($number, LineKind::TableRow, $text, $text);
        }

        if (preg_match('/^>(?=[ \\t]|$)/D', $text) === 1) {
            return self::splitMarker($number, LineKind::ShortQuote, $text, '>');
        }

        return new Line($number, LineKind::Text, $text, $text);
    }

    /**
     * Tells whether a text begins like a heading, but without the space that would make it one.
     */
    public static function isHeadingWithoutSpace(string $text): bool
    {
        return preg_match('/^h[1-6]\\.(?![ \\t])/', $text) === 1;
    }

    /**
     * Reads the tag that a line consists of. Returns null if there is none, or if there is anything after it. Only a
     * quote can have an address after its tag. With any other tag, or with more text, that is a link.
     */
    private static function readTagLine(int $number, string $text): ?Line
    {
        if ($text[0] !== '[' || (!str_ends_with($text, ']') && !str_starts_with($text, '[quote'))) {
            return null;
        }

        $end = mb_strlen($text, '8bit');
        $brackets = new BracketPairs($text, new BacktickRuns($text));
        $closing = $brackets->closing(0);
        $tag = $closing === null ? null : TagReader::read($text, 0, $closing);

        if ($closing === null || $tag === null) {
            return null;
        }

        if ($closing < $end - 1) {
            $start = $brackets->addressStart(0);

            if ($tag->name !== TagName::Quote || $tag->isClosing || $start === null || $brackets->addressEnd(0) !== $end) {
                return null;
            }

            $tag = $tag->withAddress(mb_substr($text, $start, null, '8bit'));
        }

        $argument = mb_substr($text, $tag->argumentOffset, $closing - $tag->argumentOffset, '8bit');

        return new Line($number, $tag, $argument, $text);
    }

    /**
     * Takes a marker off a line, with all spaces and tabs after it.
     */
    private static function splitMarker(int $number, LineKind $kind, string $text, string $marker): Line
    {
        $rest = mb_substr($text, mb_strlen($marker, '8bit'), null, '8bit');

        return new Line($number, $kind, mb_ltrim($rest, self::WHITESPACE, '8bit'), $text, $marker);
    }
}
