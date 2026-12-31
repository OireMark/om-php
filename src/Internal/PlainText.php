<?php

declare(strict_types=1);

namespace OireMark\Internal;

use InvalidArgumentException;
use OireMark\Node\Code;
use OireMark\Node\Deleted;
use OireMark\Node\Emphasis;
use OireMark\Node\Highlight;
use OireMark\Node\InlineNode;
use OireMark\Node\Inserted;
use OireMark\Node\Keyboard;
use OireMark\Node\Strong;
use OireMark\Node\Subscript;
use OireMark\Node\Superscript;
use OireMark\Node\Text;
use OireMark\Node\Underline;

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

    private static function ofNode(InlineNode $node): string
    {
        return match (true) {
            $node instanceof Text => $node->text,
            $node instanceof Code => $node->code,
            $node instanceof Strong,
            $node instanceof Emphasis,
            $node instanceof Underline,
            $node instanceof Deleted,
            $node instanceof Inserted,
            $node instanceof Subscript,
            $node instanceof Superscript,
            $node instanceof Keyboard,
            $node instanceof Highlight => self::of($node->content),
            default => throw new InvalidArgumentException(sprintf('The text of %s is not defined.', $node::class)),
        };
    }
}
