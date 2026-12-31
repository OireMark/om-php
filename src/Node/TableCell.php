<?php

declare(strict_types=1);

namespace OireMark\Node;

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
 * A cell of a table.
 *
 * @psalm-api
 */
final readonly class TableCell implements Node
{
    /**
     * @param list<InlineNode>   $content
     * @param HeaderScope|null   $scope     What the cell is the header of. Null for a data cell, which an empty header
     *                                      cell is too
     * @param CellAlignment|null $alignment The alignment of the column, if the document sets one
     */
    public function __construct(
        public int $line,
        public array $content,
        public ?HeaderScope $scope = null,
        public ?CellAlignment $alignment = null,
        public int $columnSpan = 1,
        public int $rowSpan = 1,
    ) {}
}
