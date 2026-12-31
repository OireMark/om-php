<?php

declare(strict_types=1);

namespace OireMark\Internal;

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
 * A cell of a table row whose text is not parsed yet.
 *
 * @internal
 */
final readonly class RawCell
{
    /**
     * @param bool     $isHeader Whether "||" opens the cell
     * @param string   $text     Everything up to the next delimiter
     * @param int|null $brace    The offset of the first closing brace in the text, if there is one. Escaped braces and
     *                           those in code spans do not count
     * @param bool     $endsLine Whether no delimiter follows the cell, so that its text ends the line
     */
    public function __construct(
        public bool $isHeader,
        public string $text,
        public ?int $brace,
        public bool $endsLine,
    ) {}
}
