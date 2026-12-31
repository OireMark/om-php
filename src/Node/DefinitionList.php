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
 * A list of terms with their definitions, in the short form, the long form, or both.
 *
 * @psalm-api
 */
final readonly class DefinitionList implements BlockNode
{
    /**
     * @param list<DefinitionEntry> $entries In the order of the document. A definition belongs to the terms above it
     */
    public function __construct(
        public int $line,
        public array $entries,
    ) {}
}
