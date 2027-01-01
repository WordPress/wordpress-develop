<?php

/**
 * Tests for the `wp_get_shortlink_header()` and `wp_shortlink_header()` functions.
 *
 * @group link
 */
class Link_WpShortlinkHeader_Test extends WP_UnitTestCase {

	/**
	 * Post ID for testing.
	 */
	protected static int $post_id;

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
	 * Tests that `wp_get_shortlink_header()` returns a Link header on a singular post.
	 *
	 * @ticket 66757
	 *
	 * @covers ::wp_get_shortlink_header
	 */
	public function test_wp_get_shortlink_header_returns_header_on_singular_post() {
		$this->go_to( get_permalink( self::$post_id ) );

		$shortlink = wp_get_shortlink( self::$post_id, 'query' );

		$this->assertSame( 'Link: <' . $shortlink . '>; rel=shortlink', wp_get_shortlink_header() );
	}

	/**
	 * Tests that `wp_get_shortlink_header()` returns null when no shortlink is defined.
	 *
	 * @ticket 66757
	 *
	 * @covers ::wp_get_shortlink_header
	 */
	public function test_wp_get_shortlink_header_returns_null_when_no_shortlink_is_defined() {
		$this->go_to( home_url( '/' ) );

		$this->assertNull( wp_get_shortlink_header() );
	}

	/**
	 * Tests that `wp_shortlink_header()` sends a Link header on a singular post.
	 *
	 * @ticket 66757
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @group xdebug
	 *
	 * @covers ::wp_shortlink_header
	 *
	 * @requires function xdebug_get_headers
	 */
	public function test_should_send_shortlink_header_on_singular_post() {
		$this->go_to( get_permalink( self::$post_id ) );

		$shortlink = wp_get_shortlink( self::$post_id, 'query' );

		get_echo( 'wp_shortlink_header' );
		$headers = xdebug_get_headers();

		$this->assertContains( 'Link: <' . $shortlink . '>; rel=shortlink', $headers );
	}

	/**
	 * Tests that `wp_shortlink_header()` does not send a Link header when no shortlink is defined.
	 *
	 * @ticket 66757
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @group xdebug
	 *
	 * @covers ::wp_shortlink_header
	 *
	 * @requires function xdebug_get_headers
	 */
	public function test_should_not_send_shortlink_header_when_no_shortlink_is_defined() {
		$this->go_to( home_url( '/' ) );

		get_echo( 'wp_shortlink_header' );
		$headers = xdebug_get_headers();

		$shortlink_headers = array_filter(
			$headers,
			static fn ( string $header ) => str_contains( $header, 'rel=shortlink' )
		);

		$this->assertSame( array(), $shortlink_headers );
	}
}
