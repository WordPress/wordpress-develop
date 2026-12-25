<?php

/**
 * Tests for the _wp_array_get() function
 *
 * @since 5.6.0
 *
 * @group functions
 *
 * @covers ::_wp_array_get
 */
class Functions_WpArrayGet_Test extends WP_UnitTestCase {

	/**
	 * Tests _wp_array_get() with invalid parameters.
	 *
	 * @ticket 51720
	 */
	public function test_wp_array_get_invalid_parameters() {
		$this->assertSame(
			null,
			_wp_array_get(
				null,
				array( 'a' )
			)
		);

		$this->assertSame(
			null,
			_wp_array_get(
				array(
					'key' => 4,
				),
				null
			)
		);

		$this->assertSame(
			null,
			_wp_array_get(
				array(
					'key' => 4,
				),
				array()
			)
		);

		$this->assertSame(
			true,
			_wp_array_get(
				array(
					'key' => 4,
				),
				array(),
				true
			)
		);
	}

	/**
	 * Tests _wp_array_get() with non-subtree paths.
	 *
	 * @ticket 51720
	 */
	public function test_wp_array_get_simple_non_subtree() {
		// Simple non-subtree test.
		$this->assertSame(
			4,
			_wp_array_get(
				array(
					'key' => 4,
				),
				array( 'key' )
			)
		);

		// Simple non-subtree not found.
		$this->assertSame(
			null,
			_wp_array_get(
				array(
					'key' => 4,
				),
				array( 'invalid' )
			)
		);

		// Simple non-subtree not found with a default.
		$this->assertSame(
			1,
			_wp_array_get(
				array(
					'key' => 4,
				),
				array( 'invalid' ),
				1
			)
		);

		// Simple non-subtree integer path.
		$this->assertSame(
			'b',
			_wp_array_get(
				array(
					'a',
					'b',
					'c',
				),
				array( 1 )
			)
		);
	}

	/**
	 * Tests _wp_array_get() with subtrees.
	 *
	 * @ticket 51720
	 */
	public function test_wp_array_get_subtree() {
		$this->assertSame(
			array( 'c' => 1 ),
			_wp_array_get(
				array(
					'a' => array(
						'b' => array(
							'c' => 1,
						),
					),
				),
				array( 'a', 'b' )
			)
		);

		$this->assertSame(
			1,
			_wp_array_get(
				array(
					'a' => array(
						'b' => array(
							'c' => 1,
						),
					),
				),
				array( 'a', 'b', 'c' )
			)
		);

		$this->assertSame(
			null,
			_wp_array_get(
				array(
					'a' => array(
						'b' => array(
							'c' => 1,
						),
					),
				),
				array( 'a', 'b', 'c', 'd' )
			)
		);
	}

	/**
	 * Tests _wp_array_get() with zero strings.
	 *
	 * @ticket 51720
	 */
	public function test_wp_array_get_handle_zeros() {
		$this->assertSame(
			'b',
			_wp_array_get(
				array(
					'-0' => 'a',
					'0'  => 'b',
				),
				array( 0 )
			)
		);

		$this->assertSame(
			'b',
			_wp_array_get(
				array(
					'-0' => 'a',
					'0'  => 'b',
				),
				array( -0 )
			)
		);

		$this->assertSame(
			'a',
			_wp_array_get(
				array(
					'-0' => 'a',
					'0'  => 'b',
				),
				array( '-0' )
			)
		);

		$this->assertSame(
			'b',
			_wp_array_get(
				array(
					'-0' => 'a',
					'0'  => 'b',
				),
				array( '0' )
			)
		);
	}

	/**
	 * Tests _wp_array_get() with null values.
	 *
	 * @ticket 51720
	 */
	public function test_wp_array_get_null() {
		$this->assertSame(
			null,
			_wp_array_get(
				array(
					'key' => null,
				),
				array( 'key' ),
				true
			)
		);

		$this->assertSame(
			true,
			_wp_array_get(
				array(
					'key' => null,
				),
				array( 'key', 'subkey' ),
				true
			)
		);
	}

	/**
	 * Tests _wp_array_get() with empty paths.
	 *
	 * @ticket 51720
	 */
	public function test_wp_array_get_empty_paths() {
		$this->assertSame(
			null,
			_wp_array_get(
				array(
					'a' => 4,
				),
				array()
			)
		);

		$this->assertSame(
			null,
			_wp_array_get(
				array(
					'a' => array(
						'b' => array(
							'c' => 1,
						),
					),
				),
				array( 'a', 'b', array() )
			)
		);
	}
}
