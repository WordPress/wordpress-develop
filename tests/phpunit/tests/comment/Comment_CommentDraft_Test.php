<?php

/**
 * Tests for keeping the comment text when a visitor has to log in to comment.
 *
 * @group comment
 */
class Comment_CommentDraft_Test extends WP_UnitTestCase {

	/**
	 * @ticket 10931
	 *
	 * @covers ::wp_get_comment_draft_script
	 */
	public function test_save_script_contains_the_comment_text(): void {
		$script = wp_get_comment_draft_script( 123, "It's a \\ \"comment\"" );

		$this->assertStringContainsString( (string) wp_json_encode( "It's a \\ \"comment\"" ), $script );
		$this->assertStringContainsString( '"wp-comment-draft-' . get_current_blog_id() . '-123"', $script );
	}

	/**
	 * @ticket 10931
	 *
	 * @covers ::wp_get_comment_draft_script
	 */
	public function test_save_script_cannot_be_closed_by_the_comment_text(): void {
		$script = wp_get_comment_draft_script( 123, '</script><!-- <script>alert(1)</script>' );

		$this->assertSame( 1, substr_count( $script, '<script' ) );
		$this->assertSame( 1, substr_count( $script, '</script' ) );
		$this->assertStringNotContainsString( '<!--', $script );
	}

	/**
	 * @ticket 10931
	 *
	 * @covers ::wp_get_comment_draft_script
	 */
	public function test_save_script_handles_invalid_utf8(): void {
		$script = wp_get_comment_draft_script( 123, "caf\xE9 text" );

		$this->assertStringContainsString( ' text', $script );
	}

	/**
	 * @ticket 10931
	 *
	 * @covers ::wp_comment_form_restore_draft
	 */
	public function test_comment_form_restores_draft_for_logged_in_user(): void {
		$post_id = self::factory()->post->create();
		wp_set_current_user( self::factory()->user->create() );

		$form = get_echo( 'comment_form', array( array(), $post_id ) );

		$this->assertStringContainsString( '"wp-comment-draft-' . get_current_blog_id() . '-' . $post_id . '"', $form );
	}

	/**
	 * @ticket 10931
	 *
	 * @covers ::wp_comment_form_restore_draft
	 */
	public function test_comment_form_does_not_restore_draft_for_logged_out_visitor(): void {
		$post_id = self::factory()->post->create();

		$form = get_echo( 'comment_form', array( array(), $post_id ) );

		$this->assertStringNotContainsString( 'wp-comment-draft-', $form );
	}
}
