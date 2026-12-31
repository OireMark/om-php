<?php

declare(strict_types=1);

namespace OireMark\Tests;

use FilesystemIterator;
use OireMark\Exception\OireMarkException;
use OireMark\OireMarkParser;
use OireMark\OireMarkWarning;
use OireMark\Tests\Support\CaseReader;
use OireMark\Tests\Support\HtmlChecker;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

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
 * Converts the plans of this project, which are written in OireMark. They are long documents that people work with.
 */
final class PlanTest extends TestCase
{
    private const string PLANS = __DIR__ . '/../docs/plans';

    public function testPlansHaveNoErrorsAndNoWarnings(): void
    {
        $paths = self::findPlans();
        self::assertNotSame([], $paths);

        foreach ($paths as $path) {
            try {
                $result = (new OireMarkParser())->toHtml(CaseReader::readFile($path));
            } catch (OireMarkException $exception) {
                self::fail(sprintf('%s, line %d: %s', $path, $exception->documentLine, $exception->getMessage()));
            }

            self::assertSame([], array_map(
                static fn(OireMarkWarning $warning): string => $warning->id->value . ' ' . $warning->line,
                $result->warnings,
            ), $path);
            self::assertNull(HtmlChecker::findProblem($result->html), $path);
        }
    }

    /**
     * Looks in all folders below, because a finished plan moves to one of its own.
     *
     * @return list<string>
     */
    private static function findPlans(): array
    {
        $paths = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::PLANS, FilesystemIterator::SKIP_DOTS),
        ) as $file) {
            if ($file->isFile() && $file->getExtension() === 'om') {
                $paths[] = $file->getPathname();
            }
        }

        return $paths;
    }
}
