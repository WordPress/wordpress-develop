<?php
/**
 * Tests for the wp_delete_file_from_directory function.
 *
 * @group functions
 *
 * @covers ::wp_delete_file_from_directory
 */
class Tests_Functions_wpDeleteFileFromDirectory extends WP_UnitTestCase {

	private $file;
	private $directory;
	private $other_directory;
	private $link;

	public function set_up() {
		parent::set_up();

		$this->file      = tempnam( get_temp_dir(), 'wp-delete-' );
		$this->directory = dirname( $this->file );
	}

	public function tear_down() {
		if ( $this->link && is_link( $this->link ) ) {
			unlink( $this->link );
		}
		if ( $this->file && file_exists( $this->file ) ) {
			unlink( $this->file );
		}
		if ( $this->other_directory && is_dir( $this->other_directory ) ) {
			rmdir( $this->other_directory );
		}

		parent::tear_down();
	}

	private function file_url( $path ) {
		return 'file://' . wp_normalize_path( $path );
	}

	private function create_other_directory() {
		$this->other_directory = tempnam( $this->directory, 'wp-delete-dir-' );
		unlink( $this->other_directory );
		mkdir( $this->other_directory );
	}

	/**
	 * Call with file and correct directory.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory() {
		$this->assertTrue( wp_delete_file_from_directory( $this->file, $this->directory ) );
		$this->assertFileDoesNotExist( $this->file );
	}

	/**
	 * Call with missing file.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_no_file() {
		unlink( $this->file );

		$this->assertFalse( wp_delete_file_from_directory( $this->file, $this->directory ) );
		$this->assertFileDoesNotExist( $this->file );
	}

	/**
	 * Call with streamed file.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_file_stream() {
		$file_url = $this->file_url( $this->file );
		$filtered = null;
		$filter   = static function ( $path ) use ( &$filtered ) {
			$filtered = $path;
			return $path;
		};
		add_filter( 'wp_delete_file', $filter );

		try {
			$this->assertTrue( wp_delete_file_from_directory( $file_url, $this->file_url( $this->directory ) ) );
			$this->assertSame( $file_url, $filtered );
			$this->assertFileDoesNotExist( $this->file );
		} finally {
			remove_filter( 'wp_delete_file', $filter );
		}
	}

	/**
	 * Registered wrappers that support unlinking should remain usable.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_registered_stream() {
		$this->assertTrue( stream_wrapper_register( 'wpdeletetest', 'WP_Delete_File_Test_Stream' ) );
		try {
			$file      = 'wpdeletetest://' . wp_normalize_path( $this->file );
			$directory = 'wpdeletetest://' . wp_normalize_path( $this->directory );

			$this->assertTrue( wp_delete_file_from_directory( $file, $directory ) );
			$this->assertFileDoesNotExist( $this->file );
		} finally {
			stream_wrapper_unregister( 'wpdeletetest' );
		}
	}

	/**
	 * A file URL must not escape the directory using a parent path segment.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_file_stream_traversal() {
		$this->create_other_directory();
		$file = $this->other_directory . '/../' . basename( $this->file );

		$this->assertFalse( wp_delete_file_from_directory( $this->file_url( $file ), $this->file_url( $this->other_directory ) ) );
		$this->assertFileExists( $this->file );
	}

	/**
	 * Traversal within the directory is allowed after resolving both paths.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_file_stream_contained_traversal() {
		$this->create_other_directory();
		$file      = $this->other_directory . '/../' . basename( $this->file );
		$directory = $this->other_directory . '/..';

		$this->assertTrue( wp_delete_file_from_directory( $this->file_url( $file ), $this->file_url( $directory ) ) );
		$this->assertFileDoesNotExist( $this->file );
	}

	/**
	 * Symbolic links must not resolve to a file outside the directory.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_file_stream_symlink() {
		$this->create_other_directory();
		$this->link = $this->other_directory . '/link';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Symlink creation may be unavailable on Windows.
		if ( ! @symlink( $this->file, $this->link ) ) {
			$this->markTestSkipped( 'Unable to create symbolic links.' );
		}

		$this->assertFalse( wp_delete_file_from_directory( $this->file_url( $this->link ), $this->file_url( $this->other_directory ) ) );
		$this->assertFileExists( $this->file );
		$this->assertTrue( is_link( $this->link ) );
	}

	/**
	 * Missing files cannot be resolved through a file URL.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_missing_file_stream() {
		unlink( $this->file );

		$this->assertFalse( wp_delete_file_from_directory( $this->file_url( $this->file ), $this->file_url( $this->directory ) ) );
	}

	/**
	 * The localhost authority identifies the local directory.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_file_stream_localhost_directory() {
		$directory = wp_normalize_path( $this->directory );
		$directory = 'file://localhost' . ( '/' === $directory[0] ? $directory : '/' . $directory );

		$this->assertTrue( wp_delete_file_from_directory( $this->file_url( $this->file ), $directory ) );
		$this->assertFileDoesNotExist( $this->file );
	}

	/**
	 * A file URL with a remote authority must not resolve relative to the working directory.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_file_stream_remote_authority() {
		$previous_directory = getcwd();
		$working_directory  = $this->directory . '/wp-delete-working-directory';
		$remote_directory   = $working_directory . '/remotehost/uploads';
		$file               = $remote_directory . '/file.txt';

		try {
			mkdir( $remote_directory, 0777, true );
			touch( $file );
			chdir( $working_directory );

			$this->assertFalse( wp_delete_file_from_directory( 'file://remotehost/uploads/file.txt', 'file://remotehost/uploads' ) );
			$this->assertFileExists( $file );
		} finally {
			chdir( $previous_directory );

			if ( file_exists( $file ) ) {
				unlink( $file );
			}
			if ( is_dir( $remote_directory ) ) {
				rmdir( $remote_directory );
			}
			if ( is_dir( dirname( $remote_directory ) ) ) {
				rmdir( dirname( $remote_directory ) );
			}
			if ( is_dir( $working_directory ) ) {
				rmdir( $working_directory );
			}
		}
	}

	/**
	 * Call with incorrect directory.
	 *
	 * @ticket 59781
	 */
	public function test_wp_delete_file_from_directory_no_folder() {
		$this->create_other_directory();

		$this->assertFalse( wp_delete_file_from_directory( $this->file, $this->other_directory ) );
		$this->assertFileExists( $this->file );
	}
}

class WP_Delete_File_Test_Stream {
	public $context;

	public function unlink( $path ) {
		return unlink( substr( $path, strlen( 'wpdeletetest://' ) ) );
	}
}
