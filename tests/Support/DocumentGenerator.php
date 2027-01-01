<?php

declare(strict_types=1);

namespace OireMark\Tests\Support;

use Closure;
use Random\Engine\Mt19937;
use Random\Randomizer;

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
 * Makes random documents. A generator with the same seed always makes the same ones, in every version of PHP.
 */
final class DocumentGenerator
{
    /** Pieces of syntax, whole and broken. In any order they make a mixture. */
    private const array FRAGMENTS = [
        '*', '_', '__', '-', '+', '~', '^', '=', '==', '`', '``', '```', "```\n", '\\', '\\ ', '\\*', '\\`', '\\[',
        '[', ']', '![', ']:', ']:/b', ']:[', '[a]:/b', '![a]:/b', '![a]{1x2}:/b', '[a]:[b]', '[a]:javascript:b', '[]:/b',
        '[c@d.e]', '[https://a.b/c?d=e&f]', '[@a]:/b', '[fn1]', '[fn2]', '[en1]', '{', '}', '{2}', '{x2}', '{2x2}',
        '{99999999999}', '{#a}', '{#fn1}', '|', '||', '| ', '||> ', "|\n", "| a | b |\n", "|| a || b ||\n",
        '* ', '** ', '*# ', '# ', '#(a) ', '- ', '1. ', '1.1. ', '9999999999. ', '[ ] ', '[x] ', '; ', ': ', '> ', ">\n",
        'h1. ', 'h2. ', 'h6. ', 'h2.', "---\n", '[note]', "[note]\n", "[note a]\n", "[/note]\n", "[more a]\n", "[more]\n",
        "[/more]\n", "[quote]\n", "[quote a]:/b\n", "[/quote]\n", "[def a]\n", "[/def]\n", "[code]\n", "[code php]\n",
        "[/code]\n", "[comment]\n", "[/comment]\n", "[table a]\n", "[/table]\n", "[toc]\n", "[toc 2-3 a]\n", "[toc 3-2]\n",
        '[lang he]', "[lang fr]\n", '[lang]', '[/lang]', "[/lang]\n", "[fn]\n", "1. a\n", "[/fn]\n", "[links]\n", "b: /c\n",
        "[/links]\n", "[meta]\n", "lang: ar\n", "profile: basic\n", "[/meta]\n", '[video]', '[foo]', '<b>', '"', "'", '&', '&lt;',
        ' ', '  ', "\t", "\n", "\n\n", "\r", "\r\n", 'a', 'b', 'a b', 'Я', 'ß', "e\u{301}", 'שלום', '日本', '😀', "\u{A0}", "\u{FEFF}",
        "\0", "\x1B", "\x7F", "\x80", "\xC3", "\xED\xA0\x80", "\xFF",
    ];

    /** Pieces of syntax within a line. None of them takes a text out of the HTML. */
    private const array LINE_FRAGMENTS = [
        '', '', ' ', ' ', '*', '_', '`', '\\', '[', '[', '![', ']', ']', ']', ']:/', ']:[b]', ']{2}:/', '[https://', '[www.', '[c@d.',
        '[lang fr]', '[lang he]', '[/lang]', '[/lang]', '[fn1]',
    ];
    private const array WORDS = [
        'A', 'b', 'word', 'two words', 'Straße', 'Їжак', 'שלום', '日本語', '😀', '10', '<b>', '"x"', "it's", '&amp;', '&',
        '\\*', '\\[', '\\|', '\\\\', 'a\\ b', '*', '_', 'a*b', '[sic]', '(a)', 'h2.', '1.', '`', '[/foo]',
    ];
    private const array MARKERS = ['*', '_', '__', '-', '+', '~', '^', '=', '=='];
    private const array CODE = ['`a`', '`a | b`', '`` a`b ``', '`<b>&"`', '`[note]`', '`*a*`'];
    private const array ADDRESSES = [
        '/a', 'https://example.com/a_(b)', 'www.example.com', 'a@example.com', '/a?b="c"&d=<e>', '#top', '[one]', '[b-2]', '[none]',
    ];
    private const array SELF_LINKS = ['[www.example.com]', '[a@example.com]', '[https://example.com/?a&b]'];
    private const array LANGUAGES = ['en', 'fr', 'he', 'ar', 'uk-Latn'];

    /** The blocks that may stand at the top level. */
    private const array BLOCKS = [...self::MORE_BLOCKS, 'contents'];

    /** The blocks that may stand in expandable content. */
    private const array MORE_BLOCKS = [
        'comment', 'text', 'list', 'code', 'heading', 'heading', 'rule', 'definitions', 'longDefinition', 'table', 'caption',
        'shortQuote', 'quote', 'note', 'more', 'language',
    ];
    private const int MAX_BLOCK_DEPTH = 3;
    private const int MAX_INLINE_DEPTH = 2;
    private readonly Randomizer $random;

    public function __construct(int $seed)
    {
        /** @psalm-suppress WeakRandom A failure can be seen again only if the documents are predictable. */
        $this->random = new Randomizer(new Mt19937($seed));
    }

    /**
     * Makes a text from pieces of syntax in any order. Few of these are valid documents, or even valid UTF-8.
     */
    public function mixture(): string
    {
        return implode('', $this->repeat(1, 25, fn(): string => $this->pick(self::FRAGMENTS)));
    }

    /**
     * Makes a line of numbered words with syntax between them. Every word has to be somewhere in its HTML.
     */
    public function line(): string
    {
        $line = '';

        foreach (range(10, $this->random->getInt(12, 22)) as $number) {
            $line .= "w{$number}" . $this->pick(self::LINE_FRAGMENTS) . $this->pick(self::LINE_FRAGMENTS);
        }

        return $line;
    }

    /**
     * Makes a document with blocks of all kinds, which are closed and nested as the spec asks. Most of these are valid.
     */
    public function document(): string
    {
        $parts = $this->blocks(self::BLOCKS, 0, 1, 6);

        if ($this->chance(3)) {
            array_unshift($parts, "[meta]\nlang: " . $this->pick(self::LANGUAGES) . "\ntask-label: \"Done\" & <b>\n[/meta]");
        }

        $end = [
            "[fn]\n1. " . $this->inline(0) . "\n3. " . $this->inline(0) . "\n[/fn]",
            "[links]\none: https://example.com/?a=\"b\"&c\nb-2: www.example.com\n[/links]",
        ];

        foreach ($this->random->shuffleArray($end) as $block) {
            if ($this->chance(2)) {
                $parts[] = $block;
            }
        }

        return $this->join($parts);
    }

    /**
     * Makes a document with a few mistakes in it, at any place.
     */
    public function damagedDocument(): string
    {
        $document = $this->document();

        foreach (range(1, $this->random->getInt(1, 3)) as $_) {
            $offset = $this->random->getInt(0, mb_strlen($document, '8bit'));
            $document = mb_substr($document, 0, $offset, '8bit')
                . ($this->chance(4) ? '' : $this->pick(self::FRAGMENTS))
                . mb_substr($document, $offset + $this->random->getInt(0, 3), null, '8bit');
        }

        return $document;
    }

    /**
     * @param non-empty-list<string> $kinds
     *
     * @return list<string>
     */
    private function blocks(array $kinds, int $depth, int $min = 0, int $max = 3): array
    {
        return $depth > self::MAX_BLOCK_DEPTH
            ? []
            : $this->repeat($min, $max, fn(): string => $this->block($this->pick($kinds), $depth));
    }

    private function block(string $kind, int $depth): string
    {
        return match ($kind) {
            'comment' => "[comment]\n[note] {$this->pick(self::FRAGMENTS)}\n[/comment]",
            'text' => implode("\n", $this->repeat(1, 3, fn(): string => $this->inline(0))),
            'list' => $this->items('', $depth),
            'code' => $this->code(),
            'heading' => $this->heading(),
            'rule' => '---',
            'definitions' => $this->definitions(),
            'longDefinition' => $this->container('def', $this->inline(0), ['text', 'list', 'code', 'comment'], $depth),
            'table' => $this->table(),
            'caption' => "[table {$this->inline(0)}]\n{$this->table()}\n[/table]",
            'shortQuote' => implode("\n", $this->repeat(1, 4, fn(): string => $this->chance(4) ? '>' : "> {$this->inline(0)}")),
            'quote' => $this->quote($depth),
            'note' => $this->container('note', $this->chance(2) ? '' : $this->inline(0), ['text', 'list', 'comment'], $depth),
            'more' => $this->container(
                'more',
                $this->inline(0, true) . ($this->chance(3) ? ' [a]:/b' : ''),
                self::MORE_BLOCKS,
                $depth,
            ),
            'language' => $this->container('lang', $this->pick(self::LANGUAGES), self::BLOCKS, $depth),
            'contents' => '[toc' . $this->pick(['', ' 2-3', ' 1-6', " {$this->inline(0)}", " 3-4 {$this->inline(0)}"]) . ']',
        };
    }

    /**
     * @param non-empty-list<string> $kinds What may stand in the container
     */
    private function container(string $name, string $title, array $kinds, int $depth): string
    {
        return $this->enclose($name, '[' . $name . ($title === '' ? '' : " {$title}") . ']', $kinds, $depth);
    }

    private function quote(int $depth): string
    {
        $opening = match ($this->random->getInt(1, 3)) {
            1 => '[quote]',
            2 => "[quote {$this->inline(0)}]",
            3 => "[quote {$this->inline(0, true)}]:{$this->pick(self::ADDRESSES)}",
        };

        return $this->enclose('quote', $opening, ['text', 'list', 'code', 'comment'], $depth);
    }

    /**
     * @param non-empty-list<string> $kinds What may stand in the container
     */
    private function enclose(string $name, string $opening, array $kinds, int $depth): string
    {
        return $this->join([$opening, ...$this->blocks($kinds, $depth + 1), "[/{$name}]"]);
    }

    /**
     * @param string $path The marker of the item that the list belongs to
     */
    private function items(string $path, int $depth): string
    {
        $path .= $this->pick(['*', '#']);
        $start = $path === '#' ? $this->pick(['#', '#(A)', '3.']) : $path;
        $lines = [];

        foreach (range(1, $this->random->getInt(1, 3)) as $number) {
            $marker = $number === 1 ? $start : $path;
            $lines[] = "{$marker} {$this->pick(['', '', '[ ] ', '[x] '])}{$this->inline(0)}";

            if ($this->chance(4)) {
                $lines[] = $this->inline(0);
            }

            if ($depth < self::MAX_BLOCK_DEPTH && $this->chance(3)) {
                $lines[] = $this->items($path, $depth + 1);
            }
        }

        return implode("\n", $lines);
    }

    private function code(): string
    {
        [$opening, $closing] = $this->pick([['[code]', '[/code]'], ['[code php]', '[/code]'], ['````', '````'], ['```c++', '```']]);

        return $opening . "\n" . implode('', $this->repeat(0, 2, fn(): string => "  <a> & {$this->inline(0)}\n")) . $closing;
    }

    /**
     * Makes a heading. Its own ID can be the same as another one's, or as one that the parser would generate.
     */
    private function heading(): string
    {
        $id = $this->chance(3)
            ? $this->pick([' {#a}', ' {#a-2}', ' {#note-1}', ' {#toc-1}', ' {#b"<&\'}'])
            : '';

        return 'h' . $this->random->getInt(1, 6) . '. ' . $this->inline(0) . $id;
    }

    private function definitions(): string
    {
        $entry = fn(): string => implode("\n", [
            ...$this->repeat(1, 2, fn(): string => "; {$this->inline(0)}"),
            ...$this->repeat(1, 2, fn(): string => ": {$this->inline(0)}"),
        ]);

        return implode("\n", $this->repeat(1, 2, $entry));
    }

    /**
     * Makes a table whose spans fit into its grid.
     */
    private function table(): string
    {
        $width = $this->random->getInt(1, 4);
        $height = $this->random->getInt(1, 4);
        $headerRows = $this->random->getInt(0, 2);

        /** @var list<int> $filled In how many of the next rows each column is filled from above */
        $filled = array_fill(0, $width, 0);
        $lines = [];

        for ($row = 0; $row < $height; ++$row) {
            $line = '';

            for ($column = 0; $column < $width; $column += $columns) {
                $columns = 1;

                if ($filled[$column] > 0) {
                    --$filled[$column];

                    continue;
                }

                while ($column + $columns < $width && $filled[$column + $columns] === 0 && $this->chance(4)) {
                    ++$columns;
                }

                // The first column has no such span, so that every row has at least one cell of its own.
                $rows = $column > 0 && $row >= $headerRows && $this->chance(4) ? $this->random->getInt(1, $height - $row) : 1;

                for ($i = $column; $i < $column + $columns; ++$i) {
                    $filled[$i] = $rows - 1;
                }

                $line .= match (true) {
                    $row < $headerRows => '||' . $this->pick(['', '', '<', '>', '><', '<>']),
                    $column === 0 && $width > 1 && $this->chance(2) => '||',
                    default => '|',
                };
                $line .= $columns === 1 && $rows === 1 ? '' : "{{$columns}x{$rows}}";
                $line .= $this->chance(6) ? ' ' : " {$this->inline(1)} ";
            }

            $lines[] = $line . '|';
        }

        return implode("\n", $lines);
    }

    /**
     * Makes the content of a line or a part of it.
     *
     * @param bool $isLinkText Whether links and references to footnotes are not allowed
     */
    private function inline(int $depth, bool $isLinkText = false): string
    {
        $parts = $this->repeat(1, 3, fn(): string => $this->inlinePart($depth, $isLinkText));

        return implode($this->pick([' ', ' ', ' ', '']), $parts);
    }

    private function inlinePart(int $depth, bool $isLinkText): string
    {
        $kind = $this->random->getInt(1, $isLinkText ? 9 : 13);

        if ($kind <= 5 || $depth > self::MAX_INLINE_DEPTH) {
            return $this->pick(self::WORDS);
        }

        if ($kind === 6) {
            $marker = $this->pick(self::MARKERS);

            return $marker . $this->inline($depth + 1, $isLinkText) . $marker;
        }

        return match ($kind) {
            7 => $this->pick(self::CODE),
            8 => "![{$this->inline($depth + 1)}]{$this->pick(['', '{300x200}', '{x20}'])}:{$this->pick(self::ADDRESSES)}",
            9 => "[lang {$this->pick(self::LANGUAGES)}]{$this->inline($depth + 1, $isLinkText)}[/lang]",
            10 => $this->pick(self::SELF_LINKS),
            11 => $this->pick(['[fn1]', '[fn2]', '[fn3]']),
            default => "[{$this->inline($depth + 1, true)}]:{$this->pick(self::ADDRESSES)}",
        };
    }

    /**
     * Joins blocks, with a blank line between some of them.
     *
     * @param list<string> $parts
     */
    private function join(array $parts): string
    {
        $text = '';

        foreach ($parts as $part) {
            $text .= $part . $this->pick(["\n", "\n\n"]);
        }

        return $text;
    }

    /**
     * @template T
     *
     * @param Closure(): T $make
     *
     * @return list<T>
     */
    private function repeat(int $min, int $max, Closure $make): array
    {
        $count = $this->random->getInt($min, $max);
        $values = [];

        while (count($values) < $count) {
            $values[] = $make();
        }

        return $values;
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $values
     *
     * @return T
     */
    private function pick(array $values): mixed
    {
        return $values[$this->random->getInt(0, count($values) - 1)];
    }

    /**
     * Returns true once in a number of times, on average.
     */
    private function chance(int $times): bool
    {
        return $this->random->getInt(1, $times) === 1;
    }
}
