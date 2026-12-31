<?php

declare(strict_types=1);

namespace OireMark\Node;

use OireMark\OireMarkFeature;
use OireMark\OireMarkWarning;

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
 * A parsed document: the root of the tree.
 *
 * @psalm-api
 */
final readonly class Document
{
    /**
     * @param list<BlockNode>          $blocks
     * @param list<OireMarkFeature>    $features  The features the document was allowed to use, after its own profile was
     *                                            applied. Without Paragraphs, the document is a single line
     * @param list<OireMarkWarning>    $warnings  In the order of the document
     * @param array<string, string>    $meta      The values of the [meta] block by their keys. Only keys that the
     *                                            spec knows, and only values that are not blank
     * @param list<LinkDefinition>     $links     The named addresses, whether or not something uses them
     * @param list<FootnoteDefinition> $footnotes In the order of their labels, whether or not something refers to them
     */
    public function __construct(
        public array $blocks,
        public array $features,
        public array $warnings = [],
        public array $meta = [],
        public array $links = [],
        public array $footnotes = [],
    ) {}
}
