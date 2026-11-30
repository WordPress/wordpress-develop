<?php

/**
 * Tests for recording and exporting the `password_last_changed` user meta timestamp.
 *
 * @group user
 * @ticket 66881
 *
 * @covers ::wp_update_password_last_changed
 */
class Tests_User_WpUpdatePasswordLastChanged extends WP_UnitTestCase {

	/**
	 * Tests that `wp_insert_user()` records `password_last_changed` when a password is set.
	 */
	public function test_wp_insert_user_records_password_last_changed_timestamp() {
		$before = time();

		$user_id = wp_insert_user(
			array(
				'user_login' => 'user_66881_insert',
				'user_pass'  => 'initial-password',
				'user_email' => 'insert_66881@example.com',
			)
		);

		$after = time();

		$this->assertIsInt( $user_id );

		$recorded = (int) get_user_meta( $user_id, 'password_last_changed', true );

		$this->assertGreaterThanOrEqual( $before, $recorded );
		$this->assertLessThanOrEqual( $after, $recorded );
	}

	/**
	 * Tests that `wp_update_password_last_changed()` ignores empty passwords and invalid user IDs.
	 */
	public function test_wp_update_password_last_changed_ignores_empty_password_or_invalid_user() {
		$user_id = self::factory()->user->create();
		delete_user_meta( $user_id, 'password_last_changed' );

		wp_update_password_last_changed( '', $user_id );
		wp_update_password_last_changed( 'valid-password', 0 );

		$this->assertSame( '', get_user_meta( $user_id, 'password_last_changed', true ) );
	}

	/**
	 * Tests that `wp_update_user()` only updates `password_last_changed` when `user_pass` changes.
	 *
	 * @covers ::wp_update_user
	 */
	public function test_wp_update_user_updates_timestamp_only_when_password_changes() {
		$user_id = self::factory()->user->create(
			array(
				'user_pass' => 'initial-password',
			)
		);

		$historical_timestamp = 1700000000;
		update_user_meta( $user_id, 'password_last_changed', $historical_timestamp );

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => 'Updated Display Name',
			)
		);

		$this->assertSame(
			$historical_timestamp,
			(int) get_user_meta( $user_id, 'password_last_changed', true ),
			'Updating profile fields other than user_pass should not alter password_last_changed.'
		);

		$before = time();

		wp_update_user(
			array(
				'ID'        => $user_id,
				'user_pass' => 'updated-password',
			)
		);

		$after    = time();
		$recorded = (int) get_user_meta( $user_id, 'password_last_changed', true );

		$this->assertGreaterThanOrEqual( $before, $recorded );
		$this->assertLessThanOrEqual( $after, $recorded );
	}

	/**
	 * Tests that `wp_set_password()` and `reset_password()` update `password_last_changed`.
	 *
	 * @covers ::wp_set_password
	 * @covers ::reset_password
	 */
	public function test_wp_set_password_and_reset_password_update_timestamp() {
		$user = self::factory()->user->create_and_get(
			array(
				'user_pass' => 'initial-password',
			)
		);

		update_user_meta( $user->ID, 'password_last_changed', 1700000000 );

		$before = time();
		wp_set_password( 'direct-set-password', $user->ID );
		$after = time();

		$recorded_after_set = (int) get_user_meta( $user->ID, 'password_last_changed', true );
		$this->assertGreaterThanOrEqual( $before, $recorded_after_set );
		$this->assertLessThanOrEqual( $after, $recorded_after_set );

		update_user_meta( $user->ID, 'password_last_changed', 1700000000 );

		$before = time();
		reset_password( $user, 'reset-flow-password' );
		$after = time();

		$recorded_after_reset = (int) get_user_meta( $user->ID, 'password_last_changed', true );
		$this->assertGreaterThanOrEqual( $before, $recorded_after_reset );
		$this->assertLessThanOrEqual( $after, $recorded_after_reset );
	}

	/**
	 * Tests that transparent password rehashing during authentication does not alter `password_last_changed`.
	 *
	 * @covers ::wp_authenticate_username_password
	 * @covers ::wp_authenticate_email_password
	 */
	public function test_transparent_login_rehash_does_not_modify_password_last_changed() {
		global $wpdb;

		require_once ABSPATH . WPINC . '/class-phpass.php';
		$phpass      = new PasswordHash( 8, true );
		$plain_pass  = 'legacy-password-66881';
		$legacy_hash = $phpass->HashPassword( $plain_pass );

		// 1. Pre-existing account with no recorded password_last_changed timestamp.
		$legacy_user = self::factory()->user->create_and_get(
			array(
				'user_login' => 'legacy_login_66881',
				'user_email' => 'legacy_login_66881@example.com',
			)
		);

		$wpdb->update(
			$wpdb->users,
			array( 'user_pass' => $legacy_hash ),
			array( 'ID' => $legacy_user->ID )
		);
		clean_user_cache( $legacy_user->ID );
		delete_user_meta( $legacy_user->ID, 'password_last_changed' );

		$authenticated = wp_authenticate_username_password( null, $legacy_user->user_login, $plain_pass );

		$this->assertInstanceOf( WP_User::class, $authenticated );
		$refreshed_legacy_user = get_userdata( $legacy_user->ID );
		$this->assertFalse( wp_password_needs_rehash( $refreshed_legacy_user->user_pass, $legacy_user->ID ) );
		$this->assertSame(
			'',
			get_user_meta( $legacy_user->ID, 'password_last_changed', true ),
			'Transparent rehashing at login must not fabricate a password_last_changed timestamp for legacy accounts.'
		);

		// 2. Account with an existing historical timestamp authenticating via email.
		$historical_timestamp = 1700000000;
		$wpdb->update(
			$wpdb->users,
			array( 'user_pass' => $legacy_hash ),
			array( 'ID' => $legacy_user->ID )
		);
		clean_user_cache( $legacy_user->ID );
		update_user_meta( $legacy_user->ID, 'password_last_changed', $historical_timestamp );

		$authenticated_by_email = wp_authenticate_email_password( null, $legacy_user->user_email, $plain_pass );

		$this->assertInstanceOf( WP_User::class, $authenticated_by_email );
		$this->assertSame(
			$historical_timestamp,
			(int) get_user_meta( $legacy_user->ID, 'password_last_changed', true ),
			'Transparent rehashing via email authentication must preserve the existing password_last_changed timestamp.'
		);
		$this->assertSame(
			10,
			has_action( 'wp_set_password', 'wp_update_password_last_changed' ),
			'Default wp_update_password_last_changed hook must remain registered after rehashing.'
		);
	}

	/**
	 * Tests that `wp_user_personal_data_exporter()` exports `password_last_changed` when present and omits it when absent.
	 *
	 * @covers ::wp_user_personal_data_exporter
	 */
	public function test_personal_data_exporter_exports_timestamp_only_when_recorded() {
		$user = self::factory()->user->create_and_get(
			array(
				'user_email' => 'privacy_66881@example.com',
			)
		);

		update_user_meta( $user->ID, 'password_last_changed', 1706729369 );

		$exported_with_timestamp = wp_user_personal_data_exporter( $user->user_email );

		$this->assertCount(
			1,
			wp_list_filter(
				$exported_with_timestamp['data'][0]['data'],
				array(
					'name'  => 'User Password Last Changed',
					'value' => '2024-01-31 19:29:29',
				)
			)
		);

		delete_user_meta( $user->ID, 'password_last_changed' );

		$exported_without_timestamp = wp_user_personal_data_exporter( $user->user_email );

		$this->assertCount(
			0,
			wp_list_filter(
				$exported_without_timestamp['data'][0]['data'],
				array(
					'name' => 'User Password Last Changed',
				)
			)
		);
	}
}
