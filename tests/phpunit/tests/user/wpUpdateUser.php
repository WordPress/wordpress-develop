<?php

/**
 * Tests for wp_update_user().
 *
 * @group user
 * @covers ::wp_update_user
 */
class Tests_User_WpUpdateUser extends WP_UnitTestCase {

	/**
	 * Tests that saving a user whose email contains an apostrophe without changing it
	 * succeeds and does not send a false-positive email change notification.
	 *
	 * @ticket 55413
	 *
	 * @dataProvider data_unchanged_apostrophe_email
	 *
	 * @param string $submitted_email Email passed to wp_update_user().
	 */
	public function test_updating_user_with_unchanged_apostrophe_email_does_not_send_email_change_notification( $submitted_email ) {
		$email   = "o'reilly@example.com";
		$user_id = self::factory()->user->create(
			array(
				'user_email' => $email,
			)
		);

		reset_phpmailer_instance();

		$send_email_change_email = new MockAction();
		add_filter( 'send_email_change_email', array( $send_email_change_email, 'filter' ) );

		$result = wp_update_user(
			array(
				'ID'           => $user_id,
				'user_email'   => $submitted_email,
				'display_name' => 'Updated Display Name',
			)
		);

		$this->assertSame(
			$user_id,
			$result,
			'Updating a user with an unchanged apostrophe email should succeed.'
		);

		$this->assertSame(
			0,
			$send_email_change_email->get_call_count(),
			'The email address should not be treated as changed.'
		);

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertFalse(
			$mailer->get_sent(),
			'No email change notification should be sent when the email address did not change.'
		);

		$updated_user = get_userdata( $user_id );
		$this->assertSame(
			$email,
			$updated_user->user_email,
			'Stored user email should remain unchanged and unslashed.'
		);
	}

	/**
	 * Data provider for unchanged apostrophe email updates.
	 *
	 * @return array[]
	 */
	public static function data_unchanged_apostrophe_email() {
		return array(
			'unslashed email' => array( "o'reilly@example.com" ),
			'slashed email'   => array( "o\\'reilly@example.com" ),
		);
	}

	/**
	 * Tests that changing the password for a user whose email contains an apostrophe
	 * sends the notification to the unslashed email address.
	 *
	 * @ticket 55413
	 */
	public function test_changing_password_sends_notification_to_unslashed_apostrophe_email() {
		$email   = "o'reilly@example.com";
		$user_id = self::factory()->user->create(
			array(
				'user_email' => $email,
			)
		);

		reset_phpmailer_instance();

		$result = wp_update_user(
			array(
				'ID'        => $user_id,
				'user_pass' => 'new-strong-password-123',
			)
		);

		$this->assertSame(
			$user_id,
			$result,
			'Updating a user password should succeed.'
		);

		$mailer = tests_retrieve_phpmailer_instance();
		$sent   = $mailer->get_sent();

		$this->assertNotFalse(
			$sent,
			'Password change notification email should be sent.'
		);
		$this->assertSame(
			$email,
			$sent->to[0][0],
			'Password change notification recipient should be the unslashed email address.'
		);
		$this->assertStringContainsString(
			$email,
			$sent->body,
			'Password change notification body should contain the unslashed email address.'
		);
		$this->assertStringNotContainsString(
			"o\\'reilly@example.com",
			$sent->body,
			'Password change notification body should not contain a slashed email address.'
		);
	}

	/**
	 * Tests that changing the email address from an email containing an apostrophe
	 * sends the notification to the unslashed original address with unslashed placeholders.
	 *
	 * @ticket 55413
	 *
	 * @dataProvider data_new_email_addresses
	 *
	 * @param string $submitted_new_email New email passed to wp_update_user().
	 * @param string $expected_new_email  Expected unslashed new email.
	 */
	public function test_changing_email_from_apostrophe_email_sends_notification_to_unslashed_address( $submitted_new_email, $expected_new_email ) {
		$old_email = "o'reilly@example.com";
		$user_id   = self::factory()->user->create(
			array(
				'user_email' => $old_email,
			)
		);

		reset_phpmailer_instance();

		$result = wp_update_user(
			array(
				'ID'         => $user_id,
				'user_email' => $submitted_new_email,
			)
		);

		$this->assertSame(
			$user_id,
			$result,
			'Updating a user email address should succeed.'
		);

		$mailer = tests_retrieve_phpmailer_instance();
		$sent   = $mailer->get_sent();

		$this->assertNotFalse(
			$sent,
			'Email change notification email should be sent.'
		);
		$this->assertSame(
			$old_email,
			$sent->to[0][0],
			'Email change notification recipient should be the unslashed original email address.'
		);
		$this->assertStringContainsString(
			$old_email,
			$sent->body,
			'Email change notification body should contain the unslashed original email address.'
		);
		$this->assertStringContainsString(
			$expected_new_email,
			$sent->body,
			'Email change notification body should contain the unslashed new email address.'
		);
		$this->assertStringNotContainsString(
			"\\'",
			$sent->body,
			'Email change notification body should not contain escaped apostrophes.'
		);
	}

	/**
	 * Data provider for new email addresses in email change tests.
	 *
	 * @return array[]
	 */
	public static function data_new_email_addresses() {
		return array(
			'standard new email'             => array(
				'new@example.com',
				'new@example.com',
			),
			'unslashed new email with quote' => array(
				"d'angelo@example.com",
				"d'angelo@example.com",
			),
			'slashed new email with quote'   => array(
				"d\\'angelo@example.com",
				"d'angelo@example.com",
			),
		);
	}

	/**
	 * Tests that updating a user to an already-registered apostrophe email returns
	 * an existing_user_email WP_Error even when the email input is slashed.
	 *
	 * @ticket 55413
	 */
	public function test_updating_user_to_existing_apostrophe_email_with_slashed_input_returns_error() {
		$existing_email = "o'reilly@example.com";

		self::factory()->user->create(
			array(
				'user_email' => $existing_email,
			)
		);
		$other_user_id = self::factory()->user->create(
			array(
				'user_email' => 'other@example.com',
			)
		);

		$result = wp_update_user(
			array(
				'ID'         => $other_user_id,
				'user_email' => wp_slash( $existing_email ),
			)
		);

		$this->assertWPError(
			$result,
			'Updating a user to an existing apostrophe email should return a WP_Error.'
		);
		$this->assertSame(
			'existing_user_email',
			$result->get_error_code(),
			'The WP_Error code should be existing_user_email.'
		);
	}
}
