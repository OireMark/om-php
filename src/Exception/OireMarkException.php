<?php

declare(strict_types=1);

namespace OireMark\Exception;

use Exception;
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
 * The first error in a document.
 *
 * getLine() returns the line of the document, counted from 1, and not of the PHP code that found the error.
 *
 * @psalm-api
 */
final class OireMarkException extends Exception
{
    /**
     * @param int    $line    The line of the document, counted from 1
     * @param string $message A description for people. It can change in any version, so check the ID instead
     */
    public function __construct(
        public readonly ErrorId $id,
        int $line,
        string $message,
    ) {
        parent::__construct($message);
        $this->line = $line;
    }
}
