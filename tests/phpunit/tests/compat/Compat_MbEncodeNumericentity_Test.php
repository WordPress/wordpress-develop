<?php

/**
 * @group compat
 *
 * @covers ::mb_encode_numericentity
 * @covers ::_mb_encode_numericentity
 */
class Compat_MbEncodeNumericentity_Test extends WP_UnitTestCase {

	/**
	 * Ensures that `_mb_encode_numericentity()` matches expected output and native `mb_encode_numericentity()` when available.
	 *
	 * @ticket 67100
	 *
	 * @dataProvider data_mb_encode_numericentity
	 *
	 * @param string       $input    Input string.
	 * @param int[]        $map      Conversion map.
	 * @param "UTF-8"|null $encoding Character encoding.
	 * @param bool         $hex      Whether to output hexadecimal entities.
	 * @param string       $expected Expected output.
	 */
	public function test_mb_encode_numericentity_polyfill_matches_spec( $input, $map, $encoding, $hex, $expected ) {
		$actual = _mb_encode_numericentity( $input, $map, $encoding, $hex );
		$this->assertSame( $expected, $actual );

		if ( function_exists( 'mb_encode_numericentity' ) && ( PHP_VERSION_ID >= 80000 || ! empty( $map ) ) ) {
			$this->assertSame(
				mb_encode_numericentity( $input, $map, $encoding ?? 'UTF-8', $hex ),
				$actual
			);
		}
	}

	/**
	 * Data provider for test_mb_encode_numericentity_polyfill_matches_spec.
	 *
	 * @return array[]
	 */
	public static function data_mb_encode_numericentity() {
		return array(
			'empty string'                   => array(
				'',
				array( 0x80, 0x10FFFF, 0, 0xFFFFFF ),
				'UTF-8',
				false,
				'',
			),
			'empty map leaves ascii intact'  => array(
				'Hello',
				array(),
				'UTF-8',
				false,
				'Hello',
			),
			'non-ascii decimal entities'     => array(
				'A😀€',
				array( 0x80, 0x10FFFF, 0, 0xFFFFFF ),
				'UTF-8',
				false,
				'A&#128512;&#8364;',
			),
			'non-ascii hexadecimal entities' => array(
				'A😀€',
				array( 0x80, 0x10FFFF, 0, 0xFFFFFF ),
				'UTF-8',
				true,
				'A&#x1F600;&#x20AC;',
			),
			'null encoding defaults to utf8' => array(
				'€',
				array( 0x80, 0x10FFFF, 0, 0xFFFFFF ),
				null,
				false,
				'&#8364;',
			),
			'offset applied before mask'     => array(
				'A',
				array( 0x41, 0x41, 0x100, 0xFF ),
				'UTF-8',
				false,
				'&#65;',
			),
			'first matching range wins'      => array(
				'AB',
				array(
					0x41,
					0x41,
					10,
					0xFF,
					0x41,
					0x42,
					0,
					0xFF,
				),
				'UTF-8',
				false,
				'&#75;&#66;',
			),
			'single invalid byte'            => array(
				"A\xFFb",
				array( 0x0, 0x10FFFF, 0, 0xFFFFFF ),
				'UTF-8',
				false,
				'&#65;?&#98;',
			),
			'truncated multibyte sequence'   => array(
				"A\xF0\x9Fb",
				array( 0x0, 0x10FFFF, 0, 0xFFFFFF ),
				'UTF-8',
				false,
				'&#65;?&#98;',
			),
			'overlong invalid bytes'         => array(
				"A\xC0\xAFb",
				array( 0x0, 0x10FFFF, 0, 0xFFFFFF ),
				'UTF-8',
				false,
				'&#65;??&#98;',
			),
		);
	}

	/**
	 * Ensures that `_mb_encode_numericentity()` rejects unsupported encodings.
	 *
	 * @ticket 67100
	 */
	public function test_mb_encode_numericentity_rejects_unsupported_encoding() {
		$this->assertFalse( _mb_encode_numericentity( 'hi', array( 0x0, 0x7F, 0, 0xFF ), 'latin1' ) );
		$this->assertFalse( _mb_encode_numericentity( 'hi', array( 0x0, 0x7F, 0, 0xFF ), 'utf8' ) );
	}
}
