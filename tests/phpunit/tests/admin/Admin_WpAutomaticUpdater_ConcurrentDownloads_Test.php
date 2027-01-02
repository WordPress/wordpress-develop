<?php
/**
 * Tests for concurrent package prefetching in WP_Automatic_Updater.
 *
 * @package WordPress
 * @subpackage UnitTests
 */

/**
 * Tests that WP_Automatic_Updater::run() prefetches eligible remote packages
 * concurrently while preserving per-item hooks, skins, and result isolation.
 *
 * @group admin
 * @group upgrade
 *
 * @covers WP_Automatic_Updater::run
 * @covers WP_Automatic_Updater::update
 * @covers WP_Upgrader::prefetch_packages_for_upgraders
 * @covers WP_Upgrader::cleanup_prefetched_packages
 */
class Admin_WpAutomaticUpdater_ConcurrentDownloads_Test extends WP_UnitTestCase {

	/**
	 * Shared callback receiving filesystem events from the in-memory stub.
	 *
	 * @var callable|null
	 */
	public static $fs_event_listener = null;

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
	 * Loads upgrader classes and registers an in-memory WP_Filesystem stub.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';

		if ( ! class_exists( 'WP_Filesystem_AutoUpdaterTestStub', false ) ) {
			$stub = new class() extends WP_Filesystem_Base {
				/** @var string */
				public $method = 'AutoUpdaterTestStub';

				public function __construct() {
					$this->errors = new WP_Error();
				}

				public function connect() {
					return true;
				}

				public function abspath() {
					return '/mock-root/';
				}

				public function wp_content_dir() {
					return '/mock-root/wp-content/';
				}

				public function wp_plugins_dir() {
					return '/mock-root/wp-content/plugins/';
				}

				public function wp_themes_dir( $theme = false ) {
					return '/mock-root/wp-content/themes/';
				}

				public function wp_lang_dir() {
					return '/mock-root/wp-content/languages/';
				}

				public function find_folder( $folder ) {
					if ( ABSPATH === $folder ) {
						return $this->abspath();
					}
					if ( WP_CONTENT_DIR === $folder ) {
						return $this->wp_content_dir();
					}
					if ( WP_PLUGIN_DIR === $folder ) {
						return $this->wp_plugins_dir();
					}
					if ( WP_LANG_DIR === $folder ) {
						return $this->wp_lang_dir();
					}
					return '/mock-root/custom/' . ltrim( trailingslashit( $folder ), '/' );
				}

				public function exists( $path ) {
					return '/mock-root/wp-content/languages/' === trailingslashit( $path )
						|| '/mock-root/wp-content/upgrade/' === trailingslashit( $path )
						|| '/mock-root/wp-content/upgrade-temp-backup/' === trailingslashit( $path );
				}

				public function is_dir( $path ) {
					return ! str_ends_with( $path, '.php' ) && ! str_ends_with( $path, '.maintenance' );
				}

				public function is_file( $file ) {
					return str_ends_with( $file, '.php' );
				}

				public function mkdir( $path, $chmod = false, $chown = false, $chgrp = false ) {
					return true;
				}

				public function put_contents( $file, $contents, $mode = false ) {
					if ( str_ends_with( $file, '.maintenance' ) && null !== Admin_WpAutomaticUpdater_ConcurrentDownloads_Test::$fs_event_listener ) {
						call_user_func( Admin_WpAutomaticUpdater_ConcurrentDownloads_Test::$fs_event_listener, 'maintenance:on' );
					}
					return true;
				}

				public function delete( $file, $recursive = false, $type = false ) {
					if ( str_ends_with( $file, '.maintenance' ) && null !== Admin_WpAutomaticUpdater_ConcurrentDownloads_Test::$fs_event_listener ) {
						call_user_func( Admin_WpAutomaticUpdater_ConcurrentDownloads_Test::$fs_event_listener, 'maintenance:off' );
					}
					return true;
				}

				public function copy( $source, $destination, $overwrite = false, $mode = false ) {
					return true;
				}

				public function move( $source, $destination, $overwrite = false ) {
					return true;
				}

				public function dirlist( $path = '.', $include_hidden = true, $recursive = false ) {
					$normalized = trailingslashit( $path );
					if ( str_starts_with( $normalized, '/mock-root/wp-content/upgrade/' ) && '/mock-root/wp-content/upgrade/' !== $normalized ) {
						return array(
							'sample-de_DE.l10n.php' => array(
								'name' => 'sample-de_DE.l10n.php',
								'type' => 'f',
							),
						);
					}
					return array();
				}
			};

			class_alias( get_class( $stub ), 'WP_Filesystem_AutoUpdaterTestStub' );
		}
	}

	/**
	 * Sets up an isolated environment for running WP_Automatic_Updater::run().
	 */
	public function set_up() {
		parent::set_up();

		$this->had_filesystem      = array_key_exists( 'wp_filesystem', $GLOBALS );
		$this->original_filesystem = $GLOBALS['wp_filesystem'] ?? null;
		self::$fs_event_listener   = null;

		add_filter( 'pre_wp_mail', '__return_false' );
		add_filter( 'automatic_updates_send_debug_email', '__return_false' );
		add_filter( 'auto_plugin_update_send_email', '__return_false' );
		add_filter( 'auto_theme_update_send_email', '__return_false' );
		add_filter( 'automatic_updater_disabled', '__return_false' );
		add_filter( 'automatic_updates_is_vcs_checkout', '__return_false' );
		add_filter( 'request_filesystem_credentials', '__return_true' );
		add_filter(
			'filesystem_method',
			static function () {
				return 'AutoUpdaterTestStub';
			}
		);
		add_filter( 'pre_unzip_file', '__return_true' );
		add_filter( 'pre_move_dir', '__return_true' );

		WP_Filesystem();

		delete_site_transient( 'update_core' );
		delete_site_transient( 'update_plugins' );
		delete_site_transient( 'update_themes' );
		delete_option( 'auto_plugin_theme_update_emails' );
		WP_Upgrader::release_lock( 'auto_updater' );
	}

	/**
	 * Restores filesystem state, transients, and temporary files.
	 */
	public function tear_down() {
		foreach ( $this->temp_files as $file ) {
			if ( is_string( $file ) && file_exists( $file ) ) {
				unlink( $file );
			}
		}
		$this->temp_files = array();

		foreach ( array_reverse( $this->temp_dirs ) as $dir ) {
			if ( is_dir( $dir ) ) {
				$this->rmdir( $dir );
				$this->delete_folders( $dir );
			}
		}
		$this->temp_dirs         = array();
		self::$fs_event_listener = null;

		if ( $this->had_filesystem ) {
			$GLOBALS['wp_filesystem'] = $this->original_filesystem;
		} else {
			unset( $GLOBALS['wp_filesystem'] );
		}

		delete_site_transient( 'update_core' );
		delete_site_transient( 'update_plugins' );
		delete_site_transient( 'update_themes' );
		delete_option( 'auto_plugin_theme_update_emails' );
		WP_Upgrader::release_lock( 'auto_updater' );

		parent::tear_down();
	}

	/**
	 * Tests that eligible plugin updates are prefetched concurrently before pre_auto_update
	 * and maintenance mode, ineligible plugins are skipped, filters fire once per eligible
	 * item, and each item keeps its own upgrader instance and skin messages.
	 *
	 * @ticket 67113
	 */
	public function test_run_prefetches_eligible_plugins_once_with_isolated_skins() {
		$events            = array();
		$downloaded_urls   = array();
		$downloaded_paths  = array();
		$auto_update_calls = array();
		$options_seen      = array();
		$pre_download_seen = array();
		$complete_upgrader = array();
		$captured_results  = null;

		$url_a = 'https://downloads.wordpress.org/plugin/hello.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/i18n.zip';
		$url_c = 'https://downloads.wordpress.org/plugin/opted-out.zip';

		self::$fs_event_listener = static function ( $event ) use ( &$events ) {
			$events[] = $event;
		};

		$this->mock_http(
			$events,
			$downloaded_urls,
			$downloaded_paths,
			array(
				'plugins' => array(
					'hello.php'                      => array(
						'slug'        => 'hello-dolly',
						'plugin'      => 'hello.php',
						'new_version' => '9.9.9',
						'package'     => $url_a,
						'autoupdate'  => true,
					),
					'internationalized-plugin.php'   => array(
						'slug'        => 'internationalized-plugin',
						'plugin'      => 'internationalized-plugin.php',
						'new_version' => '9.9.9',
						'package'     => $url_b,
						'autoupdate'  => true,
					),
					'internationalized-plugin-2.php' => array(
						'slug'        => 'internationalized-plugin-2',
						'plugin'      => 'internationalized-plugin-2.php',
						'new_version' => '9.9.9',
						'package'     => $url_c,
						'autoupdate'  => false,
					),
				),
			)
		);

		add_filter(
			'auto_update_plugin',
			static function ( $update, $item ) use ( &$auto_update_calls ) {
				$auto_update_calls[] = $item->plugin;
				return $update;
			},
			10,
			2
		);

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( &$options_seen ) {
				$options_seen[] = $options['package'];
				return $options;
			}
		);

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader ) use ( &$pre_download_seen ) {
				$pre_download_seen[ $package ][] = $upgrader;
				return $reply;
			},
			10,
			3
		);

		add_action(
			'pre_auto_update',
			static function ( $type, $item ) use ( &$events ) {
				$events[] = 'pre_auto_update:' . $type . ':' . $item->plugin;
			},
			10,
			2
		);

		add_action(
			'upgrader_process_complete',
			static function ( $upgrader, $hook_extra ) use ( &$complete_upgrader ) {
				if ( isset( $hook_extra['plugin'] ) ) {
					$complete_upgrader[ $hook_extra['plugin'] ] = $upgrader;
				}
			},
			10,
			2
		);

		add_action(
			'automatic_updates_complete',
			static function ( $results ) use ( &$captured_results ) {
				$captured_results = $results;
			}
		);

		( new WP_Automatic_Updater() )->run();

		// should_update() ran exactly once per candidate.
		$this->assertSame(
			array( 'hello.php', 'internationalized-plugin.php', 'internationalized-plugin-2.php' ),
			$auto_update_calls
		);

		// Only the two eligible plugins were downloaded, and both before pre_auto_update / maintenance mode.
		$this->assertSame( array( $url_a, $url_b ), $downloaded_urls );
		$this->assertSame( array( $url_a, $url_b ), $options_seen );
		$this->assertCount( 1, $pre_download_seen[ $url_a ] );
		$this->assertCount( 1, $pre_download_seen[ $url_b ] );
		$this->assertArrayNotHasKey( $url_c, $pre_download_seen );

		$http_a         = array_search( 'download:' . $url_a, $events, true );
		$http_b         = array_search( 'download:' . $url_b, $events, true );
		$pre_a          = array_search( 'pre_auto_update:plugin:hello.php', $events, true );
		$pre_b          = array_search( 'pre_auto_update:plugin:internationalized-plugin.php', $events, true );
		$maintenance_on = array_search( 'maintenance:on', $events, true );

		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $pre_a );
		$this->assertIsInt( $pre_b );
		$this->assertIsInt( $maintenance_on );
		$this->assertLessThan( $pre_a, $http_a );
		$this->assertLessThan( $pre_a, $http_b );
		$this->assertLessThan( $maintenance_on, $http_a );
		$this->assertLessThan( $maintenance_on, $http_b );
		$this->assertLessThan( $pre_b, $pre_a );

		// Each item received its own Plugin_Upgrader instance, shared between prefetch and completion.
		$this->assertSame( $pre_download_seen[ $url_a ][0], $complete_upgrader['hello.php'] );
		$this->assertSame( $pre_download_seen[ $url_b ][0], $complete_upgrader['internationalized-plugin.php'] );
		$this->assertNotSame( $complete_upgrader['hello.php'], $complete_upgrader['internationalized-plugin.php'] );

		// Per-item results and skin messages are isolated and include original URLs.
		$this->assertCount( 2, $captured_results['plugin'] );
		$this->assertTrue( $captured_results['plugin'][0]->result );
		$this->assertTrue( $captured_results['plugin'][1]->result );
		$messages_a = implode( "\n", $captured_results['plugin'][0]->messages );
		$messages_b = implode( "\n", $captured_results['plugin'][1]->messages );
		$this->assertStringContainsString( $url_a, $messages_a );
		$this->assertStringNotContainsString( $url_b, $messages_a );
		$this->assertStringContainsString( $url_b, $messages_b );
		$this->assertStringNotContainsString( $url_a, $messages_b );

		// Prefetched temp files were deleted during unpack_package().
		$this->assertCount( 2, $downloaded_paths );
		foreach ( $downloaded_paths as $path ) {
			$this->assertFileDoesNotExist( $path );
		}
	}

	/**
	 * Tests that upgrader_package_options URL rewrites and download failures stay isolated
	 * across items (no stale $result, no duplicate filter call, no retry).
	 *
	 * @ticket 67113
	 */
	public function test_run_respects_rewritten_url_and_isolates_download_failure() {
		$events           = array();
		$downloaded_urls  = array();
		$downloaded_paths = array();
		$options_count    = 0;
		$captured_results = null;

		$url_a           = 'https://downloads.wordpress.org/plugin/hello.zip';
		$url_a_rewritten = $url_a . '?token=secret';
		$url_b           = 'https://downloads.wordpress.org/plugin/i18n.zip';

		update_option(
			'auto_plugin_theme_update_emails',
			array(
				'hello.php'                    => '1.0',
				'internationalized-plugin.php' => '1.0',
			)
		);

		$this->mock_http(
			$events,
			$downloaded_urls,
			$downloaded_paths,
			array(
				'plugins' => array(
					'hello.php'                    => array(
						'slug'        => 'hello-dolly',
						'plugin'      => 'hello.php',
						'new_version' => '9.9.9',
						'package'     => $url_a,
						'autoupdate'  => true,
					),
					'internationalized-plugin.php' => array(
						'slug'        => 'internationalized-plugin',
						'plugin'      => 'internationalized-plugin.php',
						'new_version' => '9.9.9',
						'package'     => $url_b,
						'autoupdate'  => true,
					),
				),
			),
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

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( $url_a, $url_a_rewritten, &$options_count ) {
				++$options_count;
				if ( $url_a === $options['package'] ) {
					$options['package'] = $url_a_rewritten;
				}
				return $options;
			}
		);

		add_action(
			'automatic_updates_complete',
			static function ( $results ) use ( &$captured_results ) {
				$captured_results = $results;
			}
		);

		( new WP_Automatic_Updater() )->run();

		$this->assertSame( 2, $options_count );
		$this->assertSame( array( $url_a_rewritten, $url_b ), $downloaded_urls );
		$this->assertTrue( $captured_results['plugin'][0]->result );
		$this->assertNull( $captured_results['plugin'][1]->result );
		$this->assertSame(
			array( 'internationalized-plugin.php' => '1.0' ),
			get_option( 'auto_plugin_theme_update_emails' )
		);
	}

	/**
	 * Tests that eligible theme updates are prefetched concurrently with filters run once.
	 *
	 * @ticket 67113
	 */
	public function test_run_prefetches_eligible_themes() {
		$events            = array();
		$downloaded_urls   = array();
		$downloaded_paths  = array();
		$auto_update_calls = array();
		$options_seen      = array();
		$pre_download_seen = array();
		$captured_results  = null;

		$url_a = 'https://downloads.wordpress.org/theme/theme1.zip';
		$url_b = 'https://downloads.wordpress.org/theme/sandbox.zip';

		$this->mock_http(
			$events,
			$downloaded_urls,
			$downloaded_paths,
			array(
				'themes' => array(
					'theme1'  => array(
						'theme'       => 'theme1',
						'new_version' => '9.9.9',
						'package'     => $url_a,
						'autoupdate'  => true,
					),
					'sandbox' => array(
						'theme'       => 'sandbox',
						'new_version' => '9.9.9',
						'package'     => $url_b,
						'autoupdate'  => true,
					),
				),
			)
		);

		add_filter(
			'auto_update_theme',
			static function ( $update, $item ) use ( &$auto_update_calls ) {
				$auto_update_calls[] = $item->theme;
				return $update;
			},
			10,
			2
		);

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( &$options_seen ) {
				$options_seen[] = $options['package'];
				return $options;
			}
		);

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( &$pre_download_seen ) {
				$pre_download_seen[] = $package;
				return $reply;
			},
			10,
			2
		);

		add_action(
			'pre_auto_update',
			static function ( $type, $item ) use ( &$events ) {
				$events[] = 'pre_auto_update:' . $type . ':' . $item->theme;
			},
			10,
			2
		);

		add_action(
			'automatic_updates_complete',
			static function ( $results ) use ( &$captured_results ) {
				$captured_results = $results;
			}
		);

		( new WP_Automatic_Updater() )->run();

		$this->assertSame( array( 'theme1', 'sandbox' ), $auto_update_calls );
		$this->assertSame( array( $url_a, $url_b ), $downloaded_urls );
		$this->assertSame( array( $url_a, $url_b ), $options_seen );
		$this->assertSame( array( $url_a, $url_b ), $pre_download_seen );

		$http_a = array_search( 'download:' . $url_a, $events, true );
		$http_b = array_search( 'download:' . $url_b, $events, true );
		$pre_a  = array_search( 'pre_auto_update:theme:theme1', $events, true );
		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $pre_a );
		$this->assertLessThan( $pre_a, $http_a );
		$this->assertLessThan( $pre_a, $http_b );

		$this->assertCount( 2, $captured_results['theme'] );
		$this->assertTrue( $captured_results['theme'][0]->result );
		$this->assertTrue( $captured_results['theme'][1]->result );
	}

	/**
	 * Tests that eligible translation updates are prefetched concurrently, populate
	 * skin->language_update during upgrader_pre_download, and do not delete sibling
	 * prefetched files when each item's Language_Pack_Upgrader::bulk_upgrade() finishes.
	 *
	 * @ticket 67113
	 */
	public function test_run_prefetches_eligible_translations_without_clobbering_siblings() {
		$events            = array();
		$downloaded_urls   = array();
		$downloaded_paths  = array();
		$options_seen      = array();
		$pre_download_lang = array();
		$captured_results  = null;

		$url_a = 'https://downloads.wordpress.org/translation/plugin/hello-dolly/1.0/de_DE.zip';
		$url_b = 'https://downloads.wordpress.org/translation/theme/theme1/1.0/fr_FR.zip';

		$this->mock_http(
			$events,
			$downloaded_urls,
			$downloaded_paths,
			array(
				'plugin_translations' => array(
					array(
						'type'       => 'plugin',
						'slug'       => 'hello-dolly',
						'language'   => 'de_DE',
						'version'    => '1.0',
						'updated'    => '2026-01-01 00:00:00',
						'package'    => $url_a,
						'autoupdate' => true,
					),
				),
				'theme_translations'  => array(
					array(
						'type'       => 'theme',
						'slug'       => 'theme1',
						'language'   => 'fr_FR',
						'version'    => '1.0',
						'updated'    => '2026-01-01 00:00:00',
						'package'    => $url_b,
						'autoupdate' => true,
					),
				),
			)
		);

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( &$options_seen ) {
				$options_seen[] = $options['package'];
				return $options;
			}
		);

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader ) use ( &$pre_download_lang ) {
				$pre_download_lang[] = array(
					'package'  => $package,
					'language' => $upgrader->skin->language_update->language ?? null,
					'count'    => $upgrader->update_count,
					'current'  => $upgrader->update_current,
				);
				return $reply;
			},
			10,
			3
		);

		add_action(
			'pre_auto_update',
			static function ( $type, $item ) use ( &$events ) {
				$events[] = 'pre_auto_update:' . $type . ':' . $item->language;
			},
			10,
			2
		);

		add_action(
			'automatic_updates_complete',
			static function ( $results ) use ( &$captured_results ) {
				$captured_results = $results;
			}
		);

		( new WP_Automatic_Updater() )->run();

		$this->assertSame( array( $url_a, $url_b ), $downloaded_urls );
		$this->assertSame( array( $url_a, $url_b ), $options_seen );
		$this->assertSame(
			array(
				array(
					'package'  => $url_a,
					'language' => 'de_DE',
					'count'    => 1,
					'current'  => 1,
				),
				array(
					'package'  => $url_b,
					'language' => 'fr_FR',
					'count'    => 1,
					'current'  => 1,
				),
			),
			$pre_download_lang
		);

		$http_a = array_search( 'download:' . $url_a, $events, true );
		$http_b = array_search( 'download:' . $url_b, $events, true );
		$pre_a  = array_search( 'pre_auto_update:translation:de_DE', $events, true );
		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $pre_a );
		$this->assertLessThan( $pre_a, $http_a );
		$this->assertLessThan( $pre_a, $http_b );

		$this->assertCount( 2, $captured_results['translation'] );
		$this->assertIsArray( $captured_results['translation'][0]->result );
		$this->assertIsArray( $captured_results['translation'][1]->result );
		$this->assertStringContainsString( $url_a, implode( "\n", $captured_results['translation'][0]->messages ) );
		$this->assertStringNotContainsString( $url_b, implode( "\n", $captured_results['translation'][0]->messages ) );
		$this->assertStringContainsString( $url_b, implode( "\n", $captured_results['translation'][1]->messages ) );
		$this->assertStringNotContainsString( $url_a, implode( "\n", $captured_results['translation'][1]->messages ) );
	}

	/**
	 * Tests that unconsumed prefetched files are deleted when a later item's transient
	 * entry is removed before its upgrade runs.
	 *
	 * @ticket 67113
	 */
	public function test_run_cleans_up_unconsumed_prefetched_files() {
		$events           = array();
		$downloaded_urls  = array();
		$downloaded_paths = array();
		$captured_results = null;

		$url_a = 'https://downloads.wordpress.org/plugin/hello.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/i18n.zip';

		$this->mock_http(
			$events,
			$downloaded_urls,
			$downloaded_paths,
			array(
				'plugins' => array(
					'hello.php'                    => array(
						'slug'        => 'hello-dolly',
						'plugin'      => 'hello.php',
						'new_version' => '9.9.9',
						'package'     => $url_a,
						'autoupdate'  => true,
					),
					'internationalized-plugin.php' => array(
						'slug'        => 'internationalized-plugin',
						'plugin'      => 'internationalized-plugin.php',
						'new_version' => '9.9.9',
						'package'     => $url_b,
						'autoupdate'  => true,
					),
				),
			)
		);

		add_action(
			'pre_auto_update',
			static function ( $type, $item ) {
				if ( 'plugin' === $type && 'internationalized-plugin.php' === $item->plugin ) {
					delete_site_transient( 'update_plugins' );
				}
			},
			10,
			2
		);

		add_action(
			'automatic_updates_complete',
			static function ( $results ) use ( &$captured_results ) {
				$captured_results = $results;
			}
		);

		( new WP_Automatic_Updater() )->run();

		$this->assertCount( 2, $downloaded_paths );
		foreach ( $downloaded_paths as $path ) {
			$this->assertFileDoesNotExist( $path );
			$this->assertFileDoesNotExist( substr( $path, 0, -4 ) . '.zip' );
		}

		$this->assertTrue( $captured_results['plugin'][0]->result );
		$this->assertWPError( $captured_results['plugin'][1]->result );
		$this->assertSame( 'fs_unavailable', $captured_results['plugin'][1]->result->get_error_code() );
	}

	/**
	 * Tests that when only one remote item is eligible, it downloads in-loop rather
	 * than being prefetched before pre_auto_update.
	 *
	 * @ticket 67113
	 */
	public function test_run_does_not_prefetch_when_only_one_item_is_eligible() {
		$events           = array();
		$downloaded_urls  = array();
		$downloaded_paths = array();

		$url_a = 'https://downloads.wordpress.org/plugin/hello.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/i18n.zip';

		$this->mock_http(
			$events,
			$downloaded_urls,
			$downloaded_paths,
			array(
				'plugins' => array(
					'hello.php'                    => array(
						'slug'        => 'hello-dolly',
						'plugin'      => 'hello.php',
						'new_version' => '9.9.9',
						'package'     => $url_a,
						'autoupdate'  => true,
					),
					'internationalized-plugin.php' => array(
						'slug'        => 'internationalized-plugin',
						'plugin'      => 'internationalized-plugin.php',
						'new_version' => '9.9.9',
						'package'     => $url_b,
						'autoupdate'  => false,
					),
				),
			)
		);

		add_action(
			'pre_auto_update',
			static function ( $type, $item ) use ( &$events ) {
				$events[] = 'pre_auto_update:' . $type . ':' . $item->plugin;
			},
			10,
			2
		);

		( new WP_Automatic_Updater() )->run();

		$this->assertSame( array( $url_a ), $downloaded_urls );
		$pre_a  = array_search( 'pre_auto_update:plugin:hello.php', $events, true );
		$http_a = array_search( 'download:' . $url_a, $events, true );
		$this->assertIsInt( $pre_a );
		$this->assertIsInt( $http_a );
		$this->assertGreaterThan( $pre_a, $http_a );
	}

	/**
	 * Tests that subclasses overriding WP_Automatic_Updater::update() skip prefetching.
	 *
	 * @ticket 67113
	 */
	public function test_run_skips_prefetch_when_update_is_overridden() {
		$events           = array();
		$downloaded_urls  = array();
		$downloaded_paths = array();
		$update_calls     = array();

		$this->mock_http(
			$events,
			$downloaded_urls,
			$downloaded_paths,
			array(
				'plugins' => array(
					'hello.php'                    => array(
						'slug'        => 'hello-dolly',
						'plugin'      => 'hello.php',
						'new_version' => '9.9.9',
						'package'     => 'https://downloads.wordpress.org/plugin/hello.zip',
						'autoupdate'  => true,
					),
					'internationalized-plugin.php' => array(
						'slug'        => 'internationalized-plugin',
						'plugin'      => 'internationalized-plugin.php',
						'new_version' => '9.9.9',
						'package'     => 'https://downloads.wordpress.org/plugin/i18n.zip',
						'autoupdate'  => true,
					),
				),
			)
		);

		$updater = new class( $update_calls ) extends WP_Automatic_Updater {
			/** @var array[] */
			private $calls;

			public function __construct( array &$calls ) {
				$this->calls = &$calls;
			}

			public function update( $type, $item ) {
				$this->calls[] = array( $type, $item->plugin ?? '' );
				return false;
			}
		};

		$updater->run();

		$this->assertSame( array(), $downloaded_urls );
		$this->assertSame(
			array(
				array( 'plugin', 'hello.php' ),
				array( 'plugin', 'internationalized-plugin.php' ),
			),
			$update_calls
		);
	}

	/**
	 * Tests that during a prefetched WP_Automatic_Updater::run() with WP_Filesystem_Direct,
	 * a failed download leaves the plugin untouched, a failed install rolls back on shutdown,
	 * an active plugin with a fatal error rolls back immediately, and a succeeding sibling
	 * stays upgraded with all temporary backups and prefetched files cleaned up.
	 *
	 * @ticket 67113
	 *
	 * @requires extension zip
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_run_handles_failed_download_and_rolls_back_failed_and_fatal_plugins() {
		if ( ! is_writable( WP_PLUGIN_DIR ) || ! is_writable( WP_CONTENT_DIR ) || ! is_writable( ABSPATH ) ) {
			$this->markTestSkipped( 'WP_PLUGIN_DIR, WP_CONTENT_DIR, and ABSPATH must be writable.' );
		}

		// Switch from the in-memory stub configured in set_up() to WP_Filesystem_Direct.
		remove_all_filters( 'filesystem_method' );
		add_filter(
			'filesystem_method',
			static function () {
				return 'direct';
			}
		);
		remove_filter( 'pre_unzip_file', '__return_true' );
		remove_filter( 'pre_move_dir', '__return_true' );
		add_filter( 'wp_doing_cron', '__return_true' );
		WP_Filesystem();

		$maintenance_file   = ABSPATH . '.maintenance';
		$upgrade_dir        = trailingslashit( WP_CONTENT_DIR ) . 'upgrade';
		$upgrade_index      = $upgrade_dir . '/index.php';
		$backup_root        = trailingslashit( WP_CONTENT_DIR ) . 'upgrade-temp-backup';
		$backup_plugins_dir = $backup_root . '/plugins';

		if ( ! file_exists( $maintenance_file ) ) {
			$this->temp_files[] = $maintenance_file;
		}
		if ( ! is_dir( $upgrade_dir ) ) {
			$this->temp_dirs[] = $upgrade_dir;
		} elseif ( ! file_exists( $upgrade_index ) ) {
			$this->temp_files[] = $upgrade_index;
		}
		if ( ! is_dir( $backup_root ) ) {
			$this->temp_dirs[] = $backup_root;
		} elseif ( ! is_dir( $backup_plugins_dir ) ) {
			$this->temp_dirs[] = $backup_plugins_dir;
		}

		$prefix = 'auto-rollback-' . strtolower( wp_generate_password( 6, false ) );
		$specs  = array(
			'download_fail' => array(
				'slug' => $prefix . '-download-fail',
				'name' => 'Auto Rollback Download Fail',
			),
			'install_fail'  => array(
				'slug' => $prefix . '-install-fail',
				'name' => 'Auto Rollback Install Fail',
			),
			'fatal'         => array(
				'slug' => $prefix . '-fatal',
				'name' => 'Auto Rollback Fatal',
			),
			'success'       => array(
				'slug' => $prefix . '-success',
				'name' => 'Auto Rollback Success',
			),
		);

		$plugin_files = array();
		$plugin_dirs  = array();
		$backup_dirs  = array();
		$urls         = array();
		$zip_by_url   = array();
		$offers       = array();

		foreach ( $specs as $key => $spec ) {
			$slug                 = $spec['slug'];
			$name                 = $spec['name'];
			$plugin_file          = $slug . '/' . $slug . '.php';
			$plugin_dir           = trailingslashit( WP_PLUGIN_DIR ) . $slug;
			$backup_dir           = $backup_plugins_dir . '/' . $slug;
			$url                  = 'https://downloads.wordpress.org/plugin/' . $slug . '.2.0.0.zip';
			$plugin_files[ $key ] = $plugin_file;
			$plugin_dirs[ $key ]  = $plugin_dir;
			$backup_dirs[ $key ]  = $backup_dir;
			$urls[ $key ]         = $url;
			$this->temp_dirs[]    = $plugin_dir;
			$this->temp_dirs[]    = $backup_dir;

			$this->assertTrue( mkdir( $plugin_dir, 0755, true ) );
			file_put_contents(
				$plugin_dir . '/' . $slug . '.php',
				"<?php\n/**\n * Plugin Name: {$name}\n * Version: 1.0.0\n */\n"
			);
			file_put_contents( $plugin_dir . '/old-only.txt', 'v1' );

			if ( 'download_fail' !== $key ) {
				$zip_path           = wp_tempnam( $slug . '-2.0.0.zip' );
				$this->temp_files[] = $zip_path;

				$zip = new ZipArchive();
				$this->assertTrue( $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) );
				$zip->addEmptyDir( $slug );
				$zip->addFromString(
					$plugin_file,
					"<?php\n/**\n * Plugin Name: {$name}\n * Version: 2.0.0\n */\n"
				);
				$zip->addFromString( $slug . '/new-only.txt', 'v2' );
				$this->assertTrue( $zip->close() );

				$zip_by_url[ $url ] = $zip_path;
			}

			$offers[ $plugin_file ] = array(
				'slug'        => $slug,
				'plugin'      => $plugin_file,
				'new_version' => '2.0.0',
				'package'     => $url,
				'autoupdate'  => true,
			);
		}

		// Only the 'fatal' plugin is active so the fatal-error rollback path runs for it.
		update_option( 'active_plugins', array( $plugin_files['fatal'] ) );
		wp_clean_plugins_cache( false );

		$events           = array();
		$downloaded_urls  = array();
		$downloaded_paths = array();
		$this->mock_http(
			$events,
			$downloaded_urls,
			$downloaded_paths,
			array( 'plugins' => $offers ),
			array(
				$urls['download_fail'] => array(
					'response' => array(
						'code'    => 500,
						'message' => 'Internal Server Error',
					),
					'headers'  => array(),
				),
			),
			$zip_by_url
		);

		$upgraders = array();
		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader, $hook_extra ) use ( &$upgraders ) {
				if ( isset( $hook_extra['plugin'] ) ) {
					$upgraders[ $hook_extra['plugin'] ] = $upgrader;
				}
				return $reply;
			},
			10,
			4
		);

		add_action(
			'pre_auto_update',
			static function ( $type, $item ) use ( &$events ) {
				if ( 'plugin' === $type ) {
					$events[] = 'pre_auto_update:' . $item->plugin;
				}
			},
			10,
			2
		);

		// Fail install_fail after move_to_temp_backup_dir() and installing v2.0.0.
		add_filter(
			'upgrader_post_install',
			static function ( $response, $hook_extra ) use ( $plugin_files ) {
				if ( isset( $hook_extra['plugin'] ) && $plugin_files['install_fail'] === $hook_extra['plugin'] ) {
					return new WP_Error( 'install_failed', 'Simulated install failure.' );
				}
				return $response;
			},
			10,
			2
		);

		$captured_results = null;
		add_action(
			'automatic_updates_complete',
			static function ( $results ) use ( &$captured_results ) {
				$captured_results = $results;
			}
		);

		// Override only has_fatal_error() (not update()) so prefetching stays enabled.
		$fatal_saw_v2 = false;
		$fatal_dir    = $plugin_dirs['fatal'];
		$updater      = new class( $fatal_dir, $fatal_saw_v2 ) extends WP_Automatic_Updater {
			/** @var string */
			private $fatal_dir;

			/** @var bool */
			private $saw_v2;

			public function __construct( string $fatal_dir, bool &$saw_v2 ) {
				$this->fatal_dir = $fatal_dir;
				$this->saw_v2    = &$saw_v2;
			}

			protected function has_fatal_error() {
				$this->saw_v2 = file_exists( $this->fatal_dir . '/new-only.txt' );
				return true;
			}
		};

		$updater->run();

		// All four packages were downloaded once, before the first pre_auto_update.
		$this->assertSame( array_values( $urls ), $downloaded_urls );
		$first_pre_auto = array_search( 'pre_auto_update:' . $plugin_files['download_fail'], $events, true );
		foreach ( $urls as $url ) {
			$this->assertLessThan( $first_pre_auto, array_search( 'download:' . $url, $events, true ) );
		}

		// Verify per-item results and recorded current_version.
		$this->assertCount( 4, $captured_results['plugin'] );
		$results_by_plugin = array();
		foreach ( $captured_results['plugin'] as $entry ) {
			$results_by_plugin[ $entry->item->plugin ] = $entry;
			$this->assertSame( '1.0.0', $entry->item->current_version );
		}

		$this->assertNull( $results_by_plugin[ $plugin_files['download_fail'] ]->result );
		$this->assertWPError( $results_by_plugin[ $plugin_files['install_fail'] ]->result );
		$this->assertSame( 'install_failed', $results_by_plugin[ $plugin_files['install_fail'] ]->result->get_error_code() );
		$this->assertWPError( $results_by_plugin[ $plugin_files['fatal'] ]->result );
		$this->assertSame( 'plugin_update_fatal_error_rollback_successful', $results_by_plugin[ $plugin_files['fatal'] ]->result->get_error_code() );
		$this->assertTrue( $results_by_plugin[ $plugin_files['success'] ]->result );

		// The active fatal plugin had v2.0.0 installed when checked, then rolled back immediately.
		$this->assertTrue( $fatal_saw_v2 );
		$this->assertSame( '1.0.0', get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $plugin_files['fatal'], false, false )['Version'] );
		$this->assertFileExists( $plugin_dirs['fatal'] . '/old-only.txt' );
		$this->assertFileDoesNotExist( $plugin_dirs['fatal'] . '/new-only.txt' );
		$this->assertDirectoryDoesNotExist( $backup_dirs['fatal'] );
		$this->assertTrue( is_plugin_active( $plugin_files['fatal'] ) );

		// Before shutdown: download_fail has no backup; install_fail still has v2.0.0 and a v1.0.0 backup.
		$this->assertDirectoryDoesNotExist( $backup_dirs['download_fail'] );
		$this->assertDirectoryExists( $backup_dirs['install_fail'] );
		$this->assertDirectoryExists( $backup_dirs['success'] );
		$this->assertFileExists( $plugin_dirs['install_fail'] . '/new-only.txt' );

		// Verify per-upgrader shutdown hooks.
		$this->assertFalse( has_action( 'shutdown', array( $upgraders[ $plugin_files['download_fail'] ], 'restore_temp_backup' ) ) );
		$this->assertFalse( has_action( 'shutdown', array( $upgraders[ $plugin_files['download_fail'] ], 'delete_temp_backup' ) ) );
		$this->assertSame( 10, has_action( 'shutdown', array( $upgraders[ $plugin_files['install_fail'] ], 'restore_temp_backup' ) ) );
		$this->assertSame( 100, has_action( 'shutdown', array( $upgraders[ $plugin_files['install_fail'] ], 'delete_temp_backup' ) ) );
		$this->assertFalse( has_action( 'shutdown', array( $upgraders[ $plugin_files['fatal'] ], 'restore_temp_backup' ) ) );
		$this->assertSame( 100, has_action( 'shutdown', array( $upgraders[ $plugin_files['fatal'] ], 'delete_temp_backup' ) ) );
		$this->assertFalse( has_action( 'shutdown', array( $upgraders[ $plugin_files['success'] ], 'restore_temp_backup' ) ) );
		$this->assertSame( 100, has_action( 'shutdown', array( $upgraders[ $plugin_files['success'] ], 'delete_temp_backup' ) ) );

		// Run the queued shutdown callbacks in priority order.
		remove_action( 'shutdown', array( $upgraders[ $plugin_files['install_fail'] ], 'restore_temp_backup' ), 10 );
		$this->assertTrue( $upgraders[ $plugin_files['install_fail'] ]->restore_temp_backup() );

		foreach ( array( 'install_fail', 'fatal', 'success' ) as $key ) {
			$upgrader = $upgraders[ $plugin_files[ $key ] ];
			remove_action( 'shutdown', array( $upgrader, 'delete_temp_backup' ), 100 );
			$this->assertTrue( $upgrader->delete_temp_backup() );
		}

		// Final filesystem state across all four plugins.
		$this->assertSame( '1.0.0', get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $plugin_files['download_fail'], false, false )['Version'] );
		$this->assertFileExists( $plugin_dirs['download_fail'] . '/old-only.txt' );

		$this->assertSame( '1.0.0', get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $plugin_files['install_fail'], false, false )['Version'] );
		$this->assertFileExists( $plugin_dirs['install_fail'] . '/old-only.txt' );
		$this->assertFileDoesNotExist( $plugin_dirs['install_fail'] . '/new-only.txt' );

		$this->assertSame( '2.0.0', get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $plugin_files['success'], false, false )['Version'] );
		$this->assertFileExists( $plugin_dirs['success'] . '/new-only.txt' );
		$this->assertFileDoesNotExist( $plugin_dirs['success'] . '/old-only.txt' );

		foreach ( $backup_dirs as $backup_dir ) {
			$this->assertDirectoryDoesNotExist( $backup_dir );
		}
		foreach ( $downloaded_paths as $path ) {
			$this->assertFileDoesNotExist( $path );
			$this->assertFileDoesNotExist( substr( $path, 0, -4 ) . '.zip' );
		}
		$this->assertFileDoesNotExist( $maintenance_file );
	}

	/**
	 * Stubs WordPress.org update-check endpoints and package downloads.
	 *
	 * @param string[] $events             Shared event log.
	 * @param string[] $downloaded_urls    Recorded package download URLs.
	 * @param string[] $downloaded_paths   Recorded streamed file paths.
	 * @param array    $offers             Update offers keyed by 'plugins', 'themes',
	 *                                     'plugin_translations', and 'theme_translations'.
	 * @param array    $download_responses Optional custom responses keyed by download URL.
	 * @param array    $zip_by_url         Optional local zip paths keyed by download URL.
	 */
	private function mock_http( array &$events, array &$downloaded_urls, array &$downloaded_paths, array $offers, array $download_responses = array(), array $zip_by_url = array() ): void {
		$plugins             = $offers['plugins'] ?? array();
		$themes              = $offers['themes'] ?? array();
		$plugin_translations = $offers['plugin_translations'] ?? array();
		$theme_translations  = $offers['theme_translations'] ?? array();

		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( &$events, &$downloaded_urls, &$downloaded_paths, $plugins, $themes, $plugin_translations, $theme_translations, $download_responses, $zip_by_url ) {
				if ( str_contains( $url, 'api.wordpress.org/core/version-check' ) ) {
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
					return array(
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'headers'  => array(),
						'body'     => wp_json_encode(
							array(
								'plugins'      => $plugins,
								'no_update'    => array(),
								'translations' => $plugin_translations,
							)
						),
					);
				}

				if ( str_contains( $url, 'api.wordpress.org/themes/update-check' ) ) {
					return array(
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'headers'  => array(),
						'body'     => wp_json_encode(
							array(
								'themes'       => $themes,
								'no_update'    => array(),
								'translations' => $theme_translations,
							)
						),
					);
				}

				$downloaded_urls[] = $url;
				$events[]          = 'download:' . $url;

				if ( ! empty( $parsed_args['filename'] ) ) {
					$downloaded_paths[] = $parsed_args['filename'];
					$this->temp_files[] = $parsed_args['filename'];
					$this->temp_files[] = substr( $parsed_args['filename'], 0, -4 ) . '.zip';
				}

				if ( isset( $download_responses[ $url ] ) ) {
					return $download_responses[ $url ];
				}

				if ( ! empty( $parsed_args['filename'] ) ) {
					$source_zip = $zip_by_url[ $url ] ?? DIR_TESTDATA . '/plugins/link-manager.zip';
					copy( $source_zip, $parsed_args['filename'] );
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
}
