<?php

/**
 * @group post
 *
 * @covers ::get_pages
 */
class Tests_Post_GetPages extends WP_UnitTestCase {

	/**
	 * ID of the first author.
	 *
	 * @var int
	 */
	public static $author_id_1;

	/**
	 * ID of the second author.
	 *
	 * @var int
	 */
	public static $author_id_2;

	/**
	 * Set up the shared fixture.
	 *
	 * @param WP_UnitTest_Factory $factory Factory instance.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$author_id_1 = $factory->user->create(
			array(
				'user_login' => 'author1',
				'role'       => 'author',
			)
		);

		self::$author_id_2 = $factory->user->create(
			array(
				'user_login' => 'author2',
				'role'       => 'author',
			)
		);
	}

	/**
	 * @ticket 23167
	 */
	public function test_get_pages_cache() {
		self::factory()->post->create_many( 3, array( 'post_type' => 'page' ) );
		wp_cache_delete( 'last_changed', 'posts' );
		$this->assertFalse( wp_cache_get( 'last_changed', 'posts' ) );

		$pages = get_pages();
		$this->assertCount( 3, $pages );
		$time1 = wp_cache_get( 'last_changed', 'posts' );
		$this->assertNotEmpty( $time1 );
		$num_queries = get_num_queries();
		$this->assertContainsOnlyInstancesOf( 'WP_Post', $pages );

		// Again. num_queries and last_changed should remain the same.
		$pages = get_pages();
		$this->assertCount( 3, $pages );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );
		$this->assertContainsOnlyInstancesOf( 'WP_Post', $pages );

		// Again with different args. last_changed should not increment because of
		// different args to get_pages(). num_queries should bump by 1.
		$pages = get_pages( array( 'number' => 2 ) );
		$this->assertCount( 2, $pages );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries + 1, get_num_queries() );
		$this->assertContainsOnlyInstancesOf( 'WP_Post', $pages );

		$num_queries = get_num_queries();

		// Again. num_queries and last_changed should remain the same.
		$pages = get_pages( array( 'number' => 2 ) );
		$this->assertCount( 2, $pages );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );
		$this->assertContainsOnlyInstancesOf( 'WP_Post', $pages );

		// Do the first query again. The interim queries should not affect it.
		$pages = get_pages();
		$this->assertCount( 3, $pages );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );
		$this->assertContainsOnlyInstancesOf( 'WP_Post', $pages );

		// Force last_changed to increment.
		clean_post_cache( $pages[0]->ID );
		$this->assertNotSame( $time1, $time2 = wp_cache_get( 'last_changed', 'posts' ) );
		get_post( $pages[0]->ID );
		$num_queries = get_num_queries();

		// last_changed bumped so num_queries should increment.
		$pages = get_pages( array( 'number' => 2 ) );
		$this->assertCount( 2, $pages );
		$this->assertSame( $time2, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries + 1, get_num_queries() );
		$this->assertContainsOnlyInstancesOf( 'WP_Post', $pages );

		$last_changed = wp_cache_get( 'last_changed', 'posts' );

		// This should bump last_changed.
		wp_delete_post( $pages[0]->ID );
		$old_changed_float = $this->_microtime_to_float( $last_changed );
		$new_changed_float = $this->_microtime_to_float( wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertGreaterThan( $old_changed_float, $new_changed_float );

		$num_queries  = get_num_queries();
		$last_changed = wp_cache_get( 'last_changed', 'posts' );

		// num_queries should bump after wp_delete_post() bumps last_changed.
		$pages = get_pages();
		$this->assertCount( 2, $pages );
		$this->assertSame( $last_changed, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries + 1, get_num_queries() );
		$this->assertContainsOnlyInstancesOf( 'WP_Post', $pages );
	}

	/**
	 * @ticket 43514
	 */
	public function test_get_pages_cache_empty() {
		wp_cache_delete( 'last_changed', 'posts' );
		$this->assertFalse( wp_cache_get( 'last_changed', 'posts' ) );

		$num_queries = get_num_queries();

		$pages = get_pages(); // Database gets queried.

		$this->assertSame( $num_queries + 1, get_num_queries() );

		$num_queries = get_num_queries();

		$pages = get_pages(); // Database should not get queried.

		$this->assertSame( $num_queries, get_num_queries() );
	}

	/**
	 * @ticket 40669
	 */
	public function test_get_pages_cache_should_be_invalidated_by_add_post_meta() {
		$posts = self::factory()->post->create_many(
			2,
			array(
				'post_type' => 'page',
			)
		);

		add_post_meta( $posts[0], 'foo', 'bar' );

		$cached = get_pages(
			array(
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$cached_ids = wp_list_pluck( $cached, 'ID' );
		$this->assertSameSets( array( $posts[0] ), $cached_ids );

		add_post_meta( $posts[1], 'foo', 'bar' );

		$found = get_pages(
			array(
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$found_ids = wp_list_pluck( $found, 'ID' );
		$this->assertSameSets( $posts, $found_ids );
	}

	/**
	 * @ticket 40669
	 */
	public function test_get_pages_cache_should_be_invalidated_by_update_post_meta() {
		$posts = self::factory()->post->create_many(
			2,
			array(
				'post_type' => 'page',
			)
		);

		add_post_meta( $posts[0], 'foo', 'bar' );
		add_post_meta( $posts[1], 'foo', 'bar' );

		$cached = get_pages(
			array(
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$cached_ids = wp_list_pluck( $cached, 'ID' );
		$this->assertSameSets( $posts, $cached_ids );

		update_post_meta( $posts[1], 'foo', 'baz' );

		$found = get_pages(
			array(
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$found_ids = wp_list_pluck( $found, 'ID' );
		$this->assertSameSets( array( $posts[0] ), $found_ids );
	}

	/**
	 * @ticket 40669
	 */
	public function test_get_pages_cache_should_be_invalidated_by_delete_post_meta() {
		$posts = self::factory()->post->create_many(
			2,
			array(
				'post_type' => 'page',
			)
		);

		add_post_meta( $posts[0], 'foo', 'bar' );
		add_post_meta( $posts[1], 'foo', 'bar' );

		$cached = get_pages(
			array(
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$cached_ids = wp_list_pluck( $cached, 'ID' );
		$this->assertSameSets( $posts, $cached_ids );

		delete_post_meta( $posts[1], 'foo' );

		$found = get_pages(
			array(
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$found_ids = wp_list_pluck( $found, 'ID' );
		$this->assertSameSets( array( $posts[0] ), $found_ids );
	}

	/**
	 * @ticket 40669
	 */
	public function test_get_pages_cache_should_be_invalidated_by_delete_post_meta_by_key() {
		$posts = self::factory()->post->create_many(
			2,
			array(
				'post_type' => 'page',
			)
		);

		add_post_meta( $posts[0], 'foo', 'bar' );
		add_post_meta( $posts[1], 'foo', 'bar' );

		$cached = get_pages(
			array(
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$cached_ids = wp_list_pluck( $cached, 'ID' );
		$this->assertSameSets( $posts, $cached_ids );

		delete_post_meta_by_key( 'foo' );

		$found = get_pages(
			array(
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$found_ids = wp_list_pluck( $found, 'ID' );
		$this->assertSameSets( array(), $found_ids );
	}

	/**
	 * @ticket 20376
	 */
	public function test_get_pages_meta() {
		$posts = self::factory()->post->create_many( 3, array( 'post_type' => 'page' ) );
		add_post_meta( $posts[0], 'some-meta-key', '0' );
		add_post_meta( $posts[1], 'some-meta-key', '' );
		add_post_meta( $posts[2], 'some-meta-key', '1' );

		$this->assertCount(
			1,
			get_pages(
				array(
					'meta_key'   => 'some-meta-key',
					'meta_value' => '0',
				)
			)
		);
		$this->assertCount(
			1,
			get_pages(
				array(
					'meta_key'   => 'some-meta-key',
					'meta_value' => '1',
				)
			)
		);
		$this->assertCount( 3, get_pages( array( 'meta_key' => 'some-meta-key' ) ) );
	}

	/**
	 * @ticket 22074
	 */
	public function test_get_pages_include_exclude() {
		$page_ids = array();

		foreach ( range( 1, 20 ) as $i ) {
			$page_ids[] = self::factory()->post->create( array( 'post_type' => 'page' ) );
		}

		$inc = array_slice( $page_ids, 0, 10 );
		sort( $inc );
		$exc = array_slice( $page_ids, 10 );
		sort( $exc );

		$include    = get_pages( array( 'include' => $inc ) );
		$inc_result = wp_list_pluck( $include, 'ID' );
		sort( $inc_result );
		$this->assertSame( $inc, $inc_result );

		$exclude    = get_pages( array( 'exclude' => $exc ) );
		$exc_result = wp_list_pluck( $exclude, 'ID' );
		sort( $exc_result );
		$this->assertSame( $inc, $exc_result );
	}

	/**
	 * @ticket 12821
	 * @covers ::get_pages
	 */
	public function test_get_pages_test_filter() {
		register_post_type( 'wptests_pt', array( 'hierarchical' => true ) );

		$posts              = self::factory()->post->create_many(
			2,
			array(
				'post_type' => 'wptests_pt',
			)
		);
		$query_args_values  = array();
		$parsed_args_values = array();

		// Filter the query to return the wptests_pt post type.
		add_filter(
			'get_pages_query_args',
			static function ( $query_args, $parsed_args ) use ( &$query_args_values, &$parsed_args_values ) {
				$query_args['post_type'] = 'wptests_pt';
				$query_args_values       = $query_args;
				$parsed_args_values      = $parsed_args;
				return $query_args;
			},
			10,
			2
		);

		$pages    = get_pages();
		$page_ids = wp_list_pluck( $pages, 'ID' );
		$this->assertSameSets( $posts, $page_ids, 'The return post ids should match the post type wptests_pt.' );

		$query_args = array(
			'orderby'                => array( 'post_title' => 'ASC' ),
			'order'                  => 'ASC',
			'post__not_in'           => array(),
			'meta_key'               => '',
			'meta_value'             => '',
			'posts_per_page'         => -1,
			'offset'                 => 0,
			'post_type'              => 'wptests_pt',
			'post_status'            => array( 'publish' ),
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
		);

		$this->assertSameSets( $query_args, $query_args_values, 'Query arguments should match expected values' );

		$parsed_args = array(
			'child_of'     => 0,
			'sort_order'   => 'ASC',
			'sort_column'  => 'post_title',
			'hierarchical' => 1,
			'exclude'      => array(),
			'include'      => array(),
			'meta_key'     => '',
			'meta_value'   => '',
			'authors'      => '',
			'parent'       => -1,
			'exclude_tree' => array(),
			'number'       => '',
			'offset'       => 0,
			'post_type'    => 'page',
			'post_status'  => 'publish',
		);

		$this->assertSameSets( $parsed_args, $parsed_args_values, 'Parsed arguments should match expected values' );
	}

	/**
	 * @ticket 12821
	 * @covers ::get_pages
	 * @dataProvider data_get_pages_args
	 */
	public function test_get_pages_args_test_filter( $args, $expected_query_args ) {
		$filter = new MockAction();
		add_filter( 'get_pages_query_args', array( $filter, 'filter' ), 10, 2 );

		$results = get_pages( $args );

		$this->assertIsArray( $results, 'get_pages should result an array' );

		$filter_args = $filter->get_args();

		$default_args = array(
			'orderby'                => array( 'post_title' => 'ASC' ),
			'order'                  => 'ASC',
			'post__not_in'           => array(),
			'meta_key'               => '',
			'meta_value'             => '',
			'posts_per_page'         => -1,
			'offset'                 => 0,
			'post_type'              => 'page',
			'post_status'            => array( 'publish' ),
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
		);

		$query_args = wp_parse_args( $expected_query_args, $default_args );

		$this->assertSameSets( $query_args, $filter_args[0][0], 'Unexpected $query_args for get_pages_query_args filter' );

		$defaults = array(
			'child_of'     => 0,
			'sort_order'   => 'ASC',
			'sort_column'  => 'post_title',
			'hierarchical' => 1,
			'exclude'      => array(),
			'include'      => array(),
			'meta_key'     => '',
			'meta_value'   => '',
			'authors'      => '',
			'parent'       => -1,
			'exclude_tree' => array(),
			'number'       => '',
			'offset'       => 0,
			'post_type'    => 'page',
			'post_status'  => 'publish',
		);

		$parsed_args = wp_parse_args( $args, $defaults );
		$this->assertSameSets( $parsed_args, $filter_args[0][1], 'Unexpected $parsed_args for get_pages_query_args filter' );
	}

	public static function data_get_pages_args() {
		return array(
			'default'            => array(
				'args'                => array(),
				'expected_query_args' => array(),
			),
			'exclude'            => array(
				'args'                => array( 'exclude' => array( 1, 2, 4 ) ),
				'expected_query_args' => array( 'post__not_in' => array( 1, 2, 4 ) ),
			),
			'post status'        => array(
				'args'                => array( 'post_status' => 'draft' ),
				'expected_query_args' => array( 'post_status' => array( 'draft' ) ),
			),
			'number'             => array(
				'args'                => array( 'number' => 99 ),
				'expected_query_args' => array( 'posts_per_page' => 99 ),
			),
			'meta query'         => array(
				'args'                => array(
					'meta_key'   => 'foo',
					'meta_value' => 'bar',
				),
				'expected_query_args' => array(
					'meta_key'   => 'foo',
					'meta_value' => 'bar',
				),
			),
			'post parent number' => array(
				'args'                => array( 'parent' => 5 ),
				'expected_query_args' => array( 'post_parent' => 5 ),
			),
			'post parent array'  => array(
				'args'                => array( 'parent' => array( 5 ) ),
				'expected_query_args' => array( 'post_parent__in' => array( 5 ) ),
			),
			'offset'             => array(
				'args'                => array( 'offset' => 2 ),
				'expected_query_args' => array( 'offset' => 2 ),
			),
			'authors'            => array(
				'args'                => array( 'authors' => 2 ),
				'expected_query_args' => array( 'author__in' => array( 2 ) ),
			),
			'sort order'         => array(
				'args'                => array( 'sort_order' => 'DESC' ),
				'expected_query_args' => array(
					'order'   => 'DESC',
					'orderby' => array( 'post_title' => 'DESC' ),
				),
			),
		);
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_include_ignores_meta_key() {
		$posts = self::factory()->post->create_many(
			2,
			array(
				'post_type' => 'page',
			)
		);

		$pages = get_pages(
			array(
				'include'    => $posts,
				'meta_key'   => 'foo',
				'meta_value' => 'bar',
			)
		);

		$page_ids = wp_list_pluck( $pages, 'ID' );
		$this->assertSameSets( $posts, $page_ids );
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_include_ignores_exclude() {
		$includes = self::factory()->post->create_many(
			2,
			array(
				'post_type' => 'page',
			)
		);

		$excludes = self::factory()->post->create_many(
			2,
			array(
				'post_type' => 'page',
			)
		);

		$pages = get_pages(
			array(
				'include' => $includes,
				'exclude' => $excludes,
			)
		);

		$page_ids = wp_list_pluck( $pages, 'ID' );
		$this->assertSameSets( $includes, $page_ids );
	}

	public function test_get_pages_exclude_tree() {
		$post_id1 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$post_id2 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $post_id1,
			)
		);
		$post_id3 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$post_id4 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $post_id3,
			)
		);

		$all = get_pages();

		$this->assertCount( 4, $all );

		$exclude1 = get_pages( "exclude_tree=$post_id1" );
		$this->assertCount( 2, $exclude1 );

		$exclude2 = get_pages( array( 'exclude_tree' => $post_id1 ) );
		$this->assertCount( 2, $exclude2 );

		$exclude3 = get_pages( array( 'exclude_tree' => array( $post_id1 ) ) );
		$this->assertCount( 2, $exclude3 );

		$exclude4 = get_pages( array( 'exclude_tree' => array( $post_id1, $post_id2 ) ) );
		$this->assertCount( 2, $exclude4 );

		$exclude5 = get_pages( array( 'exclude_tree' => array( $post_id1, $post_id3 ) ) );
		$this->assertCount( 0, $exclude5 );

		$post_id5 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$post_id6 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $post_id5,
			)
		);

		$exclude6 = get_pages( array( 'exclude_tree' => array( $post_id1, $post_id3 ) ) );
		$this->assertCount( 2, $exclude6 );
	}

	/**
	 * @ticket 9470
	 */
	public function test_get_pages_parent() {
		$page_id1 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_id2 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_id1,
			)
		);
		$page_id3 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_id2,
			)
		);
		$page_id4 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_id1,
			)
		);

		$pages = get_pages(
			array(
				'parent'       => 0,
				'hierarchical' => false,
			)
		);
		$this->assertSameSets( array( $page_id1 ), wp_list_pluck( $pages, 'ID' ) );

		$pages = get_pages(
			array(
				'parent'       => $page_id1,
				'hierarchical' => false,
			)
		);
		$this->assertSameSets( array( $page_id2, $page_id4 ), wp_list_pluck( $pages, 'ID' ) );

		$pages = get_pages(
			array(
				'parent'       => array( $page_id1, $page_id2 ),
				'hierarchical' => false,
			)
		);
		$this->assertSameSets( array( $page_id2, $page_id3, $page_id4 ), wp_list_pluck( $pages, 'ID' ) );

		$pages = get_pages( array( 'parent' => 0 ) );
		$this->assertSameSets( array( $page_id1 ), wp_list_pluck( $pages, 'ID' ) );

		$pages = get_pages( array( 'parent' => $page_id1 ) );
		$this->assertSameSets( array( $page_id2, $page_id4 ), wp_list_pluck( $pages, 'ID' ) );

		$pages = get_pages( array( 'parent' => array( $page_id1, $page_id2 ) ) );
		$this->assertSameSets( array( $page_id2, $page_id3, $page_id4 ), wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 22208
	 */
	public function test_get_children_fields_ids() {
		$post_id   = self::factory()->post->create();
		$child_ids = self::factory()->post->create_many( 5, array( 'post_parent' => $post_id ) );

		$post_ids = get_children(
			array(
				'fields'      => 'ids',
				'post_parent' => $post_id,
			)
		);
		$this->assertSameSets( $child_ids, $post_ids );
	}

	/**
	 * @ticket 25750
	 */
	public function test_get_pages_hierarchical_and_no_parent() {
		global $wpdb;
		$page_1 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_2 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);
		$page_3 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);
		$page_4 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_2,
			)
		);

		$pages              = get_pages(); // Defaults: hierarchical = true, parent = -1.
		$pages_default_args = get_pages(
			array(
				'hierarchical' => true,
				'parent'       => -1,
			)
		);
		// Confirm the defaults.
		$this->assertEqualSets( $pages, $pages_default_args );

		/*
		 * Here's the tree we are testing:
		 *
		 * page 1
		 * - page 2
		 * -- page 4
		 * - page 3
		 *
		 * If hierarchical => true works, the order will be 1,2,4,3.
		 * If it doesn't, they will be in the creation order, 1,2,3,4.
		 */

		$this->assertSameSets( array( $page_1, $page_2, $page_4, $page_3 ), wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 18701
	 */
	public function test_get_pages_hierarchical_empty_child_of() {
		$page_1 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_2 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_3 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);
		$page_4 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);

		$pages        = get_pages(); // Defaults: hierarchical = true, child_of = '', parent = -1.
		$default_args = get_pages(
			array(
				'hierarchical' => true,
				'child_of'     => '',
			)
		);

		$this->assertEqualSets( $pages, $default_args );

		/*
		 * Page tree:
		 *
		 * page 1 (parent 0)
		 * – page 3 (parent 1)
		 * – page 4 (parent 1)
		 * page 2 (parent 0)
		 *
		 * With default arguments, if child_of is empty (normalized to 0), only pages with a matching
		 * post_parent will be returned, in the order they were created: 1, 2.
		 */

		$found_pages = wp_list_filter( $pages, array( 'post_parent' => 0 ) );

		$this->assertSameSets( array( $page_1, $page_2 ), wp_list_pluck( $found_pages, 'ID' ) );
	}

	/**
	 * @ticket 18701
	 */
	public function test_get_pages_non_hierarchical_empty_child_of() {
		$page_1 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_2 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_3 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);
		$page_4 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);

		$pages = get_pages( array( 'hierarchical' => false ) ); // child_of = '', parent = -1.

		/*
		 * Page tree:
		 *
		 * page 1 (parent 0)
		 * – page 3 (parent 1)
		 * – page 4 (parent 1)
		 * page 2 (parent 0)
		 *
		 * If hierarchical is false and child_of is empty (normalized to 0), pages will be returned
		 * in order of creation: 1, 2, 3, 4, regardless of parent.
		 */

		$this->assertSameSets( array( $page_1, $page_2, $page_3, $page_4 ), wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 18701
	 */
	public function test_get_pages_hierarchical_non_empty_child_of() {
		$page_1 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_2 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_3 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);
		$page_4 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_3,
			)
		);
		$page_5 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);

		$pages = get_pages( array( 'child_of' => $page_1 ) ); // Defaults: hierarchical = true, parent = -1.

		/*
		 * Page tree:
		 *
		 * page 1 (parent 0)
		 * – page 3 (parent 1)
		 * –– page 4 (parent 3)
		 * – page 5 (parent 1)
		 * page 2 (parent 0)
		 *
		 * If hierarchical is true (default), and child_of is not empty, pages will be returned
		 * hierarchically in order of creation: 3, 4, 5.
		 */

		$this->assertSameSets( array( $page_3, $page_4, $page_5 ), wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 18701
	 */
	public function test_get_pages_non_hierarchical_non_empty_child_of() {
		$page_1 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_2 = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_3 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);
		$page_4 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_3,
			)
		);
		$page_5 = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page_1,
			)
		);

		$pages = get_pages(
			array(
				'hierarchical' => false,
				'child_of'     => $page_1,
			)
		);

		/*
		 * Page tree:
		 *
		 * page 1 (parent 0)
		 * – page 3 (parent 1)
		 * –– page 4 (parent 3)
		 * – page 5 (parent 1)
		 * page 2 (parent 0)
		 *
		 * If hierarchical is false, and child_of is not empty, pages will (apparently) be returned
		 * hierarchically anyway in order of creation: 3, 4, 5.
		 */
		$this->assertSameSets( array( $page_3, $page_4, $page_5 ), wp_list_pluck( $pages, 'ID' ) );

		// How it should work.
		$found_pages = wp_list_filter( $pages, array( 'post_parent' => $page_1 ) );
		$this->assertSameSets( array( $page_3, $page_5 ), wp_list_pluck( $found_pages, 'ID' ) );
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_post_type() {
		register_post_type( 'wptests_pt', array( 'hierarchical' => true ) );
		$posts = self::factory()->post->create_many( 2, array( 'post_type' => 'wptests_pt' ) );
		$pages = get_pages(
			array(
				'post_type' => 'wptests_pt',
			)
		);
		$this->assertSameSets( $posts, wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_post_status() {
		register_post_status(
			'foo',
			array(
				'public' => true,
			)
		);

		$posts = self::factory()->post->create_many(
			2,
			array(
				'post_type'   => 'page',
				'post_status' => 'foo',
			)
		);
		$pages = get_pages(
			array(
				'post_status' => 'foo',
			)
		);

		$this->assertSameSets( $posts, wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_offset() {
		$posts = self::factory()->post->create_many( 4, array( 'post_type' => 'page' ) );
		$pages = get_pages(
			array(
				'offset' => 2,
				'number' => 2,
			)
		);

		$this->assertSameSets( array( $posts[2], $posts[3] ), wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_author() {
		$author_1 = self::$author_id_1;
		$posts    = self::factory()->post->create_many(
			2,
			array(
				'post_type'   => 'page',
				'post_author' => $author_1,
			)
		);
		$pages    = get_pages(
			array(
				'authors' => $author_1,
			)
		);

		$this->assertSameSets( $posts, wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_multiple_authors() {
		$author_1 = self::$author_id_1;
		$post_1   = self::factory()->post->create(
			array(
				'post_title'  => 'Page 1',
				'post_type'   => 'page',
				'post_author' => $author_1,
				'post_date'   => '2007-01-01 00:00:00',
			)
		);

		$author_2 = self::$author_id_2;
		$post_2   = self::factory()->post->create(
			array(
				'post_title'  => 'Page 2',
				'post_type'   => 'page',
				'post_author' => $author_2,
				'post_date'   => '2007-01-01 00:00:00',
			)
		);
		$pages    = get_pages(
			array(
				'authors' => "{$author_1}, {$author_2}",
			)
		);

		$this->assertSameSets( array( $post_1, $post_2 ), wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_multiple_authors_by_user_login() {
		$author_1 = self::$author_id_1;
		$post_1   = self::factory()->post->create(
			array(
				'post_title'  => 'Page 1',
				'post_type'   => 'page',
				'post_author' => $author_1,
				'post_date'   => '2007-01-01 00:00:00',
			)
		);

		$author_2 = self::$author_id_2;
		$post_2   = self::factory()->post->create(
			array(
				'post_title'  => 'Page 2',
				'post_type'   => 'page',
				'post_author' => $author_2,
				'post_date'   => '2007-01-01 00:00:00',
			)
		);
		$pages    = get_pages(
			array(
				'authors' => 'author1, author2',
			)
		);

		$this->assertSameSets( array( $post_1, $post_2 ), wp_list_pluck( $pages, 'ID' ) );
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_orderby() {
		global $wpdb;
		// 'rand' is a valid value.
		get_pages( array( 'sort_column' => 'rand' ) );
		$this->assertStringContainsString(
			'ORDER BY RAND()',
			$wpdb->last_query,
			'Check that ORDER is random.'
		);

		// This isn't allowed.
		get_pages( array( 'sort_order' => 'rand' ) );
		$this->assertStringContainsString(
			'ORDER BY',
			$wpdb->last_query,
			'Check that ORDER BY is present.'
		);
		$this->assertStringNotContainsString(
			'RAND()',
			$wpdb->last_query,
			'Check that ORDER is not random.'
		);
		$this->assertStringContainsString(
			'DESC',
			$wpdb->last_query,
			'Check that DESC is not present.'
		);

		// 'none' is a valid value.
		get_pages( array( 'sort_column' => 'none' ) );
		$this->assertStringNotContainsString(
			'ORDER BY',
			$wpdb->last_query,
			'Check that ORDER BY is not present.'
		);
		$this->assertStringNotContainsString(
			'DESC',
			$wpdb->last_query,
			'Check that DESC is not present.'
		);
		$this->assertStringNotContainsString(
			'ASC',
			$wpdb->last_query,
			'Check that ASC is not present.'
		);

		// False is a valid value.
		get_pages( array( 'sort_column' => false ) );
		$this->assertStringContainsString(
			'ORDER BY',
			$wpdb->last_query,
			'Check that ORDER BY is present if sort_column is false.'
		);

		// Empty array() is a valid value.
		get_pages( array( 'sort_column' => array() ) );
		$this->assertStringContainsString(
			'ORDER BY',
			$wpdb->last_query,
			'Check that ORDER BY is present if sort_column is an empty array.'
		);
	}

	/**
	 * @ticket 12821
	 */
	public function test_get_pages_order() {
		global $wpdb;

		get_pages(
			array(
				'sort_column' => 'post_type',
			)
		);
		$this->assertStringContainsString(
			"ORDER BY $wpdb->posts.post_type ASC",
			$wpdb->last_query,
			'Check that ORDER is post type.'
		);

		get_pages(
			array(
				'sort_column' => 'title',
				'sort_order'  => 'foo',
			)
		);
		$this->assertStringContainsString(
			"ORDER BY $wpdb->posts.post_title DESC",
			$wpdb->last_query,
			'Check that ORDER is default.'
		);

		get_pages(
			array(
				'sort_order'  => 'asc',
				'sort_column' => 'date',
			)
		);
		$this->assertStringContainsString(
			"ORDER BY $wpdb->posts.post_date ASC",
			$wpdb->last_query,
			'Check that ORDER is post date.'
		);
	}

	/**
	 * Tests that the legacy `post_modified_gmt` orderby values are translated to the proper `WP_Query` values.
	 *
	 * @ticket 59226
	 */
	public function test_get_pages_order_by_post_modified_gmt() {
		global $wpdb;

		get_pages(
			array(
				'sort_column' => 'post_modified_gmt',
			)
		);
		$this->assertStringContainsString(
			"ORDER BY $wpdb->posts.post_modified ASC",
			$wpdb->last_query,
			'Check that ORDER is post modified when using post_modified_gmt.'
		);

		get_pages(
			array(
				'sort_column' => 'modified_gmt',
			)
		);
		$this->assertStringContainsString(
			"ORDER BY $wpdb->posts.post_modified ASC",
			$wpdb->last_query,
			'Check that ORDER is post modified when using modified_gmt.'
		);
	}

	/**
	 * @ticket 41714
	 *
	 * @dataProvider data_dropdown_fields_args
	 *
	 * @param array $args Arguments for get_pages(), with `true` standing for the parent page ID.
	 */
	public function test_dropdown_fields_return_the_same_pages_in_the_same_order( $args ) {
		$parent_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Parent',
				'menu_order' => 2,
			)
		);
		$child_id  = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Child',
				'post_parent' => $parent_id,
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Grandchild',
				'post_parent' => $child_id,
			)
		);
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Another',
				'menu_order' => 1,
			)
		);
		foreach ( array( 'child_of', 'exclude_tree' ) as $key ) {
			if ( isset( $args[ $key ] ) ) {
				$args[ $key ] = 'child_of' === $key ? $parent_id : $child_id;
			}
		}

		$full  = get_pages( $args );
		$light = get_pages( array_merge( $args, array( 'fields' => 'dropdown' ) ) );

		$this->assertNotEmpty( $full );
		$this->assertContainsOnlyInstancesOf( WP_Post::class, $light );
		$this->assertSame( wp_list_pluck( $full, 'ID' ), wp_list_pluck( $light, 'ID' ) );
		$this->assertSame( wp_list_pluck( $full, 'post_title' ), wp_list_pluck( $light, 'post_title' ) );
		$this->assertSame( wp_list_pluck( $full, 'post_parent' ), wp_list_pluck( $light, 'post_parent' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_dropdown_fields_args() {
		return array(
			'defaults'     => array( array() ),
			'flat'         => array( array( 'hierarchical' => false ) ),
			'menu order'   => array( array( 'sort_column' => 'menu_order, post_title' ) ),
			'descending'   => array( array( 'sort_order' => 'DESC' ) ),
			'child of'     => array( array( 'child_of' => true ) ),
			'exclude tree' => array( array( 'exclude_tree' => true ) ),
			'number'       => array(
				array(
					'number'       => 2,
					'hierarchical' => false,
				),
			),
		);
	}

	/**
	 * @ticket 41714
	 */
	public function test_dropdown_fields_leave_out_content_and_the_post_cache() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'     => 'page',
				'post_title'    => 'A page',
				'post_content'  => 'Long content',
				'post_password' => 'secret',
			)
		);
		clean_post_cache( $page_id );

		$pages = get_pages( array( 'fields' => 'dropdown' ) );

		$this->assertSame( array( $page_id ), wp_list_pluck( $pages, 'ID' ) );
		$this->assertSame( 'A page', $pages[0]->post_title );
		$this->assertSame( 'secret', $pages[0]->post_password );
		$this->assertSame( '', $pages[0]->post_content );
		$this->assertFalse( wp_cache_get( $page_id, 'posts' ), 'A partial page must not be cached as the full page.' );
		$this->assertSame( 'Long content', get_post( $page_id )->post_content );
	}

	/**
	 * @ticket 41714
	 */
	public function test_dropdown_fields_are_cached_until_pages_change() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Original Title',
			)
		);

		$first       = get_pages( array( 'fields' => 'dropdown' ) );
		$num_queries = get_num_queries();
		$second      = get_pages( array( 'fields' => 'dropdown' ) );

		$this->assertSame( $num_queries, get_num_queries(), 'The second call should be served from the cache.' );
		$this->assertSame( wp_list_pluck( $first, 'post_title' ), wp_list_pluck( $second, 'post_title' ) );

		// Updating an existing page keeps the same ID list and must still invalidate the salted cache.
		wp_update_post(
			array(
				'ID'         => $page_id,
				'post_title' => 'Updated Title',
			)
		);
		$updated = get_pages( array( 'fields' => 'dropdown' ) );
		$this->assertSame( array( 'Updated Title' ), wp_list_pluck( $updated, 'post_title' ) );

		$new_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertContains( $new_id, wp_list_pluck( get_pages( array( 'fields' => 'dropdown' ) ), 'ID' ) );
	}

	/**
	 * @ticket 41714
	 */
	public function test_dropdown_fields_share_cache_across_sort_orders() {
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Zebra',
				'menu_order' => 1,
			)
		);
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Alpha',
				'menu_order' => 2,
			)
		);

		$by_title = get_pages(
			array(
				'fields'      => 'dropdown',
				'sort_column' => 'post_title',
			)
		);
		$this->assertSame( array( 'Alpha', 'Zebra' ), wp_list_pluck( $by_title, 'post_title' ) );

		$queries = array();
		$collect = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $collect );
		$by_menu_order = get_pages(
			array(
				'fields'      => 'dropdown',
				'sort_column' => 'menu_order, post_title',
			)
		);
		remove_filter( 'query', $collect );

		$this->assertSame( array( 'Zebra', 'Alpha' ), wp_list_pluck( $by_menu_order, 'post_title' ) );
		$this->assertStringNotContainsString( 'WHERE ID IN', implode( "\n", $queries ) );
	}

	/**
	 * @ticket 41714
	 */
	public function test_dropdown_fields_with_no_pages_returns_empty_array() {
		$queries = array();
		$collect = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $collect );
		$pages = get_pages( array( 'fields' => 'dropdown' ) );
		remove_filter( 'query', $collect );

		$this->assertSame( array(), $pages );
		$this->assertStringNotContainsString( 'WHERE ID IN', implode( "\n", $queries ) );
	}

	/**
	 * @ticket 41714
	 */
	public function test_default_get_pages_does_not_add_fields_to_filter_args() {
		$seen_query_args  = null;
		$seen_parsed_args = null;

		add_filter(
			'get_pages_query_args',
			static function ( $query_args, $parsed_args ) use ( &$seen_query_args, &$seen_parsed_args ) {
				$seen_query_args  = $query_args;
				$seen_parsed_args = $parsed_args;
				return $query_args;
			},
			10,
			2
		);

		$seen_get_pages_args = null;
		add_filter(
			'get_pages',
			static function ( $pages, $parsed_args ) use ( &$seen_get_pages_args ) {
				$seen_get_pages_args = $parsed_args;
				return $pages;
			},
			10,
			2
		);

		get_pages();

		$this->assertIsArray( $seen_query_args );
		$this->assertArrayNotHasKey( 'fields', $seen_query_args );
		$this->assertIsArray( $seen_parsed_args );
		$this->assertArrayNotHasKey( 'fields', $seen_parsed_args );
		$this->assertIsArray( $seen_get_pages_args );
		$this->assertArrayNotHasKey( 'fields', $seen_get_pages_args );
	}

	/**
	 * @ticket 41714
	 */
	public function test_dropdown_fields_return_full_pages_when_a_filter_removes_the_ids_query() {
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => 'Long content',
			)
		);
		add_filter(
			'get_pages_query_args',
			static function ( $query_args ) {
				unset( $query_args['fields'] );
				return $query_args;
			}
		);

		$pages = get_pages( array( 'fields' => 'dropdown' ) );

		$this->assertSame( 'Long content', $pages[0]->post_content );
	}
}
