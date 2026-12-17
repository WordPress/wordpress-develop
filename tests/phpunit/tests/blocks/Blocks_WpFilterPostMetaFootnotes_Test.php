<?php
/**
 * Tests for the footnotes post meta sanitizer.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 * @covers ::_wp_filter_post_meta_footnotes
 */
class Blocks_WpFilterPostMetaFootnotes_Test extends WP_UnitTestCase {

	/**
	 * @ticket 67098
	 *
	 * @dataProvider data_filter_post_meta_footnotes
	 *
	 * @param string $footnotes JSON-encoded footnotes to sanitize.
	 * @param string $expected  JSON-encoded expected footnotes.
	 */
	public function test_filter_post_meta_footnotes( string $footnotes, string $expected ) {
		$this->assertSame( json_decode( $expected, true ), json_decode( _wp_filter_post_meta_footnotes( $footnotes ), true ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function data_filter_post_meta_footnotes(): array {
		return array(
			'string content'           => array(
				'[{"id":"a","content":"<strong>Note</strong><script>alert(1)</script>"}]',
				'[{"id":"a","content":"<strong>Note</strong>"}]',
			),
			'array content'            => array(
				'[{"id":"a","content":["Note"]}]',
				'[]',
			),
			'object content'           => array(
				'[{"id":"a","content":{"text":"Note"}}]',
				'[]',
			),
			'number content'           => array(
				'[{"id":"a","content":5}]',
				'[]',
			),
			'string footnote'          => array(
				'["Note"]',
				'[]',
			),
			'array content among many' => array(
				'[{"id":"a","content":["Note"]},{"id":"b","content":"Note"}]',
				'[{"id":"b","content":"Note"}]',
			),
		);
	}

	/**
	 * Tests that a REST request from a user without `unfiltered_html` skips a footnote
	 * with non-string content instead of failing with a fatal error.
	 *
	 * @ticket 67098
	 */
	public function test_rest_request_skips_footnote_with_non_string_content() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_id );
		$post_id = self::factory()->post->create( array( 'post_author' => $author_id ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'meta' => array(
						'footnotes' => '[{"id":"a","content":["Note"]},{"id":"b","content":"Note"}]',
					),
				)
			)
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '[{"id":"b","content":"Note"}]', get_post_meta( $post_id, 'footnotes', true ) );
	}
}
