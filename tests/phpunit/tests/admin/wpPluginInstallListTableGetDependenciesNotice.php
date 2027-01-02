<?php

/**
 * Tests for WP_Plugin_Install_List_Table::get_dependencies_notice().
 *
 * @group admin
 * @group plugins
 *
 * @covers WP_Plugin_Install_List_Table::get_dependencies_notice
 * @covers WP_Plugin_Install_List_Table::fetch_dependency_data
 * @covers WP_Plugin_Install_List_Table::get_more_details_link
 */
class Tests_Admin_wpPluginInstallListTableGetDependenciesNotice extends WP_UnitTestCase {

	/**
	 * The notice before the list of dependencies.
	 *
	 * @var string
	 */
	const NOTICE_START = '<div class="plugin-dependencies notice notice-alt notice-info inline"><p class="plugin-dependencies-explainer-text"><strong>Additional plugins are required</strong></p> ';

	/**
	 * The list table.
	 *
	 * @var WP_Plugin_Install_List_Table
	 */
	private $table;

	/**
	 * The original values of the globals and properties the tests change.
	 *
	 * @var array
	 */
	private $original = array();

	/**
	 * Slugs requested from the plugins API.
	 *
	 * @var string[]
	 */
	private $api_requests = array();

	/**
	 * Responses of the mocked plugins API, keyed by slug.
	 *
	 * @var array
	 */
	private $api_responses = array();

	/**
	 * Loads plugins_api(), which the Add Plugins screen loads.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
	}

	/**
	 * Sets up the list table, the Add Plugins screen and the plugins API mock.
	 */
	public function set_up() {
		parent::set_up();

		$this->original = array(
			'pagenow'             => $GLOBALS['pagenow'] ?? null,
			'current_screen'      => $GLOBALS['current_screen'] ?? null,
			'dependency_api_data' => $this->get_dependency_api_data(),
		);

		$this->table = _get_list_table( 'WP_Plugin_Install_List_Table', array( 'screen' => 'plugin-install' ) );

		$GLOBALS['pagenow'] = 'plugin-install.php';
		set_current_screen( 'plugin-install' );
		$this->set_dependency_api_data( array() );

		add_filter( 'plugins_api', array( $this, 'mock_plugins_api' ), 10, 3 );
	}

	/**
	 * Restores the globals and properties.
	 */
	public function tear_down() {
		$GLOBALS['pagenow']        = $this->original['pagenow'];
		$GLOBALS['current_screen'] = $this->original['current_screen'];
		$this->set_dependency_api_data( $this->original['dependency_api_data'] );

		parent::tear_down();
	}

	/**
	 * Tests that no notice is returned for a plugin without dependencies.
	 *
	 * @ticket 65819
	 *
	 * @dataProvider data_no_dependencies
	 *
	 * @param array $plugin_data The plugin data.
	 */
	public function test_should_return_empty_string_without_dependencies( $plugin_data ) {
		$this->assertSame( '', $this->get_dependencies_notice( $plugin_data ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_no_dependencies() {
		return array(
			'no requires_plugins key' => array( array( 'slug' => 'my-plugin' ) ),
			'empty array'             => array( array( 'requires_plugins' => array() ) ),
		);
	}

	/**
	 * Tests that a dependency is named from the stored dependency data.
	 *
	 * @ticket 65819
	 */
	public function test_should_name_dependency_from_dependency_data() {
		$this->set_dependency_api_data(
			array(
				'dep-one' => array(
					'name'    => 'Dep <b>&</b> "One"',
					'slug'    => 'dep-one',
					'version' => '1.0',
				),
			)
		);

		$this->assertSame(
			self::NOTICE_START . $this->get_named_dependency( 'Dep &lt;b&gt;&amp;&lt;/b&gt; &quot;One&quot;', 'dep-one' ) . '</div>',
			$this->get_dependencies_notice( array( 'requires_plugins' => array( 'dep-one' ) ) ),
			'The dependency should be named from the stored data.'
		);
		$this->assertSame( array(), $this->api_requests, 'The plugins API should not be requested.' );
	}

	/**
	 * Tests that the details link uses the slug of the stored dependency data.
	 *
	 * @ticket 65819
	 */
	public function test_should_use_slug_from_dependency_data() {
		$this->set_dependency_api_data(
			array(
				'dep-one' => array(
					'name'    => 'Dep One',
					'slug'    => 'dep-one-renamed',
					'version' => '1.0',
				),
			)
		);

		$this->assertSame(
			self::NOTICE_START . $this->get_named_dependency( 'Dep One', 'dep-one-renamed' ) . '</div>',
			$this->get_dependencies_notice( array( 'requires_plugins' => array( 'dep-one' ) ) )
		);
	}

	/**
	 * Tests that incomplete dependency data falls back to the plugins API.
	 *
	 * @ticket 65819
	 *
	 * @dataProvider data_incomplete_dependency_data
	 *
	 * @param array|false $dependency_data The stored dependency data, or false for none.
	 */
	public function test_should_fall_back_to_plugins_api_for_incomplete_dependency_data( $dependency_data ) {
		if ( false !== $dependency_data ) {
			$this->set_dependency_api_data( array( 'dep-one' => $dependency_data ) );
		}

		$this->api_responses['dep-one'] = (object) array(
			'name' => 'Dep One From API',
			'slug' => 'dep-one',
		);

		$this->assertSame(
			self::NOTICE_START . $this->get_named_dependency( 'Dep One From API', 'dep-one' ) . '</div>',
			$this->get_dependencies_notice( array( 'requires_plugins' => array( 'dep-one' ) ) ),
			'The dependency should be named from the plugins API.'
		);
		$this->assertSame( array( 'dep-one' ), $this->api_requests, 'The plugins API should be requested once.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_incomplete_dependency_data() {
		$complete = array(
			'name'    => 'Dep One',
			'slug'    => 'dep-one',
			'version' => '1.0',
		);

		return array(
			'no dependency data' => array( false ),
			'empty name'         => array( array_merge( $complete, array( 'name' => '' ) ) ),
			'empty slug'         => array( array_merge( $complete, array( 'slug' => '' ) ) ),
			'empty version'      => array( array_merge( $complete, array( 'version' => '' ) ) ),
			'no version'         => array( array_diff_key( $complete, array( 'version' => true ) ) ),
		);
	}

	/**
	 * Tests that the details link uses the slug returned by the plugins API.
	 *
	 * @ticket 65819
	 */
	public function test_should_use_slug_from_plugins_api() {
		$this->api_responses['dep-one'] = (object) array(
			'name' => 'Dep <i>One</i>',
			'slug' => 'renamed-dep',
		);

		$this->assertSame(
			self::NOTICE_START . $this->get_named_dependency( 'Dep &lt;i&gt;One&lt;/i&gt;', 'renamed-dep' ) . '</div>',
			$this->get_dependencies_notice( array( 'requires_plugins' => array( 'dep-one' ) ) )
		);
	}

	/**
	 * Tests that a dependency without a name is listed by its slug.
	 *
	 * @ticket 65819
	 *
	 * @dataProvider data_unnamed_api_responses
	 *
	 * @param string $response The plugins API response type.
	 */
	public function test_should_list_dependency_by_slug_without_name( $response ) {
		$this->api_responses['dep<one>'] = 'error' === $response
			? new WP_Error( 'plugins_api_failed', 'An error.' )
			: (object) array(
				'name' => '',
				'slug' => 'dep-one',
			);

		$this->assertSame(
			self::NOTICE_START . '<div class="plugin-dependency"><span class="plugin-dependency-name">dep&lt;one&gt;</span></div></div>',
			$this->get_dependencies_notice( array( 'requires_plugins' => array( 'dep<one>' ) ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_unnamed_api_responses() {
		return array(
			'API error'         => array( 'error' ),
			'API data, no name' => array( 'no name' ),
		);
	}

	/**
	 * Tests that every dependency is listed, in order.
	 *
	 * @ticket 65819
	 */
	public function test_should_list_all_dependencies_in_order() {
		$this->set_dependency_api_data(
			array(
				'dep-one' => array(
					'name'    => 'Dep One',
					'slug'    => 'dep-one',
					'version' => '1.0',
				),
			)
		);

		$this->api_responses['dep-two']   = (object) array(
			'name' => 'Dep Two',
			'slug' => 'dep-two',
		);
		$this->api_responses['dep-three'] = new WP_Error( 'plugins_api_failed', 'An error.' );

		$this->assertSame(
			self::NOTICE_START
				. $this->get_named_dependency( 'Dep One', 'dep-one' )
				. $this->get_named_dependency( 'Dep Two', 'dep-two' )
				. '<div class="plugin-dependency"><span class="plugin-dependency-name">dep-three</span></div>'
				. '</div>',
			$this->get_dependencies_notice( array( 'requires_plugins' => array( 'dep-one', 'dep-two', 'dep-three' ) ) ),
			'Each dependency should be listed in order.'
		);
		$this->assertSame( array( 'dep-two', 'dep-three' ), $this->api_requests, 'Only dependencies without stored data should be requested.' );
	}

	/**
	 * Tests that dependency lookups are deduplicated, cached (including misses), and request trimmed fields.
	 *
	 * @ticket 67119
	 */
	public function test_should_deduplicate_cache_and_trim_dependency_lookups() {
		$captured_fields = array();
		add_filter(
			'plugins_api_args',
			static function ( $args ) use ( &$captured_fields ) {
				$captured_fields[ $args->slug ] = $args->fields ?? null;
				return $args;
			}
		);

		$this->api_responses['dep-valid']   = (object) array(
			'name' => 'Dep Valid',
			'slug' => 'dep-valid',
		);
		$this->api_responses['dep-error']   = new WP_Error( 'plugins_api_failed', 'Plugin not found.' );
		$this->api_responses['dep-unnamed'] = (object) array(
			'name' => '',
			'slug' => 'dep-unnamed',
		);

		$first  = $this->get_dependencies_notice(
			array( 'requires_plugins' => array( 'dep-valid', 'dep-error', 'dep-valid', 'dep-unnamed' ) )
		);
		$second = $this->get_dependencies_notice(
			array( 'requires_plugins' => array( 'dep-valid', 'dep-error', 'dep-unnamed' ) )
		);

		$this->assertSame(
			array( 'dep-valid', 'dep-error', 'dep-unnamed' ),
			$this->api_requests,
			'Each dependency should be requested once across repeated calls.'
		);
		$this->assertStringContainsString( 'Dep Valid', $first );
		$this->assertStringContainsString( 'Dep Valid', $second );
		$this->assertStringContainsString( '<span class="plugin-dependency-name">dep-error</span></div>', $second );
		$this->assertStringContainsString( '<span class="plugin-dependency-name">dep-unnamed</span></div>', $second );

		foreach ( array( 'dep-valid', 'dep-error', 'dep-unnamed' ) as $slug ) {
			$this->assertIsArray( $captured_fields[ $slug ] );
			$this->assertSame( array( false ), array_values( array_unique( $captured_fields[ $slug ], SORT_REGULAR ) ) );
			foreach ( array( 'sections', 'versions', 'screenshots', 'banners', 'reviews', 'download_link', 'contributors' ) as $field ) {
				$this->assertArrayHasKey( $field, $captured_fields[ $slug ] );
				$this->assertFalse( $captured_fields[ $slug ][ $field ] );
			}
		}
	}

	/**
	 * Tests that display_rows() batches and deduplicates dependency lookups across cards.
	 *
	 * @ticket 67119
	 *
	 * @covers WP_Plugin_Install_List_Table::display_rows
	 */
	public function test_display_rows_should_batch_and_deduplicate_dependency_requests() {
		remove_filter( 'plugins_api', array( $this, 'mock_plugins_api' ), 10 );

		$this->set_dependency_api_data(
			array(
				'dep-stored' => array(
					'name'    => 'Dep Stored',
					'slug'    => 'dep-stored',
					'version' => '1.0.0',
				),
			)
		);

		$requested_slugs = array();
		$used_multiple   = array();
		$sections_flags  = array();

		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$requested_slugs, &$used_multiple, &$sections_flags ) {
				parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $params );
				$slug              = $params['request']['slug'] ?? '';
				$requested_slugs[] = $slug;
				$used_multiple[]   = in_array( 'wp_remote_request_multiple', wp_debug_backtrace_summary( null, 0, false ), true );
				$sections_flags[]  = $params['request']['fields']['sections'] ?? null;

				if ( 'dep-missing' === $slug ) {
					$body = array( 'error' => 'Plugin not found.' );
					$code = 404;
				} elseif ( 'dep-closed' === $slug ) {
					$body = array(
						'error'  => 'closed',
						'name'   => 'Closed Plugin Name',
						'slug'   => 'dep-closed',
						'closed' => true,
					);
					$code = 404;
				} else {
					$body = array(
						'name' => 'Name ' . $slug,
						'slug' => $slug,
					);
					$code = 200;
				}

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
					'response' => array(
						'code'    => $code,
						'message' => 200 === $code ? 'OK' : 'Not Found',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);

		$base_card = array(
			'version'           => '1.0.0',
			'author'            => 'Author',
			'short_description' => 'Description',
			'icons'             => array( 'default' => 'https://example.org/icon.png' ),
			'last_updated'      => '2026-01-01 00:00:00',
			'rating'            => 100,
			'num_ratings'       => 1,
			'active_installs'   => 100,
		);

		$this->table->items = array(
			array_merge(
				$base_card,
				array(
					'name'             => 'Card One',
					'slug'             => 'card-one',
					'requires_plugins' => array( 'dep-stored', 'dep-a', 'dep-missing' ),
				)
			),
			(object) array_merge(
				$base_card,
				array(
					'name'             => 'Card Two',
					'slug'             => 'card-two',
					'requires_plugins' => array( 'dep-a', 'dep-b', 'dep-missing' ),
				)
			),
			array_merge(
				$base_card,
				array(
					'name'             => 'Card Three',
					'slug'             => 'card-three',
					'requires_plugins' => array( 'dep-b', 'dep-closed' ),
				)
			),
		);

		ob_start();
		$this->table->display_rows();
		$output = ob_get_clean();

		$this->assertSame( array( 'dep-a', 'dep-missing', 'dep-b', 'dep-closed' ), $requested_slugs );
		$this->assertSame( array( true, true, true, true ), $used_multiple );
		$this->assertSame( array( '0', '0', '0', '0' ), $sections_flags );

		$this->assertStringContainsString( $this->get_named_dependency( 'Dep Stored', 'dep-stored' ), $output );
		$this->assertStringContainsString( $this->get_named_dependency( 'Name dep-a', 'dep-a' ), $output );
		$this->assertStringContainsString( $this->get_named_dependency( 'Name dep-b', 'dep-b' ), $output );
		$this->assertStringContainsString( '<div class="plugin-dependency"><span class="plugin-dependency-name">dep-missing</span></div>', $output );
		$this->assertStringContainsString( '<div class="plugin-dependency"><span class="plugin-dependency-name">dep-closed</span></div>', $output );
		$this->assertStringNotContainsString( 'Closed Plugin Name', $output );
	}

	/**
	 * Tests that a top-level batch error caches failures so slugs are not retried per card.
	 *
	 * @ticket 67119
	 */
	public function test_should_cache_failures_on_top_level_batch_error() {
		remove_filter( 'plugins_api', array( $this, 'mock_plugins_api' ), 10 );

		$http_calls = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$http_calls ) {
				++$http_calls;
				return new WP_Error( 'http_request_failed', 'Offline.' );
			}
		);

		set_error_handler( static fn() => true, E_USER_WARNING | E_USER_NOTICE );
		try {
			$first             = $this->get_dependencies_notice( array( 'requires_plugins' => array( 'dep-a', 'dep-b' ) ) );
			$calls_after_first = $http_calls;
			$second            = $this->get_dependencies_notice( array( 'requires_plugins' => array( 'dep-a', 'dep-b' ) ) );
		} finally {
			restore_error_handler();
		}

		$this->assertGreaterThan( 0, $calls_after_first );
		$this->assertSame( $calls_after_first, $http_calls, 'Failed batch slugs should not be retried.' );
		$this->assertSame( $first, $second );
		$this->assertStringContainsString( '<span class="plugin-dependency-name">dep-a</span></div>', $first );
		$this->assertStringContainsString( '<span class="plugin-dependency-name">dep-b</span></div>', $first );
	}

	/**
	 * Tests that a single uncached dependency uses a single-slug request.
	 *
	 * @ticket 67119
	 */
	public function test_should_use_single_slug_request_for_one_uncached_dependency() {
		remove_filter( 'plugins_api', array( $this, 'mock_plugins_api' ), 10 );

		$used_multiple = null;
		add_filter(
			'pre_http_request',
			static function () use ( &$used_multiple ) {
				$used_multiple = in_array( 'wp_remote_request_multiple', wp_debug_backtrace_summary( null, 0, false ), true );
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'name' => 'Only Dep',
							'slug' => 'only-dep',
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

		$notice = $this->get_dependencies_notice( array( 'requires_plugins' => array( 'only-dep' ) ) );

		$this->assertFalse( $used_multiple );
		$this->assertSame( self::NOTICE_START . $this->get_named_dependency( 'Only Dep', 'only-dep' ) . '</div>', $notice );
	}

	/**
	 * Returns the expected markup of a named dependency.
	 *
	 * @param string $escaped_name The escaped plugin name.
	 * @param string $slug         The plugin slug.
	 * @return string The markup.
	 */
	private function get_named_dependency( $escaped_name, $slug ) {
		$url = 'http://' . WP_TESTS_DOMAIN . '/wp-admin/' . ( is_multisite() ? 'network/' : '' )
			. 'plugin-install.php?tab=plugin-information&#038;plugin=' . $slug . '&#038;TB_iframe=true&#038;width=600&#038;height=550';

		return '<div class="plugin-dependency"><span class="plugin-dependency-name">' . $escaped_name . '</span> '
			. '<a href="' . $url . '" class="more-details-link thickbox open-plugin-details-modal" aria-label="More information about ' . $escaped_name . '" data-title="' . $escaped_name . '">More Details</a>'
			. '</div>';
	}

	/**
	 * Calls the protected get_dependencies_notice() method.
	 *
	 * @param array $plugin_data The plugin data.
	 * @return string The notice.
	 */
	private function get_dependencies_notice( $plugin_data ) {
		$method = new ReflectionMethod( $this->table, 'get_dependencies_notice' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( $this->table, $plugin_data );
	}

	/**
	 * Gets the stored dependency data of WP_Plugin_Dependencies.
	 *
	 * @return array|null The dependency data.
	 */
	private function get_dependency_api_data() {
		$property = new ReflectionProperty( 'WP_Plugin_Dependencies', 'dependency_api_data' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}

		return $property->getValue();
	}

	/**
	 * Sets the stored dependency data of WP_Plugin_Dependencies.
	 *
	 * @param array|null $value The dependency data.
	 */
	private function set_dependency_api_data( $value ) {
		$property = new ReflectionProperty( 'WP_Plugin_Dependencies', 'dependency_api_data' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}

		$property->setValue( null, $value );
	}

	/**
	 * Returns the mocked plugins API response for the requested slug.
	 *
	 * @param false|object|array $result The result object or array.
	 * @param string             $action The type of information being requested.
	 * @param object             $args   Plugin API arguments.
	 * @return object|WP_Error The mocked response.
	 */
	public function mock_plugins_api( $result, $action, $args ) {
		$this->api_requests[] = $args->slug;

		return $this->api_responses[ $args->slug ] ?? new WP_Error( 'plugins_api_failed', 'No mocked response.' );
	}
}
