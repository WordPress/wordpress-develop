<?php
/**
 * Tests for storing and resolving attachment file paths.
 *
 * Simulates Windows-style paths; this does not run on Windows or validate realpath().
 *
 * @group post
 * @group media
 *
 * @covers ::update_attached_file
 * @covers ::get_attached_file
 * @covers ::_wp_relative_upload_path
 */
class Tests_Post_UpdateAttachedFile extends WP_UnitTestCase {

	/**
	 * Filtered upload base for the simulated path.
	 *
	 * @var string
	 */
	private $upload_basedir;

	public function set_up() {
		parent::set_up();

		$this->upload_basedir = 'C:\\wordpress/wp-content/uploads';
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
	}

	public function tear_down() {
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		parent::tear_down();
	}

	/**
	 * Supplies the simulated upload base.
	 *
	 * @param array $uploads Upload directory data.
	 * @return array
	 */
	public function filter_upload_dir( $uploads ) {
		$uploads['basedir'] = $this->upload_basedir;

		return $uploads;
	}

	/**
	 * Stores a separator-equivalent in-base path relatively.
	 *
	 * @ticket 36273
	 */
	public function test_update_attached_file_stores_backslash_path_relative_to_upload_base() {
		$attachment_id = $this->create_attachment_with_file( 'C:\\wordpress\\wp-content\\uploads\\2026\\10\\example.jpg' );

		$this->assertSame( '2026/10/example.jpg', get_post_meta( $attachment_id, '_wp_attached_file', true ) );
	}

	/**
	 * Resolves a separator-equivalent in-base path under the upload base.
	 *
	 * @ticket 36273
	 */
	public function test_get_attached_file_resolves_backslash_path_under_upload_base() {
		$attachment_id = $this->create_attachment_with_file( 'C:\\wordpress\\wp-content\\uploads\\2026\\10\\example.jpg' );
		$expected      = $this->upload_basedir . '/2026/10/example.jpg';

		$this->assertSame( wp_normalize_path( $expected ), wp_normalize_path( get_attached_file( $attachment_id, true ) ) );
	}

	/**
	 * Stores a forward-slash path under a forward-slash upload base as a relative path.
	 *
	 * @ticket 36273
	 */
	public function test_update_attached_file_stores_forward_slash_path_relative_to_upload_base() {
		$this->upload_basedir = 'C:/wordpress/wp-content/uploads';
		$attachment_id        = $this->create_attachment_with_file( 'C:/wordpress/wp-content/uploads/2026/10/example.jpg' );
		$expected             = $this->upload_basedir . '/2026/10/example.jpg';

		$this->assertSame( '2026/10/example.jpg', get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		$this->assertSame( wp_normalize_path( $expected ), wp_normalize_path( get_attached_file( $attachment_id, true ) ) );
	}

	/**
	 * Leaves an absolute path outside uploads intact in metadata, apart from separator normalization.
	 *
	 * @ticket 36273
	 */
	public function test_update_attached_file_preserves_backslash_path_outside_upload_base() {
		$file          = 'D:\\archive\\2026\\10\\example.jpg';
		$attachment_id = $this->create_attachment_with_file( $file );

		$this->assertSame( wp_normalize_path( $file ), wp_normalize_path( get_post_meta( $attachment_id, '_wp_attached_file', true ) ) );
	}

	/**
	 * Does not prepend the upload base to an absolute path outside uploads.
	 *
	 * @ticket 36273
	 */
	public function test_get_attached_file_preserves_backslash_path_outside_upload_base() {
		$file          = 'D:\\archive\\2026\\10\\example.jpg';
		$attachment_id = $this->create_attachment_with_file( $file );

		$this->assertSame( wp_normalize_path( $file ), wp_normalize_path( get_attached_file( $attachment_id, true ) ) );
	}

	/**
	 * Preserves an absolute path in a sibling directory whose name starts with the upload base.
	 *
	 * @ticket 36273
	 */
	public function test_update_attached_file_does_not_treat_upload_base_prefix_as_a_directory_match() {
		$file          = 'C:\\wordpress\\wp-content\\uploads-old\\2026\\example.jpg';
		$attachment_id = $this->create_attachment_with_file( $file );
		$expected      = wp_normalize_path( $file );

		$this->assertSame( $expected, get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		$this->assertSame( $expected, wp_normalize_path( get_attached_file( $attachment_id, true ) ) );
	}

	/**
	 * Returns an empty relative path when the file path equals the upload base, with or without a trailing separator.
	 *
	 * @ticket 36273
	 */
	public function test_relative_upload_path_for_upload_base_equality() {
		$this->assertSame( '', _wp_relative_upload_path( $this->upload_basedir ) );
		$this->assertSame( '', _wp_relative_upload_path( $this->upload_basedir . '\\' ) );
	}

	/**
	 * Handles an upload base that has a trailing separator.
	 *
	 * @ticket 36273
	 */
	public function test_update_attached_file_stores_relative_path_with_trailing_separator_in_upload_base() {
		$this->upload_basedir .= '\\';

		$file          = 'C:\\wordpress\\wp-content\\uploads\\2026\\10\\example.jpg';
		$attachment_id = $this->create_attachment_with_file( $file );
		$expected      = $this->upload_basedir . '/2026/10/example.jpg';

		$this->assertSame( '2026/10/example.jpg', get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		$this->assertSame( wp_normalize_path( $expected ), wp_normalize_path( get_attached_file( $attachment_id, true ) ) );
	}

	/**
	 * Preserves an absolute path when the upload base is empty.
	 *
	 * @ticket 36273
	 */
	public function test_relative_upload_path_does_not_strip_path_when_upload_base_is_empty() {
		$this->upload_basedir = '';

		$file          = '/srv/archive/2026/example.jpg';
		$attachment_id = $this->create_attachment_with_file( $file );

		$this->assertSame( $file, get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		$this->assertSame( $file, get_attached_file( $attachment_id, true ) );
	}

	/**
	 * Preserves an absolute path when upload directory data omits its base.
	 *
	 * @ticket 36273
	 */
	public function test_relative_upload_path_does_not_strip_path_when_upload_base_is_missing() {
		$missing_base_filter = static function ( $uploads ) {
			unset( $uploads['basedir'] );

			return $uploads;
		};

		add_filter( 'upload_dir', $missing_base_filter, 20 );

		$file = '/srv/archive/2026/example.jpg';
		$this->assertSame( $file, _wp_relative_upload_path( $file ) );
	}

	/**
	 * Joins paths correctly when the upload base is the filesystem root.
	 *
	 * @ticket 36273
	 */
	public function test_update_attached_file_round_trips_path_with_root_upload_base() {
		$this->upload_basedir = '/';

		$file          = '/2026/10/example.jpg';
		$attachment_id = $this->create_attachment_with_file( $file );

		$this->assertSame( '2026/10/example.jpg', get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		$this->assertSame( $file, get_attached_file( $attachment_id, true ) );
	}

	/**
	 * Preserves the relative-path filter's override and original-path argument.
	 *
	 * @ticket 36273
	 */
	public function test_relative_upload_path_preserves_filter_behavior() {
		$file              = 'C:\\wordpress\\wp-content\\uploads\\2026\\example.jpg';
		$filtered_path     = null;
		$filtered_new_path = null;
		$filter            = static function ( $new_path, $path ) use ( &$filtered_new_path, &$filtered_path ) {
			$filtered_new_path = $new_path;
			$filtered_path     = $path;

			return 'filtered/example.jpg';
		};

		add_filter( '_wp_relative_upload_path', $filter, 10, 2 );

		$this->assertSame( 'filtered/example.jpg', _wp_relative_upload_path( $file ) );
		$this->assertSame( '2026/example.jpg', $filtered_new_path );
		$this->assertSame( $file, $filtered_path );
	}

	/**
	 * Creates an attachment and updates its attached file path.
	 *
	 * @param string $file File path.
	 * @return int Attachment ID.
	 */
	private function create_attachment_with_file( $file ) {
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		update_attached_file( $attachment_id, $file );

		return $attachment_id;
	}
}
