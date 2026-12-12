<?php

/**
 * Tests for _wp_get_attachment_relative_path().
 *
 * @group media
 * @covers ::_wp_get_attachment_relative_path
 */
class Media_WpGetAttachmentRelativePath_Test extends WP_UnitTestCase {

	/**
	 * @ticket 67047
	 * 
	 * @dataProvider data_paths
	 *
	 * @param string $file     Attachment file path.
	 * @param string $expected Expected relative path.
	 */
	public function test_returns_relative_path( $file, $expected ) {
		$this->assertSame( $expected, _wp_get_attachment_relative_path( $file ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_paths() {
		return array(
			'filename only'         => array( 'photo.jpg', '' ),
			'year/month folder'     => array( '2026/12/photo.jpg', '2026/12' ),
			'pre-2.7 absolute path' => array( '/var/www/html/wp-content/uploads/2008/06/photo.jpg', '2008/06' ),
			'multisite subsite'     => array( 'sites/2/2026/12/photo.jpg', 'sites/2/2026/12' ),
		);
	}
}
