<?php

/**
 * Tests specific to managing network options in multisite.
 *
 * Some tests will run in single site as the `_network_option()` functions
 * are available and internally use `_option()` functions as fallbacks.
 *
 * @group option
 * @group ms-option
 * @group multisite
 */
class Tests_Option_NetworkOption extends WP_UnitTestCase {

	/**
	 * @group ms-required
	 *
	 * @covers ::add_site_option
	 */
	public function test_add_network_option_not_available_on_other_network() {
		$id     = self::factory()->network->create();
		$option = __FUNCTION__;
		$value  = __FUNCTION__;

		add_site_option( $option, $value );
		$this->assertFalse( get_network_option( $id, $option, false ) );
	}

	/**
	 * @group ms-required
	 *
	 * @covers ::add_network_option
	 */
	public function test_add_network_option_available_on_same_network() {
		$id     = self::factory()->network->create();
		$option = __FUNCTION__;
		$value  = __FUNCTION__;

		add_network_option( $id, $option, $value );
		$this->assertSame( $value, get_network_option( $id, $option, false ) );
	}

	/**
	 * @group ms-required
	 *
	 * @covers ::delete_site_option
	 */
	public function test_delete_network_option_on_only_one_network() {
		$id     = self::factory()->network->create();
		$option = __FUNCTION__;
		$value  = __FUNCTION__;

		add_site_option( $option, $value );
		add_network_option( $id, $option, $value );
		delete_site_option( $option );
		$this->assertSame( $value, get_network_option( $id, $option, false ) );
	}

	/**
	 * Tests that calling delete_network_option() updates nooptions when option deleted.
	 *
	 * @ticket 61484
	 * @ticket 61730
	 *
	 * @covers ::delete_network_option
	 */
	public function test_check_delete_network_option_updates_notoptions() {
		add_network_option( 1, 'foo', 'value1' );

		delete_network_option( 1, 'foo' );
		$cache_key   = is_multisite() ? '1:notoptions' : 'notoptions';
		$cache_group = is_multisite() ? 'site-options' : 'options';
		$notoptions  = wp_cache_get( $cache_key, $cache_group );
		$this->assertIsArray( $notoptions, 'The notoptions cache is expected to be an array.' );
		$this->assertTrue( $notoptions['foo'], 'The deleted options is expected to be in notoptions.' );

		if ( ! is_multisite() ) {
			$network_notoptions = wp_cache_get( '1:notoptions', 'site-options' );
			$this->assertTrue( empty( $network_notoptions['foo'] ), 'The deleted option is not expected to be in network notoptions on a non-multisite.' );
		}

		$before = get_num_queries();
		get_network_option( 1, 'foo' );
		$queries = get_num_queries() - $before;

		$this->assertSame( 0, $queries, 'get_network_option should not make any database queries.' );
	}

	/**
	 * @ticket 22846
	 * @group ms-excluded
	 *
	 * @covers ::add_network_option
	 */
	public function test_add_network_option_is_not_stored_as_autoload_option() {
		$key = __FUNCTION__;

		add_network_option( null, $key, 'Not an autoload option' );

		$options = wp_load_alloptions();

		$this->assertArrayNotHasKey( $key, $options );
	}

	/**
	 * @ticket 22846
	 * @group ms-excluded
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_is_not_stored_as_autoload_option() {
		$key = __FUNCTION__;

		update_network_option( null, $key, 'Not an autoload option' );

		$options = wp_load_alloptions();

		$this->assertArrayNotHasKey( $key, $options );
	}

	/**
	 * @dataProvider data_network_id_parameter
	 *
	 * @param $network_id
	 * @param $expected_response
	 *
	 * @covers ::add_network_option
	 */
	public function test_add_network_option_network_id_parameter( $network_id, $expected_response ) {
		$option = rand_str();
		$value  = rand_str();

		$this->assertSame( $expected_response, add_network_option( $network_id, $option, $value ) );
	}

	/**
	 * @dataProvider data_network_id_parameter
	 *
	 * @param $network_id
	 * @param $expected_response
	 *
	 * @covers ::get_network_option
	 */
	public function test_get_network_option_network_id_parameter( $network_id, $expected_response ) {
		$option = rand_str();

		$this->assertSame( $expected_response, get_network_option( $network_id, $option, true ) );
	}

	public static function data_network_id_parameter() {
		return array(
			// Numeric values should always be accepted.
			array( 1, true ),
			array( '1', true ),
			array( 2, true ),

			// Null, false, and zero will be treated as the current network.
			array( null, true ),
			array( false, true ),
			array( 0, true ),
			array( '0', true ),

			// Other truthy or string values should be rejected.
			array( true, false ),
			array( 'string', false ),
		);
	}

	/**
	 * @ticket 43506
	 * @group ms-required
	 *
	 * @covers ::get_network_option
	 * @covers ::wp_cache_get
	 * @covers ::wp_cache_delete
	 */
	public function test_get_network_option_sets_notoptions_if_option_found() {
		$network_id     = get_current_network_id();
		$notoptions_key = "$network_id:notoptions";

		$original_cache = wp_cache_get( $notoptions_key, 'site-options' );
		if ( false !== $original_cache ) {
			wp_cache_delete( $notoptions_key, 'site-options' );
		}

		// Retrieve any existing option.
		get_network_option( $network_id, 'site_name' );

		$cache = wp_cache_get( $notoptions_key, 'site-options' );
		if ( false !== $original_cache ) {
			wp_cache_set( $notoptions_key, $original_cache, 'site-options' );
		}

		$this->assertSame( array(), $cache );
	}

	/**
	 * @ticket 43506
	 * @group ms-required
	 *
	 * @covers ::get_network_option
	 * @covers ::wp_cache_get
	 */
	public function test_get_network_option_sets_notoptions_if_option_not_found() {
		$network_id     = get_current_network_id();
		$notoptions_key = "$network_id:notoptions";

		$original_cache = wp_cache_get( $notoptions_key, 'site-options' );
		if ( false !== $original_cache ) {
			wp_cache_delete( $notoptions_key, 'site-options' );
		}

		// Retrieve any non-existing option.
		get_network_option( $network_id, 'this_does_not_exist' );

		$cache = wp_cache_get( $notoptions_key, 'site-options' );
		if ( false !== $original_cache ) {
			wp_cache_set( $notoptions_key, $original_cache, 'site-options' );
		}

		$this->assertSame( array( 'this_does_not_exist' => true ), $cache );
	}

	/**
	 * Ensure updating network options containing an object do not result in unneeded database calls.
	 *
	 * @ticket 44956
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_array_with_object() {
		$array_w_object = array(
			'url'       => 'http://src.wordpress-develop.dev/wp-content/uploads/2016/10/cropped-Blurry-Lights.jpg',
			'meta_data' => (object) array(
				'attachment_id' => 292,
				'height'        => 708,
				'width'         => 1260,
			),
		);

		$array_w_object_2 = array(
			'url'       => 'http://src.wordpress-develop.dev/wp-content/uploads/2016/10/cropped-Blurry-Lights.jpg',
			'meta_data' => (object) array(
				'attachment_id' => 292,
				'height'        => 708,
				'width'         => 1260,
			),
		);

		// Add the option, it did not exist before this.
		add_network_option( null, 'array_w_object', $array_w_object );

		$num_queries_pre_update = get_num_queries();

		// Update the option using the same array with an object for the value.
		$this->assertFalse( update_network_option( null, 'array_w_object', $array_w_object_2 ) );

		// Check that no new database queries were performed.
		$this->assertSame( $num_queries_pre_update, get_num_queries() );
	}

	/**
	 * Tests that calling update_network_option() clears the notoptions cache.
	 *
	 * @ticket 61484
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_clears_the_notoptions_cache() {
		$option_name = 'ticket_61484_option_to_be_created';
		$cache_key   = is_multisite() ? '1:notoptions' : 'notoptions';
		$cache_group = is_multisite() ? 'site-options' : 'options';
		$notoptions  = wp_cache_get( $cache_key, $cache_group );
		if ( ! is_array( $notoptions ) ) {
			$notoptions = array();
		}
		$notoptions[ $option_name ] = true;
		wp_cache_set( $cache_key, $notoptions, $cache_group );
		$this->assertArrayHasKey( $option_name, wp_cache_get( $cache_key, $cache_group ), 'The "foobar" option should be in the notoptions cache.' );

		update_network_option( 1, $option_name, 'baz' );

		$updated_notoptions = wp_cache_get( $cache_key, $cache_group );
		$this->assertArrayNotHasKey( $option_name, $updated_notoptions, 'The "foobar" option should not be in the notoptions cache after updating it.' );
	}

	/**
	 * Tests that calling add_network_option() clears the notoptions cache.
	 *
	 * @ticket 61484
	 *
	 * @covers ::add_network_option
	 */
	public function test_add_network_option_clears_the_notoptions_cache() {
		$option_name = 'ticket_61484_option_to_be_created';
		$cache_key   = is_multisite() ? '1:notoptions' : 'notoptions';
		$cache_group = is_multisite() ? 'site-options' : 'options';
		$notoptions  = wp_cache_get( $cache_key, $cache_group );
		if ( ! is_array( $notoptions ) ) {
			$notoptions = array();
		}
		$notoptions[ $option_name ] = true;
		wp_cache_set( $cache_key, $notoptions, $cache_group );
		$this->assertArrayHasKey( $option_name, wp_cache_get( $cache_key, $cache_group ), 'The "foobar" option should be in the notoptions cache.' );

		add_network_option( 1, $option_name, 'baz' );

		$updated_notoptions = wp_cache_get( $cache_key, $cache_group );
		$this->assertArrayNotHasKey( $option_name, $updated_notoptions, 'The "foobar" option should not be in the notoptions cache after updating it.' );
	}

	/**
	 * Test adding a previously known notoption returns the correct value.
	 *
	 * @ticket 61730
	 *
	 * @covers ::add_network_option
	 * @covers ::delete_network_option
	 */
	public function test_adding_previous_notoption_returns_correct_value() {
		$option_name = 'ticket_61730_option_to_be_created';

		add_network_option( 1, $option_name, 'baz' );
		delete_network_option( 1, $option_name );

		$this->assertFalse( get_network_option( 1, $option_name ), 'The option should not be found.' );

		add_network_option( 1, $option_name, 'foo' );
		$this->assertSame( 'foo', get_network_option( 1, $option_name ), 'The option should return the newly set value.' );
	}

	/**
	 * Test `get_network_option()` does not use network notoptions cache for single sites.
	 *
	 * @ticket 61730
	 *
	 * @group ms-excluded
	 *
	 * @covers ::get_network_option
	 */
	public function test_get_network_option_does_not_use_network_notoptions_cache_for_single_sites() {
		get_network_option( 1, 'ticket_61730_notoption' );

		$network_notoptions_cache     = wp_cache_get( '1:notoptions', 'site-options' );
		$single_site_notoptions_cache = wp_cache_get( 'notoptions', 'options' );

		$this->assertEmpty( $network_notoptions_cache, 'Network notoptions cache should not be set for single site installs.' );
		$this->assertIsArray( $single_site_notoptions_cache, 'Single site notoptions cache should be set.' );
		$this->assertArrayHasKey( 'ticket_61730_notoption', $single_site_notoptions_cache, 'The option should be in the notoptions cache.' );
	}

	/**
	 * Test `delete_network_option()` does not use network notoptions cache for single sites.
	 *
	 * @ticket 61730
	 * @ticket 61484
	 *
	 * @group ms-excluded
	 *
	 * @covers ::delete_network_option
	 */
	public function test_delete_network_option_does_not_use_network_notoptions_cache_for_single_sites() {
		add_network_option( 1, 'ticket_61730_notoption', 'value' );
		delete_network_option( 1, 'ticket_61730_notoption' );

		$network_notoptions_cache     = wp_cache_get( '1:notoptions', 'site-options' );
		$single_site_notoptions_cache = wp_cache_get( 'notoptions', 'options' );

		$this->assertEmpty( $network_notoptions_cache, 'Network notoptions cache should not be set for single site installs.' );
		$this->assertIsArray( $single_site_notoptions_cache, 'Single site notoptions cache should be set.' );
		$this->assertArrayHasKey( 'ticket_61730_notoption', $single_site_notoptions_cache, 'The option should be in the notoptions cache.' );
	}

	/**
	 * Test `get_network_option()` does not use single site notoptions cache for networks.
	 *
	 * @ticket 61730
	 *
	 * @group ms-required
	 *
	 * @covers ::get_network_option
	 */
	public function test_get_network_option_does_not_use_single_site_notoptions_cache_for_networks() {
		$network_notoptions_cache_before     = wp_cache_get( '1:notoptions', 'site-options' );
		$single_site_notoptions_cache_before = wp_cache_get( 'notoptions', 'options' );

		get_network_option( 1, 'ticket_61730_notoption' );

		$network_notoptions_cache_after     = wp_cache_get( '1:notoptions', 'site-options' );
		$single_site_notoptions_cache_after = wp_cache_get( 'notoptions', 'options' );

		$this->assertSame( $single_site_notoptions_cache_before, $single_site_notoptions_cache_after, 'Single site notoptions cache should not change for multisite installs.' );
		$this->assertNotSame( $network_notoptions_cache_before, $network_notoptions_cache_after, 'Multisite notoptions cache should change.' );
		$this->assertIsArray( $network_notoptions_cache_after, 'Multisite notoptions cache should be set.' );
		$this->assertArrayHasKey( 'ticket_61730_notoption', $network_notoptions_cache_after, 'The option should be in the notoptions cache.' );
	}

	/**
	 * Test `delete_network_option()` does not use single site notoptions cache for networks.
	 *
	 * @ticket 61730
	 * @ticket 61484
	 *
	 * @group ms-required
	 *
	 * @covers ::delete_network_option
	 */
	public function test_delete_network_option_does_not_use_single_site_notoptions_cache_for_networks() {
		$network_notoptions_cache_before     = wp_cache_get( '1:notoptions', 'site-options' );
		$single_site_notoptions_cache_before = wp_cache_get( 'notoptions', 'options' );

		add_network_option( 1, 'ticket_61730_notoption', 'value' );
		delete_network_option( 1, 'ticket_61730_notoption' );

		$network_notoptions_cache_after     = wp_cache_get( '1:notoptions', 'site-options' );
		$single_site_notoptions_cache_after = wp_cache_get( 'notoptions', 'options' );

		$this->assertSame( $single_site_notoptions_cache_before, $single_site_notoptions_cache_after, 'Single site notoptions cache should not change for multisite installs.' );
		$this->assertNotSame( $network_notoptions_cache_before, $network_notoptions_cache_after, 'Multisite notoptions cache should change.' );
		$this->assertIsArray( $network_notoptions_cache_after, 'Multisite notoptions cache should be set.' );
		$this->assertArrayHasKey( 'ticket_61730_notoption', $network_notoptions_cache_after, 'The option should be in the notoptions cache.' );
	}

	/**
	 * Assert that the 'pre_site_option' hook is called once per call to get_network_option().
	 *
	 * @ticket 56870
	 *
	 * @group ms-required
	 *
	 * @covers ::get_network_option
	 */
	public function test_get_network_option_should_call_pre_site_option_filter() {
		$filter = new MockAction();

		add_filter( 'pre_site_option', array( $filter, 'filter' ) );

		get_network_option( get_current_network_id(), 'ignored' );

		$this->assertSame( 1, $filter->get_call_count() );
	}

	/**
	 * Verifies that the global 'pre_site_option' filter short-circuits get_network_option().
	 *
	 * @ticket 56870
	 *
	 * @group ms-required
	 *
	 * @covers ::get_network_option
	 */
	public function test_pre_site_option_filter_short_circuits_get_network_option() {
		$option       = 'ticket_56870_pre_site_option_short_circuit';
		$network_id   = get_current_network_id();
		$default_val  = 'default-value';
		$expected_val = 'filtered-value';

		$callback = function ( $pre, $opt, $net_id ) use ( $option, $network_id, $expected_val ) {
			// Ensure the filter is invoked for the requested option and network, then short-circuit.
			if ( $opt === $option && (int) $net_id === (int) $network_id ) {
				return $expected_val;
			}
			return $pre;
		};

		add_filter( 'pre_site_option', $callback, 10, 3 );

		$actual_val = get_network_option( $network_id, $option, $default_val );

		// The global pre filter should short-circuit and return $expected_val regardless of storage or default.
		$this->assertSame( $expected_val, $actual_val );
	}

	/**
	 * Tests that update_network_option() adds the option when the cache holds a value
	 * for a row that is no longer in the database.
	 *
	 * @ticket 63594
	 *
	 * @group ms-required
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_adds_option_when_cached_row_is_missing() {
		global $wpdb;

		$option = 'ticket_63594_missing_row';
		add_network_option( 1, $option, 'old' );

		// Remove the row behind the cache, as a database restore without a cache flush would.
		$wpdb->delete(
			$wpdb->sitemeta,
			array(
				'site_id'  => 1,
				'meta_key' => $option,
			)
		);

		$update_option = new MockAction();
		$update_any    = new MockAction();
		$add_any       = new MockAction();
		add_action( "update_site_option_{$option}", array( $update_option, 'action' ), 10, 4 );
		add_action( 'update_site_option', array( $update_any, 'action' ) );
		add_action( 'add_site_option', array( $add_any, 'action' ) );

		$this->assertTrue( update_network_option( 1, $option, 'new' ), 'The option should be stored when its row is missing.' );
		$this->assertSame( 1, $update_option->get_call_count(), 'The option-specific update hook should fire once.' );
		$this->assertSame( array( $option, 'new', 'old', 1 ), $update_option->get_args()[0], 'The update hook should receive the cached value as the old value.' );
		$this->assertSame( 1, $update_any->get_call_count(), 'The generic update hook should fire once.' );
		$this->assertSame( 0, $add_any->get_call_count(), 'The add hook should not fire, as the option was cached.' );
		$this->assertSame( 'new', get_network_option( 1, $option ), 'The cache should hold the new value.' );
		$this->assertSame( 1, $this->count_network_option_rows( $option ), 'There should be exactly one row for the option.' );

		wp_cache_delete( "1:$option", 'site-options' );
		$this->assertSame( 'new', get_network_option( 1, $option ), 'The database should hold the new value.' );
	}

	/**
	 * Tests that update_network_option() updates an option whose stored value equals its filtered default.
	 *
	 * @ticket 63594
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_updates_option_stored_with_its_default_value() {
		$option = 'ticket_63594_stored_default';
		add_network_option( 1, $option, 'on' );
		add_filter(
			"default_site_option_{$option}",
			static function () {
				return 'on';
			}
		);

		$this->assertTrue( update_network_option( 1, $option, 'off' ), 'The option should be updated.' );

		wp_cache_flush();
		$this->assertSame( 'off', get_network_option( 1, $option ), 'The database should hold the new value.' );
	}

	/**
	 * Tests that update_network_option() drops a stale cache entry, without adding a row,
	 * when the row already holds the new value.
	 *
	 * @ticket 63594
	 *
	 * @group ms-required
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_corrects_stale_cache_when_row_holds_new_value() {
		global $wpdb;

		$option = 'ticket_63594_stale_cache';
		add_network_option( 1, $option, 'old' );

		// Change the row behind the cache.
		$wpdb->update(
			$wpdb->sitemeta,
			array( 'meta_value' => 'new' ),
			array(
				'site_id'  => 1,
				'meta_key' => $option,
			)
		);

		$this->assertFalse( update_network_option( 1, $option, 'new' ), 'update_network_option() should return false when the row already holds the value.' );
		$this->assertSame( 1, $this->count_network_option_rows( $option ), 'There should still be exactly one row for the option.' );
		$this->assertSame( 'new', get_network_option( 1, $option ), 'The next read should load the value from the database.' );
	}

	/**
	 * Tests that update_network_option() does not run an extra query when the new value only
	 * differs from the stored one in type.
	 *
	 * @ticket 63594
	 *
	 * @group ms-required
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_adds_no_query_for_same_value_of_another_type() {
		global $wpdb;

		$option = 'ticket_63594_same_value';
		add_network_option( 1, $option, '1' );

		$queries_before = $wpdb->num_queries;

		$this->assertFalse( update_network_option( 1, $option, 1 ), 'update_network_option() should return false when the stored value is the same.' );
		$this->assertSame( 1, $wpdb->num_queries - $queries_before, 'Only the UPDATE query should run.' );
		$this->assertSame( 1, $this->count_network_option_rows( $option ), 'There should still be exactly one row for the option.' );
	}

	/**
	 * Tests that update_network_option() does not cache its own value when another request
	 * adds the row while the update runs.
	 *
	 * @ticket 63594
	 *
	 * @group ms-required
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_keeps_value_stored_by_another_request() {
		global $wpdb;

		$option = 'ticket_63594_concurrent_add';
		add_network_option( 1, $option, 'old' );
		$wpdb->delete(
			$wpdb->sitemeta,
			array(
				'site_id'  => 1,
				'meta_key' => $option,
			)
		);

		// Another request adds the row between the UPDATE and the check for the row.
		$filter = static function ( $query ) use ( $option, &$filter ) {
			global $wpdb;

			if ( str_starts_with( $query, "SELECT meta_id FROM $wpdb->sitemeta" ) && str_contains( $query, $option ) ) {
				remove_filter( 'query', $filter );
				$wpdb->insert(
					$wpdb->sitemeta,
					array(
						'site_id'    => 1,
						'meta_key'   => $option,
						'meta_value' => 'other',
					)
				);
			}

			return $query;
		};
		add_filter( 'query', $filter );

		$this->assertFalse( update_network_option( 1, $option, 'new' ), 'update_network_option() should not report a value it did not store.' );
		$this->assertSame( 'other', get_network_option( 1, $option ), 'The value stored by the other request should be read.' );
		$this->assertSame( 1, $this->count_network_option_rows( $option ), 'No row should be added.' );
	}

	/**
	 * Tests that update_network_option() adds no row when checking for the row fails.
	 *
	 * @ticket 63594
	 *
	 * @group ms-required
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_adds_no_row_when_row_check_fails() {
		global $wpdb;

		$option = 'ticket_63594_failed_check';
		add_network_option( 1, $option, 'old' );
		$wpdb->delete(
			$wpdb->sitemeta,
			array(
				'site_id'  => 1,
				'meta_key' => $option,
			)
		);

		$filter = static function ( $query ) use ( $option ) {
			global $wpdb;

			if ( str_starts_with( $query, "SELECT meta_id FROM $wpdb->sitemeta" ) && str_contains( $query, $option ) ) {
				return 'SELECT meta_id FROM ticket_63594_missing_table';
			}

			return $query;
		};
		add_filter( 'query', $filter );

		$suppress = $wpdb->suppress_errors();
		try {
			$result = update_network_option( 1, $option, 'new' );
		} finally {
			$wpdb->suppress_errors( $suppress );
			remove_filter( 'query', $filter );
		}

		$this->assertFalse( $result, 'update_network_option() should return false when the row check fails.' );
		$this->assertSame( 0, $this->count_network_option_rows( $option ), 'No row should be added.' );
	}

	/**
	 * Tests that update_network_option() drops the cached value when inserting the missing row fails.
	 *
	 * @ticket 63594
	 *
	 * @group ms-required
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_drops_cache_when_insert_fails() {
		global $wpdb;

		$option = 'ticket_63594_failed_insert';
		add_network_option( 1, $option, 'old' );
		$wpdb->delete(
			$wpdb->sitemeta,
			array(
				'site_id'  => 1,
				'meta_key' => $option,
			)
		);

		$insert_broken = false;
		$filter        = static function ( $query ) use ( $option, &$insert_broken ) {
			global $wpdb;

			if ( str_starts_with( $query, "INSERT INTO `$wpdb->sitemeta`" ) && str_contains( $query, $option ) ) {
				$insert_broken = true;
				return 'INSERT INTO ticket_63594_missing_table VALUES (1)';
			}

			return $query;
		};
		add_filter( 'query', $filter );

		$update_option = new MockAction();
		$update_any    = new MockAction();
		add_action( "update_site_option_{$option}", array( $update_option, 'action' ) );
		add_action( 'update_site_option', array( $update_any, 'action' ) );

		$suppress = $wpdb->suppress_errors();
		try {
			$result = update_network_option( 1, $option, 'new' );
		} finally {
			$wpdb->suppress_errors( $suppress );
			remove_filter( 'query', $filter );
		}

		$this->assertTrue( $insert_broken, 'The test should make the insert of the missing row fail.' );
		$this->assertFalse( $result, 'update_network_option() should return false when the insert fails.' );
		$this->assertSame( 0, $update_option->get_call_count() + $update_any->get_call_count(), 'No update hook should fire when the insert fails.' );
		$this->assertFalse( wp_cache_get( "1:$option", 'site-options' ), 'The cached value of the missing row should be dropped.' );
		$this->assertTrue( update_network_option( 1, $option, 'new' ), 'The next update should store the option.' );
		$this->assertSame( 1, $this->count_network_option_rows( $option ), 'There should be exactly one row for the option.' );
	}

	/**
	 * Tests that update_network_option() still adds no row for an option whose value comes from
	 * a pre_site_option filter and is not cached.
	 *
	 * @ticket 63594
	 *
	 * @group ms-required
	 *
	 * @covers ::update_network_option
	 */
	public function test_update_network_option_adds_no_row_for_short_circuited_option() {
		$option = 'ticket_63594_short_circuit';
		add_filter(
			"pre_site_option_{$option}",
			static function () {
				return 'forced';
			}
		);

		$this->assertFalse( update_network_option( 1, $option, 'new' ), 'update_network_option() should return false, as before.' );
		$this->assertSame( 0, $this->count_network_option_rows( $option ), 'No row should be added.' );
	}

	/**
	 * Counts the rows stored for a network option on the main network.
	 *
	 * @param string $option Option name.
	 * @return int Number of rows.
	 */
	private function count_network_option_rows( $option ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM $wpdb->sitemeta WHERE site_id = %d AND meta_key = %s",
				1,
				$option
			)
		);
	}
}
