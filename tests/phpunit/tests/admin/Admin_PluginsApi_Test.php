<?php

require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

/**
 * Tests for plugins_api().
 *
 * @group admin
 * @group plugins
 *
 * @covers ::plugins_api
 * @covers ::_wp_info_api
 */
class Admin_PluginsApi_Test extends WP_UnitTestCase {

	/**
	 * Registers a `pre_http_request` mock returning a default plugin payload per slug,
	 * with optional overrides (an array keyed by slug or a callable `( $slug, $scheme )`).
	 *
	 * @param array|callable $overrides Optional. Per-slug `WP_Error`, raw body string, or array payload.
	 * @param array          $requests  Optional. Populated with recorded request entries.
	 */
	private function mock_http( $overrides = array(), array &$requests = array() ): void {
		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( $overrides, &$requests ) {
				parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $params );
				$slug       = $params['request']['slug'] ?? null;
				$scheme     = wp_parse_url( $url, PHP_URL_SCHEME );
				$requests[] = compact( 'slug', 'scheme', 'url' );

				$response = is_callable( $overrides )
					? $overrides( $slug, $scheme )
					: ( $overrides[ $slug ] ?? null );

				if ( null === $response ) {
					$response = array(
						'name'          => 'Plugin ' . $slug,
						'slug'          => $slug,
						'download_link' => 'https://downloads.wordpress.org/plugin/' . $slug . '.zip',
					);
				} elseif ( is_wp_error( $response ) ) {
					return $response;
				}

				return array(
					'headers'  => array(),
					'body'     => is_string( $response ) ? $response : wp_json_encode( $response ),
					'response' => array(
						'code'    => is_string( $response ) ? 502 : ( isset( $response['error'] ) ? 404 : 200 ),
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	/**
	 * @ticket 67118
	 *
	 * @dataProvider data_slugs_normalization
	 *
	 * @param string[]|string $input Input `slugs` value.
	 */
	public function test_slugs_normalizes_deduplicates_and_returns_stdclass_of_arrays( $input ) {
		$requests      = array();
		$used_multiple = array();

		$this->mock_http(
			static function () use ( &$used_multiple ) {
				$used_multiple[] = in_array( 'wp_remote_request_multiple', wp_debug_backtrace_summary( null, 0, false ), true );
				return null;
			},
			$requests
		);

		$args   = (object) array( 'slugs' => $input );
		$result = plugins_api( 'plugin_information', $args );

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( array( 'hello-dolly', 'akismet', '404', 'error' ), wp_list_pluck( $requests, 'slug' ) );
		$this->assertSame( array( true, true, true, true ), $used_multiple );
		$this->assertStringContainsString( 'api.wordpress.org/plugins/info/1.2/', $requests[0]['url'] );
		$this->assertSame( array( 'hello-dolly', 'akismet', 404, 'error' ), array_keys( get_object_vars( $result ) ) );
		$this->assertSame( $input, $args->slugs, 'Caller args object should retain its slugs property.' );

		foreach ( array( 'hello-dolly', 'akismet', '404', 'error' ) as $slug ) {
			$this->assertIsArray( $result->{$slug} );
			$this->assertArrayNotHasKey( 'error', $result->{$slug} );
			$this->assertSame( 'Plugin ' . $slug, $result->{$slug}['name'] );
			$this->assertArrayHasKey( 'download_link', $result->{$slug} );
		}
	}

	/**
	 * @return array[]
	 */
	public function data_slugs_normalization() {
		return array(
			'array with whitespace and duplicates' => array( array( ' hello-dolly ', '', 'akismet', 'hello-dolly', '   ', 404, '404', 'error' ) ),
			'comma-separated string'               => array( ' hello-dolly , , akismet, hello-dolly , 404, error ' ),
		);
	}

	/**
	 * @ticket 67118
	 *
	 * @dataProvider data_empty_slugs
	 *
	 * @param string[]|string $input Empty `slugs` value.
	 */
	public function test_empty_slugs_returns_empty_stdclass_without_requests_or_filters( $input ) {
		$requests     = array();
		$filter_count = did_filter( 'plugins_api_args' );
		$this->mock_http( static fn() => new WP_Error( 'unexpected', 'Should not be called.' ), $requests );

		$result = plugins_api( 'plugin_information', array( 'slugs' => $input ) );

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( array(), get_object_vars( $result ) );
		$this->assertSame( array(), $requests );
		$this->assertSame( $filter_count, did_filter( 'plugins_api_args' ) );
	}

	/**
	 * @return array[]
	 */
	public function data_empty_slugs() {
		return array(
			'empty array'       => array( array() ),
			'empty string'      => array( '' ),
			'whitespace commas' => array( ' , , ' ),
			'blank array items' => array( array( '', '  ' ) ),
		);
	}

	/**
	 * @ticket 67118
	 *
	 * @dataProvider data_invalid_slugs
	 *
	 * @param mixed $input Invalid `slugs` value.
	 */
	public function test_invalid_slugs_returns_wp_error( $input ) {
		$result = plugins_api( 'plugin_information', array( 'slugs' => $input ) );

		$this->assertWPError( $result );
		$this->assertSame( 'plugins_api_failed', $result->get_error_code() );
	}

	/**
	 * @return array[]
	 */
	public function data_invalid_slugs() {
		return array(
			'integer'          => array( 123 ),
			'object'           => array( new stdClass() ),
			'nested array'     => array( array( 'akismet', array( 'bad' ) ) ),
			'null array entry' => array( array( 'akismet', null ) ),
			'bool array entry' => array( array( 'akismet', true ) ),
		);
	}

	/**
	 * @ticket 67118
	 */
	public function test_empty_slugs_with_slug_uses_single_slug_path() {
		$this->mock_http();

		$result = plugins_api(
			'plugin_information',
			array(
				'slug'  => 'akismet',
				'slugs' => array(),
			)
		);

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( 'Plugin akismet', $result->name );
	}

	/**
	 * @ticket 67118
	 */
	public function test_filters_run_per_slug_and_support_args_mutation() {
		$seen_args   = array();
		$seen_api    = array();
		$seen_result = array();
		$requests    = array();

		add_filter(
			'plugins_api_args',
			static function ( $args, $action ) use ( &$seen_args ) {
				$seen_args[] = array( $action, $args->slug, property_exists( $args, 'slugs' ) );
				if ( 'beta' === $args->slug ) {
					$args->slug   = 'beta-renamed';
					$args->fields = array( 'icons' => true );
				}
				return $args;
			},
			10,
			2
		);
		add_filter(
			'plugins_api',
			static function ( $res, $action, $args ) use ( &$seen_api ) {
				$seen_api[] = array( $action, $args->slug, property_exists( $args, 'slugs' ) );
				return $res;
			},
			10,
			3
		);
		add_filter(
			'plugins_api_result',
			static function ( $res, $action, $args ) use ( &$seen_result ) {
				$seen_result[] = array( $action, $args->slug, property_exists( $args, 'slugs' ), is_object( $res ) );
				$res->filtered = true;
				return $res;
			},
			10,
			3
		);

		$this->mock_http( array(), $requests );
		$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );

		$this->assertSame( array( array( 'plugin_information', 'alpha', false ), array( 'plugin_information', 'beta', false ) ), $seen_args );
		$this->assertSame( array( array( 'plugin_information', 'alpha', false ), array( 'plugin_information', 'beta-renamed', false ) ), $seen_api );
		$this->assertSame( array( array( 'plugin_information', 'alpha', false, true ), array( 'plugin_information', 'beta-renamed', false, true ) ), $seen_result );
		$this->assertStringNotContainsString( 'icons', $requests[0]['url'] );
		$this->assertStringContainsString( 'beta-renamed', $requests[1]['url'] );
		$this->assertStringContainsString( 'icons', $requests[1]['url'] );
		$this->assertSame( 'Plugin alpha', $result->alpha['name'] );
		$this->assertTrue( $result->alpha['filtered'] );
		$this->assertSame( 'Plugin beta-renamed', $result->beta['name'] );
		$this->assertFalse( property_exists( $result, 'beta-renamed' ) );
	}

	/**
	 * @ticket 67118
	 */
	public function test_short_circuit_partial_and_full() {
		$requests = array();
		$local    = array(
			'custom'  => (object) array( 'name' => 'Custom Plugin' ),
			'blocked' => new WP_Error( 'blocked', 'Not allowed.' ),
		);

		add_filter( 'plugins_api', static fn( $res, $action, $args ) => $local[ $args->slug ] ?? $res, 10, 3 );
		$this->mock_http( array(), $requests );

		$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'custom', 'remote', 'blocked' ) ) );

		$this->assertSame( array( 'remote' ), wp_list_pluck( $requests, 'slug' ) );
		$this->assertSame( array( 'custom', 'remote', 'blocked' ), array_keys( get_object_vars( $result ) ) );
		$this->assertTrue( $result->custom['external'] );
		$this->assertArrayNotHasKey( 'external', $result->remote );
		$this->assertSame(
			array(
				'error'      => 'Not allowed.',
				'error_code' => 'blocked',
			),
			$result->blocked
		);

		$requests  = array();
		$all_local = plugins_api( 'plugin_information', array( 'slugs' => array( 'custom', 'blocked' ) ) );

		$this->assertSame( array(), $requests );
		$this->assertTrue( $all_local->custom['external'] );
	}

	/**
	 * @ticket 67118
	 */
	public function test_api_errors_preserve_payload_and_allow_result_filter_override() {
		$closed_payload = array(
			'error'       => 'closed',
			'name'        => 'Closed Plugin',
			'slug'        => 'closed-plugin',
			'closed'      => true,
			'closed_date' => '2024-01-01',
			'reason'      => 'guideline-violation',
			'reason_text' => 'Guideline Violation',
		);

		$this->mock_http(
			array(
				'missing'          => array( 'error' => 'Plugin not found.' ),
				'closed-plugin'    => $closed_payload,
				'closed-replaced'  => $closed_payload,
				'closed-recovered' => $closed_payload,
			)
		);

		$overrides = array(
			'closed-replaced'  => new WP_Error( 'custom_error', 'Custom message.' ),
			'closed-recovered' => (object) array( 'name' => 'Recovered' ),
		);
		add_filter( 'plugins_api_result', static fn( $res, $action, $args ) => $overrides[ $args->slug ] ?? $res, 10, 3 );

		$result = plugins_api(
			'plugin_information',
			array( 'slugs' => array( 'valid', 'missing', 'closed-plugin', 'closed-replaced', 'closed-recovered' ) )
		);

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( 'Plugin valid', $result->valid['name'] );
		$this->assertSame( array( 'error' => 'Plugin not found.' ), $result->missing );
		$this->assertSame( $closed_payload, $result->{'closed-plugin'} );
		$this->assertSame(
			array(
				'error'      => 'Custom message.',
				'error_code' => 'custom_error',
			),
			$result->{'closed-replaced'}
		);
		$this->assertSame( 'Recovered', $result->{'closed-recovered'}['name'] );
	}

	/**
	 * @ticket 67118
	 */
	public function test_https_fallback_retries_only_failed_items_and_warns_once() {
		if ( ! wp_http_supports( array( 'ssl' ) ) ) {
			$this->markTestSkipped( 'SSL HTTP transport is not supported.' );
		}

		$requests = array();
		$warnings = array();

		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		add_action(
			'wp_trigger_error_always_run',
			static function ( $function_name ) use ( &$warnings ) {
				$warnings[] = $function_name;
			}
		);
		$this->mock_http(
			static fn( $slug, $scheme ) => 'https' === $scheme && in_array( $slug, array( 'beta', '404' ), true )
				? new WP_Error( 'http_request_failed', 'SSL failure.' )
				: null,
			$requests
		);

		$result   = plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta', '404' ) ) );
		$attempts = array_map( static fn( $r ) => $r['scheme'] . ':' . $r['slug'], $requests );

		$this->assertSame( array( 'https:alpha', 'https:beta', 'https:404', 'http:beta', 'http:404' ), $attempts );
		$this->assertSame( array( 'plugins_api' ), $warnings );
		$this->assertSame( 'Plugin beta', $result->beta['name'] );
		$this->assertSame( 'Plugin 404', $result->{'404'}['name'] );

		// JSON requests suppress the SSL fallback warning.
		$warnings               = array();
		$previous_accept        = $_SERVER['HTTP_ACCEPT'] ?? null;
		$_SERVER['HTTP_ACCEPT'] = 'application/json';

		try {
			plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );
		} finally {
			if ( null === $previous_accept ) {
				unset( $_SERVER['HTTP_ACCEPT'] );
			} else {
				$_SERVER['HTTP_ACCEPT'] = $previous_accept;
			}
		}

		$this->assertSame( array(), $warnings );
	}

	/**
	 * @ticket 67118
	 */
	public function test_partial_transport_and_json_failures_keep_sibling_results() {
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		add_filter(
			'plugins_api',
			static fn( $res, $action, $args ) => 'custom' === $args->slug ? (object) array( 'name' => 'Custom' ) : $res,
			10,
			3
		);

		$this->mock_http(
			array(
				'missing'   => array( 'error' => 'Plugin not found.' ),
				'timeout'   => new WP_Error( 'http_request_failed', 'Connection timed out.' ),
				'recovered' => new WP_Error( 'http_request_failed', 'Connection timed out.' ),
				'bad-json'  => '<html>502 Bad Gateway</html>',
			)
		);

		$filtered_slugs = array();
		$error_data     = array();
		add_filter(
			'plugins_api_result',
			static function ( $res, $action, $args ) use ( &$filtered_slugs, &$error_data ) {
				$filtered_slugs[] = $args->slug;
				if ( is_wp_error( $res ) ) {
					$error_data[ $args->slug ] = $res->get_error_data();
				}
				return 'recovered' === $args->slug ? (object) array( 'name' => 'Recovered' ) : $res;
			},
			10,
			3
		);

		$slugs  = array( 'alpha', 'custom', 'missing', 'timeout', 'bad-json', 'recovered' );
		$result = plugins_api( 'plugin_information', array( 'slugs' => $slugs ) );

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( $slugs, $filtered_slugs );
		$this->assertSame( 'Connection timed out.', $error_data['timeout'] );
		$this->assertSame( '<html>502 Bad Gateway</html>', $error_data['bad-json'] );
		$this->assertArrayHasKey( 'missing', $error_data );
		$this->assertSame( 'Plugin alpha', $result->alpha['name'] );
		$this->assertTrue( $result->custom['external'] );
		$this->assertSame( array( 'error' => 'Plugin not found.' ), $result->missing );
		$this->assertSame( 'plugins_api_failed', $result->timeout['error_code'] );
		$this->assertStringContainsString( 'An unexpected error occurred.', $result->timeout['error'] );
		$this->assertSame( 'plugins_api_failed', $result->{'bad-json'}['error_code'] );
		$this->assertStringContainsString( 'An unexpected error occurred.', $result->{'bad-json'}['error'] );
		$this->assertSame( 'Recovered', $result->recovered['name'] );
	}

	/**
	 * @ticket 67118
	 */
	public function test_all_request_failures_return_top_level_wp_error() {
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		$this->mock_http(
			array(
				'alpha' => new WP_Error( 'http_request_failed', 'Connection timed out.' ),
				'beta'  => '<html>502 Bad Gateway</html>',
			)
		);

		$filtered_slugs = array();
		add_filter(
			'plugins_api_result',
			static function ( $res, $action, $args ) use ( &$filtered_slugs ) {
				$filtered_slugs[] = $args->slug;
				return $res;
			},
			10,
			3
		);

		$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'plugins_api_failed', $result->get_error_code() );
		$this->assertSame( 'Connection timed out.', $result->get_error_data() );
		$this->assertSame( array( 'alpha', 'beta' ), $filtered_slugs );

		// A short-circuited WP_Error is not a request failure, so keep per-slug results.
		add_filter(
			'plugins_api',
			static fn( $res, $action, $args ) => 'blocked' === $args->slug ? new WP_Error( 'blocked', 'Not allowed.' ) : $res,
			10,
			3
		);

		$mixed = plugins_api( 'plugin_information', array( 'slugs' => array( 'blocked', 'alpha' ) ) );

		$this->assertInstanceOf( stdClass::class, $mixed );
		$this->assertSame( 'blocked', $mixed->blocked['error_code'] );
		$this->assertSame( 'plugins_api_failed', $mixed->alpha['error_code'] );
	}

	/**
	 * @ticket 67118
	 */
	public function test_single_request_uses_wp_remote_get_and_defaults() {
		$used_get   = false;
		$seen_query = array();

		$this->mock_http(
			static function () use ( &$used_get ) {
				$trace    = wp_debug_backtrace_summary( null, 0, false );
				$used_get = in_array( 'wp_remote_get', $trace, true )
					&& ! in_array( 'wp_remote_request_multiple', $trace, true );
				return array(
					'info'    => array( 'page' => 1 ),
					'plugins' => array( array( 'slug' => 'akismet' ) ),
				);
			},
			$seen_query
		);

		$result = plugins_api( 'query_plugins' );

		$this->assertTrue( $used_get );
		$this->assertStringContainsString( 'per_page%5D=24', $seen_query[0]['url'] );
		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( array( array( 'slug' => 'akismet' ) ), $result->plugins );

		add_filter(
			'plugins_api',
			static fn() => (object) array( 'name' => 'External' )
		);

		$short_circuited = plugins_api( 'plugin_information', array( 'slug' => 'external' ) );
		$this->assertTrue( $short_circuited->external );
	}
}
