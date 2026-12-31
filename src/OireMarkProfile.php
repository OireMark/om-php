<?php

declare(strict_types=1);

namespace OireMark;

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
 * A standard parser profile: which features a document may use (spec Section 23).
 *
 * @psalm-api
 */
enum OireMarkProfile: string
{
    case Inline = 'inline';
    case Basic = 'basic';
    case Standard = 'standard';
    case Full = 'full';

    /**
     * @return list<OireMarkFeature> The features the profile allows
     */
    public function features(): array
    {
        return match ($this) {
            self::Inline => [
                OireMarkFeature::InlineFormatting,
                OireMarkFeature::Links,
                OireMarkFeature::Escapes,
                OireMarkFeature::LangSpans,
            ],
            self::Basic => [
                ...self::Inline->features(),
                OireMarkFeature::Paragraphs,
                OireMarkFeature::Lists,
                OireMarkFeature::CodeBlocks,
                OireMarkFeature::Quotes,
                OireMarkFeature::ShortQuotes,
                OireMarkFeature::HorizontalRules,
                OireMarkFeature::Comments,
                OireMarkFeature::Meta,
            ],
            self::Standard => [
                ...self::Basic->features(),
                OireMarkFeature::NamedAddresses,
                OireMarkFeature::Headings,
                OireMarkFeature::Tables,
                OireMarkFeature::Notes,
                OireMarkFeature::DefinitionLists,
                OireMarkFeature::More,
                OireMarkFeature::LangBlocks,
            ],
            self::Full => OireMarkFeature::cases(),
        };
    }
}
