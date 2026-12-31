<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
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
 * Compares HTML fragments by the rules in spec/tests/README.md.
 *
 * Two fragments are equal if their descriptions are. A description lists the tree with one element or text
 * per line, so PHPUnit's diff of two descriptions shows where the trees differ.
 */
final class HtmlComparer
{
    /**
     * Describes the tree of an HTML fragment, without the whitespace that is there for reading only.
     */
    public static function describe(string $html): string
    {
        return self::describeChildren(self::parse($html), '', false);
    }

    /**
     * Reads an HTML fragment as a browser does, and returns the element that contains it.
     */
    public static function parse(string $html): Element
    {
        // The doctype keeps the HTML parser out of quirks mode, where a table does not close a paragraph.
        $body = HTMLDocument::createFromString('<!DOCTYPE html><title></title><body></body>')->body;

        if ($body === null) {
            throw new UnexpectedValueException('The HTML parser made no body element.');
        }

        $body->innerHTML = $html;

        return $body;
    }

    private static function describeChildren(Node $parent, string $indent, bool $isPreformatted): string
    {
        $description = '';

        foreach ($parent->childNodes as $node) {
            if ($node instanceof Element) {
                $description .= $indent . self::describeTag($node) . "\n"
                    . self::describeChildren($node, $indent . '  ', $isPreformatted || $node->localName === 'pre');

                continue;
            }

            if (!$node instanceof Text) {
                throw new UnexpectedValueException(sprintf('Unexpected %s in the HTML.', $node->nodeName));
            }

            $text = $isPreformatted ? $node->data : self::removeLineBreaks($node->data);

            if ($text !== '') {
                $description .= $indent . self::quote($text) . "\n";
            }
        }

        return $description;
    }

    private static function describeTag(Element $element): string
    {
        $attributes = [];

        foreach ($element->attributes as $attribute) {
            $attributes[$attribute->name] = ' ' . $attribute->name . '=' . self::quote($attribute->value);
        }

        ksort($attributes, SORT_STRING);

        return '<' . $element->localName . implode('', $attributes) . '>';
    }

    /**
     * Removes each run of whitespace that contains a line feed. A no-break space is not whitespace here.
     */
    private static function removeLineBreaks(string $text): string
    {
        return preg_replace_callback(
            '/[ \\t\\n\\r\\f]++/',
            static fn(array $match): string => str_contains($match[0], "\n") ? '' : $match[0],
            $text,
        ) ?? throw new UnexpectedValueException(preg_last_error_msg());
    }

    /**
     * Quotes a text so that a reader can see its whitespace and invisible characters.
     */
    private static function quote(string $text): string
    {
        $quoted = json_encode($text, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return strtr($quoted, ["\u{A0}" => '\\u00a0', "\u{FEFF}" => '\\ufeff']);
    }
}
