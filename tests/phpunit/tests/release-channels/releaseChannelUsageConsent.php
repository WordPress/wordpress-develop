<?php
/**
 * Tests for recording consent to usage data on release channels.
 *
 * @group release-channels
 */
class Tests_Release_Channels_Release_Channel_Usage_Consent extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/release-channels.php';
	}

	public function set_up(): void {
		parent::set_up();

		// Keep channel switches from installing plugins.
		add_filter( 'wp_release_channel_plugins', '__return_empty_array' );
	}

	public function tear_down(): void {
		delete_site_option( 'release_channel' );
		delete_site_option( 'release_channel_usage_consent' );
		parent::tear_down();
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_has_release_channel_usage_consent
	 */
	public function test_no_consent_by_default(): void {
		update_site_option( 'release_channel', 'canary' );

		$this->assertFalse( wp_has_release_channel_usage_consent() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_has_release_channel_usage_consent
	 */
	public function test_no_consent_on_stable_even_if_stored(): void {
		update_site_option( 'release_channel_usage_consent', time() );

		$this->assertFalse( wp_has_release_channel_usage_consent() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel_usage_consent
	 * @covers ::wp_has_release_channel_usage_consent
	 */
	public function test_consent_after_opting_in_on_a_non_stable_channel(): void {
		update_site_option( 'release_channel', 'dev' );

		$this->assertTrue( wp_set_release_channel_usage_consent( true ) );
		$this->assertTrue( wp_has_release_channel_usage_consent() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel_usage_consent
	 */
	public function test_consent_cannot_be_given_on_stable(): void {
		$this->assertFalse( wp_set_release_channel_usage_consent( true ) );
		$this->assertFalse( get_site_option( 'release_channel_usage_consent' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel_usage_consent
	 */
	public function test_consent_can_be_withdrawn(): void {
		update_site_option( 'release_channel', 'canary' );
		wp_set_release_channel_usage_consent( true );

		$this->assertTrue( wp_set_release_channel_usage_consent( false ) );
		$this->assertFalse( wp_has_release_channel_usage_consent() );
		$this->assertFalse( get_site_option( 'release_channel_usage_consent' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_has_release_channel_usage_consent
	 *
	 * @dataProvider data_filter_can_only_turn_consent_off
	 *
	 * @param bool $stored   Whether consent is stored.
	 * @param bool $filtered Value the filter returns.
	 * @param bool $expected Expected consent.
	 */
	public function test_filter_can_only_turn_consent_off( bool $stored, bool $filtered, bool $expected ): void {
		update_site_option( 'release_channel', 'canary' );
		wp_set_release_channel_usage_consent( $stored );

		add_filter(
			'release_channel_usage_consent',
			static function () use ( $filtered ): bool {
				return $filtered;
			}
		);

		$this->assertSame( $expected, wp_has_release_channel_usage_consent() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{bool, bool, bool}>
	 */
	public function data_filter_can_only_turn_consent_off(): array {
		return array(
			'opted in, filter keeps it'       => array( true, true, true ),
			'opted in, host turns it off'     => array( true, false, false ),
			'not opted in, filter returns on' => array( false, true, false ),
		);
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_has_release_channel_usage_consent
	 */
	public function test_filter_cannot_give_consent_on_stable(): void {
		add_filter( 'release_channel_usage_consent', '__return_true' );

		$this->assertFalse( wp_has_release_channel_usage_consent() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel
	 */
	public function test_consent_is_cleared_on_switch_to_stable(): void {
		update_site_option( 'release_channel', 'canary' );
		wp_set_release_channel_usage_consent( true );

		wp_set_release_channel( 'stable' );

		$this->assertFalse( get_site_option( 'release_channel_usage_consent' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel
	 */
	public function test_consent_is_kept_between_non_stable_channels(): void {
		update_site_option( 'release_channel', 'canary' );
		wp_set_release_channel_usage_consent( true );

		wp_set_release_channel( 'dev' );

		$this->assertTrue( wp_has_release_channel_usage_consent() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_save_release_channel_usage_consent_from_request
	 */
	public function test_switch_handler_saves_consent_when_checked(): void {
		wp_switch_release_channel( 'preview' );

		$this->assertTrue( wp_save_release_channel_usage_consent_from_request( array( 'release_channel_usage_consent' => '1' ) ) );
		$this->assertTrue( wp_has_release_channel_usage_consent() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_save_release_channel_usage_consent_from_request
	 */
	public function test_switch_handler_does_not_save_consent_when_unchecked(): void {
		wp_switch_release_channel( 'preview' );

		$this->assertFalse( wp_save_release_channel_usage_consent_from_request( array() ) );
		$this->assertFalse( get_site_option( 'release_channel_usage_consent' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_save_release_channel_usage_consent_from_request
	 */
	public function test_switch_handler_withdraws_consent_when_unchecked(): void {
		update_site_option( 'release_channel', 'canary' );
		wp_set_release_channel_usage_consent( true );

		$this->assertFalse( wp_save_release_channel_usage_consent_from_request( array() ) );
		$this->assertFalse( wp_has_release_channel_usage_consent() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_save_release_channel_usage_consent_from_request
	 */
	public function test_switch_handler_does_not_save_consent_on_stable(): void {
		$this->assertFalse( wp_save_release_channel_usage_consent_from_request( array( 'release_channel_usage_consent' => '1' ) ) );
		$this->assertFalse( get_site_option( 'release_channel_usage_consent' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_is_release_channel_usage_consent_disabled
	 */
	public function test_consent_is_not_disabled_by_default(): void {
		$this->assertFalse( wp_is_release_channel_usage_consent_disabled() );
	}
}
