<?php

/**
 * Tests for the `wp_copy_parent_attachment_properties()` function.
 *
 * @group media
 * @covers ::wp_copy_parent_attachment_properties
 */
class Media_WpCopyParentAttachmentProperties_Test extends WP_UnitTestCase {

	public function tear_down() {
		$this->remove_added_uploads();

		parent::tear_down();
	}

	public function test_wp_copy_parent_attachment_properties() {
		$attachment = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$parent_url = get_post( $attachment )->guid;
		// Add alternative text.
		update_post_meta( $attachment, '_wp_attachment_image_alt', 'Alt text' );
		// Add image description.
		wp_update_post(
			array(
				'ID'           => $attachment,
				'post_excerpt' => 'Image description',
			)
		);
		$file = wp_crop_image(
			DIR_TESTDATA . '/images/canola.jpg',
			0,
			0,
			100,
			100,
			100,
			100
		);

		$object  = wp_copy_parent_attachment_properties( $file, $attachment );
		$cropped = str_replace( wp_basename( $parent_url ), 'cropped-canola.jpg', $parent_url );

		$this->assertSame( 'cropped-canola.jpg', $object['post_title'], 'Attachment title is not identical' );
		$this->assertSame( '', $object['context'], 'Attachment context is not identical' );
		$this->assertSame( 'image/jpeg', $object['post_mime_type'], 'Attachment mime type is not identical' );
		$this->assertSame( $object['post_content'], $cropped, 'Attachment content is not identical' );
		$this->assertSame( $object['guid'], $cropped, 'Attachment GUID is not identical' );
		$this->assertSame( 'Alt text', $object['meta_input']['_wp_attachment_image_alt'], 'Attachment alt text is not identical' );
		$this->assertSame( 'Image description', $object['post_excerpt'], 'Attachment description is not identical' );

		unlink( $file );
	}
}
