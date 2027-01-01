<?php

require_once DIR_TESTROOT . '/includes/class-wp-test-stream.php';

/**
 * @group image
 * @group media
 * @group upload
 */
class Tests_Image_Functions extends WP_UnitTestCase {

	/**
	 * Includes the required files.
	 */
	public function set_up() {
		parent::set_up();

		require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-imagick.php';

		require_once DIR_TESTDATA . '/../includes/mock-image-editor.php';

		// Ensure no legacy / failed tests detritus.
		$folder = get_temp_dir() . 'wordpress-gsoc-flyer*.*';

		foreach ( glob( $folder ) as $file ) {
			unlink( $file );
		}
	}


	/**
	 * Gets the available image editor engine classes.
	 *
	 * @return string[] Available image editor classes; empty array when none are available.
	 */
	private static function get_image_editor_engine_classes() {
		$classes = array( 'WP_Image_Editor_GD', 'WP_Image_Editor_Imagick' );

		foreach ( $classes as $key => $class ) {
			if ( ! call_user_func( array( $class, 'test' ) ) ) {
				// If the image editor isn't available, skip it.
				unset( $classes[ $key ] );
			}
		}

		return $classes;
	}

	/**
	 * Data provider with the available image editor engine classes.
	 *
	 * @return array
	 */
	public static function data_image_editor_engine_classes() {
		return self::text_array_to_dataprovider( self::get_image_editor_engine_classes() );
	}

	/**
	 * Gets the MIME type of a file.
	 *
	 * @param string $filename
	 * @return string
	 */
	protected function get_mime_type( $filename ) {
		$mime_type = '';
		if ( extension_loaded( 'fileinfo' ) ) {
			$finfo     = new finfo();
			$mime_type = $finfo->file( $filename, FILEINFO_MIME );
		}
		if ( false !== strpos( $mime_type, ';' ) ) {
			list( $mime_type, $charset ) = explode( ';', $mime_type, 2 );
		}
		return $mime_type;
	}

	/**
	 * @dataProvider data_file_is_valid_image_positive
	 *
	 * @covers ::file_is_valid_image
	 * @covers ::wp_getimagesize
	 *
	 * @param string $file File name.
	 */
	public function test_file_is_valid_image_positive( $file ) {
		$this->assertTrue(
			file_is_valid_image( DIR_TESTDATA . '/images/' . $file ),
			"file_is_valid_image( '$file' ) should return true."
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_file_is_valid_image_positive() {
		// These are all image files recognized by PHP.
		$files = array(
			'test-image-cmyk.jpg',
			'test-image-grayscale.jpg',
			'test-image.bmp',
			'test-image.gif',
			'test-image.png',
			'test-image.tiff',
			'test-image-lzw.tiff',
			'test-image.jp2',
			'test-image.psd',
			'test-image-zip.tiff',
			'test-image.jpg',
			'test-image.ico',
			'webp-animated.webp',
			'webp-lossless.webp',
			'webp-lossy.webp',
			'webp-transparent.webp',
			'avif-animated.avif',
			'avif-lossless.avif',
			'avif-lossy.avif',
			'avif-transparent.avif',
		);

		return self::text_array_to_dataprovider( $files );
	}

	/**
	 * @dataProvider data_file_is_valid_image_negative
	 *
	 * @covers ::file_is_valid_image
	 * @covers ::wp_getimagesize
	 *
	 * @param string $file File name.
	 */
	public function test_file_is_valid_image_negative( $file ) {
		$this->assertFalse(
			file_is_valid_image( DIR_TESTDATA . '/images/' . $file ),
			"file_is_valid_image( '$file' ) should return false."
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_file_is_valid_image_negative() {
		// These are actually image files but aren't recognized or usable by PHP.
		$files = array(
			'test-image.pct',
			'test-image.tga',
			'test-image.sgi',
		);

		return self::text_array_to_dataprovider( $files );
	}

	/**
	 * @dataProvider data_file_is_displayable_image_positive
	 *
	 * @covers ::file_is_displayable_image
	 *
	 * @param string $file File name.
	 */
	public function test_file_is_displayable_image_positive( $file ) {
		$this->assertTrue(
			file_is_displayable_image( DIR_TESTDATA . '/images/' . $file ),
			"file_is_displayable_image( '$file' ) should return true."
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_file_is_displayable_image_positive() {
		// These are all usable in typical web browsers.
		$files = array(
			'test-image.gif',
			'test-image.png',
			'test-image.jpg',
			'test-image.ico',
		);

		// Add WebP images if the image editor supports them.
		$file   = DIR_TESTDATA . '/images/test-image.webp';
		$editor = wp_get_image_editor( $file );

		if ( ! is_wp_error( $editor ) && $editor->supports_mime_type( 'image/webp' ) ) {
			$files[] = 'webp-animated.webp';
			$files[] = 'webp-lossless.webp';
			$files[] = 'webp-lossy.webp';
			$files[] = 'webp-transparent.webp';
		}

		// Add AVIF images if the image editor supports them.
		$file   = DIR_TESTDATA . '/images/avif-lossless.avif';
		$editor = wp_get_image_editor( $file );

		if ( ! is_wp_error( $editor ) && $editor->supports_mime_type( 'image/avif' ) ) {
			$files[] = 'avif-animated.avif';
			$files[] = 'avif-lossless.avif';
			$files[] = 'avif-lossy.avif';
			$files[] = 'avif-transparent.avif';
		}

		return self::text_array_to_dataprovider( $files );
	}

	/**
	 * @dataProvider data_file_is_displayable_image_negative
	 *
	 * @covers ::file_is_displayable_image
	 *
	 * @param string $file File name.
	 */
	public function test_file_is_displayable_image_negative( $file ) {
		$this->assertFalse(
			file_is_displayable_image( DIR_TESTDATA . '/images/' . $file ),
			"file_is_displayable_image( '$file' ) should return false."
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_file_is_displayable_image_negative() {
		// These are image files but aren't suitable for web pages because of compatibility or size issues.
		$files = array(
			// 'test-image-cmyk.jpg',      Allowed in r9727.
			// 'test-image-grayscale.jpg', Allowed in r9727.
			// 'test-image.bmp',           Allowed in r28589.
			'test-image.pct',
			'test-image.tga',
			'test-image.sgi',
			'test-image.tiff',
			'test-image-lzw.tiff',
			'test-image.jp2',
			'test-image.psd',
			'test-image-zip.tiff',
			'test-image.heic',
		);

		return self::text_array_to_dataprovider( $files );
	}

	/**
	 * @ticket 50833
	 * @requires extension gd
	 */
	public function test_is_gd_image_valid_types() {
		$this->assertTrue( is_gd_image( imagecreate( 5, 5 ) ) );
	}

	/**
	 * @ticket 50833
	 */
	public function test_is_gd_image_invalid_types() {
		$this->assertFalse( is_gd_image( new stdClass() ) );
		$this->assertFalse( is_gd_image( array() ) );
		$this->assertFalse( is_gd_image( null ) );

		$handle = fopen( __FILE__, 'r' );
		$this->assertFalse( is_gd_image( $handle ) );
		fclose( $handle );
	}

	/**
	 * Tests wp_save_image_file() and mime types.
	 *
	 * @dataProvider data_wp_save_image_file
	 *
	 * @ticket 6821
	 * @covers ::wp_save_image_file
	 * @requires extension fileinfo
	 *
	 * @param string $class_name Name of the image editor engine class to be tested.
	 * @param string $mime_type  The mime type to test.
	 */
	public function test_wp_save_image_file( $class_name, $mime_type ) {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		$img    = new $class_name( DIR_TESTDATA . '/images/canola.jpg' );
		$loaded = $img->load();

		$this->assertNotWPError( $loaded, 'Image failed to load - WP_Error returned.' );

		if ( ! $img->supports_mime_type( $mime_type ) ) {
			$this->markTestSkipped(
				sprintf(
					'The %s mime type is not supported by the %s engine.',
					$mime_type,
					str_replace( 'WP_Image_Editor_', '', $class_name )
				)
			);
		}

		// Save the file.
		$file = wp_tempnam();
		$ret  = wp_save_image_file( $file, $img, $mime_type, 1 );

		// Make assertions.
		$this->assertNotWPError( $ret, 'Image failed to save - WP_Error returned.' );
		$this->assertIsArray( $ret, 'Image failed to save - non-array response returned.' );
		$this->assertSame( $mime_type, $this->get_mime_type( $ret['path'] ), 'Mime type of the saved image does not match.' );

		// Clean up.
		unlink( $file );
		unlink( $ret['path'] );
		unset( $img );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_wp_save_image_file() {
		$classes = self::get_image_editor_engine_classes();

		// Mime types.
		$mime_types = array(
			'image/jpeg',
			'image/gif',
			'image/png',
		);

		// Include WebP in tests when platform supports it.
		if ( function_exists( 'imagewebp' ) ) {
			$mime_types[] = 'image/webp';
		}

		$data = array();

		foreach ( $classes as $class ) {
			foreach ( $mime_types as $mime_type ) {
				$data[ $class . '; ' . $mime_type ] = array(
					'class_name' => $class,
					'mime_type'  => $mime_type,
				);
			}
		}

		return $data;
	}

	/**
	 * Tests that wp_save_image_file() throws a deprecated argument notice when passed a GD resource.
	 *
	 * @ticket 6821
	 * @expectedDeprecated wp_save_image_file
	 * @requires function imagejpeg
	 *
	 * @covers ::wp_save_image_file
	 */
	public function test_wp_save_image_file_deprecated_argument_with_gd_resource() {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		// Call wp_save_image_file().
		$file = wp_tempnam();
		$img  = imagecreatefromjpeg( DIR_TESTDATA . '/images/canola.jpg' );
		$ret  = wp_save_image_file( $file, $img, 'image/jpeg', 1 );

		if ( PHP_VERSION_ID < 80000 ) { // imagedestroy() has no effect as of PHP 8.0.
			imagedestroy( $img );
		}

		unlink( $file );

		$this->assertTrue( $ret, 'Image failed to save.' );
	}

	/**
	 * Tests that `wp_image_editor()` applies 'image_edit_thumbnails_separately' filters.
	 *
	 * @ticket 53161
	 *
	 * @covers ::wp_image_editor
	 */
	public function test_wp_image_editor_should_apply_image_edit_thumbnails_separately_filters() {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		$id = $this->create_image_editor_test_attachment();

		$filter = new MockAction();
		add_filter( 'image_edit_thumbnails_separately', array( &$filter, 'filter' ) );

		ob_start();
		wp_image_editor( $id );
		ob_end_clean();

		$this->assertSame( 1, $filter->get_call_count() );
	}

	/**
	 * Tests that `wp_image_editor()` conditionally outputs markup for editing thumbnails separately
	 * based on the result of applying 'image_edit_thumbnails_separately' filters.
	 *
	 * @ticket 53161
	 *
	 * @covers ::wp_image_editor
	 *
	 * @dataProvider data_wp_image_editor_should_respect_image_edit_thumbnails_separately_filters
	 *
	 * @param string $callback The name of the callback for the 'image_edit_thumbnails_separately' hook.
	 * @param bool   $expected Whether the markup should be output.
	 */
	public function test_wp_image_editor_should_respect_image_edit_thumbnails_separately_filters( $callback, $expected ) {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		$id = $this->create_image_editor_test_attachment();

		add_filter( 'image_edit_thumbnails_separately', $callback );

		ob_start();
		wp_image_editor( $id );
		$actual = ob_get_clean();

		if ( $expected ) {
			$this->assertStringContainsString(
				'imgedit-applyto',
				$actual,
				'The markup should have been output.'
			);
		} else {
			$this->assertStringNotContainsString(
				'imgedit-applyto',
				$actual,
				'The markup should not have been output.'
			);
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_wp_image_editor_should_respect_image_edit_thumbnails_separately_filters() {
		return array(
			'true'  => array(
				'callback' => '__return_true',
				'expected' => true,
			),
			'false' => array(
				'callback' => '__return_false',
				'expected' => false,
			),
		);
	}

	/**
	 * Creates a minimal image attachment for wp_image_editor() filter tests.
	 *
	 * Uses static metadata instead of generating real thumbnails. A thumbnail
	 * size entry is needed for the imgedit-applyto section to render.
	 *
	 * @return int Attachment post ID.
	 */
	private function create_image_editor_test_attachment() {
		$attachment_id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => DIR_TESTDATA . '/images/canola.jpg',
			)
		);

		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'width'  => 640,
				'height' => 480,
				'file'   => 'canola.jpg',
				'sizes'  => array(
					'thumbnail' => array(
						'file'      => 'canola-150x150.jpg',
						'width'     => 150,
						'height'    => 150,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);

		return $attachment_id;
	}

	/**
	 * Tests that a passed mime type overrides the extension in the filename when saving an image.
	 *
	 * @dataProvider data_image_editor_engine_classes
	 *
	 * @ticket 6821
	 * @covers WP_Image_Editor::get_mime_type
	 * @covers WP_Image_Editor::get_output_format
	 * @requires extension fileinfo
	 *
	 * @param string $class_name Name of the image editor engine class to be tested.
	 */
	public function test_mime_overrides_filename_when_saving_an_image( $class_name ) {
		$img    = new $class_name( DIR_TESTDATA . '/images/canola.jpg' );
		$loaded = $img->load();

		$this->assertNotWPError( $loaded, 'Image failed to load - WP_Error returned.' );

		// Save the file.
		$mime_type = 'image/gif';
		$file      = wp_tempnam( 'tmp.jpg' );
		$ret       = $img->save( $file, $mime_type );

		// Make assertions.
		$this->assertNotWPError( $ret, 'Image failed to save - WP_Error returned.' );
		$this->assertIsArray( $ret, 'Image failed to save - non-array response returned.' );
		$this->assertSame( $mime_type, $this->get_mime_type( $ret['path'] ), 'Mime type of the saved image did not override file name.' );

		// Clean up.
		unlink( $file );
		unlink( $ret['path'] );
		unset( $img );
	}

	/**
	 * Tests that mime types are correctly inferred from file extensions when saving an image.
	 *
	 * @dataProvider data_inferred_mime_types_when_saving_an_image
	 *
	 * @ticket 6821
	 * @covers WP_Image_Editor::get_mime_type
	 * @covers WP_Image_Editor::get_output_format
	 * @requires extension fileinfo
	 *
	 * @param string $class_name Name of the image editor engine class to be tested.
	 * @param string $extension  File extension.
	 * @param string $mime_type  The mime type to test.
	 */
	public function test_inferred_mime_types_when_saving_an_image( $class_name, $extension, $mime_type ) {
		$img    = new $class_name( DIR_TESTDATA . '/images/canola.jpg' );
		$loaded = $img->load();

		$this->assertNotWPError( $loaded, 'Image failed to load - WP_Error returned.' );

		if ( ! $img->supports_mime_type( $mime_type ) ) {
			$this->markTestSkipped(
				sprintf(
					'The %s mime type is not supported by the %s engine.',
					$mime_type,
					str_replace( 'WP_Image_Editor_', '', $class_name )
				)
			);
		}

		// Save the file.
		$temp = get_temp_dir();
		$file = wp_unique_filename( $temp, uniqid() . ".$extension" );
		$ret  = $img->save( trailingslashit( $temp ) . $file );

		// Make assertions.
		$this->assertNotWPError( $ret, 'Image failed to save - WP Error returned.' );
		$this->assertIsArray( $ret, 'Image failed to save - non-array response returned.' );
		$this->assertSame( $mime_type, $this->get_mime_type( $ret['path'] ), 'Mime type of the saved image was not inferred correctly.' );

		// Clean up.
		unlink( $ret['path'] );
		unset( $img );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_inferred_mime_types_when_saving_an_image() {
		$classes = self::get_image_editor_engine_classes();

		// Mime types.
		$mime_types = array(
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'jpe'  => 'image/jpeg',
			'gif'  => 'image/gif',
			'png'  => 'image/png',
			'webp' => 'image/webp',
			'unk'  => 'image/jpeg', // Default, unknown.
		);

		$data = array();

		foreach ( $classes as $class ) {
			foreach ( $mime_types as $ext => $mime_type ) {
				$data[ $class . '; Extension: ' . $ext . '; Mime type: ' . $mime_type ] = array(
					'class_name' => $class,
					'extension'  => $ext,
					'mime_type'  => $mime_type,
				);
			}
		}

		return $data;
	}

	/**
	 * Tests that the deprecated wp_load_image() function fails when loading a directory.
	 *
	 * @ticket 17814
	 * @covers ::wp_load_image
	 * @expectedDeprecated wp_load_image
	 */
	public function test_wp_load_image_should_fail_with_error_message_when_loading_a_directory() {
		$editor = wp_load_image( DIR_TESTDATA );
		$this->assertIsString( $editor );
	}

	/**
	 * Tests that the wp_get_image_editor() function fails when loading a directory.
	 *
	 * @ticket 17814
	 * @covers ::wp_get_image_editor
	 */
	public function test_wp_get_image_editor_should_fail_with_wp_error_object_when_loading_a_directory() {
		$editor = wp_get_image_editor( DIR_TESTDATA );
		$this->assertWPError( $editor );
	}

	/**
	 * Tests that the load() method in an image editor class fails when loading a directory.
	 *
	 * @dataProvider data_image_editor_engine_classes
	 *
	 * @ticket 17814
	 * @covers WP_Image_Editor_GD::load
	 * @covers WP_Image_Editor_Imagick::load
	 *
	 * @param string $class_name Name of the image editor engine class to be tested.
	 */
	public function test_image_editor_classes_should_fail_with_wp_error_object_when_loading_a_directory( $class_name ) {
		$editor = new $class_name( DIR_TESTDATA );
		$loaded = $editor->load();

		$this->assertWPError( $loaded, 'Loading a directory did not result in a WP_Error.' );
		$this->assertSame( 'error_loading_image', $loaded->get_error_code(), 'Error code from WP_Error did not match expectation.' );
	}

	/**
	 * @covers ::wp_crop_image
	 * @requires function imagejpeg
	 */
	public function test_wp_crop_image_with_file() {
		$file = wp_crop_image(
			DIR_TESTDATA . '/images/canola.jpg',
			0,
			0,
			100,
			100,
			100,
			100
		);
		$this->assertNotWPError( $file, 'Cropping the image resulted in a WP_Error.' );
		$this->assertFileExists( $file, "The file $file does not exist." );

		$image = wp_get_image_editor( $file );
		$size  = $image->get_size();

		$this->assertSame( 100, $size['height'], 'Cropped image height does not match expectation.' );
		$this->assertSame( 100, $size['width'], 'Cropped image width does not match expectation.' );

		unlink( $file );
	}

	/**
	 * @covers ::wp_crop_image
	 * @requires function imagejpeg
	 * @requires extension openssl
	 */
	public function test_wp_crop_image_with_url() {
		stream_wrapper_unregister( 'https' );
		stream_wrapper_register( 'https', 'WP_Test_Stream_Http_Mock' );
		WP_Test_Stream::$data['s.w.org']['/screenshots/3.9/dashboard.png'] = file_get_contents( DIR_TESTDATA . '/images/canola.jpg' );

		try {
			$file = wp_crop_image(
				'https://s.w.org/screenshots/3.9/dashboard.png',
				0,
				0,
				100,
				100,
				100,
				100,
				false,
				DIR_TESTDATA . '/images/' . __FUNCTION__ . '.png'
			);
		} finally {
			stream_wrapper_restore( 'https' );
			WP_Test_Stream::$data = array();
		}

		$this->assertNotWPError( $file, 'Cropping the image resulted in a WP_Error.' );
		$this->assertFileExists( $file, "The file $file does not exist." );

		$image = wp_get_image_editor( $file );
		$size  = $image->get_size();

		$this->assertSame( 100, $size['height'], 'Cropped image height does not match expectation.' );
		$this->assertSame( 100, $size['width'], 'Cropped image width does not match expectation.' );

		unlink( $file );
	}

	/**
	 * @covers ::wp_crop_image
	 */
	public function test_wp_crop_image_should_fail_with_wp_error_object_if_file_does_not_exist() {
		$file = wp_crop_image(
			DIR_TESTDATA . '/images/canoladoesnotexist.jpg',
			0,
			0,
			100,
			100,
			100,
			100
		);
		$this->assertWPError( $file );
	}

	/**
	 * @covers ::wp_crop_image
	 * @requires extension openssl
	 */
	public function test_wp_crop_image_should_fail_with_wp_error_object_if_url_does_not_exist() {
		stream_wrapper_unregister( 'https' );
		stream_wrapper_register( 'https', 'WP_Test_Stream_Http_Mock' );

		try {
			$file = wp_crop_image(
				'https://wordpress.org/screenshots/3.9/canoladoesnotexist.jpg',
				0,
				0,
				100,
				100,
				100,
				100
			);
		} finally {
			stream_wrapper_restore( 'https' );
		}

		$this->assertWPError( $file );
		$this->assertSame( 'error_loading_image', $file->get_error_code() );
	}

	/**
	 * @ticket 23325
	 * @covers ::wp_crop_image
	 */
	public function test_wp_crop_image_should_fail_with_wp_error_object_if_there_was_an_error_on_saving() {
		WP_Image_Editor_Mock::$save_return = new WP_Error();

		add_filter(
			'wp_image_editors',
			static function ( $editors ) {
				return array( 'WP_Image_Editor_Mock' );
			}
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
		$this->assertWPError( $file );

		WP_Image_Editor_Mock::$save_return = array();
	}

	/**
	 * @ticket 55403
	 * @covers ::wp_crop_image
	 */
	public function test_wp_crop_image_should_return_correct_file_extension_if_output_format_was_modified() {
		add_filter(
			'image_editor_output_format',
			static function () {
				return array_fill_keys( array( 'image/jpg', 'image/jpeg', 'image/png' ), 'image/webp' );
			}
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

		$this->assertNotWPError( $file, 'Cropping the image resulted in a WP_Error.' );
		$this->assertFileExists( $file, "The file $file does not exist." );

		unlink( $file );
	}

	/**
	 * @ticket 31050
	 */
	public function test_wp_generate_attachment_metadata_pdf() {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'application/pdf' ) ) ) {
			$this->markTestSkipped( 'Rendering PDFs is not supported on this system.' );
		}

		$orig_file = DIR_TESTDATA . '/images/wordpress-gsoc-flyer.pdf';
		$test_file = get_temp_dir() . 'wordpress-gsoc-flyer.pdf';
		copy( $orig_file, $test_file );

		$editor = wp_get_image_editor( $test_file );
		if ( is_wp_error( $editor ) ) {
			$this->markTestSkipped( $editor->get_error_message() );
		}

		$attachment_id = self::factory()->attachment->create_object(
			$test_file,
			0,
			array(
				'post_mime_type' => 'application/pdf',
			)
		);

		$this->assertNotWPError( $attachment_id, 'Could not create attachment - WP_Error returned.' );
		$this->assertIsInt( $attachment_id, 'Could not create attachment - non-integer response returned.' );

		$temp_dir = get_temp_dir();

		$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );

		$expected = array(
			'sizes'    => array(
				'full'      => array(
					'file'      => 'wordpress-gsoc-flyer-pdf.jpg',
					'width'     => 1088,
					'height'    => 1408,
					'mime-type' => 'image/jpeg',
					'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf.jpg' ),
				),
				'medium'    => array(
					'file'      => 'wordpress-gsoc-flyer-pdf-232x300.jpg',
					'width'     => 232,
					'height'    => 300,
					'mime-type' => 'image/jpeg',
					'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf-232x300.jpg' ),
				),
				'large'     => array(
					'file'      => 'wordpress-gsoc-flyer-pdf-791x1024.jpg',
					'width'     => 791,
					'height'    => 1024,
					'mime-type' => 'image/jpeg',
					'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf-791x1024.jpg' ),
				),
				'thumbnail' => array(
					'file'      => 'wordpress-gsoc-flyer-pdf-116x150.jpg',
					'width'     => 116,
					'height'    => 150,
					'mime-type' => 'image/jpeg',
					'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf-116x150.jpg' ),
				),
			),
			'filesize' => wp_filesize( $test_file ),
		);

		$this->assertSame( $expected, $metadata );

		unlink( $test_file );
		foreach ( $metadata['sizes'] as $size ) {
			unlink( $temp_dir . $size['file'] );
		}
	}

	/**
	 * Tests crop setting for PDF.
	 *
	 * @ticket 43226
	 */
	public function test_crop_setting_for_pdf() {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'application/pdf' ) ) ) {
			$this->markTestSkipped( 'Rendering PDFs is not supported on this system.' );
		}

		update_option( 'medium_crop', 1 );

		$orig_file = DIR_TESTDATA . '/images/wordpress-gsoc-flyer.pdf';
		$test_file = get_temp_dir() . 'wordpress-gsoc-flyer.pdf';
		copy( $orig_file, $test_file );

		$editor = wp_get_image_editor( $test_file );
		if ( is_wp_error( $editor ) ) {
			$this->markTestSkipped( $editor->get_error_message() );
		}

		$attachment_id = self::factory()->attachment->create_object(
			$test_file,
			0,
			array(
				'post_mime_type' => 'application/pdf',
			)
		);

		$this->assertNotWPError( $attachment_id, 'Could not create attachment - WP_Error returned.' );
		$this->assertIsInt( $attachment_id, 'Could not create attachment - non-integer response returned.' );

		$temp_dir = get_temp_dir();

		$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );

		$expected = array(
			'sizes'    => array(
				'full'      => array(
					'file'      => 'wordpress-gsoc-flyer-pdf.jpg',
					'width'     => 1088,
					'height'    => 1408,
					'mime-type' => 'image/jpeg',
					'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf.jpg' ),
				),
				'medium'    => array(
					'file'      => 'wordpress-gsoc-flyer-pdf-300x300.jpg',
					'width'     => 300,
					'height'    => 300,
					'mime-type' => 'image/jpeg',
					'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf-300x300.jpg' ),
				),
				'large'     => array(
					'file'      => 'wordpress-gsoc-flyer-pdf-791x1024.jpg',
					'width'     => 791,
					'height'    => 1024,
					'mime-type' => 'image/jpeg',
					'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf-791x1024.jpg' ),
				),
				'thumbnail' => array(
					'file'      => 'wordpress-gsoc-flyer-pdf-116x150.jpg',
					'width'     => 116,
					'height'    => 150,
					'mime-type' => 'image/jpeg',
					'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf-116x150.jpg' ),
				),
			),
			'filesize' => wp_filesize( $test_file ),
		);

		$this->assertSame( $expected, $metadata );

		unlink( $test_file );
		foreach ( $metadata['sizes'] as $size ) {
			unlink( $temp_dir . $size['file'] );
		}
	}

	/**
	 * @ticket 39231
	 */
	public function test_fallback_intermediate_image_sizes() {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'application/pdf' ) ) ) {
			$this->markTestSkipped( 'Rendering PDFs is not supported on this system.' );
		}

		$orig_file = DIR_TESTDATA . '/images/wordpress-gsoc-flyer.pdf';
		$test_file = get_temp_dir() . 'wordpress-gsoc-flyer.pdf';
		copy( $orig_file, $test_file );

		$editor = wp_get_image_editor( $test_file );
		if ( is_wp_error( $editor ) ) {
			$this->markTestSkipped( $editor->get_error_message() );
		}

		$attachment_id = self::factory()->attachment->create_object(
			$test_file,
			0,
			array(
				'post_mime_type' => 'application/pdf',
			)
		);

		$this->assertNotWPError( $attachment_id, 'Could not create attachment - WP_Error returned.' );
		$this->assertIsInt( $attachment_id, 'Could not create attachment - non-integer response returned.' );

		add_image_size( 'test-size', 100, 100 );
		add_filter( 'fallback_intermediate_image_sizes', array( $this, 'filter_fallback_intermediate_image_sizes' ), 10, 2 );

		$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );

		$temp_dir = get_temp_dir();

		$expected = array(
			'file'      => 'wordpress-gsoc-flyer-pdf-77x100.jpg',
			'width'     => 77,
			'height'    => 100,
			'mime-type' => 'image/jpeg',
			'filesize'  => wp_filesize( $temp_dir . 'wordpress-gsoc-flyer-pdf-77x100.jpg' ),
		);

		// Different environments produce slightly different filesize results.
		$this->assertSame( $metadata['sizes']['test-size'], $expected );

		$this->assertArrayHasKey( 'test-size', $metadata['sizes'], 'The `test-size` was not added to the metadata.' );
		$this->assertSame( $expected, $metadata['sizes']['test-size'] );

		remove_image_size( 'test-size' );
		remove_filter( 'fallback_intermediate_image_sizes', array( $this, 'filter_fallback_intermediate_image_sizes' ), 10 );

		unlink( $test_file );
		foreach ( $metadata['sizes'] as $size ) {
			unlink( $temp_dir . $size['file'] );
		}
	}

	public function filter_fallback_intermediate_image_sizes( $fallback_sizes, $metadata ) {
		// Add the 'test-size' to the list of fallback sizes.
		$fallback_sizes[] = 'test-size';

		return $fallback_sizes;
	}

	/**
	 * Tests that PDF preview does not overwrite existing JPEG.
	 *
	 * @ticket 39875
	 */
	public function test_pdf_preview_doesnt_overwrite_existing_jpeg() {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'application/pdf' ) ) ) {
			$this->markTestSkipped( 'Rendering PDFs is not supported on this system.' );
		}

		$temp_dir = get_temp_dir();

		// Dummy JPEGs.
		$jpg1_path = $temp_dir . 'test.jpg'; // Straight.
		file_put_contents( $jpg1_path, 'asdf' );
		$jpg2_path = $temp_dir . 'test-pdf.jpg'; // With PDF marker.
		file_put_contents( $jpg2_path, 'fdsa' );

		// PDF with same name as JPEG.
		$pdf_path = $temp_dir . 'test.pdf';
		copy( DIR_TESTDATA . '/images/wordpress-gsoc-flyer.pdf', $pdf_path );

		$editor = wp_get_image_editor( $pdf_path );
		if ( is_wp_error( $editor ) ) {
			$this->markTestSkipped( $editor->get_error_message() );
		}

		$attachment_id = self::factory()->attachment->create_object(
			$pdf_path,
			0,
			array(
				'post_mime_type' => 'application/pdf',
			)
		);

		$metadata     = wp_generate_attachment_metadata( $attachment_id, $pdf_path );
		$preview_path = $temp_dir . $metadata['sizes']['full']['file'];

		// PDF preview didn't overwrite PDF.
		$this->assertNotSame( $pdf_path, $preview_path );
		// PDF preview didn't overwrite JPG with same name.
		$this->assertNotSame( $jpg1_path, $preview_path );
		$this->assertSame( 'asdf', file_get_contents( $jpg1_path ) );
		// PDF preview didn't overwrite PDF preview with same name.
		$this->assertNotSame( $jpg2_path, $preview_path );
		$this->assertSame( 'fdsa', file_get_contents( $jpg2_path ) );

		// Cleanup.
		unlink( $jpg1_path );
		unlink( $jpg2_path );
		unlink( $pdf_path );
		foreach ( $metadata['sizes'] as $size ) {
			unlink( $temp_dir . $size['file'] );
		}
	}

	/**
	 * Disables the specified default intermediate image sizes by setting their
	 * width and height options to 0.
	 *
	 * @param string[] $sizes Default image size names to disable.
	 */
	private function disable_default_intermediate_image_sizes( array $sizes = array( 'thumbnail', 'medium', 'large' ) ) {
		foreach ( $sizes as $size ) {
			update_option( "{$size}_size_w", 0 );
			update_option( "{$size}_size_h", 0 );
		}
	}

	/**
	 * Copies the test PDF fixture to a destination path and skips the test if
	 * the current environment cannot render PDFs.
	 *
	 * @param string $destination Destination path for the copied PDF.
	 */
	private function prepare_pdf_test_file( $destination ) {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'application/pdf' ) ) ) {
			$this->markTestSkipped( 'Rendering PDFs is not supported on this system.' );
		}

		copy( DIR_TESTDATA . '/images/wordpress-gsoc-flyer.pdf', $destination );

		$editor = wp_get_image_editor( $destination );
		if ( is_wp_error( $editor ) ) {
			unlink( $destination );
			$this->markTestSkipped( $editor->get_error_message() );
		}
		unset( $editor );
	}

	/**
	 * Tests that a full-size PDF preview is generated when all default intermediate
	 * image sizes are disabled in Media settings, and works in Media Library, REST API,
	 * and attachment deletion.
	 *
	 * @ticket 64593
	 */
	public function test_wp_generate_attachment_metadata_pdf_without_intermediate_sizes() {
		$this->disable_default_intermediate_image_sizes();

		$upload_dir = wp_upload_dir();
		$test_file  = path_join( $upload_dir['path'], wp_unique_filename( $upload_dir['path'], 'wordpress-gsoc-flyer.pdf' ) );
		$this->prepare_pdf_test_file( $test_file );

		$attachment_id = 0;

		try {
			$attachment_id = self::factory()->attachment->create_object(
				$test_file,
				0,
				array(
					'post_mime_type' => 'application/pdf',
				)
			);

			$this->assertNotWPError( $attachment_id, 'Could not create attachment - WP_Error returned.' );
			$this->assertIsInt( $attachment_id, 'Could not create attachment - non-integer response returned.' );

			$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );
			wp_update_attachment_metadata( $attachment_id, $metadata );

			$this->assertArrayHasKey( 'sizes', $metadata, 'PDF metadata should include sizes when intermediate sizes are disabled.' );
			$this->assertSame( array( 'full' ), array_keys( $metadata['sizes'] ), 'Only the full PDF preview should be generated.' );

			$preview_file = path_join( $upload_dir['path'], $metadata['sizes']['full']['file'] );
			$this->assertFileExists( $preview_file, 'The full PDF preview JPEG should exist on disk.' );
			$this->assertSame( 1088, $metadata['sizes']['full']['width'] );
			$this->assertSame( 1408, $metadata['sizes']['full']['height'] );
			$this->assertSame( 'image/jpeg', $metadata['sizes']['full']['mime-type'] );
			$this->assertSame( wp_filesize( $preview_file ), $metadata['sizes']['full']['filesize'] );
			$this->assertSame( wp_filesize( $test_file ), $metadata['filesize'] );

			// Verify image_downsize() / wp_get_attachment_image_src() for full and intermediate size requests.
			$image_src = wp_get_attachment_image_src( $attachment_id, 'full' );
			$this->assertIsArray( $image_src );
			$this->assertStringEndsWith( $metadata['sizes']['full']['file'], $image_src[0] );
			$this->assertSame( 1088, $image_src[1] );
			$this->assertSame( 1408, $image_src[2] );

			$thumb_src = wp_get_attachment_image_src( $attachment_id, 'thumbnail' );
			$this->assertIsArray( $thumb_src );
			$this->assertStringEndsWith( $metadata['sizes']['full']['file'], $thumb_src[0] );
			$this->assertFalse( $thumb_src[3] );

			// Verify Media Library JS payload.
			$js_data = wp_prepare_attachment_for_js( $attachment_id );
			$this->assertArrayHasKey( 'sizes', $js_data );
			$this->assertSame( array( 'full' ), array_keys( $js_data['sizes'] ) );
			$this->assertStringEndsWith( $metadata['sizes']['full']['file'], $js_data['sizes']['full']['url'] );

			// Verify REST API media_details.sizes.full.
			$rest_response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/media/' . $attachment_id ) );
			$rest_data     = $rest_response->get_data();
			$this->assertSame( 200, $rest_response->get_status() );
			$this->assertArrayHasKey( 'sizes', $rest_data['media_details'] );
			$this->assertSame( array( 'full' ), array_keys( $rest_data['media_details']['sizes'] ) );
			$this->assertStringEndsWith( $metadata['sizes']['full']['file'], $rest_data['media_details']['sizes']['full']['source_url'] );

			// Verify derived preview file is removed on permanent deletion.
			wp_delete_attachment( $attachment_id, true );
			$this->assertFileDoesNotExist( $preview_file, 'The derived PDF preview JPEG should be deleted with the attachment.' );
		} finally {
			if ( $attachment_id && get_post( $attachment_id ) ) {
				wp_delete_attachment( $attachment_id, true );
			}
			if ( file_exists( $test_file ) ) {
				unlink( $test_file );
			}
		}
	}

	/**
	 * Tests that generating a full-size PDF preview without intermediate sizes
	 * does not overwrite an existing JPEG file with the same base name.
	 *
	 * @ticket 64593
	 */
	public function test_wp_generate_attachment_metadata_pdf_without_intermediate_sizes_preserves_existing_file() {
		$this->disable_default_intermediate_image_sizes();

		$temp_dir      = get_temp_dir();
		$test_file     = $temp_dir . 'wordpress-gsoc-flyer-existing.pdf';
		$existing_jpeg = $temp_dir . 'wordpress-gsoc-flyer-existing-pdf.jpg';
		$this->prepare_pdf_test_file( $test_file );

		file_put_contents( $existing_jpeg, 'existing-jpeg-sentinel' );

		$metadata = array();

		try {
			$attachment_id = self::factory()->attachment->create_object(
				$test_file,
				0,
				array(
					'post_mime_type' => 'application/pdf',
				)
			);

			$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );

			$this->assertArrayHasKey( 'sizes', $metadata );
			$this->assertSame( array( 'full' ), array_keys( $metadata['sizes'] ) );
			$this->assertNotSame( basename( $existing_jpeg ), $metadata['sizes']['full']['file'] );
			$this->assertSame( 'existing-jpeg-sentinel', file_get_contents( $existing_jpeg ) );
			$this->assertFileExists( $temp_dir . $metadata['sizes']['full']['file'] );
		} finally {
			if ( file_exists( $existing_jpeg ) ) {
				unlink( $existing_jpeg );
			}
			if ( ! empty( $metadata['sizes']['full']['file'] ) ) {
				$generated = $temp_dir . $metadata['sizes']['full']['file'];
				if ( file_exists( $generated ) ) {
					unlink( $generated );
				}
			}
			if ( file_exists( $test_file ) ) {
				unlink( $test_file );
			}
		}
	}

	/**
	 * Tests that PDF preview generation still creates enabled sizes when intermediate
	 * image sizes are only partially disabled.
	 *
	 * @ticket 64593
	 */
	public function test_wp_generate_attachment_metadata_pdf_with_partially_disabled_intermediate_sizes() {
		$this->disable_default_intermediate_image_sizes( array( 'thumbnail', 'large' ) );

		$temp_dir  = get_temp_dir();
		$test_file = $temp_dir . 'wordpress-gsoc-flyer-partial.pdf';
		$this->prepare_pdf_test_file( $test_file );

		$metadata = array();

		try {
			$attachment_id = self::factory()->attachment->create_object(
				$test_file,
				0,
				array(
					'post_mime_type' => 'application/pdf',
				)
			);

			$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );

			$this->assertArrayHasKey( 'sizes', $metadata );
			$this->assertSameSets( array( 'full', 'medium' ), array_keys( $metadata['sizes'] ) );
		} finally {
			if ( file_exists( $test_file ) ) {
				unlink( $test_file );
			}
			if ( ! empty( $metadata['sizes'] ) ) {
				foreach ( $metadata['sizes'] as $size ) {
					$size_path = $temp_dir . $size['file'];
					if ( file_exists( $size_path ) ) {
						unlink( $size_path );
					}
				}
			}
		}
	}

	/**
	 * Tests that PDF preview generation is skipped when size filters return an empty
	 * list or only unregistered size names.
	 *
	 * @ticket 64593
	 *
	 * @dataProvider data_pdf_preview_skipped_by_size_filters
	 *
	 * @param string   $hook  Filter hook name.
	 * @param string[] $sizes Size names returned by the filter.
	 */
	public function test_wp_generate_attachment_metadata_pdf_skipped_by_size_filters( $hook, $sizes ) {
		$temp_dir     = get_temp_dir();
		$test_file    = $temp_dir . 'wordpress-gsoc-flyer-filtered.pdf';
		$preview_file = $temp_dir . 'wordpress-gsoc-flyer-filtered-pdf.jpg';
		$this->prepare_pdf_test_file( $test_file );

		$filter = static function () use ( $sizes ) {
			return $sizes;
		};
		add_filter( $hook, $filter );

		try {
			$attachment_id = self::factory()->attachment->create_object(
				$test_file,
				0,
				array(
					'post_mime_type' => 'application/pdf',
				)
			);

			$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );

			$this->assertArrayNotHasKey( 'sizes', $metadata, "No PDF preview sizes should be generated for {$hook}." );
			$this->assertFileDoesNotExist( $preview_file );
			$this->assertSame( wp_filesize( $test_file ), $metadata['filesize'] );
		} finally {
			remove_filter( $hook, $filter );
			if ( file_exists( $preview_file ) ) {
				unlink( $preview_file );
			}
			if ( file_exists( $test_file ) ) {
				unlink( $test_file );
			}
		}
	}

	/**
	 * Data provider for `test_wp_generate_attachment_metadata_pdf_skipped_by_size_filters()`.
	 *
	 * @return array[]
	 */
	public function data_pdf_preview_skipped_by_size_filters() {
		return array(
			'empty fallback_intermediate_image_sizes' => array(
				'fallback_intermediate_image_sizes',
				array(),
			),
			'empty intermediate_image_sizes'          => array(
				'intermediate_image_sizes',
				array(),
			),
			'unregistered fallback_intermediate_image_sizes' => array(
				'fallback_intermediate_image_sizes',
				array( 'nonexistent_size' ),
			),
		);
	}

	/**
	 * Tests that PDF metadata generation still succeeds cleanly without previews when
	 * the available image editor does not support PDFs and intermediate sizes are disabled.
	 *
	 * @ticket 64593
	 */
	public function test_wp_generate_attachment_metadata_pdf_without_intermediate_sizes_and_unsupported_editor() {
		$this->disable_default_intermediate_image_sizes();

		$temp_dir  = get_temp_dir();
		$test_file = $temp_dir . 'wordpress-gsoc-flyer-gd.pdf';
		copy( DIR_TESTDATA . '/images/wordpress-gsoc-flyer.pdf', $test_file );

		$gd_only = static function () {
			return array( 'WP_Image_Editor_GD' );
		};
		add_filter( 'wp_image_editors', $gd_only );

		try {
			$attachment_id = self::factory()->attachment->create_object(
				$test_file,
				0,
				array(
					'post_mime_type' => 'application/pdf',
				)
			);

			$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );

			$this->assertArrayNotHasKey( 'sizes', $metadata );
			$this->assertSame( wp_filesize( $test_file ), $metadata['filesize'] );
		} finally {
			remove_filter( 'wp_image_editors', $gd_only );
			if ( file_exists( $test_file ) ) {
				unlink( $test_file );
			}
		}
	}

	/**
	 * Tests that conventional image uploads are unaffected when intermediate sizes are disabled.
	 *
	 * @ticket 64593
	 */
	public function test_wp_generate_attachment_metadata_image_without_intermediate_sizes() {
		$this->disable_default_intermediate_image_sizes();

		$upload_dir = wp_upload_dir();
		$test_file  = path_join( $upload_dir['path'], wp_unique_filename( $upload_dir['path'], 'canola-64593.jpg' ) );
		copy( DIR_TESTDATA . '/images/canola.jpg', $test_file );

		$attachment_id = 0;

		try {
			$attachment_id = self::factory()->attachment->create_object(
				$test_file,
				0,
				array(
					'post_mime_type' => 'image/jpeg',
				)
			);

			$metadata = wp_generate_attachment_metadata( $attachment_id, $test_file );

			$this->assertSame( 640, $metadata['width'] );
			$this->assertSame( 480, $metadata['height'] );
			$this->assertArrayHasKey( 'sizes', $metadata );
			$this->assertArrayNotHasKey( 'thumbnail', $metadata['sizes'] );
			$this->assertArrayNotHasKey( 'medium', $metadata['sizes'] );
			$this->assertArrayNotHasKey( 'large', $metadata['sizes'] );
		} finally {
			if ( $attachment_id && get_post( $attachment_id ) ) {
				wp_delete_attachment( $attachment_id, true );
			}
			if ( file_exists( $test_file ) ) {
				unlink( $test_file );
			}
		}
	}

	/**
	 * Tests that wp_exif_frac2dec() properly handles edge cases
	 * and always returns an int or float, or 0 for failures.
	 *
	 * @param mixed     $fraction The fraction to convert.
	 * @param int|float $expect   The expected result.
	 *
	 * @ticket 54385
	 * @dataProvider data_wp_exif_frac2dec
	 *
	 * @covers ::wp_exif_frac2dec
	 */
	public function test_wp_exif_frac2dec( $fraction, $expect ) {
		$this->assertSame( $expect, wp_exif_frac2dec( $fraction ) );
	}

	/**
	 * Data provider for testing `wp_exif_frac2dec()`.
	 *
	 * @return array
	 */
	public static function data_wp_exif_frac2dec() {
		return array(
			'invalid input: null'              => array(
				'fraction' => null,
				'expect'   => 0,
			),
			'invalid input: boolean true'      => array(
				'fraction' => null,
				'expect'   => 0,
			),
			'invalid input: empty array value' => array(
				'fraction' => array(),
				'expect'   => 0,
			),
			'input is already integer'         => array(
				'fraction' => 12,
				'expect'   => 12,
			),
			'input is already float'           => array(
				'fraction' => 10.123,
				'expect'   => 10.123,
			),
			'string input is not a fraction - no slash, not numeric' => array(
				'fraction' => '123notafraction',
				'expect'   => 0,
			),
			'string input is not a fraction - no slash, numeric integer' => array(
				'fraction' => '48',
				'expect'   => 48.0,
			),
			'string input is not a fraction - no slash, numeric integer (integer 0)' => array(
				'fraction' => '0',
				'expect'   => 0.0,
			),
			'string input is not a fraction - no slash, octal numeric integer' => array(
				'fraction' => '010',
				'expect'   => 10.0,
			),
			'string input is not a fraction - no slash, numeric float (float 0)' => array(
				'fraction' => '0.0',
				'expect'   => 0.0,
			),
			'string input is not a fraction - no slash, numeric float (typical fnumber)' => array(
				'fraction' => '4.8',
				'expect'   => 4.8,
			),
			'string input is not a fraction - more than 1 slash with text' => array(
				'fraction' => 'path/to/file',
				'expect'   => 0,
			),
			'string input is not a fraction - more than 1 slash with numbers' => array(
				'fraction' => '1/2/3',
				'expect'   => 0,
			),
			'string input is not a fraction - only a slash' => array(
				'fraction' => '/',
				'expect'   => 0,
			),
			'string input is not a fraction - only slashes' => array(
				'fraction' => '///',
				'expect'   => 0,
			),
			'string input is not a fraction - left/right is not numeric' => array(
				'fraction' => 'path/to',
				'expect'   => 0,
			),
			'string input is not a fraction - left is not numeric' => array(
				'fraction' => 'path/10',
				'expect'   => 0,
			),
			'string input is not a fraction - right is not numeric' => array(
				'fraction' => '0/abc',
				'expect'   => 0,
			),
			'division by zero is prevented 1'  => array(
				'fraction' => '0/0',
				'expect'   => 0,
			),
			'division by zero is prevented 2'  => array(
				'fraction' => '100/0.0',
				'expect'   => 0,
			),
			'typical focal length'             => array(
				'fraction' => '37 mm',
				'expect'   => 0,
			),
			'typical exposure time'            => array(
				'fraction' => '1/350',
				'expect'   => 0.002857142857142857,
			),
			'valid fraction 1'                 => array(
				'fraction' => '50/100',
				'expect'   => 0.5,
			),
			'valid fraction 2'                 => array(
				'fraction' => '25/100',
				'expect'   => .25,
			),
			'valid fraction 3'                 => array(
				'fraction' => '4/2',
				'expect'   => 2,
			),
		);
	}

	/**
	 * Tests that _flip_image_resource() mirrors every pixel for each flip mode.
	 *
	 * A small non-square image with a distinct color per pixel is used so that
	 * mixed up axes, off-by-one shifts and duplicated edges are all detected.
	 *
	 * @ticket 66113
	 *
	 * @requires extension gd
	 *
	 * @expectedDeprecated _flip_image_resource
	 *
	 * @dataProvider data_flip_image_resource
	 *
	 * @covers ::_flip_image_resource
	 *
	 * @param bool $horz Whether to flip along the horizontal axis.
	 * @param bool $vert Whether to flip along the vertical axis.
	 */
	public function test_flip_image_resource( $horz, $vert ) {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		$w     = 3;
		$h     = 2;
		$color = static function ( $x, $y ) {
			return ( ( $x * 40 + 10 ) << 16 ) | ( ( $y * 90 + 20 ) << 8 ) | 0x77;
		};

		$image = imagecreatetruecolor( $w, $h );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				imagesetpixel( $image, $x, $y, $color( $x, $y ) );
			}
		}

		$flipped = _flip_image_resource( $image, $horz, $vert );

		$this->assertTrue( is_gd_image( $flipped ), 'A GD image should be returned.' );
		$this->assertSame( $w, imagesx( $flipped ), 'The width should not change.' );
		$this->assertSame( $h, imagesy( $flipped ), 'The height should not change.' );

		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$source_x = $vert ? $w - 1 - $x : $x;
				$source_y = $horz ? $h - 1 - $y : $y;

				$this->assertSame(
					$color( $source_x, $source_y ),
					imagecolorat( $flipped, $x, $y ),
					"Pixel ($source_x,$source_y) did not move to ($x,$y)."
				);
			}
		}
	}

	/**
	 * Data provider for test_flip_image_resource().
	 *
	 * @return array[]
	 */
	public static function data_flip_image_resource() {
		return array(
			'no flip'         => array( false, false ),
			'vertical flip'   => array( true, false ),
			'horizontal flip' => array( false, true ),
			'both'            => array( true, true ),
		);
	}

	/**
	 * Tests that _flip_image_resource() returns a truecolor image for a palette image.
	 *
	 * The previous implementation always copied into a new truecolor image.
	 * A small palette image with a distinct color per pixel is used, so every
	 * pixel can be checked at its mirrored position.
	 *
	 * @ticket 66113
	 *
	 * @requires extension gd
	 *
	 * @expectedDeprecated _flip_image_resource
	 *
	 * @dataProvider data_flip_image_resource
	 *
	 * @covers ::_flip_image_resource
	 *
	 * @param bool $horz Whether to flip along the horizontal axis.
	 * @param bool $vert Whether to flip along the vertical axis.
	 */
	public function test_flip_image_resource_converts_palette_image_to_truecolor( $horz, $vert ) {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		$w     = 3;
		$h     = 2;
		$color = static function ( $x, $y ) {
			return ( ( $x * 40 + 10 ) << 16 ) | ( ( $y * 90 + 20 ) << 8 ) | 0x77;
		};

		$image = imagecreate( $w, $h );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$rgb = $color( $x, $y );
				imagesetpixel( $image, $x, $y, imagecolorallocate( $image, ( $rgb >> 16 ) & 0xFF, ( $rgb >> 8 ) & 0xFF, $rgb & 0xFF ) );
			}
		}

		$this->assertFalse( imageistruecolor( $image ), 'The test image should be a palette image.' );

		$flipped = _flip_image_resource( $image, $horz, $vert );

		$this->assertTrue( imageistruecolor( $flipped ), 'The flipped image should be a truecolor image.' );
		$this->assertSame( $w, imagesx( $flipped ), 'The width should not change.' );
		$this->assertSame( $h, imagesy( $flipped ), 'The height should not change.' );

		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$source_x = $vert ? $w - 1 - $x : $x;
				$source_y = $horz ? $h - 1 - $y : $y;

				$this->assertSame(
					$color( $source_x, $source_y ),
					imagecolorat( $flipped, $x, $y ),
					"Pixel ($source_x,$source_y) did not move to ($x,$y)."
				);
			}
		}
	}

	/**
	 * Tests that _flip_image_resource() returns an image that keeps its alpha channel when saved as PNG.
	 *
	 * The previous implementation always returned a new image with alpha saving
	 * enabled, even if the input had it disabled and no axis was flipped.
	 *
	 * @ticket 66113
	 *
	 * @requires extension gd
	 *
	 * @expectedDeprecated _flip_image_resource
	 *
	 * @dataProvider data_flip_image_resource
	 *
	 * @covers ::_flip_image_resource
	 *
	 * @param bool $horz Whether to flip along the horizontal axis.
	 * @param bool $vert Whether to flip along the vertical axis.
	 */
	public function test_flip_image_resource_enables_alpha_saving( $horz, $vert ) {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		// A single half-transparent pixel, so its position does not change when flipped.
		$image = imagecreatetruecolor( 1, 1 );
		imagealphablending( $image, false );
		imagesavealpha( $image, false );
		imagesetpixel( $image, 0, 0, imagecolorallocatealpha( $image, 200, 100, 50, 64 ) );

		$flipped = _flip_image_resource( $image, $horz, $vert );

		$file = get_temp_dir() . wp_unique_filename( get_temp_dir(), 'flip-image-resource-alpha.png' );
		imagepng( $flipped, $file );
		$reloaded = imagecreatefrompng( $file );
		unlink( $file );

		$this->assertSame( 64, ( imagecolorat( $reloaded, 0, 0 ) >> 24 ) & 0x7F, 'The alpha channel should be kept when saving as PNG.' );
	}

	/**
	 * Tests that _flip_image_resource() returns an image with alpha blending disabled.
	 *
	 * The previous implementation always returned a new image with alpha blending
	 * disabled, even if the input had it enabled and no axis was flipped.
	 *
	 * Alpha blending only affects drawing onto the image, so it is detected by
	 * drawing a fully transparent pixel: with blending disabled, it replaces the
	 * existing pixel instead of being blended into it.
	 *
	 * @ticket 66113
	 *
	 * @requires extension gd
	 *
	 * @expectedDeprecated _flip_image_resource
	 *
	 * @dataProvider data_flip_image_resource
	 *
	 * @covers ::_flip_image_resource
	 *
	 * @param bool $horz Whether to flip along the horizontal axis.
	 * @param bool $vert Whether to flip along the vertical axis.
	 */
	public function test_flip_image_resource_disables_alpha_blending( $horz, $vert ) {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		// New truecolor images have alpha blending enabled.
		$image = imagecreatetruecolor( 3, 2 );

		$flipped = _flip_image_resource( $image, $horz, $vert );

		imagesetpixel( $flipped, 0, 0, imagecolorallocatealpha( $flipped, 0, 0, 0, 127 ) );

		$this->assertSame( 127, ( imagecolorat( $flipped, 0, 0 ) >> 24 ) & 0x7F, 'Alpha blending should be disabled after flipping.' );
	}

	/**
	 * Tests that _flip_image_resource() resets the resolution and interlace setting to GD's defaults.
	 *
	 * The previous implementation always copied into a new image, which starts
	 * at 96 DPI with interlacing disabled, like _rotate_image_resource() and
	 * _crop_image_resource().
	 *
	 * @ticket 66113
	 *
	 * @requires extension gd
	 *
	 * @expectedDeprecated _flip_image_resource
	 *
	 * @dataProvider data_flip_image_resource
	 *
	 * @covers ::_flip_image_resource
	 *
	 * @param bool $horz Whether to flip along the horizontal axis.
	 * @param bool $vert Whether to flip along the vertical axis.
	 */
	public function test_flip_image_resource_resets_resolution_and_interlace( $horz, $vert ) {
		require_once ABSPATH . 'wp-admin/includes/image-edit.php';

		$image = imagecreatetruecolor( 3, 2 );
		imageresolution( $image, 300, 150 );
		imageinterlace( $image, true );

		$flipped = _flip_image_resource( $image, $horz, $vert );

		$this->assertSame( array( 96, 96 ), imageresolution( $flipped ), 'The resolution should be reset to 96 DPI.' );
		$this->assertFalse( (bool) imageinterlace( $flipped ), 'Interlacing should be disabled.' );
	}
}

/**
 * Mock stream wrapper for simulating HTTP/HTTPS image requests.
 */
class WP_Test_Stream_Http_Mock extends WP_Test_Stream {

	/**
	 * Opens a URL. Fails if no fixture data has been registered for the path.
	 *
	 * @param string $path        URL to open.
	 * @param string $mode        Mode used to open the file.
	 * @param int    $options     Options.
	 * @param string $opened_path Opened path.
	 * @return bool True on success, false if file does not exist.
	 */
	public function stream_open( $path, $mode, $options, &$opened_path ) {
		$components = array_merge(
			array(
				'host' => '',
				'path' => '',
			),
			parse_url( $path )
		);
		$bucket     = $components['host'];
		$file       = $components['path'] ? $components['path'] : '/';

		if ( ! isset( self::$data[ $bucket ][ $file ] ) ) {
			return false;
		}

		return parent::stream_open( $path, $mode, $options, $opened_path );
	}

	/**
	 * Simulates url_stat() for URLs. Real HTTP/HTTPS URLs return false from url_stat()/is_file().
	 *
	 * @param string $path  URL.
	 * @param int    $flags Flags.
	 * @return false Always false for remote URLs.
	 */
	public function url_stat( $path, $flags ) {
		return false;
	}
}
