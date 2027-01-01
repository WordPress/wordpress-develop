<?php

/**
 * Test the block WP_Duotone class.
 *
 * @group block-supports
 *
 * @coversDefaultClass WP_Duotone
 */

class Tests_Block_Supports_Duotone extends WP_UnitTestCase {
	/**
	 * Tests that unsupported duotone attribute types leave the block unchanged.
	 *
	 * @ticket 65817
	 * @dataProvider data_render_duotone_support_invalid_attribute
	 * @covers ::render_duotone_support
	 *
	 * @param mixed $duotone Invalid duotone attribute value.
	 */
	public function test_render_duotone_support_invalid_attribute( $duotone ) {
		$block         = array(
			'blockName' => 'core/image',
			'attrs'     => array( 'style' => array( 'color' => array( 'duotone' => $duotone ) ) ),
		);
		$wp_block      = new WP_Block( $block );
		$block_content = '<figure class="wp-block-image size-full"><img src="/my-image.jpg" /></figure>';

		$this->assertSame( $block_content, WP_Duotone::render_duotone_support( $block_content, $block, $wp_block ) );
	}

	/**
	 * @return array
	 */
	public static function data_render_duotone_support_invalid_attribute() {
		return array(
			'false'   => array( false ),
			'true'    => array( true ),
			'integer' => array( 1 ),
			'float'   => array( 1.5 ),
		);
	}

	/**
	 * Tests whether the duotone preset class is added to the block.
	 *
	 * @ticket 58555
	 *
	 * @covers ::render_duotone_support
	 */
	public function test_render_duotone_support_preset() {
		$block         = array(
			'blockName' => 'core/image',
			'attrs'     => array( 'style' => array( 'color' => array( 'duotone' => 'var:preset|duotone|blue-orange' ) ) ),
		);
		$wp_block      = new WP_Block( $block );
		$block_content = '<figure class="wp-block-image size-full"><img src="/my-image.jpg" /></figure>';
		$expected      = '<figure class="wp-block-image size-full wp-duotone-blue-orange"><img src="/my-image.jpg" /></figure>';
		$this->assertSame( $expected, WP_Duotone::render_duotone_support( $block_content, $block, $wp_block ) );
	}

	/**
	 * Tests whether the duotone unset class is added to the block.
	 *
	 * @ticket 58555
	 *
	 * @covers ::render_duotone_support
	 */
	public function test_render_duotone_support_css() {
		$block         = array(
			'blockName' => 'core/image',
			'attrs'     => array( 'style' => array( 'color' => array( 'duotone' => 'unset' ) ) ),
		);
		$wp_block      = new WP_Block( $block );
		$block_content = '<figure class="wp-block-image size-full"><img src="/my-image.jpg" /></figure>';
		$expected      = '/<figure class="wp-block-image size-full wp-duotone-unset-\d+"><img src="\\/my-image.jpg" \\/><\\/figure>/';
		$this->assertMatchesRegularExpression( $expected, WP_Duotone::render_duotone_support( $block_content, $block, $wp_block ) );
	}

	/**
	 * Tests whether the duotone custom class is added to the block.
	 *
	 * @covers ::render_duotone_support
	 */
	public function test_render_duotone_support_custom() {
		$block         = array(
			'blockName' => 'core/image',
			'attrs'     => array( 'style' => array( 'color' => array( 'duotone' => array( '#FFFFFF', '#000000' ) ) ) ),
		);
		$wp_block      = new WP_Block( $block );
		$block_content = '<figure class="wp-block-image size-full"><img src="/my-image.jpg" /></figure>';
		$expected      = '/<figure class="wp-block-image size-full wp-duotone-ffffff-000000-\d+"><img src="\\/my-image.jpg" \\/><\\/figure>/';
		$this->assertMatchesRegularExpression( $expected, WP_Duotone::render_duotone_support( $block_content, $block, $wp_block ) );
	}

	/**
	 * @ticket 65576
	 *
	 * @covers ::restore_image_outer_container
	 */
	public function test_restore_image_outer_container_moves_duotone_class_to_wrapper_in_classic_theme() {
		switch_theme( 'default' );

		$block_content = '<div class="wp-block-image"><figure class="alignright wp-duotone-blue-orange size-full"><img src="/my-image.jpg"></figure></div>';
		$expected      = '<div class="wp-block-image wp-duotone-blue-orange"><figure class="alignright size-full"><img src="/my-image.jpg"></figure></div>';

		$this->assertEqualHTML( $expected, WP_Duotone::restore_image_outer_container( $block_content ) );
	}

	/**
	 * Tests whether the slug is extracted from the attribute.
	 *
	 * @dataProvider data_get_slug_from_attribute
	 * @covers ::get_slug_from_attribute
	 */
	public function test_get_slug_from_attribute( $data_attr, $expected ) {

		$reflection = new ReflectionMethod( 'WP_Duotone', 'get_slug_from_attribute' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$this->assertSame( $expected, $reflection->invoke( null, $data_attr ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_get_slug_from_attribute() {
		return array(
			'pipe-slug'                       => array( 'var:preset|duotone|blue-orange', 'blue-orange' ),
			'css-var'                         => array( 'var(--wp--preset--duotone--blue-orange)', 'blue-orange' ),
			'css-var-invalid-slug-chars'      => array( 'var(--wp--preset--duotone--.)', '.' ),
			'css-var-missing-end-parenthesis' => array( 'var(--wp--preset--duotone--blue-orange', '' ),
			'invalid'                         => array( 'not a valid attribute', '' ),
			'css-var-no-value'                => array( 'var(--wp--preset--duotone--)', '' ),
			'pipe-slug-no-value'              => array( 'var:preset|duotone|', '' ),
			'css-var-spaces'                  => array( 'var(--wp--preset--duotone--    ', '' ),
			'pipe-slug-spaces'                => array( 'var:preset|duotone|  ', '' ),
			'array-of-colors'                 => array( array( '#000000', '#ffffff' ), '' ),
			'empty-array'                     => array( array(), '' ),
		);
	}

	/**
	 * Tests whether the CSS declarations are generated even if the block content is
	 * empty. This is needed to make the CSS output stable across paginations for
	 * features like the enhanced pagination of the Query block.
	 *
	 * @ticket 59694
	 *
	 * @covers ::render_duotone_support
	 */
	public function test_css_declarations_are_generated_even_with_empty_block_content() {
		$block    = array(
			'blockName' => 'core/image',
			'attrs'     => array( 'style' => array( 'color' => array( 'duotone' => 'var:preset|duotone|blue-orange' ) ) ),
		);
		$wp_block = new WP_Block( $block );

		/*
		 * Handling to access the static WP_Duotone::$block_css_declarations property.
		 *
		 * Why is an instance needed?
		 * WP_Duotone is a static class by design, meaning it only contains static properties and methods.
		 * In production, it should not be instantiated. However, as of PHP 8.3, ReflectionProperty::setValue()
		 * needs an object.
		 */
		$wp_duotone                      = new WP_Duotone();
		$block_css_declarations_property = new ReflectionProperty( 'WP_Duotone', 'block_css_declarations' );
		if ( PHP_VERSION_ID < 80100 ) {
			$block_css_declarations_property->setAccessible( true );
		}
		$previous_value = $block_css_declarations_property->getValue();
		$block_css_declarations_property->setValue( $wp_duotone, array() );

		WP_Duotone::render_duotone_support( '', $block, $wp_block );
		$actual = $block_css_declarations_property->getValue();

		// Reset the property.
		$block_css_declarations_property->setValue( $wp_duotone, $previous_value );
		if ( PHP_VERSION_ID < 80100 ) {
			$block_css_declarations_property->setAccessible( false );
		}

		$this->assertNotEmpty( $actual );
	}

	/**
	 * @dataProvider data_is_preset
	 */
	public function test_is_preset( $data_attr, $expected ) {
		$reflection = new ReflectionMethod( 'WP_Duotone', 'is_preset' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$this->assertSame( $expected, $reflection->invoke( null, $data_attr ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_is_preset() {
		return array(
			'pipe-slug'                       => array( 'var:preset|duotone|blue-orange', true ),
			'css-var'                         => array( 'var(--wp--preset--duotone--blue-orange)', true ),
			'css-var-invalid-slug-chars'      => array( 'var(--wp--preset--duotone--.)', false ),
			'css-var-missing-end-parenthesis' => array( 'var(--wp--preset--duotone--blue-orange', false ),
			'invalid'                         => array( 'not a valid attribute', false ),
			'array-of-colors'                 => array( array( '#000000', '#ffffff' ), false ),
			'empty-array'                     => array( array(), false ),
		);
	}

	/**
	 * @dataProvider data_colord_parse_hue
	 * @ticket 59496
	 */
	public function test_colord_parse_hue( $value, $unit, $expected ) {
		$reflection = new ReflectionMethod( 'WP_Duotone', 'colord_parse_hue' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$this->assertSame( $expected, $reflection->invoke( null, $value, $unit ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_colord_parse_hue() {
		return array(
			'deg-angle-unit'                => array( 120, 'deg', 120.0 ),
			'grad-angle-unit'               => array( 120, 'grad', 108.0 ),
			'turn-angle-unit'               => array( 120, 'turn', 43200.0 ),
			'rad-angle-unit'                => array( 120, 'rad', 6875.493541569878 ),
			'empty-angle-unit'              => array( 120, '', 120.0 ),
			'invalid-angle-unit'            => array( 120, 'invalid', 120.0 ),
			'negative-value-deg-angle-unit' => array( -120, 'deg', -120.0 ),
		);
	}

	/**
	 * Tests that a number is limited to the given range.
	 *
	 * @ticket 64113
	 * @dataProvider data_colord_clamp
	 * @covers ::colord_clamp
	 */
	public function test_colord_clamp( $number, $min, $max, $expected ) {
		$reflection = new ReflectionMethod( 'WP_Duotone', 'colord_clamp' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$this->assertSame( $expected, $reflection->invoke( null, $number, $min, $max ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_colord_clamp() {
		return array(
			'below-min'      => array( -5, 0, 10, 0 ),
			'above-max'      => array( 15, 0, 10, 10 ),
			'within-range'   => array( 5, 0, 10, 5 ),
			'at-min'         => array( 0, 0, 10, 0 ),
			'at-max'         => array( 10, 0, 10, 10 ),
			'negative-range' => array( -5, -10, -1, -5 ),
			'float-in-range' => array( 0.5, 0, 1, 0.5 ),
		);
	}

	/**
	 * Tests that a hue is normalized to a positive angle of at most 360 degrees.
	 *
	 * @ticket 64113
	 * @dataProvider data_colord_clamp_hue
	 * @covers ::colord_clamp_hue
	 */
	public function test_colord_clamp_hue( $degrees, $expected ) {
		$reflection = new ReflectionMethod( 'WP_Duotone', 'colord_clamp_hue' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$this->assertEqualsWithDelta( $expected, $reflection->invoke( null, $degrees ), 0.01 );
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_colord_clamp_hue() {
		return array(
			'within-range'            => array( 120, 120 ),
			'zero'                    => array( 0, 360 ),
			'full-turn'               => array( 360, 360 ),
			'above-full-turn'         => array( 480, 120 ),
			'negative'                => array( -120, 240 ),
			'negative-over-full-turn' => array( -480, 240 ),
			'infinite'                => array( INF, 360 ),
			'not-a-number'            => array( NAN, 360 ),
		);
	}

	/**
	 * Tests that hex colors are converted to RGBA values.
	 *
	 * @ticket 64113
	 * @dataProvider data_colord_parse_hex
	 * @covers ::colord_parse_hex
	 */
	public function test_colord_parse_hex( $hex, $expected ) {
		$reflection = new ReflectionMethod( 'WP_Duotone', 'colord_parse_hex' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$this->assertSame( $expected, $reflection->invoke( null, $hex ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_colord_parse_hex() {
		return array(
			'hex3'               => array(
				'#f80',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 1,
				),
			),
			'hex4'               => array(
				'#f808',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 0.53,
				),
			),
			'hex6'               => array(
				'#ff8800',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 1,
				),
			),
			'hex8'               => array(
				'#ff880080',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 0.5,
				),
			),
			'uppercase'          => array(
				'#FF8800',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 1,
				),
			),
			'five-digits'        => array(
				'#ff880',
				null,
			),
			'seven-digits'       => array(
				'#ff88008',
				null,
			),
			'missing-hash'       => array(
				'ff8800',
				null,
			),
			'invalid-characters' => array(
				'#gg8800',
				null,
			),
			'empty-string'       => array(
				'',
				null,
			),
		);
	}

	/**
	 * Tests that RGB[A] color strings are converted to RGBA values.
	 *
	 * @ticket 64113
	 * @dataProvider data_colord_parse_rgba_string
	 * @covers ::colord_parse_rgba_string
	 */
	public function test_colord_parse_rgba_string( $input, $expected ) {
		$reflection = new ReflectionMethod( 'WP_Duotone', 'colord_parse_rgba_string' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$actual = $reflection->invoke( null, $input );

		if ( null === $expected ) {
			$this->assertNull( $actual );
		} else {
			$this->assertEqualsWithDelta( $expected, $actual, 0.01 );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_colord_parse_rgba_string() {
		return array(
			'rgb-commas'       => array(
				'rgb(255, 136, 0)',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 1,
				),
			),
			'rgba-commas'      => array(
				'rgba(255, 136, 0, 0.5)',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 0.5,
				),
			),
			'rgb-spaces'       => array(
				'rgb(255 136 0)',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 1,
				),
			),
			'rgba-spaces'      => array(
				'rgb(255 136 0 / 50%)',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 0.5,
				),
			),
			'percentages'      => array(
				'rgb(100%, 50%, 0%)',
				array(
					'r' => 255,
					'g' => 127.5,
					'b' => 0,
					'a' => 1,
				),
			),
			'out-of-range'     => array(
				'rgba(300, -20, 0, 2)',
				array(
					'r' => 255,
					'g' => 0,
					'b' => 0,
					'a' => 1,
				),
			),
			'mixed-units'      => array(
				'rgb(100%, 136, 0)',
				null,
			),
			'missing-channel'  => array(
				'rgb(255, 136)',
				null,
			),
			'mixed-separators' => array(
				'rgb(255, 136 0)',
				null,
			),
			'not-rgb'          => array(
				'hsl(120, 100%, 50%)',
				null,
			),
		);
	}

	/**
	 * Tests that HSL[A] color strings are converted to RGBA values.
	 *
	 * @ticket 64113
	 * @dataProvider data_colord_parse_hsla_string
	 * @covers ::colord_parse_hsla_string
	 */
	public function test_colord_parse_hsla_string( $input, $expected ) {
		$reflection = new ReflectionMethod( 'WP_Duotone', 'colord_parse_hsla_string' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$actual = $reflection->invoke( null, $input );

		if ( null === $expected ) {
			$this->assertNull( $actual );
		} else {
			$this->assertEqualsWithDelta( $expected, $actual, 0.01 );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_colord_parse_hsla_string() {
		return array(
			'red'                 => array(
				'hsl(0, 100%, 50%)',
				array(
					'r' => 255,
					'g' => 0,
					'b' => 0,
					'a' => 1,
				),
			),
			'green'               => array(
				'hsl(120, 100%, 50%)',
				array(
					'r' => 0,
					'g' => 255,
					'b' => 0,
					'a' => 1,
				),
			),
			'blue'                => array(
				'hsl(240, 100%, 50%)',
				array(
					'r' => 0,
					'g' => 0,
					'b' => 255,
					'a' => 1,
				),
			),
			'white'               => array(
				'hsl(0, 0%, 100%)',
				array(
					'r' => 255,
					'g' => 255,
					'b' => 255,
					'a' => 1,
				),
			),
			'black'               => array(
				'hsl(0, 0%, 0%)',
				array(
					'r' => 0,
					'g' => 0,
					'b' => 0,
					'a' => 1,
				),
			),
			'light-color'         => array(
				'hsl(210, 50%, 75%)',
				array(
					'r' => 159.375,
					'g' => 191.25,
					'b' => 223.125,
					'a' => 1,
				),
			),
			'hsla-commas'         => array(
				'hsla(120, 100%, 50%, 0.5)',
				array(
					'r' => 0,
					'g' => 255,
					'b' => 0,
					'a' => 0.5,
				),
			),
			'hsla-spaces'         => array(
				'hsl(120 100% 50% / 50%)',
				array(
					'r' => 0,
					'g' => 255,
					'b' => 0,
					'a' => 0.5,
				),
			),
			'turn-unit'           => array(
				'hsl(0.5turn, 100%, 50%)',
				array(
					'r' => 0,
					'g' => 255,
					'b' => 255,
					'a' => 1,
				),
			),
			'negative-hue'        => array(
				'hsl(-120, 100%, 50%)',
				array(
					'r' => 0,
					'g' => 0,
					'b' => 255,
					'a' => 1,
				),
			),
			'out-of-range'        => array(
				'hsl(120, 150%, 50%)',
				array(
					'r' => 0,
					'g' => 255,
					'b' => 0,
					'a' => 1,
				),
			),
			'missing-percentages' => array(
				'hsl(120, 100, 50)',
				null,
			),
			'not-hsl'             => array(
				'rgb(255, 136, 0)',
				null,
			),
		);
	}

	/**
	 * Tests that each supported color format is recognized.
	 *
	 * @ticket 64113
	 * @dataProvider data_colord_parse
	 * @covers ::colord_parse
	 */
	public function test_colord_parse( $input, $expected ) {
		$reflection = new ReflectionMethod( 'WP_Duotone', 'colord_parse' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$actual = $reflection->invoke( null, $input );

		if ( null === $expected ) {
			$this->assertNull( $actual );
		} else {
			$this->assertEqualsWithDelta( $expected, $actual, 0.01 );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_colord_parse() {
		return array(
			'hex'          => array(
				'#ff8800',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 1,
				),
			),
			'rgb'          => array(
				'rgb(255, 136, 0)',
				array(
					'r' => 255,
					'g' => 136,
					'b' => 0,
					'a' => 1,
				),
			),
			'hsl'          => array(
				'hsl(120, 100%, 50%)',
				array(
					'r' => 0,
					'g' => 255,
					'b' => 0,
					'a' => 1,
				),
			),
			'color-name'   => array(
				'red',
				null,
			),
			'empty-string' => array(
				'',
				null,
			),
		);
	}
}
