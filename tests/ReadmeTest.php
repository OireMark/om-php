<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Tests\Support\CaseReader;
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
 * Runs the examples of the README, so that they cannot go stale. Each block of PHP code is followed by a block with
 * exactly what it prints.
 */
final class ReadmeTest extends TestCase
{
    private const string ROOT = __DIR__ . '/..';

    /**
     * Runs the code in a process of its own, as a reader would who copies it into a file.
     */
    #[DataProvider('provideExamples')]
    public function testExamplePrintsWhatTheReadmeSays(string $code, string $language, string $output): void
    {
        self::assertContains($language, ['html', 'text'], 'The block after the example is not its output.');

        $process = proc_open(
            [
                PHP_BINARY,
                '-d', 'display_errors=1',
                '-d', 'error_reporting=-1',
                '-d', 'auto_prepend_file=' . self::ROOT . '/vendor/autoload.php',
            ],
            [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]],
            $pipes,
            self::ROOT,
        );
        $stdin = $pipes[0] ?? null;
        $stdout = $pipes[1] ?? null;
        self::assertIsResource($process);
        self::assertIsResource($stdin);
        self::assertIsResource($stdout);

        fwrite($stdin, "<?php\n\ndeclare(strict_types=1);\n\n" . $code);
        fclose($stdin);
        $printed = (string) stream_get_contents($stdout);
        fclose($stdout);

        self::assertSame(0, proc_close($process), $printed);
        self::assertSame(mb_rtrim($output, "\n"), mb_rtrim($printed, "\n"));
    }

    /**
     * @return iterable<string, array{string, string, string}> The code, and the language and text of the next block
     */
    public static function provideExamples(): iterable
    {
        preg_match_all('/^```([a-z]+)\\n(.*?)^```$/ms', self::readReadme(), $blocks, PREG_SET_ORDER);

        foreach ($blocks as $index => $block) {
            if (($block[1] ?? '') === 'php') {
                $next = $blocks[$index + 1] ?? [];

                yield sprintf('block %d', $index + 1) => [$block[2] ?? '', $next[1] ?? '', $next[2] ?? ''];
            }
        }
    }

    public function testReadmeNamesEveryPartOfTheTree(): void
    {
        $readme = self::readReadme();
        $paths = glob(self::ROOT . '/src/Node/*.php');
        self::assertIsArray($paths);
        self::assertNotSame([], $paths);

        self::assertSame([], array_values(array_filter(
            array_map(static fn(string $path): string => basename($path, '.php'), $paths),
            static fn(string $name): bool => !str_contains($readme, "`{$name}`"),
        )));
    }

    private static function readReadme(): string
    {
        return CaseReader::readFile(self::ROOT . '/README.md');
    }
}
