<?php

/**
 * @group formatting
 *
 * @covers ::_wp_encode_plaintext_for_xml_textnode
 */
class Tests_Formatting_EncodePlaintextForXmlTextnode extends WP_UnitTestCase {
	/**
	 * @dataProvider data_encode_plaintext_for_xml_textnode
	 *
	 * @ticket 33073
	 */
	public function test_encode_plaintext_for_xml_textnode( $input, $expected ) {
		$this->assertSame( $expected, _wp_encode_plaintext_for_xml_textnode( $input ) );
	}

	public static function data_encode_plaintext_for_xml_textnode() {
		return array(
			'plain ASCII text passes through'       => array( 'Comments on: Hello', 'Comments on: Hello' ),
			'ampersand is escaped'                  => array( 'Fish & Chips', 'Fish &#38; Chips' ),
			'angle brackets are escaped'            => array( 'a < b > c', 'a &#60; b &#62; c' ),
			'quotes pass through in a text node'    => array( '"quoted" and \'single\'', '"quoted" and \'single\'' ),
			'decoded non-breaking space is kept'    => array( "Bonjour\u{00A0}!", "Bonjour\u{00A0}!" ),
			'non-ASCII text passes through'         => array( 'মন্তব্য — café', 'মন্তব্য — café' ),
			'tab, newline and carriage return kept' => array( "a\tb\nc\rd", "a\tb\nc\rd" ),
			'control character becomes U+FFFD'      => array( "a\x01b", "a\u{FFFD}b" ),
			'null byte becomes U+FFFD'              => array( "a\x00b", "a\u{FFFD}b" ),
			'U+FFFE becomes U+FFFD'                 => array( "a\u{FFFE}b", "a\u{FFFD}b" ),
			'U+FFFF becomes U+FFFD'                 => array( "a\u{FFFF}b", "a\u{FFFD}b" ),
			'astral character passes through'       => array( "a\u{1F600}b", "a\u{1F600}b" ),
			'empty string'                          => array( '', '' ),
		);
	}
}
