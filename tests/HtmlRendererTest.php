<?php

declare(strict_types=1);

namespace OireMark\Tests;

use InvalidArgumentException;
use OireMark\HtmlRenderer;
use OireMark\Node\BlockNode;
use OireMark\Node\DefinitionEntry;
use OireMark\Node\DefinitionList;
use OireMark\Node\Document;
use OireMark\Node\FootnoteDefinition;
use OireMark\Node\FootnoteReference;
use OireMark\Node\Heading;
use OireMark\Node\HorizontalRule;
use OireMark\Node\Image;
use OireMark\Node\InlineNode;
use OireMark\Node\ItemList;
use OireMark\Node\ListItem;
use OireMark\Node\Note;
use OireMark\Node\Paragraph;
use OireMark\Node\TaskState;
use OireMark\Node\Text;
use OireMark\OireMarkFeature;
use OireMark\OireMarkProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
 * Trees that only an application can build. The parser's own trees are covered by the conformance suite.
 */
final class HtmlRendererTest extends TestCase
{
    public function testInvalidUtf8DoesNotMakeTextDisappear(): void
    {
        self::assertSame("<p>a\u{FFFD}b</p>", self::render(new Paragraph(1, [new Text(1, "a\xFFb")])));
    }

    public function testHeadingWithoutIdHasNoAttribute(): void
    {
        self::assertSame('<h3>a</h3>', self::render(new Heading(1, 3, [new Text(1, 'a')])));
    }

    public function testIdIsEscaped(): void
    {
        self::assertSame('<h1 id="&quot;&lt;">a</h1>', self::render(new Heading(1, 1, [new Text(1, 'a')], '"<')));
    }

    public function testNoteWithoutIdIsNotLabeled(): void
    {
        self::assertSame(
            "<div role=\"note\" class=\"note\">\n<p class=\"note-title\">a</p>\n</div>",
            self::render(new Note(1, [], [new Text(1, 'a')])),
        );
    }

    #[DataProvider('provideTaskLabels')]
    public function testTaskLabel(?string $fromDocument, ?string $fromApplication, string $expected): void
    {
        $list = new ItemList(1, false, [new ListItem(1, [new Text(1, 'a')], task: TaskState::Open)]);
        $meta = $fromDocument === null ? [] : ['task-label' => $fromDocument];

        self::assertSame(
            "<ul>\n<li><input type=\"checkbox\" aria-label=\"{$expected}\" disabled> a</li>\n</ul>",
            (new HtmlRenderer($fromApplication))->render(new Document([$list], OireMarkFeature::cases(), meta: $meta)),
        );
    }

    /**
     * @return iterable<string, array{string|null, string|null, string}>
     */
    public static function provideTaskLabels(): iterable
    {
        yield 'nothing is set' => [null, null, '📝'];
        yield 'application' => [null, 'Done', 'Done'];
        yield 'document' => ['Готово', null, 'Готово'];
        yield 'document wins' => ['Готово', 'Done', 'Готово'];
        yield 'blank in the document' => [" \t", 'Done', 'Done'];
        yield 'blank in both' => ['', "\u{A0}\n", '📝'];
        yield 'plain text' => ['*A* & "b"', null, '*A* &amp; &quot;b&quot;'];
    }

    public function testDocumentDoesNotChangeLabelOfNextOne(): void
    {
        $renderer = new HtmlRenderer('Done');
        $list = new ItemList(1, false, [new ListItem(1, [new Text(1, 'a')], task: TaskState::Done)]);
        $renderer->render(new Document([$list], OireMarkFeature::cases(), meta: ['task-label' => 'Fini']));

        self::assertStringContainsString('aria-label="Done"', $renderer->render(new Document([$list], OireMarkFeature::cases())));
    }

    public function testStyleOfListIsEscaped(): void
    {
        self::assertSame(
            "<ol type=\"&quot;\">\n<li>a</li>\n</ol>",
            self::render(new ItemList(1, true, [new ListItem(1, [new Text(1, 'a')])], style: '"')),
        );
    }

    public function testReferenceWithoutIdIsWrittenAsItWasTyped(): void
    {
        self::assertSame('<p>&lt;[fn1]</p>', self::render(new Paragraph(1, [new FootnoteReference(1, 1, '<[fn1]')])));
    }

    public function testFootnotesNeedNoOtherBlocks(): void
    {
        $document = new Document([], OireMarkFeature::cases(), footnotes: [new FootnoteDefinition(1, 1, [], '"')]);

        self::assertSame(
            "<section class=\"footnotes\" role=\"doc-endnotes\">\n<ol>\n"
                . "<li id=\"fn1\"> <a href=\"#&quot;\" role=\"doc-backlink\">↩</a></li>\n</ol>\n</section>",
            (new HtmlRenderer())->render($document),
        );
    }

    public function testOnlyParagraphsLoseTheirElementWithoutTheirFeature(): void
    {
        self::assertSame(
            "<h2>a</h2>\nb\n<hr>",
            (new HtmlRenderer())->render(new Document(
                [new Heading(1, 2, [new Text(1, 'a')]), new Paragraph(2, [new Text(2, 'b')]), new HorizontalRule(3)],
                [],
            )),
        );
    }

    public function testFootnotesAreLeftOutWithoutTheFeatureForParagraphs(): void
    {
        $document = new Document(
            [new Paragraph(1, [new Text(1, 'a')])],
            OireMarkProfile::Inline->features(),
            footnotes: [new FootnoteDefinition(1, 1, [new Text(1, 'b')])],
        );

        self::assertSame('a', (new HtmlRenderer())->render($document));
    }

    public function testImageWithoutAddressIsWrittenAsItWasTyped(): void
    {
        self::assertSame(
            '<p>![a]{&lt;01}:[b]</p>',
            self::render(new Paragraph(1, [new Image(1, 'a', null, 'b', 1, content: [new Text(1, 'a')], size: '{<01}')])),
        );
    }

    public function testUnknownBlockIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::render(new class(1) implements BlockNode {
            public function __construct(public readonly int $line) {}
        });
    }

    public function testUnknownDefinitionEntryIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::render(new DefinitionList(1, [new class(1) implements DefinitionEntry {
            public function __construct(public readonly int $line) {}
        }]));
    }

    public function testUnknownInlineNodeIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::render(new Paragraph(1, [new class(1) implements InlineNode {
            public function __construct(public readonly int $line) {}
        }]));
    }

    private static function render(BlockNode $block): string
    {
        return (new HtmlRenderer())->render(new Document([$block], OireMarkFeature::cases()));
    }
}
