<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Node\BlockNode;
use OireMark\Node\DefinitionEntry;
use OireMark\Node\DefinitionList;
use OireMark\Node\DefinitionTerm;
use OireMark\Node\InlineNode;
use OireMark\Node\LongDefinition;
use OireMark\Node\ShortDefinition;
use Override;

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
 * Collects the entries of one definition list, whose first entry is always a term.
 *
 * While a [def] block is open, its container keeps the builder. After the block, the next lines can continue the
 * list again.
 *
 * @internal
 */
final class DefinitionBuilder implements LeafBuilder
{
    /** @var list<DefinitionEntry> */
    private array $entries = [];

    /** The last definition, if it is in the short form. */
    private ?ParagraphBuilder $definition = null;

    public function __construct(private readonly int $line) {}

    /**
     * @param list<InlineNode> $content
     */
    public function addTerm(int $line, array $content): void
    {
        $this->endDefinition();
        $this->entries[] = new DefinitionTerm($line, $content);
    }

    /**
     * @param list<InlineNode> $content The content of the first line
     */
    public function addDefinition(int $line, array $content): void
    {
        $this->endDefinition();
        $this->definition = new ParagraphBuilder($line, $content);
    }

    /**
     * @param list<BlockNode> $blocks
     */
    public function addLongDefinition(int $line, array $blocks): void
    {
        $this->endDefinition();
        $this->entries[] = new LongDefinition($line, $blocks);
    }

    /**
     * Returns the definition that a line of plain text continues, or null after a term or a [def] block.
     */
    public function openDefinition(): ?ParagraphBuilder
    {
        return $this->definition;
    }

    /**
     * @throws OireMarkException If the last term has no definition
     */
    #[Override]
    public function build(): DefinitionList
    {
        $this->endDefinition();
        $last = $this->entries[count($this->entries) - 1] ?? null;

        if ($last instanceof DefinitionTerm) {
            throw new OireMarkException(
                ErrorId::TermWithoutDefinition,
                $last->line,
                'No definition follows this term.',
            );
        }

        return new DefinitionList($this->line, $this->entries);
    }

    private function endDefinition(): void
    {
        if ($this->definition !== null) {
            $paragraph = $this->definition->build();
            $this->entries[] = new ShortDefinition($paragraph->line, $paragraph->content);
            $this->definition = null;
        }
    }
}
