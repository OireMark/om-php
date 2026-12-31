<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;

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
 * Collects the errors that are found in the same line, and throws the one that the spec lists first (Section 22,
 * "Errors").
 *
 * @internal
 */
final class LineErrors
{
    private ?ErrorId $id = null;
    private string $message = '';

    public function __construct(private readonly int $line) {}

    public function add(ErrorId $id, string $message): void
    {
        if ($this->id === null || self::rank($id) < self::rank($this->id)) {
            $this->id = $id;
            $this->message = $message;
        }
    }

    /**
     * @throws OireMarkException If there is an error
     */
    public function throwFirst(): void
    {
        if ($this->id !== null) {
            throw new OireMarkException($this->id, $this->line, $this->message);
        }
    }

    private static function rank(ErrorId $id): int
    {
        return (int) array_search($id, ErrorId::cases(), true);
    }
}
