<?php
/**
 * Unit tests covering WP_REST_Comment_Types_Controller functionality.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi
 * @group comment
 *
 * @covers WP_REST_Comment_Types_Controller
 */
class WP_Test_REST_Comment_Types_Controller extends WP_Test_REST_Controller_Testcase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	protected static $admin_id;

	/**
	 * Subscriber user ID.
	 *
	 * @var int
	 */
	protected static $subscriber_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$admin_id      = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$subscriber_id = $factory->user->create( array( 'role' => 'subscriber' ) );
	}

	public static function wpTearDownAfterClass(): void {
		self::delete_user( self::$admin_id );
		self::delete_user( self::$subscriber_id );
	}

	/**
	 * @ticket 35214
	 */
	public function test_register_routes(): void {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/wp/v2/comment-types', $routes );
		$this->assertArrayHasKey( '/wp/v2/comment-types/(?P<type>[\w-]+)', $routes );
	}

	/**
	 * @ticket 35214
	 */
	public function test_context_param(): void {
		// Collection.
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/comment-types' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'] );
		$this->assertSameSets( array( 'view', 'edit', 'embed' ), $data['endpoints'][0]['args']['context']['enum'] );
		// Single.
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/comment-types/comment' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'] );
		$this->assertSameSets( array( 'view', 'edit', 'embed' ), $data['endpoints'][0]['args']['context']['enum'] );
	}

	/**
	 * @ticket 35214
	 */
	public function test_get_items(): void {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$response = rest_get_server()->dispatch( $request );

		$data          = $response->get_data();
		$comment_types = get_comment_types( array( 'show_in_rest' => true ), 'objects' );
		$this->assertCount( count( $comment_types ), $data );
		$this->assertSame( $comment_types['comment']->name, $data['comment']['slug'] );
		$this->check_comment_type_obj( 'view', $comment_types['comment'], $data['comment'], $data['comment']['_links'] );
		$this->assertArrayHasKey( 'pingback', $data );
		$this->assertArrayHasKey( 'trackback', $data );
	}

	/**
	 * The note-only `note` and `reaction` types are not exposed.
	 *
	 * @ticket 35214
	 */
	public function test_get_items_excludes_non_rest_types(): void {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayNotHasKey( 'note', $data );
		$this->assertArrayNotHasKey( 'reaction', $data );
	}

	/**
	 * @ticket 35214
	 */
	public function test_get_items_includes_registered_custom_type(): void {
		register_comment_type( 'review', array( 'public' => true ) );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'review', $data );
	}

	/**
	 * @ticket 35214
	 */
	public function test_get_items_excludes_custom_type_opted_out_of_rest(): void {
		register_comment_type(
			'review',
			array(
				'public'       => true,
				'show_in_rest' => false,
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayNotHasKey( 'review', $data );
	}

	/**
	 * @ticket 35214
	 *
	 * @dataProvider data_readable_http_methods
	 *
	 * @param string $method HTTP method to use.
	 */
	public function test_get_items_invalid_permission_for_context( string $method ): void {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( $method, '/wp/v2/comment-types' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_view', $response, 401 );
	}

	/**
	 * Data provider intended to provide HTTP method names for testing GET and HEAD requests.
	 *
	 * @return array<string, string[]>
	 */
	public static function data_readable_http_methods(): array {
		return array(
			'GET request'  => array( 'GET' ),
			'HEAD request' => array( 'HEAD' ),
		);
	}

	/**
	 * @ticket 35214
	 */
	public function test_get_item(): void {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types/comment' );
		$response = rest_get_server()->dispatch( $request );
		$this->check_comment_type_object_response( 'view', $response );
	}

	/**
	 * @ticket 35214
	 *
	 * @dataProvider data_readable_http_methods
	 *
	 * @param string $method HTTP method to use.
	 */
	public function test_get_item_invalid_type( string $method ): void {
		$request  = new WP_REST_Request( $method, '/wp/v2/comment-types/invalid' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_type_invalid', $response, 404 );
	}

	/**
	 * A hidden type must be indistinguishable from an unregistered one, for any user.
	 *
	 * @ticket 66731
	 *
	 * @dataProvider data_readable_http_methods
	 *
	 * @param string $method HTTP method to use.
	 */
	public function test_get_item_non_rest_type_matches_invalid_type( string $method ): void {
		$hidden  = rest_get_server()->dispatch( new WP_REST_Request( $method, '/wp/v2/comment-types/note' ) );
		$invalid = rest_get_server()->dispatch( new WP_REST_Request( $method, '/wp/v2/comment-types/does-not-exist' ) );

		$this->assertErrorResponse( 'rest_type_invalid', $hidden, 404 );
		$this->assertSame( $invalid->get_status(), $hidden->get_status() );
		$this->assertSame( $invalid->get_data(), $hidden->get_data() );

		wp_set_current_user( self::$admin_id );
		$request = new WP_REST_Request( $method, '/wp/v2/comment-types/note' );
		$request->set_param( 'context', 'edit' );

		$this->assertErrorResponse( 'rest_type_invalid', rest_get_server()->dispatch( $request ), 404 );
	}

	/**
	 * @ticket 66731
	 */
	public function test_type_excluded_by_default_is_hidden(): void {
		register_comment_type( 'wp_tests_excluded', array( 'exclude_by_default' => true ) );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/comment-types' ) );
		$data     = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertArrayNotHasKey( 'wp_tests_excluded', $data );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/comment-types/wp_tests_excluded' ) );
		$this->assertErrorResponse( 'rest_type_invalid', $response, 404 );
	}

	/**
	 * @ticket 35214
	 */
	public function test_get_item_edit_context_requires_permission(): void {
		wp_set_current_user( self::$subscriber_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types/comment' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_forbidden_context', $response, 403 );
	}

	/**
	 * An anonymous edit-context request is rejected with 401 before the type is resolved.
	 *
	 * This deliberately diverges from the post types controller, which resolves the type
	 * first and returns 404 for unknown types: here the permission callback runs before
	 * the route callback, so authentication is always demanded first.
	 *
	 * @ticket 35214
	 */
	public function test_get_item_edit_context_as_anonymous_returns_401(): void {
		wp_set_current_user( 0 );

		// A known type.
		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types/comment' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_forbidden_context', $response, 401 );

		// An unknown type: still 401, not 404.
		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types/unknown' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_forbidden_context', $response, 401 );
	}

	/**
	 * @ticket 35214
	 */
	public function test_get_item_with_fields_limits_response_keys(): void {
		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types/comment' );
		$request->set_param( '_fields', 'slug' );
		$server   = rest_get_server();
		$response = $server->dispatch( $request );
		add_filter( 'rest_post_dispatch', 'rest_filter_response_fields', 10, 3 );
		/** This filter is documented in wp-includes/rest-api/class-wp-rest-server.php */
		$response = apply_filters( 'rest_post_dispatch', $response, $server, $request );
		remove_filter( 'rest_post_dispatch', 'rest_filter_response_fields', 10 );

		$this->assertSame( array( 'slug' ), array_keys( $response->get_data() ) );
	}

	/**
	 * Tests that `_fields` filters each entry of the collection, not its comment type keys.
	 *
	 * @ticket 66731
	 *
	 * @dataProvider data_get_items_with_fields_limits_each_entry
	 *
	 * @param string   $fields        The `_fields` value.
	 * @param string[] $expected_keys The keys expected in each entry.
	 */
	public function test_get_items_with_fields_limits_each_entry( string $fields, array $expected_keys ): void {
		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$request->set_param( '_fields', $fields );
		$server   = rest_get_server();
		$response = rest_filter_response_fields( $server->dispatch( $request ), $server, $request );
		$data     = $response->get_data();

		$this->assertIsArray( $data );
		$this->assertSame(
			array_keys( get_comment_types( array( 'show_in_rest' => true ) ) ),
			array_keys( $data ),
			'Every exposed comment type should stay in the collection.'
		);
		foreach ( $data as $name => $entry ) {
			$this->assertIsArray( $entry );
			$this->assertSame( $expected_keys, array_keys( $entry ), 'Unexpected keys for the ' . print_r( $name, true ) . ' entry.' );
		}
		$this->assertIsArray( $data['comment'] );
		$this->assertSame( 'comment', $data['comment']['slug'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	public static function data_get_items_with_fields_limits_each_entry(): array {
		return array(
			'one field'        => array( 'slug', array( 'slug' ) ),
			'two fields'       => array( 'slug,name', array( 'name', 'slug' ) ),
			'field with links' => array( 'slug,_links', array( 'slug', '_links' ) ),
		);
	}

	/**
	 * Tests that a collection request only runs the additional field callbacks it asks for.
	 *
	 * @ticket 66731
	 */
	public function test_get_items_with_fields_skips_callbacks_of_other_fields(): void {
		$calls = array(
			'requested_field' => 0,
			'other_field'     => 0,
		);

		foreach ( array_keys( $calls ) as $field_name ) {
			register_rest_field(
				'comment-type',
				$field_name,
				array(
					'get_callback' => static function () use ( &$calls, $field_name ): string {
						++$calls[ $field_name ];
						return 'custom value';
					},
					'schema'       => array( 'type' => 'string' ),
				)
			);
		}

		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$request->set_param( '_fields', 'slug,requested_field' );
		$server   = rest_get_server();
		$response = rest_filter_response_fields( $server->dispatch( $request ), $server, $request );
		$data     = $response->get_data();

		$GLOBALS['wp_rest_additional_fields'] = array();

		$this->assertIsArray( $data );
		$this->assertSame(
			array(
				'slug'            => 'comment',
				'requested_field' => 'custom value',
			),
			$data['comment']
		);
		$this->assertSame( count( $data ), $calls['requested_field'], 'The requested field should be prepared once per type.' );
		$this->assertSame( 0, $calls['other_field'], 'A field that was not requested should not be prepared.' );
	}

	/**
	 * Tests that `_fields` can select a key added by the `rest_prepare_comment_type` filter.
	 *
	 * @ticket 66731
	 */
	public function test_get_items_with_fields_keeps_requested_keys_added_by_filter(): void {
		add_filter(
			'rest_prepare_comment_type',
			static function ( WP_REST_Response $response ): WP_REST_Response {
				$response->set_data( array_merge( (array) $response->get_data(), array( 'added' => 'filtered' ) ) );
				return $response;
			}
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$request->set_param( '_fields', 'added' );
		$server   = rest_get_server();
		$response = rest_filter_response_fields( $server->dispatch( $request ), $server, $request );
		$data     = $response->get_data();

		$this->assertIsArray( $data );
		$this->assertSame( array( 'added' => 'filtered' ), $data['comment'] );
	}

	/**
	 * Tests that a nested `_fields` value selects a single label.
	 *
	 * @ticket 66731
	 *
	 * @dataProvider data_nested_label_field_paths
	 *
	 * @param string $path          The path to test.
	 * @param bool   $is_collection Whether the path returns the collection.
	 */
	public function test_nested_fields_limit_labels( string $path, bool $is_collection ): void {
		wp_set_current_user( self::$admin_id );

		$request = new WP_REST_Request( 'GET', $path );
		$request->set_param( 'context', 'edit' );
		$request->set_param( '_fields', 'labels.name' );
		$server   = rest_get_server();
		$response = rest_filter_response_fields( $server->dispatch( $request ), $server, $request );
		$data     = $response->get_data();

		$this->assertIsArray( $data );

		$comment_type = get_comment_type_object( 'comment' );
		$this->assertInstanceOf( WP_Comment_Type::class, $comment_type );
		$this->assertSame(
			array( 'labels' => array( 'name' => $comment_type->labels->name ) ),
			$is_collection ? $data['comment'] : $data
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function data_nested_label_field_paths(): array {
		return array(
			'collection'  => array( '/wp/v2/comment-types', true ),
			'single item' => array( '/wp/v2/comment-types/comment', false ),
		);
	}

	/**
	 * Tests that labels are still encoded as a JSON object with every label.
	 *
	 * @ticket 66731
	 */
	public function test_labels_are_encoded_as_a_json_object(): void {
		wp_set_current_user( self::$admin_id );

		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types/comment' );
		$request->set_param( 'context', 'edit' );
		$data = rest_get_server()->dispatch( $request )->get_data();

		$comment_type = get_comment_type_object( 'comment' );
		$this->assertInstanceOf( WP_Comment_Type::class, $comment_type );
		$this->assertIsArray( $data );
		$this->assertSame( wp_json_encode( $comment_type->labels ), wp_json_encode( $data['labels'] ) );
	}

	/**
	 * @ticket 35214
	 */
	public function test_additional_field_registered_for_comment_type_is_included(): void {
		register_rest_field(
			'comment-type',
			'my_custom_field',
			array(
				'get_callback' => static function () {
					return 'custom value';
				},
				'schema'       => array( 'type' => 'string' ),
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types/comment' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'my_custom_field', $data );
		$this->assertSame( 'custom value', $data['my_custom_field'] );

		global $wp_rest_additional_fields;
		$wp_rest_additional_fields = array();
	}

	/**
	 * In the edit context, labels are returned for every exposed type, and the
	 * 'note' type stays hidden even from users who can moderate comments.
	 *
	 * @ticket 35214
	 */
	public function test_get_items_edit_context_returns_labels_and_still_excludes_note(): void {
		wp_set_current_user( self::$admin_id );
		register_comment_type(
			'review',
			array(
				'label'  => 'Reviews',
				'public' => true,
			)
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'review', $data );
		$this->assertArrayNotHasKey( 'note', $data );

		foreach ( $data as $slug => $item ) {
			$this->assertArrayHasKey( 'labels', $item, "Labels missing for '{$slug}' in edit context." );
		}
	}

	/**
	 * @ticket 35214
	 */
	public function test_get_item_edit_context_returns_labels(): void {
		wp_set_current_user( self::$admin_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types/comment' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$this->check_comment_type_object_response( 'edit', $response );
	}

	/**
	 * @ticket 35214
	 */
	public function test_create_item(): void {
		/** Comment types can't be created */
		$request  = new WP_REST_Request( 'POST', '/wp/v2/comment-types' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * @ticket 35214
	 */
	public function test_update_item(): void {
		/** Comment types can't be updated */
		$request  = new WP_REST_Request( 'POST', '/wp/v2/comment-types/comment' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * @ticket 35214
	 */
	public function test_delete_item(): void {
		/** Comment types can't be deleted */
		$request  = new WP_REST_Request( 'DELETE', '/wp/v2/comment-types/comment' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * @ticket 35214
	 */
	public function test_prepare_item(): void {
		$obj = get_comment_type_object( 'comment' );
		$this->assertInstanceOf( WP_Comment_Type::class, $obj );
		$endpoint = new WP_REST_Comment_Types_Controller();
		$request  = new WP_REST_Request();
		$request->set_param( 'context', 'view' );
		$response = $endpoint->prepare_item_for_response( $obj, $request );
		$this->check_comment_type_obj( 'view', $obj, $response->get_data(), $response->get_links() );
	}

	/**
	 * @ticket 35214
	 */
	public function test_get_item_schema(): void {
		$request    = new WP_REST_Request( 'OPTIONS', '/wp/v2/comment-types' );
		$response   = rest_get_server()->dispatch( $request );
		$data       = $response->get_data();
		$properties = $data['schema']['properties'];
		$this->assertCount( 6, $properties );
		$this->assertArrayHasKey( 'name', $properties );
		$this->assertArrayHasKey( 'public', $properties );
		$this->assertArrayHasKey( 'exclude_by_default', $properties );
		$this->assertArrayHasKey( 'slug', $properties );
		$this->assertArrayHasKey( 'description', $properties );
		$this->assertArrayHasKey( 'labels', $properties );
	}

	/**
	 * The `api.w.org/items` link should point at the type-filtered comments collection.
	 *
	 * @ticket 35214
	 */
	public function test_get_item_links_to_filtered_comments_collection(): void {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types/comment' );
		$response = rest_get_server()->dispatch( $request );
		$links    = test_rest_expand_compact_links( $response->get_links() );

		$this->assertArrayHasKey( 'https://api.w.org/items', $links );
		$this->assertSame(
			add_query_arg( 'type', 'comment', rest_url( 'wp/v2/comments' ) ),
			$links['https://api.w.org/items'][0]['href']
		);
	}

	/**
	 * A HEAD request to the collection should succeed without preparing any item data.
	 *
	 * @ticket 56481
	 */
	public function test_get_items_with_head_request_should_not_prepare_comment_types_data(): void {
		$request   = new WP_REST_Request( 'HEAD', '/wp/v2/comment-types' );
		$hook_name = 'rest_prepare_comment_type';
		$filter    = new MockAction();
		$callback  = array( $filter, 'filter' );
		add_filter( $hook_name, $callback );
		$response = rest_get_server()->dispatch( $request );
		remove_filter( $hook_name, $callback );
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
	public function test_get_item_should_allow_adding_headers_via_filter( string $method ): void {
		$request = new WP_REST_Request( $method, '/wp/v2/comment-types/comment' );

		$hook_name = 'rest_prepare_comment_type';
		$filter    = new MockAction();
		$callback  = array( $filter, 'filter' );
		add_filter( $hook_name, $callback );
		$header_filter = new class() {
			public static function add_custom_header( WP_REST_Response $response ): WP_REST_Response {
				$response->header( 'X-Test-Header', 'Test' );

				return $response;
			}
		};
		add_filter( $hook_name, array( $header_filter, 'add_custom_header' ) );
		$response = rest_get_server()->dispatch( $request );
		remove_filter( $hook_name, $callback );
		remove_filter( $hook_name, array( $header_filter, 'add_custom_header' ) );

		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );
		$this->assertSame( 1, $filter->get_call_count(), 'The "' . $hook_name . '" filter should be called once.' );
		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'X-Test-Header', $headers, 'The "X-Test-Header" header should be present in the response.' );
		$this->assertSame( 'Test', $headers['X-Test-Header'], 'The "X-Test-Header" header value should be equal to "Test".' );
		if ( 'HEAD' !== $method ) {
			return;
		}
		$this->assertSame( array(), $response->get_data(), 'The server should not generate a body in response to a HEAD request.' );
	}

	/**
	 * @dataProvider data_head_request_with_specified_fields_returns_success_response
	 * @ticket 56481
	 *
	 * @param string $path The path to test.
	 */
	public function test_head_request_with_specified_fields_returns_success_response( string $path ): void {
		$request = new WP_REST_Request( 'HEAD', $path );
		$request->set_param( '_fields', 'slug' );
		$server   = rest_get_server();
		$response = $server->dispatch( $request );
		add_filter( 'rest_post_dispatch', 'rest_filter_response_fields', 10, 3 );
		/** This filter is documented in wp-includes/rest-api/class-wp-rest-server.php */
		$response = apply_filters( 'rest_post_dispatch', $response, $server, $request );
		remove_filter( 'rest_post_dispatch', 'rest_filter_response_fields', 10 );

		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );
	}

	/**
	 * Data provider intended to provide paths for testing HEAD requests.
	 *
	 * @return array<string, string[]>
	 */
	public static function data_head_request_with_specified_fields_returns_success_response(): array {
		return array(
			'get_item request'  => array( '/wp/v2/comment-types/comment' ),
			'get_items request' => array( '/wp/v2/comment-types' ),
		);
	}

	/**
	 * The subscriber case for the collection, matching the single-item route: authenticated
	 * but without the capability is a 403, where anonymous is a 401.
	 *
	 * @ticket 35214
	 */
	public function test_get_items_edit_context_requires_permission(): void {
		wp_set_current_user( self::$subscriber_id );

		$request = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_cannot_view', $response, 403 );
	}

	/**
	 * show_in_rest is only a default, so a non-public type that opts in explicitly
	 * is discoverable. This is the direction the exclusion tests do not cover.
	 *
	 * @ticket 35214
	 */
	public function test_non_public_type_with_show_in_rest_is_exposed(): void {
		register_comment_type(
			'wp_tests_hidden',
			array(
				'label'        => 'Hidden',
				'public'       => false,
				'show_in_rest' => true,
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey(
			'wp_tests_hidden',
			$response->get_data(),
			'A non-public type that opts into REST should be listed.'
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types/wp_tests_hidden' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), 'It should also be readable as a single item.' );
		$this->assertSame( 'wp_tests_hidden', $response->get_data()['slug'] );
	}

	/**
	 * Clients read the flags to hide excluded types without hard-coding their names.
	 *
	 * @ticket 66731
	 */
	public function test_get_item_exposes_public_and_exclude_by_default_flags(): void {
		register_comment_type(
			'wp_tests_excluded',
			array(
				'label'              => 'Excluded',
				'public'             => false,
				'exclude_by_default' => true,
				'show_in_rest'       => true,
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/comment-types/wp_tests_excluded' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $data['public'] );
		$this->assertTrue( $data['exclude_by_default'] );
	}

	/**
	 * Asserts that response data and links match a comment type object.
	 *
	 * @param string          $context          Request context.
	 * @param WP_Comment_Type $comment_type_obj Comment type object.
	 * @param array<mixed>    $data             Response data.
	 * @param array<mixed>    $links            Response links.
	 */
	protected function check_comment_type_obj( string $context, WP_Comment_Type $comment_type_obj, array $data, array $links ): void {
		$this->assertSame( $comment_type_obj->label, $data['name'] );
		$this->assertSame( $comment_type_obj->name, $data['slug'] );
		$this->assertSame( $comment_type_obj->description, $data['description'] );
		$this->assertSame( $comment_type_obj->public, $data['public'] );
		$this->assertSame( $comment_type_obj->exclude_by_default, $data['exclude_by_default'] );

		$links = test_rest_expand_compact_links( $links );
		$this->assertSame( rest_url( 'wp/v2/comment-types' ), $links['collection'][0]['href'] );
		$this->assertArrayHasKey( 'https://api.w.org/items', $links );

		if ( 'edit' === $context ) {
			$this->assertSame( (array) $comment_type_obj->labels, (array) $data['labels'] );
		} else {
			$this->assertArrayNotHasKey( 'labels', $data );
		}
	}

	protected function check_comment_type_object_response( string $context, WP_REST_Response $response, string $comment_type = 'comment' ): void {
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$obj  = get_comment_type_object( $comment_type );
		$this->assertInstanceOf( WP_Comment_Type::class, $obj );
		$this->check_comment_type_obj( $context, $obj, $data, $response->get_links() );
	}
}
