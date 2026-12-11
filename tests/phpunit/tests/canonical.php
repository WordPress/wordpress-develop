<?php
/**
 * Tests Canonical redirections.
 *
 * In the process of doing so, it also tests WP, WP_Rewrite and WP_Query, A fail here may show a bug in any one of these areas.
 *
 * @group canonical
 * @group rewrite
 * @group query
 */
class Tests_Canonical extends WP_Canonical_UnitTestCase {

	public static $private_cpt_post;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		// Set up fixtures in WP_Canonical_UnitTestCase.
		parent::wpSetUpBeforeClass( $factory );

		self::set_up_custom_post_types();
		self::$private_cpt_post = $factory->post->create(
			array(
				'post_type'  => 'wp_tests_private',
				'post_title' => 'private-cpt-post',
			)
		);
	}

	/**
	 * Tears down shared fixtures after class.
	 */
	public static function wpTearDownAfterClass() {
		unregister_post_type( 'wp_tests_private' );

		parent::wpTearDownAfterClass();
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$author_id );
		self::set_up_custom_post_types();

		update_option( 'wp_attachment_pages_enabled', 1 );
	}

	/**
	 * Register custom post type for tests.
	 *
	 * Register non publicly queryable post type with public set to true.
	 *
	 * These arguments are intentionally contradictory for the test associated
	 * with ticket #59795.
	 */
	public static function set_up_custom_post_types() {
		register_post_type(
			'wp_tests_private',
			array(
				'public'             => true,
				'publicly_queryable' => false,
			)
		);
	}

	/**
	 * @dataProvider data_canonical
	 */
	public function test_canonical( $test_url, $expected, $ticket = 0, $expected_doing_it_wrong = array() ) {

		if ( false !== strpos( $test_url, '%d' ) ) {
			if ( false !== strpos( $test_url, '/?author=%d' ) ) {
				$test_url = sprintf( $test_url, self::$author_id );
			}
			if ( false !== strpos( $test_url, '?cat=%d' ) ) {
				$test_url = sprintf( $test_url, self::$terms[ $expected['url'] ] );
			}
		}

		$this->assertCanonical( $test_url, $expected, $ticket, $expected_doing_it_wrong );
	}

	public static function data_canonical() {
		/*
		 * Data format:
		 * [0]: Test URL.
		 * [1]: Expected results: Any of the following can be used.
		 *      array( 'url': expected redirection location, 'qv': expected query vars to be set via the rewrite AND $_GET );
		 *      array( expected query vars to be set, same as 'qv' above )
		 *      (string) expected redirect location
		 * [2]: (optional) The ticket the test refers to, Can be skipped if unknown.
		 * [3]: (optional) Array of class/function names expected to throw `_doing_it_wrong()` notices.
		 */

		// Please Note: A few test cases are commented out below, look at the test case following it.
		// In most cases it's simply showing 2 options for the "proper" redirect.
		return array(
			// Categories.
			array( '?cat=%d', array( 'url' => '/category/parent/' ), 15256 ),
			array( '?cat=%d', array( 'url' => '/category/parent/child-1/' ), 15256 ),
			array( '?cat=%d', array( 'url' => '/category/parent/child-1/child-2/' ) ), // No children.
			array(
				'/category/uncategorized/',
				array(
					'url' => '/category/uncategorized/',
					'qv'  => array( 'category_name' => 'uncategorized' ),
				),
			),
			array(
				'/category/uncategorized/page/2/',
				array(
					'url' => '/category/uncategorized/page/2/',
					'qv'  => array(
						'category_name' => 'uncategorized',
						'paged'         => 2,
					),
				),
			),
			array(
				'/category/uncategorized/?paged=2',
				array(
					'url' => '/category/uncategorized/page/2/',
					'qv'  => array(
						'category_name' => 'uncategorized',
						'paged'         => 2,
					),
				),
			),
			array(
				'/category/uncategorized/?paged=2&category_name=uncategorized',
				array(
					'url' => '/category/uncategorized/page/2/',
					'qv'  => array(
						'category_name' => 'uncategorized',
						'paged'         => 2,
					),
				),
				17174,
			),

			// Categories & intersections with other vars.
			array(
				'/category/uncategorized/?tag=post-formats',
				array(
					'url' => '/category/uncategorized/?tag=post-formats',
					'qv'  => array(
						'category_name' => 'uncategorized',
						'tag'           => 'post-formats',
					),
				),
			),
			array(
				'/?category_name=cat-a,cat-b',
				array(
					'url' => '/?category_name=cat-a,cat-b',
					'qv'  => array( 'category_name' => 'cat-a,cat-b' ),
				),
			),

			// Taxonomies with extra query vars.
			array( '/category/cat-a/page/1/?test=one%20two', '/category/cat-a/?test=one%20two', 18086 ), // Extra query vars should stay encoded.

			// Categories with dates.
			array(
				'/2008/04/?cat=1',
				array(
					'url' => '/2008/04/?cat=1',
					'qv'  => array(
						'cat'      => '1',
						'year'     => '2008',
						'monthnum' => '04',
					),
				),
				17661,
			),
			/*
			array(
				'/2008/?category_name=cat-a',
					array(
						'url' => '/2008/?category_name=cat-a',
						'qv'  => array(
							'category_name' => 'cat-a',
							'year'          => '2008'
						)
					)
			),
			*/

			// Pages.
			array( '/child-page-1/', '/parent-page/child-page-1/' ),
			array( '/?page_id=144', '/parent-page/child-page-1/' ),
			array( '/abo', '/about/' ),
			array( '/parent/child1/grandchild/', '/parent/child1/grandchild/' ),
			array( '/parent/child2/grandchild/', '/parent/child2/grandchild/' ),

			// Posts.
			array( '?p=587', '/2008/06/02/post-format-test-audio/' ),
			array( '/?name=images-test', '/2008/09/03/images-test/' ),
			// Incomplete slug should resolve and remove the ?name= parameter.
			array( '/?name=images-te', '/2008/09/03/images-test/', 20374 ),
			// Page slug should resolve to post slug and remove the ?pagename= parameter.
			array( '/?pagename=images-test', '/2008/09/03/images-test/', 20374 ),

			array( '/2008/06/02/post-format-test-au/', '/2008/06/02/post-format-test-audio/' ),
			array( '/2008/06/post-format-test-au/', '/2008/06/02/post-format-test-audio/' ),
			array( '/2008/post-format-test-au/', '/2008/06/02/post-format-test-audio/' ),
			array( '/2010/post-format-test-au/', '/2008/06/02/post-format-test-audio/' ), // A year the post is not in.
			array( '/post-format-test-au/', '/2008/06/02/post-format-test-audio/' ),

			// Pagination.
			array(
				'/2008/09/03/multipage-post-test/3/',
				array(
					'url' => '/2008/09/03/multipage-post-test/3/',
					'qv'  => array(
						'name'     => 'multipage-post-test',
						'year'     => '2008',
						'monthnum' => '09',
						'day'      => '03',
						'page'     => '3',
					),
				),
			),
			array( '/2008/09/03/multipage-post-test/?page=3', '/2008/09/03/multipage-post-test/3/' ),
			array( '/2008/09/03/multipage-post-te?page=3', '/2008/09/03/multipage-post-test/3/' ),

			array( '/2008/09/03/non-paged-post-test/3/', '/2008/09/03/non-paged-post-test/' ),
			array( '/2008/09/03/non-paged-post-test/?page=3', '/2008/09/03/non-paged-post-test/' ),

			// Comments.
			array( '/2008/03/03/comment-test/?cpage=2', '/2008/03/03/comment-test/comment-page-2/' ),

			// Attachments.
			array( '/?attachment_id=611', '/2008/06/10/post-format-test-gallery/canola2/' ),
			array( '/2008/06/10/post-format-test-gallery/?attachment_id=611', '/2008/06/10/post-format-test-gallery/canola2/' ),

			// Dates.
			array( '/?m=2008', '/2008/' ),
			array( '/?m=200809', '/2008/09/' ),
			array( '/?m=20080905', '/2008/09/05/' ),

			array( '/2008/?day=05', '/2008/?day=05' ), // No redirect.
			array( '/2008/09/?day=05', '/2008/09/05/' ),
			array( '/2008/?monthnum=9', '/2008/09/' ),

			array( '/?year=2008', '/2008/' ),

			array( '/2012/13/', '/2012/' ),
			array( '/2012/11/51/', '/2012/11/', 0, array( 'WP_Date_Query' ) ),

			// Authors.
			array( '/?author=%d', '/author/canonical-author/' ),
			// array( '/?author=%d&year=2008', '/2008/?author=3'),
			// array( '/author/canonical-author/?year=2008', '/2008/?author=3'), // Either or, see previous testcase.
			array( '/author/canonical-author/?author[1]=hello', '/author/canonical-author/?author[1]=hello', 60059 ),

			// Feeds.
			array( '/?feed=atom', '/feed/atom/' ),
			array( '/?feed=rss2', '/feed/' ),
			array( '/?feed=comments-rss2', '/comments/feed/' ),
			array( '/?feed=comments-atom', '/comments/feed/atom/' ),

			// Feeds (per-post).
			array( '/2008/03/03/comment-test/?feed=comments-atom', '/2008/03/03/comment-test/feed/atom/' ),
			array( '/?p=149&feed=comments-atom', '/2008/03/03/comment-test/feed/atom/' ),

			// Index.
			array( '/?paged=1', '/' ),
			array( '/page/1/', '/' ),
			array( '/page1/', '/' ),
			array( '/?paged=2', '/page/2/' ),
			array( '/page2/', '/page/2/' ),

			// Misc.
			array( '/2008%20', '/2008' ),
			array( '//2008////', '/2008/' ),

			// @todo Endpoints (feeds, trackbacks, etc). More fuzzed mixed query variables, comment paging, Home page (static).
		);
	}

	/**
	 * @ticket 16557
	 */
	public function test_do_redirect_guess_404_permalink() {
		// Test disable do_redirect_guess_404_permalink().
		add_filter( 'do_redirect_guess_404_permalink', '__return_false' );
		$this->go_to( '/child-page-1' );
		$this->assertFalse( redirect_guess_404_permalink() );
	}

	/**
	 * @ticket 16557
	 */
	public function test_pre_redirect_guess_404_permalink() {
		// Test short-circuit filter.
		add_filter(
			'pre_redirect_guess_404_permalink',
			static function () {
				return 'wp';
			}
		);
		$this->go_to( '/child-page-1' );
		$this->assertSame( 'wp', redirect_guess_404_permalink() );
	}

	/**
	 * @ticket 16557
	 */
	public function test_strict_redirect_guess_404_permalink() {
		$post = self::factory()->post->create(
			array(
				'post_title' => 'strict-redirect-guess-404-permalink',
			)
		);

		$this->go_to( 'strict-redirect' );

		// Test default 'non-strict' redirect guess.
		$this->assertSame( get_permalink( $post ), redirect_guess_404_permalink() );

		// Test 'strict' redirect guess.
		add_filter( 'strict_redirect_guess_404_permalink', '__return_true' );
		$this->assertFalse( redirect_guess_404_permalink() );
	}

	/**
	 * Ensure public posts with custom public statuses are guessed.
	 *
	 * @ticket 47911
	 * @dataProvider data_redirect_guess_404_permalink_with_custom_statuses
	 *
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_redirect_guess_404_permalink_with_custom_statuses( $status_args, $redirects ) {
		register_post_status( 'custom', $status_args );

		$post = self::factory()->post->create(
			array(
				'post_title'  => 'custom-status-public-guess-404-permalink',
				'post_status' => 'custom',
			)
		);

		$this->go_to( 'custom-status-public-guess-404-permalink' );

		$expected = $redirects ? get_permalink( $post ) : false;

		$this->assertSame( $expected, redirect_guess_404_permalink() );
	}

	/**
	 * Data provider for test_redirect_guess_404_permalink_with_custom_statuses().
	 *
	 * return array[] {
	 *    array Arguments used to register custom status
	 *    bool  Whether the 404 link is expected to redirect
	 * }
	 */
	public static function data_redirect_guess_404_permalink_with_custom_statuses() {
		return array(
			'public status'                      => array(
				'status_args' => array( 'public' => true ),
				'redirects'   => true,
			),
			'private status'                     => array(
				'status_args' => array( 'public' => false ),
				'redirects'   => false,
			),
			'internal status'                    => array(
				'status_args' => array( 'internal' => true ),
				'redirects'   => false,
			),
			'protected status'                   => array(
				'status_args' => array( 'protected' => true ),
				'redirects'   => false,
			),
			'protected status flagged as public' => array(
				'status_args' => array(
					'protected' => true,
					'public'    => true,
				),
				'redirects'   => false,
			),
		);
	}

	/**
	 * Ensure multiple post types do not throw a notice.
	 *
	 * @ticket 43056
	 * @ticket 59795
	 * @ticket 44964
	 *
	 * @dataProvider data_redirect_guess_404_permalink_post_types
	 */
	public function test_redirect_guess_404_permalink_post_types( $original_url, $expected ) {
		$this->assertCanonical( $original_url, $expected );
	}

	/**
	 * Data provider for test_redirect_guess_404_permalink_post_types().
	 *
	 * In the original URLs the post names are intentionally misspelled
	 * to test the redirection.
	 *
	 * Please do not correct the apparent typos.
	 *
	 * @return array[]
	 */
	public static function data_redirect_guess_404_permalink_post_types() {
		return array(
			'single string formatted post type'    => array(
				'original_url' => '/?name=sample-pag&post_type=page',
				'expected'     => '/sample-page/',
			),
			'single array formatted post type'     => array(
				'original_url' => '/?name=sample-pag&post_type[]=page',
				'expected'     => '/sample-page/',
			),
			'multiple array formatted post type'   => array(
				'original_url' => '/?name=sample-pag&post_type[]=page&post_type[]=post',
				'expected'     => '/sample-page/',
			),
			'do not redirect to private post type' => array(
				'original_url' => '/?name=private-cpt-po&post_type[]=wp_tests_private',
				'expected'     => '/?name=private-cpt-po&post_type[]=wp_tests_private',
			),
			'do not leak private post type mixed in with a public one' => array(
				'original_url' => '/?name=private-cpt-po&post_type[]=page&post_type[]=wp_tests_private',
				'expected'     => '/?name=private-cpt-po&post_type[]=page&post_type[]=wp_tests_private',
			),
		);
	}

	/**
	 * @ticket 64250
	 *
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_redirect_guess_404_permalink_cache() {
		$post = self::factory()->post->create(
			array(
				'post_title' => 'redirect-guess-404-permalink-cache',
			)
		);

		$this->go_to( 'redirect-guess-404-permalink-cach' );

		$first_run = redirect_guess_404_permalink();
		$this->assertSame( get_permalink( $post ), $first_run, 'Did not guess the correct permalink on first run.' );

		$start_num_queries = get_num_queries();
		$second_run        = redirect_guess_404_permalink();
		$this->assertSame( $first_run, $second_run, 'Result changed between cached and uncached run.' );
		$this->assertSame( 0, get_num_queries() - $start_num_queries, 'A cached lookup performed an additional database query.' );
	}

	/**
	 * Ensures the cache key does not contain the per-request `wpdb` placeholder escape.
	 *
	 * The placeholder escape string changes on every request, so a cache key derived from
	 * the escaped query could never be hit in a subsequent request.
	 *
	 * @ticket 66282
	 * @ticket 64250
	 *
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_redirect_guess_404_permalink_cache_key_excludes_placeholder_escape() {
		$post = self::factory()->post->create(
			array(
				'post_title' => 'redirect-guess-404-permalink-cache-key',
			)
		);

		$this->go_to( 'redirect-guess-404-permalink-cache-ke' );

		// The `query` filter receives the SQL after the placeholder escape has been removed.
		$queries = array();
		$filter  = static function ( $query ) use ( &$queries ) {
			if ( str_contains( $query, 'post_name LIKE' ) ) {
				$queries[] = $query;
			}
			return $query;
		};

		add_filter( 'query', $filter );
		$guess = redirect_guess_404_permalink();
		remove_filter( 'query', $filter );

		$this->assertSame( get_permalink( $post ), $guess, 'Did not guess the correct permalink.' );
		$this->assertCount( 1, $queries, 'Expected exactly one loose-match query to be run.' );

		$cache = wp_cache_get_salted(
			'redirect_guess_404_permalink:' . md5( $queries[0] ),
			'post-queries',
			wp_cache_get_last_changed( 'posts' )
		);

		$this->assertSame( $post, $cache, 'The cache key should be generated from the query without the placeholder escape.' );
	}

	/**
	 * @ticket 64250
	 *
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_redirect_guess_404_permalink_cache_misses_are_cached() {
		$this->go_to( 'redirect-guess-404-permalink-no-such-post' );

		$this->assertFalse( redirect_guess_404_permalink(), 'Expected no match for a nonexistent slug.' );

		$start_num_queries = get_num_queries();
		$this->assertFalse( redirect_guess_404_permalink(), 'Expected no match for a nonexistent slug on second run.' );
		$this->assertSame( 0, get_num_queries() - $start_num_queries, 'A cached "not found" result performed an additional database query.' );
	}

	/**
	 * @ticket 64250
	 *
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_redirect_guess_404_permalink_cache_invalidated_on_new_matching_post() {
		$this->go_to( 'redirect-guess-404-permalink-new-post' );

		// Prime a "not found" cache entry.
		$this->assertFalse( redirect_guess_404_permalink(), 'Expected no match before the matching post exists.' );

		$post = self::factory()->post->create(
			array(
				'post_title' => 'redirect-guess-404-permalink-new-post',
			)
		);

		$start_num_queries = get_num_queries();
		$this->assertSame( get_permalink( $post ), redirect_guess_404_permalink(), 'Newly created matching post was not found after cache invalidation.' );
		$this->assertSame( 1, get_num_queries() - $start_num_queries, 'Expected exactly one new query after the posts cache was invalidated.' );
	}

	/**
	 * @ticket 64250
	 *
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_redirect_guess_404_permalink_cache_invalidated_on_post_delete() {
		$post = self::factory()->post->create(
			array(
				'post_title' => 'redirect-guess-404-permalink-delete-me',
			)
		);

		$this->go_to( 'redirect-guess-404-permalink-delete-m' );

		$this->assertSame( get_permalink( $post ), redirect_guess_404_permalink(), 'Did not guess the correct permalink before deletion.' );

		wp_delete_post( $post, true );

		$start_num_queries = get_num_queries();
		$this->assertFalse( redirect_guess_404_permalink(), 'Deleted post should no longer be guessed after cache invalidation.' );
		$this->assertSame( 1, get_num_queries() - $start_num_queries, 'Expected exactly one new query after the posts cache was invalidated by deletion.' );
	}

	/**
	 * @ticket 64250
	 *
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_redirect_guess_404_permalink_cache_keys_do_not_collide() {
		$post_post = self::factory()->post->create(
			array(
				'post_title' => 'redirect-guess-collision',
				'post_type'  => 'post',
			)
		);
		$page_post = self::factory()->post->create(
			array(
				'post_title' => 'redirect-guess-collision',
				'post_type'  => 'page',
			)
		);

		$this->go_to( '/?name=redirect-guess-collisio&post_type=post' );
		$this->assertSame( get_permalink( $post_post ), redirect_guess_404_permalink(), 'Setting post type to post did not return the post permalink.' );

		// Re-run without navigating away (go_to() flushes the object cache) to confirm the cached result is reused.
		$start_num_queries = get_num_queries();
		$this->assertSame( get_permalink( $post_post ), redirect_guess_404_permalink(), 'Result changed between cached and uncached run.' );
		$this->assertSame( 0, get_num_queries() - $start_num_queries, 'A cached lookup performed an additional database query.' );

		$this->go_to( '/?name=redirect-guess-collisio&post_type=page' );
		$this->assertSame( get_permalink( $page_post ), redirect_guess_404_permalink(), 'Setting post type to page did not return the page permalink.' );
	}

	/**
	 * @ticket 43745
	 */
	public function test_utf8_query_keys_canonical() {
		$p = self::factory()->post->create(
			array(
				'post_type' => 'page',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $p );

		$this->go_to( get_permalink( $p ) );

		$redirect = redirect_canonical( add_query_arg( '%D0%BA%D0%BE%D0%BA%D0%BE%D0%BA%D0%BE', 1, site_url( '/' ) ), false );

		delete_option( 'page_on_front' );

		$this->assertNull( $redirect );
	}

	/**
	 * Ensure encoded query string keys do not trigger a redirect on the front page.
	 *
	 * @ticket 44899
	 */
	public function test_encoded_query_string_keys_on_front_page() {
		$p = self::factory()->post->create(
			array(
				'post_type' => 'page',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $p );

		$this->go_to( get_permalink( $p ) );

		$url      = site_url( '/?xtor=AD-4970-%5BSocial%5D-%5B%5D-%5BPPL%5D-%5BFacebook%5D-%5B228284160&105478095%5D-%5B0%5D' );
		$redirect = redirect_canonical( $url, false );

		delete_option( 'page_on_front' );

		$this->assertNull( $redirect );
	}

	/**
	 * Ensure NOT EXISTS queries do not trigger not-countable or undefined array key errors.
	 *
	 * @ticket 55955
	 */
	public function test_feed_canonical_with_not_exists_query() {
		// Set a NOT EXISTS tax_query on the global query.
		$global_query        = $GLOBALS['wp_query'];
		$GLOBALS['wp_query'] = new WP_Query(
			array(
				'post_type' => 'post',
				'tax_query' => array(
					array(
						'taxonomy' => 'post_format',
						'operator' => 'NOT EXISTS',
					),
				),
			)
		);

		$redirect = redirect_canonical( get_term_feed_link( self::$terms['/category/parent/'] ), false );

		// Restore original global.
		$GLOBALS['wp_query'] = $global_query;

		$this->assertNull( $redirect );
	}

	/**
	 * Test canonical redirects for attachment pages when the option is disabled.
	 *
	 * @ticket 57913
	 * @ticket 59866
	 *
	 * @dataProvider data_canonical_attachment_page_redirect_with_option_disabled
	 */
	public function test_canonical_attachment_page_redirect_with_option_disabled( $expected, $user = null, $parent_post_status = '' ) {
		update_option( 'wp_attachment_pages_enabled', 0 );

		if ( '' !== $parent_post_status ) {
			$parent_post_id = self::factory()->post->create(
				array(
					'post_status' => $parent_post_status,
				)
			);
		} else {
			$parent_post_id = 0;
		}

		$attachment_id   = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.jpg', $parent_post_id );
		$attachment_url  = wp_get_attachment_url( $attachment_id );
		$attachment_page = get_permalink( $attachment_id );

		// Set as anonymous/logged out user.
		if ( null !== $user ) {
			wp_set_current_user( $user );
		}

		$this->go_to( $attachment_page );

		$url = redirect_canonical( $attachment_page, false );
		if ( is_string( $expected ) ) {
			$expected = str_replace( '%%attachment_url%%', $attachment_url, $expected );
		}

		$this->assertSame( $expected, $url );
	}

	/**
	 * Data provider for test_canonical_attachment_page_redirect_with_option_disabled().
	 *
	 * @return array[]
	 */
	public static function data_canonical_attachment_page_redirect_with_option_disabled() {
		return array(
			'logged out user, no parent'      => array(
				'%%attachment_url%%',
				0,
			),
			'logged in user, no parent'       => array(
				'%%attachment_url%%',
			),
			'logged out user, private parent' => array(
				null,
				0,
				'private',
			),
			'logged in user, private parent'  => array(
				'%%attachment_url%%',
				null,
				'private',
			),
			'logged out user, public parent'  => array(
				'%%attachment_url%%',
				0,
				'publish',
			),
			'logged in user, public parent'   => array(
				'%%attachment_url%%',
				null,
				'publish',
			),
		);
	}

	/**
	 * Tests redirects between hosts and ports.
	 *
	 * @ticket 33821
	 *
	 * @dataProvider data_redirect_canonical_host_and_port
	 *
	 * @covers ::redirect_canonical
	 *
	 * @param string      $home_url     The home and site URL to set.
	 * @param string      $request_url  The requested URL.
	 * @param string|null $expected_url The expected redirect URL, or null if no redirect is expected.
	 */
	public function test_redirect_canonical_host_and_port( $home_url, $request_url, $expected_url ) {
		update_option( 'home', $home_url );
		update_option( 'siteurl', $home_url );

		$_SERVER['HTTP_HOST']   = parse_url( $request_url, PHP_URL_HOST ) . ( parse_url( $request_url, PHP_URL_PORT ) ? ':' . parse_url( $request_url, PHP_URL_PORT ) : '' );
		$_SERVER['REQUEST_URI'] = parse_url( $request_url, PHP_URL_PATH ) . ( parse_url( $request_url, PHP_URL_QUERY ) ? '?' . parse_url( $request_url, PHP_URL_QUERY ) : '' );

		if ( 'https' === parse_url( $request_url, PHP_URL_SCHEME ) ) {
			$_SERVER['HTTPS'] = 'on';
		}

		$redirect = redirect_canonical( $request_url, false );

		unset( $_SERVER['HTTPS'] );

		$this->assertSame( $expected_url, $redirect );
	}

	/**
	 * Data provider for test_redirect_canonical_host_and_port().
	 *
	 * @return array[]
	 */
	public function data_redirect_canonical_host_and_port() {
		return array(
			// Different host with a non-default port: redirect to the home URL.
			'different host with port to home URL'        => array(
				'home_url'     => 'http://example.com',
				'request_url'  => 'http://localhost:8889/',
				'expected_url' => 'http://example.com/',
			),
			'different host with port to https home URL'  => array(
				'home_url'     => 'https://example.com',
				'request_url'  => 'http://localhost:8889/',
				'expected_url' => 'https://example.com/',
			),
			'different https host with port to home URL'  => array(
				'home_url'     => 'https://example.com',
				'request_url'  => 'https://localhost:8890/',
				'expected_url' => 'https://example.com/',
			),
			'different host with port to home URL with port' => array(
				'home_url'     => 'http://example.com:8080',
				'request_url'  => 'http://localhost:8889/',
				'expected_url' => 'http://example.com:8080/',
			),
			'different host with port keeps query string' => array(
				'home_url'     => 'http://example.com',
				'request_url'  => 'http://localhost:8889/?foo=bar',
				'expected_url' => 'http://example.com/?foo=bar',
			),

			// Different host with the same port: unchanged, the host is not redirected.
			'different host without port'                 => array(
				'home_url'     => 'http://example.com',
				'request_url'  => 'http://localhost/',
				'expected_url' => null,
			),
			'different host with same port'               => array(
				'home_url'     => 'http://example.com:8080',
				'request_url'  => 'http://localhost:8080/',
				'expected_url' => null,
			),
			'different host with default http port'       => array(
				'home_url'     => 'http://example.com',
				'request_url'  => 'http://localhost:80/',
				'expected_url' => 'http://localhost/',
			),
			'different host with default https port'      => array(
				'home_url'     => 'https://example.com',
				'request_url'  => 'https://localhost:443/',
				'expected_url' => 'https://localhost/',
			),
			'different host, https request, http home'    => array(
				'home_url'     => 'http://example.com',
				'request_url'  => 'https://localhost/',
				'expected_url' => null,
			),

			// Same host: unchanged.
			'different host casing'                       => array(
				'home_url'     => 'http://example.com',
				'request_url'  => 'http://Example.com/',
				'expected_url' => null,
			),
			'different host casing with different port'   => array(
				'home_url'     => 'http://example.com:8080',
				'request_url'  => 'http://Example.com:10200/',
				'expected_url' => 'http://Example.com:8080/',
			),
			'same host with different port'               => array(
				'home_url'     => 'http://example.com:8080',
				'request_url'  => 'http://example.com:10200/',
				'expected_url' => 'http://example.com:8080/',
			),

			// www <=> non-www: unchanged, the request scheme is kept.
			'www to non-www'                              => array(
				'home_url'     => 'http://example.com',
				'request_url'  => 'http://www.example.com/',
				'expected_url' => 'http://example.com/',
			),
			'non-www to www'                              => array(
				'home_url'     => 'http://www.example.com',
				'request_url'  => 'http://example.com/',
				'expected_url' => 'http://www.example.com/',
			),
			'www to non-www keeps request scheme'         => array(
				'home_url'     => 'https://example.com',
				'request_url'  => 'http://www.example.com/',
				'expected_url' => 'http://example.com/',
			),
		);
	}

	/**
	 * Tests that the requested URL built from the server variables is redirected to the home URL
	 * when the site is requested on a different host with a non-default port.
	 *
	 * @ticket 33821
	 *
	 * @covers ::redirect_canonical
	 */
	public function test_redirect_canonical_different_host_and_port_from_server_vars() {
		update_option( 'home', 'https://example.com' );
		update_option( 'siteurl', 'https://example.com' );

		$_SERVER['HTTP_HOST']   = 'localhost:8889';
		$_SERVER['REQUEST_URI'] = '/';

		$this->assertSame( 'https://example.com/', redirect_canonical( null, false ) );
	}
}
