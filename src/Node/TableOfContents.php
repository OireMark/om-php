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
 * A table of contents: [toc]. In a parsed document it has an ID if it has a title, because the title labels it.
 *
 * @psalm-api
 */
final readonly class TableOfContents implements BlockNode
{
    /**
     * @param int|null              $firstLevel The highest level of the headings to list, from 1 to 6. Null if the author
     *                                          gave no range, which stands for the two highest levels in the document
     * @param int|null              $lastLevel  The lowest level of the headings to list, or null without a range
     * @param list<InlineNode>|null $title
     * @param list<ContentsEntry>   $entries    The headings that are not nested under another one in the list
     */
    public function __construct(
        public int $line,
        public ?int $firstLevel = null,
        public ?int $lastLevel = null,
        public ?array $title = null,
        public ?string $id = null,
        public array $entries = [],
    ) {}

    /**
     * @param list<InlineNode> $title
     */
    public function withTitle(array $title): self
    {
        return new self($this->line, $this->firstLevel, $this->lastLevel, $title, $this->id, $this->entries);
    }

    public function withId(string $id): self
    {
        return new self($this->line, $this->firstLevel, $this->lastLevel, $this->title, $id, $this->entries);
    }

    /**
     * @param list<ContentsEntry> $entries
     */
    public function withEntries(array $entries): self
    {
        return new self($this->line, $this->firstLevel, $this->lastLevel, $this->title, $this->id, $entries);
    }
}
