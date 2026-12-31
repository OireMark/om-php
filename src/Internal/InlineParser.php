<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Exception\OireMarkException;
use OireMark\Node\InlineNode;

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
 * Parses text within a line: the content of a paragraph line, a list item, a heading, a table cell or a title.
 *
 * No inline markup reaches over the end of a line, so each line is parsed on its own.
 *
 * @internal
 */
final class InlineParser
{
    /**
     * @param int    $line The line of the document
     * @param string $text Valid UTF-8 without line ends, trimmed at both ends
     *
     * @throws OireMarkException
     *
     * @return list<InlineNode>
     */
    public static function parse(int $line, string $text): array
    {
        return MarkerPairer::build($line, (new InlineTokenizer($line, $text))->tokenize());
    }
}
