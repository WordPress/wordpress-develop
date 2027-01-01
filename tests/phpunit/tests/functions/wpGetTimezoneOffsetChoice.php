<?php

/**
 * Tests for the _wp_get_timezone_offset_choice() function.
 *
 * @group functions
 * @group date
 *
 * @covers ::_wp_get_timezone_offset_choice
 */
class Tests_Functions_WpGetTimezoneOffsetChoice extends WP_UnitTestCase {

	/**
	 * Returns the value of the timezone list for a UTC offset.
	 *
	 * @ticket 66902
	 *
	 * @since 7.3.0
	 *
	 * @dataProvider data_offsets
	 *
	 * @param mixed  $offset   The UTC offset, as stored in the `gmt_offset` option.
	 * @param string $expected The expected value.
	 */
	public function test_returns_the_timezone_list_value( $offset, string $expected ): void {
		$this->assertSame( $expected, _wp_get_timezone_offset_choice( $offset ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: mixed, 1: string}> UTC offsets and their values.
	 */
	public static function data_offsets(): array {
		return array(
			'a positive offset'                 => array( '2', 'UTC+2' ),
			'a negative offset'                 => array( '-5.5', 'UTC-5.5' ),
			'an offset of 45 minutes'           => array( '5.75', 'UTC+5.75' ),
			'an offset of half an hour'         => array( '0.5', 'UTC+0.5' ),
			'a negative offset of half an hour' => array( '-0.5', 'UTC-0.5' ),
			'no offset'                         => array( '0', 'UTC+0' ),
			'a negative zero'                   => array( '-0', 'UTC+0' ),
			'a trailing zero'                   => array( '5.50', 'UTC+5.5' ),
			'an integer'                        => array( -3, 'UTC-3' ),
			'a float'                           => array( 2.0, 'UTC+2' ),
			'an empty string'                   => array( '', 'UTC+0' ),
			'false'                             => array( false, 'UTC+0' ),
			'not a number'                      => array( 'two', 'UTC+0' ),
			'an array'                          => array( array( 2 ), 'UTC+0' ),
		);
	}
}
