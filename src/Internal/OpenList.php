<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\ItemList;
use OireMark\Node\ListItem;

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
 * One level of a list that is not finished: its items, and the count of their numbers.
 *
 * @internal
 */
final class OpenList
{
    public readonly bool $isOrdered;
    private readonly int $line;
    private readonly int $start;
    private readonly ?string $style;

    /** The number of the last item. */
    private int $number;

    /** The number of the last item, if it does not follow the item before. */
    private ?int $value = null;

    /** @var list<ListItem> All items but the last one */
    private array $items = [];

    /**
     * @param ListMarker $marker The marker of the first item
     */
    public function __construct(ListMarker $marker, private OpenItem $item)
    {
        $this->isOrdered = $marker->isOrdered();
        $this->line = $item->line;
        $this->start = $marker->number() ?? 1;
        $this->style = $marker->hint === '1' ? null : $marker->hint;
        $this->number = $this->start;
    }

    public function number(): int
    {
        return $this->number;
    }

    /**
     * Returns the item that is still open.
     */
    public function item(): OpenItem
    {
        return $this->item;
    }

    /**
     * @param int|null $number The number that the author wrote, if any
     */
    public function addItem(OpenItem $item, ?int $number): void
    {
        $this->items[] = $this->item->build($this->value);
        $this->item = $item;

        $next = $this->number + 1;
        $this->number = $number ?? $next;
        $this->value = $this->number === $next ? null : $this->number;
    }

    public function build(): ItemList
    {
        return new ItemList(
            $this->line,
            $this->isOrdered,
            [...$this->items, $this->item->build($this->value)],
            $this->start,
            $this->style,
        );
    }
}
