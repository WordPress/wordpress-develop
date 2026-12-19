<?php

/**
 * @group option
 */
class Tests_Option_Option extends WP_UnitTestCase {

	public function __return_foo() {
		return 'foo';
	}

	/**
	 * @covers ::get_option
	 * @covers ::add_option
	 * @covers ::update_option
	 * @covers ::delete_option
	 */
	public function test_the_basics() {
		$key    = 'key1';
		$key2   = 'key2';
		$value  = 'value1';
		$value2 = 'value2';

		$this->assertFalse( get_option( 'doesnotexist' ) );
		$this->assertTrue( add_option( $key, $value ) );
		$this->assertSame( $value, get_option( $key ) );
		$this->assertFalse( add_option( $key, $value ) );    // Already exists.
		$this->assertFalse( update_option( $key, $value ) ); // Value is the same.
		$this->assertTrue( update_option( $key, $value2 ) );
		$this->assertSame( $value2, get_option( $key ) );
		$this->assertFalse( add_option( $key, $value ) );
		$this->assertSame( $value2, get_option( $key ) );
		$this->assertTrue( delete_option( $key ) );
		$this->assertFalse( get_option( $key ) );
		$this->assertFalse( delete_option( $key ) );

		$this->assertTrue( update_option( $key2, $value2 ) );
		$this->assertSame( $value2, get_option( $key2 ) );
		$this->assertTrue( delete_option( $key2 ) );
		$this->assertFalse( get_option( $key2 ) );
	}

	/**
	 * @covers ::get_option
	 * @covers ::add_option
	 * @covers ::delete_option
	 */
	public function test_default_option_filter() {
		$value = 'value';

		$this->assertFalse( get_option( 'doesnotexist' ) );

		// Default filter overrides $default arg.
		add_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );
		$this->assertSame( 'foo', get_option( 'doesnotexist', 'bar' ) );

		// Remove the filter and the $default arg is honored.
		remove_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );
		$this->assertSame( 'bar', get_option( 'doesnotexist', 'bar' ) );

		// Once the option exists, the $default arg and the default filter are ignored.
		add_option( 'doesnotexist', $value );
		$this->assertSame( $value, get_option( 'doesnotexist', 'foo' ) );
		add_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );
		$this->assertSame( $value, get_option( 'doesnotexist', 'foo' ) );
		remove_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );

		// Cleanup.
		$this->assertTrue( delete_option( 'doesnotexist' ) );
		$this->assertFalse( get_option( 'doesnotexist' ) );
	}

	/**
	 * @ticket 31047
	 *
	 * @covers ::get_option
	 * @covers ::add_option
	 */
	public function test_add_option_should_respect_default_option_filter() {
		add_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );
		$added = add_option( 'doesnotexist', 'bar' );
		remove_filter( 'default_option_doesnotexist', array( $this, '__return_foo' ) );

		$this->assertTrue( $added );
		$this->assertSame( 'bar', get_option( 'doesnotexist' ) );
	}

	/**
	 * Assert that the 'pre_option' hook is called once per call to get_option().
	 *
	 * @ticket 37930
	 *
	 * @covers ::get_option
	 */
	public function test_get_option_should_call_pre_option_filter() {
		$filter = new MockAction();

		add_filter( 'pre_option', array( $filter, 'filter' ) );

		get_option( 'ignored' );

		$this->assertSame( 1, $filter->get_call_count() );
	}

	/**
	 * @ticket 58277
	 *
	 * @covers ::get_option
	 */
	public function test_get_option_notoptions_cache() {
		$notoptions = array(
			'invalid' => true,
		);
		wp_cache_set( 'notoptions', $notoptions, 'options' );

		$before = get_num_queries();
		get_option( 'invalid' );
		$after = get_num_queries();

		$this->assertSame( 0, $after - $before );
	}

	/**
	 * @ticket 58277
	 *
	 * @covers ::get_option
	 */
	public function test_get_option_notoptions_set_cache() {
		get_option( 'invalid' );

		$before = get_num_queries();
		get_option( 'invalid' );
		$after = get_num_queries();

		$notoptions = wp_cache_get( 'notoptions', 'options' );

		$this->assertSame( 0, $after - $before, 'The notoptions cache was not hit on the second call to `get_option()`.' );
		$this->assertIsArray( $notoptions, 'The notoptions cache should be set.' );
		$this->assertArrayHasKey( 'invalid', $notoptions, 'The "invalid" option should be in the notoptions cache.' );
	}

	/**
	 * @covers ::get_option
	 * @covers ::add_option
	 * @covers ::delete_option
	 * @covers ::update_option
	 */
	public function test_serialized_data() {
		$key   = __FUNCTION__;
		$value = array(
			'foo' => true,
			'bar' => true,
		);

		$this->assertTrue( add_option( $key, $value ) );
		$this->assertSame( $value, get_option( $key ) );

		$value = (object) $value;
		$this->assertTrue( update_option( $key, $value ) );
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $value, get_option( $key ) );
		$this->assertTrue( delete_option( $key ) );
	}

	/**
	 * @ticket 23289
	 *
	 * @dataProvider data_bad_option_names
	 *
	 * @param mixed $option_name Option name.
	 *
	 * @covers ::get_option
	 */
	public function test_get_option_bad_option_name( $option_name ) {
		$this->assertFalse( get_option( $option_name ) );
	}

	/**
	 * @ticket 23289
	 *
	 * @dataProvider data_bad_option_names
	 *
	 * @param mixed $option_name Option name.
	 *
	 * @covers ::add_option
	 */
	public function test_add_option_bad_option_name( $option_name ) {
		$this->assertFalse( add_option( $option_name, '' ) );
	}

	/**
	 * @ticket 23289
	 *
	 * @dataProvider data_bad_option_names
	 *
	 * @param mixed $option_name Option name.
	 *
	 * @covers ::update_option
	 */
	public function test_update_option_bad_option_name( $option_name ) {
		$this->assertFalse( update_option( $option_name, '' ) );
	}

	/**
	 * @ticket 23289
	 *
	 * @dataProvider data_bad_option_names
	 *
	 * @param mixed $option_name Option name.
	 *
	 * @covers ::delete_option
	 */
	public function test_delete_option_bad_option_name( $option_name ) {
		$this->assertFalse( delete_option( $option_name ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_bad_option_names() {
		return array(
			'empty string'        => array( '' ),
			'string 0'            => array( '0' ),
			'string single space' => array( ' ' ),
			'integer 0'           => array( 0 ),
			'float 0.0'           => array( 0.0 ),
			'boolean false'       => array( false ),
			'null'                => array( null ),
		);
	}

	/**
	 * @ticket 53635
	 *
	 * @dataProvider data_valid_but_undesired_option_names
	 *
	 * @param mixed $option_name Option name.
	 *
	 * @covers ::get_option
	 */
	public function test_get_option_valid_but_undesired_option_names( $option_name ) {
		$this->assertFalse( get_option( $option_name ) );
	}

	/**
	 * @ticket 53635
	 *
	 * @dataProvider data_valid_but_undesired_option_names
	 *
	 * @param mixed $option_name Option name.
	 *
	 * @covers ::add_option
	 */
	public function test_add_option_valid_but_undesired_option_names( $option_name ) {
		$this->assertTrue( add_option( $option_name, '' ) );
	}

	/**
	 * @ticket 53635
	 *
	 * @dataProvider data_valid_but_undesired_option_names
	 *
	 * @param mixed $option_name Option name.
	 *
	 * @covers ::update_option
	 */
	public function test_update_option_valid_but_undesired_option_names( $option_name ) {
		$this->assertTrue( update_option( $option_name, '' ) );
	}

	/**
	 * @ticket 53635
	 *
	 * @dataProvider data_valid_but_undesired_option_names
	 *
	 * @param mixed $option_name Option name.
	 *
	 * @covers ::delete_option
	 */
	public function test_delete_option_valid_but_undesired_option_names( $option_name ) {
		$this->assertFalse( delete_option( $option_name ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_valid_but_undesired_option_names() {
		return array(
			'string 123'   => array( '123' ),
			'integer 123'  => array( 123 ),
			'integer -123' => array( - 123 ),
			'float 12.3'   => array( 12.3 ),
			'float -1.23'  => array( - 1.23 ),
			'boolean true' => array( true ),
		);
	}

	/**
	 * @ticket 23289
	 *
	 * @covers ::delete_option
	 */
	public function test_special_option_name_alloption() {
		$this->expectException( 'WPDieException' );
		delete_option( 'alloptions' );
	}

	/**
	 * @ticket 23289
	 *
	 * @covers ::delete_option
	 */
	public function test_special_option_name_notoptions() {
		$this->expectException( 'WPDieException' );
		delete_option( 'notoptions' );
	}

	/**
	 * Options should be autoloaded unless they were added with "no" or `false`.
	 *
	 * @ticket 31119
	 * @dataProvider data_option_autoloading
	 *
	 * @covers ::add_option
	 */
	public function test_option_autoloading( $name, $autoload_value, $expected ) {
		global $wpdb;
		$added = add_option( $name, 'Autoload test', '', $autoload_value );
		$this->assertTrue( $added );

		$actual = $wpdb->get_row( $wpdb->prepare( "SELECT autoload FROM $wpdb->options WHERE option_name = %s LIMIT 1", $name ) );
		$this->assertSame( $expected, $actual->autoload );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_option_autoloading() {
		return array(
			// Supported values.
			array( 'autoload_true', true, 'on' ),
			array( 'autoload_false', false, 'off' ),
			array( 'autoload_null', null, 'auto' ),

			// Values supported for backward compatibility.
			array( 'autoload_yes', 'yes', 'on' ),
			array( 'autoload_no', 'no', 'off' ),

			// Technically unsupported values.
			array( 'autoload_string', 'foo', 'auto' ),
			array( 'autoload_int', 123456, 'auto' ),
			array( 'autoload_array', array(), 'auto' ),
		);
	}

	/**
	 * @ticket 42441
	 *
	 * @covers ::update_option
	 *
	 * @dataProvider data_option_autoloading_large_option
	 */
	public function test_update_option_autoloading_large_option( $autoload, $expected ) {
		global $wpdb;
		$name = 'foo';
		add_option( $name, 'bar' );
		add_filter( 'wp_max_autoloaded_option_size', array( $this, 'filter_max_option_size' ) );
		$value   = file( DIR_TESTDATA . '/formatting/entities.txt' );
		$updated = update_option( $name, $value, $autoload );
		$this->assertTrue( $updated );

		$actual = $wpdb->get_row( $wpdb->prepare( "SELECT autoload FROM $wpdb->options WHERE option_name = %s LIMIT 1", $name ) );
		$this->assertSame( $expected, $actual->autoload );
	}

	public static function data_option_autoloading_large_option() {
		return array(
			'on'    => array(
				'autoload' => 'on',
				'expected' => 'on',
			),
			'off'   => array(
				'autoload' => 'off',
				'expected' => 'off',
			),
			'yes'   => array(
				'autoload' => 'yes',
				'expected' => 'on',
			),
			'true'  => array(
				'autoload' => true,
				'expected' => 'on',
			),
			'no'    => array(
				'autoload' => 'no',
				'expected' => 'off',
			),
			'false' => array(
				'autoload' => false,
				'expected' => 'off',
			),
			'null'  => array(
				'autoload' => null,
				'expected' => 'auto-off',
			),
		);
	}

	public function filter_max_option_size( $current ) {
		return 1000;
	}

	/**
	 * @ticket 42441
	 *
	 * @covers ::update_option
	 */
	public function test_update_option_autoloading_small_option_auto() {
		global $wpdb;

		$name = 'foo';
		add_option( $name, 'bar' );
		$updated = update_option( $name, 'small_option_data' );
		$this->assertTrue( $updated );

		$actual = $wpdb->get_row( $wpdb->prepare( "SELECT autoload FROM $wpdb->options WHERE option_name = %s LIMIT 1", $name ) );
		$this->assertSame( 'auto', $actual->autoload );
	}

	/**
	 * Tests that calling update_option() with changed autoload from 'no' to 'yes' updates the cache correctly.
	 *
	 * This ensures that no stale data is served in case the option is deleted after.
	 *
	 * @ticket 51352
	 *
	 * @covers ::update_option
	 */
	public function test_update_option_with_autoload_change_no_to_yes() {
		add_option( 'foo', 'value1', '', false );
		update_option( 'foo', 'value2', true );
		delete_option( 'foo' );
		$this->assertFalse( get_option( 'foo' ) );
	}

	/**
	 * Tests that calling update_option() with changed autoload from 'yes' to 'no' updates the cache correctly.
	 *
	 * This ensures that no stale data is served in case the option is deleted after.
	 *
	 * @ticket 51352
	 *
	 * @covers ::update_option
	 */
	public function test_update_option_with_autoload_change_yes_to_no() {
		add_option( 'foo', 'value1', '', true );
		update_option( 'foo', 'value2', false );
		delete_option( 'foo' );
		$this->assertFalse( get_option( 'foo' ) );
	}

	/**
	 * Tests that calling delete_option() updates notoptions when option deleted.
	 *
	 * @ticket 61484
	 *
	 * @covers ::delete_option
	 */
	public function test_check_delete_option_updates_notoptions() {
		add_option( 'foo', 'value1' );

		delete_option( 'foo' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		$this->assertIsArray( $notoptions, 'The notoptions cache is expected to be an array.' );
		$this->assertTrue( $notoptions['foo'], 'The deleted options is expected to be in notoptions.' );

		$before = get_num_queries();
		get_option( 'foo' );
		$queries = get_num_queries() - $before;

		$this->assertSame( 0, $queries, 'get_option should not make any database queries.' );
	}

	/**
	 * Tests that calling update_option() clears the notoptions cache.
	 *
	 * @ticket 61484
	 *
	 * @covers ::update_option
	 */
	public function test_update_option_clears_the_notoptions_cache() {
		$option_name = 'ticket_61484_option_to_be_created';
		$notoptions  = wp_cache_get( 'notoptions', 'options' );
		if ( ! is_array( $notoptions ) ) {
			$notoptions = array();
		}
		$notoptions[ $option_name ] = true;
		wp_cache_set( 'notoptions', $notoptions, 'options' );
		$this->assertArrayHasKey( $option_name, wp_cache_get( 'notoptions', 'options' ), 'The "foobar" option should be in the notoptions cache.' );

		update_option( $option_name, 'baz' );

		$updated_notoptions = wp_cache_get( 'notoptions', 'options' );
		$this->assertArrayNotHasKey( $option_name, $updated_notoptions, 'The "foobar" option should not be in the notoptions cache after updating it.' );
	}

	/**
	 * Tests that calling add_option() clears the notoptions cache.
	 *
	 * @ticket 61484
	 *
	 * @covers ::add_option
	 */
	public function test_add_option_clears_the_notoptions_cache() {
		$option_name = 'ticket_61484_option_to_be_created';
		$notoptions  = wp_cache_get( 'notoptions', 'options' );
		if ( ! is_array( $notoptions ) ) {
			$notoptions = array();
		}
		$notoptions[ $option_name ] = true;
		wp_cache_set( 'notoptions', $notoptions, 'options' );
		$this->assertArrayHasKey( $option_name, wp_cache_get( 'notoptions', 'options' ), 'The "foobar" option should be in the notoptions cache.' );

		add_option( $option_name, 'baz' );

		$updated_notoptions = wp_cache_get( 'notoptions', 'options' );
		$this->assertArrayNotHasKey( $option_name, $updated_notoptions, 'The "foobar" option should not be in the notoptions cache after adding it.' );
	}

	/**
	 * Test that get_option() does not hit the external cache multiple times for the same option.
	 *
	 * @ticket 62692
	 *
	 * @covers ::get_option
	 *
	 * @dataProvider data_get_option_does_not_hit_the_external_cache_multiple_times_for_the_same_option
	 *
	 * @param int    $expected_connections Expected number of connections to the memcached server.
	 * @param bool   $option_exists        Whether the option should be set. Default true.
	 * @param string $autoload             Whether the option should be auto loaded. Default true.
	 */
	public function test_get_option_does_not_hit_the_external_cache_multiple_times_for_the_same_option( $expected_connections, $option_exists = true, $autoload = true ) {
		if ( ! wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'This test requires an external object cache.' );
		}

		if ( false === $this->helper_object_cache_stats_cmd_get() ) {
			$this->markTestSkipped( 'This test requires access to the number of get requests to the external object cache.' );
		}

		if ( $option_exists ) {
			add_option( 'ticket-62692', 'value', '', $autoload );
		}

		wp_cache_delete_multiple( array( 'ticket-62692', 'notoptions', 'alloptions' ), 'options' );

		$connections_start = $this->helper_object_cache_stats_cmd_get();

		$call_getter = 10;
		while ( $call_getter-- ) {
			get_option( 'ticket-62692' );
		}

		$connections_end = $this->helper_object_cache_stats_cmd_get();

		$this->assertSame( $expected_connections, $connections_end - $connections_start );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_get_option_does_not_hit_the_external_cache_multiple_times_for_the_same_option() {
		return array(
			'exists, autoload'       => array( 1, true, true ),
			'exists, not autoloaded' => array( 3, true, false ),
			'does not exist'         => array( 3, false ),
		);
	}

	/**
	 * Cache-positive divergence: the wp_options row is absent while a stale
	 * value survives in the object cache with no notoptions entry shadowing
	 * it. This is the end state left when a delete_option() database delete
	 * completes but its cache repair never runs, or when the row is deleted
	 * directly with no cache invalidation. Against unpatched core,
	 * delete_option() returns false before any cache cleanup when the row
	 * is missing, and update_option() returns false on the zero-row database
	 * update, so the stale value survives both operations.
	 *
	 * Hook contract on the healed paths, pinned by these tests:
	 * - Healed delete_option() fires the same hooks as a normal delete, in
	 *   the same order: `delete_option` before the cache purge, then
	 *   `delete_option_{$option}` and `deleted_option` after it, once each.
	 *   It returns true only when a cached entry was actually purged; with
	 *   no row and no cache entry it returns false and fires none of them.
	 * - Healed update_option() fires `update_option` before the attempt,
	 *   then delegates to add_option(), so it fires `add_option`,
	 *   `add_option_{$option}`, and `added_option` once each and does not
	 *   fire `update_option_{$option}` or `updated_option` at all. This
	 *   mirrors the existing delegation when update_option() creates a
	 *   nonexistent option through the default-option filter check.
	 *
	 * Out of scope for this minimal fix, by decision: update_option() with
	 * a value equal to the stale cached value still early-returns as
	 * unchanged and does not create the absent row; healing that shape
	 * would put a row-existence query on the value-unchanged hot path.
	 * Direct add_option() in the cache-positive state still refuses; the
	 * healed update path purges the stale entry before delegating to
	 * add_option() rather than changing add_option() itself. Healing the
	 * alloptions read-modify-write race between concurrent writers is
	 * likewise out of scope.
	 *
	 * @dataProvider data_cache_positive_delete_cases
	 *
	 * @param bool $in_alloptions Whether the stale value is in the aggregate alloptions entry (true) or the individual option entry (false).
	 *
	 * @covers ::delete_option
	 */
	public function test_delete_option_invalidates_stale_entry_when_db_row_absent( $in_alloptions ) {
		$option = 'cache_positive_delete_' . ( $in_alloptions ? 'alloptions' : 'individual' );
		$this->cache_positive_seed( $option, $in_alloptions, 'stale-value' );

		try {
			$expected_hooks = array(
				'delete_option'           => 1,
				"delete_option_{$option}" => 1,
				'deleted_option'          => 1,
			);
			$recorders      = $this->cache_positive_hook_recorders( array_keys( $expected_hooks ) );

			$this->assertTrue( delete_option( $option ), 'delete_option must invalidate the stale entry even when the wp_options row is absent.' );
			$this->assertFalse( get_option( $option ) );
			$this->assertNull( $this->cache_positive_db_row_value( $option ) );

			if ( $in_alloptions ) {
				$alloptions = wp_cache_get( 'alloptions', 'options', true );
				$this->assertIsArray( $alloptions );
				$this->assertArrayNotHasKey( $option, $alloptions );
			}

			foreach ( $expected_hooks as $hook => $expected_count ) {
				$this->assertSame( $expected_count, $recorders[ $hook ]->get_call_count(), sprintf( 'Hook %s must fire %d time(s) on the healed delete path.', $hook, $expected_count ) );
			}
		} finally {
			$this->cache_positive_reset_option( $option );
		}
	}

	/**
	 * Data provider for the healed-delete cases. The cases differ only in
	 * whether the stale value is in the aggregate alloptions entry or the
	 * individual option entry; the option name is derived from that.
	 *
	 * @return array[]
	 */
	public static function data_cache_positive_delete_cases() {
		return array(
			'stale alloptions entry' => array( true ),
			'stale individual entry' => array( false ),
		);
	}

	/**
	 * Healed update_option() must store the new value when the zero-row
	 * database update means the row is absent. Hook contract and
	 * out-of-scope decisions are documented on
	 * test_delete_option_invalidates_stale_entry_when_db_row_absent();
	 * this test pins the update half: `update_option` once before the
	 * attempt, the add_option delegation hooks once each, and the
	 * after-update hooks zero times. Only the stale-alloptions shape is
	 * tested; an individual-entry update case can be added later if it
	 * needs regression coverage.
	 *
	 * @covers ::update_option
	 * @covers ::add_option
	 */
	public function test_update_option_stores_new_value_when_db_row_absent_but_cache_holds_stale_value() {
		$option = 'cache_positive_update_alloptions';
		$this->cache_positive_seed( $option, true, 'stale-value' );

		try {
			$expected_hooks = array(
				'update_option'           => 1,
				'add_option'              => 1,
				"add_option_{$option}"    => 1,
				'added_option'            => 1,
				"update_option_{$option}" => 0,
				'updated_option'          => 0,
			);
			$recorders      = $this->cache_positive_hook_recorders( array_keys( $expected_hooks ) );

			$this->assertTrue( update_option( $option, 'new-value' ), 'update_option must store the new value when the zero-row update means the row is absent, not that the stale cached value is unchanged.' );
			$this->assertSame( 'new-value', get_option( $option ) );
			$this->assertSame( 'new-value', $this->cache_positive_db_row_value( $option ) );

			foreach ( $expected_hooks as $hook => $expected_count ) {
				$this->assertSame( $expected_count, $recorders[ $hook ]->get_call_count(), sprintf( 'Hook %s must fire %d time(s) on the healed update path.', $hook, $expected_count ) );
			}
		} finally {
			$this->cache_positive_reset_option( $option );
		}
	}

	/**
	 * Build the cache-positive state: no wp_options row, a stale value in
	 * the requested cache location, and no notoptions entry shadowing it.
	 * Seeding the proven end state directly is deterministic and exercises
	 * the same core seams as a delete interrupted after its database
	 * delete, without depending on process kills or timing. The closing
	 * assertions pin both preconditions (row absent, stale value served)
	 * so a seeding failure cannot masquerade as an operation failure.
	 *
	 * @param string $option        Option name.
	 * @param bool   $in_alloptions Whether to seed the aggregate alloptions entry (true) or the individual option entry (false).
	 * @param string $stale_value   Stale cached value.
	 */
	private function cache_positive_seed( $option, $in_alloptions, $stale_value ) {
		$this->cache_positive_reset_option( $option );

		if ( $in_alloptions ) {
			// alloptions holds raw (maybe_serialized) values, as wp_load_alloptions() stores them.
			$alloptions            = wp_load_alloptions( true );
			$alloptions[ $option ] = $stale_value;
			wp_cache_set( 'alloptions', $alloptions, 'options' );
		} else {
			wp_cache_set( $option, $stale_value, 'options' );
		}

		$this->assertNull( $this->cache_positive_db_row_value( $option ), 'Precondition: the wp_options row must be absent.' );
		$this->assertSame( $stale_value, get_option( $option ), 'Precondition: the stale cached value must be served.' );
	}

	/**
	 * Read the option_value straight from the database row. This is the
	 * independent oracle for the healing assertions: it bypasses the
	 * object cache entirely, so a stale cached value can never make a
	 * missing or wrong row look correct.
	 *
	 * @param string $option Option name.
	 * @return string|null Database row value, or null when the row is absent.
	 */
	private function cache_positive_db_row_value( $option ) {
		global $wpdb;

		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s LIMIT 1", $option ) );

		return null === $value ? null : (string) $value;
	}

	/**
	 * Attach one MockAction recorder per hook and return them keyed by
	 * hook name. A dedicated recorder per hook is what lets each count be
	 * read back directly with MockAction::get_call_count(), instead of
	 * filtering a shared event log by hook name.
	 *
	 * @param string[] $hooks Hook names to record.
	 * @return MockAction[] Recorders keyed by hook name.
	 */
	private function cache_positive_hook_recorders( $hooks ) {
		$recorders = array();
		foreach ( $hooks as $hook ) {
			$recorder           = new MockAction();
			$recorders[ $hook ] = $recorder;
			add_action( $hook, array( $recorder, 'action' ) );
		}
		return $recorders;
	}

	/**
	 * Remove every trace of one cache-positive option: database row,
	 * individual entry, alloptions entry, and notoptions entry.
	 *
	 * Called at the start of cache_positive_seed() to clear any residue
	 * before seeding, and from a finally block inside each cache-positive
	 * test so it runs only for those tests and still cleans up when an
	 * assertion fails. The object cache outlives the per-test database
	 * rollback, so the stale entries would otherwise leak into later
	 * tests.
	 *
	 * @param string $option Option name.
	 */
	private function cache_positive_reset_option( $option ) {
		global $wpdb;

		$wpdb->delete( $wpdb->options, array( 'option_name' => $option ) );
		wp_cache_delete( $option, 'options' );

		foreach (
			array(
				'alloptions' => true,
				'notoptions' => false,
			) as $cache_key => $force
		) {
			$cached = wp_cache_get( $cache_key, 'options', $force );
			if ( is_array( $cached ) && isset( $cached[ $option ] ) ) {
				unset( $cached[ $option ] );
				wp_cache_set( $cache_key, $cached, 'options' );
			}
		}
	}

	/**
	 * Helper function to get the number of get commands from the external object cache.
	 *
	 * @return int|false Number of get command calls, false if unavailable.
	 */
	public function helper_object_cache_stats_cmd_get() {
		if ( ! wp_using_ext_object_cache() || ! function_exists( 'wp_cache_get_stats' ) ) {
			return false;
		}

		$stats = wp_cache_get_stats();

		// Check the shape of the stats.
		if ( ! is_array( $stats ) ) {
			return false;
		}

		// Get the first server's stats.
		$stats = array_shift( $stats );

		if ( ! is_array( $stats ) ) {
			return false;
		}

		if ( ! array_key_exists( 'cmd_get', $stats ) ) {
			return false;
		}

		return $stats['cmd_get'];
	}
}
