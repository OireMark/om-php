<?php

declare(strict_types=1);

namespace OireMark\Node;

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
 * A heading. In a parsed document it always has an ID, either a custom or a generated one.
 *
 * @psalm-api
 */
final readonly class Heading implements BlockNode
{
    /**
     * @param int              $level       From 1 to 6
     * @param list<InlineNode> $content
     * @param string|null      $customId    The ID that the author wrote after the text, as in "{#id}"
     * @param string|null      $generatedId The ID made from the text, if there is no custom one
     */
    public function __construct(
        public int $line,
        public int $level,
        public array $content,
        public ?string $customId = null,
        public ?string $generatedId = null,
    ) {}

    /**
     * Returns the ID of the heading in the HTML, or null if a tree built by hand gives it none.
     */
    public function id(): ?string
    {
        return $this->customId ?? $this->generatedId;
    }

    public function withGeneratedId(string $id): self
    {
        return new self($this->line, $this->level, $this->content, $this->customId, $id);
    }
}
