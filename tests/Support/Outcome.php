<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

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
 * What converting a document gives: HTML or an error, and warnings. Errors and warnings are written
 * as in the suite: the ID, a space and the line, for example "unclosed-block 3".
 */
final readonly class Outcome
{
    /**
     * @param string|null  $html     Null if the document has an error
     * @param string|null  $error    Null if the document is valid
     * @param list<string> $warnings
     */
    public function __construct(
        public ?string $html,
        public ?string $error,
        public array $warnings = [],
    ) {}
}
