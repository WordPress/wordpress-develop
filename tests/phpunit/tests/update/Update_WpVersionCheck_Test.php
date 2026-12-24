<?php

/**
 * Tests for wp_version_check().
 *
 * @group update
 * @group upgrade
 * @group cron
 *
 * @covers ::wp_version_check
 */
class Update_WpVersionCheck_Test extends WP_UnitTestCase {

	/**
	 * Number of times the `wp_maybe_auto_update` action fired.
	 *
	 * @var int
	 */
	private $auto_update_runs = 0;

	/**
	 * Number of HTTP requests made.
	 *
	 * @var int
	 */
	private $http_requests = 0;

	public function set_up() {
		parent::set_up();

		$this->auto_update_runs = 0;
		$this->http_requests    = 0;

		// Count the action instead of running the real updater.
		remove_action( 'wp_maybe_auto_update', 'wp_maybe_auto_update' );
		add_action( 'wp_maybe_auto_update', array( $this, 'count_auto_update_run' ) );

		// A recent check must not reach the API.
		add_filter( 'pre_http_request', array( $this, 'count_http_request' ) );
	}

	public function tear_down() {
		remove_action( 'wp_maybe_auto_update', array( $this, 'count_auto_update_run' ) );
		add_action( 'wp_maybe_auto_update', 'wp_maybe_auto_update' );
		delete_site_transient( 'update_core' );

		parent::tear_down();
	}

	public function count_auto_update_run() {
		++$this->auto_update_runs;
	}

	public function count_http_request() {
		++$this->http_requests;

		// A server error, so the check ends without touching the stored data.
		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 500,
				'message' => 'Internal Server Error',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Stores a core update check that finished a few seconds ago.
	 */
	private function set_recent_check() {
		$current                  = new stdClass();
		$current->updates         = array();
		$current->version_checked = wp_get_wp_version();
		$current->last_checked    = time() - 5;

		set_site_transient( 'update_core', $current );
	}

	/**
	 * Tests that the cron event starts background updates when the version was checked a moment ago.
	 *
	 * @ticket 67085
	 */
	public function test_cron_starts_background_updates_after_a_recent_check() {
		$this->set_recent_check();
		add_filter( 'wp_doing_cron', '__return_true' );

		wp_version_check();

		$this->assertSame( 1, $this->auto_update_runs, 'Background updates should start.' );
		$this->assertSame( 0, $this->http_requests, 'The recent check should not be repeated.' );
	}

	/**
	 * Tests that a recent check does not start background updates outside of cron.
	 *
	 * @ticket 67085
	 */
	public function test_non_cron_request_does_not_start_background_updates_after_a_recent_check() {
		$this->set_recent_check();

		wp_version_check();

		$this->assertSame( 0, $this->auto_update_runs );
		$this->assertSame( 0, $this->http_requests );
	}

	/**
	 * Tests that a check made from the updater itself does not start the updater again.
	 *
	 * @ticket 67085
	 */
	public function test_check_made_during_background_updates_does_not_start_them_again() {
		$this->set_recent_check();
		add_filter( 'wp_doing_cron', '__return_true' );

		// Runs after the counter, in the same action.
		add_action(
			'wp_maybe_auto_update',
			static function () {
				wp_version_check();
			}
		);

		do_action( 'wp_maybe_auto_update' );

		$this->assertSame( 1, $this->auto_update_runs );
	}

	/**
	 * Tests that repeated calls in one cron request start background updates only once.
	 *
	 * @ticket 67085
	 */
	public function test_repeated_calls_in_one_cron_request_start_background_updates_once() {
		$this->set_recent_check();
		add_filter( 'wp_doing_cron', '__return_true' );

		wp_version_check();
		wp_version_check();
		wp_version_check();

		$this->assertSame( 1, $this->auto_update_runs, 'Background updates should start once per request.' );
		$this->assertSame( 0, $this->http_requests, 'The recent check should not be repeated.' );
	}

	/**
	 * Tests that background updates start from the stored data after a failed check.
	 *
	 * A failed check still stores the time of the check, so the cron request that follows
	 * skips its own check. It must start background updates with the data stored before.
	 *
	 * @ticket 67085
	 */
	public function test_cron_starts_background_updates_with_stored_data_after_a_failed_check() {
		$offer                    = new stdClass();
		$offer->response          = 'latest';
		$offer->current           = wp_get_wp_version();
		$offer->locale            = 'en_US';
		$current                  = new stdClass();
		$current->updates         = array( $offer );
		$current->version_checked = wp_get_wp_version();
		$current->last_checked    = time() - 13 * HOUR_IN_SECONDS;
		set_site_transient( 'update_core', $current );

		// The check made outside of cron fails.
		wp_version_check();

		$this->assertSame( 1, $this->http_requests, 'The check should reach the API.' );
		$this->assertSame( 0, $this->auto_update_runs, 'The check outside of cron should not start background updates.' );

		add_filter( 'wp_doing_cron', '__return_true' );

		wp_version_check();

		$this->assertSame( 1, $this->http_requests, 'The cron request should not repeat the check.' );
		$this->assertSame( 1, $this->auto_update_runs, 'Background updates should start.' );
		$this->assertEquals( array( $offer ), get_site_transient( 'update_core' )->updates, 'The stored offers should be kept.' );
	}

	/**
	 * Tests that a forced check is not affected.
	 *
	 * @ticket 67085
	 */
	public function test_forced_check_still_reaches_the_api() {
		$this->set_recent_check();
		add_filter( 'wp_doing_cron', '__return_true' );

		wp_version_check( array(), true );

		$this->assertSame( 1, $this->http_requests, 'A forced check should make the request.' );
		$this->assertSame( 0, $this->auto_update_runs, 'A failed request should not start background updates.' );
	}
}
