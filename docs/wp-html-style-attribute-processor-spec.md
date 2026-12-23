# WP_HTML_Style_Attribute_Processor Specification

## Purpose

`WP_HTML_Style_Attribute_Processor` inspects and modifies decoded CSS text from an
HTML `style` attribute. Its input is the declaration-list contents of the
attribute, excluding HTML attribute syntax, entity decoding, and any surrounding
declaration-block braces.

The processor preserves the CSS declaration-list model. Duplicate declarations
remain distinct. Text CSS ignores is skipped by the cursor, kept when nothing is
edited, and left out of the output after an edit.

The processor's north star is:

1. preserve CSS structure;
2. preserve user intent;
3. preserve the semantic CSS value of any existing declaration it rewrites;
4. make minimal edits when doing so does not compromise the first three goals.

## Construction

Creation uses the public constructor:

```php
new WP_HTML_Style_Attribute_Processor( $decoded_css_text )
```

The constructor accepts a string, `true` or `null`, the values
`WP_HTML_Tag_Processor::get_attribute( 'style' )` returns. `true` (an attribute
with no value) and `null` (a missing attribute) give an empty style. Any other
type throws a `TypeError`. The implementation must remain compatible with
WordPress' supported PHP versions, so the runtime signature uses PHPDoc and
explicit validation instead of a union type.

Creating a processor does not scan the style text. `next_declaration()` reads
tokens forward from where the previous call stopped.

## Memory

Memory does not grow with the length of the style, except for the output and
the edits the caller makes. The processor keeps:

- the current declaration's offsets and, after an edit, its text;
- the closing characters of the blocks open in the current declaration, one
  byte per block;
- after the first edit, the output written so far;
- the appended declarations.

Each declaration starts between declarations with no block open, so reading
the next one needs nothing from the ones before it. An edit is checked on its
own text, so it needs nothing from the rest of the style either.

## Declaration Model

The processor models each CSS declaration as:

```text
property-name: component-value-list !important?
```

The current declaration's data consists of:

- decoded property name;
- byte offsets of the name, the value, the priority and the end of the text;
- the closing characters CSS adds at the end of the style, when the
  declaration ends there.

`!important` is not part of the value, including for custom properties.

## Public API

Initial public methods:

```php
public function __construct( $decoded_css_text );
public function next_declaration( ?string $property_name = null ): bool;
public function get_property_name(): ?string;
public function is_important(): ?bool;
public function get_value_tokens(): ?Generator;
public function get_value(): ?string;
public function serialize_declaration(): ?string;
public function set_value( string $value, ?bool $important = null ): bool;
public function set_important( bool $important ): bool;
public function remove_declaration(): bool;
public function append_declaration( string $property_name, string $value, bool $important = false ): bool;
public function get_updated_style(): string;
public function get_last_error(): ?string;
```

The processor exposes a declaration value as tokens, through
`get_value_tokens()`, and as the text `serialize_declaration()` writes for it,
through `get_value()`. No method returns the value's source text: there is no
`get_raw_value()`. Consumers that check or re-serialize values need tokens; a
string would be re-tokenized by every consumer.

Bookmarks, seek, and rewind are out of scope. Callers that need to rescan should
construct a new processor from the updated style text.

## Cursor Semantics

`next_declaration()` advances a forward-only cursor over CSS declarations.

All current-declaration getters return `null` when the cursor is not positioned
on a valid declaration. This includes `is_important()`, `get_value_tokens()` and
`get_value()`.

After `remove_declaration()` succeeds, the cursor becomes invalid until
`next_declaration()` advances it. A second removal on the same invalid cursor
returns `false`.

After `set_value()` or `set_important()` succeeds without removing the
declaration, the cursor remains on the same logical declaration.

`append_declaration()` does not move the cursor, and the cursor never visits
appended declarations: a `next_declaration()` loop that appends ends at the end
of the style passed to the constructor. A new processor over `get_updated_style()` reads them.

After `set_value()` or `set_important()`, the getters read the edited
declaration.

Every call takes time in proportion to the text it reads or writes, so editing
every declaration of a style takes time in proportion to its length.

## Property Names

All public property-name arguments are decoded/plaintext CSS property names, not
CSS-escaped identifier source.

Ordinary properties match ASCII case-insensitively. Custom properties match
exactly because casing is semantic.

`get_property_name()` exposes CSS semantics:

- ordinary property names are returned lowercase;
- custom property names preserve exact decoded casing.

Edits and appends write the property name as `get_property_name()` returns it,
escaped as an identifier: ordinary properties lowercase, custom properties with
their exact casing.

Appended property names must be valid plaintext CSS property names. The processor
does not escape arbitrary strings into identifiers. Custom properties follow the
same validity rule with the required `--` prefix.

## Value Tokens

`get_value_tokens()` returns a generator that yields the current declaration's
value as `WP_CSS_Token` objects, one at a time, or `null` when the cursor is not
on a declaration. A token's getters give its type (a `WP_CSS_Token_Processor`
`TOKEN_*` constant), type flag, decoded value, decoded dimension unit, byte
offset and byte length in the style text. `is_complete_token()` reports whether
the input supplied the closing delimiter, if required, and every escape
finished.

The generator yields the value only. Leading and trailing whitespace and
comments and the `!important` priority are excluded; whitespace and comments
between value tokens are included. A declaration with no value tokens, such as
`color:;`, yields nothing.

The generator tokenizes the value's byte range with a `WP_CSS_Token_Processor`
range processor and creates each token when it reaches it, so reading a value
keeps one token in memory, not one per token of the value. A caller that reads
the tokens more than once collects them with `iterator_to_array()`.

Offsets index the text the tokens were read from: the text passed to the
constructor, or, after `set_value()` or `set_important()`, the edited
declaration's own text, which starts at offset 0. The generator reads the text
the current declaration has when `get_value_tokens()` is called. A mutation made
after the call does not change what the generator yields, even when the
generator has not been read. To read the value after a mutation, call
`get_value_tokens()` again.

The range processor preserves the context after the last value token.
For example, a backslash before a newline is a complete delimiter token.
If the slice ends at that backslash and is tokenized on its own, the
backslash starts an unfinished escape instead.

Two alternatives were considered. Returning the `WP_CSS_Token_Processor` range
processor would expose a tokenizer instance; the processor exposes none. A raw
string would be re-tokenized by every consumer.

## Serializing A Declaration

`serialize_declaration()` writes the current declaration from its parsed parts,
or returns `null` when the cursor is not on a declaration. The property name is
escaped as an identifier. The value is written from its tokens with
`WP_CSS_Token_Serializer::serialize()`: comments are dropped, each whitespace run
becomes one space, and blocks left open at the end of the style are closed. The
result is `name: value;` or `name: value !important;`, and CSS reads it as the same
declaration.

`get_value()` returns the `value` part of that text, or `null` when the cursor is
not on a declaration. The `!important` priority is not part of it, and it is an
empty string when the declaration has no value tokens.

This is the public way to write CSS from a parsed declaration. Token lists are
not a public unit for writing CSS: `WP_CSS_Token_Serializer` is internal.

## Value Validation

Mutation inputs accept CSS declaration values, not declaration-list text.

The supplied value must fit safely in both of these declaration slots, depending
on the property being changed:

```css
foo: <value>;
--foo: <value>;
```

Validation checks structure and CSS syntax safety, not property-specific browser
support. The processor should not maintain a browser-style matrix of supported
properties and value grammars.

Values must be complete and self-contained. Reject inputs that:

- are empty after CSS whitespace trimming;
- contain top-level declaration separators such as semicolons;
- contain a top-level `!important`, because priority is a separate argument;
- contain bad strings or bad URLs;
- contain unmatched delimiters or constructs that are valid only because CSS
  closes them at EOF;
- cannot be proven to occupy only the declaration value slot.

Nested semicolons and `!important` text inside balanced blocks, functions,
strings, or URLs are allowed when the tokenizer and parser say they are part of
the value.

## Importance

`set_value( $value, null )` preserves the existing important flag.
`set_value( $value, true )` sets it.
`set_value( $value, false )` clears it.

`append_declaration()` receives importance as a separate boolean and rejects a
top-level `!important` in `$value`.

`set_important()` changes only declaration priority.

Clearing importance ends the declaration after its value. Setting it writes
` !important` before the declaration's final `;`. `set_important()` on a
declaration always succeeds: the text before the inserted ` !important` or `;`
ends in a token that the next character does not extend, because text left
open at the end of the style is closed first, a token that ends in an escape at
the end of the style is written from its tokens, and a value that ends in a `\`
delim keeps the newline after the `\`.

## Mutation Atomicity And Verification

Invalid or inapplicable mutations return `false` without `_doing_it_wrong()`.

Failed mutations are atomic: style text, cursor state, and previous successful
edits are preserved.

A mutation returning `true` guarantees that `get_updated_style()` includes it.

Every successful mutation must preserve the expected declaration-list structure.
`set_value()` must not let an input value merge, split, hide, or otherwise change
declarations beyond the intended current declaration.

An edit is checked on its own text: that text must parse as exactly one
declaration that ends at its own final `;`, with no block left open and no bad
string or bad URL, and with the expected name, priority and value. Its first
token is the name and its last is the `;`, so no token joins one on either side.

Multiple mutations to the same logical declaration collapse to the final
intended state. Mutations to different declarations in one pass are allowed when
each mutation can be independently verified against the updated declaration
list.

## Formatting And Normalization

Without edits, `get_updated_style()` returns the style unchanged.

After any edit, it returns a CSSOM declaration block: the declarations CSS
keeps, each ending in `;`, separated by one space. Text CSS ignores, and
comments and whitespace between declarations, are left out. A style with every
declaration removed gives `''`. A declaration that was not edited keeps its
text from the start of its name to the end of its value or priority, comments
and spelling included.

`set_value()` and `append_declaration()` write a declaration as
`serialize_declaration()` does: `name: value;` or `name: value !important;`, with
the name escaped as an identifier and the value written from its tokens. Comments
and whitespace before and after a supplied value are removed, comments inside it
are dropped, and each whitespace run inside it becomes one space. Nothing is
copied from the supplied text.

`set_value()` rewrites the whole current declaration.

## Invalid Fragments

Declaration discovery follows CSS semantics. If CSS would ignore text as a
declaration in a style attribute declaration-list context, the processor does
not expose it as a declaration. That includes a declaration whose value, apart
from its priority, contains:

- a bad string or a bad URL;
- a closing `)`, `]`, or `}` that does not match the innermost open block;
- a top-level `!`;
- a top-level `{}` block alongside other tokens, unless the property is a custom
  property.

Blocks and functions left open at EOF are closed by CSS, so a value ending
inside one is exposed.

Splitting follows CSS Style Attributes and the published CSS Syntax Level 3
"parse a list of declarations": a stray `}` is an invalid token, and the
invalid declaration runs to the next top-level semicolon. The CSS Syntax editor's
draft ends parsing at a top-level `}` instead; browsers and web-platform-tests do
not, and csswg-drafts#11113 tracks the conflict.

Ignored text is kept when nothing is edited and left out after an edit.

## End Of Input

CSS closes a string, comment, URL or block left open at the end of the style.
After an edit, the output adds the closing characters, so a declaration that
ends there reads the same when text follows it. Text inside an open block,
whitespace included, is kept before the closers.

```css
--a: f(x /* c
```

Appending `e: f` gives:

```css
--a: f(x /* c*/); e: f;
```

An unfinished escape at the end of a string is dropped. In an identifier,
at-keyword, hash, dimension or URL, an unfinished escape represents U+FFFD.
The processor writes the declaration from its tokens so that the backslash
doesn't escape the next character it appends.

`append_declaration()` succeeds whenever the appended declaration is valid and
the style stays within the nesting limit. The values `set_value()` and
`append_declaration()` receive must be self-contained and are not closed this
way.

## Nesting Limit

The processor reads at most `MAX_NESTING_DEPTH` (10,000) blocks open at once,
wherever CSS opens them: values, dropped values, at-rules and ignored text.
When `next_declaration()` or `get_updated_style()` reads text that opens more,
the processor stops, as `WP_HTML_Processor` stops on markup it does not
support:

- `get_last_error()` returns `ERROR_EXCEEDED_MAX_NESTING_DEPTH`.
- `next_declaration()` returns `false`, then and on every later call. The
  getters return `null`.
- `set_value()`, `set_important()`, `remove_declaration()` and
  `append_declaration()` return `false`.
- Without edits, `get_updated_style()` returns the style unchanged.
- After an edit, `get_updated_style()` returns the updated style up to the
  declaration, at-rule or ignored text the processor stopped in, then the
  style from the start of that text, unchanged. That text can contain
  declarations the processor never read.

```css
a: b; width: ((((…; c: d
```

Setting `a` to `x` gives:

```css
a: x; width: ((((…; c: d
```

When the style after the cursor is longer than `MAX_NESTING_DEPTH` bytes, the
first `append_declaration()` reads it to its end, keeping no tokens. A shorter
text is not read, since each block it opens takes at least one byte. When the
text opens more than `MAX_NESTING_DEPTH` blocks, the append and every later one
return `false` and append nothing; the processor stops when the cursor or
`get_updated_style()` reaches the text. An append that returns `true` is in the
output.

A consumer that must not pass on text the processor did not read checks
`get_last_error()` after `get_updated_style()`.

A value passed to `set_value()` or `append_declaration()` may open at most
`MAX_NESTING_DEPTH` blocks.

## Test Requirements

Tests should cover:

- construction, including `true`, `null` and other non-string input;
- decoded string input boundary;
- declaration traversal, duplicate preservation, and property-name matching;
- getter `null` behavior off-cursor;
- value token view: `null` off-cursor, trivia and priority exclusion, offsets
  into the text the tokens were read from, and the re-tokenization invariant;
- `set_value()` priority preservation, setting, clearing, and empty-value
  rejection;
- `set_important()` setting, clearing, cursor behavior, and values that end
  in a `\` or in text left open at the end of the style;
- rejection of unsafe values and property names with atomic failure;
- append behavior, duplicate appends, a cursor that never visits appended
  declarations, and empty-value rejection;
- closing text left open at the end of the style, including a final `\`;
- the nesting limit: reading at the limit, stopping past it, edits before the
  stop kept with the rest of the style copied, and appends refused when the
  rest of the style passes the limit;
- the declaration-block output after an edit, and the unchanged style without
  one;
- invalid fragments, comments, adjacent declarations, and removal ranges;
- peak memory that does not grow with the number of declarations;
- preservation of authored spelling where required;
- integration with `WP_HTML_Tag_Processor::set_attribute()` after callers supply
  decoded string input.
