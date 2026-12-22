<?php

declare( strict_types=1 );

/**
 * Tests for the core/get-environment-info ability.
 *
 * @covers WP_Abilities_Environment
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreGetEnvironmentInfoAbility extends WP_UnitTestCase {

	/**
	 * The name of the ability under test.
	 *
	 * @var string
	 */
	private const ABILITY = 'core/get-environment-info';

	/**
	 * ID of the administrator with access to Site Health on single site and multisite.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * Registers the site category and environment ability, and creates the shared administrator.
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		global $wp_current_filter;

		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		try {
			wp_register_ability_category(
				'site',
				array(
					'label'       => 'Site',
					'description' => 'Site information.',
				)
			);
		} finally {
			array_pop( $wp_current_filter );
		}

		$wp_current_filter[] = 'wp_abilities_api_init';
		try {
			( new WP_Abilities_Environment() )->register();
		} finally {
			array_pop( $wp_current_filter );
		}

		$admin = $factory->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'view_site_health_checks' );
		self::$admin_id = $admin->ID;
	}

	/**
	 * Removes the ability and category registered for these tests.
	 */
	public static function wpTearDownAfterClass(): void {
		wp_unregister_ability( self::ABILITY );
		wp_unregister_ability_category( 'site' );
	}

	/**
	 * Logs in as a user who can view Site Health unless a test selects another user.
	 */
	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::$admin_id );
	}

	/**
	 * Removes the cached Site Health results, which an object cache keeps between tests.
	 */
	public function tear_down(): void {
		delete_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT );

		parent::tear_down();
	}

	/**
	 * Tests executing the environment info ability.
	 * @ticket 64146
	 */
	public function test_core_get_environment_info_executes(): void {
		$ability_data = wp_get_ability( self::ABILITY )->execute();

		$this->assertIsArray( $ability_data );
		$this->assertArrayHasKey( 'environment', $ability_data );
		$this->assertArrayHasKey( 'php_version', $ability_data );
		$this->assertArrayHasKey( 'db_server_info', $ability_data );
		$this->assertArrayHasKey( 'wp_version', $ability_data );
		$this->assertArrayHasKey( 'site_health', $ability_data );
		$this->assertSame( wp_get_environment_type(), $ability_data['environment'] );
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

		$result = wp_get_ability( self::ABILITY )->execute();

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

		$result = wp_get_ability( self::ABILITY )->execute();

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

		$result = wp_get_ability( self::ABILITY )->execute();

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	/**
	 * Tests that the `core/get-environment-info` ability is registered with the expected schema.
	 *
	 * @ticket 65355
	 */
	public function test_core_get_environment_info_ability_is_registered(): void {
		$ability = wp_get_ability( self::ABILITY );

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
		$result = wp_get_ability( self::ABILITY )->execute(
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
	 * Tests that duplicate field names are still accepted, as they were in WordPress 7.2.
	 *
	 * @ticket 65232
	 */
	public function test_core_get_environment_info_accepts_duplicate_fields(): void {
		$result = wp_get_ability( self::ABILITY )->execute(
			array(
				'fields' => array( 'php_version', 'php_version' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( array( 'php_version' ), array_keys( $result ) );
	}

	/**
	 * Tests that the `core/get-environment-info` ability rejects unknown field names via schema validation.
	 *
	 * @ticket 65355
	 */
	public function test_core_get_environment_info_rejects_invalid_fields(): void {
		$result = wp_get_ability( self::ABILITY )->execute(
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

		$ability       = wp_get_ability( self::ABILITY );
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

		$reads  = did_filter( 'pre_transient_' . WP_Site_Health::STATUS_RESULT_TRANSIENT );
		$result = wp_get_ability( self::ABILITY )->execute( array( 'fields' => array( 'php_version' ) ) );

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

		$ability = wp_get_ability( self::ABILITY );
		$result  = $ability->execute( array( 'fields' => array( 'site_health.highest_severity', 'site_health.counts' ) ) );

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
		$result = wp_get_ability( self::ABILITY )->execute( array( 'fields' => array( 'site_health' ) ) );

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
}
