<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Node\BlockNode;
use OireMark\Node\ContainerNode;
use OireMark\Node\Heading;
use OireMark\Node\Note;
use OireMark\Node\TableOfContents;
use UnexpectedValueException;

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
 * Keeps the IDs of one document unique (Section 3 of the spec, "Unique IDs"). Each assigner is used once.
 *
 * Fixed IDs are reserved first. All others are generated after them, so a fixed ID wins wherever it is.
 *
 * @internal
 */
final class IdAssigner
{
    /** The IDs of footnotes, and of the first and all other references to them. */
    private const string FOOTNOTE_ID = '/^fn(?:[0-9]++|ref[0-9]++(?:-[0-9]++)?)$/D';

    /** @var array<array-key, true> */
    private array $taken = [];

    /** @var array<array-key, int> The first suffix that can still be free, by the ID it is added to */
    private array $nextSuffixes = [];
    private int $titledNotes = 0;
    private int $titledContents = 0;

    public function __construct(private readonly Slugger $slugger) {}

    /**
     * Reserves the custom ID of a heading, and reports it if another heading has the same one.
     *
     * The IDs of footnotes are never free, even if the document has no such footnote. Otherwise a footnote that is
     * added later would make the heading an error.
     */
    public function reserveCustomId(string $id, LineErrors $errors): void
    {
        if (preg_match(self::FOOTNOTE_ID, $id) === 1) {
            $errors->add(ErrorId::DuplicateId, sprintf('The ID "%s" is kept for a footnote.', $id));
        } elseif (isset($this->taken[$id])) {
            $errors->add(ErrorId::DuplicateId, sprintf('Another heading already has the ID "%s".', $id));
        }

        $this->taken[$id] = true;
    }

    /**
     * Reserves the IDs of footnotes and of the references to them. No custom ID can be the same.
     *
     * @param list<string> $ids
     */
    public function reserveFootnoteIds(array $ids): void
    {
        $this->taken += array_fill_keys($ids, true);
    }

    /**
     * Gives an ID to every block that needs one and has none, at any depth, in the order of the document.
     *
     * @param list<BlockNode> $blocks
     * @param string|null     $language The language of the document, if it is known
     *
     * @throws UnexpectedValueException If the application's function for IDs returns invalid UTF-8
     *
     * @return list<BlockNode>
     */
    public function assign(array $blocks, ?string $language): array
    {
        return array_map(
            fn(BlockNode $block): BlockNode => match (true) {
                $block instanceof Heading => $this->assignToHeading($block, $language),
                $block instanceof ContainerNode => $this->assignToContainer($block, $language),
                $block instanceof TableOfContents && $block->title !== null => $block->withId(
                    $this->take('toc-' . ++$this->titledContents),
                ),
                default => $block,
            },
            $blocks,
        );
    }

    /**
     * @throws UnexpectedValueException
     */
    private function assignToHeading(Heading $heading, ?string $language): Heading
    {
        return $heading->customId === null
            ? $heading->withGeneratedId($this->take($this->slugger->slug(PlainText::of($heading->content), $language)))
            : $heading;
    }

    /**
     * @throws UnexpectedValueException
     */
    private function assignToContainer(ContainerNode $container, ?string $language): ContainerNode
    {
        // The container comes before its content, so it takes its ID first.
        if ($container instanceof Note && $container->title !== null) {
            $container = $container->withId($this->take('note-' . ++$this->titledNotes));
        }

        return $container->withBlocks($this->assign($container->blocks, $language));
    }

    /**
     * Takes an ID, with the first free suffix if somebody else has it.
     */
    private function take(string $wanted): string
    {
        $id = $wanted;

        if (isset($this->taken[$wanted])) {
            // An ID is never given back, so the search goes on where the last one ended. Otherwise many equal
            // headings would take time in proportion to the square of their number.
            $suffix = $this->nextSuffixes[$wanted] ?? 2;

            while (isset($this->taken["{$wanted}-{$suffix}"])) {
                ++$suffix;
            }

            $this->nextSuffixes[$wanted] = $suffix + 1;
            $id = "{$wanted}-{$suffix}";
        }

        $this->taken[$id] = true;

        return $id;
    }
}
