<?php
/**
 * Admin Ajax functions to be tested.
 *
 * @package WordPress
 * @subpackage UnitTests
 */

require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Tests the Ajax handler for updating multiple themes in a batch.
 *
 * @group ajax
 *
 * @covers ::wp_ajax_update_themes
 */
class Ajax_WpAjaxUpdateThemes_Test extends WP_Ajax_UnitTestCase {

	/**
	 * Original $GLOBALS['wp_theme_directories'] value.
	 *
	 * @var mixed
	 */
	private $orig_theme_dir;

	/**
	 * Test theme root directory.
	 *
	 * @var string
	 */
	private $theme_root;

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

		if ( ! class_exists( 'WP_Filesystem_AjaxUpdateThemesStub', false ) ) {
			$stub = new class() extends WP_Filesystem_Base {
				/** @var string */
				public $method = 'AjaxUpdateThemesStub';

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

				public function wp_themes_dir( $theme = false ) {
					return '/mock-root/wp-content/themes/';
				}

				public function find_folder( $folder ) {
					if ( WP_CONTENT_DIR === $folder ) {
						return $this->wp_content_dir();
					}
					return '/mock-root/custom/' . ltrim( trailingslashit( $folder ), '/' );
				}

				public function exists( $path ) {
					return '/mock-root/wp-content/upgrade/' === trailingslashit( $path )
						|| '/mock-root/wp-content/upgrade-temp-backup/' === trailingslashit( $path );
				}

				public function is_dir( $path ) {
					return ! str_ends_with( $path, '.css' ) && ! str_ends_with( $path, '.maintenance' );
				}

				public function is_file( $file ) {
					return str_ends_with( $file, '.css' );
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
							'style.css' => array(
								'name' => 'style.css',
								'type' => 'f',
							),
						);
					}
					return array();
				}
			};

			class_alias( get_class( $stub ), 'WP_Filesystem_AjaxUpdateThemesStub' );
		}
	}

	/**
	 * Registers the test theme directory and saves state.
	 */
	public function set_up() {
		parent::set_up();

		$this->initial_ob_level    = ob_get_level();
		$this->had_filesystem      = array_key_exists( 'wp_filesystem', $GLOBALS );
		$this->original_filesystem = $GLOBALS['wp_filesystem'] ?? null;

		$this->theme_root                = DIR_TESTDATA . '/themedir1';
		$this->orig_theme_dir            = $GLOBALS['wp_theme_directories'];
		$GLOBALS['wp_theme_directories'] = array( WP_CONTENT_DIR . '/themes', $this->theme_root );

		add_filter( 'theme_root', array( $this, 'filter_theme_root' ) );
		add_filter( 'stylesheet_root', array( $this, 'filter_theme_root' ) );
		add_filter( 'template_root', array( $this, 'filter_theme_root' ) );

		remove_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );
		remove_action( 'upgrader_process_complete', 'wp_version_check' );
		remove_action( 'upgrader_process_complete', 'wp_update_plugins' );
		remove_action( 'upgrader_process_complete', 'wp_update_themes' );

		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );
	}

	/**
	 * Restores output buffers, theme directories, filesystem state, and temporary files.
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

		$GLOBALS['wp_theme_directories'] = $this->orig_theme_dir;
		remove_filter( 'theme_root', array( $this, 'filter_theme_root' ) );
		remove_filter( 'stylesheet_root', array( $this, 'filter_theme_root' ) );
		remove_filter( 'template_root', array( $this, 'filter_theme_root' ) );
		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );

		parent::tear_down();
	}

	/**
	 * Replaces the normal theme root directory with the test fixture directory.
	 *
	 * @return string
	 */
	public function filter_theme_root() {
		return $this->theme_root;
	}

	/**
	 * @ticket 67114
	 */
	public function test_missing_nonce() {
		$this->expectException( 'WPAjaxDieStopException' );
		$this->expectExceptionMessage( '-1' );
		$this->_handleAjax( 'update-themes' );
	}

	/**
	 * @ticket 67114
	 */
	public function test_missing_or_malformed_slugs() {
		$this->_setRole( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}

		$expected = array(
			'success' => false,
			'data'    => array(
				'update'       => 'theme',
				'errorCode'    => 'no_theme_specified',
				'errorMessage' => 'No theme specified.',
			),
		);

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$this->assertSame( $expected, json_decode( $this->get_ajax_response( 'update-themes' ), true ) );

		$_POST['slugs'] = 'theme1';
		$this->assertSame( $expected, json_decode( $this->get_ajax_response( 'update-themes' ), true ) );

		$_POST['slugs'] = array( '', '///', array( 'theme1' ) );
		$this->assertSame( $expected, json_decode( $this->get_ajax_response( 'update-themes' ), true ) );
	}

	/**
	 * @ticket 67114
	 */
	public function test_missing_capability() {
		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'theme1' );

		$response = json_decode( $this->get_ajax_response( 'update-themes' ), true );

		$this->assertSame(
			array(
				'success' => false,
				'data'    => array(
					'update'       => 'theme',
					'errorMessage' => 'Sorry, you are not allowed to update themes for this site.',
				),
			),
			$response
		);
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_update_themes_up_to_date_uppercase_and_deduplication() {
		$this->_setRole( 'administrator' );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'theme1', 'camelCase', 'theme1', 'foo[bar]' );

		wp_installing( true );
		$response = json_decode( $this->get_ajax_response( 'update-themes' ), true );
		wp_installing( false );

		$this->assertTrue( $response['success'] );
		$results = $response['data']['results'];
		$this->assertCount( 3, $results );
		$this->assertSame( 'theme1', $results[0]['data']['slug'] );
		$this->assertSame( 'The theme is at the latest version.', $results[0]['data']['errorMessage'] );
		$this->assertSame( 'camelCase', $results[1]['data']['slug'] );
		$this->assertSame( '1.0', $results[1]['data']['oldVersion'] );
		$this->assertSame( 'foobar', $results[2]['data']['slug'] );
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_update_themes_mixed_results_without_error_bleed() {
		$this->_setRole( 'administrator' );
		$this->use_stub_filesystem();

		$events = array();
		$url_a  = 'https://downloads.wordpress.org/theme/theme1.zip';
		$url_b  = 'https://downloads.wordpress.org/theme/sandbox.zip';

		set_site_transient(
			'update_themes',
			(object) array(
				'last_checked' => time(),
				'response'     => array(
					'theme1'  => array(
						'theme'       => 'theme1',
						'new_version' => '9.9.9',
						'package'     => $url_a,
					),
					'sandbox' => array(
						'theme'       => 'sandbox',
						'new_version' => '9.9.9',
						'package'     => $url_b,
					),
				),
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
		$_POST['slugs']       = array( 'theme1', 'sandbox', 'camelCase' );

		$response = json_decode( $this->get_ajax_response( 'update-themes' ), true );

		$this->assertTrue( $response['success'] );
		$results = $response['data']['results'];
		$this->assertCount( 3, $results );

		$http_a = array_search( 'download:' . $url_a, $events, true );
		$http_b = array_search( 'download:' . $url_b, $events, true );
		$unzip  = array_search( 'unzip', $events, true );
		$this->assertIsInt( $http_a );
		$this->assertIsInt( $http_b );
		$this->assertIsInt( $unzip );
		$this->assertLessThan( $unzip, $http_a );
		$this->assertLessThan( $unzip, $http_b );

		$this->assertFalse( $results[0]['success'] );
		$this->assertSame( 'download_failed', $results[0]['data']['errorCode'] );
		$this->assertStringContainsString( 'Not Found', $results[0]['data']['errorMessage'] );

		$this->assertTrue( $results[1]['success'] );
		$this->assertSame( 'sandbox', $results[1]['data']['slug'] );

		$this->assertFalse( $results[2]['success'] );
		$this->assertSame( 'The theme is at the latest version.', $results[2]['data']['errorMessage'] );
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_update_themes_filesystem_connection_failure() {
		$this->_setRole( 'administrator' );
		add_filter( 'request_filesystem_credentials', '__return_false' );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'theme1' );

		wp_installing( true );
		$response = json_decode( $this->get_ajax_response( 'update-themes' ), true );
		wp_installing( false );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'unable_to_connect_to_filesystem', $response['data']['errorCode'] );
	}

	/**
	 * @ticket 67114
	 * @group ms-excluded
	 */
	public function test_update_themes_mid_batch_filesystem_failure() {
		$this->_setRole( 'administrator' );
		$this->use_stub_filesystem( false );

		$calls = 0;
		add_filter(
			'request_filesystem_credentials',
			static function () use ( &$calls ) {
				++$calls;
				return $calls <= 2;
			}
		);

		$events = array();
		$this->mock_downloads( $events );
		add_filter( 'pre_unzip_file', '__return_true' );

		set_site_transient(
			'update_themes',
			(object) array(
				'last_checked' => time(),
				'response'     => array(
					'theme1'    => array(
						'theme'       => 'theme1',
						'new_version' => '9.9.9',
						'package'     => 'https://downloads.wordpress.org/theme/theme1.zip',
					),
					'sandbox'   => array(
						'theme'       => 'sandbox',
						'new_version' => '9.9.9',
						'package'     => 'https://downloads.wordpress.org/theme/sandbox.zip',
					),
					'camelCase' => array(
						'theme'       => 'camelCase',
						'new_version' => '9.9.9',
						'package'     => 'https://downloads.wordpress.org/theme/camelcase.zip',
					),
				),
			)
		);

		$_POST['_ajax_nonce'] = wp_create_nonce( 'updates' );
		$_POST['slugs']       = array( 'theme1', 'sandbox', 'camelCase' );

		$response = json_decode( $this->get_ajax_response( 'update-themes' ), true );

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
				return 'AjaxUpdateThemesStub';
			}
		);
		add_filter( 'pre_move_dir', '__return_true' );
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
