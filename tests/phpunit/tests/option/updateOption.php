<?php

/**
 * @group option
 */
class Tests_Option_UpdateOption extends WP_UnitTestCase {
	/**
	 * @ticket 31047
	 *
	 * @covers ::add_filter
	 * @covers ::update_option
	 * @covers ::remove_filter
	 */
	public function test_should_respect_default_option_filter_when_option_does_not_yet_exist_in_database() {
		add_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );
		$added = update_option( 'doesnotexist', 'bar' );
		remove_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );

		$this->assertTrue( $added );
		$this->assertSame( 'bar', get_option( 'doesnotexist' ) );
	}

	/**
	 * A value equal to the default of a missing option is stored, so code that does not apply
	 * that default reads the same value.
	 *
	 * @ticket 67122
	 *
	 * @covers ::update_option
	 */
	public function test_should_add_value_equal_to_default_when_option_does_not_yet_exist_in_database() {
		add_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );
		$added = update_option( 'doesnotexist', 'foo' );
		remove_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );

		$this->assertTrue( $added, 'The option should be added.' );
		$this->assertSame( 'foo', get_option( 'doesnotexist' ), 'The stored value should be read without the default.' );
	}

	/**
	 * A value equal to the default of an existing option is not written again.
	 *
	 * @ticket 67122
	 *
	 * @covers ::update_option
	 */
	public function test_should_not_update_existing_option_with_value_equal_to_default() {
		add_option( 'doesnotexist', 'foo' );
		add_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );

		$num_queries = get_num_queries();
		$updated     = update_option( 'doesnotexist', 'foo' );
		remove_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );

		$this->assertFalse( $updated, 'The option should not be updated.' );
		$this->assertSame( $num_queries, get_num_queries(), 'No database query should run.' );
	}

	/**
	 * A false value for a missing option without a default is still not stored.
	 *
	 * @ticket 67122
	 *
	 * @covers ::update_option
	 */
	public function test_should_not_add_false_when_option_does_not_yet_exist_in_database() {
		$this->assertFalse( update_option( 'doesnotexist', false ), 'The option should not be added.' );
		$this->assertFalse( get_option( 'doesnotexist' ), 'The option should still not exist.' );
	}

	/**
	 * @ticket 26394
	 *
	 * @covers ::update_option
	 * @covers ::wp_load_alloptions
	 * @covers ::get_option
	 */
	public function test_should_set_autoload_yes_for_nonexistent_option_when_autoload_param_is_missing() {
		$this->flush_cache();
		update_option( 'test_update_option_default', 'value' );
		$this->flush_cache();

		// Populate the alloptions cache, which includes autoload=yes options.
		wp_load_alloptions();

		$before = get_num_queries();
		$value  = get_option( 'test_update_option_default' );
		$after  = get_num_queries();

		$this->assertSame( $before, $after );
		$this->assertSame( $value, 'value' );
	}

	/**
	 * @ticket 26394
	 *
	 * @covers ::update_option
	 * @covers ::wp_load_alloptions
	 * @covers ::get_option
	 */
	public function test_should_set_autoload_yes_for_nonexistent_option_when_autoload_param_is_yes() {
		$this->flush_cache();
		update_option( 'test_update_option_default', 'value', true );
		$this->flush_cache();

		// Populate the alloptions cache, which includes autoload=yes options.
		wp_load_alloptions();

		$before = get_num_queries();
		$value  = get_option( 'test_update_option_default' );
		$after  = get_num_queries();

		$this->assertSame( $before, $after );
		$this->assertSame( $value, 'value' );
	}

	/**
	 * @ticket 26394
	 *
	 * @covers ::update_option
	 * @covers ::wp_load_alloptions
	 * @covers ::get_option
	 */
	public function test_should_set_autoload_no_for_nonexistent_option_when_autoload_param_is_no() {
		$this->flush_cache();
		update_option( 'test_update_option_default', 'value', 'no' );
		$this->flush_cache();

		// Populate the alloptions cache, which does not include autoload=no options.
		wp_load_alloptions();

		$before = get_num_queries();
		$value  = get_option( 'test_update_option_default' );
		$after  = get_num_queries();

		// Database has been hit.
		$this->assertSame( $before + 1, $after );
		$this->assertSame( $value, 'value' );
	}

	/**
	 * @ticket 26394
	 *
	 * @covers ::update_option
	 * @covers ::wp_load_alloptions
	 * @covers ::get_option
	 */
	public function test_should_set_autoload_no_for_nonexistent_option_when_autoload_param_is_false() {
		$this->flush_cache();
		update_option( 'test_update_option_default', 'value', false );
		$this->flush_cache();

		// Populate the alloptions cache, which does not include autoload=no options.
		wp_load_alloptions();

		$before = get_num_queries();
		$value  = get_option( 'test_update_option_default' );
		$after  = get_num_queries();

		// Database has been hit.
		$this->assertSame( $before + 1, $after );
		$this->assertSame( $value, 'value' );
	}

	/**
	 * @ticket 26394
	 *
	 * @covers ::update_option
	 * @covers ::wp_load_alloptions
	 * @covers ::get_option
	 */
	public function test_autoload_should_be_updated_for_existing_option_when_value_is_changed() {
		add_option( 'foo', 'bar', '', false );
		$updated = update_option( 'foo', 'bar2', true );
		$this->assertTrue( $updated );

		$this->flush_cache();

		// Populate the alloptions cache, which includes autoload=yes options.
		wp_load_alloptions();

		$before = get_num_queries();
		$value  = get_option( 'foo' );

		$this->assertSame( $before, get_num_queries() );
		$this->assertSame( $value, 'bar2' );
	}

	/**
	 * @ticket 26394
	 *
	 * @covers ::update_option
	 * @covers ::wp_load_alloptions
	 * @covers ::get_option
	 */
	public function test_autoload_should_not_be_updated_for_existing_option_when_value_is_unchanged() {
		add_option( 'foo', 'bar', '', true );
		$updated = update_option( 'foo', 'bar', false );
		$this->assertFalse( $updated );

		$this->flush_cache();

		// Populate the alloptions cache, which includes autoload=yes options.
		wp_load_alloptions();

		$before = get_num_queries();
		$value  = get_option( 'foo' );

		// 'foo' should still be autoload=yes, so we should see no additional querios.
		$this->assertSame( $before, get_num_queries() );
		$this->assertSame( $value, 'bar' );
	}

	/**
	 * @ticket 26394
	 *
	 * @covers ::update_option
	 * @covers ::wp_load_alloptions
	 * @covers ::get_option
	 */
	public function test_autoload_should_not_be_updated_for_existing_option_when_value_is_changed_but_no_value_of_autoload_is_provided() {
		add_option( 'foo', 'bar', '', true );

		// Don't pass a value for `$autoload`.
		$updated = update_option( 'foo', 'bar2' );
		$this->assertTrue( $updated );

		$this->flush_cache();

		// Populate the alloptions cache, which includes autoload=yes options.
		wp_load_alloptions();

		$before = get_num_queries();
		$value  = get_option( 'foo' );

		// 'foo' should still be autoload=yes, so we should see no additional queries.
		$this->assertSame( $before, get_num_queries() );
		$this->assertSame( $value, 'bar2' );
	}

	/**
	 * @ticket 38903
	 *
	 * @covers ::add_option
	 * @covers ::get_num_queries
	 * @covers ::update_option
	 */
	public function test_update_option_array_with_object() {
		$array_w_object = array(
			'url'       => 'http://src.wordpress-develop.dev/wp-content/uploads/2016/10/cropped-Blurry-Lights.jpg',
			'meta_data' => (object) array(
				'attachment_id' => 292,
				'height'        => 708,
				'width'         => 1260,
			),
		);

		// Add the option, it did not exist before this.
		add_option( 'array_w_object', $array_w_object );

		$num_queries_pre_update = get_num_queries();

		// Update the option using the same array with an object for the value.
		$this->assertFalse( update_option( 'array_w_object', $array_w_object ) );

		// Check that no new database queries were performed.
		$this->assertSame( $num_queries_pre_update, get_num_queries() );
	}

	/**
	 * `add_filter()` callback for the tests of an option with a default.
	 */
	public function __return_foo() {
		return 'foo';
	}
}
