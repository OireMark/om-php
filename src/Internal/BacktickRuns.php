<?php

declare(strict_types=1);

namespace OireMark\Internal;

use Generator;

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
 * Finds the runs of backticks that close code spans.
 *
 * @internal
 */
final readonly class BacktickRuns
{
    /** @var array<int, int> The offset of the last run of each length */
    private array $lastRuns;

    public function __construct(private string $text)
    {
        $lastRuns = [];

        foreach (self::read($text, 0) as $offset => $length) {
            $lastRuns[$length] = $offset;
        }

        $this->lastRuns = $lastRuns;
    }

    /**
     * Returns the offset of the first run of exactly this length at or after an offset, or null.
     *
     * The text is searched only if there is such a run. The caller goes on after it, so all searches together
     * read the text once, however many runs have no partner.
     */
    public function find(int $length, int $from): ?int
    {
        if (($this->lastRuns[$length] ?? -1) < $from) {
            return null;
        }

        foreach (self::read($this->text, $from) as $offset => $runLength) {
            if ($runLength === $length) {
                return $offset;
            }
        }

        return null;
    }

    /**
     * Returns the offset after the code span that starts at an offset, or after the backticks if nothing closes them.
     */
    public function findEnd(int $offset): int
    {
        $length = strspn($this->text, '`', $offset);

        return ($this->find($length, $offset + $length) ?? $offset) + $length;
    }

    /**
     * @return Generator<int, int> The lengths of the runs by their offsets
     */
    private static function read(string $text, int $from): Generator
    {
        $end = mb_strlen($text, '8bit');
        $offset = $from + strcspn($text, '`', $from);

        while ($offset < $end) {
            $length = strspn($text, '`', $offset);

            yield $offset => $length;

            $offset += $length;
            $offset += strcspn($text, '`', $offset);
        }
    }
}
