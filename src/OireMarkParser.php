<?php

declare(strict_types=1);

namespace OireMark;

use Closure;
use InvalidArgumentException;
use OireMark\Exception\OireMarkException;
use OireMark\Internal\BlockScanner;
use OireMark\Internal\ContentsBuilder;
use OireMark\Internal\FeatureSet;
use OireMark\Internal\FootnoteMatcher;
use OireMark\Internal\FootnotesBlock;
use OireMark\Internal\IdAssigner;
use OireMark\Internal\LineReader;
use OireMark\Internal\LinksBlock;
use OireMark\Internal\MetaReader;
use OireMark\Internal\Resolver;
use OireMark\Internal\Slugger;
use OireMark\Internal\WarningCollector;
use OireMark\Node\Document;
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
 * Parses documents written in OireMark.
 *
 * It keeps no state between calls, so one parser can convert any number of documents.
 *
 * @psalm-api
 */
final readonly class OireMarkParser
{
    private FeatureSet $features;
    private Slugger $slugger;
    private HtmlRenderer $renderer;

    /**
     * Whatever a document may use here, the profile that it names in its [meta] block can only narrow it.
     *
     * With only features of the inline profile, a document is a single line, and there is no paragraph around it in the
     * HTML. As soon as the list has any other feature, paragraphs and line breaks are allowed without being named.
     *
     * The slugger makes the ID of a heading from the heading's text and the language of the document, which is null
     * if the document does not name one. The parser replaces whitespace in the result with hyphens and keeps the
     * IDs unique. Headings with a custom ID are not passed to the slugger.
     *
     * Without a task label, or with a blank one, tasks are named by a symbol that needs no translation. The value of
     * "task-label" in a document wins over the label given here.
     *
     * The link from a footnote back to the text is a symbol too, unless another text that is not blank is given.
     *
     * @param OireMarkProfile|null                        $profile        What documents may use. By default, everything
     * @param list<OireMarkFeature>|null                  $features       What to allow instead of the features of a
     *                                                                    profile
     * @param (Closure(string, string|null): string)|null $slugger        By default, IDs are made as the spec says
     * @param string|null                                 $taskLabel      The name of the checkboxes of tasks in the HTML
     * @param string|null                                 $backLinkSymbol The text of the links from footnotes back to
     *                                                                    the text
     *
     * @throws InvalidArgumentException If both a profile and features are given
     */
    public function __construct(
        ?OireMarkProfile $profile = null,
        ?array $features = null,
        ?Closure $slugger = null,
        ?string $taskLabel = null,
        ?string $backLinkSymbol = null,
    ) {
        if ($profile !== null && $features !== null) {
            throw new InvalidArgumentException('Give the parser a profile or a list of features, not both.');
        }

        $this->features = new FeatureSet($features ?? ($profile ?? OireMarkProfile::Full)->features());
        $this->slugger = new Slugger($slugger);
        $this->renderer = new HtmlRenderer($taskLabel, $backLinkSymbol);
    }

    /**
     * Parses a document into a tree.
     *
     * @param string $input The document in UTF-8
     *
     * @throws OireMarkException        With the first error, if the document is not valid
     * @throws UnexpectedValueException If the slugger returns invalid UTF-8
     */
    public function parse(string $input): Document
    {
        $ids = new IdAssigner($this->slugger);
        $warnings = new WarningCollector();
        $links = new LinksBlock($warnings);
        $footnotes = new FootnotesBlock($warnings);
        $meta = new MetaReader($this->features, $warnings);
        $blocks = (new BlockScanner($meta, $ids, $links, $footnotes, $warnings))->scan(LineReader::read($input));

        // The IDs of footnotes are fixed, so they have to be known before any other ID is generated.
        $matcher = new FootnoteMatcher($footnotes->definitions(), $warnings);
        $resolver = new Resolver($links->definitions(), $matcher, $warnings);
        [$blocks, $definitions] = $resolver->resolve($blocks, $footnotes->definitions());
        $ids->reserveFootnoteIds($matcher->ids());

        return new Document(
            ContentsBuilder::fill($ids->assign($blocks, $meta->language())),
            $meta->features()->features,
            $warnings->all(),
            $meta->values(),
            $links->definitions(),
            $definitions,
        );
    }

    /**
     * Converts a document to an HTML fragment.
     *
     * @param string $input The document in UTF-8
     *
     * @throws OireMarkException        With the first error, if the document is not valid
     * @throws UnexpectedValueException If the slugger returns invalid UTF-8
     */
    public function toHtml(string $input): OireMarkResult
    {
        $document = $this->parse($input);

        return new OireMarkResult($this->renderer->render($document), $document->warnings);
    }
}
