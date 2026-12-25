<?php

/**
 * @group comment
 *
 * @covers ::wp_update_comment_counts
 * @covers ::wp_update_all_comment_counts
 * @covers ::_wp_batch_update_comment_counts
 * @covers ::_wp_update_comment_counts_after
 * @covers ::_wp_update_stale_comment_counts
 */
class Tests_Comment_wpUpdateCommentCounts extends WP_UnitTestCase {

	/**
	 * Overwrites a post's stored comment_count to simulate a stale value.
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $post_id Post ID.
	 * @param int $count   Stored comment count to write.
	 */
	private function set_stored_count( int $post_id, int $count ): void {
		global $wpdb;

		$wpdb->update( $wpdb->posts, array( 'comment_count' => $count ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
	}

	/**
	 * @ticket 66730
	 */
	public function test_returns_zero_when_there_is_nothing_to_recalculate(): void {
		$this->assertSame( 0, wp_update_comment_counts( array() ) );
		$this->assertSame( 0, wp_update_comment_counts( 0 ) );
	}

	/**
	 * A failed post ID lookup often produces null, which must not start a full recount.
	 *
	 * @ticket 66730
	 */
	public function test_null_does_nothing(): void {
		$post_id = self::factory()->post->create();
		$this->set_stored_count( $post_id, 5 );

		$this->assertSame( 0, wp_update_comment_counts( null ) );
		$this->assertSame( '5', get_comments_number( $post_id ) );
	}

	/**
	 * @ticket 66730
	 */
	public function test_recalculates_only_the_given_posts(): void {
		$post_a = self::factory()->post->create();
		$post_b = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_a,
				'comment_approved' => 1,
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_b,
				'comment_approved' => 1,
			)
		);

		// Corrupt both stored counts, then recalculate only the first post.
		$this->set_stored_count( $post_a, 99 );
		$this->set_stored_count( $post_b, 99 );

		$recalculated = wp_update_comment_counts( $post_a );

		$this->assertSame( 1, $recalculated );
		$this->assertSame( '1', get_comments_number( $post_a ) );
		$this->assertSame( '99', get_comments_number( $post_b ) );
	}

	/**
	 * @ticket 66730
	 */
	public function test_deduplicates_repeated_post_ids(): void {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => 1,
			)
		);
		$this->set_stored_count( $post_id, 99 );

		$recalculated = wp_update_comment_counts( array( $post_id, $post_id ) );

		$this->assertSame( 1, $recalculated );
		$this->assertSame( '1', get_comments_number( $post_id ) );
	}

	/**
	 * @ticket 66730
	 */
	public function test_recalculates_all_posts(): void {
		$post_a = self::factory()->post->create();
		$post_b = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_a,
				'comment_approved' => 1,
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_b,
				'comment_approved' => 1,
			)
		);
		$this->set_stored_count( $post_a, 99 );
		$this->set_stored_count( $post_b, 99 );

		$recalculated = wp_update_all_comment_counts();

		$this->assertSame( 2, $recalculated );
		$this->assertSame( '1', get_comments_number( $post_a ) );
		$this->assertSame( '1', get_comments_number( $post_b ) );
	}

	/**
	 * Nonexistent, zero, and negative post IDs are skipped, not recounted.
	 *
	 * @ticket 66730
	 */
	public function test_invalid_post_ids_are_skipped(): void {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => 1,
			)
		);
		$this->set_stored_count( $post_id, 99 );

		// A negative ID must not be silently coerced into a valid one.
		$this->assertSame( 0, wp_update_comment_counts( array( -$post_id, 0, PHP_INT_MAX ) ) );
		$this->assertSame( '99', get_comments_number( $post_id ), 'The negated ID should not recount the positive post.' );
	}

	/**
	 * An explicit ID for a post with no remaining comment rows forces a stale
	 * stored count back to zero.
	 *
	 * @ticket 66730
	 */
	public function test_explicit_id_resets_stale_count_on_commentless_post(): void {
		$post_id = self::factory()->post->create();
		$this->set_stored_count( $post_id, 5 );

		$this->assertSame( 1, wp_update_comment_counts( $post_id ) );
		$this->assertSame( '0', get_comments_number( $post_id ) );
	}

	/**
	 * A full recount also corrects posts with a nonzero stored count but no
	 * remaining comment rows, which the comments table alone cannot reveal.
	 *
	 * @ticket 66730
	 */
	public function test_full_recount_resets_stale_count_on_commentless_post(): void {
		$post_id = self::factory()->post->create();
		$this->set_stored_count( $post_id, 5 );

		$recalculated = wp_update_all_comment_counts();

		$this->assertSame( 1, $recalculated );
		$this->assertSame( '0', get_comments_number( $post_id ) );
	}

	/**
	 * A recount only rewrites `comment_count`, and comment query cache keys already
	 * carry the excluded types, so cached comment queries should survive it.
	 *
	 * @ticket 66730
	 *
	 * @dataProvider data_recount_arguments
	 *
	 * @param bool $recount_all Whether to recount every post rather than the one created.
	 */
	public function test_recount_leaves_the_comment_query_cache_alone( bool $recount_all ): void {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => 1,
			)
		);
		$this->set_stored_count( $post_id, 3 );

		$before = wp_cache_get_last_changed( 'comment' );

		$this->assertSame( 1, $recount_all ? wp_update_all_comment_counts() : wp_update_comment_counts( $post_id ) );
		$this->assertSame( '1', get_comments_number( $post_id ) );
		$this->assertSame( $before, wp_cache_get_last_changed( 'comment' ) );
	}

	/**
	 * Data provider for test_recount_leaves_the_comment_query_cache_alone().
	 *
	 * @return array<string, array{bool}>
	 */
	public function data_recount_arguments(): array {
		return array(
			'given post ID' => array( false ),
			'every post'    => array( true ),
		);
	}

	/**
	 * Comments left behind by a deleted post have no post to recount.
	 *
	 * @ticket 66730
	 */
	public function test_full_recount_skips_orphaned_comments(): void {
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => PHP_INT_MAX,
				'comment_approved' => 1,
			)
		);

		$this->assertSame( 0, wp_update_all_comment_counts() );
	}

	/**
	 * A full recount has to advance across batches.
	 *
	 * @ticket 66730
	 */
	public function test_recount_crosses_batch_boundaries(): void {
		$post_ids = self::factory()->post->create_many( 5 );

		foreach ( $post_ids as $post_id ) {
			self::factory()->comment->create(
				array(
					'comment_post_ID'  => $post_id,
					'comment_approved' => 1,
				)
			);

			$this->set_stored_count( $post_id, 7 );
		}

		add_filter(
			'wp_update_comment_counts_batch_size',
			static function () {
				return 2;
			}
		);

		$this->assertSame(
			5,
			wp_update_all_comment_counts(),
			'Every post should be updated exactly once across the batches.'
		);

		foreach ( $post_ids as $post_id ) {
			$this->assertSame( '1', get_comments_number( $post_id ) );
		}
	}

	/**
	 * Posts whose stored count is already correct should not have hooks fired or caches cleared.
	 *
	 * @ticket 66730
	 *
	 * @dataProvider data_recount_arguments
	 *
	 * @param bool $recount_all Whether to recount every post rather than the ones created.
	 */
	public function test_posts_with_a_correct_count_are_left_alone( bool $recount_all ): void {
		$post_ids = self::factory()->post->create_many( 3 );

		foreach ( $post_ids as $post_id ) {
			self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		}
		$this->set_stored_count( $post_ids[1], 7 );

		$updated_ids = array();
		add_action(
			'wp_update_comment_count',
			static function ( int $post_id ) use ( &$updated_ids ): void {
				$updated_ids[] = $post_id;
			}
		);
		$edit_post = new MockAction();
		add_action( 'edit_post', array( $edit_post, 'action' ) );

		$this->assertSame( 1, $recount_all ? wp_update_all_comment_counts() : wp_update_comment_counts( $post_ids ) );
		$this->assertSame( array( $post_ids[1] ), $updated_ids );
		$this->assertSame( 1, $edit_post->get_call_count() );
		$this->assertSame( '1', get_comments_number( $post_ids[1] ) );
	}

	/**
	 * Cached comment totals should be cleared even when the stored count is correct.
	 *
	 * @ticket 66730
	 */
	public function test_cached_comment_totals_are_cleared_for_unchanged_posts(): void {
		$post_id = self::factory()->post->create();
		wp_cache_set( 'comments-0', 'stale', 'counts' );
		wp_cache_set( "comments-{$post_id}", 'stale', 'counts' );

		$this->assertSame( 0, wp_update_comment_counts( $post_id ) );
		$this->assertFalse( wp_cache_get( 'comments-0', 'counts' ) );
		$this->assertFalse( wp_cache_get( "comments-{$post_id}", 'counts' ) );
	}

	/**
	 * With a filtered count the comments table does not say which posts are out of date.
	 *
	 * @ticket 66730
	 */
	public function test_filtered_counts_are_applied(): void {
		$with_comment    = self::factory()->post->create();
		$with_count      = self::factory()->post->create();
		$without_comment = self::factory()->post->create();

		self::factory()->comment->create( array( 'comment_post_ID' => $with_comment ) );
		$this->set_stored_count( $with_count, 4 );

		add_filter(
			'pre_wp_update_comment_count_now',
			static function (): int {
				return 12;
			}
		);

		$this->assertSame( 2, wp_update_all_comment_counts(), 'A full recount should skip posts that never had comments.' );
		$this->assertSame( '12', get_comments_number( $with_comment ) );
		$this->assertSame( '12', get_comments_number( $with_count ) );
		$this->assertSame( '0', get_comments_number( $without_comment ) );

		$this->assertSame( 1, wp_update_comment_counts( $without_comment ) );
		$this->assertSame( '12', get_comments_number( $without_comment ) );
	}

	/**
	 * Each run of the cron event handles one batch and passes its position to the next.
	 *
	 * @ticket 66730
	 */
	public function test_cron_event_works_through_the_posts_in_batches(): void {
		$hook     = 'wp_update_comment_counts_batch';
		$post_ids = self::factory()->post->create_many( 3 );

		foreach ( $post_ids as $post_id ) {
			$this->set_stored_count( $post_id, 7 );
		}

		add_filter(
			'wp_update_comment_counts_batch_size',
			static function (): int {
				return 2;
			}
		);

		do_action_ref_array( $hook, array() );

		$this->assertSame( '0', get_comments_number( $post_ids[0] ) );
		$this->assertSame( '0', get_comments_number( $post_ids[1] ) );
		$this->assertSame( '7', get_comments_number( $post_ids[2] ) );
		$this->assertNotFalse( wp_next_scheduled( $hook, array( $post_ids[1] ) ), 'The next batch should be scheduled.' );
		$this->assertFalse( wp_next_scheduled( $hook, array( 0 ) ), 'The retry should be removed after the batch.' );

		wp_clear_scheduled_hook( $hook, array( $post_ids[1] ) );
		do_action_ref_array( $hook, array( $post_ids[1] ) );

		$this->assertSame( '0', get_comments_number( $post_ids[2] ) );
		$this->assertFalse( wp_next_scheduled( $hook, array( $post_ids[1] ) ) );
		$this->assertFalse( wp_next_scheduled( $hook, array( $post_ids[2] ) ), 'No event should follow the last batch.' );
	}

	/**
	 * A batch that does not finish is retried from the same position.
	 *
	 * @ticket 66730
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public function test_cron_event_is_retried_when_a_batch_fails(): void {
		global $wpdb;

		add_filter(
			'query',
			static function ( string $query ): string {
				return str_starts_with( $query, 'SELECT ID, comment_count' ) ? 'SELECT invalid_column FROM invalid_table' : $query;
			}
		);

		$suppress = $wpdb->suppress_errors();
		_wp_batch_update_comment_counts( 5 );
		$wpdb->suppress_errors( $suppress );

		$this->assertNotFalse( wp_next_scheduled( 'wp_update_comment_counts_batch', array( 5 ) ) );
	}

	/**
	 * A failed lookup returns no rows, which must not be mistaken for the last batch.
	 *
	 * @ticket 66730
	 *
	 * @dataProvider data_batch_lookups
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $lookup         Start of the lookup query to break.
	 * @param int    $failing_lookup Which run of that query fails, counted from 1.
	 */
	public function test_returns_false_when_a_batch_lookup_fails( string $lookup, int $failing_lookup ): void {
		global $wpdb;

		foreach ( self::factory()->post->create_many( 3 ) as $post_id ) {
			self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		}

		add_filter(
			'wp_update_comment_counts_batch_size',
			static function (): int {
				return 2;
			}
		);

		$lookups = 0;
		add_filter(
			'query',
			static function ( string $query ) use ( $lookup, $failing_lookup, &$lookups ): string {
				if ( str_starts_with( $query, $lookup ) && ++$lookups === $failing_lookup ) {
					return 'SELECT invalid_column FROM invalid_table';
				}
				return $query;
			}
		);

		$suppress     = $wpdb->suppress_errors();
		$recalculated = wp_update_all_comment_counts();
		$wpdb->suppress_errors( $suppress );

		$this->assertSame( $failing_lookup, $lookups, 'The run should stop at the failed lookup.' );
		$this->assertFalse( $recalculated );
	}

	/**
	 * Data provider for test_returns_false_when_a_batch_lookup_fails().
	 *
	 * @return array<string, array{string, int}>
	 */
	public function data_batch_lookups(): array {
		return array(
			'first batch of posts'  => array( 'SELECT ID, comment_count', 1 ),
			'second batch of posts' => array( 'SELECT ID, comment_count', 2 ),
			'comment totals'        => array( 'SELECT comment_post_ID, COUNT(*)', 1 ),
		);
	}

	/**
	 * The headline scenario: a type that joins the excluded set after comments
	 * already exist must not keep inflating a previously stored count.
	 *
	 * @ticket 66730
	 */
	public function test_recalculation_drops_a_newly_excluded_type(): void {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'review',
				'comment_approved' => 1,
			)
		);

		// Baseline: 'review' is counted, so the stored count is 1.
		wp_update_comment_count_now( $post_id );
		$this->assertSame( '1', get_comments_number( $post_id ) );

		// A plugin now excludes 'review'. The stored count stays stale until a recount.
		$filter = static function ( array $types ): array {
			$types[] = 'review';
			return $types;
		};
		add_filter( 'default_excluded_comment_types', $filter );

		$this->assertSame( '1', get_comments_number( $post_id ) );

		$recalculated = wp_update_comment_counts( $post_id );

		remove_filter( 'default_excluded_comment_types', $filter );

		$this->assertSame( 1, $recalculated );
		$this->assertSame( '0', get_comments_number( $post_id ) );
	}
}
