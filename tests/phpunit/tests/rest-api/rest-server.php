<?php
/**
 * Unit tests covering WP_REST_Server functionality.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi
 */
class Tests_REST_Server extends WP_Test_REST_TestCase {
	protected static $icon_id;
	protected static $admin_id;
	protected static $post_id;

	/**
	 * Called before setting up all tests.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		// Require files that need to load once.
		require_once DIR_TESTROOT . '/includes/mock-invokable.php';
	}

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$icon_id  = $factory->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => 'rest-server-site-icon/test-image-large.jpg',
			)
		);
		self::$admin_id = $factory->user->create(
			array(
				'role' => 'administrator',
			)
		);
		self::$post_id  = $factory->post->create();
	}

	public static function tear_down_after_class() {
		wp_delete_attachment( self::$icon_id, true );
		self::delete_user( self::$admin_id );
		wp_delete_post( self::$post_id );

		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();

		// Reset REST server to ensure only our routes are registered.
		$GLOBALS['wp_rest_server'] = null;
		add_filter( 'wp_rest_server_class', array( $this, 'filter_wp_rest_server_class' ) );
		$GLOBALS['wp_rest_server'] = rest_get_server();
		remove_filter( 'wp_rest_server_class', array( $this, 'filter_wp_rest_server_class' ) );
	}

	public function tear_down() {
		// Remove our temporary spy server.
		$GLOBALS['wp_rest_server'] = null;
		unset( $GLOBALS['wp_rest_auth_cookie'] );
		unset( $_REQUEST['_wpnonce'] );

		parent::tear_down();
	}

	public function filter_wp_rest_server_class() {
		return 'Spy_REST_Server';
	}

	public function test_envelope() {
		$data    = array(
			'amount of arbitrary data' => 'alot',
		);
		$status  = 987;
		$headers = array(
			'Arbitrary-Header' => 'value',
			'Multiple'         => 'maybe, yes',
		);

		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Arbitrary-Header', 'value' );

		// Check header concatenation as well.
		$response->header( 'Multiple', 'maybe' );
		$response->header( 'Multiple', 'yes', false );

		$envelope_response = rest_get_server()->envelope_response( $response, false );

		// The envelope should still be a response, but with defaults.
		$this->assertInstanceOf( 'WP_REST_Response', $envelope_response );
		$this->assertSame( 200, $envelope_response->get_status() );
		$this->assertEmpty( $envelope_response->get_headers() );
		$this->assertEmpty( $envelope_response->get_links() );

		$enveloped = $envelope_response->get_data();

		$this->assertSame( $data, $enveloped['body'] );
		$this->assertSame( $status, $enveloped['status'] );
		$this->assertSame( $headers, $enveloped['headers'] );
	}

	/**
	 * @dataProvider data_envelope_params
	 * @ticket 54015
	 */
	public function test_envelope_param( $_embed ) {
		// Register our testing route.
		rest_get_server()->register_route(
			'test',
			'/test/embeddable',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'embedded_response_callback' ),
			)
		);
		$data    = array(
			'amount of arbitrary data' => 'alot',
		);
		$status  = 987;
		$headers = array(
			'Arbitrary-Header' => 'value',
			'Multiple'         => 'maybe, yes',
		);

		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Arbitrary-Header', 'value' );

		// Check header concatenation as well.
		$response->header( 'Multiple', 'maybe' );
		$response->header( 'Multiple', 'yes', false );

		// All others should be embedded.
		$response->add_link( 'alternate', rest_url( '/test/embeddable' ), array( 'embeddable' => true ) );

		$embed             = rest_parse_embed_param( $_embed );
		$envelope_response = rest_get_server()->envelope_response( $response, $embed );

		// The envelope should still be a response, but with defaults.
		$this->assertInstanceOf( WP_REST_Response::class, $envelope_response );
		$this->assertSame( 200, $envelope_response->get_status() );
		$this->assertEmpty( $envelope_response->get_headers() );
		$this->assertEmpty( $envelope_response->get_links() );

		$enveloped = $envelope_response->get_data();

		$this->assertArrayHasKey( 'body', $enveloped );
		$this->assertArrayHasKey( '_links', $enveloped['body'] );
		$this->assertArrayHasKey( '_embedded', $enveloped['body'] );
		$this->assertArrayHasKey( 'alternate', $enveloped['body']['_embedded'] );

		$alternate = $enveloped['body']['_embedded']['alternate'];
		$this->assertCount( 1, $alternate );

		$this->assertSame( $status, $enveloped['status'] );
		$this->assertSame( $headers, $enveloped['headers'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_envelope_params() {
		return array(
			array( '1' ),
			array( 'true' ),
			array( false ),
			array( 'alternate' ),
			array( array( 'alternate' ) ),
		);
	}

	public function test_default_param() {

		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'args'                => array(
					'foo' => array(
						'default' => 'bar',
					),
				),
			)
		);

		$request  = new WP_REST_Request( 'GET', '/test-ns/test' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 'bar', $request['foo'] );
	}

	public function test_default_param_is_overridden() {

		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'args'                => array(
					'foo' => array(
						'default' => 'bar',
					),
				),
			)
		);

		$request = new WP_REST_Request( 'GET', '/test-ns/test' );
		$request->set_query_params( array( 'foo' => 123 ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 123, $request['foo'] );
	}

	public function test_optional_param() {
		register_rest_route(
			'optional',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'args'                => array(
					'foo' => array(),
				),
			)
		);

		$request = new WP_REST_Request( 'GET', '/optional/test' );
		$request->set_query_params( array() );
		$response = rest_get_server()->dispatch( $request );
		$this->assertInstanceOf( 'WP_REST_Response', $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayNotHasKey( 'foo', (array) $request );
	}

	public function test_no_zero_param() {
		register_rest_route(
			'no-zero',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'args'                => array(
					'foo' => array(
						'default' => 'bar',
					),
				),
			)
		);
		$request = new WP_REST_Request( 'GET', '/no-zero/test' );
		rest_get_server()->dispatch( $request );
		$this->assertSame( array( 'foo' => 'bar' ), $request->get_params() );
	}

	public function test_head_request_handled_by_get() {
		register_rest_route(
			'head-request',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => '__return_true',
				'permission_callback' => '__return_true',
			)
		);
		$request  = new WP_REST_Request( 'HEAD', '/head-request/test' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Plugins should be able to register explicit HEAD callbacks before the
	 * GET callback.
	 *
	 * @depends test_head_request_handled_by_get
	 */
	public function test_explicit_head_callback() {
		register_rest_route(
			'head-request',
			'/test',
			array(
				array(
					'methods'             => array( 'HEAD' ),
					'callback'            => '__return_true',
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => array( 'GET' ),
					'callback'            => '__return_false',
					'permission_callback' => array( $this, 'permission_denied' ),
				),
			)
		);
		$request  = new WP_REST_Request( 'HEAD', '/head-request/test' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
	}

	public function test_url_params_no_numeric_keys() {

		rest_get_server()->register_route(
			'test',
			'/test/(?P<data>.*)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => '__return_false',
					'permission_callback' => '__return_true',
					'args'                => array(
						'data' => array(),
					),
				),
			)
		);

		$request = new WP_REST_Request( 'GET', '/test/some-value' );
		rest_get_server()->dispatch( $request );
		$this->assertSame( array( 'data' => 'some-value' ), $request->get_params() );
	}

	/**
	 * Pass a capability which the user does not have, this should
	 * result in a 403 error.
	 */
	public function test_rest_route_capability_authorization_fails() {
		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => 'GET',
				'callback'            => '__return_null',
				'should_exist'        => false,
				'permission_callback' => array( $this, 'permission_denied' ),
			)
		);

		$request = new WP_REST_Request( 'GET', '/test-ns/test', array() );
		$result  = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $result->get_status() );
	}

	/**
	 * An editor should be able to get access to an route with the
	 * edit_posts capability.
	 */
	public function test_rest_route_capability_authorization() {
		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => 'GET',
				'callback'            => '__return_null',
				'should_exist'        => false,
				'permission_callback' => '__return_true',
			)
		);

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );

		$request = new WP_REST_Request( 'GET', '/test-ns/test', array() );

		wp_set_current_user( $editor );

		$result = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $result->get_status() );
	}

	/**
	 * An "Allow" HTTP header should be sent with a request
	 * for all available methods on that route.
	 */
	public function test_allow_header_sent() {

		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => 'GET',
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'should_exist'        => false,
			)
		);

		$request = new WP_REST_Request( 'GET', '/test-ns/test', array() );

		$result = rest_get_server()->dispatch( $request );
		$result = apply_filters( 'rest_post_dispatch', $result, rest_get_server(), $request );

		$this->assertFalse( $result->get_status() !== 200 );

		$sent_headers = $result->get_headers();
		$this->assertSame( $sent_headers['Allow'], 'GET' );
	}

	/**
	 * The "Allow" HTTP header should include all available
	 * methods that can be sent to a route.
	 */
	public function test_allow_header_sent_with_multiple_methods() {

		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => 'GET',
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'should_exist'        => false,
			)
		);

		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'should_exist'        => false,
			)
		);

		$request = new WP_REST_Request( 'GET', '/test-ns/test', array() );

		$result = rest_get_server()->dispatch( $request );

		$this->assertFalse( $result->get_status() !== 200 );

		$result = apply_filters( 'rest_post_dispatch', $result, rest_get_server(), $request );

		$sent_headers = $result->get_headers();
		$this->assertSame( $sent_headers['Allow'], 'GET, POST' );
	}

	/**
	 * The "Allow" HTTP header should NOT include other methods
	 * which the user does not have access to.
	 */
	public function test_allow_header_send_only_permitted_methods() {

		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => 'GET',
				'callback'            => '__return_null',
				'should_exist'        => false,
				'permission_callback' => array( $this, 'permission_denied' ),
			)
		);

		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'should_exist'        => false,
			)
		);

		$request = new WP_REST_Request( 'GET', '/test-ns/test', array() );

		$result = rest_get_server()->dispatch( $request );
		$result = apply_filters( 'rest_post_dispatch', $result, rest_get_server(), $request );

		$this->assertSame( $result->get_status(), 403 );

		$sent_headers = $result->get_headers();
		$this->assertSame( $sent_headers['Allow'], 'POST' );
	}

	/**
	 * @ticket 53063
	 */
	public function test_batched_options() {
		register_rest_route(
			'test-ns',
			'/test',
			array(
				array(
					'methods'             => array( 'GET' ),
					'callback'            => '__return_null',
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => array( 'POST' ),
					'callback'            => '__return_null',
					'permission_callback' => '__return_null',
					'allow_batch'         => false,
				),
				'allow_batch' => array( 'v1' => true ),
			)
		);

		$request  = new WP_REST_Request( 'OPTIONS', '/test-ns/test' );
		$response = rest_get_server()->dispatch( $request );

		$data = $response->get_data();

		$this->assertSame( array( 'v1' => true ), $data['endpoints'][0]['allow_batch'] );
		$this->assertArrayNotHasKey( 'allow_batch', $data['endpoints'][1] );
	}

	public function test_allow_header_sent_on_options_request() {
		register_rest_route(
			'test-ns',
			'/test',
			array(
				array(
					'methods'             => array( 'GET' ),
					'callback'            => '__return_null',
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => array( 'POST' ),
					'callback'            => '__return_null',
					'permission_callback' => '__return_null',
				),
			)
		);

		$request  = new WP_REST_Request( 'OPTIONS', '/test-ns/test' );
		$response = rest_get_server()->dispatch( $request );

		$result = apply_filters( 'rest_post_dispatch', rest_ensure_response( $response ), rest_get_server(), $request );

		$headers = $result->get_headers();

		$this->assertSame( 'GET', $headers['Allow'] );
	}

	public function permission_denied() {
		return new WP_Error( 'forbidden', 'You are not allowed to do this', array( 'status' => 403 ) );
	}

	public function test_error_to_response() {
		$code    = 'wp-api-test-error';
		$message = 'Test error message for the API';
		$error   = new WP_Error( $code, $message );

		$response = rest_convert_error_to_response( $error );
		$this->assertInstanceOf( 'WP_REST_Response', $response );

		// Make sure we default to a 500 error.
		$this->assertSame( 500, $response->get_status() );

		$data = $response->get_data();

		$this->assertSame( $code, $data['code'] );
		$this->assertSame( $message, $data['message'] );
	}

	public function test_error_to_response_with_status() {
		$code    = 'wp-api-test-error';
		$message = 'Test error message for the API';
		$error   = new WP_Error( $code, $message, array( 'status' => 400 ) );

		$response = rest_convert_error_to_response( $error );
		$this->assertInstanceOf( 'WP_REST_Response', $response );

		$this->assertSame( 400, $response->get_status() );

		$data = $response->get_data();

		$this->assertSame( $code, $data['code'] );
		$this->assertSame( $message, $data['message'] );
	}

	public function test_error_to_response_to_error() {
		$code     = 'wp-api-test-error';
		$message  = 'Test error message for the API';
		$code2    = 'wp-api-test-error-2';
		$message2 = 'Another test message';
		$error    = new WP_Error( $code, $message, array( 'status' => 400 ) );
		$error->add( $code2, $message2, array( 'status' => 403 ) );

		$response = rest_convert_error_to_response( $error );
		$this->assertInstanceOf( 'WP_REST_Response', $response );

		$this->assertSame( 400, $response->get_status() );

		$error = $response->as_error();
		$this->assertWPError( $error );
		$this->assertSame( $code, $error->get_error_code() );
		$this->assertSame( $message, $error->get_error_message() );
		$this->assertSame( $message2, $error->errors[ $code2 ][0] );
		$this->assertSame( array( 'status' => 403 ), $error->error_data[ $code2 ] );
	}

	/**
	 * @ticket 46191
	 */
	public function test_error_to_response_with_additional_data() {
		$error = new WP_Error( 'test', 'test', array( 'status' => 400 ) );
		$error->add_data( 'more_data' );

		$response = rest_convert_error_to_response( $error );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'more_data', $response->get_data()['data'] );
		$this->assertSame( array( array( 'status' => 400 ) ), $response->get_data()['additional_data'] );
	}

	/**
	 * @ticket 64901
	 */
	public function test_error_to_response_with_stdclass_data() {
		$error = new WP_Error( 'test', 'test', (object) array( 'status' => 400 ) );

		$response = rest_convert_error_to_response( $error );
		$this->assertInstanceOf( WP_REST_Response::class, $response );

		// stdClass data should not cause a fatal, status should default to 500.
		$this->assertSame( 500, $response->get_status() );
	}

	/**
	 * @ticket 64901
	 */
	public function test_error_to_response_with_multi_status_non_numeric_status() {
		$error = new WP_Error( 'test', 'test', array( 'status' => array( 'feeling' => 'happy' ) ) );
		$error->add_data( array( 'status' => 400 ), 'test' );
		$error->add_data( array( 'status' => array( 'feeling' => 'bleh' ) ), 'test' );

		$response = rest_convert_error_to_response( $error );
		$this->assertInstanceOf( WP_REST_Response::class, $response );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_rest_error() {
		$data     = array(
			'code'    => 'wp-api-test-error',
			'message' => 'Message text',
		);
		$expected = wp_json_encode( $data );
		$response = rest_get_server()->json_error( 'wp-api-test-error', 'Message text' );

		$this->assertSame( $expected, $response );
	}

	public function test_json_error_with_status() {
		$stub = $this->getMockBuilder( 'Spy_REST_Server' )
			->setMethods( array( 'set_status' ) )
			->getMock();

		$stub->expects( $this->once() )
			->method( 'set_status' )
			->with( 400 );

		$data     = array(
			'code'    => 'wp-api-test-error',
			'message' => 'Message text',
		);
		$expected = wp_json_encode( $data );

		$response = $stub->json_error( 'wp-api-test-error', 'Message text', 400 );

		$this->assertSame( $expected, $response );
	}

	public function test_response_to_data_links() {
		$response = new WP_REST_Response();
		$response->add_link( 'self', 'http://example.com/' );
		$response->add_link( 'alternate', 'http://example.org/', array( 'type' => 'application/xml' ) );

		$data = rest_get_server()->response_to_data( $response, false );
		$this->assertArrayHasKey( '_links', $data );

		$self = array(
			'href' => 'http://example.com/',
		);
		$this->assertSame( $self, $data['_links']['self'][0] );

		$alternate = array(
			'type' => 'application/xml',
			'href' => 'http://example.org/',
		);
		$this->assertSame( $alternate, $data['_links']['alternate'][0] );
	}

	public function test_link_embedding() {
		// Register our testing route.
		rest_get_server()->register_route(
			'test',
			'/test/embeddable',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'embedded_response_callback' ),
			)
		);
		$response = new WP_REST_Response();

		// External links should be ignored.
		$response->add_link( 'alternate', 'http://not-api.example.com/', array( 'embeddable' => true ) );

		// All others should be embedded.
		$response->add_link( 'alternate', rest_url( '/test/embeddable' ), array( 'embeddable' => true ) );

		$data = rest_get_server()->response_to_data( $response, true );
		$this->assertArrayHasKey( '_embedded', $data );

		$alternate = $data['_embedded']['alternate'];
		$this->assertCount( 2, $alternate );
		$this->assertEmpty( $alternate[0] );

		$this->assertIsArray( $alternate[1] );
		$this->assertArrayNotHasKey( 'code', $alternate[1] );
		$this->assertTrue( $alternate[1]['hello'] );

		// Ensure the context is set to embed when requesting.
		$this->assertSame( 'embed', $alternate[1]['parameters']['context'] );
	}

	public function test_link_curies() {
		$response = new WP_REST_Response();
		$response->add_link( 'https://api.w.org/term', 'http://example.com/' );

		$data  = rest_get_server()->response_to_data( $response, false );
		$links = $data['_links'];

		$this->assertArrayHasKey( 'wp:term', $links );
		$this->assertArrayHasKey( 'curies', $links );
	}

	public function test_custom_curie_link() {
		$response = new WP_REST_Response();
		$response->add_link( 'http://mysite.com/contact.html', 'http://example.com/' );

		add_filter( 'rest_response_link_curies', array( $this, 'add_custom_curie' ) );

		$data  = rest_get_server()->response_to_data( $response, false );
		$links = $data['_links'];

		$this->assertArrayHasKey( 'my_site:contact', $links );
		$this->assertArrayHasKey( 'curies', $links );
	}

	/**
	 * Helper callback to add a new custom curie via a filter.
	 *
	 * @param array $curies
	 * @return array
	 */
	public function add_custom_curie( $curies ) {
		$curies[] = array(
			'name'      => 'my_site',
			'href'      => 'http://mysite.com/{rel}.html',
			'templated' => true,
		);
		return $curies;
	}

	/**
	 * @depends test_link_embedding
	 * @ticket 47684
	 */
	public function test_link_embedding_self() {
		// Register our testing route.
		rest_get_server()->register_route(
			'test',
			'/test/embeddable',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'embedded_response_callback' ),
			)
		);
		$response = new WP_REST_Response();

		// 'self' should not be special-cased, and may be marked embeddable.
		$response->add_link( 'self', rest_url( '/test/embeddable' ), array( 'embeddable' => true ) );

		$data = rest_get_server()->response_to_data( $response, true );

		$this->assertArrayHasKey( '_embedded', $data );
	}

	/**
	 * @depends test_link_embedding
	 * @ticket 47684
	 */
	public function test_link_embedding_self_non_embeddable() {
		// Register our testing route.
		rest_get_server()->register_route(
			'test',
			'/test/embeddable',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'embedded_response_callback' ),
			)
		);
		$response = new WP_REST_Response();

		// 'self' should not be special-cased, and should be ignored if not marked embeddable.
		$response->add_link( 'self', rest_url( '/test/notembeddable' ) );

		$data = rest_get_server()->response_to_data( $response, true );

		$this->assertArrayNotHasKey( '_embedded', $data );
	}

	/**
	 * @depends test_link_embedding
	 */
	public function test_link_embedding_params() {
		// Register our testing route.
		rest_get_server()->register_route(
			'test',
			'/test/embeddable',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'embedded_response_callback' ),
			)
		);

		$response = new WP_REST_Response();
		$url      = rest_url( '/test/embeddable' );
		$url      = add_query_arg( 'parsed_params', 'yes', $url );
		$response->add_link( 'alternate', $url, array( 'embeddable' => true ) );

		$data = rest_get_server()->response_to_data( $response, true );

		$this->assertArrayHasKey( '_embedded', $data );
		$this->assertArrayHasKey( 'alternate', $data['_embedded'] );
		$data = $data['_embedded']['alternate'][0];

		$this->assertSame( 'yes', $data['parameters']['parsed_params'] );
	}

	/**
	 * @depends test_link_embedding_params
	 */
	public function test_link_embedding_error() {
		// Register our testing route.
		rest_get_server()->register_route(
			'test',
			'/test/embeddable',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'embedded_response_callback' ),
			)
		);

		$response = new WP_REST_Response();
		$url      = rest_url( '/test/embeddable' );
		$url      = add_query_arg( 'error', '1', $url );
		$response->add_link( 'up', $url, array( 'embeddable' => true ) );

		$data = rest_get_server()->response_to_data( $response, true );

		$this->assertArrayHasKey( '_embedded', $data );
		$this->assertArrayHasKey( 'up', $data['_embedded'] );

		// Check that errors are embedded correctly.
		$up = $data['_embedded']['up'];
		$this->assertCount( 1, $up );

		$up_data = $up[0];
		$this->assertSame( 'wp-api-test-error', $up_data['code'] );
		$this->assertSame( 'Test message', $up_data['message'] );
		$this->assertSame( 403, $up_data['data']['status'] );
	}

	/**
	 * @ticket 48838
	 */
	public function test_link_embedding_clears_cache() {
		$post_id = self::factory()->post->create();

		$response = new WP_REST_Response();
		$response->add_link( 'post', rest_url( 'wp/v2/posts/' . $post_id ), array( 'embeddable' => true ) );

		$data = rest_get_server()->response_to_data( $response, true );
		$this->assertArrayHasKey( 'post', $data['_embedded'] );
		$this->assertCount( 1, $data['_embedded']['post'] );

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'My Awesome Title',
			)
		);

		$data = rest_get_server()->response_to_data( $response, true );
		$this->assertArrayHasKey( 'post', $data['_embedded'] );
		$this->assertCount( 1, $data['_embedded']['post'] );
		$this->assertSame( 'My Awesome Title', $data['_embedded']['post'][0]['title']['rendered'] );
	}

	/**
	 * @ticket 48838
	 */
	public function test_link_embedding_cache() {
		$response = new WP_REST_Response(
			array(
				'id' => 1,
			)
		);
		$response->add_link(
			'author',
			rest_url( 'wp/v2/users/1' ),
			array( 'embeddable' => true )
		);
		$response->add_link(
			'author',
			rest_url( 'wp/v2/users/1' ),
			array( 'embeddable' => true )
		);

		$mock = new MockAction();
		add_filter( 'rest_post_dispatch', array( $mock, 'filter' ) );

		$data = rest_get_server()->response_to_data( $response, true );

		$this->assertArrayHasKey( '_embedded', $data );
		$this->assertArrayHasKey( 'author', $data['_embedded'] );
		$this->assertCount( 2, $data['_embedded']['author'] );

		$this->assertCount( 1, $mock->get_events() );
	}

	/**
	 * @ticket 48838
	 */
	public function test_link_embedding_cache_collection() {
		$response = new WP_REST_Response(
			array(
				array(
					'id'     => 1,
					'_links' => array(
						'author' => array(
							array(
								'href'       => rest_url( 'wp/v2/users/1' ),
								'embeddable' => true,
							),
						),
					),
				),
				array(
					'id'     => 2,
					'_links' => array(
						'author' => array(
							array(
								'href'       => rest_url( 'wp/v2/users/1' ),
								'embeddable' => true,
							),
						),
					),
				),
			)
		);

		$mock = new MockAction();
		add_filter( 'rest_post_dispatch', array( $mock, 'filter' ) );

		$data = rest_get_server()->response_to_data( $response, true );

		$embeds = wp_list_pluck( $data, '_embedded' );
		$this->assertCount( 2, $embeds );
		$this->assertArrayHasKey( 'author', $embeds[0] );
		$this->assertArrayHasKey( 'author', $embeds[1] );

		$this->assertCount( 1, $mock->get_events() );
	}

	/**
	 * Ensure embedding is a no-op without links in the data.
	 */
	public function test_link_embedding_without_links() {
		$data   = array(
			'untouched' => 'data',
		);
		$result = rest_get_server()->embed_links( $data, true );

		$this->assertArrayNotHasKey( '_links', $result );
		$this->assertArrayNotHasKey( '_embedded', $result );
		$this->assertSame( 'data', $result['untouched'] );
	}

	/**
	 * Ensure embedding is with links in the data.
	 *
	 * @ticket 43439
	 */
	public function test_link_embedding_with_links() {
		$data = array(
			'_links' => array(
				'wp:term' => array(
					array(
						'taxonomy'   => 'category',
						'embeddable' => true,
						'href'       => get_rest_url( 0, '/wp/v2/categories' ),
					),
					array(
						'taxonomy'   => 'post_tag',
						'embeddable' => true,
						'href'       => get_rest_url( 0, '/wp/v2/tags' ),
					),
				),
			),
		);

		$mock = new MockAction();
		add_filter( 'rest_post_dispatch', array( $mock, 'filter' ), 10, 3 );

		rest_get_server()->embed_links( $data, true );
		$args = $mock->get_args();
		foreach ( $args as $arg ) {
			$this->assertSame( 100, $arg[2]['per_page'], 'Posts per page should be 100' );
		}
	}

	/**
	 * Ensure embed_links handles WP_Error objects returned by dispatch
	 *
	 * @ticket 56566
	 */
	public function test_link_embedding_returning_wp_error() {
		$return_wp_error = static function () {
			return new WP_Error( 'some-error', 'This is not valid!' );
		};
		add_filter( 'rest_pre_dispatch', $return_wp_error );

		$mock = new MockAction();
		add_filter( 'rest_post_dispatch', array( $mock, 'filter' ) );

		$response = new WP_REST_Response();
		$response->add_link( 'author', rest_url( 'test' ), array( 'embeddable' => true ) );

		$data = rest_get_server()->response_to_data( $response, true );

		$this->assertArrayHasKey( '_links', $data );
		$this->assertCount( 1, $mock->get_events() );
		$this->assertSame( 'some-error', $data['_embedded']['author'][0]['code'] );
	}

	public function embedded_response_callback( $request ) {
		$params = $request->get_params();

		if ( isset( $params['error'] ) ) {
			return new WP_Error( 'wp-api-test-error', 'Test message', array( 'status' => 403 ) );
		}

		$data = array(
			'hello'      => true,
			'parameters' => $params,
		);

		return $data;
	}

	public function test_removing_links() {
		$response = new WP_REST_Response();
		$response->add_link( 'self', 'http://example.com/' );
		$response->add_link( 'alternate', 'http://example.org/', array( 'type' => 'application/xml' ) );

		$response->remove_link( 'self' );

		$data = rest_get_server()->response_to_data( $response, false );
		$this->assertArrayHasKey( '_links', $data );

		$this->assertArrayNotHasKey( 'self', $data['_links'] );

		$alternate = array(
			'type' => 'application/xml',
			'href' => 'http://example.org/',
		);
		$this->assertSame( $alternate, $data['_links']['alternate'][0] );
	}

	public function test_removing_links_for_href() {
		$response = new WP_REST_Response();
		$response->add_link( 'self', 'http://example.com/' );
		$response->add_link( 'self', 'https://example.com/' );

		$response->remove_link( 'self', 'https://example.com/' );

		$data = rest_get_server()->response_to_data( $response, false );
		$this->assertArrayHasKey( '_links', $data );

		$this->assertArrayHasKey( 'self', $data['_links'] );

		$self_not_filtered = array(
			'href' => 'http://example.com/',
		);
		$this->assertSame( $self_not_filtered, $data['_links']['self'][0] );
	}

	/**
	 * @dataProvider data_response_to_data_embedding
	 */
	public function test_response_to_data_embedding( $expected, $embed ) {
		$response = new WP_REST_Response();
		$response->add_link( 'author', rest_url( '404' ), array( 'embeddable' => true ) );
		$response->add_link( 'https://api.w.org/term', rest_url( '404' ), array( 'embeddable' => true ) );
		$response->add_link( 'https://wordpress.org', rest_url( '404' ), array( 'embeddable' => true ) );
		$response->add_link( 'no-embed', rest_url( '404' ) );

		$data = rest_get_server()->response_to_data( $response, $embed );

		if ( false === $expected ) {
			$this->assertArrayNotHasKey( '_embedded', $data );
		} else {
			$this->assertSameSets( $expected, array_keys( $data['_embedded'] ) );
		}
	}

	public static function data_response_to_data_embedding() {
		return array(
			array(
				array( 'author', 'wp:term', 'https://wordpress.org' ),
				true,
			),
			array(
				array( 'author', 'wp:term', 'https://wordpress.org' ),
				array( 'author', 'wp:term', 'https://wordpress.org' ),
			),
			array(
				array( 'author' ),
				array( 'author' ),
			),
			array(
				array( 'wp:term' ),
				array( 'wp:term' ),
			),
			array(
				array( 'https://wordpress.org' ),
				array( 'https://wordpress.org' ),
			),
			array(
				array( 'author', 'wp:term' ),
				array( 'author', 'wp:term' ),
			),
			array(
				false,
				false,
			),
			array(
				false,
				array( 'no-embed' ),
			),
			array(
				array( 'author' ),
				array( 'author', 'no-embed' ),
			),
		);
	}

	public function test_get_index() {
		$server = new WP_REST_Server();
		$server->register_route(
			'test/example',
			'/test/example/some-route',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_true',
				),
				array(
					'methods'  => WP_REST_Server::DELETABLE,
					'callback' => '__return_true',
				),
			)
		);

		$request = new WP_REST_Request( 'GET', '/' );
		$index   = $server->dispatch( $request );
		$data    = $index->get_data();

		$this->assertArrayHasKey( 'name', $data );
		$this->assertArrayHasKey( 'description', $data );
		$this->assertArrayHasKey( 'url', $data );
		$this->assertArrayHasKey( 'home', $data );
		$this->assertArrayHasKey( 'gmt_offset', $data );
		$this->assertArrayHasKey( 'timezone_string', $data );
		$this->assertArrayHasKey( 'page_for_posts', $data );
		$this->assertArrayHasKey( 'page_on_front', $data );
		$this->assertArrayHasKey( 'show_on_front', $data );
		$this->assertArrayHasKey( 'namespaces', $data );
		$this->assertArrayHasKey( 'authentication', $data );
		$this->assertArrayHasKey( 'routes', $data );

		// Check namespace data.
		$this->assertContains( 'test/example', $data['namespaces'] );

		// Check the route.
		$this->assertArrayHasKey( '/test/example/some-route', $data['routes'] );
		$route = $data['routes']['/test/example/some-route'];
		$this->assertSame( 'test/example', $route['namespace'] );
		$this->assertArrayHasKey( 'methods', $route );
		$this->assertContains( 'GET', $route['methods'] );
		$this->assertContains( 'DELETE', $route['methods'] );
		$this->assertArrayHasKey( '_links', $route );

		$this->assertArrayHasKey( 'help', $index->get_links() );
		$this->assertArrayNotHasKey( 'wp:active-theme', $index->get_links() );

		// Check site logo and icon.
		$this->assertArrayHasKey( 'site_logo', $data );
		$this->assertArrayHasKey( 'site_icon', $data );
		$this->assertArrayHasKey( 'site_icon_url', $data );
	}

	/**
	 * @ticket 64804
	 * @ticket 65656
	 *
	 * @covers WP_REST_Server::get_index
	 */
	public function test_get_index_should_include_media_processing_settings(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		add_filter( 'wp_client_side_media_processing_enabled', '__return_true' );

		$server  = new WP_REST_Server();
		$request = new WP_REST_Request( 'GET', '/' );
		$index   = $server->dispatch( $request );
		$data    = $index->get_data();
		$this->assertIsArray( $data );

		$this->assertArrayHasKey( 'image_sizes', $data );
		$this->assertArrayHasKey( 'image_size_threshold', $data );
		$this->assertArrayHasKey( 'image_strip_meta', $data );
		$this->assertTrue( $data['image_strip_meta'] );
		$this->assertArrayHasKey( 'image_max_bit_depth', $data );
		$this->assertSame( 16, $data['image_max_bit_depth'] );
		$this->assertArrayHasKey( 'generate_animated_image_subsizes', $data );
		$this->assertTrue( $data['generate_animated_image_subsizes'] );
	}

	/**
	 * @ticket 64804
	 * @ticket 65656
	 *
	 * @covers WP_REST_Server::get_index
	 */
	public function test_get_index_should_not_include_media_processing_settings_without_caps(): void {
		add_filter( 'wp_client_side_media_processing_enabled', '__return_true' );

		$server  = new WP_REST_Server();
		$request = new WP_REST_Request( 'GET', '/' );
		$index   = $server->dispatch( $request );
		$data    = $index->get_data();
		$this->assertIsArray( $data );

		$this->assertArrayNotHasKey( 'image_sizes', $data );
		$this->assertArrayNotHasKey( 'image_size_threshold', $data );
		$this->assertArrayNotHasKey( 'image_strip_meta', $data );
		$this->assertArrayNotHasKey( 'image_max_bit_depth', $data );
		$this->assertArrayNotHasKey( 'generate_animated_image_subsizes', $data );
	}

	/**
	 * @ticket 64804
	 * @ticket 65656
	 *
	 * @covers WP_REST_Server::get_index
	 */
	public function test_get_index_should_honor_media_processing_filters(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		add_filter( 'wp_client_side_media_processing_enabled', '__return_true' );
		add_filter( 'image_strip_meta', '__return_false' );
		add_filter(
			'image_max_bit_depth',
			static fn ( int $max_depth ) => min( 8, $max_depth )
		);
		add_filter( 'wp_generate_animated_image_subsizes', '__return_false' );

		$server  = new WP_REST_Server();
		$request = new WP_REST_Request( 'GET', '/' );
		$index   = $server->dispatch( $request );
		$data    = $index->get_data();

		$this->assertFalse( $data['image_strip_meta'] );
		$this->assertSame( 8, $data['image_max_bit_depth'] );
		$this->assertFalse( $data['generate_animated_image_subsizes'] );
	}

	/**
	 * @ticket 57902
	 *
	 * @covers WP_REST_Server::get_index
	 */
	public function test_get_index_fields_name() {
		$server = new WP_REST_Server();

		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_param( '_fields', 'name' );
		$index = $server->dispatch( $request );
		$index = rest_filter_response_fields( $index, $server, $request );
		$data  = $index->get_data();
		$links = $index->get_links();

		$this->assertArrayHasKey( 'name', $data );
		$this->assertArrayNotHasKey( 'help', $links );
	}

	/**
	 * @ticket 57902
	 *
	 * @covers WP_REST_Server::get_index
	 *
	 * @dataProvider data_get_index_should_return_help_and_not_name
	 *
	 * @param string $field The field to add to the request.
	 */
	public function test_get_index_should_return_help_and_not_name( $field ) {
		$server = new WP_REST_Server();

		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_param( '_fields', $field );
		$index = $server->dispatch( $request );
		$index = rest_filter_response_fields( $index, $server, $request );
		$data  = $index->get_data();
		$links = $index->get_links();

		$this->assertArrayNotHasKey( 'name', $data );
		$this->assertArrayHasKey( 'help', $links );
	}

	/**
	 * Data provider.
	 *
	 * @throws Exception
	 *
	 * @return array
	 */
	public static function data_get_index_should_return_help_and_not_name() {
		return self::text_array_to_dataprovider( array( '_links', '_embedded' ) );
	}

	/**
	 * @ticket 50152
	 */
	public function test_index_includes_link_to_active_theme_if_authenticated() {
		$server = new WP_REST_Server();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'GET', '/' );
		$index   = $server->dispatch( $request );

		$this->assertArrayHasKey( 'https://api.w.org/active-theme', $index->get_links() );
	}

	/**
	 * @ticket 52321
	 * @ticket 59935
	 *
	 * @covers WP_REST_Server::get_index
	 */
	public function test_get_index_should_include_site_icon() {
		update_option( 'site_icon', self::$icon_id );

		$server  = new WP_REST_Server();
		$request = new WP_REST_Request( 'GET', '/' );
		$index   = $server->dispatch( $request );
		$data    = $index->get_data();

		$this->assertArrayHasKey( 'site_logo', $data, 'The "site_logo" field is missing in the response.' );
		$this->assertArrayHasKey( 'site_icon', $data, 'The "site_icon" field is missing in the response.' );
		$this->assertArrayHasKey( 'site_icon_url', $data, 'The "site_icon_url" field is missing in the response.' );
		$this->assertSame( self::$icon_id, $data['site_icon'], 'The response "site_icon" ID does not match.' );
		$this->assertStringContainsString( 'test-image-large', $data['site_icon_url'], 'The "site_icon_url" should contain the expected image.' );
	}
	/**
	 * @ticket 52321
	 * @ticket 59935
	 *
	 * @covers WP_REST_Server::get_index
	 */
	public function test_get_index_should_not_include_site_icon() {
		$server  = new WP_REST_Server();
		$request = new WP_REST_Request( 'GET', '/' );
		$index   = $server->dispatch( $request );
		$data    = $index->get_data();

		$this->assertArrayHasKey( 'site_logo', $data, 'The "site_logo" field is missing in the response.' );
		$this->assertArrayHasKey( 'site_icon', $data, 'The "site_icon" field is missing in the response.' );
		$this->assertArrayHasKey( 'site_icon_url', $data, 'The "site_icon_url" field is missing in the response.' );
		$this->assertSame( 0, $data['site_icon'], 'Response "site_icon" should be 0.' );
		$this->assertSame( '', $data['site_icon_url'], 'Response "site_icon_url" should be an empty string.' );
	}

	/**
	 * Test that the "get_index" method returns the expected site_icon*
	 * and site_logo fields based on the specified request parameters.
	 *
	 * @ticket 59935
	 *
	 * @covers WP_REST_Server::get_index
	 *
	 * @dataProvider data_get_index_should_return_site_icon_and_site_logo_fields
	 *
	 * @param string $fields            List of fields to use in the request.
	 * @param array  $expected_fields   Expected fields.
	 * @param array  $unexpected_fields Optional. Fields that should not be in the results. Default array().
	 * @param bool   $is_embed          Optional. Whether to use the "_embed" request parameter. Default false.
	 */
	public function test_get_index_should_return_site_icon_and_site_logo_fields( $fields, $expected_fields, $unexpected_fields = array(), $is_embed = false ) {
		$server  = new WP_REST_Server();
		$request = new WP_REST_Request( 'GET', '/', array() );
		$request->set_param( '_fields', $fields );
		if ( $is_embed ) {
			$request->set_param( '_embed', true );
		}

		$response = $server->get_index( $request )->get_data();

		foreach ( $expected_fields as $expected_field ) {
			$this->assertArrayHasKey( $expected_field, $response, "Expected \"{$expected_field}\" field is missing in the response." );
		}

		foreach ( $unexpected_fields as $unexpected_field ) {
			$this->assertArrayNotHasKey( $unexpected_field, $response, "Response must not contain the \"{$unexpected_field}\" field." );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_get_index_should_return_site_icon_and_site_logo_fields() {
		return array(
			'no site_logo or site_icon fields'   => array(
				'fields'            => 'name',
				'expected_fields'   => array(),
				'unexpected_fields' => array( 'site_logo', 'site_icon', 'site_icon_url' ),
			),
			'_links request parameter'           => array(
				'fields'          => '_links',
				'expected_fields' => array( 'site_logo', 'site_icon', 'site_icon_url' ),
			),
			'_embed request parameter'           => array(
				'field'             => '_embed',
				'expected_fields'   => array( 'site_logo', 'site_icon', 'site_icon_url' ),
				'unexpected_fields' => array(),
				'is_embed'          => true,
			),
			'site_logo field'                    => array(
				'fields'            => 'site_logo',
				'expected_fields'   => array( 'site_logo' ),
				'unexpected_fields' => array( 'site_icon', 'site_icon_url' ),
			),
			'site_icon field'                    => array(
				'fields'            => 'site_icon',
				'expected_fields'   => array( 'site_icon', 'site_icon_url' ),
				'unexpected_fields' => array( 'site_logo' ),
			),
			'site_icon_url field'                => array(
				'fields'            => 'site_icon_url',
				'expected_fields'   => array( 'site_icon', 'site_icon_url' ),
				'unexpected_fields' => array( 'site_logo' ),
			),
			'site_icon and site_icon_url field'  => array(
				'fields'            => 'site_icon_url',
				'expected_fields'   => array( 'site_icon', 'site_icon_url' ),
				'unexpected_fields' => array( 'site_logo' ),
			),
			'site_logo and site_icon fields'     => array(
				'fields'          => 'site_logo,site_icon',
				'expected_fields' => array( 'site_logo', 'site_icon', 'site_icon_url' ),
			),
			'site_logo and site_icon_url fields' => array(
				'fields'          => 'site_logo,site_icon_url',
				'expected_fields' => array( 'site_logo', 'site_icon', 'site_icon_url' ),
			),
			'site_logo, site_icon, and site_icon_url fields' => array(
				'fields'          => 'site_logo,site_icon,site_icon_url',
				'expected_fields' => array( 'site_logo', 'site_icon', 'site_icon_url' ),
			),
		);
	}

	public function test_get_namespace_index() {
		$server = new WP_REST_Server();
		$server->register_route(
			'test/example',
			'/test/example/some-route',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_true',
				),
				array(
					'methods'  => WP_REST_Server::DELETABLE,
					'callback' => '__return_true',
				),
			)
		);
		$server->register_route(
			'test/another',
			'/test/another/route',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_false',
				),
			)
		);

		$request = new WP_REST_Request();
		$request->set_param( 'namespace', 'test/example' );
		$index = rest_ensure_response( $server->get_namespace_index( $request ) );
		$data  = $index->get_data();

		// Check top-level.
		$this->assertSame( 'test/example', $data['namespace'] );
		$this->assertArrayHasKey( 'routes', $data );

		// Check we have the route we expect...
		$this->assertArrayHasKey( '/test/example/some-route', $data['routes'] );

		// ...and none we don't.
		$this->assertArrayNotHasKey( '/test/another/route', $data['routes'] );
	}

	public function test_get_namespaces() {
		$server = new WP_REST_Server();
		$server->register_route(
			'test/example',
			'/test/example/some-route',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_true',
				),
			)
		);
		$server->register_route(
			'test/another',
			'/test/another/route',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_false',
				),
			)
		);

		$namespaces = $server->get_namespaces();
		$this->assertContains( 'test/example', $namespaces );
		$this->assertContains( 'test/another', $namespaces );
	}

	/**
	 * @ticket 49147
	 */
	public function test_get_data_for_non_variable_route_includes_links() {
		$expected = array(
			'self' => array(
				array( 'href' => rest_url( 'wp/v2/posts' ) ),
			),
		);

		$actual = rest_get_server()->get_data_for_route(
			'/wp/v2/posts',
			array(
				array(
					'methods'       => array( 'OPTIONS' => 1 ),
					'show_in_index' => true,
				),
			)
		);

		$this->assertSame( $expected, $actual['_links'] );
	}

	public function test_x_robot_tag_header_on_requests() {
		$request = new WP_REST_Request( 'GET', '/', array() );

		$result  = rest_get_server()->serve_request( '/' );
		$headers = rest_get_server()->sent_headers;

		$this->assertSame( 'noindex', $headers['X-Robots-Tag'] );
	}

	/**
	 * @ticket 38446
	 * @expectedDeprecated rest_enabled
	 */
	public function test_rest_enable_filter_is_deprecated() {
		add_filter( 'rest_enabled', '__return_false' );
		rest_get_server()->serve_request( '/' );
		remove_filter( 'rest_enabled', '__return_false' );

		$result = json_decode( rest_get_server()->sent_body );

		$this->assertObjectNotHasProperty( 'code', $result );
	}

	public function test_link_header_on_requests() {
		$api_root = get_rest_url();

		$request = new WP_REST_Request( 'GET', '/', array() );

		$result  = rest_get_server()->serve_request( '/' );
		$headers = rest_get_server()->sent_headers;

		$this->assertSame( '<' . sanitize_url( $api_root ) . '>; rel="https://api.w.org/"', $headers['Link'] );
	}

	public function test_nocache_headers_on_authenticated_requests() {
		$editor  = self::factory()->user->create( array( 'role' => 'editor' ) );
		$request = new WP_REST_Request( 'GET', '/', array() );
		wp_set_current_user( $editor );

		$result  = rest_get_server()->serve_request( '/' );
		$headers = rest_get_server()->sent_headers;

		foreach ( wp_get_nocache_headers() as $header => $value ) {
			if ( empty( $value ) ) {
				continue;
			}

			$this->assertArrayHasKey( $header, $headers, sprintf( 'Header %s is not present in the response.', $header ) );
			$this->assertSame( $value, $headers[ $header ] );
		}

		// Last-Modified should be unset as per #WP23021.
		$this->assertArrayNotHasKey( 'Last-Modified', $headers, 'Last-Modified should not be sent.' );
	}

	public function test_no_nocache_headers_on_unauthenticated_requests() {
		$editor  = self::factory()->user->create( array( 'role' => 'editor' ) );
		$request = new WP_REST_Request( 'GET', '/', array() );

		$result  = rest_get_server()->serve_request( '/' );
		$headers = rest_get_server()->sent_headers;

		foreach ( wp_get_nocache_headers() as $header => $value ) {
			$this->assertFalse( isset( $headers[ $header ] ) && $headers[ $header ] === $value, sprintf( 'Header %s is set to nocache.', $header ) );
		}
	}

	/**
	 * Tests that no-cache headers are sent for a client error response to a request whose method was overridden.
	 *
	 * @covers WP_REST_Server::serve_request
	 *
	 * @dataProvider data_nocache_headers_on_method_overridden_requests
	 *
	 * @param int<100, 599> $status         Response status code.
	 * @param bool          $expect_nocache Whether no-cache headers are expected.
	 */
	public function test_nocache_headers_on_method_overridden_requests( int $status, bool $expect_nocache ): void {
		$server = rest_get_server();
		$this->assertInstanceOf( Spy_REST_Server::class, $server );

		$server->register_route(
			'test',
			'/test/status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static function () use ( $status ) {
						return new WP_REST_Response( null, $status );
					},
					'permission_callback' => '__return_true',
				),
			)
		);

		$_SERVER['REQUEST_METHOD']              = 'POST';
		$_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] = 'GET';

		$server->serve_request( '/test/status' );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		unset( $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] );

		$this->assertSame( $status, $server->status, 'The response status is not the one returned by the callback.' );

		$headers = $server->sent_headers;
		$this->assertIsArray( $headers );

		foreach ( wp_get_nocache_headers() as $header => $value ) {
			if ( empty( $value ) ) {
				continue;
			}

			$this->assertSame(
				$expect_nocache,
				isset( $headers[ $header ] ) && $headers[ $header ] === $value,
				sprintf( 'Header %s is not as expected.', $header )
			);
		}
	}

	/**
	 * Data provider for {@see self::test_nocache_headers_on_method_overridden_requests()}.
	 *
	 * @return array<non-falsy-string, array{ 0: int<100, 599>, 1: bool }>
	 */
	public static function data_nocache_headers_on_method_overridden_requests(): array {
		return array(
			'200 OK'                    => array( 200, false ),
			'302 Found'                 => array( 302, false ),
			'400 Bad Request'           => array( 400, true ),
			'404 Not Found'             => array( 404, true ),
			'499 unassigned client'     => array( 499, true ),
			'500 Internal Server Error' => array( 500, false ),
		);
	}

	public function test_serve_request_url_params_are_unslashed() {

		rest_get_server()->register_route(
			'test',
			'/test/(?P<data>.*)',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_false',
					'args'     => array(
						'data' => array(),
					),
				),
			)
		);

		$result     = rest_get_server()->serve_request( '/test/data\\with\\slashes' );
		$url_params = rest_get_server()->last_request->get_url_params();
		$this->assertSame( 'data\\with\\slashes', $url_params['data'] );
	}

	public function test_serve_request_query_params_are_unslashed() {

		rest_get_server()->register_route(
			'test',
			'/test',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_false',
					'args'     => array(
						'data' => array(),
					),
				),
			)
		);

		// WordPress internally will slash the superglobals on bootstrap.
		$_GET = wp_slash(
			array(
				'data' => 'data\\with\\slashes',
			)
		);

		$result       = rest_get_server()->serve_request( '/test' );
		$query_params = rest_get_server()->last_request->get_query_params();
		$this->assertSame( 'data\\with\\slashes', $query_params['data'] );
	}

	public function test_serve_request_body_params_are_unslashed() {

		rest_get_server()->register_route(
			'test',
			'/test',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_false',
					'args'     => array(
						'data' => array(),
					),
				),
			)
		);

		// WordPress internally will slash the superglobals on bootstrap.
		$_POST = wp_slash(
			array(
				'data' => 'data\\with\\slashes',
			)
		);

		$result = rest_get_server()->serve_request( '/test/data' );

		$body_params = rest_get_server()->last_request->get_body_params();
		$this->assertSame( 'data\\with\\slashes', $body_params['data'] );
	}

	public function test_serve_request_json_params_are_unslashed() {

		rest_get_server()->register_route(
			'test',
			'/test',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_false',
					'args'     => array(
						'data' => array(),
					),
				),
			)
		);

		$_SERVER['HTTP_CONTENT_TYPE']  = 'application/json';
		$GLOBALS['HTTP_RAW_POST_DATA'] = json_encode(
			array(
				'data' => 'data\\with\\slashes',
			)
		);

		$result      = rest_get_server()->serve_request( '/test' );
		$json_params = rest_get_server()->last_request->get_json_params();
		$this->assertSame( 'data\\with\\slashes', $json_params['data'] );
	}

	public function test_serve_request_file_params_are_unslashed() {

		rest_get_server()->register_route(
			'test',
			'/test',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_false',
					'args'     => array(
						'data' => array(),
					),
				),
			)
		);

		// WordPress internally will slash the superglobals on bootstrap.
		$_FILES = array(
			'data' => array(
				'name' => 'data\\with\\slashes',
			),
		);

		$result      = rest_get_server()->serve_request( '/test/data\\with\\slashes' );
		$file_params = rest_get_server()->last_request->get_file_params();
		$this->assertSame( 'data\\with\\slashes', $file_params['data']['name'] );
	}

	public function test_serve_request_headers_are_unslashed() {

		rest_get_server()->register_route(
			'test',
			'/test',
			array(
				array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => '__return_false',
					'args'     => array(
						'data' => array(),
					),
				),
			)
		);

		// WordPress internally will slash the superglobals on bootstrap.
		$_SERVER['HTTP_X_MY_HEADER'] = wp_slash( 'data\\with\\slashes' );

		$result = rest_get_server()->serve_request( '/test/data\\with\\slashes' );
		$this->assertSame( 'data\\with\\slashes', rest_get_server()->last_request->get_header( 'x_my_header' ) );
	}

	/**
	 * Refreshed nonce should not be present in header when an invalid nonce is passed for logged in user.
	 *
	 * @ticket 35662
	 */
	public function test_rest_send_refreshed_nonce_invalid_nonce() {
		$this->helper_setup_user_for_rest_send_refreshed_nonce_tests();

		$_REQUEST['_wpnonce'] = 'random invalid nonce';

		$headers = $this->helper_make_request_and_return_headers_for_rest_send_refreshed_nonce_tests();

		$this->assertArrayNotHasKey( 'X-WP-Nonce', $headers );
	}

	/**
	 * Helper to setup a users and auth cookie global for the
	 * rest_send_refreshed_nonce related tests.
	 */
	protected function helper_setup_user_for_rest_send_refreshed_nonce_tests() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );

		global $wp_rest_auth_cookie;

		$wp_rest_auth_cookie = true;
	}

	/**
	 * Helper to make the request and get the headers for the
	 * rest_send_refreshed_nonce related tests.
	 *
	 * @return array
	 */
	protected function helper_make_request_and_return_headers_for_rest_send_refreshed_nonce_tests() {
		$request = new WP_REST_Request( 'GET', '/', array() );
		$result  = rest_get_server()->serve_request( '/' );

		return rest_get_server()->sent_headers;
	}

	/**
	 * Refreshed nonce should be present in header when a valid nonce is
	 * passed for logged in/anonymous user and not present when nonce is not
	 * passed.
	 *
	 * @ticket 35662
	 *
	 * @dataProvider data_rest_send_refreshed_nonce
	 *
	 * @param bool $has_logged_in_user Will there be a logged in user for this test.
	 * @param bool $has_nonce          Are we passing the nonce.
	 */
	public function test_rest_send_refreshed_nonce( $has_logged_in_user, $has_nonce ) {
		if ( true === $has_logged_in_user ) {
			$this->helper_setup_user_for_rest_send_refreshed_nonce_tests();
		}

		if ( $has_nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'wp_rest' );
		}

		$headers = $this->helper_make_request_and_return_headers_for_rest_send_refreshed_nonce_tests();

		if ( $has_nonce ) {
			$this->assertArrayHasKey( 'X-WP-Nonce', $headers );
		} else {
			$this->assertArrayNotHasKey( 'X-WP-Nonce', $headers );
		}
	}

	/**
	 * @return array {
	 *     @type array {
	 *         @type bool $has_logged_in_user Are we registering a user for the test.
	 *         @type bool $has_nonce          Is the nonce passed.
	 *     }
	 * }
	 */
	public static function data_rest_send_refreshed_nonce() {
		return array(
			array( true, true ),
			array( true, false ),
			array( false, true ),
			array( false, false ),
		);
	}

	/**
	 * Make sure that a sanitization that transforms the argument type will not
	 * cause the validation to fail.
	 *
	 * @ticket 37192
	 */
	public function test_rest_validate_before_sanitization() {
		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
				'args'                => array(
					'someinteger' => array(
						'validate_callback' => array( $this, '_validate_as_integer_123' ),
						'sanitize_callback' => 'absint',
					),
					'somestring'  => array(
						'validate_callback' => array( $this, '_validate_as_string_foo' ),
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		$request = new WP_REST_Request( 'GET', '/test-ns/test' );
		$request->set_query_params(
			array(
				'someinteger' => 123,
				'somestring'  => 'foo',
			)
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
	}

	public function _validate_as_integer_123( $value, $request, $key ) {
		if ( ! is_int( $value ) ) {
			return new WP_Error( 'some-error', 'This is not valid!' );
		}

		return true;
	}

	public function _validate_as_string_foo( $value, $request, $key ) {
		if ( ! is_string( $value ) ) {
			return new WP_Error( 'some-error', 'This is not valid!' );
		}

		return true;
	}

	/**
	 * @ticket 43691
	 */
	public function test_does_not_echo_body_for_null_responses() {
		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => static function () {
					return new WP_REST_Response();
				},
				'permission_callback' => '__return_true',
			)
		);

		$result = rest_get_server()->serve_request( '/test-ns/test' );

		$this->assertNull( $result );
		$this->assertSame( '', rest_get_server()->sent_body );
	}

	/**
	 * @ticket 43691
	 */
	public function test_does_not_echo_body_for_responses_with_204_status() {
		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => static function () {
					return new WP_REST_Response( 'data', 204 );
				},
				'permission_callback' => '__return_true',
			)
		);

		$result = rest_get_server()->serve_request( '/test-ns/test' );

		$this->assertNull( $result );
		$this->assertSame( '', rest_get_server()->sent_body );
	}

	/**
	 * @ticket 47077
	 */
	public function test_http_authorization_header_substitution() {
		$headers        = array( 'HTTP_AUTHORIZATION' => 'foo' );
		$parsed_headers = rest_get_server()->get_headers( $headers );

		$this->assertSame(
			array( 'AUTHORIZATION' => 'foo' ),
			$parsed_headers
		);
	}

	/**
	 * @ticket 47077
	 */
	public function test_redirect_http_authorization_header_substitution() {
		$headers        = array( 'REDIRECT_HTTP_AUTHORIZATION' => 'foo' );
		$parsed_headers = rest_get_server()->get_headers( $headers );

		$this->assertSame(
			array( 'AUTHORIZATION' => 'foo' ),
			$parsed_headers
		);
	}

	/**
	 * @ticket 47077
	 */
	public function test_redirect_http_authorization_with_http_authorization_header_substitution() {
		$headers        = array(
			'HTTP_AUTHORIZATION'          => 'foo',
			'REDIRECT_HTTP_AUTHORIZATION' => 'bar',
		);
		$parsed_headers = rest_get_server()->get_headers( $headers );

		$this->assertSame(
			array( 'AUTHORIZATION' => 'foo' ),
			$parsed_headers
		);
	}

	/**
	 * @ticket 47077
	 */
	public function test_redirect_http_authorization_with_empty_http_authorization_header_substitution() {
		$headers        = array(
			'HTTP_AUTHORIZATION'          => '',
			'REDIRECT_HTTP_AUTHORIZATION' => 'bar',
		);
		$parsed_headers = rest_get_server()->get_headers( $headers );

		$this->assertSame(
			array( 'AUTHORIZATION' => 'bar' ),
			$parsed_headers
		);
	}

	/**
	 * @ticket 48530
	 */
	public function test_get_routes_respects_namespace_parameter() {
		$routes = rest_get_server()->get_routes( 'oembed/1.0' );

		$this->assertNotEmpty( $routes );

		foreach ( $routes as $route => $handlers ) {
			$this->assertStringStartsWith( '/oembed/1.0', $route );
		}
	}

	/**
	 * @ticket 48530
	 */
	public function test_get_routes_no_namespace_overriding() {
		register_rest_route(
			'test-ns',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => static function () {
					return new WP_REST_Response( 'data', 204 );
				},
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => static function () {
					return new WP_REST_Response( 'data', 204 );
				},
				'permission_callback' => '__return_true',
			)
		);

		$request  = new WP_REST_Request( 'GET', '/test-ns/v1/test' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 204, $response->get_status(), '/test-ns/v1/test' );
	}

	/**
	 * @ticket 50244
	 */
	public function test_no_route() {
		$mock_hook = new MockAction();
		add_filter( 'rest_request_after_callbacks', array( $mock_hook, 'filter' ) );

		$response = rest_do_request( '/test-ns/v1/test' );
		$this->assertErrorResponse( 'rest_no_route', $response, 404 );

		// Verify that the no route error was not filtered.
		$this->assertCount( 0, $mock_hook->get_events() );
	}

	/**
	 * @ticket 50244
	 */
	public function test_invalid_handler() {
		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'callback'            => 'invalid_callback',
				'permission_callback' => '__return_true',
			)
		);

		$mock_hook = new MockAction();
		add_filter( 'rest_request_after_callbacks', array( $mock_hook, 'filter' ) );

		$response = rest_do_request( '/test-ns/v1/test' );
		$this->assertErrorResponse( 'rest_invalid_handler', $response, 500 );

		// Verify that the invalid handler error was filtered.
		$events = $mock_hook->get_events();
		$this->assertCount( 1, $events );
		$this->assertWPError( $events[0]['args'][0] );
		$this->assertSame( 'rest_invalid_handler', $events[0]['args'][0]->get_error_code() );
	}

	/**
	 * @ticket 50244
	 */
	public function test_callbacks_are_not_executed_if_request_validation_fails() {
		$callback = $this->createPartialMock( 'Mock_Invokable', array( '__invoke' ) );
		$callback->expects( self::never() )->method( '__invoke' );
		$permission_callback = $this->createPartialMock( 'Mock_Invokable', array( '__invoke' ) );
		$permission_callback->expects( self::never() )->method( '__invoke' );

		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'callback'            => $callback,
				'permission_callback' => $permission_callback,
				'args'                => array(
					'test' => array(
						'validate_callback' => '__return_false',
					),
				),
			)
		);

		$request = new WP_REST_Request( 'GET', '/test-ns/v1/test' );
		$request->set_query_params( array( 'test' => 'world' ) );
		$response = rest_do_request( $request );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	/**
	 * @ticket 50244
	 */
	public function test_filters_are_executed_if_request_validation_fails() {
		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'callback'            => '__return_empty_array',
				'permission_callback' => '__return_true',
				'args'                => array(
					'test' => array(
						'validate_callback' => '__return_false',
					),
				),
			)
		);

		$mock_hook = new MockAction();
		add_filter( 'rest_request_after_callbacks', array( $mock_hook, 'filter' ) );

		$request = new WP_REST_Request( 'GET', '/test-ns/v1/test' );
		$request->set_query_params( array( 'test' => 'world' ) );
		$response = rest_do_request( $request );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );

		// Verify that the invalid param error was filtered.
		$events = $mock_hook->get_events();
		$this->assertCount( 1, $events );
		$this->assertWPError( $events[0]['args'][0] );
		$this->assertSame( 'rest_invalid_param', $events[0]['args'][0]->get_error_code() );
	}

	/**
	 * @ticket       50244
	 * @dataProvider data_batch_v1_opt_in
	 */
	public function test_batch_v1_opt_in( $allow_batch, $allowed ) {
		$args = array(
			'methods'             => 'POST',
			'callback'            => static function () {
				return new WP_REST_Response( 'data' );
			},
			'permission_callback' => '__return_true',
		);

		if ( null !== $allow_batch ) {
			$args['allow_batch'] = $allow_batch;
		}

		register_rest_route(
			'test-ns/v1',
			'/test',
			$args
		);

		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params(
			array(
				'requests' => array(
					array(
						'path' => '/test-ns/v1/test',
					),
				),
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 207, $response->get_status() );

		if ( $allowed ) {
			$this->assertSame( 'data', $response->get_data()['responses'][0]['body'] );
		} else {
			$this->assertSame( 'rest_batch_not_allowed', $response->get_data()['responses'][0]['body']['code'] );
		}
	}

	public static function data_batch_v1_opt_in() {
		return array(
			'missing'             => array( null, false ),
			'invalid type'        => array( true, false ),
			'invalid type string' => array( 'v1', false ),
			'wrong version'       => array( array( 'version1' => true ), false ),
			'false version'       => array( array( 'v1' => false ), false ),
			'valid'               => array( array( 'v1' => true ), true ),
		);
	}

	/**
	 * @ticket 50244
	 */
	public function test_batch_v1_pre_validation() {
		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( $request ) {
					$project = $request['project'];
					update_option( 'test_project', $project );

					return new WP_REST_Response( $project );
				},
				'permission_callback' => '__return_true',
				'allow_batch'         => array( 'v1' => true ),
				'args'                => array(
					'project' => array(
						'type' => 'string',
						'enum' => array( 'gutenberg', 'WordPress' ),
					),
				),
			)
		);

		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params(
			array(
				'validation' => 'require-all-validate',
				'requests'   => array(
					array(
						'path' => '/test-ns/v1/test',
						'body' => array(
							'project' => 'gutenberg',
						),
					),
					array(
						'path' => '/test-ns/v1/test',
						'body' => array(
							'project' => 'buddypress',
						),
					),
				),
			)
		);

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 207, $response->get_status() );
		$this->assertArrayHasKey( 'failed', $data );
		$this->assertSame( 'validation', $data['failed'] );
		$this->assertCount( 2, $data['responses'] );
		$this->assertNull( $data['responses'][0] );
		$this->assertSame( 400, $data['responses'][1]['status'] );
		$this->assertFalse( get_option( 'test_project' ) );
	}

	/**
	 * @ticket 50244
	 */
	public function test_batch_v1_pre_validation_all_successful() {
		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( $request ) {
					return new WP_REST_Response( $request['project'] );
				},
				'permission_callback' => '__return_true',
				'allow_batch'         => array( 'v1' => true ),
				'args'                => array(
					'project' => array(
						'type' => 'string',
						'enum' => array( 'gutenberg', 'WordPress' ),
					),
				),
			)
		);

		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params(
			array(
				'validation' => 'require-all-validate',
				'requests'   => array(
					array(
						'path' => '/test-ns/v1/test',
						'body' => array(
							'project' => 'gutenberg',
						),
					),
					array(
						'path' => '/test-ns/v1/test',
						'body' => array(
							'project' => 'WordPress',
						),
					),
				),
			)
		);

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 207, $response->get_status() );
		$this->assertArrayNotHasKey( 'failed', $data );
		$this->assertCount( 2, $data['responses'] );
		$this->assertSame( 'gutenberg', $data['responses'][0]['body'] );
		$this->assertSame( 'WordPress', $data['responses'][1]['body'] );
	}

	/**
	 * @ticket 50244
	 */
	public function test_batch_v1() {
		register_rest_route(
			'test-ns/v1',
			'/test/(?P<id>[\d+])',
			array(
				'methods'             => array( 'POST', 'DELETE' ),
				'callback'            => function ( WP_REST_Request $request ) {
					$this->assertSame( 'DELETE', $request->get_method() );
					$this->assertSame( '/test-ns/v1/test/5', $request->get_route() );
					$this->assertSame( array( 'id' => '5' ), $request->get_url_params() );
					$this->assertSame( array( 'query' => 'param' ), $request->get_query_params() );
					$this->assertSame( array( 'project' => 'gutenberg' ), $request->get_body_params() );
					$this->assertSame( array( 'my_header' => array( 'my-value' ) ), $request->get_headers() );

					return new WP_REST_Response( 'test' );
				},
				'permission_callback' => '__return_true',
				'allow_batch'         => array( 'v1' => true ),
			)
		);

		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params(
			array(
				'requests' => array(
					array(
						'method'  => 'DELETE',
						'path'    => '/test-ns/v1/test/5?query=param',
						'headers' => array(
							'My-Header' => 'my-value',
						),
						'body'    => array(
							'project' => 'gutenberg',
						),
					),
				),
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 207, $response->get_status() );
		$this->assertSame( 'test', $response->get_data()['responses'][0]['body'] );
	}

	/**
	 * @ticket 50244
	 */
	public function test_batch_v1_partial_error() {
		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( $request ) {
					$project = $request['project'];
					update_option( 'test_project', $project );

					return new WP_REST_Response( $project );
				},
				'permission_callback' => '__return_true',
				'allow_batch'         => array( 'v1' => true ),
				'args'                => array(
					'project' => array(
						'type' => 'string',
						'enum' => array( 'gutenberg', 'WordPress' ),
					),
				),
			)
		);

		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params(
			array(
				'requests' => array(
					array(
						'path' => '/test-ns/v1/test',
						'body' => array(
							'project' => 'gutenberg',
						),
					),
					array(
						'path' => '/test-ns/v1/test',
						'body' => array(
							'project' => 'buddypress',
						),
					),
				),
			)
		);

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 207, $response->get_status() );
		$this->assertArrayNotHasKey( 'failed', $data );
		$this->assertCount( 2, $data['responses'] );
		$this->assertSame( 'gutenberg', $data['responses'][0]['body'] );
		$this->assertSame( 400, $data['responses'][1]['status'] );
		$this->assertSame( 'gutenberg', get_option( 'test_project' ) );
	}


	/**
	 * @ticket 50244
	 */
	public function test_batch_v1_max_requests() {
		add_filter(
			'rest_get_max_batch_size',
			static function () {
				return 5;
			}
		);

		$GLOBALS['wp_rest_server'] = null;
		add_filter( 'wp_rest_server_class', array( $this, 'filter_wp_rest_server_class' ) );
		$GLOBALS['wp_rest_server'] = rest_get_server();

		register_rest_route(
			'test-ns/v1',
			'/test/(?P<id>[\d+])',
			array(
				'methods'             => array( 'POST', 'DELETE' ),
				'callback'            => static function ( WP_REST_Request $request ) {
					return new WP_REST_Response( 'test' );
				},
				'permission_callback' => '__return_true',
				'allow_batch'         => array( 'v1' => true ),
			)
		);

		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params(
			array(
				'requests' => array_fill( 0, 6, array( 'path' => '/test-ns/v1/test/5' ) ),
			)
		);

		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * @ticket 63502
	 */
	public function test_batch_request_with_malformed_url() {
		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body_params(
			array(
				'requests' => array(
					array(
						'method' => 'POST',
						'path'   => 'http://user@:80',
					),
				),
			)
		);

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data()['responses'][0]['body'] ?? null;

		$this->assertIsArray( $data );
		$this->assertSame( 'parse_path_failed', $data['code'] );
	}

	/**
	 * @ticket 51020
	 */
	public function test_get_data_for_route_includes_permitted_schema_keywords() {
		$keywords = array(
			'title'                => 'Hi',
			'description'          => 'World',
			'type'                 => 'string',
			'default'              => 0,
			'format'               => 'uri',
			'enum'                 => array( 'https://example.org' ),
			'items'                => array( 'type' => 'string' ),
			'properties'           => array( 'a' => array( 'type' => 'string' ) ),
			'additionalProperties' => false,
			'patternProperties'    => array( '\d' => array( 'type' => 'string' ) ),
			'minProperties'        => 1,
			'maxProperties'        => 5,
			'minimum'              => 1,
			'maximum'              => 5,
			'exclusiveMinimum'     => true,
			'exclusiveMaximum'     => false,
			'multipleOf'           => 2,
			'minLength'            => 1,
			'maxLength'            => 5,
			'pattern'              => '\d',
			'minItems'             => 1,
			'maxItems'             => 5,
			'uniqueItems'          => true,
			'anyOf'                => array(
				array( 'type' => 'string' ),
				array( 'type' => 'integer' ),
			),
			'oneOf'                => array(
				array( 'type' => 'string' ),
				array( 'type' => 'integer' ),
			),
		);

		$param            = $keywords;
		$param['invalid'] = true;

		$expected             = $keywords;
		$expected['required'] = false;

		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => static function () {
					return new WP_REST_Response( 'test' );
				},
				'permission_callback' => '__return_true',
				'args'                => array(
					'param' => $param,
				),
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'OPTIONS', '/test-ns/v1/test' ) );
		$args     = $response->get_data()['endpoints'][0]['args'];

		$this->assertSameSetsWithIndex( $expected, $args['param'] );
	}

	/**
	 * @ticket 64955
	 */
	public function test_get_data_for_route_includes_filtered_json_schema_keywords() {
		$filter = static function ( $keywords, $schema_profile ) {
			if ( 'rest-api' === $schema_profile ) {
				$keywords[] = 'xRestApiKeyword';
			}

			return $keywords;
		};

		add_filter( 'wp_json_schema_allowed_keywords', $filter, 10, 2 );

		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => static function () {
					return new WP_REST_Response( 'test' );
				},
				'permission_callback' => '__return_true',
				'args'                => array(
					'param' => array(
						'type'            => 'string',
						'xRestApiKeyword' => true,
						'invalid'         => true,
					),
				),
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'OPTIONS', '/test-ns/v1/test' ) );

		$args = $response->get_data()['endpoints'][0]['args'];

		$this->assertArrayHasKey( 'xRestApiKeyword', $args['param'] );
		$this->assertArrayNotHasKey( 'invalid', $args['param'] );
	}

	/**
	 * @ticket 53056
	 */
	public function test_json_encode_error_results_in_500_status_code() {
		register_rest_route(
			'test-ns/v1',
			'/test',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static function () {
						return new \WP_REST_Response( INF );
					},
					'permission_callback' => '__return_true',
					'args'                => array(),
				),
			)
		);
		rest_get_server()->serve_request( '/test-ns/v1/test' );
		$this->assertSame( 500, rest_get_server()->status );
	}

	/**
	 * @ticket 57752
	 */
	public function test_rest_exposed_cors_headers_filter_receives_request_object() {
		$mock_hook = new MockAction();
		add_filter( 'rest_exposed_cors_headers', array( $mock_hook, 'filter' ), 10, 2 );

		rest_get_server()->serve_request( '/test-exposed-cors-headers' );

		$this->assertCount( 1, $mock_hook->get_events() );
		$this->assertCount( 2, $mock_hook->get_events()[0]['args'] );
		$this->assertInstanceOf( 'WP_REST_Request', $mock_hook->get_events()[0]['args'][1] );
		$this->assertSame( '/test-exposed-cors-headers', $mock_hook->get_events()[0]['args'][1]->get_route() );
	}

	/**
	 * @ticket 57752
	 */
	public function test_rest_allowed_cors_headers_filter_receives_request_object() {
		$mock_hook = new MockAction();
		add_filter( 'rest_allowed_cors_headers', array( $mock_hook, 'filter' ), 10, 2 );

		rest_get_server()->serve_request( '/test-allowed-cors-headers' );

		$this->assertCount( 1, $mock_hook->get_events() );
		$this->assertCount( 2, $mock_hook->get_events()[0]['args'] );
		$this->assertInstanceOf( 'WP_REST_Request', $mock_hook->get_events()[0]['args'][1] );
		$this->assertSame( '/test-allowed-cors-headers', $mock_hook->get_events()[0]['args'][1]->get_route() );
	}

	/**
	 * @ticket 61739
	 */
	public function test_validates_request_when_building_target_hints() {
		register_rest_route(
			'test-ns/v1',
			'/test/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static function () {
						return new \WP_REST_Response();
					},
					'permission_callback' => '__return_true',
					'args'                => array(
						'id' => array(
							'type' => 'integer',
						),
					),
				),
			)
		);

		$response = new WP_REST_Response();
		$response->add_link( 'self', rest_url( 'test-ns/v1/test/garbage' ) );

		$links = rest_get_server()::get_response_links( $response );

		$this->assertArrayHasKey( 'self', $links );
		$this->assertArrayNotHasKey( 'targetHints', $links['self'][0] );
	}

	/**
	 * @ticket 61739
	 */
	public function test_sanitizes_request_when_building_target_hints() {
		$validated_param = null;
		register_rest_route(
			'test-ns/v1',
			'/test/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static function () {
						return new \WP_REST_Response();
					},
					'permission_callback' => function ( WP_REST_Request $request ) use ( &$validated_param ) {
						$validated_param = $request['id'];

						return true;
					},
					'args'                => array(
						'id' => array(
							'type' => 'integer',
						),
					),
				),
			)
		);

		$response = new WP_REST_Response();
		$response->add_link( 'self', rest_url( 'test-ns/v1/test/5' ) );

		$links = rest_get_server()::get_response_links( $response );

		$this->assertArrayHasKey( 'self', $links );
		$this->assertArrayHasKey( 'targetHints', $links['self'][0] );
		$this->assertIsInt( $validated_param );
	}

	/**
	 * @ticket 61739
	 */
	public function test_populates_target_hints_for_administrator() {
		wp_set_current_user( self::$admin_id );
		$response = rest_do_request( '/wp/v2/posts' );
		$post     = $response->get_data()[0];

		$link = $post['_links']['self'][0];
		$this->assertArrayHasKey( 'targetHints', $link );
		$this->assertArrayHasKey( 'allow', $link['targetHints'] );
		$this->assertSame( array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ), $link['targetHints']['allow'] );
	}

	/**
	 * @ticket 61739
	 */
	public function test_populates_target_hints_for_logged_out_user() {
		$response = rest_do_request( '/wp/v2/posts' );
		$post     = $response->get_data()[0];

		$link = $post['_links']['self'][0];
		$this->assertArrayHasKey( 'targetHints', $link );
		$this->assertArrayHasKey( 'allow', $link['targetHints'] );
		$this->assertSame( array( 'GET' ), $link['targetHints']['allow'] );
	}

	/**
	 * @ticket 61739
	 */
	public function test_does_not_error_on_invalid_urls() {
		$response = new WP_REST_Response();
		$response->add_link( 'self', 'this is not a real URL' );

		$links = rest_get_server()::get_response_links( $response );
		$this->assertArrayNotHasKey( 'targetHints', $links['self'][0] );
	}

	/**
	 * @ticket 61739
	 */
	public function test_does_not_error_on_bad_rest_api_routes() {
		$response = new WP_REST_Response();
		$response->add_link( 'self', rest_url( '/this/is/not/a/real/route' ) );

		$links = rest_get_server()::get_response_links( $response );
		$this->assertArrayNotHasKey( 'targetHints', $links['self'][0] );
	}

	/**
	 * @ticket 61739
	 */
	public function test_prefers_developer_defined_target_hints() {
		$response = new WP_REST_Response();
		$response->add_link(
			'self',
			'/wp/v2/posts/' . self::$post_id,
			array(
				'targetHints' => array(
					'allow' => array( 'GET', 'PUT' ),
				),
			)
		);

		$links = rest_get_server()::get_response_links( $response );
		$link  = $links['self'][0];
		$this->assertArrayHasKey( 'targetHints', $link );
		$this->assertArrayHasKey( 'allow', $link['targetHints'] );
		$this->assertSame( array( 'GET', 'PUT' ), $link['targetHints']['allow'] );
	}

	/**
	 * Registers a route for the data processing tests, and a route that its link embeds.
	 *
	 * @param mixed                $data            The response data.
	 * @param bool                 $with_link       Whether the response has an embeddable link.
	 * @param array<string, mixed> $handler_options Options for the route handler.
	 * @param array<string, mixed> $route_options   Options for the route.
	 */
	private function register_data_processing_route( $data, bool $with_link, array $handler_options = array(), array $route_options = array() ): void {
		rest_get_server()->register_route(
			'test-ns',
			'/test-ns/data-processing',
			array_merge(
				array(
					array_merge(
						array(
							'methods'             => 'GET',
							'callback'            => static function () use ( $data, $with_link ) {
								$response = new WP_REST_Response( $data );
								if ( $with_link ) {
									$response->add_link( 'alternate', rest_url( '/test-ns/embedded' ), array( 'embeddable' => true ) );
								}
								return $response;
							},
							'permission_callback' => '__return_true',
						),
						$handler_options
					),
				),
				$route_options
			)
		);

		rest_get_server()->register_route(
			'test-ns',
			'/test-ns/embedded',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return array( 'hello' => 'world' );
				},
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Data provider for test_resolve_data_processing().
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>|null, 2: array<string, bool>}>
	 */
	public static function data_resolve_data_processing(): array {
		$all_on  = array(
			'fields' => true,
			'embed'  => true,
			'links'  => true,
		);
		$all_off = array(
			'fields' => false,
			'embed'  => false,
			'links'  => false,
		);

		return array(
			'no setting'                          => array( array(), null, $all_on ),
			'empty route options'                 => array( array(), array(), $all_on ),
			'handler false'                       => array( array( 'data_processing' => false ), null, $all_off ),
			'route false'                         => array( array(), array( 'data_processing' => false ), $all_off ),
			'route false and handler true'        => array( array( 'data_processing' => true ), array( 'data_processing' => false ), $all_on ),
			'route false and handler fields'      => array(
				array( 'data_processing' => array( 'fields' => true ) ),
				array( 'data_processing' => false ),
				array(
					'fields' => true,
					'embed'  => false,
					'links'  => false,
				),
			),
			'handler fields false'                => array(
				array( 'data_processing' => array( 'fields' => false ) ),
				null,
				array(
					'fields' => false,
					'embed'  => true,
					'links'  => true,
				),
			),
			'handler links false turns off embed' => array(
				array( 'data_processing' => array( 'links' => false ) ),
				null,
				array(
					'fields' => true,
					'embed'  => false,
					'links'  => false,
				),
			),
			'handler embed true needs the links'  => array(
				array( 'data_processing' => array( 'embed' => true ) ),
				array( 'data_processing' => array( 'links' => false ) ),
				array(
					'fields' => true,
					'embed'  => false,
					'links'  => false,
				),
			),
			'route fields false and handler true' => array(
				array( 'data_processing' => array( 'fields' => true ) ),
				array( 'data_processing' => array( 'fields' => false ) ),
				$all_on,
			),
			'unknown keys are ignored'            => array( array( 'data_processing' => array( 'envelope' => false ) ), null, $all_on ),
			'other types are ignored'             => array( array( 'data_processing' => 'no' ), array( 'data_processing' => 0 ), $all_on ),
		);
	}

	/**
	 * @ticket 66372
	 * @dataProvider data_resolve_data_processing
	 *
	 * @param array<string, mixed>      $handler       The route handler.
	 * @param array<string, mixed>|null $route_options The route options.
	 * @param array<string, bool>       $expected      The expected settings.
	 */
	public function test_resolve_data_processing( array $handler, ?array $route_options, array $expected ): void {
		$this->assertSame( $expected, WP_REST_Server::resolve_data_processing( $handler, $route_options ), 'The settings should be resolved feature by feature.' );
	}

	/**
	 * Data provider for test_data_processing_false_serves_the_data_as_returned().
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function data_data_processing_false_serves_the_data_as_returned(): array {
		return array(
			'associative array' => array(
				array(
					'a' => 1,
					'b' => 2,
				),
				'{"a":1,"b":2}',
			),
			'list'              => array( array( array( 'b' => 2 ), 'c' ), '[{"b":2},"c"]' ),
			'empty array'       => array( array(), '[]' ),
			'empty object'      => array( new stdClass(), '{}' ),
			'object'            => array( (object) array( 'b' => 2 ), '{"b":2}' ),
			'string'            => array( 'value', '"value"' ),
			'integer'           => array( 5, '5' ),
		);
	}

	/**
	 * @ticket 66372
	 * @dataProvider data_data_processing_false_serves_the_data_as_returned
	 *
	 * @param mixed  $data     The response data.
	 * @param string $expected The expected response body.
	 */
	public function test_data_processing_false_serves_the_data_as_returned( $data, string $expected ): void {
		$this->register_data_processing_route( $data, true, array( 'data_processing' => false ) );

		$_GET['_fields'] = 'a';
		$_GET['_embed']  = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );

		$this->assertSame( $expected, rest_get_server()->sent_body, 'The data should be served as returned, without links or filtering.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_fields_are_filtered_and_links_embedded_by_default(): void {
		$this->register_data_processing_route(
			array(
				'a' => 1,
				'b' => 2,
			),
			true
		);

		$_GET['_fields'] = 'a';
		$_GET['_embed']  = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );
		$data = json_decode( rest_get_server()->sent_body, true );

		$this->assertSame( array( 'a', '_links', '_embedded' ), array_keys( $data ), 'The _fields parameter should filter the data, and the links should be added.' );
		$this->assertSame( array( array( 'hello' => 'world' ) ), $data['_embedded']['alternate'], 'The link should be embedded.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_data_processing_fields_false_leaves_the_data_unfiltered(): void {
		$this->register_data_processing_route(
			array(
				'a' => 1,
				'b' => 2,
			),
			true,
			array( 'data_processing' => array( 'fields' => false ) )
		);

		$_GET['_fields'] = 'a';
		$_GET['_embed']  = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );
		$data = json_decode( rest_get_server()->sent_body, true );

		$this->assertSame( array( 'a', 'b', '_links', '_embedded' ), array_keys( $data ), 'Only the _fields parameter should be ignored.' );
	}

	/**
	 * Data provider for test_data_processing_links_false_leaves_out_the_links().
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function data_data_processing_links_false_leaves_out_the_links(): array {
		return array(
			'associative array' => array( array( 'a' => 1 ), '{"a":1}' ),
			'list'              => array( array( 'a', 'b' ), '["a","b"]' ),
			'empty object'      => array( new stdClass(), '{}' ),
			'string'            => array( 'value', '"value"' ),
		);
	}

	/**
	 * @ticket 66372
	 * @dataProvider data_data_processing_links_false_leaves_out_the_links
	 *
	 * @param mixed  $data     The response data.
	 * @param string $expected The expected response body.
	 */
	public function test_data_processing_links_false_leaves_out_the_links( $data, string $expected ): void {
		$this->register_data_processing_route( $data, true, array( 'data_processing' => array( 'links' => false ) ) );

		$_GET['_embed'] = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );

		$this->assertSame( $expected, rest_get_server()->sent_body, 'The response links should not be added or embedded.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_data_processing_embed_false_keeps_the_links_without_embedding(): void {
		$this->register_data_processing_route( array( 'a' => 1 ), true, array( 'data_processing' => array( 'embed' => false ) ) );

		$_GET['_embed'] = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );
		$data = json_decode( rest_get_server()->sent_body, true );

		$this->assertArrayHasKey( '_links', $data, 'The response links should be added.' );
		$this->assertArrayNotHasKey( '_embedded', $data, 'The links should not be embedded.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_data_processing_false_keeps_the_own_links_of_the_data(): void {
		$own_links = array( 'custom' => array( array( 'href' => 'https://example.org/' ) ) );
		$this->register_data_processing_route(
			array(
				'a'      => 1,
				'_links' => $own_links,
			),
			true,
			array( 'data_processing' => false )
		);

		$_GET['_embed'] = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );
		$data = json_decode( rest_get_server()->sent_body, true );

		$this->assertSame( $own_links, $data['_links'], 'The _links key of the data should be served as returned.' );
		$this->assertArrayNotHasKey( '_embedded', $data, 'The links of the data should not be embedded.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_data_processing_applies_to_enveloped_responses(): void {
		$this->register_data_processing_route(
			array(
				'a' => 1,
				'b' => 2,
			),
			true,
			array( 'data_processing' => false )
		);

		$_GET['_fields']   = 'a';
		$_GET['_embed']    = '1';
		$_GET['_envelope'] = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );
		$data = json_decode( rest_get_server()->sent_body, true );

		$this->assertSame( 200, $data['status'], 'The enveloped response should succeed.' );
		$this->assertSame(
			array(
				'a' => 1,
				'b' => 2,
			),
			$data['body'],
			'The envelope should wrap the data as returned.'
		);
	}

	/**
	 * Data provider for test_handler_setting_takes_precedence_over_route_setting().
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string[]}>
	 */
	public static function data_handler_setting_takes_precedence_over_route_setting(): array {
		return array(
			'route false'                              => array( array(), array( 'data_processing' => false ), array( 'a', 'b' ) ),
			'route false and handler true'             => array( array( 'data_processing' => true ), array( 'data_processing' => false ), array( 'a', '_links' ) ),
			'route false and handler fields'           => array( array( 'data_processing' => array( 'fields' => true ) ), array( 'data_processing' => false ), array( 'a' ) ),
			'route fields false and handler links off' => array( array( 'data_processing' => array( 'links' => false ) ), array( 'data_processing' => array( 'fields' => false ) ), array( 'a', 'b' ) ),
			'route links false and handler fields off' => array( array( 'data_processing' => array( 'fields' => false ) ), array( 'data_processing' => array( 'links' => false ) ), array( 'a', 'b' ) ),
		);
	}

	/**
	 * @ticket 66372
	 * @dataProvider data_handler_setting_takes_precedence_over_route_setting
	 *
	 * @param array<string, mixed> $handler_options Options for the route handler.
	 * @param array<string, mixed> $route_options   Options for the route.
	 * @param string[]             $expected_keys   The expected keys of the response body.
	 */
	public function test_handler_setting_takes_precedence_over_route_setting( array $handler_options, array $route_options, array $expected_keys ): void {
		$this->register_data_processing_route(
			array(
				'a' => 1,
				'b' => 2,
			),
			true,
			$handler_options,
			$route_options
		);

		$_GET['_fields'] = 'a';
		rest_get_server()->serve_request( '/test-ns/data-processing' );
		$data = json_decode( rest_get_server()->sent_body, true );

		$this->assertSame( $expected_keys, array_keys( $data ), 'The handler setting should take precedence over the route setting, feature by feature.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_data_processing_is_set_on_the_request_attributes_the_matched_handler_and_the_response(): void {
		$this->register_data_processing_route( array( 'a' => 1 ), false, array( 'data_processing' => array( 'links' => false ) ) );

		$request  = new WP_REST_Request( 'GET', '/test-ns/data-processing' );
		$response = rest_get_server()->dispatch( $request );
		$expected = array(
			'fields' => true,
			'embed'  => false,
			'links'  => false,
		);

		$this->assertSame( $expected, $request->get_attributes()['data_processing'], 'The request attributes should carry the resolved settings.' );
		$this->assertSame( $expected, $response->get_matched_handler()['data_processing'], 'The matched handler should carry the resolved settings.' );
		$this->assertSame( $expected, $response->get_data_processing(), 'The response should carry the resolved settings.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_routes_without_the_option_have_every_feature_on(): void {
		$this->register_data_processing_route( array( 'a' => 1 ), false );

		$request  = new WP_REST_Request( 'GET', '/test-ns/data-processing' );
		$response = rest_get_server()->dispatch( $request );
		$expected = array(
			'fields' => true,
			'embed'  => true,
			'links'  => true,
		);

		$this->assertSame( $expected, $request->get_attributes()['data_processing'], 'The request attributes should have every feature on.' );
		$this->assertSame( $expected, $response->get_matched_handler()['data_processing'], 'The matched handler should have every feature on.' );
		$this->assertSame( $expected, $response->get_data_processing(), 'The response should have every feature on.' );
	}

	/**
	 * Data provider for test_data_processing_applies_to_hijacked_responses().
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function data_data_processing_applies_to_hijacked_responses(): array {
		return array(
			'associative array' => array(
				array(
					'a' => 1,
					'b' => 2,
				),
				'{"a":1,"b":2}',
			),
			'string'            => array( 'value', '"value"' ),
		);
	}

	/**
	 * @ticket 66372
	 * @dataProvider data_data_processing_applies_to_hijacked_responses
	 *
	 * @param mixed  $data     The data returned by the `rest_pre_dispatch` filter.
	 * @param string $expected The expected response body.
	 */
	public function test_data_processing_applies_to_hijacked_responses( $data, string $expected ): void {
		$this->register_data_processing_route( array( 'unexpected' => true ), true, array( 'data_processing' => false ) );

		add_filter(
			'rest_pre_dispatch',
			static function () use ( $data ) {
				return $data;
			}
		);

		$_GET['_fields'] = 'a';
		$_GET['_embed']  = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );

		$this->assertSame( $expected, rest_get_server()->sent_body, 'A response returned by rest_pre_dispatch should follow the settings of the route it was returned for.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_hijacked_responses_are_processed_by_default(): void {
		$this->register_data_processing_route( array( 'unexpected' => true ), true );

		add_filter(
			'rest_pre_dispatch',
			static function () {
				return array(
					'a' => 1,
					'b' => 2,
				);
			}
		);

		$_GET['_fields'] = 'a';
		rest_get_server()->serve_request( '/test-ns/data-processing' );

		$this->assertSame( '{"a":1}', rest_get_server()->sent_body, 'A response returned by rest_pre_dispatch for a route without the option should be filtered.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_hijacked_responses_carry_the_settings_of_their_route(): void {
		$this->register_data_processing_route( array( 'unexpected' => true ), true, array( 'data_processing' => array( 'links' => false ) ) );

		add_filter(
			'rest_pre_dispatch',
			static function () {
				return array( 'a' => 1 );
			}
		);

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/test-ns/data-processing' ) );

		$this->assertSame(
			array(
				'fields' => true,
				'embed'  => false,
				'links'  => false,
			),
			$response->get_data_processing(),
			'A response returned by rest_pre_dispatch should carry the settings of the handler the request would match.'
		);
		$this->assertSame( '', $response->get_matched_route(), 'A response returned by rest_pre_dispatch should still have no matched route.' );
		$this->assertNull( $response->get_matched_handler(), 'A response returned by rest_pre_dispatch should still have no matched handler.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_hijacked_responses_for_unknown_routes_have_every_feature_on(): void {
		add_filter(
			'rest_pre_dispatch',
			static function () {
				return array( 'a' => 1 );
			}
		);

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/test-ns/no-such-route' ) );

		$this->assertSame(
			array(
				'fields' => true,
				'embed'  => true,
				'links'  => true,
			),
			$response->get_data_processing(),
			'A response returned by rest_pre_dispatch for an unknown route should have every feature on.'
		);
	}

	/**
	 * @ticket 66372
	 */
	public function test_response_setting_applies_when_set_before_the_fields_filter(): void {
		$this->register_data_processing_route(
			array(
				'a' => 1,
				'b' => 2,
			),
			true
		);

		// Before rest_filter_response_fields(), which runs on the same filter at priority 10.
		add_filter(
			'rest_post_dispatch',
			static function ( $response ) {
				$response->set_data_processing( false );
				return $response;
			},
			9
		);

		$_GET['_fields'] = 'a';
		$_GET['_embed']  = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );

		$this->assertSame( '{"a":1,"b":2}', rest_get_server()->sent_body, 'A setting made on the response after dispatch should apply when the response is served.' );
	}

	/**
	 * Data provider for test_response_set_data_processing().
	 *
	 * @return array<string, array{0: mixed, 1: array<string, bool>}>
	 */
	public static function data_response_set_data_processing(): array {
		$all_on = array(
			'fields' => true,
			'embed'  => true,
			'links'  => true,
		);

		return array(
			'true'        => array( true, $all_on ),
			'false'       => array(
				false,
				array(
					'fields' => false,
					'embed'  => false,
					'links'  => false,
				),
			),
			'empty array' => array( array(), $all_on ),
			'fields off'  => array(
				array( 'fields' => false ),
				array(
					'fields' => false,
					'embed'  => true,
					'links'  => true,
				),
			),
			'links off'   => array(
				array( 'links' => false ),
				array(
					'fields' => true,
					'embed'  => false,
					'links'  => false,
				),
			),
		);
	}

	/**
	 * @ticket 66372
	 * @dataProvider data_response_set_data_processing
	 *
	 * @param mixed               $processing The setting, in the form of the `data_processing` option.
	 * @param array<string, bool> $expected   The expected settings of the response.
	 */
	public function test_response_set_data_processing( $processing, array $expected ): void {
		$response = new WP_REST_Response();

		$this->assertSame(
			array(
				'fields' => true,
				'embed'  => true,
				'links'  => true,
			),
			$response->get_data_processing(),
			'A new response should have every feature on.'
		);

		$response->set_data_processing( $processing );

		$this->assertSame( $expected, $response->get_data_processing(), 'The setting should be resolved like the route option.' );
	}

	/**
	 * Data provider for test_data_processing_applies_to_preloaded_requests().
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function data_data_processing_applies_to_preloaded_requests(): array {
		return array(
			'associative array' => array(
				array(
					'a' => 1,
					'b' => 2,
				),
				'{"a":1,"b":2}',
			),
			'empty object'      => array( new stdClass(), '{}' ),
			'string'            => array( 'value', '"value"' ),
		);
	}

	/**
	 * @ticket 66372
	 * @dataProvider data_data_processing_applies_to_preloaded_requests
	 *
	 * @param mixed  $data     The response data.
	 * @param string $expected The expected JSON encoding of the preloaded body.
	 */
	public function test_data_processing_applies_to_preloaded_requests( $data, string $expected ): void {
		$this->register_data_processing_route( $data, true, array( 'data_processing' => false ) );

		$preload = rest_preload_api_request( array(), '/test-ns/data-processing?_fields=a&_embed=1' );

		$this->assertSame( $expected, wp_json_encode( $preload['/test-ns/data-processing?_fields=a&_embed=1']['body'] ), 'The preloaded body should be the data as returned.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_data_processing_applies_to_batch_requests(): void {
		$this->register_data_processing_route(
			array(
				'a' => 1,
				'b' => 2,
			),
			true,
			array(
				'methods'         => 'POST',
				'allow_batch'     => array( 'v1' => true ),
				'data_processing' => false,
			)
		);

		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params(
			array(
				'requests' => array(
					array( 'path' => '/test-ns/data-processing?_fields=a' ),
				),
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 207, $response->get_status(), 'The batch request should succeed.' );
		$this->assertSame(
			array(
				'a' => 1,
				'b' => 2,
			),
			$response->get_data()['responses'][0]['body'],
			'The batched response body should be the data as returned.'
		);
	}

	/**
	 * @ticket 66372
	 */
	public function test_data_processing_is_not_listed_in_the_index(): void {
		rest_get_server()->register_route(
			'test-ns',
			'/test-ns/data-processing',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => '__return_null',
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'POST',
					'callback'            => '__return_null',
					'permission_callback' => '__return_true',
					'data_processing'     => array( 'fields' => true ),
				),
				'data_processing' => array( 'fields' => false ),
			)
		);

		$request  = new WP_REST_Request( 'OPTIONS', '/test-ns/data-processing' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayNotHasKey( 'data_processing', $data['endpoints'][0], 'An endpoint with a feature turned off should not list the settings.' );
		$this->assertArrayNotHasKey( 'data_processing', $data['endpoints'][1], 'An endpoint with every feature on should not list the settings.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_options_requests_are_processed_by_default(): void {
		$this->register_data_processing_route( array( 'a' => 1 ), true, array( 'data_processing' => false ) );

		$_SERVER['REQUEST_METHOD'] = 'OPTIONS';
		$_GET['_fields']           = 'methods';
		rest_get_server()->serve_request( '/test-ns/data-processing' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$data                      = json_decode( rest_get_server()->sent_body, true );

		$this->assertSame( array( 'methods' ), array_keys( $data ), 'The _fields parameter should filter the route description of a route with the option.' );
	}

	/**
	 * @ticket 66372
	 */
	public function test_array_access_data_gets_links_and_embedded_resources(): void {
		$this->register_data_processing_route( new ArrayObject( array( 'a' => 1 ) ), true );

		$_GET['_embed'] = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );
		$data = json_decode( rest_get_server()->sent_body, true );

		$this->assertSame( array( 'a', '_links', '_embedded' ), array_keys( $data ), 'An object that acts as an array should get the links and the embedded resources.' );
	}

	/**
	 * Data provider for test_non_array_data_is_served_as_returned_by_default().
	 *
	 * @return array<string, array{0: mixed, 1: bool, 2: string}>
	 */
	public static function data_non_array_data_is_served_as_returned_by_default(): array {
		return array(
			'string'          => array( 'value', true, '"value"' ),
			'integer'         => array( 5, true, '5' ),
			'object'          => array( (object) array( 'b' => 2 ), true, '{"b":2}' ),
			'empty object'    => array( new stdClass(), true, '{}' ),
			'list of scalars' => array( array( 'a', 'b' ), false, '["a","b"]' ),
			'mixed list'      => array( array( array( 'b' => 2 ), 'c' ), false, '[[],"c"]' ),
			'list of objects' => array( array( (object) array( 'b' => 2 ) ), false, '[{"b":2}]' ),
		);
	}

	/**
	 * @ticket 66372
	 * @dataProvider data_non_array_data_is_served_as_returned_by_default
	 *
	 * @param mixed  $data      The response data.
	 * @param bool   $with_link Whether the response has an embeddable link.
	 * @param string $expected  The expected response body.
	 */
	public function test_non_array_data_is_served_as_returned_by_default( $data, bool $with_link, string $expected ): void {
		$this->register_data_processing_route( $data, $with_link );

		$_GET['_fields'] = 'a';
		$_GET['_embed']  = '1';
		rest_get_server()->serve_request( '/test-ns/data-processing' );

		$this->assertSame( $expected, rest_get_server()->sent_body, 'Data without fields, or items without fields, should be served as returned.' );
	}

	/**
	 * Tests that a more specific static route is matched even when registered after a broader dynamic route.
	 *
	 * @ticket 67059
	 */
	public function test_route_matching_prefers_more_specific_static_route_over_registration_order(): void {
		register_rest_route(
			'demo/v1',
			'/(?P<id>[a-zA-Z0-9-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) {
					return array(
						'ran' => 'broad',
						'id'  => $request['id'],
					);
				},
			)
		);

		register_rest_route(
			'demo/v1',
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return array( 'ran' => 'specific' );
				},
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/demo/v1/status' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'ran' => 'specific' ), $response->get_data() );
	}

	/**
	 * Tests that route specificity handles nested groups with escaped slashes in regex patterns.
	 *
	 * @ticket 67059
	 */
	public function test_route_matching_handles_nested_regex_groups_with_slashes(): void {
		register_rest_route(
			'demo/v1',
			'/templates/(?P<id>([^\/:<>\*\?"\|]+(?:\/[^\/:<>\*\?"\|]+)?)[\/\w%-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) {
					return array(
						'ran' => 'id',
						'id'  => $request['id'],
					);
				},
			)
		);

		register_rest_route(
			'demo/v1',
			'/templates/lookup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return array( 'ran' => 'lookup' );
				},
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/demo/v1/templates/lookup' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'ran' => 'lookup' ), $response->get_data() );
	}

	/**
	 * Tests that a more specific route with a non-matching HTTP method does not block a broader matching route.
	 *
	 * @ticket 67059
	 */
	public function test_route_matching_ignores_more_specific_route_when_method_does_not_match(): void {
		register_rest_route(
			'demo/v1',
			'/(?P<id>[a-zA-Z0-9-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) {
					return array(
						'ran' => 'broad',
						'id'  => $request['id'],
					);
				},
			)
		);

		register_rest_route(
			'demo/v1',
			'/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return array( 'ran' => 'specific-post' );
				},
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/demo/v1/status' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'ran' => 'broad',
				'id'  => 'status',
			),
			$response->get_data()
		);
	}

	/**
	 * Tests that a dynamic route with literal prefix characters is preferred over a pure wildcard route.
	 *
	 * @ticket 67059
	 */
	public function test_route_matching_prefers_literal_prefix_in_dynamic_segment(): void {
		register_rest_route(
			'demo/v1',
			'/(?P<slug>[a-z0-9-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return array( 'ran' => 'slug' );
				},
			)
		);

		register_rest_route(
			'demo/v1',
			'/item-(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) {
					return array(
						'ran' => 'item',
						'id'  => $request['id'],
					);
				},
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/demo/v1/item-42' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'ran' => 'item',
				'id'  => '42',
			),
			$response->get_data()
		);
	}

	/**
	 * Tests that routes with equal specificity preserve registration order.
	 *
	 * @ticket 67059
	 */
	public function test_route_matching_preserves_registration_order_on_tie(): void {
		register_rest_route(
			'demo/v1',
			'/(?P<first>[a-z0-9-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return array( 'ran' => 'first' );
				},
			)
		);

		register_rest_route(
			'demo/v1',
			'/(?P<second>[a-z]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return array( 'ran' => 'second' );
				},
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/demo/v1/abc' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'ran' => 'first' ), $response->get_data() );
	}
}
