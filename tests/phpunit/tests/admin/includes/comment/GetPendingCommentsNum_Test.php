<?php

/**
 * @group admin
 * @group comment
 *
 * @covers ::get_pending_comments_num
 */
class Admin_Includes_Comment_GetPendingCommentsNum_Test extends WP_UnitTestCase {

	/**
	 * Creates a pending (unapproved) comment of a given type on a post.
	 *
	 * @param int    $post_id      Post to attach the comment to.
	 * @param string $comment_type Comment type slug.
	 * @return int The new comment ID.
	 */
	private function make_pending( int $post_id, string $comment_type = 'comment' ): int {
		return self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => $comment_type,
				'comment_approved' => '0',
			)
		);
	}

	/**
	 * The pending count follows the filtered set.
	 *
	 * @ticket 65537
	 *
	 * @dataProvider data_excluded_types
	 *
	 * @param string[]|null $excluded_types Comment types returned by the filter, or null to leave it alone.
	 * @param int           $expected       Expected pending count.
	 */
	public function test_counts_pending_comments_outside_the_excluded_types( ?array $excluded_types, int $expected ): void {
		$post_id = self::factory()->post->create();

		$this->make_pending( $post_id );
		$this->make_pending( $post_id, 'note' );
		$this->make_pending( $post_id, 'review' );
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => '1',
			)
		);

		if ( null !== $excluded_types ) {
			add_filter(
				'default_excluded_comment_types',
				static function () use ( $excluded_types ): array {
					return $excluded_types;
				}
			);
		}

		$this->assertSame( $expected, get_pending_comments_num( $post_id ) );
	}

	/**
	 * @return array<string, array{string[]|null, int}>
	 */
	public function data_excluded_types(): array {
		return array(
			'default set'   => array( null, 2 ),
			'an added type' => array( array( 'note', 'reaction', 'review' ), 1 ),
			'an empty set'  => array( array(), 3 ),
		);
	}

	/**
	 * @ticket 65537
	 */
	public function test_array_input_returns_counts_keyed_by_post(): void {
		$post_a = self::factory()->post->create();
		$post_b = self::factory()->post->create();
		$this->make_pending( $post_a );
		$this->make_pending( $post_a, 'note' );
		$this->make_pending( $post_b );
		$this->make_pending( $post_b );

		$counts = get_pending_comments_num( array( $post_a, $post_b ) );

		$this->assertIsArray( $counts, 'An array of posts should return an array of counts.' );
		$this->assertSameSetsWithIndex(
			array(
				$post_a => 1,
				$post_b => 2,
			),
			$counts
		);
	}
}
