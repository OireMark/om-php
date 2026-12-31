<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\CellAlignment;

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
 * The alignments of the columns of one table. A later one replaces an earlier one in the columns it covers.
 *
 * This is a segment tree: the last nodes stand for one column each, and any other node n for the columns of the nodes
 * 2n and 2n + 1. A range of columns is written to the few nodes that make it up, and a column is read from its own node
 * and all above it, where the latest value wins. So neither takes a step for every column, however wide the table is.
 * Only nodes with a value are kept.
 *
 * @internal
 */
final class ColumnAlignments
{
    /** @var list<CellAlignment> In the order in which they were set */
    private array $alignments = [];

    /** @var array<int, int> The indexes of the alignments, by the nodes of the tree */
    private array $nodes = [];

    /**
     * @param int $width The number of columns
     */
    public function __construct(private readonly int $width) {}

    /**
     * @param int $start The first column
     * @param int $end   The column after the last one
     */
    public function set(int $start, int $end, CellAlignment $alignment): void
    {
        $index = count($this->alignments);
        $this->alignments[] = $alignment;
        $left = $start + $this->width;
        $right = $end + $this->width;

        while ($left < $right) {
            if ($left % 2 === 1) {
                $this->nodes[$left++] = $index;
            }

            if ($right % 2 === 1) {
                $this->nodes[--$right] = $index;
            }

            $left >>= 1;
            $right >>= 1;
        }
    }

    public function at(int $column): ?CellAlignment
    {
        if ($this->alignments === []) {
            return null;
        }

        $latest = -1;

        for ($node = $column + $this->width; $node > 0; $node >>= 1) {
            $latest = max($latest, $this->nodes[$node] ?? -1);
        }

        return $this->alignments[$latest] ?? null;
    }
}
