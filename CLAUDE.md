# CLAUDE.md - OmPHP

## Project Overview

`oiremark/om-php` turns documents written in OireMark into HTML. Namespace `OireMark\` (PSR-4 mapped to
`src/`); tests `OireMark\Tests\`. Apache-2.0. The implementation plan is `docs/plans/001-oiremark-parser.om`,
written in OireMark itself.

`spec/` is a Git submodule with the specification (`spec/specs/v1.0.0.md`), the conformance tests
(`spec/tests/`) and the parser guide (`spec/docs/parser-design.md`). Clone with `--recurse-submodules`, or
run `git submodule update --init`.

## Quick Reference

```bash
composer install
composer test    # phpunit
composer lint    # composer cs (php-cs-fixer fix --dry-run --diff), then composer psalm (psalm --no-cache)
```

Run them in Docker, on Windows from WSL: `docker compose run --rm php composer test` and
`docker compose run --rm php composer lint` (PHP 8.5). Check PHP 8.4 and 8.6 too:

```bash
docker build --build-arg PHP_VERSION=8.4 -t om-php84 .
docker run --rm -v "$PWD":/app om-php84 composer test
docker run --rm -v "$PWD":/app om-php84 composer lint
docker build --build-arg PHP_VERSION=8.6 -t om-php86 .
docker run --rm -v "$PWD":/app om-php86 composer test
docker run --rm -v "$PWD":/app om-php86 composer psalm
```

The tests must run on all three versions, so write them for 8.4 as well: `Dom\Element::$children`, for example,
does not exist there.

PHP CS Fixer refuses PHP newer than the syntax it supports (8.5 so far), so on 8.6 `composer psalm` stands in
for `composer lint`, as in CI.

Psalm is pinned to `dev-master` and `config.platform.php` is 8.4.1, so CI and contributors run
`composer install` from the lock, never `composer update`; Dependabot keeps the lock current.

`RandomDocumentTest` converts random documents, each with a seed of its own that a failure names. `RANDOM_SEED`
sets the first seed and `RANDOM_COUNT` the number of documents. Use them to see a failure again, or for a longer
search after a change to the parser. In Docker, pass them with `-e`:

```bash
docker compose run --rm -e RANDOM_SEED=4711 -e RANDOM_COUNT=1 php vendor/bin/phpunit --filter RandomDocumentTest
docker compose run --rm -e RANDOM_SEED=100000 -e RANDOM_COUNT=50000 php vendor/bin/phpunit --filter RandomDocumentTest
```

## The Spec Decides

- The specification and the conformance tests come first, then the parser guide. If this code disagrees with
  them, this code is wrong.
- If they disagree with each other, or leave something open, settle it in `om-spec` and update the submodule.
  Never edit a conformance case here, and never bend the code to a case that looks wrong. Record the finding
  in the plan, under "Findings for the spec".
- OmSharp, the .NET parser, is written from the specification alone, without reading this code. Nothing here
  may become an unwritten rule.
- When the submodule moves to another commit, change the commit in the README's section "Status" and in
  `CHANGELOG.md` too.

## How a Document Is Converted

`OireMarkParser::parse()` runs these steps in this order. The classes are in `src/Internal/`.

1. `LineReader` splits the input into lines and checks each one for invalid UTF-8 when its turn comes (`Decoder`).
2. `BlockScanner` goes over the lines once. `LineClassifier` says what a line is, `ContainerStack` keeps the open
   containers, and a `LeafBuilder` collects the block that the next line can continue. `InlineParser` parses the
   content of a line together with the line, so errors are found in the order of the document.
3. `Resolver` gives links, images and quotes the addresses that their names stand for, and matches references to
   footnotes with `FootnoteMatcher`.
4. `IdAssigner` gives IDs to headings, titled notes and titled tables of contents. The IDs of footnotes are fixed, so
   they are reserved first, and only the `Resolver` knows them.
5. `ContentsBuilder` fills the tables of contents. It copies the resolved headings with their IDs, so it comes last.

`toHtml()` then passes the tree to `HtmlRenderer`.

If several errors are on one line, the one that the spec's table lists first is reported. `LineErrors` collects them
and throws that one. `term-without-definition` comes from `closeLeaf()` and is almost last in the table, so do
every other check of a line before calling it.

### Adding a Block

1. Add its node to `src/Node/`, as a `BlockNode`, or a `ContainerNode` if it contains blocks.
2. Add a case to `LineKind`, or to `TagName` if it has a tag. A reserved name is a case there already: take it out of
   `isReserved()`. Add its feature in the method `feature()` there, and, if the spec has a new one, to
   `OireMarkFeature` and `OireMarkProfile`.
3. Recognize it in `LineClassifier::classify()`, in the guide's order. A tag needs no code there, but if it takes no
   argument or has no closing tag, say so in `TagReader::isForm()`.
4. Build it in `BlockScanner::scanLine()` or `scanTag()`. If the next lines can continue it, write a `LeafBuilder`, or
   a `TextBuilder` if plain text can. If it is a container, `createBuilder()` makes its node.
5. Say in `Container::allows()` what may stand in it, and where it may stand.
6. Add a branch to `Resolver::resolveBlock()` and to `HtmlRenderer::renderBlock()`. Both throw an exception for a node
   that they do not know. If blocks are in it but it is no `ContainerNode`, look at `IdAssigner` and
   `ContentsBuilder` too.

### Adding an Inline Node

1. Add its node to `src/Node/`, as an `InlineNode`, or an `InlineContainerNode` if it has other nodes in it.
2. For a formatting marker, add a case to `MarkerKind`, and its characters to `InlineTokenizer::SPECIAL` and
   `tokenize()`. For anything else, read it in `InlineTokenizer`, and check its feature there.
3. Add a branch to `PlainText`, which gives the text for IDs, unless it is an `InlineContainerNode`, and to
   `HtmlRenderer::renderInline()`. Both throw an exception for a node that they do not know.
4. If names or footnotes concern it, add it to `Resolver::resolveInline()`, and if it cannot stand in a table of
   contents, to `LinkRemover`.

For both, add the syntax to `tests/Support/DocumentGenerator.php`, a pattern to a speed test, and the node to the
README, which `ReadmeTest` checks.

## Speed

Parsing must take time in proportion to the input, also for hostile input. The tests named `testTimeGrowsWithLength`
check it with `tests/Support/Growth.php`: add a pattern for every construct that could be slow. If the pattern is an
invalid document, name its error, so that the test cannot measure a parser that stops early. Besides the byte offsets
below, these were the traps:

- **A list that changes has one owner.** PHP copies an array when it changes and something else refers to it. So do not
  keep a list of tokens in an object while tokens are still added to it: a line of many links would copy it for each.
- **Patterns with `\G` start with `(*NO_START_OPT)`** if they contain a fixed character that must come later, such as a
  closing bracket. Otherwise PCRE first looks for that character through the rest of the line, on every call.
- **No search from every opening bracket or marker.** Find the pairs of the whole line in one pass and keep them, as
  `BracketPairs` and `BacktickRuns` do.

The HTML can still be far longer than the input, because the spec has no limits yet for many `[toc]` tags, long named
addresses and a long `task-label`. See "Findings for the spec" in the plan, and the README.

## Conventions

- PHP 8.4+, extensions intl and mbstring, no other runtime dependencies. `declare(strict_types=1);` everywhere.
- `src/` itself holds what an application uses, `src/Node/` the document tree, `src/Exception/` the exception,
  and `src/Internal/` everything an application must not use. No folders by kind of class (`Service`, `Enum`).
- `tests/` has a test for each area of the language, `tests/Internal/` tests of single internal classes, and
  `tests/Support/` the tools for them, such as `Reports`, which finds the error and the warnings of a document.
  `ConformanceTest` runs the suite of the spec. Every case has to pass.
- `ReadmeTest` runs every PHP block of the README and compares what it prints with the next block. `PlanTest`
  converts every plan in `docs/plans/` and expects no error and no warning.
- Final classes, readonly nodes. Public classes carry `@psalm-api`, internal ones are `@internal`.
- Names follow the parser guide: `OireMarkParser`, `OireMarkProfile`, `HtmlRenderer`, and its node names.
- The parser keeps no state between calls.
- **Byte offsets.** Bytes are sliced and measured with `mb_substr`/`mb_strlen` and the `'8bit'` encoding: the
  code style's risky `mb_str_functions` rule rewrites `substr`/`strlen` into `mb_*` calls without an encoding,
  which walk through UTF-8 text on every call and make a parser slow on long lines.
- **Imports.** Every class, global ones included, is imported with `use` and written unqualified. Native
  functions are called unqualified: no `use function`, no leading backslash.
- Only `HtmlRenderer` writes HTML, and it escapes everything it writes. Unsafe addresses are refused in the parser.
- "Whitespace" is spaces and tabs where a line or a part of it is trimmed. Where the spec speaks of Unicode
  whitespace, use `Characters`.
- `assertEquals` becomes `assertSame` through the code style, which fails for two equal objects: compare properties.
  Use `expectExceptionMessageIsOrContains`, because `expectExceptionMessage` is deprecated.
- LF line endings, American English, a final newline in every file, no whitespace on blank lines.
