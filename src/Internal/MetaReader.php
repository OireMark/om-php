<?php

declare(strict_types=1);

namespace OireMark\Internal;

use LogicException;
use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\OireMarkFeature;
use OireMark\OireMarkProfile;
use OireMark\WarningId;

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
 * Reads the [meta] block of one document (Section 1 of the spec), and knows what the document may use after it.
 *
 * The profile applies only when the block has been read, because the block can choose one. So it is the closing tag
 * that makes it certain whether the block itself is allowed.
 *
 * @internal
 */
final class MetaReader
{
    private const string LANGUAGE = 'lang';
    private const string PROFILE = 'profile';
    private const array KEYS = [self::LANGUAGE, self::PROFILE, 'title', 'author', 'task-label'];

    /** The line of the opening tag while the block is open. */
    private ?int $openLine = null;
    private bool $isEmpty = true;
    private int $profileLine = 0;

    /** @var array<string, string> */
    private array $values = [];

    /**
     * @param FeatureSet $features What the application allows
     */
    public function __construct(
        private FeatureSet $features,
        private readonly WarningCollector $warnings,
    ) {}

    public static function createNotFirstError(int $line): OireMarkException
    {
        return new OireMarkException(
            ErrorId::MetaNotFirst,
            $line,
            'The block [meta] can only stand once, at the start of the document.',
        );
    }

    /**
     * @param int $line The line of the opening tag
     */
    public function open(int $line): void
    {
        $this->openLine = $line;
    }

    public function isOpen(): bool
    {
        return $this->openLine !== null;
    }

    /**
     * Reads a line after the opening tag, the closing tag included. Comments must not get here.
     *
     * @throws OireMarkException
     */
    public function addLine(Line $line): void
    {
        $kind = $line->kind;

        if ($kind instanceof Tag) {
            $this->addTag($kind, $line->number);
        } elseif ($kind !== LineKind::Blank) {
            $this->addValue($line);
        }
    }

    /**
     * Checks at the end of the document that the block is not open.
     *
     * @throws OireMarkException
     */
    public function checkClosed(): void
    {
        if ($this->openLine !== null) {
            throw new OireMarkException(ErrorId::UnclosedBlock, $this->openLine, 'The block [meta] is never closed.');
        }
    }

    /**
     * @return FeatureSet What the document may use, as far as it has been read
     */
    public function features(): FeatureSet
    {
        return $this->features;
    }

    /**
     * @return array<string, string> The values that are set, by their keys. Unknown keys are left out
     */
    public function values(): array
    {
        return $this->values;
    }

    public function language(): ?string
    {
        return $this->values[self::LANGUAGE] ?? null;
    }

    /**
     * @throws OireMarkException If the tag does not close the block
     */
    private function addTag(Tag $tag, int $line): void
    {
        if ($tag->name === TagName::Meta) {
            if (!$tag->isClosing) {
                throw self::createNotFirstError($line);
            }

            $this->close();
        } elseif ($tag->isClosing && !$tag->name->isReserved()) {
            throw new OireMarkException(
                ErrorId::MismatchedTag,
                $line,
                sprintf('[/%s] cannot close the block [meta].', $tag->name->value),
            );
        } else {
            throw self::createInvalidLineError($line);
        }
    }

    private static function createInvalidLineError(int $line): OireMarkException
    {
        return new OireMarkException(ErrorId::InvalidNesting, $line, 'A line in [meta] must have the form "key: value".');
    }

    /**
     * @throws OireMarkException If the line has no key
     */
    private function addValue(Line $line): void
    {
        $colon = strcspn($line->source, ':');

        if ($colon === 0 || $colon === mb_strlen($line->source, '8bit')) {
            throw self::createInvalidLineError($line->number);
        }

        $this->isEmpty = false;
        $key = mb_substr($line->source, 0, $colon, '8bit');
        $value = mb_ltrim(mb_substr($line->source, $colon + 1, null, '8bit'), " \t", '8bit');

        if (!in_array($key, self::KEYS, true)) {
            $this->warnings->add(
                WarningId::MetaUnknownKey,
                $line->number,
                sprintf('The key "%s" is not known, so it is ignored.', $key),
            );

            return;
        }

        if ($key === self::PROFILE) {
            $this->profileLine = $line->number;
        }

        // The last value of a key wins, and a blank one counts as not set.
        unset($this->values[$key]);

        if (!Characters::isBlank($value)) {
            $this->values[$key] = $value;
        }
    }

    /**
     * @throws OireMarkException If the block is not allowed
     */
    private function close(): void
    {
        $openLine = $this->openLine ?? throw new LogicException('The block [meta] is not open.');
        $this->openLine = null;
        $this->applyProfile();

        $errors = new LineErrors($openLine);
        $this->features->check(OireMarkFeature::Meta, $errors);
        $errors->throwFirst();

        if ($this->isEmpty) {
            $this->warnings->addEmptyBlock($openLine);
        }
    }

    /**
     * Narrows the features to the profile that the document names. It can never add any.
     */
    private function applyProfile(): void
    {
        $name = $this->values[self::PROFILE] ?? null;

        if ($name === null) {
            return;
        }

        $profile = OireMarkProfile::tryFrom($name);

        if ($profile === null) {
            $this->warnings->add(
                WarningId::ProfileMismatch,
                $this->profileLine,
                sprintf('There is no profile "%s", so this line is ignored.', $name),
            );

            return;
        }

        if (!$this->features->covers($profile)) {
            $this->warnings->add(
                WarningId::ProfileMismatch,
                $this->profileLine,
                sprintf('Not everything in the profile "%s" is allowed here.', $name),
            );
        }

        $this->features = $this->features->narrow($profile);
    }
}
