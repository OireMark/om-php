<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\Direction;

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
 * Derives the direction of text from its language code (Section 17 of the spec, "Text Direction").
 *
 * The lists are those of the spec and must not be extended here, so that every parser gives the same output.
 *
 * @internal
 */
final class TextDirection
{
    private const array RIGHT_TO_LEFT_SCRIPTS = [
        'adlm', 'arab', 'aran', 'hebr', 'mand', 'mend', 'nkoo', 'rohg', 'samr', 'syrc', 'thaa',
    ];
    private const array RIGHT_TO_LEFT_LANGUAGES = [
        'ar', 'arc', 'ary', 'arz', 'azb', 'ckb', 'dv', 'fa', 'glk', 'he', 'iw', 'ji', 'ks', 'lrc', 'mzn', 'nqo', 'pnb',
        'prs', 'ps', 'sd', 'syr', 'ug', 'ur', 'yi',
    ];

    public static function of(string $code): Direction
    {
        $subtags = explode('-', mb_strtolower($code, '8bit'));
        $script = self::findScript($subtags);
        $isRightToLeft = $script === null
            ? in_array($subtags[0], self::RIGHT_TO_LEFT_LANGUAGES, true)
            : in_array($script, self::RIGHT_TO_LEFT_SCRIPTS, true);

        return $isRightToLeft ? Direction::RightToLeft : Direction::LeftToRight;
    }

    /**
     * @param list<string> $subtags
     */
    private static function findScript(array $subtags): ?string
    {
        foreach ($subtags as $index => $subtag) {
            // After a single character, the subtags are extensions or private, and have other meanings.
            if (mb_strlen($subtag, '8bit') === 1) {
                return null;
            }

            if ($index > 0 && preg_match('/^[a-z]{4}$/D', $subtag) === 1) {
                return $subtag;
            }
        }

        return null;
    }
}
