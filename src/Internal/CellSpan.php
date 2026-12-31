<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;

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
 * How many columns and rows a cell of a table covers, as in {2x3}, {2} or {x3}.
 *
 * @internal
 */
final readonly class CellSpan
{
    public function __construct(
        public int $columns = 1,
        public int $rows = 1,
    ) {}

    /**
     * @param string $source The span with its braces
     */
    public static function read(string $source, LineErrors $errors): self
    {
        if (preg_match(ImageSize::PATTERN, $source, $matches, PREG_UNMATCHED_AS_NULL) !== 1) {
            $errors->add(ErrorId::InvalidSpan, 'The span of a cell must look like {2x3}, {2} or {x3}.');

            return new self();
        }

        return new self((int) ($matches[1] ?? 1), (int) ($matches[2] ?? 1));
    }
}
