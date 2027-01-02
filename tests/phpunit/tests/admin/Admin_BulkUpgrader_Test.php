<?php
/**
 * Tests for concurrent package prefetching in bulk upgraders.
 *
 * @package WordPress
 * @subpackage UnitTests
 */

/**
 * Tests the concurrent bulk upgrade functionality.
 *
 * @group admin
 * @group upgrade
 *
 * @covers WP_Upgrader::download_package
 * @covers WP_Upgrader::run
 * @covers WP_Upgrader::prefetch_packages
 * @covers WP_Upgrader::run_prepared_package
 * @covers WP_Upgrader::cleanup_prefetched_packages
 * @covers Plugin_Upgrader::bulk_upgrade
 * @covers Theme_Upgrader::bulk_upgrade
 * @covers Language_Pack_Upgrader::bulk_upgrade
 */
class Admin_BulkUpgrader_Test extends WP_UnitTestCase {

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
	 * Loads the upgrader and filesystem classes.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
	}

	/**
	 * Saves filesystem state and prevents unrelated update-check HTTP calls.
	 */
	public function set_up() {
		parent::set_up();

		$this->had_filesystem      = array_key_exists( 'wp_filesystem', $GLOBALS );
		$this->original_filesystem = $GLOBALS['wp_filesystem'] ?? null;

		remove_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );
		remove_action( 'upgrader_process_complete', 'wp_version_check' );
		remove_action( 'upgrader_process_complete', 'wp_update_plugins' );
		remove_action( 'upgrader_process_complete', 'wp_update_themes' );
	}

	/**
	 * Cleans up temporary files, transients, and filesystem state after each test.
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
		$this->temp_dirs = array();

		delete_site_transient( 'update_plugins' );
		delete_site_transient( 'update_themes' );

		if ( $this->had_filesystem ) {
			$GLOBALS['wp_filesystem'] = $this->original_filesystem;
		} else {
			unset( $GLOBALS['wp_filesystem'] );
		}

		parent::tear_down();
	}

	/**
	 * Tests that Plugin_Upgrader::bulk_upgrade() prefetches packages before the loop,
	 * keeps original URLs for filters and feedback, populates skin state, and marks
	 * prefetched files for deletion during unpacking.
	 *
	 * @ticket 67104
	 */
	public function test_plugin_bulk_upgrade_prefetches_and_preserves_original_urls() {
		$events             = array();
		$requested_urls     = array();
		$unpack_calls       = array();
		$pre_download_calls = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.1.1.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.2.0.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader, $hook_extra ) use ( &$pre_download_calls, &$events ) {
				$events[]             = 'pre_download:' . $package;
				$pre_download_calls[] = array(
					'package'        => $package,
					'hook_extra'     => $hook_extra,
					'plugin_name'    => $upgrader->skin->plugin_info['Name'] ?? null,
					'plugin_active'  => $upgrader->skin->plugin_active,
					'update_current' => $upgrader->update_current,
					'update_count'   => $upgrader->update_count,
				);
				return $reply;
			},
			10,
			4
		);

		$plugin_a = 'hello.php';
		$plugin_b = 'internationalized-plugin.php';
		$this->set_plugin_updates(
			array(
				$plugin_a => $url_a,
				$plugin_b => $url_b,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$results = $upgrader->bulk_upgrade( array( $plugin_a, $plugin_b ), array( 'clear_update_cache' => false ) );

		$this->assertIsArray( $results );
		$this->assertIsArray( $results[ $plugin_a ] );
		$this->assertIsArray( $results[ $plugin_b ] );
		$this->assertSame( array( $url_a, $url_b ), $requested_urls );

		// Both downloads must occur before the first item's skin->before().
		$first_before = array_search( 'before', $events, true );
		$this->assertLessThan( $first_before, array_search( 'http:' . $url_a, $events, true ) );
		$this->assertLessThan( $first_before, array_search( 'http:' . $url_b, $events, true ) );

		// upgrader_pre_download runs once per plugin with the original URL, hook_extra, and skin state.
		$this->assertCount( 2, $pre_download_calls );
		$this->assertSame( $url_a, $pre_download_calls[0]['package'] );
		$this->assertSame( $plugin_a, $pre_download_calls[0]['hook_extra']['plugin'] );
		$this->assertSame( 'plugins', $pre_download_calls[0]['hook_extra']['temp_backup']['dir'] );
		$this->assertSame( 'Hello Dolly', $pre_download_calls[0]['plugin_name'] );
		$this->assertFalse( $pre_download_calls[0]['plugin_active'] );
		$this->assertSame( 1, $pre_download_calls[0]['update_current'] );
		$this->assertSame( 2, $pre_download_calls[0]['update_count'] );

		$this->assertSame( $url_b, $pre_download_calls[1]['package'] );
		$this->assertSame( $plugin_b, $pre_download_calls[1]['hook_extra']['plugin'] );
		$this->assertSame( 2, $pre_download_calls[1]['update_current'] );

		// downloading_package feedback is still emitted with the original URLs.
		$this->assertSame(
			array(
				array( 'downloading_package', array( $url_a ) ),
				array( 'downloading_package', array( $url_b ) ),
			),
			$this->filter_feedback( $skin->feedback_calls, 'downloading_package' )
		);

		// unpack_package() receives distinct local files and delete_package = true.
		$this->assertCount( 2, $unpack_calls );
		$this->assertNotSame( $url_a, $unpack_calls[0]['package'] );
		$this->assertNotSame( $url_b, $unpack_calls[1]['package'] );
		$this->assertNotSame( $unpack_calls[0]['package'], $unpack_calls[1]['package'] );
		$this->assertSame( 'Payload for ' . $url_a, $unpack_calls[0]['contents'] );
		$this->assertSame( 'Payload for ' . $url_b, $unpack_calls[1]['contents'] );
		$this->assertTrue( $unpack_calls[0]['delete_package'] );
		$this->assertTrue( $unpack_calls[1]['delete_package'] );
	}

	/**
	 * Tests that WP_Upgrader::unpack_package() deletes prefetched temporary files.
	 *
	 * @ticket 67104
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_plugin_bulk_upgrade_deletes_prefetched_files_with_real_unpack_package() {
		if ( ! defined( 'FS_CHMOD_DIR' ) ) {
			define( 'FS_CHMOD_DIR', 0755 );
		}

		$zip_bytes       = file_get_contents( DIR_TESTDATA . '/plugins/link-manager.zip' );
		$created_files   = array();
		$unpacked_source = array();

		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args ) use ( $zip_bytes, &$created_files ) {
				file_put_contents( $parsed_args['filename'], $zip_bytes );
				$created_files[]    = $parsed_args['filename'];
				$this->temp_files[] = $parsed_args['filename'];
				$this->temp_files[] = substr( $parsed_args['filename'], 0, -4 ) . '.zip';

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
			2
		);

		add_filter(
			'pre_unzip_file',
			static function ( $result, $file ) use ( &$unpacked_source ) {
				$unpacked_source[] = $file;
				return true;
			},
			10,
			2
		);

		$filesystem = $this->createMock( WP_Filesystem_Base::class );
		$filesystem->method( 'wp_content_dir' )->willReturn( trailingslashit( get_temp_dir() ) . 'wp-content/' );
		$filesystem->method( 'dirlist' )->willReturn( array() );
		$filesystem->method( 'is_dir' )->willReturn( true );
		$filesystem->method( 'exists' )->willReturn( true );
		$filesystem->method( 'mkdir' )->willReturn( true );
		$filesystem->method( 'delete' )->willReturn( true );
		$GLOBALS['wp_filesystem'] = $filesystem;

		$this->set_plugin_updates(
			array(
				'hello.php'                    => 'https://downloads.wordpress.org/plugin/alpha.1.1.zip',
				'internationalized-plugin.php' => 'https://downloads.wordpress.org/plugin/beta.2.0.zip',
			)
		);

		$events   = array();
		$skin     = $this->create_skin( $events );
		$upgrader = $this->getMockBuilder( Plugin_Upgrader::class )
			->setConstructorArgs( array( $skin ) )
			->onlyMethods( array( 'fs_connect', 'maintenance_mode', 'install_package' ) )
			->getMock();
		$upgrader->method( 'fs_connect' )->willReturn( true );
		$upgrader->method( 'install_package' )->willReturn( array( 'destination' => WP_PLUGIN_DIR ) );

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertIsArray( $results['hello.php'] );
		$this->assertIsArray( $results['internationalized-plugin.php'] );
		$this->assertCount( 2, $unpacked_source );
		foreach ( $unpacked_source as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
		foreach ( $created_files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
	}

	/**
	 * Tests that Theme_Upgrader::bulk_upgrade() prefetches packages and populates skin->theme_info.
	 *
	 * @ticket 67104
	 */
	public function test_theme_bulk_upgrade_prefetches_and_populates_skin_theme_info() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$seen_themes    = array();

		$url_a = 'https://downloads.wordpress.org/theme/default.1.1.zip';
		$url_b = 'https://downloads.wordpress.org/theme/theme1.1.2.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader, $hook_extra ) use ( &$seen_themes ) {
				$seen_themes[] = array(
					'package'    => $package,
					'theme'      => $hook_extra['theme'],
					'stylesheet' => $upgrader->skin->theme_info instanceof WP_Theme ? $upgrader->skin->theme_info->get_stylesheet() : null,
				);
				return $reply;
			},
			10,
			4
		);

		$update_themes           = new stdClass();
		$update_themes->response = array(
			'default' => array(
				'package'     => $url_a,
				'new_version' => '1.1',
			),
			'theme1'  => array(
				'package'     => $url_b,
				'new_version' => '1.2',
			),
		);
		set_site_transient( 'update_themes', $update_themes );

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Theme_Upgrader::class, $skin, $unpack_calls, $events );

		$check_package_priorities = array();
		add_filter(
			'upgrader_install_package_result',
			static function ( $result, $hook_extra ) use ( $upgrader, &$check_package_priorities ) {
				$check_package_priorities[ $hook_extra['theme'] ] = has_filter( 'upgrader_source_selection', array( $upgrader, 'check_package' ) );
				return $result;
			},
			10,
			2
		);

		$results = $upgrader->bulk_upgrade( array( 'default', 'theme1' ), array( 'clear_update_cache' => false ) );

		$this->assertIsArray( $results['default'] );
		$this->assertIsArray( $results['theme1'] );
		$this->assertSame( array( $url_a, $url_b ), $requested_urls );

		$first_before = array_search( 'before', $events, true );
		$this->assertLessThan( $first_before, array_search( 'http:' . $url_a, $events, true ) );
		$this->assertLessThan( $first_before, array_search( 'http:' . $url_b, $events, true ) );

		$this->assertSame(
			array(
				array(
					'package'    => $url_a,
					'theme'      => 'default',
					'stylesheet' => 'default',
				),
				array(
					'package'    => $url_b,
					'theme'      => 'theme1',
					'stylesheet' => 'theme1',
				),
			),
			$seen_themes
		);

		$this->assertCount( 2, $unpack_calls );
		$this->assertTrue( $unpack_calls[0]['delete_package'] );
		$this->assertTrue( $unpack_calls[1]['delete_package'] );
		$this->assertSame(
			array(
				'default' => 10,
				'theme1'  => 10,
			),
			$check_package_priorities
		);
		$this->assertFalse( has_filter( 'upgrader_source_selection', array( $upgrader, 'check_package' ) ) );
	}

	/**
	 * Tests that Language_Pack_Upgrader::bulk_upgrade() prefetches packages concurrently,
	 * including updates that share a slug across locales and types.
	 *
	 * @ticket 67104
	 */
	public function test_language_pack_bulk_upgrade_prefetches_including_shared_slugs() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$seen_updates   = array();

		$updates = array(
			(object) array(
				'type'     => 'plugin',
				'slug'     => 'example',
				'language' => 'de_DE',
				'version'  => '1.0.0',
				'package'  => 'https://downloads.wordpress.org/translation/plugin/example/1.0.0/de_DE.zip',
			),
			(object) array(
				'type'     => 'plugin',
				'slug'     => 'example',
				'language' => 'fr_FR',
				'version'  => '1.0.0',
				'package'  => 'https://downloads.wordpress.org/translation/plugin/example/1.0.0/fr_FR.zip',
			),
			(object) array(
				'type'     => 'theme',
				'slug'     => 'example',
				'language' => 'de_DE',
				'version'  => '1.0.0',
				'package'  => 'https://downloads.wordpress.org/translation/theme/example/1.0.0/de_DE.zip',
			),
		);

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader, $hook_extra ) use ( &$seen_updates ) {
				$seen_updates[] = array(
					'package'        => $package,
					'type'           => $hook_extra['language_update_type'],
					'same_object'    => $hook_extra['language_update'] === $upgrader->skin->language_update,
					'update_current' => $upgrader->update_current,
				);
				return $reply;
			},
			10,
			4
		);

		$filesystem = $this->createMock( WP_Filesystem_Base::class );
		$filesystem->method( 'find_folder' )->willReturn( WP_LANG_DIR );
		$filesystem->method( 'exists' )->willReturn( true );
		$GLOBALS['wp_filesystem'] = $filesystem;

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Language_Pack_Upgrader::class, $skin, $unpack_calls, $events );

		$results = $upgrader->bulk_upgrade( $updates, array( 'clear_update_cache' => false ) );

		$this->assertCount( 3, $results );
		$this->assertSame( WP_LANG_DIR . '/plugins', $results[0]['destination'] );
		$this->assertSame( WP_LANG_DIR . '/plugins', $results[1]['destination'] );
		$this->assertSame( WP_LANG_DIR . '/themes', $results[2]['destination'] );

		$expected_urls = wp_list_pluck( $updates, 'package' );
		$this->assertSame( $expected_urls, $requested_urls );

		$first_before = array_search( 'before', $events, true );
		foreach ( $expected_urls as $url ) {
			$this->assertLessThan( $first_before, array_search( 'http:' . $url, $events, true ) );
		}

		$this->assertSame(
			array(
				array(
					'package'        => $updates[0]->package,
					'type'           => 'plugin',
					'same_object'    => true,
					'update_current' => 1,
				),
				array(
					'package'        => $updates[1]->package,
					'type'           => 'plugin',
					'same_object'    => true,
					'update_current' => 2,
				),
				array(
					'package'        => $updates[2]->package,
					'type'           => 'theme',
					'same_object'    => true,
					'update_current' => 3,
				),
			),
			$seen_updates
		);

		$this->assertCount( 3, $unpack_calls );
		foreach ( $unpack_calls as $index => $call ) {
			$this->assertTrue( $call['delete_package'] );
			$this->assertSame( 'Payload for ' . $updates[ $index ]->package, $call['contents'] );
		}
	}

	/**
	 * Tests that packages short-circuited by upgrader_pre_download are excluded from
	 * the batch download and the filter is only invoked once per package.
	 *
	 * @ticket 67104
	 */
	public function test_upgrader_pre_download_short_circuit_excludes_package_and_runs_once() {
		$events            = array();
		$requested_urls    = array();
		$unpack_calls      = array();
		$pre_download_urls = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://commercial.example.org/plugin/beta.zip';
		$url_c = 'https://downloads.wordpress.org/plugin/gamma.zip';

		$custom_file        = wp_tempnam( 'custom-beta.zip' );
		$this->temp_files[] = $custom_file;
		file_put_contents( $custom_file, 'Custom commercial payload' );

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( $url_b, $custom_file, &$pre_download_urls ) {
				$pre_download_urls[] = $package;
				if ( $url_b === $package ) {
					return $custom_file;
				}
				return $reply;
			},
			10,
			2
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                      => $url_a,
				'internationalized-plugin.php'   => $url_b,
				'internationalized-plugin-2.php' => $url_c,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php', 'internationalized-plugin-2.php' ),
			array( 'clear_update_cache' => false )
		);

		// Filter received only the original URLs, once each.
		$this->assertSame( array( $url_a, $url_b, $url_c ), $pre_download_urls );

		// Only the two unhandled packages were requested, both before the loop.
		$this->assertSame( array( $url_a, $url_c ), $requested_urls );
		$first_before = array_search( 'before', $events, true );
		$this->assertLessThan( $first_before, array_search( 'http:' . $url_a, $events, true ) );
		$this->assertLessThan( $first_before, array_search( 'http:' . $url_c, $events, true ) );

		// Short-circuited package skips downloading_package feedback and unpacks the custom file.
		$this->assertSame(
			array(
				array( 'downloading_package', array( $url_a ) ),
				array( 'downloading_package', array( $url_c ) ),
			),
			$this->filter_feedback( $skin->feedback_calls, 'downloading_package' )
		);
		$this->assertSame( $custom_file, $unpack_calls[1]['package'] );
		$this->assertSame( 'Custom commercial payload', $unpack_calls[1]['contents'] );
		$this->assertTrue( $unpack_calls[1]['delete_package'] );
	}

	/**
	 * Tests that a WP_Error returned by upgrader_pre_download prevents fetching that
	 * package, and a single remaining package downloads in-loop without re-firing the filter.
	 *
	 * @ticket 67104
	 */
	public function test_upgrader_pre_download_error_and_single_remaining_package() {
		$events            = array();
		$requested_urls    = array();
		$unpack_calls      = array();
		$pre_download_urls = array();

		$url_a = 'https://commercial.example.org/plugin/expired.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( $url_a, &$pre_download_urls ) {
				$pre_download_urls[] = $package;
				if ( $url_a === $package ) {
					return new WP_Error( 'license_expired', 'License expired.' );
				}
				return $reply;
			},
			10,
			2
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_a,
				'internationalized-plugin.php' => $url_b,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array( $url_a, $url_b ), $pre_download_urls );
		$this->assertSame( array( $url_b ), $requested_urls );

		// With only one URL left, it is downloaded in-loop (after skin->before()).
		$first_before = array_search( 'before', $events, true );
		$this->assertGreaterThan( $first_before, array_search( 'http:' . $url_b, $events, true ) );

		$this->assertWPError( $results['hello.php'] );
		$this->assertSame( 'license_expired', $results['hello.php']->get_error_code() );
		$this->assertIsArray( $results['internationalized-plugin.php'] );
		$this->assertCount( 1, $unpack_calls );
	}

	/**
	 * Tests that upgrader_package_options runs once before upgrader_pre_download,
	 * and a rewritten URL and hook_extra are used for prefetching.
	 *
	 * @ticket 67104
	 */
	public function test_upgrader_package_options_runs_once_before_pre_download() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$hook_order     = array();
		$seen_extra     = array();

		$url_a           = 'https://example.org/plugin/alpha.zip';
		$url_a_rewritten = 'https://mirror.example.org/plugin/alpha.zip';
		$url_b           = 'https://example.org/plugin/beta.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( $url_a, $url_a_rewritten, &$hook_order ) {
				$hook_order[] = 'options:' . $options['package'];
				if ( $url_a === $options['package'] ) {
					$options['package']              = $url_a_rewritten;
					$options['hook_extra']['custom'] = 'from-options';
				}
				return $options;
			}
		);

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader, $hook_extra ) use ( &$hook_order, &$seen_extra ) {
				$hook_order[]           = 'pre_download:' . $package;
				$seen_extra[ $package ] = $hook_extra['custom'] ?? null;
				return $reply;
			},
			10,
			4
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_a,
				'internationalized-plugin.php' => $url_b,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertIsArray( $results['hello.php'] );
		$this->assertIsArray( $results['internationalized-plugin.php'] );
		$this->assertSame(
			array(
				'options:' . $url_a,
				'pre_download:' . $url_a_rewritten,
				'options:' . $url_b,
				'pre_download:' . $url_b,
			),
			$hook_order
		);
		$this->assertSame( 'from-options', $seen_extra[ $url_a_rewritten ] );
		$this->assertSame( array( $url_a_rewritten, $url_b ), $requested_urls );
	}

	/**
	 * Tests that rewriting a package URL to a local file in upgrader_package_options
	 * skips prefetching for that item and keeps the local file after unpacking.
	 *
	 * @ticket 67104
	 */
	public function test_upgrader_package_options_rewriting_to_local_file_skips_prefetch() {
		$events            = array();
		$requested_urls    = array();
		$unpack_calls      = array();
		$options_calls     = array();
		$pre_download_urls = array();

		$url_a      = 'https://example.org/plugin/alpha.zip';
		$url_b      = 'https://example.org/plugin/beta.zip';
		$local_file = wp_tempnam( 'local-beta.zip' );
		file_put_contents( $local_file, 'Local zip' );
		$this->temp_files[] = $local_file;

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( $url_b, $local_file, &$options_calls ) {
				$options_calls[] = $options['package'];
				if ( $url_b === $options['package'] ) {
					$options['package'] = $local_file;
				}
				return $options;
			}
		);

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( &$pre_download_urls, &$events ) {
				$pre_download_urls[] = $package;
				$events[]            = 'pre_download:' . $package;
				return $reply;
			},
			10,
			2
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_a,
				'internationalized-plugin.php' => $url_b,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array( $url_a, $url_b ), $options_calls );
		$this->assertSame( array( $url_a, $local_file ), $pre_download_urls );
		$this->assertSame( array( $url_a ), $requested_urls );

		// Local file's upgrader_pre_download runs in-loop, and the local file is not deleted.
		$first_before = array_search( 'before', $events, true );
		$this->assertGreaterThan( $first_before, array_search( 'pre_download:' . $local_file, $events, true ) );
		$this->assertTrue( $unpack_calls[0]['delete_package'] );
		$this->assertFalse( $unpack_calls[1]['delete_package'] );
		$this->assertFileExists( $local_file );
	}

	/**
	 * Tests that a nested WP_Upgrader::run() call still runs upgrader_package_options.
	 *
	 * @ticket 67104
	 */
	public function test_nested_run_still_applies_upgrader_package_options() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();
		$options_calls  = array();

		$url_a       = 'https://example.org/plugin/alpha.zip';
		$url_b       = 'https://example.org/plugin/beta.zip';
		$nested_file = wp_tempnam( 'nested.zip' );
		file_put_contents( $nested_file, 'Nested' );
		$this->temp_files[] = $nested_file;

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( &$options_calls ) {
				$options_calls[] = $options['package'];
				return $options;
			}
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_a,
				'internationalized-plugin.php' => $url_b,
			)
		);

		$skin       = $this->create_skin( $events );
		$ran_nested = false;
		$upgrader   = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		add_filter(
			'upgrader_install_package_result',
			static function ( $result ) use ( $upgrader, $nested_file, &$ran_nested ) {
				if ( ! $ran_nested ) {
					$ran_nested = true;
					$upgrader->run(
						array(
							'package'     => $nested_file,
							'destination' => WP_PLUGIN_DIR,
							'is_multi'    => true,
						)
					);
				}
				return $result;
			}
		);

		$upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array( $url_a, $url_b, $nested_file ), $options_calls );
	}

	/**
	 * Tests that a failed prefetched download returns download_failed without retrying.
	 *
	 * @ticket 67104
	 */
	public function test_failed_batch_download_is_not_retried_sequentially() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$url_fail = 'https://downloads.wordpress.org/plugin/error-plugin.1.0.zip';
		$url_ok   = 'https://downloads.wordpress.org/plugin/good-plugin.1.0.zip';

		$this->mock_http_downloads(
			$requested_urls,
			$events,
			array(
				$url_fail => array(
					'response' => array(
						'code'    => 500,
						'message' => 'Internal Server Error',
					),
					'headers'  => array(),
				),
			)
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_fail,
				'internationalized-plugin.php' => $url_ok,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		// Each URL is requested exactly once; the failed download is not retried.
		$this->assertSame( array( $url_fail, $url_ok ), $requested_urls );
		$this->assertWPError( $results['hello.php'] );
		$this->assertSame( 'download_failed', $results['hello.php']->get_error_code() );
		$this->assertIsArray( $results['internationalized-plugin.php'] );
		$this->assertCount( 1, $unpack_calls );
		$this->assertFalse( has_action( 'shutdown', array( $upgrader, 'restore_temp_backup' ) ) );
	}

	/**
	 * Tests that during a prefetched bulk plugin upgrade, a failed download leaves
	 * the existing plugin untouched, a failed install rolls back from its temporary
	 * backup, a succeeding sibling stays upgraded, and upgrader_source_selection
	 * still runs with check_package attached and per-item state intact.
	 *
	 * @ticket 67104
	 *
	 * @requires extension zip
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_plugin_bulk_upgrade_handles_failed_download_and_rolls_back_failed_install() {
		if ( ! is_writable( WP_PLUGIN_DIR ) || ! is_writable( WP_CONTENT_DIR ) ) {
			$this->markTestSkipped( 'WP_PLUGIN_DIR and WP_CONTENT_DIR must be writable.' );
		}

		$upgrade_dir        = trailingslashit( WP_CONTENT_DIR ) . 'upgrade';
		$upgrade_index      = $upgrade_dir . '/index.php';
		$backup_root        = trailingslashit( WP_CONTENT_DIR ) . 'upgrade-temp-backup';
		$backup_plugins_dir = $backup_root . '/plugins';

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

		$prefix = 'bulk-rollback-' . strtolower( wp_generate_password( 6, false ) );
		$specs  = array(
			'download_fail' => array(
				'slug' => $prefix . '-download-fail',
				'name' => 'Bulk Rollback Download Fail',
			),
			'install_fail'  => array(
				'slug' => $prefix . '-install-fail',
				'name' => 'Bulk Rollback Install Fail',
			),
			'success'       => array(
				'slug' => $prefix . '-success',
				'name' => 'Bulk Rollback Success',
			),
		);

		$plugin_files = array();
		$plugin_dirs  = array();
		$backup_dirs  = array();
		$urls         = array();
		$zip_by_url   = array();
		$updates      = array();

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

			$updates[ $plugin_file ] = $url;
		}

		$this->set_plugin_updates( $updates );

		add_filter(
			'filesystem_method',
			static function () {
				return 'direct';
			}
		);

		$events         = array();
		$requested_urls = array();
		$streamed_files = array();

		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( $urls, $zip_by_url, &$events, &$requested_urls, &$streamed_files ) {
				$requested_urls[] = $url;
				$events[]         = 'http:' . $url;

				if ( ! empty( $parsed_args['filename'] ) ) {
					$streamed_files[]   = $parsed_args['filename'];
					$streamed_files[]   = substr( $parsed_args['filename'], 0, -4 ) . '.zip';
					$this->temp_files[] = $parsed_args['filename'];
					$this->temp_files[] = substr( $parsed_args['filename'], 0, -4 ) . '.zip';
				}

				if ( $urls['download_fail'] === $url ) {
					return array(
						'response' => array(
							'code'    => 500,
							'message' => 'Internal Server Error',
						),
						'headers'  => array(),
					);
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

		$source_selection_calls = array();
		add_filter(
			'upgrader_source_selection',
			static function ( $source, $remote_source, $upgrader, $hook_extra ) use ( &$source_selection_calls ) {
				$source_selection_calls[] = array(
					'plugin'                 => $hook_extra['plugin'] ?? null,
					'temp_backup'            => $hook_extra['temp_backup'] ?? null,
					'check_package_priority' => has_filter( 'upgrader_source_selection', array( $upgrader, 'check_package' ) ),
					'plugin_name'            => $upgrader->skin->plugin_info['Name'] ?? null,
					'update_current'         => $upgrader->update_current,
				);
				return $source;
			},
			5,
			4
		);

		// Fail the second plugin after move_to_temp_backup_dir() and installing v2.0.0.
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

		$skin     = $this->create_skin( $events );
		$upgrader = $this->getMockBuilder( Plugin_Upgrader::class )
			->setConstructorArgs( array( $skin ) )
			->onlyMethods( array( 'maintenance_mode' ) )
			->getMock();

		$results = $upgrader->bulk_upgrade(
			array_values( $plugin_files ),
			array( 'clear_update_cache' => false )
		);

		// All three packages were prefetched before the first item's skin->before().
		$this->assertSame( array_values( $urls ), $requested_urls );
		$first_before = array_search( 'before', $events, true );
		foreach ( $urls as $url ) {
			$this->assertLessThan( $first_before, array_search( 'http:' . $url, $events, true ) );
		}

		// Verify per-plugin upgrade results.
		$this->assertWPError( $results[ $plugin_files['download_fail'] ] );
		$this->assertSame( 'download_failed', $results[ $plugin_files['download_fail'] ]->get_error_code() );
		$this->assertWPError( $results[ $plugin_files['install_fail'] ] );
		$this->assertSame( 'install_failed', $results[ $plugin_files['install_fail'] ]->get_error_code() );
		$this->assertIsArray( $results[ $plugin_files['success'] ] );

		// upgrader_source_selection ran only for unpacked plugins, with check_package attached and state intact.
		$this->assertSame(
			array(
				array(
					'plugin'                 => $plugin_files['install_fail'],
					'temp_backup'            => array(
						'slug' => $specs['install_fail']['slug'],
						'src'  => WP_PLUGIN_DIR,
						'dir'  => 'plugins',
					),
					'check_package_priority' => 10,
					'plugin_name'            => $specs['install_fail']['name'],
					'update_current'         => 2,
				),
				array(
					'plugin'                 => $plugin_files['success'],
					'temp_backup'            => array(
						'slug' => $specs['success']['slug'],
						'src'  => WP_PLUGIN_DIR,
						'dir'  => 'plugins',
					),
					'check_package_priority' => 10,
					'plugin_name'            => $specs['success']['name'],
					'update_current'         => 3,
				),
			),
			$source_selection_calls
		);
		$this->assertFalse( has_filter( 'upgrader_source_selection', array( $upgrader, 'check_package' ) ) );

		// Before shutdown rollback: failed download is untouched (no backup); failed install has v2.0.0 and a v1.0.0 backup.
		$this->assertDirectoryDoesNotExist( $backup_dirs['download_fail'] );
		$this->assertDirectoryExists( $backup_dirs['install_fail'] );
		$this->assertDirectoryExists( $backup_dirs['success'] );
		$this->assertFileExists( $plugin_dirs['install_fail'] . '/new-only.txt' );
		$this->assertFileDoesNotExist( $plugin_dirs['install_fail'] . '/old-only.txt' );

		// Shutdown hooks for rollback and backup cleanup are registered in the expected order.
		$this->assertSame( 10, has_action( 'shutdown', array( $upgrader, 'restore_temp_backup' ) ) );
		$this->assertSame( 100, has_action( 'shutdown', array( $upgrader, 'delete_temp_backup' ) ) );

		remove_action( 'shutdown', array( $upgrader, 'restore_temp_backup' ), 10 );
		remove_action( 'shutdown', array( $upgrader, 'delete_temp_backup' ), 100 );

		$this->assertTrue( $upgrader->restore_temp_backup() );
		$this->assertTrue( $upgrader->delete_temp_backup() );

		// Failed download stayed at 1.0.0.
		$download_fail_data = get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $plugin_files['download_fail'], false, false );
		$this->assertSame( '1.0.0', $download_fail_data['Version'] );
		$this->assertFileExists( $plugin_dirs['download_fail'] . '/old-only.txt' );

		// Failed install was rolled back to 1.0.0.
		$install_fail_data = get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $plugin_files['install_fail'], false, false );
		$this->assertSame( '1.0.0', $install_fail_data['Version'] );
		$this->assertFileExists( $plugin_dirs['install_fail'] . '/old-only.txt' );
		$this->assertFileDoesNotExist( $plugin_dirs['install_fail'] . '/new-only.txt' );

		// Succeeding plugin remained at 2.0.0.
		$success_data = get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $plugin_files['success'], false, false );
		$this->assertSame( '2.0.0', $success_data['Version'] );
		$this->assertFileExists( $plugin_dirs['success'] . '/new-only.txt' );
		$this->assertFileDoesNotExist( $plugin_dirs['success'] . '/old-only.txt' );

		// Temporary backups and prefetched package files were cleaned up.
		foreach ( $backup_dirs as $backup_dir ) {
			$this->assertDirectoryDoesNotExist( $backup_dir );
		}
		foreach ( $streamed_files as $streamed_file ) {
			$this->assertFileDoesNotExist( $streamed_file );
		}
	}

	/**
	 * Tests that a bulk upgrade sends its first messages to the browser before downloading the packages.
	 *
	 * @ticket 67209
	 *
	 * @covers WP_Upgrader::prefetch_packages
	 * @covers Bulk_Upgrader_Skin::feedback
	 */
	public function test_bulk_upgrade_sends_messages_before_downloading_updates() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		$this->mock_http_downloads( $requested_urls, $events );
		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_a,
				'internationalized-plugin.php' => $url_b,
			)
		);

		$skin = new class( $events ) extends Bulk_Plugin_Upgrader_Skin {
			/** @var string[] */
			private $events;

			public function __construct( array &$events ) {
				$this->events = &$events;
				parent::__construct();
			}

			public function flush_output() {
				$this->events[] = 'flush:' . ob_get_clean();
				ob_start();
			}
		};

		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		ob_start();
		$upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);
		ob_end_clean();

		$this->assertSame(
			array(
				"flush:<p>The update process is starting. This process may take a while on some hosts, so please be patient.</p>\n<p>Downloading updates&#8230;</p>\n",
				'http:' . $url_a,
				'http:' . $url_b,
			),
			array_slice( $events, 0, 3 )
		);
	}

	/**
	 * Tests that the message about the concurrent download is only shown when packages are downloaded together.
	 *
	 * @ticket 67209
	 *
	 * @covers WP_Upgrader::prefetch_packages
	 *
	 * @dataProvider data_downloading_updates_message
	 *
	 * @param string[] $packages Map of plugin file to package URL.
	 * @param array[]  $expected Expected feedback calls.
	 */
	public function test_downloading_updates_message( array $packages, array $expected ) {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$this->mock_http_downloads( $requested_urls, $events );
		$this->set_plugin_updates( $packages );

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$upgrader->bulk_upgrade( array_keys( $packages ), array( 'clear_update_cache' => false ) );

		$this->assertSame( $expected, $this->filter_feedback( $skin->feedback_calls, 'downloading_updates' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_downloading_updates_message() {
		return array(
			'one package'  => array(
				'packages' => array(
					'hello.php' => 'https://downloads.wordpress.org/plugin/alpha.zip',
				),
				'expected' => array(),
			),
			'two packages' => array(
				'packages' => array(
					'hello.php'                    => 'https://downloads.wordpress.org/plugin/alpha.zip',
					'internationalized-plugin.php' => 'https://downloads.wordpress.org/plugin/beta.zip',
				),
				'expected' => array(
					array( 'downloading_updates', array() ),
				),
			),
		);
	}

	/**
	 * Tests that prefetching is skipped when fewer than two HTTP(S) packages are present.
	 *
	 * @ticket 67104
	 */
	public function test_skips_prefetch_when_fewer_than_two_http_packages() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$url_a    = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$sentinel = 'woocommerce-com-expired-123';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( $sentinel, &$events ) {
				$events[] = 'pre_download:' . $package;
				if ( $sentinel === $package ) {
					return new WP_Error( 'subscription_expired', 'Expired.' );
				}
				return $reply;
			},
			10,
			2
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                      => $url_a,
				'internationalized-plugin.php'   => $sentinel,
				'internationalized-plugin-2.php' => '',
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php', 'internationalized-plugin-2.php' ),
			array( 'clear_update_cache' => false )
		);

		$first_before = array_search( 'before', $events, true );
		$this->assertGreaterThan( $first_before, array_search( 'pre_download:' . $url_a, $events, true ) );
		$this->assertGreaterThan( $first_before, array_search( 'http:' . $url_a, $events, true ) );
		$this->assertSame( array( $url_a ), $requested_urls );

		$this->assertIsArray( $results['hello.php'] );
		$this->assertWPError( $results['internationalized-plugin.php'] );
		$this->assertSame( 'subscription_expired', $results['internationalized-plugin.php']->get_error_code() );
		$this->assertWPError( $results['internationalized-plugin-2.php'] );
		$this->assertSame( 'no_package', $results['internationalized-plugin-2.php']->get_error_code() );
	}

	/**
	 * Tests that aborting the loop cleans up unconsumed prefetched files while
	 * leaving paths returned by upgrader_pre_download callbacks untouched.
	 *
	 * @ticket 67104
	 */
	public function test_early_abort_cleans_up_prefetched_files_but_keeps_filter_reply_files() {
		$events           = array();
		$requested_urls   = array();
		$unpack_calls     = array();
		$downloaded_paths = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';
		$url_c = 'https://commercial.example.org/plugin/gamma.zip';

		$cached_file        = wp_tempnam( 'cached-gamma.zip' );
		$this->temp_files[] = $cached_file;
		file_put_contents( $cached_file, 'Caller-managed cache file' );

		$this->mock_http_downloads( $requested_urls, $events, array(), $downloaded_paths );

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( $url_c, $cached_file ) {
				if ( $url_c === $package ) {
					return $cached_file;
				}
				return $reply;
			},
			10,
			2
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                      => $url_a,
				'internationalized-plugin.php'   => $url_b,
				'internationalized-plugin-2.php' => $url_c,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events, false );

		// Allow the initial bulk_upgrade() fs_connect(), then fail inside the first run().
		$fs_calls             = 0;
		$existed_before_abort = array();
		$upgrader->method( 'fs_connect' )->willReturnCallback(
			static function () use ( &$fs_calls, &$downloaded_paths, &$existed_before_abort ) {
				++$fs_calls;
				if ( 2 === $fs_calls ) {
					foreach ( $downloaded_paths as $path ) {
						$zip_path = substr( $path, 0, -4 ) . '.zip';
						if ( file_exists( $zip_path ) ) {
							$existed_before_abort[] = $zip_path;
						}
					}
					return false;
				}
				return true;
			}
		);

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php', 'internationalized-plugin-2.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array( 'hello.php' => false ), $results );
		$this->assertCount( 2, $downloaded_paths );
		$this->assertCount( 2, $existed_before_abort );
		foreach ( $downloaded_paths as $path ) {
			$this->assertFileDoesNotExist( $path );
		}
		foreach ( $existed_before_abort as $path ) {
			$this->assertFileDoesNotExist( $path );
		}
		$this->assertFileExists( $cached_file );
	}

	/**
	 * Tests that duplicate URLs in a batch receive distinct prefetched files and that
	 * a signature-checked download_package() call does not consume an unverified entry.
	 *
	 * @ticket 67104
	 */
	public function test_duplicate_urls_and_signature_check_mismatch() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$shared_url = 'https://example.org/plugin/shared.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $shared_url,
				'internationalized-plugin.php' => $shared_url,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );

		$checked_sig_result = null;
		add_filter(
			'upgrader_install_package_result',
			function ( $result, $hook_extra ) use ( $upgrader, $shared_url, &$checked_sig_result ) {
				if ( 'hello.php' === $hook_extra['plugin'] ) {
					$other_extra        = array(
						'plugin'      => 'internationalized-plugin.php',
						'temp_backup' => array(
							'slug' => '.',
							'src'  => WP_PLUGIN_DIR,
							'dir'  => 'plugins',
						),
					);
					$checked_sig_result = $upgrader->download_package( $shared_url, true, $other_extra );
					if ( is_string( $checked_sig_result ) ) {
						$this->temp_files[] = $checked_sig_result;
					}
				}
				return $result;
			},
			10,
			2
		);

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertIsArray( $results['hello.php'] );
		$this->assertIsArray( $results['internationalized-plugin.php'] );
		$this->assertCount( 2, $unpack_calls );
		$this->assertNotSame( $unpack_calls[0]['package'], $unpack_calls[1]['package'] );
		// Two prefetched requests plus one separate request for the check_signatures = true call.
		$this->assertCount( 3, $requested_urls );
		$this->assertIsString( $checked_sig_result );
		$this->assertNotSame( $checked_sig_result, $unpack_calls[1]['package'] );
	}

	/**
	 * Tests that prefetching is skipped when a subclass overrides download_package(),
	 * so no batch HTTP request is sent and filters only run in-loop.
	 *
	 * @ticket 67104
	 */
	public function test_skips_prefetch_when_subclass_overrides_download_package() {
		$events            = array();
		$requested_urls    = array();
		$override_calls    = array();
		$pre_download_urls = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		$cached_a           = wp_tempnam( 'cached-alpha.zip' );
		$cached_b           = wp_tempnam( 'cached-beta.zip' );
		$this->temp_files[] = $cached_a;
		$this->temp_files[] = $cached_b;
		file_put_contents( $cached_a, 'Cached alpha' );
		file_put_contents( $cached_b, 'Cached beta' );

		$cached_files = array(
			$url_a => $cached_a,
			$url_b => $cached_b,
		);

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( &$events ) {
				$events[] = 'options:' . $options['package'];
				return $options;
			}
		);

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( &$pre_download_urls, &$events ) {
				$pre_download_urls[] = $package;
				$events[]            = 'pre_download:' . $package;
				return $reply;
			},
			10,
			2
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_a,
				'internationalized-plugin.php' => $url_b,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = new class( $skin, $cached_files, $override_calls ) extends Plugin_Upgrader {
			/** @var array<string, string> */
			private $cached_files;

			/** @var string[] */
			private $override_calls;

			public function __construct( $skin, array $cached_files, array &$override_calls ) {
				$this->cached_files   = $cached_files;
				$this->override_calls = &$override_calls;
				parent::__construct( $skin );
			}

			public function fs_connect( $directories = array(), $allow_relaxed_file_ownership = false ) {
				return true;
			}

			public function maintenance_mode( $enable = false ) {}

			public function download_package( $package, $check_signatures = false, $hook_extra = array() ) {
				$this->override_calls[] = $package;

				$reply = apply_filters( 'upgrader_pre_download', false, $package, $this, $hook_extra );
				if ( false !== $reply ) {
					return $reply;
				}

				return $this->cached_files[ $package ];
			}

			public function unpack_package( $package, $delete_package = true ) {
				return trailingslashit( get_temp_dir() ) . 'wp-upgrade-working';
			}

			public function install_package( $args = array() ) {
				$this->result = array( 'destination' => $args['destination'] );
				return $this->result;
			}
		};

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array(), $requested_urls );
		$this->assertSame( array( $url_a, $url_b ), $override_calls );
		$this->assertSame( array( $url_a, $url_b ), $pre_download_urls );
		$this->assertIsArray( $results['hello.php'] );
		$this->assertIsArray( $results['internationalized-plugin.php'] );

		// Filters for the second item run in-loop after the first item finishes, not upfront.
		$first_after = array_search( 'after', $events, true );
		$this->assertGreaterThan( $first_after, array_search( 'options:' . $url_b, $events, true ) );
		$this->assertGreaterThan( $first_after, array_search( 'pre_download:' . $url_b, $events, true ) );
	}

	/**
	 * Tests that prefetching is skipped when a subclass overrides run(),
	 * so no batch HTTP request is sent and upfront filters do not fire.
	 *
	 * @ticket 67104
	 */
	public function test_skips_prefetch_when_subclass_overrides_run() {
		$events            = array();
		$requested_urls    = array();
		$run_packages      = array();
		$options_calls     = array();
		$pre_download_urls = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_package_options',
			static function ( $options ) use ( &$options_calls ) {
				$options_calls[] = $options['package'];
				return $options;
			}
		);

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( &$pre_download_urls ) {
				$pre_download_urls[] = $package;
				return $reply;
			},
			10,
			2
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_a,
				'internationalized-plugin.php' => $url_b,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = new class( $skin, $run_packages ) extends Plugin_Upgrader {
			/** @var string[] */
			private $run_packages;

			public function __construct( $skin, array &$run_packages ) {
				$this->run_packages = &$run_packages;
				parent::__construct( $skin );
			}

			public function fs_connect( $directories = array(), $allow_relaxed_file_ownership = false ) {
				return true;
			}

			public function maintenance_mode( $enable = false ) {}

			public function run( $options ) {
				$this->run_packages[] = $options['package'];
				return array( 'destination' => $options['destination'] );
			}
		};

		$results = $upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$this->assertSame( array(), $requested_urls );
		$this->assertSame( array(), $options_calls );
		$this->assertSame( array(), $pre_download_urls );
		$this->assertSame( array( $url_a, $url_b ), $run_packages );
		$this->assertIsArray( $results['hello.php'] );
		$this->assertIsArray( $results['internationalized-plugin.php'] );
	}

	/**
	 * Tests that Plugin_Upgrader::bulk_upgrade() prefetches packages before enabling maintenance mode.
	 *
	 * @ticket 67115
	 */
	public function test_plugin_bulk_upgrade_prefetches_before_maintenance_mode() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$url_a = 'https://downloads.wordpress.org/plugin/alpha.zip';
		$url_b = 'https://downloads.wordpress.org/plugin/beta.zip';

		update_option( 'active_plugins', array( 'hello.php' ) );
		$this->mock_http_downloads( $requested_urls, $events );

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( &$events ) {
				$events[] = 'pre_download:' . $package;
				return $reply;
			},
			10,
			2
		);

		$this->set_plugin_updates(
			array(
				'hello.php'                    => $url_a,
				'internationalized-plugin.php' => $url_b,
			)
		);

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Plugin_Upgrader::class, $skin, $unpack_calls, $events );
		$upgrader->method( 'maintenance_mode' )->willReturnCallback(
			static function ( $enable = false ) use ( &$events ) {
				$events[] = $enable ? 'maintenance:on' : 'maintenance:off';
			}
		);

		$upgrader->bulk_upgrade(
			array( 'hello.php', 'internationalized-plugin.php' ),
			array( 'clear_update_cache' => false )
		);

		$pre_download_a  = array_search( 'pre_download:' . $url_a, $events, true );
		$pre_download_b  = array_search( 'pre_download:' . $url_b, $events, true );
		$http_a          = array_search( 'http:' . $url_a, $events, true );
		$http_b          = array_search( 'http:' . $url_b, $events, true );
		$maintenance_on  = array_search( 'maintenance:on', $events, true );
		$maintenance_off = array_search( 'maintenance:off', $events, true );
		$first_before    = array_search( 'before', $events, true );

		$this->assertIsInt( $pre_download_a );
		$this->assertIsInt( $pre_download_b );
		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $maintenance_on );
		$this->assertIsInt( $maintenance_off );
		$this->assertIsInt( $first_before );
		$this->assertLessThan( $maintenance_on, $pre_download_a );
		$this->assertLessThan( $maintenance_on, $pre_download_b );
		$this->assertLessThan( $maintenance_on, $http_a );
		$this->assertLessThan( $maintenance_on, $http_b );
		$this->assertLessThan( $first_before, $maintenance_on );
		$this->assertGreaterThan( $first_before, $maintenance_off );
	}

	/**
	 * Tests that Theme_Upgrader::bulk_upgrade() prefetches packages before enabling maintenance mode.
	 *
	 * @ticket 67115
	 */
	public function test_theme_bulk_upgrade_prefetches_before_maintenance_mode() {
		$events         = array();
		$requested_urls = array();
		$unpack_calls   = array();

		$active_theme = get_stylesheet();
		$other_theme  = 'default' === $active_theme ? 'theme1' : 'default';
		$url_a        = 'https://downloads.wordpress.org/theme/active.zip';
		$url_b        = 'https://downloads.wordpress.org/theme/other.zip';

		$this->mock_http_downloads( $requested_urls, $events );

		$update_themes           = new stdClass();
		$update_themes->response = array(
			$active_theme => array(
				'package'     => $url_a,
				'new_version' => '9.9.9',
			),
			$other_theme  => array(
				'package'     => $url_b,
				'new_version' => '9.9.9',
			),
		);
		set_site_transient( 'update_themes', $update_themes );

		$skin     = $this->create_skin( $events );
		$upgrader = $this->create_upgrader( Theme_Upgrader::class, $skin, $unpack_calls, $events );
		$upgrader->method( 'maintenance_mode' )->willReturnCallback(
			static function ( $enable = false ) use ( &$events ) {
				$events[] = $enable ? 'maintenance:on' : 'maintenance:off';
			}
		);

		$upgrader->bulk_upgrade(
			array( $active_theme, $other_theme ),
			array( 'clear_update_cache' => false )
		);

		$http_a          = array_search( 'http:' . $url_a, $events, true );
		$http_b          = array_search( 'http:' . $url_b, $events, true );
		$maintenance_on  = array_search( 'maintenance:on', $events, true );
		$maintenance_off = array_search( 'maintenance:off', $events, true );
		$first_before    = array_search( 'before', $events, true );

		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $maintenance_on );
		$this->assertIsInt( $maintenance_off );
		$this->assertIsInt( $first_before );
		$this->assertLessThan( $maintenance_on, $http_a );
		$this->assertLessThan( $maintenance_on, $http_b );
		$this->assertLessThan( $first_before, $maintenance_on );
		$this->assertGreaterThan( $first_before, $maintenance_off );
	}

	/**
	 * Sets the update_plugins site transient from a map of plugin file => package URL.
	 *
	 * @param array<string, string> $packages Map of plugin file to package URL.
	 */
	private function set_plugin_updates( array $packages ) {
		$update_plugins           = new stdClass();
		$update_plugins->response = array();

		foreach ( $packages as $plugin => $package ) {
			$update_plugins->response[ $plugin ] = (object) array(
				'package'     => $package,
				'new_version' => '9.9.9',
			);
		}

		set_site_transient( 'update_plugins', $update_plugins );
	}

	/**
	 * Installs a pre_http_request stub that writes fake payloads for streamed downloads.
	 *
	 * @param string[] $requested_urls   Recorded request URLs.
	 * @param string[] $events           Shared event log.
	 * @param array    $responses_by_url Optional custom responses keyed by URL.
	 * @param string[] $downloaded_paths Optional recorded streamed file paths.
	 */
	private function mock_http_downloads( array &$requested_urls, array &$events, array $responses_by_url = array(), array &$downloaded_paths = array() ) {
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
	private function create_skin( array &$events ) {
		return new class( $events ) extends WP_Upgrader_Skin {
			/** @var array */
			public $plugin_info = array();

			/** @var bool */
			public $plugin_active = false;

			/** @var WP_Theme|false|null */
			public $theme_info = null;

			/** @var object|null */
			public $language_update = null;

			/** @var array[] */
			public $feedback_calls = array();

			/** @var string[] */
			private $events;

			public function __construct( array &$events ) {
				$this->events = &$events;
				parent::__construct();
			}

			public function header() {}
			public function footer() {}
			public function bulk_header() {}
			public function bulk_footer() {}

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
				$this->feedback_calls[] = array( $feedback, $args );
				$this->events[]         = 'feedback:' . $feedback;
			}

			public function request_filesystem_credentials( $error = false, $context = '', $allow_relaxed_file_ownership = false ) {
				return true;
			}
		};
	}

	/**
	 * Creates an upgrader mock that keeps bulk_upgrade(), run(), and download_package() real.
	 *
	 * @param string           $class_name      Upgrader class name.
	 * @param WP_Upgrader_Skin $skin            Skin instance.
	 * @param array            $unpack_calls    Recorded unpack_package() calls.
	 * @param string[]         $events          Shared event log.
	 * @param bool             $stub_fs_connect Whether to stub fs_connect() to return true.
	 * @return WP_Upgrader&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function create_upgrader( string $class_name, WP_Upgrader_Skin $skin, array &$unpack_calls, array &$events, bool $stub_fs_connect = true ) {
		$upgrader = $this->getMockBuilder( $class_name )
			->setConstructorArgs( array( $skin ) )
			->onlyMethods( array( 'fs_connect', 'maintenance_mode', 'unpack_package', 'install_package' ) )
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
			static function ( $args ) use ( $upgrader ) {
				$result           = array( 'destination' => $args['destination'] );
				$upgrader->result = $result;
				return $result;
			}
		);

		return $upgrader;
	}

	/**
	 * Filters recorded skin feedback calls to a single message key.
	 *
	 * @param array[] $calls Recorded feedback calls.
	 * @param string  $key   Feedback key to keep.
	 * @return array[]
	 */
	private function filter_feedback( array $calls, string $key ) {
		return array_values(
			array_filter(
				$calls,
				static function ( $call ) use ( $key ) {
					return $key === $call[0];
				}
			)
		);
	}
}
