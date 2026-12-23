<?php
/**
 * Unit tests covering WP_HTML_Style_Attribute_Processor functionality.
 *
 * @package WordPress
 * @subpackage HTML-API
 *
 * @since 7.3.0
 *
 * @group html-api
 *
 * @coversDefaultClass WP_HTML_Style_Attribute_Processor
 */
class Tests_HtmlApi_WpHtmlStyleAttributeProcessor extends WP_UnitTestCase {
	/**
	 * @covers ::__construct
	 * @covers ::get_updated_style
	 */
	public function test_constructor_accepts_decoded_css_text_strings() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red' );

		$this->assertSame( 'color: red', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::__construct
	 * @covers ::next_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_boolean_and_missing_style_attribute_values
	 *
	 * @param true|null $style_attribute_value Value of a boolean or missing style attribute.
	 */
	public function test_constructor_reads_true_and_null_as_an_empty_style( $style_attribute_value ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style_attribute_value );

		$this->assertFalse( $processor->next_declaration() );
		$this->assertSame( '', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::__construct
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_boolean_and_missing_style_attribute_values
	 *
	 * @param true|null $style_attribute_value Value of a boolean or missing style attribute.
	 */
	public function test_append_declaration_to_a_style_read_from_true_or_null( $style_attribute_value ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style_attribute_value );

		$this->assertTrue( $processor->append_declaration( 'color', 'red' ) );
		$this->assertSame( 'color: red;', $processor->get_updated_style() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{true|null}>
	 */
	public static function data_boolean_and_missing_style_attribute_values(): array {
		return array(
			'missing style attribute' => array( null ),
			'boolean style attribute' => array( true ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::__construct
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_html_with_boolean_and_missing_style_attributes
	 *
	 * @param string $html HTML with a `div` whose style attribute is boolean or missing.
	 */
	public function test_style_from_get_attribute_on_a_boolean_or_missing_attribute_can_be_appended_to( string $html ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( 'div' ) );

		$styles = new WP_HTML_Style_Attribute_Processor( $tags->get_attribute( 'style' ) );
		$this->assertTrue( $styles->append_declaration( 'color', 'red' ) );
		$this->assertTrue( $tags->set_attribute( 'style', $styles->get_updated_style() ) );

		$this->assertSame( '<div style="color: red;"></div>', $tags->get_updated_html() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_html_with_boolean_and_missing_style_attributes(): array {
		return array(
			'missing style attribute' => array( '<div></div>' ),
			'boolean style attribute' => array( '<div style></div>' ),
		);
	}

	/**
	 * @covers ::__construct
	 *
	 * @dataProvider data_non_string_style_attribute_values
	 *
	 * @param mixed $style_attribute_value Value other than a string, `true` or `null`.
	 */
	public function test_constructor_rejects_other_types( $style_attribute_value ) {
		$this->expectException( TypeError::class );

		new WP_HTML_Style_Attribute_Processor( $style_attribute_value );
	}

	/**
	 * get_value() writes the value from its tokens: the comment is dropped,
	 * the whitespace run becomes one space, and the case is kept.
	 *
	 * @covers ::get_value
	 */
	public function test_get_value_drops_comments_and_collapses_whitespace() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: RED /* c */  blue' );
		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'RED blue', $processor->get_value() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::__clone
	 * @covers ::next_declaration
	 * @covers ::remove_declaration
	 * @covers ::get_updated_style
	 */
	public function test_cloned_processors_advance_and_edit_independently() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; width: 1px; height: 2px;' );
		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->remove_declaration() );

		$copy = clone $processor;
		$this->assertTrue( $copy->next_declaration() );
		$this->assertTrue( $copy->remove_declaration() );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'width', $processor->get_property_name() );
		$this->assertSame( 'width: 1px; height: 2px;', $processor->get_updated_style() );
		$this->assertSame( 'height: 2px;', $copy->get_updated_style() );
	}

	/**
	 * @covers ::next_declaration
	 * @covers ::get_property_name
	 * @covers ::is_important
	 */
	public function test_next_declaration_reads_properties_in_order_and_preserves_duplicates() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'COLOR: red; color: blue !important; background: white' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'color', $processor->get_property_name() );
		$this->assertFalse( $processor->is_important() );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'color', $processor->get_property_name() );
		$this->assertTrue( $processor->is_important() );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'background', $processor->get_property_name() );

		$this->assertFalse( $processor->next_declaration() );
		$this->assertNull( $processor->get_property_name() );
		$this->assertNull( $processor->is_important() );
	}

	/**
	 * @covers ::next_declaration
	 * @covers ::get_property_name
	 */
	public function test_next_declaration_query_visits_matching_duplicate_properties() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white; COLOR: blue;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertSame( 'color', $processor->get_property_name() );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertSame( 'color', $processor->get_property_name() );

		$this->assertFalse( $processor->next_declaration( 'color' ) );
	}

	/**
	 * @covers ::next_declaration
	 * @covers ::get_property_name
	 */
	public function test_custom_property_queries_match_exact_decoded_casing() {
		$processor = new WP_HTML_Style_Attribute_Processor( '--Tone: warm; --tone: cool;' );

		$this->assertTrue( $processor->next_declaration( '--tone' ) );
		$this->assertSame( '--tone', $processor->get_property_name() );

		$this->assertFalse( $processor->next_declaration( '--tone' ) );
	}

	/**
	 * @covers ::next_declaration
	 */
	public function test_next_declaration_accepts_named_property_name_argument() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white;' );

		$this->assertTrue( $processor->next_declaration( 'background' ) );
		$this->assertSame( 'background', $processor->get_property_name() );
	}

	/**
	 * @covers ::is_important
	 *
	 * @dataProvider data_important_priority_syntax
	 *
	 * @param string $style     Style attribute value.
	 * @param bool   $important Expected importance.
	 */
	public function test_important_priority_syntax_variants( string $style, bool $important ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( $important, $processor->is_important() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 */
	public function test_get_value_tokens_returns_null_when_not_on_a_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white' );

		$this->assertNull( $processor->get_value_tokens(), 'Expected null before the first declaration.' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertNotNull( $processor->get_value_tokens() );
		$this->assertTrue( $processor->next_declaration() );
		$this->assertFalse( $processor->next_declaration() );

		$this->assertNull( $processor->get_value_tokens(), 'Expected null after the last declaration.' );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 *
	 * @dataProvider data_value_tokens
	 *
	 * @param string $style           Style text.
	 * @param array  $expected_tokens Expected value tokens.
	 */
	public function test_get_value_tokens_covers_only_the_declaration_value( string $style, array $expected_tokens ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$tokens = iterator_to_array( $processor->get_value_tokens() );

		$this->assertContainsOnlyInstancesOf( WP_CSS_Token::class, $tokens );
		$this->assertSame( $expected_tokens, array_map( array( self::class, 'token_fields' ), $tokens ) );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 */
	public function test_get_value_tokens_decodes_values_and_keeps_source_offsets() {
		$style     = 'content: "a\\"b"';
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$tokens = iterator_to_array( $processor->get_value_tokens() );

		$this->assertCount( 1, $tokens );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_STRING, $tokens[0]->get_type() );
		$this->assertSame( 'a"b', $tokens[0]->get_value() );
		$this->assertSame( '"a\\"b"', substr( $style, $tokens[0]->get_start(), $tokens[0]->get_length() ) );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 * @covers ::set_value
	 * @covers ::remove_declaration
	 */
	public function test_get_value_tokens_offsets_index_the_text_the_tokens_are_read_from() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_value( 'green' ) );
		$this->assertSame(
			array( self::token( WP_CSS_Token_Processor::TOKEN_IDENT, 'green', 7, 5 ) ),
			array_map( array( self::class, 'token_fields' ), iterator_to_array( $processor->get_value_tokens() ) ),
			'Expected offsets in the edited declaration, `color: green;`.'
		);

		$this->assertTrue( $processor->remove_declaration() );
		$this->assertNull( $processor->get_value_tokens() );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'background: white;', $processor->get_updated_style() );
		$this->assertSame(
			array( self::token( WP_CSS_Token_Processor::TOKEN_IDENT, 'white', 24, 5 ) ),
			array_map( array( self::class, 'token_fields' ), iterator_to_array( $processor->get_value_tokens() ) ),
			'Expected offsets in the text passed to the constructor.'
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 *
	 * @dataProvider data_value_tokens_source_slices
	 *
	 * @param string $style Style text.
	 */
	public function test_get_value_tokens_match_the_retokenized_source_slice( string $style ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$tokens = iterator_to_array( $processor->get_value_tokens() );
		$this->assertNotEmpty( $tokens );

		$first = $tokens[0];
		$last  = $tokens[ count( $tokens ) - 1 ];
		$slice = substr( $style, $first->get_start(), $last->get_start() + $last->get_length() - $first->get_start() );

		$expected  = array();
		$tokenizer = WP_CSS_Token_Processor::create( $slice );
		while ( $tokenizer->next_token() ) {
			$token      = $tokenizer->get_token();
			$expected[] = array( $token->get_type(), $token->get_flag(), $token->get_value(), $token->get_unit(), $token->is_complete_token() );
		}

		$actual = array_map(
			static function ( WP_CSS_Token $token ): array {
				return array( $token->get_type(), $token->get_flag(), $token->get_value(), $token->get_unit(), $token->is_complete_token() );
			},
			$tokens
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * The generator is returned only on a declaration: not before the first
	 * one, not after removing the current one, and not after the last one.
	 *
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 */
	public function test_get_value_tokens_returns_a_generator_only_on_a_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; width: 1px; top: 0' );

		$this->assertNull( $processor->get_value_tokens(), 'Expected null before the first declaration.' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertInstanceOf( Generator::class, $processor->get_value_tokens() );

		$this->assertTrue( $processor->remove_declaration() );
		$this->assertNull( $processor->get_value_tokens(), 'Expected null after removing the declaration.' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertInstanceOf( Generator::class, $processor->get_value_tokens() );
		$this->assertTrue( $processor->next_declaration() );
		$this->assertFalse( $processor->next_declaration() );

		$this->assertNull( $processor->get_value_tokens(), 'Expected null after the last declaration.' );
	}

	/**
	 * The generator yields each token of the style that starts inside the
	 * value, in order, with the fields a tokenizer over the whole style
	 * gives it.
	 *
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 *
	 * @dataProvider data_value_ranges
	 *
	 * @param string $style       Style text whose first declaration is read.
	 * @param int    $value_start Byte offset of the value.
	 * @param string $value       Value text, without surrounding whitespace, comments or priority.
	 */
	public function test_get_value_tokens_yields_the_tokens_of_the_value_range( string $style, int $value_start, string $value ) {
		$this->assertSame( $value, substr( $style, $value_start, strlen( $value ) ), 'The fixture value is not at its offset.' );
		$value_end = $value_start + strlen( $value );

		$expected  = array();
		$tokenizer = WP_CSS_Token_Processor::create( $style );
		while ( $tokenizer->next_token() ) {
			$start = $tokenizer->get_token_start();
			if ( $start >= $value_start && $start < $value_end ) {
				$expected[] = self::all_token_fields( $tokenizer->get_token() );
			}
		}

		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$this->assertTrue( $processor->next_declaration() );

		$actual = array();
		foreach ( $processor->get_value_tokens() as $token ) {
			$actual[] = self::all_token_fields( $token );
		}

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string,int,string}>
	 */
	public static function data_value_ranges(): array {
		return array(
			'whitespace runs and important' => array( 'color:  red  blue !important;', 8, 'red  blue' ),
			'comment inside the value'      => array( 'margin: 1px /* a */ 2px; top: 0', 8, '1px /* a */ 2px' ),
			'escapes'                       => array( 'c\\6f lor: r\\65 d \\31 px', 10, 'r\\65 d \\31 px' ),
			'string with escape'            => array( 'content: "a\\"b"; top: 0', 9, '"a\\"b"' ),
			'backslash before a newline'    => array( "--x: a\\\n; width: 1px", 5, 'a\\' ),
			'block open at the end'         => array( 'width: calc(1px + (2px', 7, 'calc(1px + (2px' ),
			'semicolon inside a block'      => array( '--x: { a; b } c; top: 0', 5, '{ a; b } c' ),
			'empty value'                   => array( 'color:; top: 0', 6, '' ),
		);
	}

	/**
	 * Offsets of a declaration that was not edited index the text passed to
	 * the constructor, also after an edit of an earlier declaration.
	 *
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 * @covers ::set_value
	 */
	public function test_get_value_tokens_offsets_index_the_constructor_text_after_an_earlier_edit() {
		$style     = 'color: red; width: 1px';
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_value( 'blue green' ) );
		$this->assertTrue( $processor->next_declaration( 'width' ) );

		$tokens = iterator_to_array( $processor->get_value_tokens() );

		$this->assertSame( 'color: blue green; width: 1px;', $processor->get_updated_style() );
		$this->assertSame(
			array( self::token( WP_CSS_Token_Processor::TOKEN_DIMENSION, '1', 19, 3, 'px' ) ),
			array_map( array( self::class, 'token_fields' ), $tokens )
		);
		$this->assertSame( '1px', substr( $style, $tokens[0]->get_start(), $tokens[0]->get_length() ) );
	}

	/**
	 * An edit made after get_value_tokens() is called and before the
	 * generator is read does not change the tokens it yields: they are the
	 * value tokens of the declaration at the call, `color: red`.
	 *
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 *
	 * @dataProvider data_edits_of_the_current_declaration
	 *
	 * @param callable $edit           Edit to make after the call. Returns whether it succeeded.
	 * @param string   $expected_style Style after the edit.
	 */
	public function test_get_value_tokens_ignores_an_edit_made_after_the_call( callable $edit, string $expected_style ) {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; width: 1px' );
		$this->assertTrue( $processor->next_declaration( 'color' ) );

		$tokens = $processor->get_value_tokens();

		$this->assertTrue( $edit( $processor ), 'Failed to edit the style.' );
		$this->assertSame( $expected_style, $processor->get_updated_style() );

		$this->assertSame(
			array( self::token( WP_CSS_Token_Processor::TOKEN_IDENT, 'red', 7, 3 ) ),
			array_map( array( self::class, 'token_fields' ), iterator_to_array( $tokens ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{callable,string}>
	 */
	public static function data_edits_of_the_current_declaration(): array {
		return array(
			'set_value()'          => array(
				static function ( WP_HTML_Style_Attribute_Processor $processor ): bool {
					return $processor->set_value( 'blue green' );
				},
				'color: blue green; width: 1px;',
			),
			'set_important()'      => array(
				static function ( WP_HTML_Style_Attribute_Processor $processor ): bool {
					return $processor->set_important( true );
				},
				'color: red !important; width: 1px;',
			),
			'remove_declaration()' => array(
				static function ( WP_HTML_Style_Attribute_Processor $processor ): bool {
					return $processor->remove_declaration();
				},
				'width: 1px;',
			),
			'append_declaration()' => array(
				static function ( WP_HTML_Style_Attribute_Processor $processor ): bool {
					return $processor->append_declaration( 'top', '0' );
				},
				'color: red; width: 1px; top: 0;',
			),
		);
	}

	/**
	 * An edit made while the generator is part way through the value does
	 * not change the tokens it yields after the edit.
	 *
	 * @ticket 65738
	 *
	 * @covers ::get_value_tokens
	 * @covers ::set_value
	 */
	public function test_get_value_tokens_ignores_an_edit_made_while_reading() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'margin: 1px 2px; top: 0' );
		$this->assertTrue( $processor->next_declaration( 'margin' ) );

		$tokens = $processor->get_value_tokens();
		$read   = array( self::token_fields( $tokens->current() ) );

		$this->assertTrue( $processor->set_value( '30px' ) );
		$this->assertSame( 'margin: 30px; top: 0;', $processor->get_updated_style() );

		$tokens->next();
		while ( $tokens->valid() ) {
			$read[] = self::token_fields( $tokens->current() );
			$tokens->next();
		}

		$this->assertSame(
			array(
				self::token( WP_CSS_Token_Processor::TOKEN_DIMENSION, '1', 8, 3, 'px' ),
				self::token( WP_CSS_Token_Processor::TOKEN_WHITESPACE, null, 11, 1 ),
				self::token( WP_CSS_Token_Processor::TOKEN_DIMENSION, '2', 12, 3, 'px' ),
			),
			$read
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::get_value
	 */
	public function test_get_value_returns_null_when_not_on_a_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; width: 1px; top: 0' );

		$this->assertNull( $processor->get_value(), 'Expected null before the first declaration.' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->remove_declaration() );
		$this->assertNull( $processor->get_value(), 'Expected null after removing the declaration.' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->next_declaration() );
		$this->assertFalse( $processor->next_declaration() );
		$this->assertNull( $processor->get_value(), 'Expected null after the last declaration.' );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::get_value
	 *
	 * @dataProvider data_values
	 *
	 * @param string $style    Style text.
	 * @param string $expected Expected value of the first declaration.
	 */
	public function test_get_value_writes_the_value_from_its_tokens( string $style, string $expected ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( $expected, $processor->get_value() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string,string}>
	 */
	public static function data_values(): array {
		return array(
			'single ident'                     => array( 'color: red', 'red' ),
			'important excluded'               => array( 'color : red ! important ;', 'red' ),
			'important after a comment'        => array( 'color: red /* x */ !important', 'red' ),
			'only important'                   => array( 'color: !important', '' ),
			'empty value'                      => array( 'color:;', '' ),
			'leading and trailing trivia'      => array( "color: /* a */ \t red /* b */ ;", 'red' ),
			'comments and whitespace runs'     => array( "margin: 1px /* a */ \t 2px", '1px 2px' ),
			'comment between tokens'           => array( 'margin: 1px/**/2px', '1px/**/2px' ),
			'escaped ident'                    => array( 'color: r\\65 d', 'red' ),
			'string'                           => array( "font-family: 'a\"b'", '"a\\22 b"' ),
			'value ending in an escaped space' => array( '--x: a\\ ', 'a\\20 ' ),
			'block open at the end'            => array( 'width: calc(1px + (2px', 'calc(1px + (2px))' ),
			'url open at the end'              => array( 'background: url(a.png', 'url(a.png)' ),
			'semicolon inside an open block'   => array( 'width: calc(1px; color: red', 'calc(1px; color: red)' ),
			'custom property block'            => array( '--x: { a ; b } c', '{ a ; b } c' ),
		);
	}

	/**
	 * The value part of serialize_declaration() is get_value(): the output is
	 * the escaped name, `: `, the value, ` !important` when the declaration
	 * is important, and `;`.
	 *
	 * @ticket 65738
	 *
	 * @covers ::get_value
	 * @covers ::serialize_declaration
	 *
	 * @dataProvider data_serialized_declarations
	 *
	 * @param string $style Style text.
	 */
	public function test_get_value_is_the_value_serialize_declaration_writes( string $style ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$this->assertTrue( $processor->next_declaration() );

		do {
			$this->assertSame(
				WP_CSS_Token_Serializer::escape_ident( $processor->get_property_name() ) . ': ' . $processor->get_value() . ( $processor->is_important() ? ' !important' : '' ) . ';',
				$processor->serialize_declaration()
			);
		} while ( $processor->next_declaration() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::serialize_declaration
	 * @covers ::remove_declaration
	 */
	public function test_serialize_declaration_returns_null_when_not_on_a_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white' );

		$this->assertNull( $processor->serialize_declaration(), 'Expected null before the first declaration.' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->remove_declaration() );
		$this->assertNull( $processor->serialize_declaration(), 'Expected null after removing the declaration.' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertFalse( $processor->next_declaration() );
		$this->assertNull( $processor->serialize_declaration(), 'Expected null after the last declaration.' );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::serialize_declaration
	 *
	 * @dataProvider data_serialized_declarations
	 *
	 * @param string $style    Style text.
	 * @param string $expected Expected text of the first declaration.
	 */
	public function test_serialize_declaration_writes_the_current_declaration( string $style, string $expected ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( $expected, $processor->serialize_declaration() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string,string}>
	 */
	public static function data_serialized_declarations(): array {
		return array(
			'single ident'                     => array( 'color: red', 'color: red;' ),
			'important'                        => array( 'color : red ! important ;', 'color: red !important;' ),
			'important after a comment'        => array( 'color: red /* x */ !important', 'color: red !important;' ),
			'lowercased name'                  => array( 'COLOR: Red', 'color: Red;' ),
			'escaped name'                     => array( 'c\\6f lor: red', 'color: red;' ),
			'custom property keeps its case'   => array( '--Foo: a b', '--Foo: a b;' ),
			'custom property name escape'      => array( '--a\\ b: 1', '--a\\20 b: 1;' ),
			'comments and whitespace runs'     => array( "margin: 1px /* a */ \t 2px", 'margin: 1px 2px;' ),
			'comment between tokens'           => array( 'margin: 1px/**/2px', 'margin: 1px/**/2px;' ),
			'empty value'                      => array( 'color:;', 'color: ;' ),
			'string'                           => array( "font-family: 'a\"b'", 'font-family: "a\\22 b";' ),
			'value ending in an escaped space' => array( '--x: a\\ ', '--x: a\\20 ;' ),
			'backslash before a newline'       => array( "--x: a\\\n; width: 1px", "--x: a\\\n;" ),
			'block open at the end'            => array( 'width: calc(1px + (2px', 'width: calc(1px + (2px));' ),
			'url open at the end'              => array( 'background: url(a.png', 'background: url(a.png);' ),
			'semicolon inside an open block'   => array( 'width: calc(1px; color: red', 'width: calc(1px; color: red);' ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::serialize_declaration
	 *
	 * @dataProvider data_value_tokens_source_slices
	 *
	 * @param string $style Style text.
	 */
	public function test_serialize_declaration_reads_back_as_the_same_declaration( string $style ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$this->assertTrue( $processor->next_declaration() );

		$reread = new WP_HTML_Style_Attribute_Processor( $processor->serialize_declaration() );
		$this->assertTrue( $reread->next_declaration() );

		$this->assertSame( $processor->get_property_name(), $reread->get_property_name() );
		$this->assertSame( $processor->is_important(), $reread->is_important() );
		$this->assertSame(
			self::significant_tokens( iterator_to_array( $processor->get_value_tokens() ) ),
			self::significant_tokens( iterator_to_array( $reread->get_value_tokens() ) )
		);
		$this->assertFalse( $reread->next_declaration(), 'Expected exactly one declaration.' );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::serialize_declaration
	 * @covers ::set_value
	 */
	public function test_serialize_declaration_follows_mutations() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_value( 'green /* c */', true ) );
		$this->assertSame( 'color: green !important;', $processor->serialize_declaration() );
	}

	/**
	 * Reads the fields that give a value its meaning, closing blocks left open.
	 *
	 * @param iterable<WP_CSS_Token> $tokens Value tokens.
	 * @return array[] Type, flag, value and unit of each token except whitespace and comments.
	 */
	private static function significant_tokens( iterable $tokens ): array {
		$closers = array(
			WP_CSS_Token_Processor::TOKEN_FUNCTION     => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN,
			WP_CSS_Token_Processor::TOKEN_LEFT_PAREN   => WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN,
			WP_CSS_Token_Processor::TOKEN_LEFT_BRACKET => WP_CSS_Token_Processor::TOKEN_RIGHT_BRACKET,
			WP_CSS_Token_Processor::TOKEN_LEFT_BRACE   => WP_CSS_Token_Processor::TOKEN_RIGHT_BRACE,
		);
		$open    = array();
		$fields  = array();

		foreach ( $tokens as $token ) {
			$type = $token->get_type();
			if ( WP_CSS_Token_Processor::TOKEN_WHITESPACE === $type || WP_CSS_Token_Processor::TOKEN_COMMENT === $type ) {
				continue;
			}

			if ( isset( $closers[ $type ] ) ) {
				$open[] = $closers[ $type ];
			} elseif ( in_array( $type, $closers, true ) ) {
				array_pop( $open );
			}

			$fields[] = array( $type, $token->get_flag(), $token->get_value(), $token->get_unit() );
		}

		foreach ( array_reverse( $open ) as $type ) {
			$fields[] = array( $type, null, null, null );
		}

		return $fields;
	}

	/**
	 * @covers ::set_value
	 * @covers ::get_updated_style
	 */
	public function test_set_value_updates_current_declaration_without_collapsing_duplicates() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red !important; color: color(display-p3 1 0 0);' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_value( 'green', false ) );

		$this->assertSame( 'color: green; color: color(display-p3 1 0 0);', $processor->get_updated_style() );
	}

	/**
	 * @covers ::set_value
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_declaration_values_allow_leading_and_trailing_comments_as_trivia() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_value( '/* before */ green /* after */' ) );
		$this->assertTrue( $processor->append_declaration( 'background', '/* before */ white /* after */' ) );

		$this->assertSame( 'color: green; background: white;', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_value
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_values_ending_in_escaped_whitespace_or_a_backslash_delimiter
	 *
	 * @param string $value   Declaration value.
	 * @param string $written Expected value text in the updated style.
	 */
	public function test_trimming_a_value_keeps_its_final_escape_or_backslash_delimiter( string $value, string $written ) {
		$processor = new WP_HTML_Style_Attribute_Processor( '--x: 1; width: 1px' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_value( $value ), 'Expected set_value() to succeed.' );
		$this->assertSame( "--x: {$written}; width: 1px;", $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'width: 1px' );

		$this->assertTrue( $processor->append_declaration( '--x', $value ), 'Expected append_declaration() to succeed.' );
		$this->assertSame( "width: 1px; --x: {$written};", $processor->get_updated_style() );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_values_ending_in_escaped_whitespace_or_a_backslash_delimiter() {
		return array(
			'escaped space'                   => array( 'a\\ ', 'a\\20 ' ),
			'escaped space, then whitespace'  => array( "a\\  \t", 'a\\20 ' ),
			'escaped tab'                     => array( "a\\\t", 'a\\9 ' ),
			'backslash before a newline'      => array( "a\\\n", "a\\\n" ),
			'backslash, newline, then spaces' => array( "a\\\n  ", "a\\\n" ),
			'escaped backslash'               => array( 'a\\\\ ', 'a\\5c ' ),
			'escaped backslash, then a delim' => array( "a\\\\\\\n", "a\\5c \\\n" ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_value
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_values_written_from_tokens
	 *
	 * @param string $value   Declaration value.
	 * @param string $written Expected value text in the updated style.
	 */
	public function test_set_value_and_append_declaration_write_the_value_from_its_tokens( string $value, string $written ) {
		$processor = new WP_HTML_Style_Attribute_Processor( '--x: 1; width: 1px' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_value( $value ), 'Expected set_value() to succeed.' );
		$this->assertSame( "--x: {$written}; width: 1px;", $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'width: 1px' );

		$this->assertTrue( $processor->append_declaration( '--x', $value ), 'Expected append_declaration() to succeed.' );
		$this->assertSame( "width: 1px; --x: {$written};", $processor->get_updated_style() );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_values_written_from_tokens() {
		return array(
			'comments and whitespace runs'  => array( " \t/* a */ a \t/* b */  b /* c */ ", 'a b' ),
			'comment between tokens'        => array( 'a/**/b', 'a/**/b' ),
			'escaped ident'                 => array( '\\66 oo', 'foo' ),
			'single-quoted string'          => array( "'a'", '"a"' ),
			'control character in a string' => array( "\"a\x01b\"", '"a\\1 b"' ),
			'url with spaces and ampersand' => array( 'url( a&b )', 'url(a\\26 b)' ),
			'non-ident code point in ident' => array( "a\u{A0}b", 'a\\a0 b' ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_value
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_set_value_and_append_declaration_write_the_name_as_an_identifier() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'C\\6f LOR: red' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_value( 'blue' ) );
		$this->assertSame( 'color: blue;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( '' );

		$this->assertTrue( $processor->append_declaration( "--a\u{A0}b", '1' ) );
		$this->assertSame( '--a\\a0 b: 1;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::set_value
	 * @covers ::is_important
	 */
	public function test_set_value_preserves_sets_and_clears_importance() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red !important; background: white; border-color: black;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_value( 'green' ) );
		$this->assertTrue( $processor->is_important() );

		$this->assertTrue( $processor->next_declaration( 'background' ) );
		$this->assertTrue( $processor->set_value( 'blue', true ) );
		$this->assertTrue( $processor->is_important() );

		$this->assertTrue( $processor->next_declaration( 'border-color' ) );
		$this->assertTrue( $processor->set_value( 'currentColor', false ) );
		$this->assertFalse( $processor->is_important() );

		$this->assertSame(
			'color: green !important; background: blue !important; border-color: currentColor;',
			$processor->get_updated_style()
		);
	}

	/**
	 * @covers ::set_value
	 */
	public function test_set_value_rejects_empty_value() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertFalse( $processor->set_value( '' ) );
		$this->assertFalse( $processor->set_value( " \t" ) );

		$this->assertSame( 'color', $processor->get_property_name() );
		$this->assertSame( 'color: red; background: white;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::set_value
	 * @covers ::get_updated_style
	 */
	public function test_set_value_rejects_css_whitespace_only_values_without_removing_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertFalse( $processor->set_value( " \t\n\r\f" ) );
		$this->assertSame( 'color: red;', $processor->get_updated_style() );
		$this->assertSame( 'color', $processor->get_property_name() );
	}

	/**
	 * @covers ::set_important
	 * @covers ::is_important
	 * @covers ::get_updated_style
	 */
	public function test_set_important_sets_and_clears_priority() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white ! /*x*/ important;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertTrue( $processor->is_important() );

		$this->assertTrue( $processor->next_declaration( 'background' ) );
		$this->assertTrue( $processor->set_important( false ) );
		$this->assertFalse( $processor->is_important() );

		$this->assertSame( 'color: red !important; background: white;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::set_important
	 * @covers ::get_updated_style
	 */
	public function test_set_important_can_repair_unclosed_eof_component_values() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: var(--x' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertTrue( $processor->is_important() );
		$this->assertSame( 'color: var(--x) !important;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'color: var(--x /*c*/' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertTrue( $processor->is_important() );
		$this->assertSame( 'color: var(--x /*c*/) !important;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'background: url(foo' );

		$this->assertTrue( $processor->next_declaration( 'background' ) );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertTrue( $processor->is_important() );
		$this->assertSame( 'background: url(foo) !important;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'color: var(--x ' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertTrue( $processor->is_important() );
		$this->assertSame( 'color: var(--x ) !important;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'color: var(--x /*c*/ ' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertTrue( $processor->is_important() );
		$this->assertSame( 'color: var(--x /*c*/ ) !important;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'background: url(foo ' );

		$this->assertTrue( $processor->next_declaration( 'background' ) );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertTrue( $processor->is_important() );
		$this->assertSame( 'background: url(foo ) !important;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'background: url(foo\\)' );

		$this->assertTrue( $processor->next_declaration( 'background' ) );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertTrue( $processor->is_important() );
		$this->assertSame( 'background: url(foo\\)) !important;', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_important
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_values_ending_in_a_backslash
	 *
	 * @param string $style    Style whose first declaration's value ends in a `\`.
	 * @param string $expected Updated style text.
	 */
	public function test_set_important_keeps_a_value_that_ends_in_a_backslash( string $style, string $expected ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$value = WP_CSS_Token_Serializer::serialize( $processor->get_value_tokens() );
		$this->assertTrue( $processor->set_important( ! $processor->is_important() ) );
		$this->assertSame( $expected, $processor->get_updated_style() );

		$reread = new WP_HTML_Style_Attribute_Processor( $processor->get_updated_style() );
		$this->assertTrue( $reread->next_declaration() );
		$this->assertSame( $value, WP_CSS_Token_Serializer::serialize( $reread->get_value_tokens() ), 'Expected the same value.' );
	}

	/**
	 * Data provider.
	 *
	 * A `\` before a newline is a delim, and the newline keeps it from
	 * escaping the text after it. A `\` at the end of the style escapes
	 * nothing and reads as U+FFFD, except in a string, where it is dropped.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_values_ending_in_a_backslash(): array {
		return array(
			'escape at the end of the style'        => array( 'a: b\\', "a: b\u{FFFD} !important;" ),
			'escape at the end of an open block'    => array( 'a: f(b\\', "a: f(b\u{FFFD}) !important;" ),
			'escape at the end of a string'         => array( 'a: "b\\', 'a: "b" !important;' ),
			'escaped backslash at the end'          => array( 'a: b\\\\', 'a: b\\\\ !important;' ),
			'backslash and LF at the end'           => array( "a: b\\\n", "a: b\\\n !important;" ),
			'backslash before LF'                   => array( "a: b\\\n; c: d", "a: b\\\n !important; c: d;" ),
			'backslash before CR'                   => array( "a: b\\\r; c: d", "a: b\\\r !important; c: d;" ),
			'backslash before CR LF'                => array( "a: b\\\r\n; c: d", "a: b\\\r !important; c: d;" ),
			'backslash before FF'                   => array( "a: b\\\f; c: d", "a: b\\\f !important; c: d;" ),
			'backslash before LF, priority removed' => array( "a: b\\\n!important; c: d", "a: b\\\n; c: d;" ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_important
	 * @covers ::get_updated_style
	 */
	public function test_set_important_adds_the_priority_to_an_empty_value() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color:; width: 1px' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertSame( 'color: !important; width: 1px;', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_important
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_set_important_declarations
	 *
	 * @param string $style     Style whose first declaration's priority is changed.
	 * @param bool   $important Requested priority.
	 * @param string $expected  Updated style text.
	 */
	public function test_set_important_writes_a_declaration_that_reads_back_with_the_requested_priority( string $style, bool $important, string $expected ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$name  = $processor->get_property_name();
		$value = WP_CSS_Token_Serializer::serialize( $processor->get_value_tokens() );
		$this->assertTrue( $processor->set_important( $important ) );
		$this->assertSame( $expected, $processor->get_updated_style() );

		$reread = new WP_HTML_Style_Attribute_Processor( $processor->get_updated_style() );
		$this->assertTrue( $reread->next_declaration() );
		$this->assertSame( $name, $reread->get_property_name(), 'Expected the same name.' );
		$this->assertSame( $important, $reread->is_important(), 'Expected the requested priority.' );
		$this->assertSame( $value, WP_CSS_Token_Serializer::serialize( $reread->get_value_tokens() ), 'Expected the same value.' );
	}

	/**
	 * Data provider.
	 *
	 * A declaration that ends in an escape at the end of the style is written
	 * from its tokens, so its name is written by escape_ident(). NUL and
	 * invalid UTF-8 in a name read as U+FFFD.
	 *
	 * @return array<string, array{string, bool, string}>
	 */
	public static function data_set_important_declarations(): array {
		return array(
			'escaped name, written from tokens'         => array( 'w\\69 dth: 1px\\', true, "width: 1px\u{FFFD} !important;" ),
			'NUL name, written from tokens'             => array( "\0: b\\", true, "\u{FFFD}: b\u{FFFD} !important;" ),
			'invalid UTF-8 name, written from tokens'   => array( "\xFF: b\\", true, "\u{FFFD}: b\u{FFFD} !important;" ),
			'truncated UTF-8 name, written from tokens' => array( "a\xC3: b\\", true, "a\u{FFFD}: b\u{FFFD} !important;" ),
			'escaped invalid UTF-8 in a name'           => array( "a\\\xFF: b\\", true, "a\u{FFFD}: b\u{FFFD} !important;" ),
			'invalid UTF-8 custom property name'        => array( "--\xFF: b\\", true, "--\u{FFFD}: b\u{FFFD} !important;" ),
			'escaped name, priority removed'            => array( 'w\\69 dth: 1px !important; c: d', false, 'w\\69 dth: 1px; c: d;' ),
			'NUL name, priority removed'                => array( "\0: b !important; c: d", false, "\0: b; c: d;" ),
			'invalid UTF-8 name, priority removed'      => array( "\xFF: b!important; c: d", false, "\xFF: b; c: d;" ),
			'URL ending in an escape at the end'        => array( 'background: url(x\\', true, "background: url(x\u{FFFD}) !important;" ),
			'URL with whitespace ending in an escape'   => array( 'background: url( x\\', true, "background: url(x\u{FFFD}) !important;" ),
			'ident right before the priority'           => array( 'a: b!important; c: d', false, 'a: b; c: d;' ),
			'dimension right before the priority'       => array( 'a: 1px!important', false, 'a: 1px;' ),
			'string right before the priority'          => array( 'a: "s"!important', false, 'a: "s";' ),
			'function right before the priority'        => array( 'a: f(x)!important; c: d', false, 'a: f(x); c: d;' ),
			'URL right before the priority'             => array( 'a: url(x)!important', false, 'a: url(x);' ),
			'hash right before the priority'            => array( 'a: #a!important', false, 'a: #a;' ),
			'open comment after the value'              => array( 'a: b /* c', true, 'a: b !important;' ),
			'open comment right after the value'        => array( 'a: b/* c', true, 'a: b !important;' ),
			'open comment ending in a backslash'        => array( 'a: f(b) /* c \\', true, 'a: f(b) !important;' ),
			'open comment after the priority'           => array( 'a: b !important /* c', false, 'a: b;' ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::next_declaration
	 * @covers ::get_last_error
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_styles_at_the_nesting_limit
	 *
	 * @param string $style Style that opens MAX_NESTING_DEPTH blocks at once.
	 */
	public function test_reads_a_style_that_opens_max_nesting_depth_blocks( string $style ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration( 'a' ) );
		while ( $processor->next_declaration() ) {
			continue;
		}
		$this->assertNull( $processor->get_last_error() );
		$this->assertTrue( $processor->append_declaration( 'e', 'f' ) );
		$this->assertStringEndsWith( '; e: f;', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::next_declaration
	 * @covers ::get_last_error
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_styles_at_the_nesting_limit
	 *
	 * @param string $style Style that opens MAX_NESTING_DEPTH blocks at once.
	 */
	public function test_stops_at_a_style_that_opens_more_than_max_nesting_depth_blocks( string $style ) {
		$style    .= '(';
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration( 'a' ), 'Expected to read the declaration before the deep one.' );
		$this->assertFalse( $processor->next_declaration() );
		$this->assertSame( WP_HTML_Style_Attribute_Processor::ERROR_EXCEEDED_MAX_NESTING_DEPTH, $processor->get_last_error() );
		$this->assertFalse( $processor->next_declaration(), 'Expected the processor to stay stopped.' );
		$this->assertNull( $processor->get_property_name() );
		$this->assertFalse( $processor->append_declaration( 'e', 'f' ) );
		$this->assertSame( $style, $processor->get_updated_style(), 'Expected the style unchanged when nothing was edited.' );
	}

	/**
	 * Data provider.
	 *
	 * Each style has a declaration `a: b`, then text that opens
	 * MAX_NESTING_DEPTH blocks and ends at the end of the style.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_styles_at_the_nesting_limit(): array {
		$depth = WP_HTML_Style_Attribute_Processor::MAX_NESTING_DEPTH;

		return array(
			'parentheses in a value'      => array( 'a: b; width: ' . str_repeat( '(', $depth ) ),
			'functions in a value'        => array( 'a: b; width: ' . str_repeat( 'f(', $depth ) ),
			'brackets in a value'         => array( 'a: b; width: ' . str_repeat( '[', $depth ) ),
			'braces in a custom property' => array( 'a: b; --x: ' . str_repeat( '{', $depth ) ),
			'blocks in a dropped value'   => array( 'a: b; width: ! ' . str_repeat( '(', $depth ) ),
			'blocks in an at-rule'        => array( 'a: b; @x ' . str_repeat( '(', $depth ) ),
			'blocks in skipped text'      => array( 'a: b; } ' . str_repeat( '(', $depth ) ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_value
	 * @covers ::remove_declaration
	 * @covers ::append_declaration
	 * @covers ::get_last_error
	 * @covers ::get_updated_style
	 */
	public function test_edits_before_the_stop_are_kept_and_the_rest_is_copied() {
		$deep      = 'width: ' . str_repeat( '(', WP_HTML_Style_Attribute_Processor::MAX_NESTING_DEPTH + 1 );
		$processor = new WP_HTML_Style_Attribute_Processor( "a: b; c: d; /* x */ {$deep}" );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_value( 'x' ) );
		$this->assertTrue( $processor->next_declaration() );
		$this->assertFalse( $processor->next_declaration() );
		$this->assertSame( WP_HTML_Style_Attribute_Processor::ERROR_EXCEEDED_MAX_NESTING_DEPTH, $processor->get_last_error() );
		$this->assertFalse( $processor->remove_declaration(), 'Expected no current declaration after the stop.' );
		$this->assertFalse( $processor->append_declaration( 'e', 'f' ), 'Expected no append after the stop.' );
		$this->assertSame( "a: x; c: d; {$deep}", $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_value
	 * @covers ::get_last_error
	 * @covers ::get_updated_style
	 */
	public function test_get_updated_style_stops_at_text_after_the_cursor_and_copies_it() {
		$depth     = WP_HTML_Style_Attribute_Processor::MAX_NESTING_DEPTH + 1;
		$deep      = 'width: ' . str_repeat( '(', $depth ) . str_repeat( ')', $depth ) . '; e: f';
		$processor = new WP_HTML_Style_Attribute_Processor( "a: b; c: d; {$deep}" );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_value( 'x' ) );
		$this->assertNull( $processor->get_last_error() );
		$this->assertSame( "a: x; c: d; {$deep}", $processor->get_updated_style(), 'Expected the text after the stop copied, with the declaration the processor never read.' );
		$this->assertSame( WP_HTML_Style_Attribute_Processor::ERROR_EXCEEDED_MAX_NESTING_DEPTH, $processor->get_last_error() );
		$this->assertNull( $processor->get_property_name(), 'Expected no current declaration after the stop.' );
		$this->assertFalse( $processor->set_value( 'y' ) );
		$this->assertFalse( $processor->next_declaration() );
		$this->assertSame( "a: x; c: d; {$deep}", $processor->get_updated_style(), 'Expected the same style from a second call.' );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::append_declaration
	 * @covers ::get_last_error
	 * @covers ::get_updated_style
	 */
	public function test_an_append_is_refused_when_the_rest_of_the_style_is_too_deep() {
		$style     = 'a: b; width: ' . str_repeat( '(', WP_HTML_Style_Attribute_Processor::MAX_NESTING_DEPTH + 1 );
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertFalse( $processor->append_declaration( 'e', 'f' ) );
		$this->assertNull( $processor->get_last_error(), 'Expected the processor to read on until it reaches the deep text.' );
		$this->assertSame( $style, $processor->get_updated_style() );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_value( 'x' ) );
		$this->assertFalse( $processor->append_declaration( 'e', 'f' ) );
		$this->assertSame( 'a: x; width: ' . str_repeat( '(', WP_HTML_Style_Attribute_Processor::MAX_NESTING_DEPTH + 1 ), $processor->get_updated_style() );
		$this->assertSame( WP_HTML_Style_Attribute_Processor::ERROR_EXCEEDED_MAX_NESTING_DEPTH, $processor->get_last_error() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::append_declaration
	 * @covers ::get_last_error
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_styles_at_the_nesting_limit
	 *
	 * @param string $style Style that opens MAX_NESTING_DEPTH blocks at once.
	 */
	public function test_an_append_is_accepted_when_the_rest_of_the_style_is_within_the_limit( string $style ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->append_declaration( 'e', 'f' ) );
		$this->assertTrue( $processor->append_declaration( 'g', 'h' ) );
		$this->assertStringEndsWith( '; e: f; g: h;', $processor->get_updated_style() );
		$this->assertNull( $processor->get_last_error() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::append_declaration
	 * @covers ::get_last_error
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_rests_of_the_style_around_max_nesting_depth_bytes
	 *
	 * @param string $style        Style to append to.
	 * @param int    $declarations Number of declarations to read before appending.
	 * @param bool   $is_accepted  Whether the append is accepted.
	 */
	public function test_an_append_depends_on_the_blocks_the_rest_of_the_style_opens( string $style, int $declarations, bool $is_accepted ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		for ( $i = 0; $i < $declarations; $i++ ) {
			$this->assertTrue( $processor->next_declaration() );
		}

		$this->assertSame( $is_accepted, $processor->append_declaration( 'e', 'f' ) );
		$this->assertNull( $processor->get_last_error(), 'Expected the processor not to stop before the cursor reaches the deep text.' );
		if ( $is_accepted ) {
			$this->assertStringEndsWith( 'e: f;', $processor->get_updated_style() );
		} else {
			$this->assertSame( $style, $processor->get_updated_style() );
		}
	}

	/**
	 * Data provider.
	 *
	 * The style after the cursor is MAX_NESTING_DEPTH bytes (the limit), one
	 * byte over, or longer.
	 *
	 * @return array<string, array{string, int, bool}>
	 */
	public static function data_rests_of_the_style_around_max_nesting_depth_bytes(): array {
		$depth = WP_HTML_Style_Attribute_Processor::MAX_NESTING_DEPTH;

		return array(
			'limit bytes, each opening a block'       => array( str_repeat( '(', $depth ), 0, true ),
			'limit bytes after a declaration'         => array( 'a: b;' . str_repeat( '(', $depth ), 1, true ),
			'one byte over, each opening a block'     => array( str_repeat( '(', $depth + 1 ), 0, false ),
			'one byte over after a declaration'       => array( 'a: b;' . str_repeat( '(', $depth + 1 ), 1, false ),
			'one byte over, within the limit'         => array( str_repeat( '(', $depth ) . ' ', 0, true ),
			'longer, within the limit'                => array( 'a: b; ' . str_repeat( '[', $depth ), 0, true ),
			'longer, past the limit after the cursor' => array( 'a: b; c: d; width: ' . str_repeat( '(', $depth + 1 ), 1, false ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_value
	 * @covers ::append_declaration
	 * @covers ::get_last_error
	 */
	public function test_values_may_open_at_most_max_nesting_depth_blocks() {
		$depth     = WP_HTML_Style_Attribute_Processor::MAX_NESTING_DEPTH;
		$at_limit  = str_repeat( '(', $depth ) . str_repeat( ')', $depth );
		$too_deep  = '(' . $at_limit . ')';
		$processor = new WP_HTML_Style_Attribute_Processor( 'a: b' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertFalse( $processor->set_value( $too_deep ) );
		$this->assertFalse( $processor->append_declaration( 'e', $too_deep ) );
		$this->assertTrue( $processor->set_value( $at_limit ) );
		$this->assertTrue( $processor->append_declaration( 'e', $at_limit ) );
		$this->assertNull( $processor->get_last_error() );
		$this->assertSame( "a: {$at_limit}; e: {$at_limit};", $processor->get_updated_style() );
	}

	/**
	 * @covers ::set_important
	 */
	public function test_set_important_returns_false_without_current_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertFalse( $processor->set_important( true ) );
	}

	/**
	 * @covers ::remove_declaration
	 * @covers ::get_updated_style
	 */
	public function test_remove_declaration_removes_only_current_duplicate() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; color: blue; background: white;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->remove_declaration() );

		$this->assertSame( 'color: red; background: white;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::remove_declaration
	 * @covers ::get_updated_style
	 */
	public function test_remove_declaration_removes_adjacent_duplicate_declarations() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; color: blue; background: white;' );

		while ( $processor->next_declaration( 'color' ) ) {
			$this->assertTrue( $processor->remove_declaration() );
		}

		$this->assertSame( 'background: white;', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::next_declaration
	 * @covers ::remove_declaration
	 * @covers ::get_updated_style
	 */
	public function test_remove_declaration_in_a_named_loop_removes_every_matching_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; width: 1px; color: blue; color: green; height: 2px; COLOR: black' );

		$removed = 0;
		while ( $processor->next_declaration( 'color' ) ) {
			$this->assertTrue( $processor->remove_declaration() );
			++$removed;
		}

		$this->assertSame( 4, $removed );
		$this->assertSame( 'width: 1px; height: 2px;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::remove_declaration
	 * @covers ::get_property_name
	 * @covers ::is_important
	 * @covers ::get_value_tokens
	 */
	public function test_getters_return_null_after_removing_current_declaration_until_cursor_advances() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->remove_declaration() );

		$this->assertNull( $processor->get_property_name() );
		$this->assertNull( $processor->is_important() );
		$this->assertNull( $processor->get_value_tokens() );
		$this->assertFalse( $processor->remove_declaration() );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'background', $processor->get_property_name() );
	}

	/**
	 * @covers ::remove_declaration
	 * @covers ::get_updated_style
	 */
	public function test_remove_declaration_drops_comments_between_declarations() {
		$processor = new WP_HTML_Style_Attribute_Processor( '/*a*/ color: red; background: white;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->remove_declaration() );
		$this->assertSame( 'background: white;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; /*a*/ background: white;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->remove_declaration() );
		$this->assertSame( 'background: white;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; /*a*/ background: white;' );

		$this->assertTrue( $processor->next_declaration( 'background' ) );
		$this->assertTrue( $processor->remove_declaration() );
		$this->assertSame( 'color: red;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::remove_declaration
	 * @covers ::get_updated_style
	 */
	public function test_remove_declaration_drops_text_css_ignores() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; invalid; background: white;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->remove_declaration() );
		$this->assertSame( 'background: white;', $processor->get_updated_style() );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'background', $processor->get_property_name() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_append_declaration_adds_duplicate_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertTrue( $processor->append_declaration( 'color', 'color(display-p3 1 0 0)', true ) );

		$this->assertSame( 'color: red; color: color(display-p3 1 0 0) !important;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_append_declaration_preserves_multiple_appends_in_order() {
		$processor = new WP_HTML_Style_Attribute_Processor( '' );

		$this->assertTrue( $processor->append_declaration( 'color', 'red' ) );
		$this->assertTrue( $processor->append_declaration( 'background', 'white' ) );

		$this->assertSame( 'color: red; background: white;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_property_name
	 * @covers ::get_updated_style
	 * @covers ::is_important
	 * @covers ::next_declaration
	 * @covers ::remove_declaration
	 * @covers ::set_important
	 * @covers ::set_value
	 */
	public function test_mixed_mutations_preserve_the_logical_cursor_and_declaration_order() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; background: white;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->set_value( 'green', true ) );
		$this->assertTrue( $processor->set_important( false ) );
		$this->assertTrue( $processor->append_declaration( 'border', '1px', true ) );

		$this->assertSame( 'color', $processor->get_property_name() );
		$this->assertFalse( $processor->is_important() );
		$this->assertTrue( $processor->set_value( 'blue' ) );
		$this->assertSame( 'color: blue; background: white; border: 1px !important;', $processor->get_updated_style() );

		$this->assertTrue( $processor->remove_declaration() );
		$this->assertNull( $processor->get_property_name() );
		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'background', $processor->get_property_name() );
		$this->assertFalse( $processor->next_declaration(), 'Expected the cursor to skip the appended declaration.' );
		$this->assertSame( 'background: white; border: 1px !important;', $processor->get_updated_style() );

		$reread = new WP_HTML_Style_Attribute_Processor( $processor->get_updated_style() );
		$this->assertTrue( $reread->next_declaration( 'border' ) );
		$this->assertTrue( $reread->is_important() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::append_declaration
	 * @covers ::remove_declaration
	 * @covers ::set_important
	 * @covers ::set_value
	 *
	 * @dataProvider data_mutations
	 *
	 * @param string  $style      Style text.
	 * @param array[] $operations Method name and arguments of each call. Every call must return true.
	 * @param int     $index      Index of the declaration the cursor reads next after the calls.
	 */
	public function test_mutations_leave_the_declarations_a_new_processor_reads( string $style, array $operations, int $index ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );
		$appended  = array();

		foreach ( $operations as $operation ) {
			$method = array_shift( $operation );
			$this->assertTrue( $processor->$method( ...$operation ), "Expected {$method}() to return true." );
			if ( 'append_declaration' === $method ) {
				$appended[] = $operation[0];
			}
		}

		$reread       = new WP_HTML_Style_Attribute_Processor( $processor->get_updated_style() );
		$declarations = self::read_remaining_declarations( $reread );
		$tail         = array_splice( $declarations, count( $declarations ) - count( $appended ) );

		$this->assertSame(
			array_slice( $declarations, $index ),
			self::read_remaining_declarations( $processor ),
			'Expected the declarations after the cursor to be read the same way.'
		);
		$this->assertSame( $appended, array_column( $tail, 'name' ), 'Expected the appended declarations last, in order.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string, array[], int}>
	 */
	public static function data_mutations(): array {
		$style = 'color: red; width: calc(1px + 2px) !important; --x: "a" b; background: url(a.png)';
		$open  = 'color: red; width: calc(1px + var(--gap';

		return array(
			'set_value() on the first declaration'       => array(
				$style,
				array( array( 'next_declaration' ), array( 'set_value', 'rgb(1 2 3 / 50%)' ) ),
				0,
			),
			'set_value() on a middle declaration'        => array(
				$style,
				array( array( 'next_declaration' ), array( 'next_declaration' ), array( 'set_value', 'calc(100% - 2 * var(--gap, 10px))', false ) ),
				1,
			),
			'set_important() adds the priority'          => array(
				$style,
				array( array( 'next_declaration' ), array( 'set_important', true ) ),
				0,
			),
			'set_important() removes the priority'       => array(
				$style,
				array( array( 'next_declaration' ), array( 'next_declaration' ), array( 'set_important', false ) ),
				1,
			),
			'set_important() closes blocks open at EOF'  => array(
				$open,
				array( array( 'next_declaration' ), array( 'next_declaration' ), array( 'set_important', true ) ),
				1,
			),
			'remove_declaration() on the first'          => array(
				$style,
				array( array( 'next_declaration' ), array( 'remove_declaration' ) ),
				0,
			),
			'remove_declaration() on a middle one'       => array(
				$style,
				array( array( 'next_declaration' ), array( 'next_declaration' ), array( 'remove_declaration' ) ),
				1,
			),
			'remove_declaration() on the last'           => array(
				$style,
				array( array( 'next_declaration' ), array( 'next_declaration' ), array( 'next_declaration' ), array( 'next_declaration' ), array( 'remove_declaration' ) ),
				3,
			),
			'append_declaration() before the first'      => array(
				$style,
				array( array( 'append_declaration', 'padding', '1px 2px' ) ),
				0,
			),
			'append_declaration() on a declaration'      => array(
				$style,
				array( array( 'next_declaration' ), array( 'next_declaration' ), array( 'append_declaration', 'padding', '1px 2px', true ) ),
				1,
			),
			'append_declaration() closes blocks at EOF'  => array(
				$open,
				array( array( 'append_declaration', 'padding', '1px 2px' ) ),
				0,
			),
			'remove_declaration() on two in a row'       => array(
				'a:b; c:d; e:f',
				array( array( 'next_declaration' ), array( 'remove_declaration' ), array( 'next_declaration' ), array( 'remove_declaration' ) ),
				0,
			),
			'remove_declaration() with mixed whitespace' => array(
				"a:b;\n  c:d ;\t e:f  ",
				array( array( 'next_declaration' ), array( 'next_declaration' ), array( 'remove_declaration' ), array( 'next_declaration' ), array( 'remove_declaration' ) ),
				1,
			),
			'remove_declaration() after an at-rule'      => array(
				'@x{} a: b; c: d',
				array( array( 'next_declaration' ), array( 'remove_declaration' ) ),
				0,
			),
			'remove_declaration() after skipped text'    => array(
				'}x; a: b; c: d',
				array( array( 'next_declaration' ), array( 'remove_declaration' ) ),
				0,
			),
			'remove_declaration() after a comment'       => array(
				'a: b;/**/c: d;/**/e: f',
				array( array( 'next_declaration' ), array( 'next_declaration' ), array( 'remove_declaration' ) ),
				1,
			),
			'set_value() then set_important()'           => array(
				'a: b; c: d',
				array( array( 'next_declaration' ), array( 'set_value', 'y' ), array( 'set_important', true ) ),
				0,
			),
			'set_value() then remove_declaration()'      => array(
				'a: b; c: d',
				array( array( 'next_declaration' ), array( 'set_value', 'y' ), array( 'remove_declaration' ) ),
				0,
			),
			'set_important() on and off'                 => array(
				'a: b; c: d',
				array( array( 'next_declaration' ), array( 'set_important', true ), array( 'set_important', false ) ),
				0,
			),
			'set_important() off after a backslash'      => array(
				"--x: a\\\n!important; b: c",
				array( array( 'next_declaration' ), array( 'set_important', false ) ),
				0,
			),
			'mixed calls'                                => array(
				$style,
				array(
					array( 'next_declaration' ),
					array( 'set_value', 'blue', true ),
					array( 'append_declaration', 'border', '1px solid' ),
					array( 'set_important', false ),
					array( 'next_declaration' ),
					array( 'remove_declaration' ),
					array( 'append_declaration', 'margin', '0' ),
					array( 'next_declaration' ),
					array( 'set_value', '"b" c' ),
					array( 'set_important', true ),
					array( 'next_declaration', 'background' ),
					array( 'remove_declaration' ),
				),
				2,
			),
		);
	}

	/**
	 * Reads the current declaration, or the next one when the cursor is not on one, and every declaration after it.
	 *
	 * @param WP_HTML_Style_Attribute_Processor $processor Processor whose cursor moves to the end.
	 * @return array[] Name, priority, significant value tokens and serialization of each declaration.
	 */
	private static function read_remaining_declarations( WP_HTML_Style_Attribute_Processor $processor ): array {
		$declarations = array();
		if ( null === $processor->get_property_name() && ! $processor->next_declaration() ) {
			return $declarations;
		}

		do {
			$declarations[] = array(
				'name'       => $processor->get_property_name(),
				'important'  => $processor->is_important(),
				'tokens'     => self::significant_tokens( $processor->get_value_tokens() ),
				'serialized' => $processor->serialize_declaration(),
			);
		} while ( $processor->next_declaration() );

		return $declarations;
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_styles_ending_in_whitespace
	 *
	 * @param string $style    Style text.
	 * @param string $expected Updated style text.
	 */
	public function test_append_declaration_drops_trailing_whitespace( string $style, string $expected ): void {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->append_declaration( 'padding', '10px' ) );
		$this->assertSame( $expected, $processor->get_updated_style() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_styles_ending_in_whitespace(): array {
		return array(
			'space after a semicolon'         => array( 'margin: 5px; ', 'margin: 5px; padding: 10px;' ),
			'space after a value'             => array( 'margin: 5px ', 'margin: 5px; padding: 10px;' ),
			'newline and tab after a value'   => array( "margin: 5px\n\t", 'margin: 5px; padding: 10px;' ),
			'space after a comment'           => array( 'margin: 5px /* a */ ', 'margin: 5px; padding: 10px;' ),
			'whitespace only'                 => array( '   ', 'padding: 10px;' ),
			'space in an open function'       => array( 'width: var(--x ', 'width: var(--x ); padding: 10px;' ),
			'space in an unterminated string' => array( 'font-family: "a ', 'font-family: "a "; padding: 10px;' ),
			'escaped space at the end'        => array( 'font-family: a\\ ', 'font-family: a\\ ; padding: 10px;' ),
			'space in an unterminated url'    => array( 'background: url(a ', 'background: url(a ); padding: 10px;' ),
		);
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_append_declaration_drops_comments_between_declarations_and_keeps_comments_in_values() {
		$processor = new WP_HTML_Style_Attribute_Processor( '/*a*/' );

		$this->assertTrue( $processor->append_declaration( 'color', 'red' ) );
		$this->assertSame( 'color: red;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;/*a*/' );

		$this->assertTrue( $processor->append_declaration( 'background', 'white' ) );
		$this->assertSame( 'color: red; background: white;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'color: var(--x;/*keep*/);' );

		$this->assertTrue( $processor->append_declaration( 'background', 'white' ) );
		$this->assertSame( 'color: var(--x;/*keep*/); background: white;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_append_declaration_lowercases_ordinary_properties_and_preserves_custom_properties() {
		$processor = new WP_HTML_Style_Attribute_Processor( '' );

		$this->assertTrue( $processor->append_declaration( 'BackgroundColor', 'red' ) );
		$this->assertTrue( $processor->append_declaration( '--Tone', 'warm' ) );

		$this->assertSame( 'backgroundcolor: red; --Tone: warm;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::next_declaration
	 * @covers ::get_property_name
	 */
	public function test_appended_declarations_are_read_by_a_new_processor() {
		$processor = new WP_HTML_Style_Attribute_Processor( '' );

		$this->assertTrue( $processor->append_declaration( 'color', 'red' ) );
		$this->assertFalse( $processor->next_declaration(), 'Expected the cursor to skip the appended declaration.' );

		$reread = new WP_HTML_Style_Attribute_Processor( $processor->get_updated_style() );
		$this->assertTrue( $reread->next_declaration() );
		$this->assertSame( 'color', $reread->get_property_name() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::append_declaration
	 * @covers ::next_declaration
	 * @covers ::remove_declaration
	 * @covers ::get_updated_style
	 */
	public function test_removing_matching_declarations_keeps_the_appended_replacement() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red; width: 1px; COLOR: blue' );

		$this->assertTrue( $processor->append_declaration( 'color', 'green' ) );
		while ( $processor->next_declaration( 'color' ) ) {
			$this->assertTrue( $processor->remove_declaration() );
		}

		$this->assertSame( 'width: 1px; color: green;', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::append_declaration
	 * @covers ::next_declaration
	 * @covers ::get_updated_style
	 */
	public function test_appending_in_a_next_declaration_loop_ends() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'a: b; c: d' );

		$visits = 0;
		while ( $processor->next_declaration() && $visits < 10 ) {
			++$visits;
			$this->assertTrue( $processor->append_declaration( 'x', (string) $visits ) );
		}

		$this->assertSame( 2, $visits, 'Expected the loop to visit the two declarations of the constructor\'s text.' );
		$this->assertSame( 'a: b; c: d; x: 1; x: 2;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::next_declaration
	 * @covers ::get_property_name
	 * @covers ::set_value
	 */
	public function test_append_declaration_leaves_an_exhausted_cursor_exhausted() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertFalse( $processor->next_declaration() );
		$this->assertTrue( $processor->append_declaration( 'background', 'white' ) );

		$this->assertNull( $processor->get_property_name() );
		$this->assertNull( $processor->is_important() );
		$this->assertFalse( $processor->set_value( 'green' ) );

		$this->assertFalse( $processor->next_declaration() );
		$this->assertSame( 'color: red; background: white;', $processor->get_updated_style() );

		$reread = new WP_HTML_Style_Attribute_Processor( $processor->get_updated_style() );
		$this->assertTrue( $reread->next_declaration( 'background' ) );
	}

	/**
	 * @covers ::remove_declaration
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_append_declaration_after_removing_only_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;   ' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertTrue( $processor->remove_declaration() );
		$this->assertTrue( $processor->append_declaration( 'background', 'white' ) );

		$this->assertSame( 'background: white;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_append_declaration_repairs_unclosed_eof_component_values() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: var(--x' );

		$this->assertTrue( $processor->append_declaration( 'background', 'white' ) );
		$this->assertSame( 'color: var(--x); background: white;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'width: calc(1px + var(--gap' );

		$this->assertTrue( $processor->append_declaration( 'color', 'red' ) );
		$this->assertSame( 'width: calc(1px + var(--gap)); color: red;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'background: url(foo' );

		$this->assertTrue( $processor->append_declaration( 'color', 'red' ) );
		$this->assertSame( 'background: url(foo); color: red;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'background: url(foo ' );

		$this->assertTrue( $processor->append_declaration( 'border', '0' ) );
		$this->assertSame( 'background: url(foo ); border: 0;', $processor->get_updated_style() );

		$processor = new WP_HTML_Style_Attribute_Processor( 'background: url(foo\\)' );

		$this->assertTrue( $processor->append_declaration( 'border', '0' ) );
		$this->assertSame( 'background: url(foo\\)); border: 0;', $processor->get_updated_style() );
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_styles_ending_inside_a_string_or_comment
	 *
	 * @param string $style    Style text.
	 * @param string $expected Updated style text.
	 */
	public function test_append_declaration_closes_strings_and_comments_left_open( string $style, string $expected ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->append_declaration( 'background', 'white' ) );
		$this->assertSame( $expected, $processor->get_updated_style() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_styles_ending_inside_a_string_or_comment(): array {
		return array(
			'comment inside an open function'          => array( 'color: var(--x;/*keep', 'color: var(--x;/*keep*/); background: white;' ),
			'comment after a declaration'              => array( 'color: red /* a', 'color: red; background: white;' ),
			'comment ending in a slash'                => array( 'color: red /*/', 'color: red; background: white;' ),
			'comment ending in a backslash'            => array( 'color: red /* \\', 'color: red; background: white;' ),
			'comment in a value ending in a slash'     => array( 'width: f(x /*/', 'width: f(x /*/*/); background: white;' ),
			'comment in a value ending in a backslash' => array( 'width: f(x /* \\', 'width: f(x /* \\*/); background: white;' ),
			'double-quoted string'                     => array( 'font-family: "a', 'font-family: "a"; background: white;' ),
			'single-quoted string'                     => array( "font-family: 'a", "font-family: 'a'; background: white;" ),
			'string inside an open function'           => array( 'width: var(--x, "a', 'width: var(--x, "a"); background: white;' ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::set_important
	 * @covers ::get_updated_style
	 */
	public function test_set_important_closes_a_string_left_open() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'font-family: "a' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertTrue( $processor->set_important( true ) );
		$this->assertSame( 'font-family: "a" !important;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_styles_ending_in_a_backslash
	 *
	 * @param string $style Style text.
	 */
	public function test_append_declaration_closes_a_last_declaration_that_ends_in_a_backslash( string $style, string $expected ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->append_declaration( 'background', 'white' ) );
		$this->assertSame( $expected, $processor->get_updated_style() );
	}

	/**
	 * Data provider.
	 *
	 * A `\` at the end of an identifier or URL reads as U+FFFD, so the
	 * declaration is written from its tokens. A `\` at the end of a string
	 * adds nothing to it, so it is dropped.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_styles_ending_in_a_backslash(): array {
		return array(
			'backslash after an ident'            => array( 'color: x\\', "color: x\u{FFFD}; background: white;" ),
			'escaped backslash after an ident'    => array( 'color: x\\\\', 'color: x\\\\; background: white;' ),
			'backslash after a hash'              => array( 'color: #abc\\', "color: #abc\u{FFFD}; background: white;" ),
			'backslash after an at-keyword'       => array( '--x: @test\\', "--x: @test\u{FFFD}; background: white;" ),
			'backslash after a dimension'         => array( 'width: 1px\\', "width: 1px\u{FFFD}; background: white;" ),
			'escaped backslash inside a url'      => array( 'background: url(a\\\\', 'background: url(a\\\\); background: white;' ),
			'backslash inside a string'           => array( 'content: "a\\', 'content: "a"; background: white;' ),
			'escaped backslash inside a string'   => array( 'content: "a\\\\', 'content: "a\\\\"; background: white;' ),
			'backslash inside a url'              => array( 'background: url(a\\', "background: url(a\u{FFFD}); background: white;" ),
			'backslash after an ident in a block' => array( 'width: calc(1px + x\\', "width: calc(1px + x\u{FFFD}); background: white;" ),
		);
	}

	/**
	 * @ticket 65738
	 *
	 * @covers ::get_updated_style
	 * @covers ::append_declaration
	 * @covers ::remove_declaration
	 * @covers ::set_important
	 * @covers ::set_value
	 *
	 * @dataProvider data_edits_and_declaration_blocks
	 *
	 * @param string  $style      Style text.
	 * @param array[] $operations Method name and arguments of each call. Every call must return true.
	 * @param string  $expected   Updated style text.
	 */
	public function test_edits_write_the_style_as_a_declaration_block( string $style, array $operations, string $expected ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		foreach ( $operations as $operation ) {
			$method = array_shift( $operation );
			$this->assertTrue( $processor->$method( ...$operation ), "Expected {$method}() to return true." );
		}

		$this->assertSame( $expected, $processor->get_updated_style() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string, array[], string}>
	 */
	public static function data_edits_and_declaration_blocks(): array {
		$remove_first = array( array( 'next_declaration' ), array( 'remove_declaration' ) );
		$append       = array( array( 'append_declaration', 'e', 'f' ) );

		return array(
			'comments and skipped text between declarations' => array( '/* a */ color: red /* b */ ;  }x;  width: 1px', $remove_first, 'width: 1px;' ),
			'an at-rule'                            => array( '@media x { a: b } color: red; width: 1px', $remove_first, 'width: 1px;' ),
			'a comment inside a value'              => array( 'color: red; margin: 1px /* a */ 2px', $remove_first, 'margin: 1px /* a */ 2px;' ),
			'a declaration CSS drops'               => array( 'color: red; width: 1px ); top: 0', $remove_first, 'top: 0;' ),
			'a last declaration with a bad string'  => array( "color: red; top: 0; font: \"a\nb", $remove_first, 'top: 0;' ),
			'an earlier declaration with a bad url' => array( 'a: url(x y); b: c', $append, 'b: c; e: f;' ),
			'skipped text at the end'               => array( 'a: b; }x', $append, 'a: b; e: f;' ),
			'an at-rule block left open'            => array( 'a: b; @x { y', $append, 'a: b; e: f;' ),
			'every declaration removed'             => array(
				'/* a */ color: red; }x; width: 1px',
				array( array( 'next_declaration' ), array( 'remove_declaration' ), array( 'next_declaration' ), array( 'remove_declaration' ) ),
				'',
			),
			'a comment left open in a block'        => array( '--a: f(x /* c', $append, '--a: f(x /* c*/); e: f;' ),
			'a string left open, then edited'       => array(
				'a: "x',
				array( array( 'next_declaration' ), array( 'append_declaration', 'e', 'f' ), array( 'set_value', 'y' ) ),
				'a: y; e: f;',
			),
		);
	}

	/**
	 * @covers ::next_declaration
	 * @covers ::get_updated_style
	 */
	public function test_invalid_fragments_are_skipped_and_preserved() {
		$style     = 'color red; @media (min-width: 1px) { color: green; } background: white;';
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'background', $processor->get_property_name() );
		$this->assertFalse( $processor->next_declaration() );
		$this->assertSame( $style, $processor->get_updated_style() );
	}

	/**
	 * @covers ::next_declaration
	 */
	public function test_stray_right_brace_consumes_bad_declaration_until_semicolon() {
		$processor = new WP_HTML_Style_Attribute_Processor( '} color: red; background: white;' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'background', $processor->get_property_name() );
		$this->assertFalse( $processor->next_declaration() );
	}

	/**
	 * @covers ::next_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_declarations_with_values_css_ignores
	 *
	 * @param string $style Style attribute value whose first declaration CSS ignores.
	 */
	public function test_declarations_with_values_css_ignores_are_skipped_and_preserved( string $style ) {
		$processor = new WP_HTML_Style_Attribute_Processor( $style );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'color', $processor->get_property_name() );
		$this->assertFalse( $processor->next_declaration() );
		$this->assertSame( $style, $processor->get_updated_style() );
	}

	/**
	 * @covers ::next_declaration
	 */
	public function test_custom_property_values_may_mix_blocks_with_other_tokens() {
		$processor = new WP_HTML_Style_Attribute_Processor( '--x: { a } b; color: red;' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( '--x', $processor->get_property_name() );
		$this->assertTrue( $processor->next_declaration() );
		$this->assertSame( 'color', $processor->get_property_name() );
	}

	/**
	 * @covers ::next_declaration
	 * @covers ::set_value
	 * @covers ::get_updated_style
	 */
	public function test_escaped_property_names_match_decoded_names_and_are_written_as_identifiers() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'c\\6f lor: red; --t\\6f ne: cool; --Tone: warm;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertSame( 'color', $processor->get_property_name() );
		$this->assertTrue( $processor->set_value( 'green' ) );
		$this->assertSame( 'color: green; --t\\6f ne: cool; --Tone: warm;', $processor->get_updated_style() );

		$this->assertTrue( $processor->next_declaration( '--tone' ) );
		$this->assertSame( '--tone', $processor->get_property_name() );
		$this->assertTrue( $processor->set_value( 'cold' ) );
		$this->assertSame( 'color: green; --tone: cold; --Tone: warm;', $processor->get_updated_style() );

		$this->assertFalse( $processor->next_declaration( '--tone' ) );
	}

	/**
	 * @covers ::is_important
	 */
	public function test_important_inside_unclosed_function_is_not_declaration_priority() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: var(--x, red !important' );

		$this->assertTrue( $processor->next_declaration() );
		$this->assertFalse( $processor->is_important() );
	}

	/**
	 * @covers ::set_value
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_declaration_values_reject_top_level_semicolons_and_important_priority() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertFalse( $processor->set_value( 'blue; color: green' ) );
		$this->assertFalse( $processor->set_value( 'green ! important', false ) );
		$this->assertFalse( $processor->set_value( 'green ! important foo', false ) );
		$this->assertFalse( $processor->append_declaration( 'background', 'blue; color: green' ) );
		$this->assertFalse( $processor->append_declaration( 'background', 'white !important' ) );
		$this->assertFalse( $processor->append_declaration( 'background', 'white !important foo' ) );

		$this->assertSame( 'color: red;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_append_declaration_rejects_empty_values() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertFalse( $processor->append_declaration( 'background', '' ) );
		$this->assertFalse( $processor->append_declaration( 'background', '/* comment */' ) );
		$this->assertSame( 'color: red;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::set_value
	 * @covers ::get_updated_style
	 */
	public function test_set_value_rejects_comment_only_values_without_removing_declaration() {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertFalse( $processor->set_value( '/* comment */' ) );
		$this->assertSame( 'color: red;', $processor->get_updated_style() );
		$this->assertSame( 'color', $processor->get_property_name() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::set_value
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_malformed_declaration_values
	 *
	 * @param string $value Malformed CSS declaration value.
	 */
	public function test_declaration_values_reject_malformed_eof_tokens( string $value ) {
		$processor = new WP_HTML_Style_Attribute_Processor( 'color: red;' );

		$this->assertTrue( $processor->next_declaration( 'color' ) );
		$this->assertFalse( $processor->set_value( $value ) );
		$this->assertFalse( $processor->append_declaration( 'background', $value ) );
		$this->assertSame( 'color: red;', $processor->get_updated_style() );
	}

	/**
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 */
	public function test_property_names_reject_escaped_source_identifiers() {
		$processor = new WP_HTML_Style_Attribute_Processor( '' );

		$this->assertFalse( $processor->append_declaration( 'color\\', 'red' ) );
		$this->assertFalse( $processor->append_declaration( 'c\\6f lor', 'red' ) );
		$this->assertSame( '', $processor->get_updated_style() );
	}

	/**
	 * @coversNothing
	 */
	public function test_whitespace_constant_is_not_public_api() {
		$reflection = new ReflectionClass( WP_HTML_Style_Attribute_Processor::class );

		$this->assertFalse( $reflection->hasConstant( 'WHITESPACE' ) && $reflection->getReflectionConstant( 'WHITESPACE' )->isPublic() );
	}

	/**
	 * @covers ::get_updated_style
	 */
	public function test_updated_style_can_be_set_on_html_tag_processor_after_string_check() {
		$tags = new WP_HTML_Tag_Processor( '<div style="color: red; color: color(display-p3 1 0 0)">Text</div>' );
		$this->assertTrue( $tags->next_tag( 'div' ) );

		$style = $tags->get_attribute( 'style' );
		$this->assertIsString( $style );

		$styles = new WP_HTML_Style_Attribute_Processor( $style );
		$this->assertTrue( $styles->append_declaration( 'background', 'white' ) );
		$this->assertTrue( $tags->set_attribute( 'style', $styles->get_updated_style() ) );

		$this->assertSame(
			'<div style="color: red; color: color(display-p3 1 0 0); background: white;">Text</div>',
			$tags->get_updated_html()
		);
	}

	/**
	 * Builds the expected fields of a value token.
	 *
	 * @param string      $type   Token type.
	 * @param string|null $value  Token value.
	 * @param int         $start  Byte offset of the token.
	 * @param int         $length Byte length of the token.
	 * @param string|null $unit   Optional. Dimension unit. Default null.
	 * @return array{type:string, value:string|null, unit:string|null, start:int, length:int}
	 */
	private static function token( string $type, ?string $value, int $start, int $length, ?string $unit = null ): array {
		return array(
			'type'   => $type,
			'value'  => $value,
			'unit'   => $unit,
			'start'  => $start,
			'length' => $length,
		);
	}

	/**
	 * Reads the fields of a value token that the expectations compare.
	 *
	 * @param WP_CSS_Token $token Value token.
	 * @return array{type:string, value:string|null, unit:string|null, start:int, length:int}
	 */
	private static function token_fields( WP_CSS_Token $token ): array {
		return self::token( $token->get_type(), $token->get_value(), $token->get_start(), $token->get_length(), $token->get_unit() );
	}

	/**
	 * Reads every field of a token.
	 *
	 * @param WP_CSS_Token $token Token.
	 * @return array Type, flag, value, unit, start, length and whether the token is complete.
	 */
	private static function all_token_fields( WP_CSS_Token $token ): array {
		return array( $token->get_type(), $token->get_flag(), $token->get_value(), $token->get_unit(), $token->get_start(), $token->get_length(), $token->is_complete_token() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string,array}>
	 */
	public static function data_value_tokens(): array {
		return array(
			'single ident'                     => array(
				'color: red',
				array( self::token( WP_CSS_Token_Processor::TOKEN_IDENT, 'red', 7, 3 ) ),
			),
			'function with nested tokens'      => array(
				'width: calc(1px + 2%)',
				array(
					self::token( WP_CSS_Token_Processor::TOKEN_FUNCTION, 'calc', 7, 5 ),
					self::token( WP_CSS_Token_Processor::TOKEN_DIMENSION, '1', 12, 3, 'px' ),
					self::token( WP_CSS_Token_Processor::TOKEN_WHITESPACE, null, 15, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_DELIM, '+', 16, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_WHITESPACE, null, 17, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_PERCENTAGE, '2', 18, 2 ),
					self::token( WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN, null, 20, 1 ),
				),
			),
			'hash without number sign'         => array(
				'color: #fff',
				array( self::token( WP_CSS_Token_Processor::TOKEN_HASH, 'fff', 7, 4 ) ),
			),
			'important excluded'               => array(
				'color: red !important',
				array( self::token( WP_CSS_Token_Processor::TOKEN_IDENT, 'red', 7, 3 ) ),
			),
			'important without space excluded' => array(
				'color: red!important;',
				array( self::token( WP_CSS_Token_Processor::TOKEN_IDENT, 'red', 7, 3 ) ),
			),
			'leading and trailing trivia'      => array(
				"color: /* a */ \t red /* b */ ;",
				array( self::token( WP_CSS_Token_Processor::TOKEN_IDENT, 'red', 17, 3 ) ),
			),
			'trivia inside the value kept'     => array(
				'margin: 1px /* a */ 2px',
				array(
					self::token( WP_CSS_Token_Processor::TOKEN_DIMENSION, '1', 8, 3, 'px' ),
					self::token( WP_CSS_Token_Processor::TOKEN_WHITESPACE, null, 11, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_COMMENT, ' a ', 12, 7 ),
					self::token( WP_CSS_Token_Processor::TOKEN_WHITESPACE, null, 19, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_DIMENSION, '2', 20, 3, 'px' ),
				),
			),
			'custom property'                  => array(
				'--x: 1 2 3',
				array(
					self::token( WP_CSS_Token_Processor::TOKEN_NUMBER, '1', 5, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_WHITESPACE, null, 6, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_NUMBER, '2', 7, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_WHITESPACE, null, 8, 1 ),
					self::token( WP_CSS_Token_Processor::TOKEN_NUMBER, '3', 9, 1 ),
				),
			),
			'dimension unit'                   => array(
				'width: 10px',
				array( self::token( WP_CSS_Token_Processor::TOKEN_DIMENSION, '10', 7, 4, 'px' ) ),
			),
			'dimension unit decoded'           => array(
				'width: 1p\\78',
				array( self::token( WP_CSS_Token_Processor::TOKEN_DIMENSION, '1', 7, 5, 'px' ) ),
			),
			'number has no unit'               => array(
				'--x: 10',
				array( self::token( WP_CSS_Token_Processor::TOKEN_NUMBER, '10', 5, 2 ) ),
			),
			'percentage has no unit'           => array(
				'width: 10%',
				array( self::token( WP_CSS_Token_Processor::TOKEN_PERCENTAGE, '10', 7, 3 ) ),
			),
			'empty value'                      => array( 'color:;', array() ),
			'only important'                   => array( 'color: !important', array() ),
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_value_tokens_source_slices(): array {
		return array(
			'single ident'          => array( 'color: red' ),
			'function'              => array( 'width: calc(1px + 2%)' ),
			'string with escape'    => array( 'content: "a\\"b"' ),
			'trivia and important'  => array( 'color: /* a */ red /* b */ !important;' ),
			'custom property'       => array( '--x: 1 2 3' ),
			'custom property block' => array( '--x: { a } b' ),
			'comma list'            => array( 'font: 12px/1.5 "Foo Bar", sans-serif' ),
			'urls'                  => array( 'background: url(a.png) no-repeat, image-set("b.png" 2x)' ),
			'unclosed function'     => array( 'color: var(--x' ),
			'eof escape'            => array( 'color: red\\' ),
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function data_non_string_style_attribute_values(): array {
		return array(
			'false'  => array( false ),
			'int'    => array( 1 ),
			'float'  => array( 1.5 ),
			'array'  => array( array( 'color: red' ) ),
			'object' => array( new stdClass() ),
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string,bool}>
	 */
	public static function data_important_priority_syntax(): array {
		return array(
			'no whitespace'         => array( 'color: red!important;', true ),
			'whitespace after bang' => array( 'color: red ! important;', true ),
			'comment after bang'    => array( 'color: red ! /*x*/ important;', true ),
			'escaped important'     => array( 'color: red !\\69mportant;', true ),
			'nested important'      => array( 'color: var(--x, red !important);', false ),
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_declarations_with_values_css_ignores(): array {
		return array(
			'bad string'                      => array( "font-family: \"a\n; color: red;" ),
			'bad url'                         => array( 'background: url(a b); color: red;' ),
			'nested bad url'                  => array( 'background: image-set(url(a b) 1x); color: red;' ),
			'unmatched right paren'           => array( 'width: 1px ); color: red;' ),
			'unmatched right bracket'         => array( 'width: 1px ]; color: red;' ),
			'unmatched right brace'           => array( 'width: 1px }; color: red;' ),
			'mismatched closer in function'   => array( 'width: calc(1px } + 2px); color: red;' ),
			'custom property unmatched brace' => array( '--x: a } b; color: red;' ),
			'bang before important'           => array( 'padding: 0 ! 1px !important; color: red;' ),
			'important before other tokens'   => array( 'padding: 0 !important 1px; color: red;' ),
			'custom property bang'            => array( '--x: a ! b; color: red;' ),
			'block mixed with other tokens'   => array( 'width: 1px { x }; color: red;' ),
			'block before other tokens'       => array( 'width: { x } 1px; color: red;' ),
			'block before another block'      => array( 'width: { x } { y }; color: red;' ),
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_malformed_declaration_values(): array {
		return array(
			'eof string'                      => array( '"unterminated' ),
			'eof string escaped end'          => array( '"unterminated\\' ),
			'eof string apparent end escaped' => array( '"unterminated\\"' ),
			'eof comment'                     => array( '/*' ),
			'eof url'                         => array( 'url(foo' ),
			'eof url escaped end'             => array( 'url(foo\\' ),
			'eof url apparent end escaped'    => array( 'url(foo\\)' ),
			'eof escape'                      => array( 'red\\' ),
			'eof block'                       => array( 'calc(1px' ),
			'eof comment after a value'       => array( 'red /*' ),
		);
	}
}
