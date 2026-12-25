<?php

/**
 * Tests for WP_CSS_Builder.
 *
 * @group css-api
 *
 * @coversDefaultClass WP_CSS_Builder
 */
class Tests_CssApi_WpCssBuilder extends WP_UnitTestCase {
	/**
	 * Tests that string() writes one string token that reads back as the value.
	 *
	 * @ticket 65738
	 * @dataProvider data_values
	 *
	 * @covers ::string
	 */
	public function test_string_reads_back_as_the_value( string $value, string $expected_value ): void {
		$tokens = self::tokenize( WP_CSS_Builder::string( $value ) );

		$this->assertCount( 1, $tokens );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_STRING, $tokens[0]->get_type() );
		$this->assertTrue( $tokens[0]->is_complete_token() );
		$this->assertSame( $expected_value, $tokens[0]->get_value() );
	}

	/**
	 * Tests that url() writes a url function holding one string token that reads back as the value.
	 *
	 * @ticket 65738
	 * @dataProvider data_values
	 *
	 * @covers ::url
	 */
	public function test_url_reads_back_as_the_value( string $value, string $expected_value ): void {
		$tokens = self::tokenize( WP_CSS_Builder::url( $value ) );

		$this->assertCount( 3, $tokens );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_FUNCTION, $tokens[0]->get_type() );
		$this->assertSame( 'url', $tokens[0]->get_value() );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_STRING, $tokens[1]->get_type() );
		$this->assertSame( $expected_value, $tokens[1]->get_value() );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_RIGHT_PAREN, $tokens[2]->get_type() );
	}

	/**
	 * Tests that ident() writes one ident token that reads back as the value.
	 *
	 * @ticket 65738
	 * @dataProvider data_values
	 *
	 * @covers ::ident
	 */
	public function test_ident_reads_back_as_the_value( string $value, string $expected_value ): void {
		$tokens = self::tokenize( WP_CSS_Builder::ident( $value ) );

		$this->assertCount( 1, $tokens );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_IDENT, $tokens[0]->get_type() );
		$this->assertSame( $expected_value, $tokens[0]->get_value() );
	}

	/**
	 * Tests how ident() escapes CSS identifiers.
	 *
	 * @ticket 65738
	 *
	 * @dataProvider data_ident
	 *
	 * @covers ::ident
	 */
	public function test_ident( string $input, string $expected ): void {
		$serialized = WP_CSS_Builder::ident( $input );
		$this->assertSame( $expected, $serialized );

		$processor = WP_CSS_Token_Processor::create( $serialized );
		$this->assertTrue( $processor->next_token() );
		$this->assertSame( WP_CSS_Token_Processor::TOKEN_IDENT, $processor->get_token_type() );

		$this->assertSame( str_replace( "\0", '�', $input ), $processor->get_token()->get_value() );
		$this->assertFalse( $processor->next_token() );
	}

	/**
	 * Data provider for test_ident().
	 */
	public static function data_ident(): Generator {
		// Simple identifiers and a lone hyphen.
		yield 'Simple alpha ident' => array( 'serif', 'serif' );
		yield 'Hyphenated ident' => array( 'sans-serif', 'sans-serif' );
		yield 'Underscore prefix' => array( '_foo', '_foo' );
		yield 'Single char' => array( 'a', 'a' );
		yield 'Single hyphen' => array( '-', '\\2d ' );
		yield 'Custom property prefix' => array( '--custom', '--custom' );
		yield 'Non-ASCII' => array( 'café', 'café' );
		yield 'Middle dot' => array( "a\u{B7}b", "a\u{B7}b" );
		yield 'Zero width joiner' => array( "a\u{200D}b", "a\u{200D}b" );
		yield 'Replacement character' => array( "a\u{FFFD}b", "a\u{FFFD}b" );
		yield 'Supplementary plane' => array( "a\u{1F600}b", "a\u{1F600}b" );

		// Non-ASCII code points outside the identifier code points, must be escaped.
		yield 'Leading C1 control' => array( "\u{80}a", '\\80 a' );
		yield 'No-break space within' => array( "a\u{A0}b", 'a\\a0 b' );
		yield 'Multiplication sign within' => array( "a\u{D7}b", 'a\\d7 b' );
		yield 'Greek question mark within' => array( "a\u{37E}b", 'a\\37e b' );
		yield 'Zero width space within' => array( "a\u{200B}b", 'a\\200b b' );
		yield 'U+FFFE within' => array( "a\u{FFFE}b", 'a\\fffe b' );

		// Invalid ident starts, must be escaped.
		yield 'Leading digits' => array( '123', '\\31 23' );
		yield 'Leading digit with alpha' => array( '5foo', '\\35 foo' );
		yield 'Hyphen then digit' => array( '-5px', '-\\35 px' );
		yield 'Leading space' => array( ' leading-space', '\\20 leading-space' );
		yield 'Leading tab' => array( "\tleading-tab", '\\9 leading-tab' );
		yield 'Leading control character' => array( "\x01foo", '\\1 foo' );

		// Whitespace within ident.
		yield 'Space within' => array( 'My Font', 'My\\20 Font' );
		yield 'Multiple spaces within' => array( 'a b c', 'a\\20 b\\20 c' );
		yield 'Tab within' => array( "has\ttab", 'has\\9 tab' );
		yield 'Newline within' => array( "has\nnewline", 'has\\a newline' );
		yield 'Carriage return within' => array( "has\rreturn", 'has\\d return' );
		yield 'NULL byte within' => array( "has\0null", 'has�null' );
		yield 'DEL within' => array( "has\x7Fdelete", 'has\\7f delete' );

		// Special characters.
		yield 'Apostrophe' => array( "Font's", 'Font\\27 s' );
		yield 'Angle brackets' => array( '<html>', '\\3c html\\3e ' );
		yield 'Comma' => array( 'a,b', 'a\\2c b' );
		yield 'Semicolon' => array( 'a;b', 'a\\3b b' );
		yield 'Backslash' => array( 'a\\b', 'a\\5c b' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_values(): array {
		return array(
			'plain'                  => array( 'abc', 'abc' ),
			'url with a query'       => array( 'https://example.com/a?b=1&c=2', 'https://example.com/a?b=1&c=2' ),
			'parentheses and spaces' => array( 'https://example.com/a (1).jpg', 'https://example.com/a (1).jpg' ),
			'double quote'           => array( 'a"b', 'a"b' ),
			'single quote'           => array( "a'b", "a'b" ),
			'backslash'              => array( 'a\\b', 'a\\b' ),
			'declaration delimiters' => array( 'a;b:c}d{e', 'a;b:c}d{e' ),
			'html delimiters'        => array( '</style><a>&amp;', '</style><a>&amp;' ),
			'newline and tab'        => array( "a\nb\tc\r\fd", "a\nb\tc\r\fd" ),
			'leading digit'          => array( '1a', '1a' ),
			'leading hyphen digit'   => array( '-1a', '-1a' ),
			'lone hyphen'            => array( '-', '-' ),
			'custom property name'   => array( '--a', '--a' ),
			'non-ascii'              => array( 'café 😀', 'café 😀' ),
			'null byte'              => array( "a\0b", "a\u{FFFD}b" ),
			'invalid utf-8'          => array( "a\xFFb", "a\u{FFFD}b" ),
		);
	}

	/**
	 * Tests that string() and url() write an empty value as an empty string.
	 *
	 * @ticket 65738
	 *
	 * @covers ::string
	 * @covers ::url
	 */
	public function test_empty_string_and_url(): void {
		$this->assertSame( '""', WP_CSS_Builder::string( '' ) );
		$this->assertSame( 'url("")', WP_CSS_Builder::url( '' ) );
	}

	/**
	 * Tests that ident() returns an empty string for an empty value.
	 *
	 * @ticket 65738
	 *
	 * @covers ::ident
	 */
	public function test_empty_ident(): void {
		$this->assertSame( '', WP_CSS_Builder::ident( '' ) );
	}

	/**
	 * Tests the examples in the docblocks.
	 *
	 * @ticket 65738
	 *
	 * @covers ::string
	 * @covers ::url
	 * @covers ::ident
	 */
	public function test_docblock_examples(): void {
		$this->assertSame(
			'url("https://example.com/a (1) \\22 b\\22 .jpg")',
			WP_CSS_Builder::url( 'https://example.com/a (1) "b".jpg' )
		);
		$this->assertSame( '"Say \\22 hi\\22 "', WP_CSS_Builder::string( 'Say "hi"' ) );
		$this->assertSame( 'url("https://example.com/a(1).png")', WP_CSS_Builder::url( 'https://example.com/a(1).png' ) );
		$this->assertSame( '\\31 st\\20 Font', WP_CSS_Builder::ident( '1st Font' ) );
	}

	/**
	 * Tokenizes CSS.
	 *
	 * @param string $css CSS to tokenize.
	 * @return WP_CSS_Token[] Tokens.
	 */
	private static function tokenize( string $css ): array {
		$processor = WP_CSS_Token_Processor::create( $css );
		$tokens    = array();
		while ( $processor->next_token() ) {
			$tokens[] = $processor->get_token();
		}
		return $tokens;
	}
}
