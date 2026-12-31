<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\OireMarkFeature;
use OireMark\OireMarkParser;
use OireMark\OireMarkProfile;
use OireMark\OireMarkWarning;
use OireMark\Tests\Support\Growth;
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
 * What the conformance suite does not cover for metadata: the values in the tree, unusual lines, several errors at
 * once, warnings, and speed.
 */
final class MetaTest extends TestCase
{
    /**
     * @param array<string, string> $values
     */
    #[DataProvider('provideValues')]
    public function testTreeKnowsValues(string $lines, array $values): void
    {
        self::assertSame($values, (new OireMarkParser())->parse("[meta]\n{$lines}\n[/meta]\n\nText")->meta);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function provideValues(): iterable
    {
        yield 'every key' => [
            "lang: uk\nprofile: standard\ntitle: A\nauthor: B\ntask-label: C",
            ['lang' => 'uk', 'profile' => 'standard', 'title' => 'A', 'author' => 'B', 'task-label' => 'C'],
        ];
        yield 'spaces and tabs around the line and the value' => ["  title: \t A  b \t ", ['title' => 'A  b']];
        yield 'no space after the colon' => ['title:A', ['title' => 'A']];
        yield 'colon in the value' => ['title: Plan 1: https://a.b', ['title' => 'Plan 1: https://a.b']];
        yield 'markup in the value' => ['title: *A* \\* [note] [/meta]', ['title' => '*A* \\* [note] [/meta]']];
        yield 'blank lines' => ["\ntitle: A\n \t\nlang: en\n", ['title' => 'A', 'lang' => 'en']];
        yield 'comment' => ["title: A\n[comment]\nlang: uk\n[/meta]\n[/comment]\nlang: en", ['title' => 'A', 'lang' => 'en']];
        yield 'last value of a key' => ["title: A\ntitle: B", ['title' => 'B']];
        yield 'blank values' => ["title:\nauthor: \u{A0}\nlang: en\nlang: ", []];
        yield 'unknown keys' => ["color: red\nTitle: A\ntitle : B\nmy key: C", []];
        yield 'nothing' => ['', []];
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
        yield 'line without a colon' => ["[meta]\ntitle A\n[/meta]", 'invalid-nesting 2'];
        yield 'line without a key' => ["[meta]\n: A\n[/meta]", 'invalid-nesting 2'];
        yield 'block' => ["[meta]\n[note]\n[/note]\n[/meta]", 'invalid-nesting 2'];
        yield 'block with a colon in its title' => ["[meta]\n[note A: b]\n[/meta]", 'invalid-nesting 2'];
        yield 'reserved tag' => ["[meta]\n[video]\n[/meta]", 'invalid-nesting 2'];
        yield 'reserved closing tag' => ["[meta]\n[/video]\n[/meta]", 'invalid-nesting 2'];
        yield 'closing tag of another block' => ["[meta]\n[/note]\n[/meta]", 'mismatched-tag 2'];
        yield 'closing tag of a comment' => ["[meta]\n[/comment]\n[/meta]", 'mismatched-tag 2'];
        yield 'closing tag alone' => ['[/meta]', 'mismatched-tag 1'];
        yield 'closing tag in another block' => ["[more A]\n[/meta]", 'mismatched-tag 2'];
        yield 'second closing tag' => ["[meta]\n[/meta]\n[/meta]", 'mismatched-tag 3'];
        yield 'closing tag after a value' => ["[meta]\ntitle: A [/meta]\n\nText: b", 'unclosed-block 1'];
        yield 'open comment' => ["[meta]\n[comment]\n[/meta]", 'unclosed-block 2'];

        yield 'block in itself' => ["[meta]\n[meta]\n[/meta]", 'meta-not-first 2'];
        yield 'after a comment and a paragraph' => ["[comment]\n[/comment]\nA\n[meta]", 'meta-not-first 4'];
        yield 'after a table' => ["| a |\n[meta]\n[/meta]", 'meta-not-first 2'];
        yield 'where few blocks are allowed' => ["[note]\n[meta]\n[/meta]\n[/note]", 'meta-not-first 2'];
        yield 'in the block of addresses' => ["[links]\n[meta]\n[/meta]\n[/links]", 'meta-not-first 2'];
        yield 'after the block of addresses' => ["[links]\n[/links]\n[meta]\n[/meta]", 'meta-not-first 3'];
        yield 'text after the tag' => ["[meta] A\n[/meta]", 'block-tag-mid-line 1'];
        yield 'text before the tag' => ["A [meta]\n[/meta]", 'block-tag-mid-line 1'];
    }

    /**
     * @param list<string>               $warnings
     * @param list<OireMarkFeature>|null $features
     */
    #[DataProvider('provideWarnings')]
    public function testWarns(string $lines, array $warnings, ?array $features = null): void
    {
        self::assertSame($warnings, array_map(
            static fn(OireMarkWarning $warning): string => $warning->id->value . ' ' . $warning->line,
            (new OireMarkParser(features: $features))->toHtml("[meta]\n{$lines}[/meta]")->warnings,
        ));
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string>, 2?: list<OireMarkFeature>}>
     */
    public static function provideWarnings(): iterable
    {
        yield 'known keys' => ["lang: en\nprofile: full\ntitle:\n", []];
        yield 'unknown keys' => ["color: red\nlang: en\nLang: en\n", ['meta-unknown-key 2', 'meta-unknown-key 4']];
        yield 'empty block' => ["\n[comment]\n[/comment]\n", ['empty-block 1']];
        yield 'profile that does not exist' => ["lang: en\nprofile: Basic\n", ['profile-mismatch 3']];
        yield 'wider profile than allowed' => [
            "lang: en\nprofile: standard\n",
            ['profile-mismatch 3'],
            OireMarkProfile::Basic->features(),
        ];
        yield 'profile with other features than allowed' => [
            "profile: basic\n",
            ['profile-mismatch 2'],
            [OireMarkFeature::Tables, OireMarkFeature::Meta],
        ];
        yield 'narrower profile than allowed' => ["profile: basic\n", [], OireMarkProfile::Standard->features()];
        yield 'last of two profiles' => ["profile: full\nprofile: basic\n", [], OireMarkProfile::Basic->features()];
    }

    #[DataProvider('provideHostileText')]
    public function testTimeGrowsWithLength(string $start, string $part): void
    {
        self::assertLessThan(Growth::LIMIT, Growth::measure(
            static fn(int $count): string => $start . str_repeat($part, $count) . "\n[/meta]",
            static function(string $text): void {
                try {
                    (new OireMarkParser())->parse($text);
                } catch (OireMarkException) {
                    // An error at the end of a long line has to be found in proportional time too.
                }
            },
            16_000,
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHostileText(): iterable
    {
        yield 'lines with the same key' => ["[meta]\n", "lang: en\n"];
        yield 'unknown keys' => ["[meta]\n", "a: b\n"];
        yield 'spaces without a colon' => ["[meta]\na", ' '];
        yield 'spaces in a value' => ["[meta]\ntitle: a", ' a'];
        yield 'colons' => ["[meta]\ntitle", ':'];
        yield 'brackets' => ["[meta]\n", '['];
    }
}
