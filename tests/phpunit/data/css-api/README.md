# CSS tokenizer test corpus

This directory contains a third-party test corpus used for testing the WordPress CSS API tokenizer.

`css-test-cases.json` derives from the npm package
[`@rmenke/css-tokenizer-tests`](https://www.npmjs.com/package/@rmenke/css-tokenizer-tests)
by Romain Menke, MIT licensed (see `LICENSE`). The package source is on GitHub at
[romainmenke/css-tokenizer-tests](https://github.com/romainmenke/css-tokenizer-tests).

All 287 cases come from version 1.4.0. The [package manifest](https://github.com/romainmenke/css-tokenizer-tests/blob/79fb2f7d6ef3315a0eedad24414c39a7dd6cc401/package.json)
identifies the author and license.

## Transform

The upstream corpus maps a case name to `{ css, tokens }`. Each upstream token has
`type`, `raw`, `startIndex`, `endIndex` and `structured`. This file keeps the case names,
`css`, `type` and `raw` unchanged, except for the three cases described below, and
transforms the rest:

- `startIndex` and `endIndex` are byte offsets into the UTF-8 source. Upstream uses
  JavaScript string indexes (UTF-16 code units).
- `value` is `structured.value` flattened onto the token. Numeric values are the
  original spelling of the number, such as `"10e2"`. For dimension and percentage
  tokens the unit or `%` is removed. A comment token, which has no
  structured data upstream, has the text between its delimiters after input
  preprocessing. Other tokens without structured data have `value: null`.
- `unit` is `structured.unit`, present on dimension tokens only.
- `numberType` is `structured.type` on number and dimension tokens. The upstream
  `structured.type` of hash tokens (`id` or `unrestricted`) and `signCharacter` are
  not kept.

## Identifier differences

WordPress follows the [2021 CSS Syntax definition](https://www.w3.org/TR/2021/CRD-css-syntax-3-20211224/#non-ascii-code-point)
that allows every non-ASCII code point in an identifier. The corpus uses a
[narrower set](https://www.w3.org/TR/css-syntax-3/#non-ascii-ident-code-point).
Three cases keep the WordPress expectations:

- `tests/ident/0007` and `tests/ident/0008` treat `-§` and `-×` as single
  identifiers. The corpus treats the hyphen and the following U+00A7 or
  U+00D7 as separate delimiters.
- In `tests/fuzz/b69ece36-057f-4450-9423-a1661787bce6`, U+F1C7 continues
  the identifier. The corpus treats it as a delimiter between identifiers.

## Updating

Read the `testCorpus` object in the package's `index.cjs`, apply the transform
above and preserve the three identifier differences. Update the version and
manifest link, then run `vendor/bin/phpunit --group css-api`.
