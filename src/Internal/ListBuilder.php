<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\ItemList;
use OireMark\WarningId;
use Override;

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
 * Collects the items of one list at the top level, with all lists nested in them.
 *
 * @internal
 */
final class ListBuilder implements TextBuilder
{
    /** @var non-empty-list<OpenList> The outermost one is the first. Each stands in the last item of the one before */
    private array $lists;

    /**
     * @param ListMarker $marker The marker of the first item, which is at the first level
     */
    public function __construct(ListMarker $marker, OpenItem $item, private readonly WarningCollector $warnings)
    {
        $this->lists = [new OpenList($marker, $item)];
    }

    /**
     * Tells whether an item with this marker continues one of the open lists, so that it is not the first one.
     */
    public function hasListFor(ListMarker $marker): bool
    {
        $list = $this->lists[$marker->depth() - 1] ?? null;

        return $list?->isOrdered === $marker->isOrdered() && $this->hasParentFor($marker);
    }

    /**
     * Tells whether the path of the marker leads to an open item, one level above the marker's own.
     */
    public function hasParentFor(ListMarker $marker): bool
    {
        $depth = $marker->depth();

        if ($depth > count($this->lists) + 1) {
            return false;
        }

        $parents = array_slice($this->lists, 0, $depth - 1);

        return array_all(
            $parents,
            static fn(OpenList $list, int $level): bool => $list->isOrdered === ($marker->path[$level] === '#'),
        );
    }

    /**
     * Adds an item to the list it continues, or to a new list in its parent.
     *
     * @param ListMarker $marker A marker with a parent or, at the first level, one that continues the list
     */
    public function addItem(ListMarker $marker, OpenItem $item): void
    {
        $depth = $marker->depth();
        $continues = $this->hasListFor($marker);
        $this->closeBelow($continues ? $depth : $depth - 1);

        if ($continues) {
            $list = $this->innermost();
            $this->checkNumber($marker, $list->number(), $item->line);
            $list->addItem($item, $marker->number());
        } else {
            $this->lists[] = new OpenList($marker, $item);
        }

        $this->checkPrefix($marker, $item->line);
    }

    #[Override]
    public function addLine(int $line, array $content): void
    {
        $this->innermost()->item()->addLine($line, $content);
    }

    #[Override]
    public function build(): ItemList
    {
        $this->closeBelow(1);

        return $this->lists[0]->build();
    }

    /**
     * Finishes the lists that are nested deeper than a level.
     */
    private function closeBelow(int $depth): void
    {
        while (count($this->lists) > max(1, $depth)) {
            $list = array_pop($this->lists)->build();
            $this->innermost()->item()->addList($list);
        }
    }

    private function innermost(): OpenList
    {
        return $this->lists[count($this->lists) - 1];
    }

    private function checkNumber(ListMarker $marker, int $previous, int $line): void
    {
        $number = $marker->number();

        if ($number !== null && $number !== $previous + 1) {
            $this->warnings->add(
                WarningId::ListNumberJump,
                $line,
                sprintf('List item number %d does not follow %d.', $number, $previous),
            );
        }
    }

    /**
     * Compares the numbers before the last one with those of the parent items.
     */
    private function checkPrefix(ListMarker $marker, int $line): void
    {
        $written = array_slice($marker->numbers, 0, -1);
        $actual = array_map(
            static fn(OpenList $list): int => $list->number(),
            array_slice($this->lists, 0, count($written)),
        );

        if ($written !== $actual) {
            $this->warnings->add(
                WarningId::ListNumberPrefix,
                $line,
                sprintf(
                    'The number begins with "%s.", but the item belongs to "%s.".',
                    implode('.', $written),
                    implode('.', $actual),
                ),
            );
        }
    }
}
