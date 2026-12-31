<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\CodeBlock;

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
 * An open code block or comment. Its lines are not parsed, only compared with the line that closes it.
 *
 * @internal
 */
final class LiteralBlock
{
    /** @var list<string> */
    private array $lines = [];

    /**
     * @param int    $line   The line that opens the block
     * @param string $closer The line that closes it. If it is a fence, a longer one does too
     */
    private function __construct(
        public readonly int $line,
        private readonly string $closer,
        private readonly ?string $language = null,
        private readonly bool $isComment = false,
    ) {}

    /**
     * @param string $closer   "[/code]" or the opening fence
     * @param string $language The identifier of the language, or an empty string
     */
    public static function code(int $line, string $closer, string $language): self
    {
        return new self($line, $closer, $language === '' ? null : $language);
    }

    public static function comment(int $line): self
    {
        return new self($line, '[/comment]', isComment: true);
    }

    /**
     * @param string $line A line of the document as it is written
     */
    public function isClosedBy(string $line): bool
    {
        $text = mb_trim($line, " \t", '8bit');

        return $text === $this->closer
            || ($this->closer[0] === '`' && str_starts_with($text, $this->closer) && mb_trim($text, '`', '8bit') === '');
    }

    public function addLine(string $line): void
    {
        if (!$this->isComment) {
            $this->lines[] = $line . "\n";
        }
    }

    /**
     * Returns the code block, or null for a comment, which leaves nothing in the tree.
     */
    public function build(): ?CodeBlock
    {
        return $this->isComment ? null : new CodeBlock($this->line, implode('', $this->lines), $this->language);
    }
}
