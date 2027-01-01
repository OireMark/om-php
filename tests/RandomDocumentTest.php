<?php

declare(strict_types=1);

namespace OireMark\Tests;

use Closure;
use ErrorException;
use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\OireMarkParser;
use OireMark\OireMarkProfile;
use OireMark\OireMarkResult;
use OireMark\Tests\Support\DocumentGenerator;
use OireMark\Tests\Support\HtmlChecker;
use OireMark\Tests\Support\Reports;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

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
 * Converts random documents. Whatever is in them, the parser returns sound HTML or throws an OireMarkException.
 *
 * Each document has a seed of its own, which a failure names. The environment variables RANDOM_SEED and RANDOM_COUNT
 * set the first seed and the number of documents: one to see a failure again, or many for a longer search.
 */
final class RandomDocumentTest extends TestCase
{
    private const int FIRST_SEED = 1;
    private const int COUNT = 1_000;

    /** Every element that the renderer can write. */
    private const array ELEMENTS = [
        'a', 'blockquote', 'br', 'caption', 'code', 'dd', 'del', 'details', 'div', 'dl', 'dt', 'em', 'figcaption', 'figure', 'h1',
        'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'img', 'input', 'ins', 'kbd', 'li', 'mark', 'nav', 'ol', 'p', 'pre', 'section', 'span',
        'strong', 'sub', 'summary', 'sup', 'table', 'tbody', 'td', 'th', 'thead', 'tr', 'u', 'ul',
    ];

    /**
     * The errors that a document can have although its blocks are closed and nested as they should be, because the texts
     * in it are random.
     */
    private const array ERRORS = [
        ErrorId::InvalidUtf8,
        ErrorId::InvalidNesting,
        ErrorId::MismatchedTag,
        ErrorId::BlockTagMidLine,
        ErrorId::UnevenTableRow,
        ErrorId::DuplicateId,
        ErrorId::NestedLink,
    ];

    public function testDocuments(): void
    {
        [$valid, $html] = self::convertAll(
            new OireMarkParser(),
            static fn(DocumentGenerator $generator): string => $generator->document(),
            self::ERRORS,
        );

        if (self::readNumber('RANDOM_COUNT') !== null) {
            return;
        }

        // Without these, a mistake in the generator could make the test check next to nothing.
        self::assertGreaterThan(self::COUNT / 2, $valid);
        self::assertSame([], array_values(array_filter(
            self::ELEMENTS,
            static fn(string $name): bool => preg_match("/<{$name}[ >]/", $html) !== 1,
        )));
    }

    public function testNoWordOfLineIsLost(): void
    {
        self::convertAll(
            new OireMarkParser(),
            static fn(DocumentGenerator $generator): string => $generator->line(),
            findProblem: self::findLostWord(...),
        );
    }

    public function testDamagedDocuments(): void
    {
        self::convertAll(
            new OireMarkParser(),
            static fn(DocumentGenerator $generator): string => $generator->damagedDocument(),
        );
    }

    #[DataProvider('provideProfiles')]
    public function testMixturesOfSyntax(OireMarkProfile $profile): void
    {
        self::convertAll(
            new OireMarkParser($profile),
            static fn(DocumentGenerator $generator): string => $generator->mixture(),
        );
    }

    /**
     * @return iterable<string, array{OireMarkProfile}>
     */
    public static function provideProfiles(): iterable
    {
        foreach (OireMarkProfile::cases() as $profile) {
            yield $profile->value => [$profile];
        }
    }

    /**
     * @param Closure(DocumentGenerator): string      $write
     * @param list<ErrorId>|null                      $errors      The errors that the documents can have. Null for all
     * @param (Closure(string, string): ?string)|null $findProblem Looks for something wrong in a document and its HTML
     *
     * @return array{int, string} The number of valid documents and all their HTML
     */
    private static function convertAll(
        OireMarkParser $parser,
        Closure $write,
        ?array $errors = null,
        ?Closure $findProblem = null,
    ): array {
        $first = self::readNumber('RANDOM_SEED') ?? self::FIRST_SEED;
        $count = self::readNumber('RANDOM_COUNT') ?? self::COUNT;
        $valid = 0;
        $html = '';

        for ($seed = $first; $seed < $first + $count; ++$seed) {
            $input = $write(new DocumentGenerator($seed));
            [$result, $problem] = self::convert($parser, $input, $errors);

            if ($result !== null && $findProblem !== null) {
                $problem ??= $findProblem($input, $result->html);
            }

            if ($problem !== null) {
                self::fail(sprintf(
                    "The document with the seed %d: %s\n%s",
                    $seed,
                    $problem,
                    json_encode($input, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE),
                ));
            }

            if ($result !== null) {
                ++$valid;
                // A longer search needs only the number, and the HTML would fill the memory.
                $html = $count > self::COUNT ? '' : $html . $result->html;
            }
        }

        // Of a few documents that somebody asked for, none has to be valid.
        self::assertGreaterThanOrEqual($count < self::COUNT ? 0 : 1, $valid);

        return [$valid, $html];
    }

    /**
     * Reads an environment variable. Returns null if it is not set or empty.
     */
    private static function readNumber(string $name): ?int
    {
        $value = getenv($name);

        return $value === false || $value === '' ? null : (int) $value;
    }

    /**
     * @param list<ErrorId>|null $errors The errors that the document can have. Null for all
     *
     * @return array{OireMarkResult|null, string|null} The result if the document is valid, and what is wrong with the
     *                                                 parser, if anything
     */
    private static function convert(OireMarkParser $parser, string $input, ?array $errors): array
    {
        set_error_handler(static function(int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $result = $parser->toHtml($input);
        } catch (OireMarkException $exception) {
            return [null, $errors === null || in_array($exception->id, $errors, true)
                ? self::findWrongLine($input, [$exception->documentLine])
                : sprintf('The document cannot have the error "%s".', Reports::describeError($exception))];
        } catch (Throwable $throwable) {
            return [null, (string) $throwable];
        } finally {
            restore_error_handler();
        }

        return [
            $result,
            self::findWrongLine($input, array_column($result->warnings, 'line')) ?? HtmlChecker::findProblem($result->html),
        ];
    }

    /**
     * Checks that every numbered word of a line is somewhere in its HTML.
     */
    private static function findLostWord(string $input, string $html): ?string
    {
        preg_match_all('/w[0-9]{2}/', $input, $words);
        $lost = array_filter($words[0] ?? [], static fn(string $word): bool => !str_contains($html, $word));

        return $lost === [] ? null : sprintf('The HTML has lost %s: %s', implode(', ', $lost), $html);
    }

    /**
     * Checks that reported lines exist and are in order.
     *
     * @param list<int> $lines
     */
    private static function findWrongLine(string $input, array $lines): ?string
    {
        $last = 1 + (int) preg_match_all('/\\r\\n?|\\n/', $input);
        $previous = 1;

        foreach ($lines as $line) {
            if ($line < $previous || $line > $last) {
                return sprintf('The reported line %d does not exist or is out of order.', $line);
            }

            $previous = $line;
        }

        return null;
    }
}
