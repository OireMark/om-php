<?php

declare(strict_types=1);

namespace OireMark\Internal;

use Closure;
use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Node\BlockNode;
use OireMark\Node\FootnoteReference;
use OireMark\Node\HorizontalRule;
use OireMark\Node\InlineNode;
use OireMark\Node\LangBlock;
use OireMark\Node\More;
use OireMark\Node\Note;
use OireMark\Node\Quote;
use OireMark\Node\Table;
use OireMark\Node\TableOfContents;
use OireMark\OireMarkFeature;
use OireMark\WarningId;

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
 * Builds the blocks of one document in a single pass over its lines. Each scanner is used once.
 *
 * The content of a line is parsed together with the line, so errors are found in the order of the document.
 *
 * @internal
 */
final class BlockScanner
{
    private readonly ContainerStack $containers;

    /** What the document may use. The [meta] block can narrow it. */
    private FeatureSet $features;

    /** What holds for the language tags in the next line. */
    private LanguageContext $language;
    private InlineParser $inline;

    /** Whether nothing but blank lines and comments has been read yet, so that [meta] can still follow. */
    private bool $isAtStart = true;

    /** The block that the next line can continue. */
    private ?LeafBuilder $leaf = null;

    /** The code block or comment that is open. It can stand inside a leaf only if it is a comment. */
    private ?LiteralBlock $literal = null;

    public function __construct(
        private readonly MetaReader $meta,
        private readonly IdAssigner $ids,
        private readonly LinksBlock $links,
        private readonly FootnotesBlock $footnotes,
        private readonly WarningCollector $warnings,
    ) {
        $this->containers = new ContainerStack($warnings);
        $this->features = $meta->features();
        $this->enterLanguage(LanguageContext::ofDocument());
    }

    /**
     * @param iterable<int, string> $lines The lines by their numbers
     *
     * @throws OireMarkException
     *
     * @return list<BlockNode>
     */
    public function scan(iterable $lines): array
    {
        foreach ($lines as $number => $line) {
            if ($this->literal === null) {
                $parsed = LineClassifier::classify($number, $line);
                $this->meta->isOpen() ? $this->addMetaLine($parsed) : $this->placeLine($parsed);
            } elseif ($this->literal->isClosedBy($line)) {
                $this->closeLiteral($this->literal);
            } else {
                $this->literal->addLine($line);
            }
        }

        if ($this->literal !== null) {
            throw new OireMarkException(
                ErrorId::UnclosedBlock,
                $this->literal->line,
                'The code block or comment is never closed.',
            );
        }

        $this->meta->checkClosed();
        $this->containers->checkAllClosed();
        $this->closeLeaf();

        return $this->containers->blocks();
    }

    /**
     * Scans a line of any block, the blocks at the end of the document included, and checks what follows those.
     *
     * @throws OireMarkException
     */
    private function placeLine(Line $line): void
    {
        if ($this->containers->isDirectlyIn(TagName::Links) && $line->isEntry()) {
            $this->links->addLine($line);

            return;
        }

        if ($this->containers->isDirectlyIn(TagName::Footnotes) && $line->isEntry()) {
            $this->footnotes->addLine($line, $this->inline);

            return;
        }

        $isAfterFootnotes = $this->footnotes->isClosed();
        $isAfterLinks = $this->links->isClosed();

        if ($this->leaf instanceof TableBuilder && $line->kind !== LineKind::TableRow) {
            $this->scanLineAfterRow($line, $this->leaf);
        } elseif ($this->features->isSingleLine()) {
            $this->scanSingleLine($line);
        } else {
            $this->scanLine($line);
        }

        if ($line->kind !== LineKind::Blank && !($line->kind instanceof Tag && $line->kind->name === TagName::Comment)) {
            $this->isAtStart = false;
        }

        // The spec lists these errors last, so everything else that is wrong with the line has been reported by now.
        if ($isAfterFootnotes && !$line->isAllowedAtEnd(TagName::Links)) {
            throw new OireMarkException(
                ErrorId::FootnoteBlockMisplaced,
                $line->number,
                'Only comments and the block [links] can follow the block [fn], which belongs at the end.',
            );
        }

        if ($isAfterLinks && !$line->isAllowedAtEnd(TagName::Footnotes)) {
            throw new OireMarkException(
                ErrorId::LinksBlockMisplaced,
                $line->number,
                'Only comments and the block [fn] can follow the block [links], which belongs at the end.',
            );
        }
    }

    /**
     * Scans a line of a document that may have only one. A second one is an error, which has to be compared with what
     * is wrong with the line itself.
     *
     * @throws OireMarkException
     */
    private function scanSingleLine(Line $line): void
    {
        $errors = new LineErrors($line->number);
        $this->features->checkLineBreak($errors);

        try {
            $this->scanLine($line);
        } catch (OireMarkException $exception) {
            $errors->add($exception->id, $exception->getMessage(), $exception->documentLine);
        }

        $errors->throwFirst();
    }

    /**
     * Scans a line inside the [meta] block.
     *
     * @throws OireMarkException
     */
    private function addMetaLine(Line $line): void
    {
        if ($line->kind instanceof Tag && $line->kind->name === TagName::Comment && !$line->kind->isClosing) {
            $this->openComment($line->number);

            return;
        }

        $this->meta->addLine($line);

        if (!$this->meta->isOpen()) {
            $this->features = $this->meta->features();
            $this->enterLanguage(LanguageContext::ofDocument($this->meta->language()));
        }
    }

    private function enterLanguage(LanguageContext $language): void
    {
        $this->language = $language;
        $this->inline = new InlineParser($this->features, $language);
    }

    /**
     * Scans a line that ends a table, unless it opens a comment. If a row span reaches past the last row, that becomes
     * certain here, so it has to be compared with what is wrong with the line itself.
     *
     * @throws OireMarkException
     */
    private function scanLineAfterRow(Line $line, TableBuilder $table): void
    {
        try {
            $this->scanLine($line);
        } catch (OireMarkException $exception) {
            $errors = new LineErrors($line->number);
            $errors->add($exception->id, $exception->getMessage(), $exception->documentLine);
            $table->checkRowSpans($errors);
            $errors->throwFirst();
        }
    }

    /**
     * @throws OireMarkException
     */
    private function scanLine(Line $line): void
    {
        $kind = $line->kind;

        if ($kind instanceof Tag) {
            $this->scanTag($kind, $line);

            return;
        }

        match ($kind) {
            LineKind::Blank => $this->closeLeaf(),
            LineKind::Fence => $this->openCode($kind, $line, $line->marker),
            LineKind::Heading => $this->addHeading($line),
            LineKind::HorizontalRule => $this->addRule($line),
            LineKind::ListItem => $this->addListItem($line),
            LineKind::Term => $this->addTerm($line),
            LineKind::Definition => $this->addDefinition($line),
            LineKind::TableRow => $this->addTableRow($line),
            LineKind::ShortQuote => $this->addQuoteLine($line),
            LineKind::Text => $this->addTextLine($line),
        };
    }

    /**
     * @throws OireMarkException
     */
    private function scanTag(Tag $tag, Line $line): void
    {
        if ($tag->name->isReserved()) {
            throw new OireMarkException(ErrorId::ReservedTag, $line->number, $tag->name->reservedMessage());
        }

        if ($tag->isClosing) {
            $this->containers->checkClosing($tag->name, $line->number);
            $this->closeLeaf();
            $this->leaf = $this->containers->close();
        } elseif ($tag->name === TagName::Meta) {
            $this->openMeta($line->number);
        } elseif ($tag->name === TagName::Comment) {
            $this->openComment($line->number);
        } elseif ($tag->name === TagName::Code) {
            $this->openCode($tag->name, $line, '[/code]');
        } elseif ($tag->name === TagName::Contents) {
            $this->addContents($line);
        } elseif ($tag->name === TagName::Links) {
            $this->openEndBlock($tag->name, $line->number, $this->links->close(...));
        } elseif ($tag->name === TagName::Footnotes) {
            $this->openEndBlock($tag->name, $line->number, $this->footnotes->close(...));
        } else {
            $this->openContainer($tag->name, $line);
        }
    }

    /**
     * Checks whether a block may start on a line. The spec lists the error for wrong nesting first.
     *
     * @throws OireMarkException
     */
    private function checkBlock(LineKind|TagName $block, int $line): void
    {
        $this->containers->checkNesting($block, $line);
        $this->checkFeature($block, $line);
    }

    /**
     * @throws OireMarkException
     */
    private function checkFeature(LineKind|TagName $block, int $line): void
    {
        $feature = $block->feature();

        if ($feature !== null) {
            $errors = new LineErrors($line);
            $this->features->check($feature, $errors);
            $errors->throwFirst();
        }
    }

    /**
     * Opens the [meta] block. Whether it is allowed is only known when it has been read.
     *
     * @throws OireMarkException
     */
    private function openMeta(int $line): void
    {
        if (!$this->isAtStart) {
            throw MetaReader::createNotFirstError($line);
        }

        $this->meta->open($line);
    }

    /**
     * Opens a comment, which may stand anywhere. It does not close the leaf: the lines around it belong together.
     *
     * @throws OireMarkException
     */
    private function openComment(int $line): void
    {
        $this->checkFeature(TagName::Comment, $line);
        $this->literal = LiteralBlock::comment($line);
    }

    /**
     * Adds a table of contents. Its entries follow when all headings are known.
     *
     * @throws OireMarkException
     */
    private function addContents(Line $line): void
    {
        $this->checkBlock(TagName::Contents, $line->number);
        $errors = new LineErrors($line->number);
        [$range, $text] = LevelRange::split($line->text, $errors);
        $title = $text === '' ? null : $this->inline->collect($errors, $text, endsLine: false);
        $errors->throwFirst();
        $this->closeLeaf();
        $this->containers->add(new TableOfContents($line->number, $range?->first, $range?->last, $title));
    }

    /**
     * Opens the [fn] or the [links] block. They stand only at the top level and do not count as a level of depth.
     *
     * @param Closure(int): void $close Gets the line of the opening tag at the end of the block
     *
     * @throws OireMarkException
     */
    private function openEndBlock(TagName $tag, int $line, Closure $close): void
    {
        $this->checkBlock($tag, $line);
        $this->closeLeaf();
        $this->containers->open(new Container($tag, $line, static function() use ($close, $line): null {
            $close($line);

            return null;
        }));
    }

    /**
     * @throws OireMarkException
     */
    private function openContainer(TagName $tag, Line $line): void
    {
        $this->containers->checkDepth($line->number);
        $this->checkBlock($tag, $line->number);

        if ($tag === TagName::Definition) {
            $this->openDefinition($line);

            return;
        }

        if ($tag === TagName::Language) {
            $this->openLanguage($line);

            return;
        }

        $builder = $this->createBuilder($tag, $line);
        $this->closeLeaf();
        $this->containers->open(new Container($tag, $line->number, $builder));
    }

    /**
     * Opens a [def] block, whose term and content are entries of a definition list.
     *
     * @throws OireMarkException
     */
    private function openDefinition(Line $line): void
    {
        $number = $line->number;

        if ($line->text === '') {
            throw new OireMarkException(ErrorId::DefWithoutTerm, $number, 'The tag [def] needs a term.');
        }

        $errors = new LineErrors($number);
        $term = $this->inline->collect($errors, $line->text, endsLine: false);
        $errors->throwFirst();
        $list = $this->continueDefinitionList($number);
        $list->addTerm($number, $term);

        // The list goes on after the block. Until then, the content of the block has a leaf of its own.
        $this->leaf = null;
        $this->containers->open(new Container(
            TagName::Definition,
            $number,
            static function(array $blocks) use ($list, $number): DefinitionBuilder {
                $list->addLongDefinition($number, $blocks);

                return $list;
            },
        ));
    }

    /**
     * Opens a [lang] block, whose language holds until its end.
     *
     * @throws OireMarkException
     */
    private function openLanguage(Line $line): void
    {
        $number = $line->number;
        $language = $line->text;

        if ($language === '') {
            throw new OireMarkException(
                ErrorId::LangWithoutCode,
                $number,
                'The tag [lang] needs a language code, such as [lang fr].',
            );
        }

        $this->closeLeaf();
        $outer = $this->language;
        $inner = $outer->enterBlock($language);
        $this->enterLanguage($inner);
        $this->containers->open(new Container(
            TagName::Language,
            $number,
            function(array $blocks) use ($number, $language, $outer, $inner): LangBlock {
                $this->enterLanguage($outer);

                return new LangBlock($number, $language, $blocks, $inner->directionWithin($outer));
            },
        ));
    }

    /**
     * Parses the title of a container, and returns the function that makes its node from its content.
     *
     * @throws OireMarkException
     *
     * @return Closure(list<BlockNode>): BlockNode
     */
    private function createBuilder(TagName $tag, Line $line): Closure
    {
        $number = $line->number;
        $address = $line->kind instanceof Tag ? $line->kind->address : null;
        $errors = new LineErrors($number);
        $title = $line->text === ''
            ? null
            : $this->inline->collect($errors, $line->text, isLinkText: $address !== null, endsLine: false);
        $source = null;

        if ($tag === TagName::More && $title !== null && InlineSearch::contains($title, FootnoteReference::class)) {
            $errors->add(
                ErrorId::NestedLink,
                'The title of [more] cannot contain a footnote reference, because it opens and closes the block.',
            );
        }

        if ($address !== null) {
            // The source is a link in the HTML, so it takes more than the feature for quotes.
            $this->features->check(OireMarkFeature::Links, $errors);
            $source = Address::read($address, $this->features, $errors);
        }

        $errors->throwFirst();

        if ($tag === TagName::Quote) {
            return static fn(array $blocks): Quote => new Quote($number, $blocks, $title, $source?->url, $source?->name);
        }

        if ($tag === TagName::Note) {
            return static fn(array $blocks): Note => new Note($number, $blocks, $title);
        }

        if ($tag === TagName::Table) {
            return self::createTableBuilder($number, $title);
        }

        if ($title === null) {
            throw new OireMarkException(ErrorId::MoreWithoutTitle, $number, 'The tag [more] needs a title.');
        }

        return static fn(array $blocks): More => new More($number, $title, $blocks);
    }

    /**
     * Returns the function that gives the table in a [table] block its caption.
     *
     * @param list<InlineNode>|null $caption
     *
     * @throws OireMarkException
     *
     * @return Closure(list<BlockNode>): Table
     */
    private static function createTableBuilder(int $line, ?array $caption): Closure
    {
        if ($caption === null) {
            throw new OireMarkException(ErrorId::TableWithoutTitle, $line, 'The tag [table] needs a caption.');
        }

        return static function(array $blocks) use ($line, $caption): Table {
            $table = $blocks[0] ?? null;

            if (!$table instanceof Table) {
                throw new OireMarkException(ErrorId::TableWithoutRows, $line, 'There is no table in the block [table].');
            }

            return new Table($line, $table->rows, $table->headerRows, $caption);
        };
    }

    /**
     * @param string $closer The line that closes the block
     *
     * @throws OireMarkException
     */
    private function openCode(LineKind|TagName $kind, Line $line, string $closer): void
    {
        $this->checkBlock($kind, $line->number);
        $this->closeLeaf();
        $this->literal = LiteralBlock::code($line->number, $closer, $line->text);
    }

    private function closeLiteral(LiteralBlock $literal): void
    {
        $this->literal = null;
        $block = $literal->build();

        if ($block === null) {
            return;
        }

        if ($block->code === '') {
            $this->warnings->add(WarningId::EmptyBlock, $block->line, 'The code block is empty.');
        }

        $this->containers->add($block);
    }

    /**
     * @throws OireMarkException
     */
    private function addRule(Line $line): void
    {
        $this->checkBlock(LineKind::HorizontalRule, $line->number);
        $this->closeLeaf();
        $this->containers->add(new HorizontalRule($line->number));
    }

    /**
     * @throws OireMarkException
     */
    private function addHeading(Line $line): void
    {
        $this->checkBlock(LineKind::Heading, $line->number);
        $errors = new LineErrors($line->number);
        $heading = HeadingParser::parse($line, $this->inline, $errors);

        if ($heading->customId !== null) {
            $this->ids->reserveCustomId($heading->customId, $errors);
        }

        $errors->throwFirst();

        if (PlainText::of($heading->content) === '') {
            $this->warnings->add(WarningId::EmptyHeading, $line->number, 'The heading has no text.');
        }

        $this->closeLeaf();
        $this->containers->add($heading);
    }

    /**
     * @throws OireMarkException
     */
    private function addListItem(Line $line): void
    {
        $marker = ListMarker::read($line->marker);
        $list = $this->leaf instanceof ListBuilder ? $this->leaf : null;
        $continues = $list?->hasListFor($marker) === true;

        // Only the first item of a list can have a style hint. Anywhere else it makes the line text.
        if ($continues && $marker->hint !== null) {
            $this->addTextLine($line->asText());

            return;
        }

        $this->containers->checkDepth($line->number, $marker->depth());
        $this->containers->checkNesting(LineKind::ListItem, $line->number);

        if ($marker->depth() > 1 && $list?->hasParentFor($marker) !== true) {
            throw new OireMarkException(
                ErrorId::InvalidNesting,
                $line->number,
                sprintf('There is no list item above that "%s" could belong to.', $line->marker),
            );
        }

        $this->checkFeature(LineKind::ListItem, $line->number);
        [$task, $text] = TaskBox::split($line->text);
        $item = new OpenItem($line->number, $this->inline->parse($line->number, $text), $task);

        if ($list !== null && ($continues || $marker->depth() > 1)) {
            $list->addItem($marker, $item);

            return;
        }

        $this->closeLeaf();
        $this->leaf = new ListBuilder($marker, $item, $this->warnings);
    }

    /**
     * @throws OireMarkException
     */
    private function addTerm(Line $line): void
    {
        $this->checkBlock(LineKind::Term, $line->number);
        $term = $this->inline->parse($line->number, $line->text);
        $this->continueDefinitionList($line->number)->addTerm($line->number, $term);
    }

    /**
     * @throws OireMarkException
     */
    private function addDefinition(Line $line): void
    {
        $this->checkBlock(LineKind::Definition, $line->number);
        $definition = $this->inline->parse($line->number, $line->text);

        if (!$this->leaf instanceof DefinitionBuilder) {
            throw new OireMarkException(
                ErrorId::DefinitionWithoutTerm,
                $line->number,
                'There is no term above this definition.',
            );
        }

        $this->leaf->addDefinition($line->number, $definition);
    }

    /**
     * Returns the open definition list, or a new one that starts on this line.
     *
     * @throws OireMarkException
     */
    private function continueDefinitionList(int $line): DefinitionBuilder
    {
        $list = $this->leaf;

        if (!$list instanceof DefinitionBuilder) {
            $this->closeLeaf();
            $list = new DefinitionBuilder($line);
            $this->leaf = $list;
        }

        return $list;
    }

    /**
     * @throws OireMarkException
     */
    private function addTableRow(Line $line): void
    {
        $this->checkBlock(LineKind::TableRow, $line->number);
        $table = $this->leaf instanceof TableBuilder ? $this->leaf : new TableBuilder($line->number, $this->inline);
        $errors = new LineErrors($line->number);
        $table->addRow($line->text, $errors);
        $errors->throwFirst();

        if ($this->leaf !== $table) {
            $this->closeLeaf();
            $this->leaf = $table;
        }
    }

    /**
     * @throws OireMarkException
     */
    private function addQuoteLine(Line $line): void
    {
        $this->checkBlock(LineKind::ShortQuote, $line->number);
        $content = $this->inline->parse($line->number, $line->text);
        $quote = $this->leaf;

        if (!$quote instanceof ShortQuoteBuilder) {
            $this->closeLeaf();
            $quote = new ShortQuoteBuilder($line->number);
            $this->leaf = $quote;
        }

        if ($line->text === '') {
            $quote->endParagraph();
        } else {
            $quote->addLine($line->number, $content);
        }
    }

    /**
     * @throws OireMarkException
     */
    private function addTextLine(Line $line): void
    {
        $this->containers->checkNesting(LineKind::Text, $line->number);

        // Where headings are not allowed, the missing space is what keeps the line from being an error.
        if ($this->features->allows(OireMarkFeature::Headings) && LineClassifier::isHeadingWithoutSpace($line->text)) {
            $this->warnings->add(
                WarningId::HeadingMissingSpace,
                $line->number,
                'This is not a heading, because there is no space after the marker.',
            );
        }

        $this->addText($line->number, $this->inline->parse($line->number, $line->text));
    }

    /**
     * @param list<InlineNode> $content
     *
     * @throws OireMarkException
     */
    private function addText(int $number, array $content): void
    {
        // Text continues the last definition of a definition list, but not a term or a [def] block.
        $open = $this->leaf instanceof DefinitionBuilder ? $this->leaf->openDefinition() : $this->leaf;

        if ($open instanceof TextBuilder) {
            $open->addLine($number, $content);

            return;
        }

        $this->closeLeaf();
        $this->leaf = new ParagraphBuilder($number, $content);
    }

    /**
     * Closes the block that the next line could continue. If a definition is missing, that becomes certain here, so
     * all other errors of the line, which the spec lists first, have to be found before.
     *
     * @throws OireMarkException
     */
    private function closeLeaf(): void
    {
        if ($this->leaf !== null) {
            $this->containers->add($this->leaf->build());
            $this->leaf = null;
        }
    }
}
