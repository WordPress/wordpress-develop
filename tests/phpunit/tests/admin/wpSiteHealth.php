<?php

/**
 * @group admin
 * @group site-health
 *
 * @coversDefaultClass WP_Site_Health
 */
class Tests_Admin_wpSiteHealth extends WP_UnitTestCase {

	/**
	 * An instance of the class to test.
	 *
	 * @since 6.1.0
	 */
	private WP_Site_Health $instance;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		// Include the `WP_Site_Health` file.
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	}

	/**
	 * Performs setup tasks for every test.
	 *
	 * @since 6.1.0
	 */
	public function set_up() {
		parent::set_up();

		$this->instance = new WP_Site_Health();
	}

	/**
	 * Performs cleanup tasks after every test.
	 */
	public function tear_down() {
		delete_option( 'email_delivery_last_tested' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Creates and sets the current user for an email delivery test.
	 *
	 * @param string $email User email address.
	 * @return WP_User The current user.
	 */
	private function set_email_delivery_test_user( $email = 'site-health@example.org' ) {
		$user = self::factory()->user->create_and_get(
			array(
				'role'       => 'administrator',
				'user_email' => $email,
			)
		);
		wp_set_current_user( $user->ID );

		return $user;
	}

	/**
	 * @ticket 55791
	 * @covers ::__construct()
	 */
	public function test_mysql_recommended_version_matches_readme_html() {
		$reflection          = new ReflectionClass( $this->instance );
		$reflection_property = $reflection->getProperty( 'mysql_recommended_version' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection_property->setAccessible( true );
		}
		$readme = file_get_contents( ABSPATH . 'readme.html' );

		preg_match( '#Recommendations.*MySQL</a> version <strong>([0-9.]*)#s', $readme, $matches );

		$this->assertSame( $matches[1], $reflection_property->getValue( $this->instance ) );
	}

	/**
	 * @ticket 55791
	 * @covers ::__construct()
	 */
	public function test_mariadb_recommended_version_matches_readme_html() {
		$reflection          = new ReflectionClass( $this->instance );
		$reflection_property = $reflection->getProperty( 'mariadb_recommended_version' );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection_property->setAccessible( true );
		}

		$readme = file_get_contents( ABSPATH . 'readme.html' );

		preg_match( '#Recommendations.*MariaDB</a> version <strong>([0-9.]*)#s', $readme, $matches );

		$this->assertSame( $matches[1], $reflection_property->getValue( $this->instance ) );
	}

	/**
	 * Ensure Site Health reports correctly cron job reports.
	 *
	 * @ticket 47223
	 */
	public function test_cron_health_checks_critical() {
		// Clear the cron array.
		_set_cron_array( array() );

		$cron_health = $this->instance->get_test_scheduled_events();

		$this->assertSame( 'critical', $cron_health['status'] );
		$this->assertSame( __( 'It was not possible to check your scheduled events' ), $cron_health['label'] );
		$this->assertWPError( $this->instance->has_late_cron() );
		$this->assertWPError( $this->instance->has_missed_cron() );
	}

	/**
	 * Ensure Site Health reports correctly cron job reports.
	 *
	 * @dataProvider data_cron_health_checks
	 * @ticket 47223
	 */
	public function test_cron_health_checks( $times, $expected_status, $expected_label, $expected_late, $expected_missed ) {
		/*
		 * Clear the cron array.
		 *
		 * The core jobs may register as late/missed in the test suite as they
		 * are not run. Clearing the array ensures the site health tests are only
		 * reported based on the jobs set in the test.
		 */
		_set_cron_array( array() );

		$times = (array) $times;
		foreach ( $times as $job => $time ) {
			$timestamp = strtotime( $time );
			wp_schedule_event( $timestamp, 'daily', __FUNCTION__ . "_{$job}" );
		}

		$cron_health = $this->instance->get_test_scheduled_events();

		$this->assertSame( $expected_status, $cron_health['status'] );
		$this->assertSame( $expected_label, $cron_health['label'] );
		$this->assertSame( $expected_late, $this->instance->has_late_cron() );
		$this->assertSame( $expected_missed, $this->instance->has_missed_cron() );
	}

	/**
	 * Data provider for Site Health cron reports.
	 *
	 * The test suite runs with `DISABLE_WP_CRON === true` so the
	 * missed and late tests need to account for the extended periods
	 * allowed for with this flag enabled.
	 *
	 * 1. string|array Times to schedule (run through strtotime())
	 * 2. string       Expected status
	 * 3. string       Expected label
	 * 4. bool         Expected outcome has_late_cron()
	 * 5. bool         Expected outcome has_missed_cron()
	 */
	public static function data_cron_health_checks() {
		return array(
			array(
				'+5 minutes',
				'good',
				__( 'Scheduled events are running' ),
				false,
				false,
			),
			array(
				'-50 minutes',
				'recommended',
				__( 'A scheduled event is late' ),
				true,
				false,
			),
			array(
				'-500 minutes',
				'recommended',
				__( 'A scheduled event has failed' ),
				false,
				true,
			),
			array(
				array(
					'-50 minutes',
					'-500 minutes',
				),
				'recommended',
				__( 'A scheduled event has failed' ),
				true,
				true,
			),
		);
	}

	/**
	 * @ticket 56041
	 * @dataProvider data_get_page_cache
	 * @covers ::get_test_page_cache()
	 * @covers ::get_page_cache_detail()
	 * @covers ::get_page_cache_headers()
	 * @covers ::check_for_page_caching()
	 */
	public function test_get_page_cache( array $responses, string $expected_status, string $expected_label, bool $has_basic_auth = false, bool $delay_the_response = false ) {
		$expected_props = array(
			'badge'  => array(
				'label' => __( 'Performance' ),
				'color' => 'blue',
			),
			'test'   => 'page_cache',
			'status' => $expected_status,
			'label'  => $expected_label,
		);

		if ( $has_basic_auth ) {
			$_SERVER['PHP_AUTH_USER'] = 'admin';
			$_SERVER['PHP_AUTH_PW']   = 'password';
		}

		$threshold = 10;
		if ( $delay_the_response ) {
			add_filter(
				'site_status_good_response_time_threshold',
				static function () use ( $threshold ) {
					return $threshold;
				}
			);
		}

		add_filter(
			'pre_http_request',
			function ( $response, $parsed_args ) use ( &$responses, &$is_unauthorized, $has_basic_auth, $delay_the_response, $threshold ) {

				$expected_response = array_shift( $responses );

				if ( $delay_the_response ) {
					usleep( $threshold * 1000 + 1 );
				}

				if ( 'unauthorized' === $expected_response ) {
					$is_unauthorized = true;

					return array(
						'response' => array(
							'code'    => 401,
							'message' => 'Unauthorized',
						),
					);
				}

				if ( $has_basic_auth ) {
					$this->assertArrayHasKey(
						'Authorization',
						$parsed_args['headers']
					);
				}

				$this->assertIsArray( $expected_response );

				return array(
					'headers'  => $expected_response,
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			},
			20,
			2
		);

		$actual = $this->instance->get_test_page_cache();
		$this->assertArrayHasKey( 'description', $actual );
		$this->assertArrayHasKey( 'actions', $actual );

		if ( $is_unauthorized ) {
			$this->assertStringContainsString( 'Unauthorized', $actual['description'] );
		} else {
			$this->assertStringNotContainsString( 'Unauthorized', $actual['description'] );
		}

		$this->assertSame(
			$expected_props,
			wp_array_slice_assoc( $actual, array_keys( $expected_props ) )
		);
	}

	/**
	 * Data provider for test_get_page_cache().
	 *
	 * Gets response data for WP_Site_Health::get_test_page_cache().
	 *
	 * @ticket 56041
	 *
	 * @return array<string, array{
	 *     responses: array<int, string|array<string, string|string[]>>,
	 *     expected_status: 'recommended'|'critical'|'good',
	 *     expected_label: string,
	 *     good_basic_auth?: bool,
	 *     delay_the_response?: bool,
	 * }>
	 */
	public static function data_get_page_cache(): array {
		$recommended_label = 'Page cache is not detected but the server response time is OK';
		$good_label        = 'Page cache is detected and the server response time is good';
		$critical_label    = 'Page cache is not detected and the server response time is slow';
		$error_label       = 'Unable to detect the presence of page cache';

		return array(
			'basic-auth-fail'                        => array(
				'responses'       => array(
					'unauthorized',
				),
				'expected_status' => 'recommended',
				'expected_label'  => $error_label,
				'has_basic_auth'  => true,
			),
			'no-cache-control'                       => array(
				'responses'          => array_fill( 0, 3, array() ),
				'expected_status'    => 'critical',
				'expected_label'     => $critical_label,
				'has_basic_auth'     => false,
				'delay_the_response' => true,
			),
			'no-cache'                               => array(
				'responses'       => array_fill( 0, 3, array( 'cache-control' => 'no-cache' ) ),
				'expected_status' => 'recommended',
				'expected_label'  => $recommended_label,
			),
			'no-cache-arrays'                        => array(
				'responses'       => array_fill(
					0,
					3,
					array(
						'cache-control' => array(
							'no-cache',
							'no-store',
						),
					)
				),
				'expected_status' => 'recommended',
				'expected_label'  => $recommended_label,
			),
			'no-cache-with-delayed-response'         => array(
				'responses'          => array_fill( 0, 3, array( 'cache-control' => 'no-cache' ) ),
				'expected_status'    => 'critical',
				'expected_label'     => $critical_label,
				'has_basic_auth'     => false,
				'delay_the_response' => true,
			),
			'age'                                    => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'age' => '1345' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'cache-control-max-age'                  => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'cache-control' => 'public; max-age=600' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'etag'                                   => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'etag' => '"1234567890"' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'cache-control-max-age-after-2-requests' => array(
				'responses'       => array(
					array(),
					array(),
					array( 'cache-control' => 'public; max-age=600' ),
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'cache-control-with-future-expires'      => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'expires' => gmdate( 'r', time() + HOUR_IN_SECONDS ) )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'cache-control-with-past-expires'        => array(
				'responses'          => array_fill(
					0,
					3,
					array( 'expires' => gmdate( 'r', time() - HOUR_IN_SECONDS ) )
				),
				'expected_status'    => 'critical',
				'expected_label'     => $critical_label,
				'has_basic_auth'     => false,
				'delay_the_response' => true,
			),
			'cache-control-with-basic-auth'          => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'cache-control' => 'public; max-age=600' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
				'has_basic_auth'  => true,
			),
			'x-cache-enabled'                        => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'x-cache-enabled' => 'true' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'x-cache-enabled-with-delay'             => array(
				'responses'          => array_fill(
					0,
					3,
					array( 'x-cache-enabled' => 'false' )
				),
				'expected_status'    => 'critical',
				'expected_label'     => $critical_label,
				'has_basic_auth'     => false,
				'delay_the_response' => true,
			),
			'x-cache-disabled'                       => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'x-cache-disabled' => 'off' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'false-positive-hit-in-word'             => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'x-cache' => 'no-hit' )
				),
				'expected_status' => 'recommended',
				'expected_label'  => $recommended_label,
			),
			'varnish-header'                         => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'x-varnish' => '123 456' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'varnish-header-miss'                    => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'x-varnish' => '123' )
				),
				'expected_status' => 'recommended',
				'expected_label'  => $recommended_label,
			),
			'srcache-store-status'                   => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'x-srcache-store-status' => 'STORE' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'srcache-store-status-bypass'            => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'x-srcache-store-status' => 'BYPASS' )
				),
				'expected_status' => 'recommended',
				'expected_label'  => $recommended_label,
			),
			'srcache-fetch-status'                   => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'x-srcache-fetch-status' => 'HIT' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'last-modified'                          => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'last-modified' => 'Wed, 21 Oct 2015 07:28:00 GMT' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
			'via'                                    => array(
				'responses'       => array_fill(
					0,
					3,
					array( 'via' => '1.1 varnish' )
				),
				'expected_status' => 'good',
				'expected_label'  => $good_label,
			),
		);
	}

	/**
	 * @group ms-excluded
	 * @ticket 56040
	 */
	public function test_object_cache_default_thresholds_non_multisite() {
		// Set thresholds so high they should never be exceeded.
		add_filter(
			'site_status_persistent_object_cache_thresholds',
			static function () {
				return array(
					'alloptions_count' => PHP_INT_MAX,
					'alloptions_bytes' => PHP_INT_MAX,
					'comments_count'   => PHP_INT_MAX,
					'options_count'    => PHP_INT_MAX,
					'posts_count'      => PHP_INT_MAX,
					'terms_count'      => PHP_INT_MAX,
					'users_count'      => PHP_INT_MAX,
				);
			}
		);

		$this->assertFalse(
			$this->instance->should_suggest_persistent_object_cache()
		);
	}

	/**
	 * @group ms-required
	 * @ticket 56040
	 */
	public function test_object_cache_default_thresholds_on_multisite() {
		$this->assertTrue(
			$this->instance->should_suggest_persistent_object_cache()
		);
	}

	/**
	 * @ticket 56040
	 */
	public function test_object_cache_thresholds_check_can_be_bypassed() {
		add_filter( 'site_status_should_suggest_persistent_object_cache', '__return_true' );
		$this->assertTrue(
			$this->instance->should_suggest_persistent_object_cache()
		);

		add_filter( 'site_status_should_suggest_persistent_object_cache', '__return_false', 11 );
		$this->assertFalse(
			$this->instance->should_suggest_persistent_object_cache()
		);
	}

	/**
	 * @dataProvider data_object_cache_thresholds
	 * @ticket 56040
	 */
	public function test_object_cache_thresholds( $threshold, $count ) {
		add_filter(
			'site_status_persistent_object_cache_thresholds',
			static function ( $thresholds ) use ( $threshold, $count ) {
				return array_merge( $thresholds, array( $threshold => $count ) );
			}
		);

		$this->assertTrue(
			$this->instance->should_suggest_persistent_object_cache()
		);
	}

	/**
	 * Data provider for test_object_cache_thresholds().
	 *
	 * @ticket 56040
	 */
	public static function data_object_cache_thresholds() {
		return array(
			array( 'comments_count', 0 ),
			array( 'posts_count', 0 ),
			array( 'terms_count', 0 ),
			array( 'options_count', 1 ),
			array( 'users_count', 0 ),
			array( 'alloptions_count', 1 ),
			array( 'alloptions_bytes', 10 ),
		);
	}

	/**
	 * Tests get_test_autoloaded_options() when autoloaded options less than warning size.
	 *
	 * @ticket 61276
	 *
	 * @covers ::get_test_autoloaded_options()
	 */
	public function test_wp_autoloaded_options_test_no_warning() {
		$expected_label  = esc_html__( 'Autoloaded options are acceptable' );
		$expected_status = 'good';

		$result = $this->instance->get_test_autoloaded_options();
		$this->assertSame( $expected_label, $result['label'], 'The label should indicate that autoloaded options are acceptable.' );
		$this->assertSame( $expected_status, $result['status'], 'The status should be "good" when autoloaded options are acceptable.' );
	}

	/**
	 * Tests get_test_autoloaded_options() when autoloaded options more than warning size.
	 *
	 * @ticket 61276
	 *
	 * @covers ::get_test_autoloaded_options()
	 */
	public function test_wp_autoloaded_options_test_warning() {
		self::set_autoloaded_option( 800000 );

		$expected_label  = esc_html__( 'Autoloaded options could affect performance' );
		$expected_status = 'critical';

		$result = $this->instance->get_test_autoloaded_options();
		$this->assertSame( $expected_label, $result['label'], 'The label should indicate that autoloaded options could affect performance.' );
		$this->assertSame( $expected_status, $result['status'], 'The status should be "critical" when autoloaded options could affect performance.' );
	}

	/**
	 * Tests get_autoloaded_options_size().
	 *
	 * @ticket 61276
	 *
	 * @covers ::get_autoloaded_options_size()
	 */
	public function test_get_autoloaded_options_size() {
		global $wpdb;

		$autoload_values = wp_autoload_values_to_autoload();

		$autoloaded_options_size = (int) $wpdb->get_var(
			$wpdb->prepare(
				sprintf(
					"SELECT SUM(LENGTH(option_value)) FROM $wpdb->options WHERE autoload IN (%s)",
					implode( ',', array_fill( 0, count( $autoload_values ), '%s' ) )
				),
				$autoload_values
			)
		);
		$this->assertSame( $autoloaded_options_size, $this->instance->get_autoloaded_options_size(), 'The size of autoloaded options should match the calculated size from the database.' );

		// Add autoload option.
		$test_option_string       = 'test';
		$test_option_string_bytes = mb_strlen( $test_option_string, '8bit' );
		self::set_autoloaded_option( $test_option_string_bytes );
		$this->assertSame( $autoloaded_options_size + $test_option_string_bytes, $this->instance->get_autoloaded_options_size(), 'The size of autoloaded options should increase by the size of the newly added option.' );
	}

	/**
	 * Sets a test autoloaded option.
	 *
	 * @param int $bytes bytes to load in options.
	 */
	public static function set_autoloaded_option( $bytes = 800000 ) {
		$heavy_option_string = wp_generate_password( $bytes );

		// Force autoloading so that WordPress core does not override it. See https://core.trac.wordpress.org/changeset/57920.
		add_option( 'test_set_autoloaded_option', $heavy_option_string, '', true );
	}

	/**
	 * Tests the email delivery Site Health status.
	 *
	 * @ticket 65891
	 * @dataProvider data_email_delivery_status
	 * @covers ::get_email_delivery_last_tested()
	 * @covers ::get_test_email_delivery()
	 *
	 * @param string $state           The stored timestamp state.
	 * @param string $expected_status The expected Site Health status.
	 */
	public function test_email_delivery_status( $state, $expected_status ) {
		$user      = $this->set_email_delivery_test_user();
		$test_data = array(
			'timestamp' => time() - DAY_IN_SECONDS,
			'user_id'   => $user->ID,
			'email'     => $user->user_email,
		);

		switch ( $state ) {
			case 'malformed':
				update_option( 'email_delivery_last_tested', 'not-a-timestamp', false );
				break;
			case 'future':
				$test_data['timestamp'] = time() + HOUR_IN_SECONDS;
				update_option( 'email_delivery_last_tested', $test_data, false );
				break;
			case 'expired':
				$test_data['timestamp'] = time() - ( 3 * MONTH_IN_SECONDS );
				update_option( 'email_delivery_last_tested', $test_data, false );
				break;
			case 'recent':
				update_option( 'email_delivery_last_tested', $test_data, false );
				break;
		}

		$result = $this->instance->get_test_email_delivery();

		$this->assertSame( $expected_status, $result['status'] );
		$this->assertSame( 'email_delivery', $result['test'] );
		$this->assertSame(
			array(
				'label' => __( 'Performance' ),
				'color' => 'blue',
			),
			$result['badge']
		);

		$this->assertStringContainsString( 'site-health.php', $result['actions'] );
		$this->assertStringNotContainsString( 'options-general.php', $result['actions'] );
	}

	/**
	 * Data provider for test_email_delivery_status().
	 *
	 * @return array[] Test parameters.
	 */
	public function data_email_delivery_status() {
		return array(
			'missing timestamp'   => array( 'missing', 'recommended' ),
			'malformed timestamp' => array( 'malformed', 'recommended' ),
			'future timestamp'    => array( 'future', 'recommended' ),
			'expired timestamp'   => array( 'expired', 'recommended' ),
			'recent timestamp'    => array( 'recent', 'good' ),
		);
	}

	/**
	 * Tests a successful email delivery test.
	 *
	 * @ticket 65891
	 * @covers ::send_email_delivery_test()
	 */
	public function test_send_email_delivery_test_success() {
		global $wpdb;

		$user      = $this->set_email_delivery_test_user();
		$mail_data = null;
		$callback  = static function ( $short_circuit, $atts ) use ( &$mail_data ) {
			$mail_data = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $callback, 10, 2 );

		$result = $this->instance->send_email_delivery_test();

		remove_filter( 'pre_wp_mail', $callback );

		$this->assertTrue( $result );
		$this->assertSame( $user->user_email, $mail_data['to'] );
		$this->assertStringContainsString( get_option( 'blogname' ), $mail_data['subject'] );
		$this->assertStringContainsString( home_url( '/' ), $mail_data['message'] );

		$test_data = get_option( 'email_delivery_last_tested' );
		$this->assertGreaterThan( 0, $test_data['timestamp'] );
		$this->assertSame( $user->ID, $test_data['user_id'] );
		$this->assertSame( $user->user_email, $test_data['email'] );
		$this->assertSame( 'good', $this->instance->get_test_email_delivery()['status'] );
		$this->assertSame(
			'off',
			$wpdb->get_var(
				$wpdb->prepare(
					"SELECT autoload FROM $wpdb->options WHERE option_name = %s",
					'email_delivery_last_tested'
				)
			)
		);
	}

	/**
	 * Tests an immediate email sending failure.
	 *
	 * @ticket 65891
	 * @covers ::send_email_delivery_test()
	 */
	public function test_send_email_delivery_test_failure() {
		$this->set_email_delivery_test_user();
		add_filter( 'pre_wp_mail', '__return_false' );

		$result = $this->instance->send_email_delivery_test();

		remove_filter( 'pre_wp_mail', '__return_false' );

		$this->assertWPError( $result );
		$this->assertSame( 'send-failed', $result->get_error_code() );
		$this->assertFalse( get_option( 'email_delivery_last_tested', false ) );
	}

	/**
	 * Tests a current user without a valid email address.
	 *
	 * @ticket 65891
	 * @covers ::send_email_delivery_test()
	 */
	public function test_send_email_delivery_test_invalid_address() {
		$result = $this->instance->send_email_delivery_test();

		$this->assertWPError( $result );
		$this->assertSame( 'invalid-address', $result->get_error_code() );
		$this->assertFalse( get_option( 'email_delivery_last_tested', false ) );
	}

	/**
	 * Tests that changing the tested user's email invalidates the result.
	 *
	 * @ticket 65891
	 * @covers ::get_email_delivery_last_tested()
	 * @covers ::get_test_email_delivery()
	 */
	public function test_email_delivery_status_is_invalid_after_user_email_changes() {
		$user = $this->set_email_delivery_test_user( 'before-change@example.org' );
		update_option(
			'email_delivery_last_tested',
			array(
				'timestamp' => time() - DAY_IN_SECONDS,
				'user_id'   => $user->ID,
				'email'     => $user->user_email,
			),
			false
		);

		wp_update_user(
			array(
				'ID'         => $user->ID,
				'user_email' => 'after-change@example.org',
			)
		);

		$this->assertSame( 'recommended', $this->instance->get_test_email_delivery()['status'] );
	}

	/**
	 * Tests that deleting the tested user invalidates the result.
	 *
	 * @ticket 65891
	 * @covers ::get_email_delivery_last_tested()
	 * @covers ::get_test_email_delivery()
	 */
	public function test_email_delivery_status_is_invalid_after_user_is_deleted() {
		$user = $this->set_email_delivery_test_user();
		update_option(
			'email_delivery_last_tested',
			array(
				'timestamp' => time() - DAY_IN_SECONDS,
				'user_id'   => $user->ID,
				'email'     => $user->user_email,
			),
			false
		);

		if ( is_multisite() ) {
			wpmu_delete_user( $user->ID );
		} else {
			wp_delete_user( $user->ID );
		}
		wp_set_current_user( 0 );

		$this->assertSame( 'recommended', $this->instance->get_test_email_delivery()['status'] );
	}

	/**
	 * Tests that a recent email delivery result applies site-wide.
	 *
	 * @ticket 65891
	 * @covers ::get_email_delivery_last_tested()
	 * @covers ::get_test_email_delivery()
	 */
	public function test_email_delivery_status_applies_to_other_administrators() {
		$user = $this->set_email_delivery_test_user();
		update_option(
			'email_delivery_last_tested',
			array(
				'timestamp' => time() - DAY_IN_SECONDS,
				'user_id'   => $user->ID,
				'email'     => $user->user_email,
			),
			false
		);

		$this->set_email_delivery_test_user( 'another-admin@example.org' );

		$this->assertSame( 'good', $this->instance->get_test_email_delivery()['status'] );
	}

	/**
	 * Tests that the email delivery check is registered as a direct test.
	 *
	 * @ticket 65891
	 * @covers ::get_tests()
	 */
	public function test_email_delivery_test_is_registered() {
		$tests = WP_Site_Health::get_tests();

		$this->assertArrayHasKey( 'email_delivery', $tests['direct'] );
		$this->assertSame( 'email_delivery', $tests['direct']['email_delivery']['test'] );
	}

	/**
	 * Tests get_test_opcode_cache() return structure.
	 *
	 * @ticket 63697
	 *
	 * @covers ::get_test_opcode_cache()
	 */
	public function test_get_test_opcode_cache_return_structure() {
		$result = $this->instance->get_test_opcode_cache();

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'label', $result );
		$this->assertArrayHasKey( 'status', $result );
		$this->assertArrayHasKey( 'badge', $result );
		$this->assertArrayHasKey( 'description', $result );
		$this->assertArrayHasKey( 'actions', $result );
		$this->assertArrayHasKey( 'test', $result );

		$this->assertSame( 'opcode_cache', $result['test'] );
		$this->assertSame(
			array(
				'label' => __( 'Performance' ),
				'color' => 'blue',
			),
			$result['badge']
		);
		$this->assertContains( $result['status'], array( 'good', 'recommended' ), 'Status must be good or recommended.' );
	}

	/**
	 * Tests get_test_opcode_cache() result when opcode cache is enabled or not.
	 *
	 * Covers: opcache enabled, disabled, not available, and opcache_get_status() returns false.
	 *
	 * @ticket 63697
	 *
	 * @covers ::get_test_opcode_cache()
	 */
	public function test_get_test_opcode_cache_result_by_environment() {
		$result = $this->instance->get_test_opcode_cache();

		$opcache_enabled = false;
		if ( function_exists( 'opcache_get_status' ) ) {
			$status = @opcache_get_status( false ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Warning emitted in failure case.
			if ( $status && true === $status['opcache_enabled'] ) {
				$opcache_enabled = true;
			}
		}

		if ( $opcache_enabled ) {
			$this->assertSame( 'good', $result['status'], 'When opcache is enabled, status should be "good".' );
			$this->assertSame( __( 'Opcode cache is enabled' ), $result['label'] );
		} else {
			$this->assertSame( 'recommended', $result['status'] );
			$this->assertSame( __( 'Opcode cache is not enabled' ), $result['label'] );
			$this->assertStringContainsString( __( 'Enabling this cache can significantly improve the performance of your site.' ), $result['description'] );
		}
	}

	/**
	 * @ticket 56134
	 *
	 * @covers ::get_test_plugin_version
	 */
	public function test_get_test_plugin_version_with_no_active_plugins() {
		update_option( 'active_plugins', array() );

		$result = $this->instance->get_test_plugin_version();

		$this->assertStringContainsString( 'Your site does not have any active plugins.', $result['description'] );
	}

	/**
	 * @ticket 56134
	 *
	 * @covers ::get_test_theme_version
	 */
	public function test_get_test_theme_version_with_no_installed_themes() {
		$orig_theme_directories = $GLOBALS['wp_theme_directories'];

		$GLOBALS['wp_theme_directories'] = array();
		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );

		$result = $this->instance->get_test_theme_version();

		$GLOBALS['wp_theme_directories'] = $orig_theme_directories;
		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );

		$this->assertSame( 'good', $result['status'] );
		$this->assertStringContainsString( 'Your site does not have any installed themes.', $result['description'] );
	}

	/**
	 * Registers a controlled set of direct Site Health tests via `site_status_tests`.
	 *
	 * @param array<string, mixed[]> $direct Map of result arrays to return, keyed by test name.
	 * @return Closure The filter callback, so the caller can remove it.
	 */
	private function use_fake_site_status_tests( array $direct ): Closure {
		$tests = array(
			'direct' => array(),
			'async'  => array(),
		);

		foreach ( $direct as $name => $result ) {
			$tests['direct'][ $name ] = array(
				'label' => $name,
				'test'  => static function () use ( $result ) {
					return $result;
				},
			);
		}

		$filter = static function () use ( $tests ) {
			return $tests;
		};

		add_filter( 'site_status_tests', $filter );

		return $filter;
	}

	/**
	 * Seeds the detailed Site Health results cache.
	 *
	 * @param array<string, mixed[]> $results Map of result arrays keyed by test name.
	 * @param int                    $time    Timestamp to store for the cache and each result.
	 */
	private function seed_site_status_detail( array $results, int $time ): void {
		foreach ( $results as $test => $result ) {
			$results[ $test ]['timestamp'] = $time;
		}

		set_transient(
			WP_Site_Health::STATUS_RESULT_TRANSIENT,
			wp_json_encode(
				array(
					'results'   => $results,
					'timestamp' => $time,
				)
			)
		);
	}

	/**
	 * The scheduled check extends the autoloaded counts transient with compact results.
	 *
	 * @ticket 65232
	 *
	 * @covers ::wp_cron_scheduled_check
	 * @covers ::get_site_status_detail
	 * @covers ::update_site_status_detail
	 */
	public function test_scheduled_check_stores_counts_and_detail_together(): void {
		$filter = $this->use_fake_site_status_tests(
			array(
				'fake_critical'    => array(
					'test'        => 'fake_critical',
					'label'       => 'Critical label',
					'status'      => 'critical',
					'badge'       => array(
						'label' => 'Security',
						'color' => 'red',
					),
					'description' => '<p>Critical <strong>description</strong>.</p>',
					'actions'     => '',
				),
				'fake_recommended' => array(
					'test'        => 'fake_recommended',
					'label'       => 'Recommended label',
					'status'      => 'recommended',
					'description' => '<p>Recommended description.</p>',
				),
				'fake_good'        => array(
					'test'        => 'fake_good',
					'label'       => 'Good label',
					'status'      => 'good',
					'description' => '<p>Good description.</p>',
				),
			)
		);

		delete_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT );

		$before = time();
		$this->instance->wp_cron_scheduled_check();
		$after = time();

		remove_filter( 'site_status_tests', $filter );

		$transient = get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT );
		$this->assertIsString( $transient );
		$stored = json_decode( $transient, true );
		$this->assertSameSets(
			array( 'good', 'recommended', 'critical', 'results', 'timestamp' ),
			array_keys( $stored )
		);
		$this->assertSame( 1, $stored['good'] );
		$this->assertSame( 1, $stored['recommended'] );
		$this->assertSame( 1, $stored['critical'] );

		// The detailed cache holds every result, including the passing one.
		$detail = WP_Site_Health::get_site_status_detail();

		$results_by_test = $detail['results'];

		$this->assertSame(
			array( 'fake_critical', 'fake_recommended', 'fake_good' ),
			array_keys( $results_by_test )
		);

		// Only locale-independent fields are stored: the test name, status, and timestamp.
		$this->assertSameSets(
			array( 'status', 'timestamp' ),
			array_keys( $results_by_test['fake_critical'] ),
			'No translated or HTML fields should be cached.'
		);
		$this->assertSame( 'critical', $results_by_test['fake_critical']['status'] );

		// Each result carries its own collection timestamp.
		$this->assertGreaterThanOrEqual( $before, $results_by_test['fake_critical']['timestamp'] );
		$this->assertLessThanOrEqual( $after, $results_by_test['fake_critical']['timestamp'] );

		// The detail cache exposes counts derived from its own results.
		$this->assertSame(
			array(
				'good'        => 1,
				'recommended' => 1,
				'critical'    => 1,
			),
			$detail['counts'],
			'Detail counts should be derived from the cached detail results.'
		);
	}

	/**
	 * The shared transient has no expiration, so the database stores it as an autoloaded option.
	 *
	 * @ticket 65232
	 *
	 * @covers ::update_site_status_detail
	 */
	public function test_status_cache_is_autoloaded_without_expiration(): void {
		if ( wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'This test requires that an external object cache is not in use.' );
		}

		$this->assertTrue(
			WP_Site_Health::update_site_status_detail(
				array( 'fake_good' => array( 'status' => 'good' ) ),
				array(
					'good'        => 1,
					'recommended' => 0,
					'critical'    => 0,
				)
			)
		);
		$this->assertArrayHasKey( '_transient_' . WP_Site_Health::STATUS_RESULT_TRANSIENT, wp_load_alloptions() );
		$this->assertFalse( get_option( '_transient_timeout_' . WP_Site_Health::STATUS_RESULT_TRANSIENT ) );
	}

	/**
	 * Only valid results are cached. The scheduled check ignores invalid results
	 * returned by the result filter, while direct updates return a validation error.
	 *
	 * @ticket 65232
	 *
	 * @covers ::wp_cron_scheduled_check
	 * @covers ::update_site_status_detail
	 */
	public function test_only_valid_results_are_cached(): void {
		$invalid_results = array(
			'non_array_result' => new WP_Error( 'invalid_result' ),
			'missing_test'     => array( 'status' => 'good' ),
			'empty_test'       => array(
				'test'   => '',
				'status' => 'good',
			),
			'invalid_test'     => array(
				'test'   => array(),
				'status' => 'good',
			),
			'missing_status'   => array( 'test' => 'missing_status' ),
			'invalid_status'   => array(
				'test'   => 'invalid_status',
				'status' => 'invalid',
			),
		);
		$test_results    = array();
		foreach ( array_merge( array_keys( $invalid_results ), array( 'valid_result' ) ) as $test ) {
			$test_results[ $test ] = array(
				'test'   => $test,
				'status' => 'good',
			);
		}

		$tests_filter  = $this->use_fake_site_status_tests( $test_results );
		$result_filter = static function ( $result ) use ( $invalid_results ) {
			if ( is_array( $result ) && isset( $invalid_results[ $result['test'] ] ) ) {
				return $invalid_results[ $result['test'] ];
			}

			return $result;
		};
		add_filter( 'site_status_test_result', $result_filter );

		delete_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT );

		try {
			$this->instance->wp_cron_scheduled_check();
		} finally {
			remove_filter( 'site_status_test_result', $result_filter );
			remove_filter( 'site_status_tests', $tests_filter );
		}

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array( 'valid_result' ), array_keys( $detail['results'] ) );
		$this->assertSame(
			array(
				'good'        => 1,
				'recommended' => 0,
				'critical'    => 0,
			),
			$detail['counts']
		);
		$this->assertSame( $detail['counts'], WP_Site_Health::get_site_status_counts() );

		$result = WP_Site_Health::update_site_status_detail(
			array(
				'' => array(
					'status' => 'good',
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_test', $result->get_error_code() );
		$this->assertNotSame( '', $result->get_error_message() );
		$this->assertSame( array( 'valid_result' ), array_keys( WP_Site_Health::get_site_status_detail()['results'] ) );
	}

	/**
	 * An unavailable asynchronous test is counted but does not replace a previously
	 * verified detailed result.
	 *
	 * @ticket 65232
	 *
	 * @covers ::wp_cron_scheduled_check
	 */
	public function test_scheduled_check_preserves_verified_result_when_async_test_is_unavailable(): void {
		$cached_at = time() - 2 * WEEK_IN_SECONDS;
		$this->seed_site_status_detail(
			array(
				'my_async' => array(
					'status' => 'good',
				),
			),
			$cached_at
		);

		// Force the asynchronous remote request to fail so the fallback path runs.
		$http = static function () {
			return new WP_Error( 'unavailable', 'Service unavailable.' );
		};
		add_filter( 'pre_http_request', $http );

		$filter = static function () {
			return array(
				'direct' => array(),
				'async'  => array(
					'my_async' => array(
						'label'    => 'My async test',
						'test'     => 'https://example.invalid/site-health',
						'has_rest' => true,
					),
				),
			);
		};
		add_filter( 'site_status_tests', $filter );

		$this->instance->wp_cron_scheduled_check();

		remove_filter( 'site_status_tests', $filter );
		remove_filter( 'pre_http_request', $http );

		$detail        = WP_Site_Health::get_site_status_detail();
		$results_by_id = $detail['results'];

		$this->assertArrayHasKey( 'my_async', $results_by_id );
		$this->assertSame( 'good', $results_by_id['my_async']['status'] );
		$this->assertSame( $cached_at, $results_by_id['my_async']['timestamp'] );
		$this->assertSame( 0, WP_Site_Health::get_site_status_counts()['recommended'] );
		$this->assertSame( $detail['counts'], WP_Site_Health::get_site_status_counts() );
		$stored = json_decode( get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT ), true );
		$this->assertSame( 1, $stored['recommended'], 'Unavailable tests remain in the stored counts for compatibility.' );
	}

	/**
	 * The scheduled check overwrites an existing result when it collects a newer verified result.
	 *
	 * @ticket 65232
	 *
	 * @covers ::wp_cron_scheduled_check
	 * @covers ::update_site_status_detail
	 */
	public function test_scheduled_check_stores_freshest_verified_result(): void {
		$this->seed_site_status_detail(
			array(
				'fake_async' => array(
					'status' => 'good',
				),
			),
			time()
		);

		$filter = $this->use_fake_site_status_tests(
			array(
				'fake_async' => array(
					'test'   => 'fake_async',
					'status' => 'critical',
				),
			)
		);

		$this->instance->wp_cron_scheduled_check();

		remove_filter( 'site_status_tests', $filter );

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertCount( 1, $detail['results'] );
		$this->assertSame( 'critical', array_first( $detail['results'] )['status'] );
	}

	/**
	 * The detail accessor distinguishes a valid empty cache from a missing or malformed cache.
	 *
	 * @ticket 65232
	 *
	 * @covers ::get_site_status_detail
	 * @covers ::get_site_status_counts
	 * @covers ::update_site_status_detail
	 */
	public function test_get_site_status_detail_distinguishes_empty_from_missing_or_malformed_cache(): void {
		delete_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT );
		$this->assertSame(
			array(
				'good'        => 0,
				'recommended' => 0,
				'critical'    => 0,
			),
			WP_Site_Health::get_site_status_counts()
		);

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array(), $detail['results'] );
		$this->assertSame( 0, $detail['timestamp'] );

		$before = time();
		$this->assertTrue( WP_Site_Health::update_site_status_detail( array() ) );
		$after = time();

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array(), $detail['results'] );
		$this->assertGreaterThanOrEqual( $before, $detail['timestamp'] );
		$this->assertLessThanOrEqual( $after, $detail['timestamp'] );
		$this->assertIsString( get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT ) );

		$now = time();
		set_transient(
			WP_Site_Health::STATUS_RESULT_TRANSIENT,
			wp_json_encode(
				array(
					'results'   => array(
						'missing_timestamp' => array( 'status' => 'good' ),
					),
					'timestamp' => $now,
				)
			)
		);

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array(), $detail['results'] );
		$this->assertSame( 0, $detail['timestamp'] );

		// The schema validation accepts an empty string as an object, but it must not reach the reader.
		set_transient(
			WP_Site_Health::STATUS_RESULT_TRANSIENT,
			wp_json_encode(
				array(
					'results'   => '',
					'timestamp' => $now,
				)
			)
		);

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array(), $detail['results'] );
		$this->assertSame( 0, $detail['timestamp'] );

		set_transient(
			WP_Site_Health::STATUS_RESULT_TRANSIENT,
			wp_json_encode(
				array(
					'results' => array(
						'missing_cache_timestamp' => array(
							'status'    => 'good',
							'timestamp' => $now,
						),
					),
				),
			)
		);

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array(), $detail['results'] );
		$this->assertSame( 0, $detail['timestamp'] );
	}

	/**
	 * An empty detailed cache must not revive stored counts.
	 *
	 * @ticket 65232
	 * @covers ::get_site_status_counts
	 */
	public function test_empty_details_override_stored_counts(): void {
		$this->assertTrue(
			WP_Site_Health::update_site_status_detail(
				array(),
				array(
					'good'        => 5,
					'recommended' => 2,
					'critical'    => 1,
				)
			)
		);
		$this->assertSame(
			array(
				'good'        => 0,
				'recommended' => 0,
				'critical'    => 0,
			),
			WP_Site_Health::get_site_status_counts()
		);
	}

	/**
	 * The Dashboard counts verified results and treats expired results as unavailable.
	 *
	 * @ticket 65232
	 * @covers ::get_site_status_counts
	 * @covers ::get_site_status_detail
	 * @covers \wp_dashboard_site_health
	 */
	public function test_dashboard_uses_unexpired_result_counts(): void {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';

		$this->assertTrue(
			WP_Site_Health::update_site_status_detail(
				array( 'verified' => array( 'status' => 'critical' ) ),
				array(
					'good'        => 5,
					'recommended' => 0,
					'critical'    => 0,
				)
			)
		);
		$output = get_echo( 'wp_dashboard_site_health' );
		$this->assertStringContainsString( 'Your site has a critical issue', $output );
		$this->assertStringNotContainsString( 'Great job!', $output );

		$stored                                     = json_decode( get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT ), true );
		$stored['results']['verified']['timestamp'] = time() - MONTH_IN_SECONDS - 10;
		set_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT, wp_json_encode( $stored ) );

		$output = get_echo( 'wp_dashboard_site_health' );
		$this->assertStringContainsString( 'No information yet', $output );
		$this->assertStringNotContainsString( 'Great job!', $output );
	}

	/**
	 * Old counts remain stored for compatibility, but readers count detailed results once available.
	 *
	 * @ticket 65232
	 * @covers ::update_site_status_detail
	 * @covers ::set_site_status_counts
	 * @covers ::get_site_status_counts
	 * @covers ::get_site_status_detail
	 * @covers \wp_dashboard_site_health
	 */
	public function test_extending_legacy_counts_switches_readers_to_detailed_results(): void {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';

		$counts = array(
			'good'        => 9,
			'recommended' => 2,
			'critical'    => 1,
		);
		set_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT, wp_json_encode( $counts ) );
		$this->assertSame( $counts, WP_Site_Health::get_site_status_counts() );
		$this->assertStringContainsString( 'Your site has a critical issue', get_echo( 'wp_dashboard_site_health' ) );

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array(), $detail['results'] );
		$this->assertSame( 0, $detail['timestamp'] );
		$this->assertSame(
			array(
				'good'        => 0,
				'recommended' => 0,
				'critical'    => 0,
			),
			$detail['counts']
		);

		$reads_before = did_filter( 'pre_transient_' . WP_Site_Health::STATUS_RESULT_TRANSIENT );
		$before       = time();
		$this->assertTrue( WP_Site_Health::update_site_status_detail( array( 'verified' => array( 'status' => 'critical' ) ) ) );
		$after = time();
		$this->assertSame( 1, did_filter( 'pre_transient_' . WP_Site_Health::STATUS_RESULT_TRANSIENT ) - $reads_before, 'A results-only update should read the shared cache once.' );

		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array( 'verified' ), array_keys( $detail['results'] ) );
		$this->assertSame( 'critical', $detail['results']['verified']['status'] );
		$this->assertGreaterThanOrEqual( $before, $detail['results']['verified']['timestamp'] );
		$this->assertLessThanOrEqual( $after, $detail['results']['verified']['timestamp'] );
		$this->assertSame( $detail['results']['verified']['timestamp'], $detail['timestamp'] );
		$this->assertSame(
			array(
				'good'        => 0,
				'recommended' => 0,
				'critical'    => 1,
			),
			$detail['counts']
		);
		$this->assertSame( $detail['counts'], WP_Site_Health::get_site_status_counts() );

		$counts['critical'] = 3;
		$this->assertTrue( WP_Site_Health::set_site_status_counts( $counts ) );
		$this->assertSame( $detail, WP_Site_Health::get_site_status_detail() );
		$this->assertSame( $detail['counts'], WP_Site_Health::get_site_status_counts() );
		$stored = json_decode( get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT ), true );
		$this->assertSame( $counts, array_intersect_key( $stored, $counts ) );
	}

	/**
	 * Counts exclude expired results even without a scheduled update.
	 *
	 * @ticket 65232
	 * @covers ::get_site_status_detail
	 * @covers ::update_site_status_detail
	 * @covers ::set_site_status_counts
	 */
	public function test_reading_expired_details_recalculates_counts(): void {
		$counts = array(
			'good'        => 4,
			'recommended' => 1,
			'critical'    => 0,
		);
		$old    = time() - MONTH_IN_SECONDS - 10;
		$status = array_merge(
			$counts,
			array(
				'results'   => array(
					'old' => array(
						'status'    => 'critical',
						'timestamp' => $old,
					),
					'new' => array(
						'status'    => 'good',
						'timestamp' => time(),
					),
				),
				'timestamp' => time(),
			)
		);
		set_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT, wp_json_encode( $status ) );
		$detail = WP_Site_Health::get_site_status_detail();
		$this->assertSame( array( 'new' ), array_keys( $detail['results'] ) );
		$this->assertSame( 1, $detail['counts']['good'] );
		$this->assertSame( 0, $detail['counts']['critical'] );
		$this->assertSame( $detail['counts'], WP_Site_Health::get_site_status_counts() );

		$this->assertTrue( WP_Site_Health::update_site_status_detail( array() ) );
		$stored = json_decode( get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT ), true );
		$this->assertSame( array( 'new' ), array_keys( $stored['results'] ), 'A detail update must persist pruning, even with no new results.' );

		$status['results']['new']['timestamp'] = $old;
		$status['timestamp']                   = $old;
		set_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT, wp_json_encode( $status ) );
		$this->assertSame( array(), WP_Site_Health::get_site_status_detail()['results'] );
		$this->assertSame( $old, WP_Site_Health::get_site_status_detail()['timestamp'] );
		$this->assertSame(
			array(
				'good'        => 0,
				'recommended' => 0,
				'critical'    => 0,
			),
			WP_Site_Health::get_site_status_counts()
		);

		// A counts-only update must prune expired details without refreshing their age.
		$this->assertTrue( WP_Site_Health::set_site_status_counts( $counts ) );
		$stored = json_decode( get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT ), true );
		$this->assertSame( array(), $stored['results'] );
		$this->assertSame( $old, $stored['timestamp'] );
	}

	/**
	 * When over the limit, the least useful results are dropped first.
	 *
	 * Critical results are kept before recommended ones, and recommended before good.
	 * Within each status, newer results are kept before older ones.
	 *
	 * @ticket 65232
	 * @covers ::update_site_status_detail
	 */
	public function test_update_site_status_detail_limits_stored_results(): void {
		$cached = array();
		for ( $i = 0; $i < 500; $i++ ) {
			$cached[ "cached_$i" ] = array(
				'status'    => 0 === $i ? 'critical' : 'good',
				'timestamp' => time() - 1000 + $i,
			);
		}
		set_transient(
			WP_Site_Health::STATUS_RESULT_TRANSIENT,
			wp_json_encode(
				array(
					'results'   => $cached,
					'timestamp' => time(),
				)
			)
		);

		$this->assertTrue(
			WP_Site_Health::update_site_status_detail(
				array(
					'cached_2'  => array( 'status' => 'recommended' ),
					'submitted' => array( 'status' => 'recommended' ),
				)
			)
		);
		$results = WP_Site_Health::get_site_status_detail()['results'];
		$this->assertCount( 500, $results );
		$this->assertArrayHasKey( 'cached_0', $results, 'An old critical result must be kept.' );
		$this->assertArrayNotHasKey( 'cached_1', $results, 'The oldest good result must be dropped.' );
		$this->assertSame( 'recommended', $results['cached_2']['status'] );
		$this->assertArrayHasKey( 'submitted', $results );
		$this->assertSame(
			array(
				'good'        => 497,
				'recommended' => 2,
				'critical'    => 1,
			),
			WP_Site_Health::get_site_status_counts()
		);

		$submitted = array();
		for ( $i = 0; $i < 500; $i++ ) {
			$submitted[ "submitted_$i" ] = array( 'status' => 'good' );
		}
		$submitted['submitted_critical'] = array( 'status' => 'critical' );
		$this->assertTrue( WP_Site_Health::update_site_status_detail( $submitted ) );

		$expected = array_merge(
			array( 'submitted_critical', 'cached_0', 'cached_2', 'submitted' ),
			array_slice( array_keys( $submitted ), 0, 496 )
		);
		$this->assertSame( $expected, array_keys( WP_Site_Health::get_site_status_detail()['results'] ) );
	}

	/**
	 * An unchanged cache is a success, but a failed write must still report an error.
	 *
	 * @ticket 65232
	 * @covers ::set_site_status_counts
	 */
	public function test_cache_write_failure_returns_error(): void {
		if ( wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'This test requires that an external object cache is not in use.' );
		}

		$counts = array(
			'good'        => 1,
			'recommended' => 0,
			'critical'    => 0,
		);
		$this->assertTrue( WP_Site_Health::set_site_status_counts( $counts ) );
		$this->assertTrue( WP_Site_Health::set_site_status_counts( $counts ) );
		$before        = get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT );
		$prevent_write = static function ( $value, $old_value ) {
			return $old_value;
		};
		$filter        = 'pre_update_option__transient_' . WP_Site_Health::STATUS_RESULT_TRANSIENT;
		add_filter( $filter, $prevent_write, 10, 2 );
		$counts['good'] = 2;
		try {
			$result = WP_Site_Health::set_site_status_counts( $counts );
		} finally {
			remove_filter( $filter, $prevent_write );
		}
		$this->assertWPError( $result );
		$this->assertSame( 'set_transient_error', $result->get_error_code() );
		$this->assertSame( $before, get_transient( WP_Site_Health::STATUS_RESULT_TRANSIENT ) );
	}
}
