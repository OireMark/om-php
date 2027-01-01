<?php

declare(strict_types=1);

namespace OireMark;

use InvalidArgumentException;
use OireMark\Internal\Characters;
use OireMark\Internal\PlainText;
use OireMark\Node\BlockNode;
use OireMark\Node\CellAlignment;
use OireMark\Node\Code;
use OireMark\Node\CodeBlock;
use OireMark\Node\ContentsEntry;
use OireMark\Node\DefinitionEntry;
use OireMark\Node\DefinitionList;
use OireMark\Node\DefinitionTerm;
use OireMark\Node\Deleted;
use OireMark\Node\Direction;
use OireMark\Node\Document;
use OireMark\Node\Emphasis;
use OireMark\Node\FootnoteDefinition;
use OireMark\Node\FootnoteReference;
use OireMark\Node\HeaderScope;
use OireMark\Node\Heading;
use OireMark\Node\Highlight;
use OireMark\Node\HorizontalRule;
use OireMark\Node\Image;
use OireMark\Node\InlineNode;
use OireMark\Node\Inserted;
use OireMark\Node\ItemList;
use OireMark\Node\Keyboard;
use OireMark\Node\LangBlock;
use OireMark\Node\LangSpan;
use OireMark\Node\LineBreak;
use OireMark\Node\Link;
use OireMark\Node\ListItem;
use OireMark\Node\LongDefinition;
use OireMark\Node\More;
use OireMark\Node\Note;
use OireMark\Node\Paragraph;
use OireMark\Node\Quote;
use OireMark\Node\ShortDefinition;
use OireMark\Node\ShortQuote;
use OireMark\Node\Strong;
use OireMark\Node\Subscript;
use OireMark\Node\Superscript;
use OireMark\Node\Table;
use OireMark\Node\TableCell;
use OireMark\Node\TableOfContents;
use OireMark\Node\TableRow;
use OireMark\Node\TaskState;
use OireMark\Node\Text;
use OireMark\Node\Underline;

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
 * Writes a document tree as an HTML fragment: the content of a body element, without the page around it.
 *
 * This is the only class that writes HTML, and it escapes everything that comes from the document.
 *
 * @psalm-api
 */
final readonly class HtmlRenderer
{
    private const string DEFAULT_TASK_LABEL = '📝';
    private const string DEFAULT_BACK_LINK_SYMBOL = '↩';
    private string $taskLabel;
    private string $backLinkSymbol;

    /**
     * The defaults are symbols, because those need no translation. A blank text counts as none.
     *
     * @param string|null $taskLabel      The name of the checkboxes of tasks, for documents that do not set one
     * @param string|null $backLinkSymbol The text of the links from footnotes back to the text
     */
    public function __construct(?string $taskLabel = null, ?string $backLinkSymbol = null)
    {
        $this->taskLabel = $taskLabel === null || Characters::isBlank($taskLabel) ? self::DEFAULT_TASK_LABEL : $taskLabel;
        $this->backLinkSymbol = $backLinkSymbol === null || Characters::isBlank($backLinkSymbol)
            ? self::DEFAULT_BACK_LINK_SYMBOL
            : $backLinkSymbol;
    }

    /**
     * If the document may not have paragraphs, as in the inline profile, the text of its line is written without a "p"
     * element, so that it fits inside any other. The parser finds no footnotes in such a document. If an application
     * adds some, they are left out, because their section would not fit there.
     */
    public function render(Document $document): string
    {
        $taskLabel = $document->meta['task-label'] ?? '';
        $renderer = Characters::isBlank($taskLabel) ? $this : new self($taskLabel, $this->backLinkSymbol);

        if (in_array(OireMarkFeature::Paragraphs, $document->features, true)) {
            return self::joinParts([
                $renderer->renderBlocks($document->blocks),
                $renderer->renderFootnotes($document->footnotes),
            ]);
        }

        return implode("\n", array_map(
            static fn(BlockNode $block): string => $block instanceof Paragraph
                ? $renderer->renderInlines($block->content)
                : $renderer->renderBlock($block),
            $document->blocks,
        ));
    }

    /**
     * Renders the footnotes, or nothing if there are none.
     *
     * @param list<FootnoteDefinition> $footnotes
     */
    private function renderFootnotes(array $footnotes): string
    {
        if ($footnotes === []) {
            return '';
        }

        $items = [];
        $next = 1;

        foreach ($footnotes as $footnote) {
            // The number that readers see has to be the one in the reference.
            $value = $footnote->label === $next ? '' : " value=\"{$footnote->label}\"";
            $next = $footnote->label + 1;
            $items[] = "<li id=\"{$footnote->id()}\"{$value}>" . $this->renderInlines($footnote->content)
                . $this->renderBackLink($footnote) . '</li>';
        }

        return "<section class=\"footnotes\" role=\"doc-endnotes\">\n<ol>\n" . implode("\n", $items) . "\n</ol>\n</section>";
    }

    private function renderBackLink(FootnoteDefinition $footnote): string
    {
        return $footnote->backLinkId === null
            ? ''
            : ' <a href="#' . self::escape($footnote->backLinkId) . '" role="doc-backlink">'
                . self::escape($this->backLinkSymbol) . '</a>';
    }

    /**
     * @param list<BlockNode> $blocks
     */
    private function renderBlocks(array $blocks): string
    {
        return implode("\n", array_map($this->renderBlock(...), $blocks));
    }

    private function renderBlock(BlockNode $block): string
    {
        return match (true) {
            $block instanceof Paragraph => '<p>' . $this->renderInlines($block->content) . '</p>',
            $block instanceof Heading => $this->renderHeading($block),
            $block instanceof CodeBlock => $this->renderCodeBlock($block),
            $block instanceof HorizontalRule => '<hr>',
            $block instanceof ItemList => $this->renderList($block),
            $block instanceof DefinitionList => $this->renderDefinitionList($block),
            $block instanceof Table => $this->renderTable($block),
            $block instanceof Quote => $this->renderQuote($block),
            $block instanceof ShortQuote => $this->renderParent('blockquote', '', $block->paragraphs),
            $block instanceof Note => $this->renderLabeled(
                'div',
                ' role="note" class="note"',
                'note-title',
                $block->title,
                $block->id,
                $this->renderBlocks($block->blocks),
            ),
            $block instanceof More => $this->renderParent(
                'details',
                '',
                $block->blocks,
                $this->renderElement('summary', $block->title),
            ),
            $block instanceof LangBlock => $this->renderParent(
                'div',
                self::languageAttributes($block->language, $block->direction),
                $block->blocks,
            ),
            $block instanceof TableOfContents => $this->renderContents($block),
            default => throw new InvalidArgumentException(sprintf('There is no HTML for %s.', $block::class)),
        };
    }

    private function renderHeading(Heading $heading): string
    {
        $id = $heading->id();
        $attributes = $id === null ? '' : ' id="' . self::escape($id) . '"';

        return "<h{$heading->level}{$attributes}>" . $this->renderInlines($heading->content) . "</h{$heading->level}>";
    }

    private function renderCodeBlock(CodeBlock $block): string
    {
        $attributes = $block->language === null ? '' : ' class="language-' . self::escape($block->language) . '"';

        return "<pre><code{$attributes}>" . self::escape($block->code) . '</code></pre>';
    }

    private function renderList(ItemList $list): string
    {
        $name = $list->isOrdered ? 'ol' : 'ul';
        $attributes = '';

        if ($list->isOrdered) {
            $attributes .= $list->start === 1 ? '' : " start=\"{$list->start}\"";
            $attributes .= $list->style === null ? '' : ' type="' . self::escape($list->style) . '"';
        }

        $items = implode("\n", array_map($this->renderListItem(...), $list->items));

        return "<{$name}{$attributes}>\n{$items}\n</{$name}>";
    }

    private function renderListItem(ListItem $item): string
    {
        $value = $item->value === null ? '' : " value=\"{$item->value}\"";
        $lists = $item->lists === [] ? '' : "\n" . $this->renderBlocks($item->lists) . "\n";

        return "<li{$value}>" . $this->renderTaskBox($item->task) . $this->renderInlines($item->content) . "{$lists}</li>";
    }

    private function renderTaskBox(?TaskState $task): string
    {
        if ($task === null) {
            return '';
        }

        $checked = $task === TaskState::Done ? ' checked' : '';

        return '<input type="checkbox" aria-label="' . self::escape($this->taskLabel) . "\"{$checked} disabled> ";
    }

    private function renderDefinitionList(DefinitionList $list): string
    {
        return "<dl>\n" . implode("\n", array_map($this->renderDefinitionEntry(...), $list->entries)) . "\n</dl>";
    }

    private function renderDefinitionEntry(DefinitionEntry $entry): string
    {
        return match (true) {
            $entry instanceof DefinitionTerm => $this->renderElement('dt', $entry->content),
            $entry instanceof ShortDefinition => $this->renderElement('dd', $entry->content),
            $entry instanceof LongDefinition => $this->renderParent('dd', '', $entry->blocks),
            default => throw new InvalidArgumentException(sprintf('There is no HTML for %s.', $entry::class)),
        };
    }

    private function renderTable(Table $table): string
    {
        $parts = self::joinParts([
            $table->caption === null ? '' : $this->renderElement('caption', $table->caption),
            $this->renderRows('thead', array_slice($table->rows, 0, $table->headerRows)),
            $this->renderRows('tbody', array_slice($table->rows, $table->headerRows)),
        ]);

        return "<table>\n{$parts}\n</table>";
    }

    /**
     * Renders a part of a table, or nothing if it has no rows.
     *
     * @param list<TableRow> $rows
     */
    private function renderRows(string $name, array $rows): string
    {
        if ($rows === []) {
            return '';
        }

        $html = array_map(
            fn(TableRow $row): string => '<tr>' . implode('', array_map($this->renderCell(...), $row->cells)) . '</tr>',
            $rows,
        );

        return "<{$name}>\n" . implode("\n", $html) . "\n</{$name}>";
    }

    private function renderCell(TableCell $cell): string
    {
        $name = $cell->scope === null ? 'td' : 'th';
        $attributes = match ($cell->scope) {
            HeaderScope::Column => ' scope="col"',
            HeaderScope::Row => ' scope="row"',
            null => '',
        };
        $attributes .= match ($cell->alignment) {
            CellAlignment::Left => ' style="text-align: left"',
            CellAlignment::Right => ' style="text-align: right"',
            CellAlignment::Center => ' style="text-align: center"',
            CellAlignment::Justify => ' style="text-align: justify"',
            null => '',
        };
        $attributes .= $cell->columnSpan === 1 ? '' : " colspan=\"{$cell->columnSpan}\"";
        $attributes .= $cell->rowSpan === 1 ? '' : " rowspan=\"{$cell->rowSpan}\"";

        return "<{$name}{$attributes}>" . $this->renderInlines($cell->content) . "</{$name}>";
    }

    private function renderQuote(Quote $quote): string
    {
        $cite = $quote->url === null ? '' : ' cite="' . self::escape($quote->url) . '"';
        $html = $this->renderParent('blockquote', $cite, $quote->blocks);
        $author = $quote->author;

        if ($author === null) {
            return $html;
        }

        if ($quote->url !== null) {
            // Browsers do not show the address in the attribute, so the author links to it as well.
            $author = [new Link($quote->line, $author, $quote->url, isMention: PlainText::isMention($author))];
        }

        return "<figure class=\"quote\">\n{$html}\n" . $this->renderElement('figcaption', $author) . "\n</figure>";
    }

    private function renderContents(TableOfContents $contents): string
    {
        return $this->renderLabeled(
            'nav',
            ' class="toc" role="doc-toc"',
            'toc-title',
            $contents->title,
            $contents->id,
            $contents->entries === [] ? '' : $this->renderContentsEntries($contents->entries),
        );
    }

    /**
     * @param list<ContentsEntry> $entries
     */
    private function renderContentsEntries(array $entries): string
    {
        $items = array_map(
            fn(ContentsEntry $entry): string => '<li>'
                . $this->renderElement('a', $entry->content, ' href="#' . self::escape($entry->headingId) . '"')
                . ($entry->entries === [] ? '' : "\n" . $this->renderContentsEntries($entry->entries) . "\n") . '</li>',
            $entries,
        );

        return "<ol>\n" . implode("\n", $items) . "\n</ol>";
    }

    /**
     * Renders an element that is labeled by its title, if it has one.
     *
     * @param string                $attributes The attributes as HTML, with a space before each
     * @param string                $titleClass The class of the element with the title
     * @param list<InlineNode>|null $title
     * @param string                $content    The HTML of what comes after the title
     */
    private function renderLabeled(
        string $name,
        string $attributes,
        string $titleClass,
        ?array $title,
        ?string $id,
        string $content,
    ): string {
        if ($title === null) {
            return self::wrapParts($name, $attributes, [$content]);
        }

        $id = $id === null ? null : self::escape($id);
        $titleAttributes = " class=\"{$titleClass}\"" . ($id === null ? '' : " id=\"{$id}\"");

        return self::wrapParts($name, $attributes . ($id === null ? '' : " aria-labelledby=\"{$id}\""), [
            $this->renderElement('p', $title, $titleAttributes),
            $content,
        ]);
    }

    /**
     * Renders an element with blocks in it, each on lines of its own.
     *
     * @param string          $attributes The attributes as HTML, with a space before each
     * @param list<BlockNode> $blocks
     * @param string          $title      The HTML of what comes before the blocks
     */
    private function renderParent(string $name, string $attributes, array $blocks, string $title = ''): string
    {
        return self::wrapParts($name, $attributes, [$title, $this->renderBlocks($blocks)]);
    }

    /**
     * Puts pieces of HTML into an element, each on lines of its own.
     *
     * @param string       $attributes The attributes as HTML, with a space before each
     * @param list<string> $parts
     */
    private static function wrapParts(string $name, string $attributes, array $parts): string
    {
        $html = self::joinParts($parts);
        $content = $html === '' ? '' : "\n{$html}\n";

        return "<{$name}{$attributes}>{$content}</{$name}>";
    }

    /**
     * Puts pieces of HTML on lines of their own, without those that are empty.
     *
     * @param list<string> $parts
     */
    private static function joinParts(array $parts): string
    {
        return implode("\n", array_filter($parts, static fn(string $part): bool => $part !== ''));
    }

    /**
     * @param list<InlineNode> $inlines
     */
    private function renderInlines(array $inlines): string
    {
        return implode('', array_map($this->renderInline(...), $inlines));
    }

    private function renderInline(InlineNode $inline): string
    {
        return match (true) {
            $inline instanceof Text => self::escape($inline->text),
            $inline instanceof LineBreak => "<br>\n",
            $inline instanceof Code => '<code>' . self::escape($inline->code) . '</code>',
            $inline instanceof Link => $this->renderLink($inline),
            $inline instanceof Image => $this->renderImage($inline),
            $inline instanceof FootnoteReference => self::renderFootnoteReference($inline),
            $inline instanceof Strong => $this->renderElement('strong', $inline->content),
            $inline instanceof Emphasis => $this->renderElement('em', $inline->content),
            $inline instanceof Underline => $this->renderElement('u', $inline->content),
            $inline instanceof Deleted => $this->renderElement('del', $inline->content),
            $inline instanceof Inserted => $this->renderElement('ins', $inline->content),
            $inline instanceof Subscript => $this->renderElement('sub', $inline->content),
            $inline instanceof Superscript => $this->renderElement('sup', $inline->content),
            $inline instanceof Keyboard => $this->renderElement('kbd', $inline->content),
            $inline instanceof Highlight => $this->renderElement('mark', $inline->content),
            $inline instanceof LangSpan => $this->renderElement(
                'span',
                $inline->content,
                self::languageAttributes($inline->language, $inline->direction),
            ),
            default => throw new InvalidArgumentException(sprintf('There is no HTML for %s.', $inline::class)),
        };
    }

    /**
     * Renders a link. If its name has no address, the output is what the author wrote.
     */
    private function renderLink(Link $link): string
    {
        $text = $this->renderInlines($link->content);

        if ($link->url === null) {
            return "[{$text}]:[" . self::escape($link->name ?? '') . ']';
        }

        return '<a href="' . self::escape($link->url) . '"' . ($link->isMention ? ' class="mention"' : '') . ">{$text}</a>";
    }

    /**
     * Renders an image. If its name has no address, the output is what the author wrote.
     */
    private function renderImage(Image $image): string
    {
        if ($image->url === null) {
            return '![' . $this->renderInlines($image->content) . ']' . self::escape($image->size)
                . ':[' . self::escape($image->name ?? '') . ']';
        }

        return '<img src="' . self::escape($image->url) . '" alt="' . self::escape($image->alt) . '"'
            . ($image->width === null ? '' : " width=\"{$image->width}\"")
            . ($image->height === null ? '' : " height=\"{$image->height}\"") . '>';
    }

    /**
     * Renders a reference to a footnote. If there is no such footnote, the output is what the author wrote.
     */
    private static function renderFootnoteReference(FootnoteReference $reference): string
    {
        if ($reference->label === null || $reference->id === null) {
            return self::escape($reference->source);
        }

        return "<sup><a href=\"#fn{$reference->label}\" id=\"" . self::escape($reference->id)
            . "\" role=\"doc-noteref\">{$reference->label}</a></sup>";
    }

    /**
     * @param list<InlineNode> $content
     * @param string           $attributes The attributes as HTML, with a space before each
     */
    private function renderElement(string $name, array $content, string $attributes = ''): string
    {
        return "<{$name}{$attributes}>" . $this->renderInlines($content) . "</{$name}>";
    }

    /**
     * @param Direction|null $direction Null if the text around has the same one
     */
    private static function languageAttributes(string $language, ?Direction $direction): string
    {
        return ' lang="' . self::escape($language) . '"' . ($direction === null ? '' : " dir=\"{$direction->value}\"");
    }

    /**
     * Escapes a text or the value of an attribute in double quotes.
     */
    private static function escape(string $text): string
    {
        // Text from the parser is valid UTF-8. In a tree built by hand it may not be, and without
        // ENT_SUBSTITUTE the whole text would silently disappear.
        return htmlspecialchars($text, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
