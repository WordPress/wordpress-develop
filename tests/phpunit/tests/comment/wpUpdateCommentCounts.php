<?php

/**
 * @group comment
 *
 * @covers ::wp_update_comment_counts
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
	public function test_null_recalculates_all_posts_with_comments(): void {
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

		$recalculated = wp_update_comment_counts();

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
	 * The null path also visits posts with a nonzero stored count but no
	 * remaining comment rows, which the comments table alone cannot reveal.
	 *
	 * @ticket 66730
	 */
	public function test_null_path_resets_stale_count_on_commentless_post(): void {
		$post_id = self::factory()->post->create();
		$this->set_stored_count( $post_id, 5 );

		$recalculated = wp_update_comment_counts();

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

		$this->assertSame( 1, wp_update_comment_counts( $recount_all ? null : $post_id ) );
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
	 * Comments left behind by a deleted post give a full recount a batch to visit
	 * but no post to recount.
	 *
	 * @ticket 66730
	 */
	public function test_null_path_skips_orphaned_comments(): void {
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => PHP_INT_MAX,
				'comment_approved' => 1,
			)
		);

		$this->assertSame( 0, wp_update_comment_counts() );
	}

	/**
	 * The keyset loop has to advance across batches, and a post that has both comments
	 * and a stale nonzero count is only visited by the first pass.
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

			// Stale count, so each post qualifies for both passes.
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
			wp_update_comment_counts(),
			'Every post should be visited exactly once across the batches.'
		);

		foreach ( $post_ids as $post_id ) {
			$this->assertSame( '1', get_comments_number( $post_id ) );
		}
	}

	/**
	 * Posts found by only one of the two passes are all visited when their IDs
	 * interleave and each pass spans several batches.
	 *
	 * @ticket 66730
	 */
	public function test_recount_visits_posts_from_both_passes_across_batches(): void {
		$post_ids = self::factory()->post->create_many( 6 );

		foreach ( $post_ids as $index => $post_id ) {
			if ( 0 === $index % 2 ) {
				// First pass only: an unapproved comment leaves the stored count at 0.
				self::factory()->comment->create(
					array(
						'comment_post_ID'  => $post_id,
						'comment_approved' => 0,
					)
				);
			} else {
				// Second pass only: a stale count with no comment rows.
				$this->set_stored_count( $post_id, 4 );
			}
		}

		add_filter(
			'wp_update_comment_counts_batch_size',
			static function () {
				return 2;
			}
		);

		$this->assertSame( 6, wp_update_comment_counts() );

		foreach ( $post_ids as $post_id ) {
			$this->assertSame( '0', get_comments_number( $post_id ) );
		}
	}

	/**
	 * A failed lookup returns no rows, which must not be mistaken for the end of a pass.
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
		$recalculated = wp_update_comment_counts();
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
			'first batch of posts with comments'  => array( 'SELECT DISTINCT comment_post_ID', 1 ),
			'second batch of posts with comments' => array( 'SELECT DISTINCT comment_post_ID', 2 ),
			'posts without comments'              => array( 'SELECT p.ID FROM', 1 ),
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
