<?php
/**
 * Unit tests covering WP_REST_Terms_Controller functionality, used for
 * Categories.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi
 */
class WP_Test_REST_Categories_Controller extends WP_Test_REST_Controller_Testcase {
	protected static $administrator;
	protected static $contributor;
	protected static $subscriber;

	protected static $category_ids     = array();
	protected static $total_categories = 30;
	protected static $per_page         = 50;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$administrator = $factory->user->create(
			array(
				'role' => 'administrator',
			)
		);
		self::$contributor   = $factory->user->create(
			array(
				'role' => 'subscriber',
			)
		);
		self::$subscriber    = $factory->user->create(
			array(
				'role' => 'subscriber',
			)
		);

		// Set up categories for pagination tests.
		for ( $i = 0; $i < self::$total_categories - 1; $i++ ) {
			self::$category_ids[] = $factory->category->create(
				array(
					'name' => "Category {$i}",
				)
			);
		}
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$administrator );
		self::delete_user( self::$subscriber );

		// Remove categories for pagination tests.
		foreach ( self::$category_ids as $category_id ) {
			wp_delete_term( $category_id, 'category' );
		}
	}

	public function set_up() {
		parent::set_up();

		register_meta(
			'term',
			'test_single',
			array(
				'show_in_rest' => true,
				'single'       => true,
				'type'         => 'string',
			)
		);
		register_meta(
			'term',
			'test_multi',
			array(
				'show_in_rest' => true,
				'single'       => false,
				'type'         => 'string',
			)
		);
		register_term_meta(
			'category',
			'test_cat_single',
			array(
				'show_in_rest' => true,
				'single'       => true,
				'type'         => 'string',
			)
		);
		register_term_meta(
			'category',
			'test_cat_multi',
			array(
				'show_in_rest' => true,
				'single'       => false,
				'type'         => 'string',
			)
		);
		register_term_meta(
			'post_tag',
			'test_tag_meta',
			array(
				'show_in_rest' => true,
				'single'       => true,
				'type'         => 'string',
			)
		);
	}

	public function test_register_routes() {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/wp/v2/categories', $routes );
		$this->assertArrayHasKey( '/wp/v2/categories/(?P<id>[\d]+)', $routes );
	}

	public function test_context_param() {
		// Collection.
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/categories' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array( 'v1' => true ), $data['endpoints'][0]['allow_batch'] );
		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'] );
		$this->assertSameSets( array( 'view', 'embed', 'edit' ), $data['endpoints'][0]['args']['context']['enum'] );
		// Single.
		$category1 = self::factory()->category->create( array( 'name' => 'Season 5' ) );
		$request   = new WP_REST_Request( 'OPTIONS', '/wp/v2/categories/' . $category1 );
		$response  = rest_get_server()->dispatch( $request );
		$data      = $response->get_data();
		$this->assertSame( array( 'v1' => true ), $data['endpoints'][0]['allow_batch'] );
		$this->assertSame( 'view', $data['endpoints'][0]['args']['context']['default'] );
		$this->assertSameSets( array( 'view', 'embed', 'edit' ), $data['endpoints'][0]['args']['context']['enum'] );
	}

	public function test_registered_query_params() {
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/categories' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$keys     = array_keys( $data['endpoints'][0]['args'] );
		sort( $keys );
		$this->assertSame(
			array(
				'context',
				'exclude',
				'hide_empty',
				'include',
				'order',
				'orderby',
				'page',
				'parent',
				'per_page',
				'post',
				'search',
				'slug',
			),
			$keys
		);
	}

	public function test_get_items() {
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', self::$per_page );
		$response = rest_get_server()->dispatch( $request );
		$this->check_get_taxonomy_terms_response( $response );
	}

	public function test_get_items_invalid_permission_for_context() {
		wp_set_current_user( 0 );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_forbidden_context', $response, 401 );
	}

	/**
	 * @ticket 58461
	 * @dataProvider data_readable_http_methods
	 *
	 * @param string $method HTTP method to use.
	 */
	public function test_get_items_hide_empty_with_filtered_number_zero( $method ) {
		$parent_id = self::factory()->category->create();
		$child_id  = self::factory()->category->create( array( 'parent' => $parent_id ) );
		self::factory()->post->create(
			array(
				'post_status'   => 'publish',
				'post_category' => array( $child_id ),
			)
		);

		$expected_ids = array( $parent_id, $child_id );
		$request      = new WP_REST_Request( $method, '/wp/v2/categories' );
		$request->set_param( 'include', $expected_ids );
		$request->set_param( 'hide_empty', true );
		$request->set_param( 'per_page', 1 );
		$request->set_param( 'page', 2 );

		add_filter(
			'rest_category_query',
			static function ( $args ) {
				$args['number'] = 0;
				return $args;
			}
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		if ( 'HEAD' === $method ) {
			$this->assertSame( array(), $response->get_data(), 'A HEAD response should have no body.' );
		} else {
			$this->assertSameSets( $expected_ids, wp_list_pluck( $response->get_data(), 'id' ), 'Every matching category should be returned.' );
		}
		$headers = $response->get_headers();
		$this->assertSame( 2, $headers['X-WP-Total'], 'The total should count every matching category.' );
		$this->assertSame( 1, $headers['X-WP-TotalPages'], 'There should be a single page without a limit.' );
		$this->assertArrayNotHasKey( 'Link', $headers, 'A single page should have no pagination links.' );
	}

	public function test_get_items_hide_empty_arg() {
		$post_id   = self::factory()->post->create();
		$category1 = self::factory()->category->create( array( 'name' => 'Season 5' ) );
		$category2 = self::factory()->category->create( array( 'name' => 'The Be Sharps' ) );

		$total_categories = self::$total_categories + 2;

		wp_set_object_terms( $post_id, array( $category1, $category2 ), 'category' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', self::$per_page );
		$request->set_param( 'hide_empty', true );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertCount( 2, $data );
		$this->assertSame( 'Season 5', $data[0]['name'] );
		$this->assertSame( 'The Be Sharps', $data[1]['name'] );

		// Confirm the empty category "Uncategorized" category appears.
		$request->set_param( 'hide_empty', 'false' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertCount( $total_categories, $data );
	}

	/**
	 * @ticket 66903
	 */
	public function test_get_items_hide_empty_counts_empty_parent_with_used_child() {
		$post_id = self::factory()->post->create();
		$parent  = self::factory()->category->create( array( 'name' => 'Empty Parent' ) );
		$child   = self::factory()->category->create(
			array(
				'name'   => 'Used Child',
				'parent' => $parent,
			)
		);
		$other   = self::factory()->category->create( array( 'name' => 'Used Other' ) );

		wp_set_object_terms( $post_id, array( $child, $other ), 'category' );

		$expected_ids = array( $parent, $child, $other );
		sort( $expected_ids );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'hide_empty', true );
		$request->set_param( 'per_page', self::$per_page );
		$response   = rest_get_server()->dispatch( $request );
		$listed_ids = wp_list_pluck( $response->get_data(), 'id' );
		sort( $listed_ids );

		$this->assertSame( $expected_ids, $listed_ids, 'The empty parent of a used child should be listed.' );
		$this->assertSame( count( $expected_ids ), $response->get_headers()['X-WP-Total'], 'X-WP-Total should count every listed term.' );

		$request->set_param( 'per_page', 1 );
		$seen_ids = array();
		$page     = 1;
		do {
			$request->set_param( 'page', $page );
			$response    = rest_get_server()->dispatch( $request );
			$headers     = $response->get_headers();
			$seen_ids    = array_merge( $seen_ids, wp_list_pluck( $response->get_data(), 'id' ) );
			$total_pages = $headers['X-WP-TotalPages'];
			++$page;
		} while ( $page <= $total_pages );
		sort( $seen_ids );

		$this->assertSame( $expected_ids, $seen_ids, 'Walking every page should return every listed term.' );
		$this->assertSame( count( $seen_ids ), $headers['X-WP-Total'], 'X-WP-Total should match the terms seen across pages.' );
		$this->assertSame( count( $seen_ids ), $total_pages, 'X-WP-TotalPages should cover every listed term.' );

		$head_request = new WP_REST_Request( 'HEAD', '/wp/v2/categories' );
		$head_request->set_param( 'hide_empty', true );
		$head_request->set_param( 'per_page', 1 );
		$head_headers = rest_get_server()->dispatch( $head_request )->get_headers();

		$this->assertSame( count( $expected_ids ), $head_headers['X-WP-Total'], 'A HEAD request should report the same total.' );
	}

	/**
	 * @ticket 66903
	 */
	public function test_get_items_hide_empty_with_post_arg_counts_post_terms() {
		$post_id = self::factory()->post->create();
		$parent  = self::factory()->category->create( array( 'name' => 'Empty Parent' ) );
		$child   = self::factory()->category->create(
			array(
				'name'   => 'Used Child',
				'parent' => $parent,
			)
		);
		$other   = self::factory()->category->create( array( 'name' => 'Used Other' ) );

		wp_set_object_terms( $post_id, array( $child, $other ), 'category' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'post', $post_id );
		$request->set_param( 'hide_empty', true );
		$request->set_param( 'per_page', 1 );
		$response = rest_get_server()->dispatch( $request );
		$headers  = $response->get_headers();
		$seen_ids = wp_list_pluck( $response->get_data(), 'id' );

		$this->assertSame( 2, $headers['X-WP-Total'], 'X-WP-Total should count the terms of the post.' );
		$this->assertSame( 2, $headers['X-WP-TotalPages'], 'X-WP-TotalPages should cover the terms of the post.' );

		$request->set_param( 'page', 2 );
		$response = rest_get_server()->dispatch( $request );
		$seen_ids = array_merge( $seen_ids, wp_list_pluck( $response->get_data(), 'id' ) );
		sort( $seen_ids );

		$expected_ids = array( $child, $other );
		sort( $expected_ids );

		$this->assertSame( $expected_ids, $seen_ids, 'Walking both pages should return the terms of the post.' );
	}

	/**
	 * @ticket 66903
	 */
	public function test_get_items_hide_empty_queues_term_meta_of_requested_page_only() {
		$post_id      = self::factory()->post->create();
		$category_ids = array(
			self::factory()->category->create( array( 'name' => 'Used A' ) ),
			self::factory()->category->create( array( 'name' => 'Used B' ) ),
			self::factory()->category->create( array( 'name' => 'Used C' ) ),
		);

		wp_set_object_terms( $post_id, $category_ids, 'category' );

		$queued = array();
		add_action(
			'metadata_lazyloader_queued_objects',
			static function ( $object_ids, $object_type ) use ( &$queued ) {
				if ( 'term' === $object_type ) {
					$queued = array_merge( $queued, $object_ids );
				}
			},
			10,
			2
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'hide_empty', true );
		$request->set_param( 'per_page', 1 );
		$request->set_param( 'page', 2 );

		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( array( $category_ids[1] ), wp_list_pluck( $response->get_data(), 'id' ), 'The second page should list the second category.' );
		$this->assertSame( array( $category_ids[1] ), $queued, 'Only the term meta of the requested page should be queued.' );

		$queued = array();
		rest_get_server()->dispatch( $request );
		$this->assertSame( array( $category_ids[1] ), $queued, 'Only the term meta of the requested page should be queued when the term query is cached.' );

		add_filter(
			'rest_category_query',
			static function ( $prepared_args ) {
				$prepared_args['update_term_meta_cache'] = false;
				return $prepared_args;
			}
		);

		$queued = array();
		rest_get_server()->dispatch( $request );
		$this->assertSame( array(), $queued, 'No term meta should be queued when a filter turns it off.' );
	}

	public function test_get_items_parent_zero_arg() {
		$parent1 = self::factory()->category->create( array( 'name' => 'Homer' ) );
		$parent2 = self::factory()->category->create( array( 'name' => 'Marge' ) );
		self::factory()->category->create(
			array(
				'name'   => 'Bart',
				'parent' => $parent1,
			)
		);
		self::factory()->category->create(
			array(
				'name'   => 'Lisa',
				'parent' => $parent2,
			)
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', self::$per_page );
		$request->set_param( 'parent', 0 );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$args       = array(
			'hide_empty' => false,
			'parent'     => 0,
		);
		$categories = get_terms( 'category', $args );
		$this->assertCount( count( $categories ), $data );
	}

	public function test_get_items_parent_zero_arg_string() {
		$parent1 = self::factory()->category->create( array( 'name' => 'Homer' ) );
		$parent2 = self::factory()->category->create( array( 'name' => 'Marge' ) );
		self::factory()->category->create(
			array(
				'name'   => 'Bart',
				'parent' => $parent1,
			)
		);
		self::factory()->category->create(
			array(
				'name'   => 'Lisa',
				'parent' => $parent2,
			)
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', self::$per_page );
		$request->set_param( 'parent', '0' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$args       = array(
			'hide_empty' => false,
			'parent'     => 0,
		);
		$categories = get_terms( 'category', $args );
		$this->assertCount( count( $categories ), $data );
	}

	public function test_get_items_by_parent_non_found() {
		$parent1 = self::factory()->category->create( array( 'name' => 'Homer' ) );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'parent', $parent1 );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertSame( array(), $data );
	}

	public function test_get_items_invalid_page() {
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'page', 0 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
		$data        = $response->get_data();
		$first_error = array_shift( $data['data']['params'] );
		$this->assertStringContainsString( 'page must be greater than or equal to 1', $first_error );
	}

	public function test_get_items_include_query() {
		$id1 = self::factory()->category->create();
		$id2 = self::factory()->category->create();

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );

		// 'orderby' => 'asc'.
		$request->set_param( 'include', array( $id2, $id1 ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertCount( 2, $data );
		$this->assertSame( $id1, $data[0]['id'] );

		// 'orderby' => 'include'.
		$request->set_param( 'orderby', 'include' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertCount( 2, $data );
		$this->assertSame( $id2, $data[0]['id'] );
	}

	public function test_get_items_exclude_query() {
		$id1 = self::factory()->category->create();
		$id2 = self::factory()->category->create();

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', self::$per_page );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$ids      = wp_list_pluck( $data, 'id' );
		$this->assertContains( $id1, $ids );
		$this->assertContains( $id2, $ids );

		$request->set_param( 'exclude', array( $id2 ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$ids      = wp_list_pluck( $data, 'id' );
		$this->assertContains( $id1, $ids );
		$this->assertNotContains( $id2, $ids );
	}

	public function test_get_items_orderby_args() {
		self::factory()->category->create( array( 'name' => 'Apple' ) );
		self::factory()->category->create( array( 'name' => 'Banana' ) );

		/*
		 * Tests:
		 * - orderby
		 * - order
		 * - per_page
		 */
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'orderby', 'name' );
		$request->set_param( 'order', 'desc' );
		$request->set_param( 'per_page', 1 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( 'Uncategorized', $data[0]['name'] );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'orderby', 'name' );
		$request->set_param( 'order', 'asc' );
		$request->set_param( 'per_page', 2 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertCount( 2, $data );
		$this->assertSame( 'Apple', $data[0]['name'] );
	}

	public function test_get_items_orderby_id() {
		self::factory()->category->create( array( 'name' => 'Cantaloupe' ) );
		self::factory()->category->create( array( 'name' => 'Apple' ) );
		self::factory()->category->create( array( 'name' => 'Banana' ) );

		// Defaults to 'orderby' => 'name', 'order' => 'asc'.
		$request  = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'Apple', $data[0]['name'] );
		$this->assertSame( 'Banana', $data[1]['name'] );
		$this->assertSame( 'Cantaloupe', $data[2]['name'] );

		// 'orderby' => 'id', with default 'order' => 'asc'.
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'orderby', 'id' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'Category 0', $data[1]['name'] );
		$this->assertSame( 'Category 1', $data[2]['name'] );
		$this->assertSame( 'Category 2', $data[3]['name'] );

		// 'orderby' => 'id', 'order' => 'desc'.
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'orderby', 'id' );
		$request->set_param( 'order', 'desc' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Banana', $data[0]['name'] );
		$this->assertSame( 'Apple', $data[1]['name'] );
		$this->assertSame( 'Cantaloupe', $data[2]['name'] );
	}

	public function test_get_items_orderby_slugs() {
		self::factory()->category->create( array( 'name' => 'Burrito' ) );
		self::factory()->category->create( array( 'name' => 'Taco' ) );
		self::factory()->category->create( array( 'name' => 'Chalupa' ) );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'orderby', 'include_slugs' );
		$request->set_param( 'slug', array( 'taco', 'burrito', 'chalupa' ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'taco', $data[0]['slug'] );
		$this->assertSame( 'burrito', $data[1]['slug'] );
		$this->assertSame( 'chalupa', $data[2]['slug'] );
	}

	protected function post_with_categories() {
		$post_id   = self::factory()->post->create();
		$category1 = self::factory()->category->create(
			array(
				'name'        => 'DC',
				'description' => 'Purveyor of fine detective comics',
			)
		);
		$category2 = self::factory()->category->create(
			array(
				'name'        => 'Marvel',
				'description' => 'Home of the Marvel Universe',
			)
		);
		$category3 = self::factory()->category->create(
			array(
				'name'        => 'Image',
				'description' => 'American independent comic publisher',
			)
		);
		wp_set_object_terms( $post_id, array( $category1, $category2, $category3 ), 'category' );

		return $post_id;
	}

	public function test_get_items_post_args() {
		$post_id = $this->post_with_categories();

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'post', $post_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 3, $data );

		// Check ordered by name by default.
		$names = wp_list_pluck( $data, 'name' );
		$this->assertSame( array( 'DC', 'Image', 'Marvel' ), $names );
	}

	public function test_get_items_post_ordered_by_description() {
		$post_id = $this->post_with_categories();

		// Regular request.
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'post', $post_id );
		$request->set_param( 'orderby', 'description' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 3, $data );
		$names = wp_list_pluck( $data, 'name' );
		$this->assertSame( array( 'Image', 'Marvel', 'DC' ), $names, 'Terms should be ordered by description' );

		// Flip the order.
		$request->set_param( 'order', 'desc' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 3, $data );
		$names = wp_list_pluck( $data, 'name' );
		$this->assertSame( array( 'DC', 'Marvel', 'Image' ), $names, 'Terms should be reverse-ordered by description' );
	}

	public function test_get_items_post_ordered_by_id() {
		$post_id = $this->post_with_categories();

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'post', $post_id );
		$request->set_param( 'orderby', 'id' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 3, $data );
		$names = wp_list_pluck( $data, 'name' );
		$this->assertSame( array( 'DC', 'Marvel', 'Image' ), $names );
	}

	public function test_get_items_custom_tax_post_args() {
		register_taxonomy( 'batman', 'post', array( 'show_in_rest' => true ) );
		$controller = new WP_REST_Terms_Controller( 'batman' );
		$controller->register_routes();
		$term1 = self::factory()->term->create(
			array(
				'name'     => 'Cape',
				'taxonomy' => 'batman',
			)
		);
		$term2 = self::factory()->term->create(
			array(
				'name'     => 'Mask',
				'taxonomy' => 'batman',
			)
		);
		self::factory()->term->create(
			array(
				'name'     => 'Car',
				'taxonomy' => 'batman',
			)
		);
		$post_id = self::factory()->post->create();
		wp_set_object_terms( $post_id, array( $term1, $term2 ), 'batman' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/batman' );
		$request->set_param( 'post', $post_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 2, $data );
		$this->assertSame( 'Cape', $data[0]['name'] );
	}

	public function test_get_items_search_args() {
		self::factory()->category->create( array( 'name' => 'Apple' ) );
		self::factory()->category->create( array( 'name' => 'Banana' ) );

		/*
		 * Tests:
		 * - search
		 */
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'search', 'App' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( 'Apple', $data[0]['name'] );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'search', 'Garbage' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertCount( 0, $data );
	}

	public function test_get_items_slug_arg() {
		self::factory()->category->create( array( 'name' => 'Apple' ) );
		self::factory()->category->create( array( 'name' => 'Banana' ) );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'slug', 'apple' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( 'Apple', $data[0]['name'] );
	}

	public function test_get_terms_parent_arg() {
		$category1 = self::factory()->category->create( array( 'name' => 'Parent' ) );
		self::factory()->category->create(
			array(
				'name'   => 'Child',
				'parent' => $category1,
			)
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'parent', $category1 );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( 'Child', $data[0]['name'] );
	}

	/**
	 * @ticket 66915
	 */
	public function test_get_items_limits_the_terms_query() {
		$limits = array();
		add_filter(
			'terms_clauses',
			static function ( $clauses ) use ( &$limits ) {
				$limits[] = $clauses['limits'];
				return $clauses;
			}
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', 2 );
		$request->set_param( 'page', 2 );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertContains( 'LIMIT 2,2', $limits, 'The terms query should only read the requested page.' );

		$expected_ids = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'number'     => 2,
				'offset'     => 2,
				'fields'     => 'ids',
			)
		);
		$this->assertSame( $expected_ids, wp_list_pluck( $response->get_data(), 'id' ), 'The second page should list the same terms as before.' );
	}

	/**
	 * @dataProvider data_taxonomy_args_with_requested_parent
	 * @ticket 66915
	 *
	 * @param array<string, mixed> $taxonomy_args Default query arguments of the taxonomy.
	 * @param bool                 $use_filter    Whether a `get_terms_args` filter sets the parent, instead of the request.
	 */
	public function test_get_items_parent_arg_pages_terms_of_taxonomy_with_query_args( $taxonomy_args, $use_filter ) {
		register_taxonomy(
			'genre',
			'post',
			array(
				'show_in_rest' => true,
				'hierarchical' => true,
				'args'         => $taxonomy_args,
			)
		);
		$controller = new WP_REST_Terms_Controller( 'genre' );
		$controller->register_routes();

		$parent    = self::factory()->term->create(
			array(
				'name'     => 'Fiction',
				'taxonomy' => 'genre',
			)
		);
		$child_ids = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$child_ids[] = self::factory()->term->create(
				array(
					'name'     => "Novel {$i}",
					'taxonomy' => 'genre',
					'parent'   => $parent,
				)
			);
		}

		$request = new WP_REST_Request( 'GET', '/wp/v2/genre' );
		$request->set_param( 'per_page', 2 );
		if ( $use_filter ) {
			add_filter(
				'get_terms_args',
				static function ( $args ) use ( $parent ) {
					$args['parent'] = $parent;
					return $args;
				}
			);
		} else {
			$request->set_param( 'parent', $parent );
		}

		$pages = array();
		foreach ( array( 1, 2, 3 ) as $page ) {
			$request->set_param( 'page', $page );
			$response       = rest_get_server()->dispatch( $request );
			$pages[ $page ] = wp_list_pluck( $response->get_data(), 'id' );

			$this->assertSame( 5, $response->get_headers()['X-WP-Total'], "X-WP-Total should count every child on page {$page}." );
		}

		$this->assertSame( array_slice( $child_ids, 0, 2 ), $pages[1], 'The first page should list the first two children.' );
		$this->assertSame( array_slice( $child_ids, 2, 2 ), $pages[2], 'The second page should list the next two children.' );
		$this->assertSame( array_slice( $child_ids, 4 ), $pages[3], 'The last page should list the last child.' );
	}

	/**
	 * Data provider for test_get_items_parent_arg_pages_terms_of_taxonomy_with_query_args().
	 *
	 * @return array<string, array{ 0: array<string, mixed>, 1: bool }>
	 */
	public static function data_taxonomy_args_with_requested_parent() {
		return array(
			'not hierarchical, parent in the request'  => array( array( 'hierarchical' => false ), false ),
			'not hierarchical, parent set by a filter' => array( array( 'hierarchical' => false ), true ),
			'get all terms, parent in the request'     => array( array( 'get' => 'all' ), false ),
		);
	}

	/**
	 * @dataProvider data_orderby_with_tied_terms
	 * @ticket 66915
	 *
	 * @param string $orderby Collection parameter whose value is the same for every term.
	 */
	public function test_get_items_pages_terms_tied_in_the_requested_order( $orderby ) {
		$parent_ids = self::factory()->category->create_many( 30 );
		$tied_ids   = array();
		foreach ( $parent_ids as $parent_id ) {
			$tied_ids[] = self::factory()->category->create(
				array(
					'name'   => 'Tied',
					'slug'   => "tied-{$parent_id}",
					'parent' => $parent_id,
				)
			);
		}

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'search', 'Tied' );
		$request->set_param( 'orderby', $orderby );
		$request->set_param( 'per_page', 15 );
		$first_page = wp_list_pluck( rest_get_server()->dispatch( $request )->get_data(), 'id' );

		$request->set_param( 'page', 2 );
		$second_page = wp_list_pluck( rest_get_server()->dispatch( $request )->get_data(), 'id' );

		$this->assertSame( $tied_ids, array_merge( $first_page, $second_page ), 'Every term should be listed once, with ties ordered by ID.' );
	}

	/**
	 * Data provider for test_get_items_pages_terms_tied_in_the_requested_order().
	 *
	 * @return array<string, array{ 0: string }>
	 */
	public static function data_orderby_with_tied_terms() {
		return array(
			'name'  => array( 'name' ),
			'count' => array( 'count' ),
		);
	}

	/**
	 * @dataProvider data_taxonomy_args_with_padded_counts
	 * @ticket 66915
	 *
	 * @param array<string, bool> $taxonomy_args Default query arguments of the taxonomy.
	 */
	public function test_get_items_pages_terms_with_padded_counts( $taxonomy_args ) {
		register_taxonomy(
			'genre',
			'post',
			array(
				'show_in_rest' => true,
				'hierarchical' => true,
				'args'         => $taxonomy_args,
			)
		);
		$controller = new WP_REST_Terms_Controller( 'genre' );
		$controller->register_routes();

		$parent = self::factory()->term->create(
			array(
				'name'     => 'Fiction',
				'taxonomy' => 'genre',
			)
		);
		foreach ( array( 'Novel', 'Poetry' ) as $name ) {
			$child = self::factory()->term->create(
				array(
					'name'     => $name,
					'taxonomy' => 'genre',
					'parent'   => $parent,
				)
			);
			wp_set_object_terms( self::factory()->post->create(), array( $child ), 'genre' );
		}

		$request = new WP_REST_Request( 'GET', '/wp/v2/genre' );
		$request->set_param( 'per_page', 1 );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( array( $parent ), wp_list_pluck( $data, 'id' ), 'The first page should only list the parent.' );
		$this->assertSame( 2, $data[0]['count'], 'The count of the parent should include the posts of children on other pages.' );
	}

	/**
	 * Data provider for test_get_items_pages_terms_with_padded_counts().
	 *
	 * @return array<string, array{ 0: array<string, bool> }>
	 */
	public static function data_taxonomy_args_with_padded_counts() {
		return array(
			'padded counts'                   => array( array( 'pad_counts' => true ) ),
			'padded counts, not hierarchical' => array(
				array(
					'pad_counts'   => true,
					'hierarchical' => false,
				),
			),
		);
	}

	/**
	 * @dataProvider data_filters_requesting_descendants
	 * @ticket 66915
	 *
	 * @param string $hook_name Filter that changes the query arguments.
	 * @param string $query_arg Query argument that the filter sets to the parent term.
	 */
	public function test_get_items_pages_descendants_requested_by_filter( $hook_name, $query_arg ) {
		$parent    = self::factory()->category->create( array( 'name' => 'Parent' ) );
		$child_ids = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$child_ids[] = self::factory()->category->create(
				array(
					'name'   => "Child {$i}",
					'parent' => $parent,
				)
			);
		}

		add_filter(
			$hook_name,
			static function ( $args ) use ( $query_arg, $parent ) {
				if ( ! empty( $args['number'] ) ) {
					$args[ $query_arg ] = $parent;
				}
				return $args;
			}
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', 2 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( array_slice( $child_ids, 0, 2 ), wp_list_pluck( $response->get_data(), 'id' ), 'The first page should list the first two children.' );

		$request->set_param( 'page', 2 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( array_slice( $child_ids, 2 ), wp_list_pluck( $response->get_data(), 'id' ), 'The second page should list the last child.' );
	}

	/**
	 * Data provider for test_get_items_pages_descendants_requested_by_filter().
	 *
	 * @return array<string, array{ 0: string, 1: string }>
	 */
	public static function data_filters_requesting_descendants() {
		return array(
			'parent in rest_category_query'   => array( 'rest_category_query', 'parent' ),
			'child_of in rest_category_query' => array( 'rest_category_query', 'child_of' ),
			'parent in get_terms_args'        => array( 'get_terms_args', 'parent' ),
			'child_of in get_terms_args'      => array( 'get_terms_args', 'child_of' ),
		);
	}

	/**
	 * @dataProvider data_filters_hiding_empty_terms
	 * @ticket 66915
	 *
	 * @param string    $hook_name  Filter that changes the query arguments.
	 * @param true|null $hide_empty Value the filter sets for `hide_empty`, or null to remove the argument.
	 */
	public function test_get_items_hide_empty_changed_by_filter_lists_empty_parent_of_used_child( $hook_name, $hide_empty ) {
		$parent = self::factory()->category->create( array( 'name' => 'Empty Parent' ) );
		$child  = self::factory()->category->create(
			array(
				'name'   => 'Used Child',
				'parent' => $parent,
			)
		);
		self::factory()->category->create( array( 'name' => 'Empty Other' ) );

		wp_set_object_terms( self::factory()->post->create(), array( $child ), 'category' );

		add_filter(
			$hook_name,
			static function ( $args ) use ( $hide_empty ) {
				if ( null === $hide_empty ) {
					unset( $args['hide_empty'] );
				} elseif ( ! empty( $args['number'] ) ) {
					$args['hide_empty'] = $hide_empty;
				}
				return $args;
			}
		);

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', self::$per_page );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( array( $parent, $child ), wp_list_pluck( $response->get_data(), 'id' ), 'The empty parent of a used child should be listed.' );
	}

	/**
	 * Data provider for test_get_items_hide_empty_changed_by_filter_lists_empty_parent_of_used_child().
	 *
	 * @return array<string, array{ 0: string, 1: true|null }>
	 */
	public static function data_filters_hiding_empty_terms() {
		return array(
			'set in rest_category_query'       => array( 'rest_category_query', true ),
			'removed from rest_category_query' => array( 'rest_category_query', null ),
			'set in get_terms_args'            => array( 'get_terms_args', true ),
		);
	}

	/**
	 * @dataProvider data_requests_linking_to_parents
	 * @ticket 66915
	 *
	 * @param string $permalink_structure Permalink structure of the site.
	 * @param string $expected_link       End of the link of the first listed category.
	 * @param string $param               Optional. Collection parameter to request, `hide_empty` or `post`.
	 */
	public function test_get_items_loads_parents_of_listed_terms_together( $permalink_structure, $expected_link, $param = '' ) {
		$this->set_permalink_structure( $permalink_structure );
		create_initial_taxonomies();

		$parent_ids = array();
		$listed_ids = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$grandparent  = self::factory()->category->create( array( 'slug' => "grandparent-{$i}" ) );
			$parent_ids[] = self::factory()->category->create(
				array(
					'slug'   => "parent-{$i}",
					'parent' => $grandparent,
				)
			);
			$listed_ids[] = self::factory()->category->create(
				array(
					'name'   => "Listed {$i}",
					'slug'   => "listed-{$i}",
					'parent' => $parent_ids[ $i ],
				)
			);
		}

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'search', 'Listed' );
		$request->set_param( '_fields', 'id,link,_links' );
		if ( $param ) {
			$post_id = self::factory()->post->create();
			wp_set_object_terms( $post_id, $listed_ids, 'category' );
			$request->set_param( $param, 'post' === $param ? $post_id : true );
		}

		$queries = array();
		foreach ( array( 2, 6 ) as $per_page ) {
			$request->set_param( 'per_page', $per_page );
			wp_cache_flush();
			$before               = get_num_queries();
			$response             = rest_get_server()->dispatch( $request );
			$queries[ $per_page ] = get_num_queries() - $before;

			$this->assertCount( $per_page, $response->get_data(), "The page should list {$per_page} categories." );
		}

		$links = $response->get_data()[0]['_links'];
		$this->assertStringEndsWith( "/categories/{$parent_ids[0]}", $links['up'][0]['href'], 'The response should link to the parent.' );
		if ( $expected_link ) {
			$this->assertStringEndsWith( $expected_link, $response->get_data()[0]['link'], 'The permalink should hold every ancestor.' );
		}
		$this->assertSame( $queries[2], $queries[6], 'The number of queries should not grow with the number of listed categories.' );

		$request->set_param( '_fields', 'id,name,parent' );
		wp_cache_flush();
		rest_get_server()->dispatch( $request );
		$this->assertFalse( wp_cache_get( $parent_ids[0], 'terms' ), 'Parents should not be loaded when no link is requested.' );
	}

	/**
	 * Data provider for test_get_items_loads_parents_of_listed_terms_together().
	 *
	 * @return array<string, array{ 0: string, 1: string, 2?: string }>
	 */
	public static function data_requests_linking_to_parents() {
		return array(
			'plain permalinks'  => array( '', '' ),
			'pretty permalinks' => array( '/%postname%/', '/grandparent-0/parent-0/listed-0/' ),
			'hide_empty'        => array( '', '', 'hide_empty' ),
			'post'              => array( '', '', 'post' ),
		);
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method HTTP method to use.
	 */
	public function test_get_terms_invalid_parent_arg( $method ) {
		$request = new WP_REST_Request( $method, '/wp/v2/categories' );
		$request->set_param( 'parent', 'invalid-parent' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	public function test_get_terms_private_taxonomy() {
		register_taxonomy( 'robin', 'post', array( 'public' => false ) );
		self::factory()->term->create(
			array(
				'name'     => 'Cape',
				'taxonomy' => 'robin',
			)
		);
		self::factory()->term->create(
			array(
				'name'     => 'Mask',
				'taxonomy' => 'robin',
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/terms/robin' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	public function test_get_terms_invalid_taxonomy() {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/invalid-taxonomy' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method HTTP method to use.
	 */
	public function test_get_terms_pagination_headers( $method ) {
		$total_categories = self::$total_categories;
		$total_pages      = (int) ceil( $total_categories / 10 );

		// Start of the index + Uncategorized default term.
		$request  = new WP_REST_Request( $method, '/wp/v2/categories' );
		$response = rest_get_server()->dispatch( $request );
		$headers  = $response->get_headers();
		$this->assertSame( $total_categories, $headers['X-WP-Total'] );
		$this->assertSame( $total_pages, $headers['X-WP-TotalPages'] );
		if ( 'HEAD' !== $method ) {
			$this->assertCount( 10, $response->get_data() );
		}
		$next_link = add_query_arg(
			array(
				'page' => 2,
			),
			rest_url( 'wp/v2/categories' )
		);
		$this->assertStringNotContainsString( 'rel="prev"', $headers['Link'] );
		$this->assertStringContainsString( '<' . $next_link . '>; rel="next"', $headers['Link'] );

		// 3rd page.
		self::factory()->category->create();
		++$total_categories;
		++$total_pages;
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'page', 3 );
		$response = rest_get_server()->dispatch( $request );
		$headers  = $response->get_headers();
		$this->assertSame( $total_categories, $headers['X-WP-Total'] );
		$this->assertSame( $total_pages, $headers['X-WP-TotalPages'] );
		$this->assertCount( 10, $response->get_data() );
		$prev_link = add_query_arg(
			array(
				'page' => 2,
			),
			rest_url( 'wp/v2/categories' )
		);
		$this->assertStringContainsString( '<' . $prev_link . '>; rel="prev"', $headers['Link'] );
		$next_link = add_query_arg(
			array(
				'page' => 4,
			),
			rest_url( 'wp/v2/categories' )
		);
		$this->assertStringContainsString( '<' . $next_link . '>; rel="next"', $headers['Link'] );

		// Last page.
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'page', $total_pages );
		$response = rest_get_server()->dispatch( $request );
		$headers  = $response->get_headers();
		$this->assertSame( $total_categories, $headers['X-WP-Total'] );
		$this->assertSame( $total_pages, $headers['X-WP-TotalPages'] );
		if ( 'HEAD' !== $method ) {
			$this->assertCount( 1, $response->get_data() );
		}
		$prev_link = add_query_arg(
			array(
				'page' => $total_pages - 1,
			),
			rest_url( 'wp/v2/categories' )
		);
		$this->assertStringContainsString( '<' . $prev_link . '>; rel="prev"', $headers['Link'] );
		$this->assertStringNotContainsString( 'rel="next"', $headers['Link'] );

		// Out of bounds.
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'page', 100 );
		$response = rest_get_server()->dispatch( $request );
		$headers  = $response->get_headers();
		$this->assertSame( $total_categories, $headers['X-WP-Total'] );
		$this->assertSame( $total_pages, $headers['X-WP-TotalPages'] );
		if ( 'HEAD' !== $method ) {
			$this->assertCount( 0, $response->get_data() );
		}
		$prev_link = add_query_arg(
			array(
				'page' => $total_pages,
			),
			rest_url( 'wp/v2/categories' )
		);
		$this->assertStringContainsString( '<' . $prev_link . '>; rel="prev"', $headers['Link'] );
		$this->assertStringNotContainsString( 'rel="next"', $headers['Link'] );
	}

	/**
	 * @ticket 67151
	 *
	 * @covers WP_REST_Terms_Controller::get_items
	 *
	 * @dataProvider data_get_items_page_too_large_for_an_integer_offset
	 *
	 * @param int|string $page     Page number.
	 * @param int        $per_page Number of terms per page.
	 */
	public function test_get_items_page_too_large_for_an_integer_offset( $page, $per_page ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'per_page', $per_page );
		$request->set_param( 'page', $page );
		$response = rest_get_server()->dispatch( $request );
		$headers  = $response->get_headers();

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( array(), $response->get_data(), 'A page beyond the last one should have no terms.' );

		$prev_link = add_query_arg(
			array(
				'per_page' => $per_page,
				'page'     => $headers['X-WP-TotalPages'],
			),
			rest_url( 'wp/v2/categories' )
		);
		$this->assertSame( '<' . $prev_link . '>; rel="prev"', $headers['Link'], 'The only link should be to the last page.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: int|string, 1: int }>
	 */
	public static function data_get_items_page_too_large_for_an_integer_offset(): array {
		return array(
			'a page whose offset is just too large' => array( intdiv( PHP_INT_MAX, 2 ) + 2, 2 ),
			'the largest page number'               => array( PHP_INT_MAX, 2 ),
			'the largest page with one per page'    => array( PHP_INT_MAX, 1 ),
			'a longer numeric string'               => array( '99999999999999999999999', 2 ),
		);
	}

	public function test_get_items_per_page_exceeds_number_of_items() {
		// Start of the index + Uncategorized default term.
		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'page', 1 );
		$request->set_param( 'per_page', 100 );
		$response = rest_get_server()->dispatch( $request );
		$headers  = $response->get_headers();
		$this->assertSame( self::$total_categories, $headers['X-WP-Total'] );
		$this->assertSame( 1, $headers['X-WP-TotalPages'] );
		$this->assertCount( self::$total_categories, $response->get_data() );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories' );
		$request->set_param( 'page', 2 );
		$request->set_param( 'per_page', 100 );
		$response = rest_get_server()->dispatch( $request );
		$headers  = $response->get_headers();
		$this->assertSame( self::$total_categories, $headers['X-WP-Total'] );
		$this->assertSame( 1, $headers['X-WP-TotalPages'] );
		$this->assertCount( 0, $response->get_data() );
	}

	public function test_get_item() {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/categories/1' );
		$response = rest_get_server()->dispatch( $request );
		$this->check_get_taxonomy_term_response( $response );
	}

	/**
	 * @ticket 39122
	 */
	public function test_get_item_meta() {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/categories/1' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertArrayHasKey( 'meta', $data );

		$meta = (array) $data['meta'];
		$this->assertArrayHasKey( 'test_single', $meta );
		$this->assertSame( $meta['test_single'], '' );
		$this->assertArrayHasKey( 'test_multi', $meta );
		$this->assertSame( $meta['test_multi'], array() );
		$this->assertArrayHasKey( 'test_cat_single', $meta );
		$this->assertSame( $meta['test_cat_single'], '' );
		$this->assertArrayHasKey( 'test_cat_multi', $meta );
		$this->assertSame( $meta['test_cat_multi'], array() );
	}

	/**
	 * @ticket 39122
	 */
	public function test_get_item_meta_registered_for_different_taxonomy() {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/categories/1' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertArrayHasKey( 'meta', $data );

		$meta = (array) $data['meta'];
		$this->assertArrayNotHasKey( 'test_tag_meta', $meta );
	}

	public function test_get_term_invalid_taxonomy() {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/invalid-taxonomy/1' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	public function test_get_term_invalid_term() {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/categories/' . REST_TESTS_IMPOSSIBLY_HIGH_NUMBER );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_term_invalid', $response, 404 );
	}

	public function test_get_item_invalid_permission_for_context() {
		wp_set_current_user( 0 );

		$request = new WP_REST_Request( 'GET', '/wp/v2/categories/1' );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_forbidden_context', $response, 401 );
	}

	public function test_get_term_private_taxonomy() {
		register_taxonomy( 'robin', 'post', array( 'public' => false ) );
		$term1 = self::factory()->term->create(
			array(
				'name'     => 'Cape',
				'taxonomy' => 'robin',
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/terms/robin/' . $term1 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	public function test_get_item_incorrect_taxonomy() {
		register_taxonomy( 'robin', 'post' );
		$term1 = self::factory()->term->create(
			array(
				'name'     => 'Cape',
				'taxonomy' => 'robin',
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/categories/' . $term1 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_term_invalid', $response, 404 );
	}

	public function test_create_item() {
		wp_set_current_user( self::$administrator );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories' );
		$request->set_param( 'name', 'My Awesome Term' );
		$request->set_param( 'description', 'This term is so awesome.' );
		$request->set_param( 'slug', 'so-awesome' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		$headers = $response->get_headers();
		$data    = $response->get_data();
		$this->assertStringContainsString( '/wp/v2/categories/' . $data['id'], $headers['Location'] );
		$this->assertSame( 'My Awesome Term', $data['name'] );
		$this->assertSame( 'This term is so awesome.', $data['description'] );
		$this->assertSame( 'so-awesome', $data['slug'] );
	}

	/**
	 * @ticket 41370
	 */
	public function test_create_item_term_already_exists() {
		wp_set_current_user( self::$administrator );

		$existing_id = self::factory()->category->create( array( 'name' => 'Existing' ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories' );
		$request->set_param( 'name', 'Existing' );

		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 400, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'term_exists', $data['code'] );
		$this->assertSame( $existing_id, (int) $data['data']['term_id'] );

		wp_delete_term( $existing_id, 'category' );
	}

	public function test_create_item_invalid_taxonomy() {
		wp_set_current_user( self::$administrator );

		$request = new WP_REST_Request( 'POST', '/wp/v2/invalid-taxonomy' );
		$request->set_param( 'name', 'Invalid Taxonomy' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	public function test_create_item_incorrect_permissions() {
		wp_set_current_user( self::$subscriber );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories' );
		$request->set_param( 'name', 'Incorrect permissions' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_create', $response, 403 );
	}

	public function test_create_item_incorrect_permissions_contributor() {
		wp_set_current_user( self::$contributor );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories' );
		$request->set_param( 'name', 'Incorrect permissions' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_create', $response, 403 );
	}

	public function test_create_item_missing_arguments() {
		wp_set_current_user( self::$administrator );

		$request  = new WP_REST_Request( 'POST', '/wp/v2/categories' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_missing_callback_param', $response, 400 );
	}

	public function test_create_item_with_parent() {
		wp_set_current_user( self::$administrator );

		$parent = wp_insert_term( 'test-category', 'category' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories' );
		$request->set_param( 'name', 'My Awesome Term' );
		$request->set_param( 'parent', $parent['term_id'] );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( $parent['term_id'], $data['parent'] );
	}

	public function test_create_item_invalid_parent() {
		wp_set_current_user( self::$administrator );

		$term = get_term_by( 'id', self::factory()->category->create(), 'category' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories/' . $term->term_id );
		$request->set_param( 'name', 'My Awesome Term' );
		$request->set_param( 'parent', REST_TESTS_IMPOSSIBLY_HIGH_NUMBER );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_term_invalid', $response, 400 );
	}

	public function test_create_item_with_no_parent() {
		wp_set_current_user( self::$administrator );

		$parent = 0;

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories' );
		$request->set_param( 'name', 'My Awesome Term' );
		$request->set_param( 'parent', $parent );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( $parent, $data['parent'] );
	}

	public function test_update_item() {
		wp_set_current_user( self::$administrator );

		$orig_args = array(
			'name'        => 'Original Name',
			'description' => 'Original Description',
			'slug'        => 'original-slug',
		);

		$term = get_term_by( 'id', self::factory()->category->create( $orig_args ), 'category' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories/' . $term->term_id );
		$request->set_param( 'name', 'New Name' );
		$request->set_param( 'description', 'New Description' );
		$request->set_param( 'slug', 'new-slug' );
		$request->set_param(
			'meta',
			array(
				'test_single'     => 'just meta',
				'test_cat_single' => 'category-specific meta',
				'test_tag_meta'   => 'tag-specific meta',
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'New Name', $data['name'] );
		$this->assertSame( 'New Description', $data['description'] );
		$this->assertSame( 'new-slug', $data['slug'] );
		$this->assertSame( 'just meta', $data['meta']['test_single'] );
		$this->assertSame( 'category-specific meta', $data['meta']['test_cat_single'] );
		$this->assertArrayNotHasKey( 'test_tag_meta', $data['meta'] );
	}

	public function test_update_item_invalid_taxonomy() {
		wp_set_current_user( self::$administrator );

		$request = new WP_REST_Request( 'POST', '/wp/v2/invalid-taxonomy/' . REST_TESTS_IMPOSSIBLY_HIGH_NUMBER );
		$request->set_param( 'name', 'Invalid Taxonomy' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	public function test_update_item_invalid_term() {
		wp_set_current_user( self::$administrator );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories/' . REST_TESTS_IMPOSSIBLY_HIGH_NUMBER );
		$request->set_param( 'name', 'Invalid Term' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_term_invalid', $response, 404 );
	}

	public function test_update_item_incorrect_permissions() {
		wp_set_current_user( self::$subscriber );

		$term = get_term_by( 'id', self::factory()->category->create(), 'category' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories/' . $term->term_id );
		$request->set_param( 'name', 'Incorrect permissions' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_update', $response, 403 );
	}

	public function test_update_item_parent() {
		wp_set_current_user( self::$administrator );

		$parent = get_term_by( 'id', self::factory()->category->create(), 'category' );
		$term   = get_term_by( 'id', self::factory()->category->create(), 'category' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories/' . $term->term_id );
		$request->set_param( 'parent', $parent->term_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( $parent->term_id, $data['parent'] );
	}

	public function test_update_item_remove_parent() {
		wp_set_current_user( self::$administrator );

		$old_parent_term = get_term_by( 'id', self::factory()->category->create(), 'category' );
		$new_parent_id   = 0;

		$term = get_term_by(
			'id',
			self::factory()->category->create(
				array(
					'parent' => $old_parent_term->term_id,
				)
			),
			'category'
		);

		$this->assertSame( $old_parent_term->term_id, $term->parent );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories/' . $term->term_id );
		$request->set_param( 'parent', $new_parent_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( $new_parent_id, $data['parent'] );
	}

	public function test_update_item_invalid_parent() {
		wp_set_current_user( self::$administrator );

		$term = get_term_by( 'id', self::factory()->category->create(), 'category' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories/' . $term->term_id );
		$request->set_param( 'parent', REST_TESTS_IMPOSSIBLY_HIGH_NUMBER );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_term_invalid', $response, 400 );
	}

	public function test_delete_item() {
		wp_set_current_user( self::$administrator );

		$term = get_term_by( 'id', self::factory()->category->create( array( 'name' => 'Deleted Category' ) ), 'category' );

		$request = new WP_REST_Request( 'DELETE', '/wp/v2/categories/' . $term->term_id );
		$request->set_param( 'force', true );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['deleted'] );
		$this->assertSame( 'Deleted Category', $data['previous']['name'] );
	}

	public function test_delete_item_no_trash() {
		wp_set_current_user( self::$administrator );

		$term = get_term_by( 'id', self::factory()->category->create( array( 'name' => 'Deleted Category' ) ), 'category' );

		$request  = new WP_REST_Request( 'DELETE', '/wp/v2/categories/' . $term->term_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_trash_not_supported', $response, 501 );

		$request->set_param( 'force', 'false' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_trash_not_supported', $response, 501 );
	}

	public function test_delete_item_invalid_taxonomy() {
		wp_set_current_user( self::$administrator );

		$request  = new WP_REST_Request( 'DELETE', '/wp/v2/invalid-taxonomy/' . REST_TESTS_IMPOSSIBLY_HIGH_NUMBER );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	public function test_delete_item_invalid_term() {
		wp_set_current_user( self::$administrator );

		$request  = new WP_REST_Request( 'DELETE', '/wp/v2/categories/' . REST_TESTS_IMPOSSIBLY_HIGH_NUMBER );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_term_invalid', $response, 404 );
	}

	public function test_delete_item_incorrect_permissions() {
		wp_set_current_user( self::$subscriber );

		$term     = get_term_by( 'id', self::factory()->category->create(), 'category' );
		$request  = new WP_REST_Request( 'DELETE', '/wp/v2/categories/' . $term->term_id );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_cannot_delete', $response, 403 );
	}

	public function test_prepare_item() {
		$term = get_term( 1, 'category' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/categories/1' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->check_taxonomy_term( $term, $data, $response->get_links() );
	}

	public function test_prepare_item_limit_fields() {
		$request  = new WP_REST_Request();
		$endpoint = new WP_REST_Terms_Controller( 'category' );
		$request->set_param( '_fields', 'id,name' );
		$term     = get_term( 1, 'category' );
		$response = $endpoint->prepare_item_for_response( $term, $request );
		$this->assertSame(
			array(
				'id',
				'name',
			),
			array_keys( $response->get_data() )
		);
	}

	public function test_prepare_taxonomy_term_child() {
		$child = self::factory()->category->create(
			array(
				'parent' => 1,
			)
		);
		$term  = get_term( $child, 'category' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/categories/' . $child );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->check_taxonomy_term( $term, $data, $response->get_links() );

		$this->assertSame( 1, $data['parent'] );

		$links = $response->get_links();
		$this->assertSame( rest_url( 'wp/v2/categories/1' ), $links['up'][0]['href'] );
	}

	public function test_get_item_schema() {
		$request    = new WP_REST_Request( 'OPTIONS', '/wp/v2/categories' );
		$response   = rest_get_server()->dispatch( $request );
		$data       = $response->get_data();
		$properties = $data['schema']['properties'];
		$this->assertCount( 9, $properties );
		$this->assertArrayHasKey( 'id', $properties );
		$this->assertArrayHasKey( 'count', $properties );
		$this->assertArrayHasKey( 'description', $properties );
		$this->assertArrayHasKey( 'link', $properties );
		$this->assertArrayHasKey( 'meta', $properties );
		$this->assertArrayHasKey( 'name', $properties );
		$this->assertArrayHasKey( 'parent', $properties );
		$this->assertArrayHasKey( 'slug', $properties );
		$this->assertArrayHasKey( 'taxonomy', $properties );
		$this->assertSame( array( 'category' ), $properties['taxonomy']['enum'] );
	}

	public function test_get_additional_field_registration() {

		$schema = array(
			'type'        => 'integer',
			'description' => 'Some integer of mine',
			'enum'        => array( 1, 2, 3, 4 ),
			'context'     => array( 'view', 'edit' ),
		);

		register_rest_field(
			'category',
			'my_custom_int',
			array(
				'schema'       => $schema,
				'get_callback' => array( $this, 'additional_field_get_callback' ),
			)
		);

		$request = new WP_REST_Request( 'OPTIONS', '/wp/v2/categories' );

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertArrayHasKey( 'my_custom_int', $data['schema']['properties'] );
		$this->assertSame( $schema, $data['schema']['properties']['my_custom_int'] );

		$category_id = self::factory()->category->create();
		$request     = new WP_REST_Request( 'GET', '/wp/v2/categories/' . $category_id );

		$response = rest_get_server()->dispatch( $request );
		$this->assertArrayHasKey( 'my_custom_int', $response->data );

		global $wp_rest_additional_fields;
		$wp_rest_additional_fields = array();
	}

	public function additional_field_get_callback( $response_data, $field_name ) {
		return 123;
	}

	protected function check_get_taxonomy_terms_response( $response ) {
		$this->assertSame( 200, $response->get_status() );
		$data       = $response->get_data();
		$args       = array(
			'hide_empty' => false,
		);
		$categories = get_terms( 'category', $args );
		$this->assertCount( count( $categories ), $data );
		$this->assertSame( $categories[0]->term_id, $data[0]['id'] );
		$this->assertSame( $categories[0]->name, $data[0]['name'] );
		$this->assertSame( $categories[0]->slug, $data[0]['slug'] );
		$this->assertSame( $categories[0]->taxonomy, $data[0]['taxonomy'] );
		$this->assertSame( $categories[0]->description, $data[0]['description'] );
		$this->assertSame( $categories[0]->count, $data[0]['count'] );
	}

	protected function check_taxonomy_term( $term, $data, $links ) {
		$this->assertSame( $term->term_id, $data['id'] );
		$this->assertSame( $term->name, $data['name'] );
		$this->assertSame( $term->slug, $data['slug'] );
		$this->assertSame( $term->description, $data['description'] );
		$this->assertSame( get_term_link( $term ), $data['link'] );
		$this->assertSame( $term->count, $data['count'] );
		$taxonomy = get_taxonomy( $term->taxonomy );
		if ( $taxonomy->hierarchical ) {
			$this->assertSame( $term->parent, $data['parent'] );
		} else {
			$this->assertObjectNotHasProperty( 'parent', $term );
		}

		$relations = array(
			'self',
			'collection',
			'about',
			'https://api.w.org/post_type',
		);

		if ( ! empty( $data['parent'] ) ) {
			$relations[] = 'up';
		}

		$this->assertSameSets( $relations, array_keys( $links ) );
		$this->assertStringContainsString( 'wp/v2/taxonomies/' . $term->taxonomy, $links['about'][0]['href'] );
		$this->assertSame( add_query_arg( 'categories', $term->term_id, rest_url( 'wp/v2/posts' ) ), $links['https://api.w.org/post_type'][0]['href'] );
	}

	protected function check_get_taxonomy_term_response( $response ) {

		$this->assertSame( 200, $response->get_status() );

		$data     = $response->get_data();
		$category = get_term( 1, 'category' );
		$this->check_taxonomy_term( $category, $data, $response->get_links() );
	}

	/**
	 * @dataProvider data_readable_http_methods
	 * @ticket 56481
	 *
	 * @param string $method HTTP method to use.
	 */
	public function test_get_items_only_fetches_ids_for_head_requests( $method ) {
		$is_head_request = 'HEAD' === $method;
		$request         = new WP_REST_Request( $method, '/wp/v2/categories' );

		$filter = new MockAction();

		add_filter( 'terms_pre_query', array( $filter, 'filter' ), 10, 2 );

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		if ( $is_head_request ) {
			$this->assertEmpty( $response->get_data() );
		} else {
			$this->assertNotEmpty( $response->get_data() );
		}

		$args = $filter->get_args();
		$this->assertTrue( isset( $args[0][1] ), 'Query parameters were not captured.' );
		$this->assertInstanceOf( WP_Term_Query::class, $args[0][1], 'Query parameters were not captured.' );

		/** @var WP_Term_Query $query */
		$query = $args[0][1];

		if ( $is_head_request ) {
			$this->assertArrayHasKey( 'fields', $query->query_vars, 'The fields parameter is not set in the query vars.' );
			$this->assertSame( 'ids', $query->query_vars['fields'], 'The query must fetch only term IDs.' );
			$this->assertArrayHasKey( 'update_term_meta_cache', $query->query_vars, 'The update_term_meta_cache key is missing in the query vars.' );
			$this->assertFalse( $query->query_vars['update_term_meta_cache'], 'The update_term_meta_cache value should be false for HEAD requests.' );
		} else {
			$this->assertTrue(
				! array_key_exists( 'fields', $query->query_vars ) || 'ids' !== $query->query_vars['fields'],
				'The fields parameter should not be forced to "ids" for non-HEAD requests.'
			);
			$this->assertArrayHasKey( 'update_term_meta_cache', $query->query_vars, 'The update_term_meta_cache key is missing in the query vars.' );
			$this->assertTrue( $query->query_vars['update_term_meta_cache'], 'The update_term_meta_cache value should be true for HEAD requests.' );
		}

		if ( ! $is_head_request ) {
			return;
		}

		global $wpdb;
		$terms_table = preg_quote( $wpdb->terms, '/' );

		$pattern = '/SELECT\s+t\.term_id.+FROM\s+' . $terms_table . '\s+AS\s+t\s+INNER\s+JOIN/is';

		// Assert that the SQL query only fetches the term_id column.
		$this->assertMatchesRegularExpression( $pattern, $query->request, 'The SQL query does not match the expected string.' );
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
	public function test_get_item_should_allow_adding_headers_via_filter( $method ) {
		$category_id = self::factory()->category->create();

		$request = new WP_REST_Request( $method, sprintf( '/wp/v2/categories/%d', $category_id ) );

		$hook_name = 'rest_prepare_category';

		$filter   = new MockAction();
		$callback = array( $filter, 'filter' );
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
		$this->assertSame( 1, $filter->get_call_count(), 'The "' . $hook_name . '" filter was called when it should not be for HEAD requests.' );
		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'X-Test-Header', $headers, 'The "X-Test-Header" header should be present in the response.' );
		$this->assertSame( 'Test', $headers['X-Test-Header'], 'The "X-Test-Header" header value should be equal to "Test".' );
		if ( 'HEAD' !== $method ) {
			return null;
		}
		$this->assertSame( array(), $response->get_data(), 'The server should not generate a body in response to a HEAD request.' );
	}

	/**
	 * @dataProvider data_head_request_with_specified_fields_returns_success_response
	 * @ticket 56481
	 *
	 * @param string $path The path to test.
	 */
	public function test_head_request_with_specified_fields_returns_success_response( $path ) {
		$request = new WP_REST_Request( 'HEAD', $path );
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
			'get_item request'  => array( '/wp/v2/categories/1' ),
			'get_items request' => array( '/wp/v2/categories' ),
		);
	}
}
