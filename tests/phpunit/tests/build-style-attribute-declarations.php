<?php

/**
 * Tests for build_style_attribute_declarations().
 *
 * @package WordPress
 *
 * @group testsuite
 */
class Tests_Build_Style_Attribute_Declarations extends WP_UnitTestCase {
	/**
	 * @ticket 65738
	 *
	 * @covers ::build_style_attribute_declarations
	 *
	 * @dataProvider data_build_style_attribute_declarations
	 *
	 * @param string        $style    Decoded style attribute value.
	 * @param string[]|null $expected Expected declarations.
	 */
	public function test_build_style_attribute_declarations( $style, $expected ) {
		$this->assertSame( $expected, build_style_attribute_declarations( $style ) );
	}

	/**
	 * Data provider for test_build_style_attribute_declarations().
	 *
	 * @return array<string, array{string, string[]|null}>
	 */
	public function data_build_style_attribute_declarations() {
		return array(
			'empty'                                => array( '', array() ),
			'semicolons and whitespace'            => array( " ;\t; ", array() ),
			'one declaration'                      => array( 'color:red', array( 'color: red;' ) ),
			'property name case'                   => array( 'COLOR: red', array( 'color: red;' ) ),
			'custom property name case'            => array( '--Foo: a', array( '--Foo: a;' ) ),
			'priority'                             => array( 'color: red ! IMPORTANT', array( 'color: red !important;' ) ),
			'whitespace and comments around parts' => array( "/* a */ margin /* b */ :\t1px /* c */ ! /* d */ important /* e */ ;", array( 'margin: 1px !important;' ) ),
			'whitespace run in a value'            => array( "margin: 1px \t\n 2px", array( 'margin: 1px 2px;' ) ),
			'whitespace after a comma'             => array( 'color: rgb(1, 2, 3)', array( 'color: rgb(1, 2, 3);' ) ),
			'no whitespace after a comma'          => array( 'color: rgb(1,2,3)', array( 'color: rgb(1,2,3);' ) ),
			'whitespace around an operator'        => array( 'width: calc(100% - 1px)', array( 'width: calc(100% - 1px);' ) ),
			'no whitespace before an operator'     => array( 'width: calc(100%- 1px)', array( 'width: calc(100%- 1px);' ) ),
			'signed number after a number'         => array( 'width: calc(1px+2px)', array( 'width: calc(1px+2px);' ) ),
			'comment between tokens'               => array( 'margin: 1px/* a */2px', array( 'margin: 1px/**/2px;' ) ),
			'comment beside whitespace'            => array( 'margin: 1px /* a */ 2px', array( 'margin: 1px /**/ 2px;' ) ),
			'comment inside a function'            => array( 'color: rgb(1 /* a */2 3)', array( 'color: rgb(1 /**/2 3);' ) ),
			'text like a comment in a string'      => array( 'content: "/* a  b */"', array( 'content: "/* a  b */";' ) ),
			'escapes and quotes'                   => array( "font-family: 'a\\62 c'", array( 'font-family: "abc";' ) ),
			'url'                                  => array( 'background-image: url( https://example.com/a.png )', array( 'background-image: url(https://example.com/a.png);' ) ),
			'blocks left open'                     => array( 'color: var(--x, rgb(1 2 3', array( 'color: var(--x, rgb(1 2 3));' ) ),
			'nested blocks'                        => array( '--x: a([{b}])', array( '--x: a([{b}]);' ) ),
			'repeated property'                    => array( 'color: red; color: blue', array( 'color: red;', 'color: blue;' ) ),
			'empty value'                          => array( 'color:;', array( 'color:;' ) ),
			'empty value with priority'            => array( '--x: !important', array( '--x: !important;' ) ),
			'stray closing brace'                  => array( 'color: red; }', null ),
			'at-rule'                              => array( '@media x; color: red', null ),
			'declaration without a colon'          => array( 'color red; width: 1px', null ),
			'priority without a declaration'       => array( 'color: red; !important', null ),
		);
	}
}
