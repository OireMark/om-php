<?php

declare(strict_types=1);

namespace OireMark\Tests;

use OireMark\Node\BlockNode;
use OireMark\Node\Image;
use OireMark\Node\Link;
use OireMark\Node\More;
use OireMark\Node\Paragraph;
use OireMark\Node\Quote;
use OireMark\Node\Strong;
use OireMark\Node\Text;
use OireMark\OireMarkParser;
use OireMark\Tests\Support\Reports;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
 * What the conformance suite does not cover for links and images: the tree, unusual addresses, brackets inside
 * brackets, and several errors at once. Their speed is tested in InlineParserTest.
 */
final class LinkTest extends TestCase
{
    public function testBuildsLinks(): void
    {
        $blocks = self::parse("A\n[*@b*]:www.c.d [e]:[f] [g@h.i]");

        self::assertCount(1, $blocks);
        self::assertInstanceOf(Paragraph::class, $blocks[0]);
        $links = array_values(array_filter(
            $blocks[0]->content,
            static fn(object $node): bool => $node instanceof Link,
        ));
        self::assertCount(3, $links);
        [$mention, $named, $email] = $links;

        self::assertSame(2, $mention->line);
        self::assertSame('https://www.c.d', $mention->url);
        self::assertNull($mention->name);
        self::assertTrue($mention->isMention);
        self::assertCount(1, $mention->content);
        self::assertInstanceOf(Strong::class, $mention->content[0]);

        self::assertNull($named->url);
        self::assertSame('f', $named->name);
        self::assertFalse($named->isMention);

        self::assertSame('mailto:g@h.i', $email->url);
        self::assertFalse($email->isMention);
        self::assertCount(1, $email->content);
        self::assertInstanceOf(Text::class, $email->content[0]);
        self::assertSame('g@h.i', $email->content[0]->text);
    }

    public function testBuildsImages(): void
    {
        $blocks = self::parse('![a *b*]{300x0200}:/c ![d]{x5}:[e]');

        self::assertCount(1, $blocks);
        self::assertInstanceOf(Paragraph::class, $blocks[0]);
        self::assertCount(3, $blocks[0]->content);
        [$first, , $second] = $blocks[0]->content;
        self::assertInstanceOf(Image::class, $first);
        self::assertSame('a b', $first->alt);
        self::assertSame('/c', $first->url);
        self::assertNull($first->name);
        self::assertSame(300, $first->width);
        self::assertSame(200, $first->height);
        self::assertSame('{300x0200}', $first->size);

        self::assertInstanceOf(Image::class, $second);
        self::assertNull($second->url);
        self::assertSame('e', $second->name);
        self::assertNull($second->width);
        self::assertSame(5, $second->height);
    }

    public function testQuoteKnowsItsSource(): void
    {
        $blocks = self::parse("[quote *A*]:www.b.c\nD\n[/quote]\n[quote]:[e]\n[/quote]");

        self::assertCount(2, $blocks);
        [$first, $second] = $blocks;
        self::assertInstanceOf(Quote::class, $first);
        self::assertNotNull($first->author);
        self::assertCount(1, $first->author);
        self::assertInstanceOf(Strong::class, $first->author[0]);
        self::assertSame('https://www.b.c', $first->url);
        self::assertNull($first->name);
        self::assertInstanceOf(Quote::class, $second);
        self::assertNull($second->author);
        self::assertNull($second->url);
        self::assertSame('e', $second->name);
    }

    public function testLinksInTitleOfMoreBecomeText(): void
    {
        $blocks = self::parse("[more See [the docs]:/a, *[b _c_]:/d* or [e]:[f]]\n[/more]");

        self::assertCount(1, $blocks);
        self::assertInstanceOf(More::class, $blocks[0]);
        self::assertCount(4, $blocks[0]->title);
        [$text, $strong, , $named] = $blocks[0]->title;
        self::assertInstanceOf(Text::class, $text);
        self::assertSame('See the docs, ', $text->text);
        self::assertInstanceOf(Strong::class, $strong);
        self::assertCount(2, $strong->content);
        self::assertInstanceOf(Link::class, $named);
        self::assertSame('f', $named->name);
    }

    #[DataProvider('provideLines')]
    public function testConvertsLine(string $line, string $html): void
    {
        self::assertSame('<p>' . $html . '</p>', (new OireMarkParser())->toHtml($line)->html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideLines(): iterable
    {
        yield 'no-break space ends an address' => ["[a]:/b\u{A0}c", "<a href=\"/b\">a</a>\u{A0}c"];
        yield 'letters of any script in an address' => ["[a]:/\u{44F}\u{20AC}.", "<a href=\"/\u{44F}\u{20AC}\">a</a>."];
        yield 'nothing left of an address' => ['[a]:... [b]:) [c]:*', '[a]:... [b]:) [c]:*'];
        yield 'colon at the end' => ['[a]:', '[a]:'];
        yield 'parenthesis that belongs to an earlier one' => ['[a]:/b)c(d)', '<a href="/b)c(d)">a</a>'];
        yield 'one parenthesis too many' => ['[a]:/b_(c)).', '<a href="/b_(c)">a</a>).'];
        yield 'nested parentheses' => ['([a]:/b(c(d))e(f))', '(<a href="/b(c(d))e(f)">a</a>)'];
        yield 'code span ends an address' => ['[a]:/b`c d`', '<a href="/b">a</a><code>c d</code>'];
        yield 'unpaired backtick in an address' => ['[a]:/b`c', '<a href="/b`c">a</a>'];
        yield 'brackets in an address' => ['[a]:http://[::1]/b[c] d', '<a href="http://[::1]/b[c]">a</a> d'];
        yield 'closing bracket with nothing open' => ['[a]:/b]c', '<a href="/b]c">a</a>'];
        yield 'closing bracket of a remark' => ['[See [a]:/b.]', '[See <a href="/b">a</a>.]'];
        yield 'address with brackets at the end of a remark' => [
            '[see [a]:http://[::1]/b] c',
            '[see <a href="http://[::1]/b">a</a>] c',
        ];
        yield 'address with empty brackets in a remark' => ['[see [a]:/b?c[]=1]', '[see <a href="/b?c[]=1">a</a>]'];
        yield 'escaped bracket in an address' => ['[a [b]:/c\\] d', '[a <a href="/c\\">b</a>] d'];
        yield 'escape at the end of an address' => ['[a]:/b\\*', '<a href="/b\\">a</a>*'];
        yield 'link in an address' => ['[a]:/b[c]:/d', '<a href="/b[c]:/d">a</a>'];
        yield 'footnote reference in an address' => ['[a]:/b.[fn12]c', '<a href="/b">a</a>.[fn12]c'];
        yield 'span opens after a link' => ['[a]:/b_`c`_', '<a href="/b">a</a><em><code>c</code></em>'];
        yield 'span opens after a self-link' => ['[http://a]*b*', '<a href="http://a">http://a</a><strong>b</strong>'];
        yield 'span around a named link' => ['*[a]:[b]*', '<strong>[a]:[b]</strong>'];
        yield 'subscript ends a link' => ['x~[a]:/b~', 'x<sub><a href="/b">a</a></sub>'];

        yield 'whitespace as the text' => ["[ \u{A0}]:/a", "[ \u{A0}]:/a"];
        yield 'formatting after an empty text' => ['[]:/a *b*', '[]:/a <strong>b</strong>'];
        yield 'escaped mention' => ['[\\@a]:/b', '<a href="/b" class="mention">@a</a>'];
        yield 'text that is an address' => ['[www.a.b]:/c', '<a href="/c">www.a.b</a>'];
        yield 'code as the text' => ['[`a]`]:/b', '<a href="/b"><code>a]</code></a>'];
        yield 'closing tag as the text' => ['[/note]:/a', '<a href="/a">/note</a>'];
        yield 'tag with a title as the text' => ['[note a]:/b', '<a href="/b">note a</a>'];
        yield 'tag with a title as the text of a named link' => ['[more a]:[x]', '[more a]:[x]'];

        yield 'uppercase scheme' => ['[a]:HTTPS://b', '<a href="HTTPS://b">a</a>'];
        yield 'uppercase www' => ['[a]:WWW.b.c', '<a href="WWW.b.c">a</a>'];
        yield 'two at signs' => ['[a]:b@c@d.e', '<a href="b@c@d.e">a</a>'];
        yield 'nothing before the at sign' => ['[a]:@b.c', '<a href="@b.c">a</a>'];
        yield 'scheme that starts with a digit' => ['[a]:1b:c@d.e', '<a href="mailto:1b:c@d.e">a</a>'];
        yield 'word that starts like an unsafe scheme' => ['[a]:databases:b', '<a href="databases:b">a</a>'];

        yield 'names that are none' => ['[a]:[B] [a]:[b c] [a]:[] [a]:[b', '[a]:[B] [a]:[b c] [a]:[] [a]:[b'];
        yield 'names like those of notes' => ['[a]:[fn] [a]:[fn1a] [a]:[en-1]', '[a]:[fn] [a]:[fn1a] [a]:[en-1]'];
        yield 'text after a name' => ['[*a*]:[b]c', '[<strong>a</strong>]:[b]c'];

        yield 'remark with a colon' => ['[Note: see below]', '[Note: see below]'];
        yield 'remark with an email address' => ['[write to a@b.c]', '[write to a@b.c]'];
        yield 'self-link with markers and escapes' => ['[http://a/_b_\\*]', '<a href="http://a/_b_\\*">http://a/_b_\\*</a>'];
        yield 'self-link with brackets' => ['[http://[::1]:80/]', '<a href="http://[::1]:80/">http://[::1]:80/</a>'];
        yield 'self-link with code' => ['[http://a`b`]', '[http://a<code>b</code>]'];
        yield 'self-link with an unpaired backtick' => ['[http://a`b]', '<a href="http://a`b">http://a`b</a>'];
        yield 'self-link before a colon' => ['[www.a.b]: c', '<a href="https://www.a.b">www.a.b</a>: c'];
        yield 'self-link in a remark' => ['[see [a@b.c]]', '[see <a href="mailto:a@b.c">a@b.c</a>]'];
        yield 'two at signs in brackets' => ['[a@b@c.d] [e@f]g.h', '[a@b@c.d] [e@f]g.h'];
        yield 'at signs in brackets one after another' => [
            '[a [b@c.d] e] [@f.g] [h@i.j]',
            '[a <a href="mailto:b@c.d">b@c.d</a> e] [@f.g] <a href="mailto:h@i.j">h@i.j</a>',
        ];

        yield 'image after a word' => ['a![b]:/c', 'a<img src="/c" alt="b">'];
        yield 'image after an escaped backslash' => ['\\\\![b]:/c', '\\<img src="/c" alt="b">'];
        yield 'size after an escaped exclamation mark' => ['\\![a]{300}:/b', '![a]{300}:/b'];
        yield 'empty brackets after an escaped exclamation mark' => ['\\![]:/b', '![]:/b'];
        yield 'exclamation marks' => ['a!![b]:/c', 'a!<img src="/c" alt="b">'];
        yield 'address in brackets after an exclamation mark' => ['a![www.b.c]', 'a![www.b.c]'];
        yield 'size with leading zeros' => ['![a]{0300}:/b', '<img src="/b" alt="a" width="300">'];
        yield 'size after a link' => ['[a]{300}:/b', '[a]{300}:/b'];
        yield 'size without its closing brace' => ['![a]{300:/b', '![a]{300:/b'];
        yield 'code in an alt text' => ['![a `*b*`]:/c', '<img src="/c" alt="a *b*">'];
        yield 'quotation mark in an alt text' => ['![a "b"]:/c', '<img src="/c" alt="a &quot;b&quot;">'];
        yield 'brackets in an alt text' => ['![a [1] [fn1]]:/b', '<img src="/b" alt="a [1] [fn1]">'];
        yield 'link in an alt text' => ['![*a* [b]:/_c_/d.]:/e', '<img src="/e" alt="a [b]:/_c_/d.">'];
        yield 'image in an alt text' => ['![a ![b]{1}:/c]:/d', '<img src="/d" alt="a ![b]{1}:/c">'];
        yield 'self-link in an alt text' => ['![[http://a/_b_]]:/c', '<img src="/c" alt="[http://a/_b_]">'];
        yield 'link in the alt text of a linked image' => [
            '[![[a]:/b]:/c]:/d',
            '<a href="/d"><img src="/c" alt="[a]:/b"></a>',
        ];
        yield 'named image' => ['![*a*]{1x2}:[b] ![]:[c]', '![<strong>a</strong>]{1x2}:[b] ![]:[c]'];
        yield 'named images with zeros at the start of their sizes' => ['![a]{0300x0200}:[b] ![]{x07}:[c]', '![a]{0300x0200}:[b] ![]{x07}:[c]'];

        yield 'language span before a colon' => ['[lang fr]a[/lang]:/b', '<span lang="fr">a</span>:/b'];
        yield 'link at the end of a language span' => [
            '[lang fr][a]:/b[/lang]',
            '<span lang="fr"><a href="/b">a</a></span>',
        ];
        yield 'address with brackets in a language span' => [
            '[lang fr][a]:/b?c[]=1[/lang]',
            '<span lang="fr"><a href="/b?c[]=1">a</a></span>',
        ];
        yield 'end of a language span in an address without a span' => ['[a]:/b[/lang]', '<a href="/b[/lang]">a</a>'];
        yield 'language tag without its end' => ['[lang fr]:/a', '<a href="/a">lang fr</a>'];
        yield 'end of a language span in code' => ['[lang fr]:/a `[/lang]`', '<a href="/a">lang fr</a> <code>[/lang]</code>'];
        yield 'quote with a full stop after its address' => ['[quote]:/a.', '<a href="/a">quote</a>.'];
        yield 'quote with an address that is none' => ['[quoted]:/a', '<a href="/a">quoted</a>'];
    }

    public function testAuthorOfQuoteCanBeMention(): void
    {
        self::assertSame(
            "<figure class=\"quote\">\n<blockquote cite=\"/b?c&amp;d\">\n</blockquote>\n"
                . "<figcaption><a href=\"/b?c&amp;d\" class=\"mention\">@a</a></figcaption>\n</figure>",
            str_replace('></blockquote>', ">\n</blockquote>", (new OireMarkParser())->toHtml("[quote @a]:/b?c&d\n[/quote]")->html),
        );
    }

    public function testHeadingIdHasTextsButNoAddresses(): void
    {
        self::assertSame(
            '<h1 id="a-b-c">[a]:[x] <img src="/y" alt="b"> <a href="/z">c</a></h1>',
            (new OireMarkParser())->toHtml('h1. [a]:[x] ![b]:/y [c]:/z')->html,
        );
    }

    #[DataProvider('provideErrors')]
    public function testReportsError(string $input, string $error): void
    {
        self::assertSame($error, Reports::findError($input));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'control character in a self-link' => ["[http://a\x01]", 'unsafe-url 1'];
        yield 'delete character in an address' => ["[a]:/b\x7F", 'unsafe-url 1'];
        yield 'unsafe address of a linked image' => ['[![a]:data:b]:/c', 'unsafe-url 1'];
        yield 'size with too many digits' => ['![a]{1000000000}:/b', 'invalid-image-size 1'];
        yield 'only the separator of a size' => ['![a]{x}:/b', 'invalid-image-size 1'];
        yield 'brackets in a size' => ['![a]{[b]}:/c', 'invalid-image-size 1'];
        yield 'wrong size of an image with a name' => ['![a]{b}:[c]', 'invalid-image-size 1'];
        yield 'blank alt text in a link' => ['[![ ]:/a *![]:/b*]:/c', 'unnamed-linked-image 1'];
        yield 'decorative image as a linked author' => ["[quote ![]:/a]:/b\n[/quote]", 'unnamed-linked-image 1'];
        yield 'named link in a link' => ['[a [b]:[c]]:/d', 'nested-link 1'];
        yield 'footnote reference in a linked author' => ["[quote a[fn1]]:/b\n[/quote]", 'nested-link 1'];
        yield 'self-link in a linked author' => ["[quote [a@b.c]]:/d\n[/quote]", 'nested-link 1'];
        yield 'tag in the text of a link' => ['[a [note]]:/b', 'block-tag-mid-line 1'];
        yield 'tag in an alt text' => ['![a [note]]:/b', 'block-tag-mid-line 1'];
        yield 'reserved tag after an exclamation mark' => ['![video]', 'reserved-tag 1'];
        yield 'reserved tag with nothing left of its address' => ['[video]:.', 'reserved-tag 1'];
        yield 'quote with a source where none is allowed' => ["[note]\n[quote]:/a", 'invalid-nesting 2'];

        yield 'nested link before an unsafe address' => ['[a [b]:/c]:/d [e]:data:f', 'unsafe-url 1'];
        yield 'nested link in a link with an unsafe address' => ['[a [b]:/c]:data:d', 'unsafe-url 1'];
        yield 'unsafe address before a tag' => ['[a]:data:b [note]', 'block-tag-mid-line 1'];
        yield 'unsafe source and a link in the author' => ["[quote [a]:/b]:data:c\n[/quote]", 'unsafe-url 1'];
        yield 'second custom ID and an unsafe address' => ["h1. a {#x}\nh1. [b]:data:c {#x}", 'duplicate-id 2'];
        yield 'second custom ID and a nested link' => ["h1. a {#x}\nh1. [b [c]:/d]:/e {#x}", 'duplicate-id 2'];
        yield 'second custom ID and a reserved tag' => ["h1. a {#x}\nh1. [video] {#x}", 'reserved-tag 2'];
    }

    /**
     * @return list<BlockNode>
     */
    private static function parse(string $input): array
    {
        return (new OireMarkParser())->parse($input)->blocks;
    }
}
