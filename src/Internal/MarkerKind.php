<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\Deleted;
use OireMark\Node\Emphasis;
use OireMark\Node\Highlight;
use OireMark\Node\InlineNode;
use OireMark\Node\Inserted;
use OireMark\Node\Keyboard;
use OireMark\Node\Strong;
use OireMark\Node\Subscript;
use OireMark\Node\Superscript;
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
 * The formatting markers. A run of marker characters is a marker only if it equals one of the values.
 *
 * @internal
 */
enum MarkerKind: string
{
    case Strong = '*';
    case Emphasis = '_';
    case Underline = '__';
    case Deleted = '-';
    case Inserted = '+';
    case Subscript = '~';
    case Superscript = '^';
    case Keyboard = '=';
    case Highlight = '==';

    /**
     * Tells whether the marker may stand between letters or digits, as in H~2~O.
     */
    public function isAllowedInWords(): bool
    {
        return $this === self::Subscript || $this === self::Superscript;
    }

    /**
     * @param list<InlineNode> $content
     */
    public function createNode(int $line, array $content): InlineNode
    {
        return match ($this) {
            self::Strong => new Strong($line, $content),
            self::Emphasis => new Emphasis($line, $content),
            self::Underline => new Underline($line, $content),
            self::Deleted => new Deleted($line, $content),
            self::Inserted => new Inserted($line, $content),
            self::Subscript => new Subscript($line, $content),
            self::Superscript => new Superscript($line, $content),
            self::Keyboard => new Keyboard($line, $content),
            self::Highlight => new Highlight($line, $content),
        };
    }
}
