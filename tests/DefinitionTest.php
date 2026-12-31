<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\Node\DefinitionList;
use OireMark\Node\DefinitionTerm;
use OireMark\Node\LongDefinition;
use OireMark\Node\Paragraph;
use OireMark\Node\ShortDefinition;
use OireMark\OireMarkParser;
use OireMark\OireMarkWarning;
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
 * What the conformance suite does not cover for definition lists: the tree, mixtures of both forms, comments,
 * several errors at once, and optional warnings.
 */
final class DefinitionTest extends TestCase
{
    public function testBuildsTreeWithLines(): void
    {
        $blocks = (new OireMarkParser())->parse("A\n; B\n: C\nD\n[def E]\n\nF\n[/def]\nG")->blocks;

        self::assertCount(3, $blocks);
        [, $list, $paragraph] = $blocks;
        self::assertInstanceOf(DefinitionList::class, $list);
        self::assertSame(2, $list->line);
        self::assertCount(4, $list->entries);

        [$term, $short, $longTerm, $long] = $list->entries;
        self::assertInstanceOf(DefinitionTerm::class, $term);
        self::assertSame(2, $term->line);
        self::assertInstanceOf(ShortDefinition::class, $short);
        self::assertSame(3, $short->line);
        self::assertCount(3, $short->content);
        self::assertInstanceOf(DefinitionTerm::class, $longTerm);
        self::assertSame(5, $longTerm->line);
        self::assertInstanceOf(LongDefinition::class, $long);
        self::assertSame(5, $long->line);
        self::assertCount(1, $long->blocks);
        self::assertSame(7, $long->blocks[0]->line);

        self::assertInstanceOf(Paragraph::class, $paragraph);
        self::assertSame(9, $paragraph->line);
    }

    #[DataProvider('provideDocuments')]
    public function testConvertsDocument(string $input, string $html): void
    {
        self::assertSame($html, str_replace("\n", '', (new OireMarkParser())->toHtml($input)->html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDocuments(): iterable
    {
        yield 'spaces and tabs after the markers' => ["; \t A\n:\t b", '<dl><dt>A</dt><dd>b</dd></dl>'];
        yield 'markers without text' => [";\n:", '<p>;<br>:</p>'];
        yield 'marker without text after a definition' => ["; A\n: b\n:", '<dl><dt>A</dt><dd>b<br>:</dd></dl>'];
        yield 'marker as the text of a definition' => ["; A\n: ; b", '<dl><dt>A</dt><dd>; b</dd></dl>'];

        yield 'short definition after the long form' => [
            "[def A]\nb\n[/def]\n: c",
            '<dl><dt>A</dt><dd><p>b</p></dd><dd>c</dd></dl>',
        ];
        yield 'terms before the long form' => [
            "; A\n; B\n[def C]\nd\n[/def]",
            '<dl><dt>A</dt><dt>B</dt><dt>C</dt><dd><p>d</p></dd></dl>',
        ];
        yield 'text after the long form' => ["[def A]\nb\n[/def]\nc", '<dl><dt>A</dt><dd><p>b</p></dd></dl><p>c</p>'];
        yield 'list in the long form after a list' => [
            "* a\n[def B]\n# c\n## d\n[/def]\n* e",
            '<ul><li>a</li></ul><dl><dt>B</dt><dd><ol><li>c<ol><li>d</li></ol></li></ol></dd></dl><ul><li>e</li></ul>',
        ];
        yield 'long form without content' => ["[def A]\n[/def]", '<dl><dt>A</dt><dd></dd></dl>'];
        yield 'escaped space as a term' => ["[def \\ ]\nb\n[/def]", "<dl><dt>\u{A0}</dt><dd><p>b</p></dd></dl>"];
        yield 'both forms in an expandable block' => [
            "[more A]\n; B\n: c\n[def D]\ne\n[/def]\n[/more]",
            '<details><summary>A</summary><dl><dt>B</dt><dd>c</dd><dt>D</dt><dd><p>e</p></dd></dl></details>',
        ];

        yield 'comment before a definition' => [
            "; A\n[comment]\n\n[/comment]\n: b",
            '<dl><dt>A</dt><dd>b</dd></dl>',
        ];
        yield 'comment between the lines of a definition' => [
            "; A\n: b\n[comment]\n[/comment]\nc",
            '<dl><dt>A</dt><dd>b<br>c</dd></dl>',
        ];
        yield 'comment after the long form' => [
            "[def A]\nb\n[/def]\n[comment]\n[/comment]\n; C\n: d",
            '<dl><dt>A</dt><dd><p>b</p></dd><dt>C</dt><dd>d</dd></dl>',
        ];
    }

    #[DataProvider('provideErrors')]
    public function testReportsError(string $input, string $error): void
    {
        try {
            (new OireMarkParser())->parse($input);
        } catch (OireMarkException $exception) {
            self::assertSame($error, $exception->id->value . ' ' . $exception->documentLine);

            return;
        }

        self::fail('There is no error.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'last of several terms' => ["; A\n; B", 'term-without-definition 2'];
        yield 'term before the end of its container' => ["[more A]\n; B\n[/more]", 'term-without-definition 2'];
        yield 'term before a list' => ["; A\n* b", 'term-without-definition 1'];
        yield 'term before a rule' => ["; A\n---", 'term-without-definition 1'];
        yield 'term before a short quote' => ["; A\n> b", 'term-without-definition 1'];
        yield 'term before a code block that is never closed' => ["; A\n[code]", 'term-without-definition 1'];
        yield 'definition directly after a paragraph' => ["A\n: b", 'definition-without-term 2'];
        yield 'definition after a list' => ["* a\n: b", 'definition-without-term 2'];
        yield 'definition after the long form and a blank line' => [
            "[def A]\nb\n[/def]\n\n: c",
            'definition-without-term 5',
        ];
        yield 'definition in the long form' => ["[def A]\n: b", 'invalid-nesting 2'];
        yield 'definition without a term in a note' => ["[note]\n: a", 'invalid-nesting 2'];
        yield 'term in a quote' => ["[quote]\n; A", 'invalid-nesting 2'];
        yield 'long form without a term in a note' => ["[note]\n[def]", 'invalid-nesting 2'];
        yield 'long form as the seventeenth level' => [str_repeat("[more A]\n", 16) . '[def B]', 'nesting-too-deep 17'];
        yield 'list in the long form as the seventeenth level' => [
            str_repeat("[more A]\n", 15) . "[def B]\n* c",
            'nesting-too-deep 17',
        ];
        yield 'closing tag without a block' => ['[/def]', 'mismatched-tag 1'];

        yield 'definition without a term, with a tag' => [': [note]', 'block-tag-mid-line 1'];
        yield 'term with a tag' => ['; [note]', 'block-tag-mid-line 1'];
        yield 'term of the long form with a tag' => ['[def [note]]', 'block-tag-mid-line 1'];
        yield 'term and a wrong closing tag' => ["[more A]\n; B\n[/note]", 'mismatched-tag 3'];
        yield 'term at the end of an open block' => ["[more A]\n; B", 'unclosed-block 1'];
        yield 'term and an open comment' => ["; A\n[comment]", 'unclosed-block 2'];
        yield 'term and a list item without a parent' => ["; A\n** b", 'invalid-nesting 2'];
        yield 'term and text with a tag' => ["; A\nb [note]", 'block-tag-mid-line 2'];
        yield 'term and a short quote with a tag' => ["; A\n> [note]", 'block-tag-mid-line 2'];
        yield 'term and a title with a tag' => ["; A\n[note [quote]]", 'block-tag-mid-line 2'];
        yield 'term and a missing title' => ["; A\n[more]", 'more-without-title 2'];
        yield 'term and a missing term' => ["; A\n[def]", 'def-without-term 2'];
        yield 'term and a heading with an ID that is taken' => [
            "h2. A {#a}\n; B\nh2. C {#a}",
            'duplicate-id 3',
        ];
    }

    public function testWarnsAboutEmptyLongForm(): void
    {
        $warnings = (new OireMarkParser())->toHtml("; A\n: b\n[def C]\n\n[/def]\n[def D]\ne\n[/def]")->warnings;

        self::assertSame(['empty-block 3'], array_map(
            static fn(OireMarkWarning $warning): string => $warning->id->value . ' ' . $warning->line,
            $warnings,
        ));
    }
}
