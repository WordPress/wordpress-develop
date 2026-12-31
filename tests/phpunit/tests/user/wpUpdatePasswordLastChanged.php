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
	 *
	 * @covers ::wp_insert_user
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
	 * Tests that empty passwords and invalid user IDs do not record a timestamp.
	 *
	 * @covers ::wp_set_password
	 * @covers ::wp_update_password_last_changed
	 */
	public function test_empty_password_or_invalid_user_does_not_record_timestamp() {
		global $wpdb;

		$user_id = self::factory()->user->create();
		delete_user_meta( $user_id, 'password_last_changed' );

		wp_set_password( '', $user_id );
		$this->assertFalse( wp_update_password_last_changed( 0 ) );

		$this->assertSame( '', get_user_meta( $user_id, 'password_last_changed', true ) );

		$non_existent_user_id = $user_id + 999999;
		wp_set_password( 'non-existent-user-password', $non_existent_user_id );

		$this->assertSame( '', get_user_meta( $non_existent_user_id, 'password_last_changed', true ) );
		$orphan_meta_rows = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d",
				$non_existent_user_id
			)
		);
		$this->assertSame(
			0,
			$orphan_meta_rows,
			'Calling wp_set_password() for a non-existent user ID must not insert orphan usermeta rows.'
		);
	}

	/**
	 * Tests that `wp_update_user()` only updates `password_last_changed` when `user_pass` changes.
	 *
	 * @covers ::wp_update_user
	 * @covers ::wp_insert_user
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
	 * Tests that a rejected password update leaves both `user_pass` and `password_last_changed` unchanged.
	 *
	 * @covers ::wp_update_user
	 * @covers ::wp_insert_user
	 */
	public function test_rejected_wp_update_user_preserves_password_hash_and_timestamp() {
		$user = self::factory()->user->create_and_get(
			array(
				'user_login' => 'rejected_update_66881',
				'user_email' => 'rejected_update_66881@example.com',
				'user_pass'  => 'original-password-66881',
			)
		);

		self::factory()->user->create(
			array(
				'user_login' => 'other_user_66881',
				'user_email' => 'taken_66881@example.com',
			)
		);

		$known_timestamp = 1700000000;
		update_user_meta( $user->ID, 'password_last_changed', $known_timestamp );
		$original_hash = get_userdata( $user->ID )->user_pass;

		// 1. Core rejects the update because user_email belongs to another account.
		$duplicate_email_result = wp_update_user(
			array(
				'ID'         => $user->ID,
				'user_pass'  => 'new-password-that-must-not-save',
				'user_email' => 'taken_66881@example.com',
			)
		);

		$this->assertWPError( $duplicate_email_result );
		$this->assertSame( 'existing_user_email', $duplicate_email_result->get_error_code() );
		$this->assertSame(
			$original_hash,
			get_userdata( $user->ID )->user_pass,
			'Password hash must remain unchanged when wp_update_user() is rejected.'
		);
		$this->assertSame(
			$known_timestamp,
			(int) get_user_meta( $user->ID, 'password_last_changed', true ),
			'Timestamp must remain unchanged when wp_update_user() fails validation.'
		);

		// 2. Core rejects the update right before DB persistence via wp_pre_insert_user_data.
		$abort_insert = static function () {
			return array();
		};
		add_filter( 'wp_pre_insert_user_data', $abort_insert );

		try {
			$aborted_result = wp_update_user(
				array(
					'ID'        => $user->ID,
					'user_pass' => 'another-unsaved-password',
				)
			);
		} finally {
			remove_filter( 'wp_pre_insert_user_data', $abort_insert );
		}

		$this->assertWPError( $aborted_result );
		$this->assertSame( 'empty_data', $aborted_result->get_error_code() );
		$this->assertSame( $original_hash, get_userdata( $user->ID )->user_pass );
		$this->assertSame(
			$known_timestamp,
			(int) get_user_meta( $user->ID, 'password_last_changed', true ),
			'Timestamp must remain unchanged when wp_insert_user() aborts persistence.'
		);
	}

	/**
	 * Tests that a direct `wp_insert_user()` update changing `user_pass` also records `password_last_changed`.
	 *
	 * @covers ::wp_insert_user
	 */
	public function test_direct_wp_insert_user_password_update_records_timestamp() {
		$user = self::factory()->user->create_and_get(
			array(
				'user_login' => 'direct_insert_update_66881',
				'user_email' => 'direct_insert_update_66881@example.com',
				'user_pass'  => 'initial-password',
			)
		);

		update_user_meta( $user->ID, 'password_last_changed', 1700000000 );

		$before  = time();
		$updated = wp_insert_user(
			array(
				'ID'         => $user->ID,
				'user_login' => $user->user_login,
				'user_email' => $user->user_email,
				'user_pass'  => wp_hash_password( 'directly-updated-password' ),
			)
		);
		$after   = time();

		$this->assertSame( $user->ID, $updated );
		$recorded = (int) get_user_meta( $user->ID, 'password_last_changed', true );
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
		$this->assertFalse(
			has_filter( 'wp_should_update_password_last_changed' ),
			'Temporary rehash filter must be removed after authentication completes.'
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
