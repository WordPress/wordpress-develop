<?php

/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * @group ajax
 *
 * @covers ::wp_ajax_send_link_to_editor
 */
class Ajax_WpAjaxSendLinkToEditor_Test extends WP_Ajax_UnitTestCase {

	/**
	 * Tests that an array link text falls back to the file name rather than causing a fatal error.
	 *
	 * @ticket 67221
	 */
	public function test_array_link_text_falls_back_to_file_name() {
		$this->_setRole( 'administrator' );
		add_action( 'wp_ajax_send-link-to-editor', 'wp_ajax_send_link_to_editor' );
		add_filter( 'pre_oembed_result', '__return_false' );
		add_filter( 'pre_http_request', array( $this, 'block_http_request' ) );

		$_POST['nonce']     = wp_create_nonce( 'media-send-to-editor' );
		$_POST['src']       = 'https://example.org/files/report.pdf';
		$_POST['link_text'] = array( 'Report' );

		try {
			$this->_handleAjax( 'send-link-to-editor' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertTrue( $response['success'], 'The request should succeed.' );
		$this->assertSame( '<a href="https://example.org/files/report.pdf">report.pdf</a>', $response['data'] );
	}

	/**
	 * Blocks outgoing HTTP requests during the test.
	 *
	 * @return WP_Error
	 */
	public function block_http_request() {
		return new WP_Error( 'http_blocked', 'No HTTP requests in this test.' );
	}
}
