<?php
/**
 * @group canonical
 * @group rewrite
 * @group query
 */
class Tests_Canonical_Paged extends WP_Canonical_UnitTestCase {

	public function test_redirect_canonical_with_nextpage_pagination() {
		$para = 'This is a paragraph.
			This is a paragraph.
			This is a paragraph.';
		$next = '<!--nextpage-->';

		$post_id = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => "{$para}{$next}{$para}{$next}{$para}",
			)
		);

		$link = parse_url( get_permalink( $post_id ), PHP_URL_PATH );

		// Existing page should be displayed as is.
		$this->assertCanonical( $link . '3/', $link . '3/' );
		// Non-existing page should redirect to the permalink.
		$this->assertCanonical( $link . '4/', $link );
	}

	/**
	 * Creates a page and sets it as the static front page.
	 *
	 * @param string $post_content The content of the front page.
	 * @return int The front page ID.
	 */
	private function set_static_front_page( $post_content ) {
		$page_id = self::factory()->post->create(
			array(
				'post_title'   => 'front-page',
				'post_type'    => 'page',
				'post_content' => $post_content,
			)
		);

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page_id );

		return $page_id;
	}

	/**
	 * Ensures canonical redirects are performed for non-existing paginated states
	 * of a static front page split with <!--nextpage-->.
	 *
	 * @ticket 50163
	 *
	 * @dataProvider data_redirect_missing_front_page_pagination
	 *
	 * @param string $request  The requested URL.
	 * @param string $expected The expected URL after any canonical redirect.
	 */
	public function test_redirect_missing_front_page_pagination( $request, $expected ) {
		$this->set_static_front_page( "Front Page 1\n<!--nextpage-->\nPage 2\n<!--nextpage-->\nPage 3" );

		$this->assertCanonical( $request, $expected );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_redirect_missing_front_page_pagination() {
		return array(
			'front page'            => array( '/', '/' ),
			'existing page 2'       => array( '/page/2/', '/page/2/' ),
			'existing last page'    => array( '/page/3/', '/page/3/' ),
			'non-existing page 4'   => array( '/page/4/', '/' ),
			'non-existing far page' => array( '/page/99/', '/' ),
		);
	}

	/**
	 * Ensures non-existing paginated states of a static front page split
	 * with <!--nextpage--> are 404s, and existing ones are not.
	 *
	 * @ticket 50163
	 */
	public function test_missing_front_page_pagination_is_404() {
		$this->set_static_front_page( "Front Page 1\n<!--nextpage-->\nPage 2" );

		$this->go_to( '/page/2/' );
		$this->assertFalse( is_404(), 'Page 2 exists and should not be a 404.' );
		$this->assertTrue( is_front_page(), 'Page 2 should be the front page.' );

		$this->go_to( '/page/3/' );
		$this->assertTrue( is_404(), 'Page 3 does not exist and should be a 404.' );
	}

	/**
	 * Ensures paginated states of a static front page are not redirected when its
	 * content is not split with <!--nextpage-->.
	 *
	 * The 'paged' query var may be used by blocks, shortcodes or plugins displayed
	 * on the front page for their own pagination, e.g. the bbPress topic index.
	 *
	 * @ticket 50163
	 */
	public function test_front_page_pagination_without_nextpage_does_not_redirect() {
		$this->set_static_front_page( '[paginated_list]' );

		$this->assertCanonical( '/page/2/', '/page/2/', 'Page 2 is not expected to redirect.' );
		$this->assertCanonical( '/page/5/', '/page/5/', 'Page 5 is not expected to redirect.' );

		$this->go_to( '/page/5/' );
		$this->assertFalse( is_404(), 'Page 5 should not be a 404.' );
	}

	/**
	 * Ensures the 'front_page_paged_content_found' filter can prevent paginated states
	 * of a static front page from being treated as not found.
	 *
	 * @ticket 50163
	 *
	 * @covers WP::handle_404
	 */
	public function test_front_page_paged_content_found_filter() {
		$page_id = $this->set_static_front_page( "[paginated_list]\n<!--nextpage-->\nPage 2" );

		$filter = new MockAction();
		add_filter( 'front_page_paged_content_found', array( $filter, 'filter' ), 10, 4 );
		add_filter( 'front_page_paged_content_found', '__return_true', 11 );

		$this->assertCanonical( '/page/5/', '/page/5/', 'Page 5 is not expected to redirect when the filter returns true.' );

		$args = $filter->get_args();
		$this->assertNotEmpty( $args, 'The filter should have been called.' );

		list( $content_found, $paged, $max_pages, $post ) = end( $args );
		$this->assertFalse( $content_found, 'The default value should be false for a page beyond the last page.' );
		$this->assertSame( 5, $paged, 'The requested page number should be passed to the filter.' );
		$this->assertSame( 2, $max_pages, 'The number of pages should be passed to the filter.' );
		$this->assertSame( $page_id, $post->ID, 'The front page should be passed to the filter.' );
	}

	/**
	 * Ensures canonical redirects are not performed for sites with a blog listing home page.
	 *
	 * @ticket 50163
	 */
	public function test_redirect_missing_front_page_pagination_does_not_affect_posts_canonical() {
		self::factory()->post->create_many( 3 );
		update_option( 'posts_per_page', 2 );

		// Valid page numbers should not redirect.
		$this->assertCanonical( '/', '/', 'Page one of the blog archive should not redirect.' );
		$this->assertCanonical( '/page/2/', '/page/2/', 'Page 2 of the blog archive exists and is not expected to redirect.' );

		// Neither should invalid page numbers.
		$this->assertCanonical( '/page/3/', '/page/3/', 'Page 3 of the blog archive is not populated but is not expected to redirect.' );
	}

	/**
	 * Ensures the posts page of a site with a static front page is not affected.
	 *
	 * @ticket 50163
	 */
	public function test_redirect_missing_front_page_pagination_does_not_affect_posts_page() {
		$this->set_static_front_page( "Front Page 1\n<!--nextpage-->\nPage 2" );

		$posts_page_id = self::factory()->post->create(
			array(
				'post_title' => 'blog',
				'post_name'  => 'blog',
				'post_type'  => 'page',
			)
		);
		update_option( 'page_for_posts', $posts_page_id );

		self::factory()->post->create_many( 7 );
		update_option( 'posts_per_page', 2 );

		$this->assertCanonical( '/blog/page/3/', '/blog/page/3/', 'Page 3 of the posts page exists and is not expected to redirect.' );
		$this->assertCanonical( '/blog/page/4/', '/blog/page/4/', 'Page 4 of the posts page exists and is not expected to redirect.' );
	}
}
