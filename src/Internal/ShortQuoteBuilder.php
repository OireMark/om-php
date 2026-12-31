<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\InlineNode;
use OireMark\Node\Paragraph;
use OireMark\Node\ShortQuote;
use Override;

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
 * Collects the lines of one quote in the short form.
 *
 * @internal
 */
final class ShortQuoteBuilder implements LeafBuilder
{
    /** @var list<Paragraph> */
    private array $paragraphs = [];
    private ?ParagraphBuilder $paragraph = null;

    public function __construct(private readonly int $line) {}

    /**
     * @param list<InlineNode> $content
     */
    public function addLine(int $line, array $content): void
    {
        if ($this->paragraph === null) {
            $this->paragraph = new ParagraphBuilder($line, $content);

            return;
        }

        $this->paragraph->addLine($line, $content);
    }

    public function endParagraph(): void
    {
        if ($this->paragraph !== null) {
            $this->paragraphs[] = $this->paragraph->build();
            $this->paragraph = null;
        }
    }

    #[Override]
    public function build(): ShortQuote
    {
        $this->endParagraph();

        return new ShortQuote($this->line, $this->paragraphs);
    }
}
