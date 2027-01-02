<?php
/**
 * Unit tests covering WP_REST_Font_Collections_Controller functionality.
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 6.5.0
 *
 * @group restapi
 * @group fonts
 * @group font-library
 *
 * @coversDefaultClass WP_REST_Font_Collections_Controller
 */
class Tests_REST_WpRestFontCollectionsController extends WP_Test_REST_Controller_Testcase {
	protected static $admin_id;
	protected static $editor_id;
	protected static $mock_file;


	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		// Clear the font collections.
		$collections = WP_Font_Library::get_instance()->get_font_collections();
		foreach ( $collections as $slug => $collection ) {
			WP_Font_Library::get_instance()->unregister_font_collection( $slug );
		}

		self::$admin_id  = $factory->user->create(
			array(
				'role' => 'administrator',
			)
		);
		self::$editor_id = $factory->user->create(
			array(
				'role' => 'editor',
			)
		);
		self::$mock_file = wp_tempnam( 'my-collection-data-' );
		file_put_contents( self::$mock_file, '{"name": "Mock Collection", "font_families": [ "mock" ], "categories": [ "mock" ] }' );

		wp_register_font_collection(
			'mock-col-slug',
			array(
				'name'          => 'My collection',
				'font_families' => self::$mock_file,
			)
		);
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$admin_id );
		self::delete_user( self::$editor_id );
		wp_unregister_font_collection( 'mock-col-slug' );
		unlink( self::$mock_file );
	}

	/**
	 * @covers WP_REST_Font_Collections_Controller::register_routes
	 */
	public function test_register_routes() {
		$routes = rest_get_server()->get_routes();
		$this->assertCount( 1, $routes['/wp/v2/font-collections'], 'Rest server has not the collections path initialized.' );
		$this->assertCount( 1, $routes['/wp/v2/font-collections/(?P<slug>[\/\w-]+)'], 'Rest server has not the collection path initialized.' );

		$this->assertArrayHasKey( 'GET', $routes['/wp/v2/font-collections'][0]['methods'], 'Rest server has not the GET method for collections initialized.' );
		$this->assertArrayHasKey( 'GET', $routes['/wp/v2/font-collections/(?P<slug>[\/\w-]+)'][0]['methods'], 'Rest server has not the GET method for collection initialized.' );
	}

	/**
	 * @covers WP_REST_Font_Collections_Controller::get_items
	 */
	public function test_get_items() {
		wp_set_current_user( self::$admin_id );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/font-collections' );
		$response = rest_get_server()->dispatch( $request );
		$content  = $response->get_data();
		$this->assertIsArray( $content );
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @covers WP_REST_Font_Collections_Controller::get_items
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_items_should_only_return_valid_collections( $method ) {
		$this->setExpectedIncorrectUsage( 'WP_Font_Collection::load_from_json' );

		wp_set_current_user( self::$admin_id );
		wp_register_font_collection(
			'invalid-collection',
			array(
				'name'          => 'My collection',
				'font_families' => 'invalid-collection-file',
			)
		);

		$request  = new WP_REST_Request( $method, '/wp/v2/font-collections' );
		$response = rest_get_server()->dispatch( $request );
		$content  = $response->get_data();

		wp_unregister_font_collection( 'invalid-collection' );

		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );
		if ( 'HEAD' !== $method ) {
			$this->assertCount( 1, $content, 'The response should only contain valid collections.' );
			return null;
		}

		$this->assertSame( array(), $content, 'The response should be empty.' );
		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'X-WP-Total', $headers, 'The "X-WP-Total" header should be present in the response.' );
		// Includes non-valid collections.
		$this->assertSame( 2, $headers['X-WP-Total'], 'The "X-WP-Total" header value should be equal to 1.' );
	}

	/**
	 * @covers WP_REST_Font_Collections_Controller::get_item
	 */
	public function test_get_item() {
		wp_set_current_user( self::$admin_id );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/font-collections/mock-col-slug' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );

		$response_data = $response->get_data();
		$this->assertArrayHasKey( 'name', $response_data, 'Response data does not have the name key.' );
		$this->assertArrayHasKey( 'slug', $response_data, 'Response data does not have the slug key.' );
		$this->assertArrayHasKey( 'description', $response_data, 'Response data does not have the description key.' );
		$this->assertArrayHasKey( 'font_families', $response_data, 'Response data does not have the font_families key.' );
		$this->assertArrayHasKey( 'categories', $response_data, 'Response data does not have the categories key.' );

		$this->assertIsString( $response_data['name'], 'name is not a string.' );
		$this->assertIsString( $response_data['slug'], 'slug is not a string.' );
		$this->assertIsString( $response_data['description'], 'description is not a string.' );

		$this->assertIsArray( $response_data['font_families'], 'font_families is not an array.' );
		$this->assertIsArray( $response_data['categories'], 'categories is not an array.' );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_item_should_allow_adding_headers_via_filter( $method ) {
		$hook_name = 'rest_prepare_font_collection';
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
		wp_set_current_user( self::$admin_id );
		$request  = new WP_REST_Request( $method, '/wp/v2/font-collections/mock-col-slug' );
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
	 * @covers WP_REST_Font_Collections_Controller::get_item
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_item_invalid_slug( $method ) {
		wp_set_current_user( self::$admin_id );
		$request  = new WP_REST_Request( $method, '/wp/v2/font-collections/non-existing-collection' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_font_collection_not_found', $response, 404 );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @covers WP_REST_Font_Collections_Controller::get_item
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_item_invalid_collection( $method ) {
		$this->setExpectedIncorrectUsage( 'WP_Font_Collection::load_from_json' );

		wp_set_current_user( self::$admin_id );
		$slug = 'invalid-collection';
		wp_register_font_collection(
			$slug,
			array(
				'name'          => 'My collection',
				'font_families' => 'invalid-collection-file',
			)
		);

		$request  = new WP_REST_Request( $method, '/wp/v2/font-collections/' . $slug );
		$response = rest_get_server()->dispatch( $request );

		wp_unregister_font_collection( $slug );

		$this->assertErrorResponse( 'font_collection_json_missing', $response, 500 );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @covers WP_REST_Font_Collections_Controller::get_item
	 * @ticket 56481
	 *
	 * @param string $method The HTTP method to use.
	 */
	public function test_get_item_invalid_id_permission( $method ) {
		$request = new WP_REST_Request( $method, '/wp/v2/font-collections/mock-col-slug' );

		wp_set_current_user( 0 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_read', $response, 401 );

		wp_set_current_user( self::$editor_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_read', $response, 403 );
	}

	/**
	 * @ticket 40538
	 */
	public function test_context_param() {
		// Collection.
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/font-collections' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'] );
		$this->assertSame( array( 'view', 'embed', 'edit' ), $data['endpoints'][0]['args']['context']['enum'] );

		// Single.
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/font-collections/mock-col-slug' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'] );
		$this->assertSame( array( 'view', 'embed', 'edit' ), $data['endpoints'][0]['args']['context']['enum'] );
	}

	/**
	 * Font collections is read-only; create requests should not match a route.
	 *
	 * @ticket 66073
	 */
	public function test_create_item() {
		wp_set_current_user( self::$admin_id );

		$request  = new WP_REST_Request( 'POST', '/wp/v2/font-collections' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	/**
	 * Font collections is read-only; update requests should not match a route.
	 *
	 * @ticket 66073
	 */
	public function test_update_item() {
		wp_set_current_user( self::$admin_id );

		$route = '/wp/v2/font-collections/mock-col-slug';

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', $route ) );
		$this->assertSame( 200, $response->get_status() );

		foreach ( array( 'POST', 'PUT', 'PATCH' ) as $method ) {
			$request  = new WP_REST_Request( $method, $route );
			$response = rest_get_server()->dispatch( $request );

			$this->assertErrorResponse( 'rest_no_route', $response, 404 );
		}
	}

	/**
	 * Font collections is read-only; delete requests should not match a route.
	 *
	 * @ticket 66073
	 */
	public function test_delete_item() {
		wp_set_current_user( self::$admin_id );

		$route = '/wp/v2/font-collections/mock-col-slug';

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', $route ) );
		$this->assertSame( 200, $response->get_status() );

		$request  = new WP_REST_Request( 'DELETE', $route );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	/**
	 * @ticket 40538
	 *
	 * @covers WP_REST_Font_Collections_Controller::prepare_item_for_response
	 */
	public function test_prepare_item() {
		$font_families = array(
			array(
				'font_family_settings' => array(
					'name'       => 'Open Sans',
					'slug'       => 'open-sans',
					'fontFamily' => '"Open Sans", sans-serif',
					'preview'    => 'https://example.com/open-sans.png',
					'fontFace'   => array(
						array(
							'fontFamily' => 'Open Sans',
							'fontStyle'  => 'normal',
							'fontWeight' => '400',
							'src'        => 'https://example.com/open-sans.woff2',
						),
					),
				),
				'categories'           => array( 'sans-serif' ),
			),
		);

		wp_register_font_collection(
			'test-prepare-item',
			array(
				'name'          => 'Test Collection',
				'description'   => 'Test description',
				'font_families' => $font_families,
				'categories'    => array(
					array(
						'name' => 'Sans Serif',
						'slug' => 'sans-serif',
					),
				),
			)
		);

		try {
			$collection = WP_Font_Library::get_instance()->get_font_collection( 'test-prepare-item' );
			$controller = new WP_REST_Font_Collections_Controller();
			$request    = new WP_REST_Request( 'GET', '/wp/v2/font-collections/test-prepare-item' );
			$response   = $controller->prepare_item_for_response( $collection, $request );
		} finally {
			wp_unregister_font_collection( 'test-prepare-item' );
		}

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'test-prepare-item', $data['slug'] );
		$this->assertSame( 'Test Collection', $data['name'] );
		$this->assertSame( 'Test description', $data['description'] );
		$this->assertSame( $font_families, $data['font_families'] );
		$this->assertSame(
			array(
				array(
					'name' => 'Sans Serif',
					'slug' => 'sans-serif',
				),
			),
			$data['categories']
		);

		$links = $response->get_links();
		$this->assertArrayHasKey( 'self', $links );
		$this->assertSame( rest_url( 'wp/v2/font-collections/test-prepare-item' ), $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertSame( rest_url( 'wp/v2/font-collections' ), $links['collection'][0]['href'] );
	}

	/**
	 * @ticket 40538
	 *
	 * @covers WP_REST_Font_Collections_Controller::prepare_item_for_response
	 */
	public function test_prepare_item_limit_fields() {
		$collection = WP_Font_Library::get_instance()->get_font_collection( 'mock-col-slug' );
		$controller = new WP_REST_Font_Collections_Controller();
		$request    = new WP_REST_Request( 'GET', '/wp/v2/font-collections/mock-col-slug' );
		$request->set_param( '_fields', 'slug,name' );

		$response = $controller->prepare_item_for_response( $collection, $request );
		$this->assertSame(
			array(
				'slug' => 'mock-col-slug',
				'name' => 'My collection',
			),
			$response->get_data()
		);
		$this->assertEmpty( $response->get_links() );
	}

	public function test_get_item_schema() {
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/font-collections' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );
		$properties = $data['schema']['properties'];
		$this->assertCount( 5, $properties, 'There should be 5 properties in the response data schema.' );
		$this->assertArrayHasKey( 'slug', $properties, 'The slug property should exist in the response data schema.' );
		$this->assertArrayHasKey( 'name', $properties, 'The name property should exist in the response data schema.' );
		$this->assertArrayHasKey( 'description', $properties, 'The description property should exist in the response data schema.' );
		$this->assertArrayHasKey( 'font_families', $properties, 'The slug font_families should exist in the response data schema.' );
		$this->assertArrayHasKey( 'categories', $properties, 'The categories property should exist in the response data schema.' );
	}

	/**
	 * A very large page number should return an empty list, not a fatal error, when there are no collections.
	 *
	 * @ticket 67153
	 *
	 * @covers WP_REST_Font_Collections_Controller::get_items
	 */
	public function test_get_items_with_very_large_page_and_no_collections() {
		wp_set_current_user( self::$admin_id );

		$library         = WP_Font_Library::get_instance();
		$collection_data = $library->get_font_collection( 'mock-col-slug' )->get_data();
		$library->unregister_font_collection( 'mock-col-slug' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/font-collections' );
		$request->set_param( 'page', PHP_INT_MAX );
		$response = rest_get_server()->dispatch( $request );

		$library->register_font_collection( 'mock-col-slug', $collection_data );

		$this->assertSame( 200, $response->get_status(), 'The response status should be 200.' );
		$this->assertSame( array(), $response->get_data(), 'The response should be an empty list.' );
	}
}
