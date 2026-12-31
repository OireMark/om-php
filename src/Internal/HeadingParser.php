<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Exception\OireMarkException;
use OireMark\Node\Heading;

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
 * Parses the line of a heading: its level, its text, and the custom ID after the text.
 *
 * @internal
 */
final class HeadingParser
{
    /**
     * An ID in braces that ends the line. Without whitespace it is valid in HTML. Without backslashes and
     * backticks it cannot overlap an escape or a code span, so it can be taken off before the text is parsed.
     */
    private const string CUSTOM_ID = '/^\\{#([^\\p{Z}\\x{9}-\\x{D}\\x{85}{}\\\\`]+)\\}$/Du';

    /**
     * @throws OireMarkException
     */
    public static function parse(Line $line): Heading
    {
        [$text, $customId] = self::splitCustomId($line->text);

        return new Heading(
            $line->number,
            (int) $line->marker[1],
            InlineParser::parse($line->number, $text),
            $customId,
        );
    }

    /**
     * @return array{string, string|null} The text and the custom ID
     */
    private static function splitCustomId(string $text): array
    {
        $start = mb_strrpos($text, '{', 0, '8bit');

        if (
            $start === false
            || preg_match(self::CUSTOM_ID, mb_substr($text, $start, null, '8bit'), $matches) !== 1
            || Escapes::isEscaped($text, $start)
        ) {
            return [$text, null];
        }

        return [Escapes::trimEnd(mb_substr($text, 0, $start, '8bit')), $matches[1]];
    }
}
