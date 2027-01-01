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
 * Recognizes tags in the text of a line.
 *
 * @internal
 */
final class TagReader
{
    public const string LANGUAGE_END = '[/lang]';

    /** What every opening tag of a language span begins with. */
    private const string LANGUAGE_START = '[lang';

    /**
     * Reads the tag between two brackets. Returns null if the text between them is not a tag.
     *
     * The argument is not copied, because brackets inside brackets would make that slow.
     *
     * @param int $opening The offset of the opening bracket
     * @param int $closing The offset of the bracket that closes it
     */
    public static function read(string $text, int $opening, int $closing): ?Tag
    {
        if (preg_match('~\\G\\[(/?)([a-z]++)([0-9]*+)(?=[\\] \\t])~', $text, $matches, 0, $opening) !== 1) {
            return null;
        }

        [$start, $slash, $letters, $digits] = $matches;
        $name = TagName::tryFrom($letters);
        $nameEnd = $opening + mb_strlen($start, '8bit');
        $argumentOffset = $nameEnd + strspn($text, " \t", $nameEnd);
        $isClosing = $slash !== '';
        $hasArgument = $nameEnd < $closing;

        if (
            $name === null
            || ($hasArgument && !self::isArgument($text, $argumentOffset, $closing))
            || ($digits !== '' && ($name !== TagName::Endnotes || $isClosing || $hasArgument))
            || !self::isForm($name, $isClosing, $hasArgument)
            || (($name === TagName::Code || $name === TagName::Language) && !CodeLanguage::isValid($text, $argumentOffset, $closing))
        ) {
            return null;
        }

        return new Tag($name, $isClosing, $argumentOffset);
    }

    /**
     * Tells whether the tag [/lang] stands at an offset.
     */
    public static function isLanguageEnd(string $text, int $offset): bool
    {
        return self::hasAt($text, self::LANGUAGE_END, $offset);
    }

    /**
     * Tells whether the text at an offset begins like the opening tag of a language span. read() tells whether it is one.
     */
    public static function isLanguageStart(string $text, int $offset): bool
    {
        return self::hasAt($text, self::LANGUAGE_START, $offset);
    }

    private static function hasAt(string $text, string $part, int $offset): bool
    {
        return substr_compare($text, $part, $offset, mb_strlen($part, '8bit')) === 0;
    }

    /**
     * Tells whether there is text before the closing bracket, and no whitespace directly before it.
     */
    private static function isArgument(string $text, int $start, int $closing): bool
    {
        return $start < $closing
            && $text[$closing - 1] !== "\t"
            && ($text[$closing - 1] !== ' ' || Escapes::isEscaped($text, $closing - 1));
    }

    /**
     * Tells whether a tag can be written this way: as a closing tag, or with an argument.
     */
    private static function isForm(TagName $name, bool $isClosing, bool $hasArgument): bool
    {
        if ($isClosing) {
            return !$hasArgument && $name !== TagName::Contents;
        }

        return !$hasArgument || match ($name) {
            TagName::Meta, TagName::Comment, TagName::Footnotes, TagName::Links => false,
            default => true,
        };
    }
}
