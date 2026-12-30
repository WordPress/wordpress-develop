<?php

/**
 * Test the `_set_cron_array()` function.
 *
 * @group cron
 * @covers ::_set_cron_array
 * @covers ::_save_cron_array
 */
class Cron_SetCronArray_Test extends WP_UnitTestCase {

	const TIMESTAMP = 4102444800;

	public function set_up() {
		parent::set_up();
		// Make sure the schedule is clear.
		_set_cron_array( array() );
	}

	public function tear_down() {
		// Make sure the schedule is clear.
		_set_cron_array( array() );
		parent::tear_down();
	}

	/**
	 * Tests the input validation for the `_set_cron_array()` function.
	 *
	 * Includes verifying that invalid input - typically `false` - does not result in a PHP
	 * deprecation notice on PHP 8.1 or higher.
	 *
	 * The notice that we should not see:
	 * `Deprecated: Automatic conversion of false to array is deprecated`.
	 *
	 * @ticket 53635
	 *
	 * @dataProvider data_set_cron_array_input_validation
	 *
	 * @param mixed $input    Cron "array".
	 * @param array $expected Expected array entry count of the cron option after update.
	 */
	public function test_set_cron_array_input_validation( $input, $expected ) {
		delete_option( 'cron' );
		$this->assertTrue( _set_cron_array( $input ) );

		$crons = get_option( 'cron' );
		$this->assertIsArray( $crons, 'Cron option is not an array.' );
		$this->assertArrayHasKey( 'version', $crons, 'Cron option does not have a "version" key.' );
		$this->assertCount( $expected, $crons, 'Cron option does not contain the expected nr of entries.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_set_cron_array_input_validation() {
		return array(
			'null'        => array(
				'input'    => null,
				'expected' => 1,
			),
			// Function _get_cron_array() may return `false`, so this is the PHP 8.1 "problem" test.
			'false'       => array(
				'input'    => false,
				'expected' => 1,
			),
			'empty array' => array(
				'input'    => array(),
				'expected' => 1,
			),
			'cron array'  => array(
				'input'    => array(
					'version' => 2,
					time()    => array(
						'hookname' => array(
							'event key' => array(
								'schedule' => 'schedule',
								'args'     => 'args',
								'interval' => 'interval',
							),
						),
					),
				),
				'expected' => 2,
			),
		);
	}

	/**
	 * Tests that `_set_cron_array()` returns `false` when the cron option was not updated.
	 *
	 * @dataProvider data_set_cron_array_returns_false_when_not_updated
	 *
	 * @param array $input    Cron array.
	 * @param mixed $wp_error Value to use for $wp_error.
	 */
	public function test_set_cron_array_returns_false_when_not_updated( $input, $wp_error ) {
		$this->assertFalse( _set_cron_array( $input ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_set_cron_array_returns_false_when_not_updated() {
		return array(
			'empty array' => array(
				'input'    => array(),
				'wp_error' => false,
			),
			'cron array'  => array(
				'input'    => array(
					'version' => 2,
				),
				'wp_error' => 0,
			),
		);
	}

	/**
	 * Tests that `_set_cron_array()` returns a WP_Error object when the cron option was not updated and `$wp_error` is truthy.
	 *
	 * @dataProvider data_set_cron_array_returns_WP_Error_when_not_updated
	 *
	 * @param array $input    Cron array.
	 * @param mixed $wp_error Value to use for $wp_error.
	 */
	public function test_set_cron_array_returns_WP_Error_when_not_updated( $input, $wp_error ) {
		$result = _set_cron_array( $input, $wp_error );
		$this->assertWPError( $result, 'Return value is not an instance of WP_Error.' );
		$this->assertSame( 'could_not_set', $result->get_error_code(), 'WP_Error error code does not match expected code.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_set_cron_array_returns_WP_Error_when_not_updated() {
		return array(
			'empty array' => array(
				'input'    => array(),
				'wp_error' => true,
			),
			'cron array'  => array(
				'input'    => array(
					'version' => 2,
				),
				'wp_error' => 1,
			),
		);
	}

	/**
	 * Tests that `_set_cron_array()` returns true when the cron option was updated and `$wp_error` is truthy.
	 */
	public function test_set_cron_array_does_not_return_WP_Error_when_updated() {
		$result = _set_cron_array(
			array(
				'version' => 2,
				time()    => array(
					'hookname' => array(
						'event key' => array(
							'schedule' => 'schedule',
							'args'     => 'args',
							'interval' => 'interval',
						),
					),
				),
			),
			true
		);

		$this->assertTrue( $result );
	}

	/**
	 * Runs a callback the way another request does: its changes are stored, but this request does not see them.
	 */
	private function in_another_request( $callback ) {
		$copy = wp_load_alloptions();
		$callback();
		wp_cache_set( 'alloptions', $copy, 'options' );
	}

	/**
	 * @ticket 63830
	 * @dataProvider data_should_keep_the_changes_of_another_request
	 */
	public function test_should_keep_the_changes_of_another_request( $writer, $args, $expected ) {
		wp_schedule_single_event( self::TIMESTAMP, 'gone' );
		wp_schedule_single_event( self::TIMESTAMP, 'mine' );
		$this->in_another_request( static fn() => wp_unschedule_event( self::TIMESTAMP, 'gone' ) && wp_schedule_single_event( self::TIMESTAMP, 'theirs' ) );

		$this->assertNotEmpty( $writer( ...$args ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertSameSets( $expected, array_keys( _get_cron_array()[ self::TIMESTAMP ] ) );
	}

	public static function data_should_keep_the_changes_of_another_request() {
		return array(
			array( 'wp_schedule_single_event', array( self::TIMESTAMP, 'new' ), array( 'mine', 'new', 'theirs' ) ),
			array( 'wp_schedule_event', array( self::TIMESTAMP, 'hourly', 'new' ), array( 'mine', 'new', 'theirs' ) ),
			array( 'wp_reschedule_event', array( self::TIMESTAMP, 'hourly', 'mine' ), array( 'mine', 'theirs' ) ),
			array( 'wp_unschedule_event', array( self::TIMESTAMP, 'mine' ), array( 'theirs' ) ),
			array( 'wp_clear_scheduled_hook', array( 'mine' ), array( 'theirs' ) ),
			array( 'wp_unschedule_hook', array( 'mine' ), array( 'theirs' ) ),
		);
	}

	/**
	 * @ticket 63830
	 */
	public function test_should_keep_an_event_that_a_filter_schedules() {
		foreach ( array( 'schedule_event', 'pre_update_option_cron' ) as $filter ) {
			$callback = static function ( $value ) use ( $filter, &$callback ) {
				remove_filter( $filter, $callback );
				wp_schedule_single_event( self::TIMESTAMP, "inside_$filter" );
				return $value;
			};
			add_filter( $filter, $callback );

			$this->assertTrue( wp_schedule_single_event( self::TIMESTAMP, "outside_$filter" ) );
			$this->assertSame( self::TIMESTAMP, wp_next_scheduled( "inside_$filter" ) );
		}
	}

	/**
	 * @ticket 63830
	 */
	public function test_should_not_schedule_an_event_another_request_has_scheduled() {
		$this->in_another_request( static fn() => wp_schedule_event( self::TIMESTAMP, 'hourly', 'recurring' ) );
		$this->assertSame( 'duplicate_event', wp_schedule_event( self::TIMESTAMP + 60, 'hourly', 'recurring', array(), true )->get_error_code() );
		$this->in_another_request( static fn() => wp_schedule_single_event( self::TIMESTAMP, 'single' ) );
		$this->assertSame( 'duplicate_event', wp_schedule_single_event( self::TIMESTAMP + 60, 'single', array(), true )->get_error_code() );
		$this->assertSame( array( self::TIMESTAMP ), array_keys( _get_cron_array() ) );
	}

	/**
	 * @ticket 63830
	 * @dataProvider data_should_not_overwrite_a_request_that_keeps_saving
	 */
	public function test_should_not_overwrite_a_request_that_keeps_saving( $times, $expected ) {
		global $wpdb;

		wp_schedule_single_event( self::TIMESTAMP, 'first' );
		$saved = 0;
		add_filter(
			'pre_update_option_cron',
			static function ( $value ) use ( $wpdb, $times, &$saved ) {
				if ( $saved < $times ) {
					$cron = unserialize( $wpdb->get_var( "SELECT option_value FROM $wpdb->options WHERE option_name = 'cron'" ) );

					$cron[ self::TIMESTAMP ][ 'theirs_' . $saved++ ][ md5( serialize( array() ) ) ] = array(
						'schedule' => false,
						'args'     => array(),
					);
					$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $cron ) ), array( 'option_name' => 'cron' ) );
				}
				return $value;
			}
		);

		$this->assertSame( $expected, wp_schedule_single_event( self::TIMESTAMP, 'mine' ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertCount( 1 + $saved + (int) $expected, _get_cron_array()[ self::TIMESTAMP ] );
	}

	public static function data_should_not_overwrite_a_request_that_keeps_saving() {
		return array(
			'three times' => array( 3, true ),
			'always'      => array( PHP_INT_MAX, false ),
		);
	}

	/**
	 * @ticket 63830
	 */
	public function test_should_not_query_the_database_more_than_needed() {
		unset( $GLOBALS['wp_actions']['update_option_cron'] );
		$queries = get_num_queries();

		wp_schedule_single_event( self::TIMESTAMP, 'first' );
		$this->assertSame( ++$queries, get_num_queries(), 'The first change of a request should only save.' );

		wp_schedule_single_event( self::TIMESTAMP, 'second' );
		$queries += 2;
		$this->assertSame( $queries, get_num_queries(), 'A later change should look and save.' );

		wp_schedule_single_event( self::TIMESTAMP, 'second' );
		wp_unschedule_event( self::TIMESTAMP, 'other' );
		$this->assertSame( $queries, get_num_queries(), 'A call that changes nothing should not query.' );
	}

	/**
	 * @ticket 63830
	 */
	public function test_update_option_should_only_replace_the_expected_value() {
		update_option( 'foo', 'old' );
		$this->assertFalse( update_option( 'foo', 'new', null, array( 'expected' => 'other' ) ) );
		$this->assertTrue( update_option( 'foo', 'new', null, array( 'expected' => 'old' ) ) );
		$this->assertTrue( update_option( 'foo', 'newer', null, 'yes' ), 'A fourth argument that is not an array should be ignored.' );
		$this->assertTrue( update_option( 'foo', 'newest', null, new stdClass() ), 'A fourth argument that is not an array should be ignored.' );
	}
}
