<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use OireMark\OireMarkProfile;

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
 * One case of the conformance suite.
 */
final readonly class ConformanceCase
{
    /**
     * @param string      $location       File name and line of the heading, for messages
     * @param string      $input          The document to convert, as bytes
     * @param string|null $backLinkSymbol Null if the case leaves the parser's default
     * @param string|null $taskLabel      Null if the case leaves the parser's default
     */
    public function __construct(
        public string $id,
        public string $location,
        public string $input,
        public Outcome $expected,
        public OireMarkProfile $profile = OireMarkProfile::Full,
        public ?string $backLinkSymbol = null,
        public ?string $taskLabel = null,
    ) {}
}
