<?php
/**
 * CSS API: WP_CSS_Token class
 *
 * @package WordPress
 * @subpackage CSS-API
 * @since 7.3.0
 */

/**
 * A token read by WP_CSS_Token_Processor.
 *
 * A token keeps its values after the processor moves to the next token, so
 * callers can collect tokens and read them later. The value is decoded from
 * the CSS source on the first call to get_value().
 *
 * Example:
 *
 * ```php interactive
 * $processor = WP_CSS_Token_Processor::create( 'font-family: "Exo\20 2"' );
 * $tokens    = array();
 * while ( $processor->next_token() ) {
 *     $tokens[] = $processor->get_token();
 * }
 * echo $tokens[3]->get_type() . "\n";
 * echo $tokens[3]->get_value();
 * // Outputs:
 * // string-token
 * // Exo 2
 * ```
 *
 * @since 7.3.0
 *
 * @see WP_CSS_Token_Processor::get_token()
 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
 */
final class WP_CSS_Token {
	/**
	 * CSS source the offsets index.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string
	 */
	private $css;

	/**
	 * Token type.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string
	 * @phpstan-var WP_CSS_Token_Processor::TOKEN_*
	 */
	private $type;

	/**
	 * Byte offset at which the token starts.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int
	 */
	private $start;

	/**
	 * Byte length of the token.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int
	 */
	private $length;

	/**
	 * Type flag of a hash, number or dimension token.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null
	 * @phpstan-var WP_CSS_Token_Processor::FLAG_*|null
	 */
	private $flag;

	/**
	 * Decoded unit of a dimension token.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null
	 */
	private $unit;

	/**
	 * Byte offset at which the value of a string, url or comment token starts.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $value_start;

	/**
	 * Byte length of the value of a string, url or comment token.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $value_length;

	/**
	 * Whether the token ended at its closing delimiter.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var bool
	 */
	private $is_terminated;

	/**
	 * Decoded value, or false before the first call to get_value().
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null|false
	 */
	private $value = false;

	/**
	 * Constructor.
	 *
	 * Use WP_CSS_Token_Processor::get_token() to create tokens.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
	 *
	 * @param string      $css           CSS source the offsets index.
	 * @param string      $type          Token type, one of the WP_CSS_Token_Processor::TOKEN_* constants.
	 * @param int         $start         Byte offset at which the token starts.
	 * @param int         $length        Byte length of the token.
	 * @param string|null $flag          Type flag of a hash, number or dimension token.
	 * @param string|null $unit          Decoded unit of a dimension token.
	 * @param int|null    $value_start   Byte offset at which the value of a string, url or comment token starts.
	 * @param int|null    $value_length  Byte length of the value of a string, url or comment token.
	 * @param bool        $is_terminated Whether the token ended at its closing delimiter.
	 */
	public function __construct(
		string $css,
		string $type,
		int $start,
		int $length,
		?string $flag,
		?string $unit,
		?int $value_start,
		?int $value_length,
		bool $is_terminated
	) {
		$this->css           = $css;
		$this->type          = $type;
		$this->start         = $start;
		$this->length        = $length;
		$this->flag          = $flag;
		$this->unit          = $unit;
		$this->value_start   = $value_start;
		$this->value_length  = $value_length;
		$this->is_terminated = $is_terminated;
	}

	/**
	 * Gets the token type.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
	 *
	 * @return string One of the WP_CSS_Token_Processor::TOKEN_* constants.
	 * @phpstan-return WP_CSS_Token_Processor::TOKEN_*
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * Gets the type flag.
	 *
	 * Hash tokens have the `FLAG_HASH_ID` or `FLAG_HASH_UNRESTRICTED` flag.
	 * Number and dimension tokens have the `FLAG_NUMBER_INTEGER` or
	 * `FLAG_NUMBER_NUMBER` flag. Other tokens, including percentages, have none.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
	 *
	 * @return string|null One of the WP_CSS_Token_Processor::FLAG_* constants, or null.
	 * @phpstan-return WP_CSS_Token_Processor::FLAG_*|null
	 */
	public function get_flag(): ?string {
		return $this->flag;
	}

	/**
	 * Gets the decoded value.
	 *
	 * The value is the token's text after input preprocessing and escape
	 * decoding, without its delimiters:
	 *
	 * - ident, delim: the whole token.
	 * - function: the name, without `(`.
	 * - at-keyword, hash: the name, without `@` or `#`.
	 * - string, url: the contents, without quotes or `url(` and `)`.
	 * - comment: the text between `/*` and `*` `/`. Comments contain no
	 *   escapes, so only preprocessing applies.
	 * - number, percentage, dimension: the number as written in the source,
	 *   without `%` or the unit. CSS Syntax 3 parses it as a number; this
	 *   method keeps the text.
	 * - Every other type, including bad-string and bad-url: null.
	 *
	 * The first call decodes the value and keeps it for later calls.
	 * Decoding preserves case. When matching a built-in CSS function,
	 * compare the decoded name as CSS Values specifies.
	 *
	 * > Like keywords, function names are ASCII case-insensitive.
	 *
	 * For example, `URL("a.png")` starts with a function token whose value
	 * is `'URL'`. For that token, `0 === strcasecmp( $token->get_value(), 'url' )`
	 * is true. Without quotes, `URL(a.png)` is a single URL token with the
	 * value `'a.png'`.
	 *
	 * Test for a missing value with `null === $token->get_value()`.
	 * An empty string token has the value `''` and `0px` has the value `'0'`.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $processor = WP_CSS_Token_Processor::create( '"a\\62 c"' );
	 * $processor->next_token();
	 * echo $processor->get_token()->get_value();
	 * // Outputs: abc
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#tokenization
	 * @link https://www.w3.org/TR/css-syntax-3/#input-preprocessing
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-escaped-code-point
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-ident-like-token
	 * @link https://drafts.csswg.org/css-values-4/#functional-notations
	 *
	 * @return string|null The decoded value, or null for token types without a value.
	 */
	public function get_value(): ?string {
		if ( false === $this->value ) {
			$this->value = $this->decode_value();
		}

		return $this->value;
	}

	/**
	 * Gets the decoded unit of a dimension token.
	 *
	 * Decoding preserves case. The unit of `10PX` is `'PX'`.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-numeric-token
	 *
	 * @return string|null The unit, or null for other token types.
	 */
	public function get_unit(): ?string {
		return $this->unit;
	}

	/**
	 * Gets the zero-based byte offset of the token in the CSS passed to
	 * WP_CSS_Token_Processor::create().
	 *
	 * The offset counts bytes from the start of that string before CSS
	 * input preprocessing, even when a range processor read the token.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#input-preprocessing
	 *
	 * @return int Byte offset.
	 */
	public function get_start(): int {
		return $this->start;
	}

	/**
	 * Gets the byte length of the token in the original CSS, including delimiters.
	 *
	 * Use `substr( $css, $token->get_start(), $token->get_length() )` to
	 * read the token as written, before preprocessing or escape decoding.
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#input-preprocessing
	 *
	 * @return int Byte length.
	 */
	public function get_length(): int {
		return $this->length;
	}

	/**
	 * Reports whether the input supplied a complete token.
	 *
	 * A comment, string, URL or bad URL is incomplete if the input ends
	 * before its closing delimiter. An identifier, hash, at-keyword or
	 * dimension is incomplete if the input ends inside an escape.
	 * In either case, appending a semicolon makes it part of the token.
	 *
	 * For example, CSS Syntax specifies how to consume a string at EOF.
	 *
	 * > EOF
	 * >
	 * > This is a parse error. Return the `<string-token>`.
	 *
	 * The processor returns that string token and reports it as incomplete.
	 *
	 * A complete token can still be a parse error, such as a bad URL
	 * ending in `)`. The function token `calc(` is complete even if the
	 * function has no closing parenthesis. Adjacent tokens may still
	 * need a separator. For example, appending `px` to the complete
	 * number token `10` produces the single dimension token `10px`.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $processor = WP_CSS_Token_Processor::create( 'Inter\\' );
	 * $processor->next_token();
	 * var_dump( $processor->get_token()->is_complete_token() );
	 * // Outputs:
	 * // bool(false)
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-comment
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-string-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-url-token
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-remnants-of-bad-url
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-escaped-code-point
	 *
	 * @return bool Whether the token is complete.
	 */
	public function is_complete_token(): bool {
		if ( ! $this->is_terminated ) {
			return false;
		}

		$end = $this->start + $this->length;
		if ( strlen( $this->css ) !== $end || '\\' !== $this->css[ $end - 1 ] ) {
			return true;
		}

		// Each pair of backslashes represents one escaped backslash.
		$at = $end - 1;
		while ( $at > $this->start && '\\' === $this->css[ $at - 1 ] ) {
			--$at;
		}

		return 0 === ( $end - $at ) % 2;
	}

	/**
	 * Decodes the value from the CSS source.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return string|null The decoded value, or null for token types without a value.
	 */
	private function decode_value(): ?string {
		switch ( $this->type ) {
			case WP_CSS_Token_Processor::TOKEN_HASH:
			case WP_CSS_Token_Processor::TOKEN_AT_KEYWORD:
				// The value starts after the `#` or `@`.
				return WP_CSS_Token_Processor::decode_range( $this->css, $this->start + 1, $this->length - 1 );

			case WP_CSS_Token_Processor::TOKEN_FUNCTION:
				// The value ends before the `(`.
				return WP_CSS_Token_Processor::decode_range( $this->css, $this->start, $this->length - 1 );

			case WP_CSS_Token_Processor::TOKEN_IDENT:
			case WP_CSS_Token_Processor::TOKEN_DELIM:
				return WP_CSS_Token_Processor::decode_range( $this->css, $this->start, $this->length );

			case WP_CSS_Token_Processor::TOKEN_STRING:
				return WP_CSS_Token_Processor::decode_range( $this->css, $this->value_start, $this->value_length, true );

			case WP_CSS_Token_Processor::TOKEN_URL:
				return WP_CSS_Token_Processor::decode_range( $this->css, $this->value_start, $this->value_length );

			case WP_CSS_Token_Processor::TOKEN_COMMENT:
				return WP_CSS_Token_Processor::preprocess_range( $this->css, $this->value_start, $this->value_length );

			case WP_CSS_Token_Processor::TOKEN_NUMBER:
				// Numbers are ASCII and have no escapes.
				return substr( $this->css, $this->start, $this->length );

			case WP_CSS_Token_Processor::TOKEN_PERCENTAGE:
				// The value ends before the `%`.
				return substr( $this->css, $this->start, $this->length - 1 );

			case WP_CSS_Token_Processor::TOKEN_DIMENSION:
				// The value ends before the unit.
				return substr( WP_CSS_Token_Processor::decode_range( $this->css, $this->start, $this->length ), 0, -strlen( $this->unit ) );

			default:
				return null;
		}
	}
}
