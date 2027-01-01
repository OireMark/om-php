<?php

declare(strict_types=1);

namespace OireMark\Internal;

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
 * The marker of a list item: a path such as "#*", numbers such as "1.2.", or a hyphen (Section 9 of the spec).
 *
 * @internal
 */
final readonly class ListMarker
{
    /** Without a limit, a number could be too large for an integer, here and in browsers. */
    private const int MAX_DIGITS = 9;

    /**
     * @param non-empty-string $path    The types of the levels from the outermost one to the item's own, as "*" or "#"
     * @param list<int>        $numbers The numbers of these levels, if they are written out
     * @param string|null      $hint    The style hint without its parentheses
     */
    private function __construct(
        public string $path,
        public array $numbers = [],
        public ?string $hint = null,
    ) {}

    /**
     * Finds the marker at the start of a line. A marker counts only with a space or a tab after it.
     *
     * @param non-empty-string $text The line, trimmed at both ends, so that content follows the space
     */
    public static function find(string $text): ?string
    {
        $length = self::measure($text);
        $next = mb_substr($text, $length, 1, '8bit');

        return $length > 0 && ($next === ' ' || $next === "\t") ? mb_substr($text, 0, $length, '8bit') : null;
    }

    /**
     * @param string $marker What find() returned
     */
    public static function read(string $marker): self
    {
        $length = strspn($marker, '*#');
        $path = mb_substr($marker, 0, $length, '8bit');

        if ($path !== '') {
            $hint = mb_substr($marker, $length + 1, 1, '8bit');

            return new self($path, [], $hint === '' ? null : $hint);
        }

        if ($marker === '-') {
            return new self('*');
        }

        $numbers = array_map(intval(...), self::splitNumbers($marker));

        return new self(str_repeat('#', max(1, count($numbers))), $numbers);
    }

    /**
     * Returns the value of a written number, or null if it has too many digits.
     *
     * @param string $digits One or more digits
     */
    public static function readNumber(string $digits): ?int
    {
        return self::isNumber($digits) ? (int) $digits : null;
    }

    /**
     * Returns the level of the item, counted from 1.
     */
    public function depth(): int
    {
        return mb_strlen($this->path, '8bit');
    }

    public function isOrdered(): bool
    {
        return str_ends_with($this->path, '#');
    }

    /**
     * Returns the number of the item at its own level, if it is written out.
     */
    public function number(): ?int
    {
        return $this->numbers[count($this->numbers) - 1] ?? null;
    }

    /**
     * Returns the length of what looks like a marker, whatever follows it.
     *
     * @param non-empty-string $text
     */
    private static function measure(string $text): int
    {
        if ($text[0] === '-') {
            return 1;
        }

        $length = strspn($text, '*#');

        if ($length > 0) {
            $hasHint = $text[$length - 1] === '#' && preg_match('/(*NO_START_OPT)\\G\\([1AaIi]\\)/', $text, $matches, 0, $length) === 1;

            return $hasHint ? $length + 3 : $length;
        }

        $length = strspn($text, '0123456789.');
        $numbers = mb_substr($text, 0, $length, '8bit');

        return str_ends_with($numbers, '.') && array_all(self::splitNumbers($numbers), self::isNumber(...)) ? $length : 0;
    }

    /**
     * @return list<string>
     */
    private static function splitNumbers(string $marker): array
    {
        return explode('.', mb_substr($marker, 0, -1, '8bit'));
    }

    private static function isNumber(string $digits): bool
    {
        // Leading zeros carry no meaning, so they do not make a number too long.
        return $digits !== '' && mb_strlen(mb_ltrim($digits, '0', '8bit'), '8bit') <= self::MAX_DIGITS;
    }
}
