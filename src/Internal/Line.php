<?php

declare(strict_types=1);

namespace OireMark\Internal;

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
 * A classified line of the document.
 *
 * @internal
 */
final readonly class Line
{
    /**
     * @param LineKind|Tag $kind   A tag, if it stands alone on the line
     * @param string       $text   The line without its marker, trimmed at both ends. For a tag, its argument or title
     * @param string       $source The whole line, trimmed at both ends
     * @param string       $marker What makes the line more than text, such as "h2." or a code fence
     */
    public function __construct(
        public int $number,
        public LineKind|Tag $kind,
        public string $text,
        public string $source,
        public string $marker = '',
    ) {}

    /**
     * Tells whether the line has to be an entry if it stands directly in [fn] or [links]. Blank lines, comments and
     * closing tags do not. A [meta] has an error of its own, wherever it stands.
     */
    public function isEntry(): bool
    {
        return $this->kind instanceof Tag
            ? !in_array($this->kind->name, [TagName::Comment, TagName::Meta], true)
                && (!$this->kind->isClosing || $this->kind->name->isReserved())
            : $this->kind !== LineKind::Blank;
    }

    /**
     * Tells whether the line may follow [fn] or [links], which belong at the end of the document.
     *
     * @param TagName $other The other one of the two blocks
     */
    public function isAllowedAtEnd(TagName $other): bool
    {
        return $this->kind instanceof Tag
            ? $this->kind->name === TagName::Comment || $this->kind->name === $other
            : $this->kind === LineKind::Blank;
    }

    /**
     * Returns the line as text, for a marker that has no meaning where it stands.
     */
    public function asText(): self
    {
        return new self($this->number, LineKind::Text, $this->source, $this->source);
    }
}
