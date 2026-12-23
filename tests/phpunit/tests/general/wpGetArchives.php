<?php

/**
 * @group general
 * @group template
 * @covers ::wp_get_archives
 */
class Tests_General_wpGetArchives extends WP_UnitTestCase {
	public function set_up() {
		parent::set_up();

		wp_cache_delete( 'last_changed', 'posts' );
	}

	/**
	 * @ticket 23206
	 */
	public function test_get_archives_cache() {
		self::factory()->post->create_many( 3, array( 'post_type' => 'post' ) );
		wp_cache_delete( 'last_changed', 'posts' );
		$this->assertFalse( wp_cache_get( 'last_changed', 'posts' ) );

		$num_queries = get_num_queries();

		// Cache is not primed, expect 1 query.
		$result = wp_get_archives(
			array(
				'type' => 'monthly',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$time1 = wp_cache_get( 'last_changed', 'posts' );
		$this->assertNotEmpty( $time1 );
		$this->assertSame( $num_queries + 1, get_num_queries() );

		$num_queries = get_num_queries();

		// Cache is primed, expect no queries.
		$result = wp_get_archives(
			array(
				'type' => 'monthly',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );

		// Change args, resulting in a different query string. Cache is not primed, expect 1 query.
		$result = wp_get_archives(
			array(
				'type'  => 'monthly',
				'echo'  => false,
				'order' => 'ASC',
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries + 1, get_num_queries() );

		$num_queries = get_num_queries();

		// Cache is primed, expect no queries.
		$result = wp_get_archives(
			array(
				'type'  => 'monthly',
				'echo'  => false,
				'order' => 'ASC',
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );

		$num_queries = get_num_queries();

		// Change type. Cache is not primed, expect 1 query.
		$result = wp_get_archives(
			array(
				'type' => 'yearly',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries + 1, get_num_queries() );

		$num_queries = get_num_queries();

		// Cache is primed, expect no queries.
		$result = wp_get_archives(
			array(
				'type' => 'yearly',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );

		// Change type. Cache is not primed, expect 1 query.
		$result = wp_get_archives(
			array(
				'type' => 'daily',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries + 1, get_num_queries() );

		$num_queries = get_num_queries();

		// Cache is primed, expect no queries.
		$result = wp_get_archives(
			array(
				'type' => 'daily',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );

		// Change type. Cache is not primed, expect 1 query.
		$result = wp_get_archives(
			array(
				'type' => 'weekly',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries + 1, get_num_queries() );

		$num_queries = get_num_queries();

		// Cache is primed, expect no queries.
		$result = wp_get_archives(
			array(
				'type' => 'weekly',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );

		// Change type. Cache is not primed, expect 1 query.
		$result = wp_get_archives(
			array(
				'type' => 'postbypost',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries + 1, get_num_queries() );

		$num_queries = get_num_queries();

		// Cache is primed, expect no queries.
		$result = wp_get_archives(
			array(
				'type' => 'postbypost',
				'echo' => false,
			)
		);
		$this->assertIsString( $result );
		$this->assertSame( $time1, wp_cache_get( 'last_changed', 'posts' ) );
		$this->assertSame( $num_queries, get_num_queries() );
	}

	/**
	 * A week that spans the new year is split into two weekly archives.
	 *
	 * @ticket 52220
	 */
	public function test_weekly_archives_split_week_across_new_year() {
		update_option( 'start_of_week', 1 );
		update_option( 'date_format', 'Y-m-d' );

		self::factory()->post->create( array( 'post_date' => '2020-12-31 12:00:00' ) );
		self::factory()->post->create( array( 'post_date' => '2021-01-01 12:00:00' ) );

		$result = wp_get_archives(
			array(
				'type' => 'weekly',
				'echo' => false,
			)
		);

		$this->assertStringContainsString( 'm=2021&#038;w=0', $result, 'The first days of 2021 should link to week 0.' );
		$this->assertStringContainsString( 'm=2020&#038;w=53', $result, 'The last days of 2020 should link to week 53.' );
		$this->assertStringContainsString( '>2021-01-01&#8211;2021-01-03<', $result, 'The week 0 label should start on Jan 1.' );
		$this->assertStringContainsString( '>2020-12-28&#8211;2020-12-31<', $result, 'The week 53 label should end on Dec 31.' );
	}

	/**
	 * Archives with the same week number in different years are both listed.
	 *
	 * @ticket 52220
	 */
	public function test_weekly_archives_list_same_week_number_in_consecutive_years() {
		// With the week starting on Tuesday, Dec 31, 2025 and Jan 1, 2026 are both in week 52.
		update_option( 'start_of_week', 2 );

		self::factory()->post->create( array( 'post_date' => '2025-12-31 12:00:00' ) );
		self::factory()->post->create( array( 'post_date' => '2026-01-01 12:00:00' ) );

		$result = wp_get_archives(
			array(
				'type' => 'weekly',
				'echo' => false,
			)
		);

		$this->assertStringContainsString( 'm=2025&#038;w=52', $result );
		$this->assertStringContainsString( 'm=2026&#038;w=52', $result );
	}
}
