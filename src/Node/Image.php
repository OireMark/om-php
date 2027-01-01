<?php

declare(strict_types=1);

namespace OireMark\Node;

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
 * An image: ![alt text]:address, with an optional size in braces before the colon.
 *
 * @psalm-api
 */
final readonly class Image implements InlineNode
{
    /**
     * @param string           $alt     The alt text. It is empty for a decorative image
     * @param string|null      $url     The normalized address, or null if the name is not defined
     * @param string|null      $name    The name that stands for the address, if there is one
     * @param int|null         $width   The width in pixels
     * @param int|null         $height  The height in pixels
     * @param list<InlineNode> $content The alt text with its formatting. It is shown instead of the image if the name
     *                                  is not defined
     * @param string           $size    The size as the author wrote it, with its braces, or an empty string. It is
     *                                  shown after the alt text if the name is not defined
     */
    public function __construct(
        public int $line,
        public string $alt,
        public ?string $url,
        public ?string $name = null,
        public ?int $width = null,
        public ?int $height = null,
        public array $content = [],
        public string $size = '',
    ) {}
}
