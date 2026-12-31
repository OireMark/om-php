<?php

declare(strict_types=1);

namespace OireMark;

use InvalidArgumentException;
use OireMark\Node\BlockNode;
use OireMark\Node\Code;
use OireMark\Node\CodeBlock;
use OireMark\Node\Deleted;
use OireMark\Node\Document;
use OireMark\Node\Emphasis;
use OireMark\Node\Heading;
use OireMark\Node\Highlight;
use OireMark\Node\HorizontalRule;
use OireMark\Node\InlineNode;
use OireMark\Node\Inserted;
use OireMark\Node\Keyboard;
use OireMark\Node\LineBreak;
use OireMark\Node\More;
use OireMark\Node\Note;
use OireMark\Node\Paragraph;
use OireMark\Node\Quote;
use OireMark\Node\ShortQuote;
use OireMark\Node\Strong;
use OireMark\Node\Subscript;
use OireMark\Node\Superscript;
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
final class HtmlRenderer
{
    public function render(Document $document): string
    {
        return $this->renderBlocks($document->blocks);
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
            $block instanceof Quote => $this->renderQuote($block),
            $block instanceof ShortQuote => $this->renderParent('blockquote', '', $block->paragraphs),
            $block instanceof Note => $this->renderNote($block),
            $block instanceof More => $this->renderParent(
                'details',
                '',
                $block->blocks,
                $this->renderElement('summary', $block->title),
            ),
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

    private function renderQuote(Quote $quote): string
    {
        $html = $this->renderParent('blockquote', '', $quote->blocks);

        return $quote->author === null
            ? $html
            : "<figure class=\"quote\">\n{$html}\n" . $this->renderElement('figcaption', $quote->author) . "\n</figure>";
    }

    private function renderNote(Note $note): string
    {
        $attributes = ' role="note" class="note"';

        if ($note->title === null) {
            return $this->renderParent('div', $attributes, $note->blocks);
        }

        $id = $note->id === null ? null : self::escape($note->id);

        return $this->renderParent(
            'div',
            $attributes . ($id === null ? '' : " aria-labelledby=\"{$id}\""),
            $note->blocks,
            '<p class="note-title"' . ($id === null ? '' : " id=\"{$id}\"") . '>' . $this->renderInlines($note->title) . '</p>',
        );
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
        $parts = array_filter([$title, $this->renderBlocks($blocks)], static fn(string $part): bool => $part !== '');
        $content = $parts === [] ? '' : "\n" . implode("\n", $parts) . "\n";

        return "<{$name}{$attributes}>{$content}</{$name}>";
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
            $inline instanceof Strong => $this->renderElement('strong', $inline->content),
            $inline instanceof Emphasis => $this->renderElement('em', $inline->content),
            $inline instanceof Underline => $this->renderElement('u', $inline->content),
            $inline instanceof Deleted => $this->renderElement('del', $inline->content),
            $inline instanceof Inserted => $this->renderElement('ins', $inline->content),
            $inline instanceof Subscript => $this->renderElement('sub', $inline->content),
            $inline instanceof Superscript => $this->renderElement('sup', $inline->content),
            $inline instanceof Keyboard => $this->renderElement('kbd', $inline->content),
            $inline instanceof Highlight => $this->renderElement('mark', $inline->content),
            default => throw new InvalidArgumentException(sprintf('There is no HTML for %s.', $inline::class)),
        };
    }

    /**
     * @param list<InlineNode> $content
     */
    private function renderElement(string $name, array $content): string
    {
        return "<{$name}>" . $this->renderInlines($content) . "</{$name}>";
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
