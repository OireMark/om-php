# Unreleased

The first version, still in development. It follows the draft of OireMark 1.0.0 and passes its whole conformance
suite, as of commit c3e790a of `om-spec`.

* **HTML:** `OireMarkParser::toHtml()` converts a document to an HTML fragment and returns it with the warnings.
* **Tree:** `OireMarkParser::parse()` returns the document as a tree of readonly objects, and `HtmlRenderer` turns
  such a tree into HTML.
* **Errors:** an invalid document throws an `OireMarkException` with the ID of the specification and the line of the
  document, in `$documentLine`.
* **Profiles:** `inline`, `basic`, `standard` and `full`, or a list of features of your own. A document can only narrow
  what the parser allows.
* **Options:** the name of the checkboxes of tasks, the text of the links from footnotes back to the text, and a
  function that makes the IDs of headings.
* **Hostile input:** parsing time grows in proportion to the input, and nesting is limited. The README says what is
  left to the application: the size of the input, and documents that repeat a text many times in the HTML.
