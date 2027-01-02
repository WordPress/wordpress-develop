<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-settings-ability.php';

/**
 * Tests for the core/settings-get ability shipped with the Abilities API.
 *
 * @covers wp_register_core_abilities
 * @covers _wp_register_initial_settings_for_abilities
 * @covers WP_Abilities_Settings
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreSettingsGetAbility extends WP_Abilities_Settings_UnitTestCase {

	/**
	 * Registers a non-core setting flagged for the Abilities API before the abilities register.
	 *
	 * @since 7.3.0
	 */
	protected static function register_test_settings(): void {
		// A non-core setting flagged for the Abilities API, to verify that any registered
		// setting (not just the core ones) is exposed by the ability.
		register_setting(
			'general',
			'core_settings_get_ability_test_option',
			array(
				'type'              => 'integer',
				'label'             => 'Custom Ability Setting',
				'description'       => 'A custom setting exposed through the Abilities API.',
				'show_in_abilities' => true,
				'default'           => 42,
			)
		);
	}

	/**
	 * Checks whether a setting is present in both ability schemas.
	 */
	private function assert_setting_exposure( string $name, bool $expected ): void {
		$get    = wp_get_ability( 'core/settings-get' )->get_output_schema()['properties'];
		$update = wp_get_ability( 'core/settings-update' )->get_input_schema()['properties']['data']['properties'];

		$this->assertSame( $expected, isset( $get[ $name ] ), 'Unexpected exposure in the read schema.' );
		$this->assertSame( $expected, isset( $update[ $name ] ), 'Unexpected exposure in the write schema.' );
	}

	/**
	 * REST exposes the setting in either order. The abilities only capture it when REST loads first.
	 *
	 * @ticket 67122
	 * @covers ::register_setting
	 * @dataProvider data_setting_registration_order
	 *
	 * @param bool $abilities_first Whether to register the abilities before REST initializes.
	 */
	public function test_setting_registration_order( bool $abilities_first ): void {
		global $wp_rest_server;

		$option = 'settings_registration_order';
		add_action(
			'rest_api_init',
			static function () use ( $option ) {
				register_setting(
					'general',
					$option,
					array(
						'show_in_rest'      => true,
						'show_in_abilities' => true,
					)
				);
			},
			20
		);

		if ( $abilities_first ) {
			$this->register_ability();
			$this->setExpectedIncorrectUsage( 'register_setting' );
		} else {
			// Remove the class fixtures so REST runs before either settings ability is registered.
			wp_unregister_ability( 'core/settings-get' );
			wp_unregister_ability( 'core/settings-update' );
		}

		$this->become_admin();
		$previous_server = $wp_rest_server;
		$wp_rest_server  = null;
		try {
			$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/settings' ) );
		} finally {
			$wp_rest_server = $previous_server;
		}

		if ( ! $abilities_first ) {
			$this->register_ability();
		}

		$this->assertArrayHasKey( $option, $response->get_data() );
		$this->assert_setting_exposure( $option, ! $abilities_first );
	}

	/**
	 * @return array[] Registration orders.
	 */
	public static function data_setting_registration_order(): array {
		return array(
			'REST first'      => array( false ),
			'abilities first' => array( true ),
		);
	}

	/**
	 * The filtered opt-in determines whether a missing setting triggers a notice.
	 *
	 * @ticket 67122
	 * @covers ::register_setting
	 * @expectedIncorrectUsage register_setting
	 */
	public function test_late_setting_uses_filtered_exposure(): void {
		$this->register_ability();
		add_filter(
			'register_setting_args',
			static function ( $args ) {
				$args['show_in_abilities'] = empty( $args['show_in_abilities'] );
				return $args;
			}
		);

		register_setting( 'general', 'filtered_out', array( 'show_in_abilities' => true ) );
		$this->assertArrayNotHasKey( 'register_setting', $this->caught_doing_it_wrong );

		register_setting( 'general', 'filtered_in', array( 'show_in_abilities' => false ) );
		$this->assertStringContainsString( 'filtered_in', $this->caught_doing_it_wrong['register_setting'] ?? '' );
	}

	/**
	 * Re-registering a captured option stays silent even after opting out or unregistering it.
	 *
	 * @ticket 67122
	 * @covers ::register_setting
	 * @dataProvider data_captured_setting_registered_again
	 *
	 * @param bool|array $exposure The show_in_abilities argument.
	 */
	public function test_captured_setting_registered_again( $exposure ): void {
		$option = 'settings_registered_again';
		$args   = array( 'show_in_abilities' => $exposure );
		register_setting( 'general', $option, $args );
		$this->register_ability();

		register_setting( 'general', $option, $args );
		register_setting( 'general', $option, array( 'show_in_abilities' => false ) );
		register_setting( 'general', $option, $args );
		unregister_setting( 'general', $option );
		register_setting( 'general', $option, $args );

		$this->assert_setting_exposure( $exposure['name'] ?? $option, true );
	}

	/**
	 * @return array[] Exposure arguments.
	 */
	public static function data_captured_setting_registered_again(): array {
		return array(
			'option name' => array( true ),
			'custom name' => array( array( 'name' => 'public_setting' ) ),
		);
	}

	/**
	 * Core can register blogname again for REST after another registration temporarily omits the opt-in.
	 *
	 * @ticket 67122
	 * @covers ::register_setting
	 */
	public function test_core_setting_registered_again_after_rest_only_registration(): void {
		$this->register_ability();
		register_setting( 'general', 'blogname', array( 'show_in_rest' => true ) );
		register_initial_settings();

		$this->become_admin();
		$data = array( 'title' => 'Updated title' );
		wp_get_ability( 'core/settings-update' )->execute( array( 'data' => $data ) );
		$read = wp_get_ability( 'core/settings-get' )->execute( array( 'fields' => array( 'title' ) ) );

		$this->assertSame( $data['title'], get_option( 'blogname' ) );
		$this->assertSame( $data, $read );
	}

	/**
	 * Only the first late opt-in for each missing option should warn.
	 *
	 * @ticket 67122
	 * @covers ::register_setting
	 * @expectedIncorrectUsage register_setting
	 */
	public function test_late_setting_warns_once_per_option(): void {
		$first  = 'settings_late_first';
		$second = 'settings_late_second';
		$args   = array( 'show_in_abilities' => true );

		register_setting( 'general', $first, array( 'show_in_abilities' => false ) );
		$this->register_ability();
		$this->register_ability(); // Rebuilding the schemas should not attach a second listener.

		$notices = new MockAction();
		add_action( 'doing_it_wrong_run', array( $notices, 'action' ), 10, 2 );

		register_setting( 'general', $first, $args );
		$this->assertSame( 1, $notices->get_call_count(), 'The first opt-in after capture should warn.' );
		register_setting( 'general', $first, $args );
		register_setting( 'general', $first, array( 'show_in_abilities' => false ) );
		register_setting( 'general', $first, $args );

		register_setting( 'general', $second, array( 'show_in_abilities' => array( 'name' => 'public_setting' ) ) );
		$this->assertSame( 2, $notices->get_call_count(), 'A different option should get its own notice.' );
		unregister_setting( 'general', $second );
		register_setting( 'general', $second, $args );

		$warnings = $notices->get_args();
		$this->assertCount( 2, $warnings );
		$this->assertStringContainsString( $first, $warnings[0][1] );
		$this->assertStringContainsString( $second, $warnings[1][1] );
	}

	/**
	 * Only the action after storage lets the abilities capture the setting being registered.
	 *
	 * @ticket 67122
	 * @covers ::register_setting
	 * @dataProvider data_setting_registration_hooks
	 *
	 * @param string $hook    Action that initializes the settings abilities.
	 * @param bool   $exposed Whether the setting should be captured.
	 */
	public function test_abilities_initialized_on_setting_hook( string $hook, bool $exposed ): void {
		$option = 'settings_registration_hook';
		add_action( $hook, fn() => $this->register_ability(), PHP_INT_MAX, 0 );
		if ( ! $exposed ) {
			$this->setExpectedIncorrectUsage( 'register_setting' );
		}

		register_setting( 'general', $option, array( 'show_in_abilities' => true ) );

		$this->assertArrayHasKey( $option, get_registered_settings() );
		$this->assert_setting_exposure( $option, $exposed );
	}

	/**
	 * @return array[] Registration hooks and expected exposure.
	 */
	public static function data_setting_registration_hooks(): array {
		return array(
			'before storage' => array( 'register_setting', false ),
			'after storage'  => array( 'wp_registered_setting', true ),
		);
	}

	/**
	 * Core settings are exposed even when the abilities registry initializes in a request
	 * where `rest_api_init` (which registers core's initial settings) has never fired.
	 *
	 * The class setup registers the ability with no settings registered up front, so this
	 * asserts that core registered its initial settings when abilities initialized.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_exposes_initial_settings_without_rest_api_init(): void {
		$ability = wp_get_ability( 'core/settings-get' );

		$this->assertArrayHasKey( 'title', $ability->get_output_schema()['properties'], 'The output schema should describe the site title, registered when abilities initialized.' );

		$this->become_admin();
		$result = $ability->execute( array( 'fields' => array( 'title' ) ) );

		$this->assertArrayHasKey( 'title', $result, 'The site title should be returned, registered when abilities initialized.' );
	}

	/**
	 * Tests that registering initial settings for abilities does not pollute $new_allowed_options.
	 *
	 * @ticket 64605
	 */
	public function test_register_preserves_new_allowed_options(): void {
		global $new_allowed_options;

		unset( $GLOBALS['wp_actions']['rest_api_init'] );

		// Simulate an existing custom setting already in $new_allowed_options.
		$new_allowed_options = array(
			'general' => array( 'my_custom_option' ),
		);

		_wp_register_initial_settings_for_abilities();

		// 'admin_email' must NOT be in $new_allowed_options['general'].
		$this->assertNotContains( 'admin_email', $new_allowed_options['general'], 'Registering the initial settings for abilities should not allow admin_email on the general options screen.' );
		// Prior allowed options must be preserved.
		$this->assertContains( 'my_custom_option', $new_allowed_options['general'], 'The options allowed before should still be allowed.' );
	}

	/**
	 * An empty snapshot registers neither ability and still warns about later opt-ins.
	 *
	 * @ticket 64605
	 * @ticket 67122
	 * @covers ::register_setting
	 * @expectedIncorrectUsage register_setting
	 */
	public function test_settings_abilities_are_not_registered_without_exposed_settings(): void {
		global $wp_registered_settings;

		$wp_registered_settings = array();
		$this->register_ability();
		register_setting( 'general', 'late_option', array( 'show_in_abilities' => true ) );

		$this->assertStringContainsString( 'late_option', $this->caught_doing_it_wrong['register_setting'] ?? '' );
		$this->assertFalse( wp_has_ability( 'core/settings-get' ) );
		$this->assertFalse( wp_has_ability( 'core/settings-update' ) );
	}

	/**
	 * The ability is registered in the `site` category and flagged read-only.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_ability_is_registered(): void {
		$ability = wp_get_ability( 'core/settings-get' );

		$this->assertInstanceOf( WP_Ability::class, $ability, 'The settings ability should be registered.' );
		$this->assertSame( 'core/settings-get', $ability->get_name(), 'The registered ability should use the expected name.' );
		$this->assertSame( 'Get Settings', $ability->get_label(), 'The settings ability should use a verb-first label.' );
		$this->assertSame( 'site', $ability->get_category(), 'The settings ability should use the site category.' );
		$this->assertTrue( $ability->get_meta_item( 'public', false ), 'The settings ability should be marked public.' );
		$this->assertTrue( $ability->get_meta_item( 'show_in_rest', false ), 'The settings ability should be exposed over REST.' );

		$annotations = $ability->get_meta_item( 'annotations', array() );
		$this->assertTrue( $annotations['readonly'], 'The settings ability should be marked read-only.' );
		$this->assertFalse( $annotations['destructive'], 'The settings ability should not be marked destructive.' );
	}

	/**
	 * Settings exposed with `show_in_abilities => true` use the same names as in the
	 * REST API settings endpoint.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_uses_rest_api_setting_names(): void {
		$properties = wp_get_ability( 'core/settings-get' )->get_output_schema()['properties'];

		foreach ( get_registered_settings() as $option_name => $args ) {
			if ( empty( $args['show_in_abilities'] ) || empty( $args['show_in_rest'] ) ) {
				continue;
			}

			$rest_name = is_array( $args['show_in_rest'] ) && ! empty( $args['show_in_rest']['name'] ) ? $args['show_in_rest']['name'] : $option_name;
			$this->assertArrayHasKey( $rest_name, $properties, "The {$option_name} setting should use its REST API name." );
		}
	}

	/**
	 * A setting exposed with `show_in_abilities => true` reuses its REST API name and schema,
	 * while an array is used instead of the REST API arguments.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_inherits_rest_api_exposure(): void {
		register_setting(
			'general',
			'core_settings_get_inherit_test_option',
			array(
				'show_in_rest'      => array(
					'name'   => 'inherited_name',
					'schema' => array( 'enum' => array( 'a', 'b' ) ),
				),
				'show_in_abilities' => true,
			)
		);
		register_setting(
			'general',
			'core_settings_get_override_test_option',
			array(
				'show_in_rest'      => array(
					'name' => 'rest_name',
				),
				'show_in_abilities' => array(
					'name' => 'ability_name',
				),
			)
		);

		$this->register_ability();
		$properties = wp_get_ability( 'core/settings-get' )->get_output_schema()['properties'];

		$this->assertSame( array( 'a', 'b' ), $properties['inherited_name']['enum'], 'A setting exposed with true should reuse its REST API schema.' );
		$this->assertArrayHasKey( 'ability_name', $properties, 'A setting exposed with an array should use the name from that array.' );
		$this->assertArrayNotHasKey( 'rest_name', $properties, 'A setting exposed with an array should not use its REST API name.' );
	}

	/**
	 * Only the last option with a given public name is captured. Re-registering the displaced option warns once.
	 *
	 * @ticket 64605
	 * @ticket 67122
	 * @covers ::register_setting
	 * @expectedIncorrectUsage WP_Abilities_Settings::get_exposed_settings
	 * @expectedIncorrectUsage register_setting
	 */
	public function test_core_settings_get_warns_about_a_duplicate_exposed_name(): void {
		$args = array( 'show_in_abilities' => array( 'name' => 'shared_name' ) );
		register_setting( 'general', 'displaced_option', $args );
		register_setting( 'general', 'winning_option', array( 'type' => 'integer' ) + $args );
		$this->register_ability();

		$notices = new MockAction();
		add_action( 'doing_it_wrong_run', array( $notices, 'action' ), 10, 2 );
		register_setting( 'general', 'displaced_option', $args );
		register_setting( 'general', 'displaced_option', $args );
		register_setting( 'general', 'winning_option', $args );

		$this->assertSame( 1, $notices->get_call_count() );
		$this->assertSame( 'The "displaced_option" setting is not included in the settings abilities for this request.', $notices->get_args()[0][1] );

		$get    = wp_get_ability( 'core/settings-get' )->get_output_schema()['properties'];
		$update = wp_get_ability( 'core/settings-update' )->get_input_schema()['properties']['data']['properties'];
		$this->assertSame( 'integer', $get['shared_name']['type'] );
		$this->assertSame( array( 'integer', 'null' ), $update['shared_name']['type'] );
	}

	/**
	 * The input schema exposes optional `group` and `fields` filters.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_input_schema_exposes_group_and_fields_filters(): void {
		$schema = wp_get_ability( 'core/settings-get' )->get_input_schema();

		$this->assertSame( 'object', $schema['type'], 'The settings ability input schema should describe an object.' );
		$this->assertSame( array(), $schema['default'], 'The input should default to empty, which returns every exposed setting.' );
		$this->assertArrayNotHasKey( 'oneOf', $schema, 'The input schema should not model exclusive modes.' );

		$this->assertContains( 'general', $schema['properties']['group']['enum'], 'The group enum should offer the general group.' );
		$this->assertContains( 'reading', $schema['properties']['group']['enum'], 'The group enum should offer the reading group.' );

		$this->assertContains( 'title', $schema['properties']['fields']['items']['enum'], 'The fields enum should offer the site title.' );
		$this->assertContains( 'posts_per_page', $schema['properties']['fields']['items']['enum'], 'The fields enum should offer posts_per_page.' );
		$this->assertContains( 'page_for_privacy_policy', $schema['properties']['fields']['items']['enum'], 'The fields enum should offer page_for_privacy_policy.' );
		$this->assertTrue( $schema['properties']['fields']['uniqueItems'], 'The fields option should reject duplicate names.' );
	}

	/**
	 * Without input the ability returns a flat map of correctly typed setting values.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_returns_flat_typed_values(): void {
		$this->become_admin();

		update_option( 'blogname', 'My Test Site' );
		update_option( 'posts_per_page', 7 );
		update_option( 'use_smilies', '1' );

		$result = wp_get_ability( 'core/settings-get' )->execute( array() );

		$this->assertIsArray( $result, 'The ability should return the settings.' );
		$this->assertSame( 'My Test Site', $result['title'], 'The site title should be returned as a string under its REST API name.' );
		$this->assertSame( 7, $result['posts_per_page'], 'An integer setting should be returned as an integer.' );
		$this->assertTrue( $result['use_smilies'], 'A boolean setting should be returned as a boolean.' );
	}

	/**
	 * The `group` filter narrows the response to a single settings group.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_filters_by_group(): void {
		$this->become_admin();

		$result = wp_get_ability( 'core/settings-get' )->execute( array( 'group' => 'reading' ) );

		$this->assertArrayHasKey( 'posts_per_page', $result, 'A setting of the requested group should be returned.' );
		$this->assertArrayNotHasKey( 'title', $result, 'A setting of another group should be left out.' );
	}

	/**
	 * The `fields` filter narrows the response to the requested setting names.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_filters_by_fields(): void {
		$this->become_admin();

		$result = wp_get_ability( 'core/settings-get' )->execute( array( 'fields' => array( 'title', 'posts_per_page' ) ) );

		$this->assertEqualSets( array( 'title', 'posts_per_page' ), array_keys( $result ), 'Only the requested settings should be returned.' );
	}

	/**
	 * Supplying both `group` and `fields` narrows the response to their intersection.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_combines_group_and_fields_filters(): void {
		$this->become_admin();

		// `title` is in the `general` group and `posts_per_page` in `reading`; only the
		// latter satisfies both filters.
		$result = wp_get_ability( 'core/settings-get' )->execute(
			array(
				'group'  => 'reading',
				'fields' => array( 'title', 'posts_per_page' ),
			)
		);

		$this->assertEqualSets( array( 'posts_per_page' ), array_keys( $result ), 'Only the requested setting of the requested group should be returned.' );
	}

	/**
	 * Input passed as an object is filtered like input passed as an array.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_filters_object_input(): void {
		$this->become_admin();

		$result = wp_get_ability( 'core/settings-get' )->execute( (object) array( 'group' => 'reading' ) );

		$this->assertArrayHasKey( 'posts_per_page', $result, 'A setting of the requested group should be returned for object input.' );
		$this->assertArrayNotHasKey( 'title', $result, 'A setting of another group should be left out for object input.' );
	}

	/**
	 * A `fields` list passed as a comma-separated string is filtered like a `fields` array.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_filters_fields_passed_as_a_string(): void {
		$this->become_admin();

		$result = wp_get_ability( 'core/settings-get' )->execute( array( 'fields' => 'title,posts_per_page' ) );

		$this->assertEqualSets( array( 'title', 'posts_per_page' ), array_keys( $result ), 'A comma-separated fields string should select the requested settings.' );
	}

	/**
	 * Users without `manage_options` cannot run the ability.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_requires_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$result = wp_get_ability( 'core/settings-get' )->execute( array() );

		$this->assertWPError( $result, 'A user without manage_options should be refused.' );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code(), 'The refusal should use the invalid permissions error.' );
	}

	/**
	 * A setting registered with `show_in_abilities` (for example by a plugin) is exposed by the ability.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_exposes_a_custom_registered_setting(): void {
		$ability = wp_get_ability( 'core/settings-get' );

		// Present in both the input `fields` enum and the output schema built at registration.
		$this->assertContains( 'core_settings_get_ability_test_option', $ability->get_input_schema()['properties']['fields']['items']['enum'], 'A custom setting should be offered in the fields enum.' );
		$this->assertArrayHasKey( 'core_settings_get_ability_test_option', $ability->get_output_schema()['properties'], 'A custom setting should be described in the output schema.' );

		// And returned, correctly typed, by execute.
		$this->become_admin();
		update_option( 'core_settings_get_ability_test_option', 7 );

		$result = $ability->execute( array( 'fields' => array( 'core_settings_get_ability_test_option' ) ) );

		$this->assertSame( array( 'core_settings_get_ability_test_option' => 7 ), $result, 'A custom setting should be returned with its typed value.' );
	}

	/**
	 * A setting shown in the REST API without `show_in_abilities` is not exposed.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_skips_a_setting_only_shown_in_rest(): void {
		$option = 'core_settings_get_ability_rest_only_test_option';

		register_setting(
			'general',
			$option,
			array(
				'show_in_rest' => true,
			)
		);

		$this->register_ability();

		$this->assertArrayNotHasKey( $option, wp_get_ability( 'core/settings-get' )->get_output_schema()['properties'], 'A setting only shown in the REST API should not be exposed.' );
	}

	/**
	 * A value that does not match its schema is left out instead of failing the whole call.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_drops_values_that_fail_their_schema(): void {
		$this->become_admin();

		// sanitize_option() only coerces '0' and '' to 'closed', so this out-of-enum value sticks.
		update_option( 'default_ping_status', 'not-a-valid-status' );

		$result = wp_get_ability( 'core/settings-get' )->execute( array() );

		$this->assertNotWPError( $result, 'One bad value must not fail the whole ability.' );
		$this->assertArrayHasKey( 'title', $result, 'The other settings should still be returned.' );
		$this->assertArrayNotHasKey( 'default_ping_status', $result, 'Only the bad value should be left out.' );
	}

	/**
	 * Stored values are validated against their schema before and after sanitizing, and left out
	 * when it rejects them.
	 *
	 * @ticket 64605
	 *
	 * @dataProvider data_stored_values
	 *
	 * @param string      $type     The setting type.
	 * @param mixed       $stored   The stored option value.
	 * @param string|null $expected The value as JSON, or null when it is left out.
	 * @param array       $schema   Optional. The `show_in_abilities` schema of the setting. Default empty array.
	 */
	public function test_core_settings_get_reads_stored_values( string $type, $stored, ?string $expected, array $schema = array() ): void {
		// A numeric name, which PHP turns into an integer array key, must still match `fields`.
		$option = '123';

		register_setting(
			'general',
			$option,
			array(
				'type'              => $type,
				'show_in_abilities' => array( 'schema' => $schema ),
			)
		);
		update_option( $option, $stored );

		$this->register_ability();
		$this->become_admin();

		$result = wp_get_ability( 'core/settings-get' )->execute( array( 'fields' => array( $option ) ) );

		$this->assertSame( $expected, isset( $result[ $option ] ) ? wp_json_encode( $result[ $option ] ) : null, 'The stored value should be read as expected, or left out.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: mixed, 2: string|null, 3?: array<string, mixed>}> Stored values, and the JSON they are read as.
	 */
	public static function data_stored_values(): array {
		return array(
			'"false" for a boolean'               => array( 'boolean', 'false', 'false' ),
			'an empty string for a boolean'       => array( 'boolean', '', 'false' ),
			'a stdClass for an object'            => array(
				'object',
				(object) array( 'a' => 1 ),
				'{"a":1}',
				array( 'properties' => array( 'a' => array( 'type' => 'integer' ) ) ),
			),
			'an undeclared property in an object' => array( 'object', array( 'a' => 1 ), null ),
			'an empty array for an object'        => array( 'object', array(), '{}' ),
			'a list with gaps for an array'       => array(
				'array',
				array(
					0 => 'a',
					2 => 'b',
				),
				'["a","b"]',
			),
			'a numeric string for an integer'     => array( 'integer', '7', '7' ),
			'a non-numeric string for an integer' => array( 'integer', 'abc', null ),
			'an email that sanitizing breaks'     => array( 'string', '%ab@x.co', null, array( 'format' => 'email' ) ),
		);
	}

	/**
	 * A setting that was never saved reads as its registered default, or is left out when it has
	 * none, as the settings endpoint answers null for it, instead of reading the false that
	 * get_option() returns as a value.
	 *
	 * @ticket 64605
	 *
	 * @dataProvider data_never_saved_settings
	 *
	 * @param array       $args     The setting registration arguments.
	 * @param string|null $expected The value as JSON, or null when it is left out.
	 */
	public function test_core_settings_get_reads_a_setting_that_was_never_saved( array $args, ?string $expected ): void {
		$option = 'core_settings_get_ability_never_saved_test_option';

		register_setting( 'general', $option, $args + array( 'show_in_abilities' => true ) );

		$this->register_ability();
		$this->become_admin();

		$result = wp_get_ability( 'core/settings-get' )->execute( array( 'fields' => array( $option ) ) );

		$this->assertSame( $expected, isset( $result[ $option ] ) ? wp_json_encode( $result[ $option ] ) : null, 'The setting should read as its registered default, or be left out.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}> Registration arguments, and the JSON the setting is read as.
	 */
	public static function data_never_saved_settings(): array {
		return array(
			'a boolean without a default'       => array( array( 'type' => 'boolean' ), null ),
			'an array without a default'        => array( array( 'type' => 'array' ), null ),
			'a boolean with a default of false' => array(
				array(
					'type'    => 'boolean',
					'default' => false,
				),
				'false',
			),
			'a default in the REST API schema'  => array(
				array(
					'type'         => 'string',
					'show_in_rest' => array(
						'schema' => array( 'default' => 'from-rest-schema' ),
					),
				),
				'"from-rest-schema"',
			),
			'a REST API schema default overriding the registered default' => array(
				array(
					'type'         => 'string',
					'default'      => 'registered',
					'show_in_rest' => array(
						'schema' => array( 'default' => 'from-rest-schema' ),
					),
				),
				'"from-rest-schema"',
			),
			'a default in the abilities schema' => array(
				array(
					'type'              => 'string',
					'show_in_abilities' => array(
						'schema' => array( 'default' => 'from-abilities-schema' ),
					),
				),
				'"from-abilities-schema"',
			),
		);
	}

	/**
	 * A setting that was never saved reads the same default through the ability as through
	 * the settings endpoint, including a default declared only in the REST API schema.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_matches_the_settings_endpoint_for_a_schema_default(): void {
		$option = 'core_settings_get_ability_schema_default_test_option';

		register_setting(
			'general',
			$option,
			array(
				'type'              => 'string',
				'show_in_rest'      => array(
					'schema' => array( 'default' => 'from-rest-schema' ),
				),
				'show_in_abilities' => true,
			)
		);

		$this->register_ability();
		$this->become_admin();

		$ability_result = wp_get_ability( 'core/settings-get' )->execute( array( 'fields' => array( $option ) ) );
		$rest_result    = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_data();

		$this->assertSame( 'from-rest-schema', $rest_result[ $option ] ?? null, 'The settings endpoint should read the REST API schema default.' );
		$this->assertSame( $rest_result[ $option ] ?? null, $ability_result[ $option ] ?? null, 'The ability should read the same default as the settings endpoint.' );
	}

	/**
	 * A core setting without a stored value reads as the value a new site gets.
	 *
	 * @ticket 66901
	 *
	 * @dataProvider data_core_settings_with_an_install_default
	 *
	 * @param string $option   The option name, which is also the exposed setting name.
	 * @param string $expected The value as JSON.
	 */
	public function test_core_settings_get_reads_the_install_default_of_a_setting_without_a_stored_value( string $option, string $expected ): void {
		delete_option( $option );
		$this->become_admin();

		$result = wp_get_ability( 'core/settings-get' )->execute( array( 'fields' => array( $option ) ) );

		$this->assertSame( $expected, isset( $result[ $option ] ) ? wp_json_encode( $result[ $option ] ) : null, 'The setting should read as its default.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string}> Option names, and the JSON the setting is read as.
	 */
	public static function data_core_settings_with_an_install_default(): array {
		return array(
			'date_format'            => array( 'date_format', '"F j, Y"' ),
			'time_format'            => array( 'time_format', '"g:i a"' ),
			'start_of_week'          => array( 'start_of_week', '1' ),
			'show_on_front'          => array( 'show_on_front', '"posts"' ),
			'default_ping_status'    => array( 'default_ping_status', '"open"' ),
			'default_comment_status' => array( 'default_comment_status', '"open"' ),
		);
	}

	/**
	 * A setting of a type the settings endpoint does not support is not exposed.
	 *
	 * @ticket 64605
	 */
	public function test_core_settings_get_skips_a_setting_with_an_unsupported_type(): void {
		$option = 'core_settings_get_ability_type_test_option';

		register_setting(
			'general',
			$option,
			array(
				'type'              => 'foo',
				'show_in_abilities' => true,
			)
		);
		update_option( $option, 'value' );

		$this->register_ability();
		$this->become_admin();

		$ability = wp_get_ability( 'core/settings-get' );

		$this->assertArrayNotHasKey( $option, $ability->get_output_schema()['properties'], 'A setting of an unsupported type should not be described in the output schema.' );
		$this->assertArrayNotHasKey( $option, $ability->execute( array() ), 'A setting of an unsupported type should not be returned.' );
	}

	/**
	 * A site without a timezone string reads as its manual UTC offset, the value of the timezone
	 * list that sets it. A timezone identifier is read as stored.
	 *
	 * @ticket 66902
	 *
	 * @since 7.3.0
	 *
	 * @dataProvider data_timezones
	 *
	 * @param string|null $timezone_string The stored timezone string, or null for no stored value.
	 * @param string|null $gmt_offset      The stored UTC offset, or null for no stored value.
	 * @param string      $expected        The expected timezone.
	 */
	public function test_core_settings_get_reads_the_timezone( ?string $timezone_string, ?string $gmt_offset, string $expected ): void {
		foreach ( array(
			'timezone_string' => $timezone_string,
			'gmt_offset'      => $gmt_offset,
		) as $option => $value ) {
			if ( null === $value ) {
				delete_option( $option );
			} else {
				update_option( $option, $value );
			}
		}
		$this->become_admin();

		$result = wp_get_ability( 'core/settings-get' )->execute( array( 'fields' => array( 'timezone' ) ) );

		$this->assertSame( array( 'timezone' => $expected ), $result );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string|null, 1: string|null, 2: string}> Stored timezone strings and UTC offsets, and the expected timezones.
	 */
	public static function data_timezones(): array {
		return array(
			'a positive offset'                 => array( '', '2', 'UTC+2' ),
			'a negative offset'                 => array( '', '-5.5', 'UTC-5.5' ),
			'an offset of 45 minutes'           => array( '', '5.75', 'UTC+5.75' ),
			'an offset of half an hour'         => array( '', '0.5', 'UTC+0.5' ),
			'a negative offset of half an hour' => array( '', '-0.5', 'UTC-0.5' ),
			'no offset'                         => array( '', '0', 'UTC+0' ),
			'an offset with a trailing zero'    => array( '', '5.50', 'UTC+5.5' ),
			'an empty offset'                   => array( '', '', 'UTC+0' ),
			'no stored offset'                  => array( '', null, 'UTC+0' ),
			'no stored timezone string'         => array( null, '3', 'UTC+3' ),
			'a timezone identifier'             => array( 'Europe/Lisbon', '5', 'Europe/Lisbon' ),
			'UTC'                               => array( 'UTC', '3', 'UTC' ),
		);
	}
}
