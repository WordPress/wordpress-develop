<?php
/**
 * Tests for _wp_get_image_size_from_meta().
 *
 * @group media
 *
 * @covers ::_wp_get_image_size_from_meta
 */
class Media_WpGetImageSizeFromMeta_Test extends WP_UnitTestCase {

	/**
	 * @ticket 67195
	 *
	 * @dataProvider data_wp_get_image_size_from_meta
	 *
	 * @param string     $size_name  Image size name.
	 * @param array      $image_meta Image metadata.
	 * @param array|bool $expected   Expected result.
	 */
	public function test_wp_get_image_size_from_meta( $size_name, $image_meta, $expected ) {
		$this->assertSame( $expected, _wp_get_image_size_from_meta( $size_name, $image_meta ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_wp_get_image_size_from_meta() {
		$image_meta = array(
			'width'  => 1024,
			'height' => '768',
			'sizes'  => array(
				'medium' => array(
					'width'  => '300',
					'height' => 225,
				),
			),
		);

		return array(
			'full size'                 => array(
				'size_name'  => 'full',
				'image_meta' => $image_meta,
				'expected'   => array( 1024, 768 ),
			),
			'named size'                => array(
				'size_name'  => 'medium',
				'image_meta' => $image_meta,
				'expected'   => array( 300, 225 ),
			),
			'missing size'              => array(
				'size_name'  => 'large',
				'image_meta' => $image_meta,
				'expected'   => false,
			),
			'full size without width'   => array(
				'size_name'  => 'full',
				'image_meta' => array( 'height' => 768 ),
				'expected'   => false,
			),
			'full size without height'  => array(
				'size_name'  => 'full',
				'image_meta' => array( 'width' => 1024 ),
				'expected'   => false,
			),
			'full size with empty meta' => array(
				'size_name'  => 'full',
				'image_meta' => array(),
				'expected'   => false,
			),
		);
	}
}
