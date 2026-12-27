<?php

/**
 * Tests for early REST cookie authentication nonce validation.
 *
 * @group restapi
 *
 * @covers ::_wp_is_serving_rest_request_early
 * @covers ::rest_cookie_validate_nonce
 */
class Rest_Api_RestCookieNonceEarly_Test extends WP_UnitTestCase {

	/**
	 * User ID used in tests.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Rewrite rules returned by the filtered pre_option_rewrite_rules.
	 *
	 * @var array
	 */
	private $rewrite_rules = array();

	/**
	 * Original server variables modified by tests.
	 *
	 * @var array
	 */
	private $original_server = array();

	/**
	 * Recorded wp_verify_nonce_failed calls.
	 *
	 * @var array
	 */
	private $reported_nonce_failures = array();

	/**
	 * Creates a user for tests.
	 */
	public function set_up() {
		parent::set_up();

		$this->user_id = self::factory()->user->create();

		foreach ( array( 'REQUEST_URI', 'PATH_INFO', 'HTTP_X_WP_NONCE' ) as $key ) {
			if ( isset( $_SERVER[ $key ] ) ) {
				$this->original_server[ $key ] = $_SERVER[ $key ];
			}
		}
	}

	/**
	 * Restores globals.
	 */
	public function tear_down() {
		wp_set_current_user( 0 );
		remove_filter( 'home_url', array( $this, 'filter_home_url_subdirectory' ) );
		remove_filter( 'rest_url_prefix', '__return_empty_string' );
		remove_filter( 'rest_url_prefix', array( $this, 'filter_rest_url_prefix' ) );
		remove_filter( 'pre_option_rewrite_rules', array( $this, 'filter_rewrite_rules' ) );
		remove_filter( 'pre_option_permalink_structure', '__return_empty_string' );
		remove_filter( 'rest_cookie_validate_nonce_early', '__return_false' );

		foreach ( array( 'REQUEST_URI', 'PATH_INFO', 'HTTP_X_WP_NONCE' ) as $key ) {
			if ( isset( $this->original_server[ $key ] ) ) {
				$_SERVER[ $key ] = $this->original_server[ $key ];
			} else {
				unset( $_SERVER[ $key ] );
			}
		}

		unset(
			$GLOBALS['wp_rest_auth_cookie'],
			$GLOBALS['wp_rest_application_password_status'],
			$GLOBALS['wp_rest_cookie_invalid_nonce'],
			$_COOKIE[ LOGGED_IN_COOKIE ],
			$_GET['rest_route'],
			$_POST['rest_route'],
			$_REQUEST['_wpnonce']
		);

		parent::tear_down();
	}

	/**
	 * Tests which request URLs are detected as REST requests before REST_REQUEST is defined.
	 *
	 * @ticket 53994
	 *
	 * @dataProvider data_early_rest_request_detection
	 *
	 * @param array $server Server variables to set.
	 * @param array $get    GET variables to set.
	 * @param array $post   POST variables to set.
	 * @param bool  $expect Expected result.
	 */
	public function test_early_rest_request_detection( $server, $get, $post, $expect ) {
		foreach ( $server as $key => $value ) {
			$_SERVER[ $key ] = $value;
		}
		foreach ( $get as $key => $value ) {
			$_GET[ $key ] = $value;
		}
		foreach ( $post as $key => $value ) {
			$_POST[ $key ] = $value;
		}

		$this->assertSame( $expect, _wp_is_serving_rest_request_early() );
	}

	/**
	 * Data provider for test_early_rest_request_detection().
	 *
	 * @return array[]
	 */
	public static function data_early_rest_request_detection() {
		return array(
			'rest path'             => array( array( 'REQUEST_URI' => '/wp-json/wp/v2/posts' ), array(), array(), true ),
			'rest root'             => array( array( 'REQUEST_URI' => '/wp-json' ), array(), array(), true ),
			'rest root slash'       => array( array( 'REQUEST_URI' => '/wp-json/' ), array(), array(), true ),
			'rest double slash'     => array( array( 'REQUEST_URI' => '/wp-json//wp/v2/posts' ), array(), array(), true ),
			'rest index.php path'   => array( array( 'REQUEST_URI' => '/index.php/wp-json/wp/v2/posts' ), array(), array(), true ),
			'rest encoded dash'     => array( array( 'REQUEST_URI' => '/wp%2Djson/wp/v2/posts' ), array(), array(), true ),
			'rest encoded slashes'  => array( array( 'REQUEST_URI' => '/wp-json%2Fwp%2Fv2%2Fposts' ), array(), array(), true ),
			'rest query string'     => array( array( 'REQUEST_URI' => '/?rest_route=/wp/v2/posts' ), array( 'rest_route' => '/wp/v2/posts' ), array(), true ),
			'rest post field'       => array( array( 'REQUEST_URI' => '/' ), array(), array( 'rest_route' => '/wp/v2/posts' ), true ),
			'rest array post field' => array( array( 'REQUEST_URI' => '/' ), array(), array( 'rest_route' => array( '/wp/v2/posts' ) ), true ),
			'upper case prefix'     => array( array( 'REQUEST_URI' => '/WP-JSON/wp/v2/posts' ), array(), array(), false ),
			'prefix as substring'   => array( array( 'REQUEST_URI' => '/wp-jsonfoo/wp/v2/posts' ), array(), array(), false ),
			'prefix deeper path'    => array( array( 'REQUEST_URI' => '/blog/wp-json/wp/v2/posts' ), array(), array(), false ),
			'empty rest_route'      => array( array( 'REQUEST_URI' => '/' ), array( 'rest_route' => '' ), array(), false ),
			'regular page'          => array( array( 'REQUEST_URI' => '/sample-page/' ), array(), array(), false ),
		);
	}

	/**
	 * Tests REST request detection for a site installed in a subdirectory.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_subdirectory() {
		add_filter( 'home_url', array( $this, 'filter_home_url_subdirectory' ) );
		$_SERVER['REQUEST_URI'] = '/blog/wp-json/wp/v2/posts';

		$this->assertTrue( _wp_is_serving_rest_request_early() );

		remove_filter( 'home_url', array( $this, 'filter_home_url_subdirectory' ) );
	}

	/**
	 * Filters home_url() to simulate a subdirectory installation.
	 *
	 * @return string
	 */
	public function filter_home_url_subdirectory() {
		return 'http://example.org/blog';
	}

	/**
	 * Tests that an empty REST URL prefix does not match every path.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_empty_prefix() {
		add_filter( 'rest_url_prefix', '__return_empty_string' );
		$_SERVER['REQUEST_URI'] = '/sample-page/';

		$this->assertFalse( _wp_is_serving_rest_request_early() );

		remove_filter( 'rest_url_prefix', '__return_empty_string' );
	}

	/**
	 * Tests REST request detection with a custom REST URL prefix.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_custom_prefix() {
		add_filter( 'rest_url_prefix', array( $this, 'filter_rest_url_prefix' ) );
		add_filter( 'pre_option_rewrite_rules', array( $this, 'filter_rewrite_rules' ) );

		$_SERVER['REQUEST_URI'] = '/api/wp/v2/posts';
		$this->assertTrue( _wp_is_serving_rest_request_early() );

		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		$this->assertFalse( _wp_is_serving_rest_request_early() );
	}

	/**
	 * Filters the REST URL prefix.
	 *
	 * @return string
	 */
	public function filter_rest_url_prefix() {
		return 'api';
	}

	/**
	 * Tests REST request detection when the path comes from PATH_INFO.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_path_info() {
		$_SERVER['REQUEST_URI'] = '/index.php/wp-json/wp/v2/posts';
		$_SERVER['PATH_INFO']   = '/wp-json/wp/v2/posts';

		$this->assertTrue( _wp_is_serving_rest_request_early() );
	}

	/**
	 * Tests REST request detection for a custom rewrite rule targeting rest_route.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_custom_rewrite_rule() {
		add_filter( 'pre_option_rewrite_rules', array( $this, 'filter_rewrite_rules' ) );
		$this->rewrite_rules    = array(
			'^api/(.*)?' => 'index.php?rest_route=/$matches[1]',
		);
		$_SERVER['REQUEST_URI'] = '/api/wp/v2/posts';

		$this->assertTrue( _wp_is_serving_rest_request_early() );

		remove_filter( 'pre_option_rewrite_rules', array( $this, 'filter_rewrite_rules' ) );
	}

	/**
	 * Provides filtered rewrite rules.
	 *
	 * @return array
	 */
	public function filter_rewrite_rules() {
		return $this->rewrite_rules;
	}

	/**
	 * Tests that plain permalinks without stored rules are not treated as REST.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_plain_permalinks() {
		add_filter( 'pre_option_rewrite_rules', array( $this, 'filter_rewrite_rules' ) );
		add_filter( 'pre_option_permalink_structure', '__return_empty_string' );
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';

		$this->assertFalse( _wp_is_serving_rest_request_early() );
	}

	/**
	 * Tests that stored rewrite rules are respected even when permalinks are set to plain.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_stored_rules() {
		add_filter( 'pre_option_rewrite_rules', array( $this, 'filter_rewrite_rules' ) );
		add_filter( 'pre_option_permalink_structure', '__return_empty_string' );
		$this->rewrite_rules    = array(
			'^wp-json/?$'        => 'index.php?rest_route=/',
			'^wp-json/(.*)?'     => 'index.php?rest_route=/$matches[1]',
			'^sample-page/(.*)?' => 'index.php?pagename=$matches[1]',
		);
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';

		$this->assertTrue( _wp_is_serving_rest_request_early() );
	}

	/**
	 * Tests that a rewrite rule query with a rest_route-like parameter name is not REST.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_rewrite_query_requires_rest_route() {
		add_filter( 'pre_option_rewrite_rules', array( $this, 'filter_rewrite_rules' ) );
		$this->rewrite_rules    = array(
			'^foo/(.*)?' => 'index.php?my_rest_route=/$matches[1]',
		);
		$_SERVER['REQUEST_URI'] = '/foo/bar';

		$this->assertFalse( _wp_is_serving_rest_request_early() );
	}

	/**
	 * Tests that the first matching rewrite rule decides the request destination.
	 *
	 * @ticket 53994
	 */
	public function test_early_rest_request_detection_first_matching_rule_wins() {
		add_filter( 'pre_option_rewrite_rules', array( $this, 'filter_rewrite_rules' ) );
		$this->rewrite_rules    = array(
			'^api/(.*)?'   => 'index.php?p=1',
			'^api/x/(.*)?' => 'index.php?rest_route=/$matches[1]',
		);
		$_SERVER['REQUEST_URI'] = '/api/x/y';

		$this->assertFalse( _wp_is_serving_rest_request_early() );
	}

	/**
	 * Tests that a valid nonce keeps the cookie-authenticated user.
	 *
	 * @ticket 53994
	 *
	 * @dataProvider data_nonce_sources
	 *
	 * @param string $source Nonce source.
	 */
	public function test_keeps_user_with_valid_nonce( $source ) {
		$nonce = $this->create_nonce_for_user( $this->user_id );

		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$this->set_nonce_source( $source, $nonce );

		$this->assertSame( $this->user_id, rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests the determine_current_user filter chain with a real logged-in cookie.
	 *
	 * @ticket 53994
	 */
	public function test_determine_current_user_filter_with_cookie() {
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $this->user_id, time() + DAY_IN_SECONDS, 'logged_in' );
		$_SERVER['REQUEST_URI']      = '/wp-json/wp/v2/users/me';

		$this->assertFalse( apply_filters( 'determine_current_user', false ) );

		wp_set_current_user( $this->user_id );
		$nonce = wp_create_nonce( 'wp_rest' );
		wp_set_current_user( 0 );

		$_SERVER['HTTP_X_WP_NONCE'] = $nonce;

		$this->assertSame( $this->user_id, apply_filters( 'determine_current_user', false ) );
	}

	/**
	 * Tests that an old-tick nonce still keeps the user.
	 *
	 * @ticket 53994
	 */
	public function test_keeps_user_with_previous_tick_nonce() {
		$tick  = wp_nonce_tick( 'wp_rest' );
		$token = wp_get_session_token();
		$nonce = substr( wp_hash( ( $tick - 1 ) . '|wp_rest|' . $this->user_id . '|' . $token, 'nonce' ), -12, 10 );

		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$_SERVER['HTTP_X_WP_NONCE']     = $nonce;

		$this->assertSame( $this->user_id, rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that a nonce from two ticks ago is rejected.
	 *
	 * @ticket 53994
	 */
	public function test_rejects_expired_nonce() {
		$tick  = wp_nonce_tick( 'wp_rest' );
		$token = wp_get_session_token();
		$nonce = substr( wp_hash( ( $tick - 2 ) . '|wp_rest|' . $this->user_id . '|' . $token, 'nonce' ), -12, 10 );

		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$_SERVER['HTTP_X_WP_NONCE']     = $nonce;

		$this->assertFalse( rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that a nonce for another session token is rejected.
	 *
	 * @ticket 53994
	 */
	public function test_rejects_nonce_for_another_session() {
		$tick  = wp_nonce_tick( 'wp_rest' );
		$nonce = substr( wp_hash( $tick . '|wp_rest|' . $this->user_id . '|another-token', 'nonce' ), -12, 10 );

		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$_SERVER['HTTP_X_WP_NONCE']     = $nonce;

		$this->assertFalse( rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that a missing nonce de-authenticates the cookie user early.
	 *
	 * @ticket 53994
	 */
	public function test_returns_false_without_nonce() {
		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;

		$this->assertFalse( rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that an invalid nonce de-authenticates the cookie user early.
	 *
	 * @ticket 53994
	 *
	 * @dataProvider data_nonce_sources
	 *
	 * @param string $source Nonce source.
	 */
	public function test_returns_false_with_invalid_nonce( $source ) {
		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$this->set_nonce_source( $source, 'invalid-nonce' );

		$this->assertFalse( rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that a nonce created for another user is rejected.
	 *
	 * @ticket 53994
	 */
	public function test_returns_false_with_other_user_nonce() {
		$other_user_id = self::factory()->user->create();
		$nonce         = $this->create_nonce_for_user( $other_user_id );

		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$_SERVER['HTTP_X_WP_NONCE']     = $nonce;

		$this->assertFalse( rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that nonce is not required for non-REST requests.
	 *
	 * @ticket 53994
	 */
	public function test_keeps_user_for_non_rest_request() {
		$_SERVER['REQUEST_URI']         = '/sample-page/';
		$GLOBALS['wp_rest_auth_cookie'] = true;

		$this->assertSame( $this->user_id, rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that another authentication method is not affected by the cookie nonce check.
	 *
	 * @ticket 53994
	 */
	public function test_keeps_user_for_other_auth_method() {
		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = 'malformed';

		$this->assertSame( $this->user_id, rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that the early validation can be disabled with a filter.
	 *
	 * @ticket 53994
	 */
	public function test_early_validation_can_be_disabled() {
		add_filter( 'rest_cookie_validate_nonce_early', '__return_false' );
		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;

		$this->assertSame( $this->user_id, rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that an invalid nonce reports the actual user and rest_cookie_check_errors() reuses the result.
	 *
	 * @ticket 53994
	 */
	public function test_invalid_nonce_is_reported_once() {
		$this->reported_nonce_failures = array();
		add_action( 'wp_verify_nonce_failed', array( $this, 'record_nonce_failure' ), 10, 3 );

		$_SERVER['REQUEST_URI']         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$_SERVER['HTTP_X_WP_NONCE']     = 'invalid-nonce';

		$this->assertFalse( rest_cookie_validate_nonce( $this->user_id ) );

		$result = rest_cookie_check_errors( null );

		remove_action( 'wp_verify_nonce_failed', array( $this, 'record_nonce_failure' ), 10 );

		$this->assertWPError( $result );
		$this->assertSame( 'rest_cookie_invalid_nonce', $result->get_error_code() );
		$this->assertSame( array( array( 'invalid-nonce', 'wp_rest', $this->user_id ) ), $this->reported_nonce_failures );
	}

	/**
	 * Records failed nonce verification details.
	 *
	 * @param string  $nonce  The invalid nonce.
	 * @param string  $action The nonce action.
	 * @param WP_User $user   The user object.
	 */
	public function record_nonce_failure( $nonce, $action, $user ) {
		$this->reported_nonce_failures[] = array( $nonce, $action, $user->ID );
	}

	/**
	 * Tests that application password authentication is not affected.
	 *
	 * @ticket 53994
	 */
	public function test_keeps_user_for_application_password() {
		$_SERVER['REQUEST_URI']                         = '/wp-json/wp/v2/posts';
		$GLOBALS['wp_rest_auth_cookie']                 = false;
		$GLOBALS['wp_rest_application_password_status'] = new WP_User( $this->user_id );

		$this->assertSame( $this->user_id, rest_cookie_validate_nonce( $this->user_id ) );
	}

	/**
	 * Tests that an undetermined user stays undetermined.
	 *
	 * @ticket 53994
	 */
	public function test_keeps_false_for_anonymous_request() {
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';

		$this->assertFalse( rest_cookie_validate_nonce( false ) );
	}

	/**
	 * Tests that the filter is registered on determine_current_user.
	 *
	 * @ticket 53994
	 */
	public function test_filter_is_registered() {
		$this->assertSame( 30, has_filter( 'determine_current_user', 'rest_cookie_validate_nonce' ) );
	}

	/**
	 * Tests that admin requests are never detected as REST requests early.
	 *
	 * @ticket 53994
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_early_rest_request_detection_admin_context() {
		define( 'WP_ADMIN', true );
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';

		$this->assertFalse( _wp_is_serving_rest_request_early() );
	}

	/**
	 * Data provider for nonce sources.
	 *
	 * @return array[]
	 */
	public static function data_nonce_sources() {
		return array(
			'request param' => array( 'request' ),
			'header'        => array( 'header' ),
		);
	}

	/**
	 * Sets the nonce for a user in a way wp_create_nonce() matches.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function create_nonce_for_user( $user_id ) {
		wp_set_current_user( $user_id );
		$nonce = wp_create_nonce( 'wp_rest' );
		wp_set_current_user( 0 );

		return $nonce;
	}

	/**
	 * Sets the nonce on the requested source.
	 *
	 * @param string $source Nonce source: 'request' or 'header'.
	 * @param string $nonce  Nonce value.
	 */
	private function set_nonce_source( $source, $nonce ) {
		if ( 'header' === $source ) {
			$_SERVER['HTTP_X_WP_NONCE'] = $nonce;
			return;
		}

		$_REQUEST['_wpnonce'] = $nonce;
	}
}
