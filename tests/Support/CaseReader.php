<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use OireMark\OireMarkProfile;
use UnexpectedValueException;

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
 * Reads the cases of the conformance suite, as spec/tests/README.md describes them.
 *
 * It matches lines and does not need an OireMark parser. Anything that does not have the described form
 * is an exception, so that a mistake in a file or in this class cannot lose a case or a part of one.
 */
final class CaseReader
{
    /** The kinds of blocks, with their position in a case. */
    private const array BLOCK_POSITIONS = ['om' => 0, 'hex' => 0, 'html' => 1, 'error' => 1, 'warnings' => 2];
    private const array OPTIONS = ['profile', 'backlink', 'task-label'];

    /**
     * Reads every .om file in a directory.
     *
     * @return array<string, ConformanceCase> The cases by ID
     */
    public static function readDirectory(string $directory): array
    {
        $cases = [];

        foreach (self::listFiles($directory) as $path) {
            foreach (self::read(self::readFile($path), basename($path)) as $case) {
                if (isset($cases[$case->id])) {
                    throw new UnexpectedValueException(
                        sprintf('%s: the case ID "%s" is already used in %s.', $case->location, $case->id, $cases[$case->id]->location),
                    );
                }

                $cases[$case->id] = $case;
            }
        }

        return $cases;
    }

    /**
     * @return non-empty-list<string> The paths of the .om files in a directory
     */
    public static function listFiles(string $directory): array
    {
        $paths = glob($directory . '/*.om');

        if ($paths === false || $paths === []) {
            throw new UnexpectedValueException(
                sprintf('No .om files in %s. Is the submodule there? Run "git submodule update --init".', $directory),
            );
        }

        return $paths;
    }

    public static function readFile(string $path): string
    {
        $text = file_get_contents($path);

        if ($text === false) {
            throw new UnexpectedValueException(sprintf('Cannot read %s.', $path));
        }

        return $text;
    }

    /**
     * Reads the cases in the text of one file.
     *
     * @param string $file The name of the file, for messages
     *
     * @return list<ConformanceCase>
     */
    public static function read(string $text, string $file): array
    {
        $lines = explode("\n", $text);
        $count = count($lines);
        $cases = [];
        $id = null;
        $location = $file;
        $options = [];
        $blocks = [];

        for ($index = 0; $index < $count; ++$index) {
            $line = mb_trim($lines[$index], " \t");
            $here = $file . ':' . ($index + 1);

            if (preg_match('/^h3\\.[ \\t].*\\{#([^{}]*)\\}$/', $line, $match) === 1) {
                if ($id !== null) {
                    $cases[] = self::createCase($id, $location, $options, $blocks);
                }

                if (preg_match('/^[a-z0-9-]+$/D', $match[1]) !== 1) {
                    throw new UnexpectedValueException(sprintf('%s: "%s" is not a case ID.', $here, $match[1]));
                }

                $id = $match[1];
                $location = $here;
                $options = [];
                $blocks = [];

                continue;
            }

            $opening = self::matchOpening($line);

            if ($opening !== null) {
                [$kind, $closing] = $opening;
                $content = [];

                for ($index++; $index < $count && preg_match($closing, $lines[$index]) !== 1; ++$index) {
                    $content[] = $lines[$index];
                }

                if ($index === $count) {
                    throw new UnexpectedValueException(sprintf('%s: the block is never closed.', $here));
                }

                if ($id === null) {
                    throw new UnexpectedValueException(sprintf('%s: the block belongs to no case.', $here));
                }

                if ((self::BLOCK_POSITIONS[$kind] ?? null) !== count($blocks)) {
                    throw new UnexpectedValueException(
                        sprintf('%s: a "%s" block cannot stand here in the case "%s".', $here, $kind, $id),
                    );
                }

                $blocks[$kind] = implode("\n", $content);

                continue;
            }

            if ($id !== null && preg_match('/^;[ \\t]+(.+)$/', $line, $match) === 1) {
                $key = $match[1];

                if ($blocks !== [] || isset($options[$key]) || !in_array($key, self::OPTIONS, true)) {
                    throw new UnexpectedValueException(
                        sprintf('%s: the option "%s" is unknown, repeated or after the input.', $here, $key),
                    );
                }

                if (preg_match('/^[ \\t]*:[ \\t]+(.*[^ \\t])[ \\t]*$/', $lines[++$index] ?? '', $match) !== 1) {
                    throw new UnexpectedValueException(sprintf('%s: the option "%s" has no value.', $here, $key));
                }

                $options[$key] = $match[1];
            }
        }

        if ($id !== null) {
            $cases[] = self::createCase($id, $location, $options, $blocks);
        }

        return $cases;
    }

    /**
     * Matches the opening line of a block in either form.
     *
     * @return array{string, non-empty-string}|null The kind of the block and the pattern of its closing line
     */
    private static function matchOpening(string $line): ?array
    {
        if (preg_match('/^\\[code(?:[ \\t]+([^\\]]+))?\\]$/', $line, $match) === 1) {
            return [$match[1] ?? '', '/^[ \\t]*\\[\\/code\\][ \\t]*$/'];
        }

        if (preg_match('/^(`{3,})[ \\t]*([^` \\t]*)$/', $line, $match) === 1) {
            return [$match[2], sprintf('/^[ \\t]*`{%d,}[ \\t]*$/', mb_strlen($match[1], '8bit'))];
        }

        return null;
    }

    /**
     * @param array<string, string> $options
     * @param array<string, string> $blocks  The contents of the blocks by kind
     */
    private static function createCase(string $id, string $location, array $options, array $blocks): ConformanceCase
    {
        $input = isset($blocks['hex']) ? self::decodeHex($blocks['hex'], $location) : $blocks['om'] ?? null;
        $html = $blocks['html'] ?? null;
        $error = $blocks['error'] ?? null;

        if ($input === null || ($html === null && $error === null)) {
            throw new UnexpectedValueException(
                sprintf('%s: the case "%s" has no input or no expected result.', $location, $id),
            );
        }

        if ($error !== null) {
            self::checkReport($error, $location);
        }

        $warnings = isset($blocks['warnings']) ? explode("\n", $blocks['warnings']) : [];

        foreach ($warnings as $warning) {
            self::checkReport($warning, $location);
        }

        $profile = OireMarkProfile::tryFrom($options['profile'] ?? 'full');

        if ($profile === null) {
            throw new UnexpectedValueException(sprintf('%s: the case "%s" has an unknown profile.', $location, $id));
        }

        return new ConformanceCase(
            id: $id,
            location: $location,
            input: $input,
            expected: new Outcome($html, $error, $warnings),
            profile: $profile,
            backLinkSymbol: $options['backlink'] ?? null,
            taskLabel: $options['task-label'] ?? null,
        );
    }

    private static function decodeHex(string $hex, string $location): string
    {
        if (preg_match('/^\\s*(?:[0-9A-Fa-f]{2}(?:\\s+|$))*$/D', $hex) !== 1) {
            throw new UnexpectedValueException(sprintf('%s: the input is not a list of hexadecimal bytes.', $location));
        }

        return pack('H*', preg_replace('/\\s+/', '', $hex) ?? '');
    }

    /**
     * Checks that an error or a warning is an ID, a space and a line number.
     */
    private static function checkReport(string $report, string $location): void
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)* [1-9][0-9]*$/D', $report) !== 1) {
            throw new UnexpectedValueException(
                sprintf('%s: "%s" is not an ID and a line number.', $location, $report),
            );
        }
    }
}
