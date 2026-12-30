<?php

/**
 * Lists the declarations of a style attribute value in a normalized form.
 *
 * Each declaration is written `name: value;` or `name: value !important;`, in
 * the order of the style attribute. Two values are equivalent when they give
 * the same list. In this form:
 *
 *  - Property names are lowercase, except the names of custom properties.
 *  - Whitespace and comments around a declaration, its name, its value and its
 *    priority are removed.
 *  - In a value, each run of whitespace is one space and each comment is an
 *    empty comment.
 *  - Escapes and quotes are written in one way.
 *  - Blocks, strings and urls left open at the end are closed.
 *
 * Everything else is kept. This is stricter than CSS: `rgb(1, 2, 3)` and
 * `rgb(1,2,3)` are different here. Whether whitespace in a value has meaning
 * depends on the grammar of the property or function, as in `calc(3px - 1px)`,
 * and this function does not know those grammars.
 *
 * For example, `COLOR:rgb(1, 2, 3); margin: 1px   2px` gives
 * `array( 'color: rgb(1, 2, 3);', 'margin: 1px 2px;' )`.
 *
 * @since 7.3.0
 *
 * @param string $style Decoded style attribute value.
 * @return string[]|null Declarations, or null when the value has text that is
 *                       not a declaration, a `;`, whitespace or a comment.
 */
function build_style_attribute_declarations( string $style ): ?array {
	$is_ignored = static function ( WP_CSS_Token $token ): bool {
		return (
			WP_CSS_Token_Processor::TOKEN_WHITESPACE === $token->get_type() ||
			WP_CSS_Token_Processor::TOKEN_COMMENT === $token->get_type()
		);
	};

	$block_openers = array(
		WP_CSS_Token_Processor::TOKEN_FUNCTION     => true,
		WP_CSS_Token_Processor::TOKEN_LEFT_PAREN   => true,
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET => true,
		WP_CSS_Token_Processor::TOKEN_LEFT_BRACE   => true,
	);

	$processor          = new WP_HTML_Style_Attribute_Processor( $style );
	$declarations       = array();
	$declaration_tokens = 0;

	while ( $processor->next_declaration() ) {
		// The name, the colon, and `!` and `important`. The value tokens are added below.
		$declaration_tokens += 2 + ( $processor->is_important() ? 2 : 0 );

		$value   = '';
		$closers = array();
		foreach ( $processor->get_value_tokens() as $token ) {
			$type = $token->get_type();

			if ( WP_CSS_Token_Processor::TOKEN_COMMENT === $type ) {
				$value .= '/**/';
				continue;
			}

			if ( WP_CSS_Token_Processor::TOKEN_WHITESPACE === $type ) {
				// A `\` delim is written with the newline that follows it.
				$value .= str_ends_with( $value, "\\\n" ) ? '' : ' ';
				continue;
			}

			if ( WP_CSS_Token_Processor::TOKEN_SEMICOLON !== $type ) {
				++$declaration_tokens;
			}

			$text = WP_CSS_Token_Serializer::serialize( array( $token ) );
			if ( isset( $block_openers[ $type ] ) ) {
				// The serializer closes the block. Its contents come first.
				$closers[] = substr( $text, -1 );
				$text      = substr( $text, 0, -1 );
			} elseif ( end( $closers ) === $text ) {
				array_pop( $closers );
			}
			$value .= $text;
		}
		$value .= implode( '', array_reverse( $closers ) );

		$name           = WP_CSS_Builder::ident( $processor->get_property_name() );
		$declarations[] = "{$name}:" . ( '' === $value ? '' : " {$value}" ) . ( $processor->is_important() ? ' !important' : '' ) . ';';
	}

	// Any token not counted above, other than whitespace, a comment or a `;`, is not part of a declaration.
	$reader = WP_CSS_Token_Processor::create( $style );
	while ( $reader->next_token() ) {
		$token = $reader->get_token();
		if ( ! $is_ignored( $token ) && WP_CSS_Token_Processor::TOKEN_SEMICOLON !== $token->get_type() ) {
			--$declaration_tokens;
		}
	}

	return 0 === $declaration_tokens ? $declarations : null;
}
