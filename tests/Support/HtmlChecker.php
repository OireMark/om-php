<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use Dom\Element;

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
 * Checks what must be true of the HTML of every document, whatever is in it.
 *
 * It is stricter than a browser: everything has to be written the way HtmlRenderer does it, so that nothing from a
 * document can pass for a tag.
 */
final class HtmlChecker
{
    private const string TAG = '~<(/?)([a-z][a-z0-9]*+)((?: [a-z-]++(?:="(?:[^"<>&]|&(?:amp|lt|gt|quot);)*+")?+)*+)>~';
    private const array VOID_ELEMENTS = ['br', 'hr', 'img', 'input'];
    private const array NOTE_ROLES = ['doc-noteref', 'doc-backlink'];

    /**
     * Finds text that is not escaped, elements that are not closed or that a browser would move, IDs that are not
     * unique, and links from the parser that lead nowhere. Links that the author wrote are not checked.
     *
     * @return string|null The first problem, or null if there is none
     */
    public static function findProblem(string $html): ?string
    {
        if (!mb_check_encoding($html, 'UTF-8')) {
            return 'The HTML is not valid UTF-8.';
        }

        if (preg_match('/.{0,20}(?:[<>"]|&(?!(?:amp|lt|gt|quot);)).{0,20}/su', (string) preg_replace(self::TAG, '', $html), $match) === 1) {
            return sprintf('This is not escaped: %s', $match[0]);
        }

        preg_match_all(self::TAG, $html, $tags, PREG_SET_ORDER);
        $outline = '';
        $open = [];
        $ids = [];
        $targets = [];

        foreach ($tags as $tag) {
            $slash = $tag[1] ?? '';
            $name = $tag[2] ?? '';

            if ($slash !== '') {
                if (array_pop($open) !== $name) {
                    return sprintf('The tag </%s> does not close the innermost element.', $name);
                }

                continue;
            }

            $attributes = self::readAttributes($tag[3] ?? '');
            $id = $attributes['id'] ?? null;

            if ($id !== null) {
                if (isset($ids[$id]) || preg_match('/^$|\\s/u', $id) === 1) {
                    return sprintf('The ID "%s" is not unique or not valid.', $id);
                }

                $ids[$id] = true;
            }

            if (isset($attributes['aria-labelledby'])) {
                $targets[] = '#' . $attributes['aria-labelledby'];
            }

            if ($name === 'a' && self::isOwnLink($attributes, $open)) {
                $targets[] = $attributes['href'] ?? '';
            }

            $outline .= str_repeat(' ', count($open)) . $name . "\n";

            if (!in_array($name, self::VOID_ELEMENTS, true)) {
                $open[] = $name;
            }
        }

        if ($open !== []) {
            return sprintf('The element <%s> is not closed.', $open[count($open) - 1]);
        }

        foreach ($targets as $target) {
            if (!str_starts_with($target, '#') || !isset($ids[mb_substr($target, 1, null, '8bit')])) {
                return sprintf('There is nothing at "%s".', $target);
            }
        }

        return $outline === self::outline(HtmlComparer::parse($html), '') ? null : 'A browser would nest the elements differently.';
    }

    /**
     * @return array<string, string> The values by names, as they are written
     */
    private static function readAttributes(string $source): array
    {
        preg_match_all('/ ([a-z-]++)(?:="([^"]*+)")?+/', $source, $matches, PREG_SET_ORDER);

        $attributes = [];

        foreach ($matches as $match) {
            $attributes[$match[1] ?? ''] = $match[2] ?? '';
        }

        return $attributes;
    }

    /**
     * Tells whether the parser made a link: one to or from a footnote, or in a table of contents.
     *
     * @param array<string, string> $attributes
     * @param list<string>          $open       The elements around the link
     */
    private static function isOwnLink(array $attributes, array $open): bool
    {
        return in_array($attributes['role'] ?? '', self::NOTE_ROLES, true)
            || (in_array('nav', $open, true) && $open[count($open) - 1] === 'li');
    }

    /**
     * Lists the elements that the HTML parser found, one on each line.
     */
    private static function outline(Element $parent, string $indent): string
    {
        $outline = '';

        foreach ($parent->childNodes as $node) {
            if ($node instanceof Element) {
                $outline .= $indent . $node->localName . "\n" . self::outline($node, $indent . ' ');
            }
        }

        return $outline;
    }
}
