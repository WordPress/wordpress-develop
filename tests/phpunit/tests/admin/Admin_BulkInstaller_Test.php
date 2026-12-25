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
	 * Whether $GLOBALS['wp_filesystem'] was set before the test.
	 *
	 * @var bool
	 */
	private $had_filesystem = false;

	/**
	 * Original $GLOBALS['wp_filesystem'] value.
	 *
	 * @var mixed
	 */
	private $original_filesystem = null;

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
		$this->had_filesystem             = array_key_exists( 'wp_filesystem', $GLOBALS );
		$this->original_filesystem        = $GLOBALS['wp_filesystem'] ?? null;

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

		foreach ( array_reverse( $this->temp_dirs ) as $dir ) {
			$this->remove_directory( $dir );
		}
		$this->temp_dirs = array();

		if ( $this->had_filesystem ) {
			$GLOBALS['wp_filesystem'] = $this->original_filesystem;
		} else {
			unset( $GLOBALS['wp_filesystem'] );
		}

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
	 * Tests that deferred default actions run with current_filter() set to
	 * 'upgrader_process_complete' (so wp_update_themes() uses a zero timeout and
	 * Language_Pack_Upgrader emits starting_upgrade), and that the filter stack is
	 * restored afterward without re-firing third-party listeners.
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_deferred_actions_see_current_filter() {
		$events             = array();
		$unpack_calls       = array();
		$theme_check_count  = 0;
		$return_translation = false;
		$doing_in_async     = null;
		$third_party_count  = 0;
		$url_a              = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b              = 'https://downloads.wordpress.org/plugin/beta.zip';

		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( &$theme_check_count, &$return_translation, $url_a, $url_b ) {
				if ( $url === $url_a || $url === $url_b ) {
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

				if ( str_contains( $url, 'api.wordpress.org/themes/update-check' ) ) {
					++$theme_check_count;
					$translations = array();
					if ( $return_translation ) {
						$translations[] = array(
							'type'       => 'theme',
							'slug'       => 'default',
							'language'   => 'de_DE',
							'version'    => '1.0.0',
							'updated'    => '2026-01-01 00:00:00',
							'package'    => 'https://downloads.wordpress.org/translation/theme/default/1.0.0/de_DE.zip',
							'autoupdate' => true,
						);
					}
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
								'translations' => $translations,
							)
						),
					);
				}

				return new WP_Error( 'unexpected_http', 'Unexpected request: ' . $url );
			},
			10,
			3
		);

		// Seed a fresh update_themes transient and confirm a plain call bails due to the 12-hour timeout.
		delete_site_transient( 'update_themes' );
		wp_update_themes();
		$this->assertSame( 1, $theme_check_count );
		wp_update_themes();
		$this->assertSame( 1, $theme_check_count );

		$theme_check_count  = 0;
		$return_translation = true;

		add_action( 'upgrader_process_complete', 'wp_update_themes', 10, 0 );
		add_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );
		add_action(
			'upgrader_process_complete',
			static function () use ( &$third_party_count ) {
				++$third_party_count;
			}
		);
		add_filter( 'automatic_updates_is_vcs_checkout', '__return_false' );
		add_filter(
			'async_update_translation',
			static function () use ( &$doing_in_async ) {
				$doing_in_async = doing_action( 'upgrader_process_complete' );
				// Override the test bootstrap's __return_false filter so bulk_upgrade() runs.
				return true;
			},
			20
		);

		// Automatic_Upgrader_Skin is reused by async_upgrade(); return false from credentials so it stops before touching WP_LANG_DIR.
		$skin = new class() extends Automatic_Upgrader_Skin {
			/** @var string[] */
			public $feedback_keys = array();

			public function feedback( $feedback, ...$args ) {
				if ( is_string( $feedback ) ) {
					$this->feedback_keys[] = $feedback;
				}
				parent::feedback( $feedback, ...$args );
			}

			public function request_filesystem_credentials( $error = false, $context = '', $allow_relaxed_file_ownership = false ) {
				return false;
			}
		};

		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );
		$upgrader->bulk_install( array( $url_a, $url_b ) );

		$this->assertSame( 1, $theme_check_count, 'Deferred wp_update_themes() should bypass the 12-hour timeout.' );
		$this->assertTrue( $doing_in_async, 'Deferred async_upgrade() should run while doing_action( upgrader_process_complete ) is true.' );
		$this->assertContains( 'starting_upgrade', $skin->feedback_keys, 'Language_Pack_Upgrader::bulk_upgrade() should emit starting_upgrade feedback.' );
		$this->assertSame( 2, $third_party_count, 'Third-party listeners should only fire once per installed item.' );
		$this->assertFalse( current_filter(), 'current_filter() should be restored after deferred actions finish.' );
	}

	/**
	 * Tests that deferred default actions are restored without being invoked and
	 * unconsumed prefetched files are deleted when a listener throws an exception.
	 *
	 * @ticket 67112
	 */
	public function test_plugin_bulk_install_restores_deferred_actions_when_listener_throws() {
		$events           = array();
		$requested_urls   = array();
		$downloaded_paths = array();
		$unpack_calls     = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		$this->mock_http_downloads( $requested_urls, $events, array(), $downloaded_paths );

		add_action( 'upgrader_process_complete', 'wp_version_check', 10, 0 );
		add_action( 'upgrader_process_complete', 'wp_update_plugins', 15, 0 );
		add_action(
			'upgrader_process_complete',
			static function () {
				throw new RuntimeException( 'Listener failure.' );
			}
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$caught = false;
		try {
			$upgrader->bulk_install( array( $url_a, $url_b ) );
		} catch ( RuntimeException $e ) {
			$caught = ( 'Listener failure.' === $e->getMessage() );
		}

		$this->assertTrue( $caught );
		$this->assertSame( 10, has_action( 'upgrader_process_complete', 'wp_version_check' ) );
		$this->assertSame( 15, has_action( 'upgrader_process_complete', 'wp_update_plugins' ) );
		$this->assertSame( array( $url_a, $url_b ), $requested_urls, 'Deferred update-check actions must not be invoked after an exception.' );
		$this->assertCount( 2, $downloaded_paths );
		foreach ( $downloaded_paths as $path ) {
			$this->assertFileDoesNotExist( $path );
			$this->assertFileDoesNotExist( substr( $path, 0, -4 ) . '.zip' );
		}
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
	 * Tests Plugin_Upgrader::bulk_install() end-to-end with WP_Filesystem_Direct,
	 * covering partial download failure, check_package() rejection, folder_exists,
	 * plugin_info() inside upgrader_process_complete, overwrite_package, and cleanup.
	 *
	 * @ticket 67112
	 *
	 * @requires extension zip
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_plugin_bulk_install_with_real_filesystem() {
		if ( ! is_writable( WP_PLUGIN_DIR ) || ! is_writable( WP_CONTENT_DIR ) ) {
			$this->markTestSkipped( 'WP_PLUGIN_DIR and WP_CONTENT_DIR must be writable.' );
		}

		$this->track_upgrade_dir_for_cleanup();

		$prefix        = 'bulk-install-' . strtolower( wp_generate_password( 6, false ) );
		$slug_fail     = $prefix . '-fail';
		$slug_invalid  = $prefix . '-invalid';
		$slug_existing = $prefix . '-existing';
		$slug_fresh    = $prefix . '-fresh';

		$dir_fail     = trailingslashit( WP_PLUGIN_DIR ) . $slug_fail;
		$dir_invalid  = trailingslashit( WP_PLUGIN_DIR ) . $slug_invalid;
		$dir_existing = trailingslashit( WP_PLUGIN_DIR ) . $slug_existing;
		$dir_fresh    = trailingslashit( WP_PLUGIN_DIR ) . $slug_fresh;

		$this->temp_dirs[] = $dir_fail;
		$this->temp_dirs[] = $dir_invalid;
		$this->temp_dirs[] = $dir_existing;
		$this->temp_dirs[] = $dir_fresh;

		// Pre-install existing plugin at 1.0.0.
		$this->assertTrue( mkdir( $dir_existing, 0755, true ) );
		file_put_contents( $dir_existing . '/' . $slug_existing . '.php', "<?php\n/**\n * Plugin Name: Existing Plugin\n * Version: 1.0.0\n */\n" );
		file_put_contents( $dir_existing . '/old-only.txt', 'v1' );

		$url_fail        = "https://downloads.wordpress.org/plugin/{$slug_fail}.1.0.0.zip";
		$url_invalid     = "https://downloads.wordpress.org/plugin/{$slug_invalid}.1.0.0.zip";
		$url_existing_v2 = "https://downloads.wordpress.org/plugin/{$slug_existing}.2.0.0.zip";
		$url_fresh_v1    = "https://downloads.wordpress.org/plugin/{$slug_fresh}.1.0.0.zip";
		$url_fresh_v2    = "https://downloads.wordpress.org/plugin/{$slug_fresh}.2.0.0.zip";

		$zip_by_url = array(
			$url_invalid     => $this->create_zip(
				$slug_invalid,
				array(
					"{$slug_invalid}/readme.txt" => 'No plugin header here.',
				)
			),
			$url_existing_v2 => $this->create_zip(
				$slug_existing,
				array(
					"{$slug_existing}/{$slug_existing}.php" => "<?php\n/**\n * Plugin Name: Existing Plugin\n * Version: 2.0.0\n */\n",
					"{$slug_existing}/new-only.txt" => 'v2',
				)
			),
			$url_fresh_v1    => $this->create_zip(
				$slug_fresh,
				array(
					"{$slug_fresh}/{$slug_fresh}.php" => "<?php\n/**\n * Plugin Name: Fresh Plugin\n * Version: 1.0.0\n */\n",
					"{$slug_fresh}/old-only.txt"      => 'v1',
				)
			),
			$url_fresh_v2    => $this->create_zip(
				$slug_fresh,
				array(
					"{$slug_fresh}/{$slug_fresh}.php" => "<?php\n/**\n * Plugin Name: Fresh Plugin\n * Version: 2.0.0\n */\n",
					"{$slug_fresh}/new-only.txt"      => 'v2',
				)
			),
		);

		add_filter(
			'filesystem_method',
			static function () {
				return 'direct';
			}
		);

		$events         = array();
		$streamed_files = array();
		$this->mock_zip_downloads( $zip_by_url, array( $url_fail ), $events, $streamed_files );

		$seen_plugin_info = array();
		add_action(
			'upgrader_process_complete',
			static function ( $upgrader ) use ( &$seen_plugin_info ) {
				$seen_plugin_info[] = $upgrader->plugin_info();
			}
		);

		$overwritten = array();
		add_action(
			'upgrader_overwrote_package',
			static function ( $package, $data, $type ) use ( &$overwritten ) {
				$overwritten[] = array(
					'package' => $package,
					'version' => $data['Version'] ?? null,
					'type'    => $type,
				);
			},
			10,
			3
		);

		// Prime plugin cache so plugin_info() relies on bulk_install() refreshing it.
		get_plugins();

		$skin     = $this->create_skin( $events );
		$upgrader = new Plugin_Upgrader( $skin );
		$results  = $upgrader->bulk_install(
			array(
				'fail'     => $url_fail,
				'invalid'  => $url_invalid,
				'existing' => $url_existing_v2,
				'fresh'    => $url_fresh_v1,
			),
			array( 'clear_update_cache' => false )
		);

		$first_before = array_search( 'before', $events, true );
		foreach ( array( $url_fail, $url_invalid, $url_existing_v2, $url_fresh_v1 ) as $url ) {
			$this->assertLessThan( $first_before, array_search( 'http:' . $url, $events, true ) );
		}

		$this->assertWPError( $results['fail'] );
		$this->assertSame( 'download_failed', $results['fail']->get_error_code() );
		$this->assertWPError( $results['invalid'] );
		$this->assertSame( 'incompatible_archive_no_plugins', $results['invalid']->get_error_code() );
		$this->assertWPError( $results['existing'] );
		$this->assertSame( 'folder_exists', $results['existing']->get_error_code() );
		$this->assertIsArray( $results['fresh'] );

		$this->assertDirectoryDoesNotExist( $dir_fail );
		$this->assertDirectoryDoesNotExist( $dir_invalid );
		$this->assertSame( '1.0.0', get_plugin_data( $dir_existing . '/' . $slug_existing . '.php', false, false )['Version'] );
		$this->assertFileExists( $dir_existing . '/old-only.txt' );
		$this->assertFileDoesNotExist( $dir_existing . '/new-only.txt' );
		$this->assertSame( '1.0.0', get_plugin_data( $dir_fresh . '/' . $slug_fresh . '.php', false, false )['Version'] );
		$this->assertSame( array( false, false, "{$slug_fresh}/{$slug_fresh}.php" ), $seen_plugin_info );
		$this->assertSame( array(), $overwritten );

		// Second batch: overwrite both installed plugins with 2.0.0.
		$seen_plugin_info  = array();
		$overwrite_results = $upgrader->bulk_install(
			array(
				'existing' => $url_existing_v2,
				'fresh'    => $url_fresh_v2,
			),
			array(
				'clear_update_cache' => false,
				'overwrite_package'  => true,
			)
		);

		$this->assertIsArray( $overwrite_results['existing'] );
		$this->assertIsArray( $overwrite_results['fresh'] );
		$this->assertSame( '2.0.0', get_plugin_data( $dir_existing . '/' . $slug_existing . '.php', false, false )['Version'] );
		$this->assertFileExists( $dir_existing . '/new-only.txt' );
		$this->assertFileDoesNotExist( $dir_existing . '/old-only.txt' );
		$this->assertSame( '2.0.0', get_plugin_data( $dir_fresh . '/' . $slug_fresh . '.php', false, false )['Version'] );
		$this->assertFileExists( $dir_fresh . '/new-only.txt' );
		$this->assertFileDoesNotExist( $dir_fresh . '/old-only.txt' );
		$this->assertSame(
			array(
				"{$slug_existing}/{$slug_existing}.php",
				"{$slug_fresh}/{$slug_fresh}.php",
			),
			$seen_plugin_info
		);
		$this->assertSame(
			array(
				array(
					'package' => $url_existing_v2,
					'version' => '2.0.0',
					'type'    => 'plugin',
				),
				array(
					'package' => $url_fresh_v2,
					'version' => '2.0.0',
					'type'    => 'plugin',
				),
			),
			$overwritten
		);

		foreach ( $streamed_files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
	}

	/**
	 * Tests Theme_Upgrader::bulk_install() end-to-end with WP_Filesystem_Direct,
	 * covering child + parent in the same batch, missing parent installation,
	 * fresh theme_info() on overwrite, and temporary file cleanup.
	 *
	 * @ticket 67112
	 *
	 * @requires extension zip
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_theme_bulk_install_with_real_filesystem() {
		if ( ! is_writable( WP_CONTENT_DIR ) ) {
			$this->markTestSkipped( 'WP_CONTENT_DIR must be writable.' );
		}

		$this->track_upgrade_dir_for_cleanup();
		$theme_root = $this->create_temp_theme_root();

		$prefix   = 'bulk-theme-' . strtolower( wp_generate_password( 6, false ) );
		$parent_a = $prefix . '-parent-a';
		$child_a  = $prefix . '-child-a';
		$parent_b = $prefix . '-parent-b';
		$child_b  = $prefix . '-child-b';

		$url_child_a_v1  = "https://downloads.wordpress.org/theme/{$child_a}.1.0.0.zip";
		$url_child_a_v2  = "https://downloads.wordpress.org/theme/{$child_a}.2.0.0.zip";
		$url_parent_a_v1 = "https://downloads.wordpress.org/theme/{$parent_a}.1.0.0.zip";
		$url_parent_a_v2 = "https://downloads.wordpress.org/theme/{$parent_a}.2.0.0.zip";
		$url_child_b_v1  = "https://downloads.wordpress.org/theme/{$child_b}.1.0.0.zip";
		$url_parent_b_v1 = "https://downloads.wordpress.org/theme/{$parent_b}.1.0.0.zip";

		$zip_by_url = array(
			$url_child_a_v1  => $this->create_zip(
				$child_a,
				array(
					"{$child_a}/style.css" => "/*\nTheme Name: Child A\nVersion: 1.0.0\nTemplate: {$parent_a}\n*/\n",
				)
			),
			$url_child_a_v2  => $this->create_zip(
				$child_a,
				array(
					"{$child_a}/style.css" => "/*\nTheme Name: Child A\nVersion: 2.0.0\nTemplate: {$parent_a}\n*/\n",
				)
			),
			$url_parent_a_v1 => $this->create_zip(
				$parent_a,
				array(
					"{$parent_a}/style.css" => "/*\nTheme Name: Parent A\nVersion: 1.0.0\n*/\n",
					"{$parent_a}/index.php" => "<?php\n",
				)
			),
			$url_parent_a_v2 => $this->create_zip(
				$parent_a,
				array(
					"{$parent_a}/style.css" => "/*\nTheme Name: Parent A\nVersion: 2.0.0\n*/\n",
					"{$parent_a}/index.php" => "<?php\n",
				)
			),
			$url_child_b_v1  => $this->create_zip(
				$child_b,
				array(
					"{$child_b}/style.css" => "/*\nTheme Name: Child B\nVersion: 1.0.0\nTemplate: {$parent_b}\n*/\n",
				)
			),
			$url_parent_b_v1 => $this->create_zip(
				$parent_b,
				array(
					"{$parent_b}/style.css" => "/*\nTheme Name: Parent B\nVersion: 1.0.0\n*/\n",
					"{$parent_b}/index.php" => "<?php\n",
				)
			),
		);

		add_filter(
			'filesystem_method',
			static function () {
				return 'direct';
			}
		);

		$events         = array();
		$streamed_files = array();
		$this->mock_zip_downloads( $zip_by_url, array(), $events, $streamed_files );

		$api_lookups = array();
		add_filter(
			'themes_api',
			static function ( $override, $action, $args ) use ( &$api_lookups, $parent_b, $url_parent_b_v1 ) {
				if ( 'theme_information' !== $action ) {
					return $override;
				}
				$api_lookups[] = $args->slug;
				if ( $parent_b === $args->slug ) {
					return (object) array(
						'name'          => 'Parent B',
						'slug'          => $parent_b,
						'version'       => '1.0.0',
						'download_link' => $url_parent_b_v1,
					);
				}
				return new WP_Error( 'themes_api_failed', 'Unexpected lookup: ' . $args->slug );
			},
			10,
			3
		);

		$seen_themes = array();
		add_action(
			'upgrader_process_complete',
			static function ( $upgrader ) use ( &$seen_themes ) {
				$info          = $upgrader->theme_info();
				$seen_themes[] = $info instanceof WP_Theme
					? array( $info->get_stylesheet(), $info->get( 'Version' ) )
					: false;
			}
		);

		$overwritten = array();
		add_action(
			'upgrader_overwrote_package',
			static function ( $package, $data, $type ) use ( &$overwritten ) {
				$overwritten[] = array( $package, $data['Version'] ?? null, $type );
			},
			10,
			3
		);

		$skin     = $this->create_skin( $events );
		$upgrader = new Theme_Upgrader( $skin );
		$results  = $upgrader->bulk_install(
			array(
				'child_a'  => $url_child_a_v1,
				'parent_a' => $url_parent_a_v1,
				'child_b'  => $url_child_b_v1,
			),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array( 'child_a', 'parent_a', 'child_b' ), array_keys( $results ) );
		$this->assertIsArray( $results['child_a'] );
		$this->assertIsArray( $results['parent_a'] );
		$this->assertIsArray( $results['child_b'] );
		$this->assertSame( array( $parent_b ), $api_lookups, 'Only the missing parent should be fetched via themes_api().' );

		$this->assertSame(
			array(
				array( $child_a, '1.0.0' ),
				array( $parent_a, '1.0.0' ),
				array( $child_b, '1.0.0' ),
				array( $parent_b, '1.0.0' ),
			),
			$seen_themes
		);

		$installed_child_a = wp_get_theme( $child_a, $theme_root );
		$installed_child_b = wp_get_theme( $child_b, $theme_root );
		$this->assertInstanceOf( WP_Theme::class, $installed_child_a->parent() );
		$this->assertFalse( $installed_child_a->parent()->errors() );
		$this->assertSame( $parent_a, $installed_child_a->parent()->get_stylesheet() );
		$this->assertInstanceOf( WP_Theme::class, $installed_child_b->parent() );
		$this->assertFalse( $installed_child_b->parent()->errors() );
		$this->assertSame( $parent_b, $installed_child_b->parent()->get_stylesheet() );

		// Prime cached theme headers, then overwrite both parent_a and child_a with 2.0.0.
		$this->assertSame( '1.0.0', wp_get_theme( $parent_a )->get( 'Version' ) );
		$this->assertSame( '1.0.0', wp_get_theme( $child_a )->get( 'Version' ) );

		$seen_themes       = array();
		$api_lookups       = array();
		$overwrite_results = $upgrader->bulk_install(
			array(
				'parent_a' => $url_parent_a_v2,
				'child_a'  => $url_child_a_v2,
			),
			array(
				'clear_update_cache' => false,
				'overwrite_package'  => true,
			)
		);

		$this->assertIsArray( $overwrite_results['parent_a'] );
		$this->assertIsArray( $overwrite_results['child_a'] );
		$this->assertSame( array(), $api_lookups );
		$this->assertSame(
			array(
				array( $parent_a, '2.0.0' ),
				array( $child_a, '2.0.0' ),
			),
			$seen_themes
		);
		$this->assertSame(
			array(
				array( $url_parent_a_v2, '2.0.0', 'theme' ),
				array( $url_child_a_v2, '2.0.0', 'theme' ),
			),
			$overwritten
		);

		foreach ( $streamed_files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
	}

	/**
	 * Registers WP_CONTENT_DIR/upgrade (or its index.php) for cleanup only if absent beforehand.
	 */
	private function track_upgrade_dir_for_cleanup(): void {
		$upgrade_dir   = trailingslashit( WP_CONTENT_DIR ) . 'upgrade';
		$upgrade_index = $upgrade_dir . '/index.php';

		if ( ! is_dir( $upgrade_dir ) ) {
			$this->temp_dirs[] = $upgrade_dir;
		} elseif ( ! file_exists( $upgrade_index ) ) {
			$this->temp_files[] = $upgrade_index;
		}
	}

	/**
	 * Creates a temporary zip archive containing the given files.
	 *
	 * @param string                $root_dir Top-level directory inside the archive.
	 * @param array<string, string> $files    Map of archive-relative paths to file contents.
	 * @return string Path to the created zip file.
	 */
	private function create_zip( string $root_dir, array $files ): string {
		$zip_path           = wp_tempnam( $root_dir . '.zip' );
		$this->temp_files[] = $zip_path;

		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) );
		$zip->addEmptyDir( $root_dir );
		foreach ( $files as $path => $contents ) {
			$zip->addFromString( $path, $contents );
		}
		$this->assertTrue( $zip->close() );

		return $zip_path;
	}

	/**
	 * Stubs pre_http_request to serve local zip archives or HTTP 500 errors.
	 *
	 * @param array<string, string> $zip_by_url     Map of URLs to local zip paths.
	 * @param string[]              $failing_urls   URLs that should return HTTP 500.
	 * @param string[]              $events         Shared event log.
	 * @param string[]              $streamed_files Recorded temporary download paths.
	 */
	private function mock_zip_downloads( array $zip_by_url, array $failing_urls, array &$events, array &$streamed_files ): void {
		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( $zip_by_url, $failing_urls, &$events, &$streamed_files ) {
				$events[] = 'http:' . $url;

				if ( ! empty( $parsed_args['filename'] ) ) {
					$streamed_files[]   = $parsed_args['filename'];
					$streamed_files[]   = substr( $parsed_args['filename'], 0, -4 ) . '.zip';
					$this->temp_files[] = $parsed_args['filename'];
					$this->temp_files[] = substr( $parsed_args['filename'], 0, -4 ) . '.zip';
				}

				if ( in_array( $url, $failing_urls, true ) ) {
					return array(
						'response' => array(
							'code'    => 500,
							'message' => 'Internal Server Error',
						),
						'headers'  => array(),
					);
				}

				if ( ! isset( $zip_by_url[ $url ] ) ) {
					return new WP_Error( 'unexpected_http', 'Unexpected request: ' . $url );
				}

				copy( $zip_by_url[ $url ], $parsed_args['filename'] );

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
