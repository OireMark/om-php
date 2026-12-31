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
 * Finds the end of an address after the colon of a link, an image or a quote (Section 7 of the spec, "Where a URL
 * Ends" and "Named Addresses").
 *
 * @internal
 */
final readonly class UrlReader
{
    /** A name that can stand for an address. References to notes are no names. */
    public const string NAME = '(?!(?:fn|en)[0-9]++(?![a-z0-9-]))[a-z0-9-]++';

    /** See BracketPairs for the option. */
    private const string NAME_IN_BRACKETS = '~(*NO_START_OPT)\\G\\[' . self::NAME . '\\]~';
    private const string FOOTNOTE_REFERENCE = '~(*NO_START_OPT)\\G\\[fn[0-9]++\\]~';

    /** What can end an address: whitespace, a code span or a bracket. */
    private const string STOP = '~' . Characters::WHITESPACE . '|`++|[\\[\\]]~';

    /** The characters that belong to the sentence or its formatting if they end an address. */
    private const string TRAILING = '.,;:!?\'"*_-+~^=';

    public function __construct(private string $text, private BacktickRuns $backticks) {}

    /**
     * Returns the offset after the address that starts at an offset. If there is none, that is the same offset.
     *
     * @param bool $isInBrackets     Whether a bracket is open around the link, so that its partner ends the address
     * @param bool $isInLanguageSpan Whether a [/lang] ends the address
     */
    public function findEnd(int $start, bool $isInBrackets, bool $isInLanguageSpan): int
    {
        if (($this->text[$start] ?? '') === '[') {
            preg_match(self::NAME_IN_BRACKETS, $this->text, $matches, 0, $start);

            return $start + mb_strlen($matches[0] ?? '', '8bit');
        }

        return $this->stripEnd($start, $this->findStop($start, $isInBrackets, $isInLanguageSpan));
    }

    private function findStop(int $start, bool $isInBrackets, bool $isInLanguageSpan): int
    {
        $offset = $start;
        $depth = 0;

        while (preg_match(self::STOP, $this->text, $matches, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$found, $position] = $matches[0];
            $offset = $position + mb_strlen($found, '8bit');

            if ($found === '[') {
                if (
                    preg_match(self::FOOTNOTE_REFERENCE, $this->text, $reference, 0, $position) === 1
                    || ($isInLanguageSpan && substr_compare($this->text, '[/lang]', $position, 7) === 0)
                ) {
                    return $position;
                }

                ++$depth;
            } elseif ($found === ']') {
                if ($depth === 0 && $isInBrackets) {
                    return $position;
                }

                $depth = max(0, $depth - 1);
            } elseif ($found[0] !== '`' || $this->backticks->find($offset - $position, $offset) !== null) {
                return $position;
            }
        }

        return mb_strlen($this->text, '8bit');
    }

    private function stripEnd(int $start, int $end): int
    {
        $unmatched = null;

        while ($end > $start) {
            $last = $this->text[$end - 1];

            if ($last === ')') {
                $unmatched ??= $this->findUnmatchedParentheses($start, $end);

                if (!isset($unmatched[$end - 1])) {
                    break;
                }
            } elseif (!str_contains(self::TRAILING, $last)) {
                break;
            }

            --$end;
        }

        return $end;
    }

    /**
     * @return array<int, true> The offsets of the closing parentheses without an opening one before them
     */
    private function findUnmatchedParentheses(int $start, int $end): array
    {
        $unmatched = [];
        $depth = 0;

        for ($offset = $start; $offset < $end; ++$offset) {
            $offset += strcspn($this->text, '()', $offset, $end - $offset);

            if ($offset >= $end) {
                break;
            }

            if ($this->text[$offset] === '(') {
                ++$depth;
            } elseif ($depth > 0) {
                --$depth;
            } else {
                $unmatched[$offset] = true;
            }
        }

        return $unmatched;
    }
}
