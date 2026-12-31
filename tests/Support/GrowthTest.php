<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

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
 * Makes sure that the speed tests of the parser would find a slow one.
 */
final class GrowthTest extends TestCase
{
    public function testProportionalTimeIsWithinLimit(): void
    {
        self::assertLessThan(Growth::LIMIT, Growth::measure(self::write(...), static function(string $text): void {
            $length = mb_strlen($text, '8bit');
            $passed = 0;

            for ($i = 0; $i < $length; ++$i) {
                $passed += strcspn($text, 'b', $i, 1);
            }

            self::assertGreaterThanOrEqual($length, $passed);
        }, 16_000));
    }

    /**
     * Looks through the rest of the text at each part of it. This is the usual way for a parser to become slow, and it
     * is hard to notice, because each search is fast.
     */
    public function testTimeThatGrowsWithSquareExceedsLimit(): void
    {
        self::assertGreaterThan(Growth::LIMIT, Growth::measure(self::write(...), static function(string $text): void {
            $length = mb_strlen($text, '8bit');
            $passed = 0;

            for ($i = 0; $i < $length; $i += 2) {
                $passed += strcspn($text, 'b', $i);
            }

            self::assertGreaterThanOrEqual($length, $passed);
        }, 16_000));
    }

    private static function write(int $count): string
    {
        return str_repeat('a ', $count);
    }
}
