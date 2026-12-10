<?php

/**
 * @group wp
 *
 * @covers WP::parse_request
 */
class Wp_ParseRequest_Test extends WP_UnitTestCase {

	/**
	 * @var WP
	 */
	protected $wp;

	public function set_up() {
		parent::set_up();
		$this->wp = new WP();
	}

	/**
	 * Tests the return value of the parse_request() method.
	 *
	 * @ticket 10886
	 */
	public function test_parse_request_returns_bool() {
		// Check that parse_request() returns true by default.
		$this->assertTrue( $this->wp->parse_request() );

		add_filter( 'do_parse_request', '__return_false' );

		// Check that parse_request() returns false if the request was not parsed.
		$this->assertFalse( $this->wp->parse_request() );
	}

	/**
	 * Tests that PHP 8.1 "passing null to non-nullable" deprecation notice
	 * is not thrown when the home URL has no path/trailing slash (default setup).
	 *
	 * Note: This does not test the actual functioning of the parse_request() method.
	 * It just and only tests for/against the deprecation notice.
	 *
	 * @ticket 53635
	 */
	public function test_no_deprecation_notice_when_home_url_has_no_path() {
		// Make sure the test will function independently of whatever the test user set in wp-tests-config.php.
		add_filter(
			'home_url',
			static function ( $url ) {
				return 'http://example.org';
			}
		);

		$this->wp->parse_request();
		$this->assertSame( '', $this->wp->request );
	}

	/**
	 * Tests that the `random` query variable is a public query variable when random
	 * content redirects are enabled.
	 *
	 * @ticket 67008
	 */
	public function test_random_query_var_is_parsed_when_random_content_redirects_are_enabled() {
		add_filter( 'wp_enable_random_content_redirect', '__return_true' );

		$_GET['random'] = '';

		$this->wp->parse_request();

		$this->assertContains( 'random', $this->wp->public_query_vars, 'The random query variable should be public.' );
		$this->assertArrayHasKey( 'random', $this->wp->query_vars, 'The random query variable should be parsed from the request.' );
	}

	/**
	 * Tests that the `random` query variable is not a public query variable when random
	 * content redirects are disabled.
	 *
	 * @ticket 67008
	 *
	 * @dataProvider data_random_query_var_sources
	 *
	 * @param array<string, string> $get              Value of `$_GET` for the request.
	 * @param array<string, string> $post             Value of `$_POST` for the request.
	 * @param array<string, string> $extra_query_vars Extra query variables passed to WP::parse_request().
	 */
	public function test_random_query_var_is_not_parsed_when_random_content_redirects_are_disabled( array $get, array $post, array $extra_query_vars ) {
		add_filter( 'wp_enable_random_content_redirect', '__return_false' );

		$_GET  = $get;
		$_POST = $post;

		$this->wp->parse_request( $extra_query_vars );

		$this->assertNotContains( 'random', $this->wp->public_query_vars, 'The random query variable should not be public.' );
		$this->assertArrayNotHasKey( 'random', $this->wp->query_vars, 'The random query variable should not be parsed from the request.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{get: array<string, string>, post: array<string, string>, extra_query_vars: array<string, string>}>
	 */
	public function data_random_query_var_sources() {
		return array(
			'the query string'     => array(
				'get'              => array( 'random' => '' ),
				'post'             => array(),
				'extra_query_vars' => array(),
			),
			'the request body'     => array(
				'get'              => array(),
				'post'             => array( 'random' => '1' ),
				'extra_query_vars' => array(),
			),
			'the extra query vars' => array(
				'get'              => array(),
				'post'             => array(),
				'extra_query_vars' => array( 'random' => '1' ),
			),
		);
	}

	/**
	 * Tests that other query variables are still parsed when random content redirects
	 * are disabled.
	 *
	 * @ticket 67008
	 */
	public function test_other_query_vars_are_parsed_when_random_content_redirects_are_disabled() {
		add_filter( 'wp_enable_random_content_redirect', '__return_false' );

		$_GET['random'] = '';
		$_GET['order']  = 'asc';

		$this->wp->parse_request();

		$this->assertSame( array( 'order' => 'asc' ), $this->wp->query_vars );
	}

	/**
	 * Tests that the `random` query variable from a random content rewrite rule that
	 * has not been flushed is ignored when random content redirects are disabled.
	 *
	 * @ticket 67008
	 */
	public function test_random_query_var_from_a_stale_rewrite_rule_is_ignored_when_random_content_redirects_are_disabled() {
		// Generate the rewrite rules with the feature enabled.
		add_filter( 'wp_enable_random_content_redirect', '__return_true', 20 );
		$this->set_permalink_structure( '/%postname%/' );

		// Disable the feature without flushing the rewrite rules.
		remove_filter( 'wp_enable_random_content_redirect', '__return_true', 20 );
		add_filter( 'wp_enable_random_content_redirect', '__return_false', 20 );

		$_SERVER['REQUEST_URI'] = '/random/';

		$this->wp->parse_request();

		$this->assertSame( 'random=1', $this->wp->matched_query, 'The request should match the random content rewrite rule.' );
		$this->assertArrayNotHasKey( 'random', $this->wp->query_vars, 'The random query variable should not be parsed from the rewrite rule.' );
	}

	/**
	 * Tests that a request including the `random` query variable displays the static
	 * front page when random content redirects are disabled.
	 *
	 * @ticket 67008
	 *
	 * @covers WP::main
	 */
	public function test_random_query_var_displays_the_static_front_page_when_random_content_redirects_are_disabled() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page_id );

		add_filter( 'wp_enable_random_content_redirect', '__return_false' );

		$this->go_to( home_url( '/?random' ) );

		$this->assertQueryTrue( 'is_front_page', 'is_page', 'is_singular' );
		$this->assertFalse( is_random(), 'The request should not be a random query.' );
		$this->assertSame( $page_id, get_queried_object_id(), 'The static front page should be queried.' );
	}
}
