<?php

/**
 * @group option
 */
class Tests_Option_SanitizeOption extends WP_UnitTestCase {

	/**
	 * @dataProvider data_sanitize_option
	 *
	 * @covers ::sanitize_option
	 */
	public function test_sanitize_option( $option_name, $sanitized, $original ) {
		$this->assertSame( $sanitized, sanitize_option( $option_name, $original ) );
	}
	/**
	 * Data provider to test all of the sanitize_option() case
	 *
	 * Inner array params: $option_name, $sanitized, $original
	 *
	 * @return array
	 */
	public static function data_sanitize_option() {
		return array(
			array( 'admin_email', 'mail@example.com', 'mail@example.com' ),
			array( 'admin_email', get_option( 'admin_email' ), 'invalid' ),
			array( 'page_on_front', 0, 0 ),
			array( 'page_on_front', 10, '-10' ),
			array( 'posts_per_page', 10, 10 ),
			array( 'posts_per_page', -1, -1 ),
			array( 'posts_per_page', 2, -2 ),
			array( 'posts_per_page', 1, 'ten' ),
			array( 'default_ping_status', 'open', 'open' ),
			array( 'default_ping_status', 'closed', '' ),
			array( 'blogname', 'My Site', 'My Site' ),
			array( 'blogname', '&lt;i&gt;My Site&lt;/i&gt;', '<i>My Site</i>' ),
			array( 'blog_charset', 'UTF-8', 'UTF-8' ),
			array( 'blog_charset', 'charset', '">charset<"' ),
			array( 'blog_charset', '', null ),
			array( 'blog_public', 1, null ),
			array( 'blog_public', 1, '1' ),
			array( 'blog_public', -2, '-2' ),
			array( 'date_format', 'F j, Y', 'F j, Y' ),
			array( 'date_format', 'F j, Y', 'F j, <strong>Y</strong>' ),
			array( 'ping_sites', 'http://rpc.pingomatic.com/', 'http://rpc.pingomatic.com/' ),
			array( 'ping_sites', 'https://rpc.pingomatic.com/', 'https://rpc.pingomatic.com/' ),
			array( 'ping_sites', "http://www.example.com\nhttp://example.org", "www.example.com \n\texample.org\n\n" ),
			array( 'gmt_offset', '0', 0 ),
			array( 'gmt_offset', '1.5', '1.5' ),
			array( 'gmt_offset', '', null ),
			array( 'siteurl', 'http://example.org', 'http://example.org' ),
			array( 'siteurl', 'http://example.org/subdir', 'http://example.org/subdir' ),
			array( 'siteurl', get_option( 'siteurl' ), '' ),
			array( 'home', 'http://example.org', 'http://example.org' ),
			array( 'home', 'https://example.org', 'https://example.org' ),
			array( 'home', 'http://localhost:8000', 'http://localhost:8000' ),
			array( 'home', get_option( 'home' ), '' ),
			array( 'WPLANG', 0, 0 ),
			array( 'WPLANG', '', '' ),
			array(
				'illegal_names',
				array( 'www', 'web', 'root', 'admin', 'main', 'invite', 'administrator', 'files' ),
				array( 'www', 'web', 'root', 'admin', 'main', 'invite', 'administrator', 'files' ),
			),
			array(
				'illegal_names',
				array( 'www', 'web', 'root', 'admin', 'main', 'invite', 'administrator', 'files' ),
				'www     web root admin main invite administrator files',
			),
			array(
				'banned_email_domains',
				array( 'mail.com', 'gmail.com' ),
				array( 'mail.com', 'gmail.com' ),
			),
			array(
				'banned_email_domains',
				array( 'mail.com' ),
				"mail.com\ngmail,com",
			),
			array( 'timezone_string', 0, 0 ),
			array( 'timezone_string', 'Europe/London', 'Europe/London' ),
			array( 'timezone_string', get_option( 'timezone_string' ), 'invalid' ),
			array( 'permalink_structure', '', '' ),
			array( 'permalink_structure', '/%year%/%20%postname%', '/%year%/ %postname%' ),
			array( 'default_role', 'subscriber', 'subscriber' ),
			array( 'default_role', 'subscriber', 'invalid' ),
			array( 'default_role', 'editor', 'editor' ),
			array( 'moderation_keys', 'string of words', 'string of words' ),
			array( 'moderation_keys', "one\ntwo three", "one\none\ntwo three" ),
		);
	}

	/**
	 * Ensures that a deprecated timezone string is accepted as valid.
	 *
	 * @ticket 56468
	 *
	 * @covers ::sanitize_option
	 */
	public function test_sanitize_option_should_accept_deprecated_timezone_string() {
		$this->skipWithoutTimezone( 'America/Buenos_Aires' );

		$this->assertSame( 'America/Buenos_Aires', sanitize_option( 'timezone_string', 'America/Buenos_Aires' ) );
	}

	/**
	 * Tests that options missing from a settings form submission, which reach
	 * sanitize_option() as null, are sanitized without passing null to string
	 * functions.
	 *
	 * @ticket 67228
	 *
	 * @dataProvider data_sanitize_option_null_value
	 *
	 * @covers ::sanitize_option
	 *
	 * @param string $option The option name.
	 * @param mixed  $expected The expected sanitized value, or true to expect the stored value.
	 */
	public function test_sanitize_option_should_handle_null_value( $option, $expected ) {
		if ( true === $expected ) {
			$expected = get_option( $option );
		}

		$this->assertSame( $expected, sanitize_option( $option, null ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_sanitize_option_null_value() {
		return array(
			'admin_email'      => array( 'admin_email', true ),
			'new_admin_email'  => array( 'new_admin_email', true ),
			'siteurl'          => array( 'siteurl', true ),
			'home'             => array( 'home', true ),
			'date_format'      => array( 'date_format', '' ),
			'time_format'      => array( 'time_format', '' ),
			'mailserver_url'   => array( 'mailserver_url', '' ),
			'mailserver_login' => array( 'mailserver_login', '' ),
			'mailserver_pass'  => array( 'mailserver_pass', '' ),
			'moderation_keys'  => array( 'moderation_keys', '' ),
			'disallowed_keys'  => array( 'disallowed_keys', '' ),
			'default_role'     => array( 'default_role', 'subscriber' ),
		);
	}

	/**
	 * @dataProvider data_sanitize_option_upload_path
	 *
	 * @covers ::sanitize_option
	 */
	public function test_sanitize_option_upload_path( $provided, $expected ) {
		$this->assertSame( $expected, sanitize_option( 'upload_path', $provided ) );
	}

	public static function data_sanitize_option_upload_path() {
		return array(
			array( '<a href="http://www.example.com">Link</a>', 'Link' ),
			array( '<scr' . 'ipt>url</scr' . 'ipt>', 'url' ),
			array( '/path/to/things', '/path/to/things' ),
			array( '\path\to\things', '\path\to\things' ),
		);
	}

	/**
	 * @ticket 36122
	 *
	 * @covers ::sanitize_option
	 */
	public function test_emoji_in_blogname_and_description() {
		global $wpdb;

		$value = "whee\xf0\x9f\x98\x88";

		if ( 'utf8mb4' === $wpdb->get_col_charset( $wpdb->options, 'option_value' ) ) {
			$expected = $value;
		} else {
			$expected = 'whee&#x1f608;';
		}

		$this->assertSame( $expected, sanitize_option( 'blogname', $value ) );
		$this->assertSame( $expected, sanitize_option( 'blogdescription', $value ) );
	}

	/**
	 * @dataProvider data_sanitize_option_permalink_structure
	 *
	 * @covers ::sanitize_option
	 * @covers ::get_settings_errors
	 */
	public function test_sanitize_option_permalink_structure( $provided, $expected, $valid ) {
		global $wp_settings_errors;

		$known_structure = WP_TESTS_DEFAULT_PERMALINK_STRUCTURE;
		update_option( 'permalink_structure', $known_structure );

		if ( false === $expected ) {
			$expected = $known_structure;
		}

		$old_wp_settings_errors = (array) $wp_settings_errors;

		$actual = sanitize_option( 'permalink_structure', $provided );
		$errors = get_settings_errors( 'permalink_structure' );

		// Clear errors.
		$wp_settings_errors = $old_wp_settings_errors;

		if ( $valid ) {
			$this->assertEmpty( $errors );
		} else {
			$this->assertNotEmpty( $errors );
			$this->assertSame( 'invalid_permalink_structure', $errors[0]['code'] );
		}

		$this->assertSame( $expected, $actual );
	}

	public static function data_sanitize_option_permalink_structure() {
		return array(
			array( '', '', true ),
			array( '%postname', false, false ),
			array( '%/%', false, false ),
			array( '%%%', false, false ),
			array( '%a%', '%a%', true ),
			array( '%postname%', '%postname%', true ),
			array( '/%postname%/', '/%postname%/', true ),
			array( '/%year%/%monthnum%/%day%/%postname%/', '/%year%/%monthnum%/%day%/%postname%/', true ),
			array( '/%year/%postname%/', '/%year/%postname%/', true ),
			array( new WP_Error( 'wpdb_get_table_charset_failure' ), false, false ), // @ticket 53986
		);
	}
}
