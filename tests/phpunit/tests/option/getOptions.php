<?php
/**
 * Test get_options().
 *
 * @group option
 *
 * @covers ::get_options
 */
class Tests_Option_GetOptions extends WP_UnitTestCase {

	/**
	 * Tests that get_options() retrieves specified options.
	 *
	 * @ticket 58962
	 */
	public function test_get_options() {
		// Create some options to prime.
		$options_to_prime = array(
			'option1',
			'option2',
		);

		/*
		 * Set values for the options,
		 * clear the cache for the options,
		 * check options are not in cache initially.
		 */
		foreach ( $options_to_prime as $option ) {
			update_option( $option, "value_$option", false );
			wp_cache_delete( $option, 'options' );
			$this->assertFalse( wp_cache_get( $option, 'options' ), "$option was not deleted from the cache." );
		}

		// Call the get_options function to retrieve the options.
		$options = get_options( array( 'option1', 'option2' ) );

		// Check that options are now in the cache.
		foreach ( $options_to_prime as $option ) {
			$this->assertSame( wp_cache_get( $option, 'options' ), get_option( $option ), "$option was not primed." );
		}

		// Check that the retrieved options are correct.
		$this->assertSame( get_option( 'option1' ), $options['option1'], 'Retrieved option1 does not match expected value.' );
		$this->assertSame( get_option( 'option2' ), $options['option2'], 'Retrieved option2 does not match expected value.' );
	}

	/**
	 * Tests get_options() with an empty input array.
	 *
	 * @ticket 58962
	 */
	public function test_get_options_with_empty_array() {
		// Call the get_options function with an empty array.
		$options = get_options( array() );

		// Make sure the result is an empty array.
		$this->assertIsArray( $options, 'An array should have been returned.' );
		$this->assertEmpty( $options, 'No options should have been returned.' );
	}

	/**
	 * Tests that get_options() loads an existing and a missing option in one query.
	 *
	 * @ticket 58962
	 */
	public function test_get_options_with_nonexistent_options() {
		add_option( 'option1', 'value_option1', '', false );
		wp_cache_delete( 'option1', 'options' );

		$queries_before = get_num_queries();
		$options        = get_options( array( 'option1', 'nonexistent_option' ) );

		$this->assertSame( 1, get_num_queries() - $queries_before, 'Both options should be loaded in a single query.' );
		$this->assertSame(
			array(
				'option1'            => 'value_option1',
				'nonexistent_option' => false,
			),
			$options,
			'The missing option should be returned as false alongside the existing value.'
		);

		$notoptions = wp_cache_get( 'notoptions', 'options' );
		$this->assertArrayHasKey( 'nonexistent_option', $notoptions, 'The missing option should be cached as missing.' );
		$this->assertArrayNotHasKey( 'option1', $notoptions, 'The existing option should not be cached as missing.' );
	}
}
