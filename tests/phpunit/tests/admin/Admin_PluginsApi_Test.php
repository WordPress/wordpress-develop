<?php

require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

/**
 * Tests for plugins_api().
 *
 * @group admin
 * @group plugins
 *
 * @covers ::plugins_api
 * @covers ::_wp_plugins_api_multiple
 */
class Admin_PluginsApi_Test extends WP_UnitTestCase {

	/**
	 * Builds a mock HTTP response array.
	 *
	 * @param mixed $body JSON-encodable payload, or raw string when `$raw` is true.
	 * @param int   $code HTTP status code.
	 * @param bool  $raw  Whether `$body` is already encoded.
	 * @return array Mock HTTP response.
	 */
	private static function http_response( $body, $code = 200, $raw = false ) {
		return array(
			'headers'  => array(),
			'body'     => $raw ? $body : wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => 200 === $code ? 'OK' : 'Error',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Extracts the `request[slug]` query parameter from a mock API URL.
	 *
	 * @param string $url Request URL.
	 * @return string|null Requested slug, or null if absent.
	 */
	private static function slug_from_url( $url ) {
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		parse_str( (string) $query, $params );
		return $params['request']['slug'] ?? null;
	}

	/**
	 * @ticket 67118
	 *
	 * @dataProvider data_slugs_normalization
	 *
	 * @param string[]|string $input Input `slugs` value.
	 */
	public function test_slugs_normalizes_deduplicates_and_returns_stdclass_of_arrays( $input ) {
		$requested_slugs = array();
		$used_multiple   = array();

		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$requested_slugs, &$used_multiple ) {
				$slug              = self::slug_from_url( $url );
				$requested_slugs[] = $slug;
				$used_multiple[]   = in_array( 'wp_remote_request_multiple', wp_debug_backtrace_summary( null, 0, false ), true );

				return self::http_response(
					array(
						'name'          => 'Plugin ' . $slug,
						'slug'          => $slug,
						'version'       => '1.0.0',
						'download_link' => 'https://downloads.wordpress.org/plugin/' . $slug . '.zip',
					)
				);
			},
			10,
			3
		);

		$args   = (object) array( 'slugs' => $input );
		$result = plugins_api( 'plugin_information', $args );

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( array( 'hello-dolly', 'akismet', '404' ), $requested_slugs );
		$this->assertSame( array( true, true, true ), $used_multiple );
		$this->assertSame( array( 'hello-dolly', 'akismet', 404 ), array_keys( get_object_vars( $result ) ) );
		$this->assertSame( $input, $args->slugs, 'Caller args object should retain its slugs property.' );

		foreach ( array( 'hello-dolly', 'akismet', '404' ) as $slug ) {
			$this->assertIsArray( $result->{$slug} );
			$this->assertFalse( isset( $result->{$slug}['error'] ) );
			$this->assertTrue( isset( $result->{$slug}['download_link'] ) );
			$this->assertSame( 'Plugin ' . $slug, $result->{$slug}['name'] );
		}
	}

	/**
	 * Data provider for test_slugs_normalizes_deduplicates_and_returns_stdclass_of_arrays().
	 *
	 * @return array[]
	 */
	public function data_slugs_normalization() {
		return array(
			'array with whitespace and duplicates' => array(
				array( ' hello-dolly ', '', 'akismet', 'hello-dolly', '   ', 404, '404' ),
			),
			'comma-separated string'               => array(
				' hello-dolly , , akismet, hello-dolly , 404 ',
			),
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
		$http_calls   = 0;
		$filter_calls = 0;

		add_filter(
			'pre_http_request',
			static function () use ( &$http_calls ) {
				++$http_calls;
				return new WP_Error( 'unexpected', 'Should not be called.' );
			}
		);
		add_filter(
			'plugins_api_args',
			static function ( $args ) use ( &$filter_calls ) {
				++$filter_calls;
				return $args;
			}
		);

		$result = plugins_api( 'plugin_information', array( 'slugs' => $input ) );

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( array(), get_object_vars( $result ) );
		$this->assertSame( 0, $http_calls );
		$this->assertSame( 0, $filter_calls );
	}

	/**
	 * Data provider for test_empty_slugs_returns_empty_stdclass_without_requests_or_filters().
	 *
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
	 * Data provider for test_invalid_slugs_returns_wp_error().
	 *
	 * @return array[]
	 */
	public function data_invalid_slugs() {
		return array(
			'integer'          => array( 123 ),
			'object'           => array( new stdClass() ),
			'nested array'     => array( array( 'akismet', array( 'bad' ) ) ),
			'null array entry' => array( array( 'akismet', null ) ),
		);
	}

	/**
	 * @ticket 67118
	 */
	public function test_empty_slugs_with_slug_uses_single_slug_path() {
		add_filter(
			'pre_http_request',
			static function () {
				return self::http_response(
					array(
						'name' => 'Akismet',
						'slug' => 'akismet',
					)
				);
			}
		);

		$result = plugins_api(
			'plugin_information',
			array(
				'slug'  => 'akismet',
				'slugs' => array(),
			)
		);

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( 'Akismet', $result->name );
		$this->assertSame( 'akismet', $result->slug );
	}

	/**
	 * @ticket 67118
	 */
	public function test_filters_run_per_slug_with_singular_slug_and_support_args_mutation() {
		$seen_args   = array();
		$seen_api    = array();
		$seen_result = array();
		$urls        = array();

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
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$urls ) {
				$urls[] = $url;
				$slug   = self::slug_from_url( $url );
				return self::http_response(
					array(
						'name' => 'Name ' . $slug,
						'slug' => $slug,
					)
				);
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

		$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );

		$this->assertSame(
			array(
				array( 'plugin_information', 'alpha', false ),
				array( 'plugin_information', 'beta', false ),
			),
			$seen_args
		);
		$this->assertSame(
			array(
				array( 'plugin_information', 'alpha', false ),
				array( 'plugin_information', 'beta-renamed', false ),
			),
			$seen_api
		);
		$this->assertSame(
			array(
				array( 'plugin_information', 'alpha', false, true ),
				array( 'plugin_information', 'beta-renamed', false, true ),
			),
			$seen_result
		);

		$this->assertCount( 2, $urls );
		$this->assertStringNotContainsString( 'icons', $urls[0] );
		$this->assertStringContainsString( 'beta-renamed', $urls[1] );
		$this->assertStringContainsString( 'icons', $urls[1] );

		// Result stays keyed by the originally requested slug.
		$this->assertSame( 'Name alpha', $result->alpha['name'] );
		$this->assertTrue( $result->alpha['filtered'] );
		$this->assertSame( 'Name beta-renamed', $result->beta['name'] );
		$this->assertTrue( $result->beta['filtered'] );
		$this->assertFalse( property_exists( $result, 'beta-renamed' ) );
	}

	/**
	 * @ticket 67118
	 */
	public function test_short_circuit_partial_and_full() {
		$requested_slugs = array();
		$used_multiple   = array();

		add_filter(
			'plugins_api',
			static function ( $res, $action, $args ) {
				if ( 'custom' === $args->slug ) {
					return (object) array(
						'name' => 'Custom Plugin',
						'slug' => 'custom',
					);
				}
				if ( 'blocked' === $args->slug ) {
					return new WP_Error( 'blocked', 'Not allowed.' );
				}
				return $res;
			},
			10,
			3
		);

		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$requested_slugs, &$used_multiple ) {
				$slug              = self::slug_from_url( $url );
				$requested_slugs[] = $slug;
				$used_multiple[]   = in_array( 'wp_remote_request_multiple', wp_debug_backtrace_summary( null, 0, false ), true );
				return self::http_response(
					array(
						'name' => 'Remote ' . $slug,
						'slug' => $slug,
					)
				);
			},
			10,
			3
		);

		$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'custom', 'remote', 'blocked' ) ) );

		$this->assertSame( array( 'remote' ), $requested_slugs );
		$this->assertSame( array( false ), $used_multiple, 'Single remaining slug should use wp_remote_get().' );
		$this->assertSame( array( 'custom', 'remote', 'blocked' ), array_keys( get_object_vars( $result ) ) );
		$this->assertTrue( $result->custom['external'] );
		$this->assertArrayNotHasKey( 'external', $result->remote );
		$this->assertSame( array( 'error' => 'Not allowed.' ), $result->blocked );

		// All slugs short-circuited: no HTTP calls.
		$requested_slugs = array();
		$all_local       = plugins_api( 'plugin_information', array( 'slugs' => array( 'custom', 'blocked' ) ) );

		$this->assertSame( array(), $requested_slugs );
		$this->assertTrue( $all_local->custom['external'] );
		$this->assertSame( array( 'error' => 'Not allowed.' ), $all_local->blocked );
	}

	/**
	 * @ticket 67118
	 */
	public function test_missing_and_closed_plugin_errors_and_result_filter_overrides() {
		$closed_payload = array(
			'error'       => 'closed',
			'name'        => 'Closed Plugin',
			'slug'        => 'closed-plugin',
			'description' => 'This plugin has been closed.',
			'closed'      => true,
			'closed_date' => '2024-01-01',
			'reason'      => 'guideline-violation',
			'reason_text' => 'Guideline Violation',
		);

		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( $closed_payload ) {
				$slug = self::slug_from_url( $url );
				switch ( $slug ) {
					case 'missing':
						return self::http_response( array( 'error' => 'Plugin not found.' ), 404 );
					case 'closed-plugin':
					case 'closed-replaced-error':
					case 'closed-recovered':
						return self::http_response( $closed_payload, 404 );
					default:
						return self::http_response(
							array(
								'name' => 'Valid',
								'slug' => $slug,
							)
						);
				}
			},
			10,
			3
		);

		$received_errors = array();
		add_filter(
			'plugins_api_result',
			static function ( $res, $action, $args ) use ( &$received_errors ) {
				if ( is_wp_error( $res ) ) {
					$received_errors[ $args->slug ] = $res->get_error_message();
				}
				if ( 'closed-replaced-error' === $args->slug ) {
					return new WP_Error( 'custom_error', 'Custom message.' );
				}
				if ( 'closed-recovered' === $args->slug ) {
					return (object) array(
						'name' => 'Recovered',
						'slug' => 'closed-recovered',
					);
				}
				return $res;
			},
			10,
			3
		);

		$result = plugins_api(
			'plugin_information',
			array(
				'slugs' => array( 'valid', 'missing', 'closed-plugin', 'closed-replaced-error', 'closed-recovered' ),
			)
		);

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame(
			array(
				'missing'               => 'Plugin not found.',
				'closed-plugin'         => 'closed',
				'closed-replaced-error' => 'closed',
				'closed-recovered'      => 'closed',
			),
			$received_errors
		);
		$this->assertSame( 'Valid', $result->valid['name'] );
		$this->assertSame( array( 'error' => 'Plugin not found.' ), $result->missing );
		$this->assertSame( $closed_payload, $result->{'closed-plugin'} );
		$this->assertSame( array( 'error' => 'Custom message.' ), $result->{'closed-replaced-error'} );
		$this->assertSame(
			array(
				'name' => 'Recovered',
				'slug' => 'closed-recovered',
			),
			$result->{'closed-recovered'}
		);
	}

	/**
	 * @ticket 67118
	 */
	public function test_slug_named_error_does_not_fail_batch_or_single_request() {
		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) {
				$slug = self::slug_from_url( $url );
				if ( 'single-array-error' === $slug ) {
					return self::http_response(
						array(
							'error' => array(
								'name' => 'Error Plugin',
								'slug' => 'error',
							),
						)
					);
				}
				return self::http_response(
					array(
						'name' => 'Plugin ' . $slug,
						'slug' => $slug,
					)
				);
			},
			10,
			3
		);

		$batch = plugins_api( 'plugin_information', array( 'slugs' => array( 'error', 'akismet' ) ) );
		$this->assertInstanceOf( stdClass::class, $batch );
		$this->assertSame( 'Plugin error', $batch->error['name'] );
		$this->assertSame( 'Plugin akismet', $batch->akismet['name'] );

		$single = plugins_api( 'plugin_information', array( 'slug' => 'single-array-error' ) );
		$this->assertInstanceOf( stdClass::class, $single );
		$this->assertSame( 'Error Plugin', $single->error['name'] );
	}

	/**
	 * @ticket 67118
	 */
	public function test_https_fallback_retries_only_failed_items_and_warns_once() {
		if ( ! wp_http_supports( array( 'ssl' ) ) ) {
			$this->markTestSkipped( 'SSL HTTP transport is not supported.' );
		}

		$attempts = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$attempts ) {
				$slug       = self::slug_from_url( $url );
				$scheme     = wp_parse_url( $url, PHP_URL_SCHEME );
				$attempts[] = $scheme . ':' . $slug;

				if ( 'https' === $scheme && in_array( $slug, array( 'beta', 'gamma' ), true ) ) {
					return new WP_Error( 'http_request_failed', 'SSL failure.' );
				}

				return self::http_response(
					array(
						'name' => 'Plugin ' . $slug,
						'slug' => $slug,
					)
				);
			},
			10,
			3
		);

		$warnings = array();
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			},
			E_USER_WARNING | E_USER_NOTICE
		);

		try {
			$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta', 'gamma' ) ) );
		} finally {
			restore_error_handler();
		}

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame(
			array( 'https:alpha', 'https:beta', 'https:gamma', 'http:beta', 'http:gamma' ),
			$attempts
		);
		$this->assertCount( 1, $warnings );
		$this->assertStringContainsString( 'plugins_api()', $warnings[0] );
		$this->assertSame( 'Plugin beta', $result->beta['name'] );
		$this->assertSame( 'Plugin gamma', $result->gamma['name'] );

		// Single failed item fallback with JSON request suppresses warning.
		$attempts        = array();
		$warnings        = array();
		$previous_accept = $_SERVER['HTTP_ACCEPT'] ?? null;

		$_SERVER['HTTP_ACCEPT'] = 'application/json';
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			},
			E_USER_WARNING | E_USER_NOTICE
		);

		try {
			$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );
		} finally {
			restore_error_handler();
			if ( null === $previous_accept ) {
				unset( $_SERVER['HTTP_ACCEPT'] );
			} else {
				$_SERVER['HTTP_ACCEPT'] = $previous_accept;
			}
		}

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( array( 'https:alpha', 'https:beta', 'http:beta' ), $attempts );
		$this->assertSame( array(), $warnings );
	}

	/**
	 * @ticket 67118
	 */
	public function test_transport_error_returns_top_level_wp_error() {
		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) {
				if ( 'beta' === self::slug_from_url( $url ) ) {
					return new WP_Error( 'http_request_failed', 'Connection timed out.' );
				}
				return self::http_response(
					array(
						'name' => 'Alpha',
						'slug' => 'alpha',
					)
				);
			},
			10,
			3
		);

		set_error_handler( static fn() => true, E_USER_WARNING | E_USER_NOTICE );
		try {
			$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );
		} finally {
			restore_error_handler();
		}

		$this->assertWPError( $result );
		$this->assertSame( 'plugins_api_failed', $result->get_error_code() );
		$this->assertSame( 'Connection timed out.', $result->get_error_data() );
	}

	/**
	 * @ticket 67118
	 */
	public function test_invalid_json_returns_top_level_wp_error() {
		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) {
				if ( 'beta' === self::slug_from_url( $url ) ) {
					return self::http_response( '<html>502 Bad Gateway</html>', 502, true );
				}
				return self::http_response(
					array(
						'name' => 'Alpha',
						'slug' => 'alpha',
					)
				);
			},
			10,
			3
		);

		$result = plugins_api( 'plugin_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'plugins_api_failed', $result->get_error_code() );
		$this->assertSame( '<html>502 Bad Gateway</html>', $result->get_error_data() );
	}
}
