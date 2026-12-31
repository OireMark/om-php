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
 * The warnings a document can get. The values are the IDs in Section 22 of the spec, in the same order.
 *
 * @psalm-api
 */
enum WarningId: string
{
    case FootnoteUndefined = 'footnote-undefined';
    case FootnoteUnused = 'footnote-unused';
    case FootnoteDuplicate = 'footnote-duplicate';
    case LinkUndefined = 'link-undefined';
    case LinkUnused = 'link-unused';
    case ListNumberJump = 'list-number-jump';
    case ListNumberPrefix = 'list-number-prefix';
    case EmptyHeading = 'empty-heading';
    case HeadingMissingSpace = 'heading-missing-space';
    case MetaUnknownKey = 'meta-unknown-key';
    case EmptyBlock = 'empty-block';
    case ProfileMismatch = 'profile-mismatch';
}
