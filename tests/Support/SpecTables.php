<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use UnexpectedValueException;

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
 * Reads tables and lists of the specification, to compare lists in the code with them.
 */
final class SpecTables
{
    private const string SPEC = __DIR__ . '/../../spec/specs/v1.0.0.md';

    /**
     * Reads the first table after a heading, without its header.
     *
     * @param string $heading The whole line of the heading
     *
     * @return non-empty-list<non-empty-list<string>> The cells of each row
     */
    public static function readRows(string $heading): array
    {
        $rows = [];

        foreach (self::readLinesAfter($heading) as $line) {
            if (str_starts_with($line, '|')) {
                $rows[] = array_map(trim(...), explode('|', mb_trim($line, '| ')));
            } elseif ($rows !== []) {
                break;
            }
        }

        // The first two rows are the header and the line below it.
        $rows = array_slice($rows, 2);

        return $rows !== []
            ? $rows
            : throw new UnexpectedValueException(sprintf('There is no table below "%s" in the spec.', $heading));
    }

    /**
     * Reads the first list after a heading.
     *
     * @param string $heading The whole line of the heading
     *
     * @return non-empty-list<string> The items without their markers
     */
    public static function readItems(string $heading): array
    {
        $items = [];

        foreach (self::readLinesAfter($heading) as $line) {
            if (str_starts_with($line, '- ')) {
                $items[] = mb_substr($line, 2);
            } elseif ($items !== []) {
                break;
            }
        }

        return $items !== []
            ? $items
            : throw new UnexpectedValueException(sprintf('There is no list below "%s" in the spec.', $heading));
    }

    /**
     * @return list<string>
     */
    private static function readLinesAfter(string $heading): array
    {
        $lines = explode("\n", CaseReader::readFile(self::SPEC));
        $start = array_search($heading, $lines, true);

        return $start !== false
            ? array_slice($lines, $start + 1)
            : throw new UnexpectedValueException(sprintf('The spec has no heading "%s".', $heading));
    }
}
