<?php

/**
 * Tests for the user-facing contact email address used in account notification emails.
 *
 * @group user
 * @group mail
 *
 * @covers ::wp_get_user_contact_email
 * @covers ::wp_update_user
 * @covers ::wp_application_password_created_notification
 * @covers ::register_new_user
 */
class User_WpGetUserContactEmail_Test extends WP_UnitTestCase {

	/**
	 * The Administration Email Address used in the tests.
	 *
	 * @var string
	 */
	const ADMIN_EMAIL = 'site-admin@example.org';

	/**
	 * The Contact Email for Users used in the tests.
	 *
	 * @var string
	 */
	const CONTACT_EMAIL = 'support@example.org';

	public function set_up() {
		parent::set_up();

		update_option( 'admin_email', self::ADMIN_EMAIL );
		delete_option( 'user_contact_email' );

		// Changing the admin email can send its own notification.
		reset_phpmailer_instance();
	}

	public function tear_down() {
		reset_phpmailer_instance();
		parent::tear_down();
	}

	/**
	 * @ticket 57639
	 */
	public function test_falls_back_to_admin_email_when_not_set() {
		$this->assertSame( self::ADMIN_EMAIL, wp_get_user_contact_email() );
	}

	/**
	 * @ticket 57639
	 */
	public function test_returns_contact_email_when_set() {
		update_option( 'user_contact_email', self::CONTACT_EMAIL );

		$this->assertSame( self::CONTACT_EMAIL, wp_get_user_contact_email() );
	}

	/**
	 * @ticket 57639
	 */
	public function test_falls_back_to_admin_email_when_set_to_empty_string() {
		update_option( 'user_contact_email', self::CONTACT_EMAIL );
		update_option( 'user_contact_email', '' );

		$this->assertSame( '', get_option( 'user_contact_email' ), 'An empty value should be saved.' );
		$this->assertSame( self::ADMIN_EMAIL, wp_get_user_contact_email() );
	}

	/**
	 * Values that bypassed sanitization, for example written directly to the database,
	 * must not end up in emails.
	 *
	 * @ticket 57639
	 */
	public function test_falls_back_to_admin_email_when_stored_value_is_invalid() {
		add_filter(
			'pre_option_user_contact_email',
			static function () {
				return 'not-an-email';
			}
		);

		$this->assertSame( self::ADMIN_EMAIL, wp_get_user_contact_email() );
	}

	/**
	 * @ticket 57639
	 */
	public function test_wp_user_contact_email_filter() {
		update_option( 'user_contact_email', self::CONTACT_EMAIL );

		$filter = new MockAction();
		add_filter( 'wp_user_contact_email', array( $filter, 'filter' ) );
		add_filter(
			'wp_user_contact_email',
			static function () {
				return 'help@example.org';
			}
		);

		$this->assertSame( 'help@example.org', wp_get_user_contact_email() );
		$this->assertSame( 1, $filter->get_call_count(), 'The filter should run once.' );
		$this->assertSame( array( self::CONTACT_EMAIL ), $filter->get_args()[0], 'The filter should receive the contact email.' );
	}

	/**
	 * @ticket 57639
	 */
	public function test_sanitize_option_accepts_valid_email() {
		$this->assertSame( self::CONTACT_EMAIL, sanitize_option( 'user_contact_email', ' ' . self::CONTACT_EMAIL . ' ' ) );
	}

	/**
	 * @ticket 57639
	 */
	public function test_sanitize_option_accepts_empty_value() {
		$this->assertSame( '', sanitize_option( 'user_contact_email', '' ) );
	}

	/**
	 * @ticket 57639
	 */
	public function test_sanitize_option_rejects_invalid_email_and_keeps_previous_value() {
		update_option( 'user_contact_email', self::CONTACT_EMAIL );

		update_option( 'user_contact_email', 'not-an-email' );

		$this->assertSame( self::CONTACT_EMAIL, get_option( 'user_contact_email' ), 'The previous value should be kept.' );
		$this->assertNotEmpty( get_settings_errors( 'user_contact_email' ), 'A settings error should be registered.' );
	}

	/**
	 * When a contact email is set, users below administrator must never receive
	 * the Administration Email Address in an account notification.
	 *
	 * @ticket 57639
	 *
	 * @dataProvider data_lower_roles_and_notifications
	 *
	 * @param string $role         User role.
	 * @param string $notification Notification to trigger.
	 */
	public function test_admin_email_is_not_sent_to_lower_level_users_when_contact_email_is_set( $role, $notification ) {
		update_option( 'user_contact_email', self::CONTACT_EMAIL );

		$sent = $this->trigger_notification( $notification, $role );

		$this->assertNotEmpty( $sent, 'A notification should be sent.' );

		foreach ( $sent as $email ) {
			$this->assertStringNotContainsString( self::ADMIN_EMAIL, $email['body'], 'The admin email must not appear in the body.' );
			$this->assertStringNotContainsString( self::ADMIN_EMAIL, $email['header'], 'The admin email must not appear in the headers.' );
			$this->assertStringNotContainsString( '###', $email['body'], 'All placeholders should be replaced.' );
		}

		$this->assertStringContainsString( self::CONTACT_EMAIL, $sent[0]['body'], 'The contact email should be shown instead.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_lower_roles_and_notifications() {
		$data = array();

		foreach ( array( 'subscriber', 'contributor', 'author', 'editor' ) as $role ) {
			foreach ( array( 'password_change', 'email_change', 'application_password_created' ) as $notification ) {
				$data[ "{$role}: {$notification}" ] = array( $role, $notification );
			}
		}

		return $data;
	}

	/**
	 * The contact email applies to all users, administrators included.
	 *
	 * @ticket 57639
	 *
	 * @dataProvider data_notifications
	 *
	 * @param string $notification Notification to trigger.
	 */
	public function test_administrators_also_receive_contact_email_when_set( $notification ) {
		update_option( 'user_contact_email', self::CONTACT_EMAIL );

		$sent = $this->trigger_notification( $notification, 'administrator' );

		$this->assertStringContainsString( self::CONTACT_EMAIL, $sent[0]['body'] );
		$this->assertStringNotContainsString( self::ADMIN_EMAIL, $sent[0]['body'] );
	}

	/**
	 * Back compat: sites that do not set a contact email keep the current behavior.
	 *
	 * @ticket 57639
	 *
	 * @dataProvider data_notifications
	 *
	 * @param string $notification Notification to trigger.
	 */
	public function test_notifications_fall_back_to_admin_email_when_contact_email_is_not_set( $notification ) {
		$sent = $this->trigger_notification( $notification, 'subscriber' );

		$this->assertStringContainsString( self::ADMIN_EMAIL, $sent[0]['body'] );
		$this->assertStringNotContainsString( '###', $sent[0]['body'], 'All placeholders should be replaced.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_notifications() {
		return array(
			'password change'              => array( 'password_change' ),
			'email change'                 => array( 'email_change' ),
			'application password created' => array( 'application_password_created' ),
		);
	}

	/**
	 * Back compat: custom templates that still use the `###ADMIN_EMAIL###` placeholder
	 * get the contact email, not the literal placeholder or the admin email.
	 *
	 * @ticket 57639
	 *
	 * @dataProvider data_notification_filters
	 *
	 * @param string $notification Notification to trigger.
	 * @param string $hook_name    Filter for the email contents.
	 */
	public function test_custom_template_placeholder_is_replaced_with_contact_email( $notification, $hook_name ) {
		update_option( 'user_contact_email', self::CONTACT_EMAIL );

		add_filter(
			$hook_name,
			static function ( $email ) {
				$email['message'] = 'Questions? Write to ###ADMIN_EMAIL###.';
				return $email;
			}
		);

		$sent = $this->trigger_notification( $notification, 'subscriber' );

		$this->assertSame( 'Questions? Write to ' . self::CONTACT_EMAIL . '.', trim( $sent[0]['body'] ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_notification_filters() {
		return array(
			'password change'              => array( 'password_change', 'password_change_email' ),
			'email change'                 => array( 'email_change', 'email_change_email' ),
			'application password created' => array( 'application_password_created', 'wp_application_password_created_email' ),
		);
	}

	/**
	 * The error shown to visitors when registration fails links to the contact email.
	 *
	 * @ticket 57639
	 *
	 * @covers ::register_new_user
	 */
	public function test_registration_failure_message_uses_contact_email() {
		update_option( 'user_contact_email', self::CONTACT_EMAIL );

		// Make wp_insert_user() fail after register_new_user() has validated the input.
		add_filter( 'pre_user_login', '__return_empty_string' );

		$errors = register_new_user( 'new-visitor', 'new-visitor@example.org' );

		$this->assertWPError( $errors, 'Registration should fail.' );
		$this->assertContains( 'registerfail', $errors->get_error_codes(), 'The registration failure error should be added.' );

		$message = $errors->get_error_message( 'registerfail' );

		$this->assertStringContainsString( 'mailto:' . self::CONTACT_EMAIL, $message, 'The contact email should be linked.' );
		$this->assertStringNotContainsString( self::ADMIN_EMAIL, $message, 'The admin email must not be shown.' );
	}

	/**
	 * Creates a user with the given role, triggers a notification and returns the sent emails.
	 *
	 * @param string $notification One of 'password_change', 'email_change', 'application_password_created'.
	 * @param string $role         User role.
	 * @return array[] Sent emails, as recorded by the mock mailer.
	 */
	private function trigger_notification( $notification, $role ) {
		$user_id = self::factory()->user->create(
			array(
				'role'       => $role,
				'user_email' => "{$role}-user@example.org",
			)
		);

		// Creating the user may send emails of its own.
		reset_phpmailer_instance();

		switch ( $notification ) {
			case 'password_change':
				wp_update_user(
					array(
						'ID'        => $user_id,
						'user_pass' => 'a-new-password',
					)
				);
				break;

			case 'email_change':
				wp_update_user(
					array(
						'ID'         => $user_id,
						'user_email' => "{$role}-new@example.org",
					)
				);
				break;

			case 'application_password_created':
				wp_application_password_created_notification( $user_id, array( 'name' => 'My App' ) );
				break;
		}

		return tests_retrieve_phpmailer_instance()->mock_sent;
	}
}
