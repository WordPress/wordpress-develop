<?php

require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

/**
 * Tests for Automatic_Upgrader_Skin.
 *
 * @group admin
 * @group upgrade
 *
 * @covers Automatic_Upgrader_Skin
 */
class Admin_AutomaticUpgraderSkin_Test extends WP_UnitTestCase {

	/**
	 * Output buffer level recorded before each test.
	 *
	 * @var int
	 */
	private $initial_ob_level;

	public function set_up() {
		parent::set_up();
		$this->initial_ob_level = ob_get_level();
	}

	public function tear_down() {
		while ( ob_get_level() > $this->initial_ob_level ) {
			ob_end_clean();
		}
		parent::tear_down();
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 * @covers Automatic_Upgrader_Skin::header
	 * @covers Automatic_Upgrader_Skin::footer
	 */
	public function test_error_between_header_and_footer_does_not_leak_output_buffer() {
		$skin = new Automatic_Upgrader_Skin();

		$skin->header();
		echo 'before-';
		$skin->error( 'First error' );
		$skin->error( 'Second error' );
		echo 'after';
		$skin->footer();

		$this->assertSame( $this->initial_ob_level, ob_get_level(), 'Output buffer level should match initial level.' );
		$this->assertFalse( $skin->done_header, 'done_header should be restored after error().' );
		$this->assertSame(
			array( 'First error', 'Second error', 'before-after' ),
			$skin->get_upgrade_messages()
		);
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 */
	public function test_error_without_header_and_footer_does_not_open_output_buffer() {
		$skin = new Automatic_Upgrader_Skin();

		$skin->error( 'Standalone error' );

		$this->assertSame( $this->initial_ob_level, ob_get_level(), 'Output buffer level should match initial level.' );
		$this->assertFalse( $skin->done_header, 'done_header should remain false.' );
		$this->assertSame( array( 'Standalone error' ), $skin->get_upgrade_messages() );
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 * @covers Automatic_Upgrader_Skin::footer
	 */
	public function test_error_and_footer_without_header_does_not_close_caller_output_buffer() {
		$skin = new Automatic_Upgrader_Skin();

		ob_start();
		echo 'caller-output';
		$skin->error( 'x' );
		$skin->footer();

		$this->assertSame( $this->initial_ob_level + 1, ob_get_level(), 'Caller output buffer should remain open.' );
		$this->assertSame( 'caller-output', ob_get_clean(), 'Caller output buffer contents should be preserved.' );
		$this->assertSame( array( 'x' ), $skin->get_upgrade_messages() );
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::footer
	 */
	public function test_footer_without_header_does_not_close_caller_output_buffer() {
		$skin = new Automatic_Upgrader_Skin();

		ob_start();
		echo 'caller-output';
		$skin->footer();

		$this->assertSame( $this->initial_ob_level + 1, ob_get_level(), 'Caller output buffer should remain open.' );
		$this->assertSame( 'caller-output', ob_get_clean(), 'Caller output buffer contents should be preserved.' );
		$this->assertSame( array(), $skin->get_upgrade_messages() );
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 * @covers Automatic_Upgrader_Skin::header
	 * @covers Automatic_Upgrader_Skin::footer
	 */
	public function test_extra_footer_does_not_close_caller_output_buffer_or_break_reuse() {
		$skin = new Automatic_Upgrader_Skin();

		ob_start();
		echo 'caller-output';

		$skin->header();
		echo 'first';
		$skin->error( 'Some error' );
		$skin->footer();
		$skin->footer();

		$skin->header();
		echo 'second';
		$skin->footer();

		$this->assertSame( $this->initial_ob_level + 1, ob_get_level(), 'Caller output buffer should remain open.' );
		$this->assertSame( 'caller-output', ob_get_clean(), 'Caller output buffer contents should be preserved.' );
		$this->assertSame( array( 'Some error', 'first', 'second' ), $skin->get_upgrade_messages() );
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 */
	public function test_error_with_wp_error_and_string_data() {
		$skin  = new Automatic_Upgrader_Skin();
		$error = new WP_Error( 'download_failed', 'Download failed.', '<b>Forbidden</b>' );

		$skin->error( $error );

		$this->assertSame( $this->initial_ob_level, ob_get_level() );
		$this->assertSame( array( 'Download failed. Forbidden' ), $skin->get_upgrade_messages() );
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 * @covers Automatic_Upgrader_Skin::header
	 * @covers Automatic_Upgrader_Skin::footer
	 */
	public function test_nested_header_and_footer_with_error_stays_balanced() {
		$skin = new Automatic_Upgrader_Skin();

		$skin->header();
		echo 'outer-before-';
		$skin->header();
		echo 'inner';
		$skin->error( 'Inner error' );
		$skin->footer();
		echo 'outer-after';
		$skin->footer();

		$this->assertSame( $this->initial_ob_level, ob_get_level() );
		$this->assertSame(
			array( 'Inner error', 'inner', 'outer-before-outer-after' ),
			$skin->get_upgrade_messages()
		);
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 * @covers WP_Ajax_Upgrader_Skin::error
	 */
	public function test_ajax_upgrader_skin_error_does_not_leak_output_buffer() {
		$skin = new WP_Ajax_Upgrader_Skin();

		$skin->header();
		echo 'stray output';
		$skin->error( 'Failed for %s', 'example' );
		$skin->error( new WP_Error( 'copy_failed', 'Could not copy file.', '<em>readme.txt</em>' ) );
		$skin->footer();

		$skin->error( 'After footer' );

		$this->assertSame( $this->initial_ob_level, ob_get_level() );
		$this->assertSame(
			'Failed for example, Could not copy file. readme.txt, After footer',
			$skin->get_error_messages()
		);
		$this->assertContains( 'stray output', $skin->get_upgrade_messages() );
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 */
	public function test_error_restores_done_header_when_already_true() {
		$skin              = new Automatic_Upgrader_Skin();
		$skin->done_header = true;

		$skin->error( 'Some error' );

		$this->assertSame( $this->initial_ob_level, ob_get_level() );
		$this->assertTrue( $skin->done_header );
	}

	/**
	 * @ticket 67120
	 *
	 * @covers Automatic_Upgrader_Skin::error
	 * @covers Plugin_Upgrader::upgrade
	 */
	public function test_plugin_upgrader_up_to_date_does_not_leak_output_buffer() {
		set_site_transient(
			'update_plugins',
			(object) array(
				'response' => array(),
			)
		);

		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );

		$result = $upgrader->upgrade( 'nonexistent/nonexistent.php' );

		$this->assertFalse( $result );
		$this->assertSame( $this->initial_ob_level, ob_get_level() );
		$this->assertSame( array( 'The plugin is at the latest version.' ), $skin->get_upgrade_messages() );
	}
}
