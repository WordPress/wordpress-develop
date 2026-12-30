<?php
/**
 * CSS API: WP_CSS_Token_Processor class
 *
 * @package WordPress
 * @subpackage CSS-API
 * @since 7.3.0
 */

/**
 * Tokenizes CSS according to the CSS Syntax Level 3 specification.
 *
 * Each call to next_token() advances to the next token. Read its type,
 * byte offset and byte length with get_token_type(), get_token_start()
 * and get_token_length(). None of these calls creates a WP_CSS_Token.
 *
 * Call get_token() for the token object. Use WP_CSS_Token::get_value()
 * to read its decoded value and WP_CSS_Token::is_complete_token() to
 * check whether the input ended before the token was complete.
 *
 * ## Design choices
 *
 * ### On-the-fly normalization
 *
 * CSS Syntax defines how to preprocess the input stream.
 *
 * > Replace any U+000D CARRIAGE RETURN (CR) code points, U+000C FORM FEED (FF)
 * > code points, or pairs of U+000D CARRIAGE RETURN (CR) followed by U+000A LINE
 * > FEED (LF) in input by a single U+000A LINE FEED (LF) code point.
 * > Replace any U+0000 NULL or surrogate code points in input with U+FFFD REPLACEMENT
 * > CHARACTER (�).
 *
 * This processor delays normalization as much as possible. That keeps the raw byte
 * positions intact for accurate rewrites; WP_CSS_Token::get_value() normalizes and
 * decodes a token's value when it is asked for.
 * For example, `url(a<NUL>b)` is a URL token whose value is `a�b`, where `<NUL>`
 * means one zero byte in the source. That byte stays in the raw token, so later
 * edits still use byte offsets from the original input.
 *
 * ### No EOF token
 *
 * CSS Syntax §5.3 defines the EOF token.
 *
 * > An `<eof-token>` is a conceptual token,
 * > not actually produced by the tokenizer,
 * > used to indicate that the token stream has been exhausted.
 *
 * This processor signals the end of the input or range by returning
 * `false` from next_token(). It never exposes an EOF token.
 *
 * ### UTF-8 handling
 *
 * Only UTF-8 strings are supported. Invalid sequences are replaced with U+FFFD (�)
 * by the maximal subpart rule of the Unicode Standard, section 3.9.6, U+FFFD
 * Substitution of Maximal Subparts.
 *
 * ## Usage
 *
 * Basic iteration:
 *
 * ```php interactive
 * $processor = WP_CSS_Token_Processor::create( 'width: 10px;' );
 * while ( $processor->next_token() ) {
 *     echo $processor->get_token_type() . "\n";
 * }
 * // Outputs:
 * // ident-token
 * // colon-token
 * // whitespace-token
 * // dimension-token
 * // semicolon-token
 * ```
 *
 * Gathering diagnostics with byte offsets:
 *
 * ```php interactive
 * $css       = "color: red;\ncolor: \"re\nd\";";
 * $processor = WP_CSS_Token_Processor::create( $css );
 * while ( $processor->next_token() ) {
 *     if ( WP_CSS_Token_Processor::TOKEN_BAD_STRING === $processor->get_token_type() ) {
 *         echo "Bad string at byte {$processor->get_token_start()}, {$processor->get_token_length()} bytes long.\n";
 *     }
 * }
 * // Outputs: Bad string at byte 19, 3 bytes long.
 * ```
 *
 * Replacing a token in the original CSS:
 *
 * ```php interactive
 * $css       = 'border: 1px solid#fff';
 * $processor = WP_CSS_Token_Processor::create( $css );
 * while ( $processor->next_token() ) {
 *     if ( WP_CSS_Token_Processor::TOKEN_HASH === $processor->get_token_type() ) {
 *         $start  = $processor->get_token_start();
 *         $length = $processor->get_token_length();
 *         echo substr( $css, $start, $length ) . "\n";
 *         echo substr_replace( $css, ' red', $start, $length );
 *         break;
 *     }
 * }
 * // Outputs:
 * // #fff
 * // border: 1px solid red
 * ```
 *
 * Without the space before `red`, the tokenizer would read `solidred`
 * as one identifier. Where whitespace would change the meaning, use
 * an empty CSS comment to separate tokens.
 *
 * @since 7.3.0
 *
 * @link https://www.w3.org/TR/css-syntax-3/#input-preprocessing
 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
 * @link https://www.w3.org/TR/css-syntax-3/#typedef-eof-token
 * @link https://www.unicode.org/versions/Unicode18.0.0/core-spec/chapter-3/#G66453
 */
final class WP_CSS_Token_Processor {
	/**
	 * A run of whitespace, such as a space followed by a tab.
	 *
	 * > Consume as much whitespace as possible. Return a `<whitespace-token>`.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-whitespace-token
	 */
	public const TOKEN_WHITESPACE = 'whitespace-token';

	/**
	 * Comment tokens, which open with `/` `*` and close with `*` `/`.
	 *
	 * The specification's tokenizer produces no comment tokens. This processor
	 * does, so callers can locate comments in the source. CSS Syntax §9
	 * permits this.
	 *
	 * > Implementations may preserve the contents of comments and their location in the token stream.
	 * > If they do, this preserved information must have no effect on the parsing step.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#serialization
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-comment
	 */
	public const TOKEN_COMMENT = 'comment';

	/**
	 * String tokens, such as `"hello"` and `'world'`.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_BAD_STRING
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-string-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-string-token
	 */
	public const TOKEN_STRING = 'string-token';

	/**
	 * BAD-STRING tokens occur when a string contains an unescaped newline.
	 *
	 * These are valid strings; the last contains an escaped newline:
	 *
	 *     "hello" 'world' "line1\Aline2"
	 *
	 * This string produces a bad-string token, because a literal newline ends it:
	 *
	 *     "hello
	 *     world"
	 *
	 * The newline starts the next token. A string that reaches the end of
	 * the input without a closing quote remains a string token.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_STRING
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-bad-string-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-string-token
	 */
	public const TOKEN_BAD_STRING = 'bad-string-token';

	/**
	 * Hash tokens, such as `#fff` and `#header`.
	 *
	 * The type flag is "id" if the text after `#` would start an identifier.
	 * Otherwise the flag is "unrestricted".
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::FLAG_HASH_ID
	 * @see WP_CSS_Token_Processor::FLAG_HASH_UNRESTRICTED
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-hash-token
	 */
	public const TOKEN_HASH = 'hash-token';

	/**
	 * Type flag of a hash token whose name would start an identifier, such as `#header`.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_HASH
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
	 */
	public const FLAG_HASH_ID = 'id';

	/**
	 * Type flag of a hash token whose name would not start an identifier, such as `#123`.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_HASH
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
	 */
	public const FLAG_HASH_UNRESTRICTED = 'unrestricted';

	/**
	 * Type flag of a number or dimension written as an integer, such as `12` or `-3px`.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_NUMBER
	 * @see WP_CSS_Token_Processor::TOKEN_DIMENSION
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-number
	 */
	public const FLAG_NUMBER_INTEGER = 'integer';

	/**
	 * Type flag of a number or dimension written with a decimal point or exponent, such as `12.0` or `1e2px`.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_NUMBER
	 * @see WP_CSS_Token_Processor::TOKEN_DIMENSION
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-number
	 */
	public const FLAG_NUMBER_NUMBER = 'number';

	/**
	 * A single delimiter, such as `+` in `a + b`.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-delim-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
	 */
	public const TOKEN_DELIM = 'delim-token';

	/**
	 * A number without a unit or percent sign, such as `-1.5` or `2e3`.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token::get_flag()
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-number-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-numeric-token
	 */
	public const TOKEN_NUMBER = 'number-token';

	/**
	 * A number followed by a percent sign, such as `50%`.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-percentage-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-numeric-token
	 */
	public const TOKEN_PERCENTAGE = 'percentage-token';

	/**
	 * A number immediately followed by an identifier, such as `12px`.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token::get_flag()
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-dimension-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-numeric-token
	 */
	public const TOKEN_DIMENSION = 'dimension-token';

	/**
	 * An at-sign followed by an identifier, such as `@media`.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-at-keyword-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
	 */
	public const TOKEN_AT_KEYWORD = 'at-keyword-token';

	/**
	 * A colon (`:`).
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-colon-token
	 */
	public const TOKEN_COLON = 'colon-token';

	/**
	 * A semicolon (`;`).
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-semicolon-token
	 */
	public const TOKEN_SEMICOLON = 'semicolon-token';

	/**
	 * A comma (`,`).
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-comma-token
	 */
	public const TOKEN_COMMA = 'comma-token';

	/**
	 * A standalone opening parenthesis (`(`).
	 *
	 * In `calc((1px + 2px) * 2)`, the first `(` belongs to the function
	 * token `calc(`. The second `(` is a token on its own.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokendef-open-paren
	 */
	public const TOKEN_LEFT_PAREN = '(-token';

	/**
	 * A closing parenthesis (`)`).
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokendef-close-paren
	 */
	public const TOKEN_RIGHT_PAREN = ')-token';

	/**
	 * An opening square bracket (`[`).
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokendef-open-square
	 */
	public const TOKEN_LEFT_BRACKET = '[-token';

	/**
	 * A closing square bracket (`]`).
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokendef-close-square
	 */
	public const TOKEN_RIGHT_BRACKET = ']-token';

	/**
	 * An opening brace (`{`).
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokendef-open-curly
	 */
	public const TOKEN_LEFT_BRACE = '{-token';

	/**
	 * A closing brace (`}`).
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokendef-close-curly
	 */
	public const TOKEN_RIGHT_BRACE = '}-token';

	/**
	 * A function name and its opening parenthesis, such as `calc(`.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token::get_value() For comparing the decoded function name.
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-function-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-ident-like-token
	 */
	public const TOKEN_FUNCTION = 'function-token';

	/**
	 * URL tokens represent unquoted URLs in url() notation.
	 *
	 * For example, `url(image.jpg)` is a URL token.
	 *
	 * A quoted URL such as `url("image.jpg")` produces a function token,
	 * a string token and a closing parenthesis token.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_BAD_URL
	 * @see WP_CSS_Token_Processor::TOKEN_FUNCTION
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-url-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-ident-like-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-url-token
	 */
	public const TOKEN_URL = 'url-token';

	/**
	 * BAD-URL tokens occur when a URL contains invalid characters.
	 *
	 * Invalid characters include quotes (`"`), apostrophes (`'`) and opening
	 * parentheses (`(`), as in `url(image(.jpg)` or `url(image".jpg)`.
	 *
	 * The processor consumes the rest of the URL through the first
	 * unescaped `)` or the end of the input.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_URL
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-bad-url-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-remnants-of-bad-url
	 */
	public const TOKEN_BAD_URL = 'bad-url-token';

	/**
	 * Identifier tokens, such as `color`, `margin-top`, `red`,
	 * `inherit`, `--my-var`, `\x-escaped`, `über` (Unicode), etc.
	 *
	 * An identifier can contain escapes. The processor accepts every
	 * non-ASCII code point in an identifier, as CSS Syntax specified
	 * in 2021. The current definition allows a smaller set.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-ident-token
	 * @link https://www.w3.org/TR/2021/CRD-css-syntax-3-20211224/#ident-start-code-point
	 * @link https://www.w3.org/TR/css-syntax-3/#non-ascii-ident-code-point
	 */
	public const TOKEN_IDENT = 'ident-token';

	/**
	 * CDC (Comment Delimiter Close) token: `-->`
	 *
	 * Legacy token from when CSS was embedded in HTML `<style>` tags
	 * and needed to be hidden from old browsers using HTML comments:
	 *
	 *     <style>
	 *     <!--
	 *     body { color: red; }
	 *     -->
	 *     </style>
	 *
	 * CSS Syntax discards CDO and CDC tokens at the top level of a stylesheet.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_CDO
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-cdc-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-stylesheet-contents
	 */
	public const TOKEN_CDC = 'CDC-token';

	/**
	 * CDO (Comment Delimiter Open) token: `<!--`
	 *
	 * Legacy token from when CSS was embedded in HTML `<style>` tags.
	 * TOKEN_CDC describes the HTML comment compatibility.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Processor::TOKEN_CDC
	 * @link https://www.w3.org/TR/css-syntax-3/#typedef-cdo-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-stylesheet-contents
	 */
	public const TOKEN_CDO = 'CDO-token';

	/**
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string
	 */
	private $css;

	/**
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int
	 */
	private $length = 0;

	/**
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int
	 */
	private $at = 0;

	/**
	 * Byte offset of the first token in the processor's range.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @var int
	 */
	private $range_start = 0;

	/**
	 * Byte offset at which the processor's range ends.
	 *
	 * The processor produces no token that starts at or after this offset.
	 * A token that starts before it is produced whole, even when it ends
	 * after it.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @var int
	 */
	private $range_end = 0;

	/**
	 * The type of the current token. One of the self::TOKEN_* constants.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null
	 * @phpstan-var self::TOKEN_*|null
	 */
	private $token_type = null;

	/**
	 * The type flag for the current token, if any.
	 *
	 * Hash tokens carry an "id" or "unrestricted" flag. Per CSS Syntax Level 3,
	 * `<number-token>` and `<dimension-token>` have a type flag indicating whether
	 * the number was written as an integer or a number (with decimal point or
	 * exponent). `<percentage-token>` does not have a type flag.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-number
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null
	 * @phpstan-var self::FLAG_*|null
	 */
	private $token_type_flag = null;

	/**
	 * The byte offset at which the current token starts.
	 *
	 * Example:
	 *
	 *     background: url( a.png );
	 *                 ↑
	 *     The url token starts at byte 12.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $token_starts_at = null;

	/**
	 * The byte length of the current token.
	 *
	 * Example:
	 *
	 *     background: url( a.png );
	 *                 ╰────┬─────╯
	 *     The url token is 12 bytes long.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $token_length = null;

	/**
	 * The byte offset at which the value of the current token starts.
	 *
	 * It is used for string, url and comment tokens. The value of a string
	 * token excludes its quotes; the value of a url token excludes `url(`, `)`
	 * and the whitespace inside them; the value of a comment excludes its
	 * delimiters. For example:
	 *
	 *     background: url( a.png );
	 *                      ↑
	 *     The url value starts at byte 17.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $token_value_starts_at = null;

	/**
	 * The byte length of the value of the current token.
	 *
	 * It is used for string, url and comment tokens. For example:
	 *
	 *     background: url( a.png );
	 *                      ╰─┬─╯
	 *     The url value is 5 bytes long.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $token_value_length = null;

	/**
	 * The current token, created on the first call to get_token().
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var WP_CSS_Token|null
	 */
	private $token = null;

	/**
	 * The unit of the current token, e.g. "px", "em", "deg", etc.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null
	 */
	private $token_unit = null;

	/**
	 * Whether the current token ended at its closing delimiter.
	 *
	 * Comment, string, url and bad-url tokens end at `*` `/`, the matching
	 * quote or `)`. If the input ends first, the tokenizer emits the token
	 * with this flag set to false. Other token types have no closing delimiter.
	 *
	 *     color: "red
	 *            ╰─┬╯
	 *     The string token is not terminated: the input ends before the closing quote.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var bool
	 */
	private $token_is_terminated = true;

	/**
	 * Constructor.
	 *
	 * Use create() or create_range_processor() to create a processor.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @see WP_CSS_Token_Processor::create()
	 * @see WP_CSS_Token_Processor::create_range_processor()
	 *
	 * @param string $css CSS source to tokenize.
	 */
	private function __construct( string $css ) {
		$this->css       = $css;
		$this->length    = strlen( $css );
		$this->range_end = $this->length;
	}

	/**
	 * Creates a processor over a string of CSS.
	 *
	 * Pass decoded CSS text in UTF-8. When WP_HTML_Tag_Processor::get_attribute( 'style' )
	 * returns a string, pass it directly. The Tag Processor has already
	 * decoded HTML character references. Leave CSS escapes intact.
	 *
	 * When decoding a stylesheet, remove any leading byte order mark.
	 * In the CSS text, U+FEFF can be part of an identifier.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $processor = WP_CSS_Token_Processor::create( 'width: 10px;' );
	 * $processor->next_token();
	 * echo $processor->get_token_type();
	 * // Outputs: ident-token
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#input-byte-stream
	 *
	 * @param string $css CSS source to tokenize.
	 * @return self The created processor.
	 */
	public static function create( string $css ): self {
		return new self( $css );
	}

	/**
	 * Creates a processor over a byte range of this processor's CSS.
	 *
	 * The new processor reads the same string as this one. Token offsets
	 * index the whole string. The range must lie inside this processor's
	 * range. A processor from create() has the whole string as its range.
	 *
	 * The same bytes tokenized as a string of their own can differ. A `\`
	 * followed by a newline is a delim token, but a `\` at the end of the
	 * input starts an escape:
	 *
	 * ```php interactive
	 * $css       = "--x: a\\\n;";
	 * $processor = WP_CSS_Token_Processor::create( $css );
	 *
	 * // The range covers the bytes `a\`.
	 * $value = $processor->create_range_processor( 5, 2 );
	 * while ( $value->next_token() ) {
	 *     echo $value->get_token_type() . ' at byte ' . $value->get_token_start() . "\n";
	 * }
	 * // Outputs:
	 * // ident-token at byte 5
	 * // delim-token at byte 6
	 *
	 * $alone = WP_CSS_Token_Processor::create( substr( $css, 5, 2 ) );
	 * while ( $alone->next_token() ) {
	 *     echo $alone->get_token_type() . ' at byte ' . $alone->get_token_start() . "\n";
	 * }
	 * // Outputs:
	 * // ident-token at byte 0
	 * ```
	 *
	 * A range of whole component values returns the tokens that start there
	 * when the original string is tokenized. In `f(x)`, both `f(x)` and `x`
	 * are whole component values.
	 *
	 * If a range within the byte bounds breaks these rules, its tokens are
	 * unspecified. Iteration still ends. Each token starts within the range
	 * and ends at or before the end of the string.
	 *
	 * Two ranges that split component values:
	 *
	 *     content: "a;b"; color: red;
	 *                ╰┬╯
	 *     Starts inside the string `"a;b"`. The range reads `;` as a
	 *     semicolon, and its `"` opens a new string through the end of
	 *     the input.
	 *
	 *     width: calc( 1px + 2px );
	 *            ╰───┬───╯
	 *     Ends inside `calc()`. The range includes the function token
	 *     and omits its closing `)`.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#component-value
	 *
	 * @since 7.3.0
	 *
	 * @param int $start  Byte offset where the range begins.
	 * @param int $length Byte length of the range.
	 * @return self|null The created processor, or null when the range is not
	 *                     inside this processor's range.
	 */
	public function create_range_processor( int $start, int $length ): ?self {
		if ( $start < $this->range_start || $length < 0 || $length > $this->range_end - $start ) {
			_doing_it_wrong(
				__METHOD__,
				'The range must lie inside the CSS string and inside the range of the processor that creates it.',
				'7.3.0'
			);
			return null;
		}

		$processor              = new self( $this->css );
		$processor->at          = $start;
		$processor->range_start = $start;
		$processor->range_end   = $start + $length;
		return $processor;
	}

	/**
	 * Moves to the next token in the CSS stream.
	 *
	 * Implements the main tokenization loop, consuming the next token from the input stream.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether a token was found.
	 *
	 * @phpstan-impure
	 */
	public function next_token(): bool {
		$this->after_token();

		// Stop at a token that starts at or after the end of the range.
		if ( $this->at >= $this->range_end ) {
			return false;
		}

		/*
		 * CSS comments. The specification does not produce comment tokens; this
		 * processor does.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#consume-comment
		 */
		if (
			$this->at + 1 < $this->length &&
			'/' === $this->css[ $this->at ] &&
			'*' === $this->css[ $this->at + 1 ]
		) {
			$this->token_type            = self::TOKEN_COMMENT;
			$this->token_starts_at       = $this->at;
			$this->token_value_starts_at = $this->at + 2;

			$end = strpos( $this->css, '*/', $this->at + 2 );
			if ( false === $end ) {
				// The comment runs to the end of the input.
				$this->token_is_terminated = false;
				$this->at                  = $this->length;
				$value_ends_at             = $this->length;
			} else {
				$this->at      = $end + 2;
				$value_ends_at = $end;
			}
			$this->token_length       = $this->at - $this->token_starts_at;
			$this->token_value_length = $value_ends_at - $this->token_value_starts_at;
			return true;
		}

		/*
		 * Whitespace tokens.
		 *
		 * The spec defines U+000A LINE FEED, U+0009 CHARACTER TABULATION, and U+0020 SPACE as whitespace.
		 * In addition, U+000D CARRIAGE RETURN and U+000C FORM FEED are handled here, which the preprocessing
		 * phase would convert to U+000A LINE FEED.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#newline
		 * @link https://www.w3.org/TR/css-syntax-3/#whitespace
		 */
		$whitespace_length = strspn( $this->css, "\t\n\f\r ", $this->at );
		if ( $whitespace_length > 0 ) {
			$this->token_type      = self::TOKEN_WHITESPACE;
			$this->token_length    = $whitespace_length;
			$this->token_starts_at = $this->at;
			$this->at             += $whitespace_length;
			return true;
		}

		/*
		 * String tokens with either " or ' as delimiters.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#consume-string-token
		 */
		if ( '"' === $this->css[ $this->at ] || "'" === $this->css[ $this->at ] ) {
			return $this->consume_string();
		}

		$char                  = $this->css[ $this->at ];
		$this->token_starts_at = $this->at;

		/*
		 * U+0023 NUMBER SIGN (#)
		 *
		 * A hash token is created when # is followed by an ident code point or valid escape.
		 * This is commonly used for hex colors (#fff) or ID selectors (#header).
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
		 */
		if ( '#' === $char ) {
			if ( $this->at + 1 < $this->length ) {
				if (
					$this->consume_ident_codepoint( $this->at + 1 ) > 0 ||
					// The next two input code points are a valid escape.
					self::is_valid_escape( $this->css, $this->at + 1 )
				) {
					// Create a <hash-token>.
					++$this->at;

					// > If the next 3 input code points would start an ident sequence,
					// > set the <hash-token>'s type flag to "id".
					$this->token_type_flag = $this->check_if_3_code_points_start_an_ident_sequence( $this->at )
						? self::FLAG_HASH_ID
						: self::FLAG_HASH_UNRESTRICTED;

					// Consume an ident sequence, and set the <hash-token>'s value to the returned string.
					$this->consume_ident_sequence();
					$this->token_type   = self::TOKEN_HASH;
					$this->token_length = $this->at - $this->token_starts_at;
					return true;
				}
			}
			// Otherwise, return a <delim-token> with its value set to the current input code point.
			++$this->at;
			$this->token_type   = self::TOKEN_DELIM;
			$this->token_length = 1;
			return true;
		}

		/*
		 * Simple single-byte tokens
		 *
		 * These characters form their own tokens when encountered.
		 * Note: ( tokens here are not function tokens - those are handled
		 * in consume_ident_like() when ( follows an identifier.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
		 */
		$simple = array(
			'(' => self::TOKEN_LEFT_PAREN,
			')' => self::TOKEN_RIGHT_PAREN,
			',' => self::TOKEN_COMMA,
			':' => self::TOKEN_COLON,
			';' => self::TOKEN_SEMICOLON,
			'[' => self::TOKEN_LEFT_BRACKET,
			']' => self::TOKEN_RIGHT_BRACKET,
			'{' => self::TOKEN_LEFT_BRACE,
			'}' => self::TOKEN_RIGHT_BRACE,
		);
		if ( isset( $simple[ $char ] ) ) {
			++$this->at;
			$this->token_type   = $simple[ $char ];
			$this->token_length = 1;
			return true;
		}

		/*
		 * U+0040 COMMERCIAL AT (@)
		 *
		 * An at-keyword is @ followed by an identifier, used for at-rules like
		 * @media, @import, @keyframes, etc.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#consume-token
		 */
		if ( '@' === $char ) {
			++$this->at;
			// If the next 3 input code points after the @ would start an ident sequence,
			// consume an ident sequence, create an <at-keyword-token> with its value set to the returned value,
			// and return it.
			if ( $this->check_if_3_code_points_start_an_ident_sequence( $this->at ) ) {
				$this->consume_ident_sequence();
				$this->token_type   = self::TOKEN_AT_KEYWORD;
				$this->token_length = $this->at - $this->token_starts_at;
				return true;
			} else {
				// Otherwise, return a <delim-token> with its value set to the current input code point.
				$this->token_type   = self::TOKEN_DELIM;
				$this->token_length = 1;
				return true;
			}
		}

		/*
		 * Numbers start with digits, the plus sign, minus sign, and decimal point.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#starts-with-a-number
		 */
		if ( $this->would_next_3_code_points_start_a_number() ) {
			return $this->consume_numeric();
		}

		/*
		 * U+002D HYPHEN-MINUS (-)
		 */
		if ( '-' === $char ) {
			// This case is covered above:
			// > If the input stream starts with a number.

			/*
			 * If followed by another hyphen and `>`, this is a CDC token (`-->`).
			 *
			 * Comment Delimiter Close - legacy HTML comment syntax in CSS.
			 *
			 * @link https://www.w3.org/TR/css-syntax-3/#CDC-token-diagram
			 */
			if (
				$this->at + 2 < $this->length &&
				'-' === $this->css[ $this->at + 1 ] &&
				'>' === $this->css[ $this->at + 2 ]
			) {
				// Consume them and return a <CDC-token>.
				$this->at          += 3;
				$this->token_type   = self::TOKEN_CDC;
				$this->token_length = 3;
				return true;
			}

			// Otherwise, if the input stream starts with an ident sequence,
			// reconsume the current input code point, consume an ident-like
			// token, and return it.
			if ( $this->check_if_3_code_points_start_an_ident_sequence( $this->at ) ) {
				return $this->consume_ident_like();
			}

			// Otherwise, return a <delim-token> with its value set to the current input code point.
			++$this->at;
			$this->token_type   = self::TOKEN_DELIM;
			$this->token_length = 1;
			return true;
		}

		/*
		 * U+003C LESS-THAN SIGN (<)
		 * If followed by `!--`, this is a CDO token (`<!--`).
		 *
		 * Comment Delimiter Open - legacy HTML comment syntax in CSS.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#CDO-token-diagram
		 */
		if ( '<' === $char && $this->at + 3 < $this->length &&
			'!' === $this->css[ $this->at + 1 ] &&
			'-' === $this->css[ $this->at + 2 ] &&
			'-' === $this->css[ $this->at + 3 ] ) {
			// Consume them and return a <CDO-token>.
			$this->at          += 4;
			$this->token_type   = self::TOKEN_CDO;
			$this->token_length = 4;
			return true;
		}

		/*
		 * Ident-start code point
		 *
		 * If the input stream starts with an ident sequence, reconsume the current
		 * input code point, consume an ident-like token, and return it.
		 *
		 * Could be an identifier, function, or url() token.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#consume-ident-like-token
		 */
		if ( $this->check_if_3_code_points_start_an_ident_sequence( $this->at ) ) {
			return $this->consume_ident_like();
		}

		/*
		 * Delim token (delimiter)
		 *
		 * Any code point that doesn't match above rules becomes a delim token.
		 * Handle multi-byte UTF-8 characters properly.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#typedef-delim-token
		 */
		if ( ord( $char ) >= 0x80 ) {
			$new_at         = $this->at;
			$invalid_length = 0;
			if ( 1 !== _wp_scan_utf8( $this->css, $new_at, $invalid_length, null, 1 ) ) {
				/*
				 * The bytes at the cursor are not a valid UTF-8 sequence. Skip the
				 * $invalid_length bytes of the maximal subpart; decoding replaces them
				 * with U+FFFD.
				 */
				$matched_bytes = $invalid_length;
			} else {
				$matched_bytes = $new_at - $this->at;
			}

			$this->at          += $matched_bytes;
			$this->token_type   = self::TOKEN_DELIM;
			$this->token_length = $matched_bytes;
			return true;
		}

		// Single ASCII delim.
		++$this->at;
		$this->token_type   = self::TOKEN_DELIM;
		$this->token_length = 1;
		return true;
	}

	/**
	 * Gets the current token.
	 *
	 * The first call for the current token creates a WP_CSS_Token. Further
	 * calls return the same object until next_token() advances. The token
	 * retains the original CSS so it can decode its value even after the
	 * processor moves on.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $processor = WP_CSS_Token_Processor::create( 'a "b"' );
	 * $tokens    = array();
	 * while ( $processor->next_token() ) {
	 *     $tokens[] = $processor->get_token();
	 * }
	 * echo $tokens[2]->get_value();
	 * // Outputs: b
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
	 *
	 * @return WP_CSS_Token|null The current token, or null before the first
	 *                           token and after the last.
	 */
	public function get_token(): ?WP_CSS_Token {
		if ( null === $this->token_type ) {
			return null;
		}

		if ( null === $this->token ) {
			$this->token = new WP_CSS_Token(
				$this->css,
				$this->token_type,
				$this->token_starts_at,
				$this->token_length,
				$this->token_type_flag,
				$this->token_unit,
				$this->token_value_starts_at,
				$this->token_value_length,
				$this->token_is_terminated
			);
		}

		return $this->token;
	}

	/**
	 * Gets the current token type.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
	 *
	 * @return string|null One of the TOKEN_* constants, or null before the first token and after the last.
	 * @phpstan-return self::TOKEN_*|null
	 */
	public function get_token_type(): ?string {
		return $this->token_type;
	}

	/**
	 * Gets the zero-based byte offset of the current token in the original CSS.
	 *
	 * Offsets count bytes before CSS input preprocessing. A range processor
	 * counts from the start of the full string.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#input-preprocessing
	 *
	 * @return int|null Byte offset, or null before the first token and after the last.
	 */
	public function get_token_start(): ?int {
		return $this->token_starts_at;
	}

	/**
	 * Gets the byte length of the current token in the original CSS.
	 *
	 * The length counts bytes before CSS input preprocessing, including
	 * delimiters and escapes as written.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#input-preprocessing
	 *
	 * @return int|null Byte length, or null before the first token and after the last.
	 */
	public function get_token_length(): ?int {
		return $this->token_length;
	}

	/**
	 * Clears token state between tokens.
	 *
	 * @since 7.3.0
	 * @ignore
	 */
	private function after_token(): void {
		$this->token_type            = null;
		$this->token_type_flag       = null;
		$this->token_starts_at       = null;
		$this->token_length          = null;
		$this->token                 = null;
		$this->token_unit            = null;
		$this->token_is_terminated   = true;
		$this->token_value_starts_at = null;
		$this->token_value_length    = null;
	}

	/**
	 * Consumes a string token.
	 *
	 * Strings are quoted with either " or ' and can contain escape sequences.
	 * Newlines inside strings (without escaping) make the string invalid.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-string-token
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return bool
	 */
	private function consume_string(): bool {
		// Initially create a <string-token> with its value set to the empty string.
		$this->token_starts_at = $this->at;
		$ending_char           = $this->css[ $this->at ];

		// Skip past the opening quote.
		++$this->at;
		$value_starts_at = $this->at;

		// Characters that need special handling: the ending quote, newlines, backslashes.
		$special_chars = "'" === $ending_char ? "'\n\f\r\\" : "\"\n\f\r\\";

		while ( $this->at < $this->length ) {
			// Consume normal characters up to the next special character.
			$normal_len = strcspn( $this->css, $special_chars, $this->at );
			if ( $normal_len > 0 ) {
				$this->at += $normal_len;
			}

			if ( $this->at >= $this->length ) {
				break; // EOF.
			}

			$char = $this->css[ $this->at ];
			switch ( $char ) {
				case $ending_char:
					// Ending quote.
					// Return the <string-token>.
					++$this->at;
					$this->token_type            = self::TOKEN_STRING;
					$this->token_length          = $this->at - $this->token_starts_at;
					$this->token_value_starts_at = $value_starts_at;
					$this->token_value_length    = $this->at - $value_starts_at - 1;
					return true;

				case "\n":
				case "\f":
				case "\r":
					/*
					 * Newline.
					 *
					 * This is a parse error. Reconsume the current input code point,
					 * create a <bad-string-token>, and return it.
					 *
					 * Unescaped newlines are not allowed in strings. To include a newline,
					 * it must be escaped as \A or the string must end and a new one begin.
					 *
					 * @link https://www.w3.org/TR/css-syntax-3/#consume-string-token
					 */
					$this->token_type            = self::TOKEN_BAD_STRING;
					$this->token_length          = $this->at - $this->token_starts_at;
					$this->token_value_starts_at = $value_starts_at;
					$this->token_value_length    = $this->at - $value_starts_at;
					return true;

				case '\\':
					// U+005C REVERSE SOLIDUS (\)
					// If the next input code point is EOF, do nothing.
					++$this->at;
					if ( $this->at >= $this->length ) {
						// Backslash-EOF: do nothing, just consume the backslash.
						continue 2;
					}

					// Otherwise, if the next input code point is a newline, consume it.
					$next = $this->css[ $this->at ];
					if ( "\n" === $next || "\f" === $next ) {
						++$this->at;
						continue 2;
					} elseif ( "\r" === $next ) {
						++$this->at;
						// Handle \r\n as a single newline.
						if ( $this->at < $this->length && "\n" === $this->css[ $this->at ] ) {
							++$this->at;
						}
						continue 2;
					}

					// Otherwise, (the stream starts with a valid escape) consume an escaped
					// code point (just to advance position, don't store the result).
					self::decode_escape_at( $this->css, $this->at, $matched_bytes );
					$this->at += $matched_bytes;
					continue 2;

				default:
					_doing_it_wrong( __METHOD__, 'Unexpected character in string: ' . $char, '7.3.0' );
					break;
			}
		}

		// EOF
		// This is a parse error. Return the <string-token>.
		$this->token_type            = self::TOKEN_STRING;
		$this->token_is_terminated   = false;
		$this->token_length          = $this->at - $this->token_starts_at;
		$this->token_value_starts_at = $value_starts_at;
		$this->token_value_length    = $this->at - $value_starts_at;
		return true;
	}

	/**
	 * Consumes a numeric token (number, percentage, dimension).
	 *
	 * Numbers can be integers or decimals, with optional sign and exponent.
	 * They can be followed by % (percentage) or an identifier (dimension).
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-numeric-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-number
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return bool
	 */
	private function consume_numeric(): bool {
		// Consume a number and let number be the result.
		// The type flag defaults to "integer".
		$number_type = self::FLAG_NUMBER_INTEGER;

		// If the next input code point is U+002B PLUS SIGN (+) or U+002D HYPHEN-MINUS (-),
		// consume it and append it to repr.
		if ( '+' === $this->css[ $this->at ] || '-' === $this->css[ $this->at ] ) {
			++$this->at;
		}

		// While the next input code point is a digit, consume it and append it to repr.
		$digits = strspn( $this->css, '0123456789', $this->at );
		if ( $digits > 0 ) {
			$this->at += $digits;
		}

		// If the next 2 input code points are U+002E FULL STOP (.) followed by a digit, then.
		if (
			$this->at + 1 < $this->length &&
			'.' === $this->css[ $this->at ] &&
			$this->css[ $this->at + 1 ] >= '0' &&
			$this->css[ $this->at + 1 ] <= '9'
		) {
			// Consume them.
			++$this->at;
			// Set type to "number".
			$number_type = self::FLAG_NUMBER_NUMBER;
			// While the next input code point is a digit, consume it and append it to repr.
			$digits = strspn( $this->css, '0123456789', $this->at );
			if ( $digits > 0 ) {
				$this->at += $digits;
			}
		}

		// If the next 2 or 3 input code points are U+0045 LATIN CAPITAL LETTER E (E)
		// or U+0065 LATIN SMALL LETTER E (e), optionally followed by U+002D HYPHEN-MINUS (-)
		// or U+002B PLUS SIGN (+), followed by a digit, then.
		if ( $this->at < $this->length ) {
			$e = $this->css[ $this->at ];
			if ( 'e' === $e || 'E' === $e ) {
				$save_pos = $this->at;
				++$this->at;
				$has_exp = false;

				if ( $this->at < $this->length ) {
					$next = $this->css[ $this->at ];
					if ( ( '+' === $next || '-' === $next ) && $this->at + 1 < $this->length &&
						$this->css[ $this->at + 1 ] >= '0' && $this->css[ $this->at + 1 ] <= '9' ) {
						// Consume them.
						++$this->at;
						$has_exp = true;
					} elseif ( $next >= '0' && $next <= '9' ) {
						$has_exp = true;
					}
				}

				if ( $has_exp ) {
					// Set type to "number".
					$number_type = self::FLAG_NUMBER_NUMBER;
					// While the next input code point is a digit, consume it and append it to repr.
					$digits = strspn( $this->css, '0123456789', $this->at );
					if ( $digits > 0 ) {
						$this->at += $digits;
					}
				} else {
					$this->at = $save_pos;
				}
			}
		}

		/*
		 * This is the end of spec section 4.3.12. Consume a number.
		 * The rest follows section 4.3.3. Consume a numeric token.
		 *
		 * @link https://www.w3.org/TR/css-syntax-3/#consume-numeric-token
		 */

		// If the next 3 input code points would start an ident sequence, then.
		if ( $this->check_if_3_code_points_start_an_ident_sequence( $this->at ) ) {
			// Create a <dimension-token> with the same value and type flag as number,
			// and a unit set initially to the empty string.
			// Consume an ident sequence. Set the <dimension-token>'s unit to the returned value.
			$unit_starts_at = $this->at;
			$this->consume_ident_sequence();
			$this->token_unit      = self::decode_range( $this->css, $unit_starts_at, $this->at - $unit_starts_at );
			$this->token_type      = self::TOKEN_DIMENSION;
			$this->token_type_flag = $number_type;
			$this->token_length    = $this->at - $this->token_starts_at;
			return true;
		}

		// Otherwise, if the next input code point is U+0025 PERCENTAGE SIGN (%), consume it.
		// Create a <percentage-token> with the same value as number, and return it.
		// Note: percentage tokens do not have a type flag per spec.
		if ( $this->at < $this->length && '%' === $this->css[ $this->at ] ) {
			++$this->at;
			$this->token_type   = self::TOKEN_PERCENTAGE;
			$this->token_length = $this->at - $this->token_starts_at;
			return true;
		}

		// Otherwise, create a <number-token> with the same value and type flag as number, and return it.
		$this->token_type      = self::TOKEN_NUMBER;
		$this->token_type_flag = $number_type;
		$this->token_length    = $this->at - $this->token_starts_at;
		return true;
	}

	/**
	 * Consumes an ident-like token (function, url, ident).
	 *
	 * After consuming an identifier, checks if it's followed by '(' to determine
	 * if it's a function or url() token, otherwise it's a plain identifier.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-ident-like-token
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return bool
	 */
	private function consume_ident_like(): bool {
		// Consume an ident sequence, and let string be the result.
		$ident_start = $this->at;
		$this->consume_ident_sequence();

		// If string's value is an ASCII case-insensitive match for "url",
		// and the next input code point is U+0028 LEFT PARENTHESIS (().
		if (
			$this->at < $this->length &&
			'(' === $this->css[ $this->at ] &&
			0 === strcasecmp( self::decode_range( $this->css, $ident_start, $this->at - $ident_start ), 'url' )
		) {
			// Consume it.
			++$this->at;

			// While the next two input code points are whitespace, consume the next input code point.
			$ws_len = strspn( $this->css, "\t\n\f\r ", $this->at );

			// If the next one or two input code points are U+0022 QUOTATION MARK ("),
			// U+0027 APOSTROPHE ('), or whitespace followed by U+0022 QUOTATION MARK (")
			// or U+0027 APOSTROPHE (').
			if ( $this->at + $ws_len < $this->length ) {
				$next = $this->css[ $this->at + $ws_len ];
				if ( '"' === $next || "'" === $next ) {
					// then create a <function-token> with its value set to string and return it.
					$this->token_type   = self::TOKEN_FUNCTION;
					$this->token_length = $this->at - $this->token_starts_at;
					return true;
				}
			}

			// Otherwise, consume a url token, and return it.
			$this->at += $ws_len;
			return $this->consume_url();
		}

		// Otherwise, if the next input code point is U+0028 LEFT PARENTHESIS (().
		if ( $this->at < $this->length && '(' === $this->css[ $this->at ] ) {
			// Consume it.
			++$this->at;
			// Create a <function-token> with its value set to string and return it.
			$this->token_type   = self::TOKEN_FUNCTION;
			$this->token_length = $this->at - $this->token_starts_at;
			return true;
		}

		// Otherwise, create an <ident-token> with its value set to string and return it.
		$this->token_type   = self::TOKEN_IDENT;
		$this->token_length = $this->at - $this->token_starts_at;
		return true;
	}

	/**
	 * Consumes a url token.
	 *
	 * URL tokens can contain unquoted URLs with escape sequences but not quotes,
	 * parentheses, or certain control characters. Invalid characters create a
	 * bad-url token.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-url-token
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return bool
	 */
	private function consume_url(): bool {
		// Initially create a <url-token> with its value set to the empty string.
		// Consume as much whitespace as possible.
		$this->at += strspn( $this->css, "\t\n\f\r ", $this->at );

		$value_starts_at = $this->at;

		// Repeatedly consume the next input code point from the stream.
		while ( $this->at < $this->length ) {
			// These ASCII bytes need no special handling in an unquoted URL.
			$this->at += strspn( $this->css, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-._~:/?#[]@!$&*+,;=%', $this->at );
			if ( $this->at >= $this->length ) {
				break;
			}

			// U+0029 RIGHT PARENTHESIS ())
			// Return the <url-token>.
			if ( ')' === $this->css[ $this->at ] ) {
				++$this->at;
				$this->token_type            = self::TOKEN_URL;
				$this->token_length          = $this->at - $this->token_starts_at;
				$this->token_value_starts_at = $value_starts_at;
				$this->token_value_length    = $this->at - $value_starts_at - 1;
				return true;
			}

			// whitespace
			// Consume as much whitespace as possible. If the next input code point is
			// U+0029 RIGHT PARENTHESIS ()) or EOF, consume it and return the <url-token>
			// (if EOF was encountered, this is a parse error); otherwise, consume the
			// remnants of a bad url, create a <bad-url-token>, and return it.
			$ws_len = strspn( $this->css, "\t\n\f\r ", $this->at );
			if ( $ws_len > 0 ) {
				$value_ends_at = $this->at;
				$this->at     += $ws_len;
				// Accept either ) or EOF after whitespace.
				if ( $this->at >= $this->length ) {
					// EOF is a parse error, but the <url-token> is still returned.
					$this->token_type            = self::TOKEN_URL;
					$this->token_is_terminated   = false;
					$this->token_length          = $this->at - $this->token_starts_at;
					$this->token_value_starts_at = $value_starts_at;
					$this->token_value_length    = $value_ends_at - $value_starts_at;
					return true;
				}

				if ( ')' === $this->css[ $this->at ] ) {
					// Skip the closing parenthesis and return the <url-token>.
					++$this->at;
					$this->token_type            = self::TOKEN_URL;
					$this->token_length          = $this->at - $this->token_starts_at;
					$this->token_value_starts_at = $value_starts_at;
					$this->token_value_length    = $value_ends_at - $value_starts_at;
					return true;
				}

				return $this->consume_remnants_of_bad_url();
			}

			// These codepoints trigger a parse error.
			$byte = ord( $this->css[ $this->at ] );
			if (
				'"' === $this->css[ $this->at ] ||
				"'" === $this->css[ $this->at ] ||
				'(' === $this->css[ $this->at ] ||

				// NUL becomes U+FFFD during CSS preprocessing, so it is valid here.
				// Keep its source byte for offsets; decode_range() replaces it when
				// the caller reads the value. Other non-printable controls stay invalid.
				( $byte >= 0x01 && $byte <= 0x08 ) ||

				// Line Tabulation.
				0x0B === $byte ||

				// Control characters.
				( $byte >= 0x000E && $byte <= 0x001F ) ||

				// Delete.
				0x7F === $byte
			) {
				// Consume the remnants of a bad url,
				// create a <bad-url-token>, and return it.
				return $this->consume_remnants_of_bad_url();
			}

			// U+005C REVERSE SOLIDUS (\)
			// If the stream starts with a valid escape, consume an escaped code point.
			if ( '\\' === $this->css[ $this->at ] ) {
				if ( self::is_valid_escape( $this->css, $this->at ) ) {
					++$this->at;
					self::decode_escape_at( $this->css, $this->at, $matched_bytes );
					$this->at += $matched_bytes;
					continue;
				}
				// Otherwise, this is a parse error. Consume the remnants of a bad url,
				// create a <bad-url-token>, and return it.
				return $this->consume_remnants_of_bad_url();
			}

			$at             = $this->at;
			$invalid_length = 0;
			if ( 1 !== _wp_scan_utf8( $this->css, $at, $invalid_length, null, 1 ) ) {
				/*
				 * The bytes at the cursor are not a valid UTF-8 sequence. Skip the
				 * $invalid_length bytes of the maximal subpart; decoding replaces them
				 * with U+FFFD.
				 */
				$this->at += $invalid_length;
			} else {
				$this->at = $at;
			}
		}

		// EOF
		// This is a parse error. Return the <url-token>.
		$this->token_type            = self::TOKEN_URL;
		$this->token_is_terminated   = false;
		$this->token_length          = $this->at - $this->token_starts_at;
		$this->token_value_starts_at = $value_starts_at;
		$this->token_value_length    = $this->at - $value_starts_at;
		return true;
	}

	/**
	 * Finishes a bad url token by consuming remnants.
	 *
	 * When an invalid character is encountered in a URL, the remainder of
	 * the URL up to the closing `)` or EOF is consumed.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-remnants-of-bad-url
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return bool
	 */
	private function consume_remnants_of_bad_url(): bool {
		// Set to true when a `)` ends the token.
		$this->token_is_terminated = false;

		while ( $this->at < $this->length ) {
			$this->at += strcspn( $this->css, ')\\', $this->at );

			if ( $this->at >= $this->length ) {
				break;
			}

			if ( '\\' === $this->css[ $this->at ] ) {
				++$this->at;
				if ( self::is_valid_escape( $this->css, $this->at - 1 ) ) {
					self::decode_escape_at( $this->css, $this->at, $matched_bytes );
					$this->at += $matched_bytes;
					continue;
				}
			} elseif ( ')' === $this->css[ $this->at ] ) {
				++$this->at;
				$this->token_is_terminated = true;
				break;
			}
		}

		$this->token_type   = self::TOKEN_BAD_URL;
		$this->token_length = $this->at - $this->token_starts_at;
		return true;
	}

	/**
	 * Consumes an identifier sequence.
	 *
	 * Identifiers can contain letters, digits, hyphens, underscores, non-ASCII
	 * characters, and escape sequences. Null bytes are replaced with U+FFFD.
	 *
	 * Advances the cursor past the sequence; the caller decodes the bytes.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-name
	 *
	 * @since 7.3.0
	 * @ignore
	 */
	private function consume_ident_sequence(): void {
		while ( $this->at < $this->length ) {
			// Digits can continue an identifier even when they cannot start one.
			$this->at += strspn( $this->css, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_', $this->at );
			if ( $this->at >= $this->length ) {
				break;
			}

			$codepoint_bytes = $this->consume_ident_codepoint( $this->at );
			if ( $codepoint_bytes > 0 ) {
				$this->at += $codepoint_bytes;
				continue;
			}

			if ( self::is_valid_escape( $this->css, $this->at ) ) {
				++$this->at;

				self::decode_escape_at( $this->css, $this->at, $matched_bytes );
				$this->at += $matched_bytes;
				continue;
			}

			break;
		}
	}

	/**
	 * Measures an ident code point under the 2021 CSS Syntax definition.
	 *
	 * > An ident-start code point, a digit, or U+002D HYPHEN-MINUS (-).
	 *
	 * @link https://www.w3.org/TR/2021/CRD-css-syntax-3-20211224/#ident-code-point
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return int The number of bytes consumed.
	 */
	private function consume_ident_codepoint( $at ): int {
		// ident code points.
		if ( ( $this->css[ $at ] >= '0' && $this->css[ $at ] <= '9' ) ||
			'-' === $this->css[ $at ] ) {
			return 1;
		}

		return $this->consume_ident_start_codepoint( $at );
	}

	/**
	 * Measures an ident-start code point under the 2021 CSS Syntax definition.
	 *
	 * > A letter, a non-ASCII code point, or U+005F LOW LINE (_).
	 *
	 * @link https://www.w3.org/TR/2021/CRD-css-syntax-3-20211224/#ident-start-code-point
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return int The number of bytes consumed.
	 */
	private function consume_ident_start_codepoint( $at ): int {
		if ( $at >= $this->length ) {
			return 0;
		}

		// ASCII codepoints.
		if ( ( $this->css[ $at ] >= 'A' && $this->css[ $at ] <= 'Z' ) ||
			( $this->css[ $at ] >= 'a' && $this->css[ $at ] <= 'z' ) ||
			'_' === $this->css[ $at ] ) {
			return 1;
		}

		// Special case for null bytes – they are replaced with U+FFFD during preprocessing.
		if ( "\x00" === $this->css[ $at ] ) {
			return 1;
		}

		// Other ASCII code points do not start an identifier.
		if ( $this->css[ $at ] < "\x80" ) {
			return 0;
		}

		$new_at         = $at;
		$invalid_length = 0;
		if ( 1 !== _wp_scan_utf8( $this->css, $new_at, $invalid_length, null, 1 ) ) {
			/*
			 * The bytes at $at are not a valid UTF-8 sequence. Their maximal subpart
			 * of $invalid_length bytes counts as one code point; decoding replaces it
			 * with U+FFFD.
			 */
			return $invalid_length;
		}

		$codepoint_byte_length = $new_at - $at;
		$codepoint             = self::utf8_ord( substr( $this->css, $at, $codepoint_byte_length ) );
		if ( $codepoint >= 0x80 ) {
			return $codepoint_byte_length;
		}
		return 0;
	}

	/**
	 * Decodes and normalizes ident-like or string CSS values from a byte range.
	 *
	 * The cursor and WP_CSS_Token both decode with this method.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-escaped-code-point
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-string-token
	 *
	 * @param string $css            CSS source the offsets index.
	 * @param int    $start          Start byte offset.
	 * @param int    $length         Length of the substring to decode.
	 * @param bool   $string_escapes Optional, default false. When true, apply additional escape
	 *                               rules that apply only to string tokens.
	 * @return string Decoded and normalized string.
	 */
	public static function decode_range( string $css, int $start, int $length, bool $string_escapes = false ): string {
		// Fast path: check if any processing is needed.
		$slice         = wp_scrub_utf8( substr( $css, $start, $length ) );
		$special_chars = "\\\r\f\x00";
		if ( false === strpbrk( $slice, $special_chars ) ) {
			// No special chars - return raw substring (almost zero allocations).
			return $slice;
		}

		// Slow path: build decoded string (one allocation).
		$decoded = '';
		$at      = $start;
		$end     = $start + $length;

		while ( $at < $end ) {
			// Find next special character within the token boundary.
			$normal_len = strcspn( $css, $special_chars, $at, $end - $at );
			if ( $normal_len > 0 ) {
				$decoded .= wp_scrub_utf8( substr( $css, $at, $normal_len ) );
				$at      += $normal_len;
			}

			if ( $at >= $end ) {
				break;
			}

			$char = $css[ $at ];

			// Handle escapes (if enabled).
			if ( '\\' === $char ) {
				if ( $string_escapes ) {
					if ( $at + 1 >= $end ) {
						// Backslash-EOF: consume the backslash and stop.
						++$at;
						continue;
					}

					$next = $css[ $at + 1 ];
					if ( "\n" === $next || "\f" === $next ) {
						// Backslash followed by LF or FF is a string line continuation.
						$at += 2;
						continue;
					}

					if ( "\r" === $next ) {
						// Backslash followed by CR or CRLF is a string line continuation.
						$at += 2;
						if ( $at < $end && "\n" === $css[ $at ] ) {
							++$at;
						}
						continue;
					}
				}

				if ( self::is_valid_escape( $css, $at ) ) {
					++$at;
					$decoded .= self::decode_escape_at( $css, $at, $bytes_consumed );
					$at      += $bytes_consumed;
					continue;
				}
				// Invalid escape - consume the backslash and keep going.
				$decoded .= '\\';
				++$at;
				continue;
			}

			// CSS normalization: \r\n, \r, and \f all become \n.
			if ( "\r" === $char ) {
				$decoded .= "\n";
				++$at;
				// Handle \r\n as single newline.
				if ( $at < $end && "\n" === $css[ $at ] ) {
					++$at;
				}
				continue;
			}

			if ( "\f" === $char ) {
				$decoded .= "\n";
				++$at;
				continue;
			}

			// Null bytes become U+FFFD.
			if ( "\x00" === $char ) {
				$decoded .= "\u{FFFD}";
				++$at;
				continue;
			}
		}

		return $decoded;
	}

	/**
	 * Applies CSS input preprocessing to a byte range without decoding escapes.
	 *
	 * CR, CRLF and FF become LF, and NUL and invalid UTF-8 become U+FFFD.
	 * Comments are read with this method because they contain no escapes.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#input-preprocessing
	 *
	 * @param string $css    CSS source the offsets index.
	 * @param int    $start  Start byte offset.
	 * @param int    $length Length of the substring to preprocess.
	 * @return string Preprocessed string.
	 */
	public static function preprocess_range( string $css, int $start, int $length ): string {
		return strtr(
			wp_scrub_utf8( substr( $css, $start, $length ) ),
			array(
				"\r\n" => "\n",
				"\r"   => "\n",
				"\f"   => "\n",
				"\0"   => "\u{FFFD}",
			)
		);
	}

	/**
	 * Decodes an escape sequence starting at the given offset.
	 *
	 * Escape sequences are backslash followed by 1-6 hex digits (with optional
	 * trailing whitespace) or any other character. Invalid code points are
	 * replaced with U+FFFD.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-escaped-code-point
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $css             CSS source.
	 * @param int    $offset          Byte offset (should point to the character after the backslash).
	 * @param int    &$bytes_consumed Output parameter: number of bytes consumed.
	 * @return string The decoded character(s).
	 */
	private static function decode_escape_at( string $css, int $offset, &$bytes_consumed ): string {
		$css_length = strlen( $css );

		// This method assumes the U+005C REVERSE SOLIDUS (\) has already been consumed
		// and the next input code point has already been verified to be part of a valid
		// escape sequence.
		$at = $offset;

		// EOF.
		if ( $at >= $css_length ) {
			// This is a parse error. Return U+FFFD REPLACEMENT CHARACTER (�).
			$bytes_consumed = 0;
			return "\u{FFFD}";
		}

		// Hex digits (CSS spec allows at most 6).
		$hex_len = strspn( $css, '0123456789ABCDEFabcdef', $at, 6 );
		if ( $hex_len > 0 ) {
			$hex = substr( $css, $at, $hex_len );
			$at += $hex_len;

			// If the next input code point is whitespace, consume it as well.
			if ( $at < $css_length ) {
				$next = $css[ $at ];
				if ( "\t" === $next || "\n" === $next || "\f" === $next || ' ' === $next ) {
					++$at;
				} elseif ( "\r" === $next ) {
					++$at;
					// Handle \r\n as a single whitespace – the preprocessing phase would replace \r\n with \n.
					if ( $at < $css_length && "\n" === $css[ $at ] ) {
						++$at;
					}
				}
			}

			$bytes_consumed = $at - $offset;
			$code_point     = hexdec( $hex );
			if (
				$code_point <= 0 ||
				( $code_point >= 0xD800 && $code_point <= 0xDFFF ) ||
				$code_point > 0x10FFFF
			) {
				return "\u{FFFD}";
			}

			// Convert the hex digits to a UTF-8 string.
			return WP_HTML_Decoder::code_point_to_utf8_bytes( $code_point );
		}

		// Anything else.
		// Return the current input code point.
		// Null bytes are replaced with U+FFFD during preprocessing.
		if ( "\x00" === $css[ $at ] ) {
			$bytes_consumed = 1;
			return "\u{FFFD}";
		}

		$new_at         = $at;
		$invalid_length = 0;
		if ( 1 !== _wp_scan_utf8( $css, $new_at, $invalid_length, null, 1 ) ) {
			// Consume the invalid subpart and return U+FFFD.
			$bytes_consumed = $invalid_length;
			return "\u{FFFD}";
		}

		$bytes_consumed = $new_at - $at;
		return substr( $css, $at, $bytes_consumed );
	}

	/**
	 * Checks if current position starts a valid escape sequence.
	 *
	 * A valid escape is a `\` not followed by a newline. A `\` at the end of
	 * the input is a valid escape; consuming it produces U+FFFD.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#starts-with-a-valid-escape
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $css    CSS source.
	 * @param int    $offset Byte offset.
	 * @return bool
	 */
	private static function is_valid_escape( string $css, int $offset ): bool {
		$css_length = strlen( $css );

		// If the first code point is not U+005C REVERSE SOLIDUS (\), return false.
		if ( $offset >= $css_length || '\\' !== $css[ $offset ] ) {
			return false;
		}

		// The end of the input is not a newline.
		if ( $offset + 1 >= $css_length ) {
			return true;
		}

		/*
		 * Otherwise, if the second code point is a newline, return false.
		 * Otherwise, return true.
		 *
		 * Preprocessing turns CR, FF and CRLF into a newline, so the CR check also covers CRLF.
		 */
		return (
			"\n" !== $css[ $offset + 1 ] &&
			"\f" !== $css[ $offset + 1 ] &&
			"\r" !== $css[ $offset + 1 ]
		);
	}

	/**
	 * Checks if the next 3 code points would start a number.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#starts-with-a-number
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return bool
	 */
	private function would_next_3_code_points_start_a_number(): bool {
		if ( $this->at >= $this->length ) {
			return false;
		}

		// Look at the first code point.

		// U+002B PLUS SIGN (+) or U+002D HYPHEN-MINUS (-).
		if ( '+' === $this->css[ $this->at ] || '-' === $this->css[ $this->at ] ) {
			if ( $this->at + 1 >= $this->length ) {
				return false;
			}
			// If the second code point is a digit, return true.
			if ( $this->css[ $this->at + 1 ] >= '0' && $this->css[ $this->at + 1 ] <= '9' ) {
				return true;
			}
			// Otherwise, the second code point must be a full stop (.) and the third code point must be a digit.
			if ( '.' === $this->css[ $this->at + 1 ] && $this->at + 2 < $this->length ) {
				return $this->css[ $this->at + 2 ] >= '0' && $this->css[ $this->at + 2 ] <= '9';
			}

			// Otherwise, return false.
			return false;
		}

		// U+002E FULL STOP (.).
		if ( '.' === $this->css[ $this->at ] ) {
			if ( $this->at + 1 >= $this->length ) {
				return false;
			}
			return $this->css[ $this->at + 1 ] >= '0' && $this->css[ $this->at + 1 ] <= '9';
		}

		// Digit.
		if ( $this->css[ $this->at ] >= '0' && $this->css[ $this->at ] <= '9' ) {
			return true;
		}

		// Anything else – return false.
		return false;
	}

	/**
	 * Checks if three code points would start an identifier sequence.
	 *
	 * This implements the CSS spec's "Check if three code points would start an ident sequence"
	 * algorithm, which checks the code point at $offset and the following two code points.
	 *
	 * NOTE: "Three code points" means three Unicode code points, not three bytes.
	 * Multi-byte UTF-8 sequences count as single code points.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#would-start-an-identifier
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int $offset Byte offset of the first code point to check.
	 * @return bool
	 */
	private function check_if_3_code_points_start_an_ident_sequence( int $offset ): bool {
		if ( $offset >= $this->length ) {
			return false;
		}

		if ( '-' === $this->css[ $offset ] ) {
			// If the second code point is a U+002D HYPHEN-MINUS (-), return true.
			// e.g. --custom-property.
			if ( $offset + 1 < $this->length && '-' === $this->css[ $offset + 1 ] ) {
				return true;
			}
			// Otherwise, check if the second code point is an ident-START code point or valid escape.
			// Note: After a hyphen, only ident-START code points are valid, NOT digits or hyphens.
			++$offset;
		}

		return $this->consume_ident_start_codepoint( $offset ) > 0 || self::is_valid_escape( $this->css, $offset );
	}

	/**
	 * Convert a UTF-8 byte sequence to its Unicode codepoint.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param  string $character  UTF-8 encoded byte sequence representing a single Unicode character.
	 *
	 * @return int Unicode codepoint.
	 */
	private static function utf8_ord( string $character ): int {
		// Convert the byte sequence to its binary representation.
		$bytes = unpack( 'C*', $character );

		// Initialize the codepoint.
		$codepoint = 0;

		// Calculate the codepoint based on the number of bytes.
		if ( 1 === count( $bytes ) ) {
			$codepoint = $bytes[1];
		} elseif ( 2 === count( $bytes ) ) {
			$codepoint = ( ( $bytes[1] & 0x1F ) << 6 ) | ( $bytes[2] & 0x3F );
		} elseif ( 3 === count( $bytes ) ) {
			$codepoint = ( ( $bytes[1] & 0x0F ) << 12 ) | ( ( $bytes[2] & 0x3F ) << 6 ) | ( $bytes[3] & 0x3F );
		} elseif ( 4 === count( $bytes ) ) {
			$codepoint = ( ( $bytes[1] & 0x07 ) << 18 ) | ( ( $bytes[2] & 0x3F ) << 12 ) | ( ( $bytes[3] & 0x3F ) << 6 ) | ( $bytes[4] & 0x3F );
		}

		return $codepoint;
	}
}
