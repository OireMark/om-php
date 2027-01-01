<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Exception\OireMarkException;
use OireMark\OireMarkParser;
use OireMark\Tests\Support\CaseReader;
use OireMark\Tests\Support\ConformanceCase;
use OireMark\Tests\Support\HtmlComparer;
use OireMark\Tests\Support\Outcome;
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
 * Runs the conformance suite in spec/tests.
 */
final class ConformanceTest extends TestCase
{
    private const string SUITE = __DIR__ . '/../spec/tests';

    #[DataProvider('provideCases')]
    public function testCase(ConformanceCase $case): void
    {
        self::assertOutcome($case, self::convert($case));
    }

    /**
     * @return iterable<string, array{ConformanceCase}>
     */
    public static function provideCases(): iterable
    {
        foreach (CaseReader::readDirectory(self::SUITE) as $id => $case) {
            yield $id => [$case];
        }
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
            return new Outcome(null, Reports::describeError($exception));
        }

        return new Outcome($result->html, null, Reports::describeWarnings($result->warnings));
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
}
