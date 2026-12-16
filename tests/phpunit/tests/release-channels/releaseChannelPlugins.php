<?php

/**
 * Tests for the release channel plugin list and installer.
 *
 * @group release-channels
 * @group upgrade
 */
class Tests_Release_Channel_Plugins extends WP_UnitTestCase {

	/**
	 * Slugs passed to plugins_api().
	 *
	 * @var string[]
	 */
	private array $requested_slugs = array();

	public function set_up(): void {
		parent::set_up();

		self::reset_plugin_dependencies();

		add_filter(
			'wp_release_channel_plugins',
			static function (): array {
				return array(
					'rc-test-preview' => 'preview',
					'rc-test-canary'  => 'canary',
				);
			}
		);
	}

	public function tear_down(): void {
		foreach ( array( 'rc-test-preview', 'rc-test-canary', 'rc-test-noisy' ) as $slug ) {
			$test_plugin_dir = WP_PLUGIN_DIR . '/' . $slug;
			if ( is_dir( $test_plugin_dir ) ) {
				$this->rmdir( $test_plugin_dir );
				rmdir( $test_plugin_dir );
			}
		}

		delete_site_option( 'release_channel' );
		delete_site_option( 'auto_update_plugins' );
		self::reset_plugin_dependencies();
		parent::tear_down();
	}

	/**
	 * Clears the plugin dependency data cached for the request.
	 *
	 * Test plugins with the same file but different headers would otherwise
	 * see each other's Requires Plugins header.
	 */
	private static function reset_plugin_dependencies(): void {
		$defaults = array(
			'plugins'                     => null,
			'plugin_dirnames'             => null,
			'dependencies'                => null,
			'dependency_slugs'            => null,
			'dependent_slugs'             => null,
			'dependency_api_data'         => null,
			'dependency_filepaths'        => null,
			'circular_dependencies_pairs' => null,
			'circular_dependencies_slugs' => null,
			'initialized'                 => false,
		);

		foreach ( $defaults as $property => $value ) {
			$reflection = new ReflectionProperty( 'WP_Plugin_Dependencies', $property );
			if ( PHP_VERSION_ID < 80100 ) {
				$reflection->setAccessible( true );
			}
			$reflection->setValue( null, $value );
		}
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel_plugins
	 */
	public function test_filter_drops_invalid_entries(): void {
		add_filter(
			'wp_release_channel_plugins',
			static function ( array $plugins ): array {
				$plugins['rc-test-unknown'] = 'nightly';
				$plugins[0]                 = 'canary';
				return $plugins;
			},
			20
		);

		$this->assertSame(
			array(
				'rc-test-preview' => 'preview',
				'rc-test-canary'  => 'canary',
			),
			wp_get_release_channel_plugins()
		);
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_plugins_for_release_channel
	 *
	 * @dataProvider data_plugins_for_release_channel
	 *
	 * @param string   $channel  Release channel.
	 * @param string[] $expected Expected plugin slugs.
	 */
	public function test_plugins_for_release_channel( string $channel, array $expected ): void {
		$this->assertSame( $expected, wp_get_plugins_for_release_channel( $channel ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	public function data_plugins_for_release_channel(): array {
		return array(
			'stable'  => array( 'stable', array() ),
			'preview' => array( 'preview', array( 'rc-test-preview' ) ),
			'dev'     => array( 'dev', array( 'rc-test-preview' ) ),
			'canary'  => array( 'canary', array( 'rc-test-preview', 'rc-test-canary' ) ),
			'unknown' => array( 'nightly', array() ),
		);
	}

	/**
	 * Tests that a plugin listed for a channel is also installed on less stable channels.
	 *
	 * @ticket 67048
	 *
	 * @covers ::wp_get_plugins_for_release_channel
	 *
	 * @dataProvider data_plugins_for_release_channel_include_less_stable_channels
	 *
	 * @param string   $channel  Release channel slug.
	 * @param string[] $expected Expected plugin slugs.
	 */
	public function test_plugins_for_release_channel_include_less_stable_channels( string $channel, array $expected ): void {
		add_filter(
			'wp_release_channel_plugins',
			static function ( array $plugins ): array {
				$plugins['rc-test-dev'] = 'dev';
				return $plugins;
			},
			20
		);

		$this->assertSame( $expected, wp_get_plugins_for_release_channel( $channel ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	public function data_plugins_for_release_channel_include_less_stable_channels(): array {
		return array(
			'stable'  => array( 'stable', array() ),
			'preview' => array( 'preview', array( 'rc-test-preview' ) ),
			'dev'     => array( 'dev', array( 'rc-test-preview', 'rc-test-dev' ) ),
			'canary'  => array( 'canary', array( 'rc-test-preview', 'rc-test-canary', 'rc-test-dev' ) ),
		);
	}

	/**
	 * Tests that a plugin listed for 'none' is never installed, even on Canary.
	 *
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel_plugins
	 * @covers ::wp_get_plugins_for_release_channel
	 * @covers ::wp_install_release_channel_plugins
	 */
	public function test_plugin_for_none_is_never_installed(): void {
		add_filter(
			'wp_release_channel_plugins',
			static function ( array $plugins ): array {
				$plugins['rc-test-none'] = 'none';
				return $plugins;
			},
			20
		);

		$this->assertArrayNotHasKey( 'rc-test-none', wp_get_release_channel_plugins() );
		$this->assertSame( array(), wp_get_plugins_for_release_channel( 'none' ) );

		foreach ( wp_get_release_channels() as $channel ) {
			$this->assertNotContains( 'rc-test-none', wp_get_plugins_for_release_channel( $channel ), "A 'none' plugin should not be listed for $channel." );
		}

		wp_set_release_channel( 'canary' );
		add_filter( 'plugins_api', array( $this, 'fail_plugins_api' ), 10, 3 );

		wp_install_release_channel_plugins();

		$this->assertNotContains( 'rc-test-none', $this->requested_slugs, "A 'none' plugin should not be installed on Canary." );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_plugins_for_release_channel
	 */
	public function test_plugins_for_release_channel_defaults_to_site_channel(): void {
		wp_set_release_channel( 'preview' );

		$this->assertSame( array( 'rc-test-preview' ), wp_get_plugins_for_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_install_release_channel_plugins
	 */
	public function test_install_installs_only_the_channels_plugins(): void {
		wp_set_release_channel( 'canary' );
		add_filter( 'plugins_api', array( $this, 'fail_plugins_api' ), 10, 3 );

		$results = wp_install_release_channel_plugins( array( 'rc-test-canary' ) );

		$this->assertSame( array( 'rc-test-preview' ), $this->requested_slugs, 'Skipped plugins should not be requested.' );
		$this->assertIsArray( $results );
		$this->assertSame( array( 'rc-test-preview' ), array_keys( $results ) );
		$this->assertWPError( $results['rc-test-preview'] );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_install_release_channel_plugins
	 */
	public function test_install_does_nothing_on_stable(): void {
		add_filter( 'plugins_api', array( $this, 'fail_plugins_api' ), 10, 3 );

		$this->assertSame( array(), wp_install_release_channel_plugins() );
		$this->assertSame( array(), $this->requested_slugs );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_install_release_channel_plugins
	 */
	public function test_install_skips_installed_plugins(): void {
		wp_set_release_channel( 'preview' );
		add_filter( 'plugins_api', array( $this, 'fail_plugins_api' ), 10, 3 );
		wp_cache_set(
			'plugins',
			array( '' => array( 'rc-test-preview/rc-test-preview.php' => array( 'Name' => 'Test' ) ) ),
			'plugins'
		);

		$this->assertSame( array(), wp_install_release_channel_plugins() );
		$this->assertSame( array(), $this->requested_slugs );

		wp_cache_delete( 'plugins', 'plugins' );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_install_release_channel_plugins
	 */
	public function test_install_respects_file_mods(): void {
		wp_set_release_channel( 'canary' );
		add_filter( 'file_mod_allowed', '__return_false' );

		$this->assertWPError( wp_install_release_channel_plugins() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_install_release_channel_plugins
	 * @covers ::_wp_install_release_channel_plugin
	 */
	public function test_install_activates_and_enables_auto_updates(): void {
		add_filter( 'plugins_auto_update_enabled', '__return_true' );

		$results = $this->install_test_plugins();

		$plugin_file = 'rc-test-preview/rc-test-preview.php';
		$this->assertSame( array( 'rc-test-preview' => $plugin_file ), $results );
		$this->assertTrue( is_plugin_active( $plugin_file ), 'The plugin should be active.' );
		$this->assertContains( $plugin_file, (array) get_site_option( 'auto_update_plugins', array() ), 'Auto-updates should be on.' );

		deactivate_plugins( $plugin_file, true );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::_wp_install_release_channel_plugin
	 * @covers ::_wp_get_release_channel_plugin_unmet_dependencies
	 */
	public function test_install_does_not_activate_plugins_with_unmet_dependencies(): void {
		$results = $this->install_test_plugins( array( 'rc-test-preview' => " * Requires Plugins: rc-test-missing\n" ) );

		$this->assertArrayHasKey( 'rc-test-preview', $results );
		$this->assertWPError( $results['rc-test-preview'] );
		$this->assertSame( 'release_channel_plugin_unmet_dependencies', $results['rc-test-preview']->get_error_code() );
		$this->assertFalse( is_plugin_active( 'rc-test-preview/rc-test-preview.php' ), 'The plugin should not be active.' );
	}

	/**
	 * @ticket 67048
	 *
	 * @group ms-required
	 *
	 * @covers ::_wp_install_release_channel_plugin
	 */
	public function test_install_does_not_network_activate_network_only_plugins(): void {
		$results = $this->install_test_plugins( array( 'rc-test-preview' => " * Network: true\n" ) );

		$this->assertArrayHasKey( 'rc-test-preview', $results );
		$this->assertWPError( $results['rc-test-preview'] );
		$this->assertSame( 'release_channel_plugin_network_only', $results['rc-test-preview']->get_error_code() );
		$this->assertFalse( is_plugin_active_for_network( 'rc-test-preview/rc-test-preview.php' ), 'The plugin should not be network active.' );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::_wp_activate_release_channel_plugin
	 */
	public function test_install_enables_auto_updates_when_activation_prints_output(): void {
		add_filter( 'plugins_auto_update_enabled', '__return_true' );
		// A slug of its own, since PHP only includes each plugin file once per run.
		add_filter(
			'wp_release_channel_plugins',
			static function (): array {
				return array( 'rc-test-noisy' => 'preview' );
			},
			20
		);

		$results = $this->install_test_plugins( array( 'rc-test-noisy' => '' ), 'preview', array( 'rc-test-noisy' => "echo 'Activated.';\n" ) );

		$plugin_file = 'rc-test-noisy/rc-test-noisy.php';
		$this->assertWPError( $results['rc-test-noisy'] );
		$this->assertSame( 'unexpected_output', $results['rc-test-noisy']->get_error_code() );
		$this->assertTrue( is_plugin_active( $plugin_file ), 'The plugin should be active.' );
		$this->assertContains( $plugin_file, (array) get_site_option( 'auto_update_plugins', array() ), 'Auto-updates should be on.' );

		deactivate_plugins( $plugin_file, true );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_install_release_channel_plugins
	 */
	public function test_install_activates_dependencies_from_the_same_list_first(): void {
		$results = $this->install_test_plugins(
			array(
				'rc-test-preview' => " * Requires Plugins: rc-test-canary\n",
				'rc-test-canary'  => '',
			),
			'canary'
		);

		$this->assertSame(
			array(
				'rc-test-preview' => 'rc-test-preview/rc-test-preview.php',
				'rc-test-canary'  => 'rc-test-canary/rc-test-canary.php',
			),
			$results
		);
		$this->assertTrue( is_plugin_active( 'rc-test-preview/rc-test-preview.php' ), 'The dependent plugin should be active.' );

		deactivate_plugins( array( 'rc-test-preview/rc-test-preview.php', 'rc-test-canary/rc-test-canary.php' ), true );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::_wp_get_release_channel_plugin_unmet_dependencies
	 */
	public function test_install_applies_the_dependency_slug_filter(): void {
		add_filter(
			'wp_plugin_dependencies_slug',
			static function ( string $slug ): string {
				return 'rc-test-free' === $slug ? 'rc-test-canary' : $slug;
			}
		);

		$results = $this->install_test_plugins(
			array(
				'rc-test-canary'  => '',
				'rc-test-preview' => " * Requires Plugins: rc-test-free\n",
			),
			'canary'
		);

		$this->assertSame( 'rc-test-preview/rc-test-preview.php', $results['rc-test-preview'] );

		deactivate_plugins( array( 'rc-test-preview/rc-test-preview.php', 'rc-test-canary/rc-test-canary.php' ), true );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_install_release_channel_plugins
	 * @covers ::_wp_get_release_channel_plugin_slug
	 */
	public function test_install_recognizes_installed_single_file_plugins(): void {
		add_filter(
			'wp_release_channel_plugins',
			static function ( array $plugins ): array {
				$plugins['hello-dolly'] = 'preview';
				return $plugins;
			},
			20
		);
		add_filter( 'plugins_api', array( $this, 'fail_plugins_api' ), 10, 3 );
		wp_set_release_channel( 'preview' );

		wp_install_release_channel_plugins();

		$this->assertArrayHasKey( 'hello.php', get_plugins(), 'The Hello Dolly test fixture should be installed.' );
		$this->assertNotContains( 'hello-dolly', $this->requested_slugs );
	}

	/**
	 * Installs generated test plugins.
	 *
	 * @param array<string, string> $plugins Optional. Extra plugin header lines, keyed by slug.
	 *                                       Default only rc-test-preview with no extra headers.
	 * @param string                $channel Optional. Release channel to install for. Default 'preview'.
	 * @param array<string, string> $code    Optional. PHP to add after the plugin header, keyed by slug.
	 *                                       Default empty array.
	 * @return array<string, string|WP_Error> Installer results.
	 */
	private function install_test_plugins( array $plugins = array( 'rc-test-preview' => '' ), string $channel = 'preview', array $code = array() ): array {
		if ( ! class_exists( 'ZipArchive' ) ) {
			$this->markTestSkipped( 'ZipArchive is required.' );
		}

		$zip_files = array();

		foreach ( $plugins as $slug => $headers ) {
			$zip_files[ $slug ] = wp_tempnam( "{$slug}.zip" );
			$zip                = new ZipArchive();
			$zip->open( $zip_files[ $slug ], ZipArchive::OVERWRITE );
			$zip->addFromString( "{$slug}/{$slug}.php", "<?php\n/**\n * Plugin Name: Release Channel Test {$slug}\n{$headers} */\n" . ( $code[ $slug ] ?? '' ) );
			$zip->close();
		}

		add_filter(
			'plugins_api',
			static function ( $result, string $action, object $args ): object {
				$slug = isset( $args->slug ) && is_string( $args->slug ) ? $args->slug : '';
				return (object) array( 'download_link' => "https://example.org/{$slug}.zip" );
			},
			10,
			3
		);
		add_filter(
			'upgrader_pre_download',
			static function ( $reply, string $package ) use ( $zip_files ) {
				$slug = basename( $package, '.zip' );
				return $zip_files[ $slug ] ?? $reply;
			},
			10,
			2
		);
		// The upgrader runs update checks when it finishes.
		add_filter(
			'pre_http_request',
			static function (): array {
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		wp_set_release_channel( $channel );
		$results = wp_install_release_channel_plugins();

		$this->assertIsArray( $results );

		return $results;
	}

	/**
	 * Records the requested slug and fails the request.
	 *
	 * @param false|object|array<string, mixed> $result Response.
	 * @param string                            $action API action.
	 * @param object                            $args   Request arguments.
	 * @return WP_Error Error for every request.
	 */
	public function fail_plugins_api( $result, string $action, object $args ): WP_Error {
		if ( isset( $args->slug ) && is_string( $args->slug ) ) {
			$this->requested_slugs[] = $args->slug;
		}

		return new WP_Error( 'rc_test', 'No network in tests.' );
	}
}
