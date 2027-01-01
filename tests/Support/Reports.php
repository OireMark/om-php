<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use Closure;
use OireMark\Exception\OireMarkException;
use OireMark\OireMarkParser;
use OireMark\OireMarkResult;
use OireMark\OireMarkWarning;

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
 * Finds the errors and warnings of documents, and writes them as the conformance suite does: the ID, a space and the
 * line, for example "unclosed-block 3".
 */
final class Reports
{
    /**
     * Converts a document and returns its error, or null if it is valid.
     *
     * @param OireMarkParser|null $parser Null for one without options
     */
    public static function findError(string $input, ?OireMarkParser $parser = null): ?string
    {
        $parser ??= new OireMarkParser();

        return self::catchError(static fn(): OireMarkResult => $parser->toHtml($input));
    }

    /**
     * Returns the error that a function throws, or null if there is none.
     *
     * @param Closure(): mixed $run
     */
    public static function catchError(Closure $run): ?string
    {
        try {
            $run();
        } catch (OireMarkException $exception) {
            return self::describeError($exception);
        }

        return null;
    }

    public static function describeError(OireMarkException $exception): string
    {
        return $exception->id->value . ' ' . $exception->documentLine;
    }

    /**
     * @param list<OireMarkWarning> $warnings
     *
     * @return list<string>
     */
    public static function describeWarnings(array $warnings): array
    {
        return array_map(
            static fn(OireMarkWarning $warning): string => $warning->id->value . ' ' . $warning->line,
            $warnings,
        );
    }
}
