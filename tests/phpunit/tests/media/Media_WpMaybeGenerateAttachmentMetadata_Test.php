<?php

/**
 * Tests for the `wp_maybe_generate_attachment_metadata()` function.
 *
 * @group media
 *
 * @covers ::wp_maybe_generate_attachment_metadata
 */
class Media_WpMaybeGenerateAttachmentMetadata_Test extends WP_UnitTestCase {

	public function tear_down() {
		$this->remove_added_uploads();

		parent::tear_down();
	}

	/**
	 * Uploads an image and creates its attachment without generating metadata.
	 *
	 * @return int Attachment ID.
	 */
	private function create_attachment_without_metadata() {
		$upload = wp_upload_bits( 'canola.jpg', null, file_get_contents( DIR_TESTDATA . '/images/canola.jpg' ) );

		return self::factory()->attachment->create_object(
			array(
				'file'           => $upload['file'],
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	/**
	 * Tests that the function returns early for an attachment without an ID.
	 *
	 * @ticket 66960
	 */
	public function test_should_return_early_for_attachment_without_id() {
		$file_filter = new MockAction();
		add_filter( 'get_attached_file', array( $file_filter, 'filter' ) );

		$this->assertNull( wp_maybe_generate_attachment_metadata( (object) array( 'ID' => 0 ) ) );
		$this->assertSame( 0, $file_filter->get_call_count(), 'The function should return before looking up the file.' );
	}

	/**
	 * Tests that missing metadata is generated under a lock that is removed afterwards.
	 *
	 * @ticket 66960
	 */
	public function test_should_generate_missing_metadata() {
		$attachment_id = $this->create_attachment_without_metadata();
		$lock          = 'wp_generating_att_' . $attachment_id;
		$early_lock    = null;

		$this->assertFalse( wp_get_attachment_metadata( $attachment_id ), 'The metadata should be missing before the call.' );

		// Fires in wp_create_image_subsizes() before any sub-size is created.
		add_filter(
			'big_image_size_threshold',
			static function ( $threshold ) use ( $lock, &$early_lock ) {
				$early_lock = get_transient( $lock );
				return $threshold;
			}
		);

		add_filter(
			'wp_generate_attachment_metadata',
			static function ( $metadata ) {
				$metadata['test_marker'] = 'generated';
				return $metadata;
			}
		);

		wp_maybe_generate_attachment_metadata( get_post( $attachment_id ) );

		$metadata = wp_get_attachment_metadata( $attachment_id );

		$this->assertSame( get_attached_file( $attachment_id ), $early_lock, 'The lock should be set before the image is resized.' );
		$this->assertFalse( get_transient( $lock ), 'The lock should be removed after generating.' );
		$this->assertIsArray( $metadata, 'The metadata should have been generated.' );
		$this->assertSame( 'generated', $metadata['test_marker'] ?? null, 'The final generated metadata should be saved.' );
		$this->assertSame( 640, $metadata['width'], 'The generated width does not match the image.' );
		$this->assertSame( 480, $metadata['height'], 'The generated height does not match the image.' );
		$this->assertSame( get_post_meta( $attachment_id, '_wp_attached_file', true ), $metadata['file'], 'The generated file path does not match.' );
	}

	/**
	 * Tests that existing metadata is not regenerated.
	 *
	 * @ticket 66960
	 */
	public function test_should_not_regenerate_existing_metadata() {
		$attachment_id = $this->create_attachment_without_metadata();
		$metadata      = array(
			'width'  => 1,
			'height' => 1,
			'file'   => 'custom.jpg',
		);
		wp_update_attachment_metadata( $attachment_id, $metadata );

		$filter = new MockAction();
		add_filter( 'wp_generate_attachment_metadata', array( $filter, 'filter' ) );

		wp_maybe_generate_attachment_metadata( get_post( $attachment_id ) );

		$this->assertSame( 0, $filter->get_call_count(), 'Metadata should not be generated.' );
		$this->assertSame( $metadata, wp_get_attachment_metadata( $attachment_id ), 'The existing metadata should not change.' );
	}

	/**
	 * Tests that nothing is generated when the attached file does not exist.
	 *
	 * @ticket 66960
	 */
	public function test_should_not_generate_metadata_when_file_is_missing() {
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'missing/does-not-exist.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);

		$filter = new MockAction();
		add_filter( 'wp_generate_attachment_metadata', array( $filter, 'filter' ) );

		wp_maybe_generate_attachment_metadata( get_post( $attachment_id ) );

		$this->assertSame( 0, $filter->get_call_count(), 'Metadata should not be generated.' );
		$this->assertFalse( metadata_exists( 'post', $attachment_id, '_wp_attachment_metadata' ), 'No metadata entry should be stored.' );
	}

	/**
	 * Tests that nothing is generated when the metadata meta key exists but is empty.
	 *
	 * @ticket 66960
	 */
	public function test_should_not_generate_metadata_when_meta_key_exists_but_is_empty() {
		$attachment_id = $this->create_attachment_without_metadata();
		add_post_meta( $attachment_id, '_wp_attachment_metadata', '' );

		$filter = new MockAction();
		add_filter( 'wp_generate_attachment_metadata', array( $filter, 'filter' ) );

		wp_maybe_generate_attachment_metadata( get_post( $attachment_id ) );

		$this->assertSame( 0, $filter->get_call_count(), 'Metadata should not be generated.' );
		$this->assertSame( array( '' ), get_post_meta( $attachment_id, '_wp_attachment_metadata', false ), 'The empty metadata entry should be kept as is.' );
	}

	/**
	 * Tests that nothing is generated while another request holds the lock.
	 *
	 * @ticket 66960
	 */
	public function test_should_not_generate_metadata_while_locked() {
		$attachment_id = $this->create_attachment_without_metadata();
		$lock          = 'wp_generating_att_' . $attachment_id;
		set_transient( $lock, 'locked' );

		$filter = new MockAction();
		add_filter( 'wp_generate_attachment_metadata', array( $filter, 'filter' ) );

		wp_maybe_generate_attachment_metadata( get_post( $attachment_id ) );

		$this->assertSame( 0, $filter->get_call_count(), 'Metadata should not be generated.' );
		$this->assertFalse( metadata_exists( 'post', $attachment_id, '_wp_attachment_metadata' ), 'No metadata entry should be stored.' );
		$this->assertSame( 'locked', get_transient( $lock ), 'The existing lock should not be removed.' );
	}
}
