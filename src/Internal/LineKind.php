<?php

declare(strict_types=1);

namespace OireMark\Internal;

use LogicException;
use OireMark\OireMarkFeature;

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
 * What a line outside code blocks and comments begins with, if it is not a tag alone on the line.
 *
 * @internal
 */
enum LineKind
{
    case Blank;
    case Fence;
    case Heading;
    case HorizontalRule;
    case ListItem;
    case Term;
    case Definition;
    case TableRow;
    case ShortQuote;
    case Text;

    /**
     * Returns the feature that a line of this kind belongs to. Blank lines and text have none that could be missing:
     * every document of several lines may have them.
     */
    public function feature(): OireMarkFeature
    {
        return match ($this) {
            self::Fence => OireMarkFeature::CodeBlocks,
            self::Heading => OireMarkFeature::Headings,
            self::HorizontalRule => OireMarkFeature::HorizontalRules,
            self::ListItem => OireMarkFeature::Lists,
            self::Term, self::Definition => OireMarkFeature::DefinitionLists,
            self::TableRow => OireMarkFeature::Tables,
            self::ShortQuote => OireMarkFeature::ShortQuotes,
            self::Blank, self::Text => throw new LogicException('Blank lines and text are always allowed.'),
        };
    }
}
