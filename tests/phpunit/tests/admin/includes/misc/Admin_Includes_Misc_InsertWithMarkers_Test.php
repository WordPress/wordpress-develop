<?php
/**
 * Tests for insert_with_markers().
 *
 * @package WordPress
 */

require_once DIR_TESTROOT . '/includes/class-wp-test-stream.php';

/**
 * @group admin
 * @group misc
 *
 * @covers ::insert_with_markers
 */
class Admin_Includes_Misc_InsertWithMarkers_Test extends WP_UnitTestCase {

	/**
	 * Tests that a complete write through a stream is reported as a success.
	 *
	 * @ticket 66975
	 */
	public function test_should_return_true_when_all_bytes_are_written() {
		$actual = $this->insert_into_stream( 'WP_Test_Stream_Markers' );

		$this->assertTrue( $actual['result'] );
		$this->assertStringContainsString( "# BEGIN Test\n", $actual['contents'] );
		$this->assertStringContainsString( "\nRewriteEngine On\n# END Test", $actual['contents'] );
	}

	/**
	 * Tests that a write which stores only part of the data is reported as a failure.
	 *
	 * @ticket 66975
	 */
	public function test_should_return_false_when_write_is_incomplete() {
		$actual = $this->insert_into_stream( 'WP_Test_Stream_Markers_Short_Write' );

		$this->assertFalse( $actual['result'] );
		$this->assertStringNotContainsString( '# END Test', $actual['contents'], 'The stream should hold only part of the data.' );
	}

	/**
	 * Tests that a failure to flush the written data is reported as a failure.
	 *
	 * @ticket 66975
	 */
	public function test_should_return_false_when_flush_fails() {
		$actual = $this->insert_into_stream( 'WP_Test_Stream_Markers_Flush_Failure' );

		$this->assertFalse( $actual['result'] );
	}

	/**
	 * Calls insert_with_markers() with a file served by a stream wrapper.
	 *
	 * @param string $wrapper_class The stream wrapper class.
	 * @return array The result and the contents accepted by the stream.
	 */
	private function insert_into_stream( $wrapper_class ) {
		$protocol = 'wptestmarkers';
		$filename = $protocol . '://insert_with_markers/.htaccess';

		stream_wrapper_register( $protocol, $wrapper_class );
		WP_Test_Stream::$data = array(
			'insert_with_markers' => array(
				'/.htaccess' => "# Existing content\n",
			),
		);

		try {
			$result = insert_with_markers( $filename, 'Test', array( 'RewriteEngine On' ) );

			return array(
				'result'   => $result,
				'contents' => WP_Test_Stream::$data['insert_with_markers']['/.htaccess'],
			);
		} finally {
			stream_wrapper_unregister( $protocol );
			WP_Test_Stream::$data = array();
		}
	}
}

/**
 * Stream wrapper supporting the locking and truncation used by insert_with_markers().
 */
class WP_Test_Stream_Markers extends WP_Test_Stream {

	public function stream_lock( $operation ) {
		return true;
	}

	public function stream_truncate( $new_size ) {
		WP_Test_Stream::$data[ $this->bucket ][ $this->file ] = substr( $this->data_ref, 0, $new_size );

		return true;
	}
}

/**
 * Stream wrapper which stores the first ten bytes it is given, then accepts no more.
 */
class WP_Test_Stream_Markers_Short_Write extends WP_Test_Stream_Markers {

	private $is_full = false;

	public function stream_write( $data ) {
		if ( $this->is_full ) {
			return 0;
		}

		$this->is_full = true;

		return parent::stream_write( substr( $data, 0, 10 ) );
	}
}

/**
 * Stream wrapper which accepts every write, then fails to flush.
 */
class WP_Test_Stream_Markers_Flush_Failure extends WP_Test_Stream_Markers {

	public function stream_flush() {
		return false;
	}
}
