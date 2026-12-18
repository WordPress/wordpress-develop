<?php

/**
 * Tests for the `wp_shortlink_header()` function.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @group link
 * @group xdebug
 *
 * @covers ::wp_shortlink_header
 */
class Link_WpShortlinkHeader_Test extends WP_UnitTestCase {

	/**
	 * Post ID for testing.
	 *
	 * @var int
	 */
	protected static $post_id;

	/**
	 * Creates a post for testing before any tests run.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$post_id = $factory->post->create(
			array(
				'post_title' => 'Test Shortlink Header Post',
			)
		);
	}

	/**
	 * Tests that `wp_shortlink_header()` sends a Link header on a singular post.
	 *
	 * @ticket 66757
	 *
	 * @requires function xdebug_get_headers
	 */
	public function test_should_send_shortlink_header_on_singular_post() {
		$this->go_to( get_permalink( self::$post_id ) );

		$shortlink = wp_get_shortlink( self::$post_id, 'query' );

		ob_start();
		wp_shortlink_header();
		$headers = xdebug_get_headers();
		ob_end_clean();

		$this->assertContains( 'Link: <' . $shortlink . '>; rel=shortlink', $headers );
	}

	/**
	 * Tests that `wp_shortlink_header()` does not send a Link header when no shortlink is defined.
	 *
	 * @ticket 66757
	 *
	 * @requires function xdebug_get_headers
	 */
	public function test_should_not_send_shortlink_header_when_shortlink_is_empty() {
		$this->go_to( home_url( '/' ) );

		ob_start();
		wp_shortlink_header();
		$headers = xdebug_get_headers();
		ob_end_clean();

		$shortlink_headers = array_filter(
			$headers,
			static function ( $header ) {
				return false !== stripos( $header, 'rel=shortlink' );
			}
		);

		$this->assertSame( array(), $shortlink_headers );
	}
}
