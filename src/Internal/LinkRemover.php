<?php

declare(strict_types=1);

namespace OireMark\Internal;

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
 * Reduces links to their text where a link cannot stand, as in the title of [more] (Section 21 of the spec,
 * "Titles").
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
        $builder = new InlineBuilder($line);

        foreach ($content as $node) {
            $isLink = $node instanceof Link && $node->url !== null;

            foreach ($isLink ? self::remove($line, $node->content) : [$node] as $part) {
                if ($part instanceof Text) {
                    $builder->addText($part->text);
                } elseif ($part instanceof InlineContainerNode && !$isLink) {
                    $builder->addNode($part->withContent(self::remove($line, $part->content)));
                } else {
                    $builder->addNode($part);
                }
            }
        }

        return $builder->build();
    }
}
