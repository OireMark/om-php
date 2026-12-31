<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\InlineNode;
use OireMark\Node\ItemList;
use OireMark\Node\ListItem;
use OireMark\Node\TaskState;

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
 * The last item of an open list, which the next lines can continue.
 *
 * @internal
 */
final class OpenItem
{
    private readonly ParagraphBuilder $text;

    /** @var list<ItemList> */
    private array $lists = [];

    /**
     * @param list<InlineNode> $content The content of the first line
     */
    public function __construct(
        public readonly int $line,
        array $content,
        private readonly ?TaskState $task,
    ) {
        $this->text = new ParagraphBuilder($line, $content);
    }

    /**
     * @param list<InlineNode> $content
     */
    public function addLine(int $line, array $content): void
    {
        $this->text->addLine($line, $content);
    }

    public function addList(ItemList $list): void
    {
        $this->lists[] = $list;
    }

    /**
     * @param int|null $value The number of the item, if it does not follow the item before
     */
    public function build(?int $value): ListItem
    {
        return new ListItem($this->line, $this->text->build()->content, $this->lists, $value, $this->task);
    }
}
