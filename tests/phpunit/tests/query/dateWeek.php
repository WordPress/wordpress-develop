<?php

/**
 * Tests for querying posts by week around the new year.
 *
 * @group query
 * @group date
 *
 * @covers WP_Query::get_posts
 * @covers WP_Date_Query::get_sql
 */
class Tests_Query_DateWeek extends WP_UnitTestCase {

	/**
	 * Post IDs keyed by post date.
	 *
	 * @var int[]
	 */
	public static $post_ids = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		$dates = array(
			// Around 2020-2021: Jan 1, 2021 is a Friday.
			'2020-12-27 12:00:00',
			'2020-12-28 12:00:00',
			'2020-12-31 12:00:00',
			'2021-01-01 12:00:00',
			'2021-01-03 12:00:00',
			'2021-01-04 12:00:00',
			'2021-01-10 12:00:00',
			// Around 2024-2026: Jan 1, 2025 is a Wednesday, Jan 1, 2026 is a Thursday.
			'2024-12-30 12:00:00',
			'2025-01-01 12:00:00',
			'2025-01-05 12:00:00',
			'2025-12-28 12:00:00',
			'2025-12-29 12:00:00',
			'2025-12-31 12:00:00',
			'2026-01-01 12:00:00',
			'2026-01-03 12:00:00',
			'2026-01-04 12:00:00',
			'2026-01-05 12:00:00',
		);

		foreach ( $dates as $date ) {
			self::$post_ids[ $date ] = $factory->post->create( array( 'post_date' => $date ) );
		}
	}

	/**
	 * Returns the dates of the posts found for a year and week, oldest first.
	 *
	 * @param int $year Year.
	 * @param int $week Week.
	 * @return string[] Post dates.
	 */
	private function get_dates_for_week( $year, $week ) {
		$query = new WP_Query(
			array(
				'year'           => $year,
				'w'              => $week,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'posts_per_page' => -1,
			)
		);

		return wp_list_pluck( $query->posts, 'post_date' );
	}

	/**
	 * @ticket 52220
	 */
	public function test_week_zero_is_queryable_when_week_starts_on_monday() {
		update_option( 'start_of_week', 1 );

		$this->assertSame(
			array( '2021-01-01 12:00:00', '2021-01-03 12:00:00' ),
			$this->get_dates_for_week( 2021, 0 ),
			'The days of 2021 before its first week should be in week 0.'
		);
		$this->assertSame(
			array( '2020-12-28 12:00:00', '2020-12-31 12:00:00' ),
			$this->get_dates_for_week( 2020, 53 ),
			'The last days of 2020 should stay in week 53 of 2020.'
		);
		$this->assertSame(
			array( '2021-01-04 12:00:00', '2021-01-10 12:00:00' ),
			$this->get_dates_for_week( 2021, 1 ),
			'Week 1 of 2021 should start on Monday, Jan 4.'
		);
	}

	/**
	 * @ticket 52220
	 */
	public function test_week_zero_is_queryable_when_week_starts_on_sunday() {
		update_option( 'start_of_week', 0 );

		$this->assertSame(
			array( '2026-01-01 12:00:00', '2026-01-03 12:00:00' ),
			$this->get_dates_for_week( 2026, 0 ),
			'The days of 2026 before its first week should be in week 0.'
		);
		$this->assertSame(
			array( '2025-12-28 12:00:00', '2025-12-29 12:00:00', '2025-12-31 12:00:00' ),
			$this->get_dates_for_week( 2025, 52 ),
			'The last days of 2025 should stay in week 52 of 2025.'
		);
		$this->assertSame(
			array( '2026-01-04 12:00:00', '2026-01-05 12:00:00' ),
			$this->get_dates_for_week( 2026, 1 ),
			'Week 1 of 2026 should start on Sunday, Jan 4.'
		);
	}

	/**
	 * Posts from the end of a year must not show up in week 1 of the same year.
	 *
	 * @ticket 52220
	 *
	 * @dataProvider data_start_of_week_sunday_and_monday
	 *
	 * @param int $start_of_week Value of the start_of_week option.
	 */
	public function test_end_of_year_posts_are_not_in_week_one_of_the_same_year( $start_of_week ) {
		update_option( 'start_of_week', $start_of_week );

		$dates = $this->get_dates_for_week( 2025, 1 );

		$this->assertNotContains( '2025-12-29 12:00:00', $dates );
		$this->assertNotContains( '2025-12-31 12:00:00', $dates );
		$this->assertNotContains( '2024-12-30 12:00:00', $dates, 'Posts from the previous year should not be included.' );
	}

	/**
	 * Week 53 can exist in a year with 52 ISO weeks, and must not trigger a notice.
	 *
	 * @ticket 52220
	 */
	public function test_week_53_in_year_with_52_iso_weeks() {
		update_option( 'start_of_week', 1 );

		$this->assertSame(
			array( '2025-12-29 12:00:00', '2025-12-31 12:00:00' ),
			$this->get_dates_for_week( 2025, 53 )
		);
	}

	/**
	 * Every post around the new year should be found by the year and week it belongs to.
	 *
	 * @ticket 52220
	 *
	 * @dataProvider data_start_of_week
	 *
	 * @param int $start_of_week Value of the start_of_week option.
	 */
	public function test_every_post_is_found_by_its_year_and_week( $start_of_week ) {
		global $wpdb;

		update_option( 'start_of_week', $start_of_week );

		$week_sql = _wp_mysql_week( 'post_date' );

		// Group the posts by the year and week that MySQL assigns to them.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The WEEK() expression comes from _wp_mysql_week().
				"SELECT post_date, YEAR( post_date ) AS yr, $week_sql AS week FROM $wpdb->posts WHERE ID IN ( " . implode( ',', array_fill( 0, count( self::$post_ids ), '%d' ) ) . ' ) ORDER BY post_date ASC',
				array_values( self::$post_ids )
			)
		);

		$weeks = array();
		foreach ( $rows as $row ) {
			$weeks[ "{$row->yr}-{$row->week}" ][] = $row->post_date;
		}

		foreach ( $weeks as $year_week => $expected_dates ) {
			list( $year, $week ) = array_map( 'intval', explode( '-', $year_week ) );

			$this->assertSame(
				$expected_dates,
				$this->get_dates_for_week( $year, $week ),
				"Week $week of $year should contain exactly the posts that belong to it."
			);
		}
	}

	/**
	 * @ticket 52220
	 */
	public function test_query_var_w_zero_is_a_date_query() {
		$query = new WP_Query(
			array(
				'year' => 2021,
				'w'    => 0,
			)
		);

		$this->assertTrue( $query->is_date(), 'w=0 should be a date archive.' );
		$this->assertSame( 0, $query->get( 'w' ) );
		$this->assertStringContainsString( 'WEEK(', $query->request );
	}

	/**
	 * @ticket 52220
	 *
	 * @dataProvider data_empty_query_var_w
	 *
	 * @param mixed $w Value of the w query var.
	 */
	public function test_empty_or_invalid_query_var_w_is_ignored( $w ) {
		$query = new WP_Query(
			array(
				'year' => 2021,
				'w'    => $w,
			)
		);

		$this->assertSame( '', $query->get( 'w' ) );
		$this->assertStringNotContainsString( 'WEEK(', $query->request );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_empty_query_var_w() {
		return array(
			'empty string'  => array( '' ),
			'null'          => array( null ),
			'non-numeric'   => array( 'abc' ),
			'array'         => array( array( 1 ) ),
			'boolean false' => array( false ),
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_start_of_week_sunday_and_monday() {
		return array(
			'Sunday' => array( 0 ),
			'Monday' => array( 1 ),
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_start_of_week() {
		return array(
			'Sunday'    => array( 0 ),
			'Monday'    => array( 1 ),
			'Tuesday'   => array( 2 ),
			'Wednesday' => array( 3 ),
			'Thursday'  => array( 4 ),
			'Friday'    => array( 5 ),
			'Saturday'  => array( 6 ),
		);
	}
}
