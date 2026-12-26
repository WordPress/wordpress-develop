<?php
/**
 * Unit tests covering WP_REST_Autosaves_Controller functionality.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi-autosave
 * @group restapi
 */
class WP_Test_REST_Autosaves_Controller extends WP_Test_REST_Post_Type_Controller_Testcase {
	protected static int $post_id;
	protected static int $page_id;
	protected static int $draft_page_id;

	protected static int $autosave_post_id;
	protected static int $autosave_page_id;

	protected static int $editor_id;
	protected static int $contributor_id;

	protected static int $parent_page_id;
	protected static int $child_page_id;
	protected static int $child_draft_page_id;

	private WP_Post $post_autosave;

	/**
	 * @var list<positive-int>
	 */
	protected static array $extra_users;

	protected function set_post_data( $args = array() ) {
		$defaults = array(
			'title'   => 'Post Title',
			'content' => 'Post content',
			'excerpt' => 'Post excerpt',
			'name'    => 'test',
			'author'  => get_current_user_id(),
		);

		return wp_parse_args( $args, $defaults );
	}

	protected function check_create_autosave_response( $response ) {
		$this->assertNotWPError( $response );
		$response = rest_ensure_response( $response );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'content', $data );
		$this->assertArrayHasKey( 'excerpt', $data );
		$this->assertArrayHasKey( 'title', $data );
	}

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$post_id = $factory->post->create();
		self::$page_id = $factory->post->create( array( 'post_type' => 'page' ) );

		self::$editor_id      = $factory->user->create(
			array(
				'role' => 'editor',
			)
		);
		self::$contributor_id = $factory->user->create(
			array(
				'role' => 'contributor',
			)
		);

		wp_set_current_user( self::$editor_id );

		// Create an autosave.
		self::$autosave_post_id = wp_create_post_autosave(
			array(
				'post_content' => 'This content is better.',
				'post_ID'      => self::$post_id,
				'post_type'    => 'post',
			)
		);

		self::$autosave_page_id = wp_create_post_autosave(
			array(
				'post_content' => 'This content is better.',
				'post_ID'      => self::$page_id,
				'post_type'    => 'post',
			)
		);

		self::$draft_page_id       = $factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		self::$parent_page_id      = $factory->post->create(
			array(
				'post_type' => 'page',
			)
		);
		self::$child_page_id       = $factory->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => self::$parent_page_id,
			)
		);
		self::$child_draft_page_id = $factory->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => self::$parent_page_id,
				// The "update post" behavior of the autosave endpoint only occurs
				// when saving a draft/auto-draft authored by the current user.
				'post_status' => 'draft',
				'post_author' => self::$editor_id,
			)
		);
		self::$extra_users         = array();
		for ( $i = 0; $i < 3; $i++ ) {
			// Additional editors, each of whom gets their own autosave on the shared post.
			self::$extra_users[] = $factory->user->create(
				array(
					'role' => 'editor',
				)
			);
		}
		wp_set_current_user( 0 );
	}

	public static function wpTearDownAfterClass() {
		// Also deletes revisions.
		wp_delete_post( self::$post_id, true );
		wp_delete_post( self::$page_id, true );

		self::delete_user( self::$editor_id );
		self::delete_user( self::$contributor_id );

		foreach ( self::$extra_users as $user_id ) {
			self::delete_user( $user_id );
		}
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$editor_id );

		$this->post_autosave = wp_get_post_autosave( self::$post_id );
	}

	public function test_register_routes() {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/wp/v2/posts/(?P<id>[\d]+)/autosaves', $routes );
		$this->assertArrayHasKey( '/wp/v2/posts/(?P<parent>[\d]+)/autosaves/(?P<id>[\d]+)', $routes );
		$this->assertArrayHasKey( '/wp/v2/pages/(?P<id>[\d]+)/autosaves', $routes );
		$this->assertArrayHasKey( '/wp/v2/pages/(?P<parent>[\d]+)/autosaves/(?P<id>[\d]+)', $routes );
	}

	public function test_context_param() {

		// Collection.
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'] );
		$this->assertSameSets( array( 'view', 'edit', 'embed' ), $data['endpoints'][0]['args']['context']['enum'] );

		// Single.
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'] );
		$this->assertSameSets( array( 'view', 'edit', 'embed' ), $data['endpoints'][0]['args']['context']['enum'] );
	}

	public function test_registered_query_params() {
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$keys     = array_keys( $data['endpoints'][0]['args'] );
		sort( $keys );
		$this->assertSame(
			array(
				'author',
				'context',
				'parent',
			),
			$keys
		);
	}

	public function test_get_items() {
		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $data );

		$this->assertSame( self::$autosave_post_id, $data[0]['id'] );

		$this->check_get_autosave_response( $data[0], $this->post_autosave );
	}

	/**
	 * @ticket 56481
	 */
	public function test_get_items_with_head_request_should_not_prepare_autosaves_data() {
		$request = new WP_REST_Request( 'HEAD', '/wp/v2/posts/' . self::$post_id . '/autosaves' );

		$hook_name = 'rest_prepare_autosave';
		$filter    = new MockAction();
		$callback  = array( $filter, 'filter' );

		add_filter( $hook_name, $callback );
		$response = rest_get_server()->dispatch( $request );
		remove_filter( $hook_name, $callback );

		$this->assertNotWPError( $response );
		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );
		$this->assertSame( 0, $filter->get_call_count(), 'The "' . $hook_name . '" filter was called when it should not be for HEAD requests.' );
		$this->assertSame( array(), $response->get_data(), 'The server should not generate a body in response to a HEAD request.' );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_items_no_permission( $method ) {
		wp_set_current_user( 0 );
		$request  = new WP_REST_Request( $method, '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_read', $response, 401 );
		wp_set_current_user( self::$contributor_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_read', $response, 403 );
	}

	/**
	 * Data provider intended to provide HTTP method names for testing GET and HEAD requests.
	 *
	 * @return array
	 */
	public static function data_readable_http_methods() {
		return array(
			'GET request'  => array( 'GET' ),
			'HEAD request' => array( 'HEAD' ),
		);
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_items_missing_parent( $method ) {
		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( $method, '/wp/v2/posts/' . REST_TESTS_IMPOSSIBLY_HIGH_NUMBER . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_post_invalid_parent', $response, 404 );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_items_invalid_parent_post_type( $method ) {
		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( $method, '/wp/v2/posts/' . self::$page_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_post_invalid_parent', $response, 404 );
	}

	public function test_get_item() {
		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->check_get_autosave_response( $response, $this->post_autosave );
		$fields = array(
			'author',
			'date',
			'date_gmt',
			'id',
			'meta',
			'modified',
			'modified_gmt',
			'parent',
			'slug',
			'guid',
			'title',
			'excerpt',
			'content',
		);
		$this->assertSameSets( $fields, array_keys( $data ) );
		$this->assertSame( self::$editor_id, $data['author'] );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_item_should_allow_adding_headers_via_filter( $method ) {
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( $method, '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );

		$hook_name = 'rest_prepare_autosave';
		$filter    = new MockAction();
		$callback  = array( $filter, 'filter' );
		add_filter( $hook_name, $callback );
		$header_filter = new class() {
			public static function add_custom_header( $response ) {
				$response->header( 'X-Test-Header', 'Test' );

				return $response;
			}
		};
		add_filter( $hook_name, array( $header_filter, 'add_custom_header' ) );
		$response = rest_get_server()->dispatch( $request );
		remove_filter( $hook_name, $callback );
		remove_filter( $hook_name, array( $header_filter, 'add_custom_header' ) );

		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );
		$this->assertSame( 1, $filter->get_call_count(), 'The "' . $hook_name . '" filter was not called when it should be for GET/HEAD requests.' );
		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'X-Test-Header', $headers, 'The "X-Test-Header" header should be present in the response.' );
		$this->assertSame( 'Test', $headers['X-Test-Header'], 'The "X-Test-Header" header value should be equal to "Test".' );
		if ( 'HEAD' !== $method ) {
			return null;
		}
		$this->assertSame( array(), $response->get_data(), 'The server should not generate a body in response to a HEAD request.' );
	}

	public function test_get_item_embed_context() {
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );
		$request->set_param( 'context', 'embed' );
		$response = rest_get_server()->dispatch( $request );
		$fields   = array(
			'author',
			'date',
			'id',
			'parent',
			'slug',
			'title',
			'excerpt',
		);
		$data     = $response->get_data();
		$this->assertSameSets( $fields, array_keys( $data ) );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_item_no_permission( $method ) {
		$request = new WP_REST_Request( $method, '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );
		wp_set_current_user( self::$contributor_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_read', $response, 403 );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_item_missing_parent( $method ) {
		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( $method, '/wp/v2/posts/' . REST_TESTS_IMPOSSIBLY_HIGH_NUMBER . '/autosaves/' . self::$autosave_post_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_post_invalid_parent', $response, 404 );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_item_invalid_parent_post_type( $method ) {
		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( $method, '/wp/v2/posts/' . self::$page_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_post_invalid_parent', $response, 404 );
	}

	/**
	 * Autosaves item route is not deletable; delete requests should not match a route.
	 *
	 * @ticket 66073
	 */
	public function test_delete_item() {
		wp_set_current_user( self::$editor_id );

		$route = '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id;

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', $route ) );
		$this->assertSame( 200, $response->get_status() );

		$request  = new WP_REST_Request( 'DELETE', $route );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	public function test_prepare_item() {
		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->check_get_autosave_response( $response, $this->post_autosave );
	}

	/**
	 * @ticket 40538
	 */
	public function test_prepare_item_limit_fields() {
		wp_set_current_user( self::$editor_id );
		$endpoint = new WP_REST_Autosaves_Controller( 'post' );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );
		$request->set_param( 'context', 'edit' );
		$request->set_param( '_fields', 'id,slug' );
		$response = $endpoint->prepare_item_for_response( $this->post_autosave, $request );
		$this->assertSame(
			array(
				'id',
				'slug',
			),
			array_keys( $response->get_data() )
		);
		$this->assertEmpty( $response->get_links(), 'Links should be omitted when not requested in _fields.' );
	}

	public function test_get_item_schema() {
		$request    = new WP_REST_Request( 'OPTIONS', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$response   = rest_get_server()->dispatch( $request );
		$data       = $response->get_data();
		$properties = $data['schema']['properties'];
		$this->assertCount( 14, $properties );
		$this->assertArrayHasKey( 'author', $properties );
		$this->assertArrayHasKey( 'content', $properties );
		$this->assertArrayHasKey( 'date', $properties );
		$this->assertArrayHasKey( 'date_gmt', $properties );
		$this->assertArrayHasKey( 'excerpt', $properties );
		$this->assertArrayHasKey( 'guid', $properties );
		$this->assertArrayHasKey( 'id', $properties );
		$this->assertArrayHasKey( 'modified', $properties );
		$this->assertArrayHasKey( 'modified_gmt', $properties );
		$this->assertArrayHasKey( 'parent', $properties );
		$this->assertArrayHasKey( 'slug', $properties );
		$this->assertArrayHasKey( 'title', $properties );
		$this->assertArrayHasKey( 'preview_link', $properties );
		$this->assertArrayHasKey( 'meta', $properties );
	}

	public function test_create_item() {
		wp_set_current_user( self::$editor_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );

		$params = $this->set_post_data(
			array(
				'id' => self::$post_id,
			)
		);
		$request->set_body_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->check_create_autosave_response( $response );
	}

	public function test_update_item() {
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );

		$params = $this->set_post_data(
			array(
				'id'     => self::$post_id,
				'author' => self::$contributor_id,
			)
		);

		$request->set_body_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->check_create_autosave_response( $response );
	}

	public function test_update_item_with_meta() {
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		register_post_meta(
			'post',
			'foo',
			array(
				'show_in_rest'      => true,
				'revisions_enabled' => true,
				'single'            => true,
			)
		);
		$params = $this->set_post_data(
			array(
				'id'     => self::$post_id,
				'author' => self::$contributor_id,
				'meta'   => array(
					'foo' => 'bar',
				),
			)
		);

		$request->set_body_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->check_create_autosave_response( $response );

		$data = $response->get_data();
		$this->assertArrayHasKey( 'meta', $data );
		$this->assertArrayHasKey( 'foo', $data['meta'] );
		$this->assertSame( 'bar', $data['meta']['foo'] );
	}

	/**
	 * The autosave's meta only includes the meta keys that are revisioned,
	 * since those are the only meta values stored on an autosave.
	 *
	 * @ticket 66329
	 *
	 * @covers WP_REST_Autosaves_Controller::prepare_item_for_response
	 * @covers WP_REST_Revision_Meta_Fields::get_registered_fields
	 */
	public function test_update_item_with_meta_only_includes_revisioned_meta_keys() {
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		register_post_meta(
			'post',
			'foo',
			array(
				'show_in_rest'      => true,
				'revisions_enabled' => true,
				'single'            => true,
			)
		);
		register_post_meta(
			'post',
			'not_revisioned',
			array(
				'show_in_rest' => true,
				'single'       => true,
			)
		);
		$params = $this->set_post_data(
			array(
				'id'     => self::$post_id,
				'author' => self::$contributor_id,
				'meta'   => array(
					'foo'            => 'bar',
					'not_revisioned' => 'baz',
				),
			)
		);

		$request->set_body_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->check_create_autosave_response( $response );

		$data = $response->get_data();
		$this->assertSame( 'bar', $data['meta']['foo'] );
		$this->assertArrayNotHasKey( 'not_revisioned', $data['meta'] );
	}

	/**
	 * Autosaving your own draft updates the post itself instead of creating an
	 * autosave, so the response includes all of the post's meta.
	 *
	 * @ticket 66329
	 *
	 * @covers WP_REST_Autosaves_Controller::create_item
	 * @covers WP_REST_Revision_Meta_Fields::get_value
	 */
	public function test_create_item_for_own_draft_includes_meta_that_is_not_revisioned() {
		register_post_meta(
			'post',
			'not_revisioned',
			array(
				'show_in_rest' => true,
				'single'       => true,
				'type'         => 'string',
			)
		);

		$draft_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => self::$editor_id,
			)
		);
		update_post_meta( $draft_id, 'not_revisioned', 'kept value' );

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $draft_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body_params( array( 'content' => 'Autosaved content.' ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $draft_id, $data['id'], 'Autosaving your own draft should update the post itself.' );
		$this->assertArrayHasKey( 'not_revisioned', $data['meta'], 'The post itself should include meta that is not revisioned.' );
		$this->assertSame( 'kept value', $data['meta']['not_revisioned'] );
	}

	public function test_update_item_with_json_meta() {
		$meta = '[{\"content\":\"foot 1\",\"id\":\"fa97a10d-7401-42b9-ac54-df8f4510749a\"},{\"content\":\"fdddddoot 2\\\"\",\"id\":\"2216d0aa-34b8-42b4-b441-84dedc0406e0\"}]';
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		register_post_meta(
			'post',
			'foo',
			array(
				'show_in_rest'      => true,
				'revisions_enabled' => true,
				'single'            => true,
			)
		);
		$params = $this->set_post_data(
			array(
				'id'     => self::$post_id,
				'author' => self::$contributor_id,
				'meta'   => array(
					'foo' => $meta,
				),
			)
		);

		$request->set_body_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->check_create_autosave_response( $response );

		$data = $response->get_data();
		$this->assertArrayHasKey( 'meta', $data );
		$this->assertArrayHasKey( 'foo', $data['meta'] );
		$values = json_decode( wp_unslash( $data['meta']['foo'] ), true );
		$this->assertNotNull( $values );
	}

	public function test_update_item_nopriv() {
		wp_set_current_user( self::$contributor_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );

		$params = $this->set_post_data(
			array(
				'id'     => self::$post_id,
				'author' => self::$editor_id,
			)
		);

		$request->set_body_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_cannot_edit', $response, 403 );
	}

	public function test_rest_autosave_published_post() {
		wp_set_current_user( self::$editor_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/json' );

		$current_post = get_post( self::$post_id );

		$autosave_data = $this->set_post_data(
			array(
				'id'      => self::$post_id,
				'content' => 'Updated post \ content',
				'excerpt' => $current_post->post_excerpt,
				'title'   => $current_post->post_title,
			)
		);

		$request->set_body( wp_json_encode( $autosave_data ) );
		$response = rest_get_server()->dispatch( $request );
		$new_data = $response->get_data();

		$this->assertSame( $current_post->ID, $new_data['parent'] );
		$this->assertSame( $current_post->post_title, $new_data['title']['raw'] );
		$this->assertSame( $current_post->post_excerpt, $new_data['excerpt']['raw'] );

		// Updated post_content.
		$this->assertNotSame( $current_post->post_content, $new_data['content']['raw'] );

		$autosave_post = wp_get_post_autosave( self::$post_id );
		$this->assertSame( $autosave_data['title'], $autosave_post->post_title );
		$this->assertSame( $autosave_data['content'], $autosave_post->post_content );
		$this->assertSame( $autosave_data['excerpt'], $autosave_post->post_excerpt );
	}

	public function test_rest_autosave_draft_post_same_author() {
		wp_set_current_user( self::$editor_id );

		$post_data = array(
			'post_content' => 'Test post content',
			'post_title'   => 'Test post title',
			'post_excerpt' => 'Test post excerpt',
		);
		$post_id   = wp_insert_post( $post_data );

		$autosave_data = array(
			'id'      => $post_id,
			'content' => 'Updated post \ content',
			'title'   => 'Updated post title',
		);

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $autosave_data ) );

		$response = rest_get_server()->dispatch( $request );
		$new_data = $response->get_data();
		$post     = get_post( $post_id );

		$this->assertSame( $post_id, $new_data['id'] );
		// The draft post should be updated.
		$this->assertSame( $autosave_data['content'], $new_data['content']['raw'] );
		$this->assertSame( $autosave_data['title'], $new_data['title']['raw'] );
		$this->assertSame( $autosave_data['content'], $post->post_content );
		$this->assertSame( $autosave_data['title'], $post->post_title );

		// Not updated.
		$this->assertSame( $post_data['post_excerpt'], $post->post_excerpt );

		wp_delete_post( $post_id );
	}

	public function test_rest_autosave_draft_post_different_author() {
		wp_set_current_user( self::$editor_id );

		$post_data = array(
			'post_content' => 'Test post content',
			'post_title'   => 'Test post title',
			'post_excerpt' => 'Test post excerpt',
			'post_author'  => self::$editor_id + 1,
		);
		$post_id   = wp_insert_post( $post_data );

		$autosave_data = array(
			'id'      => $post_id,
			'content' => 'Updated post content',
			'excerpt' => $post_data['post_excerpt'],
			'title'   => $post_data['post_title'],
		);

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $autosave_data ) );

		$response     = rest_get_server()->dispatch( $request );
		$new_data     = $response->get_data();
		$current_post = get_post( $post_id );

		$this->assertSame( $current_post->ID, $new_data['parent'] );

		// The draft post shouldn't change.
		$this->assertSame( $current_post->post_title, $post_data['post_title'] );
		$this->assertSame( $current_post->post_content, $post_data['post_content'] );
		$this->assertSame( $current_post->post_excerpt, $post_data['post_excerpt'] );

		$autosave_post = wp_get_post_autosave( $post_id );

		// No changes.
		$this->assertSame( $current_post->post_title, $autosave_post->post_title );
		$this->assertSame( $current_post->post_excerpt, $autosave_post->post_excerpt );

		// Has changes.
		$this->assertSame( $autosave_data['content'], $autosave_post->post_content );

		wp_delete_post( $post_id );
	}

	public function test_get_additional_field_registration() {
		$schema = array(
			'type'        => 'integer',
			'description' => 'Some integer of mine',
			'enum'        => array( 1, 2, 3, 4 ),
			'context'     => array( 'view', 'edit' ),
		);

		register_rest_field(
			'post-revision',
			'my_custom_int',
			array(
				'schema'          => $schema,
				'get_callback'    => array( $this, 'additional_field_get_callback' ),
				'update_callback' => array( $this, 'additional_field_update_callback' ),
			)
		);

		$request = new WP_REST_Request( 'OPTIONS', '/wp/v2/posts/' . self::$post_id . '/autosaves' );

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'my_custom_int', $data['schema']['properties'] );
		$this->assertSame( $schema, $data['schema']['properties']['my_custom_int'] );

		wp_set_current_user( 1 );

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );

		$response = rest_get_server()->dispatch( $request );
		$this->assertArrayHasKey( 'my_custom_int', $response->data );

		global $wp_rest_additional_fields;
		$wp_rest_additional_fields = array();
	}

	public function additional_field_get_callback( $response_data, $field_name ) {
		return get_post_meta( $response_data['id'], $field_name, true );
	}

	public function additional_field_update_callback( $value, $post, $field_name ) {
		update_post_meta( $post->ID, $field_name, $value );
	}

	protected function check_get_autosave_response( $response, $autosave ) {
		if ( $response instanceof WP_REST_Response ) {
			$links    = $response->get_links();
			$response = $response->get_data();
		} else {
			$this->assertArrayHasKey( '_links', $response );
			$links = $response['_links'];
		}

		$this->assertSame( (int) $autosave->post_author, $response['author'] );

		$rendered_content = apply_filters( 'the_content', $autosave->post_content );
		$this->assertSame( $rendered_content, $response['content']['rendered'] );

		$this->assertSame( mysql_to_rfc3339( $autosave->post_date ), $response['date'] ); //@codingStandardsIgnoreLine
		$this->assertSame( mysql_to_rfc3339( $autosave->post_date_gmt ), $response['date_gmt'] ); //@codingStandardsIgnoreLine

		$rendered_guid = apply_filters( 'get_the_guid', $autosave->guid, $autosave->ID );
		$this->assertSame( $rendered_guid, $response['guid']['rendered'] );

		$this->assertSame( $autosave->ID, $response['id'] );
		$this->assertSame( mysql_to_rfc3339( $autosave->post_modified ), $response['modified'] ); //@codingStandardsIgnoreLine
		$this->assertSame( mysql_to_rfc3339( $autosave->post_modified_gmt ), $response['modified_gmt'] ); //@codingStandardsIgnoreLine
		$this->assertSame( $autosave->post_name, $response['slug'] );

		$rendered_title = get_the_title( $autosave->ID );
		$this->assertSame( $rendered_title, $response['title']['rendered'] );

		$parent            = get_post( $autosave->post_parent );
		$parent_controller = new WP_REST_Posts_Controller( $parent->post_type );
		$parent_object     = get_post_type_object( $parent->post_type );
		$parent_base       = ! empty( $parent_object->rest_base ) ? $parent_object->rest_base : $parent_object->name;
		$this->assertSame( rest_url( '/wp/v2/' . $parent_base . '/' . $autosave->post_parent ), $links['parent'][0]['href'] );
	}

	/**
	 * The autosave's postdata should be set up while preparing the response,
	 * so rendered fields reflect the autosave, without leaking into the global
	 * post after the request completes.
	 *
	 * @ticket 65495
	 *
	 * @global int|null $id ID from the set up global post data.
	 *
	 * @covers WP_REST_Autosaves_Controller::prepare_item_for_response
	 */
	public function test_get_item_sets_up_postdata_without_leaking_global_post() {
		global $id;

		// Populate the global $wp_query with the post and set it up.
		wp_set_current_user( self::$editor_id );
		query_posts( array( 'p' => self::$post_id ) );
		the_post();

		// Assert initial state.
		$post = get_post();
		$this->assertInstanceOf( WP_Post::class, $post, 'The global post should be set up before the request.' );
		$this->assertSame( self::$post_id, $post->ID, 'The global post should be the parent post before the request.' );
		$this->assertSame( self::$post_id, $id, 'The global $id should be the parent post ID before the request.' );

		// Make the request to get the autosave.
		$request  = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves/' . self::$autosave_post_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'title', $data );
		$this->assertIsArray( $data['title'] );
		$this->assertSame( get_the_title( self::$autosave_post_id ), $data['title']['rendered'], 'Expected the rendered title to reflect the autosave, proving postdata was set up during preparation.' );

		// The global post is restored to the post that was set before the request.
		$post = get_post();
		$this->assertInstanceOf( WP_Post::class, $post, 'The global post should still be set after the request.' );
		$this->assertSame( self::$post_id, $post->ID, 'The global post should be restored to the post that was set before the request.' );
		$this->assertSame( self::$post_id, $id, 'The global $id should be restored to the post that was set before the request.' );
	}

	public function test_update_item_draft_page_with_parent() {
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/pages/' . self::$child_draft_page_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );

		$params = $this->set_post_data(
			array(
				'id'     => self::$child_draft_page_id,
				'author' => self::$editor_id,
			)
		);

		$request->set_body_params( $params );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( self::$child_draft_page_id, $data['id'] );
		$this->assertSame( self::$parent_page_id, $data['parent'] );
	}

	public function test_schema_validation_is_applied() {
		wp_set_current_user( self::$editor_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/pages/' . self::$draft_page_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/x-www-form-urlencoded' );

		$params = $this->set_post_data(
			array(
				'id'             => self::$draft_page_id,
				'comment_status' => 'garbage',
			)
		);

		$request->set_body_params( $params );

		$response = rest_get_server()->dispatch( $request );
		$this->assertNotSame( 'garbage', get_post( self::$draft_page_id )->comment_status );
	}

	/**
	 * Test ensuring that autosave from the original author doesn't overwrite changes after it has been taken over by a 2nd author.
	 *
	 * @ticket 55659
	 */
	public function test_rest_autosave_draft_post_locked_to_different_author() {

		// Create a post by the editor.
		$post_data = array(
			'post_content' => 'Test post content',
			'post_title'   => 'Test post title',
			'post_excerpt' => 'Test post excerpt',
			'post_author'  => self::$editor_id,
			'post_status'  => 'draft',
		);
		$post_id   = wp_insert_post( $post_data );

		// Set the post lock to the contributor, simulating a takeover of the post.
		wp_set_current_user( self::$contributor_id );
		wp_set_post_lock( $post_id );

		// Update the post with new data from the contributor.
		$updated_post_data = array(
			'ID'           => $post_id,
			'post_content' => 'New post content from the contributor',
			'post_title'   => 'New post title',
		);
		wp_update_post( $updated_post_data );

		// Set the current user to the editor and initiate an autosave with some new data.
		wp_set_current_user( self::$editor_id );
		$autosave_data = array(
			'id'      => $post_id,
			'content' => 'Updated post content',
			'excerpt' => 'A new excerpt to test',
			'title'   => $post_data['post_title'],
		);

		// Initiate an autosave via the REST API as Gutenberg does.
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $autosave_data ) );

		$response = rest_get_server()->dispatch( $request );
		$new_data = $response->get_data();

		// The current version of our test post.
		$current_post = get_post( $post_id );

		// The new data from the autosave should have its parent ID set to the original post ID.
		$this->assertSame( $post_id, $new_data['parent'] );

		// The post title and content should still be the updated versions from the contributor.
		$this->assertSame( $current_post->post_title, $updated_post_data['post_title'] );
		$this->assertSame( $current_post->post_content, $updated_post_data['post_content'] );

		// The excerpt should have stayed the same.
		$this->assertSame( $current_post->post_excerpt, $post_data['post_excerpt'] );

		$autosave_post = wp_get_post_autosave( $post_id );

		// Has changes.
		$this->assertSame( $autosave_data['content'], $autosave_post->post_content );

		wp_delete_post( $post_id );
	}

	/**
	 * @ticket 49532
	 *
	 * @covers WP_REST_Autosaves_Controller::create_post_autosave
	 */
	public function test_rest_autosave_do_not_create_autosave_when_post_is_unchanged() {
		// Create a post by the editor.
		$post_data = array(
			'post_content' => 'Test post content',
			'post_title'   => 'Test post title',
			'post_excerpt' => 'Test post excerpt',
			'post_author'  => self::$editor_id,
			'post_status'  => 'publish',
		);
		$post_id   = wp_insert_post( $post_data );
		wp_set_current_user( self::$editor_id );

		// Make a small change create the initial autosave.
		$autosave_data = array(
			'post_content' => 'Test post content changed',
		);
		$request       = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id . '/autosaves' );
		$request->add_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $autosave_data ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		// Store the first autosave ID.
		$autosave = $response->get_data();

		// Try creating an autosave using the REST endpoint with unchanged content.
		$request->set_body( wp_json_encode( $autosave_data ) );

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $autosave['id'], $data['id'], 'Original autosave was not returned' );
	}

	/**
	 * @dataProvider data_head_request_with_specified_fields_returns_success_response
	 * @ticket 56481
	 *
	 * @param string $path The path to test.
	 */
	public function test_head_request_with_specified_fields_returns_success_response( $path ) {
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'HEAD', sprintf( $path, self::$post_id, self::$autosave_post_id ) );
		$request->set_param( '_fields', 'id' );
		$server   = rest_get_server();
		$response = $server->dispatch( $request );
		add_filter( 'rest_post_dispatch', 'rest_filter_response_fields', 10, 3 );
		$response = apply_filters( 'rest_post_dispatch', $response, $server, $request );
		remove_filter( 'rest_post_dispatch', 'rest_filter_response_fields', 10 );

		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );
	}

	/**
	 * Data provider intended to provide paths for testing HEAD requests.
	 *
	 * @return array
	 */
	public static function data_head_request_with_specified_fields_returns_success_response() {
		return array(
			'get_item request'  => array( '/wp/v2/posts/%d/autosaves/%d' ),
			'get_items request' => array( '/wp/v2/posts/%d' ),
		);
	}

	/**
	 * Creates an autosave on the shared post for each of the extra users.
	 *
	 * @return array<positive-int, int> Autosave ID keyed by the ID of its author.
	 */
	private function create_autosaves_for_extra_users(): array {
		$autosave_ids = array();

		foreach ( self::$extra_users as $i => $user_id ) {
			wp_set_current_user( $user_id );
			$autosave_id = wp_create_post_autosave(
				array(
					'post_content' => "Autosave content {$i}",
					'post_ID'      => self::$post_id,
					'post_type'    => 'post',
				)
			);
			$this->assertIsInt( $autosave_id );

			$autosave_ids[ $user_id ] = $autosave_id;
		}

		return $autosave_ids;
	}

	/**
	 * Sets a post's local and GMT dates directly, so tests can order records
	 * independently of their IDs.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $date    Date in MySQL format.
	 */
	private function set_post_date( int $post_id, string $date ): void {
		global $wpdb;
		$this->assertInstanceOf( wpdb::class, $wpdb );

		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => $date,
				'post_date_gmt' => $date,
			),
			array( 'ID' => $post_id )
		);
		clean_post_cache( $post_id );
	}

	/**
	 * Returns one integer field from each item in a collection response.
	 *
	 * @param WP_REST_Response $response Collection response.
	 * @param string           $field    Field to collect.
	 * @return list<int> The field's value for each item, in response order.
	 */
	private function get_collection_field( WP_REST_Response $response, string $field = 'id' ): array {
		$data = $response->get_data();
		$this->assertIsArray( $data );

		$values = array();
		foreach ( $data as $item ) {
			$this->assertIsArray( $item );
			$this->assertArrayHasKey( $field, $item );
			$this->assertIsInt( $item[ $field ] );

			$values[] = $item[ $field ];
		}

		return $values;
	}

	/**
	 * Tests that the collection is unscoped without an author.
	 *
	 * @ticket 62057
	 */
	public function test_get_items_returns_every_author_by_default(): void {
		$autosave_ids = $this->create_autosaves_for_extra_users();

		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( count( $autosave_ids ) + 1, $this->get_collection_field( $response ), 'The extra users\' autosaves and the one created in set_up should all be returned.' );
	}

	/**
	 * Tests that an author scoped request returns only that author's autosave.
	 *
	 * WordPress stores one autosave per author, so this is the single record
	 * a client reading one user's autosave is after.
	 *
	 * @ticket 62057
	 */
	public function test_get_items_scoped_to_one_author(): void {
		$autosave_ids = $this->create_autosaves_for_extra_users();
		$author_id    = self::$extra_users[1];

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->set_param( 'author', $author_id );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $autosave_ids[ $author_id ] ), $this->get_collection_field( $response ) );
		$this->assertSame( array( $author_id ), $this->get_collection_field( $response, 'author' ) );
	}

	/**
	 * Tests that the author parameter accepts more than one id.
	 *
	 * @ticket 62057
	 */
	public function test_get_items_scoped_to_several_authors(): void {
		$autosave_ids = $this->create_autosaves_for_extra_users();
		$author_ids   = array( self::$extra_users[0], self::$extra_users[2] );

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->set_param( 'author', $author_ids );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSameSets(
			array( $autosave_ids[ $author_ids[0] ], $autosave_ids[ $author_ids[1] ] ),
			$this->get_collection_field( $response )
		);
	}

	/**
	 * Tests that author IDs sent as a query string value are converted to an array.
	 *
	 * @ticket 62057
	 *
	 * @dataProvider data_get_items_author_as_string
	 *
	 * @param positive-int $author_count Number of authors to request.
	 */
	public function test_get_items_accepts_author_as_string( int $author_count ): void {
		$autosave_ids = $this->create_autosaves_for_extra_users();
		$author_ids   = array_slice( self::$extra_users, 0, $author_count );

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->set_query_params( array( 'author' => implode( ',', $author_ids ) ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $author_ids, $request['author'], 'The string should be converted to an array of integers.' );
		$this->assertSameSets(
			array_values( array_intersect_key( $autosave_ids, array_flip( $author_ids ) ) ),
			$this->get_collection_field( $response )
		);
	}

	/**
	 * Data provider for test_get_items_accepts_author_as_string().
	 *
	 * @return array<non-falsy-string, array{ positive-int }>
	 */
	public static function data_get_items_author_as_string(): array {
		return array(
			'one ID'              => array( 1 ),
			'comma-separated IDs' => array( 2 ),
		);
	}

	/**
	 * Tests that an author without an autosave gets an empty collection rather
	 * than somebody else's record.
	 *
	 * @ticket 62057
	 */
	public function test_get_items_for_an_author_with_no_autosave(): void {
		$this->create_autosaves_for_extra_users();

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->set_param( 'author', self::$contributor_id );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data() );
	}

	/**
	 * Tests that revisions newer than the autosave do not displace it.
	 *
	 * Narrowing the underlying revision query by count rather than by author
	 * returns whatever is most recent, which on a post with revision history
	 * is usually not an autosave at all.
	 *
	 * @ticket 62057
	 */
	public function test_get_items_scoped_to_one_author_past_newer_revisions(): void {
		$autosave_ids = $this->create_autosaves_for_extra_users();
		$author_id    = self::$extra_users[0];

		wp_set_current_user( self::$editor_id );
		$updated = wp_update_post(
			array(
				'ID'           => self::$post_id,
				'post_content' => 'A revision made after every autosave.',
			)
		);
		$this->assertSame( self::$post_id, $updated, 'The post should be updated.' );

		// Revisions come back newest first and include autosaves, so skip those to find the one just created.
		$revisions = array_filter(
			wp_get_post_revisions( self::$post_id, array( 'check_enabled' => false ) ),
			/** @param WP_Post|int $revision */
			static function ( $revision ): bool {
				return false === wp_is_post_autosave( $revision );
			}
		);
		$revision = array_first( $revisions );
		$this->assertInstanceOf( WP_Post::class, $revision );
		$this->set_post_date( $revision->ID, '2030-01-01 00:00:00' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->set_param( 'author', $author_id );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $autosave_ids[ $author_id ] ), $this->get_collection_field( $response ) );
	}

	/**
	 * Tests that autosaves still carrying pre-3.6 names are returned.
	 *
	 * @ticket 62057
	 */
	public function test_get_items_includes_legacy_autosave_names(): void {
		global $wpdb;
		$this->assertInstanceOf( wpdb::class, $wpdb );

		$autosave_ids = $this->create_autosaves_for_extra_users();
		$legacy_names = array(
			self::$extra_users[0] => self::$post_id . '-autosave',
			self::$extra_users[1] => self::$post_id . '-autosave-2',
		);

		foreach ( $legacy_names as $user_id => $legacy_name ) {
			$wpdb->update( $wpdb->posts, array( 'post_name' => $legacy_name ), array( 'ID' => $autosave_ids[ $user_id ] ) );
			clean_post_cache( $autosave_ids[ $user_id ] );
		}

		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$ids = $this->get_collection_field( $response );
		foreach ( array_keys( $legacy_names ) as $user_id ) {
			$this->assertContains( $autosave_ids[ $user_id ], $ids, 'An autosave with a legacy name should be returned.' );
		}
	}

	/**
	 * Tests that author IDs below 1 are rejected rather than widening the query.
	 *
	 * @ticket 62057
	 *
	 * @dataProvider data_get_items_rejects_invalid_author
	 *
	 * @param mixed $author Value passed as the author parameter.
	 */
	public function test_get_items_rejects_invalid_author( $author ): void {
		$this->create_autosaves_for_extra_users();

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->set_param( 'author', $author );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	/**
	 * Data provider for test_get_items_rejects_invalid_author().
	 *
	 * @return array<non-falsy-string, array<mixed>>
	 */
	public static function data_get_items_rejects_invalid_author(): array {
		return array(
			'zero'               => array( 0 ),
			'negative'           => array( -1 ),
			'zero in a list'     => array( array( 1, 0 ) ),
			'negative in a list' => array( array( 1, -1 ) ),
		);
	}

	/**
	 * Tests that a repeated author ID returns their autosave once.
	 *
	 * @ticket 62057
	 */
	public function test_get_items_with_repeated_author(): void {
		$autosave_ids = $this->create_autosaves_for_extra_users();
		$author_id    = self::$extra_users[1];

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->set_param( 'author', array( $author_id, $author_id ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $autosave_ids[ $author_id ] ), $this->get_collection_field( $response ) );
	}

	/**
	 * Tests that author scoped results share the unscoped ordering, newest first.
	 *
	 * @ticket 62057
	 */
	public function test_get_items_scoped_to_authors_matches_unscoped_order(): void {
		$autosave_ids = array_values( $this->create_autosaves_for_extra_users() );

		// The oldest ID gets the newest date, and the other two tie on date.
		$this->set_post_date( $autosave_ids[0], '2030-01-02 00:00:00' );
		$this->set_post_date( $autosave_ids[1], '2030-01-01 00:00:00' );
		$this->set_post_date( $autosave_ids[2], '2030-01-01 00:00:00' );

		wp_set_current_user( self::$editor_id );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$response = rest_get_server()->dispatch( $request );
		$expected = array_values(
			array_intersect( $this->get_collection_field( $response ), $autosave_ids )
		);

		$request->set_param( 'author', self::$extra_users );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $expected, $this->get_collection_field( $response ) );
		$this->assertSame(
			array( $autosave_ids[0], $autosave_ids[2], $autosave_ids[1] ),
			$expected,
			'Autosaves should be ordered by date, newest first, then by ID.'
		);
	}

	/**
	 * Tests that only the newest of several stored autosaves for one author is returned.
	 *
	 * @ticket 62057
	 *
	 * @dataProvider data_get_items_with_several_autosaves_for_one_author
	 *
	 * @param non-falsy-string $first_date  Date of the autosave created first.
	 * @param non-falsy-string $second_date Date of the autosave created second.
	 * @param non-negative-int $expected    Index of the autosave expected to be returned.
	 */
	public function test_get_items_with_several_autosaves_for_one_author( string $first_date, string $second_date, int $expected ): void {
		$author_id = self::$extra_users[0];

		wp_set_current_user( $author_id );
		$first_autosave_id = wp_create_post_autosave(
			array(
				'post_content' => 'First autosave.',
				'post_ID'      => self::$post_id,
				'post_type'    => 'post',
			)
		);
		$this->assertIsInt( $first_autosave_id );

		$autosave_ids = array(
			$first_autosave_id,
			// wp_create_post_autosave() updates the existing record, so insert the duplicate directly.
			self::factory()->post->create(
				array(
					'post_type'    => 'revision',
					'post_status'  => 'inherit',
					'post_parent'  => self::$post_id,
					'post_name'    => self::$post_id . '-autosave-v1',
					'post_author'  => $author_id,
					'post_content' => 'Second autosave.',
				)
			),
		);

		$this->set_post_date( $autosave_ids[0], $first_date );
		$this->set_post_date( $autosave_ids[1], $second_date );

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		$request->set_param( 'author', $author_id );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $autosave_ids[ $expected ] ), $this->get_collection_field( $response ) );
	}

	/**
	 * Data provider for test_get_items_with_several_autosaves_for_one_author().
	 *
	 * @return array<non-falsy-string, array{ non-falsy-string, non-falsy-string, non-negative-int }>
	 */
	public static function data_get_items_with_several_autosaves_for_one_author(): array {
		return array(
			'older ID has the newer date' => array( '2030-01-02 00:00:00', '2030-01-01 00:00:00', 0 ),
			'same date, newer ID wins'    => array( '2030-01-01 00:00:00', '2030-01-01 00:00:00', 1 ),
		);
	}

	/**
	 * Tests that query filters do not apply to the autosaves lookup.
	 *
	 * The lookup previously went through get_posts(), which suppresses them.
	 *
	 * @ticket 62057
	 *
	 * @dataProvider data_get_items_is_isolated_from_query_filters
	 *
	 * @param bool $scoped Whether to scope the request to the extra users.
	 */
	public function test_get_items_is_isolated_from_query_filters( bool $scoped ): void {
		$autosave_ids = $this->create_autosaves_for_extra_users();

		$filter_calls = 0;
		$filter       = static function ( string $clause ) use ( &$filter_calls ): string {
			++$filter_calls;
			return $clause . ' AND 1=0';
		};
		add_filter( 'posts_where', $filter );

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$post_id . '/autosaves' );
		if ( $scoped ) {
			$request->set_param( 'author', self::$extra_users );
		}
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 0, $filter_calls, 'The posts_where filter should not run.' );
		$this->assertSameSets(
			array_values( $autosave_ids ),
			array_intersect( $this->get_collection_field( $response ), $autosave_ids )
		);
	}

	/**
	 * Data provider for test_get_items_is_isolated_from_query_filters().
	 *
	 * @return array<non-falsy-string, array{ bool }>
	 */
	public static function data_get_items_is_isolated_from_query_filters(): array {
		return array(
			'unscoped'      => array( false ),
			'author scoped' => array( true ),
		);
	}
}
