<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Exception\OireMarkException;
use OireMark\Node\BlockNode;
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
 * Builds the blocks of one document in a single pass over its lines. Each scanner is used once.
 *
 * The content of a line is parsed together with the line, so errors are found in the order of the document.
 *
 * @internal
 */
final class BlockScanner
{
    private const string WHITESPACE = " \t";

    /** @var list<BlockNode> */
    private array $blocks = [];

    /** The paragraph that the next line of text continues. */
    private ?ParagraphBuilder $paragraph = null;

    /**
     * @param iterable<int, string> $lines The lines by their numbers
     *
     * @throws OireMarkException
     *
     * @return list<BlockNode>
     */
    public function scan(iterable $lines): array
    {
        foreach ($lines as $number => $line) {
            $this->scanLine($number, mb_trim($line, self::WHITESPACE, '8bit'));
        }

        $this->closeParagraph();

        return $this->blocks;
    }

    private function scanLine(int $number, string $line): void
    {
        if ($line === '') {
            $this->closeParagraph();

            return;
        }

        $this->addText($number, self::parseInline($number, $line));
    }

    /**
     * @param list<InlineNode> $content
     */
    private function addText(int $number, array $content): void
    {
        if ($this->paragraph === null) {
            $this->paragraph = new ParagraphBuilder($number, $content);

            return;
        }

        $this->paragraph->addLine($number, $content);
    }

    private function closeParagraph(): void
    {
        if ($this->paragraph !== null) {
            $this->blocks[] = $this->paragraph->build();
            $this->paragraph = null;
        }
    }

    /**
     * @return list<InlineNode>
     */
    private static function parseInline(int $number, string $text): array
    {
        return [new Text($number, $text)];
    }
}
