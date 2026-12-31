<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Node\FootnoteDefinition;
use OireMark\WarningId;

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
 * Collects the footnotes in the [fn] block of one document (Section 16 of the spec).
 *
 * @internal
 */
final class FootnotesBlock
{
    /** @var array<int, FootnoteDefinition> By their labels, in the order of the document */
    private array $definitions = [];
    private bool $isClosed = false;

    public function __construct(private readonly WarningCollector $warnings) {}

    /**
     * Adds a line. If its label has a footnote already, the new one replaces it, together with its references.
     *
     * @throws OireMarkException If the line is no footnote, or if its text has an error
     */
    public function addLine(Line $line, InlineParser $inline): void
    {
        $label = self::readLabel($line);

        if ($label === null) {
            throw new OireMarkException(
                ErrorId::InvalidNesting,
                $line->number,
                'A line in [fn] must have the form "N. text", where N is the number of the footnote.',
            );
        }

        $content = $inline->parse($line->number, $line->text);
        $earlier = $this->definitions[$label] ?? null;

        if ($earlier !== null) {
            $this->warnings->add(
                WarningId::FootnoteDuplicate,
                $line->number,
                sprintf('This replaces the footnote %d from line %d.', $label, $earlier->line),
            );
            unset($this->definitions[$label]);
        }

        $this->definitions[$label] = new FootnoteDefinition($line->number, $label, $content);
    }

    /**
     * @param int $line The line of the opening tag
     */
    public function close(int $line): void
    {
        $this->isClosed = true;

        if ($this->definitions === []) {
            $this->warnings->add(WarningId::EmptyBlock, $line, 'The block is empty.');
        }
    }

    public function isClosed(): bool
    {
        return $this->isClosed;
    }

    /**
     * @return list<FootnoteDefinition> In the order of the document
     */
    public function definitions(): array
    {
        return array_values($this->definitions);
    }

    /**
     * Returns the number at the start of a line, or null if the line does not begin with exactly one.
     */
    private static function readLabel(Line $line): ?int
    {
        if ($line->kind !== LineKind::ListItem) {
            return null;
        }

        $marker = ListMarker::read($line->marker);

        return $marker->depth() === 1 ? $marker->number() : null;
    }
}
