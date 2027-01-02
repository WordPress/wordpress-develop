<?php

/**
 * Tests for canonical redirects when the site address (home URL)
 * and the requested URL use a different case in the host name.
 *
 * Browsers always send the host in lowercase, so a request to a site
 * whose home URL is http://EXAMPLE.ORG arrives as http://example.org.
 *
 * @group canonical
 * @group rewrite
 * @group query
 *
 * @covers ::redirect_canonical
 */
class Tests_Canonical_HostCase extends WP_Canonical_UnitTestCase {

	public $structure = '/%postname%/';

	/**
	 * Post ID of the page used as the static front page.
	 *
	 * @var int
	 */
	private $front_page_id;

	/**
	 * Post ID of a regular post.
	 *
	 * @var int
	 */
	private $post_id;

	public function set_up() {
		parent::set_up();

		$this->front_page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'host-case-front-page',
				'post_content' => "Page 1\n<!--nextpage-->\nPage 2",
			)
		);

		$this->post_id = self::factory()->post->create(
			array(
				'post_name' => 'host-case-post',
			)
		);

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $this->front_page_id );
	}

	/**
	 * Sets the home URL, simulates a request to $request_url, and runs redirect_canonical() on it.
	 *
	 * @param string $home        Site address (home URL).
	 * @param string $request_url Fully-qualified URL as it would arrive from the browser.
	 * @return string|null The redirect URL, or null if no redirect would be performed.
	 */
	private function get_canonical_redirect( $home, $request_url ) {
		update_option( 'home', $home );

		$this->go_to( $request_url );

		return redirect_canonical( $request_url, false );
	}

	/**
	 * Asserts that redirect_canonical() would actually send a redirect to $expected.
	 *
	 * The redirect is only sent when redirect_canonical() run against the target URL
	 * returns nothing, so this is checked too.
	 *
	 * @param string      $expected Expected redirect URL.
	 * @param string|null $actual   Value returned by redirect_canonical().
	 */
	private function assertRedirectIsSent( $expected, $actual ) {
		$this->assertSame( $expected, $actual, 'The redirect URL is not as expected.' );
		$this->assertNull(
			redirect_canonical( $actual, false ),
			'The redirect would be suppressed by the chained-redirect protection.'
		);
	}

	/**
	 * @ticket 21602
	 */
	public function test_front_page_should_not_redirect_when_home_host_is_uppercase() {
		$redirect = $this->get_canonical_redirect(
			'http://' . strtoupper( WP_TESTS_DOMAIN ),
			'http://' . WP_TESTS_DOMAIN . '/'
		);

		$this->assertNull( $redirect );
	}

	/**
	 * @ticket 21602
	 */
	public function test_front_page_should_not_redirect_when_home_host_is_uppercase_and_has_a_port() {
		$redirect = $this->get_canonical_redirect(
			'http://' . strtoupper( WP_TESTS_DOMAIN ) . ':8080',
			'http://' . WP_TESTS_DOMAIN . ':8080/'
		);

		$this->assertNull( $redirect );
	}

	/**
	 * @ticket 21602
	 */
	public function test_front_page_should_not_redirect_when_request_host_is_uppercase() {
		$redirect = $this->get_canonical_redirect(
			'http://' . WP_TESTS_DOMAIN,
			'http://' . strtoupper( WP_TESTS_DOMAIN ) . '/'
		);

		$this->assertNull( $redirect );
	}

	/**
	 * Other canonical redirects must keep working (and must not be suppressed)
	 * when the home URL host is uppercase.
	 *
	 * @ticket 21602
	 *
	 * @dataProvider data_redirects_with_uppercase_home_host
	 *
	 * @param string $request_path  Requested path.
	 * @param string $expected_path Expected redirect path.
	 */
	public function test_redirects_should_still_be_sent_when_home_host_is_uppercase( $request_path, $expected_path ) {
		$redirect = $this->get_canonical_redirect(
			'http://' . strtoupper( WP_TESTS_DOMAIN ),
			'http://' . WP_TESTS_DOMAIN . $request_path
		);

		$this->assertRedirectIsSent( 'http://' . WP_TESTS_DOMAIN . $expected_path, $redirect );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_redirects_with_uppercase_home_host() {
		return array(
			'front page by slug'       => array( '/host-case-front-page/', '/' ),
			'front page, second page'  => array( '/host-case-front-page/2/', '/page/2/' ),
			'front page, page query'   => array( '/?page=2', '/page/2/' ),
			'post with trailing slash' => array( '/host-case-post', '/host-case-post/' ),
		);
	}

	/**
	 * @ticket 21602
	 */
	public function test_post_id_query_should_redirect_to_permalink_when_home_host_is_uppercase() {
		$redirect = $this->get_canonical_redirect(
			'http://' . strtoupper( WP_TESTS_DOMAIN ),
			'http://' . WP_TESTS_DOMAIN . '/?p=' . $this->post_id
		);

		$this->assertRedirectIsSent( 'http://' . WP_TESTS_DOMAIN . '/host-case-post/', $redirect );
	}

	/**
	 * A change of scheme alone must still redirect.
	 *
	 * @ticket 21602
	 */
	public function test_front_page_should_redirect_to_https_home() {
		$redirect = $this->get_canonical_redirect(
			'https://' . WP_TESTS_DOMAIN,
			'http://' . WP_TESTS_DOMAIN . '/'
		);

		$this->assertRedirectIsSent( 'https://' . WP_TESTS_DOMAIN . '/', $redirect );
	}

	/**
	 * @ticket 21602
	 */
	public function test_front_page_should_redirect_to_https_home_when_home_host_is_uppercase() {
		$redirect = $this->get_canonical_redirect(
			'https://' . strtoupper( WP_TESTS_DOMAIN ),
			'http://' . WP_TESTS_DOMAIN . '/'
		);

		$this->assertRedirectIsSent( 'https://' . WP_TESTS_DOMAIN . '/', $redirect );
	}

	/**
	 * Redirects between www and non-www hosts must still happen.
	 *
	 * @ticket 21602
	 */
	public function test_front_page_should_redirect_to_www_home() {
		$redirect = $this->get_canonical_redirect(
			'http://www.' . WP_TESTS_DOMAIN,
			'http://' . WP_TESTS_DOMAIN . '/'
		);

		$this->assertRedirectIsSent( 'http://www.' . WP_TESTS_DOMAIN . '/', $redirect );
	}
}
