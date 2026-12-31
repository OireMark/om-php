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
 * Finds the pairs of square brackets in a line. Escaped brackets and those in code spans do not count.
 *
 * All pairs are found in one pass, so that a line of many opening brackets does not take a search for each.
 *
 * @internal
 */
final readonly class BracketPairs
{
    /** @var array<int, int> The offsets of the closing brackets by those of the opening ones */
    private array $closings;

    public function __construct(string $text, BacktickRuns $backticks)
    {
        $closings = [];
        $open = [];
        $end = mb_strlen($text, '8bit');
        $offset = strcspn($text, '\\`[]');

        while ($offset < $end) {
            $length = 1;

            if ($text[$offset] === '\\') {
                // The next character may be escaped. If it is not, it is none of those that matter here.
                $length = 2;
            } elseif ($text[$offset] === '`') {
                $length = strspn($text, '`', $offset);
                $closing = $backticks->find($length, $offset + $length);
                $length += $closing === null ? 0 : $closing - $offset;
            } elseif ($text[$offset] === '[') {
                $open[] = $offset;
            } else {
                $opening = array_pop($open);

                if ($opening !== null) {
                    $closings[$opening] = $offset;
                }
            }

            $offset += $length;
            $offset += $offset < $end ? strcspn($text, '\\`[]', $offset) : 0;
        }

        $this->closings = $closings;
    }

    /**
     * Returns the offset of the bracket that closes the one at an offset, or null.
     */
    public function closing(int $opening): ?int
    {
        return $this->closings[$opening] ?? null;
    }
}
