<?php

/**
 * @group admin
 * @ticket 51407
 */
class Admin_DeleteConfirmation_Test extends WP_UnitTestCase {
	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Checks the opt-in on the delete link independently of other row actions.
	 *
	 * @param string      $html    Rendered actions or meta box.
	 * @param string|null $message An empty string selects the default warning. Null opts out.
	 */
	private function assert_confirmation( $html, $message ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'submitdelete' ) ) );
		$this->assertNull( $tags->get_attribute( 'onclick' ) );
		$this->assertSame( $message, $tags->get_attribute( 'data-confirm-delete' ) );
	}

	/**
	 * @covers WP_Links_List_Table::handle_row_actions
	 * @covers ::link_submit_meta_box
	 */
	public function test_link_name_round_trips_as_text() {
		update_option( 'link_manager_enabled', 1 );
		$name    = 'Café "North" & O\'Brien \\ 東京';
		$link    = self::factory()->bookmark->create_and_get( array( 'link_name' => wp_slash( $name ) ) );
		$table   = _get_list_table( 'WP_Links_List_Table', array( 'screen' => 'link-manager' ) );
		$actions = new ReflectionMethod( $table, 'handle_row_actions' );
		if ( PHP_VERSION_ID < 80100 ) {
			$actions->setAccessible( true );
		}
		$message = "You are about to delete this link '$name'\n  'Cancel' to stop, 'OK' to delete.";
		$this->assert_confirmation( $actions->invoke( $table, $link, 'name', 'name' ), $message );

		$_GET['action'] = 'edit';
		$this->assert_confirmation( get_echo( 'link_submit_meta_box', array( $link ) ), $message );
	}

	/**
	 * @covers WP_Media_List_Table::_get_row_actions
	 * @covers ::attachment_submit_meta_box
	 */
	public function test_media_uses_default_warning_only_outside_trash() {
		$post    = self::factory()->attachment->create_and_get( array( 'post_mime_type' => 'image/jpeg' ) );
		$table   = _get_list_table( 'WP_Media_List_Table', array( 'screen' => 'upload' ) );
		$actions = new ReflectionMethod( $table, '_get_row_actions' );
		$trash   = new ReflectionProperty( $table, 'is_trash' );
		if ( PHP_VERSION_ID < 80100 ) {
			$actions->setAccessible( true );
			$trash->setAccessible( true );
		}

		$trash->setValue( $table, false );
		$row = $actions->invoke( $table, $post, 'Attachment' );
		$this->assert_confirmation( $row['delete'] ?? $row['trash'], MEDIA_TRASH ? null : '' );

		// The attachment_submitbox_metadata() callback uses the global post.
		$GLOBALS['post'] = $post;
		$this->assert_confirmation( get_echo( 'attachment_submit_meta_box', array( $post ) ), MEDIA_TRASH ? null : '' );

		$trash->setValue( $table, true );
		$row = $actions->invoke( $table, $post, 'Attachment' );
		$this->assert_confirmation( $row['delete'], null );
	}

	/**
	 * @group ms-excluded
	 * @covers WP_Themes_List_Table::display_rows
	 */
	public function test_theme_confirmation_includes_the_theme_name() {
		// Render the delete action without the optional Customizer preview.
		wp_get_current_user()->add_cap( 'edit_theme_options', false );
		$theme        = wp_get_theme();
		$table        = _get_list_table( 'WP_Themes_List_Table', array( 'screen' => 'themes' ) );
		$table->items = array( $theme );
		$this->assert_confirmation(
			get_echo( array( $table, 'display_rows' ) ),
			sprintf(
				"You are about to delete this theme '%s'\n  'Cancel' to stop, 'OK' to delete.",
				$theme->display( 'Name' )
			)
		);
	}
}
