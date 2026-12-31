<?php

/**
 * Tests for wp_upgrade() cache flush handling.
 *
 * @group admin
 * @group upgrade
 * @group cache
 *
 * @covers ::wp_upgrade
 */
class Tests_Admin_WpUpgrade extends WP_UnitTestCase {

	/**
	 * Ensure the upgrade helper file is loaded.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}

	/**
	 * Reset `$wp_current_db_version` after each test.
	 */
	public function tear_down() {
		unset( $GLOBALS['wp_current_db_version'] );
		parent::tear_down();
	}

	/**
	 * @ticket 60053
	 */
	public function test_wp_upgrade_flushes_cache_by_default_with_before_and_after_contexts() {
		$contexts = array();

		add_filter(
			'wp_upgrade_should_flush_cache',
			static function ( $should_flush, $context, $new_version, $old_version ) use ( &$contexts ) {
				$contexts[] = array(
					'should_flush' => $should_flush,
					'context'      => $context,
					'new_version'  => $new_version,
					'old_version'  => $old_version,
				);
				return $should_flush;
			},
			10,
			4
		);

		global $wp_db_version;
		$old_version = (int) $wp_db_version - 1;
		update_option( 'db_version', $old_version );
		wp_cache_set( 'ticket_60053_sentinel', 'present', 'default' );

		wp_upgrade();

		$this->assertFalse( wp_cache_get( 'ticket_60053_sentinel', 'default' ), 'Cache should be flushed by default during wp_upgrade().' );
		$this->assertSame(
			array( 'before', 'after' ),
			wp_list_pluck( $contexts, 'context' ),
			'Filter should run for both before and after contexts.'
		);
		$this->assertSame(
			array( true, true ),
			wp_list_pluck( $contexts, 'should_flush' ),
			'Default filter value should be true for both contexts.'
		);
		$this->assertSame( $wp_db_version, $contexts[0]['new_version'], 'New DB version should be passed to the filter.' );
		$this->assertSame( $old_version, $contexts[0]['old_version'], 'Old DB version should be passed to the filter.' );
	}

	/**
	 * @ticket 60053
	 */
	public function test_wp_upgrade_skips_cache_flush_when_filtered_false() {
		add_filter( 'wp_upgrade_should_flush_cache', '__return_false' );

		global $wp_db_version;
		update_option( 'db_version', (int) $wp_db_version - 1 );
		wp_cache_set( 'ticket_60053_sentinel', 'still-here', 'default' );

		wp_upgrade();

		$this->assertSame(
			'still-here',
			wp_cache_get( 'ticket_60053_sentinel', 'default' ),
			'Cache should not be flushed when wp_upgrade_should_flush_cache returns false.'
		);
	}
}
