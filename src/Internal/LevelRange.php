<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;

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
 * The levels of headings that a table of contents lists, as in [toc 2-4] (Section 18 of the spec, "With Level Range").
 *
 * @internal
 */
final readonly class LevelRange
{
    private function __construct(
        public int $first,
        public int $last,
    ) {}

    /**
     * Takes a range off the front of what follows the name of the tag.
     *
     * A first word of digits and one hyphen is always meant as a range, so it is an error if it is none. Any other word
     * begins the title.
     *
     * @param string $text Trimmed at both ends
     *
     * @return array{self|null, string} The range, or null if there is no valid one, and the title
     */
    public static function split(string $text, LineErrors $errors): array
    {
        $length = strcspn($text, " \t");
        $word = mb_substr($text, 0, $length, '8bit');

        if ($word === '-' || preg_match('/^[0-9]*+-[0-9]*+$/D', $word) !== 1) {
            return [null, $text];
        }

        $title = mb_ltrim(mb_substr($text, $length, null, '8bit'), " \t", '8bit');

        if (preg_match('/^0*+([1-6])-0*+([1-6])$/D', $word, $matches) !== 1 || $matches[1] > $matches[2]) {
            $errors->add(
                ErrorId::InvalidTocRange,
                'The range of a table of contents must be two levels from 1 to 6, the higher one first, as in [toc 2-4].',
            );

            return [null, $title];
        }

        return [new self((int) $matches[1], (int) $matches[2]), $title];
    }
}
