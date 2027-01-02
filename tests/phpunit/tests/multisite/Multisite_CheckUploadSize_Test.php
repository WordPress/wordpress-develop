<?php

/**
 * Tests for the check_upload_size() function.
 *
 * @group ms-required
 * @group multisite
 * @group upload
 *
 * @covers ::check_upload_size
 */
class Multisite_CheckUploadSize_Test extends WP_UnitTestCase {

	/**
	 * The error page must offer a back link that does not use a `javascript:` URL.
	 *
	 * PHP 7.4 does not reach the error page, because it treats the error message as 0
	 * when comparing it with a number.
	 *
	 * @ticket 51407
	 *
	 * @requires PHP >= 8.0
	 */
	public function test_error_page_uses_the_back_link_argument() {
		update_site_option( 'upload_space_check_disabled', 0 );
		update_site_option( 'fileupload_maxk', 1 );

		$tmp_name = $this->temp_filename();
		file_put_contents( $tmp_name, str_repeat( 'a', 2 * KB_IN_BYTES ) );

		$die_args = null;
		add_filter(
			'wp_die_handler',
			function () use ( &$die_args ) {
				return function ( $message, $title, $args ) use ( &$die_args ) {
					$die_args = $args;
					$this->wp_die_handler( $message, $title, $args );
				};
			},
			20
		);

		try {
			check_upload_size(
				array(
					'tmp_name' => $tmp_name,
					'error'    => UPLOAD_ERR_OK,
				)
			);
			$this->fail( 'The upload should be rejected.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 'This file is too big. Files must be less than 1 KB in size.', $e->getMessage() );
			$this->assertTrue( $die_args['back_link'] ?? false, 'The error page should have a back link.' );
		} finally {
			unlink( $tmp_name );
		}
	}
}
