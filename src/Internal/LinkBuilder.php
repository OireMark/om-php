<?php

declare(strict_types=1);

namespace OireMark\Internal;

use OireMark\ErrorId;
use OireMark\Node\Image;
use OireMark\Node\InlineContainerNode;
use OireMark\Node\InlineNode;
use OireMark\Node\Link;
use OireMark\Node\Text;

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
 * Makes the nodes of links and images, and reports what is wrong with them.
 *
 * @internal
 */
final readonly class LinkBuilder
{
    public function __construct(private FeatureSet $features, private LineErrors $errors) {}

    /**
     * @param list<string|InlineNode|Marker> $tokens  The tokens of the text
     * @param string                         $address What follows the colon
     */
    public function buildLink(array $tokens, string $address): Link
    {
        $content = MarkerPairer::build($tokens, $this->features, $this->errors);
        $target = Address::read($address, $this->features, $this->errors);
        $this->checkName($content);

        return new Link($this->errors->line, $content, $target->url, $target->name, PlainText::isMention($content));
    }

    /**
     * @param string $url The text between the brackets
     */
    public function buildSelfLink(string $url): Link
    {
        $line = $this->errors->line;

        return new Link($line, [new Text($line, $url)], Url::read($url, $this->errors));
    }

    /**
     * @param list<string|InlineNode|Marker> $tokens  The tokens of the alt text
     * @param string                         $size    The size with its braces, or an empty string
     * @param string                         $address What follows the colon
     */
    public function buildImage(array $tokens, string $size, string $address): Image
    {
        $content = MarkerPairer::build($tokens, $this->features, $this->errors);
        $target = Address::read($address, $this->features, $this->errors);
        $dimensions = ImageSize::read($size, $this->errors);

        return new Image(
            $this->errors->line,
            PlainText::of($content),
            $target->url,
            $target->name,
            $dimensions->width,
            $dimensions->height,
            $content,
        );
    }

    /**
     * Checks that a link with an image in it has a name for people who do not see the image.
     *
     * @param list<InlineNode> $content The text of the link
     */
    public function checkName(array $content): void
    {
        if (self::hasImage($content) && Characters::isBlank(PlainText::of($content))) {
            $this->errors->add(
                ErrorId::UnnamedLinkedImage,
                'The image in this link needs an alt text, because the link has no other text.',
            );
        }
    }

    /**
     * @param list<InlineNode> $content
     */
    private static function hasImage(array $content): bool
    {
        return array_any($content, static fn(InlineNode $node): bool => $node instanceof Image
            || ($node instanceof InlineContainerNode && self::hasImage($node->content)));
    }
}
