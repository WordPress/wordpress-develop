<?php

declare( strict_types=1 );

/**
 * Tests for the core abilities shipped with the Abilities API.
 *
 * @covers wp_register_core_ability_categories
 * @covers wp_register_core_abilities
 * @covers WP_Abilities_Environment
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
	 * Removes the cached Site Health results, which an object cache keeps between tests.
	 */
	public function tear_down(): void {
		delete_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT );

		parent::tear_down();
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
	 */
	public function test_core_get_user_info_returns_requested_sub_field(): void {
		wp_set_current_user( self::factory()->user->create( array( 'user_registered' => '2024-01-15 12:00:00' ) ) );

		$this->assertSame(
			array( 'user_registered' => array( 'gmt' => '2024-01-15T12:00:00+00:00' ) ),
			wp_get_ability( 'core/get-user-info' )->execute( array( 'fields' => array( 'user_registered.gmt' ) ) )
		);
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
		$this->assertArrayHasKey( 'site_health', $ability_data );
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

		$expected_fields = array( 'environment', 'php_version', 'db_server_info', 'wp_version', 'site_health' );
		$expected_paths  = array_merge(
			$expected_fields,
			array( 'site_health.highest_severity', 'site_health.counts', 'site_health.issues', 'site_health.truncated', 'site_health.last_checked' )
		);

		$this->assertSame( $expected_paths, $input_schema['properties']['fields']['items']['enum'] );
		$this->assertSame(
			array( 'environment', 'php_version', 'db_server_info', 'wp_version', 'site_health.highest_severity', 'site_health.counts', 'site_health.last_checked' ),
			$input_schema['properties']['fields']['default']
		);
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
	 * Tests that the default summary includes the highest severity, counts, and check time only.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_default_fields(): void {
		// With two passed tests and one recommendation, the Dashboard rates the site as good.
		$now = time();
		$this->set_site_status_cache(
			array(
				'wordpress_version' => array(
					'status'    => 'good',
					'timestamp' => $now,
				),
				'theme_version'     => array(
					'status'    => 'good',
					'timestamp' => $now,
				),
				'php_version'       => array(
					'status'    => 'recommended',
					'timestamp' => $now,
				),
			),
			$now
		);

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user     = wp_set_current_user( $admin_id );
		$user->add_cap( 'view_site_health_checks' );
		$ability = wp_get_ability( 'core/get-environment-info' );

		$registrations = did_filter( 'site_status_tests' );
		$result        = $ability->execute();

		$this->assertSame( array( 'environment', 'php_version', 'db_server_info', 'wp_version', 'site_health' ), array_keys( $result ) );
		$this->assertSame(
			array(
				'highest_severity' => 'recommended',
				'counts'           => array(
					'good'        => 2,
					'recommended' => 1,
					'critical'    => 0,
				),
				'last_checked'     => $this->get_check_time( $now ),
			),
			$result['site_health']
		);
		$this->assertSame( $result, $ability->execute( array( 'fields' => array() ) ) );
		$this->assertSame( $registrations, did_filter( 'site_status_tests' ), 'Default fields should not require the test registry.' );
	}

	/**
	 * Tests that counts and issues come from the same cache read, even during a refresh.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_reads_cache_once(): void {
		$now   = time();
		$reads = 0;
		// The cache schema also accepts integers encoded as strings.
		add_filter(
			'pre_transient_' . WP_Site_Health::STATUS_RESULT_TRANSIENT,
			static function () use ( &$reads, $now ) {
				++$reads;
				return wp_json_encode(
					array(
						'results'   => array(
							'php_version' => array(
								'status'    => 1 === $reads ? 'recommended' : 'critical',
								'timestamp' => (string) $now,
							),
						),
						'timestamp' => (string) $now,
					)
				);
			}
		);

		$summary = $this->get_site_health_summary();

		$this->assertSame( 1, $reads );
		$this->assertSame( 'recommended', $summary['highest_severity'] );
		$this->assertSame( 0, $summary['counts']['critical'] );
		$this->assertSame( 'recommended', $summary['issues'][0]['severity'] );
		$this->assertSame( $this->get_check_time( $now ), $summary['last_checked'] );
		$this->assertSame( $summary['last_checked'], $summary['issues'][0]['last_checked'] );
	}

	/**
	 * Tests that the Site Health summary is unknown when no test results are cached.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_is_unknown_without_cache(): void {
		$this->assertSame(
			array(
				'highest_severity' => 'unknown',
				'counts'           => array(
					'good'        => 0,
					'recommended' => 0,
					'critical'    => 0,
				),
				'issues'           => array(),
				'truncated'        => false,
				'last_checked'     => array(
					'site' => null,
					'gmt'  => null,
				),
			),
			$this->get_site_health_summary()
		);
	}

	/**
	 * Tests that the Site Health summary is good when all cached tests passed.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_is_good_when_all_tests_pass(): void {
		$now = time();
		$this->set_site_status_cache(
			array(
				'wordpress_version' => array(
					'status'    => 'good',
					'timestamp' => $now,
				),
				'php_version'       => array(
					'status'    => 'good',
					'timestamp' => $now,
				),
			),
			$now
		);

		$summary = $this->get_site_health_summary();

		$this->assertSame( 'good', $summary['highest_severity'] );
		$this->assertSame(
			array(
				'good'        => 2,
				'recommended' => 0,
				'critical'    => 0,
			),
			$summary['counts']
		);
		$this->assertSame( array(), $summary['issues'] );
		$this->assertFalse( $summary['truncated'] );
		$this->assertSame( $this->get_check_time( $now ), $summary['last_checked'] );
	}

	/**
	 * Tests that the Site Health summary lists the cached issues with the labels of the registered tests.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_lists_cached_issues(): void {
		// A timezone without daylight saving time, so the site date always differs from GMT.
		update_option( 'timezone_string', 'Asia/Kolkata' );

		$now = time();
		$this->set_site_status_cache(
			array(
				'php_version'       => array(
					'status'    => 'recommended',
					'timestamp' => $now - 300,
				),
				'https_status'      => array(
					'status'    => 'critical',
					'timestamp' => $now - 200,
				),
				'is_in_debug_mode'  => array(
					'status'    => 'recommended',
					'timestamp' => $now - 100,
				),
				'wordpress_version' => array(
					'status'    => 'good',
					'timestamp' => $now,
				),
			),
			$now
		);

		$this->assertSame(
			array(
				'highest_severity' => 'critical',
				'counts'           => array(
					'good'        => 1,
					'recommended' => 2,
					'critical'    => 1,
				),
				'issues'           => array(
					array(
						'test'         => 'https_status',
						'label'        => 'HTTPS status',
						'severity'     => 'critical',
						'last_checked' => $this->get_check_time( $now - 200 ),
					),
					// The cached identifier of this direct test is its method name, not its key (`debug_enabled`).
					array(
						'test'         => 'is_in_debug_mode',
						'label'        => 'Debugging enabled',
						'severity'     => 'recommended',
						'last_checked' => $this->get_check_time( $now - 100 ),
					),
					array(
						'test'         => 'php_version',
						'label'        => 'PHP Version',
						'severity'     => 'recommended',
						'last_checked' => $this->get_check_time( $now - 300 ),
					),
				),
				'truncated'        => false,
				'last_checked'     => $this->get_check_time( $now ),
			),
			$this->get_site_health_summary()
		);
		$this->assertStringEndsWith( '+05:30', $this->get_check_time( $now )['site'] );
	}

	/**
	 * Tests that the Site Health summary reports the counts of a cache that has no test results yet.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_reports_counts_only_cache(): void {
		set_transient(
			WP_Site_Health::STATUS_RESULT_TRANSIENT,
			wp_json_encode(
				array(
					'good'        => 5,
					'recommended' => 11,
					'critical'    => 1,
				)
			)
		);

		$this->assertSame(
			array(
				'highest_severity' => 'critical',
				'counts'           => array(
					'good'        => 5,
					'recommended' => 11,
					'critical'    => 1,
				),
				'issues'           => array(),
				'truncated'        => false,
				'last_checked'     => array(
					'site' => null,
					'gmt'  => null,
				),
			),
			$this->get_site_health_summary()
		);
	}

	/**
	 * Tests that the Site Health summary lists at most ten issues, while the counts cover all of them.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_limits_issues(): void {
		$now     = time();
		$results = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$results[ "plugin_test_{$i}" ] = array(
				'status'    => 'recommended',
				'timestamp' => $now - $i,
			);
		}
		$this->set_site_status_cache( $results, $now );

		$summary = $this->get_site_health_summary();

		$this->assertSame( 12, $summary['counts']['recommended'] );
		$this->assertCount( 10, $summary['issues'] );
		$this->assertTrue( $summary['truncated'] );
		$this->assertSame( 'plugin_test_1', $summary['issues'][0]['test'] );
		$this->assertSame( 'plugin_test_10', $summary['issues'][9]['test'] );
		// A test that is not registered keeps its identifier as the label.
		$this->assertSame( 'plugin_test_1', $summary['issues'][0]['label'] );
	}

	/**
	 * Tests that the Site Health summary reads the registered tests without running them.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_does_not_run_tests(): void {
		$now = time();
		$this->set_site_status_cache(
			array(
				'plugin_probe' => array(
					'status'    => 'critical',
					'timestamp' => $now,
				),
			),
			$now
		);

		$test_runs = 0;
		add_filter(
			'site_status_tests',
			static function ( array $tests ) use ( &$test_runs ): array {
				$tests['direct']['plugin_probe'] = array(
					'label' => 'Plugin probe',
					'test'  => static function () use ( &$test_runs ): array {
						++$test_runs;
						return array();
					},
				);
				return $tests;
			}
		);
		$result_filter = new MockAction();
		add_filter( 'site_status_test_result', array( $result_filter, 'filter' ) );

		$summary = $this->get_site_health_summary();

		$this->assertSame( 'Plugin probe', $summary['issues'][0]['label'], 'The label should come from the registered test.' );
		$this->assertSame( 0, $test_runs, 'No test should run.' );
		$this->assertSame( 0, $result_filter->get_call_count(), 'No test result should be filtered.' );
	}

	/**
	 * Tests that the registered tests are not read when the Site Health summary is not requested.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_skips_site_health_when_not_requested(): void {
		$now = time();
		$this->set_site_status_cache(
			array(
				'php_version' => array(
					'status'    => 'recommended',
					'timestamp' => $now,
				),
			),
			$now
		);
		$tests_filter = new MockAction();
		add_filter( 'site_status_tests', array( $tests_filter, 'filter' ) );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user     = wp_set_current_user( $admin_id );
		$user->add_cap( 'view_site_health_checks' );

		$reads  = did_filter( 'pre_transient_' . WP_Site_Health::STATUS_RESULT_TRANSIENT );
		$result = wp_get_ability( 'core/get-environment-info' )->execute( array( 'fields' => array( 'php_version' ) ) );

		$this->assertSame( array( 'php_version' ), array_keys( $result ) );
		$this->assertSame( $reads, did_filter( 'pre_transient_' . WP_Site_Health::STATUS_RESULT_TRANSIENT ) );
		$this->assertSame( 0, $tests_filter->get_call_count() );
	}

	/**
	 * Tests that a Site Health sub-field path returns only that sub-field, and reads the registered tests only for `issues`.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_site_health_returns_requested_sub_fields(): void {
		$now = time();
		$this->set_site_status_cache(
			array(
				'php_version' => array(
					'status'    => 'critical',
					'timestamp' => $now,
				),
			),
			$now
		);
		$tests_filter = new MockAction();
		add_filter( 'site_status_tests', array( $tests_filter, 'filter' ) );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user     = wp_set_current_user( $admin_id );
		$user->add_cap( 'view_site_health_checks' );
		$ability = wp_get_ability( 'core/get-environment-info' );

		$result = $ability->execute( array( 'fields' => array( 'site_health.highest_severity', 'site_health.counts' ) ) );

		$this->assertSame(
			array(
				'site_health' => array(
					'highest_severity' => 'critical',
					'counts'           => array(
						'good'        => 0,
						'recommended' => 0,
						'critical'    => 1,
					),
				),
			),
			$result
		);
		$this->assertSame( 0, $tests_filter->get_call_count(), 'The registered tests should not be read without `issues`.' );

		$result = $ability->execute( array( 'fields' => array( 'site_health.highest_severity' ) ) );
		$this->assertSame( array( 'site_health' => array( 'highest_severity' => 'critical' ) ), $result );

		$result = $ability->execute( array( 'fields' => array( 'site_health.truncated' ) ) );
		$this->assertSame( array( 'site_health' => array( 'truncated' => false ) ), $result );
		$this->assertSame( 0, $tests_filter->get_call_count() );

		$result = $ability->execute( array( 'fields' => array( 'site_health.issues' ) ) );

		$this->assertSame( array( 'issues' ), array_keys( $result['site_health'] ) );
		$this->assertSame( 'PHP Version', $result['site_health']['issues'][0]['label'] );
		$this->assertSame( 1, $tests_filter->get_call_count(), 'The registered tests should be read once for `issues`.' );
	}

	/**
	 * Returns the expected check time of a cached Site Health result.
	 *
	 * @param int $timestamp The Unix timestamp of the check.
	 * @return array{site: string, gmt: string} The check time in the site's timezone and in GMT.
	 */
	private function get_check_time( int $timestamp ): array {
		return array(
			'site' => wp_date( 'c', $timestamp ),
			'gmt'  => gmdate( 'c', $timestamp ),
		);
	}

	/**
	 * Executes the `core/get-environment-info` ability for its Site Health summary.
	 *
	 * @return array The Site Health summary.
	 */
	private function get_site_health_summary(): array {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user     = wp_set_current_user( $admin_id );
		$user->add_cap( 'view_site_health_checks' );

		$result = wp_get_ability( 'core/get-environment-info' )->execute( array( 'fields' => array( 'site_health' ) ) );

		$this->assertIsArray( $result );
		$this->assertSame( array( 'site_health' ), array_keys( $result ) );

		return $result['site_health'];
	}

	/**
	 * Stores Site Health test results in the cache, with the given check times.
	 *
	 * @param array<string, array{status: string, timestamp: int}> $results   Cached results keyed by test identifier.
	 * @param int                                                  $timestamp Time of the last cache update.
	 */
	private function set_site_status_cache( array $results, int $timestamp ): void {
		set_transient(
			WP_Site_Health::STATUS_RESULT_TRANSIENT,
			wp_json_encode(
				array(
					'good'        => 0,
					'recommended' => 0,
					'critical'    => 0,
					'results'     => $results,
					'timestamp'   => $timestamp,
				)
			)
		);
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
