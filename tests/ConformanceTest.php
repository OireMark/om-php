<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\OireMarkParser;
use OireMark\OireMarkWarning;
use OireMark\Tests\Support\CaseReader;
use OireMark\Tests\Support\ConformanceCase;
use OireMark\Tests\Support\HtmlComparer;
use OireMark\Tests\Support\Outcome;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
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
 * Runs the conformance suite in spec/tests.
 *
 * A case listed in tests/pending-cases.txt is reported as incomplete while it fails. As soon as it passes,
 * the test fails until the case is taken off the list. Being listed excuses only a wrong result: if the parser
 * throws anything but an OireMarkException, the test fails for a listed case too.
 */
final class ConformanceTest extends TestCase
{
    private const string SUITE = __DIR__ . '/../spec/tests';
    private const string PENDING = __DIR__ . '/pending-cases.txt';

    #[DataProvider('provideCases')]
    public function testCase(ConformanceCase $case, bool $isPending): void
    {
        $outcome = self::convert($case);

        try {
            self::assertOutcome($case, $outcome);
        } catch (ExpectationFailedException $failure) {
            if ($isPending) {
                self::markTestIncomplete('Listed in tests/pending-cases.txt.');
            }

            throw $failure;
        }

        self::assertFalse($isPending, sprintf('%s passes now. Take it off tests/pending-cases.txt.', $case->id));
    }

    /**
     * @return iterable<string, array{ConformanceCase, bool}>
     */
    public static function provideCases(): iterable
    {
        $pending = array_flip(self::readPendingIds());

        foreach (CaseReader::readDirectory(self::SUITE) as $id => $case) {
            yield $id => [$case, isset($pending[$id])];
        }
    }

    public function testEveryPendingCaseExistsAndIsListedOnce(): void
    {
        $pending = self::readPendingIds();

        self::assertSame([], array_values(array_diff($pending, array_keys(CaseReader::readDirectory(self::SUITE)))));
        self::assertSame(array_values(array_unique($pending)), $pending);
    }

    /**
     * Counts the headings without the reader, so that a mistake in the reader cannot lose cases.
     */
    public function testReaderFindsEveryCase(): void
    {
        foreach (CaseReader::listFiles(self::SUITE) as $path) {
            $text = CaseReader::readFile($path);
            $headings = preg_match_all('/^[ \\t]*h3\\..*\\{#.*\\}[ \\t]*$/m', $text);

            self::assertIsInt($headings, $path);
            self::assertGreaterThan(0, $headings, $path);
            self::assertCount($headings, CaseReader::read($text, basename($path)), $path);
        }
    }

    /**
     * Converts the input of a case with the options of the case.
     */
    private static function convert(ConformanceCase $case): Outcome
    {
        try {
            $result = (new OireMarkParser(
                profile: $case->profile,
                taskLabel: $case->taskLabel,
                backLinkSymbol: $case->backLinkSymbol,
            ))->toHtml($case->input);
        } catch (OireMarkException $exception) {
            return new Outcome(null, $exception->id->value . ' ' . $exception->documentLine);
        }

        return new Outcome($result->html, null, array_map(
            static fn(OireMarkWarning $warning): string => $warning->id->value . ' ' . $warning->line,
            $result->warnings,
        ));
    }

    private static function assertOutcome(ConformanceCase $case, Outcome $actual): void
    {
        $expected = $case->expected;
        $message = sprintf('%s (%s)', $case->id, $case->location);

        self::assertSame($expected->error, $actual->error, $message);

        if ($expected->html !== null) {
            self::assertNotNull($actual->html, $message);
            self::assertSame(HtmlComparer::describe($expected->html), HtmlComparer::describe($actual->html), $message);
        }

        // More warnings than listed are allowed, because the spec makes some of them optional.
        $warnings = $actual->warnings;

        foreach ($expected->warnings as $warning) {
            $index = array_search($warning, $warnings, true);
            self::assertNotFalse($index, sprintf('%s: the warning "%s" is missing.', $message, $warning));
            unset($warnings[$index]);
        }
    }

    /**
     * @return list<string>
     */
    private static function readPendingIds(): array
    {
        $lines = array_map(trim(...), explode("\n", CaseReader::readFile(self::PENDING)));

        return array_values(array_filter(
            $lines,
            static fn(string $line): bool => $line !== '' && !str_starts_with($line, '#'),
        ));
    }
}
