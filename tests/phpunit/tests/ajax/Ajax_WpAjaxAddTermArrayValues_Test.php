<?php

/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * @group ajax
 *
 * @covers ::_wp_ajax_add_hierarchical_term
 * @covers ::wp_ajax_add_link_category
 */
class Ajax_WpAjaxAddTermArrayValues_Test extends WP_Ajax_UnitTestCase {

	/**
	 * Tests that an array of new category names is refused rather than causing a fatal error.
	 *
	 * @ticket 67221
	 */
	public function test_add_category_refuses_array_names() {
		$this->_setRole( 'administrator' );
		add_action( 'wp_ajax_add-category', '_wp_ajax_add_hierarchical_term' );

		$_POST['action']                   = 'add-category';
		$_POST['_ajax_nonce-add-category'] = wp_create_nonce( 'add-category' );
		$_POST['newcategory']              = array( 'Apples' );

		$this->expectException( 'WPAjaxDieStopException' );
		$this->expectExceptionMessage( '-1' );
		$this->_handleAjax( 'add-category' );
	}

	/**
	 * Tests that an array of new link category names is refused rather than causing a fatal error.
	 *
	 * @ticket 67221
	 */
	public function test_add_link_category_refuses_array_names() {
		$this->_setRole( 'administrator' );

		// The Links screens, and with them the capability, are off by default.
		update_option( 'link_manager_enabled', 1 );

		$_POST['_ajax_nonce'] = wp_create_nonce( 'add-link-category' );
		$_POST['newcat']      = array( 'Friends' );

		$this->expectException( 'WPAjaxDieStopException' );
		$this->expectExceptionMessage( '-1' );
		$this->_handleAjax( 'add-link-category' );
	}
}
