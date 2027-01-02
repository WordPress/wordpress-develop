<?php

/**
 * Tests for the per-site user count cache in the `blog-details` cache group.
 *
 * @group ms-required
 * @group multisite
 */
class Multisite_UserCountCache_Test extends WP_UnitTestCase {

	/**
	 * Tests that removing a user from a site clears the cached user count for that site.
	 *
	 * @ticket 67212
	 *
	 * @covers ::remove_user_from_blog
	 */
	public function test_remove_user_from_blog_clears_user_count_cache() {
		$site_id = self::factory()->blog->create();
		$user_id = self::factory()->user->create();
		add_user_to_blog( $site_id, $user_id, 'subscriber' );

		wp_cache_set( $site_id . '_user_count', 5, 'blog-details' );

		remove_user_from_blog( $user_id, $site_id );

		$this->assertFalse( wp_cache_get( $site_id . '_user_count', 'blog-details' ) );
	}

	/**
	 * Tests that the Network Sites list table treats a cached user count of 0 as a cache hit.
	 *
	 * @ticket 67212
	 *
	 * @covers WP_MS_Sites_List_Table::column_users
	 */
	public function test_sites_list_table_treats_cached_zero_as_hit() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-ms-sites-list-table.php';

		$table   = _get_list_table( 'WP_MS_Sites_List_Table', array( 'screen' => 'ms-sites' ) );
		$site_id = self::factory()->blog->create();

		wp_cache_set( $site_id . '_user_count', 0, 'blog-details' );

		$queries = get_num_queries();
		ob_start();
		$table->column_users( array( 'blog_id' => $site_id ) );
		$output = ob_get_clean();

		$this->assertSame( $queries, get_num_queries(), 'A cached 0 should not trigger a user query.' );
		$this->assertStringContainsString( '>0</a>', $output );
	}
}
