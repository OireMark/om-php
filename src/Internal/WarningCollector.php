<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\OireMarkWarning;
use OireMark\WarningId;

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
 * Collects the warnings of one document.
 *
 * @internal
 */
final class WarningCollector
{
    /** @var list<OireMarkWarning> */
    private array $warnings = [];

    public function add(WarningId $id, int $line, string $message): void
    {
        $this->warnings[] = new OireMarkWarning($id, $line, $message);
    }

    /**
     * Warns about a block without content.
     *
     * @param int $line The line of its opening tag
     */
    public function addEmptyBlock(int $line): void
    {
        $this->add(WarningId::EmptyBlock, $line, 'The block is empty.');
    }

    /**
     * @return list<OireMarkWarning> In the order of the lines. On the same line, in the order in which they were added
     */
    public function all(): array
    {
        $warnings = $this->warnings;
        usort($warnings, static fn(OireMarkWarning $a, OireMarkWarning $b): int => $a->line <=> $b->line);

        return $warnings;
    }
}
