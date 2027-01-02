<?php

/**
 * @group wp
 *
 * @covers WP::send_headers
 */
class Wp_SendHeaders_Test extends WP_UnitTestCase {
	protected $headers_sent = array();

	public function tear_down() {
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ], $_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE'] );

		parent::tear_down();
	}

	/**
	 * @ticket 56068
	 */
	public function test_send_headers_runs_after_posts_have_been_queried() {
		add_action(
			'send_headers',
			function ( $wp ) {
				$this->assertQueryTrue( 'is_front_page', 'is_home' );
			}
		);

		$this->go_to( home_url() );
	}

	/**
	 * @ticket 56840
	 */
	public function test_send_headers_sets_x_pingback_for_single_posts_that_allow_pings() {
		add_action(
			'wp_headers',
			function ( $headers ) {
				$this->assertArrayHasKey( 'X-Pingback', $headers );
			}
		);

		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );
	}

	/**
	 * @ticket 61711
	 */
	public function test_send_headers_sets_cache_control_header_for_password_protected_posts() {
		$password = 'password';

		add_filter(
			'wp_headers',
			function ( $headers ) {
				$this->headers_sent = $headers;
				return $headers;
			}
		);

		$post_id = self::factory()->post->create(
			array(
				'post_password' => $password,
			)
		);
		$this->go_to( get_permalink( $post_id ) );

		$headers_without_password         = $this->headers_sent;
		$password_status_without_password = post_password_required( $post_id );

		require_once ABSPATH . WPINC . '/class-phpass.php';

		$hash = ( new PasswordHash( 8, true ) )->HashPassword( $password );

		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = $hash;

		$this->go_to( get_permalink( $post_id ) );

		$headers_with_password         = $this->headers_sent;
		$password_status_with_password = post_password_required( $post_id );

		$this->assertTrue( $password_status_without_password );
		$this->assertArrayHasKey( 'Cache-Control', $headers_without_password );

		$this->assertFalse( $password_status_with_password );
		$this->assertArrayHasKey( 'Cache-Control', $headers_with_password );
	}

	/**
	 * Tests that a feed request answers 304 Not Modified when If-None-Match holds a matching ETag.
	 *
	 * @ticket 67218
	 *
	 * @dataProvider data_send_headers_feed_if_none_match
	 *
	 * @param string $format   The If-None-Match header, with %s standing for the feed's ETag.
	 * @param bool   $expected Whether a 304 response is expected.
	 */
	public function test_send_headers_feed_if_none_match( $format, $expected ) {
		self::factory()->post->create();

		$etag = '';
		add_filter(
			'wp_headers',
			static function ( $headers ) use ( &$etag ) {
				if ( isset( $headers['ETag'] ) ) {
					$etag = $headers['ETag'];
				}
				return $headers;
			}
		);

		$this->go_to( '/?feed=rss2' );
		$this->assertNotEmpty( $etag, 'The feed should send an ETag.' );

		$_SERVER['HTTP_IF_NONE_MATCH'] = sprintf( $format, $etag );

		// Stop before WP::send_headers() exits after a 304 response.
		add_filter(
			'status_header',
			static function ( $status_header, $code ) {
				if ( 304 === $code ) {
					throw new Exception( 'not modified' );
				}
				return $status_header;
			},
			10,
			2
		);

		$not_modified = false;
		try {
			$this->go_to( '/?feed=rss2' );
		} catch ( Exception $e ) {
			$not_modified = 'not modified' === $e->getMessage();
		}

		$this->assertSame( $expected, $not_modified );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_send_headers_feed_if_none_match() {
		return array(
			'strong ETag'                  => array( '%s', true ),
			'weak ETag'                    => array( 'W/%s', true ),
			'list containing the ETag'     => array( '"abc", %s', true ),
			'list containing the weak tag' => array( '"abc",W/%s', true ),
			'different ETag'               => array( '"abc"', false ),
			'unquoted ETag'                => array( 'W/abc%s', false ),
		);
	}
}
