<?php

/**
 * @group compat
 *
 * @covers ::mb_ord
 */
class Compat_MbOrd_Test extends WP_UnitTestCase {
	/**
	 * Ensures that the mb_ord() polyfill matches the behavior of mb_ord()
	 * for the supported UTF-8 encoding.
	 *
	 * @ticket 65342
	 */
	public function test_mb_ord_polyfill_matches_spec() {
		$mismatches = array();

		for ( $code_point = 0; $code_point <= 0x10FFFF; $code_point++ ) {
			/*
			 * Some code points cannot be constructed in UTF-8 because they
			 * are invalid; notably the surrogate halves. While they could be
			 * manually constructed here using the direct UTF-8 encoder without
			 * its constraints, it’s sufficient to test the positive cases here
			 * and spot-check an unpaired and incorrectly-converted surrogate
			 * half below.
			 */
			$character = mb_chr( $code_point );

			// Collect mismatches instead of asserting per code point, which is much slower.
			if ( false !== $character && _mb_ord( $character ) !== $code_point ) {
				$mismatches[] = sprintf( 'U+%04X', $code_point );
			}
		}

		$this->assertSame( array(), $mismatches, 'Failed to properly decode these code points from the string.' );

		$this->assertFalse( _mb_ord( '' ), 'Should have failed on empty string.' );
		$this->assertFalse( _mb_ord( 'hi', 'latin1' ), 'Should have rejected non-UTF-8 encoding.' );
		$this->assertFalse( _mb_ord( 'hi', 'utf8' ), 'Should have rejected non-UTF-8 encoding.' );
		$this->assertSame( ord( 'A' ), _mb_ord( 'A', 'UTF-8' ), 'Should have accepted UTF-8 encoding.' );
		$this->assertFalse( _mb_ord( "\xC0" ), 'Should have rejected invalid UTF-8 code point.' );
		$this->assertFalse( _mb_ord( substr( "\xED\xA0\x80", 0, 2 ) ), 'Should have rejected unpaired surrogate half.' );
	}
}
