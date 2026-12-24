<?php

/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * @group ajax
 *
 * @covers ::wp_ajax_hidden_columns
 */
class Ajax_WpAjaxHiddenColumns_Test extends WP_Ajax_UnitTestCase {

	/**
	 * Tests that the hidden columns are accepted as an array.
	 *
	 * @ticket 67221
	 */
	public function test_array_value_is_saved() {
		$this->_setRole( 'administrator' );

		$_POST['screenoptionnonce'] = wp_create_nonce( 'screen-options-nonce' );
		$_POST['hidden']            = array( 'author', 'tags' );
		$_POST['page']              = 'edit-post';

		try {
			$this->_handleAjax( 'hidden-columns' );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}

		$this->assertSame( array( 'author', 'tags' ), get_user_meta( get_current_user_id(), 'manageedit-postcolumnshidden', true ) );
	}
}
