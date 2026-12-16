<?php
/**
 * HTML API: WP_HTML_Style_Attribute_Processor class
 *
 * @package WordPress
 * @subpackage HTML-API
 * @since 7.3.0
 */

/**
 * Core class used to inspect and modify CSS declarations in an HTML style attribute.
 *
 * The processor operates on the decoded CSS text value of a style attribute:
 * the CSS declaration-list contents of a declaration block, excluding the
 * delimiting braces. It does not parse HTML attribute syntax, decode character
 * references, or operate on raw HTML markup.
 *
 * Values read from {@see WP_HTML_Tag_Processor::get_attribute()} can be passed
 * to the constructor, and values returned by
 * {@see WP_HTML_Style_Attribute_Processor::get_updated_style()} can be passed
 * back to {@see WP_HTML_Tag_Processor::set_attribute()}. A missing (`null`) or
 * boolean (`true`) style attribute gives an empty style.
 *
 * Unlike associative-array based style helpers, this processor preserves the
 * declaration list model of CSS. Multiple declarations with the same property
 * name remain separate entries and can be inspected or changed individually.
 *
 * ## Setting a property
 *
 * Append the new declaration first. If the append succeeds, remove every
 * matching declaration in the input. The cursor skips appended declarations,
 * so the new declaration stays in place.
 *
 * ```php interactive
 * $replace_background_image = static function ( string $css, string $url ): string {
 *     $styles = new WP_HTML_Style_Attribute_Processor( $css );
 *     if ( ! $styles->append_declaration( 'background-image', WP_CSS_Builder::url( $url ) ) ) {
 *         return $css;
 *     }
 *
 *     while ( $styles->next_declaration( 'background-image' ) ) {
 *         if ( ! $styles->remove_declaration() ) {
 *             return $css;
 *         }
 *     }
 *
 *     $updated = $styles->get_updated_style();
 *     return null === $styles->get_last_error() ? $updated : $css;
 * };
 *
 * $css = 'background-image: url(a.png); color: red';
 * echo $replace_background_image( $css, 'https://example.com/b.png' );
 * // Outputs: color: red; background-image: url("https://example.com/b.png");
 * ```
 *
 * To set several properties, append all the new declarations before removing
 * any. The cursor moves forward only, so check all the names in one loop.
 * Use lowercase keys for ordinary properties and preserve the case of custom
 * property names to match get_property_name().
 * If any edit fails or the processor stops, keep the input unchanged.
 *
 * ```php interactive
 * $replace_properties = static function ( string $css, array $values ): string {
 *     $styles = new WP_HTML_Style_Attribute_Processor( $css );
 *     foreach ( $values as $name => $value ) {
 *         if ( ! $styles->append_declaration( $name, $value ) ) {
 *             return $css;
 *         }
 *     }
 *
 *     while ( $styles->next_declaration() ) {
 *         if ( isset( $values[ $styles->get_property_name() ] ) && ! $styles->remove_declaration() ) {
 *             return $css;
 *         }
 *     }
 *
 *     $updated = $styles->get_updated_style();
 *     return null === $styles->get_last_error() ? $updated : $css;
 * };
 *
 * $css    = 'color: red; width: 1px; COLOR: blue; height: 2px';
 * $values = array(
 *     'color' => 'green',
 *     'width' => '2px',
 * );
 * echo $replace_properties( $css, $values );
 * // Outputs: height: 2px; color: green; width: 2px;
 * ```
 *
 * At equal priority, the appended declaration overrides earlier declarations
 * that set the same property, including shorthands.
 *
 * - In `background-image: url(a); background: red`, setting `background-image`
 *   to `url(b)` gives `background: red; background-image: url(b);`, which shows
 *   image b.
 * - In `background-color: blue`, setting `background` to `url(c)` gives
 *   `background-color: blue; background: url(c);`. The shorthand resets the
 *   color.
 *
 * set_value() keeps the declaration where it is, so a later shorthand still
 * overrides it.
 *
 * ## Updated style
 *
 * Without edits, get_updated_style() returns the style unchanged. After an
 * edit, it returns the declarations CSS keeps, each ending in `;`, separated
 * by one space. Text CSS ignores, and comments and whitespace between
 * declarations, are left out.
 *
 * The processor reads the style once, forward, and keeps only the current
 * declaration. Its memory grows with the output and the appended
 * declarations, not with the number of declarations it reads.
 *
 * @since 7.3.0
 *
 * @see WP_CSS_Builder
 *
 * @phpstan-type Declaration array{name:string, name_start:int, value_start:int, value_end:int, important_start:int|null, important_end:int|null, after:int, text_end:int, closer:string|null, value_closer:string, semicolon:bool}
 */
class WP_HTML_Style_Attribute_Processor {
	/**
	 * CSS whitespace characters.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string
	 */
	private const WHITESPACE = " \t\n\r\f";

	/**
	 * Closing characters of the tokens that open a block.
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
	 * Characters of the tokens that close a block.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var array<string, string>
	 */
	private const CLOSING_CHARACTERS = array(
		WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN   => ')',
		WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET => ']',
		WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE   => '}',
	);

	/**
	 * Most blocks the processor reads open at once.
	 *
	 * @since 7.3.0
	 *
	 * @var int
	 */
	const MAX_NESTING_DEPTH = 10000;

	/**
	 * Indicates that the style opens more than MAX_NESTING_DEPTH blocks at
	 * once, and the processor has stopped.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_HTML_Style_Attribute_Processor::get_last_error()
	 *
	 * @var string
	 */
	const ERROR_EXCEEDED_MAX_NESTING_DEPTH = 'exceeded-max-nesting-depth';

	/**
	 * Decoded style attribute value.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string
	 */
	private $style;

	/**
	 * Tokenizer over the style, positioned after the current declaration.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var WP_CSS_Token_Processor
	 */
	private $scanner;

	/**
	 * Byte offset in the style where the scanner reads next.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int
	 */
	private $cursor_at = 0;

	/**
	 * Current declaration, or null when the cursor is not on a declaration.
	 *
	 * The offsets index the style, or the current declaration's text after
	 * an edit.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @see WP_HTML_Style_Attribute_Processor::scan_declaration()
	 *
	 * @var array|null
	 * @phpstan-var Declaration|null
	 */
	private $current = null;

	/**
	 * Text of the current declaration after an edit, or null when its offsets
	 * index the style.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null
	 */
	private $current_text = null;

	/**
	 * Updated style text of the declarations before the current one, or null
	 * when nothing has been edited.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null
	 */
	private $output = null;

	/**
	 * Why the processor stopped, or null when it has not.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string|null
	 */
	private $last_error = null;

	/**
	 * Byte offset in the style where the text the processor stopped in
	 * starts, or null when it has not stopped.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $stopped_at = null;

	/**
	 * Byte offset in the text where the last scan_declaration() call reached
	 * the depth limit, or null when it did not.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var int|null
	 */
	private $limit_at = null;

	/**
	 * Whether the style after the cursor stays within the depth limit, or
	 * null before append_declaration() first reads it.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var bool|null
	 */
	private $is_rest_within_limit = null;

	/**
	 * Appended declarations, separated by a space.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @var string
	 */
	private $appended = '';

	/**
	 * Constructor.
	 *
	 * `true` and `null` give an empty style.
	 *
	 * @since 7.3.0
	 *
	 * @param string|true|null $decoded_css_text Decoded CSS text value from a style attribute.
	 */
	public function __construct( $decoded_css_text ) {
		if ( true === $decoded_css_text || null === $decoded_css_text ) {
			$decoded_css_text = '';
		}

		if ( ! is_string( $decoded_css_text ) ) {
			throw new TypeError( __METHOD__ . '(): Argument #1 ($decoded_css_text) must be of type string|true|null' );
		}

		$this->style   = $decoded_css_text;
		$this->scanner = WP_CSS_Token_Processor::create( $decoded_css_text );
	}

	/**
	 * Gives the clone an independent cursor at the same declaration.
	 *
	 * @since 7.3.0
	 */
	public function __clone(): void {
		$this->scanner = clone $this->scanner;
	}

	/**
	 * Moves to the next declaration in the style attribute value.
	 *
	 * When a property name is provided, normal CSS properties are matched
	 * ASCII-case-insensitively while custom properties are matched exactly.
	 *
	 * The cursor reads the style passed to the constructor. It does not visit
	 * declarations added by append_declaration().
	 *
	 * When the style opens more than MAX_NESTING_DEPTH blocks at once, the
	 * processor stops: this and every later call return false, and
	 * get_last_error() returns ERROR_EXCEEDED_MAX_NESTING_DEPTH.
	 *
	 * @since 7.3.0
	 *
	 * @param string|null $property_name Optional declaration property name to match.
	 * @return bool Whether a matching declaration was found.
	 */
	public function next_declaration( ?string $property_name = null ): bool {
		if ( null !== $this->last_error ) {
			return false;
		}

		if ( null !== $this->current ) {
			if ( null !== $this->output ) {
				self::join( $this->output, $this->get_declaration_text( $this->current, $this->current_text ?? $this->style ) );
			}
			$this->current      = null;
			$this->current_text = null;
		}

		while ( null !== ( $declaration = $this->scan_declaration( $this->scanner, $this->style ) ) ) {
			$this->cursor_at = $declaration['after'];

			if (
				null === $property_name ||
				$this->matches_property_name( $declaration['name'], $property_name )
			) {
				$this->current = $declaration;
				return true;
			}

			if ( null !== $this->output ) {
				self::join( $this->output, $this->get_declaration_text( $declaration, $this->style ) );
			}
		}

		if ( null !== $this->limit_at ) {
			$this->stop( $this->limit_at );
		}

		$this->cursor_at = $this->stopped_at ?? strlen( $this->style );
		return false;
	}

	/**
	 * Gets the current declaration's property name.
	 *
	 * @since 7.3.0
	 *
	 * @return string|null Property name, or null when not on a declaration.
	 */
	public function get_property_name(): ?string {
		return null === $this->current ? null : $this->current['name'];
	}

	/**
	 * Indicates whether the current declaration has an !important priority.
	 *
	 * @since 7.3.0
	 *
	 * @return bool|null Whether the current declaration has an !important priority,
	 *                   or null when not on a declaration.
	 */
	public function is_important(): ?bool {
		return null === $this->current ? null : null !== $this->current['important_start'];
	}

	/**
	 * Gets the current declaration's value as CSS tokens, one at a time.
	 *
	 * The generator yields the declaration value only. Leading and trailing
	 * whitespace and comments and the `!important` priority are excluded;
	 * whitespace and comments between value tokens are included. It yields
	 * nothing when the declaration has no value tokens, as in `color:;`.
	 *
	 *     color:  red  blue !important;
	 *             ╰───┬───╯
	 *     The value tokens are `red`, a whitespace token and `blue`.
	 *
	 * Token offsets index the text the tokens are read from. That is the
	 * text passed to the constructor, or, after set_value() or
	 * set_important() changes the current declaration, the declaration's
	 * new text as serialize_declaration() would start it:
	 *
	 *     $styles = new WP_HTML_Style_Attribute_Processor( 'color: red; width: 1px' );
	 *     $styles->next_declaration();
	 *     $styles->set_value( 'blue' );
	 *     // The token `blue` starts at byte 7 of `color: blue;`.
	 *     $styles->next_declaration();
	 *     // The token `1px` starts at byte 19 of the constructor's text.
	 *
	 * The generator reads the text the current declaration has when this
	 * method is called. A change made after the call does not change the
	 * tokens it yields. To read the value after a change, call this method
	 * again.
	 *
	 * Each token is created when the generator reaches it, so reading a value
	 * one token at a time keeps one token in memory. To read the tokens more
	 * than once, collect them with `iterator_to_array()`.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $styles = new WP_HTML_Style_Attribute_Processor( 'margin: 1px  2px !important' );
	 * $styles->next_declaration();
	 * foreach ( $styles->get_value_tokens() as $token ) {
	 *     echo $token->get_type() . ' at byte ' . $token->get_start() . "\n";
	 * }
	 * // Outputs:
	 * // dimension-token at byte 8
	 * // whitespace-token at byte 11
	 * // dimension-token at byte 13
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @return Generator<int, WP_CSS_Token, mixed, void>|null Value tokens, or null when not on a declaration.
	 */
	public function get_value_tokens(): ?Generator {
		if ( null === $this->current ) {
			return null;
		}

		return $this->generate_value_tokens( $this->current, $this->current_text ?? $this->style );
	}

	/**
	 * Gets the current declaration's value as serialize_declaration() writes it.
	 *
	 * The value is written from the tokens get_value_tokens() yields:
	 * comments are dropped, each whitespace run becomes one space, and blocks
	 * left open at the end of the style are closed. The `!important`
	 * priority is not part of the value; is_important() reports it. The
	 * value is an empty string when the declaration has no value tokens, as
	 * in `color:;`.
	 *
	 * Example:
	 *
	 * ```php interactive
	 * $styles = new WP_HTML_Style_Attribute_Processor( 'margin: 1px  2px !important; width: calc(1px + (2px' );
	 * while ( $styles->next_declaration() ) {
	 *     echo $styles->get_value() . "\n";
	 * }
	 * // Outputs:
	 * // 1px 2px
	 * // calc(1px + (2px))
	 * ```
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Serializer::serialize()
	 *
	 * @return string|null Value text, or null when not on a declaration.
	 */
	public function get_value(): ?string {
		if ( null === $this->current ) {
			return null;
		}

		return $this->get_serialized_value( $this->current, $this->current_text ?? $this->style );
	}

	/**
	 * Serializes the current declaration.
	 *
	 * The property name is escaped as an identifier, and the value is written
	 * from its tokens: comments are dropped, each whitespace run becomes one
	 * space, and blocks left open at the end of the style are closed. The
	 * result is `name: value;` or `name: value !important;`, as in CSSOM, and
	 * CSS reads it as the same declaration.
	 *
	 * @since 7.3.0
	 *
	 * @see WP_CSS_Token_Serializer::serialize()
	 *
	 * @return string|null Declaration text, or null when not on a declaration.
	 */
	public function serialize_declaration(): ?string {
		if ( null === $this->current ) {
			return null;
		}

		return $this->serialize_declaration_from_tokens( $this->current, $this->current_text ?? $this->style );
	}

	/**
	 * Sets the value of the current declaration.
	 *
	 * The declaration is written as serialize_declaration() writes it: the
	 * name is escaped as an identifier and the value is written from its
	 * tokens.
	 *
	 * @since 7.3.0
	 *
	 * @param string    $value     CSS declaration value, without the property name.
	 * @param bool|null $important Optional. Whether the declaration should be important.
	 *                             Defaults to preserving the current priority.
	 * @return bool Whether the current declaration was updated.
	 */
	public function set_value( string $value, ?bool $important = null ): bool {
		$declaration = $this->current;
		if ( null === $declaration || null !== $this->last_error || ! $this->is_valid_declaration_value( $value ) ) {
			return false;
		}

		$is_important = $important ?? ( null !== $declaration['important_start'] );
		$serialized   = $this->serialize_value( $value );
		$text         = $this->format_declaration( WP_CSS_Token_Serializer::escape_ident( $declaration['name'] ), $serialized, $is_important );
		$updated      = $this->parse_declaration_text( $text );
		if (
			null === $updated ||
			$updated['name'] !== $declaration['name'] ||
			( null !== $updated['important_start'] ) !== $is_important ||
			self::get_value_text( $updated, $text ) !== $serialized
		) {
			return false;
		}

		$this->replace_current_declaration( $updated, $text );

		return true;
	}

	/**
	 * Sets the !important priority of the current declaration.
	 *
	 * Adding the priority writes ` !important` before the declaration's
	 * final `;`. Removing it ends the declaration after its value.
	 *
	 * On a declaration, the call always succeeds, and the new text reads as a
	 * declaration with the same name and value and the requested priority.
	 * The text before the inserted ` !important` or `;` ends in a token that
	 * the next character does not extend: text left open at the end of the
	 * style is closed first, a token that ends in an escape at the end of the
	 * style is written from its tokens, and a value that ends in a `\` delim
	 * keeps the newline after the `\`.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $important Whether the declaration should be important.
	 * @return bool Whether the current declaration priority is set as requested.
	 */
	public function set_important( bool $important ): bool {
		$declaration = $this->current;
		if ( null === $declaration || null !== $this->last_error ) {
			return false;
		}

		$is_important = null !== $declaration['important_start'];
		if ( $is_important === $important ) {
			return true;
		}

		$source = $this->current_text ?? $this->style;
		$text   = $important
			? substr( $this->get_declaration_text( $declaration, $source ), 0, -1 ) . ' !important;'
			: substr( $source, $declaration['name_start'], $declaration['value_end'] - $declaration['name_start'] ) . $declaration['value_closer'] . ';';

		$updated = $this->scan_declaration( WP_CSS_Token_Processor::create( $text ), $text );

		// The new text must read as a declaration.
		if ( null === $updated ) {
			return false;
		}

		$this->replace_current_declaration( $updated, $text );

		return true;
	}

	/**
	 * Removes the current declaration from the style attribute value.
	 *
	 * Only the current declaration is removed. Other declarations with the same
	 * property name remain in place.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether the current declaration was removed.
	 */
	public function remove_declaration(): bool {
		if ( null === $this->current || null !== $this->last_error ) {
			return false;
		}

		$this->start_output();
		$this->current      = null;
		$this->current_text = null;

		return true;
	}

	/**
	 * Appends a declaration to the style attribute value.
	 *
	 * Appending does not remove or replace existing declarations with the same
	 * property name. The declaration is written as serialize_declaration()
	 * writes it: the name is escaped as an identifier and the value is
	 * written from its tokens.
	 *
	 * The cursor does not visit appended declarations. To read them, create
	 * a processor for the text get_updated_style() returns.
	 *
	 * When the style after the cursor is longer than MAX_NESTING_DEPTH
	 * bytes, the first append reads it to its end, keeping no tokens. A
	 * shorter text is not read, since each block it opens takes at least one
	 * byte. When the text opens more than MAX_NESTING_DEPTH blocks at once,
	 * this and every later append return false and append nothing. The
	 * processor does not stop until the cursor or get_updated_style()
	 * reaches that text. An append that returns true is in the output of
	 * get_updated_style().
	 *
	 * @since 7.3.0
	 *
	 * @param string $property_name CSS property name.
	 * @param string $value         CSS declaration value, without the property name.
	 * @param bool   $important     Optional. Whether the declaration should be important. Default false.
	 * @return bool Whether the declaration was appended.
	 */
	public function append_declaration( string $property_name, string $value, bool $important = false ): bool {
		if (
			null !== $this->last_error ||
			'' === trim( $value, self::WHITESPACE ) ||
			! $this->is_valid_property_name( $property_name ) ||
			! $this->is_valid_declaration_value( $value )
		) {
			return false;
		}

		$name       = $this->is_custom_property_name( $property_name ) ? $property_name : strtolower( $property_name );
		$serialized = $this->serialize_value( $value );
		$text       = $this->format_declaration( WP_CSS_Token_Serializer::escape_ident( $name ), $serialized, $important );
		$parsed     = $this->parse_declaration_text( $text );
		if (
			null === $parsed ||
			$parsed['name'] !== $name ||
			( null !== $parsed['important_start'] ) !== $important ||
			self::get_value_text( $parsed, $text ) !== $serialized ||
			! $this->is_rest_within_limit()
		) {
			return false;
		}

		$this->start_output();
		self::join( $this->appended, $text );

		return true;
	}

	/**
	 * Returns the updated decoded CSS text value for the style attribute.
	 *
	 * Without edits, this is the text passed to the constructor. After an
	 * edit, the style is written as a CSSOM declaration block: each
	 * declaration CSS reads, in order, separated by one space and ending in
	 * `;`. Text CSS ignores, comments and whitespace between declarations
	 * are left out:
	 *
	 *     /* a *\/ color: red /* b *\/ ;  }x;  width: 1px
	 *     Removing `color` gives `width: 1px;`.
	 *
	 * A declaration that was not edited keeps its text from the name to the
	 * end of the value or priority, comments inside the value included. At
	 * the end of the style, the strings, comments, URLs and blocks left open
	 * are closed, and a `\` that ends a string is dropped:
	 *
	 *     --a: f(x /* c
	 *     Appending `e: f` gives `--a: f(x /* c*\/); e: f;`.
	 *
	 * A declaration that ends in an escape at the end of the style, such as
	 * `width: 1px\`, is written as serialize_declaration() writes it. An
	 * edited or appended declaration is written as serialize_declaration()
	 * writes it, except that set_important() keeps the rest of the
	 * declaration's text. When every declaration is removed, the result is
	 * an empty string.
	 *
	 * After an edit, get_updated_style() reads the style after the cursor.
	 * When that text opens more than MAX_NESTING_DEPTH blocks at once, the
	 * processor stops there, as it does when next_declaration() reaches it.
	 * After the processor stops, this is the style passed to the
	 * constructor when nothing was edited. Otherwise it is the updated
	 * style up to the declaration, at-rule or ignored text the processor
	 * stopped in, then the style from the start of that text, unchanged.
	 * That text can contain declarations the processor never read:
	 *
	 *     a: b; width: ((((…; c: d
	 *     Setting `a` to `x` gives `a: x; width: ((((…; c: d`.
	 *
	 * Check get_last_error() to learn whether the processor stopped.
	 *
	 * @since 7.3.0
	 *
	 * @return string Updated decoded CSS text value for the style attribute.
	 */
	public function get_updated_style(): string {
		if ( null === $this->output ) {
			return $this->style;
		}

		$style = $this->output;

		if ( null !== $this->current ) {
			self::join( $style, $this->get_declaration_text( $this->current, $this->current_text ?? $this->style ) );
		}

		$length = ( $this->stopped_at ?? strlen( $this->style ) ) - $this->cursor_at;
		if ( $length > 0 ) {
			$processor = WP_CSS_Token_Processor::create( $this->style )->create_range_processor( $this->cursor_at, $length );
			while ( null !== ( $declaration = $this->scan_declaration( $processor, $this->style ) ) ) {
				self::join( $style, $this->get_declaration_text( $declaration, $this->style ) );
			}

			if ( null !== $this->limit_at ) {
				$this->stop( $this->limit_at );
				$this->output    = $style;
				$this->cursor_at = $this->limit_at;
			}
		}

		if ( null !== $this->stopped_at ) {
			self::join( $style, substr( $this->style, $this->stopped_at ) );
		}

		if ( '' !== $this->appended ) {
			self::join( $style, $this->appended );
		}

		return $style;
	}

	/**
	 * Returns why the processor stopped, if it did.
	 *
	 * The processor stops when next_declaration() or get_updated_style()
	 * reads text that opens more than MAX_NESTING_DEPTH blocks at once. After
	 * that, next_declaration() and the edits return false.
	 * get_updated_style() keeps the edits made before the stop and copies
	 * the style from the start of the text the processor stopped in,
	 * unchanged. That text can contain declarations the processor never
	 * read. To refuse such a style, check this method after
	 * get_updated_style().
	 *
	 * Example:
	 *
	 *     $styles = new WP_HTML_Style_Attribute_Processor( 'width: ' . str_repeat( '(', 10001 ) );
	 *     false === $styles->next_declaration();
	 *     WP_HTML_Style_Attribute_Processor::ERROR_EXCEEDED_MAX_NESTING_DEPTH === $styles->get_last_error();
	 *
	 * @since 7.3.0
	 *
	 * @see WP_HTML_Style_Attribute_Processor::ERROR_EXCEEDED_MAX_NESTING_DEPTH
	 *
	 * @return string|null The error, or null when the processor has not stopped.
	 */
	public function get_last_error(): ?string {
		return $this->last_error;
	}

	/**
	 * Stops the processor at the depth limit.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param int $at Byte offset in the style where the text the processor stopped in starts.
	 */
	private function stop( int $at ): void {
		$this->last_error   = self::ERROR_EXCEEDED_MAX_NESTING_DEPTH;
		$this->stopped_at   = $at;
		$this->current      = null;
		$this->current_text = null;
	}

	/**
	 * Checks whether the style after the cursor stays within the depth limit.
	 *
	 * Reads the rest of the style once, keeping no tokens, when it is longer
	 * than MAX_NESTING_DEPTH bytes.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @return bool Whether the rest of the style opens at most MAX_NESTING_DEPTH blocks at once.
	 */
	private function is_rest_within_limit(): bool {
		if ( null === $this->is_rest_within_limit ) {
			$length = strlen( $this->style ) - $this->cursor_at;

			// Text of at most MAX_NESTING_DEPTH bytes cannot open more blocks than that.
			if ( $length <= self::MAX_NESTING_DEPTH ) {
				$this->is_rest_within_limit = true;
				return true;
			}

			$processor = WP_CSS_Token_Processor::create( $this->style )->create_range_processor( $this->cursor_at, $length );
			while ( null !== $this->scan_declaration( $processor, $this->style ) ) {
				continue;
			}

			$this->is_rest_within_limit = null === $this->limit_at;
		}

		return $this->is_rest_within_limit;
	}

	/**
	 * Reads tokens up to the end of the next declaration CSS keeps.
	 *
	 * Every declaration starts between declarations with no block open, so
	 * a scan can start at any declaration boundary. The scan keeps no tokens.
	 *
	 * - `$state` is the part of the declaration list that the token is in:
	 *   `list` between declarations, `at-rule` in an at-rule, `name` after a
	 *   property name, `value` after the colon of a declaration, and `skip` in
	 *   text that is not a declaration.
	 * - `$closers` is a stack of the closing characters of the open blocks,
	 *   innermost last, one byte per block. `$depth` is its height; bytes at
	 *   `$depth` and after are not used.
	 *
	 * A token that opens a block pushes its closing character. A closing token
	 * pops only when it matches the innermost block. Otherwise it is part of
	 * that block, as CSS Syntax reads it:
	 *
	 *     --x: ( [ ) ] );
	 *          │ │ │ │ ╰─ matches ")": closers ""
	 *          │ │ │ ╰─── matches "]": closers ")"
	 *          │ │ ╰───── does not match "]": closers ")]"
	 *          │ ╰─────── push "]": closers ")]"
	 *          ╰───────── push ")": closers ")"
	 *
	 * Only a semicolon at depth 0 ends a declaration. In a value, a closing
	 * token that does not match makes CSS drop the declaration, as does a bad
	 * string, a bad URL or a `!` at depth 0 that does not start the priority.
	 *
	 * The priority is a `!` delim and an `important` ident, the last two
	 * tokens of the value at depth 0. An `important` ident right after a `!`
	 * at depth 0 sets `$important_start`, `$important_end` and
	 * `$important_value_end`, where the value ends without the priority. Any
	 * later token at depth 0 clears them:
	 *
	 *     a: b (c) ! important;
	 *             ││          ╰─ $important_end
	 *             │╰──────────── $important_start
	 *             ╰───────────── $important_value_end
	 *
	 * The result gives the text get_updated_style() writes for the
	 * declaration: the text from `name_start` to `text_end`, then `closer`,
	 * then `;`. A null `closer` means the declaration is written from its
	 * tokens. `value_closer` is the newline after a value that ends in a `\`
	 * delim, which keeps the `\` from escaping the `;`.
	 *
	 * A token that would open more than MAX_NESTING_DEPTH blocks ends the
	 * scan: it sets `limit_at` to the start of the declaration, at-rule or
	 * ignored text the token is in, and returns null.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param WP_CSS_Token_Processor $processor Tokenizer at a declaration boundary.
	 * @param string                 $text      Text the tokenizer reads.
	 * @return array|null Declaration offsets in the text, or null at the end of the input or the depth limit.
	 * @phpstan-return Declaration|null
	 */
	private function scan_declaration( WP_CSS_Token_Processor $processor, string $text ): ?array {
		$this->limit_at = null;

		$text_length = strlen( $text );
		$state       = 'list';
		$closers     = '';
		$depth       = 0;
		$type        = null;
		$start       = 0;
		$end         = 0;
		$terminated  = true;

		$item_start             = 0;
		$ends_at_block_end      = false;
		$is_custom              = false;
		$name_start             = 0;
		$name_end               = 0;
		$colon_end              = 0;
		$value_start            = 0;
		$value_end              = null;
		$value_closer           = '';
		$is_valid               = true;
		$has_block              = false;
		$other_count            = 0;
		$bang_count             = 0;
		$bang_start             = null;
		$bang_value_end         = null;
		$bang_value_closer      = '';
		$important_start        = null;
		$important_end          = null;
		$important_value_end    = null;
		$important_value_closer = '';

		while ( true ) {
			$has_token = $processor->next_token();
			$ends      = ! $has_token;

			if ( $has_token ) {
				$type       = $processor->get_token_type();
				$start      = $processor->get_token_start();
				$end        = $start + $processor->get_token_length();
				$is_ignored = WP_CSS_Token_Processor::TOKEN_WHITESPACE === $type || WP_CSS_Token_Processor::TOKEN_COMMENT === $type;

				// Only a token that reaches the end of the input can be left open.
				if ( $end === $text_length ) {
					$terminated = $processor->get_token()->is_terminated();
				}

				if ( 'list' === $state ) {
					if ( $is_ignored || WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
						continue;
					}

					$item_start = $start;

					if ( WP_CSS_Token_Processor::TOKEN_AT_KEYWORD === $type ) {
						$state             = 'at-rule';
						$ends_at_block_end = false;
						continue;
					}

					// A declaration starts with its name.
					$state = 'skip';
					if ( WP_CSS_Token_Processor::TOKEN_IDENT === $type ) {
						$state           = 'name';
						$is_custom       = $this->is_custom_property_name( (string) $processor->get_token()->get_value() );
						$name_start      = $start;
						$name_end        = $end;
						$value_end       = null;
						$value_closer    = '';
						$is_valid        = true;
						$has_block       = false;
						$other_count     = 0;
						$bang_count      = 0;
						$bang_start      = null;
						$important_start = null;
						$important_end   = null;
					}
				} elseif ( 0 === $depth && WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
					$ends = true;
				} elseif ( ! $is_ignored ) {
					if ( 'name' === $state ) {
						$state     = WP_CSS_Token_Processor::TOKEN_COLON === $type ? 'value' : 'skip';
						$colon_end = $end;
					} elseif ( 'value' === $state ) {
						if ( null === $value_end ) {
							$value_start = $start;
						}

						if ( 0 === $depth ) {
							if ( WP_CSS_Token_Processor::TOKEN_LEFT_BRACE === $type ) {
								$has_block = true;
							} else {
								++$other_count;
							}

							$important_start = null;
							$important_end   = null;
							if ( null !== $bang_start && WP_CSS_Token_Processor::TOKEN_IDENT === $type && $this->is_important_keyword( $processor, $text ) ) {
								$important_start        = $bang_start;
								$important_end          = $end;
								$important_value_end    = $bang_value_end;
								$important_value_closer = $bang_value_closer;
							}

							$bang_start = null;
							if ( WP_CSS_Token_Processor::TOKEN_DELIM === $type && '!' === $text[ $start ] ) {
								$bang_start        = $start;
								$bang_value_end    = $value_end;
								$bang_value_closer = $value_closer;
								++$bang_count;
							}
						}

						if (
							WP_CSS_Token_Processor::TOKEN_BAD_STRING === $type ||
							WP_CSS_Token_Processor::TOKEN_BAD_URL === $type
						) {
							$is_valid = false;
						}

						$value_end = $end;

						// A `\` delim is always followed by a newline, which keeps it from escaping what follows.
						$value_closer = WP_CSS_Token_Processor::TOKEN_DELIM === $type && '\\' === $text[ $start ]
							? substr( $text, $end, 1 )
							: '';
					} elseif ( 'at-rule' === $state && 0 === $depth && WP_CSS_Token_Processor::TOKEN_LEFT_BRACE === $type ) {
						// An at-rule ends at a semicolon or after its `{}` block.
						$ends_at_block_end = true;
					}
				}

				if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
					if ( self::MAX_NESTING_DEPTH === $depth ) {
						$this->limit_at = $item_start;
						return null;
					}
					$closers[ $depth ] = self::BLOCK_CLOSERS[ $type ];
					++$depth;
				} elseif ( isset( self::CLOSING_CHARACTERS[ $type ] ) ) {
					if ( $depth > 0 && self::CLOSING_CHARACTERS[ $type ] === $closers[ $depth - 1 ] ) {
						--$depth;
						if ( 0 === $depth && 'at-rule' === $state && $ends_at_block_end ) {
							$state = 'list';
						}
					} elseif ( 'value' === $state ) {
						$is_valid = false;
					}
				}
			}

			if ( ! $ends ) {
				continue;
			}

			// A semicolon at depth 0 or the end of the input ends a declaration or an at-rule.
			if ( 'value' === $state ) {
				if ( null !== $important_start ) {
					$value_end    = $important_value_end;
					$value_closer = $important_value_closer;
					$other_count -= 2;
					--$bang_count;
				}

				if ( null === $value_end ) {
					$value_start  = $colon_end;
					$value_end    = $colon_end;
					$value_closer = '';
				}

				/*
				 * CSS drops the declaration for a `!` outside the priority and,
				 * except in a custom property, for a `{}` block that is not the
				 * whole value.
				 */
				if ( $is_valid && 0 === $bang_count && ( ! $has_block || 0 === $other_count || $is_custom ) ) {
					$text_end = $important_end ?? $value_end;
					$closer   = null === $important_start ? $value_closer : '';

					if ( ! $has_token && null === $important_start ) {
						// Text in a block left open at the end of the input stays in the block.
						if ( $depth > 0 ) {
							$text_end = $end;
							$closer   = '';
						}

						if ( $text_end === $end && ! $terminated ) {
							$closer = $this->get_end_of_input_closer( $text, $type, $start, $end, $text_end );
						} elseif ( $text_end === $end && WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $type && self::ends_in_escape( $text, $start, $end ) ) {
							$closer = null;
						}

						if ( null !== $closer ) {
							$closer .= strrev( substr( $closers, 0, $depth ) );
						}
					}

					return array(
						'name'            => $this->decode_property_name( $text, $name_start, $name_end ),
						'name_start'      => $name_start,
						'value_start'     => $value_start,
						'value_end'       => $value_end,
						'important_start' => $important_start,
						'important_end'   => $important_end,
						'after'           => $end,
						'text_end'        => $text_end,
						'closer'          => $closer,
						'value_closer'    => $value_closer,
						'semicolon'       => $has_token,
					);
				}
			}

			if ( ! $has_token ) {
				return null;
			}

			$state = 'list';
		}
	}

	/**
	 * Gets the text that closes a string, URL or comment left open at the end of the input.
	 *
	 * A `\` at the end of a string escapes nothing, so it is dropped. A `\`
	 * at the end of a URL is read as U+FFFD, and no text after it closes the
	 * URL.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $text     Text the token is in.
	 * @param string $type     Token type.
	 * @param int    $start    Byte offset of the token.
	 * @param int    $end      Byte offset after the token, the end of the input.
	 * @param int    $text_end Byte offset where the written text ends. Moves before a dropped `\`.
	 * @return string|null Closing text, or null when the declaration must be written from its tokens.
	 */
	private function get_end_of_input_closer( string $text, string $type, int $start, int $end, int &$text_end ): ?string {
		switch ( $type ) {
			case WP_CSS_Token_Processor::TOKEN_COMMENT:
				return '*/';

			case WP_CSS_Token_Processor::TOKEN_STRING:
				if ( self::ends_in_escape( $text, $start, $end ) ) {
					--$text_end;
				}

				// The string ends with the quote it starts with.
				return $text[ $start ];

			case WP_CSS_Token_Processor::TOKEN_URL:
				return self::ends_in_escape( $text, $start, $end ) ? null : ')';

			default:
				return '';
		}
	}

	/**
	 * Checks whether a token ends in a `\` that is not escaped.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $text  Text the token is in.
	 * @param int    $start Byte offset of the token.
	 * @param int    $end   Byte offset after the token.
	 * @return bool Whether the token ends in an odd run of `\`.
	 */
	private static function ends_in_escape( string $text, int $start, int $end ): bool {
		$backslashes = 0;
		while ( $end > $start && '\\' === $text[ $end - 1 ] ) {
			--$end;
			++$backslashes;
		}

		return 1 === $backslashes % 2;
	}

	/**
	 * Gets the text get_updated_style() writes for a declaration.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param array  $declaration Declaration from scan_declaration().
	 * @phpstan-param Declaration $declaration
	 * @param string $text        Text the declaration's offsets index.
	 * @return string Declaration text ending in `;`.
	 */
	private function get_declaration_text( array $declaration, string $text ): string {
		if ( null === $declaration['closer'] ) {
			return $this->serialize_declaration_from_tokens( $declaration, $text );
		}

		return substr( $text, $declaration['name_start'], $declaration['text_end'] - $declaration['name_start'] ) . $declaration['closer'] . ';';
	}

	/**
	 * Gets a declaration's value text, with the newline after a final `\` delim.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param array  $declaration Declaration from scan_declaration().
	 * @phpstan-param Declaration $declaration
	 * @param string $text        Text the declaration's offsets index.
	 * @return string Value text.
	 */
	private static function get_value_text( array $declaration, string $text ): string {
		return substr( $text, $declaration['value_start'], $declaration['value_end'] - $declaration['value_start'] ) . $declaration['value_closer'];
	}

	/**
	 * Writes a declaration from its tokens, as serialize_declaration() does.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param array  $declaration Declaration from scan_declaration().
	 * @phpstan-param Declaration $declaration
	 * @param string $text        Text the declaration's offsets index.
	 * @return string Declaration text.
	 */
	private function serialize_declaration_from_tokens( array $declaration, string $text ): string {
		return $this->format_declaration(
			WP_CSS_Token_Serializer::escape_ident( $declaration['name'] ),
			$this->get_serialized_value( $declaration, $text ),
			null !== $declaration['important_start']
		);
	}

	/**
	 * Writes a declaration's value from its tokens.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param array  $declaration Declaration from scan_declaration().
	 * @phpstan-param Declaration $declaration
	 * @param string $text        Text the declaration's offsets index.
	 * @return string Value text.
	 */
	private function get_serialized_value( array $declaration, string $text ): string {
		return WP_CSS_Token_Serializer::serialize( $this->generate_value_tokens( $declaration, $text ) );
	}

	/**
	 * Yields the value tokens of a declaration.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param array  $declaration Declaration from scan_declaration().
	 * @phpstan-param Declaration $declaration
	 * @param string $text        Text the declaration's offsets index.
	 * @return Generator<int, WP_CSS_Token, mixed, void> Value tokens.
	 */
	private function generate_value_tokens( array $declaration, string $text ): Generator {
		return self::generate_tokens( $text, $declaration['value_start'], $declaration['value_end'] - $declaration['value_start'] );
	}

	/**
	 * Yields the tokens of a byte range of a CSS text.
	 *
	 * The text is a parameter, so the generator keeps reading the text it was
	 * given after the processor's style changes.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param string $css    CSS text.
	 * @param int    $start  Byte offset of the first token.
	 * @param int    $length Byte length of the range.
	 * @return Generator<int, WP_CSS_Token, mixed, void> Tokens of the range.
	 */
	private static function generate_tokens( string $css, int $start, int $length ): Generator {
		if ( 0 === $length ) {
			return;
		}

		$processor = WP_CSS_Token_Processor::create( $css )->create_range_processor( $start, $length );
		while ( $processor->next_token() ) {
			yield $processor->get_token();
		}
	}

	/**
	 * Parses the text of one declaration that ends in its own `;`.
	 *
	 * The text must be exactly one declaration CSS keeps, ending at a `;` at
	 * depth 0 that is its last byte. A string, URL, comment or block left
	 * open would contain that `;`, and a bad string or bad URL makes CSS drop
	 * the declaration, so neither passes. Text that passes reads the same
	 * between any two declarations of a style, because its first token is
	 * the name and its last token is the `;`.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $text Declaration text.
	 * @return array|null Declaration from scan_declaration(), or null when the text is not one closed declaration.
	 * @phpstan-return Declaration|null
	 */
	private function parse_declaration_text( string $text ): ?array {
		$declaration = $this->scan_declaration( WP_CSS_Token_Processor::create( $text ), $text );

		if (
			null === $declaration ||
			0 !== $declaration['name_start'] ||
			! $declaration['semicolon'] ||
			strlen( $text ) !== $declaration['after']
		) {
			return null;
		}

		return $declaration;
	}

	/**
	 * Makes a declaration the current one after an edit.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param array  $declaration Declaration from scan_declaration() over the text.
	 * @phpstan-param Declaration $declaration
	 * @param string $text        Declaration text.
	 */
	private function replace_current_declaration( array $declaration, string $text ): void {
		$this->start_output();
		$this->current      = $declaration;
		$this->current_text = $text;
	}

	/**
	 * Writes the declarations before the cursor at the first edit.
	 *
	 * @since 7.3.0
	 * @ignore
	 */
	private function start_output(): void {
		if ( null !== $this->output ) {
			return;
		}

		$this->output = '';

		$end = null === $this->current ? $this->cursor_at : $this->current['name_start'];
		if ( 0 === $end ) {
			return;
		}

		$processor = WP_CSS_Token_Processor::create( $this->style )->create_range_processor( 0, $end );
		while ( null !== ( $declaration = $this->scan_declaration( $processor, $this->style ) ) ) {
			self::join( $this->output, $this->get_declaration_text( $declaration, $this->style ) );
		}
	}

	/**
	 * Appends declaration text, after a space unless the text is empty.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $text        Text to extend.
	 * @param string $declaration Declaration text.
	 */
	private static function join( string &$text, string $declaration ): void {
		if ( '' !== $text ) {
			$text .= ' ';
		}

		$text .= $declaration;
	}

	/**
	 * Checks whether the processor's current ident token is `important`, ASCII case-insensitively.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param WP_CSS_Token_Processor $processor Processor on an ident token.
	 * @param string                 $text      Text the processor reads.
	 * @return bool Whether the ident is `important`.
	 */
	private function is_important_keyword( WP_CSS_Token_Processor $processor, string $text ): bool {
		$length = $processor->get_token_length();
		if ( $length < 9 ) {
			return false;
		}

		$token_text = substr( $text, $processor->get_token_start(), $length );

		// Without an escape, the value is `important` only when the text is.
		if ( false === strpos( $token_text, '\\' ) ) {
			return 0 === strcasecmp( 'important', $token_text );
		}

		return 0 === strcasecmp( 'important', (string) $processor->get_token()->get_value() );
	}

	/**
	 * Decodes the property name at a byte range of a text.
	 *
	 * @since 7.3.0
	 * @access private
	 * @ignore
	 *
	 * @param string $text  Text the name is in.
	 * @param int    $start Byte offset of the ident token of the name.
	 * @param int    $end   Byte offset after the ident token.
	 * @return string Property name, lowercased unless it is a custom property.
	 */
	private function decode_property_name( string $text, int $start, int $end ): string {
		$name = substr( $text, $start, $end - $start );

		// An ident of only ASCII letters, digits, `-` and `_` is its own value.
		if ( strlen( $name ) !== strspn( $name, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_' ) ) {
			$processor = WP_CSS_Token_Processor::create( $text )->create_range_processor( $start, $end - $start );
			$processor->next_token();
			$name = (string) $processor->get_token()->get_value();
		}

		return $this->is_custom_property_name( $name ) ? $name : strtolower( $name );
	}

	/**
	 * Formats a declaration as `name: value;` or `name: value !important;`.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $property_name CSS property name text.
	 * @param string $value         CSS declaration value text.
	 * @param bool   $important     Whether to append !important.
	 * @return string Declaration text.
	 */
	private function format_declaration( string $property_name, string $value, bool $important ): string {
		return $property_name . ': ' . $value . ( $important ? ' !important' : '' ) . ';';
	}

	/**
	 * Writes a declaration value from its tokens.
	 *
	 * Whitespace and comments before and after the value are removed, and the
	 * rest is written as serialize_declaration() writes a value.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $value CSS declaration value.
	 * @return string Value text.
	 */
	private function serialize_value( string $value ): string {
		$processor = WP_CSS_Token_Processor::create( $value );
		$start     = null;
		$end       = 0;
		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();
			if ( WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $type && WP_CSS_Token_Processor::TOKEN_COMMENT !== $type ) {
				$start = $start ?? $processor->get_token_start();
				$end   = $processor->get_token_start() + $processor->get_token_length();
			}
		}

		if ( null === $start ) {
			return '';
		}

		return WP_CSS_Token_Serializer::serialize( self::generate_tokens( $value, $start, $end - $start ) );
	}

	/**
	 * Checks whether two property names match.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $actual Property name from a declaration.
	 * @param string $query  Queried property name.
	 * @return bool Whether the property names match.
	 */
	private function matches_property_name( string $actual, string $query ): bool {
		if ( $this->is_custom_property_name( $actual ) || $this->is_custom_property_name( $query ) ) {
			return $actual === $query;
		}

		return 0 === strcasecmp( $actual, $query );
	}

	/**
	 * Checks whether a property name is a custom property.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $property_name Property name.
	 * @return bool Whether this is a custom property name.
	 */
	private function is_custom_property_name( string $property_name ): bool {
		return strlen( $property_name ) >= 2 && '--' === substr( $property_name, 0, 2 );
	}

	/**
	 * Checks whether a CSS property name is syntactically valid.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $property_name CSS property name.
	 * @return bool Whether the property name is valid.
	 */
	private function is_valid_property_name( string $property_name ): bool {
		if (
			'' === $property_name ||
			false !== strpos( $property_name, '\\' ) ||
			'--' === $property_name
		) {
			return false;
		}

		$processor = WP_CSS_Token_Processor::create( $property_name );
		if ( ! $processor->next_token() ) {
			return false;
		}

		if (
			WP_CSS_Token_Processor::TOKEN_IDENT !== $processor->get_token_type() ||
			$processor->get_token_start() !== 0 ||
			$processor->get_token_length() !== strlen( $property_name )
		) {
			return false;
		}

		if ( $processor->next_token() ) {
			return false;
		}

		$sentinel_processor = WP_CSS_Token_Processor::create( $property_name . ': sentinel' );
		if ( ! $sentinel_processor->next_token() ) {
			return false;
		}

		if (
			WP_CSS_Token_Processor::TOKEN_IDENT !== $sentinel_processor->get_token_type() ||
			$sentinel_processor->get_token_start() !== 0 ||
			$sentinel_processor->get_token_length() !== strlen( $property_name )
		) {
			return false;
		}

		return (
			$sentinel_processor->next_token() &&
			WP_CSS_Token_Processor::TOKEN_COLON === $sentinel_processor->get_token_type()
		);
	}

	/**
	 * Checks whether a CSS declaration value is syntactically safe to insert.
	 *
	 * @since 7.3.0
	 * @ignore
	 *
	 * @param string $value CSS declaration value.
	 * @return bool Whether the value is valid.
	 */
	private function is_valid_declaration_value( string $value ): bool {
		if ( '' === trim( $value, self::WHITESPACE ) ) {
			return false;
		}

		$css            = $value . ';--wp-style-attribute-processor-sentinel:1';
		$processor      = WP_CSS_Token_Processor::create( $css );
		$closers        = '';
		$depth          = 0;
		$has_value      = false;
		$after_bang     = false;
		$found_sentinel = false;

		while ( $processor->next_token() ) {
			$type  = $processor->get_token_type();
			$start = $processor->get_token_start();

			if ( 0 === $depth && WP_CSS_Token_Processor::TOKEN_WHITESPACE !== $type && WP_CSS_Token_Processor::TOKEN_COMMENT !== $type ) {
				// Only the `;` added after the value may end it.
				if ( WP_CSS_Token_Processor::TOKEN_SEMICOLON === $type ) {
					$found_sentinel = strlen( $value ) === $start;
					break;
				}

				// The value must not set its own priority.
				if ( $after_bang && WP_CSS_Token_Processor::TOKEN_IDENT === $type && 0 === strcasecmp( 'important', (string) $processor->get_token()->get_value() ) ) {
					return false;
				}

				$after_bang = WP_CSS_Token_Processor::TOKEN_DELIM === $type && '!' === $css[ $start ];
				$has_value  = true;
			}

			switch ( $type ) {
				case WP_CSS_Token_Processor::TOKEN_BAD_STRING:
				case WP_CSS_Token_Processor::TOKEN_BAD_URL:
					return false;

				case WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN:
				case WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET:
				case WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE:
					if ( 0 === $depth || self::CLOSING_CHARACTERS[ $type ] !== $closers[ $depth - 1 ] ) {
						return false;
					}
					--$depth;
					break;

				default:
					if ( isset( self::BLOCK_CLOSERS[ $type ] ) ) {
						if ( self::MAX_NESTING_DEPTH === $depth ) {
							return false;
						}
						$closers[ $depth ] = self::BLOCK_CLOSERS[ $type ];
						++$depth;
					}
			}
		}

		return $found_sentinel && $has_value;
	}
}
