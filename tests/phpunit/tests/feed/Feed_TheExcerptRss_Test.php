<?php
/**
 * Tests for the_excerpt_rss().
 *
 * @group feed
 *
 * @covers ::the_excerpt_rss
 */
class Feed_TheExcerptRss_Test extends WP_UnitTestCase {

	/**
	 * @ticket 66993
	 */
	public function test_escapes_cdata_end_marker_in_manual_excerpt() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => 'Before </]]> After',
			)
		);

		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );

		ob_start();
		the_excerpt_rss();
		$output = ob_get_clean();

		$this->assertSame( 'Before </]]&#62; After', $output );
	}
}
