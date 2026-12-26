<?php

/**
 * Tests for get_allowed_http_origins().
 *
 * @group http
 *
 * @covers ::get_allowed_http_origins
 */
class Tests_HTTP_GetAllowedHttpOrigins extends WP_UnitTestCase {

	/**
	 * Forces the values returned by admin_url() and home_url().
	 *
	 * @param non-falsy-string $admin_url Value to return from admin_url().
	 * @param non-falsy-string $home_url  Value to return from home_url().
	 */
	private function force_urls( string $admin_url, string $home_url ): void {
		add_filter(
			'admin_url',
			static function () use ( $admin_url ) {
				return $admin_url;
			}
		);
		add_filter(
			'home_url',
			static function () use ( $home_url ) {
				return $home_url;
			}
		);
	}

	/**
	 * An HTTPS site must not trust the insecure variant of its own origin,
	 * otherwise a network attacker on the plaintext origin can read
	 * credentialed cross-origin responses served over HTTPS.
	 *
	 * @ticket 66391
	 */
	public function test_https_site_excludes_insecure_origin() {
		$this->force_urls( 'https://example.org/wp-admin/', 'https://example.org' );

		$origins = get_allowed_http_origins();

		$this->assertContains( 'https://example.org', $origins );
		$this->assertNotContains( 'http://example.org', $origins );
	}

	/**
	 * A site configured for HTTP keeps the insecure origin, and the secure
	 * variant is always allowed.
	 *
	 * @ticket 66391
	 */
	public function test_http_site_allows_both_schemes() {
		$this->force_urls( 'http://example.org/wp-admin/', 'http://example.org' );

		$origins = get_allowed_http_origins();

		$this->assertContains( 'http://example.org', $origins );
		$this->assertContains( 'https://example.org', $origins );
	}

	/**
	 * The admin and home schemes are evaluated independently, so an HTTPS
	 * admin host does not gain an insecure origin when the home host is HTTP.
	 *
	 * @ticket 66391
	 */
	public function test_admin_and_home_schemes_are_independent() {
		$this->force_urls( 'https://admin.example.org/wp-admin/', 'http://home.example.org' );

		$origins = get_allowed_http_origins();

		$this->assertContains( 'https://admin.example.org', $origins );
		$this->assertNotContains( 'http://admin.example.org', $origins );

		$this->assertContains( 'https://home.example.org', $origins );
		$this->assertContains( 'http://home.example.org', $origins );
	}

	/**
	 * Tests that the site's configured scheme is used, not the scheme of the current request.
	 *
	 * @ticket 66391
	 *
	 * @dataProvider data_configured_scheme
	 *
	 * @param string $url                     Value of the home and siteurl options.
	 * @param bool   $force_ssl_admin         Whether HTTPS is forced for the admin.
	 * @param bool   $is_https_request        Whether the current request uses HTTPS.
	 * @param bool   $expects_insecure_origin Whether the insecure origin should be allowed.
	 */
	public function test_uses_configured_scheme( $url, $force_ssl_admin, $is_https_request, $expects_insecure_origin ) {
		update_option( 'home', $url );
		update_option( 'siteurl', $url );

		$original_force_ssl_admin = force_ssl_admin( $force_ssl_admin );
		if ( $is_https_request ) {
			$_SERVER['HTTPS'] = 'on';
		} else {
			unset( $_SERVER['HTTPS'] );
		}

		$origins = get_allowed_http_origins();

		force_ssl_admin( $original_force_ssl_admin );

		$this->assertContains( 'https://example.org', $origins, 'The secure origin should always be allowed.' );
		$this->assertSame( $expects_insecure_origin, in_array( 'http://example.org', $origins, true ), 'The insecure origin should only be allowed for an HTTP site.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool}>
	 */
	public function data_configured_scheme() {
		return array(
			'HTTP site, HTTP request'                    => array( 'http://example.org', false, false, true ),
			'HTTP site, HTTPS admin request'             => array( 'http://example.org', true, true, true ),
			'HTTPS site, HTTPS request'                  => array( 'https://example.org', false, true, false ),
			'HTTPS site, request that arrives over HTTP' => array( 'https://example.org', false, false, false ),
		);
	}
}
