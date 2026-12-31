<?php

declare(strict_types=1);

namespace OireMark\Node;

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
 * Text in another language within a line: [lang fr]text[/lang].
 *
 * @psalm-api
 */
final readonly class LangSpan implements InlineContainerNode
{
    /**
     * @param string           $language  The language code as the author wrote it
     * @param list<InlineNode> $content
     * @param Direction|null   $direction The direction of the text, if it differs from that of the text around it
     */
    public function __construct(
        public int $line,
        public string $language,
        public array $content,
        public ?Direction $direction = null,
    ) {}

    #[Override]
    public function withContent(array $content): self
    {
        return new self($this->line, $this->language, $content, $this->direction);
    }
}
