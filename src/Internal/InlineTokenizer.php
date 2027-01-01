<?php

declare(strict_types=1);

namespace OireMark\Internal;

use LogicException;
use OireMark\ErrorId;
use OireMark\Node\Code;
use OireMark\Node\FootnoteReference;
use OireMark\Node\InlineNode;
use OireMark\Node\LangSpan;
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
 * Splits the text of one line into tokens, in a single pass. Each tokenizer is used once.
 *
 * A token is literal text with its escapes applied, a finished node, or a marker that may open or close a span.
 *
 * @internal
 */
final class InlineTokenizer
{
    private const string PUNCTUATION = '!"#$%&\'()*+,-./:;<=>?@[\\]^_`{|}~';

    /** The characters that can begin anything but plain text. */
    private const string SPECIAL = '\\`![]*_-+~^=';

    /**
     * How many language spans can be inside each other. Without a limit, a line of many tags would make a tree that is
     * too deep to walk through, and writing it would take time in proportion to the square of its length.
     */
    private const int MAX_LANGUAGE_DEPTH = 16;
    private const string NO_BREAK_SPACE = "\u{A0}";
    private readonly BacktickRuns $backticks;
    private readonly BracketPairs $brackets;
    private readonly LanguagePairs $languagePairs;
    private readonly SelfLinks $selfLinks;
    private readonly LinkBuilder $links;
    private int $offset = 0;

    /** The offset after the last link, image or reference. A marker there has no letter before it, but a construct. */
    private int $constructEnd = -1;

    /** @var list<OpenConstruct> The links and images around the offset, the innermost last */
    private array $open = [];

    /** @var list<OpenLanguage> The language spans around the offset, the innermost last */
    private array $languages = [];

    /**
     * The tokens before each open link, image and language span. They are not kept in the constructs, because a list
     * with two owners is copied when it changes, which would make a line of many links slow.
     *
     * @var list<list<string|InlineNode|Marker>>
     */
    private array $outerTokens = [];

    /** @var list<string|InlineNode|Marker> The tokens of the innermost construct, or of the line */
    private array $tokens = [];

    /**
     * @param LanguageContext $language   What holds for the language tags in the text
     * @param bool            $isLinkText Whether the whole text becomes a link
     * @param bool            $endsLine   Whether nothing follows the text on its line
     */
    public function __construct(
        private readonly FeatureSet $features,
        private readonly LineErrors $errors,
        private readonly string $text,
        private readonly LanguageContext $language,
        private readonly bool $isLinkText = false,
        private readonly bool $endsLine = true,
    ) {
        $this->backticks = new BacktickRuns($text);
        $this->brackets = new BracketPairs($text, $this->backticks);
        $this->languagePairs = new LanguagePairs($text, $this->brackets);
        $this->selfLinks = new SelfLinks($text, $this->backticks);
        $this->links = new LinkBuilder($features, $errors);
    }

    /**
     * @return list<string|InlineNode|Marker>
     */
    public function tokenize(): array
    {
        $end = mb_strlen($this->text, '8bit');

        while ($this->offset < $end) {
            match ($this->text[$this->offset]) {
                '`' => $this->readBackticks(),
                '\\' => $this->readBackslash(),
                '!' => $this->readExclamationMark(),
                '[' => $this->readBracket(),
                ']' => $this->readClosingBracket(),
                '*', '_', '-', '+', '~', '^', '=' => $this->readMarkers(),
                default => $this->addText(strcspn($this->text, self::SPECIAL, $this->offset)),
            };
        }

        return $this->tokens;
    }

    /**
     * Reads a code span, or the backticks alone if nothing closes them.
     */
    private function readBackticks(): void
    {
        $length = strspn($this->text, '`', $this->offset);
        $start = $this->offset + $length;
        $end = $this->backticks->find($length, $start);

        if ($end === null) {
            $this->addText($length);

            return;
        }

        $this->features->check(OireMarkFeature::InlineFormatting, $this->errors);
        $this->tokens[] = new Code($this->errors->line, self::removePadding($this->slice($start, $end - $start)));
        $this->offset = $end + $length;
    }

    private function readBackslash(): void
    {
        $next = $this->slice($this->offset + 1, 1);

        if ($next === ' ') {
            $this->tokens[] = self::NO_BREAK_SPACE;
        } elseif ($next !== '' && str_contains(self::PUNCTUATION, $next)) {
            $this->tokens[] = $next;
        } else {
            $this->addText(1);

            return;
        }

        $this->features->check(OireMarkFeature::Escapes, $this->errors);
        $this->offset += 2;
    }

    /**
     * Reads an exclamation mark, which begins an image if an address follows the brackets after it.
     */
    private function readExclamationMark(): void
    {
        $opening = $this->offset + 1;

        if ($this->brackets->addressEnd($opening) === null) {
            $this->addText(1);

            return;
        }

        $isAllowed = in_array($this->innermostKind(), [null, ConstructKind::Link], true);
        $this->openConstruct($isAllowed ? ConstructKind::Image : ConstructKind::Literal, $opening);
    }

    private function readBracket(): void
    {
        $opening = $this->offset;
        $closing = $this->brackets->closing($opening);
        $language = $this->innermostLanguage();
        $languageEnd = $this->languagePairs->closing($opening);

        if ($closing === null) {
            $this->addText(1);
        } elseif ($language?->closing === $opening) {
            $this->closeLanguage($language, $closing);
        } elseif ($languageEnd !== null) {
            $this->openLanguage($closing, $languageEnd);
        } elseif ($this->brackets->addressEnd($opening) !== null) {
            $this->readLink($opening);
        } elseif ($this->brackets->isNoteReference($opening) && $this->text[$opening + 1] === 'f') {
            $this->readFootnoteReference($closing);
        } elseif (
            // Brackets with the end of a language span in them are text, because an address cannot contain it.
            ($language === null || $language->closing > $closing)
            && !$this->brackets->isImage($opening)
            && $this->selfLinks->isSelfLink($opening, $closing)
        ) {
            $this->readSelfLink($closing);
        } else {
            $this->checkTag($closing);
            $this->addText(1);
        }
    }

    private function readLink(int $opening): void
    {
        $outer = $this->innermostKind();

        if ($outer === ConstructKind::Link) {
            $this->reportNestedLink();
        }

        $this->openConstruct($outer === null ? ConstructKind::Link : ConstructKind::Literal, $opening);
    }

    /**
     * Reads a reference such as [fn1]. In an alt text it is only text.
     */
    private function readFootnoteReference(int $closing): void
    {
        $outer = $this->innermostKind();

        if ($outer === ConstructKind::Link) {
            $this->reportNestedLink();
        }

        if ($outer === null || $outer === ConstructKind::Link) {
            $this->features->check(OireMarkFeature::Footnotes, $this->errors);
        }

        $source = $this->slice($this->offset, $closing + 1 - $this->offset);
        $this->tokens[] = $outer === null
            ? new FootnoteReference($this->errors->line, ListMarker::readNumber(mb_substr($source, 3, -1, '8bit')), $source)
            : $source;
        $this->offset = $closing + 1;
        $this->constructEnd = $this->offset;
    }

    private function readSelfLink(int $closing): void
    {
        $outer = $this->innermostKind();
        $length = $closing + 1 - $this->offset;

        if ($outer === null) {
            $this->features->check(OireMarkFeature::Links, $this->errors);
            $this->tokens[] = $this->links->buildSelfLink($this->slice($this->offset + 1, $length - 2));
            $this->offset += $length;
            $this->constructEnd = $this->offset;

            return;
        }

        if ($outer === ConstructKind::Link) {
            $this->reportNestedLink();
        }

        $this->addText($length);
    }

    /**
     * Reports a tag within the line. A tag that stands alone on its line never gets here, so any other one is an error.
     */
    private function checkTag(int $closing): void
    {
        $tag = TagReader::read($this->text, $this->offset, $closing);

        if ($tag === null) {
            return;
        }

        if ($tag->name->isReserved()) {
            $this->errors->add(ErrorId::ReservedTag, $tag->name->reservedMessage());
        } elseif ($tag->name === TagName::Language) {
            $this->checkLanguageTag($tag, $closing);
        } else {
            $this->reportTagMidLine($tag);
        }
    }

    /**
     * Reports a language tag that has no partner in the line, unless it is text.
     */
    private function checkLanguageTag(Tag $tag, int $closing): void
    {
        if ($tag->isClosing) {
            if ($this->language->isInBlock) {
                $this->reportTagMidLine($tag);
            }
        } elseif (!$tag->hasArgument($closing)) {
            $this->features->check(OireMarkFeature::LangSpans, $this->errors);
            $this->errors->add(ErrorId::LangWithoutCode, TagName::MISSING_LANGUAGE);
        } elseif ($this->endsLine && $closing === mb_strlen($this->text, '8bit') - 1) {
            $this->reportTagMidLine($tag);
        }
    }

    private function reportTagMidLine(Tag $tag): void
    {
        $this->errors->add(
            ErrorId::BlockTagMidLine,
            sprintf('The tag [%s%s] must stand alone on its line.', $tag->isClosing ? '/' : '', $tag->name->value),
        );
    }

    /**
     * Starts the text of a language span, whose markers pair only with each other.
     *
     * @param int $closing The offset of the bracket that closes the opening tag
     * @param int $end     The offset of the closing tag
     */
    private function openLanguage(int $closing, int $end): void
    {
        if (count($this->languages) >= self::MAX_LANGUAGE_DEPTH) {
            $this->errors->add(
                ErrorId::NestingTooDeep,
                sprintf('Language spans cannot be nested more than %d levels deep.', self::MAX_LANGUAGE_DEPTH),
            );
            $this->addText(1);

            return;
        }

        $this->features->check(OireMarkFeature::LangSpans, $this->errors);
        $start = TagReader::read($this->text, $this->offset, $closing)->argumentOffset
            ?? throw new LogicException('A language span starts without a tag.');
        $language = $this->slice($start, $closing - $start);
        $outer = $this->innermostLanguage()->context ?? $this->language;
        $this->languages[] = new OpenLanguage($language, $end, $outer->enterSpan($language));
        $this->outerTokens[] = $this->tokens;
        $this->tokens = [];
        $this->offset = $closing + 1;
    }

    /**
     * @param OpenLanguage $span    The innermost language span
     * @param int          $closing The offset of the bracket that closes the closing tag
     */
    private function closeLanguage(OpenLanguage $span, int $closing): void
    {
        array_pop($this->languages);
        $outer = $this->innermostLanguage()->context ?? $this->language;
        $node = new LangSpan(
            $this->errors->line,
            $span->language,
            MarkerPairer::build($this->tokens, $this->features, $this->errors),
            $span->context->directionWithin($outer),
        );
        $this->tokens = $this->popOuterTokens();
        $this->tokens[] = $node;
        $this->offset = $closing + 1;
    }

    private function innermostLanguage(): ?OpenLanguage
    {
        return $this->languages[count($this->languages) - 1] ?? null;
    }

    /**
     * Starts the text of a link or an image, which gets tokens of its own.
     */
    private function openConstruct(ConstructKind $kind, int $opening): void
    {
        $closing = $this->brackets->closing($opening) ?? throw new LogicException('Nothing closes the link or image.');
        $this->open[] = new OpenConstruct($kind, $opening, $closing);

        if ($kind === ConstructKind::Literal) {
            $this->addText($opening + 1 - $this->offset);

            return;
        }

        $this->features->check(OireMarkFeature::Links, $this->errors);
        $this->outerTokens[] = $this->tokens;
        $this->tokens = [];
        $this->offset = $opening + 1;
    }

    private function readClosingBracket(): void
    {
        $construct = $this->open[count($this->open) - 1] ?? null;

        if ($construct?->closing !== $this->offset) {
            $this->addText(1);

            return;
        }

        array_pop($this->open);
        $start = $this->brackets->addressStart($construct->opening);
        $end = $this->brackets->addressEnd($construct->opening);

        if ($start === null || $end === null) {
            throw new LogicException('The link or image has no address.');
        }

        if ($construct->kind === ConstructKind::Literal) {
            $this->addText($end - $this->offset);

            return;
        }

        $address = $this->slice($start, $end - $start);
        // Between the closing bracket and the colon, there can only be the size of an image.
        $size = $this->slice($this->offset + 1, $start - $this->offset - 2);
        $node = $construct->kind === ConstructKind::Image
            ? $this->links->buildImage($this->tokens, $size, $address)
            : $this->links->buildLink($this->tokens, $address);

        $this->tokens = $this->popOuterTokens();
        $this->tokens[] = $node;
        $this->offset = $end;
        $this->constructEnd = $end;
    }

    /**
     * Returns the tokens before the link, image or language span that ends.
     *
     * @return list<string|InlineNode|Marker>
     */
    private function popOuterTokens(): array
    {
        return array_pop($this->outerTokens) ?? throw new LogicException('The text before a construct is missing.');
    }

    /**
     * Returns the kind of the link or image around the offset, or null if a link can stand here.
     */
    private function innermostKind(): ?ConstructKind
    {
        $construct = $this->open[count($this->open) - 1] ?? null;

        return $construct === null && $this->isLinkText ? ConstructKind::Link : $construct?->kind;
    }

    private function reportNestedLink(): void
    {
        $this->errors->add(ErrorId::NestedLink, 'The text of a link cannot contain another link or a footnote reference.');
    }

    /**
     * Reads a run of one marker character. It is literal if it is no marker, or if it can neither open nor close.
     */
    private function readMarkers(): void
    {
        $length = strspn($this->text, $this->text[$this->offset], $this->offset);
        $kind = MarkerKind::tryFrom($this->slice($this->offset, $length));

        if ($kind === null) {
            $this->addText($length);

            return;
        }

        $marker = $this->createMarker($kind, $this->offset + $length);

        if (!$marker->canOpen && !$marker->canClose) {
            $this->addText($length);

            return;
        }

        $this->tokens[] = $marker;
        $this->offset += $length;
    }

    /**
     * Applies the boundary rules (Section 5 of the spec, "Marker Boundaries").
     *
     * A marker at an edge of the text has no neighbor there, which is treated like punctuation. That is safe: at
     * the start no span is open that the marker could close, and a span that it opens at the end is never closed.
     */
    private function createMarker(MarkerKind $kind, int $end): Marker
    {
        $before = $this->offset === $this->constructEnd ? '' : Characters::before($this->text, $this->offset);
        // Of all escapes, only the one for a no-break space starts with a character of another class.
        $after = $this->slice($end, 2) === '\\ ' ? self::NO_BREAK_SPACE : Characters::at($this->text, $end);

        return new Marker(
            $kind,
            canOpen: !Characters::isWhitespace($after)
                && ($kind->isAllowedInWords() || !Characters::isLetterOrDigit($before)),
            canClose: !Characters::isWhitespace($before)
                && ($kind->isAllowedInWords() || !Characters::isLetterOrDigit($after)),
        );
    }

    /**
     * Takes the next bytes as they are.
     */
    private function addText(int $length): void
    {
        $this->tokens[] = $this->slice($this->offset, $length);
        $this->offset += $length;
    }

    private function slice(int $offset, int $length): string
    {
        return mb_substr($this->text, $offset, $length, '8bit');
    }

    /**
     * Removes one space from each side of a code span, so that code can begin or end with a backtick.
     */
    private static function removePadding(string $code): string
    {
        $isPadded = str_starts_with($code, ' ') && str_ends_with($code, ' ') && mb_trim($code, ' ', '8bit') !== '';

        return $isPadded ? mb_substr($code, 1, -1, '8bit') : $code;
    }
}
