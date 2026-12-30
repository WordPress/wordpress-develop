<?php

/**
 * @group ms-required
 * @group multisite
 *
 * @covers ::wpmu_activate_signup
 */
class Tests_Multisite_wpmuActivateSignup extends WP_UnitTestCase {

	/**
	 * Signs up a user and captures the plain activation key from the after_signup_user action.
	 *
	 * @param string $login
	 * @param string $email
	 * @return array{ key: string }
	 */
	private function signup_user( $login, $email ) {
		$data     = array( 'key' => null );
		$listener = static function ( $user, $user_email, $key ) use ( &$data ) {
			$data['key'] = $key;
		};
		add_filter( 'wpmu_signup_user_notification', '__return_false' );
		add_action( 'after_signup_user', $listener, 10, 3 );
		wpmu_signup_user( $login, $email );
		remove_action( 'after_signup_user', $listener, 10 );
		remove_filter( 'wpmu_signup_user_notification', '__return_false' );
		return $data;
	}

	/**
	 * @ticket 38474
	 */
	public function test_signup_user_stores_hashed_key() {
		global $wpdb;

		$data = $this->signup_user( 'tuser38474a', 'tuser38474a@example.com' );

		$stored = $wpdb->get_var( "SELECT activation_key FROM $wpdb->signups WHERE user_login = 'tuser38474a'" );

		$this->assertSame( wp_fast_hash( $data['key'] ), $stored );
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_succeeds_with_valid_key() {
		add_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$data   = $this->signup_user( 'tuser38474b', 'tuser38474b@example.com' );
		$result = wpmu_activate_signup( $data['key'] );

		remove_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'user_id', $result );
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_fails_with_wrong_key() {
		$this->signup_user( 'tuser38474c', 'tuser38474c@example.com' );
		$result = wpmu_activate_signup( 'thisisnottherightkey' );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_key', $result->get_error_code() );
	}

	/**
	 * Inserts a signup row as stored before 7.3.0, with the plain 16-character hex key.
	 *
	 * @param string $key    The plain activation key.
	 * @param array  $fields Optional. Column values to override.
	 */
	private function insert_legacy_signup( $key, $fields = array() ) {
		global $wpdb;

		$wpdb->insert(
			$wpdb->signups,
			array_merge(
				array(
					'domain'         => '',
					'path'           => '',
					'title'          => '',
					'user_login'     => 'legacyuser38474',
					'user_email'     => 'legacy38474@example.com',
					'registered'     => current_time( 'mysql', true ),
					'activation_key' => $key,
					'meta'           => serialize( array() ),
				),
				$fields
			)
		);
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_allows_legacy_plain_text_key() {
		add_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->insert_legacy_signup( 'abc1234567890def' );

		$result = wpmu_activate_signup( 'abc1234567890def' );

		remove_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'user_id', $result );
		$this->assertSame( 'legacy38474@example.com', get_userdata( $result['user_id'] )->user_email );
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_allows_legacy_plain_text_key_for_old_signup() {
		add_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->insert_legacy_signup(
			'abc1234567890fed',
			array(
				'registered' => gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ),
			)
		);

		$result = wpmu_activate_signup( 'abc1234567890fed' );

		remove_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'user_id', $result );
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_allows_legacy_plain_text_key_for_site_signup() {
		global $wpdb;

		add_filter( 'wpmu_welcome_notification', '__return_false' );

		$this->insert_legacy_signup(
			'abc1234567890aaa',
			array(
				'domain' => WP_TESTS_DOMAIN,
				'path'   => '/legacysite38474/',
				'title'  => 'Legacy Site',
				'meta'   => serialize( array( 'public' => 1 ) ),
			)
		);

		// Site creation runs a self-joined DELETE that fails on the test suite's temporary tables.
		$suppress = $wpdb->suppress_errors();
		$result   = wpmu_activate_signup( 'abc1234567890aaa' );
		$wpdb->suppress_errors( $suppress );

		remove_filter( 'wpmu_welcome_notification', '__return_false' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'blog_id', $result );
		$this->assertSame( '/legacysite38474/', get_site( $result['blog_id'] )->path );
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_rejects_reused_legacy_plain_text_key() {
		add_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->insert_legacy_signup( 'abc1234567890bbb' );

		wpmu_activate_signup( 'abc1234567890bbb' );
		$result = wpmu_activate_signup( 'abc1234567890bbb' );

		remove_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->assertWPError( $result );
		$this->assertSame( 'already_active', $result->get_error_code() );
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_rejects_wrong_key_against_legacy_row() {
		$this->insert_legacy_signup( 'abc1234567890abc' );

		$result = wpmu_activate_signup( '0000000000000000' );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_key', $result->get_error_code() );
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_rejects_stored_hash_as_key() {
		global $wpdb;

		add_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$data   = $this->signup_user( 'tuser38474e', 'tuser38474e@example.com' );
		$stored = $wpdb->get_var( "SELECT activation_key FROM $wpdb->signups WHERE user_login = 'tuser38474e'" );

		$this->assertSame( wp_fast_hash( $data['key'] ), $stored, 'The stored value should be the hash of the key.' );

		$candidates = array(
			'stored hash'         => $stored,
			'hash without prefix' => substr( $stored, strlen( '$generic$' ) ),
		);

		foreach ( $candidates as $label => $candidate ) {
			$result = wpmu_activate_signup( $candidate );

			$this->assertWPError( $result, "Activation should fail with the {$label}." );
			$this->assertSame( 'invalid_key', $result->get_error_code(), "Activation with the {$label} should return invalid_key." );
		}

		$active = $wpdb->get_var( "SELECT active FROM $wpdb->signups WHERE user_login = 'tuser38474e'" );
		$this->assertSame( '0', $active, 'The signup should not be activated by its hash.' );

		$result = wpmu_activate_signup( $data['key'] );

		remove_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->assertIsArray( $result, 'The plain key should still activate the signup.' );
		$this->assertArrayHasKey( 'user_id', $result );
	}

	/**
	 * @ticket 38474
	 */
	public function test_activate_signup_succeeds_for_old_signup() {
		global $wpdb;

		add_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$data = $this->signup_user( 'tuser38474f', 'tuser38474f@example.com' );

		$wpdb->update(
			$wpdb->signups,
			array( 'registered' => gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ) ),
			array( 'user_login' => 'tuser38474f' )
		);

		$result = wpmu_activate_signup( $data['key'] );

		remove_filter( 'wpmu_welcome_user_notification', '__return_false' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'user_id', $result );
	}

	/**
	 * @ticket 38474
	 *
	 * @covers ::wpmu_signup_user_notification
	 */
	public function test_signup_user_notification_url_contains_key() {
		$data = $this->signup_user( 'tuser38474g', 'tuser38474g@example.com' );

		$captured = '';
		$capture  = static function ( $args ) use ( &$captured ) {
			$captured = $args['message'];
			return $args;
		};

		add_filter( 'wp_mail', $capture );
		wpmu_signup_user_notification( 'tuser38474g', 'tuser38474g@example.com', $data['key'], array() );
		remove_filter( 'wp_mail', $capture );

		$this->assertStringContainsString( 'wp-activate.php?key=', $captured );
	}

	/**
	 * Checks the hash directly because `wpdb::insert()` doesn't write a row when a value is too long for its column.
	 *
	 * @ticket 38474
	 */
	public function test_activation_key_fits_column_length() {
		global $wpdb;

		$column = $wpdb->get_col_length( $wpdb->signups, 'activation_key' );

		$this->assertIsArray( $column, 'The length of the activation_key column should be known.' );
		$this->assertLessThanOrEqual( $column['length'], strlen( wp_fast_hash( 'key' ) ), 'The hashed key should fit in the activation_key column.' );
	}
}
