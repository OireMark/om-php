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
 * A quote in the bracket form.
 *
 * @psalm-api
 */
final readonly class Quote implements ContainerNode
{
    /**
     * @param list<BlockNode>       $blocks
     * @param list<InlineNode>|null $author
     * @param string|null           $url    The normalized address of the source, or null if it is not known
     * @param string|null           $name   The name that stands for the address of the source, if there is one
     */
    public function __construct(
        public int $line,
        public array $blocks,
        public ?array $author = null,
        public ?string $url = null,
        public ?string $name = null,
    ) {}

    #[Override]
    public function withBlocks(array $blocks): self
    {
        return new self($this->line, $blocks, $this->author, $this->url, $this->name);
    }
}
