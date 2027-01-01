<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use Closure;
use RuntimeException;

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
    private const int ROUNDS = 10;

    /** How often each round measures the short text, whose time varies more. */
    private const int SHORT_ATTEMPTS = 5;

    /** The pause between two rounds in microseconds. */
    private const int PAUSE = 100_000;

    /**
     * Returns how many times as long the long text takes.
     *
     * Other processes can only add to a time, so the shortest of several counts. That matters for the short text,
     * whose time would otherwise hide slow growth. If the long text seems to take too long, both are measured again
     * after a pause, so that a machine that is busy for a moment does not make a test fail.
     *
     * @param Closure(int): string   $write Makes a text from the number of its parts
     * @param Closure(string): mixed $read
     * @param int                    $count The number of parts in the long text
     */
    public static function measure(Closure $write, Closure $read, int $count): float
    {
        $shortText = $write(intdiv($count, self::FACTOR));
        $longText = $write($count);
        $short = INF;
        $long = INF;

        for ($round = 1; true; ++$round) {
            for ($i = 0; $i < self::SHORT_ATTEMPTS; ++$i) {
                $short = min($short, self::time($read, $shortText));
            }

            $long = min($long, self::time($read, $longText));

            if ($long / $short < self::LIMIT || $round === self::ROUNDS) {
                return $long / $short;
            }

            usleep(self::PAUSE);
        }
    }

    /**
     * Repeats a text with another number in each copy, in place of "%d".
     */
    public static function repeat(string $text, int $count): string
    {
        return implode('', array_map(
            static fn(int $number): string => str_replace('%d', (string) $number, $text),
            range(1, $count),
        ));
    }

    /**
     * Measures the time of the processor and not that of the clock, which goes on while other processes have their turn.
     *
     * @param Closure(string): mixed $read
     *
     * @return float The time in microseconds
     */
    private static function time(Closure $read, string $text): float
    {
        // PHP keeps the memory of earlier trees for small blocks, and a long line may then exceed the limit.
        gc_mem_caches();
        $start = self::readProcessorTime();
        $read($text);

        return max(1.0, self::readProcessorTime() - $start);
    }

    private static function readProcessorTime(): float
    {
        $usage = getrusage();

        if ($usage === false) {
            throw new RuntimeException('The time of the processor is not known.');
        }

        $seconds = (float) ($usage['ru_utime.tv_sec'] ?? 0) + (float) ($usage['ru_stime.tv_sec'] ?? 0);
        $microseconds = (float) ($usage['ru_utime.tv_usec'] ?? 0) + (float) ($usage['ru_stime.tv_usec'] ?? 0);

        return 1e6 * $seconds + $microseconds;
    }
}
