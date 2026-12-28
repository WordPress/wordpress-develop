<?php

/**
 * @group comment
 *
 * @covers ::wp_update_comment_count_now
 */
class Comment_WpUpdateCommentCountNow_Test extends WP_UnitTestCase {

	public function test_invalid_post_bails_early() {
		$this->assertFalse( wp_update_comment_count_now( 100 ) );
		$this->assertFalse( wp_update_comment_count_now( null ) );
		$this->assertFalse( wp_update_comment_count_now( 0 ) );
	}

	public function test_regular_post_updates_comment_count() {
		$post_id = self::factory()->post->create();

		self::factory()->comment->create_post_comments( $post_id, 1 );
		$this->assertSame( '1', get_comments_number( $post_id ) );

		$num_queries = get_num_queries();
		$this->assertTrue( wp_update_comment_count_now( $post_id ) );
		$this->assertSame( $num_queries + 2, get_num_queries() );

		$this->assertSame( '1', get_comments_number( $post_id ) );
	}

	public function test_using_filter_adjusts_comment_count_without_an_additional_database_query() {
		global $wpdb;

		add_filter( 'pre_wp_update_comment_count_now', array( $this, '_return_100' ) );

		$post_id = self::factory()->post->create();

		self::factory()->comment->create_post_comments( $post_id, 1 );
		$this->assertSame( '100', get_comments_number( $post_id ) );

		$num_queries = get_num_queries();
		$this->assertTrue( wp_update_comment_count_now( $post_id ) );
		// Only one query is made instead of two.
		$this->assertSame( $num_queries + 1, get_num_queries() );

		$this->assertSame( '100', get_comments_number( $post_id ) );

		remove_filter( 'pre_wp_update_comment_count_now', array( $this, '_return_100' ) );
	}

	/**
	 * @ticket 64325
	 */
	public function test_only_approved_regular_comments_are_counted() {
		$post_id = self::factory()->post->create();

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => 0,
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => 1,
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'note',
				'comment_approved' => 0,
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'note',
				'comment_approved' => 1,
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'reaction',
				'comment_approved' => 0,
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'reaction',
				'comment_approved' => 1,
			)
		);

		$this->assertTrue( wp_update_comment_count_now( $post_id ) );
		$this->assertSame( '1', get_comments_number( $post_id ) );
	}

	/**
	 * The stored count follows the filtered set and not a hard-coded 'note' literal.
	 *
	 * @ticket 65537
	 *
	 * @dataProvider data_excluded_types
	 *
	 * @param string[] $excluded_types Comment types returned by the filter.
	 * @param string   $expected       Expected comment count.
	 */
	public function test_count_follows_the_filtered_excluded_types( array $excluded_types, string $expected ): void {
		$post_id = self::factory()->post->create();

		foreach ( array( 'comment', 'note', 'review' ) as $comment_type ) {
			self::factory()->comment->create(
				array(
					'comment_post_ID'  => $post_id,
					'comment_type'     => $comment_type,
					'comment_approved' => 1,
				)
			);
		}

		add_filter(
			'default_excluded_comment_types',
			static function () use ( $excluded_types ): array {
				return $excluded_types;
			}
		);

		$this->assertTrue( wp_update_comment_count_now( $post_id ), 'The count should be updated.' );
		$this->assertSame( $expected, get_comments_number( $post_id ), 'The count should leave out only the excluded types.' );
	}

	/**
	 * @return array<string, array{string[], string}>
	 */
	public function data_excluded_types(): array {
		return array(
			'an added type' => array( array( 'note', 'reaction', 'review' ), '1' ),
			'an empty set'  => array( array(), '3' ),
		);
	}

	public function _return_100() {
		return 100;
	}
}
