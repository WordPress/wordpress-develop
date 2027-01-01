<?php
/**
 * Tests for listing an image and its edited copies as one item in the Media Library.
 *
 * @group media
 *
 * @covers ::wp_get_attachment_version_ids
 * @covers ::wp_get_current_attachment_version_id
 * @covers ::wp_set_current_attachment_version
 * @covers ::wp_prepare_attachment_versions_for_js
 * @covers ::_wp_get_superseded_attachment_ids
 * @covers ::_wp_delete_edit_root_attachment_id
 */
class Media_AttachmentVersions_Test extends WP_UnitTestCase {

	protected static int $admin_id;

	protected static int $author_id;

	/**
	 * The uploaded image.
	 */
	private int $original_id;

	/**
	 * The images edited from it, oldest first.
	 *
	 * @var int[]
	 */
	private array $edit_ids;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$admin_id  = $factory->user->create_and_get( array( 'role' => 'administrator' ) )->ID;
		self::$author_id = $factory->user->create_and_get( array( 'role' => 'author' ) )->ID;
	}

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::$admin_id );

		$this->original_id = $this->make_image( 'photo.jpg' );
		$this->edit_ids    = array(
			$this->make_image( 'photo-edited.jpg', $this->original_id ),
			$this->make_image( 'photo-edited-1.jpg', $this->original_id ),
		);
	}

	private function make_image( string $file, int $edit_root_id = 0 ): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_title'     => $file,
				'post_mime_type' => 'image/jpeg',
				'post_author'    => self::$admin_id,
			)
		);
		$this->assertIsInt( $id );

		$metadata = array(
			'width'  => 100,
			'height' => 50,
			'file'   => $file,
		);

		if ( $edit_root_id ) {
			$metadata['parent_image'] = array( 'attachment_id' => $edit_root_id );
			update_post_meta( $id, '_wp_attachment_edit_root_id', $edit_root_id );
		}

		wp_update_attachment_metadata( $id, $metadata );

		return $id;
	}

	/**
	 * Gets the images a Media Library query leaves out.
	 *
	 * @param array<string, mixed> $query_vars Query variables.
	 * @return int[] Attachment IDs, in ascending order.
	 */
	private function get_superseded_ids( array $query_vars = array() ): array {
		$ids = _wp_get_superseded_attachment_ids(
			array_merge(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'inherit,private',
				),
				$query_vars
			)
		);
		sort( $ids );

		return $ids;
	}

	public function test_newest_version_is_current_by_default(): void {
		$this->make_image( 'other.jpg' );

		$this->assertSame( $this->edit_ids[1], wp_get_current_attachment_version_id( $this->original_id ) );
		$this->assertSame( array( $this->original_id, $this->edit_ids[0] ), $this->get_superseded_ids() );
	}

	public function test_chosen_version_is_current(): void {
		$this->assertTrue( wp_set_current_attachment_version( $this->original_id ) );

		$this->assertSame( $this->original_id, wp_get_current_attachment_version_id( $this->edit_ids[0] ) );
		$this->assertSame( $this->edit_ids, $this->get_superseded_ids() );
	}

	public function test_unedited_image_has_no_versions(): void {
		$other_id = $this->make_image( 'other.jpg' );

		$this->assertSame( array(), wp_get_attachment_version_ids( $other_id ) );
		$this->assertSame( $other_id, wp_get_current_attachment_version_id( $other_id ) );
		$this->assertFalse( wp_set_current_attachment_version( $other_id ) );
	}

	/**
	 * Changing the current version must not touch content that uses another one.
	 */
	public function test_posts_keep_the_version_they_use(): void {
		$url = wp_get_attachment_url( $this->edit_ids[1] );
		$this->assertIsString( $url );
		$content = sprintf( '<img src="%s" class="wp-image-%d" alt="" />', $url, $this->edit_ids[1] );
		$post    = self::factory()->post->create_and_get( array( 'post_content' => $content ) );
		$saved   = get_post_field( 'post_content', $post->ID );
		$this->assertStringContainsString( $url, $saved );

		wp_set_current_attachment_version( $this->original_id );

		$this->assertSame( $saved, get_post_field( 'post_content', $post->ID ) );
		$this->assertSame( $url, wp_get_attachment_url( $this->edit_ids[1] ) );
	}

	public function test_query_that_only_matches_an_older_version_still_finds_it(): void {
		wp_update_post(
			array(
				'ID'          => $this->original_id,
				'post_author' => self::$author_id,
			)
		);

		$this->assertSame( array(), $this->get_superseded_ids( array( 'author' => self::$author_id ) ) );
	}

	public function test_file_name_search_filter_is_kept_for_the_library_query(): void {
		add_filter( 'wp_allow_query_attachment_by_filename', '__return_true' );

		$this->get_superseded_ids( array( 's' => 'photo' ) );

		$this->assertNotFalse( has_filter( 'wp_allow_query_attachment_by_filename', '__return_true' ) );
	}

	public function test_trash_and_specific_images_are_not_grouped(): void {
		$this->assertSame( array(), $this->get_superseded_ids( array( 'post_status' => 'trash' ) ) );
		$this->assertSame( array(), $this->get_superseded_ids( array( 'post__in' => $this->edit_ids ) ) );
	}

	public function test_trashed_version_is_left_out(): void {
		wp_update_post(
			array(
				'ID'          => $this->edit_ids[1],
				'post_status' => 'trash',
			)
		);

		$this->assertSame( array( $this->original_id, $this->edit_ids[0] ), wp_get_attachment_version_ids( $this->original_id ) );
		$this->assertSame( $this->edit_ids[0], wp_get_current_attachment_version_id( $this->original_id ) );
	}

	public function test_deleting_the_current_version_falls_back_to_the_newest(): void {
		wp_set_current_attachment_version( $this->edit_ids[0] );
		wp_delete_attachment( $this->edit_ids[0], true );

		$this->assertSame( $this->edit_ids[1], wp_get_current_attachment_version_id( $this->original_id ) );
		$this->assertSame( '', get_post_meta( $this->original_id, '_wp_attachment_current_version_id', true ) );
	}

	public function test_deleting_the_original_keeps_the_edits_together(): void {
		$third_id = $this->make_image( 'photo-edited-2.jpg', $this->original_id );
		wp_set_current_attachment_version( $this->edit_ids[1] );

		wp_delete_attachment( $this->original_id, true );

		$versions = wp_prepare_attachment_versions_for_js( $third_id );

		$this->assertSame( array( 'Edit 1', 'Edit 2', 'Edit 3' ), wp_list_pluck( $versions, 'label' ), 'An edit should not be called the original.' );
		$this->assertSame( array( false, true, false ), wp_list_pluck( $versions, 'isCurrent' ), 'The chosen version should still be current.' );
	}

	public function test_versions_are_labeled_in_order(): void {
		$versions = wp_prepare_attachment_versions_for_js( $this->edit_ids[0] );

		$this->assertSame( array( 'Original', 'Edit 1', 'Edit 2' ), wp_list_pluck( $versions, 'label' ) );
		$this->assertSame( array( false, false, true ), wp_list_pluck( $versions, 'isCurrent' ) );
	}

	public function test_setting_the_current_version_requires_editing_the_original(): void {
		wp_update_post(
			array(
				'ID'          => $this->edit_ids[0],
				'post_author' => self::$author_id,
			)
		);
		wp_set_current_user( self::$author_id );

		$versions = wp_prepare_attachment_versions_for_js( $this->edit_ids[0] );

		$this->assertSame( array( false, false, false ), wp_list_pluck( $versions, 'canSetCurrent' ) );
	}
}
