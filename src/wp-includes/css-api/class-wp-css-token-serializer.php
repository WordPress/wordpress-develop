<?php
/**
 * CSS API: WP_CSS_Token_Serializer class
 *
 * @package WordPress
 * @subpackage CSS-API
 * @since 7.3.0
 */

/**
 * Writes tokens read by WP_CSS_Token_Processor as CSS text.
 *
 * This class is internal to WordPress Core. Only serialize() is public.
 *
 * The output parses to the same CSS as the tokens. The spelling of
 * escapes may change.
 *
 * Before printing an HTML style element, join all the CSS, including
 * any added whitespace. Check the complete text for `</style` followed
 * by ASCII whitespace, `/` or `>`. Match the tag name ASCII
 * case-insensitively.
 *
 * @since 7.3.0
 * @access private
 * @ignore
 *
 * @see WP_CSS_Token_Processor
 * @see WP_CSS_Builder
 * @link https://www.w3.org/TR/css-syntax-3/#serialization
 * @link https://html.spec.whatwg.org/multipage/syntax.html#cdata-rcdata-restrictions
 */
final class WP_CSS_Token_Serializer {
	/**
	 * Token pairs that must be written with a comment between them.
	 *
	 * Keys are the first token and values list the second; a delim token is
	 * named by its value, every other token by its type.
	 *
	 * @see WP_CSS_Token_Serializer::serialize()
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var array<string, string[]>
	 */
	private const MARKED_PAIRS = array(
		WP_CSS_Token_Processor::TOKEN_IDENT      => array(
			WP_CSS_Token_Processor::TOKEN_IDENT,
			WP_CSS_Token_Processor::TOKEN_FUNCTION,
			WP_CSS_Token_Processor::TOKEN_URL,
			WP_CSS_Token_Processor::TOKEN_BAD_URL,
			'-',
			WP_CSS_Token_Processor::TOKEN_NUMBER,
			WP_CSS_Token_Processor::TOKEN_PERCENTAGE,
			WP_CSS_Token_Processor::TOKEN_DIMENSION,
			WP_CSS_Token_Processor::TOKEN_CDC,
			WP_CSS_Token_Processor::TOKEN_LEFT_PAREN,
		),
		WP_CSS_Token_Processor::TOKEN_AT_KEYWORD => self::IDENT_LIKE_FOLLOWERS,
		WP_CSS_Token_Processor::TOKEN_HASH       => self::IDENT_LIKE_FOLLOWERS,
		WP_CSS_Token_Processor::TOKEN_DIMENSION  => self::IDENT_LIKE_FOLLOWERS,
		'#'                                      => self::IDENT_LIKE_FOLLOWERS,
		'-'                                      => self::IDENT_LIKE_FOLLOWERS,
		WP_CSS_Token_Processor::TOKEN_NUMBER     => array(
			WP_CSS_Token_Processor::TOKEN_IDENT,
			WP_CSS_Token_Processor::TOKEN_FUNCTION,
			WP_CSS_Token_Processor::TOKEN_URL,
			WP_CSS_Token_Processor::TOKEN_BAD_URL,
			WP_CSS_Token_Processor::TOKEN_NUMBER,
			WP_CSS_Token_Processor::TOKEN_PERCENTAGE,
			WP_CSS_Token_Processor::TOKEN_DIMENSION,
			WP_CSS_Token_Processor::TOKEN_CDC,
			'%',
		),
		'@'                                      => array(
			WP_CSS_Token_Processor::TOKEN_IDENT,
			WP_CSS_Token_Processor::TOKEN_FUNCTION,
			WP_CSS_Token_Processor::TOKEN_URL,
			WP_CSS_Token_Processor::TOKEN_BAD_URL,
			'-',
			WP_CSS_Token_Processor::TOKEN_CDC,
		),
		'.'                                      => self::NUMERIC_TOKENS,
		'+'                                      => self::NUMERIC_TOKENS,
		'/'                                      => array( '*' ),
	);

	/**
	 * Second tokens of the marked pairs shared by the at-keyword, hash,
	 * dimension, `#` and `-` rows.
	 *
	 * @see WP_CSS_Token_Serializer::MARKED_PAIRS
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string[]
	 */
	private const IDENT_LIKE_FOLLOWERS = array(
		WP_CSS_Token_Processor::TOKEN_IDENT,
		WP_CSS_Token_Processor::TOKEN_FUNCTION,
		WP_CSS_Token_Processor::TOKEN_URL,
		WP_CSS_Token_Processor::TOKEN_BAD_URL,
		'-',
		WP_CSS_Token_Processor::TOKEN_NUMBER,
		WP_CSS_Token_Processor::TOKEN_PERCENTAGE,
		WP_CSS_Token_Processor::TOKEN_DIMENSION,
		WP_CSS_Token_Processor::TOKEN_CDC,
	);

	/**
	 * Second tokens of the marked pairs in the `.` and `+` rows.
	 *
	 * @see WP_CSS_Token_Serializer::MARKED_PAIRS
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string[]
	 */
	private const NUMERIC_TOKENS = array(
		WP_CSS_Token_Processor::TOKEN_NUMBER,
		WP_CSS_Token_Processor::TOKEN_PERCENTAGE,
		WP_CSS_Token_Processor::TOKEN_DIMENSION,
	);

	/**
	 * Text of the token types that have no value.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var array<string, string>
	 */
	private const FIXED_TEXT = array(
		WP_CSS_Token_Processor::TOKEN_COLON         => ':',
		WP_CSS_Token_Processor::TOKEN_SEMICOLON     => ';',
		WP_CSS_Token_Processor::TOKEN_COMMA         => ',',
		WP_CSS_Token_Processor::TOKEN_LEFT_PAREN    => '(',
		WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN   => ')',
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET  => '[',
		WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET => ']',
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACE    => '{',
		WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE   => '}',
		WP_CSS_Token_Processor::TOKEN_CDO           => '<!--',
		WP_CSS_Token_Processor::TOKEN_CDC           => '-->',
		WP_CSS_Token_Processor::TOKEN_BAD_STRING    => "\"\n",
		WP_CSS_Token_Processor::TOKEN_BAD_URL       => 'url(()',
	);

	/**
	 * Closing character of each token type that opens a block.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var array<string, string>
	 */
	private const BLOCK_CLOSERS = array(
		WP_CSS_Token_Processor::TOKEN_FUNCTION     => ')',
		WP_CSS_Token_Processor::TOKEN_LEFT_PAREN   => ')',
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET => ']',
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACE   => '}',
	);

	/**
	 * Serializes tokens as CSS text that parses to the same CSS.
	 *
	 * After filtering, the sequence must still be one the tokenizer can
	 * produce. For example, if a function token's decoded name matches
	 * `url` ASCII case-insensitively, keep the following string or bad
	 * string token with it. Keep the whitespace after a bad string or
	 * a backslash delimiter.
	 *
	 * This follows CSS Syntax Level 3 §9 Serialization:
	 *
	 * > The only requirement for serialization is that it must "round-trip" with parsing,
	 * > that is, parsing the stylesheet must produce the same data structures as
	 * > parsing, serializing, and parsing again,
	 * > except for consecutive `<whitespace-token>`s,
	 * > which may be collapsed into a single token.
	 *
	 * Comment tokens are dropped. Each run of whitespace, including a run
	 * broken by comments, is written as one space; a run is never removed.
	 * After a `\` delim or a bad string, the newline written with the token is
	 * the run.
	 *
	 * Tokens are written from their decoded values. Identifiers, function
	 * names, at-keywords, hash names, dimension units, strings and url values
	 * are escaped again, so `\66 oo` becomes `foo` and `"a&b"` becomes `"a\26 b"`.
	 *
	 * > A `<delim-token>` containing U+005C REVERSE SOLIDUS (\)
	 * > must be serialized as U+005C REVERSE SOLIDUS
	 * > followed by a newline.
	 * > (The tokenizer only ever emits such a token followed by a `<whitespace-token>`
	 * > that starts with a newline.)
	 *
	 * The newline is written whether or not whitespace follows the delim, and
	 * it reads back as a whitespace token, so whitespace after the delim adds no
	 * space: `a\` LF `b` and `{\` LF are written `a\` LF `b` and `{\` LF `}`.
	 * If a later step replaces the newline with a space, the `\` escapes the
	 * space, and `a\` LF `b` reads as the single identifier `a b`.
	 *
	 * > A `<hash-token>` with the "unrestricted" type flag may not need
	 * > as much escaping as the same token with the "id" type flag.
	 *
	 * A hash with the "id" flag is escaped as an identifier, so `#\31 a` stays
	 * `#\31 a`. A hash with the "unrestricted" flag may start with a digit or
	 * `-`, so `#1a` stays `#1a`.
	 *
	 * > The unit of a `<dimension-token>` may need escaping
	 * > to disambiguate with scientific notation.
	 *
	 * A unit that starts with `e`, an optional `-`, and a digit has the `e`
	 * escaped, so the unit `e3` is written `1\65 3`, not `1e3`.
	 *
	 * > For any consecutive pair of tokens,
	 * > if the first token shows up in the row headings of the following table,
	 * > and the second token shows up in the column headings,
	 * > and there’s a ✗ in the cell denoted by the intersection of the chosen row and column,
	 * > the pair of tokens must be serialized with a comment between them.
	 * >
	 * > […]
	 * >
	 * > Single characters in the row and column headings represent a `<delim-token>` with that value,
	 * > except for "(",
	 * > which represents a `(-token`.
	 *
	 *     ┌────────────┬───────┬──────────┬─────┬─────────┬───┬────────┬────────────┬───────────┬─────┬───┬───┬───┐
	 *     │            │ ident │ function │ url │ bad url │ - │ number │ percentage │ dimension │ CDC │ ( │ * │ % │
	 *     ├────────────┼───────┼──────────┼─────┼─────────┼───┼────────┼────────────┼───────────┼─────┼───┼───┼───┤
	 *     │ ident      │   ✗   │    ✗     │  ✗  │    ✗    │ ✗ │   ✗    │     ✗      │     ✗     │  ✗  │ ✗ │   │   │
	 *     │ at-keyword │   ✗   │    ✗     │  ✗  │    ✗    │ ✗ │   ✗    │     ✗      │     ✗     │  ✗  │   │   │   │
	 *     │ hash       │   ✗   │    ✗     │  ✗  │    ✗    │ ✗ │   ✗    │     ✗      │     ✗     │  ✗  │   │   │   │
	 *     │ dimension  │   ✗   │    ✗     │  ✗  │    ✗    │ ✗ │   ✗    │     ✗      │     ✗     │  ✗  │   │   │   │
	 *     │ #          │   ✗   │    ✗     │  ✗  │    ✗    │ ✗ │   ✗    │     ✗      │     ✗     │  ✗  │   │   │   │
	 *     │ -          │   ✗   │    ✗     │  ✗  │    ✗    │ ✗ │   ✗    │     ✗      │     ✗     │  ✗  │   │   │   │
	 *     │ number     │   ✗   │    ✗     │  ✗  │    ✗    │   │   ✗    │     ✗      │     ✗     │  ✗  │   │   │ ✗ │
	 *     │ @          │   ✗   │    ✗     │  ✗  │    ✗    │ ✗ │        │            │           │  ✗  │   │   │   │
	 *     │ .          │       │          │     │         │   │   ✗    │     ✗      │     ✗     │     │   │   │   │
	 *     │ +          │       │          │     │         │   │   ✗    │     ✗      │     ✗     │     │   │   │   │
	 *     │ /          │       │          │     │         │   │        │            │           │     │   │ ✗ │   │
	 *     └────────────┴───────┴──────────┴─────┴─────────┴───┴────────┴────────────┴───────────┴─────┴───┴───┴───┘
	 *
	 * Comments are not preserved, so an empty CSS comment is written between
	 * the tokens of a marked pair when no whitespace is between them.
	 *
	 * The table compares token types in pairs, so it misses two sequences that
	 * the tokenizer reads as a CDO or CDC token: `<`, `!` and a token that
	 * starts with `--`, which spell `<!--`, and an ident `--` followed by `>`,
	 * which spell `-->`. An empty CSS comment is written before the last token
	 * of each.
	 *
	 * Bad-string and bad-url tokens have no value. A bad string is written as
	 * a quote followed by a newline, where the tokenizer ends one; a bad url is
	 * written as `url(()`. Both re-tokenize as the same bad token. As after a
	 * `\` delim, whitespace after a bad string adds no space. If a later step
	 * replaces the newline after a bad string with a space, the quote starts a
	 * string that includes the text after it.
	 *
	 * Strings and urls cut off by the end of the input are written closed.
	 * Blocks still open at the end are closed in reverse order, so `a(b[c` is
	 * written `a(b[c])`.
	 *
	 * Pass a generator to avoid retaining every token in an array:
	 *
	 * ```php interactive
	 * $processor = WP_CSS_Token_Processor::create( 'url( a&b ) calc(1px  +  2px' );
	 * $tokens    = static function () use ( $processor ) {
	 *     while ( $processor->next_token() ) {
	 *         yield $processor->get_token();
	 *     }
	 * };
	 * echo WP_CSS_Token_Serializer::serialize( $tokens() );
	 * // Outputs: url(a\26 b) calc(1px + 2px)
	 * ```
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#serialization
	 *
	 * @since 7.3.0
	 *
	 * @param iterable<WP_CSS_Token> $tokens Tokens read by WP_CSS_Token_Processor::get_token().
	 * @return string CSS text.
	 */
	public static function serialize( iterable $tokens ): string {
		$output = '';

		// Closing characters of the open blocks, innermost last, and how many are open.
		$closers = '';
		$depth   = 0;

		// Pair key of the last token written, or the whitespace type after a space.
		$last = null;

		// Text of the last two tokens written, or a space after whitespace.
		$last_text        = '';
		$before_last_text = '';

		foreach ( $tokens as $token ) {
			$type = $token->get_type();

			if ( WP_CSS_Token_Processor::TOKEN_COMMENT === $type ) {
				continue;
			}

			if ( WP_CSS_Token_Processor::TOKEN_WHITESPACE === $type ) {
				if ( WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $last ) {
					// The newline that ends a `\` delim or a bad string is the whitespace.
					if ( ! str_ends_with( $last_text, "\n" ) ) {
						$output .= ' ';
					}
					$last             = WP_CSS_Token_Processor::TOKEN_WHITESPACE;
					$before_last_text = $last_text;
					$last_text        = ' ';
				}
				continue;
			}

			$key  = WP_CSS_Token_Processor::TOKEN_DELIM === $type ? $token->get_value() : $type;
			$text = self::serialize_token( $token );

			if (
				( null !== $last && isset( self::MARKED_PAIRS[ $last ] ) && in_array( $key, self::MARKED_PAIRS[ $last ], true ) ) ||
				// The table misses `<`, `!`, `--x`, which reads as `<!--`, and `--`, `>`, which reads as `-->`.
				( '<' === $before_last_text && '!' === $last_text && 0 === strncmp( $text, '--', 2 ) ) ||
				( '--' === $last_text && '>' === $text )
			) {
				$output .= '/**/';
			}

			$output          .= $text;
			$last             = $key;
			$before_last_text = $last_text;
			$last_text        = $text;

			if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
				$closers[ $depth ] = self::BLOCK_CLOSERS[ $type ];
				++$depth;
			} elseif ( $depth > 0 && $closers[ $depth - 1 ] === $text ) {
				// Only a closing token that matches the innermost block closes it.
				--$depth;
			}
		}

		$output .= strrev( substr( $closers, 0, $depth ) );
		return $output;
	}

	/**
	 * Serializes one token other than whitespace or a comment.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param WP_CSS_Token $token Token.
	 * @return string CSS text.
	 */
	private static function serialize_token( WP_CSS_Token $token ): string {
		$value = $token->get_value();

		switch ( $token->get_type() ) {
			case WP_CSS_Token_Processor::TOKEN_IDENT:
				return WP_CSS_Builder::ident( $value );

			case WP_CSS_Token_Processor::TOKEN_FUNCTION:
				return WP_CSS_Builder::ident( $value ) . '(';

			case WP_CSS_Token_Processor::TOKEN_AT_KEYWORD:
				return '@' . WP_CSS_Builder::ident( $value );

			case WP_CSS_Token_Processor::TOKEN_HASH:
				if ( WP_CSS_Token_Processor::FLAG_HASH_ID === $token->get_flag() ) {
					return '#' . WP_CSS_Builder::ident( $value );
				}

				return '#' . WP_CSS_Builder::escape_name( $value );

			case WP_CSS_Token_Processor::TOKEN_STRING:
				return WP_CSS_Builder::string( $value );

			case WP_CSS_Token_Processor::TOKEN_URL:
				return self::escape_url( $value );

			case WP_CSS_Token_Processor::TOKEN_NUMBER:
				return $value;

			case WP_CSS_Token_Processor::TOKEN_PERCENTAGE:
				return $value . '%';

			case WP_CSS_Token_Processor::TOKEN_DIMENSION:
				$unit = WP_CSS_Builder::ident( $token->get_unit() );
				// A unit that starts with `e`, an optional `-`, and a digit would read as an exponent.
				if ( 1 === preg_match( '/^[eE]-?[0-9]/', $unit ) ) {
					$unit = sprintf( '\\%x ', ord( $unit[0] ) ) . substr( $unit, 1 );
				}
				return $value . $unit;

			case WP_CSS_Token_Processor::TOKEN_DELIM:
				return '\\' === $value ? "\\\n" : $value;

			default:
				return self::FIXED_TEXT[ $token->get_type() ];
		}
	}

	/**
	 * Escapes a decoded value as an unquoted url.
	 *
	 * The code points an unquoted url cannot contain are hex-escaped: quotes,
	 * parentheses, `\`, whitespace and non-printable code points. So are the
	 * characters WP_CSS_Builder::string() escapes, including `< > & , ; { }`.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#consume-url-token
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $value Decoded value.
	 * @return string Url text, including `url(` and `)`.
	 */
	private static function escape_url( string $value ): string {
		$value  = wp_scrub_utf8( $value );
		$result = '';
		$length = strlen( $value );

		for ( $i = 0; $i < $length; $i++ ) {
			$byte = ord( $value[ $i ] );

			if ( 0x00 === $byte ) {
				$result .= "\u{FFFD}";
				continue;
			}

			if (
				$byte <= 0x20 ||
				0x7F === $byte ||
				false !== strpos( '"\'()\\<>&,;{}', $value[ $i ] )
			) {
				$result .= sprintf( '\\%x ', $byte );
				continue;
			}

			$result .= $value[ $i ];
		}

		return "url({$result})";
	}
}
