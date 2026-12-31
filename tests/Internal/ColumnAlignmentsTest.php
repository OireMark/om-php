<?php

declare(strict_types=1);

namespace OireMark\Tests\Internal;

use OireMark\Internal\ColumnAlignments;
use OireMark\Node\CellAlignment;
use PHPUnit\Framework\TestCase;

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
 * Compares the alignments with a plain list that has a value for every column.
 */
final class ColumnAlignmentsTest extends TestCase
{
    public function testLatestAlignmentWinsInTablesOfAnyWidth(): void
    {
        $cases = CellAlignment::cases();

        for ($width = 1; $width <= 13; ++$width) {
            $alignments = new ColumnAlignments($width);
            $expected = array_fill(0, $width, null);
            self::assertSame($expected, array_map($alignments->at(...), range(0, $width - 1)));

            // The steps have no common divisor with most widths, so the ranges come in a mixed order.
            for ($i = 0; $i < 60; ++$i) {
                $start = ($i * 7) % $width;
                $end = $start + 1 + ($i * 5) % ($width - $start);
                $alignment = $cases[$i % count($cases)];
                $alignments->set($start, $end, $alignment);

                for ($column = $start; $column < $end; ++$column) {
                    $expected[$column] = $alignment;
                }

                self::assertSame($expected, array_map($alignments->at(...), range(0, $width - 1)), "width {$width}, step {$i}");
            }
        }
    }
}
