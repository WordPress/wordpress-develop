<?php

/**
 * Tests for the _wp_parse_timezone_offset_choice() function.
 *
 * @group functions
 * @group date
 *
 * @covers ::_wp_parse_timezone_offset_choice
 */
class Tests_Functions_WpParseTimezoneOffsetChoice extends WP_UnitTestCase {

	/**
	 * Returns the UTC offset of a manual offset, as Settings > General stores it.
	 *
	 * @ticket 66902
	 *
	 * @since 7.3.0
	 *
	 * @dataProvider data_manual_offsets
	 *
	 * @param string $choice   The timezone value.
	 * @param string $expected The expected offset.
	 */
	public function test_returns_the_offset_of_a_manual_offset( string $choice, string $expected ): void {
		$this->assertSame( $expected, _wp_parse_timezone_offset_choice( $choice ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string}> Manual offsets and their UTC offsets.
	 */
	public static function data_manual_offsets(): array {
		return array(
			'a positive offset'        => array( 'UTC+2', '2' ),
			'a negative offset'        => array( 'UTC-5.5', '-5.5' ),
			'an offset of 45 minutes'  => array( 'UTC+5.75', '5.75' ),
			'no offset'                => array( 'UTC+0', '0' ),
			'an offset the list lacks' => array( 'UTC+99', '99' ),
			'not a number'             => array( 'UTC+two', 'two' ),
		);
	}

	/**
	 * Returns null for a value that is not a manual offset.
	 *
	 * @ticket 66902
	 *
	 * @since 7.3.0
	 *
	 * @dataProvider data_other_values
	 *
	 * @param mixed $choice The timezone value.
	 */
	public function test_returns_null_for_another_value( $choice ): void {
		$this->assertNull( _wp_parse_timezone_offset_choice( $choice ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: mixed}> Values that are not manual offsets.
	 */
	public static function data_other_values(): array {
		return array(
			'UTC'                   => array( 'UTC' ),
			'a timezone identifier' => array( 'Europe/Lisbon' ),
			'an Etc identifier'     => array( 'Etc/GMT+2' ),
			'lowercase'             => array( 'utc+2' ),
			'an empty string'       => array( '' ),
			'null'                  => array( null ),
			'an array'              => array( array( 'UTC+2' ) ),
		);
	}
}
