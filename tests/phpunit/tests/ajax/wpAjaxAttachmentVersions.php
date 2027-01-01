<?php
/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Tests the Ajax handlers behind image versions in the Media Library grid.
 *
 * @group ajax
 * @group media
 */
class Tests_Ajax_wpAjaxAttachmentVersions extends WP_Ajax_UnitTestCase {

	private int $original_id;

	private int $edit_id;

	public function set_up(): void {
		parent::set_up();
		$this->_setRole( 'administrator' );

		add_action( 'wp_ajax_query-attachments', 'wp_ajax_query_attachments', 1 );
		add_action( 'wp_ajax_set-current-attachment-version', 'wp_ajax_set_current_attachment_version', 1 );

		$this->original_id = self::factory()->attachment->create_and_get( array( 'post_mime_type' => 'image/jpeg' ) )->ID;
		$this->edit_id     = self::factory()->attachment->create_and_get( array( 'post_mime_type' => 'image/jpeg' ) )->ID;
		wp_update_attachment_metadata( $this->edit_id, array( 'parent_image' => array( 'attachment_id' => $this->original_id ) ) );
		update_post_meta( $this->edit_id, '_wp_attachment_edit_root_id', $this->original_id );
	}

	/**
	 * Runs an Ajax action and returns the decoded response.
	 *
	 * @return array<string, mixed>
	 */
	private function request( string $action ): array {
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		/** @var array<string, mixed> $response */
		$response = json_decode( $this->_last_response, true );

		return $response;
	}

	/**
	 * @covers ::wp_ajax_query_attachments
	 */
	public function test_grid_lists_only_the_current_version(): void {
		$_POST['query'] = array( 'group_versions' => '1' );

		$response = $this->request( 'query-attachments' );

		$this->assertSame( array( $this->edit_id ), wp_list_pluck( (array) $response['data'], 'id' ) );
	}

	/**
	 * @covers ::wp_ajax_query_attachments
	 */
	public function test_media_modals_list_every_version(): void {
		$response = $this->request( 'query-attachments' );

		$this->assertCount( 2, (array) $response['data'] );
	}

	/**
	 * @covers ::wp_ajax_set_current_attachment_version
	 */
	public function test_sets_the_current_version(): void {
		$_POST['id']    = $this->original_id;
		$_POST['nonce'] = wp_create_nonce( 'update-post_' . $this->original_id );

		$response = $this->request( 'set-current-attachment-version' );

		$this->assertTrue( $response['success'] );
		$this->assertSame( array( true, false ), wp_list_pluck( (array) $response['data'], 'isCurrent' ) );
		$this->assertSame( $this->original_id, wp_get_current_attachment_version_id( $this->edit_id ) );
	}

	/**
	 * @covers ::wp_ajax_set_current_attachment_version
	 */
	public function test_setting_the_current_version_requires_permission(): void {
		$this->_setRole( 'author' );
		$_POST['id']    = $this->original_id;
		$_POST['nonce'] = wp_create_nonce( 'update-post_' . $this->original_id );

		$response = $this->request( 'set-current-attachment-version' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( $this->edit_id, wp_get_current_attachment_version_id( $this->edit_id ) );
	}
}
