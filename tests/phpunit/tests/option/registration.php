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
	 *
	 * @covers ::register_setting
	 */
	public function test_register_without_validate_callback() {
		register_setting( 'test_group', 'test_option' );

		$this->assertNull( get_registered_settings()['test_option']['validate_callback'] );
	}

	/**
	 * The validate callback is kept with the registered setting, and saving the option does not call it.
	 *
	 * @ticket 64616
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
			'test_option',
			array(
				'validate_callback' => $callback,
			)
		);
		update_option( 'test_option', 'value' );

		$this->assertSame( $callback, get_registered_settings()['test_option']['validate_callback'], 'The callback should be kept with the setting.' );
		$this->assertSame( 'value', get_option( 'test_option' ), 'update_option() should save the value.' );
		$this->assertSame( 0, $calls, 'update_option() should not call the callback.' );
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
