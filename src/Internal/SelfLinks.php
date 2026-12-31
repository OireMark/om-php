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
 * Recognizes addresses in brackets that are links to themselves (Section 7 of the spec, "Self-Linking URLs").
 *
 * The brackets have to be asked about from left to right. What was found for one is kept for the next, so that many
 * brackets inside each other do not take a search through the text for each.
 *
 * @internal
 */
final class SelfLinks
{
    private const string EXPLICIT_START = '~\\G(?:' . Url::EXPLICIT_START . ')~';
    private const string STOP = '~' . Characters::WHITESPACE . '|`++~';

    /** The next whitespace or code span, neither of which an address can have. */
    private int $stop = -1;

    /** The next "@", the one after it, and the first dot after it. */
    private int $at = -1;
    private int $secondAt = -1;
    private int $dot = -1;

    public function __construct(private readonly string $text, private readonly BacktickRuns $backticks) {}

    public function isSelfLink(int $opening, int $closing): bool
    {
        $start = $opening + 1;

        return $this->findStop($start) >= $closing
            && (
                preg_match(self::EXPLICIT_START, $this->text, $matches, 0, $start) === 1
                || $this->isEmail($start, $closing)
            );
    }

    private function findStop(int $start): int
    {
        if ($this->stop >= $start) {
            return $this->stop;
        }

        $this->stop = mb_strlen($this->text, '8bit');

        while (preg_match(self::STOP, $this->text, $matches, PREG_OFFSET_CAPTURE, $start) === 1) {
            [$found, $position] = $matches[0];
            $start = $position + mb_strlen($found, '8bit');

            if ($found[0] !== '`' || $this->backticks->find($start - $position, $start) !== null) {
                $this->stop = $position;

                break;
            }
        }

        return $this->stop;
    }

    private function isEmail(int $start, int $closing): bool
    {
        if ($this->at < $start) {
            $end = mb_strlen($this->text, '8bit');
            $this->at = $start + strcspn($this->text, '@', $start);
            $after = min($this->at + 1, $end);
            $this->secondAt = $after + strcspn($this->text, '@', $after);

            // Many of these can come before the next dot, which must not be looked for each time.
            if ($this->dot < $after) {
                $this->dot = $after + strcspn($this->text, '.', $after);
            }
        }

        return $this->at > $start && $this->secondAt >= $closing && $this->dot < $closing;
    }
}
