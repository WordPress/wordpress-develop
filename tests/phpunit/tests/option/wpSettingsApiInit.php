<?php

/**
 * Tests for wp_settings_api_init().
 *
 * @group option
 *
 * @covers ::wp_settings_api_init
 */
class Tests_Option_WpSettingsApiInit extends WP_UnitTestCase {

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
	 * Starts every test with no registered settings or allowed options, and the Settings API not initialized.
	 */
	public function set_up() {
		global $wp_registered_settings, $new_allowed_options, $wp_actions;

		parent::set_up();

		$this->registered_settings_backup = $wp_registered_settings;
		$this->allowed_options_backup     = $new_allowed_options;
		$wp_registered_settings           = array();
		$new_allowed_options              = array();
		unset( $wp_actions['wp_settings_api_init'] );
	}

	/**
	 * Restores the registered settings and the allowed options.
	 */
	public function tear_down() {
		global $wp_registered_settings, $new_allowed_options;

		$wp_registered_settings = $this->registered_settings_backup;
		$new_allowed_options    = $this->allowed_options_backup;

		parent::tear_down();
	}

	/**
	 * The action fires once per request and registers the core settings.
	 *
	 * @ticket 67122
	 */
	public function test_fires_the_action_once_and_registers_core_settings() {
		$action = new MockAction();
		add_action( 'wp_settings_api_init', array( $action, 'action' ) );

		wp_settings_api_init();
		wp_settings_api_init();

		$this->assertSame( 1, $action->get_call_count(), 'The action should fire only once.' );
		$this->assertArrayHasKey( 'blogname', get_registered_settings(), 'Core settings should be registered.' );
	}

	/**
	 * The REST API initializes the Settings API.
	 *
	 * @ticket 67122
	 */
	public function test_rest_api_init_initializes_the_settings_api() {
		do_action( 'rest_api_init', rest_get_server() );

		$this->assertSame( 1, did_action( 'wp_settings_api_init' ) );
		$this->assertArrayHasKey( 'blogname', get_registered_settings() );
	}

	/**
	 * Admin screens initialize the Settings API, so settings forms can save the settings
	 * registered on the action.
	 *
	 * The settings form handler, `wp-admin/options.php`, only saves the options that were
	 * registered in the same request when it reads the allowed options.
	 *
	 * @ticket 67122
	 *
	 * @covers ::option_update_filter
	 */
	public function test_admin_init_initializes_the_settings_api_for_settings_forms() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		add_action(
			'wp_settings_api_init',
			static function () {
				register_setting( 'test_group', 'test_option' );
			}
		);

		// Run only what core attached to `admin_init`, as admin.php does before options.php saves.
		$priority = has_action( 'admin_init', 'wp_settings_api_init' );
		$this->assertSame( 10, $priority, 'Admin screens should initialize the Settings API.' );
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', 'wp_settings_api_init', $priority );
		do_action( 'admin_init' );

		$allowed_options = option_update_filter( array() );

		$this->assertSame( 1, did_action( 'wp_settings_api_init' ), 'The action should fire on admin_init.' );
		$this->assertSame( array( 'test_option' ), $allowed_options['test_group'] ?? null, 'The settings form should be allowed to save the setting.' );
		$this->assertArrayNotHasKey( 'general', $allowed_options, 'Core settings should not change what the core settings forms save.' );
	}

	/**
	 * Settings that other code registers while core registers its settings stay allowed on
	 * their own settings screens.
	 *
	 * @ticket 67122
	 *
	 * @covers ::register_initial_settings
	 * @covers ::option_update_filter
	 */
	public function test_settings_registered_during_core_registration_stay_allowed() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		add_filter(
			'register_setting_args',
			static function ( $args, $defaults, $group, $name ) {
				if ( 'blogname' === $name ) {
					register_setting( 'test_group', 'test_option' );
				}
				return $args;
			},
			10,
			4
		);

		wp_settings_api_init();
		$allowed_options = option_update_filter( array() );

		$this->assertSame( array( 'test_option' ), $allowed_options['test_group'] ?? null, 'The setting should stay allowed on its screen.' );
		$this->assertArrayNotHasKey( 'general', $allowed_options, 'Core settings should not change what the core settings forms save.' );
	}

	/**
	 * Saving a missing core setting through its form stores a value equal to its registered
	 * default, so the front end, which does not apply that default, reads the same value.
	 *
	 * @ticket 67122
	 *
	 * @covers ::update_option
	 */
	public function test_saving_a_missing_core_setting_equal_to_its_default_stores_it() {
		global $wpdb;

		delete_option( 'start_of_week' );
		wp_settings_api_init();

		$this->assertSame( 1, get_option( 'start_of_week' ), 'The registered default should apply.' );
		$this->assertTrue( update_option( 'start_of_week', '1' ), 'Saving the value should add the option.' );
		$this->assertSame( '1', $wpdb->get_var( "SELECT option_value FROM $wpdb->options WHERE option_name = 'start_of_week'" ), 'The value should be stored.' );
	}

	/**
	 * Settings registered on the action can be exposed to abilities without a notice.
	 *
	 * @ticket 67122
	 */
	public function test_settings_registered_on_the_action_need_no_notice() {
		add_action(
			'wp_settings_api_init',
			static function () {
				register_setting( 'test_group', 'test_option', array( 'show_in_abilities' => true ) );
			}
		);

		wp_settings_api_init();

		$this->assertArrayHasKey( 'test_option', get_registered_settings() );
	}

	/**
	 * Filters attached before the action fires apply to the core settings.
	 *
	 * @ticket 67122
	 */
	public function test_registration_filters_apply_to_core_settings() {
		add_filter(
			'register_setting_args',
			static function ( $args, $defaults, $group, $name ) {
				if ( 'blogname' === $name ) {
					$args['label'] = 'Filtered label';
				}
				return $args;
			},
			10,
			4
		);

		wp_settings_api_init();

		$this->assertSame( 'Filtered label', get_registered_settings()['blogname']['label'] );
	}

	/**
	 * The Settings API cannot initialize before `init`.
	 *
	 * @ticket 67122
	 *
	 * @expectedIncorrectUsage wp_settings_api_init
	 */
	public function test_does_not_initialize_before_init() {
		global $wp_actions;

		unset( $wp_actions['init'] );

		wp_settings_api_init();

		$this->assertSame( 0, did_action( 'wp_settings_api_init' ), 'The action should not fire.' );
		$this->assertSame( array(), get_registered_settings(), 'No setting should be registered.' );
	}
}
