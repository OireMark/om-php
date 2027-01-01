<?php

declare(strict_types=1);

namespace OireMark\Internal;

use InvalidArgumentException;
use OireMark\Node\BlockNode;
use OireMark\Node\CodeBlock;
use OireMark\Node\DefinitionEntry;
use OireMark\Node\DefinitionList;
use OireMark\Node\DefinitionTerm;
use OireMark\Node\FootnoteDefinition;
use OireMark\Node\FootnoteReference;
use OireMark\Node\Heading;
use OireMark\Node\HorizontalRule;
use OireMark\Node\Image;
use OireMark\Node\InlineContainerNode;
use OireMark\Node\InlineNode;
use OireMark\Node\ItemList;
use OireMark\Node\LangBlock;
use OireMark\Node\Link;
use OireMark\Node\LinkDefinition;
use OireMark\Node\ListItem;
use OireMark\Node\LongDefinition;
use OireMark\Node\More;
use OireMark\Node\Note;
use OireMark\Node\Paragraph;
use OireMark\Node\Quote;
use OireMark\Node\ShortDefinition;
use OireMark\Node\ShortQuote;
use OireMark\Node\Table;
use OireMark\Node\TableCell;
use OireMark\Node\TableOfContents;
use OireMark\Node\TableRow;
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
 * Gives the links, images and quotes of one document the addresses that their names stand for (Section 7 of the
 * spec, "Named Addresses"), and matches the references to footnotes. Each resolver is used once.
 *
 * If a name or a footnote is not defined, the node stays without an address or an ID. The renderer then writes what the
 * author typed.
 *
 * @internal
 */
final class Resolver
{
    /** @var array<array-key, LinkDefinition> By their names */
    private readonly array $definitions;

    /** @var array<array-key, true> The names that something refers to */
    private array $used = [];

    /**
     * @param list<LinkDefinition> $definitions
     */
    public function __construct(
        array $definitions,
        private readonly FootnoteMatcher $footnotes,
        private readonly WarningCollector $warnings,
    ) {
        $this->definitions = array_column($definitions, null, 'name');
    }

    /**
     * Returns the whole document with its addresses and footnotes, and warns about everything that is not defined or
     * not used.
     *
     * @param list<BlockNode>          $blocks
     * @param list<FootnoteDefinition> $footnotes In the order of the document
     *
     * @return array{list<BlockNode>, list<FootnoteDefinition>} The footnotes are in the order of their labels
     */
    public function resolve(array $blocks, array $footnotes): array
    {
        // Footnotes stand at the end and can refer to others, so their references are numbered after all others.
        $resolvedBlocks = $this->resolveBlocks($blocks);
        $resolvedFootnotes = $this->footnotes->finish(array_map($this->resolveFootnote(...), $footnotes));

        foreach (array_diff_key($this->definitions, $this->used) as $definition) {
            $this->warnings->add(
                WarningId::LinkUnused,
                $definition->line,
                sprintf('Nothing in the document uses the name "%s".', $definition->name),
            );
        }

        return [$resolvedBlocks, $resolvedFootnotes];
    }

    private function resolveFootnote(FootnoteDefinition $footnote): FootnoteDefinition
    {
        return new FootnoteDefinition($footnote->line, $footnote->label, $this->resolveInlines($footnote->content));
    }

    /**
     * @param list<BlockNode> $blocks
     *
     * @return list<BlockNode>
     */
    private function resolveBlocks(array $blocks): array
    {
        return array_map($this->resolveBlock(...), $blocks);
    }

    private function resolveBlock(BlockNode $block): BlockNode
    {
        return match (true) {
            $block instanceof CodeBlock, $block instanceof HorizontalRule => $block,
            $block instanceof Paragraph => $this->resolveParagraph($block),
            $block instanceof Heading => new Heading(
                $block->line,
                $block->level,
                $this->resolveInlines($block->content),
                $block->customId,
                $block->generatedId,
            ),
            $block instanceof ItemList => $this->resolveList($block),
            $block instanceof DefinitionList => new DefinitionList(
                $block->line,
                array_map($this->resolveEntry(...), $block->entries),
            ),
            $block instanceof Table => $this->resolveTable($block),
            $block instanceof ShortQuote => new ShortQuote(
                $block->line,
                array_map($this->resolveParagraph(...), $block->paragraphs),
            ),
            $block instanceof Quote => $this->resolveQuote($block),
            $block instanceof Note => $this->resolveNote($block),
            $block instanceof More => new More(
                $block->line,
                // The title opens and closes the block, so it cannot contain another control.
                LinkRemover::remove($block->line, $this->resolveInlines($block->title)),
                $this->resolveBlocks($block->blocks),
            ),
            $block instanceof LangBlock => $block->withBlocks($this->resolveBlocks($block->blocks)),
            $block instanceof TableOfContents => $block->title === null
                ? $block
                : $block->withTitle($this->resolveInlines($block->title)),
            default => throw new InvalidArgumentException(sprintf('Names in %s are not resolved.', $block::class)),
        };
    }

    private function resolveParagraph(Paragraph $paragraph): Paragraph
    {
        return new Paragraph($paragraph->line, $this->resolveInlines($paragraph->content));
    }

    private function resolveList(ItemList $list): ItemList
    {
        $items = array_map(
            fn(ListItem $item): ListItem => new ListItem(
                $item->line,
                $this->resolveInlines($item->content),
                array_map($this->resolveList(...), $item->lists),
                $item->value,
                $item->task,
            ),
            $list->items,
        );

        return new ItemList($list->line, $list->isOrdered, $items, $list->start, $list->style);
    }

    private function resolveEntry(DefinitionEntry $entry): DefinitionEntry
    {
        return match (true) {
            $entry instanceof DefinitionTerm => new DefinitionTerm($entry->line, $this->resolveInlines($entry->content)),
            $entry instanceof ShortDefinition => new ShortDefinition($entry->line, $this->resolveInlines($entry->content)),
            $entry instanceof LongDefinition => new LongDefinition($entry->line, $this->resolveBlocks($entry->blocks)),
            default => throw new InvalidArgumentException(sprintf('Names in %s are not resolved.', $entry::class)),
        };
    }

    private function resolveTable(Table $table): Table
    {
        // The caption comes first in the document, and so do the warnings about it.
        $caption = $table->caption === null ? null : $this->resolveInlines($table->caption);
        $rows = array_map(
            fn(TableRow $row): TableRow => new TableRow($row->line, array_map($this->resolveCell(...), $row->cells)),
            $table->rows,
        );

        return new Table($table->line, $rows, $table->headerRows, $caption);
    }

    private function resolveCell(TableCell $cell): TableCell
    {
        $content = $this->resolveInlines($cell->content);

        return $content === $cell->content
            ? $cell
            : new TableCell($cell->line, $content, $cell->scope, $cell->alignment, $cell->columnSpan, $cell->rowSpan);
    }

    private function resolveNote(Note $note): Note
    {
        // References are numbered in the order of the document, so the title has to come before the content.
        $title = $note->title === null ? null : $this->resolveInlines($note->title);

        return new Note($note->line, $this->resolveBlocks($note->blocks), $title, $note->id);
    }

    private function resolveQuote(Quote $quote): Quote
    {
        // The author stands in the opening tag, before the content.
        $author = $quote->author === null ? null : $this->resolveInlines($quote->author);

        return new Quote(
            $quote->line,
            $this->resolveBlocks($quote->blocks),
            $author,
            $quote->url ?? $this->findUrl($quote->name, $quote->line),
            $quote->name,
        );
    }

    /**
     * Returns the same array if there is nothing to resolve in it, so that a long text is not copied for nothing.
     *
     * @param list<InlineNode> $content
     *
     * @return list<InlineNode>
     */
    private function resolveInlines(array $content): array
    {
        foreach ($content as $index => $node) {
            $resolved = $this->resolveInline($node);

            if ($resolved !== $node) {
                $content[$index] = $resolved;
            }
        }

        return $content;
    }

    private function resolveInline(InlineNode $node): InlineNode
    {
        if ($node instanceof Image) {
            return $node->url === null ? $this->resolveImage($node) : $node;
        }

        if ($node instanceof FootnoteReference) {
            return $this->footnotes->resolve($node);
        }

        if (!$node instanceof InlineContainerNode) {
            return $node;
        }

        $content = $this->resolveInlines($node->content);

        if ($node instanceof Link && $node->url === null) {
            $url = $this->findUrl($node->name, $node->line);

            return new Link($node->line, $content, $url, $node->name, $node->isMention);
        }

        return $content === $node->content ? $node : $node->withContent($content);
    }

    private function resolveImage(Image $image): Image
    {
        return new Image(
            $image->line,
            $image->alt,
            $this->findUrl($image->name, $image->line),
            $image->name,
            $image->width,
            $image->height,
            $image->content,
            $image->size,
        );
    }

    /**
     * Returns the address that a name stands for, and warns if there is none.
     *
     * @param string|null $name Null if there is nothing to look for
     */
    private function findUrl(?string $name, int $line): ?string
    {
        if ($name === null) {
            return null;
        }

        $definition = $this->definitions[$name] ?? null;

        if ($definition === null) {
            $this->warnings->add(
                WarningId::LinkUndefined,
                $line,
                sprintf('The name "%s" has no address in [links].', $name),
            );

            return null;
        }

        $this->used[$name] = true;

        return $definition->url;
    }
}
