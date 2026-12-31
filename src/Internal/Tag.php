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
 * A tag in a line, such as "[note Title]" or "[/note]".
 *
 * @internal
 */
final readonly class Tag
{
    /**
     * @param int         $argumentOffset Where the argument or the title starts. Without one, this is the closing
     *                                    bracket
     * @param string|null $address        What follows the colon after a [quote] with a source
     */
    public function __construct(
        public TagName $name,
        public bool $isClosing,
        public int $argumentOffset,
        public ?string $address = null,
    ) {}

    /**
     * @param int $closing The offset of the closing bracket
     */
    public function hasArgument(int $closing): bool
    {
        return $this->argumentOffset < $closing;
    }

    public function withAddress(string $address): self
    {
        return new self($this->name, $this->isClosing, $this->argumentOffset, $address);
    }
}
