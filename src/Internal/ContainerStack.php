<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Node\BlockNode;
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
 * Keeps the open containers of one document, and the finished blocks at its top level.
 *
 * @internal
 */
final class ContainerStack
{
    private const int MAX_DEPTH = 16;

    /** @var list<Container> The innermost one is the last */
    private array $open = [];

    /** @var list<BlockNode> */
    private array $blocks = [];

    public function __construct(private readonly WarningCollector $warnings) {}

    /**
     * Adds a finished block to the innermost container.
     */
    public function add(BlockNode $block): void
    {
        $container = $this->innermost();

        if ($container === null) {
            $this->blocks[] = $block;
        } else {
            $container->add($block);
        }
    }

    /**
     * Checks whether more levels fit into the innermost container.
     *
     * @param int $levels One for a container, or the level of a list item
     *
     * @throws OireMarkException
     */
    public function checkDepth(int $line, int $levels = 1): void
    {
        if (count($this->open) + $levels > self::MAX_DEPTH) {
            throw new OireMarkException(
                ErrorId::NestingTooDeep,
                $line,
                sprintf('Blocks and lists cannot be nested more than %d levels deep.', self::MAX_DEPTH),
            );
        }
    }

    /**
     * Checks whether a block may start in the innermost container.
     *
     * @throws OireMarkException
     */
    public function checkNesting(LineKind|TagName $block, int $line): void
    {
        $container = $this->innermost();

        if ($container !== null && !$container->allows($block)) {
            throw new OireMarkException(
                ErrorId::InvalidNesting,
                $line,
                sprintf('This block is not allowed inside [%s].', $container->tag->value),
            );
        }
    }

    /**
     * Tells whether the innermost container has this tag.
     */
    public function isDirectlyIn(TagName $tag): bool
    {
        return $this->innermost()?->tag === $tag;
    }

    public function open(Container $container): void
    {
        $this->open[] = $container;
    }

    /**
     * Checks whether a closing tag belongs to the innermost container.
     *
     * @throws OireMarkException
     */
    public function checkClosing(TagName $tag, int $line): void
    {
        $container = $this->innermost();

        if ($container?->tag !== $tag) {
            throw new OireMarkException(ErrorId::MismatchedTag, $line, $container === null
                ? sprintf('There is no open block that [/%s] could close.', $tag->value)
                : sprintf(
                    '[/%s] cannot close the block [%s] from line %d.',
                    $tag->value,
                    $container->tag->value,
                    $container->line,
                ));
        }
    }

    /**
     * Closes the innermost container, if there is one.
     *
     * @throws OireMarkException If the container lacks the content it needs
     *
     * @return LeafBuilder|null The block that the container belongs to, if the next lines can continue it
     */
    public function close(): ?LeafBuilder
    {
        $container = array_pop($this->open);

        if ($container === null) {
            return null;
        }

        $block = $container->build();

        if ($block === null) {
            return null;
        }

        if ($container->isEmpty()) {
            $this->warnings->add(WarningId::EmptyBlock, $container->line, 'The block is empty.');
        }

        if ($block instanceof LeafBuilder) {
            return $block;
        }

        $this->add($block);

        return null;
    }

    /**
     * Checks at the end of the document that nothing is open.
     *
     * @throws OireMarkException
     */
    public function checkAllClosed(): void
    {
        $container = $this->innermost();

        if ($container !== null) {
            throw new OireMarkException(
                ErrorId::UnclosedBlock,
                $container->line,
                sprintf('The block [%s] is never closed.', $container->tag->value),
            );
        }
    }

    /**
     * @return list<BlockNode> The blocks at the top level of the document
     */
    public function blocks(): array
    {
        return $this->blocks;
    }

    private function innermost(): ?Container
    {
        return $this->open[count($this->open) - 1] ?? null;
    }
}
