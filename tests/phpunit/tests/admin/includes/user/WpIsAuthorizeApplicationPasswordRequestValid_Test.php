<?php

/**
 * @group admin
 * @group user
 *
 * @covers ::wp_is_authorize_application_password_request_valid
 */
class Admin_Includes_User_WpIsAuthorizeApplicationPasswordRequestValid_Test extends WP_UnitTestCase {

	/**
	 * Test redirect URLs for application password authorization requests.
	 *
	 * @ticket 42790
	 * @ticket 52617
	 *
	 * @dataProvider data_is_authorize_application_password_request_valid
	 *
	 * @param array  $request             The request data to validate.
	 * @param string $expected_error_code The expected error code, empty if no error is expected.
	 * @param string $env                 The environment type. Defaults to 'production'.
	 */
	public function test_is_authorize_application_password_request_valid( $request, $expected_error_code, $env = 'production' ) {
		putenv( "WP_ENVIRONMENT_TYPE=$env" );

		$actual = wp_is_authorize_application_password_request_valid( $request, get_userdata( 1 ) );

		putenv( 'WP_ENVIRONMENT_TYPE' );

		if ( $expected_error_code ) {
			$this->assertWPError( $actual, 'A WP_Error object is expected.' );
			$this->assertSame( $expected_error_code, $actual->get_error_code(), 'Unexpected error code.' );
		} else {
			$this->assertNotWPError( $actual, 'A WP_Error object is not expected.' );
		}
	}

	public static function data_is_authorize_application_password_request_valid() {
		$environment_types = array( 'local', 'development', 'staging', 'production' );

		$datasets = array();
		foreach ( $environment_types as $environment_type ) {
			$datasets[ $environment_type . ' and no request arguments' ] = array(
				'request'             => array(),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "https" scheme "success_url"' ] = array(
				'request'             => array( 'success_url' => 'https://example.org' ),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and an app scheme "success_url"' ] = array(
				'request'             => array( 'success_url' => 'wordpress://example' ),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "http" scheme "success_url"' ] = array(
				'request'             => array( 'success_url' => 'http://example.org' ),
				'expected_error_code' => 'local' === $environment_type ? '' : 'invalid_redirect_scheme',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a backslash before the "@" in the "success_url"' ] = array(
				'request'             => array( 'success_url' => 'http://collector.example.test\\@127.0.0.1/callback' ),
				'expected_error_code' => 'invalid_redirect_url_format',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a userinfo "success_url"' ] = array(
				'request'             => array( 'success_url' => 'https://user:pass@evil.com/capture' ),
				'expected_error_code' => 'invalid_redirect_url_format',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a userinfo-only "success_url"' ] = array(
				'request'             => array( 'success_url' => 'https://google.com@evil.com/capture' ),
				'expected_error_code' => 'invalid_redirect_url_format',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "http" loopback "success_url"' ] = array(
				'request'             => array( 'success_url' => 'http://127.0.0.1:8080/callback' ),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "query" success_format' ] = array(
				'request'             => array( 'success_format' => 'query' ),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "form_post" success_format with an "https" scheme "success_url"' ] = array(
				'request'             => array(
					'success_url'    => 'https://example.org',
					'success_format' => 'form_post',
				),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "form_post" success_format without a "success_url"' ] = array(
				'request'             => array( 'success_format' => 'form_post' ),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "form_post" success_format with an uppercase "HTTPS" scheme "success_url"' ] = array(
				'request'             => array(
					'success_url'    => 'HTTPS://example.org',
					'success_format' => 'form_post',
				),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "form_post" success_format with a "http" loopback "success_url"' ] = array(
				'request'             => array(
					'success_url'    => 'http://127.0.0.1:8080/callback',
					'success_format' => 'form_post',
				),
				'expected_error_code' => '',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and an invalid success_format' ] = array(
				'request'             => array( 'success_format' => 'invalid' ),
				'expected_error_code' => 'invalid_success_format',
				'env'                 => $environment_type,
			);

			$datasets[ $environment_type . ' and a "form_post" success_format with an app scheme "success_url"' ] = array(
				'request'             => array(
					'success_url'    => 'wordpress://example',
					'success_format' => 'form_post',
				),
				'expected_error_code' => 'invalid_success_format',
				'env'                 => $environment_type,
			);
		}

		return $datasets;
	}
}
