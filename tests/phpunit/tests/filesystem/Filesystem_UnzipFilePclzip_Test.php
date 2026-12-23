<?php

/**
 * Tests _unzip_file_pclzip().
 *
 * @group file
 * @group filesystem
 *
 * @covers ::_unzip_file_pclzip
 */
class Filesystem_UnzipFilePclzip_Test extends WP_UnitTestCase {

	/**
	 * The test data directory.
	 *
	 * @var string $test_data_dir
	 */
	private static $test_data_dir;

	/**
	 * Sets up the filesystem and test data directory property
	 * before any tests run.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();

		self::$test_data_dir = DIR_TESTDATA . '/filesystem/';
	}

	public function set_up() {
		parent::set_up();
		stream_wrapper_register( 'wptest', 'WP_Test_Stream' );
	}

	public function tear_down() {
		stream_wrapper_unregister( 'wptest' );
		WP_Test_Stream::$data = array();
		parent::tear_down();
	}

	/**
	 * Tests that _unzip_file_pclzip() applies "pre_unzip_file" filters.
	 *
	 * @ticket 37719
	 */
	public function test_should_apply_pre_unzip_file_filters() {
		$filter = new MockAction();
		add_filter( 'pre_unzip_file', array( $filter, 'filter' ), 10, 2 );

		// Prepare test environment.
		$unzip_destination = self::$test_data_dir . 'archive/';
		if ( file_exists( $unzip_destination ) ) {
			$this->rmdir( $unzip_destination );
			$this->delete_folders( $unzip_destination );
		}
		mkdir( $unzip_destination );

		_unzip_file_pclzip( self::$test_data_dir . 'archive.zip', $unzip_destination );

		// Clean up test environment.
		$this->rmdir( $unzip_destination );
		$this->delete_folders( $unzip_destination );

		$this->assertSame( 1, $filter->get_call_count(), 'The filter should be called once.' );
		$this->assertSame( self::$test_data_dir . 'archive.zip', $filter->get_args()[0][1], 'The $file parameter should be correct.' );
	}

	/**
	 * Tests that _unzip_file_pclzip() applies "unzip_file" filters.
	 *
	 * @ticket 37719
	 */
	public function test_should_apply_unzip_file_filters() {
		$filter = new MockAction();
		add_filter( 'unzip_file', array( $filter, 'filter' ), 10, 2 );

		// Prepare test environment.
		$unzip_destination = self::$test_data_dir . 'archive/';
		if ( file_exists( $unzip_destination ) ) {
			$this->rmdir( $unzip_destination );
			$this->delete_folders( $unzip_destination );
		}
		mkdir( $unzip_destination );

		_unzip_file_pclzip( self::$test_data_dir . 'archive.zip', $unzip_destination );

		// Clean up test environment.
		$this->rmdir( $unzip_destination );
		$this->delete_folders( $unzip_destination );

		$this->assertSame( 1, $filter->get_call_count(), 'The filter should be called once.' );
		$this->assertSame( self::$test_data_dir . 'archive.zip', $filter->get_args()[0][1], 'The $file parameter should be correct.' );
	}

	/**
	 * Tests that PclZip extracts entries larger than the default stream chunk size
	 * from a stream wrapper.
	 *
	 * @ticket 66957
	 */
	public function test_pclzip_should_extract_large_entry_from_stream_wrapper() {
		$contents = $this->create_stream_zip( 'large.bin' );

		$unzip_destination = get_temp_dir() . 'pclzip-stream-' . wp_generate_password( 6, false ) . '/';
		mkdir( $unzip_destination );

		$archive = new PclZip( 'wptest://bucket/archive.zip' );
		$result  = $archive->extract( PCLZIP_OPT_PATH, $unzip_destination );

		$extracted = file_get_contents( $unzip_destination . 'large.bin' );

		$this->rmdir( $unzip_destination );
		$this->delete_folders( $unzip_destination );

		$this->assertIsArray( $result, 'The archive should be extracted.' );
		$this->assertSame( $contents, $extracted, 'The extracted file should match the original.' );
	}

	/**
	 * Tests that PclZip extracts entries larger than the default stream chunk size
	 * from a stream wrapper as a string.
	 *
	 * @ticket 66957
	 */
	public function test_pclzip_should_extract_large_entry_as_string_from_stream_wrapper() {
		$contents = $this->create_stream_zip( 'large.bin' );

		$archive = new PclZip( 'wptest://bucket/archive.zip' );
		$result  = $archive->extract( PCLZIP_OPT_EXTRACT_AS_STRING );

		$this->assertIsArray( $result, 'The archive should be extracted.' );
		$this->assertSame( $contents, $result[0]['content'], 'The extracted content should match the original.' );
	}

	/**
	 * Creates a zip with one incompressible entry larger than the default
	 * stream chunk size (8192 bytes) and stores it in a stream wrapper.
	 *
	 * @param string $entry_name Name of the entry in the archive.
	 * @return string The uncompressed contents of the entry.
	 */
	private function create_stream_zip( $entry_name ) {
		$contents = random_bytes( 20000 );

		$source = get_temp_dir() . $entry_name;
		$zip    = get_temp_dir() . 'pclzip-stream-source.zip';
		file_put_contents( $source, $contents );

		$archive = new PclZip( $zip );
		$archive->create( $source, PCLZIP_OPT_REMOVE_ALL_PATH );

		WP_Test_Stream::$data['bucket']['/archive.zip'] = file_get_contents( $zip );

		unlink( $source );
		unlink( $zip );

		return $contents;
	}
}
