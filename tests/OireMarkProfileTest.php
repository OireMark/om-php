<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\OireMarkFeature;
use OireMark\OireMarkProfile;
use OireMark\Tests\Support\SpecTables;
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
final class OireMarkProfileTest extends TestCase
{
    public function testProfilesHaveTheNamesTheSpecGivesThem(): void
    {
        self::assertSame(
            ['inline', 'basic', 'standard', 'full'],
            array_column(OireMarkProfile::cases(), 'value'),
        );
    }

    /**
     * The cases of OireMarkFeature follow the rows of the matrix, so row and case are matched by position.
     */
    public function testProfilesAllowTheFeaturesInTheMatrixOfTheSpec(): void
    {
        $rows = SpecTables::readRows('### Profile Feature Matrix');

        self::assertCount(count(OireMarkFeature::cases()), $rows);

        foreach (OireMarkProfile::cases() as $column => $profile) {
            $features = $profile->features();

            foreach (OireMarkFeature::cases() as $row => $feature) {
                self::assertSame(
                    $rows[$row][$column + 1] === '✓',
                    in_array($feature, $features, true),
                    sprintf('%s in the profile %s', $rows[$row][0], $profile->value),
                );
            }
        }
    }
}
