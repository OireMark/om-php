<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\FootnoteDefinition;
use OireMark\Node\FootnoteReference;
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
 * Matches the references of one document to its footnotes, and gives them their IDs (Section 16 of the spec). Each
 * matcher is used once.
 *
 * @internal
 */
final class FootnoteMatcher
{
    /** @var array<int, FootnoteDefinition> By their labels */
    private readonly array $definitions;

    /** @var array<int, int> The number of references so far, by their labels */
    private array $references = [];

    /** @var list<string> */
    private array $ids;

    /**
     * @param list<FootnoteDefinition> $definitions
     */
    public function __construct(array $definitions, private readonly WarningCollector $warnings)
    {
        $this->definitions = array_column($definitions, null, 'label');
        $this->ids = array_map(static fn(FootnoteDefinition $definition): string => $definition->id(), $definitions);
    }

    /**
     * Gives a reference its ID, or warns if there is no such footnote. The references have to come in the order of the
     * document, because their IDs are numbered.
     */
    public function resolve(FootnoteReference $reference): FootnoteReference
    {
        $label = $reference->label;
        $id = $label === null ? null : $this->createReferenceId($label);

        if ($label !== null && isset($this->definitions[$label])) {
            return new FootnoteReference($reference->line, $label, $reference->source, $id);
        }

        $this->warnings->add(
            WarningId::FootnoteUndefined,
            $reference->line,
            sprintf('There is no footnote for %s.', $reference->source),
        );

        return $reference;
    }

    /**
     * Returns the footnotes in the order of their labels, and warns about those that nothing refers to.
     *
     * @param list<FootnoteDefinition> $definitions The footnotes, after all references in the document are resolved
     *
     * @return list<FootnoteDefinition>
     */
    public function finish(array $definitions): array
    {
        $finished = [];

        foreach ($definitions as $definition) {
            $isUsed = isset($this->references[$definition->label]);

            if (!$isUsed) {
                $this->warnings->add(
                    WarningId::FootnoteUnused,
                    $definition->line,
                    sprintf('Nothing in the document refers to the footnote %d.', $definition->label),
                );
            }

            $finished[] = new FootnoteDefinition(
                $definition->line,
                $definition->label,
                $definition->content,
                $isUsed ? self::referenceId($definition->label, 1) : null,
            );
        }

        usort($finished, static fn(FootnoteDefinition $a, FootnoteDefinition $b): int => $a->label <=> $b->label);

        return $finished;
    }

    /**
     * Returns the IDs that no other element can have. As the parser guide says, a reference without a footnote counts
     * too, so adding the footnote later does not change the ID of a heading.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return $this->ids;
    }

    private function createReferenceId(int $label): string
    {
        $count = ($this->references[$label] ?? 0) + 1;
        $this->references[$label] = $count;
        $id = self::referenceId($label, $count);
        $this->ids[] = $id;

        return $id;
    }

    /**
     * @param int $count Which of the references to the same footnote it is, counted from 1
     */
    private static function referenceId(int $label, int $count): string
    {
        return "fnref{$label}" . ($count === 1 ? '' : "-{$count}");
    }
}
