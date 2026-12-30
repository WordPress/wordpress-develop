<?php

/**
 * Test the `_set_cron_array()` function.
 *
 * @group cron
 * @covers ::_set_cron_array
 * @covers ::_update_cron_array
 * @covers ::_reload_cron_option
 */
class Cron_SetCronArray_Test extends WP_UnitTestCase {

	/**
	 * Timestamp for the events, far in the future.
	 *
	 * @var int
	 */
	private const TIMESTAMP = 4102444800;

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
	 * Runs a callback as another request, whose changes this request does not see.
	 *
	 * @param callable $callback Callback that changes options.
	 */
	private function in_another_request( $callback ) {
		$copy = wp_load_alloptions();
		$callback();
		wp_cache_set( 'alloptions', $copy, 'options' );
	}

	/**
	 * Tests that a change keeps what another request has saved in the meantime.
	 *
	 * @ticket 63830
	 *
	 * @dataProvider data_should_keep_the_changes_of_another_request
	 *
	 * @param callable $writer   Function that changes the cron array.
	 * @param array    $args     Arguments for the function.
	 * @param string[] $expected Hooks that should be scheduled afterwards.
	 */
	public function test_should_keep_the_changes_of_another_request( $writer, $args, $expected ) {
		wp_schedule_single_event( self::TIMESTAMP, 'gone' );
		wp_schedule_event( self::TIMESTAMP, 'hourly', 'mine' );
		$this->in_another_request(
			static function () {
				wp_unschedule_event( self::TIMESTAMP, 'gone' );
				wp_schedule_single_event( self::TIMESTAMP, 'theirs' );
			}
		);

		// Simulate the first change of a request, which only detects the other one when it saves.
		unset( $GLOBALS['wp_actions']['update_option_cron'] );
		$filtered = did_filter( 'schedule_event' );
		$errors   = did_action( 'wp_error_added' );
		$this->assertContains( $writer( ...$args ), array( true, 1 ) );
		$this->assertLessThanOrEqual( $filtered + 1, did_filter( 'schedule_event' ), 'A retry should not run the schedule_event filter again.' );
		$this->assertSame( $errors, did_action( 'wp_error_added' ), 'A retry should not report an error.' );
		wp_cache_delete( 'alloptions', 'options' );
		$hooks = array_map( 'array_keys', array_values( _get_cron_array() ) );
		$this->assertSameSets( $expected, array_merge( ...$hooks ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_keep_the_changes_of_another_request() {
		return array(
			'schedule a single event'    => array( 'wp_schedule_single_event', array( self::TIMESTAMP, 'new' ), array( 'mine', 'new', 'theirs' ) ),
			'schedule a recurring event' => array( 'wp_schedule_event', array( self::TIMESTAMP, 'hourly', 'new' ), array( 'mine', 'new', 'theirs' ) ),
			'reschedule an event'        => array( 'wp_reschedule_event', array( self::TIMESTAMP, 'hourly', 'mine' ), array( 'mine', 'mine', 'theirs' ) ),
			'unschedule an event'        => array( 'wp_unschedule_event', array( self::TIMESTAMP, 'mine' ), array( 'theirs' ) ),
			'clear a scheduled hook'     => array( 'wp_clear_scheduled_hook', array( 'mine' ), array( 'theirs' ) ),
			'unschedule a hook'          => array( 'wp_unschedule_hook', array( 'mine' ), array( 'theirs' ) ),
		);
	}

	/**
	 * Tests that a change keeps an event that a filter schedules.
	 *
	 * @ticket 63830
	 */
	public function test_should_keep_an_event_that_a_filter_schedules() {
		foreach ( array( 'schedule_event', 'sanitize_option_cron', 'pre_update_option_cron' ) as $filter ) {
			$callback = static function ( $value ) use ( $filter, &$callback ) {
				remove_filter( $filter, $callback );
				wp_schedule_single_event( self::TIMESTAMP, "inside_{$filter}" );
				return $value;
			};
			add_filter( $filter, $callback );

			$this->assertTrue( wp_schedule_single_event( self::TIMESTAMP, "outside_{$filter}" ) );
			$this->assertSame( self::TIMESTAMP, wp_next_scheduled( "inside_{$filter}" ) );
		}
	}

	/**
	 * Tests that an event from another request is not scheduled again.
	 *
	 * @ticket 63830
	 */
	public function test_should_not_schedule_an_event_another_request_has_scheduled() {
		$this->in_another_request( static fn() => wp_schedule_event( self::TIMESTAMP, 'hourly', 'recurring' ) );
		$recurring = wp_schedule_event( self::TIMESTAMP + 60, 'hourly', 'recurring', array(), true );
		$this->assertWPError( $recurring );
		$this->assertSame( 'duplicate_event', $recurring->get_error_code() );

		$this->in_another_request( static fn() => wp_schedule_single_event( self::TIMESTAMP, 'single' ) );
		$single = wp_schedule_single_event( self::TIMESTAMP + 60, 'single', array(), true );
		$this->assertWPError( $single );
		$this->assertSame( 'duplicate_event', $single->get_error_code() );
		$this->assertSame( array( self::TIMESTAMP ), array_keys( _get_cron_array() ) );

		$this->in_another_request( static fn() => wp_schedule_single_event( self::TIMESTAMP, 'both' ) );
		$this->assertTrue( wp_schedule_event( self::TIMESTAMP + 60, 'hourly', 'both' ), 'A single event is not a copy of a recurring one.' );
	}

	/**
	 * Tests that repeated conflicts keep the events of the other request.
	 *
	 * @ticket 63830
	 *
	 * @dataProvider data_should_not_overwrite_a_request_that_keeps_saving
	 *
	 * @param int  $times    How many times the other request saves.
	 * @param bool $expected Whether the change should succeed.
	 */
	public function test_should_not_overwrite_a_request_that_keeps_saving( $times, $expected ) {
		wp_schedule_single_event( self::TIMESTAMP, 'first' );
		$saved    = 0;
		$callback = function ( $value ) use ( $times, &$saved, &$callback ) {
			if ( $saved < $times ) {
				++$saved;
				remove_filter( 'pre_update_option_cron', $callback );
				$this->in_another_request( static fn() => wp_schedule_single_event( self::TIMESTAMP, "theirs_{$saved}" ) );
				add_filter( 'pre_update_option_cron', $callback );
			}
			return $value;
		};
		add_filter( 'pre_update_option_cron', $callback );

		$this->assertSame( $expected, wp_schedule_single_event( self::TIMESTAMP, 'mine' ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertCount( 1 + $saved + (int) $expected, _get_cron_array()[ self::TIMESTAMP ] );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_not_overwrite_a_request_that_keeps_saving() {
		return array(
			'three times' => array( 3, true ),
			'always'      => array( PHP_INT_MAX, false ),
		);
	}

	/**
	 * Tests the number of database queries of a change without a conflict.
	 *
	 * @ticket 63830
	 */
	public function test_should_not_query_the_database_more_than_needed() {
		unset( $GLOBALS['wp_actions']['update_option_cron'] );
		$queries = get_num_queries();

		wp_schedule_single_event( self::TIMESTAMP, 'first' );
		$this->assertSame( ++$queries, get_num_queries(), 'The first change should run one query.' );

		wp_schedule_single_event( self::TIMESTAMP, 'second' );
		$queries += 2;
		$this->assertSame( $queries, get_num_queries(), 'A later change should run two queries.' );

		wp_schedule_single_event( self::TIMESTAMP, 'second' );
		$this->assertSame( $queries, get_num_queries(), 'A duplicate should not run a query.' );
	}

	/**
	 * Tests that a change is not repeated if a filter prevents saving.
	 *
	 * @ticket 63830
	 */
	public function test_should_try_once_if_a_filter_prevents_saving() {
		wp_schedule_single_event( self::TIMESTAMP, 'first' );
		$tries = did_filter( 'pre_update_option_cron' );
		add_filter( 'pre_update_option_cron', static fn( $value, $old_value ) => $old_value, 10, 2 );

		$this->assertFalse( wp_schedule_single_event( self::TIMESTAMP, 'second' ) );
		$this->assertSame( $tries + 1, did_filter( 'pre_update_option_cron' ) );
	}

	/**
	 * Tests that a change keeps other events if the option is not autoloaded.
	 *
	 * @ticket 63830
	 */
	public function test_should_keep_events_of_an_option_that_is_not_autoloaded() {
		wp_schedule_single_event( self::TIMESTAMP, 'mine' );
		wp_set_option_autoload( 'cron', false );
		_get_cron_array();
		$copy = wp_cache_get( 'cron', 'options' );
		wp_schedule_single_event( self::TIMESTAMP, 'theirs' );
		$this->assertTrue( wp_set_option_autoload( 'cron', false ), 'Saving should have turned autoloading on again.' );
		wp_cache_set( 'cron', $copy, 'options' );
		unset( $GLOBALS['wp_actions']['update_option_cron'] );

		$this->assertTrue( wp_unschedule_event( self::TIMESTAMP, 'mine' ) );
		$this->assertSame( array( 'theirs' ), array_keys( _get_cron_array()[ self::TIMESTAMP ] ) );
	}

	/**
	 * Tests that update_option() only replaces the expected value.
	 *
	 * @ticket 63830
	 *
	 * @covers ::update_option
	 */
	public function test_update_option_should_only_replace_the_expected_value() {
		global $wpdb;

		foreach ( array( 'on', 'off' ) as $autoload ) {
			update_option( 'foo', 'BAR', 'on' === $autoload );
			$this->assertFalse( update_option( 'foo', 'new', null, array( 'expected' => 'bar' ) ) );
			$this->assertTrue( update_option( 'foo', 'new', null, array( 'expected' => 'BAR' ) ) );
			$this->assertSame( $autoload, $wpdb->get_var( "SELECT autoload FROM $wpdb->options WHERE option_name = 'foo'" ) );
		}

		$this->assertTrue( update_option( 'foo', 'newest', null, new stdClass() ), 'A fourth argument that is not an array should be ignored.' );
		$this->assertFalse( update_option( 'missing', 'new', null, array( 'expected' => 'old' ) ), 'An option that does not exist should not be added.' );
	}
}
