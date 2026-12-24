<?php

/**
 * @group comment
 *
 * @covers ::get_comments
 * @covers WP_Comment_Query::get_comment_ids
 */
class Comment_GetComments_Test extends WP_UnitTestCase {

	/**
	 * A page whose offset does not fit in an integer returns no comments and no database error.
	 *
	 * @ticket 67220
	 */
	public function test_get_comments_with_huge_paged_returns_no_comments() {
		global $wpdb;

		self::factory()->comment->create();

		$comments = get_comments(
			array(
				'number' => 10,
				'paged'  => PHP_INT_MAX,
			)
		);

		$this->assertSame( array(), $comments, 'A page far past the last one should return no comments.' );
		$this->assertSame( '', $wpdb->last_error, 'The query should not cause a database error.' );
	}
}
