<?php

/**
 * @group option
 */
class Tests_Option_Registration extends WP_UnitTestCase {

	/**
	 * Settings exposed to abilities must be registered on `wp_settings_api_init`, or on `init` or earlier.
	 *
	 * Later registrations must warn developers because abilities may already have read the
	 * settings, or read them on other requests. Settings not exposed to abilities have no
	 * such restriction.
	 *
	 * @ticket 67122
	 * @covers ::register_setting
	 * @dataProvider data_ability_setting_registration_timing
	 *
	 * @param bool       $init_fired     Whether `init` has fired.
	 * @param string     $current_action The action running during the registration, or an empty string.
	 * @param bool       $settings_ready Whether the Settings API has initialized.
	 * @param bool|array $exposure       The show_in_abilities argument.
	 * @param bool       $expect_notice  Whether an incorrect usage notice is expected.
	 */
	public function test_ability_setting_registration_timing( $init_fired, $current_action, $settings_ready, $exposure, $expect_notice ) {
		global $wp_actions, $wp_current_filter;

		if ( $expect_notice ) {
			$this->setExpectedIncorrectUsage( 'register_setting' );
		}

		unset( $wp_actions['init'], $wp_actions['wp_settings_api_init'] );
		if ( $init_fired ) {
			$wp_actions['init'] = 1;
		}
		if ( $settings_ready ) {
			$wp_actions['wp_settings_api_init'] = 1;
		}
		if ( $current_action ) {
			$wp_current_filter[] = $current_action;
		}

		register_setting( 'test_group', 'test_option', array( 'show_in_abilities' => $exposure ) );

		// The notice must not prevent other code from using the setting.
		$this->assertSame( $exposure, get_registered_settings()['test_option']['show_in_abilities'] );

		unregister_setting( 'test_group', 'test_option' );
	}

	/**
	 * Provides registration times and exposure options covered by the notice.
	 *
	 * @return array[] Whether `init` fired, the running action, whether the Settings API initialized,
	 *                 the exposure, and whether a notice is expected.
	 */
	public static function data_ability_setting_registration_timing() {
		return array(
			'before init'                               => array( false, '', false, true, false ),
			'during init'                               => array( true, 'init', false, true, false ),
			'on wp_settings_api_init'                   => array( true, 'wp_settings_api_init', true, true, false ),
			'after init, Settings API not initialized'  => array( true, 'admin_init', false, true, true ),
			'after the Settings API initialized'        => array( true, 'rest_api_init', true, true, true ),
			'during init, after the Settings API'       => array( true, 'init', true, true, true ),
			'custom public name after the Settings API' => array( true, '', true, array( 'name' => 'public_name' ), true ),
			'not exposed after the Settings API'        => array( true, 'rest_api_init', true, false, false ),
		);
	}

	/**
	 * The late-registration notice must use the exposure value set by filters.
	 *
	 * Filters can enable or disable exposure, regardless of the original arguments.
	 *
	 * @ticket 67122
	 * @covers ::register_setting
	 * @dataProvider data_filtered_ability_exposure
	 *
	 * @param bool $exposed Whether the filter exposes the setting to abilities.
	 */
	public function test_late_registration_checks_filtered_exposure( $exposed ) {
		// The test bootstrap has already completed init.
		if ( $exposed ) {
			$this->setExpectedIncorrectUsage( 'register_setting' );
		}
		$filter = static function ( $args ) use ( $exposed ) {
			$args['show_in_abilities'] = $exposed;
			return $args;
		};

		add_filter( 'register_setting_args', $filter );
		try {
			register_setting( 'test_group', 'test_option', array( 'show_in_abilities' => ! $exposed ) );

			$this->assertSame( $exposed, get_registered_settings()['test_option']['show_in_abilities'] );
		} finally {
			remove_filter( 'register_setting_args', $filter );
			unregister_setting( 'test_group', 'test_option' );
		}
	}

	/**
	 * Provides filters that enable or disable exposure to abilities.
	 *
	 * @return array Exposure values set by the filter.
	 */
	public static function data_filtered_ability_exposure() {
		return array(
			'filter enables exposure'  => array( true ),
			'filter disables exposure' => array( false ),
		);
	}

	/**
	 * @covers ::register_setting
	 */
	public function test_register() {
		register_setting( 'test_group', 'test_option' );

		$registered = get_registered_settings();
		$this->assertArrayHasKey( 'test_option', $registered );

		$args = $registered['test_option'];
		$this->assertSame( 'test_group', $args['group'] );

		// Check defaults.
		$this->assertSame( 'string', $args['type'] );
		$this->assertFalse( $args['show_in_rest'] );
		$this->assertFalse( $args['show_in_abilities'] );
		$this->assertSame( '', $args['description'] );
	}

	/**
	 * @covers ::register_setting
	 * @covers ::apply_filters
	 */
	public function test_register_with_callback() {
		register_setting( 'test_group', 'test_option', array( $this, 'filter_registered_setting' ) );

		$filtered = apply_filters( 'sanitize_option_test_option', 'smart', 'test_option', 'smart' );
		$this->assertSame( 'S-M-R-T', $filtered );
	}

	/**
	 * @covers ::register_setting
	 * @covers WP_REST_Settings_Controller
	 * @covers ::apply_filters
	 */
	public function test_register_with_array() {
		register_setting(
			'test_group',
			'test_option',
			array(
				'sanitize_callback' => array( $this, 'filter_registered_setting' ),
			)
		);

		$filtered = apply_filters( 'sanitize_option_test_option', 'smart', 'test_option', 'smart' );
		$this->assertSame( 'S-M-R-T', $filtered );
	}

	public function filter_registered_setting() {
		return 'S-M-R-T';
	}

	/**
	 * @ticket 38176
	 *
	 * @covers ::register_setting
	 */
	public function test_register_with_default() {
		register_setting(
			'test_group',
			'test_default',
			array(
				'default' => 'Got that Viper with them rally stripes',
			)
		);

		$this->assertSame( 'Got that Viper with them rally stripes', get_option( 'test_default' ) );
	}

	/**
	 * @ticket 38176
	 *
	 * @covers ::register_setting
	 */
	public function test_register_with_default_override() {
		register_setting(
			'test_group',
			'test_default',
			array(
				'default' => 'Got that Viper with them rally stripes',
			)
		);

		// This set of tests/references (and a previous version) are in support of Viper007Bond.
		// His Viper doesn't have rally stripes, but for the sake of the Big Tymers, we'll go with it.
		$this->assertSame( 'We the #1 Stunnas', get_option( 'test_default', 'We the #1 Stunnas' ) );
	}

	/**
	 * @ticket 38930
	 *
	 * @covers ::register_setting
	 * @covers ::add_option
	 * @covers ::get_option
	 */
	public function test_add_option_with_no_options_cache() {
		register_setting(
			'test_group',
			'test_default',
			array(
				'default' => 'My Default :)',
			)
		);
		wp_cache_delete( 'notoptions', 'options' );
		$this->assertTrue( add_option( 'test_default', 'hello' ) );
		$this->assertSame( 'hello', get_option( 'test_default' ) );
	}

	/**
	 * @expectedDeprecated register_setting
	 *
	 * @covers ::register_setting
	 */
	public function test_register_deprecated_group_misc() {
		register_setting( 'misc', 'test_option' );
	}

	/**
	 * @expectedDeprecated register_setting
	 *
	 * @covers ::register_setting
	 */
	public function test_register_deprecated_group_privacy() {
		register_setting( 'privacy', 'test_option' );
	}

	/**
	 * @ticket 43207
	 *
	 * @covers ::register_setting
	 * @covers ::unregister_setting
	 */
	public function test_unregister_setting_removes_default() {
		register_setting(
			'test_group',
			'test_default',
			array(
				'default' => 'Got that Viper with them rally stripes',
			)
		);

		unregister_setting( 'test_group', 'test_default' );

		$this->assertFalse( has_filter( 'default_option_test_default', 'filter_default_option' ) );
	}

	/**
	 * Ensures that unregister_setting() does not throw a notice or warning for unknown settings.
	 *
	 * @ticket 57674
	 *
	 * @covers ::unregister_setting
	 */
	public function test_unregister_invalid_setting_does_not_throw_notice_or_warning() {
		$setting = uniqid();
		unregister_setting( $setting, $setting );
		$this->assertFalse( has_filter( 'default_option_' . $setting, 'filter_default_option' ) );
	}
}
