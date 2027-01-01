# OmPHP, an OireMark Parser for PHP

[![License: Apache-2.0](https://img.shields.io/badge/license-Apache--2.0-blue.svg)](https://github.com/OireMark/om-php/blob/master/LICENSE)

OmPHP turns documents written in [OireMark](https://github.com/OireMark/om-spec), an accessibility-first markup
language, into HTML. It can also give you the document as a tree of objects, for output of your own.

OireMark is strict. A document with a mistake in its structure, such as a block that is never closed, is not
converted at all: you get an exception with the ID of the error and the line. Smaller problems, such as a
footnote that nothing refers to, are reported as warnings beside the HTML.

## Status

This is the first version, and it is still in development. Nothing has been released yet, so names and behavior
can change.

It follows version 1.0.0 of the [OireMark specification](https://github.com/OireMark/om-spec/blob/master/specs/v1.0.0.md),
which is itself a draft. OmPHP passes the whole conformance suite of the specification as of commit
[c3e790a](https://github.com/OireMark/om-spec/tree/c3e790a0a3745a92309d7664b4225d7e6c35d39f). That commit is also
the Git submodule in the `spec` folder.

The specification allows two extras that OmPHP does not offer: typographic replacements, and links that open in
a new window.

## Requirements

PHP 8.4 or later with the extensions intl and mbstring. There are no other dependencies.

## Installation

OmPHP is not on Packagist yet. Once it is, this will install it with [Composer](https://getcomposer.org/):

```shell
composer require oiremark/om-php
```

Until then, you can try the development version. Tell Composer where the repository is, then ask for its
`master` branch:

```shell
composer config repositories.om-php vcs https://github.com/OireMark/om-php
composer require oiremark/om-php:dev-master
```

## First Example

```php
require 'vendor/autoload.php';

use OireMark\OireMarkParser;

$source = <<<'OIREMARK'
    h1. Shopping

    We need *everything* from [the list]:https://example.com/list.

    * [x] Milk
    * [ ] Bread
    OIREMARK;

$parser = new OireMarkParser();
$result = $parser->toHtml($source);

echo $result->html;
```

This prints:

```html
<h1 id="shopping">Shopping</h1>
<p>We need <strong>everything</strong> from <a href="https://example.com/list">the list</a>.</p>
<ul>
<li><input type="checkbox" aria-label="📝" checked disabled> Milk</li>
<li><input type="checkbox" aria-label="📝" disabled> Bread</li>
</ul>
```

The other examples leave out the line that loads Composer's autoloader.

The parser has two methods:

- `toHtml` converts a document to HTML. It returns an `OireMarkResult` with the properties `$html` and `$warnings`.
- `parse` returns the document as a tree. See [Working with the Tree](#working-with-the-tree).

Both take the document as a string in UTF-8. The parser keeps nothing between two calls, so one parser can convert
any number of documents.

The HTML is a fragment, the content of a `body` element, without a page around it. For the page, see
[Language and Title of the Page](#language-and-title-of-the-page).

### Several Documents on One Page

IDs are unique only within one document. If you put several documents on one page, the IDs of their headings, titled
notes, titled tables of contents and footnotes can be the same, and then a link to a footnote can lead into the wrong
document. Documents in the `basic` profile have no IDs, so they can share a page.

An author can also give a heading any ID, even one that your page uses.

### Styling the HTML

OmPHP brings no style sheet. These classes are there for yours:

- `note` and `note-title`: a note and its title.
- `toc` and `toc-title`: a table of contents and its title.
- `quote`: the `figure` around a quote with an author.
- `footnotes`: the section with the footnotes.
- `mention`: a link whose text begins with @.
- `language-php` and the like: a code block that names its language.

The cells of an aligned table column have a `style` attribute with `text-align`. A Content-Security-Policy that forbids
inline styles turns the alignment off.

## Errors

The first error in a document stops the parser with an `OireMarkException`. It has:

- `$id`, a case of the enum `ErrorId`. Its value is the ID in the specification, such as `unclosed-block`.
- `$documentLine`, the line of the document, counted from 1. Do not confuse it with `getLine()`, which returns a
  line of PHP code, as in every exception.
- `getMessage()`, a description for people, in English. It can change in any version, so check `$id` in your code.

```php
use OireMark\Exception\OireMarkException;
use OireMark\OireMarkParser;

$parser = new OireMarkParser();

try {
    echo $parser->toHtml("[note Careful]\nThe floor is wet.")->html;
} catch (OireMarkException $exception) {
    echo $exception->id->value, ' on line ', $exception->documentLine, ': ', $exception->getMessage();
}
```

This prints:

```text
unclosed-block on line 1: The block [note] is never closed.
```

A message can quote the document, so escape it with `htmlspecialchars` before you show it on a web page.

The specification lists [all errors](https://github.com/OireMark/om-spec/blob/master/specs/v1.0.0.md#errors) with
their conditions and the lines they report.

## Warnings

A document with warnings is valid and is converted, but its author should look at it. Each `OireMarkWarning` has
the properties `$id`, `$line` and `$message`. The ID is a case of the enum `WarningId`. What the section on errors
says about messages goes for these too.

```php
use OireMark\OireMarkParser;

$parser = new OireMarkParser();
$result = $parser->toHtml("See [the guide]:[guide].\n\nh2.Setup");

foreach ($result->warnings as $warning) {
    echo $warning->id->value, ' on line ', $warning->line, ': ', $warning->message, PHP_EOL;
}
```

This prints:

```text
link-undefined on line 1: The name "guide" has no address in [links].
heading-missing-space on line 3: This is not a heading, because there is no space after the marker.
```

The specification lists
[all warnings](https://github.com/OireMark/om-spec/blob/master/specs/v1.0.0.md#warnings-non-fatal). OmPHP gives the
optional ones too.

## Profiles

A profile decides what documents may use. Anything else in a document is a `feature-not-in-profile` error. There are
four profiles, each with everything that the one before it has:

- `OireMarkProfile::Inline`: inline formatting, links and images, escapes, and language spans, on a single line. The
  HTML has no paragraph around it, so it fits into a heading or a table cell.
- `OireMarkProfile::Basic`: also paragraphs, lists with tasks, code blocks, quotes, horizontal rules, comments, and
  the `[meta]` block. It is meant for comments, chats and forums.
- `OireMarkProfile::Standard`: also headings, tables, notes, definition lists, expandable content, language blocks,
  and named addresses. It is meant for articles and wikis.
- `OireMarkProfile::Full`: also footnotes and tables of contents. This is the default.

```php
use OireMark\Exception\OireMarkException;
use OireMark\OireMarkParser;
use OireMark\OireMarkProfile;

$parser = new OireMarkParser(profile: OireMarkProfile::Basic);

try {
    echo $parser->toHtml("Hello!\n\nh2. My Heading")->html;
} catch (OireMarkException $exception) {
    echo $exception->getMessage();
}
```

This prints:

```text
The feature "headings" is not allowed in the profile "basic".
```

A document can name a profile in its `[meta]` block. That can only take features away. If the document asks for more
than the parser allows, the parser's features apply, and there is a `profile-mismatch` warning.

The names are written in small letters. An unknown name is ignored, also with a `profile-mismatch` warning. A document
cannot choose `inline`, because that profile does not allow the `[meta]` block: this is a `feature-not-in-profile`
error.

### Your Own Set of Features

Instead of a profile, you can give the parser a list of features. They are the cases of the enum `OireMarkFeature`,
and `features()` returns those of a profile:

```php
use OireMark\OireMarkFeature;
use OireMark\OireMarkParser;
use OireMark\OireMarkProfile;

$parser = new OireMarkParser(features: [
    ...OireMarkProfile::Basic->features(),
    OireMarkFeature::Headings,
]);

echo $parser->toHtml("h2. My Heading\n\nHello!")->html;
```

This prints:

```html
<h2 id="my-heading">My Heading</h2>
<p>Hello!</p>
```

Two rules apply to such a list:

- If it has only features of the `inline` profile, it works like that profile: a document is a single line, and there
  is no paragraph around it.
- With any other feature in the list, paragraphs and line breaks are allowed too, even if the list does not name them.

A profile and a list together are an `InvalidArgumentException`.

## Options

Besides `profile` and `features`, the constructor of the parser takes three options. All of them can be left out.

- `taskLabel` is the name of the checkboxes of tasks, which screen readers announce. Without it the name is the symbol
  📝, which needs no translation. A short word in the language of your documents is better, for example "Done".
- `backLinkSymbol` is the text of the link that leads from a footnote back to the text. Without it, this is the
  symbol ↩.
- `slugger` is a function that makes the IDs of headings.

A document can set the name of its checkboxes itself, with `task-label` in its `[meta]` block, and then `taskLabel`
does not apply. A blank text counts as not set, both here and in the document.

```php
use OireMark\OireMarkParser;

$parser = new OireMarkParser(taskLabel: 'Done', backLinkSymbol: 'Back to the text');

echo $parser->toHtml("* [x] Read the rules[fn1]\n\n[fn]\n1. All of them.\n[/fn]")->html;
```

This prints:

```html
<ul>
<li><input type="checkbox" aria-label="Done" checked disabled> Read the rules<sup><a href="#fn1" id="fnref1" role="doc-noteref">1</a></sup></li>
</ul>
<section class="footnotes" role="doc-endnotes">
<ol>
<li id="fn1">All of them. <a href="#fnref1" role="doc-backlink">Back to the text</a></li>
</ol>
</section>
```

### IDs of Headings

Every heading has an ID, so that links can lead to it. By default it is made from the text as the specification says,
and keeps letters of all alphabets. An author can also choose one: `h2. Overview {#start}`.

With `slugger`, you make the IDs of the other headings yourself. The function gets the text of the heading and the
language that the document names in `[meta]`, or null if it names none. This one writes the text in Latin letters:

```php
use OireMark\OireMarkParser;

$parser = new OireMarkParser(
    slugger: static fn(string $text, ?string $language): string => (string) transliterator_transliterate(
        'Any-Latin; Latin-ASCII; Lower()',
        $text,
    ),
);

echo $parser->toHtml("h2. Нова глава\n\nh2. Нова глава")->html;
```

This prints:

```html
<h2 id="nova-glava">Нова глава</h2>
<h2 id="nova-glava-2">Нова глава</h2>
```

The parser puts hyphens in place of whitespace, uses `section` if nothing is left, and keeps the IDs unique within
the document. If the function returns invalid UTF-8, the parser throws an `UnexpectedValueException`.

## Working with the Tree

`parse` returns a `Document`, and `HtmlRenderer` turns it into HTML. Between the two you can read the tree or change
it. All classes of the tree are in the namespace `OireMark\Node`.

### The Document

A `Document` has these properties:

- `$blocks`: the blocks at the top level, in their order.
- `$footnotes`: the footnotes, as `FootnoteDefinition` objects in the order of their numbers. They are not among the
  blocks.
- `$links`: the named addresses from the `[links]` block, as `LinkDefinition` objects.
- `$meta`: the values from the `[meta]` block by their keys: `lang`, `profile`, `title`, `author` and `task-label`.
  A key that the document does not set, or leaves blank, is missing.
- `$features`: what the document was allowed to use, after the profile that it names was applied.
- `$warnings`: the same warnings that `toHtml` returns.

### Reading the Tree

This lists the headings at the top level:

```php
use OireMark\Node\Heading;
use OireMark\OireMarkParser;

$document = (new OireMarkParser())->parse("h1. Guide\n\nWelcome.\n\nh2. First Steps");

foreach ($document->blocks as $block) {
    if ($block instanceof Heading) {
        echo 'Level ', $block->level, ', ID ', $block->id(), ', line ', $block->line, PHP_EOL;
    }
}
```

This prints:

```text
Level 1, ID guide, line 1
Level 2, ID first-steps, line 5
```

Every node has a `$line`, the line of the document on which it starts.

These nodes are blocks:

- `Paragraph`, `Heading`, `CodeBlock` and `HorizontalRule`.
- `ItemList`, a bulleted or numbered list. Its `$items` are `ListItem` objects. An item has its text in `$content`, the
  lists nested in it in `$lists`, and a `TaskState` in `$task` if it is a task.
- `DefinitionList`. Its `$entries` are `DefinitionTerm`, `ShortDefinition` and `LongDefinition` objects, one after the
  other as in the document. Only a `LongDefinition` contains blocks. The common interface is `DefinitionEntry`.
- `Table`, with `TableRow` objects in `$rows`, and `TableCell` objects in the `$cells` of each. The enum `HeaderScope`
  says whether a header cell belongs to a column or a row, and `CellAlignment` how the text is aligned.
- `Quote`, `Note`, `More` and `LangBlock`, which contain other blocks. They share the interface `ContainerNode`, with
  the property `$blocks` and the method `withBlocks`.
- `ShortQuote`, a quote in the short form, which contains only paragraphs.
- `TableOfContents`. Its `$entries` are `ContentsEntry` objects, nested like the headings they lead to.

These nodes stand within a line:

- `Text`, `Code` and `LineBreak`.
- `Strong`, `Emphasis`, `Underline`, `Deleted`, `Inserted`, `Subscript`, `Superscript`, `Keyboard` and `Highlight`.
- `Link`, and `LangSpan` for text in another language. Like the formatting nodes above, these two have other nodes in
  them. All of them share the interface `InlineContainerNode`, with the property `$content` and the method
  `withContent`.
- `Image`, with its plain alt text in `$alt`.
- `FootnoteReference`.

The interfaces `BlockNode` and `InlineNode` tell the two groups apart, and `Node` is the interface of all nodes. The
enum `Direction` is the direction of text in a `LangBlock` or `LangSpan`, if it differs from the text around.

When you go through a tree, keep in mind that text also stands outside the usual places: in the titles of `Note`,
`More` and `TableOfContents`, in the author of a `Quote`, in the caption of a `Table`, and in the footnotes.

If a document uses a name without an address, the `Link` or `Image` is still in the tree, but its `$url` is null. A
`FootnoteReference` without a footnote has no `$id`. In the HTML, all of these appear as the author typed them.

### Changing the Tree

Nodes cannot be changed, so make new ones. This takes the title of a document out of the text, for a page that shows
it elsewhere:

```php
use OireMark\HtmlRenderer;
use OireMark\Node\Document;
use OireMark\Node\Heading;
use OireMark\OireMarkParser;

$document = (new OireMarkParser())->parse("h1. Guide\n\nWelcome.");
$first = $document->blocks[0] ?? null;

if ($first instanceof Heading && $first->level === 1) {
    $document = new Document(
        array_slice($document->blocks, 1),
        $document->features,
        $document->warnings,
        $document->meta,
        $document->links,
        $document->footnotes,
    );
}

echo (new HtmlRenderer())->render($document);
```

This prints:

```html
<p>Welcome.</p>
```

The parser makes the IDs and the entries of the tables of contents, and `HtmlRenderer` only writes them. If you remove a
heading, also remove its `ContentsEntry` from every `TableOfContents`. If you add one, give it an ID yourself, and add an
entry if it should be listed.

`HtmlRenderer` does not know the options of the parser. Its own constructor takes `taskLabel` and `backLinkSymbol`.

### Language and Title of the Page

A page needs the language of its text, or a screen reader may read it with the wrong voice. If the author names the
language in `[meta]`, you find it in the tree. The values in `$meta` are plain text, so escape them:

```php
use OireMark\HtmlRenderer;
use OireMark\OireMarkParser;

$document = (new OireMarkParser())->parse("[meta]\nlang: fr\ntitle: Le guide\n[/meta]\n\nBonjour !");
$language = htmlspecialchars($document->meta['lang'] ?? 'en');
$title = htmlspecialchars($document->meta['title'] ?? 'Untitled');
$content = (new HtmlRenderer())->render($document);

echo <<<HTML
    <!DOCTYPE html>
    <html lang="{$language}">
    <head>
    <meta charset="utf-8">
    <title>{$title}</title>
    </head>
    <body>
    {$content}
    </body>
    </html>
    HTML;
```

This prints:

```html
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Le guide</title>
</head>
<body>
<p>Bonjour !</p>
</body>
</html>
```

For a language that is written from right to left, such as Hebrew or Arabic, also set `dir="rtl"` on that element.

Text in another language inside the document gets its `lang` from OmPHP, and its `dir` if its direction differs from
that of the document. For that, OmPHP needs `lang` in the `[meta]` block. Without it, it takes the document to be written
from left to right, so English text in a Hebrew document gets no `dir="ltr"`.

## Documents from Strangers

- HTML in a document is never passed through. `HtmlRenderer` escapes all text and all attributes, and there is no
  option to turn that off.
- Addresses that run code or carry whole documents (`javascript:`, `vbscript:` and `data:`) are an `unsafe-url` error.
  The parser checks this, not the renderer. If you put addresses into a tree yourself, check them first.
- Links and images can lead to any other address. OmPHP does not open them.
- Blocks and lists can be nested at most 16 levels deep, and so can language spans within a line.
- An author can choose the IDs of headings. See [Several Documents on One Page](#several-documents-on-one-page).

### Size of the Input

The time that parsing takes grows in proportion to the length of the document, also for documents that are made to be
slow. But OmPHP does not limit that length. This is up to your application: compare `strlen($source)` with a limit
before you call the parser.

If PHP runs out of memory, that is a fatal error, which your code cannot catch. PHP's own default limit is 128 MB.
How much memory a document needs depends on what is in it. These are the peaks of `toHtml` for documents of 1 MB,
measured with PHP 8.5:

- ordinary text with some links: about 20 MB
- a table with four short cells in each row: about 90 MB
- a single line of very short links: about 140 MB
- a table with a single letter in each cell, the most that we found: about 430 MB

At 100 KB, the last one took about 50 MB. So 100 KB is a reasonable limit for text from strangers, unless you need
more.

### Size of the Output

A limit for the input does not limit the HTML, because a document can make OmPHP write the same text many times. The
specification has no limits for this yet. We know of three ways:

- Many `[toc]` tags. Each one lists all headings again, so 10 KB of input can give 22 MB of HTML. Only the `full`
  profile allows this.
- A long address in the `[links]` block that many links use by its name. With 10 KB of input this gives 3 MB of HTML,
  and with 100 KB more than 300 MB, which takes about 700 MB of memory. The `standard` and `full` profiles allow this.
- A long `task-label` in the `[meta]` block, with many tasks. The numbers are similar. All profiles except `inline`
  allow this.

So for text from strangers, allow only what you need. The `basic` profile without the `[meta]` block has none of the
three:

```php
use OireMark\OireMarkFeature;
use OireMark\OireMarkParser;
use OireMark\OireMarkProfile;

$parser = new OireMarkParser(features: array_values(array_filter(
    OireMarkProfile::Basic->features(),
    static fn(OireMarkFeature $feature): bool => $feature !== OireMarkFeature::Meta,
)));

echo $parser->toHtml('Hello, *world*!')->html;
```

This prints:

```html
<p>Hello, <strong>world</strong>!</p>
```

Without the `[meta]` block, a document cannot name its language.

## Development

The specification and its conformance tests are a Git submodule, so clone the repository with it:

```shell
git clone --recurse-submodules https://github.com/OireMark/om-php.git
```

Run the tests, then the checks of the code style and the types, in Docker:

```shell
docker compose run --rm php composer install
docker compose run --rm php composer test
docker compose run --rm php composer lint
```

If OmPHP and the specification disagree, OmPHP is wrong. Please report it in the
[issues](https://github.com/OireMark/om-php/issues).

## License

Apache License 2.0. See the `LICENSE` file.
