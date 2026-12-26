<?php

/**
 * Tests for the validate callbacks of the settings that register_initial_settings() registers.
 *
 * @group option
 *
 * @covers ::register_initial_settings
 * @covers ::_wp_validate_timezone_string_setting
 * @covers ::_wp_validate_language_setting
 * @covers ::_wp_validate_default_post_format_setting
 * @covers ::_wp_validate_default_category_setting
 * @covers ::_wp_validate_page_setting
 */
class Tests_Option_RegisterInitialSettingsValidateCallbacks extends WP_UnitTestCase {

	/**
	 * IDs of the fixtures, keyed by kind.
	 *
	 * @var array<string, int>
	 */
	private static $ids = array();

	/**
	 * Backup of the `$wp_registered_settings` global.
	 *
	 * @var array|null
	 */
	private $registered_settings_backup;

	/**
	 * Backup of the `$new_allowed_options` global.
	 *
	 * @var array|null
	 */
	private $allowed_options_backup;

	/**
	 * Creates a page in each status, a post, a category and a tag.
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'trash', 'auto-draft' ) as $status ) {
			self::$ids[ "page_{$status}" ] = $factory->post->create(
				array(
					'post_type'   => 'page',
					'post_status' => $status,
				)
			);
		}

		self::$ids['page_future'] = $factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'future',
				'post_date'   => '2050-01-01 00:00:00',
			)
		);
		self::$ids['post']        = $factory->post->create();
		self::$ids['category']    = $factory->category->create();
		self::$ids['tag']         = $factory->tag->create();
	}

	/**
	 * Saves the registered settings.
	 */
	public function set_up() {
		global $wp_registered_settings, $new_allowed_options;

		parent::set_up();

		$this->registered_settings_backup = $wp_registered_settings;
		$this->allowed_options_backup     = $new_allowed_options;
	}

	/**
	 * Restores the registered settings.
	 */
	public function tear_down() {
		global $wp_registered_settings, $new_allowed_options;

		$wp_registered_settings = $this->registered_settings_backup;
		$new_allowed_options    = $this->allowed_options_backup;

		parent::tear_down();
	}

	/**
	 * Each setting with a value rule is registered with its validate callback.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 *
	 * @dataProvider data_validate_callbacks
	 *
	 * @param string $option   The option name.
	 * @param string $callback The expected validate callback.
	 */
	public function test_registers_the_validate_callback( string $option, string $callback ) {
		register_initial_settings();

		$this->assertSame( $callback, get_registered_settings()[ $option ]['validate_callback'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string}> Option names and their validate callbacks.
	 */
	public static function data_validate_callbacks(): array {
		return array(
			'timezone_string'            => array( 'timezone_string', '_wp_validate_timezone_string_setting' ),
			'WPLANG'                     => array( 'WPLANG', '_wp_validate_language_setting' ),
			'default_post_format'        => array( 'default_post_format', '_wp_validate_default_post_format_setting' ),
			'default_category'           => array( 'default_category', '_wp_validate_default_category_setting' ),
			'page_on_front'              => array( 'page_on_front', '_wp_validate_page_setting' ),
			'page_for_posts'             => array( 'page_for_posts', '_wp_validate_page_setting' ),
			'wp_page_for_privacy_policy' => array( 'wp_page_for_privacy_policy', '_wp_validate_page_setting' ),
		);
	}

	/**
	 * The other initial settings have no validate callback.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 */
	public function test_other_settings_have_no_validate_callback() {
		register_initial_settings();

		$with_callback = array_filter(
			get_registered_settings(),
			static function ( $args ) {
				return ! empty( $args['validate_callback'] );
			}
		);

		$this->assertSameSets( array_keys( self::data_validate_callbacks() ), array_keys( $with_callback ) );
	}

	/**
	 * Each validate callback accepts the values its setting can use.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 *
	 * @dataProvider data_usable_values
	 *
	 * @param string $option   The option name.
	 * @param mixed  $value    The value to check, or the key of a fixture whose ID is the value.
	 * @param bool   $is_fixture Whether the value is the key of a fixture.
	 */
	public function test_accepts_a_usable_value( string $option, $value, bool $is_fixture = false ) {
		if ( 'US/Pacific' === $value ) {
			$this->skipWithoutTimezone( $value );
		}

		$this->assertTrue( $this->validate( $option, $is_fixture ? self::$ids[ $value ] : $value ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: mixed, 2?: bool}> Option names and values they can use.
	 */
	public static function data_usable_values(): array {
		return array(
			'no timezone'                           => array( 'timezone_string', '' ),
			'a timezone'                            => array( 'timezone_string', 'Europe/Lisbon' ),
			'UTC as the timezone'                   => array( 'timezone_string', 'UTC' ),
			'a timezone under an old name'          => array( 'timezone_string', 'US/Pacific' ),
			'English'                               => array( 'WPLANG', '' ),
			'an installed language'                 => array( 'WPLANG', 'de_DE' ),
			'no default post format'                => array( 'default_post_format', '0' ),
			'an empty default post format'          => array( 'default_post_format', '' ),
			'a post format'                         => array( 'default_post_format', 'aside' ),
			'a category'                            => array( 'default_category', 'category', true ),
			'no front page'                         => array( 'page_on_front', 0 ),
			'a published front page'                => array( 'page_on_front', 'page_publish', true ),
			'no page for posts'                     => array( 'page_for_posts', 0 ),
			'a published page for posts'            => array( 'page_for_posts', 'page_publish', true ),
			'no privacy policy page'                => array( 'wp_page_for_privacy_policy', 0 ),
			'a published privacy policy page'       => array( 'wp_page_for_privacy_policy', 'page_publish', true ),
			'a draft privacy policy page'           => array( 'wp_page_for_privacy_policy', 'page_draft', true ),
			'a privacy policy page in another case' => array( 'WP_Page_For_Privacy_Policy', 'page_draft', true ),
		);
	}

	/**
	 * Each validate callback refuses the values its setting cannot use, with the error of its rule.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 *
	 * @dataProvider data_unusable_values
	 *
	 * @param string $option     The option name.
	 * @param mixed  $value      The value to check, or the key of a fixture whose ID is the value.
	 * @param string $code       The expected error code.
	 * @param bool   $is_fixture Whether the value is the key of a fixture.
	 */
	public function test_refuses_an_unusable_value( string $option, $value, string $code, bool $is_fixture = false ) {
		$result = $this->validate( $option, $is_fixture ? self::$ids[ $value ] : $value );

		$this->assertWPError( $result, 'The value should be refused.' );
		$this->assertSame( $code, $result->get_error_code(), 'The error should have the code of the rule.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: mixed, 2: string, 3?: bool}> Option names, values they cannot use, and error codes.
	 */
	public static function data_unusable_values(): array {
		return array(
			'an unknown timezone'                => array( 'timezone_string', 'Mars/Olympus', 'invalid_timezone' ),
			'a UTC offset as the timezone'       => array( 'timezone_string', 'UTC+2', 'invalid_timezone' ),
			'a language that is not installed'   => array( 'WPLANG', 'xx_XX', 'invalid_language' ),
			'en_US as the language'              => array( 'WPLANG', 'en_US', 'invalid_language' ),
			'an unknown post format'             => array( 'default_post_format', 'banana', 'invalid_post_format' ),
			'no default category'                => array( 'default_category', 0, 'invalid_term' ),
			'a negative default category'        => array( 'default_category', -1, 'invalid_term' ),
			'a default category as a string'     => array( 'default_category', 'category', 'invalid_term' ),
			'a tag as the default category'      => array( 'default_category', 'tag', 'invalid_term', true ),
			'a front page that does not exist'   => array( 'page_on_front', 999999, 'invalid_page' ),
			'a negative front page'              => array( 'page_on_front', -1, 'invalid_page' ),
			'a front page as a string'           => array( 'page_on_front', '0', 'invalid_page' ),
			'a post as the front page'           => array( 'page_on_front', 'post', 'invalid_page', true ),
			'a post as the privacy policy page'  => array( 'wp_page_for_privacy_policy', 'post', 'invalid_page', true ),
			'a draft front page'                 => array( 'page_on_front', 'page_draft', 'invalid_page', true ),
			'a draft page for posts'             => array( 'page_for_posts', 'page_draft', 'invalid_page', true ),
			'a pending front page'               => array( 'page_on_front', 'page_pending', 'invalid_page', true ),
			'a private front page'               => array( 'page_on_front', 'page_private', 'invalid_page', true ),
			'a scheduled page for posts'         => array( 'page_for_posts', 'page_future', 'invalid_page', true ),
			'a front page in the trash'          => array( 'page_on_front', 'page_trash', 'invalid_page', true ),
			'an auto-draft page for posts'       => array( 'page_for_posts', 'page_auto-draft', 'invalid_page', true ),
			'a pending privacy policy page'      => array( 'wp_page_for_privacy_policy', 'page_pending', 'invalid_page', true ),
			'a private privacy policy page'      => array( 'wp_page_for_privacy_policy', 'page_private', 'invalid_page', true ),
			'a scheduled privacy policy page'    => array( 'wp_page_for_privacy_policy', 'page_future', 'invalid_page', true ),
			'a privacy policy page in the trash' => array( 'wp_page_for_privacy_policy', 'page_trash', 'invalid_page', true ),
			'an auto-draft privacy policy page'  => array( 'wp_page_for_privacy_policy', 'page_auto-draft', 'invalid_page', true ),
			'a draft front page in another case' => array( 'Page_On_Front', 'page_draft', 'invalid_page', true ),
		);
	}

	/**
	 * The language error lists English and the installed languages, without naming the option.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 */
	public function test_language_error_lists_the_installed_languages() {
		$result = _wp_validate_language_setting( 'xx_XX' );

		$this->assertWPError( $result, 'The value should be refused.' );
		$this->assertSame(
			wp_sprintf( 'The language must be one of %l.', array_merge( array( 'en_US' ), get_available_languages() ) ),
			$result->get_error_message(),
			'The message should list English and the installed languages.'
		);
	}

	/**
	 * Calls the validate callback the option is registered with.
	 *
	 * @param string $option The option name, which may differ in case from the registered one.
	 * @param mixed  $value  The value to check.
	 * @return mixed The result of the callback.
	 */
	private function validate( string $option, $value ) {
		register_initial_settings();

		$registered = array_change_key_case( get_registered_settings() );

		return call_user_func( $registered[ strtolower( $option ) ]['validate_callback'], $value, $option );
	}
}
