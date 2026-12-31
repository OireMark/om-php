<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\InlineNode;
use OireMark\Node\Text;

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
 * Collects inline content and joins neighboring pieces of text into one node.
 *
 * @internal
 */
final class InlineBuilder
{
    /** @var list<InlineNode> */
    private array $nodes = [];
    private string $text = '';

    public function __construct(private readonly int $line) {}

    public function addText(string $text): void
    {
        $this->text .= $text;
    }

    public function addNode(InlineNode $node): void
    {
        $this->finishText();
        $this->nodes[] = $node;
    }

    /**
     * @return list<InlineNode>
     */
    public function build(): array
    {
        $this->finishText();

        return $this->nodes;
    }

    private function finishText(): void
    {
        if ($this->text !== '') {
            $this->nodes[] = new Text($this->line, $this->text);
            $this->text = '';
        }
    }
}
