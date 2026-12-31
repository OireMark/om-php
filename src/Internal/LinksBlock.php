<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Exception\OireMarkException;
use OireMark\Node\LinkDefinition;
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
 * Collects the addresses in the [links] block of one document (Section 7 of the spec, "Named Addresses").
 *
 * @internal
 */
final class LinksBlock
{
    /** A name, the colon, and everything after the spaces and tabs that follow it. */
    private const string DEFINITION = '~^(' . UrlReader::NAME . '):[ \\t]*+(.++)$~Ds';
    private const string WHITESPACE = '~' . Characters::WHITESPACE . '~';

    /** @var array<array-key, LinkDefinition> By their names. A name of digits becomes an integer as a key */
    private array $definitions = [];
    private bool $isClosed = false;

    public function __construct(private readonly WarningCollector $warnings) {}

    /**
     * Tells whether a line inside the block has to define a name. Blank lines, comments and closing tags do not. A
     * [meta] has an error of its own, wherever it stands.
     */
    public static function isDefinition(Line $line): bool
    {
        $kind = $line->kind;

        return $kind instanceof Tag
            ? !in_array($kind->name, [TagName::Comment, TagName::Meta], true)
                && (!$kind->isClosing || $kind->name->isReserved())
            : $kind !== LineKind::Blank;
    }

    /**
     * Tells whether a line may stand after the block, which belongs at the end of the document.
     */
    public static function isAllowedAfter(Line $line): bool
    {
        $kind = $line->kind;

        return $kind instanceof Tag
            ? $kind->name === TagName::Comment || $kind->name === TagName::Footnotes
            : $kind === LineKind::Blank;
    }

    /**
     * @throws OireMarkException If the line does not define a new name with a valid address
     */
    public function addLine(Line $line): void
    {
        $number = $line->number;

        // Brackets after the colon could only be a name, and a name cannot stand for another one.
        if (
            preg_match(self::DEFINITION, $line->source, $matches) !== 1
            || $matches[2][0] === '['
            || preg_match(self::WHITESPACE, $matches[2]) === 1
        ) {
            throw new OireMarkException(
                ErrorId::InvalidNesting,
                $number,
                'A line in [links] must have the form "name: address", without spaces in the address.',
            );
        }

        [, $name, $address] = $matches;
        $errors = new LineErrors($number);
        $url = Url::read($address, $errors);
        $earlier = $this->definitions[$name] ?? null;

        if ($earlier !== null) {
            $errors->add(
                ErrorId::DuplicateLinkName,
                sprintf('The name "%s" already has an address on line %d.', $name, $earlier->line),
            );
        }

        $errors->throwFirst();
        $this->definitions[$name] = new LinkDefinition($number, $name, $url);
    }

    /**
     * @param int $line The line of the opening tag
     */
    public function close(int $line): void
    {
        $this->isClosed = true;

        if ($this->definitions === []) {
            $this->warnings->add(WarningId::EmptyBlock, $line, 'The block is empty.');
        }
    }

    public function isClosed(): bool
    {
        return $this->isClosed;
    }

    /**
     * @return list<LinkDefinition> In the order of the document
     */
    public function definitions(): array
    {
        return array_values($this->definitions);
    }
}
