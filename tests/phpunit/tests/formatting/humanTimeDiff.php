<?php

/**
 * @group formatting
 * @ticket 38773
 *
 * @covers ::human_time_diff
 */
class Tests_Formatting_HumanTimeDiff extends WP_UnitTestCase {

	/**
	 * @group formatting
	 * @ticket 38773
	 * @dataProvider data_human_time_diff
	 */
	public function test_human_time_diff( $expected, $stopdate, $message ) {
		$startdate = new DateTime( '2016-01-01 12:00:00' );
		$this->assertSame( $expected, human_time_diff( $startdate->format( 'U' ), $stopdate->format( 'U' ) ), $message );
	}

	// Data for test_human_time_diff.
	public static function data_human_time_diff() {
		return array(
			array(
				'37 seconds',
				new DateTime( '2016-01-01 12:00:37' ),
				'Test a difference of 37 seconds.',
			),
			array(
				'5 minutes',
				new DateTime( '2016-01-01 12:05:00' ),
				'Test a difference of 5 minutes.',
			),
			array(
				'1 hour',
				new DateTime( '2016-01-01 13:00:00' ),
				'Test a difference of 1 hour.',
			),
			array(
				'2 days',
				new DateTime( '2016-01-03 12:00:00' ),
				'Test a difference of 2 days.',
			),
			array(
				'2 hours',
				new DateTime( '2016-01-01 14:29:59' ),
				'Test a difference of 2 hours, 29 minutes and 59 seconds  - should round down to 2 hours.',
			),
			array(
				'3 hours',
				new DateTime( '2016-01-01 14:30:00' ),
				'Test a difference of 2 hours and 30 minutes - should round up to 3 hours.',
			),
			array(
				'2 months',
				new DateTime( '2016-02-15 12:00:00' ),
				'Test a difference of 1 month and 15 days - should round up to 2 months.',
			),
			array(
				'1 month',
				new DateTime( '2016-02-14 12:00:00' ),
				'Test a difference of 1 month and 14 days - should round down to 1 month.',
			),
			array(
				'3 years',
				new DateTime( '2018-07-02 12:00:00' ),
				'Test a difference of 2 years 6 months and 1 day, should round up to 3 years.',
			),
			array(
				'2 years',
				new DateTime( '2018-07-01 12:00:00' ),
				'Test a difference of 2 years 6 months, should round down to 2 years.',
			),
		);
	}

	/**
	 * Tests the output at, and one second below, each unit threshold.
	 *
	 * @ticket 67273
	 *
	 * @dataProvider data_human_time_diff_unit_boundaries
	 *
	 * @param non-negative-int $diff     Difference in seconds.
	 * @param string           $expected Expected human-readable difference.
	 */
	public function test_human_time_diff_unit_boundaries( int $diff, string $expected ): void {
		$from = 1451649600; // 2016-01-01 12:00:00 UTC.

		$this->assertSame( $expected, human_time_diff( $from, $from + $diff ), 'Expected forward difference to match.' );
		$this->assertSame( $expected, human_time_diff( $from + $diff, $from ), 'Expected backward difference to match.' );
	}

	/**
	 * Data provider for {@see self::test_human_time_diff_unit_boundaries()}.
	 *
	 * @return array<non-falsy-string, array{ 0: non-negative-int, 1: non-falsy-string }>
	 */
	public static function data_human_time_diff_unit_boundaries(): array {
		return array(
			'no difference'             => array( 0, '1 second' ),
			'1 second'                  => array( 1, '1 second' ),
			'one second below a minute' => array( MINUTE_IN_SECONDS - 1, '59 seconds' ),
			'exactly a minute'          => array( MINUTE_IN_SECONDS, '1 minute' ),
			'one second below an hour'  => array( HOUR_IN_SECONDS - 1, '1 hour' ),
			'exactly an hour'           => array( HOUR_IN_SECONDS, '1 hour' ),
			'one second below a day'    => array( DAY_IN_SECONDS - 1, '1 day' ),
			'exactly a day'             => array( DAY_IN_SECONDS, '1 day' ),
			'one second below a week'   => array( WEEK_IN_SECONDS - 1, '1 week' ),
			'exactly a week'            => array( WEEK_IN_SECONDS, '1 week' ),
			'one second below a month'  => array( MONTH_IN_SECONDS - 1, '4 weeks' ),
			'exactly a month'           => array( MONTH_IN_SECONDS, '1 month' ),
			'one second below a year'   => array( YEAR_IN_SECONDS - 1, '1 year' ),
			'exactly a year'            => array( YEAR_IN_SECONDS, '1 year' ),
		);
	}

	/**
	 * Tests that a difference that rounds up to the next unit is shown in that unit.
	 *
	 * @ticket 67273
	 *
	 * @dataProvider data_human_time_diff_rounds_up_to_next_unit
	 *
	 * @param non-negative-int $diff     Difference in seconds.
	 * @param string           $expected Expected human-readable difference.
	 */
	public function test_human_time_diff_rounds_up_to_next_unit( int $diff, string $expected ): void {
		$from = 1451649600; // 2016-01-01 12:00:00 UTC.

		$this->assertSame( $expected, human_time_diff( $from, $from + $diff ), 'Expected forward difference to match.' );
		$this->assertSame( $expected, human_time_diff( $from + $diff, $from ), 'Expected backward difference to match.' );
	}

	/**
	 * Data provider for {@see self::test_human_time_diff_rounds_up_to_next_unit()}.
	 *
	 * Each pair is one second before and exactly at the difference that rounds up to the next unit.
	 *
	 * @return array<non-falsy-string, array{ 0: non-negative-int, 1: non-falsy-string }>
	 */
	public static function data_human_time_diff_rounds_up_to_next_unit(): array {
		return array(
			'59 minutes and 29 seconds'                => array( 59 * MINUTE_IN_SECONDS + 29, '59 minutes' ),
			'59 minutes and 30 seconds'                => array( 59 * MINUTE_IN_SECONDS + 30, '1 hour' ),
			'23 hours, 29 minutes, 59 seconds'         => array( 23 * HOUR_IN_SECONDS + 29 * MINUTE_IN_SECONDS + 59, '23 hours' ),
			'23 hours and 30 minutes'                  => array( 23 * HOUR_IN_SECONDS + 30 * MINUTE_IN_SECONDS, '1 day' ),
			'6 days, 11 hours, 59 minutes, 59 seconds' => array( 6 * DAY_IN_SECONDS + 12 * HOUR_IN_SECONDS - 1, '6 days' ),
			'6 days and 12 hours'                      => array( 6 * DAY_IN_SECONDS + 12 * HOUR_IN_SECONDS, '1 week' ),
			'11.5 months less a second'                => array( 345 * DAY_IN_SECONDS - 1, '11 months' ),
			'11.5 months'                              => array( 345 * DAY_IN_SECONDS, '1 year' ),
		);
	}
}
