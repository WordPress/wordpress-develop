<?php

/**
 * Test the cron scheduling functions
 *
 * @group cron
 */
class Tests_Cron extends WP_UnitTestCase {
	/**
	 * @var array Cron array for testing preflight filters.
	 */
	private $preflight_cron_array;

	/**
	 * @var int Timestamp of now() + 30 minutes;
	 */
	private $plus_thirty_minutes;

	public function set_up() {
		parent::set_up();
		// Make sure the schedule is clear.
		_set_cron_array( array() );
		$this->preflight_cron_array = array();
		$this->plus_thirty_minutes  = strtotime( '+30 minutes' );
	}

	public function tear_down() {
		// Make sure the schedule is clear.
		_set_cron_array( array() );
		parent::tear_down();
	}

	/**
	 * Tests that the scheduled publication hook publishes a post whose date is due.
	 *
	 * @ticket 65772
	 * @group post
	 * @covers ::check_and_publish_future_post
	 */
	public function test_scheduled_post_should_publish_when_due() {
		global $wpdb;

		$future_date = gmdate( 'Y-m-d H:i:s', $this->plus_thirty_minutes );
		$post_id     = self::factory()->post->create(
			array(
				'post_status'   => 'future',
				'post_date'     => get_date_from_gmt( $future_date ),
				'post_date_gmt' => $future_date,
			)
		);
		$event       = wp_get_scheduled_event( 'publish_future_post', array( $post_id ) );

		$this->assertNotFalse( $event, 'Creating a future post should schedule publication.' );

		// Make the post due without letting wp_update_post() publish it during setup.
		$past_date = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		$this->assertSame(
			1,
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_date'     => get_date_from_gmt( $past_date ),
					'post_date_gmt' => $past_date,
				),
				array( 'ID' => $post_id )
			)
		);
		clean_post_cache( $post_id );
		$this->assertSame( 'future', get_post_status( $post_id ), 'Setup must not publish the post.' );

		// Cron removes a single event before calling its hook.
		$this->assertTrue( wp_unschedule_event( $event->timestamp, $event->hook, $event->args ) );

		// Exercise the registered callback with the scheduled event's real arguments.
		do_action_ref_array( $event->hook, $event->args );

		clean_post_cache( $post_id );
		$this->assertSame( 'publish', get_post_status( $post_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $post_id ) ) );
	}

	/**
	 * Tests that an early publication hook leaves the post scheduled for its date.
	 *
	 * @ticket 65772
	 * @group post
	 * @covers ::check_and_publish_future_post
	 */
	public function test_scheduled_post_should_not_publish_before_due() {
		$future_date = gmdate( 'Y-m-d H:i:s', $this->plus_thirty_minutes );
		$post_id     = self::factory()->post->create(
			array(
				'post_status'   => 'future',
				'post_date'     => get_date_from_gmt( $future_date ),
				'post_date_gmt' => $future_date,
			)
		);
		$event       = wp_get_scheduled_event( 'publish_future_post', array( $post_id ) );

		$this->assertNotFalse( $event );
		$this->assertSame( 'future', get_post_status( $post_id ) );

		// Cron removes a single event before calling its hook. An early call must reschedule it.
		$this->assertTrue( wp_unschedule_event( $event->timestamp, $event->hook, $event->args ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $post_id ) ) );

		do_action_ref_array( $event->hook, $event->args );

		clean_post_cache( $post_id );
		$this->assertSame( 'future', get_post_status( $post_id ) );
		$this->assertSame( $this->plus_thirty_minutes, wp_next_scheduled( 'publish_future_post', array( $post_id ) ) );
	}

	/**
	 * @ticket 65772
	 * @group post
	 * @covers ::check_and_publish_future_post
	 */
	public function test_draft_post_should_not_publish_when_scheduled_hook_fires() {
		$post_id = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		do_action_ref_array( 'publish_future_post', array( $post_id ) );

		clean_post_cache( $post_id );
		$this->assertSame( 'draft', get_post_status( $post_id ) );
	}

	/**
	 * @ticket 65772
	 * @group post
	 * @covers ::check_and_publish_future_post
	 */
	public function test_missing_post_should_be_ignored_when_scheduled_hook_fires() {
		do_action_ref_array( 'publish_future_post', array( PHP_INT_MAX ) );

		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( PHP_INT_MAX ) ) );
	}

	/**
	 * @covers ::wp_get_schedule
	 */
	public function test_wp_get_schedule_empty() {
		// Nothing scheduled.
		$hook = __FUNCTION__;
		$this->assertFalse( wp_get_schedule( $hook ) );
	}

	/**
	 * @covers ::wp_schedule_single_event
	 */
	public function test_schedule_event_single() {
		// Schedule an event and make sure it's returned by wp_next_scheduled().
		$hook      = __FUNCTION__;
		$timestamp = strtotime( '+1 hour' );

		$scheduled = wp_schedule_single_event( $timestamp, $hook );
		$this->assertTrue( $scheduled );
		$this->assertSame( $timestamp, wp_next_scheduled( $hook ) );

		// It's a non-recurring event.
		$this->assertFalse( wp_get_schedule( $hook ) );
	}

	/**
	 * @covers ::wp_schedule_single_event
	 */
	public function test_schedule_event_single_args() {
		// Schedule an event with arguments and make sure it's returned by wp_next_scheduled().
		$hook      = 'event';
		$timestamp = strtotime( '+1 hour' );
		$args      = array( 'foo' );

		$scheduled = wp_schedule_single_event( $timestamp, $hook, $args );
		$this->assertTrue( $scheduled );
		// This returns the timestamp only if we provide matching args.
		$this->assertSame( $timestamp, wp_next_scheduled( $hook, $args ) );
		// These don't match so return nothing.
		$this->assertFalse( wp_next_scheduled( $hook ) );
		$this->assertFalse( wp_next_scheduled( $hook, array( 'bar' ) ) );

		// It's a non-recurring event.
		$this->assertFalse( wp_get_schedule( $hook, $args ) );
	}

	/**
	 * @covers ::wp_schedule_event
	 */
	public function test_schedule_event() {
		// Schedule an event and make sure it's returned by wp_next_scheduled().
		$hook      = __FUNCTION__;
		$recur     = 'hourly';
		$timestamp = strtotime( '+1 hour' );

		$scheduled = wp_schedule_event( $timestamp, $recur, $hook );
		$this->assertTrue( $scheduled );
		// It's scheduled for the right time.
		$this->assertSame( $timestamp, wp_next_scheduled( $hook ) );
		// It's a recurring event.
		$this->assertSame( $recur, wp_get_schedule( $hook ) );
	}

	/**
	 * @covers ::wp_schedule_event
	 */
	public function test_schedule_event_args() {
		// Schedule an event and make sure it's returned by wp_next_scheduled().
		$hook      = 'event';
		$timestamp = strtotime( '+1 hour' );
		$recur     = 'hourly';
		$args      = array( 'foo' );

		$scheduled = wp_schedule_event( $timestamp, 'hourly', $hook, $args );
		$this->assertTrue( $scheduled );
		// This returns the timestamp only if we provide matching args.
		$this->assertSame( $timestamp, wp_next_scheduled( $hook, $args ) );
		// These don't match so return nothing.
		$this->assertFalse( wp_next_scheduled( $hook ) );
		$this->assertFalse( wp_next_scheduled( $hook, array( 'bar' ) ) );

		$this->assertSame( $recur, wp_get_schedule( $hook, $args ) );
	}

	/**
	 * Tests that a call to wp_schedule_event() on a site without any scheduled events
	 * does not result in a PHP deprecation notice on PHP 8.1 or higher.
	 *
	 * The notice that we should not see:
	 * `Deprecated: Automatic conversion of false to array is deprecated`.
	 *
	 * @ticket 53635
	 *
	 * @covers ::wp_schedule_event
	 */
	public function test_wp_schedule_event_without_cron_option_does_not_throw_deprecation_notice() {
		delete_option( 'cron' );

		// Verify that the cause of the error is in place.
		$this->assertIsArray( _get_cron_array(), '_get_cron_array() does not return an array.' );
		$this->assertEmpty( _get_cron_array(), '_get_cron_array() does not return an empty array.' );

		$hook      = __FUNCTION__;
		$timestamp = strtotime( '+10 minutes' );

		// Add an event.
		$this->assertTrue( wp_schedule_event( $timestamp, 'daily', $hook ) );
	}

	/**
	 * Tests that a call to wp_schedule_single_event() on a site without any scheduled events
	 * does not result in the value "false" being added into the cron array.
	 *
	 * @ticket 53950
	 *
	 * @covers ::wp_schedule_single_event
	 */
	public function test_wp_schedule_single_event_without_cron_option() {
		delete_option( 'cron' );

		// Verify that the cause of the error is in place.
		$this->assertIsArray( _get_cron_array(), '_get_cron_array() does not return an array.' );
		$this->assertEmpty( _get_cron_array(), '_get_cron_array() does not return an empty array.' );

		$hook      = __FUNCTION__;
		$timestamp = strtotime( '+10 minutes' );

		// Add an event.
		$this->assertTrue( wp_schedule_single_event( $timestamp, $hook ), 'Scheduling single event failed' );

		// Verify that "false" is not a value in the final cron array.
		$this->assertNotContains( false, get_option( 'cron' ), 'Resulting cron array contains the value "false"' );
	}

	/**
	 * @covers ::wp_unschedule_event
	 */
	public function test_unschedule_event() {
		// Schedule an event and make sure it's returned by wp_next_scheduled().
		$hook      = __FUNCTION__;
		$timestamp = strtotime( '+1 hour' );

		wp_schedule_single_event( $timestamp, $hook );
		$this->assertSame( $timestamp, wp_next_scheduled( $hook ) );

		// Now unschedule it and make sure it's gone.
		$unscheduled = wp_unschedule_event( $timestamp, $hook );
		$this->assertTrue( $unscheduled );
		$this->assertFalse( wp_next_scheduled( $hook ) );
	}

	/**
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_clear_schedule() {
		$hook = __FUNCTION__;
		$args = array( 'arg1' );

		// Schedule several events with and without arguments.
		wp_schedule_single_event( strtotime( '+1 hour' ), $hook );
		wp_schedule_single_event( strtotime( '+2 hour' ), $hook );
		wp_schedule_single_event( strtotime( '+3 hour' ), $hook, $args );
		wp_schedule_single_event( strtotime( '+4 hour' ), $hook, $args );

		// Make sure they're returned by wp_next_scheduled().
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook ) );
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook, $args ) );

		// Clear the schedule for the no args events and make sure it's gone.
		$hook_unscheduled = wp_clear_scheduled_hook( $hook );
		$this->assertSame( 2, $hook_unscheduled );
		$this->assertFalse( wp_next_scheduled( $hook ) );
		// The args events should still be there.
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook, $args ) );

		// Clear the schedule for the args events and make sure they're gone too.
		// Note: wp_clear_scheduled_hook() expects args passed directly, rather than as an array.
		$args_unscheduled = wp_clear_scheduled_hook( $hook, $args );
		$this->assertSame( 2, $args_unscheduled );
		$this->assertFalse( wp_next_scheduled( $hook, $args ) );
	}

	/**
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_clear_undefined_schedule() {
		$hook = __FUNCTION__;
		$args = array( 'arg1' );

		wp_schedule_single_event( strtotime( '+1 hour' ), $hook, $args );
		wp_schedule_single_event( strtotime( '+2 hour' ), $hook, $args );

		// Clear the schedule for no args events and ensure no events are cleared.
		$hook_unscheduled = wp_clear_scheduled_hook( $hook );
		$this->assertSame( 0, $hook_unscheduled );
	}

	/**
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_clear_schedule_multiple_args() {
		$hook = __FUNCTION__;
		$args = array( 'arg1', 'arg2' );

		// Schedule several events with and without arguments.
		wp_schedule_single_event( strtotime( '+1 hour' ), $hook );
		wp_schedule_single_event( strtotime( '+2 hour' ), $hook );
		wp_schedule_single_event( strtotime( '+3 hour' ), $hook, $args );
		wp_schedule_single_event( strtotime( '+4 hour' ), $hook, $args );

		// Make sure they're returned by wp_next_scheduled().
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook ) );
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook, $args ) );

		// Clear the schedule for the no args events and make sure it's gone.
		wp_clear_scheduled_hook( $hook );
		$this->assertFalse( wp_next_scheduled( $hook ) );
		// The args events should still be there.
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook, $args ) );

		// Clear the schedule for the args events and make sure they're gone too.
		// Note: wp_clear_scheduled_hook() used to expect args passed directly, rather than as an array pre WP 3.0.
		wp_clear_scheduled_hook( $hook, $args );
		$this->assertFalse( wp_next_scheduled( $hook, $args ) );
	}

	/**
	 * Tests that a single argument passed outside an array identifies the same event as the array form.
	 *
	 * @ticket 34913
	 *
	 * @dataProvider data_non_array_cron_args
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_next_scheduled
	 * @covers ::wp_clear_scheduled_hook
	 *
	 * @expectedIncorrectUsage wp_schedule_single_event
	 * @expectedIncorrectUsage wp_next_scheduled
	 * @expectedDeprecated wp_clear_scheduled_hook
	 *
	 * @param mixed $arg The argument passed to the cron functions.
	 */
	public function test_clear_scheduled_hook_with_non_array_args( $arg ) {
		$hook      = __FUNCTION__;
		$timestamp = $this->plus_thirty_minutes;

		$this->assertTrue( wp_schedule_single_event( $timestamp, $hook, $arg ), 'The event should be scheduled.' );

		$key    = md5( serialize( array( $arg ) ) );
		$events = _get_cron_array()[ $timestamp ][ $hook ];

		$this->assertSame( array( $key ), array_keys( $events ), 'The event should be stored under the key of the array form.' );
		$this->assertIsArray( $events[ $key ]['args'], 'The arguments should be stored as an array.' );
		$this->assertSame( $timestamp, wp_next_scheduled( $hook, $arg ), 'The event should be found by the original argument.' );
		$this->assertSame( $timestamp, wp_next_scheduled( $hook, array( $arg ) ), 'The event should be found by the array form.' );
		$this->assertFalse( wp_next_scheduled( $hook ), 'The event should differ from one without arguments.' );
		$this->assertFalse( wp_schedule_single_event( $timestamp, $hook, array( $arg ) ), 'The array form should be a duplicate.' );
		$this->assertSame( 1, wp_clear_scheduled_hook( $hook, $arg ), 'The event should be cleared.' );
		$this->assertSame( array(), _get_cron_array(), 'No events should remain.' );
		$this->assertStringContainsString( $hook, $this->caught_doing_it_wrong['wp_schedule_single_event'], 'The notice should name the hook.' );
	}

	/**
	 * Data provider for test_clear_scheduled_hook_with_non_array_args().
	 *
	 * @return array<string, array{ 0: mixed }>
	 */
	public static function data_non_array_cron_args() {
		return array(
			'string'  => array( 'str' ),
			'integer' => array( 0 ),
			'false'   => array( false ),
			'null'    => array( null ),
			'object'  => array( (object) array( 'id' => 34913 ) ),
		);
	}

	/**
	 * Tests that recurring events accept a non-array argument throughout their lifecycle.
	 *
	 * @ticket 34913
	 *
	 * @covers ::wp_schedule_event
	 * @covers ::wp_get_schedule
	 * @covers ::wp_get_scheduled_event
	 * @covers ::wp_reschedule_event
	 * @covers ::wp_unschedule_event
	 *
	 * @expectedIncorrectUsage wp_schedule_event
	 * @expectedIncorrectUsage wp_get_schedule
	 * @expectedIncorrectUsage wp_get_scheduled_event
	 * @expectedIncorrectUsage wp_reschedule_event
	 * @expectedIncorrectUsage wp_unschedule_event
	 */
	public function test_recurring_event_with_non_array_args() {
		$hook      = __FUNCTION__;
		$timestamp = $this->plus_thirty_minutes;

		$this->assertTrue( wp_schedule_event( $timestamp, 'hourly', $hook, 'str' ), 'The event should be scheduled.' );
		$this->assertSame( 'hourly', wp_get_schedule( $hook, 'str' ), 'The schedule should be found.' );
		$this->assertSame( array( 'str' ), wp_get_scheduled_event( $hook, 'str', $timestamp )->args, 'The arguments should be an array.' );
		$this->assertTrue( wp_reschedule_event( $timestamp, 'hourly', $hook, 'str' ), 'The event should be rescheduled.' );
		$this->assertTrue( wp_unschedule_event( $timestamp, $hook, 'str' ), 'The first occurrence should be unscheduled.' );
		$this->assertSame( 1, wp_clear_scheduled_hook( $hook, array( 'str' ) ), 'Only the next occurrence should remain.' );
	}

	/**
	 * Tests that an event already stored with a non-array argument can be run and removed.
	 *
	 * @ticket 34913
	 *
	 * @covers ::wp_get_ready_cron_jobs
	 * @covers ::wp_next_scheduled
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_stored_event_with_non_array_args() {
		$hook      = __FUNCTION__;
		$timestamp = time() - MINUTE_IN_SECONDS;
		$args      = array( 'str' );
		$key       = md5( serialize( 'str' ) );

		$crons = array();

		$crons[ $timestamp ][ $hook ][ $key ] = array(
			'schedule' => false,
			'args'     => 'str',
		);
		_set_cron_array( $crons );

		$ready = wp_get_ready_cron_jobs();
		$this->assertSame( $args, $ready[ $timestamp ][ $hook ][ $key ]['args'], 'The callback should receive an array of arguments.' );
		$this->assertSame( $timestamp, wp_next_scheduled( $hook, $args ), 'The event should be found by the array form.' );
		$this->assertFalse( wp_schedule_single_event( $timestamp, $hook, $args ), 'The array form should be a duplicate.' );
		$this->assertSame( $crons, _get_cron_array(), 'The stored event should not be rewritten.' );
		$this->assertSame( 1, wp_clear_scheduled_hook( $hook, $args ), 'The event should be cleared.' );
		$this->assertSame( array(), _get_cron_array(), 'No events should remain.' );
	}

	/**
	 * Tests that the 'schedule_event' filter receives the arguments as originally passed.
	 *
	 * @ticket 34913
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 *
	 * @expectedIncorrectUsage wp_schedule_single_event
	 * @expectedIncorrectUsage wp_schedule_event
	 */
	public function test_schedule_event_filter_receives_original_non_array_args() {
		$hook      = __FUNCTION__;
		$timestamp = $this->plus_thirty_minutes;
		$observed  = array();

		add_filter(
			'schedule_event',
			static function ( $event ) use ( &$observed ) {
				$observed[] = $event->args;
				return $event;
			}
		);

		wp_schedule_single_event( $timestamp, $hook, 'single' );
		wp_schedule_event( $timestamp, 'daily', $hook, 'recurring' );

		$this->assertSame( array( 'single', 'recurring' ), $observed, 'The filter should receive the original arguments.' );
		$this->assertSame( $timestamp, wp_next_scheduled( $hook, array( 'single' ) ), 'The single event should be stored in the array form.' );
		$this->assertSame( $timestamp, wp_next_scheduled( $hook, array( 'recurring' ) ), 'The recurring event should be stored in the array form.' );
	}

	/**
	 * Tests that running one of two events with matching arguments leaves the other in the queue.
	 *
	 * An event stored with the argument 'str' and one stored with array( 'str' ) have different
	 * keys, so both can exist at the same timestamp. wp-cron.php unschedules each event before
	 * running its callback, so if that callback stops the request, the other event must remain.
	 *
	 * @ticket 34913
	 *
	 * @dataProvider data_matching_non_array_and_array_events
	 *
	 * @covers ::wp_get_ready_cron_jobs
	 * @covers ::wp_unschedule_event
	 *
	 * @param array $non_array_event Event stored with a non-array argument.
	 * @param array $array_event     Event stored with an array of arguments.
	 */
	public function test_matching_non_array_and_array_events_are_unscheduled_separately( $non_array_event, $array_event ) {
		$hook      = __FUNCTION__;
		$timestamp = time() - MINUTE_IN_SECONDS;
		$remaining = array(
			md5( serialize( 'str' ) )          => $non_array_event,
			md5( serialize( array( 'str' ) ) ) => $array_event,
		);

		_set_cron_array( array( $timestamp => array( $hook => $remaining ) ) );

		$ready = wp_get_ready_cron_jobs()[ $timestamp ][ $hook ];
		$this->assertCount( 2, $ready, 'Both events should be ready to run.' );

		foreach ( $ready as $key => $event ) {
			$this->assertSame( array( 'str' ), $event['args'], 'The callback should receive an array of arguments.' );
			$this->assertSame( $remaining[ $key ]['schedule'], $event['schedule'], 'The event should keep its own schedule.' );

			wp_unschedule_event( $timestamp, $hook, $event['args'] );
			unset( $remaining[ $key ] );

			$this->assertSame( $remaining, _get_cron_array()[ $timestamp ][ $hook ] ?? array(), 'Only the event being run should be unscheduled.' );
		}
	}

	/**
	 * Data provider for test_matching_non_array_and_array_events_are_unscheduled_separately().
	 *
	 * @return array<string, array{ 0: array, 1: array }>
	 */
	public static function data_matching_non_array_and_array_events() {
		$single    = array( 'schedule' => false );
		$recurring = array(
			'schedule' => 'hourly',
			'interval' => HOUR_IN_SECONDS,
		);

		return array(
			'single non-array and recurring array' => array(
				$single + array( 'args' => 'str' ),
				$recurring + array( 'args' => array( 'str' ) ),
			),
			'recurring non-array and single array' => array(
				$recurring + array( 'args' => 'str' ),
				$single + array( 'args' => array( 'str' ) ),
			),
		);
	}

	/**
	 * Tests that clearing a hook removes both forms of the same argument.
	 *
	 * @ticket 34913
	 *
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_clear_scheduled_hook_removes_matching_non_array_and_array_events() {
		$hook   = __FUNCTION__;
		$events = array(
			md5( serialize( 'str' ) )          => array(
				'schedule' => false,
				'args'     => 'str',
			),
			md5( serialize( array( 'str' ) ) ) => array(
				'schedule' => 'hourly',
				'args'     => array( 'str' ),
				'interval' => HOUR_IN_SECONDS,
			),
		);

		_set_cron_array( array( $this->plus_thirty_minutes => array( $hook => $events ) ) );

		$this->assertSame( 2, wp_clear_scheduled_hook( $hook, array( 'str' ) ), 'Both events should be cleared.' );
		$this->assertSame( array(), _get_cron_array(), 'No events should remain.' );
	}

	/**
	 * Tests that scheduling a recurring event again replaces an entry stored with a non-array argument.
	 *
	 * @ticket 34913
	 *
	 * @covers ::wp_schedule_event
	 */
	public function test_schedule_event_replaces_stored_event_with_non_array_args() {
		$hook      = __FUNCTION__;
		$timestamp = $this->plus_thirty_minutes;
		$args      = array( false );

		$crons = array();

		$crons[ $timestamp ][ $hook ][ md5( serialize( false ) ) ] = array(
			'schedule' => 'daily',
			'args'     => false,
			'interval' => DAY_IN_SECONDS,
		);
		_set_cron_array( $crons );

		$this->assertSame( 'daily', wp_get_schedule( $hook, $args ), 'The stored event should be found.' );
		$this->assertTrue( wp_schedule_event( $timestamp, 'hourly', $hook, $args ), 'The event should be scheduled again.' );
		$this->assertSame( 'hourly', wp_get_schedule( $hook, $args ), 'The new schedule should be used.' );
		$this->assertSame( 1, wp_clear_scheduled_hook( $hook, $args ), 'Only one event should be stored.' );
	}

	/**
	 * @ticket 10468
	 *
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_clear_schedule_new_args() {
		$hook       = __FUNCTION__;
		$args       = array( 'arg1' );
		$multi_hook = __FUNCTION__ . '_multi';
		$multi_args = array( 'arg2', 'arg3' );

		// Schedule several events with and without arguments.
		wp_schedule_single_event( strtotime( '+1 hour' ), $hook );
		wp_schedule_single_event( strtotime( '+2 hour' ), $hook );
		wp_schedule_single_event( strtotime( '+3 hour' ), $hook, $args );
		wp_schedule_single_event( strtotime( '+4 hour' ), $hook, $args );
		wp_schedule_single_event( strtotime( '+5 hour' ), $multi_hook, $multi_args );
		wp_schedule_single_event( strtotime( '+6 hour' ), $multi_hook, $multi_args );

		// Make sure they're returned by wp_next_scheduled().
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook ) );
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook, $args ) );

		// Clear the schedule for the no args events and make sure it's gone.
		wp_clear_scheduled_hook( $hook );
		$this->assertFalse( wp_next_scheduled( $hook ) );
		// The args events should still be there.
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook, $args ) );

		// Clear the schedule for the args events and make sure they're gone too.
		// wp_clear_scheduled_hook() should take args as an array like the other functions.
		wp_clear_scheduled_hook( $hook, $args );
		$this->assertFalse( wp_next_scheduled( $hook, $args ) );

		// Clear the schedule for the args events and make sure they're gone too.
		// wp_clear_scheduled_hook() should take args as an array like the other functions and does from WP 3.0.
		wp_clear_scheduled_hook( $multi_hook, $multi_args );
		$this->assertFalse( wp_next_scheduled( $multi_hook, $multi_args ) );
	}

	/**
	 * @ticket 18997
	 *
	 * @covers ::wp_unschedule_hook
	 */
	public function test_unschedule_hook() {
		$hook = __FUNCTION__;
		$args = array( 'foo' );

		// Schedule several events with and without arguments.
		wp_schedule_single_event( strtotime( '+1 hour' ), $hook );
		wp_schedule_single_event( strtotime( '+2 hour' ), $hook );
		wp_schedule_single_event( strtotime( '+3 hour' ), $hook, $args );
		wp_schedule_single_event( strtotime( '+4 hour' ), $hook, $args );

		// Make sure they're returned by wp_next_scheduled().
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook ) );
		$this->assertGreaterThan( 0, wp_next_scheduled( $hook, $args ) );

		// Clear the schedule and make sure it's gone.
		$unschedule_hook = wp_unschedule_hook( $hook );
		$this->assertSame( 4, $unschedule_hook );
		$this->assertFalse( wp_next_scheduled( $hook ) );
	}

	/**
	 * @covers ::wp_unschedule_hook
	 */
	public function test_unschedule_undefined_hook() {
		$hook           = __FUNCTION__;
		$unrelated_hook = __FUNCTION__ . '_two';

		// Attempt to clear schedule on non-existent hook.
		$unschedule_hook = wp_unschedule_hook( $hook );
		$this->assertSame( 0, $unschedule_hook );
		$this->assertFalse( wp_next_scheduled( $hook ) );

		// Repeat tests with populated cron array.
		wp_schedule_single_event( strtotime( '+1 hour' ), $unrelated_hook );
		wp_schedule_single_event( strtotime( '+2 hour' ), $unrelated_hook );

		$unschedule_hook = wp_unschedule_hook( $hook );
		$this->assertSame( 0, $unschedule_hook );
		$this->assertFalse( wp_next_scheduled( $hook ) );
	}

	/**
	 * @ticket 6966
	 *
	 * @covers ::wp_schedule_single_event
	 */
	public function test_duplicate_event() {
		// Duplicate events close together should be skipped.
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts1  = strtotime( '+5 minutes' );
		$ts2  = strtotime( '+3 minutes' );

		// First one works.
		$this->assertTrue( wp_schedule_single_event( $ts1, $hook, $args ) );

		// Subsequent ones are ignored.
		$this->assertFalse( wp_schedule_single_event( $ts2, $hook, $args ) );
		$subsequent = wp_schedule_single_event( $ts2, $hook, $args, true );
		$this->assertWPError( $subsequent );
		$this->assertSame( 'duplicate_event', $subsequent->get_error_code() );

		// The next event should be at +5 minutes, not +3.
		$this->assertSame( $ts1, wp_next_scheduled( $hook, $args ) );
	}

	/**
	 * @ticket 6966
	 *
	 * @covers ::wp_schedule_single_event
	 */
	public function test_not_duplicate_event() {
		// Duplicate events far apart should work normally.
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts1  = strtotime( '+30 minutes' );
		$ts2  = strtotime( '+3 minutes' );

		// First one works.
		$this->assertTrue( wp_schedule_single_event( $ts1, $hook, $args ) );
		// Second works too.
		$this->assertTrue( wp_schedule_single_event( $ts2, $hook, $args ) );

		// The next event should be at +3 minutes, even though that one was scheduled second.
		$this->assertSame( $ts2, wp_next_scheduled( $hook, $args ) );
		wp_unschedule_event( $ts2, $hook, $args );
		// Following event at +30 minutes should be there too.
		$this->assertSame( $ts1, wp_next_scheduled( $hook, $args ) );
	}

	/**
	 * @covers ::wp_schedule_single_event
	 */
	public function test_not_duplicate_event_reversed() {
		// Duplicate events far apart should work normally regardless of order.
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts1  = strtotime( '+3 minutes' );
		$ts2  = strtotime( '+30 minutes' );

		// First one works.
		$this->assertTrue( wp_schedule_single_event( $ts1, $hook, $args ) );
		// Second works too.
		$this->assertTrue( wp_schedule_single_event( $ts2, $hook, $args ) );

		// The next event should be at +3 minutes.
		$this->assertSame( $ts1, wp_next_scheduled( $hook, $args ) );
		wp_unschedule_event( $ts1, $hook, $args );
		// Following event should be there too.
		$this->assertSame( $ts2, wp_next_scheduled( $hook, $args ) );
	}

	/**
	 * Ensure the pre_scheduled_event filter prevents
	 * modification of the cron_array_option.
	 *
	 * @ticket 32656
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 */
	public function test_pre_schedule_event_filter() {
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts1  = strtotime( '+30 minutes' );
		$ts2  = strtotime( '+3 minutes' );

		$expected = _get_cron_array();

		add_filter( 'pre_schedule_event', array( $this, 'filter_pre_schedule_event_filter' ), 10, 2 );

		$this->assertTrue( wp_schedule_single_event( $ts1, $hook, $args ) );
		$this->assertTrue( wp_schedule_event( $ts2, 'hourly', $hook ) );

		// Check cron option is unchanged.
		$this->assertSame( $expected, _get_cron_array() );

		$expected_preflight[ $ts2 ][ $hook ][ md5( serialize( array() ) ) ] = array(
			'schedule' => 'hourly',
			'interval' => HOUR_IN_SECONDS,
			'args'     => array(),
		);

		$expected_preflight[ $ts1 ][ $hook ][ md5( serialize( $args ) ) ] = array(
			'schedule' => false,
			'interval' => 0,
			'args'     => $args,
		);

		$this->assertSame( $expected_preflight, $this->preflight_cron_array );
	}

	/**
	 * Filter the scheduling of events to use the preflight array.
	 */
	public function filter_pre_schedule_event_filter( $result, $event ) {
		$key = md5( serialize( $event->args ) );

		$this->preflight_cron_array[ $event->timestamp ][ $event->hook ][ $key ] = array(
			'schedule' => $event->schedule,
			'interval' => $event->interval ?? 0,
			'args'     => $event->args,
		);
		uksort( $this->preflight_cron_array, 'strnatcasecmp' );

		return true;
	}

	/**
	 * Ensure the pre_reschedule_event filter prevents
	 * modification of the cron_array_option.
	 *
	 * @ticket 32656
	 *
	 * @covers ::wp_reschedule_event
	 */
	public function test_pre_reschedule_event_filter() {
		$hook = __FUNCTION__;
		$ts1  = strtotime( '+30 minutes' );

		// Add an event.
		$this->assertTrue( wp_schedule_event( $ts1, 'hourly', $hook ) );
		$expected = _get_cron_array();

		// Add preflight filter.
		add_filter( 'pre_reschedule_event', '__return_true' );

		// Reschedule event with preflight filter in place.
		$rescheduled = wp_reschedule_event( $ts1, 'daily', $hook );

		// Check return value.
		$this->assertTrue( $rescheduled );

		// Check cron option is unchanged.
		$this->assertSame( $expected, _get_cron_array() );
	}

	/**
	 * Ensure the pre_unschedule_event filter prevents
	 * modification of the cron_array_option.
	 *
	 * @ticket 32656
	 *
	 * @covers ::wp_unschedule_event
	 */
	public function test_pre_unschedule_event_filter() {
		$hook = __FUNCTION__;
		$ts1  = strtotime( '+30 minutes' );

		// Add an event.
		$this->assertTrue( wp_schedule_event( $ts1, 'hourly', $hook ) );
		$expected = _get_cron_array();

		// Add preflight filter.
		add_filter( 'pre_unschedule_event', '__return_true' );

		// Unschedule event with preflight filter in place.
		wp_unschedule_event( $ts1, $hook );

		// Check cron option is unchanged.
		$this->assertSame( $expected, _get_cron_array() );
	}

	/**
	 * Ensure the clearing scheduled hooks filter prevents
	 * modification of the cron_array_option.
	 *
	 * @ticket 32656
	 *
	 * @covers ::wp_clear_scheduled_hook
	 * @covers ::wp_unschedule_hook
	 */
	public function test_pre_clear_scheduled_hook_filters() {
		$hook = __FUNCTION__;
		$ts1  = strtotime( '+30 minutes' );

		// Add an event.
		$this->assertTrue( wp_schedule_event( $ts1, 'hourly', $hook ) );
		$expected = _get_cron_array();

		// Add preflight filters.
		add_filter( 'pre_clear_scheduled_hook', '__return_true' );
		add_filter( 'pre_unschedule_hook', '__return_zero' );

		// Unschedule event with preflight filter in place.
		wp_clear_scheduled_hook( $hook );

		// Check cron option is unchanged.
		$this->assertSame( $expected, _get_cron_array() );

		// Unschedule all events with preflight filter in place.
		wp_unschedule_hook( $hook );

		// Check cron option is unchanged.
		$this->assertSame( $expected, _get_cron_array() );
	}

	/**
	 * Ensure the preflight hooks for scheduled events
	 * return a filtered value as expected.
	 *
	 * @ticket 32656
	 *
	 * @covers ::wp_get_scheduled_event
	 * @covers ::wp_next_scheduled
	 */
	public function test_pre_scheduled_event_hooks() {
		add_filter( 'pre_get_scheduled_event', array( $this, 'filter_pre_scheduled_event_hooks' ) );

		$actual  = wp_get_scheduled_event( 'preflight_event', array(), $this->plus_thirty_minutes );
		$actual2 = wp_next_scheduled( 'preflight_event', array() );

		$expected = (object) array(
			'hook'      => 'preflight_event',
			'timestamp' => $this->plus_thirty_minutes,
			'schedule'  => false,
			'args'      => array(),
		);

		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $expected, $actual );
		$this->assertSame( $expected->timestamp, $actual2 );
	}

	public function filter_pre_scheduled_event_hooks() {
		return (object) array(
			'hook'      => 'preflight_event',
			'timestamp' => $this->plus_thirty_minutes,
			'schedule'  => false,
			'args'      => array(),
		);
	}

	/**
	 * Ensure wp_get_scheduled_event() returns the expected one off events.
	 *
	 * When no timestamp is specified, the next event should be returned.
	 * When a timestamp is specified, a particular event should be returned.
	 *
	 * @ticket 45976
	 *
	 * @covers ::wp_get_scheduled_event
	 */
	public function test_get_scheduled_event_singles() {
		$hook    = __FUNCTION__;
		$args    = array( 'arg1' );
		$ts_late = strtotime( '+30 minutes' );
		$ts_next = strtotime( '+3 minutes' );

		$expected1 = (object) array(
			'hook'      => $hook,
			'timestamp' => $ts_late,
			'schedule'  => false,
			'args'      => $args,
		);

		$expected2 = (object) array(
			'hook'      => $hook,
			'timestamp' => $ts_next,
			'schedule'  => false,
			'args'      => $args,
		);

		// Schedule late running event.
		wp_schedule_single_event( $ts_late, $hook, $args );
		// Schedule next running event.
		wp_schedule_single_event( $ts_next, $hook, $args );

		// Late running, timestamp specified.
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $expected1, wp_get_scheduled_event( $hook, $args, $ts_late ) );

		// Next running, timestamp specified.
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $expected2, wp_get_scheduled_event( $hook, $args, $ts_next ) );

		// Next running, no timestamp specified.
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $expected2, wp_get_scheduled_event( $hook, $args ) );
	}

	/**
	 * Ensure wp_get_scheduled_event() returns the expected recurring events.
	 *
	 * When no timestamp is specified, the next event should be returned.
	 * When a timestamp is specified, a particular event should be returned.
	 *
	 * @ticket 45976
	 *
	 * @covers ::wp_get_scheduled_event
	 */
	public function test_get_scheduled_event_recurring() {
		$hook     = __FUNCTION__;
		$args     = array( 'arg1' );
		$ts_late  = strtotime( '+30 minutes' );
		$ts_next  = strtotime( '+3 minutes' );
		$schedule = 'hourly';
		$interval = HOUR_IN_SECONDS;

		$expected1 = (object) array(
			'hook'      => $hook,
			'timestamp' => $ts_late,
			'schedule'  => $schedule,
			'args'      => $args,
			'interval'  => $interval,
		);

		$expected2 = (object) array(
			'hook'      => $hook,
			'timestamp' => $ts_next,
			'schedule'  => $schedule,
			'args'      => $args,
			'interval'  => $interval,
		);

		// Schedule late running event.
		wp_schedule_event( $ts_late, $schedule, $hook, $args );
		// Schedule next running event.
		wp_schedule_event( $ts_next, $schedule, $hook, $args );

		// Late running, timestamp specified.
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $expected1, wp_get_scheduled_event( $hook, $args, $ts_late ) );

		// Next running, timestamp specified.
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $expected2, wp_get_scheduled_event( $hook, $args, $ts_next ) );

		// Next running, no timestamp specified.
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $expected2, wp_get_scheduled_event( $hook, $args ) );
	}

	/**
	 * Ensure wp_get_scheduled_event() returns false when expected.
	 *
	 * @ticket 45976
	 *
	 * @covers ::wp_get_scheduled_event
	 */
	public function test_get_scheduled_event_false() {
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts   = strtotime( '+3 minutes' );

		// No scheduled events.
		// - With timestamp.
		$this->assertFalse( wp_get_scheduled_event( $hook, $args, $ts ) );
		// - Get next, none scheduled.
		$this->assertFalse( wp_get_scheduled_event( $hook, $args ) );

		// Schedule an event.
		wp_schedule_event( $ts, $hook, $args );
		// - Unregistered timestamp.
		$this->assertFalse( wp_get_scheduled_event( $hook, $args, strtotime( '+30 minutes' ) ) );
		// - Invalid timestamp.
		$this->assertFalse( wp_get_scheduled_event( $hook, $args, 'Words Fail!' ) );
	}

	/**
	 * Ensure any past event counts as a duplicate.
	 *
	 * @ticket 44818
	 *
	 * @covers ::wp_schedule_single_event
	 */
	public function test_duplicate_past_event() {
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts1  = strtotime( '-14 minutes' );
		$ts2  = strtotime( '+5 minutes' );
		$ts3  = strtotime( '-2 minutes' );

		// First event scheduled successfully.
		$this->assertTrue( wp_schedule_single_event( $ts1, $hook, $args ) );

		// Second event fails.
		$this->assertFalse( wp_schedule_single_event( $ts2, $hook, $args ) );

		// Third event fails.
		$this->assertFalse( wp_schedule_single_event( $ts3, $hook, $args ) );

		// Fourth event fails.
		$subsequent = wp_schedule_single_event( $ts3, $hook, $args, true );
		$this->assertWPError( $subsequent );
		$this->assertSame( 'duplicate_event', $subsequent->get_error_code() );
	}

	/**
	 * Ensure any near future event counts as a duplicate.
	 *
	 * @ticket 44818
	 *
	 * @covers ::wp_schedule_single_event
	 */
	public function test_duplicate_near_future_event() {
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts1  = strtotime( '+4 minutes' );
		$ts2  = strtotime( '-15 minutes' );
		$ts3  = strtotime( '+12 minutes' );

		// First event scheduled successfully.
		$this->assertTrue( wp_schedule_single_event( $ts1, $hook, $args ) );

		// Second event fails.
		$this->assertFalse( wp_schedule_single_event( $ts2, $hook, $args ) );

		// Third event fails.
		$this->assertFalse( wp_schedule_single_event( $ts3, $hook, $args ) );

		// Fourth event fails.
		$subsequent = wp_schedule_single_event( $ts3, $hook, $args, true );
		$this->assertWPError( $subsequent );
		$this->assertSame( 'duplicate_event', $subsequent->get_error_code() );
	}

	/**
	 * Duplicate future events are disallowed.
	 *
	 * @ticket 44818
	 *
	 * @covers ::wp_schedule_single_event
	 */
	public function test_duplicate_future_event() {
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts1  = strtotime( '+15 minutes' );
		$ts2  = strtotime( '-600 seconds', $ts1 );
		$ts3  = strtotime( '+600 seconds', $ts1 );

		// First event scheduled successfully.
		$this->assertTrue( wp_schedule_single_event( $ts1, $hook, $args ) );

		// Events within ten minutes should fail.
		$this->assertFalse( wp_schedule_single_event( $ts2, $hook, $args ) );
		$this->assertFalse( wp_schedule_single_event( $ts3, $hook, $args ) );

		$subsequent = wp_schedule_single_event( $ts3, $hook, $args, true );
		$this->assertWPError( $subsequent );
		$this->assertSame( 'duplicate_event', $subsequent->get_error_code() );
	}

	/**
	 * Future events are allowed.
	 *
	 * @ticket 44818
	 *
	 * @covers ::wp_schedule_single_event
	 */
	public function test_not_duplicate_future_event() {
		$hook = __FUNCTION__;
		$args = array( 'arg1' );
		$ts1  = strtotime( '+15 minutes' );
		$ts2  = strtotime( '-601 seconds', $ts1 );
		$ts3  = strtotime( '+601 seconds', $ts1 );

		// First event scheduled successfully.
		$this->assertTrue( wp_schedule_single_event( $ts1, $hook, $args ) );

		// Events over ten minutes should work.
		$this->assertTrue( wp_schedule_single_event( $ts2, $hook, $args ) );
		$this->assertTrue( wp_schedule_single_event( $ts3, $hook, $args ) );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 * @covers ::wp_reschedule_event
	 * @covers ::wp_unschedule_event
	 */
	public function test_invalid_timestamp_for_event_returns_error() {
		$single_event      = wp_schedule_single_event( -50, 'hook', array(), true );
		$event             = wp_schedule_event( -50, 'daily', 'hook', array(), true );
		$rescheduled_event = wp_reschedule_event( -50, 'daily', 'hook', array(), true );
		$unscheduled_event = wp_unschedule_event( -50, 'hook', array(), true );

		$this->assertWPError( $single_event );
		$this->assertSame( 'invalid_timestamp', $single_event->get_error_code() );

		$this->assertWPError( $event );
		$this->assertSame( 'invalid_timestamp', $event->get_error_code() );

		$this->assertWPError( $rescheduled_event );
		$this->assertSame( 'invalid_timestamp', $rescheduled_event->get_error_code() );

		$this->assertWPError( $unscheduled_event );
		$this->assertSame( 'invalid_timestamp', $unscheduled_event->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_event
	 * @covers ::wp_reschedule_event
	 */
	public function test_invalid_recurrence_for_event_returns_error() {
		$event             = wp_schedule_event( time(), 'invalid', 'hook', array(), true );
		$rescheduled_event = wp_reschedule_event( time(), 'invalid', 'hook', array(), true );

		$this->assertWPError( $event );
		$this->assertSame( 'invalid_schedule', $event->get_error_code() );

		$this->assertWPError( $rescheduled_event );
		$this->assertSame( 'invalid_schedule', $rescheduled_event->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 * @covers ::wp_reschedule_event
	 */
	public function test_disallowed_event_returns_false_when_wp_error_is_set_to_false() {
		add_filter( 'schedule_event', '__return_false' );

		$single_event      = wp_schedule_single_event( time(), 'hook', array() );
		$event             = wp_schedule_event( time(), 'daily', 'hook', array() );
		$rescheduled_event = wp_reschedule_event( time(), 'daily', 'hook', array() );

		$this->assertFalse( $single_event );
		$this->assertFalse( $event );
		$this->assertFalse( $rescheduled_event );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 * @covers ::wp_reschedule_event
	 */
	public function test_disallowed_event_returns_error_when_wp_error_is_set_to_true() {
		add_filter( 'schedule_event', '__return_false' );

		$single_event      = wp_schedule_single_event( time(), 'hook', array(), true );
		$event             = wp_schedule_event( time(), 'daily', 'hook', array(), true );
		$rescheduled_event = wp_reschedule_event( time(), 'daily', 'hook', array(), true );

		$this->assertWPError( $single_event );
		$this->assertSame( 'schedule_event_false', $single_event->get_error_code() );

		$this->assertWPError( $event );
		$this->assertSame( 'schedule_event_false', $event->get_error_code() );

		$this->assertWPError( $rescheduled_event );
		$this->assertSame( 'schedule_event_false', $rescheduled_event->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 * @covers ::wp_reschedule_event
	 */
	public function test_schedule_short_circuit_with_error_returns_false_when_wp_error_is_set_to_false() {
		$return_error = function ( $pre, $event, $wp_error ) {
			$this->assertFalse( $wp_error );

			return new WP_Error(
				'my_error',
				'An error occurred'
			);
		};

		// Add filters which return a WP_Error:
		add_filter( 'pre_schedule_event', $return_error, 10, 3 );
		add_filter( 'pre_reschedule_event', $return_error, 10, 3 );

		// Schedule events without the `$wp_error` parameter:
		$single_event      = wp_schedule_single_event( time(), 'hook', array() );
		$event             = wp_schedule_event( time(), 'daily', 'hook', array() );
		$rescheduled_event = wp_reschedule_event( time(), 'daily', 'hook', array() );

		// Ensure boolean false is returned:
		$this->assertFalse( $single_event );
		$this->assertFalse( $event );
		$this->assertFalse( $rescheduled_event );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 * @covers ::wp_reschedule_event
	 */
	public function test_schedule_short_circuit_with_error_returns_error_when_wp_error_is_set_to_true() {
		$return_error = function ( $pre, $event, $wp_error ) {
			$this->assertTrue( $wp_error );

			return new WP_Error(
				'my_error',
				'An error occurred'
			);
		};

		// Add filters which return a WP_Error:
		add_filter( 'pre_schedule_event', $return_error, 10, 3 );
		add_filter( 'pre_reschedule_event', $return_error, 10, 3 );

		// Schedule events with the `$wp_error` parameter:
		$single_event      = wp_schedule_single_event( time(), 'hook', array(), true );
		$event             = wp_schedule_event( time(), 'daily', 'hook', array(), true );
		$rescheduled_event = wp_reschedule_event( time(), 'daily', 'hook', array(), true );

		// Ensure the error object is returned:
		$this->assertWPError( $single_event );
		$this->assertSame( 'my_error', $single_event->get_error_code() );

		$this->assertWPError( $event );
		$this->assertSame( 'my_error', $event->get_error_code() );

		$this->assertWPError( $rescheduled_event );
		$this->assertSame( 'my_error', $rescheduled_event->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 * @covers ::wp_reschedule_event
	 */
	public function test_schedule_short_circuit_with_false_returns_false_when_wp_error_is_set_to_false() {
		// Add filters which return false:
		add_filter( 'pre_schedule_event', '__return_false' );
		add_filter( 'pre_reschedule_event', '__return_false' );

		// Schedule events without the `$wp_error` parameter:
		$single_event      = wp_schedule_single_event( time(), 'hook', array() );
		$event             = wp_schedule_event( time(), 'daily', 'hook', array() );
		$rescheduled_event = wp_reschedule_event( time(), 'daily', 'hook', array() );

		// Ensure false is returned:
		$this->assertFalse( $single_event );
		$this->assertFalse( $event );
		$this->assertFalse( $rescheduled_event );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_single_event
	 * @covers ::wp_schedule_event
	 * @covers ::wp_reschedule_event
	 */
	public function test_schedule_short_circuit_with_false_returns_error_when_wp_error_is_set_to_true() {
		// Add filters which return false:
		add_filter( 'pre_schedule_event', '__return_false' );
		add_filter( 'pre_reschedule_event', '__return_false' );

		// Schedule events with the `$wp_error` parameter:
		$single_event      = wp_schedule_single_event( time(), 'hook', array(), true );
		$event             = wp_schedule_event( time(), 'daily', 'hook', array(), true );
		$rescheduled_event = wp_reschedule_event( time(), 'daily', 'hook', array(), true );

		// Ensure an error object is returned:
		$this->assertWPError( $single_event );
		$this->assertSame( 'pre_schedule_event_false', $single_event->get_error_code() );

		$this->assertWPError( $event );
		$this->assertSame( 'pre_schedule_event_false', $event->get_error_code() );

		$this->assertWPError( $rescheduled_event );
		$this->assertSame( 'pre_reschedule_event_false', $rescheduled_event->get_error_code() );
	}

	/**
	 * @ticket 57271
	 *
	 * @dataProvider data_wp_reschedule_event_works_with_args
	 *
	 * @covers ::wp_reschedule_event
	 */
	public function test_wp_reschedule_event_works_with_args( array $args ) {
		$time = time();

		// Schedule events with the `$wp_error` parameter:
		$event             = wp_schedule_event( $time, 'daily', 'hook', $args, true );
		$rescheduled_event = wp_reschedule_event( $time, 'daily', 'hook', $args, true );
		$unscheduled_event = wp_unschedule_event( $time, 'hook', $args, true );
		$next_timestamp    = wp_next_scheduled( 'hook', $args );

		// Ensure the events were added and updated correctly:
		$this->assertNotWPError( $event );
		$this->assertNotWPError( $rescheduled_event );
		$this->assertNotWPError( $unscheduled_event );
		$this->assertSame( $time + DAY_IN_SECONDS, $next_timestamp );
	}

	/**
	 * Data provider for test_wp_reschedule_event_works_with_args().
	 *
	 * @return array[]
	 */
	public static function data_wp_reschedule_event_works_with_args() {
		return array(
			'indexed'     => array(
				array(
					1,
					2,
					3,
				),
			),
			'associative' => array(
				array(
					'one'   => 1,
					'two'   => 2,
					'three' => 3,
				),
			),
		);
	}

	/**
	 * @ticket 49961
	 * @expectedDeprecated wp_clear_scheduled_hook
	 *
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_deprecated_argument_usage_of_wp_clear_scheduled_hook() {
		$return_pre = function ( $pre, $hook, $args, $wp_error ) {
			$this->assertSame( array( 1, 2, 3 ), $args );
			$this->assertFalse( $wp_error );

			return $pre;
		};

		add_filter( 'pre_clear_scheduled_hook', $return_pre, 10, 4 );

		$cleared = wp_clear_scheduled_hook( 'hook', 1, 2, 3 );

		$this->assertSame( 0, $cleared );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_clear_scheduled_hook_returns_default_pre_filter_error_when_wp_error_is_set_to_true() {
		add_filter( 'pre_unschedule_event', '__return_false' );

		wp_schedule_single_event( strtotime( '+1 hour' ), 'test_hook' );
		wp_schedule_single_event( strtotime( '+2 hours' ), 'test_hook' );

		$cleared = wp_clear_scheduled_hook( 'test_hook', array(), true );

		$this->assertWPError( $cleared );
		$this->assertSame(
			array(
				'pre_unschedule_event_false',
			),
			$cleared->get_error_codes()
		);
		$this->assertCount( 2, $cleared->get_error_messages() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_clear_scheduled_hook
	 */
	public function test_clear_scheduled_hook_returns_custom_pre_filter_error_when_wp_error_is_set_to_true() {
		$return_error = function ( $pre, $timestamp, $hook, $args, $wp_error ) {
			$this->assertTrue( $wp_error );

			return new WP_Error( 'error_code', 'error message' );
		};

		add_filter( 'pre_unschedule_event', $return_error, 10, 5 );

		wp_schedule_single_event( strtotime( '+1 hour' ), 'test_hook' );
		wp_schedule_single_event( strtotime( '+2 hours' ), 'test_hook' );

		$cleared = wp_clear_scheduled_hook( 'test_hook', array(), true );

		$this->assertWPError( $cleared );
		$this->assertSame(
			array(
				'error_code',
			),
			$cleared->get_error_codes()
		);
		$this->assertSame(
			array(
				'error message',
				'error message',
			),
			$cleared->get_error_messages()
		);
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_unschedule_hook
	 */
	public function test_unschedule_short_circuit_with_error_returns_false_when_wp_error_is_set_to_false() {
		$return_error = function ( $pre, $hook, $wp_error ) {
			$this->assertFalse( $wp_error );

			return new WP_Error(
				'my_error',
				'An error occurred'
			);
		};

		// Add a filter which returns a WP_Error:
		add_filter( 'pre_unschedule_hook', $return_error, 10, 3 );

		// Unschedule a hook without the `$wp_error` parameter:
		$result = wp_unschedule_hook( 'hook' );

		// Ensure boolean false is returned:
		$this->assertFalse( $result );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_unschedule_hook
	 */
	public function test_unschedule_short_circuit_with_error_returns_error_when_wp_error_is_set_to_true() {
		$return_error = function ( $pre, $hook, $wp_error ) {
			$this->assertTrue( $wp_error );

			return new WP_Error(
				'my_error',
				'An error occurred'
			);
		};

		// Add a filter which returns a WP_Error:
		add_filter( 'pre_unschedule_hook', $return_error, 10, 3 );

		// Unschedule a hook with the `$wp_error` parameter:
		$result = wp_unschedule_hook( 'hook', true );

		// Ensure the error object is returned:
		$this->assertWPError( $result );
		$this->assertSame( 'my_error', $result->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_unschedule_hook
	 */
	public function test_unschedule_short_circuit_with_false_returns_false_when_wp_error_is_set_to_false() {
		// Add a filter which returns false:
		add_filter( 'pre_unschedule_hook', '__return_false' );

		// Unschedule a hook without the `$wp_error` parameter:
		$result = wp_unschedule_hook( 'hook' );

		// Ensure false is returned:
		$this->assertFalse( $result );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_unschedule_hook
	 */
	public function test_unschedule_short_circuit_with_false_returns_error_when_wp_error_is_set_to_true() {
		// Add a filter which returns false:
		add_filter( 'pre_unschedule_hook', '__return_false' );

		// Unchedule a hook with the `$wp_error` parameter:
		$result = wp_unschedule_hook( 'hook', true );

		// Ensure an error object is returned:
		$this->assertWPError( $result );
		$this->assertSame( 'pre_unschedule_hook_false', $result->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_single_event
	 */
	public function test_cron_array_error_is_returned_when_scheduling_single_event() {
		// Force update_option() to fail by setting the new value to match the existing:
		add_filter(
			'pre_update_option_cron',
			static function () {
				return get_option( 'cron' );
			}
		);

		// Attempt to schedule a valid event:
		$event = wp_schedule_single_event( time(), 'hook', array(), true );

		// Ensure an error object is returned:
		$this->assertWPError( $event );
		$this->assertSame( 'could_not_set', $event->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_schedule_event
	 */
	public function test_cron_array_error_is_returned_when_scheduling_event() {
		// Force update_option() to fail by setting the new value to match the existing:
		add_filter(
			'pre_update_option_cron',
			static function () {
				return get_option( 'cron' );
			}
		);

		// Attempt to schedule a valid event:
		$event = wp_schedule_event( time(), 'daily', 'hook', array(), true );

		// Ensure an error object is returned:
		$this->assertWPError( $event );
		$this->assertSame( 'could_not_set', $event->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_unschedule_hook
	 */
	public function test_cron_array_error_is_returned_when_unscheduling_hook() {
		// Schedule a valid event:
		$event = wp_schedule_event( strtotime( '+1 hour' ), 'daily', 'hook', array(), true );

		// Force update_option() to fail by setting the new value to match the existing:
		add_filter(
			'pre_update_option_cron',
			static function () {
				return get_option( 'cron' );
			}
		);

		// Attempt to unschedule the hook:
		$unscheduled = wp_unschedule_hook( 'hook', true );

		// Ensure an error object is returned:
		$this->assertTrue( $event );
		$this->assertWPError( $unscheduled );
		$this->assertSame( 'could_not_set', $unscheduled->get_error_code() );
	}

	/**
	 * @ticket 49961
	 *
	 * @covers ::wp_unschedule_event
	 */
	public function test_cron_array_error_is_returned_when_unscheduling_event() {
		// Schedule a valid event:
		$event = wp_schedule_event( strtotime( '+1 hour' ), 'daily', 'hook', array(), true );

		// Force update_option() to fail by setting the new value to match the existing:
		add_filter(
			'pre_update_option_cron',
			static function () {
				return get_option( 'cron' );
			}
		);

		// Attempt to unschedule the event:
		$unscheduled = wp_unschedule_event( wp_next_scheduled( 'hook' ), 'hook', array(), true );

		// Ensure an error object is returned:
		$this->assertTrue( $event );
		$this->assertWPError( $unscheduled );
		$this->assertSame( 'could_not_set', $unscheduled->get_error_code() );
	}

	/**
	 * @ticket 63858
	 *
	 * @covers ::wp_cron
	 */
	public function test_wp_cron_before_shutdown() {
		remove_all_actions( 'shutdown' );
		wp_cron();
		$this->assertSame( 10, has_action( 'shutdown', '_wp_cron' ), 'Expected _wp_cron() to be scheduled for shutdown.' );
	}

	/**
	 * @ticket 63858
	 *
	 * @covers ::wp_cron
	 */
	public function test_wp_cron_already_at_shutdown() {
		remove_all_actions( 'shutdown' );
		add_action( 'shutdown', 'wp_cron' );
		do_action( 'shutdown' );
		$this->assertFalse( has_action( 'shutdown', '_wp_cron' ), 'Expected wp_cron() to not add _wp_cron() to run at shutdown.' );
	}
}
