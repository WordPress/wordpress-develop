<?php
/**
 * Test wp_prime_network_option_caches().
 *
 * @group option
 *
 * @covers ::wp_prime_network_option_caches
 */
class Option_WpPrimeNetworkOptionCaches_Test extends WP_UnitTestCase {

	/**
	 * @var int|WP_Error
	 */
	private static $different_network_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		if ( is_multisite() ) {
			self::$different_network_id = $factory->network->create(
				array(
					'domain' => 'wordpress.org',
					'path'   => '/',
				)
			);
		}
	}

	public static function wpTearDownAfterClass() {
		global $wpdb;

		if ( is_multisite() ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE site_id = %d", self::$different_network_id ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->site} WHERE id = %d", self::$different_network_id ) );
		}
	}

	/**
	 * Tests that wp_prime_network_option_caches() primes multiple options.
	 *
	 * @ticket 61053
	 */
	public function test_wp_prime_network_option_caches() {
		// Create some options to prime.
		$network_id = get_current_network_id();
		if ( is_multisite() ) {
			$cache_group = 'site-options';
		} else {
			$cache_group = 'options';
		}

		// Create some options to prime.
		$options_to_prime = array(
			'option1',
			'option2',
			'option3',
		);

		$cache_keys = array();
		foreach ( $options_to_prime as $option ) {
			if ( is_multisite() ) {
				$cache_key = "$network_id:$option";
			} else {
				$cache_key = $option;
			}
			$cache_keys[ $option ] = $cache_key;
		}

		/*
		 * Set values for the options,
		 * clear the cache for the options,
		 * check options are not in cache initially.
		 */
		foreach ( $cache_keys as $option => $cache_key ) {
			update_network_option( $network_id, $option, "value_$option" );
			wp_cache_delete( $cache_key, $cache_group );
			$this->assertFalse( wp_cache_get( $cache_key, $cache_group ), "$option was not deleted from the cache." );
		}

		// Call the wp_prime_network_option_caches() function to prime the options.
		wp_prime_network_option_caches( $network_id, $options_to_prime );

		// Store the initial database query count.
		$initial_query_count = get_num_queries();

		// Check that options are only in the 'options' or 'site-options' cache group.
		foreach ( $cache_keys as $option => $cache_key ) {
			$this->assertSame( "value_$option", wp_cache_get( $cache_key, $cache_group ), "$option cache is not primed" );
			$this->assertSame(
				"value_$option",
				get_network_option( $network_id, $option ),
				"$option has not been loaded"
			);
		}

		// Ensure no additional database queries were made.
		$this->assertSame(
			$initial_query_count,
			get_num_queries(),
			'Additional database queries were made.'
		);
	}

	/**
	 * Tests that running wp_prime_network_option_caches() twice does not requery options.
	 *
	 * @ticket 61053
	 */
	public function test_wp_prime_network_option_caches_run_twice() {
		// Create some options to prime.
		$network_id = get_current_network_id();
		if ( is_multisite() ) {
			$cache_group = 'site-options';
		} else {
			$cache_group = 'options';
		}

		// An empty string and '0' are both valid cached values.
		$option_values    = array(
			'option1' => 'value_option1',
			'option2' => '0',
			'option3' => '',
		);
		$options_to_prime = array_keys( $option_values );

		$cache_keys = array();
		foreach ( $options_to_prime as $option ) {
			if ( is_multisite() ) {
				$cache_key = "$network_id:$option";
			} else {
				$cache_key = $option;
			}
			$cache_keys[ $option ] = $cache_key;
		}

		/*
		 * Set values for the options,
		 * clear the cache for the options,
		 * check options are not in cache initially.
		 */
		foreach ( $cache_keys as $option => $cache_key ) {
			update_network_option( $network_id, $option, $option_values[ $option ] );
			wp_cache_delete( $cache_key, $cache_group );
			$this->assertFalse( wp_cache_get( $cache_key, $cache_group ), "$option was not deleted from the cache." );
		}

		// Call the wp_prime_network_option_caches() function to prime the options.
		wp_prime_network_option_caches( $network_id, $options_to_prime );

		foreach ( $cache_keys as $option => $cache_key ) {
			$this->assertSame( $option_values[ $option ], wp_cache_get( $cache_key, $cache_group ), "$option was not primed with the expected value." );
		}

		$initial_query_count = get_num_queries();
		wp_prime_network_option_caches( $network_id, $options_to_prime );

		$this->assertSame( 0, get_num_queries() - $initial_query_count, 'Priming cached options again should not run a query.' );
	}

	/**
	 * Tests that wp_prime_network_option_caches() handles a mix of primed and unprimed options.
	 *
	 * @ticket 61053
	 */
	public function test_wp_prime_network_option_caches_handles_a_mix_of_primed_and_unprimed_options() {
		global $wpdb;

		// Create some options to prime.
		$options_to_prime = array(
			'option1',
			'option2',
			'option3',
		);

		$network_id = get_current_network_id();
		if ( is_multisite() ) {
			$cache_group = 'site-options';
		} else {
			$cache_group = 'options';
		}

		$cache_keys = array();
		foreach ( $options_to_prime as $option ) {
			if ( is_multisite() ) {
				$cache_key = "$network_id:$option";
			} else {
				$cache_key = $option;
			}
			$cache_keys[ $option ] = $cache_key;
		}

		/*
		 * Set values for the options,
		 * clear the cache for the options,
		 * check options are not in cache initially.
		 */
		foreach ( $cache_keys as $option => $cache_key ) {
			update_network_option( $network_id, $option, "value_$option" );
			wp_cache_delete( $cache_key, $cache_group );
			$this->assertFalse( wp_cache_get( $cache_key, $cache_group ), "$option was not deleted from the cache." );
		}

		// Prime one existing option and one non-existent option.
		wp_prime_network_option_caches( $network_id, array( 'option1', 'option404notfound' ) );

		// Prime all four options. Only option2 and option3 should require a query.
		$options_to_prime[] = 'option404notfound';
		$queries_before     = get_num_queries();
		wp_prime_network_option_caches( $network_id, $options_to_prime );
		$queries_after = get_num_queries();

		$this->assertSame( 1, $queries_after - $queries_before, 'The unprimed options should be loaded in a single query.' );
		$this->assertStringNotContainsString(
			"'option1'",
			$wpdb->last_query,
			'The query should skip the cached option.'
		);
		$this->assertStringNotContainsString(
			"'option404notfound'",
			$wpdb->last_query,
			'The query should skip the option known not to exist.'
		);

		// Check that options are only in the 'options' or 'site-options' cache group.
		foreach ( $cache_keys as $option => $cache_key ) {
			$this->assertSame( "value_$option", wp_cache_get( $cache_key, $cache_group ), "$option cache is not primed" );
			$this->assertSame(
				"value_$option",
				get_network_option( $network_id, $option ),
				"$option has not been loaded"
			);
		}

		$this->assertFalse( get_network_option( $network_id, 'option404notfound' ), 'option404notfound should return false as option does not exist' );

		// Ensure no additional database queries were made.
		$this->assertSame(
			$queries_after,
			get_num_queries(),
			'Additional database queries were made.'
		);
	}

	/**
	 * Test prime options on a different network.
	 *
	 * @group ms-required
	 *
	 * @ticket 61053
	 */
	public function test_wp_prime_network_option_caches_no_exists_cache() {
		$options_to_prime = array(
			'option1',
			'option2',
			'option3',
		);

		// Call the wp_prime_network_option_caches() function to prime the options.
		wp_prime_network_option_caches( self::$different_network_id, $options_to_prime );

		$notoptions_key = self::$different_network_id . ':notoptions';
		$expected       = array_fill_keys( $options_to_prime, true );
		$this->assertSame( $expected, wp_cache_get( $notoptions_key, 'site-options' ) );
	}

	/**
	 * Tests that priming a different network only fills that network's cache.
	 *
	 * @group ms-required
	 *
	 * @ticket 61053
	 */
	public function test_wp_prime_network_option_caches_multiple_networks() {
		$network_id  = get_current_network_id();
		$cache_group = 'site-options';

		// Create some options to prime.
		$options_to_prime = array(
			'option1',
			'option2',
			'option3',
		);

		$cache_keys = array();
		foreach ( $options_to_prime as $option ) {
			$cache_key             = "$network_id:$option";
			$cache_keys[ $option ] = $cache_key;
		}

		/*
		 * Set values for the options,
		 * clear the cache for the options,
		 * check options are not in cache initially.
		 */
		foreach ( $cache_keys as $option => $cache_key ) {
			update_network_option( $network_id, $option, "value_$option" );
			wp_cache_delete( $cache_key, $cache_group );
			$this->assertFalse( wp_cache_get( $cache_key, $cache_group ), "$option was not deleted from the cache." );
		}

		// Only option1 exists on both networks. Give it a different value on the second network.
		$other_cache_key = self::$different_network_id . ':option1';
		update_network_option( self::$different_network_id, 'option1', 'other_value' );
		wp_cache_delete( $other_cache_key, $cache_group );
		$this->assertFalse( wp_cache_get( $other_cache_key, $cache_group ), 'The second network still has option1 cached.' );

		wp_prime_network_option_caches( self::$different_network_id, $options_to_prime );

		// Store the initial database query count.
		$initial_query_count = get_num_queries();

		$this->assertSame( 'other_value', wp_cache_get( $other_cache_key, $cache_group ), 'The second network should have option1 cached.' );

		foreach ( $cache_keys as $option => $cache_key ) {
			$this->assertFalse( wp_cache_get( $cache_key, $cache_group ), "$option should remain uncached on the current network." );
			$this->assertSame(
				'option1' === $option ? 'other_value' : false,
				get_network_option( self::$different_network_id, $option ),
				"Unexpected value for $option on the second network."
			);
		}

		// Ensure no additional database queries were made.
		$this->assertSame(
			$initial_query_count,
			get_num_queries(),
			'Additional database queries were made.'
		);
	}
}
