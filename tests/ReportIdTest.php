<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\ErrorId;
use OireMark\Internal\TagName;
use OireMark\Tests\Support\Reports;
use OireMark\Tests\Support\SpecTables;
use OireMark\WarningId;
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
 * Compares the IDs of errors and warnings with the tables in Section 22 of the spec, and the reserved tags with its list
 * of them. The order of the errors counts too: it decides which of two errors on the same line is reported.
 */
final class ReportIdTest extends TestCase
{
    public function testErrorsAreThoseOfTheSpec(): void
    {
        self::assertSame(self::readIds('### Errors'), array_column(ErrorId::cases(), 'value'));
    }

    public function testWarningsAreThoseOfTheSpec(): void
    {
        self::assertSame(self::readIds('### Warnings (Non-Fatal)'), array_column(WarningId::cases(), 'value'));
    }

    public function testReservedTagsAreThoseOfTheSpec(): void
    {
        $names = [];

        foreach (SpecTables::readItems('## Reserved for Future Versions') as $item) {
            // The tags stand before the dash. What they are for can name others.
            [$tags] = explode(' — ', $item);
            preg_match_all('/\\[([a-z]+)/', $tags, $matches);
            $names = [...$names, ...$matches[1] ?? []];
        }

        $names = array_values(array_unique($names));
        self::assertEqualsCanonicalizing($names, array_column(
            array_filter(TagName::cases(), static fn(TagName $name): bool => $name->isReserved()),
            'value',
        ));

        foreach ($names as $name) {
            self::assertSame('reserved-tag 1', Reports::findError("[{$name}]"), $name);
        }
    }

    /**
     * @return list<string>
     */
    private static function readIds(string $heading): array
    {
        return array_map(static fn(array $row): string => mb_trim($row[0], '`'), SpecTables::readRows($heading));
    }
}
