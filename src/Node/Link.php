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
 * A link: [text]:address, [text]:[name] or [address].
 *
 * @psalm-api
 */
final readonly class Link implements InlineContainerNode
{
    /**
     * @param list<InlineNode> $content
     * @param string|null      $url       The normalized address, or null if the name is not defined
     * @param string|null      $name      The name that stands for the address, if there is one
     * @param bool             $isMention Whether the text of the link begins with "@"
     */
    public function __construct(
        public int $line,
        public array $content,
        public ?string $url,
        public ?string $name = null,
        public bool $isMention = false,
    ) {}

    #[Override]
    public function withContent(array $content): self
    {
        return new self($this->line, $content, $this->url, $this->name, $this->isMention);
    }
}
