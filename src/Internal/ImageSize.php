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
 * The size of an image, as in {300x200}, {300} or {x200}.
 *
 * @internal
 */
final readonly class ImageSize
{
    /** The number of digits is limited, because integers are, here and in browsers. */
    private const string NUMBER = '0*+([1-9][0-9]{0,8})';

    /** The span of a table cell is written in the same way. */
    public const string PATTERN = '/^\\{(?=[^}])(?:' . self::NUMBER . ')?(?:x' . self::NUMBER . ')?\\}$/D';

    private function __construct(
        public ?int $width,
        public ?int $height,
    ) {}

    /**
     * @param string $source The size with its braces, or an empty string if the image has none
     */
    public static function read(string $source, LineErrors $errors): self
    {
        if ($source === '') {
            return new self(null, null);
        }

        if (preg_match(self::PATTERN, $source, $matches, PREG_UNMATCHED_AS_NULL) !== 1) {
            $errors->add(ErrorId::InvalidImageSize, 'The size of an image must look like {300x200}, {300} or {x200}.');

            return new self(null, null);
        }

        $width = $matches[1] ?? null;
        $height = $matches[2] ?? null;

        return new self($width === null ? null : (int) $width, $height === null ? null : (int) $height);
    }
}
