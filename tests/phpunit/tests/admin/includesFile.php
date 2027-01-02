<?php

/**
 * @group file
 * @group admin
 */
class Tests_Admin_IncludesFile extends WP_UnitTestCase {

	/**
	 * Temporary files created by the test.
	 *
	 * @var string[]
	 */
	private $temp_files = array();

	public function tear_down() {
		foreach ( array_reverse( $this->temp_files ) as $temp_file ) {
			// Cleanup is best effort and must not mask test failures.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $temp_file );
		}
		$this->temp_files = array();

		parent::tear_down();
	}

	/**
	 * @ticket 20449
	 * @ticket 33498
	 *
	 * @covers ::get_home_path
	 */
	public function test_get_home_path() {
		$home    = get_option( 'home' );
		$siteurl = get_option( 'siteurl' );
		$sfn     = $_SERVER['SCRIPT_FILENAME'];
		$this->assertSamePathIgnoringDirectorySeparators( ABSPATH, get_home_path() );

		update_option( 'home', 'http://localhost' );
		update_option( 'siteurl', 'http://localhost/wp' );

		// WordPress adds slashes to $_SERVER on every request.
		$_SERVER['SCRIPT_FILENAME'] = addslashes( 'D:\root\vhosts\site\httpdocs\wp\wp-admin\options-permalink.php' );
		$this->assertSame( 'D:/root/vhosts/site/httpdocs/', get_home_path() );

		$_SERVER['SCRIPT_FILENAME'] = addslashes( '/Users/foo/public_html/trunk/wp/wp-admin/options-permalink.php' );
		$this->assertSame( '/Users/foo/public_html/trunk/', get_home_path() );

		$_SERVER['SCRIPT_FILENAME'] = addslashes( 'S:/home/wordpress/trunk/wp/wp-admin/options-permalink.php' );
		$this->assertSame( 'S:/home/wordpress/trunk/', get_home_path() );

		update_option( 'home', $home );
		update_option( 'siteurl', $siteurl );
		$_SERVER['SCRIPT_FILENAME'] = $sfn;
	}

	/**
	 * Tests that slashes added to `$_SERVER` by WordPress do not end up in the path.
	 *
	 * @ticket 33498
	 *
	 * @covers ::get_home_path
	 *
	 * @dataProvider data_get_home_path_with_slashed_script_filename
	 *
	 * @param string $script_filename The unslashed `$_SERVER['SCRIPT_FILENAME']` value.
	 * @param string $expected        The expected home path.
	 */
	public function test_get_home_path_with_slashed_script_filename( $script_filename, $expected ) {
		$home    = get_option( 'home' );
		$siteurl = get_option( 'siteurl' );
		$sfn     = $_SERVER['SCRIPT_FILENAME'];

		update_option( 'home', 'http://localhost' );
		update_option( 'siteurl', 'http://localhost/wp' );

		$_SERVER['SCRIPT_FILENAME'] = addslashes( $script_filename );
		$actual                     = get_home_path();

		update_option( 'home', $home );
		update_option( 'siteurl', $siteurl );
		$_SERVER['SCRIPT_FILENAME'] = $sfn;

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_get_home_path_with_slashed_script_filename() {
		return array(
			'a Windows path with backslashes'     => array(
				'C:\inetpub\wordpress\wp\wp-admin\options-permalink.php',
				'C:/inetpub/wordpress/',
			),
			'a Windows path with forward slashes' => array(
				'C:/inetpub/wordpress/wp/wp-admin/options-permalink.php',
				'C:/inetpub/wordpress/',
			),
			'a Unix path'                         => array(
				'/var/www/html/wp/wp-admin/options-permalink.php',
				'/var/www/html/',
			),
			'a path with a single quote'          => array(
				"/home/o'brien/public_html/wp/wp-admin/options-permalink.php",
				"/home/o'brien/public_html/",
			),
			'a path with a double quote'          => array(
				'/home/the "site"/public_html/wp/wp-admin/options-permalink.php',
				'/home/the "site"/public_html/',
			),
		);
	}

	/**
	 * @ticket 43329
	 *
	 * @covers ::download_url
	 */
	public function test_download_url_non_200_response_code() {
		add_filter( 'pre_http_request', array( $this, '_fake_download_url_non_200_response_code' ), 10, 3 );

		$error = download_url( 'test_download_url_non_200' );

		$this->assertWPError( $error );
		$this->assertSame(
			array(
				'code' => 418,
				'body' => 'This is an unexpected error message from your favorite server.',
			),
			$error->get_error_data()
		);

		add_filter( 'download_url_error_max_body_size', array( $this, '__return_5' ) );

		$error = download_url( 'test_download_url_non_200' );

		remove_filter( 'download_url_error_max_body_size', array( $this, '__return_5' ) );
		remove_filter( 'pre_http_request', array( $this, '_fake_download_url_non_200_response_code' ) );

		$this->assertWPError( $error );
		$this->assertSame(
			array(
				'code' => 418,
				'body' => 'This ',
			),
			$error->get_error_data()
		);
	}

	public function _fake_download_url_non_200_response_code( $response, $parsed_args, $url ) {
		file_put_contents( $parsed_args['filename'], 'This is an unexpected error message from your favorite server.' );
		return array(
			'response' => array(
				'code'    => 418,
				'message' => "I'm a teapot!",
			),
		);
	}

	public function __return_5() {
		return 5;
	}

	/**
	 * @ticket 38231
	 * @dataProvider data_download_url_should_respect_filename_from_content_disposition_header
	 *
	 * @covers ::download_url
	 *
	 * @param $filter A callback containing a fake Content-Disposition header.
	 */
	public function test_download_url_should_respect_filename_from_content_disposition_header( $filter ) {
		add_filter( 'pre_http_request', array( $this, $filter ), 10, 3 );

		$filename = download_url( 'url_with_content_disposition_header' );

		remove_filter( 'pre_http_request', array( $this, $filter ) );

		$this->assertFileExists( $filename );
		$this->unlink( $filename );

		$this->assertStringContainsString( 'filename-from-content-disposition-header', $filename );
	}

	/**
	 * Data provider for test_download_url_should_respect_filename_from_content_disposition_header.
	 *
	 * @return array
	 */
	public static function data_download_url_should_respect_filename_from_content_disposition_header() {
		return array(
			'valid parameters' => array( 'filter_content_disposition_header_with_filename' ),
			'path traversal'   => array( 'filter_content_disposition_header_with_filename_with_path_traversal' ),
			'no quotes'        => array( 'filter_content_disposition_header_with_filename_without_quotes' ),
		);
	}

	/**
	 * @ticket 55109
	 * @dataProvider data_save_to_temp_directory_when_getting_filename_from_content_disposition_header
	 *
	 * @covers ::download_url
	 *
	 * @param $filter A callback containing a fake Content-Disposition header.
	 */
	public function test_save_to_temp_directory_when_getting_filename_from_content_disposition_header( $filter ) {
		add_filter( 'pre_http_request', array( $this, $filter ), 10, 3 );

		$filename = download_url( 'url_with_content_disposition_header' );

		remove_filter( 'pre_http_request', array( $this, $filter ) );

		$this->unlink( $filename );

		$this->assertStringContainsString( get_temp_dir(), $filename );
	}

	/**
	 * Ensure that the downloaded file keeps the extension of an allowed file name from the
	 * Content-Disposition header, whatever the Content-Type header says.
	 *
	 * @ticket 60788
	 * @dataProvider data_download_url_should_keep_extension_from_content_disposition_header
	 *
	 * @covers ::download_url
	 *
	 * @param string $header_name  File name in the Content-Disposition header.
	 * @param string $content_type Content-Type header.
	 * @param string $expected     Expected extension of the downloaded file.
	 */
	public function test_download_url_should_keep_extension_from_content_disposition_header( $header_name, $content_type, $expected ) {
		$filter = static function () use ( $header_name, $content_type ) {
			return array(
				'response' => array(
					'code' => 200,
				),
				'headers'  => array(
					'Content-Disposition' => 'attachment; filename="' . $header_name . '"',
					'content-type'        => $content_type,
				),
			);
		};

		add_filter( 'pre_http_request', $filter );

		$filename = null;
		try {
			$filename = download_url( 'http://example.org/download?id=1' );

			$this->assertIsString( $filename, 'download_url() should return a file name.' );
			$this->assertStringStartsWith( pathinfo( $header_name, PATHINFO_FILENAME ) . '-', basename( $filename ), 'The file name should start with the name from the header.' );
			$this->assertSame( $expected, pathinfo( $filename, PATHINFO_EXTENSION ), 'The downloaded file has the wrong extension.' );
		} finally {
			remove_filter( 'pre_http_request', $filter );
			if ( is_string( $filename ) && file_exists( $filename ) ) {
				$this->unlink( $filename );
			}
		}
	}

	/**
	 * Data provider for test_download_url_should_keep_extension_from_content_disposition_header.
	 *
	 * @return array[]
	 */
	public static function data_download_url_should_keep_extension_from_content_disposition_header() {
		return array(
			'PDF sent as application/octet-stream' => array( 'report.pdf', 'application/octet-stream', 'pdf' ),
			'ZIP sent as application/octet-stream' => array( 'my-plugin.zip', 'application/octet-stream', 'zip' ),
			'CSV without a Content-Type'           => array( 'export.csv', '', 'csv' ),
			'ZIP sent as application/zip'          => array( 'my-plugin.zip', 'application/zip', 'zip' ),
			'PHP file name without a Content-Type' => array( 'shell.php', '', 'tmp' ),
		);
	}

	/**
	 * Data provider for test_save_to_temp_directory_when_getting_filename_from_content_disposition_header.
	 *
	 * @return array
	 */
	public static function data_save_to_temp_directory_when_getting_filename_from_content_disposition_header() {
		return array(
			'valid parameters' => array( 'filter_content_disposition_header_with_filename' ),
		);
	}

	/**
	 * Filter callback for data_download_url_should_respect_filename_from_content_disposition_header.
	 *
	 * @since 5.9.0
	 *
	 * @return array
	 */
	public function filter_content_disposition_header_with_filename( $response, $parsed_args, $url ) {
		return array(
			'response' => array(
				'code' => 200,
			),
			'headers'  => array(
				'Content-Disposition' => 'attachment; filename="filename-from-content-disposition-header.txt"',
			),
		);
	}

	/**
	 * Filter callback for data_download_url_should_respect_filename_from_content_disposition_header.
	 *
	 * @since 5.9.0
	 *
	 * @return array
	 */
	public function filter_content_disposition_header_with_filename_with_path_traversal( $response, $parsed_args, $url ) {
		return array(
			'response' => array(
				'code' => 200,
			),
			'headers'  => array(
				'Content-Disposition' => 'attachment; filename="../../filename-from-content-disposition-header.txt"',
			),
		);
	}

	/**
	 * Filter callback for data_download_url_should_respect_filename_from_content_disposition_header.
	 *
	 * @since 5.9.0
	 *
	 * @return array
	 */
	public function filter_content_disposition_header_with_filename_without_quotes( $response, $parsed_args, $url ) {
		return array(
			'response' => array(
				'code' => 200,
			),
			'headers'  => array(
				'Content-Disposition' => 'attachment; filename=filename-from-content-disposition-header.txt',
			),
		);
	}

	/**
	 * @ticket 38231
	 * @dataProvider data_download_url_should_reject_filename_from_invalid_content_disposition_header
	 *
	 * @covers ::download_url
	 *
	 * @param $filter A callback containing a fake Content-Disposition header.
	 */
	public function test_download_url_should_reject_filename_from_invalid_content_disposition_header( $filter ) {
		add_filter( 'pre_http_request', array( $this, $filter ), 10, 3 );

		$filename = download_url( 'url_with_content_disposition_header' );

		remove_filter( 'pre_http_request', array( $this, $filter ) );

		$this->unlink( $filename );

		$this->assertStringContainsString( 'url_with_content_disposition_header', $filename );
	}

	/**
	 * Data provider for test_download_url_should_reject_filename_from_invalid_content_disposition_header.
	 *
	 * @return array
	 */
	public static function data_download_url_should_reject_filename_from_invalid_content_disposition_header() {
		return array(
			'no context'        => array( 'filter_content_disposition_header_with_filename_without_context' ),
			'inline context'    => array( 'filter_content_disposition_header_with_filename_with_inline_context' ),
			'form-data context' => array( 'filter_content_disposition_header_with_filename_with_form_data_context' ),
		);
	}

	/**
	 * Filter callback for data_download_url_should_reject_filename_from_invalid_content_disposition_header.
	 *
	 * @since 5.9.0
	 *
	 * @return array
	 */
	public function filter_content_disposition_header_with_filename_without_context( $response, $parsed_args, $url ) {
		return array(
			'response' => array(
				'code' => 200,
			),
			'headers'  => array(
				'Content-Disposition' => 'filename="filename-from-content-disposition-header.txt"',
			),
		);
	}

	/**
	 * Filter callback for data_download_url_should_reject_filename_from_invalid_content_disposition_header.
	 *
	 * @since 5.9.0
	 *
	 * @return array
	 */
	public function filter_content_disposition_header_with_filename_with_inline_context( $response, $parsed_args, $url ) {
		return array(
			'response' => array(
				'code' => 200,
			),
			'headers'  => array(
				'Content-Disposition' => 'inline; filename="filename-from-content-disposition-header.txt"',
			),
		);
	}

	/**
	 * Filter callback for data_download_url_should_reject_filename_from_invalid_content_disposition_header.
	 *
	 * @since 5.9.0
	 *
	 * @return array
	 */
	public function filter_content_disposition_header_with_filename_with_form_data_context( $response, $parsed_args, $url ) {
		return array(
			'response' => array(
				'code' => 200,
			),
			'headers'  => array(
				'Content-Disposition' => 'form-data; name="file"; filename="filename-from-content-disposition-header.txt"',
			),
		);
	}

	/**
	 * Tests that overlapping download_url() calls receiving the same Content-Disposition
	 * filename produce distinct temporary files and do not overwrite each other.
	 *
	 * @ticket 60788
	 *
	 * @covers ::download_url
	 */
	public function test_download_url_should_create_unique_files_for_identical_content_disposition_filenames() {
		$initial_files = array();
		$filter        = static function ( $response, $parsed_args, $url ) use ( &$initial_files ) {
			$initial_files[] = $parsed_args['filename'];
			$payload         = str_contains( $url, 'echo=foo' ) ? 'foo' : 'bar';
			file_put_contents( $parsed_args['filename'], $payload );

			return array(
				'response' => array(
					'code' => 200,
				),
				'headers'  => array(
					'content-type'        => 'text/plain',
					'Content-Disposition' => 'attachment; filename="echo.txt"',
				),
			);
		};

		add_filter( 'pre_http_request', $filter, 10, 3 );

		$first  = null;
		$second = null;
		try {
			$first  = download_url( 'http://example.org/echo.php?echo=foo' );
			$second = download_url( 'http://example.org/echo.php?echo=bar' );

			$this->assertIsString( $first );
			$this->assertIsString( $second );
			$this->assertNotSame( $first, $second );
			$this->assertNotSame( get_temp_dir() . 'echo.txt', $first );
			$this->assertNotSame( get_temp_dir() . 'echo.txt', $second );
			$this->assertStringStartsWith( 'echo-', basename( $first ) );
			$this->assertStringStartsWith( 'echo-', basename( $second ) );
			$this->assertStringEndsWith( '.txt', $first );
			$this->assertStringEndsWith( '.txt', $second );
			$this->assertFileExists( $first );
			$this->assertFileExists( $second );
			$this->assertSame( 'foo', file_get_contents( $first ) );
			$this->assertSame( 'bar', file_get_contents( $second ) );

			foreach ( $initial_files as $initial_file ) {
				$this->assertFileDoesNotExist( $initial_file );
			}
		} finally {
			remove_filter( 'pre_http_request', $filter );
			foreach ( array_merge( array( $first, $second ), $initial_files ) as $file ) {
				if ( is_string( $file ) && file_exists( $file ) ) {
					$this->unlink( $file );
				}
			}
		}
	}

	/**
	 * Tests that download_url() does not overwrite a pre-existing file whose name matches
	 * the Content-Disposition header, and keeps the .tmp extension without a matching Content-Type.
	 *
	 * @ticket 60788
	 *
	 * @covers ::download_url
	 */
	public function test_download_url_should_not_overwrite_existing_file_matching_content_disposition_filename() {
		$stem          = 'existing-echo-' . strtolower( wp_generate_password( 6, false ) );
		$header_name   = $stem . '.txt';
		$existing_file = get_temp_dir() . $header_name;
		file_put_contents( $existing_file, 'original' );

		$initial_file = null;
		$filter       = static function ( $response, $parsed_args ) use ( $header_name, &$initial_file ) {
			$initial_file = $parsed_args['filename'];
			file_put_contents( $parsed_args['filename'], 'downloaded' );

			return array(
				'response' => array(
					'code' => 200,
				),
				'headers'  => array(
					'Content-Disposition' => 'attachment; filename="' . $header_name . '"',
				),
			);
		};

		add_filter( 'pre_http_request', $filter, 10, 2 );

		$filename = null;
		try {
			$filename = download_url( 'http://example.org/download' );

			$this->assertIsString( $filename );
			$this->assertNotSame( $existing_file, $filename );
			$this->assertStringStartsWith( $stem . '-', basename( $filename ) );
			$this->assertStringEndsWith( '.txt', $filename, 'The downloaded file should keep the extension from the Content-Disposition header.' );
			$this->assertFileExists( $filename );
			$this->assertSame( 'downloaded', file_get_contents( $filename ) );
			$this->assertFileExists( $existing_file );
			$this->assertSame( 'original', file_get_contents( $existing_file ) );
			$this->assertFileDoesNotExist( $initial_file );
		} finally {
			remove_filter( 'pre_http_request', $filter );
			foreach ( array( $filename, $existing_file, $initial_file ) as $file ) {
				if ( is_string( $file ) && file_exists( $file ) ) {
					$this->unlink( $file );
				}
			}
		}
	}

	/**
	 * Tests that download_url() truncates overly long Content-Disposition filenames via wp_tempnam().
	 *
	 * @ticket 60788
	 *
	 * @covers ::download_url
	 */
	public function test_download_url_should_truncate_long_content_disposition_filename() {
		$long_name = str_repeat( 'a', 300 ) . '.txt';
		$filter    = static function () use ( $long_name ) {
			return array(
				'response' => array(
					'code' => 200,
				),
				'headers'  => array(
					'Content-Disposition' => 'attachment; filename="' . $long_name . '"',
				),
			);
		};

		add_filter( 'pre_http_request', $filter );

		$filename = null;
		try {
			$filename = download_url( 'http://example.org/download' );

			$this->assertIsString( $filename );
			$this->assertFileExists( $filename );
			$this->assertLessThanOrEqual( 252, strlen( basename( $filename ) ) );
			$this->assertStringStartsWith( 'aaaa', basename( $filename ) );
		} finally {
			remove_filter( 'pre_http_request', $filter );
			if ( is_string( $filename ) && file_exists( $filename ) ) {
				$this->unlink( $filename );
			}
		}
	}

	/**
	 * Tests that download_url() ignores duplicate Content-Disposition headers returned as an array.
	 *
	 * @ticket 60788
	 *
	 * @covers ::download_url
	 */
	public function test_download_url_should_ignore_multiple_content_disposition_headers() {
		$filter = static function () {
			return array(
				'response' => array(
					'code' => 200,
				),
				'headers'  => array(
					'Content-Disposition' => array(
						'attachment; filename="first.txt"',
						'attachment; filename="second.txt"',
					),
				),
			);
		};

		add_filter( 'pre_http_request', $filter );

		$filename = null;
		try {
			$filename = download_url( 'url_with_duplicate_content_disposition_headers' );

			$this->assertIsString( $filename );
			$this->assertFileExists( $filename );
			$this->assertStringContainsString( 'url_with_duplicate_content_disposition_headers', $filename );
		} finally {
			remove_filter( 'pre_http_request', $filter );
			if ( is_string( $filename ) && file_exists( $filename ) ) {
				$this->unlink( $filename );
			}
		}
	}

	/**
	 * Tests that download_url() ignores duplicate Content-Type headers returned as an array.
	 *
	 * @ticket 60788
	 *
	 * @covers ::download_url
	 *
	 * @dataProvider data_download_url_should_ignore_multiple_content_type_headers
	 *
	 * @param array  $headers           Response headers, without Content-Type.
	 * @param string $expected_basename Expected start of the downloaded file's base name.
	 */
	public function test_download_url_should_ignore_multiple_content_type_headers( $headers, $expected_basename ) {
		$initial_file = null;
		$filter       = static function ( $response, $parsed_args ) use ( $headers, &$initial_file ) {
			$initial_file = $parsed_args['filename'];
			file_put_contents( $parsed_args['filename'], 'downloaded' );

			return array(
				'response' => array(
					'code' => 200,
				),
				'headers'  => array_merge(
					$headers,
					array(
						'content-type' => array(
							'image/jpeg',
							'image/png',
						),
					)
				),
			);
		};

		add_filter( 'pre_http_request', $filter, 10, 2 );

		$filename = null;
		try {
			$filename = download_url( 'http://example.org/download' );

			$this->assertIsString( $filename );
			$this->assertFileExists( $filename );
			$this->assertStringStartsWith( $expected_basename, basename( $filename ) );
			$this->assertSame( 'downloaded', file_get_contents( $filename ) );
		} finally {
			remove_filter( 'pre_http_request', $filter );
			foreach ( array( $filename, $initial_file ) as $file ) {
				if ( is_string( $file ) && file_exists( $file ) ) {
					$this->unlink( $file );
				}
			}
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_download_url_should_ignore_multiple_content_type_headers() {
		return array(
			'with a Content-Disposition file name'    => array(
				'headers'           => array(
					'Content-Disposition' => 'attachment; filename="photo.jpg"',
				),
				'expected_basename' => 'photo-',
			),
			'without a Content-Disposition file name' => array(
				'headers'           => array(),
				'expected_basename' => 'download-',
			),
		);
	}

	/**
	 * Verify that a WP_Error object is returned when invalid input is passed as the `$url` parameter.
	 *
	 * @covers ::download_url
	 * @dataProvider data_download_url_empty_url
	 *
	 * @param mixed $url Input URL.
	 */
	public function test_download_url_empty_url( $url ) {
		$error = download_url( $url );
		$this->assertWPError( $error );
		$this->assertSame( 'http_no_url', $error->get_error_code() );
		$this->assertSame( 'No URL Provided.', $error->get_error_message() );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_download_url_empty_url() {
		return array(
			'null'         => array( null ),
			'false'        => array( false ),
			'integer 0'    => array( 0 ),
			'empty string' => array( '' ),
			'string 0'     => array( '0' ),
		);
	}

	/**
	 * Test that PHP 8.1 "passing null to non-nullable" deprecation notice
	 * is not thrown when the `$url` does not have a path component.
	 *
	 * @ticket 53635
	 * @covers ::download_url
	 */
	public function test_download_url_no_warning_for_url_without_path() {
		// Hook a mocked HTTP request response.
		add_filter( 'pre_http_request', array( $this, 'mock_http_request' ), 10, 3 );

		$result = download_url( 'https://example.com' );
		if ( is_string( $result ) ) {
			$this->temp_files[] = $result;
		}

		$this->assertIsString( $result );
		$this->assertNotEmpty( $result ); // File path will be generated, but will never be empty.
	}

	/**
	 * Test that PHP 8.1 "passing null to non-nullable" deprecation notice
	 * is not thrown when the `$url` does not have a path component,
	 * and signature verification via a local file is requested.
	 *
	 * @ticket 53635
	 * @covers ::download_url
	 */
	public function test_download_url_no_warning_for_url_without_path_with_signature_verification() {
		// Hook a mocked HTTP request response.
		add_filter( 'pre_http_request', array( $this, 'mock_http_request' ), 10, 3 );

		add_filter(
			'wp_signature_hosts',
			static function ( $urls ) {
				$urls[] = 'example.com';
				return $urls;
			}
		);
		$error     = download_url( 'https://example.com', 300, true );
		$temp_file = is_wp_error( $error ) ? $error->get_error_data( 'softfail-filename' ) : $error;
		if ( is_string( $temp_file ) ) {
			$this->temp_files[] = $temp_file;
		}

		/*
		 * Note: This test is not testing the signature verification itself.
		 * There is no signature available for the domain used in the test,
		 * which is why an error is expected and that's fine.
		 * The point of the test is to verify that the call to `verify_file_signature()`
		 * is actually reached and that no PHP deprecation notice is thrown
		 * before this point.
		 */
		$this->assertWPError( $error );
		$this->assertSame( 'signature_verification_no_signature', $error->get_error_code() );
	}

	/**
	 * Mock the HTTP request response.
	 *
	 * @param false|array|WP_Error $response    A preemptive return value of an HTTP request. Default false.
	 * @param array                $parsed_args HTTP request arguments.
	 * @param string               $url         The request URL.
	 * @return false|array|WP_Error Response data.
	 */
	public function mock_http_request( $response, $parsed_args, $url ) {
		if ( 'https://example.com' === $url ) {
			return array(
				'response' => array(
					'code' => 200,
				),
			);
		}

		return $response;
	}

	/**
	 * Test that `download_url()` properly handles setting the file name when set using
	 * the content type header on URLs with no file extension.
	 *
	 * @dataProvider data_download_url_should_use_the_content_type_header_to_set_extension_of_a_file_if_extension_was_not_determined
	 *
	 * @covers ::download_url
	 * @ticket 54738
	 *
	 * @param callable $filter    A callback containing a fake Content-Type header.
	 * @param string   $extension The expected file extension to match.
	 */
	public function test_download_url_should_use_the_content_type_header_to_set_extension_of_a_file_if_extension_was_not_determined( $filter, $extension ) {
		add_filter( 'pre_http_request', $filter );

		$filename = download_url( 'url_with_content_type_header' );
		$this->assertStringEndsWith( $extension, $filename );
		$this->assertFileExists( $filename );
		$this->unlink( $filename );
	}

	/**
	 * Data provider for test_download_url_should_use_the_content_type_header_to_set_extension_of_a_file_if_extension_was_not_determined
	 *
	 * @see test_download_url_should_use_the_content_type_header_to_set_extension_of_a_file_if_extension_was_not_determined()
	 *
	 * @ticket 54738
	 *
	 * @return Generator
	 */
	public static function data_download_url_should_use_the_content_type_header_to_set_extension_of_a_file_if_extension_was_not_determined() {
		yield 'Content-Type header in the response' => array(
			function () {
				return array(
					'response' => array(
						'code' => 200,
					),
					'headers'  => array(
						'content-type' => 'image/jpeg',
					),
				);
			},
			'.jpg',
		);

		yield 'Invalid Content-Type header' => array(
			function () {
				return array(
					'response' => array(
						'code' => 200,
					),
					'headers'  => array(
						'content-type' => '../../filename-from-content-disposition-header.txt',
					),
				);
			},
			'.tmp',
		);

		yield 'Valid content type but not supported mime type' => array(
			function () {
				return array(
					'response' => array(
						'code' => 200,
					),
					'headers'  => array(
						'content-type' => 'image/x-xbm',
					),
				);
			},
			'.tmp',
		);
	}

	/**
	 * @ticket 66129
	 * @group multisite
	 * @group ms-required
	 *
	 * @covers ::wp_edit_theme_plugin_file
	 */
	public function test_wp_edit_theme_plugin_file_runs_loopback_check_for_network_active_plugin() {
		$user_id = self::factory()->user->create();
		grant_super_admin( $user_id );
		wp_set_current_user( $user_id );

		$plugin = 'hello.php';
		$this->assertNull( activate_plugin( $plugin, '', true ) );

		$loopback_requested = false;
		add_filter(
			'pre_http_request',
			static function ( $preempt, array $parsed_args, string $url ) use ( &$loopback_requested ) {
				$query_string = wp_parse_url( $url, PHP_URL_QUERY );
				if ( ! is_string( $query_string ) ) {
					return $preempt;
				}
				wp_parse_str( $query_string, $query_args );
				if ( ! isset( $query_args['wp_scrape_key'] ) || ! is_string( $query_args['wp_scrape_key'] ) ) {
					return $preempt;
				}

				$loopback_requested = true;
				return array(
					'body'     => sprintf( '###### wp_scraping_result_start:%1$s ######true###### wp_scraping_result_end:%1$s ######', $query_args['wp_scrape_key'] ),
					'response' => array( 'code' => 200 ),
				);
			},
			10,
			3
		);

		$content = file_get_contents( WP_PLUGIN_DIR . '/' . $plugin );
		$this->assertIsString( $content, "Expected $plugin to exist on disk." );

		$this->assertTrue(
			wp_edit_theme_plugin_file(
				array(
					'plugin'     => $plugin,
					'file'       => $plugin,
					'newcontent' => $content,
					'nonce'      => wp_create_nonce( 'edit-plugin_' . $plugin ),
				)
			)
		);

		$this->assertTrue( $loopback_requested, 'Editing a network-active plugin file should trigger the fatal-error loopback check.' );
	}
}
