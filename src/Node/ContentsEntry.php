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
 * A heading in a table of contents, with the headings nested under it. The line is that of the heading.
 *
 * @psalm-api
 */
final readonly class ContentsEntry implements Node
{
    /**
     * @param int                 $level     The level of the heading, from 1 to 6
     * @param string              $headingId The ID of the heading that the entry leads to
     * @param list<InlineNode>    $content   The text of the heading without links and footnote references
     * @param list<ContentsEntry> $entries
     */
    public function __construct(
        public int $line,
        public int $level,
        public string $headingId,
        public array $content,
        public array $entries = [],
    ) {}
}
