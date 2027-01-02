<?php
/**
 * Unit tests covering WP_REST_Block_Renderer_Controller functionality.
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 5.0.0
 *
 * @covers WP_REST_Block_Renderer_Controller
 *
 * @group restapi-blocks
 * @group restapi
 */
class REST_Block_Renderer_Controller_Test extends WP_Test_REST_Controller_Testcase {

	/**
	 * The REST API route for the block renderer.
	 *
	 * @since 5.0.0
	 *
	 * @var string
	 */
	protected static $rest_api_route = '/wp/v2/block-renderer/';

	/**
	 * Test block's name.
	 *
	 * @since 5.0.0
	 *
	 * @var string
	 */
	protected static $block_name = 'core/test-block';

	/**
	 * Test post context block's name.
	 *
	 * @since 5.0.0
	 *
	 * @var string
	 */
	protected static $context_block_name = 'core/context-test-block';

	/**
	 * Non-dynamic block name.
	 *
	 * @since 5.5.0
	 *
	 * @var string
	 */
	protected static $non_dynamic_block_name = 'core/non-dynamic';

	/**
	 * Dynamic block with boolean attributes block name.
	 *
	 * @since 5.5.0
	 *
	 * @var string
	 */
	protected static $dynamic_block_with_boolean_attributes_block_name = 'core/dynamic-block-with-boolean-attributes';

	/**
	 * Name of the block which renders its block context.
	 *
	 * @since 7.3.0
	 *
	 * @var string
	 */
	protected static $block_context_block_name = 'core/block-context-test-block';

	/**
	 * Test API user's ID.
	 *
	 * @since 5.0.0
	 *
	 * @var int
	 */
	protected static $user_id;

	/**
	 * Test post ID.
	 *
	 * @since 5.0.0
	 *
	 * @var int
	 */
	protected static $post_id;

	/**
	 * Author test user ID.
	 *
	 * @since 5.0.0
	 *
	 * @var int
	 */
	protected static $author_id;

	/**
	 * Private post ID, which the author cannot read.
	 *
	 * @since 7.3.0
	 *
	 * @var int
	 */
	protected static $private_post_id;

	/**
	 * Approved comment ID.
	 *
	 * @since 7.3.0
	 *
	 * @var int
	 */
	protected static $approved_comment_id;

	/**
	 * Unapproved comment ID.
	 *
	 * @since 7.3.0
	 *
	 * @var int
	 */
	protected static $unapproved_comment_id;

	/**
	 * Create test data before the tests run.
	 *
	 * @since 5.0.0
	 *
	 * @param WP_UnitTest_Factory $factory Helper that lets us create fake data.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user_id = $factory->user->create(
			array(
				'role' => 'editor',
			)
		);

		self::$author_id = $factory->user->create(
			array(
				'role' => 'author',
			)
		);

		self::$post_id = $factory->post->create(
			array(
				'post_title' => 'Test Post',
			)
		);

		self::$private_post_id = $factory->post->create(
			array(
				'post_status' => 'private',
				'post_author' => self::$user_id,
			)
		);

		self::$approved_comment_id = $factory->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
			)
		);

		self::$unapproved_comment_id = $factory->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '0',
			)
		);
	}

	/**
	 * Delete test data after our tests run.
	 *
	 * @since 5.0.0
	 */
	public static function wpTearDownAfterClass() {
		self::delete_user( self::$user_id );
	}

	/**
	 * Set up each test method.
	 *
	 * @since 5.0.0
	 */
	public function set_up() {
		parent::set_up();

		$this->register_test_block();
		$this->register_post_context_test_block();
		$this->register_block_context_test_block();
		$this->register_non_dynamic_block();
		$this->register_dynamic_block_with_boolean_attributes();
	}

	/**
	 * Tear down each test method.
	 *
	 * @since 5.0.0
	 */
	public function tear_down() {
		WP_Block_Type_Registry::get_instance()->unregister( self::$block_name );
		WP_Block_Type_Registry::get_instance()->unregister( self::$context_block_name );
		WP_Block_Type_Registry::get_instance()->unregister( self::$block_context_block_name );
		WP_Block_Type_Registry::get_instance()->unregister( self::$non_dynamic_block_name );
		WP_Block_Type_Registry::get_instance()->unregister( self::$dynamic_block_with_boolean_attributes_block_name );
		parent::tear_down();
	}

	/**
	 * Register test block.
	 *
	 * @since 5.0.0
	 */
	public function register_test_block() {
		register_block_type(
			self::$block_name,
			array(
				'attributes'      => array(
					'some_string' => array(
						'type'    => 'string',
						'default' => 'some_default',
					),
					'some_int'    => array(
						'type' => 'integer',
					),
					'some_array'  => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'integer',
						),
					),
				),
				'render_callback' => array( $this, 'render_test_block' ),
			)
		);
	}

	/**
	 * Register test block with post_id as attribute for post context test.
	 *
	 * @since 5.0.0
	 */
	public function register_post_context_test_block() {
		register_block_type(
			self::$context_block_name,
			array(
				'attributes'      => array(),
				'render_callback' => array( $this, 'render_post_context_test_block' ),
			)
		);
	}

	/**
	 * Registers the test block which renders its block context.
	 *
	 * @since 7.3.0
	 */
	protected function register_block_context_test_block() {
		register_block_type(
			self::$block_context_block_name,
			array(
				'uses_context'    => array( 'postId', 'commentId', 'showLabel', 'query' ),
				'render_callback' => static function ( $attributes, $content, $block ) {
					return wp_json_encode( $block->context );
				},
			)
		);
	}

	/**
	 * Registers the non-dynamic block name.
	 *
	 * @since 5.5.0
	 */
	protected function register_non_dynamic_block() {
		register_block_type( self::$non_dynamic_block_name );
	}

	/**
	 * Registers the dynamic with boolean attributes block name.
	 *
	 * @since 5.5.0
	 */
	protected function register_dynamic_block_with_boolean_attributes() {
		register_block_type(
			self::$dynamic_block_with_boolean_attributes_block_name,
			array(
				'attributes'      => array(
					'boolean_true_attribute'  => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'boolean_false_attribute' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'render_callback' => array( $this, 'render_test_block' ),
			)
		);
	}

	/**
	 * Test render callback.
	 *
	 * @since 5.0.0
	 *
	 * @param array $attributes Props.
	 * @return string Rendered attributes, which is here just JSON.
	 */
	public function render_test_block( $attributes ) {
		return wp_json_encode( $attributes );
	}

	/**
	 * Test render callback for testing post context.
	 *
	 * @since 5.0.0
	 *
	 * @return string
	 */
	public function render_post_context_test_block() {
		return get_the_title();
	}

	/**
	 * Check that the route was registered properly.
	 *
	 * @ticket 45098
	 *
	 * @covers WP_REST_Block_Renderer_Controller::register_routes
	 */
	public function test_register_routes() {
		$dynamic_block_names = get_dynamic_block_names();
		$this->assertContains( self::$block_name, $dynamic_block_names );

		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( self::$rest_api_route . '(?P<name>[a-z0-9-]+/[a-z0-9-]+)', $routes );
	}

	/**
	 * Test getting item without permissions.
	 *
	 * @ticket 45098
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 */
	public function test_get_item_without_permissions() {
		wp_set_current_user( 0 );

		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$block_name );
		$request->set_param( 'context', 'edit' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'block_cannot_read', $response, rest_authorization_required_code() );
	}

	/**
	 * Test getting item without 'edit' context.
	 *
	 * @ticket 45098
	 */
	public function test_get_item_with_invalid_context() {
		wp_set_current_user( self::$user_id );

		$request  = new WP_REST_Request( 'GET', self::$rest_api_route . self::$block_name );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	/**
	 * Test getting item with invalid block name.
	 *
	 * @ticket 45098
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 */
	public function test_get_item_invalid_block_name() {
		wp_set_current_user( self::$user_id );
		$request = new WP_REST_Request( 'GET', self::$rest_api_route . 'core/123' );

		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'block_invalid', $response, 404 );
	}

	/**
	 * Check getting item with an invalid param provided.
	 *
	 * @ticket 45098
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 */
	public function test_get_item_invalid_attribute() {
		wp_set_current_user( self::$user_id );
		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$block_name );
		$request->set_param( 'context', 'edit' );
		$request->set_param(
			'attributes',
			array(
				'some_string' => array( 'no!' ),
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * Check getting item with an invalid param provided.
	 *
	 * @ticket 45098
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 */
	public function test_get_item_unrecognized_attribute() {
		wp_set_current_user( self::$user_id );
		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$block_name );
		$request->set_param( 'context', 'edit' );
		$request->set_param(
			'attributes',
			array(
				'unrecognized' => 'yes',
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * Check getting item with default attributes provided.
	 *
	 * @ticket 45098
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 */
	public function test_get_item_default_attributes() {
		wp_set_current_user( self::$user_id );

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( self::$block_name );
		$defaults   = array();
		foreach ( $block_type->attributes as $key => $attribute ) {
			if ( isset( $attribute['default'] ) ) {
				$defaults[ $key ] = $attribute['default'];
			}
		}

		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$block_name );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', array() );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertSame( $defaults, json_decode( $data['rendered'], true ) );
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals(
			json_decode( $block_type->render( $defaults ) ),
			json_decode( $data['rendered'] )
		);
	}

	/**
	 * Check getting item with attributes provided.
	 *
	 * @ticket 45098
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 */
	public function test_get_item() {
		wp_set_current_user( self::$user_id );

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( self::$block_name );
		$attributes = array(
			'some_int'    => '123',
			'some_string' => 'foo',
			'some_array'  => array( 1, '2', 3 ),
		);

		$expected_attributes               = $attributes;
		$expected_attributes['some_int']   = (int) $expected_attributes['some_int'];
		$expected_attributes['some_array'] = array_map( 'intval', $expected_attributes['some_array'] );

		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$block_name );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', $attributes );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertSame( $expected_attributes, json_decode( $data['rendered'], true ) );
		$this->assertEqualSetsWithIndex(
			json_decode( $block_type->render( $attributes ), true ),
			json_decode( $data['rendered'], true )
		);
	}

	/**
	 * Check filtering block output using the pre_render_block filter.
	 *
	 * @ticket 49387
	 */
	public function test_get_item_with_pre_render_block_filter() {
		wp_set_current_user( self::$user_id );

		$pre_render_filter = static function ( $output, $block ) {
			if ( $block['blockName'] === self::$block_name ) {
				return '<p>Alternate content.</p>';
			}
		};
		add_filter( 'pre_render_block', $pre_render_filter, 10, 2 );

		$attributes = array(
			'some_int'    => '123',
			'some_string' => 'foo',
			'some_array'  => array( 1, '2', 3 ),
		);

		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$block_name );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', $attributes );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( '<p>Alternate content.</p>', $data['rendered'] );

		remove_filter( 'pre_render_block', $pre_render_filter );
	}

	/**
	 * Test getting item with post context.
	 *
	 * @ticket 45098
	 */
	public function test_get_item_with_post_context() {
		wp_set_current_user( self::$user_id );

		$expected_title = 'Test Post';
		$request        = new WP_REST_Request( 'GET', self::$rest_api_route . self::$context_block_name );
		$request->set_param( 'context', 'edit' );

		// Test without post ID.
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertEmpty( $data['rendered'] );

		// Now test with post ID.
		$request->set_param( 'post_id', self::$post_id );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertSame( $expected_title, $data['rendered'] );
	}

	/**
	 * Test a POST request, with the attributes in the body.
	 *
	 * @ticket 49680
	 */
	public function test_get_item_post_request() {
		wp_set_current_user( self::$user_id );
		$string_attribute = 'Lorem ipsum dolor';
		$attributes       = array( 'some_string' => $string_attribute );
		$request          = new WP_REST_Request( 'POST', self::$rest_api_route . self::$block_name );
		$request->set_param( 'context', 'edit' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( compact( 'attributes' ) ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( $string_attribute, $response->get_data()['rendered'] );
	}

	/**
	 * Test getting item with invalid post ID.
	 *
	 * @ticket 45098
	 */
	public function test_get_item_without_permissions_invalid_post() {
		wp_set_current_user( self::$user_id );

		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$context_block_name );
		$request->set_param( 'context', 'edit' );

		// Test with invalid post ID.
		$request->set_param( 'post_id', PHP_INT_MAX );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'block_cannot_read', $response, 403 );
	}

	/**
	 * Test getting item without permissions to edit context post.
	 *
	 * @ticket 45098
	 */
	public function test_get_item_without_permissions_cannot_edit_post() {
		wp_set_current_user( self::$author_id );

		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$context_block_name );
		$request->set_param( 'context', 'edit' );

		// Test with private post ID.
		$request->set_param( 'post_id', self::$post_id );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'block_cannot_read', $response, 403 );
	}

	/**
	 * @ticket 48079
	 */
	public function test_get_item_non_dynamic_block() {
		wp_set_current_user( self::$user_id );
		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$non_dynamic_block_name );

		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'block_invalid', $response, 404 );
	}

	/**
	 * @ticket 50620
	 */
	public function test_get_sanitized_attributes_for_dynamic_block_with_boolean_attributes() {
		wp_set_current_user( self::$user_id );

		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$dynamic_block_with_boolean_attributes_block_name );

		$attributes = array(
			'boolean_true_attribute'  => 'true',
			'boolean_false_attribute' => 'false',
		);

		$expected = array(
			'boolean_true_attribute'  => true,
			'boolean_false_attribute' => false,
		);

		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', $attributes );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertSame( $expected, json_decode( $data['rendered'], true ) );
	}

	/**
	 * Requests the block which renders its block context.
	 *
	 * @param array $params Request parameters.
	 * @return WP_REST_Response Response object.
	 */
	private function request_block_context_test_block( $params ) {
		// The block context includes the global post when there is one.
		$GLOBALS['post'] = null;

		$request = new WP_REST_Request( 'GET', self::$rest_api_route . self::$block_context_block_name );
		$request->set_query_params( array_merge( array( 'context' => 'edit' ), $params ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Tests the block context that a block renders with.
	 *
	 * @ticket 67135
	 *
	 * @dataProvider data_get_item_with_block_context
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 * @covers WP_REST_Block_Renderer_Controller::sanitize_block_context
	 *
	 * @param mixed $block_context The `block_context` parameter.
	 * @param array $expected      The block context the block renders with.
	 */
	public function test_get_item_with_block_context( $block_context, $expected ) {
		wp_set_current_user( self::$user_id );

		$response = $this->request_block_context_test_block( array( 'block_context' => $block_context ) );

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( $expected, json_decode( $response->get_data()['rendered'], true ), 'The block should render with the expected block context.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: mixed, 1: array }>
	 */
	public function data_get_item_with_block_context() {
		return array(
			'no context'                               => array( array(), array() ),
			'context the block does not use'           => array(
				array(
					'showLabel' => '1',
					'notUsed'   => 'value',
				),
				array( 'showLabel' => '1' ),
			),
			'a JSON-encoded object keeps its types'    => array(
				'{"showLabel":false,"query":{"perPage":3,"inherit":true}}',
				array(
					'showLabel' => false,
					'query'     => array(
						'perPage' => 3,
						'inherit' => true,
					),
				),
			),
			'a string that is not JSON'                => array( 'not json', array() ),
			'a JSON value that is not an object'       => array( '3', array() ),
			'the negative ID of a placeholder comment' => array( '{"commentId":-4}', array() ),
			'IDs that are not numbers'                 => array( '{"postId":"theme//slug","commentId":[1]}', array() ),
		);
	}

	/**
	 * @ticket 67135
	 *
	 * @covers WP_REST_Block_Renderer_Controller::sanitize_block_context
	 */
	public function test_get_item_casts_the_post_id_of_the_block_context() {
		wp_set_current_user( self::$user_id );

		$response = $this->request_block_context_test_block( array( 'block_context' => array( 'postId' => (string) self::$post_id ) ) );

		$this->assertSame( array( 'postId' => self::$post_id ), json_decode( $response->get_data()['rendered'], true ) );
	}

	/**
	 * @ticket 67135
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 */
	public function test_get_item_block_context_takes_precedence_over_post_id() {
		wp_set_current_user( self::$user_id );

		$response = $this->request_block_context_test_block(
			array(
				'post_id'       => self::$private_post_id,
				'block_context' => array( 'postId' => self::$post_id ),
			)
		);

		$this->assertSame( array( 'postId' => self::$post_id ), json_decode( $response->get_data()['rendered'], true ) );
	}

	/**
	 * @ticket 67135
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item
	 */
	public function test_get_item_post_request_with_block_context() {
		wp_set_current_user( self::$user_id );

		$GLOBALS['post'] = null;

		$request = new WP_REST_Request( 'POST', self::$rest_api_route . self::$block_context_block_name );
		$request->set_param( 'context', 'edit' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'block_context' => array( 'showLabel' => false ) ) ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( array( 'showLabel' => false ), json_decode( $response->get_data()['rendered'], true ) );
	}

	/**
	 * @ticket 67135
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item_permissions_check
	 */
	public function test_get_item_with_block_context_post_the_user_cannot_read() {
		wp_set_current_user( self::$author_id );

		$response = $this->request_block_context_test_block( array( 'block_context' => array( 'postId' => self::$private_post_id ) ) );

		$this->assertErrorResponse( 'block_cannot_read', $response, 403 );
	}

	/**
	 * A user can read a post they cannot edit, unlike with the `post_id` parameter.
	 *
	 * @ticket 67135
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item_permissions_check
	 */
	public function test_get_item_with_block_context_post_the_user_can_read() {
		wp_set_current_user( self::$author_id );

		$response = $this->request_block_context_test_block( array( 'block_context' => array( 'postId' => self::$post_id ) ) );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * @ticket 67135
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item_permissions_check
	 * @covers WP_REST_Block_Renderer_Controller::can_read_comment
	 */
	public function test_get_item_with_block_context_comment_permissions() {
		$approved   = array( 'block_context' => array( 'commentId' => self::$approved_comment_id ) );
		$unapproved = array( 'block_context' => array( 'commentId' => self::$unapproved_comment_id ) );
		$missing    = array( 'block_context' => array( 'commentId' => PHP_INT_MAX ) );

		wp_set_current_user( self::$author_id );
		$this->assertSame( 200, $this->request_block_context_test_block( $approved )->get_status(), 'An author should be able to read an approved comment.' );
		$this->assertErrorResponse( 'block_cannot_read', $this->request_block_context_test_block( $unapproved ), 403, 'An author should not be able to read an unapproved comment on the post of another user.' );
		$this->assertErrorResponse( 'block_cannot_read', $this->request_block_context_test_block( $missing ), 403, 'A comment that does not exist should not be readable.' );

		wp_set_current_user( self::$user_id );
		$this->assertSame( 200, $this->request_block_context_test_block( $unapproved )->get_status(), 'An editor should be able to read an unapproved comment.' );
	}

	/**
	 * Get item schema.
	 *
	 * @ticket 45098
	 *
	 * @covers WP_REST_Block_Renderer_Controller::get_item_schema
	 */
	public function test_get_item_schema() {
		$request  = new WP_REST_Request( 'OPTIONS', self::$rest_api_route . self::$block_name );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSameSets( array( 'GET', 'POST' ), $data['endpoints'][0]['methods'] );
		$this->assertSameSets(
			array( 'name', 'context', 'attributes', 'block_context', 'post_id' ),
			array_keys( $data['endpoints'][0]['args'] )
		);
		$this->assertSame( 'object', $data['endpoints'][0]['args']['attributes']['type'] );

		$this->assertArrayHasKey( 'schema', $data );
		$this->assertSame( 'rendered-block', $data['schema']['title'] );
		$this->assertSame( 'object', $data['schema']['type'] );
		$this->assertArrayHasKey( 'rendered', $data['schema']['properties'] );
		$this->assertSame( 'string', $data['schema']['properties']['rendered']['type'] );
		$this->assertSame( array( 'edit' ), $data['schema']['properties']['rendered']['context'] );
	}

	/**
	 * Block rendering has no create collection route.
	 *
	 * Item-level POST is a read-like request and is covered by test_get_item_post_request().
	 *
	 * @ticket 66073
	 */
	public function test_create_item() {
		wp_set_current_user( self::$user_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/block-renderer' );
		$request->set_param( 'context', 'edit' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	/**
	 * Block rendering does not support update requests.
	 *
	 * @ticket 66073
	 */
	public function test_update_item() {
		wp_set_current_user( self::$user_id );

		$request = new WP_REST_Request( 'PUT', self::$rest_api_route . self::$block_name );
		$request->set_param( 'context', 'edit' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	/**
	 * Block rendering does not support delete requests.
	 *
	 * @ticket 66073
	 */
	public function test_delete_item() {
		wp_set_current_user( self::$user_id );

		$request  = new WP_REST_Request( 'DELETE', self::$rest_api_route . self::$block_name );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	/**
	 * Block rendering has no collection route.
	 *
	 * @ticket 66073
	 */
	public function test_get_items() {
		wp_set_current_user( self::$user_id );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/block-renderer' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	/**
	 * @ticket 40538
	 */
	public function test_context_param() {
		$request  = new WP_REST_Request( 'OPTIONS', self::$rest_api_route . self::$block_name );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'], 'The context default should be view.' );
		$this->assertSame( array( 'edit' ), $data['endpoints'][0]['args']['context']['enum'], 'The context enum should be edit.' );
	}

	/**
	 * The prepare_item() method does not exist for block rendering.
	 *
	 * @doesNotPerformAssertions
	 */
	public function test_prepare_item() {
		// Controller does not implement prepare_item().
	}
}
