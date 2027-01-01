<?php

declare(strict_types=1);

namespace OireMark\Internal;

use LogicException;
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
 * Places the cells of one table on a grid, and checks that every row is as wide as the first one (Section 11 of the
 * spec, "Cell Spans").
 *
 * The grid does not keep a counter for each column, because a few characters can make a table of a billion columns,
 * and a row of one cell would take as long as the widest one. It keeps only the ranges of columns that are free in the
 * next row. A row has to fill them all, so it has at least as many cells as there are ranges.
 *
 * @internal
 */
final class TableGrid
{
    private int $row = 0;
    private int $width = 0;

    /** @var list<array{int, int}> The columns that are free in the next row, from the first to the one after the last */
    private array $free = [];
    private int $freeWidth = 0;

    /**
     * The cells that reach the next row or end in the current one, by their last rows and their first columns. Each has
     * the column after its last one, and its line.
     *
     * @var array<int, array<int, array{int, int}>>
     */
    private array $cells = [];

    /**
     * Places the cells of the next row, and reports it if they do not fit.
     *
     * @param non-empty-list<CellSpan> $spans The spans of the cells that are written in the row
     *
     * @return list<int> The first column of each cell. If there is an error, the result has no meaning
     */
    public function placeRow(array $spans, LineErrors $errors): array
    {
        $width = array_sum(array_map(static fn(CellSpan $span): int => $span->columns, $spans));

        if ($this->row === 0) {
            $this->free = [[0, $width]];
            $this->freeWidth = $width;
            $this->width = $width;
        }

        if ($width !== $this->freeWidth) {
            $errors->add(ErrorId::UnevenTableRow, sprintf(
                'The cells of this row cover %d columns, but %d are free in it.',
                $width,
                $this->freeWidth,
            ));

            return [];
        }

        $columns = [];
        $range = 0;
        [$column, $end] = $this->free[0] ?? throw new LogicException('No column is free in the row.');

        foreach ($spans as $span) {
            if ($column === $end) {
                [$column, $end] = $this->free[++$range] ?? throw new LogicException('No column is left for the cell.');
            }

            $next = $column + $span->columns;

            if ($next > $end) {
                $errors->add(ErrorId::InvalidSpan, 'A cell from a row above is in the way of this column span.');

                return [];
            }

            $columns[] = $column;
            $this->cells[$this->row + $span->rows - 1][$column] = [$next, $errors->line];
            $column = $next;
        }

        $this->endRow($errors);

        return $columns;
    }

    /**
     * Returns the number of columns, as soon as there is a row.
     */
    public function width(): int
    {
        return $this->width;
    }

    /**
     * Returns the line of the first cell that reaches past the last row, or null if there is none.
     */
    public function findUnfinishedCell(): ?int
    {
        $lines = [];

        foreach ($this->cells as $cells) {
            foreach ($cells as [, $line]) {
                $lines[] = $line;
            }
        }

        return $lines === [] ? null : min($lines);
    }

    /**
     * Frees the columns of the cells that end in this row. All others are filled in the next one.
     */
    private function endRow(LineErrors $errors): void
    {
        $ended = $this->cells[$this->row] ?? [];
        unset($this->cells[$this->row]);
        ksort($ended);

        $this->free = [];
        $this->freeWidth = 0;
        $start = 0;
        $end = 0;

        foreach ($ended as $column => [$next]) {
            if ($column !== $end) {
                $this->addFree($start, $end);
                $start = $column;
            }

            $end = $next;
        }

        $this->addFree($start, $end);
        ++$this->row;

        if ($this->free === []) {
            $errors->add(ErrorId::InvalidSpan, 'The row spans leave no place for a cell in the next row.');
        }
    }

    private function addFree(int $start, int $end): void
    {
        if ($start < $end) {
            $this->free[] = [$start, $end];
            $this->freeWidth += $end - $start;
        }
    }
}
