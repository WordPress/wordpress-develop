<?php
/**
 * CSS API: WP_CSS_Builder class
 *
 * @package WordPress
 * @subpackage CSS-API
 * @since 7.3.0
 */

/**
 * Writes PHP values as CSS text.
 *
 * To set a style attribute, pass the CSS directly to
 * WP_HTML_Tag_Processor::set_attribute(). The Tag Processor escapes
 * the attribute value.
 *
 * Example:
 *
 * ```php interactive
 * $style = 'font-family: ' . WP_CSS_Builder::string( 'Exo 2' ) . ', serif';
 * $tags  = new WP_HTML_Tag_Processor( '<p>Hello</p>' );
 * $tags->next_tag();
 * $tags->set_attribute( 'style', $style );
 * echo $tags->get_updated_html();
 * // Outputs: <p style="font-family: &quot;Exo 2&quot;, serif">Hello</p>
 * ```
 *
 * The builder escapes more characters than CSSOM requires.
 * The spelling of CSS escapes may change. For valid UTF-8, the CSS
 * reads back as the input value, except that U+0000 becomes U+FFFD.
 * An empty string passed to ident() produces no token.
 *
 * @since 7.3.0
 *
 * @link https://www.w3.org/TR/css-syntax-3/#escaping
 */
class WP_CSS_Builder {
	/**
	 * Writes a value as a quoted CSS string.
	 *
	 * The builder hex-escapes quotes, `\`, `< > & , ; { }`, U+0001 through
	 * U+001F and U+007F.
	 * The CSS text includes the opening and closing double quotes.
	 *
	 * CSSOM specifies how to serialize a null character in a string.
	 *
	 * > If the character is NULL (U+0000), then the REPLACEMENT CHARACTER (U+FFFD).
	 *
	 * The builder also replaces invalid UTF-8 with U+FFFD.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * echo 'content: ' . WP_CSS_Builder::string( 'Say "hi"' );
	 * // Outputs: content: "Say \22 hi\22 "
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://drafts.csswg.org/cssom/#serialize-a-string
	 * @link https://www.w3.org/TR/css-syntax-3/#escaping
	 *
	 * @param string $value Value the string should read back as.
	 * @return string Quoted CSS string.
	 */
	public static function string( string $value ): string {
		$value  = wp_scrub_utf8( $value );
		$result = '';
		$length = strlen( $value );

		for ( $i = 0; $i < $length; $i++ ) {
			$byte = ord( $value[ $i ] );

			// CSS preprocessing replaces NULL with U+FFFD.
			if ( 0x00 === $byte ) {
				$result .= "\u{FFFD}";
				continue;
			}

			if (
				$byte < 0x20 ||
				0x7F === $byte ||
				false !== strpos( '"\'\\<>&,;{}', $value[ $i ] )
			) {
				$result .= sprintf( '\\%x ', $byte );
				continue;
			}

			$result .= $value[ $i ];
		}

		return "\"{$result}\"";
	}

	/**
	 * Writes a URL as a CSS `url()` function holding a quoted string.
	 *
	 * CSS Values defines two forms of `url()`. The builder uses the string form.
	 *
	 * > `<url()> = url( <string> <url-modifier>* ) | <url-token>`
	 *
	 * Pass the URL as it should read back in CSS. This method escapes it
	 * with string() without validating or rewriting the URL. esc_url()
	 * can encode `&` as an HTML character reference and sanitize_url() can
	 * prepend `http://` to a relative URL such as `images/a.png`.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $url = 'images/a.png?w=1&h=2';
	 * if ( $url === wp_kses_bad_protocol( $url, wp_allowed_protocols() ) ) {
	 *     echo WP_CSS_Builder::url( $url );
	 * }
	 * // Outputs: url("images/a.png?w=1\26 h=2")
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-values-4/#urls
	 *
	 * @param string $url URL the function should read back as.
	 * @return string CSS `url()` function.
	 */
	public static function url( string $url ): string {
		return 'url(' . self::string( $url ) . ')';
	}

	/**
	 * Writes a value as a CSS identifier.
	 *
	 * Use this for a property name or a keyword. CSS Fonts allows two
	 * forms for a font family name.
	 *
	 * > `<font-family-name> = <string> | <custom-ident>+`
	 *
	 * For a literal name, use string(). In `font-family`, unquoted
	 * `serif` selects a generic family and `inherit` is a CSS-wide keyword.
	 *
	 * Code points that cannot appear at their position in an identifier
	 * are hex-escaped. An empty value returns an empty string, which is
	 * not an identifier.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * echo 'color: var(' . WP_CSS_Builder::ident( '--brand color' ) . ')';
	 * // Outputs: color: var(--brand\20 color)
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#ident-token-diagram
	 * @link https://www.w3.org/TR/css-syntax-3/#would-start-an-identifier
	 * @link https://www.w3.org/TR/css-syntax-3/#escaping
	 * @link https://drafts.csswg.org/cssom/#serialize-an-identifier
	 * @link https://www.w3.org/TR/css-fonts-4/#font-family-name-syntax
	 *
	 * @param string $value Value the identifier should read back as.
	 * @return string CSS identifier, or an empty string for an empty value.
	 */
	public static function ident( string $value ): string {
		// A lone `-` cannot start an identifier.
		if ( '-' === $value ) {
			return '\\2d ';
		}

		// A digit cannot start an identifier or follow a single leading hyphen.
		$digit_at = ( isset( $value[0] ) && '-' === $value[0] ) ? 1 : 0;
		if ( isset( $value[ $digit_at ] ) && $value[ $digit_at ] >= '0' && $value[ $digit_at ] <= '9' ) {
			return substr( $value, 0, $digit_at ) . sprintf( '\\%x ', ord( $value[ $digit_at ] ) ) . self::escape_name( substr( $value, $digit_at + 1 ) );
		}

		return self::escape_name( $value );
	}

	/**
	 * Escapes a name without applying the identifier start rules.
	 *
	 * An unrestricted hash can start with a digit or a hyphen followed by
	 * a digit, or consist of a lone hyphen. Escaping these as identifiers
	 * would change the hash type flag to `id`.
	 *
	 * Letters, digits, `-`, `_` and the non-ASCII ident code points are
	 * written as they are. All other code points are hex-escaped.
	 *
	 * The tokenizer reads every code point above U+007F as an identifier code
	 * point, as browsers do. CSS Syntax allows fewer, so the others are escaped
	 * and the output reads the same under both rules.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#non-ascii-ident-code-point
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param string $value Decoded name.
	 * @return string Escaped name.
	 */
	public static function escape_name( string $value ): string {
		$value  = wp_scrub_utf8( $value );
		$result = '';
		$length = strlen( $value );

		for ( $i = 0; $i < $length; $i++ ) {
			$byte = ord( $value[ $i ] );

			if ( 0x00 === $byte ) {
				$result .= "\u{FFFD}";
				continue;
			}

			if ( $byte >= 0x80 ) {
				// The value is valid UTF-8, so the leading byte gives the sequence length.
				$sequence_length = $byte >= 0xF0 ? 4 : ( $byte >= 0xE0 ? 3 : 2 );
				$code_point      = $byte & ( 0xFF >> ( $sequence_length + 1 ) );
				for ( $j = 1; $j < $sequence_length; $j++ ) {
					$code_point = ( $code_point << 6 ) | ( ord( $value[ $i + $j ] ) & 0x3F );
				}

				$result .= self::is_non_ascii_ident_code_point( $code_point )
					? substr( $value, $i, $sequence_length )
					: sprintf( '\\%x ', $code_point );
				$i      += $sequence_length - 1;
				continue;
			}

			if (
				( $byte >= 0x30 && $byte <= 0x39 ) || // 0-9
				( $byte >= 0x41 && $byte <= 0x5A ) || // A-Z
				( $byte >= 0x61 && $byte <= 0x7A ) || // a-z
				0x5F === $byte || // _
				0x2D === $byte // -
			) {
				$result .= $value[ $i ];
				continue;
			}

			$result .= sprintf( '\\%x ', $byte );
		}

		return $result;
	}

	/**
	 * Reports whether a code point above U+007F is a non-ASCII ident code point.
	 *
	 * @link https://www.w3.org/TR/css-syntax-3/#non-ascii-ident-code-point
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int $code_point Code point above U+007F.
	 * @return bool Whether the code point may appear unescaped in an identifier.
	 */
	private static function is_non_ascii_ident_code_point( int $code_point ): bool {
		return (
			0xB7 === $code_point ||
			( $code_point >= 0xC0 && $code_point <= 0xD6 ) ||
			( $code_point >= 0xD8 && $code_point <= 0xF6 ) ||
			( $code_point >= 0xF8 && $code_point <= 0x37D ) ||
			( $code_point >= 0x37F && $code_point <= 0x1FFF ) ||
			0x200C === $code_point ||
			0x200D === $code_point ||
			0x203F === $code_point ||
			0x2040 === $code_point ||
			( $code_point >= 0x2070 && $code_point <= 0x218F ) ||
			( $code_point >= 0x2C00 && $code_point <= 0x2FEF ) ||
			( $code_point >= 0x3001 && $code_point <= 0xD7FF ) ||
			( $code_point >= 0xF900 && $code_point <= 0xFDCF ) ||
			( $code_point >= 0xFDF0 && $code_point <= 0xFFFD ) ||
			$code_point >= 0x10000
		);
	}
}
