<?php

/**
 * @group option
 */
class Tests_Option_Registration extends WP_UnitTestCase {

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
	 * A setting has no validate callback unless it is registered with one.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 *
	 * @covers ::register_setting
	 */
	public function test_register_without_validate_callback() {
		register_setting( 'test_group', 'test_no_validate_callback' );

		$this->assertNull( get_registered_settings()['test_no_validate_callback']['validate_callback'] );
	}

	/**
	 * The validate callback is kept with the registered setting, and saving the option does not call it.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 *
	 * @covers ::register_setting
	 * @covers ::get_registered_settings
	 */
	public function test_register_with_validate_callback() {
		$calls    = 0;
		$callback = static function () use ( &$calls ) {
			++$calls;
			return new WP_Error( 'test_invalid', 'Invalid.' );
		};

		register_setting(
			'test_group',
			'test_validate_callback',
			array(
				'validate_callback' => $callback,
			)
		);
		update_option( 'test_validate_callback', 'value' );

		$this->assertSame( $callback, get_registered_settings()['test_validate_callback']['validate_callback'], 'The callback should be kept with the setting.' );
		$this->assertSame( 'value', get_option( 'test_validate_callback' ), 'update_option() should save the value.' );
		$this->assertSame( 0, $calls, 'update_option() should not call the callback.' );
	}

	/**
	 * Registering a setting again without a validate callback keeps the callback it was registered with.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 *
	 * @covers ::register_setting
	 */
	public function test_register_again_without_validate_callback_keeps_it() {
		register_setting( 'test_group', 'test_validate_callback_kept', array( 'validate_callback' => '__return_true' ) );
		register_setting( 'test_group', 'test_validate_callback_kept', array( 'type' => 'integer' ) );

		$registered = get_registered_settings()['test_validate_callback_kept'];

		$this->assertSame( '__return_true', $registered['validate_callback'], 'The callback should be kept.' );
		$this->assertSame( 'integer', $registered['type'], 'The other arguments should be replaced.' );
	}

	/**
	 * Registering a setting again with a validate callback replaces the callback it was registered with.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 *
	 * @covers ::register_setting
	 */
	public function test_register_again_with_validate_callback_replaces_it() {
		register_setting( 'test_group', 'test_validate_callback_replaced', array( 'validate_callback' => '__return_true' ) );
		register_setting( 'test_group', 'test_validate_callback_replaced', array( 'validate_callback' => '__return_false' ) );

		$this->assertSame( '__return_false', get_registered_settings()['test_validate_callback_replaced']['validate_callback'] );
	}

	/**
	 * Registering a setting with a validate callback that cannot be called triggers a notice, and
	 * the callback is kept, so that the setting does not accept every value.
	 *
	 * @ticket 66900
	 *
	 * @covers ::register_setting
	 *
	 * @expectedIncorrectUsage register_setting
	 */
	public function test_register_with_a_validate_callback_that_cannot_be_called() {
		register_setting( 'test_group', 'test_validate_callback_missing', array( 'validate_callback' => 'test_missing_function' ) );

		$this->assertSame( 'test_missing_function', get_registered_settings()['test_validate_callback_missing']['validate_callback'] );
	}

	/**
	 * A setting registered again after it was unregistered has no validate callback unless it is given one.
	 *
	 * @ticket 64616
	 * @ticket 66900
	 *
	 * @covers ::register_setting
	 * @covers ::unregister_setting
	 */
	public function test_register_after_unregister_has_no_validate_callback() {
		register_setting( 'test_group', 'test_validate_callback_unregistered', array( 'validate_callback' => '__return_true' ) );
		unregister_setting( 'test_group', 'test_validate_callback_unregistered' );
		register_setting( 'test_group', 'test_validate_callback_unregistered' );

		$this->assertNull( get_registered_settings()['test_validate_callback_unregistered']['validate_callback'] );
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
