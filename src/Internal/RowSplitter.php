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
 * Splits a row of a table into its cells (Section 11 of the spec, "Rows").
 *
 * Code spans are found in the whole row first, as in every line, so the delimiters in them do not count.
 *
 * @internal
 */
final class RowSplitter
{
    private const string SPECIAL = '\\`|}';

    /**
     * @param string $row A line that starts with a delimiter, trimmed at both ends
     *
     * @return non-empty-list<RawCell>
     */
    public static function split(string $row): array
    {
        $backticks = new BacktickRuns($row);
        $end = mb_strlen($row, '8bit');
        $offset = 0;
        $cells = [];

        do {
            $delimiter = strspn($row, '|', $offset, 2);
            $start = $offset + $delimiter;
            $brace = null;
            $offset = $start + strcspn($row, self::SPECIAL, $start);

            while ($offset < $end && $row[$offset] !== '|') {
                if ($row[$offset] === '}') {
                    $brace ??= $offset - $start;
                }

                $next = match ($row[$offset]) {
                    '\\' => min($offset + 2, $end),
                    '`' => $backticks->findEnd($offset),
                    default => $offset + 1,
                };
                $offset = $next + strcspn($row, self::SPECIAL, $next);
            }

            $text = mb_substr($row, $start, $offset - $start, '8bit');
            $cells[] = new RawCell($delimiter === 2, $text, $brace, $offset === $end);

            // A delimiter at the end of the row only closes the last cell.
        } while ($offset + strspn($row, '|', $offset, 2) < $end);

        return $cells;
    }
}
