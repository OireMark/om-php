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
 * A footnote: a line of the [fn] block.
 *
 * @psalm-api
 */
final readonly class FootnoteDefinition implements Node
{
    /**
     * @param list<InlineNode> $content
     * @param string|null      $backLinkId The ID of the first reference. Null if nothing refers to the footnote
     */
    public function __construct(
        public int $line,
        public int $label,
        public array $content,
        public ?string $backLinkId = null,
    ) {}

    public function id(): string
    {
        return "fn{$this->label}";
    }
}
