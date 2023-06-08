<?php

/**
 * Tests for site and network lookup caching.
 *
 * @group ms-required
 * @group multisite
 */
class Multisite_LookupCache_Test extends WP_UnitTestCase {

	/**
	 * A failed query should not prevent a later lookup from finding the same record.
	 *
	 * @ticket 57483
	 * @covers WP_Site::get_instance
	 * @covers WP_Network::get_instance
	 * @dataProvider data_failed_lookups
	 *
	 * @param string $class        Class whose lookup should be tested.
	 * @param string $cache_group  Cache group used by the lookup.
	 * @param string $replacement  SQL to run instead of the real lookup.
	 * @param bool   $has_db_error Whether the replacement sets wpdb::last_error.
	 */
	public function test_failed_lookup_is_not_cached( $class, $cache_group, $replacement, $has_db_error ): void {
		global $wpdb;

		if ( WP_Site::class === $class ) {
			$id    = get_current_blog_id();
			$query = $wpdb->prepare( "SELECT * FROM {$wpdb->blogs} WHERE blog_id = %d LIMIT 1", $id );
		} else {
			$id    = get_current_network_id();
			$query = $wpdb->prepare( "SELECT * FROM {$wpdb->site} WHERE id = %d LIMIT 1", $id );
		}

		wp_cache_delete( $id, $cache_group );
		$wpdb->flush();

		$fail_lookup = static function ( $sql ) use ( $query, $replacement ) {
			return $query === $sql ? $replacement : $sql;
		};
		$suppressed  = $wpdb->suppress_errors( true );
		add_filter( 'query', $fail_lookup );

		try {
			$result       = $class::get_instance( $id );
			$had_db_error = ! empty( $wpdb->last_error );
			$cached       = wp_cache_get( $id, $cache_group );
		} finally {
			remove_filter( 'query', $fail_lookup );
			$wpdb->suppress_errors( $suppressed );
			$wpdb->flush();
		}

		// Do not clear the object cache before retrying.
		$recovered = $class::get_instance( $id );

		$this->assertFalse( $result, 'A failed lookup should return false.' );
		$this->assertSame( $has_db_error, $had_db_error, 'The intended failure path was not exercised.' );
		$this->assertFalse( $cached, 'A failed lookup should not prime the cache.' );
		$this->assertInstanceOf( $class, $recovered, 'The lookup should recover without clearing the cache.' );
	}

	/**
	 * Data provider for failed lookups, with and without a database error message.
	 *
	 * @return array[]
	 */
	public static function data_failed_lookups(): array {
		return array(
			'site with a database error'        => array( WP_Site::class, 'sites', 'SELECT nonexistent_wp_test_column', true ),
			'site without a database error'     => array( WP_Site::class, 'sites', '', false ),
			'network with a database error'     => array( WP_Network::class, 'networks', 'SELECT nonexistent_wp_test_column', true ),
			'network without a database error'  => array( WP_Network::class, 'networks', '', false ),
		);
	}
}
