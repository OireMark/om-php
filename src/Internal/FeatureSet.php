<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\OireMarkFeature;
use OireMark\OireMarkProfile;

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
 * The features that a document may use (Section 23 of the spec).
 *
 * If all of them belong to the inline profile, the document is a single line, as in that profile. With any other
 * feature, the document can have several lines, so paragraphs are always allowed then, whether or not they are named.
 *
 * @internal
 */
final readonly class FeatureSet
{
    /** @var list<OireMarkFeature> In the order of the spec */
    public array $features;

    /**
     * @param list<OireMarkFeature> $features
     */
    public function __construct(array $features)
    {
        $inline = OireMarkProfile::Inline->features();

        if (array_any($features, static fn(OireMarkFeature $feature): bool => !in_array($feature, $inline, true))) {
            $features[] = OireMarkFeature::Paragraphs;
        }

        $this->features = array_values(array_filter(
            OireMarkFeature::cases(),
            static fn(OireMarkFeature $feature): bool => in_array($feature, $features, true),
        ));
    }

    public function allows(OireMarkFeature $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    /**
     * Tells whether the document cannot have more than one line.
     */
    public function isSingleLine(): bool
    {
        return !$this->allows(OireMarkFeature::Paragraphs);
    }

    /**
     * Tells whether everything in a profile is allowed.
     */
    public function covers(OireMarkProfile $profile): bool
    {
        return array_all($profile->features(), $this->allows(...));
    }

    /**
     * Returns the features that a profile allows too.
     */
    public function narrow(OireMarkProfile $profile): self
    {
        return new self(array_values(array_filter($profile->features(), $this->allows(...))));
    }

    /**
     * Reports a feature that is used and not allowed.
     */
    public function check(OireMarkFeature $feature, LineErrors $errors): void
    {
        if (!$this->allows($feature)) {
            $name = mb_strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $feature->name), '8bit');
            $errors->add(
                ErrorId::FeatureNotInProfile,
                sprintf('The feature "%s" is not allowed %s.', $name, $this->describe()),
            );
        }
    }

    /**
     * Reports a line after the first one in a document of a single line.
     */
    public function checkLineBreak(LineErrors $errors): void
    {
        if ($this->isSingleLine() && $errors->line > 1) {
            $errors->add(
                ErrorId::FeatureNotInProfile,
                sprintf('More than one line is not allowed %s.', $this->describe()),
            );
        }
    }

    /**
     * Names the profile for a message.
     */
    private function describe(): string
    {
        $profile = array_find(
            OireMarkProfile::cases(),
            // The constructor puts both lists in the same order.
            fn(OireMarkProfile $profile): bool => (new self($profile->features()))->features === $this->features,
        );

        return $profile === null ? 'here' : sprintf('in the profile "%s"', $profile->value);
    }
}
