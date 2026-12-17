<?php
/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Tests for `wp_ajax_save_attachment()` and `wp_ajax_save_attachment_compat()`.
 *
 * @group ajax
 * @group media
 *
 * @covers ::wp_ajax_save_attachment
 * @covers ::wp_ajax_save_attachment_compat
 */
class Ajax_WpAjaxSaveAttachment_Test extends WP_Ajax_UnitTestCase {

	/**
	 * Registers the attachment save Ajax actions for testing.
	 */
	public function set_up() {
		parent::set_up();
		add_action( 'wp_ajax_save-attachment', 'wp_ajax_save_attachment' );
		add_action( 'wp_ajax_save-attachment-compat', 'wp_ajax_save_attachment_compat' );
	}

	/**
	 * Tests that `wp_ajax_save_attachment()` preserves backslashes in unedited attachment fields.
	 *
	 * @ticket 67105
	 */
	public function test_save_attachment_preserves_backslashes_in_unedited_fields() {
		$this->_setRole( 'administrator' );

		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'         => 'test.jpg',
				'post_title'   => wp_slash( 'C:\\temp\\title' ),
				'post_excerpt' => wp_slash( 'C:\\temp\\caption' ),
				'post_content' => wp_slash( 'C:\\temp\\description' ),
				'post_status'  => 'inherit',
			)
		);

		$_POST['id']      = $attachment_id;
		$_POST['nonce']   = wp_create_nonce( 'update-post_' . $attachment_id );
		$_POST['changes'] = array(
			'alt' => 'Updated alt text',
		);
		$_REQUEST         = $_POST;

		try {
			$this->_handleAjax( 'save-attachment' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );
		$this->assertTrue( $response['success'] );

		$updated = get_post( $attachment_id );
		$this->assertSame( 'C:\\temp\\title', $updated->post_title );
		$this->assertSame( 'C:\\temp\\caption', $updated->post_excerpt );
		$this->assertSame( 'C:\\temp\\description', $updated->post_content );
		$this->assertSame( 'Updated alt text', get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * Tests that `wp_ajax_save_attachment()` preserves backslashes in both edited and unedited fields.
	 *
	 * @ticket 67105
	 */
	public function test_save_attachment_preserves_backslashes_when_editing_title() {
		$this->_setRole( 'administrator' );

		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'         => 'test.jpg',
				'post_title'   => wp_slash( 'C:\\temp\\old' ),
				'post_excerpt' => wp_slash( 'C:\\temp\\caption' ),
				'post_content' => wp_slash( 'C:\\temp\\description' ),
				'post_status'  => 'inherit',
			)
		);

		$_POST['id']      = $attachment_id;
		$_POST['nonce']   = wp_create_nonce( 'update-post_' . $attachment_id );
		$_POST['changes'] = array(
			'title' => wp_slash( 'D:\\new\\title' ),
		);
		$_REQUEST         = $_POST;

		try {
			$this->_handleAjax( 'save-attachment' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );
		$this->assertTrue( $response['success'] );

		$updated = get_post( $attachment_id );
		$this->assertSame( 'D:\\new\\title', $updated->post_title );
		$this->assertSame( 'C:\\temp\\caption', $updated->post_excerpt );
		$this->assertSame( 'C:\\temp\\description', $updated->post_content );
	}

	/**
	 * Tests that `wp_ajax_save_attachment_compat()` preserves backslashes in unedited attachment fields.
	 *
	 * @ticket 67105
	 */
	public function test_save_attachment_compat_preserves_backslashes_in_unedited_fields() {
		$this->_setRole( 'administrator' );

		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'         => 'test.jpg',
				'post_title'   => wp_slash( 'C:\\temp\\title' ),
				'post_excerpt' => wp_slash( 'C:\\temp\\caption' ),
				'post_content' => wp_slash( 'C:\\temp\\description' ),
				'post_status'  => 'inherit',
			)
		);

		$_POST['id']          = $attachment_id;
		$_POST['nonce']       = wp_create_nonce( 'update-post_' . $attachment_id );
		$_POST['attachments'] = array(
			$attachment_id => array(
				'custom_field' => 'value',
			),
		);
		$_REQUEST             = $_POST;

		try {
			$this->_handleAjax( 'save-attachment-compat' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );
		$this->assertTrue( $response['success'] );

		$updated = get_post( $attachment_id );
		$this->assertSame( 'C:\\temp\\title', $updated->post_title );
		$this->assertSame( 'C:\\temp\\caption', $updated->post_excerpt );
		$this->assertSame( 'C:\\temp\\description', $updated->post_content );
	}
}
