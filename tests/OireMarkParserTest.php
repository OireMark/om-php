<?php

declare(strict_types=1);

namespace OireMark\Tests;

use InvalidArgumentException;
use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Node\LineBreak;
use OireMark\Node\Node;
use OireMark\Node\Paragraph;
use OireMark\Node\Text;
use OireMark\OireMarkFeature;
use OireMark\OireMarkParser;
use OireMark\OireMarkProfile;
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

final class OireMarkParserTest extends TestCase
{
    public function testParseReturnsTreeWithLines(): void
    {
        $document = (new OireMarkParser())->parse("\nOne\n  two\t\n \nThree");

        self::assertCount(2, $document->blocks);
        self::assertSame([], $document->warnings);

        [$first, $second] = $document->blocks;
        self::assertInstanceOf(Paragraph::class, $first);
        self::assertInstanceOf(Paragraph::class, $second);
        self::assertSame(2, $first->line);
        self::assertSame(5, $second->line);
        self::assertSame(
            [[Text::class, 2, 'One'], [LineBreak::class, 2, null], [Text::class, 3, 'two']],
            array_map(self::describe(...), $first->content),
        );
        self::assertSame([[Text::class, 5, 'Three']], array_map(self::describe(...), $second->content));
    }

    public function testToHtmlReturnsHtmlAndWarnings(): void
    {
        $result = (new OireMarkParser())->toHtml("One\ntwo\n\nThree\n");

        self::assertSame("<p>One<br>\ntwo</p>\n<p>Three</p>", $result->html);
        self::assertSame([], $result->warnings);
    }

    public function testEmptyDocumentGivesNoHtml(): void
    {
        $parser = new OireMarkParser();

        self::assertSame('', $parser->toHtml('')->html);
        self::assertSame('', $parser->toHtml(" \r\n\t\n")->html);
    }

    public function testHtmlInDocumentIsEscaped(): void
    {
        $result = (new OireMarkParser())->toHtml('<b title="x">it\'s</b> &copy;');

        self::assertSame('<p>&lt;b title=&quot;x&quot;&gt;it\'s&lt;/b&gt; &amp;copy;</p>', $result->html);
    }

    public function testInvalidDocumentThrowsExceptionWithIdAndLine(): void
    {
        try {
            (new OireMarkParser())->toHtml("One\n\xFF");
            self::fail('There was no exception.');
        } catch (OireMarkException $exception) {
            self::assertSame(ErrorId::InvalidUtf8, $exception->id);
            self::assertSame(2, $exception->documentLine);
            self::assertStringEndsWith('.php', $exception->getFile());
            self::assertNotSame('', $exception->getMessage());
        }
    }

    public function testParserCanBeUsedAgainAfterAnError(): void
    {
        $parser = new OireMarkParser();

        try {
            $parser->parse("One\n\xFF");
            self::fail('There was no exception.');
        } catch (OireMarkException) {
            self::assertSame('<p>Two</p>', $parser->toHtml('Two')->html);
        }
    }

    public function testDocumentKnowsAllowedFeatures(): void
    {
        $features = [OireMarkFeature::Paragraphs, OireMarkFeature::Lists];

        self::assertSame(OireMarkFeature::cases(), (new OireMarkParser())->parse('')->features);
        self::assertSame($features, (new OireMarkParser(features: $features))->parse('')->features);
        self::assertSame(
            OireMarkProfile::Basic->features(),
            (new OireMarkParser(OireMarkProfile::Basic))->parse('')->features,
        );
    }

    public function testTaskLabelNamesCheckboxes(): void
    {
        $name = static fn(?string $label): string => (new OireMarkParser(taskLabel: $label))->toHtml('* [x] A')->html;
        $html = "<ul>\n<li><input type=\"checkbox\" aria-label=\"%s\" checked disabled> A</li>\n</ul>";

        self::assertSame(sprintf($html, '📝'), $name(null));
        self::assertSame(sprintf($html, 'Done &amp; &quot;ready&quot;'), $name('Done & "ready"'));
        self::assertSame(sprintf($html, '📝'), $name(''));
        self::assertSame(sprintf($html, '📝'), $name(" \t\u{A0}"));
    }

    public function testProfileAndFeaturesTogetherAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new OireMarkParser(OireMarkProfile::Basic, [OireMarkFeature::Tables]);
    }

    /**
     * @return array{class-string<Node>, int, string|null}
     */
    private static function describe(Node $node): array
    {
        return [$node::class, $node->line, $node instanceof Text ? $node->text : null];
    }
}
