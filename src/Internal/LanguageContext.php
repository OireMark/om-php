<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\Direction;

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
 * What the text around a line or a language span means for the [lang] tags in it.
 *
 * @internal
 */
final readonly class LanguageContext
{
    /**
     * @param Direction $direction The direction of the innermost language around the text
     * @param bool      $isInBlock Whether a [lang] block is open around the text, at any distance
     */
    private function __construct(public Direction $direction, public bool $isInBlock) {}

    /**
     * @param string|null $language The language of the document, if it is known
     */
    public static function ofDocument(?string $language = null): self
    {
        return new self($language === null ? Direction::LeftToRight : TextDirection::of($language), false);
    }

    public function enterBlock(string $language): self
    {
        return new self(TextDirection::of($language), true);
    }

    public function enterSpan(string $language): self
    {
        return new self(TextDirection::of($language), $this->isInBlock);
    }

    /**
     * Returns the direction of this text if it differs from that of the text around it.
     */
    public function directionWithin(self $outer): ?Direction
    {
        return $this->direction === $outer->direction ? null : $this->direction;
    }
}
