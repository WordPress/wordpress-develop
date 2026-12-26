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
	 * Tests that empty discussion settings, such as the null an unchecked checkbox submits, are sanitized to 'closed'.
	 *
	 * @ticket 66766
	 *
	 * @covers ::sanitize_option
	 *
	 * @dataProvider data_sanitize_option_discussion_status
	 *
	 * @param non-falsy-string $option_name Option name.
	 * @param mixed            $value       Value to sanitize.
	 * @param non-falsy-string $expected    Expected sanitized value.
	 */
	public function test_sanitize_option_discussion_status( string $option_name, $value, string $expected ) {
		$this->assertSame( $expected, sanitize_option( $option_name, $value ) );
	}

	/**
	 * Data provider for test_sanitize_option_discussion_status().
	 *
	 * @return array<non-falsy-string, array{ non-falsy-string, mixed, non-falsy-string }>
	 */
	public static function data_sanitize_option_discussion_status(): array {
		$values = array(
			'null'         => array( null, 'closed' ),
			'false'        => array( false, 'closed' ),
			'int 0'        => array( 0, 'closed' ),
			'string 0'     => array( '0', 'closed' ),
			'empty string' => array( '', 'closed' ),
			'empty array'  => array( array(), 'closed' ),
			'open'         => array( 'open', 'open' ),
			'closed'       => array( 'closed', 'closed' ),
		);

		$data = array();
		foreach ( array( 'default_comment_status', 'default_ping_status' ) as $option_name ) {
			foreach ( $values as $label => list( $value, $expected ) ) {
				$data[ "{$option_name}: {$label}" ] = array( $option_name, $value, $expected );
			}
		}

		return $data;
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
