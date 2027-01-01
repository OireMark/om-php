<?php

declare(strict_types=1);

namespace OireMark\Internal;

use LogicException;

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
 * Finds the pairs of [lang xx] and [/lang] within a line. All other language tags in it are text or errors.
 *
 * A pair is always on one side of the brackets of a link or an image, because their text is read on its own.
 *
 * @internal
 */
final class LanguagePairs
{
    /** @var array<int, int> The offsets of the closing tags by those of the opening ones */
    private array $closings = [];

    /** @var list<int> The offsets of the links and images around the current tag, the innermost last */
    private array $links = [];

    /** @var list<int> The offsets of these links and of the open language tags, the innermost last */
    private array $open = [];

    public function __construct(private readonly string $text, private readonly BracketPairs $brackets)
    {
        if (!str_contains($text, TagReader::LANGUAGE_END)) {
            return;
        }

        foreach ($brackets->openings() as $opening) {
            $this->leaveLinks($opening);

            if ($brackets->addressEnd($opening) !== null) {
                $this->links[] = $opening;
                $this->open[] = $opening;
            } else {
                $this->addTag($opening);
            }
        }
    }

    /**
     * Returns the offset of the tag that closes the language tag at an offset, or null.
     */
    public function closing(int $opening): ?int
    {
        return $this->closings[$opening] ?? null;
    }

    /**
     * Drops the links that end before an offset, with the language tags that nothing in their text closes.
     */
    private function leaveLinks(int $offset): void
    {
        while ($this->links !== [] && $this->brackets->closing($this->links[count($this->links) - 1]) < $offset) {
            $link = array_pop($this->links);

            while ($this->open !== [] && array_pop($this->open) !== $link);
        }
    }

    private function addTag(int $opening): void
    {
        $closing = $this->brackets->closing($opening) ?? throw new LogicException('Nothing closes the brackets.');
        $tag = TagReader::read($this->text, $opening, $closing);

        if ($tag?->name !== TagName::Language) {
            return;
        }

        if (!$tag->isClosing) {
            if ($tag->hasArgument($closing)) {
                $this->open[] = $opening;
            }

            return;
        }

        $last = $this->open[count($this->open) - 1] ?? null;

        if ($last !== null && $this->brackets->addressEnd($last) === null) {
            array_pop($this->open);
            $this->closings[$last] = $opening;
        }
    }
}
