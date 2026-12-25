<?php
/**
 * Tests for the response of plugins_api() for plugins that were closed on WordPress.org.
 *
 * @group admin
 * @group plugins
 *
 * @covers ::plugins_api
 */
class Tests_Admin_PluginsApiClosedPlugin extends WP_UnitTestCase {

	/**
	 * Sets up shared fixtures.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	}

	/**
	 * Returns a mocked plugin_information response.
	 *
	 * @param array $body The response body, to be JSON encoded.
	 * @return Closure A callback for the `pre_http_request` filter.
	 */
	private function mock_response( $body ) {
		return static function ( $response, $parsed_args, $url ) use ( $body ) {
			if ( ! str_contains( $url, 'api.wordpress.org/plugins/info/1.2/' ) ) {
				return $response;
			}

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $body ),
				'response' => array(
					'code'    => 404,
					'message' => 'Not Found',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
	}

	/**
	 * @ticket 30465
	 */
	public function test_closed_plugin_returns_error_with_closure_data() {
		// The response for a closed plugin, as returned by the API.
		add_filter(
			'pre_http_request',
			$this->mock_response(
				array(
					'error'       => 'closed',
					'name'        => 'Display Widgets',
					'slug'        => 'display-widgets',
					'description' => 'This plugin has been closed as of January 30, 2021 and is not available for download. This closure is permanent. Reason: Security Issue.',
					'closed'      => true,
					'closed_date' => '2021-01-30',
					'reason'      => 'security-issue',
					'reason_text' => 'Security Issue',
				)
			),
			10,
			3
		);

		$result = plugins_api( 'plugin_information', array( 'slug' => 'display-widgets' ) );

		$this->assertWPError( $result, 'A closed plugin should return a WP_Error.' );
		$this->assertSame( 'plugins_api_failed', $result->get_error_code(), 'The error code should not change.' );
		$this->assertSame( 'This plugin has been closed and is no longer available for download.', $result->get_error_message() );

		$data = $result->get_error_data();

		$this->assertIsArray( $data, 'The closure data should be kept as error data.' );
		$this->assertArrayNotHasKey( 'error', $data, 'The error key should not be part of the error data.' );
		$this->assertTrue( $data['closed'] );
		$this->assertSame( '2021-01-30', $data['closed_date'] );
		$this->assertSame( 'security-issue', $data['reason'] );
	}

	/**
	 * @ticket 30465
	 */
	public function test_closed_plugin_without_public_reason_returns_error_with_closure_data() {
		// Within the embargo period the API sends `false` for the reason.
		add_filter(
			'pre_http_request',
			$this->mock_response(
				array(
					'error'       => 'closed',
					'name'        => 'Example',
					'slug'        => 'example',
					'description' => 'This plugin has been closed as of December 1, 2026 and is not available for download. This closure is temporary, pending a full review.',
					'closed'      => true,
					'closed_date' => '2026-12-01',
					'reason'      => false,
					'reason_text' => false,
				)
			),
			10,
			3
		);

		$result = plugins_api( 'plugin_information', array( 'slug' => 'example' ) );

		$this->assertWPError( $result );
		$this->assertFalse( $result->get_error_data()['reason'] );
	}

	/**
	 * @ticket 30465
	 */
	public function test_other_errors_are_unchanged() {
		add_filter( 'pre_http_request', $this->mock_response( array( 'error' => 'Plugin not found.' ) ), 10, 3 );

		$result = plugins_api( 'plugin_information', array( 'slug' => 'does-not-exist' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'plugins_api_failed', $result->get_error_code() );
		$this->assertSame( 'Plugin not found.', $result->get_error_message() );
		$this->assertEmpty( $result->get_error_data(), 'Other errors should not have error data.' );
	}
}
