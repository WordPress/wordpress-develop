<?php

/**
 * Tests wp_array_slice_assoc function
 *
 * @since 5.3.0
 *
 * @group functions
 *
 * @covers ::wp_array_slice_assoc
 */
class Functions_WpArraySliceAssoc_Test extends WP_UnitTestCase {

	/**
	 * Tests wp_array_slice_assoc().
	 *
	 * @dataProvider data_wp_array_slice_assoc_arrays
	 *
	 * @ticket 46638
	 *
	 * @param array<int|string, mixed> $target_array The original array.
	 * @param array<int|string>        $keys         The list of keys.
	 * @param array<int|string, mixed> $expected     The expected result.
	 */
	public function test_wp_array_slice_assoc( array $target_array, array $keys, array $expected ): void {
		$this->assertSame( $expected, wp_array_slice_assoc( $target_array, $keys ) );
	}

	/**
	 * Data provider for {@see self::test_wp_array_slice_assoc()}.
	 *
	 * @return array<int|string, array{ 0: array<int|string, mixed>, 1: array<int|string>, 2: array<int|string, mixed> }>
	 */
	public static function data_wp_array_slice_assoc_arrays(): array {
		return array(
			array(
				array( 1 => 1 ),
				array( 1 ),
				array( 1 => 1 ),
			),
			array(
				array( 1 => 1 ),
				array( 0 ),
				array(),
			),
			array(
				array( 1 => array( 1 => 1 ) ),
				array( 1 ),
				array( 1 => array( 1 => 1 ) ),
			),
			array(
				array(
					1 => 1,
					2 => 2,
				),
				array( 1 ),
				array( 1 => 1 ),
			),
			array(
				array(
					1 => 1,
					2 => 2,
				),
				array( 2 ),
				array( 2 => 2 ),
			),
			array(
				array(
					1 => 1,
					2 => 2,
				),
				array( 1, 1 ),
				array( 1 => 1 ),
			),
			array(
				array( 1 => array( 1 => array( 1 => 1 ) ) ),
				array( 1 ),
				array( 1 => array( 1 => array( 1 => 1 ) ) ),
			),
			array(
				array(
					1 => 1,
					2 => 2,
				),
				array( 1, 2 ),
				array(
					1 => 1,
					2 => 2,
				),
			),
			array(
				array(
					'1' => '1',
					'2' => '2',
				),
				array( '1' ),
				array( '1' => '1' ),
			),
			array(
				array(
					'1' => '1',
					'2' => '2',
				),
				array( '2' ),
				array( '2' => '2' ),
			),
			array(
				array(
					'1' => '1',
					'2' => '2',
				),
				array( 1 ),
				array( '1' => '1' ),
			),
			array(
				array(
					'1' => '1',
					'2' => '2',
				),
				array( 1 ),
				array( '1' => '1' ),
			),
			array(
				array( 1 => 1 ),
				array( '1' ),
				array( 1 => 1 ),
			),
			'string keys'                      => array(
				array(
					'orderby' => 'name',
					'order'   => 'ASC',
					'number'  => 10,
				),
				array( 'orderby', 'number', 'missing' ),
				array(
					'orderby' => 'name',
					'number'  => 10,
				),
			),
			'string key from mixed input keys' => array(
				array(
					'a' => 1,
					5   => 2,
				),
				array( 'a' ),
				array( 'a' => 1 ),
			),
			'mixed keys from mixed input keys' => array(
				array(
					'a' => 1,
					'b' => 2,
					5   => 3,
				),
				array( 5, 'a' ),
				array(
					5   => 3,
					'a' => 1,
				),
			),
		);
	}
}
