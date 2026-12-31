<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;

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
 * Checks and normalizes an address (Section 7 of the spec, "URL Handling").
 *
 * @internal
 */
final class Url
{
    /** How an address begins that needs no guessing: a host with "www.", or a scheme. */
    public const string EXPLICIT_START = 'www\\.|[A-Za-z][A-Za-z0-9+.-]*+:';
    private const string UNSAFE = '/^(?:javascript|vbscript|data):|[\\x00-\\x1F\\x7F]/i';

    /**
     * Returns the normalized address, and reports it if it is unsafe.
     */
    public static function read(string $url, LineErrors $errors): string
    {
        if (preg_match(self::UNSAFE, $url) === 1) {
            $errors->add(ErrorId::UnsafeUrl, 'The address has a scheme that is not allowed, or a control character.');
        }

        return match (true) {
            str_starts_with($url, 'www.') => 'https://' . $url,
            preg_match('/^(?:' . self::EXPLICIT_START . ')/', $url) === 1 => $url,
            self::isEmail($url) => 'mailto:' . $url,
            default => $url,
        };
    }

    private static function isEmail(string $url): bool
    {
        $parts = explode('@', $url, 3);

        return count($parts) === 2 && $parts[0] !== '' && str_contains($parts[1], '.');
    }
}
