<?php

/**
 * @group wp
 *
 * @covers WP::send_headers
 */
class Wp_SendHeaders_Test extends WP_UnitTestCase {
	protected $headers_sent = array();

	public function tear_down() {
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );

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
	 * @ticket 48936
	 */
	public function test_send_headers_sets_last_modified_for_feeds_in_gmt() {
		update_option( 'timezone_string', 'Europe/Helsinki' );

		add_filter(
			'wp_headers',
			function ( $headers ) {
				$this->headers_sent = $headers;
				return $headers;
			}
		);

		self::factory()->post->create(
			array(
				'post_date'     => '2020-08-29 04:51:00',
				'post_date_gmt' => '2020-08-29 01:51:00',
			)
		);

		$this->go_to( get_feed_link() );

		$this->assertArrayHasKey( 'Last-Modified', $this->headers_sent );
		$this->assertSame( 'Sat, 29 Aug 2020 01:51:00 GMT', $this->headers_sent['Last-Modified'] );
	}

	/**
	 * Tests that a GMT value falling inside the site timezone DST gap is not shifted.
	 *
	 * @ticket 48936
	 */
	public function test_send_headers_sets_last_modified_for_feeds_in_gmt_during_dst_gap() {
		update_option( 'timezone_string', 'Europe/Helsinki' );

		add_filter(
			'wp_headers',
			function ( $headers ) {
				$this->headers_sent = $headers;
				return $headers;
			}
		);

		self::factory()->post->create(
			array(
				'post_date'     => '2020-03-29 06:30:00',
				'post_date_gmt' => '2020-03-29 03:30:00',
			)
		);

		$this->go_to( get_feed_link() );

		$this->assertArrayHasKey( 'Last-Modified', $this->headers_sent );
		$this->assertSame( 'Sun, 29 Mar 2020 03:30:00 GMT', $this->headers_sent['Last-Modified'] );
	}
}
