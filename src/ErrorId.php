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
 * The errors a document can have. The values are the IDs in Section 22 of the spec.
 *
 * The order is the spec's too: if several errors become certain on the same line, the first one is reported.
 *
 * @psalm-api
 */
enum ErrorId: string
{
    case InvalidUtf8 = 'invalid-utf8';
    case UnclosedBlock = 'unclosed-block';
    case MismatchedTag = 'mismatched-tag';
    case MetaNotFirst = 'meta-not-first';
    case NestingTooDeep = 'nesting-too-deep';
    case InvalidNesting = 'invalid-nesting';
    case FeatureNotInProfile = 'feature-not-in-profile';
    case BlockTagMidLine = 'block-tag-mid-line';
    case LangWithoutCode = 'lang-without-code';
    case DefWithoutTerm = 'def-without-term';
    case InvalidTocRange = 'invalid-toc-range';
    case TableWithoutTitle = 'table-without-title';
    case TableWithoutRows = 'table-without-rows';
    case InvalidSpan = 'invalid-span';
    case UnevenTableRow = 'uneven-table-row';
    case ReservedTag = 'reserved-tag';
    case DuplicateId = 'duplicate-id';
    case UnsafeUrl = 'unsafe-url';
    case InvalidImageSize = 'invalid-image-size';
    case UnnamedLinkedImage = 'unnamed-linked-image';
    case NestedLink = 'nested-link';
    case DuplicateLinkName = 'duplicate-link-name';
    case MoreWithoutTitle = 'more-without-title';
    case DefinitionWithoutTerm = 'definition-without-term';
    case TermWithoutDefinition = 'term-without-definition';
    case FootnoteBlockMisplaced = 'footnote-block-misplaced';
    case LinksBlockMisplaced = 'links-block-misplaced';
}
