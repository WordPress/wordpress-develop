<?php

/**
 * Tests for wpmu_activate_signup().
 *
 * @group ms-required
 * @group multisite
 *
 * @covers ::wpmu_activate_signup
 */
class Tests_Multisite_WpmuActivateSignup extends WP_UnitTestCase {

	/**
	 * Tests that a user signup is atomically claimed before user creation so a concurrent
	 * activation with the same key cannot create duplicate users.
	 *
	 * @ticket 67304
	 */
	public function test_concurrent_user_signup_activation_is_rejected() {
		add_filter( 'wpmu_signup_user_notification', '__return_false' );

		wpmu_signup_user( 'raceuser67304', 'raceuser67304@example.com' );

		global $wpdb;
		$key = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT activation_key FROM $wpdb->signups WHERE user_login = %s",
				'raceuser67304'
			)
		);

		$active_during_creation = null;
		$concurrent_result      = null;

		$callback = static function () use ( $key, &$active_during_creation, &$concurrent_result, &$callback ) {
			remove_action( 'user_register', $callback );

			global $wpdb;
			$active_during_creation = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT active FROM $wpdb->signups WHERE activation_key = %s",
					$key
				)
			);

			$concurrent_result = wpmu_activate_signup( $key );
		};

		add_action( 'user_register', $callback );

		$result = wpmu_activate_signup( $key );

		$this->assertIsArray( $result, 'Initial user activation should succeed.' );
		$this->assertSame( '1', $active_during_creation, 'Signup row should be marked active before user creation finishes.' );
		$this->assertWPError( $concurrent_result, 'Concurrent activation using the same key should fail.' );
		$this->assertSame( 'already_active', $concurrent_result->get_error_code(), 'Concurrent user activation should return already_active.' );
	}

	/**
	 * Tests that a site signup is atomically claimed before site creation so a concurrent
	 * activation with the same key cannot create duplicate sites or users.
	 *
	 * @ticket 67304
	 */
	public function test_concurrent_blog_signup_activation_is_rejected() {
		add_filter( 'wpmu_signup_blog_notification', '__return_false' );

		$network = get_network();
		$domain  = $network->domain;
		$path    = $network->path . 'racesite67304/';

		wpmu_signup_blog( $domain, $path, 'Race Site 67304', 'racesiteuser67304', 'racesiteuser67304@example.com' );

		global $wpdb;
		$key = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT activation_key FROM $wpdb->signups WHERE user_login = %s",
				'racesiteuser67304'
			)
		);

		$concurrent_result = null;

		$callback = static function () use ( $key, &$concurrent_result, &$callback ) {
			remove_action( 'user_register', $callback );
			$concurrent_result = wpmu_activate_signup( $key );
		};

		add_action( 'user_register', $callback );

		$result = wpmu_activate_signup( $key );

		$this->assertIsArray( $result, 'Initial site activation should succeed.' );
		$this->assertArrayHasKey( 'blog_id', $result, 'Initial site activation should return a blog_id.' );
		$this->assertWPError( $concurrent_result, 'Concurrent site activation using the same key should fail.' );
		$this->assertSame( 'already_active', $concurrent_result->get_error_code(), 'Concurrent site activation should return already_active.' );

		$matching_sites = get_sites(
			array(
				'domain' => $domain,
				'path'   => $path,
				'fields' => 'ids',
			)
		);
		$this->assertCount( 1, $matching_sites, 'Exactly one site should be created for the signup key.' );
	}

	/**
	 * Tests that the atomic claim is rolled back if user creation fails so the signup key
	 * is not permanently marked active.
	 *
	 * @ticket 67304
	 */
	public function test_claim_is_rolled_back_when_user_creation_fails() {
		add_filter( 'wpmu_signup_user_notification', '__return_false' );

		wpmu_signup_user( 'failuser67304', 'failuser67304@example.com' );

		global $wpdb;
		$key = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT activation_key FROM $wpdb->signups WHERE user_login = %s",
				'failuser67304'
			)
		);

		add_filter( 'pre_user_login', '__return_empty_string' );
		$result = wpmu_activate_signup( $key );

		$this->assertWPError( $result, 'Activation should fail when user creation fails.' );
		$this->assertSame( 'create_user', $result->get_error_code(), 'Failed user creation should return create_user.' );

		$active = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT active FROM $wpdb->signups WHERE activation_key = %s",
				$key
			)
		);
		$this->assertSame( '0', $active, 'Signup row should be rolled back to inactive when user creation fails.' );
	}

	/**
	 * Tests that the atomic claim returns already_active when the row is claimed between
	 * the initial SELECT and the conditional UPDATE.
	 *
	 * @ticket 67304
	 */
	public function test_returns_already_active_when_update_affects_zero_rows() {
		add_filter( 'wpmu_signup_user_notification', '__return_false' );

		wpmu_signup_user( 'racerow67304', 'racerow67304@example.com' );

		global $wpdb;
		$key = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT activation_key FROM $wpdb->signups WHERE user_login = %s",
				'racerow67304'
			)
		);

		$simulate_race = static function ( $query ) use ( $key, &$simulate_race ) {
			global $wpdb;
			if ( str_contains( $query, "UPDATE `$wpdb->signups`" ) && str_contains( $query, $key ) ) {
				remove_filter( 'query', $simulate_race );
				// Simulate a competing request claiming the row right before our UPDATE runs.
				$wpdb->update(
					$wpdb->signups,
					array( 'active' => 1 ),
					array( 'activation_key' => $key )
				);
			}
			return $query;
		};

		add_filter( 'query', $simulate_race );

		$result = wpmu_activate_signup( $key );

		$this->assertWPError( $result, 'Activation should fail when a concurrent request claims the signup row first.' );
		$this->assertSame( 'already_active', $result->get_error_code(), 'Competing activation should return already_active.' );
		$this->assertFalse( username_exists( 'racerow67304' ), 'User should not be created when the atomic claim fails.' );
	}
}
