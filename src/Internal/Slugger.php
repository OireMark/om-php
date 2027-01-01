<?php

declare(strict_types=1);

namespace OireMark\Internal;

use Closure;
use Normalizer;
use UnexpectedValueException;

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
 * Makes IDs from the text of headings (Section 3 of the spec, "Auto-Generated IDs" and "Custom ID Functions").
 *
 * The IDs are not unique yet. That is the task of IdAssigner.
 *
 * @internal
 */
final readonly class Slugger
{
    private const string FALLBACK = 'section';

    /** Runs of characters with the Unicode property White_Space. */
    private const string WHITESPACE = '/[' . Characters::WHITESPACE_CLASS . ']+/u';

    /**
     * @param (Closure(string, string|null): string)|null $function The application's own function, if it has one
     */
    public function __construct(private ?Closure $function = null) {}

    /**
     * @param string      $text     The text of the heading without markup
     * @param string|null $language The language of the document, if it is known
     *
     * @throws UnexpectedValueException If the application's function returns invalid UTF-8
     */
    public function slug(string $text, ?string $language): string
    {
        $slug = $this->function === null
            ? self::generate($text)
            : self::callFunction($this->function, $text, $language);

        return $slug === '' ? self::FALLBACK : $slug;
    }

    private static function generate(string $text): string
    {
        $normalized = Normalizer::normalize($text, Normalizer::FORM_C);
        $slug = mb_convert_case($normalized === false ? $text : $normalized, MB_CASE_LOWER_SIMPLE, 'UTF-8');
        $slug = (string) preg_replace(
            [self::WHITESPACE, '/[^\\p{L}\\p{M}\\p{N}-]+/u', '/-{2,}/'],
            ['-', '', '-'],
            $slug,
        );

        return mb_trim($slug, '-', '8bit');
    }

    /**
     * @param Closure(string, string|null): string $function
     */
    private static function callFunction(Closure $function, string $text, ?string $language): string
    {
        $slug = preg_replace(self::WHITESPACE, '-', $function($text, $language));

        return $slug ?? throw new UnexpectedValueException('The function for heading IDs returned invalid UTF-8.');
    }
}
