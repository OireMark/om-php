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
 * Answers questions about backslashes in text that is not parsed yet.
 *
 * @internal
 */
final class Escapes
{
    /**
     * Tells whether the character at an offset is escaped: whether an odd number of backslashes precedes it.
     */
    public static function isEscaped(string $text, int $offset): bool
    {
        $start = $offset;

        while ($start > 0 && $text[$start - 1] === '\\') {
            --$start;
        }

        return ($offset - $start) % 2 === 1;
    }

    /**
     * Removes spaces and tabs at the end of a text, but not an escaped space, which is part of the text.
     */
    public static function trimEnd(string $text): string
    {
        $trimmed = mb_rtrim($text, " \t", '8bit');
        $end = mb_strlen($trimmed, '8bit');

        return mb_substr($text, $end, 1, '8bit') === ' ' && self::isEscaped($text, $end) ? $trimmed . ' ' : $trimmed;
    }
}
