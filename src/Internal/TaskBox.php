<?php

declare(strict_types=1);

namespace OireMark\Internal;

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
 * Reads the box that makes a list item a task (Section 9 of the spec, "Task Items").
 *
 * @internal
 */
final class TaskBox
{
    /** An open box needs whitespace in it. The space after a box is always followed by content, as the text is trimmed. */
    private const string BOX = '/^\\[(?:[ \\t]++|[ \\t]*+(x)[ \\t]*+)\\][ \\t]++/';

    /**
     * Takes a box off the front of an item.
     *
     * @param string $text The text after the list marker, trimmed at both ends
     *
     * @return array{TaskState|null, string} The state, or null without a box, and the text after the box
     */
    public static function split(string $text): array
    {
        if (preg_match(self::BOX, $text, $matches) !== 1) {
            return [null, $text];
        }

        return [
            isset($matches[1]) ? TaskState::Done : TaskState::Open,
            mb_substr($text, mb_strlen($matches[0], '8bit'), null, '8bit'),
        ];
    }
}
