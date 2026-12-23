<?php

/**
 * Tests for `_wp_count_comments_awaiting_moderation()`.
 *
 * @group comment
 * @ticket 66835
 *
 * @covers ::_wp_count_comments_awaiting_moderation
 */
class Tests_Comment_WpCountCommentsAwaitingModeration extends WP_UnitTestCase {

	/**
	 * Tests that only pending comments are queried in a single database query.
	 */
	public function test_returns_pending_comment_count_with_single_query() {
		self::factory()->comment->create( array( 'comment_approved' => '1' ) );
		self::factory()->comment->create( array( 'comment_approved' => '0' ) );
		self::factory()->comment->create( array( 'comment_approved' => '0' ) );
		self::factory()->comment->create( array( 'comment_approved' => 'spam' ) );
		self::factory()->comment->create( array( 'comment_approved' => 'trash' ) );

		wp_cache_delete( 'comments-0', 'counts' );

		global $wpdb;
		$queries_before = $wpdb->num_queries;

		$count = _wp_count_comments_awaiting_moderation();

		$queries_run = $wpdb->num_queries - $queries_before;

		$this->assertSame( 2, $count, 'Should return the exact number of pending comments.' );
		$this->assertSame( 1, $queries_run, 'Should run only 1 COUNT query for pending comments instead of 5.' );
	}

	/**
	 * Tests that cached site-wide counts from `wp_count_comments()` are reused without querying.
	 */
	public function test_uses_cached_wp_count_comments_without_querying() {
		self::factory()->comment->create( array( 'comment_approved' => '0' ) );

		// Prime the site-wide counts cache.
		wp_count_comments();

		global $wpdb;
		$queries_before = $wpdb->num_queries;

		$count = _wp_count_comments_awaiting_moderation();

		$queries_run = $wpdb->num_queries - $queries_before;

		$this->assertSame( 1, $count, 'Should return the cached pending comment count.' );
		$this->assertSame( 0, $queries_run, 'Should not run any database queries when counts cache is primed.' );
	}

	/**
	 * Tests that the `wp_count_comments` filter short-circuits the query.
	 */
	public function test_respects_wp_count_comments_filter() {
		add_filter(
			'wp_count_comments',
			static function () {
				return (object) array(
					'moderated' => 42,
				);
			}
		);

		global $wpdb;
		$queries_before = $wpdb->num_queries;

		$count = _wp_count_comments_awaiting_moderation();

		$queries_run = $wpdb->num_queries - $queries_before;

		$this->assertSame( 42, $count, 'Should return the moderated count provided by the wp_count_comments filter.' );
		$this->assertSame( 0, $queries_run, 'Should not run any database queries when short-circuited by filter.' );
	}

	/**
	 * Tests that returning an empty value from the `wp_count_comments` filter falls back to a single query.
	 */
	public function test_falls_back_to_single_query_when_filter_returns_empty() {
		self::factory()->comment->create( array( 'comment_approved' => '0' ) );

		add_filter(
			'wp_count_comments',
			static function ( $count ) {
				return $count;
			}
		);

		wp_cache_delete( 'comments-0', 'counts' );

		global $wpdb;
		$queries_before = $wpdb->num_queries;

		$count = _wp_count_comments_awaiting_moderation();

		$queries_run = $wpdb->num_queries - $queries_before;

		$this->assertSame( 1, $count, 'Should return the live pending comment count when filter returns empty.' );
		$this->assertSame( 1, $queries_run, 'Should run only 1 COUNT query when filter does not short-circuit.' );
	}

	/**
	 * Tests that `wp_admin_bar_comments_menu()` uses a single query and displays the pending count.
	 *
	 * @covers ::wp_admin_bar_comments_menu
	 */
	public function test_wp_admin_bar_comments_menu_runs_single_query() {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		self::factory()->comment->create( array( 'comment_approved' => '1' ) );
		self::factory()->comment->create( array( 'comment_approved' => '0' ) );
		self::factory()->comment->create( array( 'comment_approved' => '0' ) );
		self::factory()->comment->create( array( 'comment_approved' => 'spam' ) );

		wp_cache_delete( 'comments-0', 'counts' );

		$wp_admin_bar = new WP_Admin_Bar();

		global $wpdb;
		$queries_before = $wpdb->num_queries;

		wp_admin_bar_comments_menu( $wp_admin_bar );

		$queries_run = $wpdb->num_queries - $queries_before;
		$node        = $wp_admin_bar->get_node( 'comments' );

		$this->assertIsObject( $node, 'Comments node should be added to the admin bar.' );
		$this->assertStringContainsString( '>2<', $node->title, 'Admin bar comments node should display the pending count.' );
		$this->assertSame( 1, $queries_run, 'wp_admin_bar_comments_menu() should run only 1 COUNT query.' );
	}
}
