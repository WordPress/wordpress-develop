<?php
/**
 * Tests for how wp_update_plugins() stores the response of the update-check API.
 *
 * @group update
 * @group plugins
 *
 * @covers ::wp_update_plugins
 */
class Tests_Update_WpUpdatePluginsClosed extends WP_UnitTestCase {

	/**
	 * The URL of the last update-check request.
	 *
	 * @var string
	 */
	private $request_url = '';

	/**
	 * The body of the last update-check request.
	 *
	 * @var array
	 */
	private $request_body = array();

	public function set_up() {
		parent::set_up();

		delete_site_transient( 'update_plugins' );

		// Pretend these plugins are installed.
		wp_cache_set(
			'plugins',
			array(
				'' => array(
					'closed-plugin/closed-plugin.php' => $this->plugin_headers( 'Closed Plugin' ),
					'embargoed/embargoed.php'         => $this->plugin_headers( 'Embargoed' ),
					'premium/premium.php'             => $this->plugin_headers( 'Premium', 'https://example.com/premium' ),
					'forced-update/forced-update.php' => $this->plugin_headers( 'Forced Update' ),
					'shop-closed/shop-closed.php'     => $this->plugin_headers( 'Shop Closed', 'https://example.com/shop-closed' ),
					'shop-open/shop-open.php'         => $this->plugin_headers( 'Shop Open', 'https://example.com/shop-open' ),
				),
			),
			'plugins'
		);
	}

	public function tear_down() {
		delete_site_transient( 'update_plugins' );
		wp_cache_delete( 'plugins', 'plugins' );
		parent::tear_down();
	}

	/**
	 * Returns plugin headers, as get_plugins() would.
	 *
	 * @param string $name       Plugin name.
	 * @param string $update_uri Optional. The Update URI header.
	 * @return array Plugin headers.
	 */
	private function plugin_headers( $name, $update_uri = '' ) {
		return array(
			'Name'            => $name,
			'PluginURI'       => '',
			'Version'         => '1.0',
			'Description'     => '',
			'Author'          => '',
			'AuthorURI'       => '',
			'TextDomain'      => '',
			'DomainPath'      => '',
			'Network'         => false,
			'RequiresWP'      => '',
			'RequiresPHP'     => '',
			'UpdateURI'       => $update_uri,
			'RequiresPlugins' => '',
			'Title'           => $name,
			'AuthorName'      => '',
		);
	}

	/**
	 * Mocks the update-check API with a response in the 1.2 format.
	 */
	private function mock_update_check() {
		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args, $url ) {
				if ( ! str_contains( $url, 'api.wordpress.org/plugins/update-check/' ) ) {
					return $response;
				}

				$this->request_url  = $url;
				$this->request_body = $parsed_args['body'];

				$body = array(
					'plugins'      => array(
						'forced-update/forced-update.php' => array(
							'id'          => 'w.org/plugins/forced-update',
							'slug'        => 'forced-update',
							'plugin'      => 'forced-update/forced-update.php',
							'new_version' => '3.1',
							'package'     => 'https://downloads.wordpress.org/plugin/forced-update.3.1.zip',
							'autoupdate'  => array(
								array(
									'new_version'    => '1.1',
									'package'        => 'https://downloads.wordpress.org/plugin/forced-update.1.1.zip',
									'upgrade_notice' => 'Security release.',
								),
							),
						),
					),
					'no_update'    => array(),
					'translations' => array(),
					'closed'       => array(
						'closed-plugin/closed-plugin.php' => array(
							'id'            => 'w.org/plugins/closed-plugin',
							'slug'          => 'closed-plugin',
							'plugin'        => 'closed-plugin/closed-plugin.php',
							'closed_on'     => '2021-01-30',
							'closed_reason' => 'author-request',
						),
						'embargoed/embargoed.php'         => array(
							'slug'      => 'embargoed',
							'closed_on' => '2026-12-01',
						),
						'premium/premium.php'             => array(
							'slug'          => 'premium',
							'closed_on'     => '2020-01-01',
							'closed_reason' => 'unused',
						),
						'not-installed/not-installed.php' => array(
							'slug'          => 'not-installed',
							'closed_reason' => 'unused',
						),
					),
				);

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	/**
	 * @ticket 30465
	 */
	public function test_uses_version_1_2_of_the_api() {
		$this->mock_update_check();

		wp_update_plugins();

		$this->assertStringContainsString( '/plugins/update-check/1.2/', $this->request_url );
		$this->assertArrayNotHasKey( 'all', $this->request_body, 'Version 1.2 always returns all plugins, so `all` is not sent.' );
	}

	/**
	 * @ticket 30465
	 */
	public function test_stores_closed_plugins() {
		$this->mock_update_check();

		wp_update_plugins();

		$current = get_site_transient( 'update_plugins' );

		$this->assertIsArray( $current->closed );
		$this->assertArrayHasKey( 'closed-plugin/closed-plugin.php', $current->closed );
		$this->assertSame( 'author-request', $current->closed['closed-plugin/closed-plugin.php']->closed_reason );

		// The embargo is applied when the notice is shown, the data is stored as is.
		$this->assertArrayHasKey( 'embargoed/embargoed.php', $current->closed );
	}

	/**
	 * @ticket 30465
	 */
	public function test_ignores_plugins_that_are_not_installed() {
		$this->mock_update_check();

		wp_update_plugins();

		$this->assertArrayNotHasKey( 'not-installed/not-installed.php', get_site_transient( 'update_plugins' )->closed );
	}

	/**
	 * @ticket 30465
	 */
	public function test_ignores_plugins_with_a_third_party_update_uri() {
		$this->mock_update_check();

		wp_update_plugins();

		$this->assertArrayNotHasKey( 'premium/premium.php', get_site_transient( 'update_plugins' )->closed );
	}

	/**
	 * Version 1.2 lists forced security updates under `autoupdate`, which is left for WP_Automatic_Updater.
	 *
	 * @ticket 30465
	 * @ticket 53333
	 */
	public function test_keeps_forced_autoupdates_for_the_automatic_updater() {
		$this->mock_update_check();

		wp_update_plugins();

		$update = get_site_transient( 'update_plugins' )->response['forced-update/forced-update.php'];

		$this->assertSame( '3.1', $update->new_version, 'The latest version should be offered as the update.' );
		$this->assertIsArray( $update->autoupdate );
		$this->assertSame( '1.1', $update->autoupdate[0]['new_version'] );
		$this->assertSame( 'https://downloads.wordpress.org/plugin/forced-update.1.1.zip', $update->autoupdate[0]['package'] );
	}

	/**
	 * Adds a filter that reports plugins on example.com as closed or open.
	 */
	private function mock_third_party_update_server() {
		add_filter(
			'update_plugins_example.com',
			static function ( $update, $plugin_data, $plugin_file ) {
				if ( 'shop-closed/shop-closed.php' === $plugin_file ) {
					return array(
						'slug'          => 'shop-closed',
						'closed'        => true,
						'closed_on'     => '2026-11-01',
						'closed_reason' => 'author-request',
					);
				}

				if ( 'shop-open/shop-open.php' === $plugin_file ) {
					return array(
						'slug'    => 'shop-open',
						'version' => '1.0',
						'closed'  => false,
					);
				}

				return $update;
			},
			10,
			3
		);
	}

	/**
	 * @ticket 30465
	 */
	public function test_stores_closures_reported_by_a_third_party_update_server() {
		$this->mock_update_check();
		$this->mock_third_party_update_server();

		wp_update_plugins();

		$current = get_site_transient( 'update_plugins' );

		$this->assertArrayHasKey( 'shop-closed/shop-closed.php', $current->closed );
		$this->assertSame( 'https://example.com/shop-closed', $current->closed['shop-closed/shop-closed.php']->id, 'The ID should be the Update URI.' );
		$this->assertSame( 'author-request', $current->closed['shop-closed/shop-closed.php']->closed_reason );
		$this->assertArrayNotHasKey( 'shop-closed/shop-closed.php', $current->response, 'A closed plugin should not be offered as an update.' );
		$this->assertArrayNotHasKey( 'shop-closed/shop-closed.php', $current->no_update );
	}

	/**
	 * @ticket 30465
	 */
	public function test_closed_false_is_not_a_closure() {
		$this->mock_update_check();
		$this->mock_third_party_update_server();

		wp_update_plugins();

		$current = get_site_transient( 'update_plugins' );

		$this->assertArrayNotHasKey( 'shop-open/shop-open.php', $current->closed );
		$this->assertArrayHasKey( 'shop-open/shop-open.php', $current->no_update );
	}
}
