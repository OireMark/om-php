<?php

declare(strict_types=1);

namespace OireMark;

use InvalidArgumentException;
use OireMark\Exception\OireMarkException;
use OireMark\Internal\BlockScanner;
use OireMark\Internal\LineReader;
use OireMark\Node\Document;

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
 * Parses documents written in OireMark.
 *
 * It keeps no state between calls, so one parser can convert any number of documents.
 *
 * @psalm-api
 */
final readonly class OireMarkParser
{
    /** @var list<OireMarkFeature> */
    private array $features;

    /**
     * @param OireMarkProfile|null       $profile  What documents may use. The full profile if nothing is given
     * @param list<OireMarkFeature>|null $features The features to allow instead of those of a profile
     *
     * @throws InvalidArgumentException If both a profile and features are given
     */
    public function __construct(?OireMarkProfile $profile = null, ?array $features = null)
    {
        if ($profile !== null && $features !== null) {
            throw new InvalidArgumentException('Give the parser a profile or a list of features, not both.');
        }

        $this->features = $features ?? ($profile ?? OireMarkProfile::Full)->features();
    }

    /**
     * Parses a document into a tree.
     *
     * @param string $input The document in UTF-8
     *
     * @throws OireMarkException With the first error, if the document is not valid
     */
    public function parse(string $input): Document
    {
        return new Document((new BlockScanner())->scan(LineReader::read($input)), $this->features);
    }

    /**
     * Converts a document to an HTML fragment.
     *
     * @param string $input The document in UTF-8
     *
     * @throws OireMarkException With the first error, if the document is not valid
     */
    public function toHtml(string $input): OireMarkResult
    {
        $document = $this->parse($input);

        return new OireMarkResult((new HtmlRenderer())->render($document), $document->warnings);
    }
}
