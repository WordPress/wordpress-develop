<?php
/**
 * Tests for wp_preserve_unchanged_blocks() with DISALLOW_UNFILTERED_HTML enabled.
 *
 * A separate process prevents the constant from affecting other tests. A separate
 * class prevents the child process's class teardown from deleting database fixtures
 * still needed by other tests in the parent process.
 *
 * @group blocks
 * @group kses
 *
 * @covers ::wp_preserve_unchanged_blocks
 */
class Blocks_WpPreserveUnchangedBlocksDisallowUnfilteredHtml_Test extends WP_UnitTestCase {

	/**
	 * Markup that was added before the site set the constant is filtered on the next save.
	 *
	 * @ticket 67035
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_should_filter_stored_markup_by_default() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$html    = '<!-- wp:html --><script>console.log("approved");</script><!-- /wp:html -->';

		kses_remove_filters();
		wp_custom_css_remove_filters();
		$post_id = self::factory()->post->create(
			wp_slash(
				array(
					'post_author'  => $user_id,
					'post_content' => $html . "\n\n" . '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
				)
			)
		);

		if ( ! defined( 'DISALLOW_UNFILTERED_HTML' ) ) {
			define( 'DISALLOW_UNFILTERED_HTML', true );
		}

		wp_set_current_user( $user_id );
		$this->assertFalse( current_user_can( 'unfiltered_html' ), 'The administrator should not have unfiltered_html.' );

		$defaults = array();
		add_filter(
			'wp_should_preserve_unchanged_blocks',
			static function ( $preserve ) use ( &$defaults ) {
				$defaults[] = $preserve;
				return $preserve;
			}
		);

		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $html . "\n\n" . '<!-- wp:paragraph --><p>Hello there</p><!-- /wp:paragraph -->',
				)
			)
		);

		$this->assertSame( array( false ), array_unique( $defaults ), 'The filter should get false.' );
		$this->assertStringNotContainsString( '<script>', get_post( $post_id )->post_content, 'The stored markup should be filtered.' );
	}
}
