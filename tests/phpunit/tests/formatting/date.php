<?php

/**
 * @group formatting
 * @group datetime
 */
class Tests_Formatting_Date extends WP_UnitTestCase {

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		// Reset changed options to their default value.
		update_option( 'gmt_offset', 0 );
		update_option( 'timezone_string', '' );

		parent::tear_down();
	}

	/**
	 * Unpatched, this test passes only when Europe/London is not observing DST.
	 *
	 * @ticket 20328
	 *
	 * @covers ::get_date_from_gmt
	 */
	public function test_get_date_from_gmt_outside_of_dst() {
		update_option( 'timezone_string', 'Europe/London' );
		$local = '2012-01-01 12:34:56';
		$gmt   = $local;
		$this->assertSame( $local, get_date_from_gmt( $gmt ) );
	}

	/**
	 * Unpatched, this test passes only when Europe/London is observing DST.
	 *
	 * @ticket 20328
	 *
	 * @covers ::get_date_from_gmt
	 */
	public function test_get_date_from_gmt_during_dst() {
		update_option( 'timezone_string', 'Europe/London' );
		$gmt   = '2012-06-01 12:34:56';
		$local = '2012-06-01 13:34:56';
		$this->assertSame( $local, get_date_from_gmt( $gmt ) );
	}

	/**
	 * @ticket 20328
	 *
	 * @covers ::get_gmt_from_date
	 */
	public function test_get_gmt_from_date_outside_of_dst() {
		update_option( 'timezone_string', 'Europe/London' );
		$local = '2012-01-01 12:34:56';
		$gmt   = $local;
		$this->assertSame( $gmt, get_gmt_from_date( $local ) );
	}

	/**
	 * @ticket 20328
	 *
	 * @covers ::get_gmt_from_date
	 */
	public function test_get_gmt_from_date_during_dst() {
		update_option( 'timezone_string', 'Europe/London' );
		$local = '2012-06-01 12:34:56';
		$gmt   = '2012-06-01 11:34:56';
		$this->assertSame( $gmt, get_gmt_from_date( $local ) );
	}

	/**
	 * @ticket 34279
	 *
	 * @covers ::get_date_from_gmt
	 *
	 */
	public function test_get_date_and_time_from_gmt_no_timezone() {
		$local = '2012-01-01 12:34:56';
		$gmt   = $local;
		$this->assertSame( $gmt, get_date_from_gmt( $local ) );
	}

	/**
	 * @ticket 34279
	 *
	 * @covers ::get_gmt_from_date
	 */
	public function test_get_gmt_from_date_no_timezone() {
		$gmt  = '2012-12-01 00:00:00';
		$date = '2012-12-01';
		$this->assertSame( $gmt, get_gmt_from_date( $date ) );
	}

	/**
	 * @ticket 34279
	 *
	 * @covers ::get_gmt_from_date
	 */
	public function test_get_gmt_from_date_short_date() {
		update_option( 'timezone_string', 'Europe/London' );
		$local = '2012-12-01';
		$gmt   = '2012-12-01 00:00:00';
		$this->assertSame( $gmt, get_gmt_from_date( $local ) );
	}

	/**
	 * @ticket 34279
	 *
	 * @covers ::get_gmt_from_date
	 */
	public function test_get_gmt_from_date_string_date() {
		update_option( 'timezone_string', 'Europe/London' );
		$local = 'now';
		$gmt   = gmdate( 'Y-m-d H:i:s' );
		$this->assertEqualsWithDelta( strtotime( $gmt ), strtotime( get_gmt_from_date( $local ) ), 2, 'The dates should be equal' );
	}

	/**
	 * @ticket 34279
	 *
	 * @covers ::get_gmt_from_date
	 */
	public function test_get_gmt_from_date_string_date_no_timezone() {
		$local = 'now';
		$gmt   = gmdate( 'Y-m-d H:i:s' );
		$this->assertEqualsWithDelta( strtotime( $gmt ), strtotime( get_gmt_from_date( $local ) ), 2, 'The dates should be equal' );
	}

	/**
	 * @ticket 31809
	 *
	 * @dataProvider data_timezone_provider
	 *
	 * @covers ::get_gmt_from_date
	 */
	public function test_get_gmt_from_date_correct_time( $timezone_string, $gmt_offset ) {
		update_option( 'timezone_string', $timezone_string );
		update_option( 'gmt_offset', $gmt_offset );

		$local       = new DateTimeImmutable( 'now', wp_timezone() );
		$utc         = $local->setTimezone( new DateTimeZone( 'UTC' ) );
		$mysql_local = $local->format( 'Y-m-d H:i:s' );

		$this->assertSame( $utc->format( DATE_RFC3339 ), get_gmt_from_date( $mysql_local, DATE_RFC3339 ) );
	}

	/**
	 * @ticket 31809
	 *
	 * @dataProvider data_timezone_provider
	 *
	 * @covers ::get_date_from_gmt
	 */
	public function test_get_date_from_gmt_correct_time( $timezone_string, $gmt_offset ) {
		update_option( 'timezone_string', $timezone_string );
		update_option( 'gmt_offset', $gmt_offset );

		$local     = new DateTimeImmutable( 'now', wp_timezone() );
		$utc       = $local->setTimezone( new DateTimeZone( 'UTC' ) );
		$mysql_utc = $utc->format( 'Y-m-d H:i:s' );

		$this->assertSame( $local->format( DATE_RFC3339 ), get_date_from_gmt( $mysql_utc, DATE_RFC3339 ) );
	}

	/**
	 * @ticket 31809
	 * @ticket 56468
	 *
	 * @dataProvider data_timezone_provider
	 *
	 * @covers ::iso8601_to_datetime
	 */
	public function test_is8601_to_datetime_correct_time( $timezone_string, $gmt_offset ) {
		update_option( 'timezone_string', $timezone_string );
		update_option( 'gmt_offset', $gmt_offset );

		$format       = 'Ymd\TH:i:sO';
		$format_no_tz = 'Ymd\TH:i:s';

		$local = new DateTimeImmutable( 'now', wp_timezone() );
		$utc   = $local->setTimezone( new DateTimeZone( 'UTC' ) );

		$this->assertSame(
			$local->format( 'Y-m-d H:i:s' ),
			iso8601_to_datetime( $local->format( $format ) ),
			'Local time from local time.'
		);
		$this->assertSame(
			$utc->format( 'Y-m-d H:i:s' ),
			iso8601_to_datetime( $local->format( $format ), 'gmt' ),
			'UTC time from local time.'
		);

		$this->assertSame(
			$local->format( 'Y-m-d H:i:s' ),
			iso8601_to_datetime( $local->format( $format_no_tz ) ),
			'Local time from local time w/o timezone.'
		);
		$this->assertSame(
			$utc->format( 'Y-m-d H:i:s' ),
			iso8601_to_datetime( $local->format( $format_no_tz ), 'gmt' ),
			'UTC time from local time w/o timezone.'
		);

		$this->assertSame(
			$local->format( 'Y-m-d H:i:s' ),
			iso8601_to_datetime( $utc->format( $format ) ),
			'Local time from UTC time.'
		);
		$this->assertSame(
			$utc->format( 'Y-m-d H:i:s' ),
			iso8601_to_datetime( $utc->format( $format ), 'gmt' ),
			'UTC time from UTC time.'
		);

		$this->assertSame(
			$local->format( 'Y-m-d H:i:s' ),
			iso8601_to_datetime( $utc->format( $format_no_tz ) . 'Z' ),
			'Local time from UTC w/ Z timezone.'
		);
		$this->assertSame(
			$utc->format( 'Y-m-d H:i:s' ),
			iso8601_to_datetime( $utc->format( $format_no_tz ) . 'Z', 'gmt' ),
			'UTC time from UTC w/ Z timezone.'
		);
	}

	/**
	 * Data provider to test different timezone modes.
	 *
	 * @return array
	 */
	public static function data_timezone_provider() {
		return array(
			'valid timezone string and GMT offset'      => array(
				'timezone_string' => 'Europe/Helsinki',
				'gmt_offset'      => 3,
			),
			'empty timezone string, valid GMT offset'   => array(
				'timezone_string' => '',
				'gmt_offset'      => 3,
			),
			'deprecated timezone string, no GMT offset' => array(
				'timezone_string' => 'America/Buenos_Aires',
				'gmt_offset'      => 0,
			),
		);
	}

	/**
	 * Tests that common ISO 8601 date and time formats are parsed.
	 *
	 * @ticket 16495
	 *
	 * @dataProvider data_iso8601_to_datetime_formats
	 *
	 * @covers ::iso8601_to_datetime
	 *
	 * @param string $date_string ISO 8601 date string.
	 * @param string $expected    Expected UTC date in MySQL format.
	 */
	public function test_iso8601_to_datetime_formats( $date_string, $expected ) {
		$this->assertSame( $expected, iso8601_to_datetime( $date_string, 'gmt' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_iso8601_to_datetime_formats() {
		return array(
			'basic format, UTC designator'          => array( '20130809T003138Z', '2013-08-09 00:31:38' ),
			'extended format, UTC designator'       => array( '2013-08-09T00:31:38Z', '2013-08-09 00:31:38' ),
			'extended format, positive offset'      => array( '2013-08-09T02:31:38+02:00', '2013-08-09 00:31:38' ),
			'extended format, negative offset'      => array( '2013-08-08T19:31:38-05:00', '2013-08-09 00:31:38' ),
			'extended format, offset without colon' => array( '2013-08-09T02:31:38+0200', '2013-08-09 00:31:38' ),
			'fractional seconds, UTC designator'    => array( '2013-08-09T00:31:38.123Z', '2013-08-09 00:31:38' ),
			'fractional seconds, offset'            => array( '2013-08-09T02:31:38.5+02:00', '2013-08-09 00:31:38' ),
			'basic format, fractional seconds'      => array( '20130809T003138.25Z', '2013-08-09 00:31:38' ),
			'comma decimal separator'               => array( '2013-08-09T00:31:38,5Z', '2013-08-09 00:31:38' ),
			'basic format, comma decimal separator' => array( '20130809T023138,5+0200', '2013-08-09 00:31:38' ),
		);
	}
}
