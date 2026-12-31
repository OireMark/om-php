<?php

declare(strict_types=1);

namespace OireMark\Tests;

use InvalidArgumentException;
use OireMark\HtmlRenderer;
use OireMark\Node\BlockNode;
use OireMark\Node\Document;
use OireMark\Node\Heading;
use OireMark\Node\InlineNode;
use OireMark\Node\Note;
use OireMark\Node\Paragraph;
use OireMark\Node\Text;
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

    public function testUnknownBlockIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::render(new class(1) implements BlockNode {
            public function __construct(public readonly int $line) {}
        });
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
        return (new HtmlRenderer())->render(new Document([$block], []));
    }
}
