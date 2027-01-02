<?php

/**
 * Tests that comment text containing the CDATA end marker "]]>" does not
 * break the XML of the comment feed templates.
 *
 * @group feed
 *
 * @coversNothing
 */
class Feed_CdataEndMarker_Test extends WP_UnitTestCase {

	/**
	 * Create a post with a comment that contains the CDATA end marker.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		$post_id = $factory->post->create();

		$factory->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_content' => 'Nice post! </]]> and <!--]]>-->',
			)
		);
	}

	/**
	 * Renders a feed template and returns its output.
	 *
	 * @param string $template Feed template file name in wp-includes.
	 * @return string Feed output.
	 */
	private function render_feed( $template ) {
		global $post, $comment;

		ob_start();
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@require ABSPATH . 'wp-includes/' . $template;
			$out = ob_get_clean();
		} catch ( Exception $e ) {
			$out = ob_get_clean();
			throw $e;
		}
		return $out;
	}

	/**
	 * @ticket 66993
	 *
	 * @dataProvider data_comment_feed_templates
	 *
	 * @param string $feed     Feed type.
	 * @param string $template Feed template file name.
	 */
	public function test_comment_feed_is_well_formed( $feed, $template ) {
		$this->go_to( '/?feed=' . $feed );

		$output = $this->render_feed( $template );

		$this->assertStringContainsString( 'Nice post! </]]', $output, 'The comment is missing from the feed.' );

		$previous = libxml_use_internal_errors( true );
		$loaded   = ( new DOMDocument() )->loadXML( $output );
		$errors   = wp_list_pluck( libxml_get_errors(), 'message' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$this->assertTrue( $loaded, 'Feed is not well-formed XML: ' . implode( '; ', array_map( 'trim', $errors ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_comment_feed_templates() {
		return array(
			'rss2' => array( 'comments-rss2', 'feed-rss2-comments.php' ),
			'atom' => array( 'comments-atom', 'feed-atom-comments.php' ),
		);
	}
}
