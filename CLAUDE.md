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

PHP CS Fixer refuses PHP newer than the syntax it supports (8.5 so far), so on 8.6 `composer psalm` stands in
for `composer lint`, as in CI.

Psalm is pinned to `dev-master` and `config.platform.php` is 8.4.1, so CI and contributors run
`composer install` from the lock, never `composer update`; Dependabot keeps the lock current.

## The Spec Decides

- The specification and the conformance tests come first, then the parser guide. If this code disagrees with
  them, this code is wrong.
- If they disagree with each other, or leave something open, settle it in `om-spec` and update the submodule.
  Never edit a conformance case here, and never bend the code to a case that looks wrong. Record the finding
  in the plan, under "Findings for the spec".
- OmSharp, the .NET parser, is written from the specification alone, without reading this code. Nothing here
  may become an unwritten rule.

## Conventions

- PHP 8.4+, extensions intl and mbstring, no other runtime dependencies. `declare(strict_types=1);` everywhere.
- `src/` itself holds what an application uses, `src/Node/` the document tree, `src/Exception/` the exception,
  and `src/Internal/` everything an application must not use. No folders by kind of class (`Service`, `Enum`).
- Final classes, readonly nodes. Public classes carry `@psalm-api`, internal ones are `@internal`.
- Names follow the parser guide: `OireMarkParser`, `OireMarkProfile`, `HtmlRenderer`, and its node names.
- The parser keeps no state between calls.
- **Byte offsets.** Bytes are sliced and measured with `mb_substr`/`mb_strlen` and the `'8bit'` encoding: the
  code style's risky `mb_str_functions` rule rewrites `substr`/`strlen` into `mb_*` calls without an encoding,
  which walk through UTF-8 text on every call and make a parser slow on long lines.
- **Imports.** Every class, global ones included, is imported with `use` and written unqualified. Native
  functions are called unqualified: no `use function`, no leading backslash.
- Only `HtmlRenderer` writes HTML, and it escapes everything it writes.
- LF line endings, American English, a final newline in every file, no whitespace on blank lines.
