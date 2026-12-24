<?php
/**
 * Tests for media_sideload_image() input validation and download failures.
 *
 * @group admin
 * @group media
 *
 * @covers ::media_sideload_image
 */
class Admin_Includes_Media_MediaSideloadImage_Test extends WP_UnitTestCase {

	/**
	 * The local fixture that the mocked HTTP download writes into the temporary file.
	 *
	 * @var string
	 */
	protected $mock_download_fixture = 'canola.jpg';

	/**
	 * The response that the mocked HTTP download returns, or null for a 200 response.
	 *
	 * @var array|WP_Error|null
	 */
	protected $mock_download_response = null;

	/**
	 * The URLs requested through the mocked HTTP download, in request order.
	 *
	 * @var string[]
	 */
	protected $mock_download_urls = array();

	/**
	 * Loads the tested files.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	public function tear_down() {
		$this->remove_added_uploads();

		parent::tear_down();
	}

	/**
	 * Short-circuits the HTTP request made by download_url().
	 *
	 * download_url() streams the response to the temporary file named in the request
	 * arguments, so a preempted response must write that file itself for the rest of
	 * media_sideload_image() to have something to work with.
	 *
	 * @param false|array|WP_Error $response    Whether to preempt an HTTP request's return value.
	 * @param array                $parsed_args HTTP request arguments.
	 * @param string               $url         The request URL.
	 * @return array|WP_Error The faked response.
	 */
	public function mock_image_download( $response, $parsed_args, $url ) {
		$this->mock_download_urls[] = $url;

		if ( null !== $this->mock_download_response ) {
			return $this->mock_download_response;
		}

		if ( ! empty( $parsed_args['filename'] ) ) {
			copy( DIR_TESTDATA . '/images/' . $this->mock_download_fixture, $parsed_args['filename'] );
		}

		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => isset( $parsed_args['filename'] ) ? $parsed_args['filename'] : null,
		);
	}

	/**
	 * Registers the mocked HTTP download for the duration of a test.
	 */
	protected function mock_image_downloads() {
		add_filter( 'pre_http_request', array( $this, 'mock_image_download' ), 10, 3 );
	}

	/**
	 * Returns the ID of the attachment sideloaded onto a post.
	 *
	 * @param int $post_id The parent post ID.
	 * @return int The attachment ID, or 0 if no attachment was created.
	 */
	protected function get_sideloaded_attachment_id( $post_id ) {
		$attachments = get_children(
			array(
				'post_parent' => $post_id,
				'post_type'   => 'attachment',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		return $attachments ? (int) reset( $attachments ) : 0;
	}

	/**
	 * Tests that a URL without an allowed image extension is rejected before any HTTP request is made.
	 *
	 * @ticket 67194
	 *
	 * @dataProvider data_media_sideload_image_invalid_urls
	 *
	 * @param string $url The URL to sideload.
	 */
	public function test_media_sideload_image_rejects_urls_without_an_allowed_extension( $url ) {
		$this->mock_image_downloads();

		$actual = media_sideload_image( $url, self::factory()->post->create() );

		$this->assertWPError( $actual, 'A WP_Error should have been returned.' );
		$this->assertSame( 'image_sideload_failed', $actual->get_error_code(), 'The error code did not match.' );
		$this->assertSame( 'Invalid image URL.', $actual->get_error_message(), 'The error message did not match.' );
		$this->assertSame( array(), $this->mock_download_urls, 'No HTTP request should have been made.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ url: string }>
	 */
	public static function data_media_sideload_image_invalid_urls() {
		return array(
			'a disallowed extension' => array( 'url' => 'http://' . WP_TESTS_DOMAIN . '/external/source/canola.txt' ),
			'an executable file'     => array( 'url' => 'http://' . WP_TESTS_DOMAIN . '/external/source/canola.php' ),
			'no extension'           => array( 'url' => 'http://' . WP_TESTS_DOMAIN . '/external/source/canola' ),
			'a partial extension'    => array( 'url' => 'http://' . WP_TESTS_DOMAIN . '/external/source/canola.jpgx' ),
		);
	}

	/**
	 * Tests that an empty URL is rejected.
	 *
	 * @ticket 67194
	 */
	public function test_media_sideload_image_rejects_an_empty_url() {
		$this->mock_image_downloads();

		$actual = media_sideload_image( '' );

		$this->assertWPError( $actual, 'A WP_Error should have been returned.' );
		$this->assertSame( 'image_sideload_failed', $actual->get_error_code(), 'The error code did not match.' );
		$this->assertSame( array(), $this->mock_download_urls, 'No HTTP request should have been made.' );
	}

	/**
	 * Tests that extensions added through the `image_sideload_extensions` filter are allowed.
	 *
	 * @ticket 67194
	 */
	public function test_media_sideload_image_allows_extensions_added_by_filter() {
		$this->mock_download_fixture = 'test-image.bmp';
		$this->mock_image_downloads();

		add_filter(
			'image_sideload_extensions',
			static function ( $allowed_extensions ) {
				$allowed_extensions[] = 'bmp';

				return $allowed_extensions;
			}
		);

		$post_id = self::factory()->post->create();
		$url     = 'http://' . WP_TESTS_DOMAIN . '/external/source/test-image.bmp';

		$attachment_id = media_sideload_image( $url, $post_id, null, 'id' );

		$this->assertNotWPError( $attachment_id, 'The image should have been sideloaded.' );
		$this->assertSame( 'image/bmp', get_post_mime_type( $attachment_id ), 'The attachment mime type did not match.' );
		$this->assertSame(
			$url,
			get_post_meta( $attachment_id, '_source_url', true ),
			'The original URL should have been stored in the `_source_url` post meta.'
		);
	}

	/**
	 * Tests that extensions removed through the `image_sideload_extensions` filter are rejected.
	 *
	 * @ticket 67194
	 */
	public function test_media_sideload_image_rejects_extensions_removed_by_filter() {
		$this->mock_image_downloads();

		add_filter(
			'image_sideload_extensions',
			static function ( $allowed_extensions ) {
				return array_values( array_diff( $allowed_extensions, array( 'jpg', 'jpeg', 'jpe' ) ) );
			}
		);

		$actual = media_sideload_image( 'http://' . WP_TESTS_DOMAIN . '/external/source/canola.jpg' );

		$this->assertWPError( $actual, 'A WP_Error should have been returned.' );
		$this->assertSame( 'image_sideload_failed', $actual->get_error_code(), 'The error code did not match.' );
		$this->assertSame( array(), $this->mock_download_urls, 'No HTTP request should have been made.' );
	}

	/**
	 * Tests that the filtered list of allowed extensions is passed the URL being sideloaded.
	 *
	 * @ticket 67194
	 */
	public function test_media_sideload_image_passes_the_url_to_the_extensions_filter() {
		$this->mock_image_downloads();

		$url      = 'http://' . WP_TESTS_DOMAIN . '/external/source/canola.jpg';
		$filtered = array();

		add_filter(
			'image_sideload_extensions',
			static function ( $allowed_extensions, $file ) use ( &$filtered ) {
				$filtered[] = $file;

				return $allowed_extensions;
			},
			10,
			2
		);

		$attachment_id = media_sideload_image( $url, self::factory()->post->create(), null, 'id' );

		$this->assertNotWPError( $attachment_id, 'The image should have been sideloaded.' );
		$this->assertSame( array( $url ), $filtered, 'The URL should have been passed to the filter.' );
	}

	/**
	 * Tests that a download failure is returned to the caller.
	 *
	 * @ticket 67194
	 *
	 * @dataProvider data_media_sideload_image_download_failures
	 *
	 * @param array|WP_Error $response   The response returned by the mocked HTTP request.
	 * @param string         $error_code The expected error code.
	 */
	public function test_media_sideload_image_returns_download_errors( $response, $error_code ) {
		$this->mock_download_response = $response;
		$this->mock_image_downloads();

		$post_id = self::factory()->post->create();

		$actual = media_sideload_image( 'http://' . WP_TESTS_DOMAIN . '/external/source/canola.jpg', $post_id );

		$this->assertWPError( $actual, 'A WP_Error should have been returned.' );
		$this->assertSame( $error_code, $actual->get_error_code(), 'The error code did not match.' );
		$this->assertSame( 0, $this->get_sideloaded_attachment_id( $post_id ), 'No attachment should have been created.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ response: array|WP_Error, error_code: string }>
	 */
	public static function data_media_sideload_image_download_failures() {
		return array(
			'a transport error' => array(
				'response'   => new WP_Error( 'http_request_failed', 'A valid URL was not provided.' ),
				'error_code' => 'http_request_failed',
			),
			'a 404 response'    => array(
				'response'   => array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 404,
						'message' => 'Not Found',
					),
					'cookies'  => array(),
					'filename' => null,
				),
				'error_code' => 'http_404',
			),
		);
	}
}
