<?php
/**
 * Tests for the `admin_created_user_email()` function.
 *
 * @group user
 *
 * @covers ::admin_created_user_email
 */
class User_AdminCreatedUserEmail_Test extends WP_UnitTestCase {

	/**
	 * Set up before each test.
	 */
	public function set_up() {
		parent::set_up();

		$_REQUEST['role'] = 'editor';
	}

	/**
	 * Tear down after each test.
	 */
	public function tear_down() {
		unset( $_REQUEST['role'] );

		parent::tear_down();
	}

	/**
	 * Tests that the site title, site URL, and role name are kept as is
	 * when the returned text is used as a format string.
	 *
	 * @ticket 57032
	 *
	 * @dataProvider data_text_with_percent_signs
	 *
	 * @param string $site_title Site title.
	 * @param string $home_url   Site URL.
	 * @param string $role_name  Role name.
	 */
	public function test_percent_signs_are_preserved( string $site_title, string $home_url, string $role_name ): void {
		update_option( 'blogname', $site_title );
		add_filter(
			'home_url',
			static function () use ( $home_url ) {
				return $home_url;
			}
		);
		add_filter(
			'editable_roles',
			static function ( $roles ) use ( $role_name ) {
				$roles['editor']['name'] = $role_name;
				return $roles;
			}
		);

		$activation_url = 'http://example.org/wp-activate.php?key=abc123';
		$message        = sprintf( admin_created_user_email( '' ), $activation_url );

		$this->assertStringContainsString( "join '{$site_title}' at", $message, 'The site title should be unchanged.' );
		$this->assertStringContainsString( "{$home_url} with the role of {$role_name}.", $message, 'The site URL and role name should be unchanged.' );
		$this->assertStringEndsWith( $activation_url, $message, 'The activation URL should be at the end of the message.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ site_title: string, home_url: string, role_name: string }>
	 */
	public static function data_text_with_percent_signs(): array {
		return array(
			'no percent sign'                          => array(
				'site_title' => 'Brand name',
				'home_url'   => 'http://example.org',
				'role_name'  => 'Editor',
			),
			'title with a valid format specifier'      => array(
				'site_title' => 'Brand name - 100% organic',
				'home_url'   => 'http://example.org',
				'role_name'  => 'Editor',
			),
			'title with an unknown format specifier'   => array(
				'site_title' => '100% Cotton',
				'home_url'   => 'http://example.org',
				'role_name'  => 'Editor',
			),
			'title with two consecutive percent signs' => array(
				'site_title' => '100%% sure',
				'home_url'   => 'http://example.org',
				'role_name'  => 'Editor',
			),
			'percent-encoded site URL'                 => array(
				'site_title' => 'Brand name',
				'home_url'   => 'http://example.org/caf%C3%A9',
				'role_name'  => 'Editor',
			),
			'role name'                                => array(
				'site_title' => 'Brand name',
				'home_url'   => 'http://example.org',
				'role_name'  => '50% Editor',
			),
		);
	}

	/**
	 * Tests that the invitation is sent when the site title contains a percent sign.
	 *
	 * @ticket 57032
	 *
	 * @group ms-required
	 *
	 * @covers ::wpmu_signup_user_notification
	 */
	public function test_invitation_is_sent_when_site_title_contains_a_percent_sign(): void {
		update_option( 'blogname', 'Brand name - 100% organic' );
		add_filter( 'wpmu_signup_user_notification_email', 'admin_created_user_email' );
		reset_phpmailer_instance();

		wpmu_signup_user_notification( 'invited', 'invited@example.org', 'abc123' );

		$email = tests_retrieve_phpmailer_instance()->get_sent();

		$this->assertNotFalse( $email, 'The invitation should be sent.' );
		$this->assertStringContainsString( "join 'Brand name - 100% organic' at", $email->body, 'The site title should be unchanged.' );
		$this->assertStringContainsString( 'wp-activate.php?key=abc123', $email->body, 'The activation URL should be included.' );
	}
}
