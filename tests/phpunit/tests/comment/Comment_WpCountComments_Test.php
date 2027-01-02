<?php

/**
 * @group comment
 *
 * @covers ::wp_count_comments
 */
class Comment_WpCountComments_Test extends WP_UnitTestCase {

	public function test_wp_count_comments() {
		$count = wp_count_comments();

		$this->assertSame( 0, $count->approved );
		$this->assertSame( 0, $count->moderated );
		$this->assertSame( 0, $count->spam );
		$this->assertSame( 0, $count->trash );
		$this->assertSame( 0, $count->{'post-trashed'} );
		$this->assertSame( 0, $count->total_comments );
		$this->assertSame( 0, $count->all );
	}

	public function test_wp_count_comments_approved() {
		self::factory()->comment->create(
			array(
				'comment_approved' => 1,
			)
		);

		$count = wp_count_comments();

		$this->assertSame( 1, $count->approved );
		$this->assertSame( 0, $count->moderated );
		$this->assertSame( 0, $count->spam );
		$this->assertSame( 0, $count->trash );
		$this->assertSame( 0, $count->{'post-trashed'} );
		$this->assertSame( 1, $count->total_comments );
		$this->assertSame( 1, $count->all );
	}

	public function test_wp_count_comments_awaiting() {
		self::factory()->comment->create(
			array(
				'comment_approved' => 0,
			)
		);

		$count = wp_count_comments();

		$this->assertSame( 0, $count->approved );
		$this->assertSame( 1, $count->moderated );
		$this->assertSame( 0, $count->spam );
		$this->assertSame( 0, $count->trash );
		$this->assertSame( 0, $count->{'post-trashed'} );
		$this->assertSame( 1, $count->total_comments );
		$this->assertSame( 1, $count->all );
	}

	public function test_wp_count_comments_spam() {
		self::factory()->comment->create(
			array(
				'comment_approved' => 'spam',
			)
		);

		$count = wp_count_comments();

		$this->assertSame( 0, $count->approved );
		$this->assertSame( 0, $count->moderated );
		$this->assertSame( 1, $count->spam );
		$this->assertSame( 0, $count->trash );
		$this->assertSame( 0, $count->{'post-trashed'} );
		$this->assertSame( 1, $count->total_comments );
		$this->assertSame( 0, $count->all );
	}

	public function test_wp_count_comments_trash() {
		self::factory()->comment->create(
			array(
				'comment_approved' => 'trash',
			)
		);

		$count = wp_count_comments();

		$this->assertSame( 0, $count->approved );
		$this->assertSame( 0, $count->moderated );
		$this->assertSame( 0, $count->spam );
		$this->assertSame( 1, $count->trash );
		$this->assertSame( 0, $count->{'post-trashed'} );
		$this->assertSame( 0, $count->total_comments );
		$this->assertSame( 0, $count->all );
	}

	public function test_wp_count_comments_post_trashed() {
		self::factory()->comment->create(
			array(
				'comment_approved' => 'post-trashed',
			)
		);

		$count = wp_count_comments();

		$this->assertSame( 0, $count->approved );
		$this->assertSame( 0, $count->moderated );
		$this->assertSame( 0, $count->spam );
		$this->assertSame( 0, $count->trash );
		$this->assertSame( 1, $count->{'post-trashed'} );
		$this->assertSame( 0, $count->total_comments );
		$this->assertSame( 0, $count->all );
	}

	public function test_wp_count_comments_cache() {
		$post_id    = self::factory()->post->create(
			array(
				'post_status' => 'publish',
			)
		);
		$comment_id = self::factory()->comment->create(
			array(
				'comment_approved' => '1',
				'comment_post_ID'  => $post_id,
			)
		);

		$count1 = wp_count_comments( $post_id );

		$this->assertSame( 1, $count1->approved );
		$this->assertSame( 0, $count1->moderated );
		$this->assertSame( 0, $count1->spam );
		$this->assertSame( 0, $count1->trash );
		$this->assertSame( 0, $count1->{'post-trashed'} );
		$this->assertSame( 1, $count1->total_comments );
		$this->assertSame( 1, $count1->all );

		$all_count1 = wp_count_comments();

		$this->assertSame( 1, $all_count1->approved );
		$this->assertSame( 0, $all_count1->moderated );
		$this->assertSame( 0, $all_count1->spam );
		$this->assertSame( 0, $all_count1->trash );
		$this->assertSame( 0, $all_count1->{'post-trashed'} );
		$this->assertSame( 1, $all_count1->total_comments );
		$this->assertSame( 1, $all_count1->all );

		wp_spam_comment( $comment_id );

		$count2 = wp_count_comments( $post_id );

		$this->assertSame( 0, $count2->approved );
		$this->assertSame( 0, $count2->moderated );
		$this->assertSame( 1, $count2->spam );
		$this->assertSame( 0, $count2->trash );
		$this->assertSame( 0, $count2->{'post-trashed'} );
		$this->assertSame( 1, $count2->total_comments );
		$this->assertSame( 0, $count2->all );

		$all_count2 = wp_count_comments();

		$this->assertSame( 0, $all_count2->approved );
		$this->assertSame( 0, $all_count2->moderated );
		$this->assertSame( 1, $all_count2->spam );
		$this->assertSame( 0, $all_count2->trash );
		$this->assertSame( 0, $all_count2->{'post-trashed'} );
		$this->assertSame( 1, $all_count2->total_comments );
		$this->assertSame( 0, $all_count2->all );

		wp_trash_comment( $comment_id );

		$count3 = wp_count_comments( $post_id );

		$this->assertSame( 0, $count3->approved );
		$this->assertSame( 0, $count3->moderated );
		$this->assertSame( 0, $count3->spam );
		$this->assertSame( 1, $count3->trash );
		$this->assertSame( 0, $count3->{'post-trashed'} );
		$this->assertSame( 0, $count3->total_comments );
		$this->assertSame( 0, $count3->all );

		$all_count3 = wp_count_comments();

		$this->assertSame( 0, $all_count3->approved );
		$this->assertSame( 0, $all_count3->moderated );
		$this->assertSame( 0, $all_count3->spam );
		$this->assertSame( 1, $all_count3->trash );
		$this->assertSame( 0, $all_count3->{'post-trashed'} );
		$this->assertSame( 0, $all_count3->total_comments );
		$this->assertSame( 0, $all_count3->all );

		wp_untrash_comment( $comment_id );

		$count4 = wp_count_comments( $post_id );

		$this->assertSame( 0, $count4->approved );
		$this->assertSame( 0, $count4->moderated );
		$this->assertSame( 1, $count4->spam );
		$this->assertSame( 0, $count4->trash );
		$this->assertSame( 0, $count4->{'post-trashed'} );
		$this->assertSame( 1, $count4->total_comments );
		$this->assertSame( 0, $count4->all );

		$all_count4 = wp_count_comments();

		$this->assertSame( 0, $all_count4->approved );
		$this->assertSame( 0, $all_count4->moderated );
		$this->assertSame( 1, $all_count4->spam );
		$this->assertSame( 0, $all_count4->trash );
		$this->assertSame( 0, $all_count4->{'post-trashed'} );
		$this->assertSame( 1, $all_count4->total_comments );
		$this->assertSame( 0, $all_count4->all );
	}

	/**
	 * @ticket 67174
	 */
	public function test_wp_count_comments_by_type() {
		self::factory()->comment->create( array( 'comment_approved' => '1' ) );
		self::factory()->comment->create(
			array(
				'comment_approved' => '0',
				'comment_type'     => 'review',
			)
		);
		self::factory()->comment->create(
			array(
				'comment_approved' => '0',
				'comment_type'     => 'review',
			)
		);

		$reviews = wp_count_comments( 0, 'review' );
		$default = wp_count_comments();

		$this->assertSame( 0, $reviews->approved );
		$this->assertSame( 2, $reviews->moderated );
		$this->assertSame( 1, $default->approved, 'Counts without a type include every type that is not excluded.' );
		$this->assertSame( 2, $default->moderated );
	}

	/**
	 * @ticket 67174
	 */
	public function test_wp_count_comments_by_type_counts_a_type_excluded_by_default() {
		add_filter(
			'default_excluded_comment_types',
			static function ( $types ) {
				$types[] = 'review';
				return $types;
			}
		);
		self::factory()->comment->create(
			array(
				'comment_approved' => '0',
				'comment_type'     => 'review',
			)
		);

		$this->assertSame( 0, wp_count_comments()->moderated );
		$this->assertSame( 1, wp_count_comments( 0, 'review' )->moderated );
	}

	/**
	 * @ticket 67174
	 */
	public function test_wp_count_comments_by_type_for_a_post() {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => '1',
				'comment_type'     => 'review',
			)
		);
		self::factory()->comment->create(
			array(
				'comment_approved' => '1',
				'comment_type'     => 'review',
			)
		);

		$this->assertSame( 1, wp_count_comments( $post_id, 'review' )->approved );
		$this->assertSame( 2, wp_count_comments( 0, 'review' )->approved );
	}

	/**
	 * @ticket 67174
	 */
	public function test_wp_count_comments_by_type_cache_is_invalidated() {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_approved' => '0',
				'comment_type'     => 'review',
			)
		);

		$this->assertSame( 1, wp_count_comments( 0, 'review' )->moderated );

		$queries = get_num_queries();
		wp_count_comments( 0, 'review' );
		$this->assertSame( $queries, get_num_queries(), 'The second call should be served from the cache.' );

		wp_set_comment_status( $comment_id, 'approve' );

		$count = wp_count_comments( 0, 'review' );
		$this->assertSame( 0, $count->moderated );
		$this->assertSame( 1, $count->approved );

		self::factory()->comment->create(
			array(
				'comment_approved' => '1',
				'comment_type'     => 'review',
			)
		);
		$this->assertSame( 2, wp_count_comments( 0, 'review' )->approved );
	}

	/**
	 * @ticket 67174
	 */
	public function test_wp_count_comments_filter_receives_the_comment_type() {
		$types = array();
		add_filter(
			'wp_count_comments',
			static function ( $count, $post_id, $comment_type ) use ( &$types ) {
				$types[] = $comment_type;
				return $count;
			},
			10,
			3
		);

		wp_count_comments();
		wp_count_comments( 0, 'review' );

		$this->assertSame( array( '', 'review' ), $types );
	}
}
