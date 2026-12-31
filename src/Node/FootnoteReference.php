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
 * A reference to a footnote, such as [fn1].
 *
 * @psalm-api
 */
final readonly class FootnoteReference implements InlineNode
{
    /**
     * @param int|null    $label  The number of the footnote, or null if it is too large for any footnote to have it
     * @param string      $source What the author wrote. It is the output if there is no such footnote
     * @param string|null $id     Where the footnote links back to. Null if there is no such footnote
     */
    public function __construct(
        public int $line,
        public ?int $label,
        public string $source,
        public ?string $id = null,
    ) {}
}
