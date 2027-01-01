<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\OireMarkFeature;
use OireMark\OireMarkParser;
use OireMark\OireMarkProfile;
use OireMark\Tests\Support\Reports;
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
 * What the conformance suite does not cover for profiles: custom sets of features, each feature on its own, documents
 * that narrow what is allowed, and several errors at once.
 */
final class ProfileTest extends TestCase
{
    /** The set in the spec's example (Section 23, "Custom Profiles"). */
    private const array EXAMPLE = [
        OireMarkFeature::InlineFormatting,
        OireMarkFeature::Links,
        OireMarkFeature::Lists,
        OireMarkFeature::Tables,
    ];

    /**
     * Every feature, with a document that uses it. Without the feature, the document is an error on the given line.
     */
    #[DataProvider('provideUses')]
    public function testFeatureIsAnErrorOnlyWhereItIsNotAllowed(OireMarkFeature $feature, string $input, int $line = 1): void
    {
        $others = array_values(array_filter(
            OireMarkFeature::cases(),
            static fn(OireMarkFeature $other): bool => $other !== $feature,
        ));

        self::assertSame("feature-not-in-profile {$line}", self::findError($input, $others));
        self::assertNull(self::findError($input, OireMarkFeature::cases()));
    }

    /**
     * @return iterable<string, array{0: OireMarkFeature, 1: string, 2?: int}>
     */
    public static function provideUses(): iterable
    {
        yield 'formatting' => [OireMarkFeature::InlineFormatting, "A\n*b*", 2];
        yield 'formatting in the text of a link' => [OireMarkFeature::InlineFormatting, '[*a*]:/b'];
        yield 'formatting in an alt text' => [OireMarkFeature::InlineFormatting, '![_a_]:/b'];
        yield 'code span' => [OireMarkFeature::InlineFormatting, '`a`'];
        yield 'formatting in a title' => [OireMarkFeature::InlineFormatting, "[note *a*]\n[/note]"];
        yield 'formatting in a table cell' => [OireMarkFeature::InlineFormatting, '| *a* |'];
        yield 'link' => [OireMarkFeature::Links, 'A [b]:/c'];
        yield 'link in a heading' => [OireMarkFeature::Links, 'h2. [b]:/c'];
        yield 'self-link' => [OireMarkFeature::Links, '[www.example.com]'];
        yield 'image' => [OireMarkFeature::Links, '![a]:/b'];
        yield 'source of a quote' => [OireMarkFeature::Links, "[quote A]:/b\n[/quote]"];
        yield 'block of addresses' => [OireMarkFeature::NamedAddresses, "A\n[links]\na: /b\n[/links]", 2];
        yield 'named address of a link' => [OireMarkFeature::NamedAddresses, '[a]:[b]'];
        yield 'named address of an image' => [OireMarkFeature::NamedAddresses, '![a]:[b]'];
        yield 'named source of a quote' => [OireMarkFeature::NamedAddresses, "[quote]:[b]\n[/quote]"];
        yield 'escape' => [OireMarkFeature::Escapes, 'A \\*'];
        yield 'escaped space' => [OireMarkFeature::Escapes, '10\\ 000'];
        yield 'list' => [OireMarkFeature::Lists, '# a'];
        yield 'code block' => [OireMarkFeature::CodeBlocks, "[code]\n[/code]"];
        yield 'fence' => [OireMarkFeature::CodeBlocks, "```\n```"];
        yield 'quote' => [OireMarkFeature::Quotes, "[quote]\n[/quote]"];
        yield 'short quote' => [OireMarkFeature::ShortQuotes, '> a'];
        yield 'rule' => [OireMarkFeature::HorizontalRules, "A\n---", 2];
        yield 'heading' => [OireMarkFeature::Headings, 'h2. a'];
        yield 'table' => [OireMarkFeature::Tables, '| a |'];
        yield 'table with a caption' => [OireMarkFeature::Tables, "[table A]\n| a |\n[/table]"];
        yield 'note' => [OireMarkFeature::Notes, "[note]\n[/note]"];
        yield 'definition list' => [OireMarkFeature::DefinitionLists, "; a\n: b"];
        yield 'long definition' => [OireMarkFeature::DefinitionLists, "[def a]\n[/def]"];
        yield 'expandable content' => [OireMarkFeature::More, "[more A]\n[/more]"];
        yield 'comment' => [OireMarkFeature::Comments, "A\n[comment]\n[/comment]", 2];
        yield 'comment in the metadata' => [OireMarkFeature::Comments, "[meta]\n[comment]\n[/comment]\n[/meta]", 2];
        yield 'metadata' => [OireMarkFeature::Meta, "\n[meta]\ntitle: a\n[/meta]", 2];
        yield 'language span' => [OireMarkFeature::LangSpans, 'A [lang fr]b[/lang]'];
        yield 'language block' => [OireMarkFeature::LangBlocks, "[lang fr]\nA\n[/lang]"];
        yield 'footnote reference' => [OireMarkFeature::Footnotes, "A\nb[fn1]", 2];
        yield 'footnote block' => [OireMarkFeature::Footnotes, "[fn]\n1. a\n[/fn]"];
        yield 'table of contents' => [OireMarkFeature::TableOfContents, '[toc]'];
    }

    /**
     * What only looks like a feature is text, so it is never an error.
     *
     * @param list<OireMarkFeature> $features
     */
    #[DataProvider('provideText')]
    public function testTextIsNoFeature(array $features, string $input, string $html): void
    {
        $result = (new OireMarkParser(features: $features))->toHtml($input);

        self::assertSame($html, $result->html);
        self::assertSame([], $result->warnings);
    }

    /**
     * @return iterable<string, array{list<OireMarkFeature>, string, string}>
     */
    public static function provideText(): iterable
    {
        yield 'markers without a partner' => [[], '2 * 3 `a *b', '2 * 3 `a *b'];
        yield 'backslash that escapes nothing' => [[], 'C:\\dir', 'C:\\dir'];
        yield 'brackets' => [[], '[a]: [b] [1]', '[a]: [b] [1]'];
        yield 'code in an address' => [[OireMarkFeature::Links], '[a]:/-b-/c', '<a href="/-b-/c">a</a>'];
        yield 'reference in an alt text' => [
            [OireMarkFeature::Links],
            '![a [fn1]]:/b',
            '<img src="/b" alt="a [fn1]">',
        ];
        yield 'heading without a space' => [[OireMarkFeature::Lists], 'h2.Title', '<p>h2.Title</p>'];
        yield 'list marker without a space' => [[], '#1', '#1'];
    }

    /**
     * Paragraphs are not in the set of the spec's example, but text has to be possible in it.
     */
    public function testExampleOfTheSpecAllowsParagraphs(): void
    {
        $parser = new OireMarkParser(features: self::EXAMPLE);

        self::assertSame(
            "<p>A<br>\n<strong>b</strong></p>\n<ul>\n<li>c<br>\nd</li>\n</ul>\n<p>e</p>",
            $parser->toHtml("A\n*b*\n\n* c\nd\n\ne")->html,
        );
        self::assertSame([
            OireMarkFeature::InlineFormatting,
            OireMarkFeature::Links,
            OireMarkFeature::Paragraphs,
            OireMarkFeature::Lists,
            OireMarkFeature::Tables,
        ], $parser->parse('')->features);
        self::assertSame('feature-not-in-profile 3', self::findError("A\n\nh2. B", self::EXAMPLE));
    }

    /**
     * @param list<OireMarkFeature> $features
     */
    #[DataProvider('provideInlineSets')]
    public function testSetOfInlineFeaturesAllowsOneLine(array $features): void
    {
        self::assertSame('A &amp; b', (new OireMarkParser(features: $features))->toHtml("A & b\n\n")->html);
        self::assertSame('', (new OireMarkParser(features: $features))->toHtml("\n")->html);
        self::assertSame('feature-not-in-profile 2', self::findError("A\nb", $features));
        self::assertSame('feature-not-in-profile 2', self::findError("\nA", $features));
    }

    /**
     * @return iterable<string, array{list<OireMarkFeature>}>
     */
    public static function provideInlineSets(): iterable
    {
        yield 'no feature' => [[]];
        yield 'some inline features' => [[OireMarkFeature::Links, OireMarkFeature::Escapes]];
        yield 'the inline profile' => [OireMarkProfile::Inline->features()];
    }

    public function testParagraphsAloneAllowSeveralLines(): void
    {
        $parser = new OireMarkParser(features: [OireMarkFeature::Paragraphs]);

        self::assertSame("<p>A<br>\nb</p>\n<p>c</p>", $parser->toHtml("A\nb\n\nc")->html);
    }

    public function testOrderAndRepetitionOfFeaturesDoNotMatter(): void
    {
        $features = [OireMarkFeature::Tables, OireMarkFeature::Links, OireMarkFeature::Tables, OireMarkFeature::Paragraphs];

        self::assertSame(
            [OireMarkFeature::Links, OireMarkFeature::Paragraphs, OireMarkFeature::Tables],
            (new OireMarkParser(features: $features))->parse('')->features,
        );
    }

    /**
     * @param list<OireMarkFeature> $allowed
     * @param list<OireMarkFeature> $expected
     */
    #[DataProvider('provideDocumentProfiles')]
    public function testDocumentCanOnlyNarrowFeatures(array $allowed, string $profile, array $expected): void
    {
        self::assertSame(
            $expected,
            (new OireMarkParser(features: $allowed))->parse("[meta]\nprofile: {$profile}\n[/meta]")->features,
        );
    }

    /**
     * @return iterable<string, array{list<OireMarkFeature>, string, list<OireMarkFeature>}>
     */
    public static function provideDocumentProfiles(): iterable
    {
        $basic = OireMarkProfile::Basic->features();
        $custom = [
            OireMarkFeature::Links,
            OireMarkFeature::Paragraphs,
            OireMarkFeature::Lists,
            OireMarkFeature::Tables,
            OireMarkFeature::Meta,
        ];

        yield 'narrower profile' => [OireMarkFeature::cases(), 'basic', $basic];
        yield 'wider profile' => [$basic, 'full', $basic];
        yield 'custom set and a profile without a part of it' => [
            $custom,
            'basic',
            [OireMarkFeature::Links, OireMarkFeature::Paragraphs, OireMarkFeature::Lists, OireMarkFeature::Meta],
        ];
        yield 'custom set and a profile with all of it' => [$custom, 'standard', $custom];
        yield 'profile that does not exist' => [$custom, 'none', $custom];
    }

    public function testParserKeepsItsFeaturesAfterDocumentThatNarrowsThem(): void
    {
        $parser = new OireMarkParser();
        $parser->parse("[meta]\nprofile: basic\n[/meta]");

        self::assertSame('<h2 id="a">A</h2>', $parser->toHtml('h2. A')->html);
    }

    #[DataProvider('provideErrors')]
    public function testReportsFirstErrorOfLine(OireMarkProfile $profile, string $input, string $error): void
    {
        self::assertSame($error, self::findError($input, $profile->features()));
    }

    /**
     * @return iterable<string, array{OireMarkProfile, string, string}>
     */
    public static function provideErrors(): iterable
    {
        $inline = OireMarkProfile::Inline;
        $basic = OireMarkProfile::Basic;

        yield 'heading in a quote' => [$basic, "[quote]\nh2. A\n[/quote]", 'invalid-nesting 2'];
        yield 'nested item without a parent' => [$inline, '** a', 'invalid-nesting 1'];
        yield 'item that is too deep' => [$inline, str_repeat('*', 17) . ' a', 'nesting-too-deep 1'];
        yield 'closing tag' => [$basic, '[/note]', 'mismatched-tag 1'];
        yield 'long definition without a term' => [$basic, '[def]', 'feature-not-in-profile 1'];
        yield 'definition without a term' => [$basic, ': a', 'feature-not-in-profile 1'];
        yield 'tag after a footnote reference' => [$basic, 'A[fn1] [note]', 'feature-not-in-profile 1'];
        yield 'tag before a footnote reference' => [$basic, 'A [note] b[fn1]', 'feature-not-in-profile 1'];
        yield 'footnote reference in the text of a link' => [$basic, '[a [fn1]]:/b', 'feature-not-in-profile 1'];
        yield 'reserved tag' => [$basic, '[video]', 'reserved-tag 1'];

        yield 'second line with a tag in it' => [$inline, "A\nb [note]", 'feature-not-in-profile 2'];
        yield 'second line with a closing tag' => [$inline, "A\n[/note]", 'mismatched-tag 2'];
        yield 'second line with metadata' => [$inline, "A\n[meta]\n[/meta]", 'meta-not-first 2'];
        yield 'metadata after a blank line' => [$inline, "\n[meta]\n[/meta]", 'feature-not-in-profile 2'];
        yield 'second line that is not valid' => [$inline, "A\n\xFF", 'invalid-utf8 2'];

        yield 'document that chooses the inline profile' => [
            OireMarkProfile::Full,
            "\n[meta]\nprofile: inline\n[/meta]\n\nA",
            'feature-not-in-profile 2',
        ];
        yield 'open metadata in the inline profile' => [$inline, "[meta]\nlang: en", 'unclosed-block 1'];
    }

    public function testMessageNamesFeatureAndProfile(): void
    {
        self::assertSame(
            'The feature "definition lists" is not allowed in the profile "basic".',
            self::findException('; a', OireMarkProfile::Basic->features())?->getMessage(),
        );
        self::assertSame(
            'The feature "table of contents" is not allowed in the profile "standard".',
            self::findException('[toc]', OireMarkProfile::Standard->features())?->getMessage(),
        );
        self::assertSame(
            'The feature "footnotes" is not allowed in the profile "standard".',
            self::findException("[meta]\nprofile: standard\n[/meta]\na[fn1]", OireMarkFeature::cases())?->getMessage(),
        );
        self::assertSame(
            'The feature "headings" is not allowed here.',
            self::findException('h1. a', self::EXAMPLE)?->getMessage(),
        );
        self::assertSame(
            'More than one line is not allowed in the profile "inline".',
            self::findException("a\nb", OireMarkProfile::Inline->features())?->getMessage(),
        );
    }

    public function testMissingSpaceOfHeadingIsOnlyWorthWarningWhereHeadingsAreAllowed(): void
    {
        $count = static fn(OireMarkProfile $profile): int => count((new OireMarkParser($profile))->parse('h2.A')->warnings);

        self::assertSame(1, $count(OireMarkProfile::Standard));
        self::assertSame(0, $count(OireMarkProfile::Basic));
    }

    /**
     * @param list<OireMarkFeature> $features
     */
    private static function findError(string $input, array $features): ?string
    {
        return Reports::findError($input, new OireMarkParser(features: $features));
    }

    /**
     * @param list<OireMarkFeature> $features
     */
    private static function findException(string $input, array $features): ?OireMarkException
    {
        try {
            (new OireMarkParser(features: $features))->parse($input);
        } catch (OireMarkException $exception) {
            return $exception;
        }

        return null;
    }
}
