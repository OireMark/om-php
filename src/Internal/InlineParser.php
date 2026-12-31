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
final readonly class InlineParser
{
    /**
     * @param FeatureSet      $features What the document may use
     * @param LanguageContext $language What holds for the language tags in the text
     */
    public function __construct(private FeatureSet $features, private LanguageContext $language) {}

    /**
     * Parses text that reaches to the end of its line.
     *
     * @param int    $line The line of the document
     * @param string $text Valid UTF-8 without line ends, trimmed at both ends
     *
     * @throws OireMarkException
     *
     * @return list<InlineNode>
     */
    public function parse(int $line, string $text): array
    {
        $errors = new LineErrors($line);
        $content = $this->collect($errors, $text);
        $errors->throwFirst();

        return $content;
    }

    /**
     * Parses text of a line that can have other errors too. If there is an error, the result has no meaning.
     *
     * @param LineErrors $errors     Gets the errors, for the caller to throw the first one
     * @param bool       $isLinkText Whether the whole text becomes a link, so that no other link can be in it
     * @param bool       $endsLine   Whether nothing follows the text on its line. A [lang xx] at the end of a line
     *                               begins a block, which it cannot do after other text
     *
     * @return list<InlineNode>
     */
    public function collect(LineErrors $errors, string $text, bool $isLinkText = false, bool $endsLine = true): array
    {
        $tokens = (new InlineTokenizer($this->features, $errors, $text, $this->language, $isLinkText, $endsLine))->tokenize();
        $content = MarkerPairer::build($tokens, $this->features, $errors);

        if ($isLinkText) {
            (new LinkBuilder($this->features, $errors))->checkName($content);
        }

        return $content;
    }
}
