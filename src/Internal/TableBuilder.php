<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Node\CellAlignment;
use OireMark\Node\HeaderScope;
use OireMark\Node\Table;
use OireMark\Node\TableCell;
use OireMark\Node\TableRow;
use Override;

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
 * Collects the rows of one table.
 *
 * @internal
 */
final class TableBuilder implements LeafBuilder
{
    private const string WHITESPACE = " \t";

    /** @var list<TableRow> */
    private array $rows = [];
    private int $headerRows = 0;
    private readonly TableGrid $grid;
    private ?ColumnAlignments $alignments = null;

    public function __construct(private readonly int $line, private readonly InlineParser $inline)
    {
        $this->grid = new TableGrid();
    }

    /**
     * Adds a row. If there is an error, the table is not usable any more.
     *
     * @param string $text The row with its delimiters, trimmed at both ends
     */
    public function addRow(string $text, LineErrors $errors): void
    {
        $rawCells = RowSplitter::split($text);
        $isHeaderRow = $this->headerRows === count($this->rows)
            && array_all($rawCells, static fn(RawCell $cell): bool => $cell->isHeader);

        if ($isHeaderRow) {
            ++$this->headerRows;
        } elseif ($this->headerRows === count($this->rows)) {
            $this->checkRowSpans($errors, 'The row span reaches past the last header row.');
        }

        $markers = [];
        $spans = [];
        $contents = [];

        foreach ($rawCells as $cell) {
            [$markers[], $offset] = $isHeaderRow ? self::readAlignment($cell->text) : [null, 0];
            $span = new CellSpan();

            if ($cell->brace !== null && $cell->text[$offset] === '{') {
                $end = $cell->brace + 1;
                $span = CellSpan::read(mb_substr($cell->text, $offset, $end - $offset, '8bit'), $errors);
                $offset = $end;
            }

            $content = mb_ltrim(mb_substr($cell->text, $offset, null, '8bit'), self::WHITESPACE, '8bit');
            $contents[] = $this->inline->collect($errors, Escapes::trimEnd($content), endsLine: $cell->endsLine);
            $spans[] = $span;
        }

        $cells = [];

        foreach ($this->grid->placeRow($spans, $errors) as $index => $column) {
            $span = $spans[$index];
            $content = $contents[$index];
            $marker = $markers[$index];

            if ($marker !== null) {
                $this->alignments ??= new ColumnAlignments($this->grid->width());
                $this->alignments->set($column, $column + $span->columns, $marker);
            }

            $cells[] = new TableCell(
                $errors->line,
                $content,
                // An empty header cell heads nothing.
                match (true) {
                    !$rawCells[$index]->isHeader || $content === [] => null,
                    $isHeaderRow => HeaderScope::Column,
                    default => HeaderScope::Row,
                },
                $this->alignments?->at($column),
                $span->columns,
                $span->rows,
            );
        }

        $this->rows[] = new TableRow($errors->line, $cells);
    }

    /**
     * Reports a row span that needs more rows than there are.
     */
    public function checkRowSpans(
        LineErrors $errors,
        string $message = 'The row span reaches past the last row of the table.',
    ): void {
        $line = $this->grid->findUnfinishedCell();

        if ($line !== null) {
            $errors->add(ErrorId::InvalidSpan, $message, $line);
        }
    }

    #[Override]
    public function build(): Table
    {
        $errors = new LineErrors($this->line);
        $this->checkRowSpans($errors);
        $errors->throwFirst();

        return new Table($this->line, $this->rows, $this->headerRows);
    }

    /**
     * Reads the alignment marker at the start of a cell.
     *
     * @return array{CellAlignment|null, int} The alignment, if there is a marker, and the offset after it
     */
    private static function readAlignment(string $text): array
    {
        return match (true) {
            str_starts_with($text, '><') => [CellAlignment::Center, 2],
            str_starts_with($text, '<>') => [CellAlignment::Justify, 2],
            str_starts_with($text, '<') => [CellAlignment::Left, 1],
            str_starts_with($text, '>') => [CellAlignment::Right, 1],
            default => [null, 0],
        };
    }
}
