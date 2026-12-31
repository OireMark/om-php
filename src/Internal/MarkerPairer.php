<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\Node\InlineNode;
use OireMark\OireMarkFeature;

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
 * Pairs the markers among the tokens of a line, or of any text whose markers pair on their own, and builds the
 * nodes (Section 5 of the spec, "Pairing Algorithm", steps 4 and 5).
 *
 * @internal
 */
final class MarkerPairer
{
    /**
     * @param list<string|InlineNode|Marker> $tokens
     *
     * @return list<InlineNode>
     */
    public static function build(array $tokens, FeatureSet $features, LineErrors $errors): array
    {
        $line = $errors->line;
        $closers = self::pair($tokens);

        if ($closers !== []) {
            $features->check(OireMarkFeature::InlineFormatting, $errors);
        }

        $openers = array_flip($closers);
        $content = new InlineBuilder($line);

        /** @var list<InlineBuilder> $outer The content around the open spans, the innermost last */
        $outer = [];

        foreach ($tokens as $index => $token) {
            if (is_string($token)) {
                $content->addText($token);
            } elseif ($token instanceof InlineNode) {
                $content->addNode($token);
            } elseif (isset($closers[$index])) {
                $outer[] = $content;
                $content = new InlineBuilder($line);
            } elseif (isset($openers[$index]) && $outer !== []) {
                $node = $token->kind->createNode($line, $content->build());
                $content = array_pop($outer);
                $content->addNode($node);
            } else {
                $content->addText($token->kind->value);
            }
        }

        return $content->build();
    }

    /**
     * Finds the markers that format text. All others are literal.
     *
     * The spec's rule that a span must not be empty needs no check: two equal markers side by side are one longer
     * run, which is no marker at all.
     *
     * @param list<string|InlineNode|Marker> $tokens
     *
     * @return array<int, int> The indexes of the closing markers by those of their openers
     */
    private static function pair(array $tokens): array
    {
        $pairs = [];

        /** @var array<string, int> $open The open spans by kind, the innermost last. A kind is open only once */
        $open = [];

        foreach ($tokens as $index => $token) {
            if (!$token instanceof Marker) {
                continue;
            }

            $kind = $token->kind->value;

            if ($token->canClose && isset($open[$kind])) {
                if (array_key_last($open) === $kind) {
                    $pairs[$open[$kind]] = $index;
                }

                // If the spans overlap, the opener is literal, and so are all openers after it.
                $open = array_slice($open, 0, (int) array_search($kind, array_keys($open), true), true);
            } elseif ($token->canOpen && !isset($open[$kind])) {
                $open[$kind] = $index;
            }
        }

        return $pairs;
    }
}
