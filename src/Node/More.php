<?php

declare(strict_types=1);

namespace OireMark\Node;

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
 * Content that the reader can expand.
 *
 * @psalm-api
 */
final readonly class More implements ContainerNode
{
    /**
     * @param list<InlineNode> $title
     * @param list<BlockNode>  $blocks
     */
    public function __construct(
        public int $line,
        public array $title,
        public array $blocks,
    ) {}

    #[Override]
    public function withBlocks(array $blocks): self
    {
        return new self($this->line, $this->title, $blocks);
    }
}
