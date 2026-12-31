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
 * Finds the pairs of square brackets in a line, and the addresses that make links and images of them. Escaped
 * brackets and those in code spans and addresses do not count.
 *
 * Everything is found in one pass, so that a line of many opening brackets does not take a search for each.
 *
 * @internal
 */
final class BracketPairs
{
    private const string SPECIAL = '\\`[]';

    /**
     * Without the option at its start, PCRE looks for the last character of the pattern in the whole rest of the line
     * before it tries to match, which is slow if there are many brackets.
     */
    private const string NOTE_REFERENCE = '~(*NO_START_OPT)\\G\\[(?:fn|en)[0-9]++\\]~';

    /** The size of an image. What is wrong between the braces is an error, so nearly everything is accepted. */
    private const string SIZE = '~(*NO_START_OPT)\\G\\{[^{}`]*+(?<!\\\\)\\}(?=:)~';
    private const string LANGUAGE_END = '[/lang]';

    /** @var array<int, int> The offsets of the closing brackets by those of the opening ones */
    private array $closings = [];

    /** @var array<int, int> Where the addresses start, by the offsets of the opening brackets */
    private array $addressStarts = [];

    /** @var array<int, int> The offsets after the addresses, by those of the opening brackets */
    private array $addressEnds = [];
    private readonly UrlReader $urls;

    /** The number of language spans that are open where the pass is. */
    private int $openLanguages = 0;

    /** The offset of the last [/lang], or -1. Is null until a language tag needs it. */
    private ?int $lastLanguageEnd = null;

    public function __construct(private readonly string $text, private readonly BacktickRuns $backticks)
    {
        $this->urls = new UrlReader($text, $backticks);

        /** @var array<int, int> $open The number of open language spans before each open bracket, by its offset */
        $open = [];
        $end = mb_strlen($text, '8bit');
        $offset = strcspn($text, self::SPECIAL);

        while ($offset < $end) {
            $next = $this->skip($offset);

            if ($text[$offset] === '[') {
                $open[$offset] = $this->openLanguages;
            } elseif ($text[$offset] === ']') {
                $opening = array_key_last($open);

                if ($opening !== null) {
                    $languages = $open[$opening];
                    array_pop($open);
                    $this->closings[$opening] = $offset;
                    $next = $this->readAddress($opening, $offset, $open !== [], $languages);
                }
            }

            $offset = $this->findSpecial($next, $end);
        }
    }

    /**
     * Returns the offset of the bracket that closes the one at an offset, or null.
     */
    public function closing(int $opening): ?int
    {
        return $this->closings[$opening] ?? null;
    }

    /**
     * @return list<int> The offsets of all opening brackets that have a partner, from left to right
     */
    public function openings(): array
    {
        $openings = array_keys($this->closings);
        sort($openings);

        return $openings;
    }

    /**
     * Returns the offset where the address after a pair of brackets starts, or null if it has none.
     */
    public function addressStart(int $opening): ?int
    {
        return $this->addressStarts[$opening] ?? null;
    }

    /**
     * Returns the offset after the address after a pair of brackets, or null if it has none.
     */
    public function addressEnd(int $opening): ?int
    {
        return $this->addressEnds[$opening] ?? null;
    }

    /**
     * Tells whether an exclamation mark makes the brackets an image, if they have an address.
     */
    public function isImage(int $opening): bool
    {
        return $opening > 0 && $this->text[$opening - 1] === '!' && !Escapes::isEscaped($this->text, $opening - 1);
    }

    /**
     * Tells whether a reference to a note starts at an offset, such as [fn1]. It never has an address.
     */
    public function isNoteReference(int $opening): bool
    {
        return preg_match(self::NOTE_REFERENCE, $this->text, $matches, 0, $opening) === 1;
    }

    /**
     * Returns the offset after a special character, with everything that it protects from being read.
     */
    private function skip(int $offset): int
    {
        if ($this->text[$offset] === '\\') {
            // The next character may be escaped. If it is not, it is none of those that matter here.
            return $offset + 2;
        }

        return $this->text[$offset] === '`' ? $this->backticks->findEnd($offset) : $offset + 1;
    }

    private function findSpecial(int $offset, int $end): int
    {
        return $offset < $end ? $offset + strcspn($this->text, self::SPECIAL, $offset) : $end;
    }

    /**
     * Reads the address after a pair of brackets, if there is one, and returns the offset where the pass goes on.
     *
     * @param int $languages The number of language spans that are open around the brackets
     */
    private function readAddress(int $opening, int $closing, bool $isInBrackets, int $languages): int
    {
        $next = $closing + 1;

        if (
            $this->isLanguageTag($opening, $closing)
            || $this->isNoteReference($opening)
            || (!$this->isImage($opening) && $this->isBlank($opening + 1, $closing))
        ) {
            return $next;
        }

        $colon = $next;

        if ($this->isImage($opening)) {
            preg_match(self::SIZE, $this->text, $matches, 0, $next);
            $colon += mb_strlen($matches[0] ?? '', '8bit');
        }

        if (($this->text[$colon] ?? '') !== ':') {
            return $next;
        }

        $start = $colon + 1;
        $end = $this->urls->findEnd($start, $isInBrackets, $languages > 0);

        if ($end === $start) {
            return $next;
        }

        $this->addressStarts[$opening] = $start;
        $this->addressEnds[$opening] = $end;
        // Language tags in the text of a link pair only with each other, so they change nothing around it.
        $this->openLanguages = $languages;

        return $end;
    }

    /**
     * Tells whether the brackets open or close a language span, and counts the open ones. Such a tag is never the
     * text of a link, whatever follows it.
     */
    private function isLanguageTag(int $opening, int $closing): bool
    {
        if ($this->openLanguages > 0 && substr_compare($this->text, self::LANGUAGE_END, $opening, 7) === 0) {
            --$this->openLanguages;

            return true;
        }

        if (
            substr_compare($this->text, '[lang', $opening, 5) !== 0
            || $closing > $this->findLastLanguageEnd()
            || TagReader::read($this->text, $opening, $closing)?->hasArgument($closing) !== true
        ) {
            return false;
        }

        ++$this->openLanguages;

        return true;
    }

    private function findLastLanguageEnd(): int
    {
        if ($this->lastLanguageEnd === null) {
            $this->lastLanguageEnd = -1;
            $end = mb_strlen($this->text, '8bit');

            for ($offset = $this->findSpecial(0, $end); $offset < $end; $offset = $this->findSpecial($this->skip($offset), $end)) {
                if ($this->text[$offset] === '[' && substr_compare($this->text, self::LANGUAGE_END, $offset, 7) === 0) {
                    $this->lastLanguageEnd = $offset;
                }
            }
        }

        return $this->lastLanguageEnd;
    }

    /**
     * Tells whether there is nothing but whitespace between two offsets. A link needs text.
     */
    private function isBlank(int $start, int $end): bool
    {
        while ($start < $end) {
            $character = Characters::at($this->text, $start);

            if (!Characters::isWhitespace($character)) {
                return false;
            }

            $start += mb_strlen($character, '8bit');
        }

        return true;
    }
}
