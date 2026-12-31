<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use Closure;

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
 * Measures how the time of an operation grows with the length of its input.
 *
 * The long text is sixteen times as long as the short one. In proportional time it takes about sixteen times as long,
 * and if the time grows with the square of the length, up to 256 times. The limit is three times the proportional
 * value, which leaves room for a busy machine and for memory that no longer fits into the caches of the processor.
 */
final class Growth
{
    public const float LIMIT = 48.0;
    private const int FACTOR = 16;
    private const int ATTEMPTS = 5;

    /**
     * Returns how many times as long the long text takes.
     *
     * Other processes can only add to a time, so the shortest of several counts. That matters for the short text,
     * whose time would otherwise hide slow growth. The long text is measured again only if it seems to take too long.
     *
     * @param Closure(int): string  $write Makes a text from the number of its parts
     * @param Closure(string): void $read
     * @param int                   $count The number of parts in the long text
     */
    public static function measure(Closure $write, Closure $read, int $count): float
    {
        $text = $write(intdiv($count, self::FACTOR));
        $short = INF;

        for ($i = 0; $i < self::ATTEMPTS; ++$i) {
            $short = min($short, self::time($read, $text));
        }

        $text = $write($count);
        $long = INF;

        for ($i = 0; $i < self::ATTEMPTS && $long / $short >= self::LIMIT; ++$i) {
            $long = min($long, self::time($read, $text));
        }

        return $long / $short;
    }

    /**
     * @param Closure(string): void $read
     *
     * @return float The time in nanoseconds
     */
    private static function time(Closure $read, string $text): float
    {
        // PHP keeps the memory of earlier trees for small blocks, and a long line may then exceed the limit.
        gc_mem_caches();
        $start = hrtime(true);
        $read($text);

        return max(1.0, (float) (hrtime(true) - $start));
    }
}
