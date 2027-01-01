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
 * The names of the tags, except for the numbered references to notes. All other names in brackets are text.
 *
 * @internal
 */
enum TagName: string
{
    case Meta = 'meta';
    case Comment = 'comment';
    case Code = 'code';
    case Quote = 'quote';
    case Note = 'note';
    case More = 'more';
    case Definition = 'def';
    case Table = 'table';
    case Footnotes = 'fn';
    case Links = 'links';
    case Contents = 'toc';
    case Language = 'lang';

    case Endnotes = 'en';
    case Verse = 'verse';
    case Center = 'center';
    case Right = 'right';
    case Figure = 'figure';
    case Audio = 'audio';
    case Video = 'video';
    case Row = 'row';
    case Cell = 'cell';
    case Abbreviation = 'abbr';
    case Alert = 'alert';

    /** The message for a language tag without a code, which can stand within a line or begin a block. */
    public const string MISSING_LANGUAGE = 'The tag [lang] needs a language code, such as [lang fr].';

    /**
     * Tells whether the name is kept for a future version of the language, so that using it is an error.
     */
    public function isReserved(): bool
    {
        return match ($this) {
            self::Endnotes,
            self::Verse,
            self::Center,
            self::Right,
            self::Figure,
            self::Audio,
            self::Video,
            self::Row,
            self::Cell,
            self::Abbreviation,
            self::Alert => true,
            default => false,
        };
    }

    /**
     * Returns the feature that a block with this tag belongs to. A reserved tag has none, and is an error before anybody
     * asks for it.
     */
    public function feature(): OireMarkFeature
    {
        return match ($this) {
            self::Meta => OireMarkFeature::Meta,
            self::Comment => OireMarkFeature::Comments,
            self::Code => OireMarkFeature::CodeBlocks,
            self::Quote => OireMarkFeature::Quotes,
            self::Note => OireMarkFeature::Notes,
            self::More => OireMarkFeature::More,
            self::Definition => OireMarkFeature::DefinitionLists,
            self::Table => OireMarkFeature::Tables,
            self::Footnotes => OireMarkFeature::Footnotes,
            self::Links => OireMarkFeature::NamedAddresses,
            self::Contents => OireMarkFeature::TableOfContents,
            self::Language => OireMarkFeature::LangBlocks,
            self::Endnotes,
            self::Verse,
            self::Center,
            self::Right,
            self::Figure,
            self::Audio,
            self::Video,
            self::Row,
            self::Cell,
            self::Abbreviation,
            self::Alert => throw new LogicException(sprintf('The reserved tag [%s] belongs to no feature.', $this->value)),
        };
    }

    public function reservedMessage(): string
    {
        return sprintf('The tag [%s] is reserved for a future version of OireMark.', $this->value);
    }
}
