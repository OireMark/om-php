<?php

declare(strict_types=1);

namespace OireMark\Internal;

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
 * Checks the language identifier of a code block, and the language code of a [lang] tag.
 *
 * @internal
 */
final class CodeLanguage
{
    /** These have a meaning of their own in the line. */
    private const string EXCLUDED = '[]\\`';

    /** Whitespace would make several classes of one, and no language code has any. */
    private const string WHITESPACE = '~' . Characters::WHITESPACE . '~';

    /**
     * Tells whether a part of a text is a single word that can name a language. An empty part is valid too: a
     * code block needs no language, and a [lang] tag without one is an error of its own.
     */
    public static function isValid(string $text, int $start, int $end): bool
    {
        // Only a part without brackets is copied, so tags inside each other do not make this slow.
        return $start + strcspn($text, self::EXCLUDED, $start) >= $end
            && preg_match(self::WHITESPACE, mb_substr($text, $start, $end - $start, '8bit')) !== 1;
    }
}
