<?php
/**
 * @group upload
 * @group media
 */
class Tests_Upload extends WP_UnitTestCase {

	public $siteurl;

	public function set_up() {
		parent::set_up();
		$this->reset_options();
	}

	private function reset_options() {
		// System defaults.
		update_option( 'upload_path', 'wp-content/uploads' );
		update_option( 'upload_url_path', '' );
		update_option( 'uploads_use_yearmonth_folders', 1 );
	}

	public function test_upload_dir_default() {
		// wp_upload_dir() with default parameters.
		$info   = wp_upload_dir();
		$subdir = date_format( date_create( 'now' ), '/Y/m' );

		$this->assertSame( _upload_get_url( $subdir ), $info['url'] );
		$this->assertSame( ABSPATH . UPLOADS . $subdir, $info['path'] );
		$this->assertSame( $subdir, $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	public function test_upload_dir_no_yearnum() {
		update_option( 'uploads_use_yearmonth_folders', 0 );

		// Use `_wp_upload_dir()` directly to bypass caching and work with the changed options.
		$info = _wp_upload_dir();

		$this->assertSame( get_option( 'siteurl' ) . '/' . UPLOADS, $info['url'] );
		$this->assertSame( ABSPATH . UPLOADS, $info['path'] );
		$this->assertSame( '', $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	public function test_upload_dir_empty() {
		// Upload path setting is empty - it should default to UPLOADS.
		update_option( 'upload_path', '' );

		// Use `_wp_upload_dir()` directly to bypass caching and work with the changed options.
		// It doesn't create the /year/month directories.
		$info   = _wp_upload_dir();
		$subdir = date_format( date_create( 'now' ), '/Y/m' );

		$this->assertSame( _upload_get_url( $subdir ), $info['url'] );
		$this->assertSame( ABSPATH . UPLOADS . $subdir, $info['path'] );
		$this->assertSame( $subdir, $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	/**
	 * @ticket 33963
	 * @covers ::upload_url
	 */
	public function test_upload_url() {
		$uploads = _wp_upload_dir();

		$this->assertSame( $uploads['url'], upload_url() );
		$this->assertSame( $uploads['baseurl'], upload_url( '', false ) );
	}

	/**
	 * @ticket 33963
	 * @covers ::upload_url
	 */
	public function test_upload_url_with_path() {
		$uploads = _wp_upload_dir();

		$this->assertSame( $uploads['url'] . '/image.jpg', upload_url( 'image.jpg' ) );
		$this->assertSame( $uploads['baseurl'] . '/images/logo.png', upload_url( '/images/logo.png', false ) );
	}

	/**
	 * @ticket 33963
	 * @covers ::upload_url
	 */
	public function test_upload_url_without_yearmonth_folders() {
		update_option( 'uploads_use_yearmonth_folders', 0 );

		// Refresh the cached directory used by upload_url() after changing the option.
		wp_upload_dir( null, false, true );

		try {
			$uploads = _wp_upload_dir();
			$this->assertSame( $uploads['baseurl'], upload_url() );
		} finally {
			update_option( 'uploads_use_yearmonth_folders', 1 );
			wp_upload_dir( null, false, true );
		}
	}

	/**
	 * @ticket 33963
	 * @covers ::upload_url
	 */
	public function test_upload_url_should_filter_the_final_url() {
		add_filter(
			'upload_url',
			function ( $url, $path, $with_subdir ) {
				$this->assertSame( _upload_get_url( 'image.jpg' ), $url );
				$this->assertSame( 'image.jpg', $path );
				$this->assertFalse( $with_subdir );

				return 'https://cdn.example.org/' . $path;
			},
			10,
			3
		);

		$this->assertSame( 'https://cdn.example.org/image.jpg', upload_url( 'image.jpg', false ) );
	}

	/**
	 * @ticket 33963
	 * @covers ::upload_url
	 */
	public function test_upload_url_should_return_an_empty_string_on_error() {
		add_filter(
			'upload_dir',
			static function ( $uploads ) {
				$uploads['error'] = 'Upload directory unavailable.';
				return $uploads;
			}
		);

		$this->assertSame( '', upload_url( 'image.jpg' ) );
	}
}
