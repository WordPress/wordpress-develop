<?php

require_once ABSPATH . 'wp-admin/includes/theme.php';

/**
 * Tests for themes_api().
 *
 * @group admin
 * @group themes
 *
 * @covers ::themes_api
 * @covers ::_wp_themes_api_multiple
 */
class Admin_ThemesApi_Test extends WP_UnitTestCase {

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
						'name'          => 'Theme ' . $slug,
						'slug'          => $slug,
						'version'       => '1.0',
						'download_link' => 'https://downloads.wordpress.org/theme/' . $slug . '.zip',
					)
				);
			},
			10,
			3
		);

		$args   = (object) array( 'slugs' => $input );
		$result = themes_api( 'theme_information', $args );

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( array( 'twentytwentyfive', 'twentytwentyfour' ), $requested_slugs );
		$this->assertSame( array( true, true ), $used_multiple );
		$this->assertSame( array( 'twentytwentyfive', 'twentytwentyfour' ), array_keys( get_object_vars( $result ) ) );
		$this->assertSame( $input, $args->slugs, 'Caller args object should retain its slugs property.' );

		foreach ( array( 'twentytwentyfive', 'twentytwentyfour' ) as $slug ) {
			$this->assertIsArray( $result->{$slug} );
			$this->assertFalse( isset( $result->{$slug}['error'] ) );
			$this->assertTrue( isset( $result->{$slug}['download_link'] ) );
			$this->assertSame( 'Theme ' . $slug, $result->{$slug}['name'] );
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
				array( ' twentytwentyfive ', '', 'twentytwentyfour', 'twentytwentyfive' ),
			),
			'comma-separated string'               => array(
				' twentytwentyfive, , twentytwentyfour , twentytwentyfive ',
			),
		);
	}

	/**
	 * @ticket 67118
	 */
	public function test_empty_and_invalid_slugs() {
		$http_calls = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$http_calls ) {
				++$http_calls;
				return new WP_Error( 'unexpected', 'Should not be called.' );
			}
		);

		$empty = themes_api( 'theme_information', array( 'slugs' => array() ) );
		$this->assertInstanceOf( stdClass::class, $empty );
		$this->assertSame( array(), get_object_vars( $empty ) );
		$this->assertSame( 0, $http_calls );

		$invalid = themes_api( 'theme_information', array( 'slugs' => 123 ) );
		$this->assertWPError( $invalid );
		$this->assertSame( 'themes_api_failed', $invalid->get_error_code() );

		$invalid_item = themes_api( 'theme_information', array( 'slugs' => array( 'valid', array() ) ) );
		$this->assertWPError( $invalid_item );
		$this->assertSame( 'themes_api_failed', $invalid_item->get_error_code() );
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
						'name' => 'Twenty Twenty-Five',
						'slug' => 'twentytwentyfive',
					)
				);
			}
		);

		$result = themes_api(
			'theme_information',
			array(
				'slug'  => 'twentytwentyfive',
				'slugs' => '',
			)
		);

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( 'Twenty Twenty-Five', $result->name );
	}

	/**
	 * @ticket 67118
	 */
	public function test_filters_run_per_slug_and_short_circuit_does_not_set_external() {
		$seen_args       = array();
		$seen_result     = array();
		$requested_slugs = array();
		$used_multiple   = array();

		add_filter(
			'themes_api_args',
			static function ( $args, $action ) use ( &$seen_args ) {
				$seen_args[] = array( $action, $args->slug, property_exists( $args, 'slugs' ) );
				if ( 'remote' === $args->slug ) {
					$args->slug = 'remote-renamed';
				}
				return $args;
			},
			10,
			2
		);

		add_filter(
			'themes_api',
			static function ( $override, $action, $args ) {
				if ( 'custom' === $args->slug ) {
					return (object) array(
						'name' => 'Custom Theme',
						'slug' => 'custom',
					);
				}
				if ( 'remote-renamed' === $args->slug ) {
					// Falsy non-false value should not short-circuit, matching themes_api().
					return null;
				}
				return $override;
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
						'name' => 'Theme ' . $slug,
						'slug' => $slug,
					)
				);
			},
			10,
			3
		);

		add_filter(
			'themes_api_result',
			static function ( $res, $action, $args ) use ( &$seen_result ) {
				$seen_result[] = array( $action, $args->slug, property_exists( $args, 'slugs' ), is_object( $res ) );
				return $res;
			},
			10,
			3
		);

		$result = themes_api( 'theme_information', array( 'slugs' => array( 'custom', 'remote' ) ) );

		$this->assertSame(
			array(
				array( 'theme_information', 'custom', false ),
				array( 'theme_information', 'remote', false ),
			),
			$seen_args
		);
		$this->assertSame(
			array(
				array( 'theme_information', 'custom', false, true ),
				array( 'theme_information', 'remote-renamed', false, true ),
			),
			$seen_result
		);
		$this->assertSame( array( 'remote-renamed' ), $requested_slugs );
		$this->assertSame( array( false ), $used_multiple, 'Single remaining slug should use wp_remote_get().' );
		$this->assertArrayNotHasKey( 'external', $result->custom );
		$this->assertSame( 'Theme remote-renamed', $result->remote['name'] );
	}

	/**
	 * @ticket 67118
	 */
	public function test_missing_invalid_and_error_named_slugs_do_not_fail_siblings() {
		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) {
				$slug = self::slug_from_url( $url );
				if ( 'missing' === $slug ) {
					return self::http_response( array( 'error' => 'Theme not found' ), 404 );
				}
				if ( 'Invalid_Theme' === $slug ) {
					return self::http_response( array( 'error' => 'Invalid slug provided' ), 404 );
				}
				if ( 'single-array-error' === $slug ) {
					return self::http_response(
						array(
							'error' => array(
								'name' => 'Error Theme',
								'slug' => 'error',
							),
						)
					);
				}
				return self::http_response(
					array(
						'name' => 'Theme ' . $slug,
						'slug' => $slug,
					)
				);
			},
			10,
			3
		);

		$result = themes_api(
			'theme_information',
			array( 'slugs' => array( 'valid', 'missing', 'Invalid_Theme', 'error' ) )
		);

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( 'Theme valid', $result->valid['name'] );
		$this->assertSame( array( 'error' => 'Theme not found' ), $result->missing );
		$this->assertSame( array( 'error' => 'Invalid slug provided' ), $result->{'Invalid_Theme'} );
		$this->assertSame( 'Theme error', $result->error['name'] );

		$single = themes_api( 'theme_information', array( 'slug' => 'single-array-error' ) );
		$this->assertInstanceOf( stdClass::class, $single );
		$this->assertSame( 'Error Theme', $single->error['name'] );
	}

	/**
	 * @ticket 67118
	 */
	public function test_https_fallback_retries_only_failed_items_and_respects_doing_ajax() {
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
						'name' => 'Theme ' . $slug,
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
			$result = themes_api( 'theme_information', array( 'slugs' => array( 'alpha', 'beta', 'gamma' ) ) );
		} finally {
			restore_error_handler();
		}

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame(
			array( 'https:alpha', 'https:beta', 'https:gamma', 'http:beta', 'http:gamma' ),
			$attempts
		);
		$this->assertCount( 1, $warnings );
		$this->assertStringContainsString( 'themes_api()', $warnings[0] );

		// Single failed item fallback during Ajax suppresses warning.
		$attempts = array();
		$warnings = array();
		add_filter( 'wp_doing_ajax', '__return_true' );
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			},
			E_USER_WARNING | E_USER_NOTICE
		);

		try {
			$result = themes_api( 'theme_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );
		} finally {
			restore_error_handler();
		}

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertSame( array( 'https:alpha', 'https:beta', 'http:beta' ), $attempts );
		$this->assertSame( array(), $warnings );
	}

	/**
	 * @ticket 67118
	 */
	public function test_transport_error_and_invalid_json_return_top_level_wp_error() {
		$mode = 'transport';
		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$mode ) {
				if ( 'beta' === self::slug_from_url( $url ) ) {
					if ( 'transport' === $mode ) {
						return new WP_Error( 'http_request_failed', 'Connection reset.' );
					}
					return self::http_response( 'not-json', 502, true );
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
			$transport_error = themes_api( 'theme_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );
		} finally {
			restore_error_handler();
		}

		$this->assertWPError( $transport_error );
		$this->assertSame( 'themes_api_failed', $transport_error->get_error_code() );
		$this->assertSame( 'Connection reset.', $transport_error->get_error_data() );

		$mode       = 'json';
		$json_error = themes_api( 'theme_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );
		$this->assertWPError( $json_error );
		$this->assertSame( 'themes_api_failed', $json_error->get_error_code() );
		$this->assertSame( 'not-json', $json_error->get_error_data() );
	}
}
