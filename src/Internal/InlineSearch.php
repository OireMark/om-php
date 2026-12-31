<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\InlineContainerNode;
use OireMark\Node\InlineNode;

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
 * Looks for nodes within a line.
 *
 * @internal
 */
final class InlineSearch
{
    /**
     * Tells whether there is a node of a class at any depth. The alt text of an image is not searched.
     *
     * @param list<InlineNode>         $content
     * @param class-string<InlineNode> $class
     */
    public static function contains(array $content, string $class): bool
    {
        return array_any($content, static fn(InlineNode $node): bool => $node instanceof $class
            || ($node instanceof InlineContainerNode && self::contains($node->content, $class)));
    }
}
