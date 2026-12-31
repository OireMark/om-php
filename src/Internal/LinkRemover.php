<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\FootnoteReference;
use OireMark\Node\InlineContainerNode;
use OireMark\Node\InlineNode;
use OireMark\Node\Link;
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
 * Reduces links to their text where a link cannot stand: in the title of [more] (Section 21 of the spec, "Titles") and
 * in a table of contents (Section 18, "Rules").
 *
 * @internal
 */
final class LinkRemover
{
    /**
     * Links whose name is not defined stay, because they are only text: the renderer writes them as they were typed.
     * So the names have to be resolved before.
     *
     * @param list<InlineNode> $content
     *
     * @return list<InlineNode>
     */
    public static function remove(int $line, array $content): array
    {
        return self::reduce($line, $content, false);
    }

    /**
     * Reduces all links to their text, even if their name is not defined, and leaves out all footnote references. What
     * counts is how they are written, as in the ID of a heading.
     *
     * @param list<InlineNode> $content
     *
     * @return list<InlineNode>
     */
    public static function removeAll(int $line, array $content): array
    {
        return self::reduce($line, $content, true);
    }

    /**
     * @param list<InlineNode> $content
     * @param bool             $withUndefined Whether to remove footnote references and links without an address too
     *
     * @return list<InlineNode>
     */
    private static function reduce(int $line, array $content, bool $withUndefined): array
    {
        $builder = new InlineBuilder($line);

        foreach ($content as $node) {
            if ($withUndefined && $node instanceof FootnoteReference) {
                continue;
            }

            $isLink = $node instanceof Link && ($withUndefined || $node->url !== null);

            foreach ($isLink ? self::reduce($line, $node->content, $withUndefined) : [$node] as $part) {
                if ($part instanceof Text) {
                    $builder->addText($part->text);
                } elseif ($part instanceof InlineContainerNode && !$isLink) {
                    $builder->addNode($part->withContent(self::reduce($line, $part->content, $withUndefined)));
                } else {
                    $builder->addNode($part);
                }
            }
        }

        return $builder->build();
    }
}
