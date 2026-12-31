<?php

declare(strict_types=1);

namespace OireMark\Internal;

use Closure;
use OireMark\Exception\OireMarkException;
use OireMark\Node\BlockNode;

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
 * An open block that contains other blocks.
 *
 * @internal
 */
final class Container
{
    /** @var list<BlockNode> */
    private array $blocks = [];

    /**
     * @param int                                                    $line  The line of the opening tag
     * @param Closure(list<BlockNode>): (BlockNode|LeafBuilder|null) $build Makes the node from the content, or puts
     *                                                                      the content into a block that the lines
     *                                                                      after the container can continue. Null
     *                                                                      if the container is no part of the tree
     */
    public function __construct(
        public readonly TagName $tag,
        public readonly int $line,
        private readonly Closure $build,
    ) {}

    /**
     * Tells whether a block may stand directly in this one (Section 21 of the spec). Comments may stand anywhere
     * and are not asked about.
     *
     * @param LineKind|TagName $block What the first line of the inner block begins with
     */
    public function allows(LineKind|TagName $block): bool
    {
        return match ($this->tag) {
            TagName::More => !in_array(
                $block,
                [TagName::Meta, TagName::Footnotes, TagName::Links, TagName::Contents],
                true,
            ),
            TagName::Language => !in_array($block, [TagName::Meta, TagName::Footnotes, TagName::Links], true),
            TagName::Quote, TagName::Definition => in_array(
                $block,
                [LineKind::Text, LineKind::ListItem, LineKind::Fence, TagName::Code],
                true,
            ),
            TagName::Note => in_array($block, [LineKind::Text, LineKind::ListItem], true),
            // Exactly one table. While its rows are read, it is not in the container yet.
            TagName::Table => $block === LineKind::TableRow && $this->isEmpty(),
            default => false,
        };
    }

    public function add(BlockNode $block): void
    {
        $this->blocks[] = $block;
    }

    public function isEmpty(): bool
    {
        return $this->blocks === [];
    }

    /**
     * @throws OireMarkException If the container lacks the content it needs
     */
    public function build(): BlockNode|LeafBuilder|null
    {
        return ($this->build)($this->blocks);
    }
}
