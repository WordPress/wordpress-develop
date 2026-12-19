<?php
/**
 * Unit tests covering post mime types.
 *
 * @ticket 59195
 *
 * @group post
 *
 * @covers ::get_available_post_mime_types
 */

class Post_GetAvailablePostMimeTypes_Test extends WP_UnitTestCase {

	public function tear_down() {
		// Remove all uploads.
		$this->remove_added_uploads();
		remove_filter( 'pre_get_available_post_mime_types', array( $this, 'filter_add_null_to_post_mime_types' ) );
		parent::tear_down();
	}

	public function test_should_return_expected_post_mime_types() {
		// Upload a JPEG image.
		self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.jpg' );

		// Upload a PDF file.
		self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-alpha.pdf' );

		$mime_types = get_available_post_mime_types();

		$this->assertSame( array( 'image/jpeg', 'application/pdf' ), $mime_types, 'The MIME types returned should match the uploaded file MIME types.' );
	}

	public function test_should_remove_null() {
		// Add filter to inject null into the mime types array.
		add_filter( 'pre_get_available_post_mime_types', array( $this, 'filter_add_null_to_post_mime_types' ) );

		$mime_types = get_available_post_mime_types();
		$this->assertEqualsCanonicalizing( array( 'image/jpeg', 'image/png' ), $mime_types );
	}

	/**
	 * Tests that the database is queried once for repeated calls.
	 *
	 * @ticket 66985
	 */
	public function test_should_cache_the_query() {
		self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.jpg' );

		get_available_post_mime_types();

		$num_queries = get_num_queries();
		$mime_types  = get_available_post_mime_types();

		$this->assertSame( $num_queries, get_num_queries(), 'A second call should not query the database.' );
		$this->assertSame( array( 'image/jpeg' ), $mime_types );
	}

	/**
	 * Tests that an empty result is cached too.
	 *
	 * @ticket 66985
	 */
	public function test_should_cache_an_empty_result() {
		$this->assertSame( array(), get_available_post_mime_types() );

		$num_queries = get_num_queries();

		$this->assertSame( array(), get_available_post_mime_types() );
		$this->assertSame( $num_queries, get_num_queries(), 'A second call should not query the database.' );
	}

	/**
	 * Tests that the cached result is not used after an attachment is added or deleted.
	 *
	 * @ticket 66985
	 */
	public function test_should_refresh_after_attachments_change() {
		self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.jpg' );

		$this->assertSame( array( 'image/jpeg' ), get_available_post_mime_types() );

		$pdf_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-alpha.pdf' );

		$this->assertSame( array( 'image/jpeg', 'application/pdf' ), get_available_post_mime_types(), 'A new MIME type should be returned after an upload.' );

		wp_delete_attachment( $pdf_id, true );

		$this->assertSame( array( 'image/jpeg' ), get_available_post_mime_types(), 'A MIME type should not be returned after its last attachment is deleted.' );
	}

	/**
	 * Tests that results are cached separately for each post type.
	 *
	 * @ticket 66985
	 */
	public function test_should_cache_each_post_type_separately() {
		self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.jpg' );

		$this->assertSame( array( 'image/jpeg' ), get_available_post_mime_types( 'attachment' ) );
		$this->assertSame( array(), get_available_post_mime_types( 'post' ) );
	}

	/**
	 * Filter to inject null into the mime types array.
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	public function filter_add_null_to_post_mime_types( $type ) {
		return array( 'image/jpeg', null, 'image/png' );
	}
}
