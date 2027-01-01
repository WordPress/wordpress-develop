<?php
/**
 * Tests for the wp_get_canonical_url() function.
 *
 * @group link
 * @group canonical
 * @covers ::wp_get_canonical_url
 */
class Tests_Link_WpGetCanonicalUrl extends WP_UnitTestCase {

	/**
	 * The ID of the post.
	 *
	 * @var int
	 */
	public static $post_id;

	/**
	 * The ID of the attachment.
	 *
	 * @var int
	 */
	public static $attachment_id;

	/**
	 * Sets up the test environment before any tests are run.
	 *
	 * @param WP_UnitTest_Factory $factory The factory object.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$post_id = $factory->post->create(
			array(
				'post_content' => 'Page 1 <!--nextpage--> Page 2 <!--nextpage--> Page 3',
				'post_status'  => 'publish',
			)
		);

		self::$attachment_id = $factory->attachment->create_object(
			array(
				'file'        => DIR_TESTDATA . '/images/canola.jpg',
				'post_parent' => self::$post_id,
				'post_status' => 'inherit',
			)
		);
	}

	/**
	 * Tests that false is returned for a non-existing post.
	 */
	public function test_non_existing_post() {
		$this->assertFalse( wp_get_canonical_url( -1 ) );
	}

	/**
	 * Tests that false is returned for a post that is not published.
	 */
	public function test_post_status() {
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
			)
		);

		$this->assertFalse( wp_get_canonical_url( $post_id ) );
	}

	/**
	 * Tests canonical URL for a page that is not the queried object.
	 */
	public function test_non_current_page() {
		$this->assertSame( get_permalink( self::$post_id ), wp_get_canonical_url( self::$post_id ) );
	}

	/**
	 * Tests non-permalink structure page usage.
	 */
	public function test_paged_with_plain_permalink_structure() {
		$this->set_permalink_structure( '' );

		$link = add_query_arg(
			array(
				'page' => 2,
				'foo'  => 'bar',
			),
			get_permalink( self::$post_id )
		);

		$this->go_to( $link );

		$expected = add_query_arg(
			array(
				'page' => 2,
			),
			get_permalink( self::$post_id )
		);

		$this->assertSame( $expected, wp_get_canonical_url( self::$post_id ) );
	}

	/**
	 * Tests permalink structure page usage.
	 */
	public function test_paged_with_custom_permalink_structure() {
		$page = 2;

		$link = add_query_arg(
			array(
				'page' => $page,
				'foo'  => 'bar',
			),
			get_permalink( self::$post_id )
		);

		$this->go_to( $link );

		$expected = trailingslashit( get_permalink( self::$post_id ) ) . user_trailingslashit( $page, 'single_paged' );

		$this->assertSame( $expected, wp_get_canonical_url( self::$post_id ) );
	}

	/**
	 * Tests that the canonical URL of a paginated static front page includes the pagination base.
	 *
	 * The front page is paginated at `/page/2/`, while other singular content uses `/post-name/2/`.
	 *
	 * @ticket 49220
	 *
	 * @dataProvider data_paged_static_front_page
	 *
	 * @param string $permalink_structure Permalink structure.
	 * @param string $request             Request path, relative to the home URL.
	 * @param string $expected            Expected canonical URL, relative to the home URL.
	 */
	public function test_paged_static_front_page( string $permalink_structure, string $request, string $expected ): void {
		$this->set_permalink_structure( $permalink_structure );

		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => 'Page 1 <!--nextpage--> Page 2 <!--nextpage--> Page 3',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page_id );

		$this->go_to( home_url( $request ) );

		$this->assertTrue( is_front_page(), 'The request should be for the front page.' );
		$this->assertSame( home_url( $expected ), wp_get_canonical_url( $page_id ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ permalink_structure: string, request: string, expected: string }>
	 */
	public function data_paged_static_front_page(): array {
		return array(
			'first page'                             => array(
				'permalink_structure' => '/%postname%/',
				'request'             => '/',
				'expected'            => '/',
			),
			'second page'                            => array(
				'permalink_structure' => '/%postname%/',
				'request'             => '/page/2/',
				'expected'            => '/page/2/',
			),
			'second page with additional query args' => array(
				'permalink_structure' => '/%postname%/',
				'request'             => '/page/2/?foo=bar',
				'expected'            => '/page/2/',
			),
			'second page without a trailing slash'   => array(
				'permalink_structure' => '/%postname%',
				'request'             => '/page/2',
				'expected'            => '/page/2',
			),
			'second page with plain permalinks'      => array(
				'permalink_structure' => '',
				'request'             => '/?paged=2',
				'expected'            => '/?page=2',
			),
		);
	}

	/**
	 * Tests that the canonical URL of a paginated static front page matches the link to that page.
	 *
	 * @ticket 49220
	 *
	 * @covers ::_wp_link_page
	 */
	public function test_paged_static_front_page_matches_page_link(): void {
		$this->set_permalink_structure( '/%postname%/' );

		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => 'Page 1 <!--nextpage--> Page 2 <!--nextpage--> Page 3',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page_id );

		$this->go_to( home_url( '/page/2/' ) );
		the_post();

		$this->assertStringContainsString( 'href="' . esc_url( wp_get_canonical_url( $page_id ) ) . '"', _wp_link_page( 2 ) );
	}

	/**
	 * Tests non-permalink structure comment page usage.
	 */
	public function test_comments_paged_with_plain_permalink_structure() {
		$this->set_permalink_structure( '' );

		$cpage = 2;

		$link = add_query_arg(
			array(
				'cpage' => $cpage,
				'foo'   => 'bar',
			),
			get_permalink( self::$post_id )
		);

		$this->go_to( $link );

		$expected = add_query_arg(
			array(
				'cpage' => $cpage,
			),
			get_permalink( self::$post_id ) . '#comments'
		);

		$this->assertSame( $expected, wp_get_canonical_url( self::$post_id ) );
	}

	/**
	 * Tests permalink structure comment page usage.
	 */
	public function test_comments_paged_with_pretty_permalink_structure() {
		global $wp_rewrite;

		$cpage = 2;

		$link = add_query_arg(
			array(
				'cpage' => $cpage,
				'foo'   => 'bar',
			),
			get_permalink( self::$post_id )
		);

		$this->go_to( $link );

		$expected = user_trailingslashit( trailingslashit( get_permalink( self::$post_id ) ) . $wp_rewrite->comments_pagination_base . '-' . $cpage, 'commentpaged' ) . '#comments';

		$this->assertSame( $expected, wp_get_canonical_url( self::$post_id ) );
	}

	/**
	 * Tests that attachments with 'inherit' status properly receive a canonical URL.
	 *
	 * @ticket 63041
	 */
	public function test_attachment_canonical_url() {
		$this->go_to( get_attachment_link( self::$attachment_id ) );
		$canonical_url = wp_get_canonical_url( self::$attachment_id );

		$this->assertNotFalse( $canonical_url, 'Attachment should have a canonical URL' );
		$this->assertSame( get_attachment_link( self::$attachment_id ), $canonical_url, 'Canonical URL should match the attachment permalink' );
	}

	/**
	 * Tests calling of filter.
	 */
	public function test_get_canonical_url_filter() {
		add_filter( 'get_canonical_url', array( $this, 'canonical_url_filter' ) );
		$canonical_url = wp_get_canonical_url( self::$post_id );
		remove_filter( 'get_canonical_url', array( $this, 'canonical_url_filter' ) );

		$this->assertSame( $this->canonical_url_filter(), $canonical_url );
	}

	/**
	 * Filter callback for testing of filter usage.
	 *
	 * @return string
	 */
	public function canonical_url_filter() {
		return 'http://canonical.example.org/';
	}
}
