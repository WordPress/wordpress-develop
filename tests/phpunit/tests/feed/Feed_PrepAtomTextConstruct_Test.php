<?php

/**
 * Tests for the `prep_atom_text_construct()` function.
 *
 * @group feed
 *
 * @covers ::prep_atom_text_construct
 */
class Feed_PrepAtomTextConstruct_Test extends WP_UnitTestCase {

	/**
	 * Tests that `prep_atom_text_construct()` returns `xhtml` for valid markup and `html` CDATA for invalid XML.
	 *
	 * @ticket 66757
	 *
	 * @requires function xml_parser_create
	 *
	 * @dataProvider data_prep_atom_text_construct
	 *
	 * @param string $input    Input content.
	 * @param array  $expected Expected `[type, content]` tuple.
	 */
	public function test_prep_atom_text_construct( $input, $expected ) {
		$this->assertSame( $expected, prep_atom_text_construct( $input ) );
	}

	/**
	 * Data provider for test_prep_atom_text_construct.
	 *
	 * @return array[]
	 */
	public static function data_prep_atom_text_construct() {
		return array(
			'valid xhtml returns xhtml wrapper'        => array(
				'<p>Hello &amp; welcome</p>',
				array( 'xhtml', "<div xmlns='http://www.w3.org/1999/xhtml'><p>Hello &amp; welcome</p></div>" ),
			),
			'invalid xml without cdata end uses cdata' => array(
				'Tom & Jerry',
				array( 'html', '<![CDATA[Tom & Jerry]]>' ),
			),
		);
	}
}
