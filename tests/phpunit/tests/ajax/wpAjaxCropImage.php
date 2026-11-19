<?php

/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Class for testing ajax crop image functionality.
 *
 * @group ajax
 *
 * @covers ::wp_ajax_crop_image
 */
class Tests_Ajax_WpAjaxCropImage extends WP_Ajax_UnitTestCase {

	/**
	 * @var WP_Post|null
	 */
	private $attachment;

	/**
	 * @var WP_Post|null
	 */
	private $cropped_attachment;

	/**
	 * Attachments created by a test, deleted during tear down.
	 *
	 * @var int[]
	 */
	private $created_attachments = array();

	/**
	 * Stylesheet of the theme that was active when the test started.
	 *
	 * @var string
	 */
	private $original_stylesheet = '';

	/**
	 * Customizer instance that was set when the test started, if any.
	 *
	 * @var WP_Customize_Manager|null
	 */
	private $original_wp_customize;

	public function set_up() {
		parent::set_up();

		// Become an administrator.
		$this->_setRole( 'administrator' );

		$this->original_stylesheet   = get_stylesheet();
		$this->original_wp_customize = isset( $GLOBALS['wp_customize'] ) ? $GLOBALS['wp_customize'] : null;

		// Make sure the crops are scoped to the active theme rather than to a previewed one.
		unset( $GLOBALS['wp_customize'] );
	}

	public function tear_down() {
		if ( $this->attachment instanceof WP_Post ) {
			wp_delete_attachment( $this->attachment->ID, true );
		}

		if ( $this->cropped_attachment instanceof WP_Post ) {
			wp_delete_attachment( $this->cropped_attachment->ID, true );
		}

		foreach ( $this->created_attachments as $created_attachment ) {
			wp_delete_attachment( $created_attachment, true );
		}

		$this->attachment          = null;
		$this->cropped_attachment  = null;
		$this->created_attachments = array();

		if ( get_stylesheet() !== $this->original_stylesheet ) {
			switch_theme( $this->original_stylesheet );
		}

		if ( $this->original_wp_customize instanceof WP_Customize_Manager ) {
			$GLOBALS['wp_customize'] = $this->original_wp_customize;
		}

		$this->original_wp_customize = null;

		parent::tear_down();
	}

	/**
	 * Tests that attachment properties are copied over to the cropped image.
	 *
	 * @ticket 37750
	 */
	public function test_it_copies_metadata_from_original_image() {
		$this->attachment = $this->make_attachment( true );
		$this->prepare_post( $this->attachment );

		// Make the request.
		try {
			$this->_handleAjax( 'crop-image' );
		} catch ( WPAjaxDieContinueException $e ) {
		}

		$response = json_decode( $this->_last_response, true );
		$this->validate_response( $response );

		$this->cropped_attachment = get_post( $response['data']['id'] );
		$this->assertInstanceOf( WP_Post::class, $this->cropped_attachment, 'get_post function must return an instance of WP_Post class' );
		$this->assertNotEmpty( $this->attachment->post_title, 'post_title value must not be empty for testing purposes' );
		$this->assertNotEmpty( $this->cropped_attachment->post_title, 'post_title value must not be empty for testing purposes' );
		$this->assertSame( $this->attachment->post_title, $this->cropped_attachment->post_title, 'post_title value should be copied over to the cropped attachment' );
		$this->assertSame( $this->attachment->post_content, $this->cropped_attachment->post_content, 'post_content value should be copied over to the cropped attachment' );
		$this->assertSame( $this->attachment->post_excerpt, $this->cropped_attachment->post_excerpt, 'post_excerpt value should be copied over to the cropped attachment' );
		$this->assertSame( $this->attachment->_wp_attachment_image_alt, $this->cropped_attachment->_wp_attachment_image_alt, '_wp_attachment_image_alt value should be copied over to the cropped attachment' );
	}

	/**
	 * Tests that post_title gets populated if it wasn't modified.
	 *
	 * @ticket 37750
	 */
	public function test_it_populates_title_if_title_was_not_modified() {

		$this->attachment = $this->make_attachment( true );
		$filename         = $this->get_attachment_filename( $this->attachment );
		$this->attachment = get_post(
			wp_update_post(
				array(
					'ID'         => $this->attachment->ID,
					'post_title' => $filename,
				)
			)
		);

		$this->prepare_post( $this->attachment );

		// Make the request.
		try {
			$this->_handleAjax( 'crop-image' );
		} catch ( WPAjaxDieContinueException $e ) {
		}

		$response = json_decode( $this->_last_response, true );
		$this->validate_response( $response );

		$this->cropped_attachment = get_post( $response['data']['id'] );
		$this->assertInstanceOf( WP_Post::class, $this->cropped_attachment, 'get_post function must return an instance of WP_Post class' );
		$this->assertStringStartsWith( 'cropped-', $this->cropped_attachment->post_title, 'post_title attribute should start with "cropped-" prefix, i.e. it has to be populated' );
	}

	/**
	 * Tests that attachment properties get populated if they are not defined (but specific logic depends on the actual property).
	 *
	 * @ticket 37750
	 */
	public function test_it_doesnt_generate_new_metadata_if_metadata_is_empty() {
		$this->attachment = $this->make_attachment( false );
		$this->prepare_post( $this->attachment );

		// Make the request.
		try {
			$this->_handleAjax( 'crop-image' );
		} catch ( WPAjaxDieContinueException $e ) {
		}

		$response = json_decode( $this->_last_response, true );
		$this->validate_response( $response );

		$this->cropped_attachment = get_post( $response['data']['id'] );
		$this->assertInstanceOf( WP_Post::class, $this->cropped_attachment, 'get_post function must return an instance of WP_Post class' );
		$this->assertEmpty( $this->attachment->post_title, 'post_title value must be empty for testing purposes' );
		$this->assertNotEmpty( $this->cropped_attachment->post_title, 'post_title value must be auto-generated if it\'s empty in the original attachment' );
		$this->assertSame( $this->get_attachment_filename( $this->cropped_attachment ), $this->cropped_attachment->post_title, 'post_title attribute should contain filename of the cropped image' );
		$this->assertStringStartsWith( 'cropped-', $this->cropped_attachment->post_title, 'post_title attribute should start with "cropped-" prefix, i.e. it has to be populated' );
		$this->assertStringStartsWith( 'http', $this->cropped_attachment->post_content, 'post_content value should contain an URL if it\'s empty in the original attachment' );
		$this->assertEmpty( $this->cropped_attachment->post_excerpt, 'post_excerpt value must be empty if it\'s empty in the original attachment' );
		$this->assertEmpty( $this->cropped_attachment->_wp_attachment_image_alt, '_wp_attachment_image_alt value must be empty if it\'s empty in the original attachment' );
	}

	/**
	 * Tests that cropping the same image twice for the same context reuses one attachment.
	 *
	 * @ticket 42487
	 */
	public function test_it_reuses_the_attachment_when_cropping_same_context_twice() {
		$this->attachment = $this->make_attachment( true );

		$first_id  = $this->crop_image( $this->attachment, 'custom_logo' );
		$first_url = wp_get_attachment_url( $first_id );

		$second_id  = $this->crop_image( $this->attachment, 'custom_logo' );
		$second_url = wp_get_attachment_url( $second_id );

		$this->assertSame( $first_id, $second_id, 'Cropping the same image for the same context must return the same attachment ID.' );
		$this->assertSame( 1, $this->count_crops( $this->attachment->ID, 'custom-logo' ), 'Only one attachment must hold a crop for a context and parent.' );
		$this->assertNotSame( $first_url, $second_url, 'The reused attachment must point at the most recently cropped file.' );
	}

	/**
	 * Tests that cropping the same image for different contexts creates separate attachments.
	 *
	 * @ticket 42487
	 */
	public function test_it_creates_a_new_attachment_for_a_different_context() {
		$this->attachment = $this->make_attachment( true );

		$logo_id = $this->crop_image( $this->attachment, 'custom_logo' );

		$background_id = $this->crop_image( $this->attachment, 'custom_background' );

		$this->assertNotSame( $logo_id, $background_id, 'Cropping for a different context must create a new attachment.' );
		$this->assertSame( 1, $this->count_crops( $this->attachment->ID, 'custom-logo' ), 'The attachment for the first context must be left alone.' );
		$this->assertSame( 1, $this->count_crops( $this->attachment->ID, 'custom-background' ), 'The attachment for the second context must be created.' );
	}

	/**
	 * Tests that a crop is not reused for a different theme.
	 *
	 * @ticket 42487
	 */
	public function test_it_does_not_reuse_a_crop_made_for_a_different_theme() {
		$this->attachment = $this->make_attachment( true );

		switch_theme( 'theme1' );
		$theme1_id = $this->crop_image( $this->attachment, 'custom_logo' );
		switch_theme( 'sandbox' );
		$sandbox_id = $this->crop_image( $this->attachment, 'custom_logo' );

		$this->assertNotSame( $theme1_id, $sandbox_id, 'A crop made for one theme must not be reused for another theme.' );
		$this->assertSame( 'theme1', get_post_meta( $theme1_id, '_wp_attachment_context_theme', true ), 'The crop must remember the theme it was made for.' );
		$this->assertSame( 'sandbox', get_post_meta( $sandbox_id, '_wp_attachment_context_theme', true ), 'The crop must remember the theme it was made for.' );

		switch_theme( 'theme1' );
		$reused_id = $this->crop_image( $this->attachment, 'custom_logo' );

		$this->assertSame( $theme1_id, $reused_id, 'Switching back to a theme must reuse the crop made for that theme.' );
	}

	/**
	 * Tests that the contextual crop helpers are only reused when the context matches.
	 *
	 * @ticket 42487
	 */
	public function test_get_contextual_crop_attachment_id_requires_a_matching_context() {
		$this->attachment = $this->make_attachment( true );

		$cropped_id = $this->crop_image( $this->attachment, 'custom_logo' );

		$this->assertSame( $cropped_id, wp_get_contextual_crop_attachment_id( $this->attachment->ID, 'custom-logo' ), 'The crop must be found for the context it was made for.' );
		$this->assertSame( 0, wp_get_contextual_crop_attachment_id( $this->attachment->ID, 'custom-background' ), 'The crop must not be found for another context.' );
		$this->assertSame( 0, wp_get_contextual_crop_attachment_id( 0, 'custom-logo' ), 'No crop can be found without a parent.' );
		$this->assertSame( 0, wp_get_contextual_crop_attachment_id( $this->attachment->ID, '' ), 'No crop can be found without a context.' );
	}

	/**
	 * Tests that a crop can be shared between themes when the context is not theme scoped.
	 *
	 * @ticket 42487
	 */
	public function test_crops_are_not_scoped_to_a_theme_when_the_filter_says_so() {
		$is_theme_scoped = static function () {
			return false;
		};

		add_filter( 'wp_contextual_crop_is_theme_scoped', $is_theme_scoped );

		$this->assertSame( '', wp_get_contextual_crop_theme( 'custom-logo' ), 'A filter returning false must make the crops shareable between themes.' );

		remove_filter( 'wp_contextual_crop_is_theme_scoped', $is_theme_scoped );

		$this->assertSame( get_stylesheet(), wp_get_contextual_crop_theme( 'custom-logo' ), 'Crops for a theme mod must be scoped to the active theme by default.' );
	}

	/**
	 * Crops an image through the crop-image Ajax action.
	 *
	 * @param WP_Post $attachment Attachment to crop.
	 * @param string  $context    Context to send with the request.
	 * @return int Attachment ID returned by the action.
	 */
	private function crop_image( WP_Post $attachment, $context ) {
		$this->prepare_post( $attachment, $context );

		$this->_last_response = '';

		// Make the request.
		try {
			$this->_handleAjax( 'crop-image' );
		} catch ( WPAjaxDieContinueException $e ) {
		}

		$response = json_decode( $this->_last_response, true );
		$this->validate_response( $response );

		$cropped_id = (int) $response['data']['id'];

		if ( ! in_array( $cropped_id, $this->created_attachments, true ) ) {
			$this->created_attachments[] = $cropped_id;
		}

		return $cropped_id;
	}

	/**
	 * Counts the attachments holding a crop for a parent and context.
	 *
	 * @param int    $parent_id Parent attachment ID.
	 * @param string $context   Context to count crops for.
	 * @return int Number of attachments.
	 */
	private function count_crops( $parent_id, $context ) {
		$crops = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_parent'    => $parent_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'   => '_wp_attachment_context',
						'value' => $context,
					),
				),
			)
		);

		return count( $crops );
	}

	/**
	 * Creates an attachment.
	 *
	 * @return WP_Post
	 */
	private function make_attachment( $with_metadata = true ) {
		$uniq_id = uniqid( 'crop-image-ajax-action-test-' );

		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.jpg' );
		$post_data     = array(
			'ID'           => $attachment_id,
			'post_title'   => $with_metadata ? 'Title ' . $uniq_id : '',
			'post_content' => $with_metadata ? 'Description ' . $uniq_id : '',
			'context'      => 'custom-logo',
			'post_excerpt' => $with_metadata ? 'Caption ' . $uniq_id : '',
		);

		// Update the post because create_upload_object() doesn't support these arguments.
		wp_update_post( $post_data );

		if ( $with_metadata ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( 'Alt ' . $uniq_id ) );
		}

		return get_post( $attachment_id );
	}

	/**
	 * @param array $response Response to validate.
	 */
	private function validate_response( $response ) {
		$this->assertArrayHasKey( 'success', $response, 'Response array must contain "success" key.' );
		$this->assertArrayHasKey( 'data', $response, 'Response array must contain "data" key.' );
		$this->assertNotEmpty( $response['data']['id'], 'Response array must contain "ID" value of the post entity.' );
	}

	/**
	 * Prepares $_POST for crop-image ajax action.
	 *
	 * @param WP_Post $attachment
	 * @param string  $context Optional. Context to request a crop for. Default 'custom_logo'.
	 */
	private function prepare_post( WP_Post $attachment, $context = 'custom_logo' ) {
		$_POST = array(
			'wp_customize' => 'on',
			'nonce'        => wp_create_nonce( 'image_editor-' . $attachment->ID ),
			'id'           => $attachment->ID,
			'context'      => $context,
			'cropDetails'  =>
				array(
					'x1'         => '0',
					'y1'         => '0',
					'x2'         => '100',
					'y2'         => '100',
					'width'      => '100',
					'height'     => '100',
					'dst_width'  => '100',
					'dst_height' => '100',
				),
			'action'       => 'crop-image',
		);
	}

	/**
	 * @param WP_Post $attachment
	 * @return string
	 */
	private function get_attachment_filename( WP_Post $attachment ) {
		return wp_basename( wp_get_attachment_url( $attachment->ID ) );
	}
}
