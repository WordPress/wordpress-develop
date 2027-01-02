<?php
/**
 * Tests for the WP_Plugin_Dependencies::get_dependency_data() method.
 *
 * @package WordPress
 */

require_once __DIR__ . '/base.php';

/**
 * @group admin
 * @group plugins
 *
 * @covers WP_Plugin_Dependencies::get_dependency_data
 * @covers WP_Plugin_Dependencies::get_dependency_api_data
 */
class Tests_Admin_WPPluginDependencies_GetDependencyData extends WP_PluginDependencies_UnitTestCase {

	/**
	 * Tests that dependency data is retrieved.
	 *
	 * @ticket 22316
	 *
	 * @global string $pagenow The filename of the current screen.
	 */
	public function test_should_get_dependency_data() {
		global $pagenow;

		// Backup $pagenow.
		$old_pagenow = $pagenow;

		// Ensure is_admin() and screen checks pass.
		$pagenow = 'plugins.php';
		set_current_screen( 'plugins.php' );

		$expected = array( 'name' => 'Dependency 1' );
		$this->set_property_value( 'dependency_api_data', array( 'dependency' => $expected ) );

		$actual = self::$instance::get_dependency_data( 'dependency' );

		// Restore $pagenow.
		$pagenow = $old_pagenow;

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Tests that false is returned when no dependency data exists.
	 *
	 * @ticket 22316
	 *
	 * @global string $pagenow The filename of the current screen.
	 */
	public function test_should_return_false_when_no_dependency_data_exists() {
		global $pagenow;

		// Backup $pagenow.
		$old_pagenow = $pagenow;

		// Ensure is_admin() and screen checks pass.
		$pagenow = 'plugins.php';
		set_current_screen( 'plugins.php' );

		$this->set_property_value( 'dependency_api_data', array() );

		$actual = self::$instance::get_dependency_data( 'dependency' );

		// Restore $pagenow.
		$pagenow = $old_pagenow;

		$this->assertFalse( $actual );
	}

	/**
	 * Tests that a 'slug' key in the Plugins API response object is not assumed.
	 *
	 * @ticket 60540
	 */
	public function test_should_not_assume_a_slug_key_exists_in_the_response() {
		global $pagenow;

		// Backup $pagenow.
		$old_pagenow = $pagenow;

		// Ensure is_admin() and screen checks pass.
		$pagenow = 'plugins.php';
		set_current_screen( 'plugins.php' );

		add_filter(
			'plugins_api',
			static function ( $bypass, $action, $args ) {
				if ( 'plugin_information' === $action && isset( $args->slug ) && 'dependency' === $args->slug ) {
					$bypass = (object) array( 'name' => 'Dependency 1' );
				}
				return $bypass;
			},
			10,
			3
		);

		$this->set_property_value(
			'plugins',
			array(
				'dependent/dependent.php' => array(
					'Name'            => 'Dependent',
					'RequiresPlugins' => 'dependency',
				),
			)
		);

		self::$instance->initialize();

		$actual = $this->get_property_value( 'dependency_api_data' );

		// Restore $pagenow.
		$pagenow = $old_pagenow;

		$this->assertSame(
			array(
				'dependency' => array(
					'name'     => 'Dependency 1',
					'external' => true,
					'Name'     => 'Dependency 1',
				),
			),
			$actual
		);
	}

	/**
	 * Tests that multiple uncached or expired dependencies are batched and stored in one transient write.
	 *
	 * @ticket 67119
	 *
	 * @global string $pagenow The filename of the current screen.
	 */
	public function test_should_batch_multiple_dependencies_and_write_transient_once() {
		global $pagenow;

		$old_pagenow = $pagenow;
		$pagenow     = 'plugins.php';
		set_current_screen( 'plugins.php' );

		set_site_transient(
			'wp_plugin_dependencies_plugin_data',
			array(
				'dep-cached'  => array(
					'name'         => 'Cached Dep',
					'Name'         => 'Cached Dep',
					'slug'         => 'dep-cached',
					'last_updated' => '2026-01-01',
				),
				'dep-expired' => array(
					'name'         => 'Stale Dep',
					'Name'         => 'Stale Dep',
					'slug'         => 'dep-expired',
					'last_updated' => '2025-01-01',
				),
			),
			0
		);
		set_site_transient( 'wp_plugin_dependencies_plugin_timeout_dep-cached', true, 12 * HOUR_IN_SECONDS );

		$filtered_slugs  = array();
		$requested_slugs = array();
		$used_multiple   = array();
		$captured_fields = array();
		$transient_sets  = 0;

		add_filter(
			'plugins_api',
			static function ( $bypass, $action, $args ) use ( &$filtered_slugs, &$captured_fields ) {
				$filtered_slugs[]               = $args->slug;
				$captured_fields[ $args->slug ] = $args->fields ?? null;
				return $bypass;
			},
			10,
			3
		);

		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$requested_slugs, &$used_multiple ) {
				parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $params );
				$slug              = $params['request']['slug'] ?? '';
				$requested_slugs[] = $slug;
				$used_multiple[]   = in_array( 'wp_remote_request_multiple', wp_debug_backtrace_summary( null, 0, false ), true );

				if ( 'dep-missing' === $slug ) {
					return array(
						'headers'  => array(),
						'body'     => wp_json_encode( array( 'error' => 'Plugin not found.' ) ),
						'response' => array(
							'code'    => 404,
							'message' => 'Not Found',
						),
						'cookies'  => array(),
					);
				}

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'name'         => 'Fresh ' . $slug,
							'slug'         => $slug,
							'last_updated' => '2026-06-01',
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);

		add_filter(
			'pre_set_site_transient_wp_plugin_dependencies_plugin_data',
			static function ( $value ) use ( &$transient_sets ) {
				++$transient_sets;
				return $value;
			}
		);

		$this->set_property_value(
			'plugins',
			array(
				'dependent-one/dependent-one.php' => array(
					'Name'            => 'Dependent One',
					'RequiresPlugins' => 'dep-cached, dep-a, dep-missing',
				),
				'dependent-two/dependent-two.php' => array(
					'Name'            => 'Dependent Two',
					'RequiresPlugins' => 'dep-a, dep-b, dep-expired',
				),
			)
		);

		try {
			self::$instance::initialize();
		} finally {
			$pagenow = $old_pagenow;
		}

		$actual = $this->get_property_value( 'dependency_api_data' );

		$this->assertSameSets( array( 'dep-a', 'dep-b', 'dep-expired', 'dep-missing' ), $filtered_slugs );
		$this->assertSameSets( array( 'dep-a', 'dep-b', 'dep-expired', 'dep-missing' ), $requested_slugs );
		$this->assertSame( array( true, true, true, true ), $used_multiple );
		$this->assertSame( 1, $transient_sets, 'The dependency data transient should be written once.' );

		foreach ( $captured_fields as $fields ) {
			$this->assertSame(
				array(
					'short_description' => true,
					'icons'             => true,
				),
				$fields
			);
		}

		$this->assertSame( array( 'dep-a', 'dep-b', 'dep-cached', 'dep-expired' ), array_keys( $actual ) );
		$this->assertSame( 'Cached Dep', $actual['dep-cached']['Name'] );
		$this->assertSame( 'Fresh dep-a', $actual['dep-a']['Name'] );
		$this->assertSame( 'Fresh dep-b', $actual['dep-b']['Name'] );
		$this->assertSame( 'Fresh dep-expired', $actual['dep-expired']['Name'] );
		$this->assertArrayNotHasKey( 'dep-missing', $actual );
	}

	/**
	 * Tests that a top-level WP_Error from a batched lookup is handled without losing cached data.
	 *
	 * @ticket 67119
	 *
	 * @global string $pagenow The filename of the current screen.
	 */
	public function test_should_handle_top_level_wp_error_when_batching() {
		global $pagenow;

		$old_pagenow = $pagenow;
		$pagenow     = 'plugins.php';
		set_current_screen( 'plugins.php' );

		set_site_transient(
			'wp_plugin_dependencies_plugin_data',
			array(
				'dep-cached' => array(
					'name'         => 'Cached Dep',
					'Name'         => 'Cached Dep',
					'slug'         => 'dep-cached',
					'last_updated' => '2026-01-01',
				),
			),
			0
		);
		set_site_transient( 'wp_plugin_dependencies_plugin_timeout_dep-cached', true, 12 * HOUR_IN_SECONDS );

		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'http_request_failed', 'Connection timed out.' );
			}
		);

		$transient_sets = 0;
		add_filter(
			'pre_set_site_transient_wp_plugin_dependencies_plugin_data',
			static function ( $value ) use ( &$transient_sets ) {
				++$transient_sets;
				return $value;
			}
		);

		$this->set_property_value(
			'plugins',
			array(
				'dependent/dependent.php' => array(
					'Name'            => 'Dependent',
					'RequiresPlugins' => 'dep-cached, dep-a, dep-b',
				),
			)
		);

		set_error_handler( static fn() => true, E_USER_WARNING | E_USER_NOTICE );
		try {
			self::$instance::initialize();
		} finally {
			restore_error_handler();
			$pagenow = $old_pagenow;
		}

		$actual = $this->get_property_value( 'dependency_api_data' );

		$this->assertSame( array( 'dep-cached' ), array_keys( $actual ) );
		$this->assertSame( 1, $transient_sets );
	}

	/**
	 * Tests that a single uncached dependency uses a single-slug request and writes the transient once.
	 *
	 * @ticket 67119
	 *
	 * @global string $pagenow The filename of the current screen.
	 */
	public function test_should_use_single_slug_request_for_single_uncached_dependency() {
		global $pagenow;

		$old_pagenow = $pagenow;
		$pagenow     = 'plugins.php';
		set_current_screen( 'plugins.php' );

		$used_multiple  = null;
		$transient_sets = 0;

		add_filter(
			'pre_http_request',
			static function () use ( &$used_multiple ) {
				$used_multiple = in_array( 'wp_remote_request_multiple', wp_debug_backtrace_summary( null, 0, false ), true );
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'name'         => 'Single Dep',
							'slug'         => 'dep-single',
							'last_updated' => '2026-06-01',
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			}
		);

		add_filter(
			'pre_set_site_transient_wp_plugin_dependencies_plugin_data',
			static function ( $value ) use ( &$transient_sets ) {
				++$transient_sets;
				return $value;
			}
		);

		$this->set_property_value(
			'plugins',
			array(
				'dependent/dependent.php' => array(
					'Name'            => 'Dependent',
					'RequiresPlugins' => 'dep-single',
				),
			)
		);

		try {
			self::$instance::initialize();
		} finally {
			$pagenow = $old_pagenow;
		}

		$actual = $this->get_property_value( 'dependency_api_data' );

		$this->assertFalse( $used_multiple );
		$this->assertSame( 1, $transient_sets );
		$this->assertSame( 'Single Dep', $actual['dep-single']['Name'] );
	}
}
