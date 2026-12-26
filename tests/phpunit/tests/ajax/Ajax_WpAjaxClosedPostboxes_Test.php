<?php

/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * @group ajax
 *
 * @covers ::wp_ajax_closed_postboxes
 */
class Ajax_WpAjaxClosedPostboxes_Test extends WP_Ajax_UnitTestCase {

	/**
	 * Tests that the closed and hidden boxes are accepted as arrays.
	 *
	 * @ticket 67221
	 */
	public function test_array_values_are_saved() {
		$this->_setRole( 'administrator' );

		$_POST['closedpostboxesnonce'] = wp_create_nonce( 'closedpostboxes' );
		$_POST['closed']               = array( 'submitdiv', 'postexcerpt' );
		$_POST['hidden']               = array( 'slugdiv' );
		$_POST['page']                 = 'post';

		try {
			$this->_handleAjax( 'closed-postboxes' );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}

		$user_id = get_current_user_id();
		$this->assertSame( array( 'submitdiv', 'postexcerpt' ), get_user_meta( $user_id, 'closedpostboxes_post', true ), 'The closed boxes should be saved.' );
		$this->assertSame( array( 'slugdiv' ), get_user_meta( $user_id, 'metaboxhidden_post', true ), 'The hidden boxes should be saved.' );
	}

	/**
	 * Tests that comma separated strings are still split.
	 *
	 * @ticket 67221
	 */
	public function test_string_values_are_split() {
		$this->_setRole( 'administrator' );

		$_POST['closedpostboxesnonce'] = wp_create_nonce( 'closedpostboxes' );
		$_POST['closed']               = 'submitdiv,postexcerpt';
		$_POST['page']                 = 'post';

		try {
			$this->_handleAjax( 'closed-postboxes' );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}

		$this->assertSame( array( 'submitdiv', 'postexcerpt' ), get_user_meta( get_current_user_id(), 'closedpostboxes_post', true ) );
	}
}
