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
 * A feature that a profile or an application can allow or leave out.
 *
 * The cases are the rows of the feature matrix in Section 23 of the spec, in the same order.
 *
 * @psalm-api
 */
enum OireMarkFeature
{
    case InlineFormatting;

    /** Links and images. */
    case Links;

    /** The [links] block and the references to its names. */
    case NamedAddresses;

    case Escapes;

    /** [lang] within a line. */
    case LangSpans;

    /** Paragraphs and line breaks. */
    case Paragraphs;

    /** Lists of all types, including task items. */
    case Lists;

    case CodeBlocks;

    /** Quotes in the bracket form. */
    case Quotes;

    /** Quotes in the short form, with ">". */
    case ShortQuotes;

    case HorizontalRules;
    case Headings;

    /** Tables, with or without a caption. */
    case Tables;

    case Notes;
    case DefinitionLists;

    /** Expandable content, [more]. */
    case More;

    case Comments;

    /** [lang] around blocks. */
    case LangBlocks;

    /** The [meta] block. */
    case Meta;

    case Footnotes;
    case TableOfContents;
}
