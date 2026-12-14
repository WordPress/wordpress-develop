<?php

declare( strict_types=1 );

/**
 * Tests for the core abilities shipped with the Abilities API.
 *
 * @covers wp_register_core_ability_categories
 * @covers wp_register_core_abilities
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreAbilities extends WP_UnitTestCase {

	/**
	 * Set up before the class.
	 *
	 * @since 6.9.0
	 */
	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		global $wp_current_filter;

		// Ensure core abilities and categories are registered for these tests.
		// Pop in finally so a setup exception cannot leave the simulated action on the stack.
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		try {
			wp_register_core_ability_categories();
		} finally {
			array_pop( $wp_current_filter );
		}

		$wp_current_filter[] = 'wp_abilities_api_init';
		try {
			wp_register_core_abilities();
		} finally {
			array_pop( $wp_current_filter );
		}
	}

	/**
	 * Tear down after the class.
	 *
	 * @since 6.9.0
	 */
	public static function tear_down_after_class(): void {
		// Remove the core abilities and their categories.
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $ability_category ) {
			wp_unregister_ability_category( $ability_category->get_slug() );
		}

		parent::tear_down_after_class();
	}

	/**
	 * Tests that core does not register an uncategorized fallback category.
	 *
	 * @ticket 65569
	 */
	public function test_uncategorized_category_is_not_registered(): void {
		$this->assertFalse( wp_has_ability_category( 'uncategorized' ) );
	}

	/**
	 * Tests that the `core/get-site-info` ability is registered with the expected schema.
	 * @ticket 64146
	 */
	public function test_core_get_site_info_ability_is_registered(): void {
		$ability = wp_get_ability( 'core/get-site-info' );

		$this->assertInstanceOf( WP_Ability::class, $ability );
		$this->assertTrue( $ability->get_meta_item( 'public', false ) );
		$this->assertTrue( $ability->get_meta_item( 'show_in_rest', false ) );

		$input_schema  = $ability->get_input_schema();
		$output_schema = $ability->get_output_schema();

		$this->assertSame( 'object', $input_schema['type'] );
		$this->assertArrayHasKey( 'default', $input_schema );
		$this->assertSame( array(), $input_schema['default'] );

		$this->assertArrayHasKey( 'fields', $input_schema['properties'] );
		$this->assertSame( 'array', $input_schema['properties']['fields']['type'] );

		$expected_fields = array( 'name', 'description', 'url', 'wpurl', 'admin_email', 'charset', 'language', 'version' );

		$this->assertSame( $expected_fields, $input_schema['properties']['fields']['items']['enum'] );
		$this->assertSame( $expected_fields, array_keys( $output_schema['properties'] ) );

		foreach ( $expected_fields as $field ) {
			$this->assertArrayHasKey( 'title', $output_schema['properties'][ $field ] );
			$this->assertArrayHasKey( 'description', $output_schema['properties'][ $field ] );
		}
	}

	/**
	 * Tests executing the `core/get-site-info` ability returns all fields by default.
	 * @ticket 64146
	 */
	public function test_core_get_site_info_executes(): void {
		// Requires manage_options.
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$ability = wp_get_ability( 'core/get-site-info' );

		// Test without fields parameter - should return all fields.
		$result = $ability->execute();

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'name', $result );
		$this->assertArrayHasKey( 'description', $result );
		$this->assertArrayHasKey( 'url', $result );
		$this->assertArrayHasKey( 'version', $result );
		$this->assertSame( get_bloginfo( 'name' ), $result['name'] );

		// Test with fields parameter - should return only requested fields.
		$result = $ability->execute(
			array(
				'fields' => array( 'name', 'url' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertCount( 2, $result );
		$this->assertSame( get_bloginfo( 'name' ), $result['name'] );
		$this->assertSame( get_bloginfo( 'url' ), $result['url'] );
	}

	/**
	 * Tests `core/get-site-info` language field returns the site locale, not the current user's locale.
	 * @ticket 64977
	 */
	public function test_core_get_site_info_language_uses_site_locale(): void {
		$admin_id = self::factory()->user->create(
			array(
				'role'   => 'administrator',
				'locale' => 'de_DE',
			)
		);
		wp_set_current_user( $admin_id );

		$ability = wp_get_ability( 'core/get-site-info' );
		$result  = $ability->execute(
			array(
				'fields' => array( 'language' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'language', $result );
		// Should return the site locale (en-US), not the user locale (de-DE).
		$this->assertSame( 'en-US', $result['language'] );
	}

	/**
	 * Tests that executing the current user info ability requires authentication.
	 * @ticket 64146
	 */
	public function test_core_get_current_user_info_requires_authentication(): void {
		$ability = wp_get_ability( 'core/get-user-info' );

		$this->assertFalse( $ability->check_permissions() );

		$result = $ability->execute();
		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	/**
	 * Tests executing the current user info ability as an authenticated user.
	 * @ticket 64146
	 */
	public function test_core_get_current_user_info_returns_user_data(): void {
		$user_id = self::factory()->user->create(
			array(
				'role'        => 'subscriber',
				'locale'      => 'fr_FR',
				'first_name'  => 'Jane',
				'last_name'   => 'Doe',
				'nickname'    => 'janed',
				'description' => 'Site contributor.',
				'user_url'    => 'https://example.com',
			)
		);

		wp_set_current_user( $user_id );

		$ability = wp_get_ability( 'core/get-user-info' );

		$this->assertTrue( $ability->check_permissions() );

		$result = $ability->execute(
			array(
				'fields' => array( 'id', 'display_name', 'roles', 'locale', 'first_name', 'last_name', 'nickname', 'description', 'user_url' ),
			)
		);
		$this->assertSame( $user_id, $result['id'] );
		$this->assertSame( 'fr_FR', $result['locale'] );
		$this->assertSame( 'subscriber', $result['roles'][0] );
		$this->assertSame( get_userdata( $user_id )->display_name, $result['display_name'] );
		$this->assertSame( 'Jane', $result['first_name'] );
		$this->assertSame( 'Doe', $result['last_name'] );
		$this->assertSame( 'janed', $result['nickname'] );
		$this->assertSame( 'Site contributor.', $result['description'] );
		$this->assertSame( 'https://example.com', $result['user_url'] );
	}

	/**
	 * Tests that the current user info ability returns only the basic fields by default.
	 *
	 * @ticket 67033
	 *
	 * @dataProvider data_core_get_user_info_input_without_fields
	 *
	 * @param array<string, mixed>|null $input The ability input.
	 */
	public function test_core_get_user_info_returns_basic_fields_by_default( ?array $input ): void {
		$user_id = self::factory()->user->create(
			array(
				'role'          => 'subscriber',
				'user_login'    => 'jane',
				'display_name'  => 'Jane Doe',
				'user_nicename' => 'jane-doe',
				'locale'        => 'fr_FR',
			)
		);
		wp_set_current_user( $user_id );

		$result = wp_get_ability( 'core/get-user-info' )->execute( $input );

		$this->assertSame(
			array(
				'id'            => $user_id,
				'display_name'  => 'Jane Doe',
				'user_nicename' => 'jane-doe',
				'user_login'    => 'jane',
				'roles'         => array( 'subscriber' ),
				'locale'        => 'fr_FR',
			),
			$result
		);
	}

	/**
	 * Data provider for the input of the current user info ability that does not name any field.
	 *
	 * @return array<string, array{array<string, mixed>|null}>
	 */
	public static function data_core_get_user_info_input_without_fields(): array {
		return array(
			'no input'    => array( null ),
			'empty input' => array( array() ),
			'no fields'   => array( array( 'fields' => array() ) ),
		);
	}

	/**
	 * Tests that the current user info ability returns every field that its schema lists when all are requested.
	 *
	 * @ticket 67033
	 */
	public function test_core_get_user_info_returns_all_requested_fields(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$ability = wp_get_ability( 'core/get-user-info' );
		$fields  = array_keys( $ability->get_output_schema()['properties'] );
		$result  = $ability->execute( array( 'fields' => $fields ) );

		$this->assertIsArray( $result );
		$this->assertSame( $fields, array_keys( $result ) );
	}

	/**
	 * Tests that a sub-field of the registration date can be requested on its own.
	 *
	 * @ticket 67033
	 *
	 * @dataProvider data_core_get_user_info_registered_paths
	 *
	 * @param string[] $fields   The requested fields.
	 * @param string[] $expected The expected keys of the registration date.
	 */
	public function test_core_get_user_info_returns_requested_sub_fields( array $fields, array $expected ): void {
		update_option( 'timezone_string', 'America/New_York' );

		wp_set_current_user( self::factory()->user->create( array( 'user_registered' => '2024-01-15 12:00:00' ) ) );

		$dates = array(
			'site' => '2024-01-15T07:00:00-05:00',
			'gmt'  => '2024-01-15T12:00:00+00:00',
		);

		$this->assertSame(
			array( 'user_registered' => array_intersect_key( $dates, array_flip( $expected ) ) ),
			wp_get_ability( 'core/get-user-info' )->execute( array( 'fields' => $fields ) )
		);
	}

	/**
	 * Data provider for the paths of the registration date.
	 *
	 * @return array<string, array{string[], string[]}>
	 */
	public static function data_core_get_user_info_registered_paths(): array {
		return array(
			'site only'          => array( array( 'user_registered.site' ), array( 'site' ) ),
			'gmt only'           => array( array( 'user_registered.gmt' ), array( 'gmt' ) ),
			'both paths'         => array( array( 'user_registered.gmt', 'user_registered.site' ), array( 'site', 'gmt' ) ),
			'the field'          => array( array( 'user_registered' ), array( 'site', 'gmt' ) ),
			'a path and a field' => array( array( 'user_registered.gmt', 'user_registered' ), array( 'site', 'gmt' ) ),
		);
	}

	/**
	 * Tests that a path that is not a sub-field of the registration date is rejected.
	 *
	 * @ticket 67033
	 */
	public function test_core_get_user_info_rejects_unknown_sub_field(): void {
		wp_set_current_user( self::factory()->user->create() );

		$result = wp_get_ability( 'core/get-user-info' )->execute( array( 'fields' => array( 'user_registered.local' ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
	}

	/**
	 * Tests that the current user info ability returns the email and registration date.
	 *
	 * @ticket 67033
	 */
	public function test_core_get_user_info_returns_email_and_registration_date(): void {
		update_option( 'timezone_string', 'America/New_York' );

		$user_id = self::factory()->user->create(
			array(
				'role'            => 'subscriber',
				'user_email'      => 'jane@example.com',
				'user_registered' => '2024-01-15 12:00:00',
			)
		);
		wp_set_current_user( $user_id );

		$result = wp_get_ability( 'core/get-user-info' )->execute(
			array( 'fields' => array( 'user_email', 'user_registered' ) )
		);

		$this->assertSame(
			array(
				'user_email'      => 'jane@example.com',
				'user_registered' => array(
					'site' => '2024-01-15T07:00:00-05:00',
					'gmt'  => '2024-01-15T12:00:00+00:00',
				),
			),
			$result
		);
	}

	/**
	 * Tests that an invalid stored registration date is returned as null.
	 *
	 * @ticket 67033
	 */
	public function test_core_get_user_info_returns_null_for_invalid_registration_date(): void {
		global $wpdb;

		$user_id = self::factory()->user->create();
		$wpdb->update( $wpdb->users, array( 'user_registered' => '0000-00-00 00:00:00' ), array( 'ID' => $user_id ) );
		clean_user_cache( $user_id );
		wp_set_current_user( $user_id );

		$result = wp_get_ability( 'core/get-user-info' )->execute( array( 'fields' => array( 'user_registered' ) ) );

		$this->assertSame(
			array(
				'site' => null,
				'gmt'  => null,
			),
			$result['user_registered']
		);
	}

	/**
	 * Tests that the `core/get-user-info` ability is registered with the expected schema.
	 * @ticket 65234
	 */
	public function test_core_get_user_info_ability_is_registered(): void {
		$ability = wp_get_ability( 'core/get-user-info' );

		$this->assertInstanceOf( WP_Ability::class, $ability );
		$this->assertTrue( $ability->get_meta_item( 'public', false ) );
		$this->assertTrue( $ability->get_meta_item( 'show_in_rest', false ) );

		$input_schema  = $ability->get_input_schema();
		$output_schema = $ability->get_output_schema();

		$this->assertSame( 'object', $input_schema['type'] );
		$this->assertArrayHasKey( 'default', $input_schema );
		$this->assertSame( array(), $input_schema['default'] );
		$this->assertArrayHasKey( 'fields', $input_schema['properties'] );
		$this->assertSame( 'array', $input_schema['properties']['fields']['type'] );

		$expected_fields = array( 'id', 'display_name', 'user_nicename', 'user_login', 'roles', 'locale', 'first_name', 'last_name', 'nickname', 'description', 'user_url', 'user_email', 'user_registered' );

		$this->assertSame(
			array_merge( $expected_fields, array( 'user_registered.site', 'user_registered.gmt' ) ),
			$input_schema['properties']['fields']['items']['enum']
		);
		$this->assertSame( array( 'id', 'display_name', 'user_nicename', 'user_login', 'roles', 'locale' ), $input_schema['properties']['fields']['default'] );
		$this->assertStringContainsString( '`id`, `display_name`, `user_nicename`, `user_login`, `roles`, `locale`', $input_schema['properties']['fields']['description'] );
		$this->assertSame( $expected_fields, array_keys( $output_schema['properties'] ) );

		foreach ( $expected_fields as $field ) {
			$this->assertArrayHasKey( 'title', $output_schema['properties'][ $field ] );
			$this->assertArrayHasKey( 'description', $output_schema['properties'][ $field ] );
		}
	}

	/**
	 * Tests that the `core/get-user-info` ability filters its output by the `fields` input parameter.
	 * @ticket 65234
	 */
	public function test_core_get_user_info_filters_fields(): void {
		$user_id = self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'first_name' => 'Jane',
				'last_name'  => 'Doe',
			)
		);
		wp_set_current_user( $user_id );

		$ability = wp_get_ability( 'core/get-user-info' );

		$result = $ability->execute(
			array(
				'fields' => array( 'display_name', 'first_name', 'last_name' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertCount( 3, $result );
		$this->assertArrayHasKey( 'display_name', $result );
		$this->assertArrayHasKey( 'first_name', $result );
		$this->assertArrayHasKey( 'last_name', $result );
		$this->assertArrayNotHasKey( 'id', $result );
		$this->assertArrayNotHasKey( 'roles', $result );
		$this->assertSame( 'Jane', $result['first_name'] );
		$this->assertSame( 'Doe', $result['last_name'] );
	}

	/**
	 * Tests that the `core/get-user-info` ability rejects unknown field names via schema validation.
	 * @ticket 65234
	 */
	public function test_core_get_user_info_rejects_invalid_fields(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$ability = wp_get_ability( 'core/get-user-info' );

		$result = $ability->execute(
			array(
				'fields' => array( 'display_name', 'not_a_real_field' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
	}

	/**
	 * Tests executing the environment info ability.
	 * @ticket 64146
	 */
	public function test_core_get_environment_info_executes(): void {
		// Requires access to Site Health diagnostics.
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user     = wp_set_current_user( $admin_id );
		$user->add_cap( 'view_site_health_checks' );

		$ability      = wp_get_ability( 'core/get-environment-info' );
		$environment  = wp_get_environment_type();
		$ability_data = $ability->execute();

		$this->assertIsArray( $ability_data );
		$this->assertArrayHasKey( 'environment', $ability_data );
		$this->assertArrayHasKey( 'php_version', $ability_data );
		$this->assertArrayHasKey( 'db_server_info', $ability_data );
		$this->assertArrayHasKey( 'wp_version', $ability_data );
		$this->assertSame( $environment, $ability_data['environment'] );
	}

	/**
	 * Tests that managing site options does not grant access to environment information.
	 *
	 * @ticket 66369
	 */
	public function test_core_get_environment_info_requires_site_health_access(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$user    = wp_set_current_user( $user_id );
		$user->add_cap( 'manage_options' );

		$this->assertTrue( current_user_can( 'manage_options' ) );
		$this->assertFalse( current_user_can( 'view_site_health_checks' ) );

		$result = wp_get_ability( 'core/get-environment-info' )->execute();

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	/**
	 * Tests that Site Health access can be delegated without granting site management access.
	 *
	 * @ticket 66369
	 */
	public function test_core_get_environment_info_allows_delegated_site_health_access(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$user    = wp_set_current_user( $user_id );
		$user->add_cap( 'view_site_health_checks' );

		$this->assertFalse( current_user_can( 'manage_options' ) );

		$result = wp_get_ability( 'core/get-environment-info' )->execute();

		$this->assertIsArray( $result );
	}

	/**
	 * Tests that multisite site administrators cannot access environment information.
	 *
	 * @ticket 66369
	 * @group ms-required
	 */
	public function test_core_get_environment_info_denies_multisite_site_administrator(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$this->assertFalse( is_super_admin() );
		$this->assertTrue( current_user_can( 'manage_options' ) );
		$this->assertFalse( current_user_can( 'view_site_health_checks' ) );

		$result = wp_get_ability( 'core/get-environment-info' )->execute();

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	/**
	 * Tests that the `core/get-environment-info` ability is registered with the expected schema.
	 *
	 * @ticket 65355
	 */
	public function test_core_get_environment_info_ability_is_registered(): void {
		$ability = wp_get_ability( 'core/get-environment-info' );

		$this->assertInstanceOf( WP_Ability::class, $ability );
		$this->assertTrue( $ability->get_meta_item( 'public', false ) );
		$this->assertTrue( $ability->get_meta_item( 'show_in_rest', false ) );

		$input_schema  = $ability->get_input_schema();
		$output_schema = $ability->get_output_schema();

		$this->assertSame( 'object', $input_schema['type'] );
		$this->assertArrayHasKey( 'default', $input_schema );
		$this->assertSame( array(), $input_schema['default'] );
		$this->assertArrayHasKey( 'fields', $input_schema['properties'] );
		$this->assertSame( 'array', $input_schema['properties']['fields']['type'] );

		$expected_fields = array( 'environment', 'php_version', 'db_server_info', 'wp_version' );

		$this->assertSame( $expected_fields, $input_schema['properties']['fields']['items']['enum'] );
		$this->assertSame( $expected_fields, array_keys( $output_schema['properties'] ) );

		foreach ( $expected_fields as $field ) {
			$this->assertArrayHasKey( 'title', $output_schema['properties'][ $field ] );
			$this->assertArrayHasKey( 'description', $output_schema['properties'][ $field ] );
		}
	}

	/**
	 * Tests that the `core/get-environment-info` ability filters its output by the `fields` input parameter.
	 *
	 * @ticket 65355
	 */
	public function test_core_get_environment_info_filters_fields(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user     = wp_set_current_user( $admin_id );
		$user->add_cap( 'view_site_health_checks' );

		$ability = wp_get_ability( 'core/get-environment-info' );

		$result = $ability->execute(
			array(
				'fields' => array( 'environment', 'wp_version' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertCount( 2, $result );
		$this->assertArrayHasKey( 'environment', $result );
		$this->assertArrayHasKey( 'wp_version', $result );
		$this->assertArrayNotHasKey( 'php_version', $result );
		$this->assertArrayNotHasKey( 'db_server_info', $result );
	}

	/**
	 * Tests that the `core/get-environment-info` ability rejects unknown field names via schema validation.
	 *
	 * @ticket 65355
	 */
	public function test_core_get_environment_info_rejects_invalid_fields(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user     = wp_set_current_user( $admin_id );
		$user->add_cap( 'view_site_health_checks' );

		$ability = wp_get_ability( 'core/get-environment-info' );

		$result = $ability->execute(
			array(
				'fields' => array( 'environment', 'not_a_real_field' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
	}

	/**
	 * Tests field selection through direct execution, without REST input coercion.
	 *
	 * @ticket 66370
	 *
	 * @dataProvider data_core_ability_field_lists
	 *
	 * @param string         $ability_name    Ability name.
	 * @param array|stdClass $input           Ability input.
	 * @param array|null     $expected_fields Expected fields, or null for invalid input.
	 */
	public function test_core_ability_field_lists( string $ability_name, $input, ?array $expected_fields ): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user     = wp_set_current_user( $admin_id );
		$user->add_cap( 'view_site_health_checks' );

		$ability = wp_get_ability( $ability_name );
		$result  = $ability->execute( $input );

		if ( null === $expected_fields ) {
			$this->assertWPError( $result );
			$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
			return;
		}

		$expected = $ability->execute();
		$this->assertIsArray( $expected );
		if ( ! empty( $expected_fields ) ) {
			$expected = array_intersect_key( $expected, array_flip( $expected_fields ) );
		}

		$this->assertSameSetsWithIndex( $expected, $result );
	}

	/**
	 * Provides array and string field selections for the core information abilities.
	 *
	 * @return array
	 */
	public static function data_core_ability_field_lists(): array {
		$abilities = array(
			'core/get-site-info'        => array( 'name', 'url' ),
			'core/get-user-info'        => array( 'id', 'display_name' ),
			'core/get-environment-info' => array( 'environment', 'php_version' ),
		);
		$datasets  = array();

		foreach ( $abilities as $ability_name => $fields ) {
			$cases = array(
				'array'           => array( $fields, $fields ),
				'csv'             => array( implode( ',', $fields ), $fields ),
				'reversed array'  => array( array_reverse( $fields ), $fields ),
				'reversed csv'    => array( implode( ',', array_reverse( $fields ) ), $fields ),
				'whitespace'      => array( implode( " \t\n", $fields ), $fields ),
				'duplicates'      => array( ', ' . implode( ',, ', $fields ) . ',' . $fields[0] . ',', $fields ),
				'empty array'     => array( array(), array() ),
				'empty string'    => array( '', array() ),
				'only separators' => array( " , \t\n,, ", array() ),
				'invalid csv'     => array( $fields[0] . ',not_a_real_field', null ),
				'invalid array'   => array( array( $fields[0], 'not_a_real_field' ), null ),
			);

			foreach ( $cases as $case => $values ) {
				$input = array( 'fields' => $values[0] );

				$datasets[ $ability_name . ': ' . $case ] = array( $ability_name, $input, $values[1] );
			}

			$datasets[ $ability_name . ': object input' ] = array(
				$ability_name,
				(object) array( 'fields' => $fields ),
				$fields,
			);
		}

		return $datasets;
	}

	/**
	 * Tests that the `core/get-site-info` ability is denied to users who cannot manage options.
	 *
	 * @ticket 66493
	 *
	 * @dataProvider data_users_who_cannot_manage_options
	 *
	 * @param string $role Role of the current user, or an empty string for a logged-out visitor.
	 */
	public function test_core_get_site_info_denies_users_who_cannot_manage_options( string $role ): void {
		if ( '' !== $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		} else {
			wp_set_current_user( 0 );
		}

		$result = wp_get_ability( 'core/get-site-info' )->execute();

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	/**
	 * Data provider for the users who cannot manage options.
	 *
	 * @return array[]
	 */
	public static function data_users_who_cannot_manage_options(): array {
		return array(
			'subscriber'      => array( 'subscriber' ),
			'logged-out user' => array( '' ),
		);
	}

	/**
	 * Tests that managing options is enough to use the `core/get-site-info` ability.
	 *
	 * @ticket 66493
	 */
	public function test_core_get_site_info_allows_delegated_manage_options(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$user    = wp_set_current_user( $user_id );
		$user->add_cap( 'manage_options' );

		$ability = wp_get_ability( 'core/get-site-info' );

		$this->assertTrue( $ability->check_permissions() );
		$this->assertIsArray( $ability->execute() );
	}

	/**
	 * Tests the category of each core information ability.
	 *
	 * @ticket 66493
	 *
	 * @dataProvider data_core_information_abilities
	 *
	 * @param string $ability_name Ability name.
	 * @param string $category     Expected category slug.
	 */
	public function test_core_information_abilities_use_expected_category( string $ability_name, string $category ): void {
		$ability = wp_get_ability( $ability_name );

		$this->assertSame( $category, $ability->get_category() );
	}

	/**
	 * Tests that the core information abilities are annotated as read-only and idempotent.
	 *
	 * @ticket 66493
	 *
	 * @dataProvider data_core_information_abilities
	 *
	 * @param string $ability_name Ability name.
	 */
	public function test_core_information_abilities_are_annotated_as_read_only( string $ability_name ): void {
		$annotations = wp_get_ability( $ability_name )->get_meta_item( 'annotations' );

		$this->assertTrue( $annotations['readonly'], 'The ability should be read-only.' );
		$this->assertFalse( $annotations['destructive'], 'The ability should not be destructive.' );
		$this->assertTrue( $annotations['idempotent'], 'The ability should be idempotent.' );
	}

	/**
	 * Data provider for the core information abilities.
	 *
	 * @return array[]
	 */
	public static function data_core_information_abilities(): array {
		return array(
			'core/get-site-info'        => array( 'core/get-site-info', 'site' ),
			'core/get-user-info'        => array( 'core/get-user-info', 'user' ),
			'core/get-environment-info' => array( 'core/get-environment-info', 'site' ),
		);
	}

	/**
	 * Tests that the roles of a user with several roles are returned in order.
	 *
	 * @ticket 66493
	 */
	public function test_core_get_user_info_returns_all_roles_of_user(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$user    = wp_set_current_user( $user_id );
		$user->add_role( 'editor' );

		$result = wp_get_ability( 'core/get-user-info' )->execute( array( 'fields' => array( 'roles' ) ) );

		$this->assertSame( array( 'roles' => array( 'subscriber', 'editor' ) ), $result );
	}

	/**
	 * Tests that the roles are returned as a list when the roles of the user are not numbered in sequence.
	 *
	 * @ticket 66493
	 */
	public function test_core_get_user_info_returns_roles_as_list(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$user    = wp_set_current_user( $user_id );

		// The roles of a user can come with gaps in their numbering, for example when they are filtered.
		$user->roles = array(
			2 => 'subscriber',
			5 => 'editor',
		);

		$result = wp_get_ability( 'core/get-user-info' )->execute( array( 'fields' => array( 'roles' ) ) );

		$this->assertSame( array( 'roles' => array( 'subscriber', 'editor' ) ), $result );
		$this->assertSame( '{"roles":["subscriber","editor"]}', wp_json_encode( $result ), 'The roles should be encoded as a JSON array.' );
	}

	/**
	 * Tests that a user without roles gets an empty list of roles.
	 *
	 * @ticket 66493
	 */
	public function test_core_get_user_info_returns_empty_roles_for_user_without_roles(): void {
		$user_id = self::factory()->user->create( array( 'role' => '' ) );
		$user    = wp_set_current_user( $user_id );

		$this->assertSame( array(), $user->roles, 'The user should not have any roles.' );

		$result = wp_get_ability( 'core/get-user-info' )->execute( array( 'fields' => array( 'roles' ) ) );

		$this->assertSame( array( 'roles' => array() ), $result );
	}

	/**
	 * Tests that all core ability schemas only use valid JSON Schema keywords.
	 *
	 * This prevents regressions where invalid keywords like 'examples' are used
	 * in schema properties (not valid in JSON Schema draft-04 used by WordPress).
	 *
	 * @ticket 64384
	 */
	public function test_core_abilities_schemas_use_only_valid_keywords(): void {
		$allowed_keywords = wp_get_json_schema_allowed_keywords( 'draft-04' );

		$abilities = wp_get_abilities();

		$this->assertNotEmpty( $abilities, 'Core abilities should be registered.' );

		foreach ( $abilities as $ability ) {
			$this->assert_schema_uses_valid_keywords(
				$ability->get_input_schema(),
				$allowed_keywords,
				$ability->get_name() . ' input_schema'
			);
			$this->assert_schema_uses_valid_keywords(
				$ability->get_output_schema(),
				$allowed_keywords,
				$ability->get_name() . ' output_schema'
			);
		}
	}

	/**
	 * Recursively validates that a schema only uses allowed keywords.
	 *
	 * @param array|null $schema           The schema to validate.
	 * @param string[]   $allowed_keywords List of allowed schema keywords.
	 * @param string     $context          Context for error messages.
	 */
	private function assert_schema_uses_valid_keywords( ?array $schema, array $allowed_keywords, string $context ): void {
		if ( null === $schema ) {
			return;
		}

		foreach ( $schema as $key => $value ) {
			// Skip integer keys (array indices).
			if ( is_int( $key ) ) {
				continue;
			}

			// These keywords contain nested schemas that we recurse into.
			$nesting_keywords = array( 'properties', 'items', 'additionalProperties', 'patternProperties', 'anyOf', 'oneOf' );

			if ( ! in_array( $key, $nesting_keywords, true ) && ! in_array( $key, $allowed_keywords, true ) ) {
				$this->fail( "Invalid schema keyword '{$key}' found in {$context}. Valid keywords are: " . implode( ', ', $allowed_keywords ) );
			}

			// Recursively check nested schemas.
			if ( 'properties' === $key && is_array( $value ) ) {
				foreach ( $value as $prop_name => $prop_schema ) {
					$this->assert_schema_uses_valid_keywords(
						$prop_schema,
						$allowed_keywords,
						"{$context}.properties.{$prop_name}"
					);
				}
			} elseif ( 'items' === $key && is_array( $value ) ) {
				$this->assert_schema_uses_valid_keywords(
					$value,
					$allowed_keywords,
					"{$context}.items"
				);
			} elseif ( ( 'anyOf' === $key || 'oneOf' === $key ) && is_array( $value ) ) {
				foreach ( $value as $index => $sub_schema ) {
					$this->assert_schema_uses_valid_keywords(
						$sub_schema,
						$allowed_keywords,
						"{$context}.{$key}[{$index}]"
					);
				}
			} elseif ( 'additionalProperties' === $key && is_array( $value ) ) {
				$this->assert_schema_uses_valid_keywords(
					$value,
					$allowed_keywords,
					"{$context}.additionalProperties"
				);
			}
		}
	}
}
