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
	 * Tests that plain text without `<` or `&` is returned as a `text` construct without XML parsing.
	 *
	 * @ticket 66757
	 */
	public function test_plain_text_returns_text_construct() {
		$this->assertSame(
			array( 'text', 'Hello world' ),
			prep_atom_text_construct( 'Hello world' )
		);
	}

	/**
	 * Tests `prep_atom_text_construct()` across valid entity, valid XHTML, CDATA fallback, and `]]>` escaping branches.
	 *
	 * @ticket 66757
	 *
	 * @requires function xml_parser_create
	 *
	 * @dataProvider data_prep_atom_text_construct_xml_branches
	 *
	 * @param string $input    Input content.
	 * @param array  $expected Expected `[type, content]` tuple.
	 */
	public function test_xml_branches( $input, $expected ) {
		$this->assertSame( $expected, prep_atom_text_construct( $input ) );
	}

	/**
	 * Data provider for test_xml_branches.
	 *
	 * @return array[]
	 */
	public static function data_prep_atom_text_construct_xml_branches() {
		return array(
			'valid entity without tags returns text'   => array(
				'Tom &amp; Jerry',
				array( 'text', 'Tom &amp; Jerry' ),
			),
			'valid xhtml returns xhtml wrapper'        => array(
				'<p>Hello &amp; welcome</p>',
				array( 'xhtml', "<div xmlns='http://www.w3.org/1999/xhtml'><p>Hello &amp; welcome</p></div>" ),
			),
			'invalid xml without cdata end uses cdata' => array(
				'Tom & Jerry',
				array( 'html', '<![CDATA[Tom & Jerry]]>' ),
			),
			'invalid xml with cdata end escapes html'  => array(
				'<div>foo]]>bar',
				array( 'html', '&lt;div&gt;foo]]&gt;bar' ),
			),
		);
	}
}
