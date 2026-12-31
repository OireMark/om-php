<?php

declare(strict_types=1);

namespace OireMark\Internal;

use InvalidArgumentException;
use OireMark\Node\Code;
use OireMark\Node\FootnoteReference;
use OireMark\Node\Image;
use OireMark\Node\InlineContainerNode;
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
 * Reduces inline content to its text, as the ID of a heading needs it (Section 3 of the spec, "Auto-Generated
 * IDs", rule 1).
 *
 * @internal
 */
final class PlainText
{
    /**
     * @param list<InlineNode> $content
     */
    public static function of(array $content): string
    {
        return implode('', array_map(self::ofNode(...), $content));
    }

    /**
     * Tells whether a link with this content names a person: whether its text begins with "@" (Section 7 of the spec,
     * "Mentions").
     *
     * @param list<InlineNode> $content
     */
    public static function isMention(array $content): bool
    {
        return str_starts_with(self::of($content), '@');
    }

    private static function ofNode(InlineNode $node): string
    {
        return match (true) {
            $node instanceof Text => $node->text,
            $node instanceof Code => $node->code,
            $node instanceof Image => $node->alt,
            $node instanceof FootnoteReference => '',
            $node instanceof InlineContainerNode => self::of($node->content),
            default => throw new InvalidArgumentException(sprintf('The text of %s is not defined.', $node::class)),
        };
    }
}
