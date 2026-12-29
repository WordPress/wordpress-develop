<?php

require_once ABSPATH . 'wp-admin/includes/theme.php';

/**
 * Tests for themes_api().
 *
 * Shared behavior in _wp_info_api() is covered in
 * Admin_PluginsApi_Test; these tests cover themes_api()-specific behavior.
 *
 * @group admin
 * @group themes
 *
 * @covers ::themes_api
 * @covers ::_wp_info_api
 */
class Admin_ThemesApi_Test extends WP_UnitTestCase {

	/**
	 * Builds a mock JSON HTTP response array.
	 *
	 * @param array $body Response payload.
	 * @return array Mock HTTP response.
	 */
	private static function json_response( array $body ): array {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => isset( $body['error'] ) ? 404 : 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * @ticket 67118
	 */
	public function test_slugs_filters_short_circuit_and_partial_failure() {
		$seen_args   = array();
		$seen_result = array();
		$urls        = array();

		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		add_filter(
			'themes_api_args',
			static function ( $args, $action ) use ( &$seen_args ) {
				$seen_args[] = array( $action, $args->slug, property_exists( $args, 'slugs' ) );
				return $args;
			},
			10,
			2
		);
		add_filter(
			'themes_api',
			static function ( $override, $action, $args ) {
				if ( 'custom' === $args->slug ) {
					return (object) array( 'name' => 'Custom Theme' );
				}
				// Falsy non-false values should not short-circuit, matching themes_api().
				return 'valid' === $args->slug ? null : $override;
			},
			10,
			3
		);
		add_filter(
			'themes_api_result',
			static function ( $res, $action, $args ) use ( &$seen_result ) {
				$seen_result[] = array( $action, $args->slug, property_exists( $args, 'slugs' ) );
				return $res;
			},
			10,
			3
		);
		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$urls ) {
				$urls[] = $url;
				parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $params );
				$slug = $params['request']['slug'] ?? null;

				if ( 'timeout' === $slug ) {
					return new WP_Error( 'http_request_failed', 'Connection reset.' );
				}

				return self::json_response(
					'Invalid_Theme' === $slug ? array( 'error' => 'Invalid slug provided' ) : array( 'name' => 'Theme ' . $slug )
				);
			},
			10,
			3
		);

		$result = themes_api( 'theme_information', array( 'slugs' => array( 'custom', 'valid', 'Invalid_Theme', 'timeout' ) ) );

		$this->assertInstanceOf( stdClass::class, $result );
		$this->assertStringContainsString( 'api.wordpress.org/themes/info/1.2/', $urls[0] );
		$this->assertSame(
			array(
				array( 'theme_information', 'custom', false ),
				array( 'theme_information', 'valid', false ),
				array( 'theme_information', 'Invalid_Theme', false ),
				array( 'theme_information', 'timeout', false ),
			),
			$seen_args
		);
		$this->assertSame( $seen_args, $seen_result );
		$this->assertArrayNotHasKey( 'external', $result->custom );
		$this->assertSame( 'Theme valid', $result->valid['name'] );
		$this->assertSame( array( 'error' => 'Invalid slug provided' ), $result->{'Invalid_Theme'} );
		$this->assertSame( 'themes_api_failed', $result->timeout['error_code'] );
	}

	/**
	 * @ticket 67118
	 */
	public function test_invalid_all_failed_and_single_slug_fallback() {
		$invalid = themes_api( 'theme_information', array( 'slugs' => 123 ) );
		$this->assertWPError( $invalid );
		$this->assertSame( 'themes_api_failed', $invalid->get_error_code() );

		$fail = true;
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		add_filter(
			'pre_http_request',
			static function () use ( &$fail ) {
				return $fail
					? new WP_Error( 'http_request_failed', 'Connection reset.' )
					: self::json_response( array( 'name' => 'Twenty Twenty-Five' ) );
			}
		);

		$all_failed = themes_api( 'theme_information', array( 'slugs' => array( 'alpha', 'beta' ) ) );
		$this->assertWPError( $all_failed );
		$this->assertSame( 'themes_api_failed', $all_failed->get_error_code() );
		$this->assertSame( 'Connection reset.', $all_failed->get_error_data() );

		$fail   = false;
		$single = themes_api(
			'theme_information',
			array(
				'slug'  => 'twentytwentyfive',
				'slugs' => '',
			)
		);
		$this->assertInstanceOf( stdClass::class, $single );
		$this->assertSame( 'Twenty Twenty-Five', $single->name );
	}

	/**
	 * @ticket 67118
	 */
	public function test_https_fallback_warns_and_respects_doing_ajax() {
		if ( ! wp_http_supports( array( 'ssl' ) ) ) {
			$this->markTestSkipped( 'SSL HTTP transport is not supported.' );
		}

		$warnings = array();
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		add_action(
			'wp_trigger_error_always_run',
			static function ( $function_name ) use ( &$warnings ) {
				$warnings[] = $function_name;
			}
		);
		add_filter(
			'pre_http_request',
			static fn( $pre, $parsed_args, $url ) => 'https' === wp_parse_url( $url, PHP_URL_SCHEME )
				? new WP_Error( 'http_request_failed', 'SSL failure.' )
				: self::json_response( array( 'name' => 'Alpha' ) ),
			10,
			3
		);

		$result = themes_api( 'theme_information', array( 'slugs' => array( 'alpha' ) ) );
		$this->assertSame( 'Alpha', $result->alpha['name'] );
		$this->assertSame( array( 'themes_api' ), $warnings );

		$warnings = array();
		add_filter( 'wp_doing_ajax', '__return_true' );
		themes_api( 'theme_information', array( 'slugs' => array( 'alpha' ) ) );
		$this->assertSame( array(), $warnings );
	}

	/**
	 * @ticket 67118
	 */
	public function test_query_themes_and_feature_list_back_compat() {
		$urls = array();

		add_filter(
			'pre_http_request',
			static function ( $pre, $parsed_args, $url ) use ( &$urls ) {
				$urls[] = $url;
				if ( str_contains( $url, 'action=feature_list' ) ) {
					return self::json_response( array( 'Colors' => array( 'Blue' ) ) );
				}
				return self::json_response(
					array(
						'info'   => array( 'page' => 1 ),
						'themes' => array( array( 'slug' => 'twentytwentyfive' ) ),
					)
				);
			},
			10,
			3
		);

		$query = themes_api( 'query_themes' );
		$this->assertStringContainsString( 'per_page%5D=24', $urls[0] );
		$this->assertInstanceOf( stdClass::class, $query );
		$this->assertIsObject( $query->themes[0] );
		$this->assertSame( 'twentytwentyfive', $query->themes[0]->slug );

		$features = themes_api( 'feature_list' );
		$this->assertSame( array( 'Colors' => array( 'Blue' ) ), $features );
	}
}
