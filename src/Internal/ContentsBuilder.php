<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\BlockNode;
use OireMark\Node\ContainerNode;
use OireMark\Node\ContentsEntry;
use OireMark\Node\Heading;
use OireMark\Node\TableOfContents;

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
 * Fills the tables of contents of one document (Section 18 of the spec). The headings must have their IDs, and the
 * names and footnotes in them must be resolved.
 *
 * @internal
 */
final class ContentsBuilder
{
    private const int DEFAULT_LEVELS = 2;

    /** @var list<Heading>|null All headings, with the text that stands in the entries. Null until they are needed */
    private ?array $headings = null;

    /** @var array<string, list<ContentsEntry>> By the range. Equal tables share their entries, however many there are */
    private array $entries = [];

    /**
     * @param list<BlockNode> $blocks
     */
    private function __construct(private readonly array $blocks) {}

    /**
     * @param list<BlockNode> $blocks All blocks of the document
     *
     * @return list<BlockNode>
     */
    public static function fill(array $blocks): array
    {
        return (new self($blocks))->fillBlocks($blocks);
    }

    /**
     * @param list<BlockNode> $blocks
     *
     * @return list<BlockNode>
     */
    private function fillBlocks(array $blocks): array
    {
        return array_map(
            fn(BlockNode $block): BlockNode => match (true) {
                $block instanceof TableOfContents => $block->withEntries(
                    $this->entries["{$block->firstLevel}-{$block->lastLevel}"] ??= $this->listHeadings($block),
                ),
                $block instanceof ContainerNode => $block->withBlocks($this->fillBlocks($block->blocks)),
                default => $block,
            },
            $blocks,
        );
    }

    /**
     * @return list<ContentsEntry>
     */
    private function listHeadings(TableOfContents $contents): array
    {
        $headings = $this->headings ??= self::collectHeadings($this->blocks);

        if ($contents->firstLevel !== null && $contents->lastLevel !== null) {
            $levels = range($contents->firstLevel, $contents->lastLevel);
        } else {
            $headings = self::withoutTitle($headings);
            $levels = array_unique(array_column($headings, 'level'));
            sort($levels);
            $levels = array_slice($levels, 0, self::DEFAULT_LEVELS);
        }

        $next = 0;

        return self::nest($headings, $levels, 0, $next);
    }

    /**
     * Returns all headings at any depth in the order of the document.
     *
     * @param list<BlockNode> $blocks
     *
     * @return list<Heading>
     */
    private static function collectHeadings(array $blocks): array
    {
        $headings = [];

        foreach ($blocks as $block) {
            if ($block instanceof Heading) {
                $content = LinkRemover::removeAll($block->line, $block->content);
                $headings[] = new Heading($block->line, $block->level, $content, $block->customId, $block->generatedId);
            } elseif ($block instanceof ContainerNode) {
                array_push($headings, ...self::collectHeadings($block->blocks));
            }
        }

        return $headings;
    }

    /**
     * Leaves out the title of the document: the only h1, if it comes before every other heading.
     *
     * @param list<Heading> $headings
     *
     * @return list<Heading>
     */
    private static function withoutTitle(array $headings): array
    {
        $isMain = static fn(Heading $heading): bool => $heading->level === 1;
        $hasTitle = $headings !== [] && $isMain($headings[0]) && !array_any(array_slice($headings, 1), $isMain);

        return $hasTitle ? array_slice($headings, 1) : $headings;
    }

    /**
     * Makes entries of the next headings, as long as their level is lower than that of the heading they belong to.
     *
     * Headings that are not listed keep their place in the hierarchy. In [toc 3-4], an h4 under an h2 is not nested
     * under the h3 of the section before.
     *
     * @param list<Heading> $headings
     * @param list<int>     $levels   The levels to list
     * @param int           $above    The level of the heading that the entries belong to, or 0
     * @param int           $next     The index of the first heading that has not been read yet
     *
     * @return list<ContentsEntry>
     */
    private static function nest(array $headings, array $levels, int $above, int &$next): array
    {
        $entries = [];

        while (isset($headings[$next]) && $headings[$next]->level > $above) {
            $heading = $headings[$next];
            ++$next;
            $nested = self::nest($headings, $levels, $heading->level, $next);

            if (in_array($heading->level, $levels, true)) {
                $entries[] = new ContentsEntry(
                    $heading->line,
                    $heading->level,
                    (string) $heading->id(),
                    $heading->content,
                    $nested,
                );
            } else {
                array_push($entries, ...$nested);
            }
        }

        return $entries;
    }
}
