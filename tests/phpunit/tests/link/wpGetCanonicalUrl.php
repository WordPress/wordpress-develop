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
	 * Cleans up after each test.
	 */
	public function tear_down() {
		unset( $_SERVER['HTTPS'] );
		parent::tear_down();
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
	 * Tests that the canonical URL uses the scheme of the home URL when the request is over HTTPS.
	 *
	 * @ticket 30581
	 */
	public function test_canonical_url_uses_home_scheme_on_ssl_request() {
		$this->go_to( get_permalink( self::$post_id ) );
		$expected = get_permalink( self::$post_id );

		$_SERVER['HTTPS'] = 'on';

		$this->assertStringStartsWith( 'https://', get_permalink( self::$post_id ), 'Permalink should use HTTPS during an SSL request.' );
		$this->assertSame( $expected, wp_get_canonical_url( self::$post_id ), 'Canonical URL should keep the scheme of the home URL.' );
	}

	/**
	 * Tests that the paginated canonical URL uses the scheme of the home URL when the request is over HTTPS.
	 *
	 * @ticket 30581
	 */
	public function test_paged_canonical_url_uses_home_scheme_on_ssl_request() {
		$this->set_permalink_structure( '/%postname%/' );

		$link = trailingslashit( get_permalink( self::$post_id ) ) . user_trailingslashit( 2, 'single_paged' );
		$this->go_to( $link );

		$_SERVER['HTTPS'] = 'on';

		$this->assertSame( $link, wp_get_canonical_url( self::$post_id ) );
	}

	/**
	 * Tests that the comments paginated canonical URL uses the scheme of the home URL when the request is over HTTPS.
	 *
	 * @ticket 30581
	 */
	public function test_comments_paged_canonical_url_uses_home_scheme_on_ssl_request() {
		global $wp_rewrite;

		$cpage = 2;

		$this->go_to( add_query_arg( 'cpage', $cpage, get_permalink( self::$post_id ) ) );

		$expected = user_trailingslashit( trailingslashit( get_permalink( self::$post_id ) ) . $wp_rewrite->comments_pagination_base . '-' . $cpage, 'commentpaged' ) . '#comments';

		$_SERVER['HTTPS'] = 'on';

		$this->assertSame( $expected, wp_get_canonical_url( self::$post_id ) );
	}

	/**
	 * Tests that the canonical URL uses HTTPS when the home URL does, even on a non-SSL request.
	 *
	 * @ticket 30581
	 */
	public function test_canonical_url_uses_https_home_scheme_on_non_ssl_request() {
		update_option( 'home', set_url_scheme( get_option( 'home' ), 'https' ) );
		$this->go_to( get_permalink( self::$post_id ) );

		$this->assertFalse( is_ssl(), 'The request should not be over SSL.' );
		$this->assertStringStartsWith( 'https://', wp_get_canonical_url( self::$post_id ) );
	}

	/**
	 * Tests that rel_canonical() outputs the same URL for HTTP and HTTPS requests.
	 *
	 * @ticket 30581
	 *
	 * @covers ::rel_canonical
	 */
	public function test_rel_canonical_is_the_same_for_http_and_https_requests() {
		$this->go_to( get_permalink( self::$post_id ) );
		$http_output = get_echo( 'rel_canonical' );

		$_SERVER['HTTPS'] = 'on';
		$this->go_to( get_permalink( self::$post_id ) );
		$https_output = get_echo( 'rel_canonical' );

		$this->assertStringContainsString( 'http://', $http_output );
		$this->assertSame( $http_output, $https_output );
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
