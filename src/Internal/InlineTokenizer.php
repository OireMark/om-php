<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Node\Code;
use OireMark\Node\InlineNode;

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
 * Splits the text of one line into tokens, in a single pass. Each tokenizer is used once.
 *
 * A token is literal text with its escapes applied, a finished node, or a marker that may open or close a span.
 *
 * @internal
 */
final class InlineTokenizer
{
    private const string PUNCTUATION = '!"#$%&\'()*+,-./:;<=>?@[\\]^_`{|}~';

    /** The characters that can begin anything but plain text. */
    private const string SPECIAL = '\\`[*_-+~^=';
    private const string NO_BREAK_SPACE = "\u{A0}";
    private readonly BacktickRuns $backticks;
    private readonly LineErrors $errors;

    /** Is null until the text has a bracket. */
    private ?BracketPairs $brackets = null;
    private int $offset = 0;

    /** @var list<string|InlineNode|Marker> */
    private array $tokens = [];

    public function __construct(private readonly int $line, private readonly string $text)
    {
        $this->backticks = new BacktickRuns($text);
        $this->errors = new LineErrors($line);
    }

    /**
     * @throws OireMarkException
     *
     * @return list<string|InlineNode|Marker>
     */
    public function tokenize(): array
    {
        $end = mb_strlen($this->text, '8bit');

        while ($this->offset < $end) {
            match ($this->text[$this->offset]) {
                '`' => $this->readBackticks(),
                '\\' => $this->readBackslash(),
                '[' => $this->readBracket(),
                '*', '_', '-', '+', '~', '^', '=' => $this->readMarkers(),
                default => $this->addText(strcspn($this->text, self::SPECIAL, $this->offset)),
            };
        }

        $this->errors->throwFirst();

        return $this->tokens;
    }

    /**
     * Reads a code span, or the backticks alone if nothing closes them.
     */
    private function readBackticks(): void
    {
        $length = strspn($this->text, '`', $this->offset);
        $start = $this->offset + $length;
        $end = $this->backticks->find($length, $start);

        if ($end === null) {
            $this->addText($length);

            return;
        }

        $this->tokens[] = new Code($this->line, self::removePadding($this->slice($start, $end - $start)));
        $this->offset = $end + $length;
    }

    private function readBackslash(): void
    {
        $next = $this->slice($this->offset + 1, 1);

        if ($next === ' ') {
            $this->tokens[] = self::NO_BREAK_SPACE;
        } elseif ($next !== '' && str_contains(self::PUNCTUATION, $next)) {
            $this->tokens[] = $next;
        } else {
            $this->addText(1);

            return;
        }

        $this->offset += 2;
    }

    /**
     * Reads an opening bracket. A tag that stands alone on its line never gets here, so any other one is an error.
     */
    private function readBracket(): void
    {
        $this->brackets ??= new BracketPairs($this->text, $this->backticks);
        $closing = $this->brackets->closing($this->offset);
        $tag = $closing === null ? null : TagReader::read($this->text, $this->offset, $closing);

        if ($tag?->name->isReserved() === true) {
            $this->errors->add(ErrorId::ReservedTag, $tag->name->reservedMessage());
        } elseif ($tag !== null && $tag->name !== TagName::Language) {
            // [lang] can also begin and end a span within the line.
            $this->errors->add(
                ErrorId::BlockTagMidLine,
                sprintf('The tag [%s%s] must stand alone on its line.', $tag->isClosing ? '/' : '', $tag->name->value),
            );
        }

        $this->addText(1);
    }

    /**
     * Reads a run of one marker character. It is literal if it is no marker, or if it can neither open nor close.
     */
    private function readMarkers(): void
    {
        $length = strspn($this->text, $this->text[$this->offset], $this->offset);
        $kind = MarkerKind::tryFrom($this->slice($this->offset, $length));

        if ($kind === null) {
            $this->addText($length);

            return;
        }

        $marker = $this->createMarker($kind, $this->offset + $length);

        if (!$marker->canOpen && !$marker->canClose) {
            $this->addText($length);

            return;
        }

        $this->tokens[] = $marker;
        $this->offset += $length;
    }

    /**
     * Applies the boundary rules (Section 5 of the spec, "Marker Boundaries").
     *
     * A marker at an edge of the text has no neighbor there, which is treated like punctuation. That is safe: at
     * the start no span is open that the marker could close, and a span that it opens at the end is never closed.
     */
    private function createMarker(MarkerKind $kind, int $end): Marker
    {
        $before = Characters::before($this->text, $this->offset);
        // Of all escapes, only the one for a no-break space starts with a character of another class.
        $after = $this->slice($end, 2) === '\\ ' ? self::NO_BREAK_SPACE : Characters::at($this->text, $end);

        return new Marker(
            $kind,
            canOpen: !Characters::isWhitespace($after)
                && ($kind->isAllowedInWords() || !Characters::isLetterOrDigit($before)),
            canClose: !Characters::isWhitespace($before)
                && ($kind->isAllowedInWords() || !Characters::isLetterOrDigit($after)),
        );
    }

    /**
     * Takes the next bytes as they are.
     */
    private function addText(int $length): void
    {
        $this->tokens[] = $this->slice($this->offset, $length);
        $this->offset += $length;
    }

    private function slice(int $offset, int $length): string
    {
        return mb_substr($this->text, $offset, $length, '8bit');
    }

    /**
     * Removes one space from each side of a code span, so that code can begin or end with a backtick.
     */
    private static function removePadding(string $code): string
    {
        $isPadded = str_starts_with($code, ' ') && str_ends_with($code, ' ') && mb_trim($code, ' ', '8bit') !== '';

        return $isPadded ? mb_substr($code, 1, -1, '8bit') : $code;
    }
}
