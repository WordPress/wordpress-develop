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
	 * @ticket 64550
	 *
	 * @dataProvider data_emoji_in_plugin_updates
	 *
	 * @covers ::sanitize_option
	 */
	public function test_emoji_in_plugin_updates( $updates ) {
		global $wpdb;

		// Create a deep copy.
		$expected = unserialize( serialize( $updates ) );

		if ( 'utf8mb4' !== $wpdb->get_col_charset( $wpdb->options, 'option_value' ) ) {
			// Iterate through all properties of all plugins and strip out any non-ASCII characters.
			foreach ( $expected->response as $plugin ) {
				$object_vars = get_object_vars( $plugin );
				foreach ( $plugin as $property_name => $property_value ) {
					if ( is_string( $property_value ) ) {
						$plugin->$property_name = preg_replace( '/[\x80-\xff]/', '', $property_value );
					}
				}
			}
		}

		$this->assertEquals( $expected, sanitize_option( '_site_transient_update_plugins', $updates ) );
	}

	public function data_emoji_in_plugin_updates() {
		return array(
			array(
				// This is the sort of plugin data you could expect to see from the wordpress.org plugin directory.
				(object) array(
					'last_checked' => 1234567890,
					'response'     => array(
						'classic-editor/classic-editor.php'   => (object) array(
							'id'               => 'w.org/plugins/classic-editor',
							'slug'             => 'classic-editor',
							'plugin'           => 'classic-editor/classic-editor.php',
							'new_version'      => '1.7.0',
							'url'              => 'https://wordpress.org/plugins/classic-editor/',
							'package'          => 'https://downloads.wordpress.org/plugin/classic-editor.1.7.0.zip',
							'icons'            => array(
								'2x' => 'https://ps.w.org/classic-editor/assets/icon-256x256.png?rev=1998671',
								'1x' => 'https://ps.w.org/classic-editor/assets/icon-128x128.png?rev=1998671',
							),
							'banners'          => array(
								'2x' => 'https://ps.w.org/classic-editor/assets/banner-1544x500.png?rev=1998671',
								'1x' => 'https://ps.w.org/classic-editor/assets/banner-772x250.png?rev=1998676',
							),
							'banners_rtl'      => array(),
							'requires'         => '4.9',
							'tested'           => '7.0.4',
							'requires_php'     => '5.2.4',
							'requires_plugins' => array(),
						),
						'classic-widgets/classic-widgets.php' => (object) array(
							'id'               => 'w.org/plugins/classic-widgets',
							'slug'             => 'classic-widgets',
							'plugin'           => 'classic-widgets/classic-widgets.php',
							'new_version'      => '0.3',
							'url'              => 'https://wordpress.org/plugins/classic-widgets/',
							'package'          => 'https://downloads.wordpress.org/plugin/classic-widgets.0.3.zip',
							'icons'            => array(
								'default' => 'https://s.w.org/plugins/geopattern-icon/classic-widgets.svg',
							),
							'banners'          => array(),
							'banners_rtl'      => array(),
							'requires'         => '4.9',
							'tested'           => '6.9.7',
							'requires_php'     => '5.6',
							'requires_plugins' => array(),
							'upgrade_notice'   => "\xf0\x9f\x98\x88 This plugin does not really have an upgrade notice, but if it did, it would be here.",
						),
					),
					'translations' => array(),
					'no_update'    => array(),
					'checked'      => array(
						'classic-editor/classic-editor.php'   => '1.6.7',
						'classic-widgets/classic-widgets.php' => '0.2',
					),
				),
			),

			array(
				/*
				 * This plugin data contains non-BMP Unicode data in several different places.
				 * You would probably never see this from the wordpress.org plugin directory.
				 * But you might see it for a plugin which gets its updates from elswehere.
				 */
				(object) array(
					'last_checked' => 1234567890,
					'response'     => array(
						'unicode-everywhere-plugin/unicode-everywhere-plugin.php' => (object) array(
							'id'               => 'w.org/plugins/unicode-everywhere-plugin',
							'slug'             => 'unicode-everywhere-plugin',
							'plugin'           => 'unicode-everywhere-plugin/unicode-everywhere-plugin.php',
							'new_version'      => '0.2',
							'url'              => "https://example.com/plugins\xf0\x9f\x94\x8c/unicode-everywhere-plugin/",
							'package'          => "https://example.com/plugins\xf0\x9f\x94\x8c/unicode-everywhere-plugin/unicode-everywhere-plugin.0.2.zip",
							'icons'            => array(),
							'banners'          => array(),
							'banners_rtl'      => array(),
							'requires'         => '4.9',
							'tested'           => "6.9.7 \xf0\x9f\x9a\x80",
							'requires_php'     => '5.6',
							'requires_plugins' => array(),
							'foobar'           => "You probably wouldn't see a property named 'foobar' in a response from wordpress.org, but a third-party plugin might include it. \xf0\x9f\x98\x80",
						),
					),
					'translations' => array(),
					'no_update'    => array(),
					'checked'      => array(
						'unicode-everywhere-plugin/unicode-everywhere-plugin.php' => '0.1',
					),
				),
			),
		);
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
