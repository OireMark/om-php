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
 * An item of a list, with the lists nested in it.
 *
 * @psalm-api
 */
final readonly class ListItem implements Node
{
    /**
     * @param list<InlineNode> $content
     * @param list<ItemList>   $lists   Usually one. There are several if the type changes between nested items
     * @param int|null         $value   The number of the item, if it does not follow the number of the item before
     * @param TaskState|null   $task    Null if the item is not a task
     */
    public function __construct(
        public int $line,
        public array $content,
        public array $lists = [],
        public ?int $value = null,
        public ?TaskState $task = null,
    ) {}
}
