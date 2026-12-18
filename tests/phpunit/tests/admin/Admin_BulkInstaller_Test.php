<?php
/**
 * Tests for Plugin_Upgrader::bulk_install() and Theme_Upgrader::bulk_install().
 *
 * @package WordPress
 * @subpackage UnitTests
 */

/**
 * Tests bulk plugin and theme installation with concurrent package prefetching.
 *
 * @group admin
 * @group upgrade
 *
 * @covers Plugin_Upgrader::bulk_install
 * @covers Theme_Upgrader::bulk_install
 * @covers WP_Upgrader::defer_default_process_complete_actions
 * @covers WP_Upgrader::restore_default_process_complete_actions
 */
class Admin_BulkInstaller_Test extends WP_UnitTestCase {

	/**
	 * Temporary files to remove after each test.
	 *
	 * @var string[]
	 */
	private $temp_files = array();

	/**
	 * Temporary directories to remove after each test.
	 *
	 * @var string[]
	 */
	private $temp_dirs = array();

	/**
	 * Original $GLOBALS['wp_theme_directories'] value.
	 *
	 * @var mixed
	 */
	private $original_theme_directories = null;

	/**
	 * Whether $GLOBALS['wp_theme_directories'] was modified by the test.
	 *
	 * @var bool
	 */
	private $modified_theme_directories = false;

	/**
	 * Loads the upgrader and theme admin API files.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
	}

	/**
	 * Saves theme directory state and removes default update-check hooks.
	 */
	public function set_up() {
		parent::set_up();

		$this->original_theme_directories = $GLOBALS['wp_theme_directories'] ?? null;
		$this->modified_theme_directories = false;

		remove_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );
		remove_action( 'upgrader_process_complete', 'wp_version_check' );
		remove_action( 'upgrader_process_complete', 'wp_update_plugins' );
		remove_action( 'upgrader_process_complete', 'wp_update_themes' );
	}

	/**
	 * Cleans up temporary files, directories, caches, and transients after each test.
	 */
	public function tear_down() {
		foreach ( $this->temp_files as $file ) {
			if ( is_string( $file ) && file_exists( $file ) ) {
				unlink( $file );
			}
		}
		$this->temp_files = array();

		foreach ( $this->temp_dirs as $dir ) {
			$this->remove_directory( $dir );
		}
		$this->temp_dirs = array();

		if ( $this->modified_theme_directories ) {
			$GLOBALS['wp_theme_directories'] = $this->original_theme_directories;
			delete_site_transient( 'theme_roots' );
			search_theme_directories( true );
		}

		wp_clean_plugins_cache( true );
		delete_site_transient( 'update_core' );
		delete_site_transient( 'update_themes' );

		parent::tear_down();
	}

	/**
	 * Tests that Plugin_Upgrader::bulk_install() prefetches remote packages before the
	 * loop, preserves caller keys, runs filters once with original URLs, passes install
	 * options, and hooks check_package() only during each installation.
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_prefetches_and_preserves_keys_and_filters() {
		$events            = array();
		$requested_urls    = array();
		$unpack_calls      = array();
		$install_calls     = array();
		$options_seen      = array();
		$pre_download_seen = array();
		$check_hooked      = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( &$options_seen ) {
				$options_seen[] = $options['package'];
				return $options;
			}
		);

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader, $hook_extra ) use ( &$pre_download_seen ) {
				$pre_download_seen[] = array(
					'package'        => $package,
					'update_current' => $upgrader->update_current,
					'update_count'   => $upgrader->update_count,
					'hook_extra'     => $hook_extra,
				);
				return $reply;
			},
			10,
			4
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader(
			Plugin_Upgrader::class,
			$skin,
			$unpack_calls,
			$events,
			static function ( $args, $instance ) use ( &$install_calls, &$check_hooked ) {
				$install_calls[]  = $args;
				$check_hooked[]   = has_filter( 'upgrader_source_selection', array( $instance, 'check_package' ) );
				$result           = array(
					'destination'      => $args['destination'],
					'destination_name' => 'plugin-' . count( $install_calls ),
				);
				$instance->result = $result;
				return $result;
			}
		);

		$results = $upgrader->bulk_install(
			array(
				'alpha' => $url_a,
				'beta'  => $url_b,
			),
			array( 'clear_update_cache' => false )
		);

		$this->assertTrue( $upgrader->bulk );
		$this->assertSame( array( 'alpha', 'beta' ), array_keys( $results ) );
		$this->assertSame( 'plugin-1', $results['alpha']['destination_name'] );
		$this->assertSame( 'plugin-2', $results['beta']['destination_name'] );

		$http_a       = array_search( 'http:' . $url_a, $events, true );
		$http_b       = array_search( 'http:' . $url_b, $events, true );
		$first_before = array_search( 'before', $events, true );

		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $first_before );
		$this->assertLessThan( $first_before, $http_a );
		$this->assertLessThan( $first_before, $http_b );

		$this->assertSame( array( $url_a, $url_b ), $requested_urls );
		$this->assertSame( array( $url_a, $url_b ), $options_seen );
		$this->assertSame(
			array(
				array(
					'package'        => $url_a,
					'update_current' => 1,
					'update_count'   => 2,
					'hook_extra'     => array(
						'type'   => 'plugin',
						'action' => 'install',
					),
				),
				array(
					'package'        => $url_b,
					'update_current' => 2,
					'update_count'   => 2,
					'hook_extra'     => array(
						'type'   => 'plugin',
						'action' => 'install',
					),
				),
			),
			$pre_download_seen
		);

		$this->assertCount( 2, $unpack_calls );
		$this->assertTrue( $unpack_calls[0]['delete_package'] );
		$this->assertTrue( $unpack_calls[1]['delete_package'] );
		$this->assertSame( 'Payload for ' . $url_a, $unpack_calls[0]['contents'] );
		$this->assertSame( 'Payload for ' . $url_b, $unpack_calls[1]['contents'] );

		foreach ( $install_calls as $call ) {
			$this->assertSame( WP_PLUGIN_DIR, $call['destination'] );
			$this->assertFalse( $call['clear_destination'] );
			$this->assertTrue( $call['abort_if_destination_exists'] );
			$this->assertTrue( $call['clear_working'] );
			$this->assertSame(
				array(
					'type'   => 'plugin',
					'action' => 'install',
				),
				$call['hook_extra']
			);
		}

		$this->assertSame( array( 10, 10 ), $check_hooked );
		$this->assertFalse( has_filter( 'upgrader_source_selection', array( $upgrader, 'check_package' ) ) );

		$counts = array_count_values( $events );
		$this->assertSame( 1, $counts['header'] );
		$this->assertSame( 1, $counts['bulk_header'] );
		$this->assertSame( 1, $counts['bulk_footer'] );
		$this->assertSame( 1, $counts['footer'] );
	}

	/**
	 * Tests that Plugin_Upgrader::bulk_install() fires upgrader_process_complete once per
	 * item with plugin_info() pointing at that item, and defers clearing update_plugins
	 * until after the loop.
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_fires_process_complete_per_item_with_plugin_info() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$completed      = array();
		$transient_seen = array();

		$slug_a = 'bulk-install-alpha-' . wp_generate_password( 6, false );
		$slug_b = 'bulk-install-beta-' . wp_generate_password( 6, false );
		$url_a  = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b  = 'https://downloads.wordpress.org/plugin/beta.zip';

		// Prime an empty cache entry to confirm the plugin list cache is refreshed for listeners.
		get_plugins( '/' . $slug_a );

		$sentinel = (object) array( 'last_checked' => time() );
		set_site_transient( 'update_plugins', $sentinel );

		$this->mock_http_downloads( $requested_urls, $events );

		add_action(
			'upgrader_process_complete',
			static function ( $upgrader, $hook_extra ) use ( &$completed, &$transient_seen ) {
				$completed[]      = array(
					'plugin_info' => $upgrader->plugin_info(),
					'hook_extra'  => $hook_extra,
				);
				$transient_seen[] = false !== get_site_transient( 'update_plugins' );
			},
			10,
			2
		);

		$slugs    = array( $slug_a, $slug_b );
		$index    = 0;
		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader(
			Plugin_Upgrader::class,
			$skin,
			$unpack_calls,
			$events,
			function ( $args, $instance ) use ( $slugs, &$index ) {
				$slug = $slugs[ $index++ ];
				$dir  = WP_PLUGIN_DIR . '/' . $slug;
				mkdir( $dir );
				$this->temp_dirs[] = $dir;
				file_put_contents( $dir . '/' . $slug . '.php', "<?php\n/*\n * Plugin Name: {$slug}\n * Version: 1.0.0\n */\n" );

				$result           = array(
					'destination'      => $dir . '/',
					'destination_name' => $slug,
				);
				$instance->result = $result;
				return $result;
			}
		);

		$upgrader->bulk_install( array( $url_a, $url_b ) );

		$this->assertSame(
			array(
				array(
					'plugin_info' => $slug_a . '/' . $slug_a . '.php',
					'hook_extra'  => array(
						'type'   => 'plugin',
						'action' => 'install',
					),
				),
				array(
					'plugin_info' => $slug_b . '/' . $slug_b . '.php',
					'hook_extra'  => array(
						'type'   => 'plugin',
						'action' => 'install',
					),
				),
			),
			$completed
		);

		$this->assertSame( array( true, true ), $transient_seen );
		$this->assertFalse( get_site_transient( 'update_plugins' ) );

		// Confirm clear_update_cache => false leaves update_plugins intact.
		set_site_transient( 'update_plugins', $sentinel );
		$upgrader->bulk_install( array(), array( 'clear_update_cache' => false ) );
		$this->assertNotFalse( get_site_transient( 'update_plugins' ) );
	}

	/**
	 * Tests that default upgrader_process_complete actions are deferred during the loop,
	 * restored at their original priorities, and invoked once afterward (only when
	 * originally attached).
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_defers_default_process_complete_actions() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$hooked_in_loop = array();
		$source_intact  = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		// Attach three of the four defaults (leaving wp_update_themes unattached).
		add_action( 'upgrader_process_complete', 'wp_version_check', 10, 0 );
		add_action( 'upgrader_process_complete', 'wp_update_plugins', 12, 0 );
		add_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );

		$custom_source_filter = static function ( $source ) {
			return $source;
		};
		add_filter( 'upgrader_source_selection', $custom_source_filter );

		delete_site_transient( 'update_core' );
		delete_site_transient( 'update_themes' );
		set_site_transient(
			'update_plugins',
			(object) array(
				'last_checked' => time(),
				'response'     => array(),
				'translations' => array(),
			)
		);

		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( &$requested_urls, &$events, $url_a, $url_b ) {
				if ( $url === $url_a || $url === $url_b ) {
					$requested_urls[] = $url;
					$events[]         = 'http:' . $url;
					file_put_contents( $parsed_args['filename'], 'Payload for ' . $url );
					$this->temp_files[] = $parsed_args['filename'];
					$this->temp_files[] = substr( $parsed_args['filename'], 0, -4 ) . '.zip';
					return array(
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'headers'  => array( 'content-type' => 'application/zip' ),
					);
				}

				if ( str_contains( $url, 'api.wordpress.org/core/version-check' ) ) {
					$events[] = 'deferred:wp_version_check';
					return array(
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'headers'  => array(),
						'body'     => wp_json_encode(
							array(
								'offers'       => array(),
								'translations' => array(),
							)
						),
					);
				}

				if ( str_contains( $url, 'api.wordpress.org/plugins/update-check' ) ) {
					$events[] = 'deferred:wp_update_plugins';
					return array(
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'headers'  => array(),
						'body'     => wp_json_encode(
							array(
								'plugins'      => array(),
								'no_update'    => array(),
								'translations' => array(
									array(
										'type'       => 'plugin',
										'slug'       => 'alpha',
										'language'   => 'de_DE',
										'version'    => '1.0.0',
										'updated'    => '2026-01-01 00:00:00',
										'package'    => 'https://downloads.wordpress.org/translation/plugin/alpha/1.0.0/de_DE.zip',
										'autoupdate' => true,
									),
								),
							)
						),
					);
				}

				if ( str_contains( $url, 'api.wordpress.org/themes/update-check' ) ) {
					$events[] = 'deferred:wp_update_themes';
					return array(
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'headers'  => array(),
						'body'     => wp_json_encode(
							array(
								'themes'       => array(),
								'no_update'    => array(),
								'translations' => array(),
							)
						),
					);
				}

				return new WP_Error( 'unexpected_http', 'Unexpected request: ' . $url );
			},
			10,
			3
		);

		add_filter( 'automatic_updates_is_vcs_checkout', '__return_false' );
		add_filter(
			'async_update_translation',
			static function () use ( &$events ) {
				$events[] = 'deferred:async_upgrade';
				return false;
			}
		);

		add_action(
			'upgrader_process_complete',
			static function () use ( &$events, &$hooked_in_loop, &$source_intact, $custom_source_filter ) {
				$events[]         = 'complete';
				$hooked_in_loop[] = array(
					has_action( 'upgrader_process_complete', 'wp_version_check' ),
					has_action( 'upgrader_process_complete', 'wp_update_plugins' ),
					has_action( 'upgrader_process_complete', 'wp_update_themes' ),
					has_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ) ),
				);
				$source_intact[]  = has_filter( 'upgrader_source_selection', $custom_source_filter );
			}
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$upgrader->bulk_install( array( $url_a, $url_b ) );

		$this->assertSame(
			array(
				array( false, false, false, false ),
				array( false, false, false, false ),
			),
			$hooked_in_loop
		);
		$this->assertSame( array( 10, 10 ), $source_intact );

		// Restored at original priorities; unattached action remains unattached.
		$this->assertSame( 10, has_action( 'upgrader_process_complete', 'wp_version_check' ) );
		$this->assertSame( 12, has_action( 'upgrader_process_complete', 'wp_update_plugins' ) );
		$this->assertFalse( has_action( 'upgrader_process_complete', 'wp_update_themes' ) );
		$this->assertSame( 20, has_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ) ) );

		// Deferred actions ran once each, in priority order, after both completions.
		$deferred_events = array_values(
			array_filter(
				$events,
				static function ( $event ) {
					return 'complete' === $event || str_starts_with( $event, 'deferred:' );
				}
			)
		);
		$this->assertSame(
			array(
				'complete',
				'complete',
				'deferred:wp_version_check',
				'deferred:wp_update_plugins',
				'deferred:async_upgrade',
			),
			$deferred_events
		);
	}

	/**
	 * Tests that deferred default actions are restored without being invoked when no
	 * package reaches installation.
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_does_not_invoke_deferred_actions_when_all_downloads_fail() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		add_action( 'upgrader_process_complete', 'wp_update_plugins', 10, 0 );
		delete_site_transient( 'update_plugins' );

		$not_found = array(
			'response' => array(
				'code'    => 404,
				'message' => 'Not Found',
			),
			'headers'  => array(),
		);
		$this->mock_http_downloads(
			$requested_urls,
			$events,
			array(
				$url_a => $not_found,
				$url_b => $not_found,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$results = $upgrader->bulk_install( array( $url_a, $url_b ) );

		$this->assertWPError( $results[0] );
		$this->assertWPError( $results[1] );
		$this->assertSame( array( $url_a, $url_b ), $requested_urls );
		$this->assertSame( 10, has_action( 'upgrader_process_complete', 'wp_update_plugins' ) );
	}

	/**
	 * Tests overwrite_package, upgrader_overwrote_package, and per-item result isolation
	 * across download failures and install_package() failures.
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_overwrite_package_and_failure_isolation() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$install_calls  = array();
		$overwritten    = array();
		$completed      = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';
		$url_c = 'https://downloads.wordpress.org/plugin/gamma.zip';

		$this->mock_http_downloads(
			$requested_urls,
			$events,
			array(
				$url_b => array(
					'response' => array(
						'code'    => 404,
						'message' => 'Not Found',
					),
					'headers'  => array(),
				),
			)
		);

		add_action(
			'upgrader_process_complete',
			static function ( $upgrader ) use ( &$completed ) {
				$completed[] = $upgrader->plugin_info();
			}
		);

		add_action(
			'upgrader_overwrote_package',
			static function ( $package, $data, $type ) use ( &$overwritten ) {
				$overwritten[] = array( $package, $data, $type );
			},
			10,
			3
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader(
			Plugin_Upgrader::class,
			$skin,
			$unpack_calls,
			$events,
			static function ( $args, $instance ) use ( &$install_calls ) {
				$install_calls[] = $args;
				if ( 1 === count( $install_calls ) ) {
					$instance->new_plugin_data = array( 'Name' => 'Alpha' );
					$result                    = array(
						'destination'      => WP_PLUGIN_DIR . '/custom-internationalized-plugin/',
						'destination_name' => 'custom-internationalized-plugin',
					);
					$instance->result          = $result;
					return $result;
				}

				return new WP_Error( 'folder_exists', 'Destination folder already exists.' );
			}
		);

		$results = $upgrader->bulk_install(
			array( $url_a, $url_b, $url_c ),
			array(
				'clear_update_cache' => false,
				'overwrite_package'  => true,
			)
		);

		$this->assertIsArray( $results[0] );
		$this->assertWPError( $results[1] );
		$this->assertSame( 'download_failed', $results[1]->get_error_code() );
		$this->assertWPError( $results[2] );
		$this->assertSame( 'folder_exists', $results[2]->get_error_code() );

		$this->assertTrue( $install_calls[0]['clear_destination'] );
		$this->assertFalse( $install_calls[0]['abort_if_destination_exists'] );

		// Fired for item 0 (success) and item 2 (install_package error, reset result), not item 1 (download error).
		$this->assertSame(
			array( 'custom-internationalized-plugin/custom-internationalized-plugin.php', false ),
			$completed
		);
		$this->assertSame(
			array(
				array( $url_a, array( 'Name' => 'Alpha' ), 'plugin' ),
			),
			$overwritten
		);
	}

	/**
	 * Tests that Plugin_Upgrader::bulk_install() returns false on initial fs_connect()
	 * failure and cleans up unconsumed prefetched files on mid-loop abort.
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_fs_connect_failure_and_early_abort_cleanup() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events, null, false );
		$upgrader->method( 'fs_connect' )->willReturn( false );

		$this->assertFalse( $upgrader->bulk_install( array( $url_a, $url_b ) ) );
		$this->assertSame( array( 'header', 'footer' ), $events );

		// Mid-loop abort after prefetching.
		$events           = array();
		$downloaded_paths = array();
		$this->mock_http_downloads( $requested_urls, $events, array(), $downloaded_paths );

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events, null, false );
		$upgrader->method( 'fs_connect' )->willReturnOnConsecutiveCalls( true, false );

		$results = $upgrader->bulk_install(
			array( $url_a, $url_b ),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array( 0 => false ), $results );
		$this->assertCount( 2, $downloaded_paths );
		foreach ( $downloaded_paths as $path ) {
			$this->assertFileDoesNotExist( $path );
			$this->assertFileDoesNotExist( substr( $path, 0, -4 ) . '.zip' );
		}
	}

	/**
	 * Tests that fewer than two remote packages are not prefetched and local files are kept.
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_single_remote_and_local_does_not_prefetch() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$local_file         = wp_tempnam( 'local-plugin.zip' );
		$this->temp_files[] = $local_file;
		file_put_contents( $local_file, 'local-zip' );

		$url = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$this->mock_http_downloads( $requested_urls, $events );

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$results = $upgrader->bulk_install(
			array( $local_file, $url ),
			array( 'clear_update_cache' => false )
		);

		$this->assertCount( 2, $results );
		$this->assertFalse( $unpack_calls[0]['delete_package'] );
		$this->assertFileExists( $local_file );
		$this->assertTrue( $unpack_calls[1]['delete_package'] );

		$first_before = array_search( 'before', $events, true );
		$http_pos     = array_search( 'http:' . $url, $events, true );
		$this->assertIsInt( $first_before );
		$this->assertIsInt( $http_pos );
		$this->assertGreaterThan( $first_before, $http_pos );
	}

	/**
	 * Tests that subclasses overriding download_package() skip prefetching in bulk_install().
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_skips_prefetch_when_download_package_overridden() {
		$events         = array();
		$requested_urls = array();
		$override_calls = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		$skin     = $this->create_skin( $events );
		$upgrader = new class( $skin, $override_calls ) extends Plugin_Upgrader {
			/** @var string[] */
			private $override_calls;

			public function __construct( $skin, array &$override_calls ) {
				$this->override_calls = &$override_calls;
				parent::__construct( $skin );
			}

			public function fs_connect( $directories = array(), $allow_relaxed_file_ownership = false ) {
				return true;
			}

			public function download_package( $package, $check_signatures = false, $hook_extra = array() ) {
				$this->override_calls[] = $package;
				return '/tmp/custom-package.zip';
			}

			public function unpack_package( $package, $delete_package = true ) {
				return '/tmp/custom-working';
			}

			public function install_package( $args = array() ) {
				$this->result = array( 'destination' => $args['destination'] );
				return $this->result;
			}
		};

		$results = $upgrader->bulk_install(
			array( $url_a, $url_b ),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array(), $requested_urls );
		$this->assertSame( array( $url_a, $url_b ), $override_calls );
		$this->assertIsArray( $results[0] );
		$this->assertIsArray( $results[1] );
	}

	/**
	 * Tests that Theme_Upgrader::bulk_install() prefetches remote packages, fires
	 * upgrader_process_complete per item with accurate theme_info(), and fires
	 * upgrader_overwrote_package when overwrite_package is true.
	 *
	 * @ticket 67112
	 */
	public function test_theme_bulk_install_prefetches_and_fires_process_complete_per_item() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$completed      = array();
		$overwritten    = array();

		$theme_root = $this->create_temp_theme_root();
		$url_a      = 'https://downloads.wordpress.org/theme/alpha.zip';
		$url_b      = 'https://downloads.wordpress.org/theme/beta.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_action(
			'upgrader_process_complete',
			static function ( $upgrader, $hook_extra ) use ( &$completed ) {
				$info        = $upgrader->theme_info();
				$completed[] = array(
					'stylesheet' => $info ? $info->get_stylesheet() : false,
					'hook_extra' => $hook_extra,
				);
			},
			10,
			2
		);

		add_action(
			'upgrader_overwrote_package',
			static function ( $package, $data, $type ) use ( &$overwritten ) {
				$overwritten[] = array( $package, $data, $type );
			},
			10,
			3
		);

		$slugs    = array( 'alpha', 'beta' );
		$index    = 0;
		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader(
			Theme_Upgrader::class,
			$skin,
			$unpack_calls,
			$events,
			function ( $args, $instance ) use ( $theme_root, $slugs, &$index ) {
				$slug = $slugs[ $index++ ];
				$this->write_theme( $theme_root, $slug, ucfirst( $slug ) );
				$instance->new_theme_data = array( 'Name' => ucfirst( $slug ) );
				$result                   = array(
					'destination'      => $theme_root . '/' . $slug . '/',
					'destination_name' => $slug,
				);
				$instance->result         = $result;
				return $result;
			}
		);

		$results = $upgrader->bulk_install(
			array(
				'alpha' => $url_a,
				'beta'  => $url_b,
			),
			array(
				'clear_update_cache' => false,
				'overwrite_package'  => true,
			)
		);

		$this->assertSame( array( 'alpha', 'beta' ), array_keys( $results ) );

		$http_a       = array_search( 'http:' . $url_a, $events, true );
		$http_b       = array_search( 'http:' . $url_b, $events, true );
		$first_before = array_search( 'before', $events, true );
		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $first_before );
		$this->assertLessThan( $first_before, $http_a );
		$this->assertLessThan( $first_before, $http_b );

		$this->assertSame(
			array(
				array(
					'stylesheet' => 'alpha',
					'hook_extra' => array(
						'type'   => 'theme',
						'action' => 'install',
					),
				),
				array(
					'stylesheet' => 'beta',
					'hook_extra' => array(
						'type'   => 'theme',
						'action' => 'install',
					),
				),
			),
			$completed
		);

		$this->assertSame(
			array(
				array( $url_a, array( 'Name' => 'Alpha' ), 'theme' ),
				array( $url_b, array( 'Name' => 'Beta' ), 'theme' ),
			),
			$overwritten
		);
	}

	/**
	 * Tests that installing a child theme before its parent in the same batch does not
	 * query themes_api() or install the parent twice.
	 *
	 * @ticket 67112
	 */
	public function test_theme_bulk_install_child_and_parent_in_same_batch_does_not_reinstall_parent() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$api_queries    = array();

		$theme_root = $this->create_temp_theme_root();
		$url_child  = 'https://downloads.wordpress.org/theme/child-theme.zip';
		$url_parent = 'https://downloads.wordpress.org/theme/parent-theme.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'themes_api',
			static function ( $res, $action, $args ) use ( &$api_queries ) {
				$api_queries[] = $args->slug;
				return new WP_Error( 'unexpected', 'themes_api() should not be called.' );
			},
			10,
			3
		);

		// Inspect the child theme during upgrader_process_complete before the parent exists.
		add_action(
			'upgrader_process_complete',
			static function ( $upgrader ) {
				$upgrader->theme_info();
			}
		);

		$slugs    = array( 'child-theme', 'parent-theme' );
		$index    = 0;
		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader(
			Theme_Upgrader::class,
			$skin,
			$unpack_calls,
			$events,
			function ( $args, $instance ) use ( $theme_root, $slugs, &$index ) {
				$slug = $slugs[ $index++ ];
				if ( 'child-theme' === $slug ) {
					$this->write_theme( $theme_root, $slug, 'Child Theme', 'parent-theme' );
				} else {
					$this->write_theme( $theme_root, $slug, 'Parent Theme' );
				}
				$result           = array(
					'destination'      => $theme_root . '/' . $slug . '/',
					'destination_name' => $slug,
				);
				$instance->result = $result;
				return $result;
			}
		);

		$results = $upgrader->bulk_install(
			array( $url_child, $url_parent ),
			array( 'clear_update_cache' => false )
		);

		$this->assertCount( 2, $results );
		$this->assertIsArray( $results[0] );
		$this->assertIsArray( $results[1] );
		$this->assertSame( array(), $api_queries );
		$this->assertSame( array( $url_child, $url_parent ), $requested_urls );
		$this->assertContains( 'feedback:parent_theme_currently_installed', $events );
	}

	/**
	 * Tests that missing parent themes are deduplicated, looked up after the main loop,
	 * prefetched concurrently, installed with upgrader_process_complete, and leave
	 * strings and filters restored.
	 *
	 * @ticket 67112
	 */
	public function test_theme_bulk_install_installs_and_prefetches_missing_parents_deduplicated() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$api_queries    = array();
		$completed      = array();

		$theme_root   = $this->create_temp_theme_root();
		$url_child_1  = 'https://downloads.wordpress.org/theme/child-1.zip';
		$url_child_2  = 'https://downloads.wordpress.org/theme/child-2.zip';
		$url_child_3  = 'https://downloads.wordpress.org/theme/child-3.zip';
		$url_child_4  = 'https://downloads.wordpress.org/theme/child-4.zip';
		$url_parent_a = 'https://downloads.wordpress.org/theme/parent-a.zip';
		$url_parent_b = 'https://downloads.wordpress.org/theme/parent-b.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'themes_api',
			static function ( $res, $action, $args ) use ( &$api_queries, $url_parent_a, $url_parent_b ) {
				$api_queries[] = $args->slug;
				if ( 'parent-a' === $args->slug ) {
					return (object) array(
						'name'          => 'Parent A',
						'version'       => '1.0.0',
						'download_link' => $url_parent_a,
					);
				}
				if ( 'parent-b' === $args->slug ) {
					return (object) array(
						'name'          => 'Parent B',
						'version'       => '2.0.0',
						'download_link' => $url_parent_b,
					);
				}
				return new WP_Error( 'themes_api_failed', 'Theme not found.' );
			},
			10,
			3
		);

		add_action(
			'upgrader_process_complete',
			static function ( $upgrader ) use ( &$completed ) {
				$info        = $upgrader->theme_info();
				$completed[] = $info ? $info->get_stylesheet() : false;
			}
		);

		$install_plan = array(
			array( 'child-1', 'parent-a' ),
			array( 'child-2', 'parent-a' ),
			array( 'child-3', 'parent-b' ),
			array( 'child-4', 'missing-parent' ),
			array( 'parent-a', '' ),
			array( 'parent-b', '' ),
		);
		$index        = 0;

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader(
			Theme_Upgrader::class,
			$skin,
			$unpack_calls,
			$events,
			function ( $args, $instance ) use ( $theme_root, $install_plan, &$index, &$events ) {
				list( $slug, $template ) = $install_plan[ $index++ ];
				$this->write_theme( $theme_root, $slug, $slug, $template );
				$events[]         = 'install:' . $slug;
				$result           = array(
					'destination'      => $theme_root . '/' . $slug . '/',
					'destination_name' => $slug,
				);
				$instance->result = $result;
				return $result;
			}
		);

		$results = $upgrader->bulk_install(
			array(
				'c1' => $url_child_1,
				'c2' => $url_child_2,
				'c3' => $url_child_3,
				'c4' => $url_child_4,
			),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array( 'c1', 'c2', 'c3', 'c4' ), array_keys( $results ) );
		$this->assertSame( array( 'parent-a', 'parent-b', 'missing-parent' ), $api_queries );
		$this->assertSame(
			array( 'child-1', 'child-2', 'child-3', 'child-4', 'parent-a', 'parent-b' ),
			$completed
		);

		// Both missing parents are downloaded after child-4 installs and before parent-a installs.
		$child_4_install  = array_search( 'install:child-4', $events, true );
		$http_parent_a    = array_search( 'http:' . $url_parent_a, $events, true );
		$http_parent_b    = array_search( 'http:' . $url_parent_b, $events, true );
		$parent_a_install = array_search( 'install:parent-a', $events, true );

		$this->assertIsInt( $child_4_install );
		$this->assertIsInt( $http_parent_a );
		$this->assertIsInt( $http_parent_b );
		$this->assertIsInt( $parent_a_install );
		$this->assertGreaterThan( $child_4_install, $http_parent_a );
		$this->assertGreaterThan( $child_4_install, $http_parent_b );
		$this->assertLessThan( $parent_a_install, $http_parent_a );
		$this->assertLessThan( $parent_a_install, $http_parent_b );

		$this->assertContains( 'feedback:parent_theme_not_found', $events );
		$this->assertFalse( has_filter( 'install_theme_complete_actions', '__return_false' ) );
		$this->assertFalse( has_filter( 'install_theme_complete_actions', array( $upgrader, 'hide_activate_preview_actions' ) ) );
		$this->assertNotSame( $upgrader->strings['parent_theme_install_success'], $upgrader->strings['process_success_specific'] );
		$this->assertSame( 6, $upgrader->update_count );
	}

	/**
	 * Tests that Theme_Installer_Skin::$api and process_success strings are restored
	 * after installing a missing parent theme in bulk_install().
	 *
	 * @ticket 67112
	 */
	public function test_theme_bulk_install_restores_theme_installer_skin_api_after_parent_install() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$theme_root = $this->create_temp_theme_root();
		$url_child  = 'https://downloads.wordpress.org/theme/child.zip';
		$url_parent = 'https://downloads.wordpress.org/theme/parent.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'themes_api',
			static function () use ( $url_parent ) {
				return (object) array(
					'name'          => 'Parent',
					'version'       => '1.2.0',
					'download_link' => $url_parent,
				);
			}
		);

		$initial_api = (object) array(
			'name'    => 'Child',
			'version' => '1.0.0',
		);
		$skin        = new class( array( 'api' => $initial_api ) ) extends Theme_Installer_Skin {
			public function header() {}
			public function footer() {}
			public function after() {}
			public function feedback( $feedback, ...$args ) {}
		};

		$index    = 0;
		$upgrader = $this->create_upgrader(
			Theme_Upgrader::class,
			$skin,
			$unpack_calls,
			$events,
			function ( $args, $instance ) use ( $theme_root, &$index ) {
				$slug = 0 === $index++ ? 'child' : 'parent';
				$this->write_theme( $theme_root, $slug, ucfirst( $slug ), 'child' === $slug ? 'parent' : '' );
				$result           = array(
					'destination'      => $theme_root . '/' . $slug . '/',
					'destination_name' => $slug,
				);
				$instance->result = $result;
				return $result;
			}
		);

		$upgrader->bulk_install( array( $url_child ), array( 'clear_update_cache' => false ) );

		$this->assertSame( array( $url_child, $url_parent ), $requested_urls );
		$this->assertSame( 2, $index );
		$this->assertSame( $initial_api, $skin->api );
		$this->assertStringContainsString( 'Child 1.0.0', $upgrader->strings['process_success'] );
		$this->assertNotSame( $upgrader->strings['parent_theme_install_success'], $upgrader->strings['process_success_specific'] );
	}

	/**
	 * Creates and activates an isolated temporary theme root directory.
	 *
	 * @return string Path to the temporary theme root.
	 */
	private function create_temp_theme_root(): string {
		$theme_root = trailingslashit( get_temp_dir() ) . 'wp-bulk-install-themes-' . wp_generate_password( 8, false );
		mkdir( $theme_root );
		$this->temp_dirs[] = $theme_root;

		$this->modified_theme_directories = true;
		register_theme_directory( $theme_root );
		add_filter(
			'theme_root',
			static function () use ( $theme_root ) {
				return $theme_root;
			}
		);
		delete_site_transient( 'theme_roots' );
		search_theme_directories( true );

		return $theme_root;
	}

	/**
	 * Writes a minimal theme fixture into a theme root directory.
	 *
	 * @param string $theme_root Theme root directory.
	 * @param string $slug       Theme directory name.
	 * @param string $name       Theme display name.
	 * @param string $template   Optional parent theme slug. Default empty string.
	 */
	private function write_theme( string $theme_root, string $slug, string $name, string $template = '' ): void {
		$dir = $theme_root . '/' . $slug;
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir );
		}

		$header = "/*\nTheme Name: {$name}\nVersion: 1.0.0\n";
		if ( '' !== $template ) {
			$header .= "Template: {$template}\n";
		}
		$header .= "*/\n";

		file_put_contents( $dir . '/style.css', $header );
		if ( '' === $template ) {
			file_put_contents( $dir . '/index.php', "<?php\n" );
		}
	}

	/**
	 * Recursively deletes a temporary directory created by a test.
	 *
	 * @param string $dir Directory path.
	 */
	private function remove_directory( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$items = scandir( $dir );
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$path = $dir . '/' . $item;
				if ( is_dir( $path ) ) {
					$this->remove_directory( $path );
				} else {
					unlink( $path );
				}
			}
		}

		rmdir( $dir );
	}

	/**
	 * Installs a pre_http_request stub that writes fake payloads for streamed downloads.
	 *
	 * @param string[] $requested_urls   Recorded request URLs.
	 * @param string[] $events           Shared event log.
	 * @param array    $responses_by_url Optional custom responses keyed by URL.
	 * @param string[] $downloaded_paths Optional recorded streamed file paths.
	 */
	private function mock_http_downloads( array &$requested_urls, array &$events, array $responses_by_url = array(), array &$downloaded_paths = array() ): void {
		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( &$requested_urls, &$events, $responses_by_url, &$downloaded_paths ) {
				$requested_urls[] = $url;
				$events[]         = 'http:' . $url;

				if ( isset( $responses_by_url[ $url ] ) ) {
					return $responses_by_url[ $url ];
				}

				if ( ! empty( $parsed_args['filename'] ) ) {
					file_put_contents( $parsed_args['filename'], 'Payload for ' . $url );
					$downloaded_paths[] = $parsed_args['filename'];
					$this->temp_files[] = $parsed_args['filename'];
					$this->temp_files[] = substr( $parsed_args['filename'], 0, -4 ) . '.zip';
				}

				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'headers'  => array(
						'content-type' => 'application/zip',
					),
				);
			},
			10,
			3
		);
	}

	/**
	 * Creates a silent upgrader skin that records lifecycle events and feedback.
	 *
	 * @param string[] $events Shared event log.
	 * @return WP_Upgrader_Skin
	 */
	private function create_skin( array &$events ): WP_Upgrader_Skin {
		return new class( $events ) extends WP_Upgrader_Skin {
			/** @var string[] */
			private $events;

			public function __construct( array &$events ) {
				$this->events = &$events;
				parent::__construct();
			}

			public function header() {
				$this->events[] = 'header';
			}

			public function footer() {
				$this->events[] = 'footer';
			}

			public function bulk_header() {
				$this->events[] = 'bulk_header';
			}

			public function bulk_footer() {
				$this->events[] = 'bulk_footer';
			}

			public function before( $title = '' ) {
				$this->events[] = 'before';
			}

			public function after( $title = '' ) {
				$this->events[] = 'after';
			}

			public function error( $errors ) {
				$this->events[] = 'error';
			}

			public function feedback( $feedback, ...$args ) {
				$this->events[] = 'feedback:' . $feedback;
			}

			public function request_filesystem_credentials( $error = false, $context = '', $allow_relaxed_file_ownership = false ) {
				return true;
			}
		};
	}

	/**
	 * Creates an upgrader mock that keeps bulk_install(), run(), and download_package() real.
	 *
	 * @param string           $class_name       Upgrader class name.
	 * @param WP_Upgrader_Skin $skin             Skin instance.
	 * @param array            $unpack_calls     Recorded unpack_package() calls.
	 * @param string[]         $events           Shared event log.
	 * @param callable|null    $install_callback Optional custom install_package() callback.
	 * @param bool             $stub_fs_connect  Whether to stub fs_connect() to return true.
	 * @return WP_Upgrader&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function create_upgrader( string $class_name, WP_Upgrader_Skin $skin, array &$unpack_calls, array &$events, ?callable $install_callback = null, bool $stub_fs_connect = true ) {
		$upgrader = $this->getMockBuilder( $class_name )
			->setConstructorArgs( array( $skin ) )
			->onlyMethods( array( 'fs_connect', 'unpack_package', 'install_package' ) )
			->getMock();

		if ( $stub_fs_connect ) {
			$upgrader->method( 'fs_connect' )->willReturn( true );
		}

		$upgrader->method( 'unpack_package' )->willReturnCallback(
			static function ( $package, $delete_package = true ) use ( &$unpack_calls, &$events ) {
				$unpack_calls[] = array(
					'package'        => $package,
					'delete_package' => $delete_package,
					'contents'       => file_exists( $package ) ? file_get_contents( $package ) : null,
				);
				$events[]       = 'unpack';

				if ( $delete_package && file_exists( $package ) ) {
					unlink( $package );
				}

				return trailingslashit( get_temp_dir() ) . 'wp-upgrade-working';
			}
		);

		$upgrader->method( 'install_package' )->willReturnCallback(
			static function ( $args ) use ( $upgrader, $install_callback ) {
				if ( null !== $install_callback ) {
					return $install_callback( $args, $upgrader );
				}

				$result           = array( 'destination' => $args['destination'] );
				$upgrader->result = $result;
				return $result;
			}
		);

		return $upgrader;
	}
}
