<?php
/**
 * Admin Ajax functions to be tested.
 *
 * @package WordPress
 * @subpackage UnitTests
 */

require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Tests the Ajax handler for installing multiple plugins in a batch.
 *
 * @group ajax
 *
 * @covers ::wp_ajax_install_plugins
 * @covers ::_wp_ajax_get_install_slugs
 * @covers ::_wp_ajax_build_install_results
 */
class Ajax_WpAjaxInstallPlugins_Test extends WP_Ajax_UnitTestCase {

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
	 * Registers an in-memory WP_Filesystem stub for installation tests.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';

		if ( ! class_exists( 'WP_Filesystem_AjaxInstallPackagesStub', false ) ) {
			$stub = new class() extends WP_Filesystem_Base {
				/** @var string */
				public $method = 'AjaxInstallPackagesStub';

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

				public function find_folder( $folder ) {
					if ( WP_CONTENT_DIR === $folder ) {
						return $this->wp_content_dir();
					}
					if ( WP_PLUGIN_DIR === $folder ) {
						return $this->wp_plugins_dir();
					}
					if ( get_theme_root() === $folder ) {
						return $this->wp_themes_dir();
					}
					return '/mock-root/custom/' . ltrim( trailingslashit( $folder ), '/' );
				}

				public function exists( $path ) {
					return '/mock-root/wp-content/upgrade/' === trailingslashit( $path )
						|| '/mock-root/wp-content/upgrade-temp-backup/' === trailingslashit( $path );
				}

				public function is_dir( $path ) {
					return ! str_ends_with( $path, '.php' ) && ! str_ends_with( $path, '.css' ) && ! str_ends_with( $path, '.maintenance' );
				}

				public function is_file( $file ) {
					return str_ends_with( $file, '.php' ) || str_ends_with( $file, '.css' );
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

			class_alias( get_class( $stub ), 'WP_Filesystem_AjaxInstallPackagesStub' );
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
	 * Restores output buffers, filesystem state, and temporary files.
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

		parent::tear_down();
	}

	/**
	 * @ticket 67112
	 */
	public function test_missing_nonce() {
		$this->expectException( 'WPAjaxDieStopException' );
		$this->expectExceptionMessage( '-1' );
		$this->_handleAjax( 'install-plugins' );
	}

	/**
	 * @ticket 67112
	 *
	 * @dataProvider data_malformed_slugs
	 *
	 * @param mixed $slugs The value of the `slugs` request parameter.
	 */
	public function test_missing_or_malformed_slugs( $slugs ) {
		$this->set_installer_role();

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		if ( null !== $slugs ) {
			$_POST['slugs'] = $slugs;
		}

		$response = json_decode( $this->get_ajax_response( 'install-plugins' ), true );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'plugin', $response['data']['install'] );
		$this->assertSame( 'no_plugin_specified', $response['data']['errorCode'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_malformed_slugs() {
		return array(
			'missing'          => array( null ),
			'string'           => array( 'hello-dolly' ),
			'empty array'      => array( array() ),
			'non-string items' => array( array( array( 'hello-dolly' ), 42 ) ),
			'only empty slugs' => array( array( '', '!!!' ) ),
		);
	}

	/**
	 * @ticket 67112
	 */
	public function test_missing_capability() {
		$this->_setRole( 'subscriber' );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'hello-dolly' );

		$response = json_decode( $this->get_ajax_response( 'install-plugins' ), true );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Sorry, you are not allowed to install plugins on this site.', $response['data']['errorMessage'] );
	}

	/**
	 * @ticket 67112
	 */
	public function test_install_plugins_looks_up_and_downloads_all_packages_before_unpacking() {
		$this->set_installer_role();
		$this->use_stub_filesystem();

		$events  = array();
		$lookups = array();
		$url_a   = 'https://downloads.wordpress.org/plugin/hello-dolly.zip';
		$url_b   = 'https://downloads.wordpress.org/plugin/akismet.zip';

		$this->mock_plugins_api(
			$lookups,
			array(
				'hello-dolly' => $url_a,
				'akismet'     => $url_b,
				'closed'      => new WP_Error( 'plugins_api_failed', 'This plugin has been closed.' ),
			)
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
			)
		);

		add_filter(
			'pre_unzip_file',
			static function () use ( &$events ) {
				$events[] = 'unzip';
				return true;
			}
		);

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'hello-dolly', 'closed', 'akismet', 'hello-dolly', '' );

		$response = json_decode( $this->get_ajax_response( 'install-plugins' ), true );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'plugin', $response['data']['install'] );

		// Duplicate and empty slugs are dropped, and each remaining slug is looked up once.
		$this->assertSame( array( 'hello-dolly', 'closed', 'akismet' ), $lookups );

		$results = $response['data']['results'];
		$this->assertCount( 3, $results );
		$this->assertSame( array( 'hello-dolly', 'closed', 'akismet' ), wp_list_pluck( wp_list_pluck( $results, 'data' ), 'slug' ) );

		// Both remote packages were downloaded before unpacking began.
		$http_a = array_search( 'download:' . $url_a, $events, true );
		$http_b = array_search( 'download:' . $url_b, $events, true );
		$unzip  = array_search( 'unzip', $events, true );
		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $unzip );
		$this->assertLessThan( $unzip, $http_a );
		$this->assertLessThan( $unzip, $http_b );

		// Item 0 failed to download.
		$this->assertFalse( $results[0]['success'] );
		$this->assertSame( 'install', array_keys( $results[0]['data'] )[0] );
		$this->assertSame( 'download_failed', $results[0]['data']['errorCode'] );
		$this->assertStringContainsString( 'Not Found', $results[0]['data']['errorMessage'] );

		// Item 1 failed its lookup and was never downloaded.
		$this->assertFalse( $results[1]['success'] );
		$this->assertSame( 'This plugin has been closed.', $results[1]['data']['errorMessage'] );

		// Item 2 was installed despite the errors of the other items.
		$this->assertTrue( $results[2]['success'] );
		$this->assertSame( 'Akismet', $results[2]['data']['pluginName'] );
		$this->assertArrayNotHasKey( 'errorMessage', $results[2]['data'] );
	}

	/**
	 * @ticket 67112
	 */
	public function test_install_plugins_isolates_single_slug_transport_failure() {
		$this->set_installer_role();
		$this->use_stub_filesystem();

		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );

		$events = array();
		$url_a  = 'https://downloads.wordpress.org/plugin/pa.zip';
		$url_c  = 'https://downloads.wordpress.org/plugin/pc.zip';

		add_filter(
			'pre_http_request',
			static function ( $response, $parsed_args, $url ) use ( $url_a, $url_c ) {
				if ( ! str_contains( $url, 'api.wordpress.org/plugins/info/' ) ) {
					return $response;
				}

				$query = array();
				parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
				$slug = $query['request']['slug'] ?? '';

				if ( 'pb' === $slug ) {
					return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
				}

				$links = array(
					'pa' => $url_a,
					'pc' => $url_c,
				);

				if ( ! isset( $links[ $slug ] ) ) {
					return $response;
				}

				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'name'          => strtoupper( $slug ),
							'slug'          => $slug,
							'version'       => '1.0.0',
							'download_link' => $links[ $slug ],
						)
					),
				);
			},
			10,
			3
		);

		$this->mock_downloads( $events );

		add_filter(
			'pre_unzip_file',
			static function () use ( &$events ) {
				$events[] = 'unzip';
				return true;
			}
		);

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'pa', 'pb', 'pc' );

		$response = json_decode( $this->get_ajax_response( 'install-plugins' ), true );

		$this->assertTrue( $response['success'] );
		$results = $response['data']['results'];
		$this->assertCount( 3, $results );
		$this->assertSame( array( 'pa', 'pb', 'pc' ), wp_list_pluck( wp_list_pluck( $results, 'data' ), 'slug' ) );

		$this->assertTrue( $results[0]['success'] );
		$this->assertSame( 'PA', $results[0]['data']['pluginName'] );

		$this->assertFalse( $results[1]['success'] );
		$this->assertNotEmpty( $results[1]['data']['errorMessage'] );

		$this->assertTrue( $results[2]['success'] );
		$this->assertSame( 'PC', $results[2]['data']['pluginName'] );

		// Sibling packages were downloaded before unpacking began, while the timed-out slug was skipped.
		$http_a = array_search( 'download:' . $url_a, $events, true );
		$http_c = array_search( 'download:' . $url_c, $events, true );
		$unzip  = array_search( 'unzip', $events, true );
		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_c );
		$this->assertIsInt( $unzip );
		$this->assertLessThan( $unzip, $http_a );
		$this->assertLessThan( $unzip, $http_c );
	}

	/**
	 * @ticket 67112
	 */
	public function test_install_plugins_reports_a_failed_lookup_for_every_item() {
		$this->set_installer_role();

		$installs = 0;
		add_filter(
			'upgrader_pre_download',
			static function ( $reply ) use ( &$installs ) {
				++$installs;
				return $reply;
			}
		);

		add_filter(
			'pre_http_request',
			static function ( $response, $parsed_args, $url ) {
				// An invalid response body fails the lookup as a whole.
				if ( str_contains( $url, 'api.wordpress.org/plugins/info/' ) ) {
					return array(
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'headers'  => array(),
						'body'     => 'Not JSON.',
					);
				}
				return $response;
			},
			10,
			3
		);

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'hello-dolly', 'akismet' );

		$response = json_decode( $this->get_ajax_response( 'install-plugins' ), true );

		$this->assertTrue( $response['success'] );
		$this->assertCount( 2, $response['data']['results'] );

		foreach ( $response['data']['results'] as $result ) {
			$this->assertFalse( $result['success'] );
			$this->assertNotEmpty( $result['data']['errorMessage'] );
		}

		$this->assertSame( 0, $installs, 'Nothing should be downloaded when the lookup fails.' );
	}

	/**
	 * @ticket 67112
	 */
	public function test_install_plugins_filesystem_connection_failure() {
		$this->set_installer_role();
		add_filter( 'request_filesystem_credentials', '__return_false' );

		$lookups = array();
		$this->mock_plugins_api(
			$lookups,
			array(
				'hello-dolly' => 'https://downloads.wordpress.org/plugin/hello-dolly.zip',
				'akismet'     => 'https://downloads.wordpress.org/plugin/akismet.zip',
			)
		);

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'hello-dolly', 'akismet' );

		wp_installing( true );
		$response = json_decode( $this->get_ajax_response( 'install-plugins' ), true );
		wp_installing( false );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'unable_to_connect_to_filesystem', $response['data']['errorCode'] );
		$this->assertCount( 2, $response['data']['results'] );

		foreach ( $response['data']['results'] as $result ) {
			$this->assertFalse( $result['success'] );
			$this->assertSame( 'unable_to_connect_to_filesystem', $result['data']['errorCode'] );
		}
	}

	/**
	 * Sets up an administrator user with plugin installation privileges, including on multisite.
	 */
	private function set_installer_role(): void {
		$this->_setRole( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	/**
	 * Enables the in-memory filesystem stub.
	 */
	private function use_stub_filesystem(): void {
		add_filter( 'request_filesystem_credentials', '__return_true' );
		add_filter(
			'filesystem_method',
			static function () {
				return 'AjaxInstallPackagesStub';
			}
		);
		add_filter( 'pre_move_dir', '__return_true' );
	}

	/**
	 * Short-circuits plugins_api() lookups.
	 *
	 * @param string[] $lookups  Shared log of the looked up slugs.
	 * @param array    $packages Download links or WP_Error objects keyed by slug.
	 */
	private function mock_plugins_api( array &$lookups, array $packages ): void {
		add_filter(
			'plugins_api',
			static function ( $result, $action, $args ) use ( &$lookups, $packages ) {
				if ( 'plugin_information' !== $action || empty( $args->slug ) ) {
					return $result;
				}

				$lookups[] = $args->slug;

				if ( ! isset( $packages[ $args->slug ] ) ) {
					return new WP_Error( 'plugins_api_failed', 'Plugin not found.' );
				}

				if ( is_wp_error( $packages[ $args->slug ] ) ) {
					return $packages[ $args->slug ];
				}

				return (object) array(
					'name'          => ucwords( str_replace( '-', ' ', $args->slug ) ),
					'slug'          => $args->slug,
					'version'       => '1.0.0',
					'download_link' => $packages[ $args->slug ],
				);
			},
			10,
			3
		);
	}

	/**
	 * Stubs streamed package downloads.
	 *
	 * @param string[] $events           Shared event log.
	 * @param array    $responses_by_url Optional custom responses keyed by URL.
	 */
	private function mock_downloads( array &$events, array $responses_by_url = array() ): void {
		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) use ( &$events, $responses_by_url ) {
				if ( ! str_starts_with( $url, 'https://downloads.wordpress.org/' ) ) {
					return $response;
				}

				$events[] = 'download:' . $url;

				if ( isset( $responses_by_url[ $url ] ) ) {
					return $responses_by_url[ $url ];
				}

				if ( ! empty( $parsed_args['filename'] ) ) {
					copy( DIR_TESTDATA . '/plugins/link-manager.zip', $parsed_args['filename'] );
					$this->temp_files[] = $parsed_args['filename'];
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
