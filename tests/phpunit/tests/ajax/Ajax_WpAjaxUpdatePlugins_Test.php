<?php
/**
 * Admin Ajax functions to be tested.
 *
 * @package WordPress
 * @subpackage UnitTests
 */

require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Tests the Ajax handler for updating multiple plugins in a batch.
 *
 * @group ajax
 *
 * @covers ::wp_ajax_update_plugins
 * @covers ::_wp_ajax_format_upgrader_error
 */
class Ajax_WpAjaxUpdatePlugins_Test extends WP_Ajax_UnitTestCase {

	/**
	 * Temporary files to remove after each test.
	 *
	 * @var string[]
	 */
	private $temp_files = array();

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
	 * Output buffer level recorded in set_up().
	 *
	 * @var int
	 */
	private $initial_ob_level = 0;

	/**
	 * Registers an in-memory WP_Filesystem stub for upgrade tests.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';

		if ( ! class_exists( 'WP_Filesystem_AjaxUpdatePluginsStub', false ) ) {
			$stub = new class() extends WP_Filesystem_Base {
				/** @var string */
				public $method = 'AjaxUpdatePluginsStub';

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

				public function find_folder( $folder ) {
					if ( WP_CONTENT_DIR === $folder ) {
						return $this->wp_content_dir();
					}
					if ( WP_PLUGIN_DIR === $folder ) {
						return $this->wp_plugins_dir();
					}
					return '/mock-root/custom/' . ltrim( trailingslashit( $folder ), '/' );
				}

				public function exists( $path ) {
					return '/mock-root/wp-content/upgrade/' === trailingslashit( $path )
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
					return true;
				}

				public function delete( $file, $recursive = false, $type = false ) {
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
							'hello.php' => array(
								'name' => 'hello.php',
								'type' => 'f',
							),
						);
					}
					return array();
				}
			};

			class_alias( get_class( $stub ), 'WP_Filesystem_AjaxUpdatePluginsStub' );
		}
	}

	/**
	 * Saves state and prevents unrelated update-check hooks from running.
	 */
	public function set_up() {
		parent::set_up();

		$this->initial_ob_level    = ob_get_level();
		$this->had_filesystem      = array_key_exists( 'wp_filesystem', $GLOBALS );
		$this->original_filesystem = $GLOBALS['wp_filesystem'] ?? null;

		remove_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );
		remove_action( 'upgrader_process_complete', 'wp_version_check' );
		remove_action( 'upgrader_process_complete', 'wp_update_plugins' );
		remove_action( 'upgrader_process_complete', 'wp_update_themes' );
	}

	/**
	 * Restores output buffers, filesystem state, transients, and temporary files.
	 */
	public function tear_down() {
		// Automatic_Upgrader_Skin::header() does not set $done_header, so error() leaks a buffer.
		while ( ob_get_level() > $this->initial_ob_level ) {
			ob_end_clean();
		}

		wp_installing( false );

		foreach ( $this->temp_files as $file ) {
			if ( is_string( $file ) && file_exists( $file ) ) {
				unlink( $file );
			}
		}
		$this->temp_files = array();

		if ( $this->had_filesystem ) {
			$GLOBALS['wp_filesystem'] = $this->original_filesystem;
		} else {
			unset( $GLOBALS['wp_filesystem'] );
		}

		delete_site_transient( 'update_plugins' );

		parent::tear_down();
	}

	/**
	 * @ticket 67114
	 */
	public function test_missing_nonce() {
		$this->expectException( 'WPAjaxDieStopException' );
		$this->expectExceptionMessage( '-1' );
		$this->_handleAjax( 'update-plugins' );
	}

	/**
	 * @ticket 67114
	 */
	public function test_missing_or_malformed_plugins() {
		$this->_setRole( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}

		$expected = array(
			'success' => false,
			'data'    => array(
				'update'       => 'plugin',
				'errorCode'    => 'no_plugin_specified',
				'errorMessage' => 'No plugin specified.',
			),
		);

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$this->assertSame( $expected, json_decode( $this->get_ajax_response( 'update-plugins' ), true ) );

		$_POST['plugins'] = 'hello.php';
		$this->assertSame( $expected, json_decode( $this->get_ajax_response( 'update-plugins' ), true ) );

		$_POST['plugins'] = array(
			array( 'plugin' => 'hello.php' ),
			array( 'slug' => 'hello-dolly' ),
			'invalid',
		);
		$this->assertSame( $expected, json_decode( $this->get_ajax_response( 'update-plugins' ), true ) );
	}

	/**
	 * @ticket 67114
	 */
	public function test_missing_capability() {
		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['plugins']     = array(
			array(
				'plugin' => 'hello.php',
				'slug'   => 'hello-dolly',
			),
		);

		$response = json_decode( $this->get_ajax_response( 'update-plugins' ), true );

		$this->assertSame(
			array(
				'success' => false,
				'data'    => array(
					'update'       => 'plugin',
					'errorMessage' => 'Sorry, you are not allowed to update plugins for this site.',
				),
			),
			$response
		);
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_invalid_and_missing_plugin_files() {
		$this->_setRole( 'administrator' );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['plugins']     = array(
			array(
				'plugin' => '../foo/bar.php',
				'slug'   => 'foo',
			),
			array(
				'plugin' => 'does-not-exist/plugin.php',
				'slug'   => 'does-not-exist',
			),
		);

		$response = json_decode( $this->get_ajax_response( 'update-plugins' ), true );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'plugin', $response['data']['update'] );
		$this->assertCount( 2, $response['data']['results'] );

		$this->assertFalse( $response['data']['results'][0]['success'] );
		$this->assertArrayNotHasKey( 'plugin', $response['data']['results'][0]['data'] );
		$this->assertSame( 'foo', $response['data']['results'][0]['data']['slug'] );
		$this->assertSame( 'Sorry, you are not allowed to update plugins for this site.', $response['data']['results'][0]['data']['errorMessage'] );

		$this->assertFalse( $response['data']['results'][1]['success'] );
		$this->assertSame( 'plugin_not_found', $response['data']['results'][1]['data']['errorCode'] );
		$this->assertSame( 'Plugin file does not exist.', $response['data']['results'][1]['data']['errorMessage'] );
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_update_plugins_up_to_date_and_deduplication() {
		$this->_setRole( 'administrator' );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['plugins']     = array(
			array(
				'plugin' => 'hello.php',
				'slug'   => 'hello-dolly',
			),
			array(
				'plugin' => 'hello.php',
				'slug'   => 'hello-dolly',
			),
			array(
				'plugin' => 'internationalized-plugin.php',
				'slug'   => 'internationalized-plugin',
			),
		);

		wp_installing( true );
		$response = json_decode( $this->get_ajax_response( 'update-plugins' ), true );
		wp_installing( false );

		$this->assertTrue( $response['success'] );
		$this->assertCount( 2, $response['data']['results'] );
		$this->assertFalse( $response['data']['results'][0]['success'] );
		$this->assertSame( 'hello.php', $response['data']['results'][0]['data']['plugin'] );
		$this->assertSame( 'Hello Dolly', $response['data']['results'][0]['data']['pluginName'] );
		$this->assertSame( 'Version 1.7.2', $response['data']['results'][0]['data']['oldVersion'] );
		$this->assertSame( 'The plugin is at the latest version.', $response['data']['results'][0]['data']['errorMessage'] );
		$this->assertFalse( $response['data']['results'][1]['success'] );
		$this->assertSame( 'internationalized-plugin.php', $response['data']['results'][1]['data']['plugin'] );
		$this->assertSame( 'The plugin is at the latest version.', $response['data']['results'][1]['data']['errorMessage'] );
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_update_plugins_mixed_results_without_error_bleed() {
		$this->_setRole( 'administrator' );
		$this->use_stub_filesystem();

		$events = array();
		$url_a  = 'https://downloads.wordpress.org/plugin/hello.zip';
		$url_b  = 'https://downloads.wordpress.org/plugin/i18n.zip';

		$offers = array(
			'hello.php'                    => array(
				'slug'        => 'hello-dolly',
				'plugin'      => 'hello.php',
				'new_version' => '9.9.9',
				'package'     => $url_a,
			),
			'internationalized-plugin.php' => array(
				'slug'        => 'internationalized-plugin',
				'plugin'      => 'internationalized-plugin.php',
				'new_version' => '9.9.9',
				'package'     => $url_b,
			),
		);

		$this->mock_downloads(
			$events,
			array(
				$url_a => array(
					'response' => array(
						'code'    => 404,
						'message' => 'Not Found',
					),
					'headers'  => array(),
				),
			),
			$offers
		);

		add_filter(
			'pre_unzip_file',
			static function () use ( &$events ) {
				$events[] = 'unzip';
				return true;
			}
		);

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['plugins']     = array(
			array(
				'plugin' => 'hello.php',
				'slug'   => 'hello-dolly',
			),
			array(
				'plugin' => '../bad/plugin.php',
				'slug'   => 'bad',
			),
			array(
				'plugin' => 'internationalized-plugin.php',
				'slug'   => 'internationalized-plugin',
			),
			array(
				'plugin' => 'internationalized-plugin-2.php',
				'slug'   => 'internationalized-plugin-2',
			),
		);

		$response = json_decode( $this->get_ajax_response( 'update-plugins' ), true );

		$this->assertTrue( $response['success'] );
		$results = $response['data']['results'];
		$this->assertCount( 4, $results );

		// wp_update_plugins() ran once for the whole batch.
		$this->assertSame( 1, array_count_values( $events )['update-check'] ?? 0 );

		// Both remote packages were prefetched before unpacking began.
		$http_a = array_search( 'download:' . $url_a, $events, true );
		$http_b = array_search( 'download:' . $url_b, $events, true );
		$unzip  = array_search( 'unzip', $events, true );
		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $unzip );
		$this->assertLessThan( $unzip, $http_a );
		$this->assertLessThan( $unzip, $http_b );

		// Item 0 failed download; error data ('Not Found') is preserved.
		$this->assertFalse( $results[0]['success'] );
		$this->assertSame( 'download_failed', $results[0]['data']['errorCode'] );
		$this->assertStringContainsString( 'Not Found', $results[0]['data']['errorMessage'] );

		// Item 1 failed path validation without aborting siblings.
		$this->assertFalse( $results[1]['success'] );
		$this->assertSame( 'bad', $results[1]['data']['slug'] );

		// Item 2 succeeded despite item 0's error on the shared skin.
		$this->assertTrue( $results[2]['success'] );
		$this->assertSame( 'internationalized-plugin.php', $results[2]['data']['plugin'] );

		// Item 3 was already up to date.
		$this->assertFalse( $results[3]['success'] );
		$this->assertSame( 'The plugin is at the latest version.', $results[3]['data']['errorMessage'] );
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_update_plugins_filesystem_connection_failure() {
		$this->_setRole( 'administrator' );
		add_filter( 'request_filesystem_credentials', '__return_false' );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['plugins']     = array(
			array(
				'plugin' => 'hello.php',
				'slug'   => 'hello-dolly',
			),
		);

		wp_installing( true );
		$response = json_decode( $this->get_ajax_response( 'update-plugins' ), true );
		wp_installing( false );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'unable_to_connect_to_filesystem', $response['data']['errorCode'] );
		$this->assertSame( 'Unable to connect to the filesystem. Please confirm your credentials.', $response['data']['errorMessage'] );
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_update_plugins_mid_batch_filesystem_failure() {
		$this->_setRole( 'administrator' );
		$this->use_stub_filesystem( false );

		$calls = 0;
		add_filter(
			'request_filesystem_credentials',
			static function () use ( &$calls ) {
				++$calls;
				// Allow initial bulk_upgrade() fs_connect() and item 0's run(), fail item 1.
				return $calls <= 2;
			}
		);

		$events = array();
		$offers = array(
			'hello.php'                      => array(
				'slug'        => 'hello-dolly',
				'plugin'      => 'hello.php',
				'new_version' => '9.9.9',
				'package'     => 'https://downloads.wordpress.org/plugin/hello.zip',
			),
			'internationalized-plugin.php'   => array(
				'slug'        => 'internationalized-plugin',
				'plugin'      => 'internationalized-plugin.php',
				'new_version' => '9.9.9',
				'package'     => 'https://downloads.wordpress.org/plugin/i18n.zip',
			),
			'internationalized-plugin-2.php' => array(
				'slug'        => 'internationalized-plugin-2',
				'plugin'      => 'internationalized-plugin-2.php',
				'new_version' => '9.9.9',
				'package'     => 'https://downloads.wordpress.org/plugin/i18n-2.zip',
			),
		);
		$this->mock_downloads( $events, array(), $offers );
		add_filter( 'pre_unzip_file', '__return_true' );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['plugins']     = array(
			array(
				'plugin' => 'hello.php',
				'slug'   => 'hello-dolly',
			),
			array(
				'plugin' => 'internationalized-plugin.php',
				'slug'   => 'internationalized-plugin',
			),
			array(
				'plugin' => 'internationalized-plugin-2.php',
				'slug'   => 'internationalized-plugin-2',
			),
		);

		$response = json_decode( $this->get_ajax_response( 'update-plugins' ), true );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'unable_to_connect_to_filesystem', $response['data']['errorCode'] );
		$this->assertCount( 3, $response['data']['results'] );
		$this->assertTrue( $response['data']['results'][0]['success'] );
		$this->assertFalse( $response['data']['results'][1]['success'] );
		$this->assertSame( 'unable_to_connect_to_filesystem', $response['data']['results'][1]['data']['errorCode'] );
		$this->assertFalse( $response['data']['results'][2]['success'] );
		$this->assertSame( 'unable_to_connect_to_filesystem', $response['data']['results'][2]['data']['errorCode'] );
	}

	/**
	 * Enables the in-memory filesystem stub.
	 *
	 * @param bool $allow_credentials Whether to stub request_filesystem_credentials to true.
	 */
	private function use_stub_filesystem( bool $allow_credentials = true ): void {
		if ( $allow_credentials ) {
			add_filter( 'request_filesystem_credentials', '__return_true' );
		}
		add_filter(
			'filesystem_method',
			static function () {
				return 'AjaxUpdatePluginsStub';
			}
		);
		add_filter( 'pre_move_dir', '__return_true' );
	}

	/**
	 * Stubs streamed package downloads.
	 *
	 * @param string[] $events           Shared event log.
	 * @param array    $responses_by_url Optional custom responses keyed by URL.
	 * @param array    $plugin_offers    Optional plugin update-check response entries.
	 */
	private function mock_downloads( array &$events, array $responses_by_url = array(), array $plugin_offers = array() ): void {
		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( &$events, $responses_by_url, $plugin_offers ) {
				if ( str_contains( $url, 'api.wordpress.org/plugins/update-check' ) ) {
					$events[] = 'update-check';
					return array(
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'headers'  => array(),
						'body'     => wp_json_encode(
							array(
								'plugins'      => $plugin_offers,
								'no_update'    => array(),
								'translations' => array(),
							)
						),
					);
				}

				$events[] = 'download:' . $url;

				if ( isset( $responses_by_url[ $url ] ) ) {
					return $responses_by_url[ $url ];
				}

				if ( ! empty( $parsed_args['filename'] ) ) {
					copy( DIR_TESTDATA . '/plugins/link-manager.zip', $parsed_args['filename'] );
					$this->temp_files[] = $parsed_args['filename'];
					$this->temp_files[] = substr( $parsed_args['filename'], 0, -4 ) . '.zip';
				}

				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'headers'  => array( 'content-type' => 'application/zip' ),
				);
			},
			10,
			3
		);
	}
}
