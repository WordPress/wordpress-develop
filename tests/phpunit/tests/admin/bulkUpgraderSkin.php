<?php

/**
 * Tests for Bulk_Upgrader_Skin.
 *
 * @group admin
 * @group upgrade
 */
class Tests_Admin_BulkUpgraderSkin extends WP_UnitTestCase {

	/**
	 * Loads the upgrader classes.
	 */
	public static function wpSetUpBeforeClass() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}

	/**
	 * Tests that the footer reports completion when no update failed.
	 *
	 * @ticket 16817
	 *
	 * @covers Bulk_Upgrader_Skin::bulk_footer
	 * @covers Bulk_Upgrader_Skin::after
	 *
	 * @dataProvider data_successful_results
	 *
	 * @param bool|string $result The result of the update.
	 */
	public function test_bulk_footer_should_report_completion_when_no_update_failed( $result ) {
		$skin = $this->get_skin();

		$this->run_item( $skin, $result );

		$this->assertSame( "<p>All updates have been completed.</p>\n", get_echo( array( $skin, 'bulk_footer' ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_successful_results() {
		return array(
			'updated'    => array( true ),
			'up to date' => array( 'up_to_date' ),
		);
	}

	/**
	 * Tests that the footer reports a failed update instead of completion.
	 *
	 * @ticket 16817
	 *
	 * @covers Bulk_Upgrader_Skin::bulk_footer
	 * @covers Bulk_Upgrader_Skin::after
	 *
	 * @dataProvider data_failed_updates
	 *
	 * @param bool|WP_Error|null $result The result of the update.
	 * @param WP_Error|null      $error  The error reported to the skin, if any.
	 */
	public function test_bulk_footer_should_report_failed_update( $result, $error ) {
		$skin = $this->get_skin();

		$this->run_item( $skin, $result, $error );

		$this->assertSame( "<p>1 update failed.</p>\n", get_echo( array( $skin, 'bulk_footer' ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_failed_updates() {
		return array(
			'install error'        => array(
				new WP_Error( 'remove_old_failed', 'Could not remove the old plugin.' ),
				new WP_Error( 'remove_old_failed', 'Could not remove the old plugin.' ),
			),
			'error before install' => array(
				null,
				new WP_Error( 'fs_unavailable', 'Could not access filesystem.' ),
			),
			'no result'            => array( false, null ),
		);
	}

	/**
	 * Tests that every failed update is counted, even with successful updates in between.
	 *
	 * @ticket 16817
	 *
	 * @covers Bulk_Upgrader_Skin::bulk_footer
	 * @covers Bulk_Upgrader_Skin::after
	 */
	public function test_bulk_footer_should_count_every_failed_update() {
		$skin  = $this->get_skin();
		$error = new WP_Error( 'remove_old_failed', 'Could not remove the old plugin.' );

		$this->run_item( $skin, $error, $error );
		$this->run_item( $skin, true );
		$this->run_item( $skin, $error, $error );

		$this->assertSame( "<p>2 updates failed.</p>\n", get_echo( array( $skin, 'bulk_footer' ) ) );
	}

	/**
	 * Creates a skin whose output flushing is disabled.
	 *
	 * @return Bulk_Upgrader_Skin Skin with an upgrader attached.
	 */
	private function get_skin() {
		$skin = $this->getMockBuilder( 'Bulk_Upgrader_Skin' )
			->onlyMethods( array( 'flush_output' ) )
			->getMock();

		$upgrader = new WP_Upgrader( $skin );
		$skin->set_upgrader( $upgrader );

		return $skin;
	}

	/**
	 * Runs the skin through the end of a single bulk update item.
	 *
	 * @param Bulk_Upgrader_Skin $skin   Skin to drive.
	 * @param mixed              $result Result to set, or null to set none.
	 * @param WP_Error|null      $error  Error to report, or null for none.
	 */
	private function run_item( $skin, $result, $error = null ) {
		ob_start();

		if ( null !== $result ) {
			$skin->set_result( $result );
		}

		if ( null !== $error ) {
			$skin->error( $error );
		}

		$skin->after();

		ob_end_clean();
	}
}
