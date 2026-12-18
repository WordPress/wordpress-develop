<?php

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . WPINC . '/class-IXR.php';
require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

/**
 * Tests for wp_xmlrpc_server::pingback_ping().
 *
 * @group xmlrpc
 * @covers wp_xmlrpc_server::pingback_ping
 */
class Tests_XMLRPC_PingbackPing extends WP_XMLRPC_UnitTestCase {

	/**
	 * Original $_SERVER['REMOTE_ADDR'] value.
	 *
	 * @var string|null
	 */
	private $original_remote_addr = null;

	public function set_up() {
		parent::set_up();
		$this->original_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
		$_SERVER['REMOTE_ADDR']     = '127.0.0.1';
	}

	public function tear_down() {
		if ( null === $this->original_remote_addr ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->original_remote_addr;
		}
		parent::tear_down();
	}

	/**
	 * Tests that non-public posts cannot be targeted or enumerated via `#title` fragments.
	 *
	 * @ticket 66054
	 *
	 * @dataProvider data_non_public_post_statuses
	 *
	 * @param string $status The post status to test.
	 */
	public function test_pingback_ping_rejects_non_public_post_statuses_via_fragment_title( $status ) {
		$post_args = array(
			'post_title'  => 'SecretNonPublicTitle66054',
			'post_status' => 'trash' === $status ? 'publish' : $status,
			'ping_status' => 'open',
		);

		if ( 'future' === $status ) {
			$post_args['post_date'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		}

		$post_id = self::factory()->post->create( $post_args );

		if ( 'trash' === $status ) {
			wp_trash_post( $post_id );
		}

		$http_requests         = 0;
		$unfiltered_error_code = null;

		add_filter(
			'pre_http_request',
			static function () use ( &$http_requests ) {
				++$http_requests;
				return new WP_Error( 'unexpected_http_request', 'No outbound HTTP request should be made.' );
			}
		);
		add_filter(
			'xmlrpc_pingback_error',
			static function ( $error ) use ( &$unfiltered_error_code ) {
				$unfiltered_error_code = $error->code;
				return $error;
			},
			5
		);

		$result = $this->myxmlrpcserver->pingback_ping(
			array(
				'https://1.1.1.1/post/',
				home_url( '/#SecretNonPublicTitle66054' ),
			)
		);

		$this->assertIXRError( $result, "Expected IXR_Error for non-public status '{$status}'." );
		$this->assertSame( 33, $unfiltered_error_code, "Expected underlying error code 33 for non-public status '{$status}'." );
		$this->assertSame( 0, $http_requests, "Expected no outbound HTTP requests for non-public status '{$status}'." );
	}

	/**
	 * Data provider for non-public post statuses.
	 *
	 * @return array<string, array{ 0: string }>
	 */
	public static function data_non_public_post_statuses() {
		return array(
			'draft'   => array( 'draft' ),
			'pending' => array( 'pending' ),
			'future'  => array( 'future' ),
			'private' => array( 'private' ),
			'trash'   => array( 'trash' ),
		);
	}

	/**
	 * Tests that non-public posts cannot be targeted via ID-based URL formats.
	 *
	 * @ticket 66054
	 *
	 * @dataProvider data_id_target_formats
	 *
	 * @param string $format sprintf format string relative to home_url().
	 */
	public function test_pingback_ping_rejects_non_public_posts_via_id_targets( $format ) {
		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'DraftTarget66054',
				'post_status' => 'draft',
				'ping_status' => 'open',
			)
		);

		$http_requests         = 0;
		$unfiltered_error_code = null;

		add_filter(
			'pre_http_request',
			static function () use ( &$http_requests ) {
				++$http_requests;
				return new WP_Error( 'unexpected_http_request', 'No outbound HTTP request should be made.' );
			}
		);
		add_filter(
			'xmlrpc_pingback_error',
			static function ( $error ) use ( &$unfiltered_error_code ) {
				$unfiltered_error_code = $error->code;
				return $error;
			},
			5
		);

		$target_url = home_url( sprintf( $format, $post_id ) );
		$result     = $this->myxmlrpcserver->pingback_ping(
			array(
				'https://1.1.1.1/post/',
				$target_url,
			)
		);

		$this->assertIXRError( $result, "Expected IXR_Error for target format '{$format}'." );
		$this->assertSame( 33, $unfiltered_error_code, "Expected underlying error code 33 for target format '{$format}'." );
		$this->assertSame( 0, $http_requests, "Expected no outbound HTTP requests for target format '{$format}'." );
	}

	/**
	 * Data provider for ID-based target URL formats.
	 *
	 * @return array<string, array{ 0: string }>
	 */
	public static function data_id_target_formats() {
		return array(
			'query p param'    => array( '/?p=%d' ),
			'archives path p'  => array( '/archives/p/%d' ),
			'numeric fragment' => array( '/#%d' ),
			'post-ID fragment' => array( '/#post-%d' ),
		);
	}

	/**
	 * Tests that privacy-request (`user_request`) posts cannot be enumerated via `#title` fragments.
	 *
	 * @ticket 66054
	 */
	public function test_pingback_ping_does_not_disclose_user_request_email_via_fragment_title() {
		$request_id = wp_create_user_request( 'privacy-target@example.org', 'export_personal_data' );
		$this->assertIsInt( $request_id, 'Expected wp_create_user_request() to return a post ID.' );

		$http_requests         = 0;
		$unfiltered_error_code = null;

		add_filter(
			'pre_http_request',
			static function () use ( &$http_requests ) {
				++$http_requests;
				return new WP_Error( 'unexpected_http_request', 'No outbound HTTP request should be made.' );
			}
		);
		add_filter(
			'xmlrpc_pingback_error',
			static function ( $error ) use ( &$unfiltered_error_code ) {
				$unfiltered_error_code = $error->code;
				return $error;
			},
			5
		);

		$matching_result = $this->myxmlrpcserver->pingback_ping(
			array(
				'https://1.1.1.1/post/',
				home_url( '/#privacy-target' ),
			)
		);

		$this->assertIXRError( $matching_result, 'Expected IXR_Error when fragment matches a user_request email.' );
		$this->assertSame( 33, $unfiltered_error_code, 'Expected underlying error code 33 when fragment matches a user_request email.' );
		$this->assertSame( 0, $http_requests, 'Expected no outbound HTTP requests for user_request posts.' );
	}

	/**
	 * Tests that a non-matching `#title` fragment returns the same underlying error code (33) as non-public posts.
	 *
	 * @ticket 66054
	 */
	public function test_pingback_ping_returns_error_33_when_fragment_title_matches_no_post() {
		$unfiltered_error_code = null;
		add_filter(
			'xmlrpc_pingback_error',
			static function ( $error ) use ( &$unfiltered_error_code ) {
				$unfiltered_error_code = $error->code;
				return $error;
			},
			5
		);

		$result = $this->myxmlrpcserver->pingback_ping(
			array(
				'https://1.1.1.1/post/',
				home_url( '/#NonExistentFragmentTitle66054' ),
			)
		);

		$this->assertIXRError( $result, 'Expected IXR_Error when no post matches the fragment title.' );
		$this->assertSame( 33, $unfiltered_error_code, 'Expected underlying error code 33 when no post matches the fragment title.' );
	}

	/**
	 * Tests that publicly viewable published posts with pings open can still receive pingbacks via `#title` fragments.
	 *
	 * @ticket 66054
	 */
	public function test_pingback_ping_allows_public_published_post_via_fragment_title() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'PublicPingablePost66054',
				'post_status' => 'publish',
				'ping_status' => 'open',
			)
		);

		$target_url = home_url( '/#PublicPingablePost66054' );
		$source_url = 'https://1.1.1.1/linking-post/';

		add_filter(
			'pre_http_request',
			static function () use ( $target_url ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '<html><head><title>Source Post</title></head><body><p>Check out <a href="' . esc_url( $target_url ) . '">this post</a>.</p></body></html>',
				);
			}
		);

		$result = $this->myxmlrpcserver->pingback_ping(
			array(
				$source_url,
				$target_url,
			)
		);

		$this->assertIsString( $result, 'Expected pingback_ping() to succeed for a public published post.' );
		$this->assertStringContainsString( $source_url, $result, 'Expected confirmation message to reference the source URL.' );

		$comments = get_comments(
			array(
				'post_id' => $post_id,
				'type'    => 'pingback',
			)
		);
		$this->assertCount( 1, $comments, 'Expected one pingback comment to be registered on the public post.' );
	}
}
