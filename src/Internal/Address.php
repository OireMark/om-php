<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\OireMarkFeature;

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
 * Where a link, an image or a quote points to: an address, or a name that stands for one.
 *
 * @internal
 */
final readonly class Address
{
    private function __construct(
        public ?string $url,
        public ?string $name,
    ) {}

    /**
     * @param string $source What follows the colon, as UrlReader found it: an address, or a name in brackets
     */
    public static function read(string $source, FeatureSet $features, LineErrors $errors): self
    {
        if (!str_starts_with($source, '[')) {
            return new self(Url::read($source, $errors), null);
        }

        $features->check(OireMarkFeature::NamedAddresses, $errors);

        return new self(null, mb_substr($source, 1, -1, '8bit'));
    }
}
