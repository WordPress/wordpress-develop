<?php

/**
 * Tests for the rel_feed_for_posts() function.
 *
 * @group general
 * @group template
 * @group feed
 *
 * @covers ::rel_feed_for_posts
 */
class Tests_General_RelFeedForPosts extends WP_UnitTestCase {

	/**
	 * Static front page ID.
	 *
	 * @var int
	 */
	protected static $front_page;

	/**
	 * Posts page ID.
	 *
	 * @var int
	 */
	protected static $posts_page;

	/**
	 * Regular page ID.
	 *
	 * @var int
	 */
	protected static $other_page;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$front_page = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Home',
			)
		);

		self::$posts_page = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Blog',
			)
		);

		self::$other_page = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About',
			)
		);
	}

	/**
	 * Configures Settings > Reading to use a static front page.
	 *
	 * @param int $posts_page Optional. ID of the posts page. Default is the posts page fixture.
	 */
	private function set_static_front_page( $posts_page = null ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::$front_page );
		update_option( 'page_for_posts', null === $posts_page ? self::$posts_page : $posts_page );
	}

	/**
	 * Returns the rel="feed" link tags found in the given HTML.
	 *
	 * @param string $html HTML to search.
	 * @return array[] List of link tags, each an array of attribute values.
	 */
	private function get_rel_feed_links( $html ) {
		$links     = array();
		$processor = new WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag( 'link' ) ) {
			if ( 'feed' !== $processor->get_attribute( 'rel' ) ) {
				continue;
			}

			$links[] = array(
				'type'    => $processor->get_attribute( 'type' ),
				'href'    => $processor->get_attribute( 'href' ),
				'title'   => $processor->get_attribute( 'title' ),
				'onclick' => $processor->get_attribute( 'onclick' ),
			);
		}

		return $links;
	}

	/**
	 * @ticket 46227
	 *
	 * @coversNothing
	 */
	public function test_rel_feed_for_posts_is_hooked_to_wp_head() {
		$this->assertSame( 10, has_action( 'wp_head', 'rel_feed_for_posts' ) );
	}

	/**
	 * Tests the real wp_head output, not just the function in isolation.
	 *
	 * @ticket 46227
	 */
	public function test_wp_head_outputs_link_to_posts_page_on_static_front_page() {
		$this->set_static_front_page();
		$this->go_to( home_url( '/' ) );

		$this->assertTrue( is_front_page(), 'Request should be the front page.' );
		$this->assertFalse( is_home(), 'Request should not be the posts page.' );

		$links = $this->get_rel_feed_links( get_echo( 'wp_head' ) );

		$this->assertCount( 1, $links, 'Exactly one rel="feed" link should be printed in wp_head.' );
		$this->assertSame( 'text/html', $links[0]['type'], 'The link type should be text/html.' );
		$this->assertSame( get_permalink( self::$posts_page ), $links[0]['href'], 'The link should point to the posts page.' );
		$this->assertSame( 'Blog', $links[0]['title'], 'The link title should be the posts page title.' );
	}

	/**
	 * @ticket 46227
	 */
	public function test_no_link_when_front_page_shows_latest_posts() {
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
		update_option( 'page_for_posts', 0 );

		$this->go_to( home_url( '/' ) );

		$this->assertTrue( is_front_page(), 'Request should be the front page.' );
		$this->assertTrue( is_home(), 'Request should also be the posts page.' );
		$this->assertSame( '', get_echo( 'rel_feed_for_posts' ) );
	}

	/**
	 * A static front page without a posts page has nowhere to link to.
	 *
	 * @ticket 46227
	 */
	public function test_no_link_when_static_front_page_has_no_posts_page() {
		$this->set_static_front_page( 0 );
		$this->go_to( home_url( '/' ) );

		$this->assertTrue( is_front_page(), 'Request should be the front page.' );
		$this->assertSame( '', get_echo( 'rel_feed_for_posts' ) );
	}

	/**
	 * @ticket 46227
	 */
	public function test_no_link_when_posts_page_does_not_exist() {
		$this->set_static_front_page( PHP_INT_MAX );
		$this->go_to( home_url( '/' ) );

		$this->assertSame( '', get_echo( 'rel_feed_for_posts' ) );
	}

	/**
	 * @ticket 46227
	 */
	public function test_no_link_on_posts_page() {
		$this->set_static_front_page();
		$this->go_to( get_permalink( self::$posts_page ) );

		$this->assertTrue( is_home(), 'Request should be the posts page.' );
		$this->assertFalse( is_front_page(), 'Request should not be the front page.' );
		$this->assertSame( '', get_echo( 'rel_feed_for_posts' ) );
	}

	/**
	 * @ticket 46227
	 */
	public function test_no_link_on_other_pages() {
		$this->set_static_front_page();
		$this->go_to( get_permalink( self::$other_page ) );

		$this->assertTrue( is_page( self::$other_page ), 'Request should be a regular page.' );
		$this->assertSame( '', get_echo( 'rel_feed_for_posts' ) );
	}

	/**
	 * @ticket 46227
	 */
	public function test_link_attributes_are_escaped() {
		$posts_page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Blog" onclick="alert(1)',
			)
		);

		$this->set_static_front_page( $posts_page );
		$this->go_to( home_url( '/' ) );

		$links = $this->get_rel_feed_links( get_echo( 'rel_feed_for_posts' ) );

		$this->assertCount( 1, $links, 'Exactly one rel="feed" link should be printed.' );
		$this->assertNull( $links[0]['onclick'], 'The page title should not be able to inject attributes.' );
		$this->assertStringStartsWith( 'Blog', $links[0]['title'], 'The title attribute should contain the page title.' );
		$this->assertSame( get_permalink( $posts_page ), $links[0]['href'], 'The href attribute should be intact.' );
	}
}
