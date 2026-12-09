<?php

/**
 * Tests for iso8601_timezone_to_offset().
 *
 * @group formatting
 *
 * @covers ::iso8601_timezone_to_offset
 */
class Formatting_Iso8601TimezoneToOffset_Test extends WP_UnitTestCase {

	/**
	 * @ticket 65819
	 *
	 * @dataProvider data_iso8601_timezone_to_offset
	 *
	 * @param string    $timezone ISO 8601 timezone string.
	 * @param int|float $expected Offset in seconds.
	 */
	public function test_iso8601_timezone_to_offset( $timezone, $expected ) {
		$this->assertSame( $expected, iso8601_timezone_to_offset( $timezone ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_iso8601_timezone_to_offset() {
		return array(
			'Zulu / UTC'           => array( 'Z', 0 ),
			'zero offset'          => array( '+0000', 0 ),
			'positive half hour'   => array( '+0030', 1800.0 ),
			'positive hours mins'  => array( '+0530', 19800.0 ),
			'negative whole hours' => array( '-0800', -28800 ),
			'negative hours mins'  => array( '-0530', -19800.0 ),
		);
	}
}
