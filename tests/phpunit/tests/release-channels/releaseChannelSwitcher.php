<?php
/**
 * Tests for switching release channels from the admin.
 *
 * @group release-channels
 */
class Tests_Release_Channels_Release_Channel_Switcher extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/release-channels.php';
	}

	public function set_up(): void {
		parent::set_up();

		// One plugin that is installed in the test suite and one that is not.
		add_filter(
			'wp_release_channel_plugins',
			static function (): array {
				return array(
					'hello-dolly'           => 'preview',
					'rc-test-not-installed' => 'canary',
				);
			}
		);
	}

	public function tear_down(): void {
		delete_site_option( 'release_channel' );
		parent::tear_down();
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel_details
	 */
	public function test_details_cover_every_channel_in_order(): void {
		$this->assertSame( wp_get_release_channels(), array_keys( wp_get_release_channel_details() ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel_switch_plan
	 */
	public function test_plan_for_the_current_channel_does_nothing(): void {
		$plan = wp_get_release_channel_switch_plan( 'stable' );

		$this->assertSame( 'same', $plan['direction'] );
		$this->assertSame( array(), $plan['install'] );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel_switch_plan
	 */
	public function test_plan_for_an_unknown_channel_does_nothing(): void {
		$this->assertSame( 'same', wp_get_release_channel_switch_plan( 'nightly' )['direction'] );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel_switch_plan
	 */
	public function test_plan_for_a_less_stable_channel_lists_plugins(): void {
		$plan = wp_get_release_channel_switch_plan( 'canary' );

		$this->assertSame( 'less-stable', $plan['direction'] );
		$this->assertSame( array( 'rc-test-not-installed' ), $plan['install'] );
		$this->assertSame( array( 'hello-dolly' ), $plan['installed'] );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel_switch_plan
	 */
	public function test_plan_only_lists_plugins_for_the_target_channel(): void {
		$plan = wp_get_release_channel_switch_plan( 'preview' );

		$this->assertSame( array(), $plan['install'] );
		$this->assertSame( array( 'hello-dolly' ), $plan['installed'] );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel_switch_plan
	 */
	public function test_plan_for_a_more_stable_channel_installs_nothing(): void {
		update_site_option( 'release_channel', 'canary' );

		$plan = wp_get_release_channel_switch_plan( 'dev' );

		$this->assertSame( 'more-stable', $plan['direction'] );
		$this->assertSame( array(), $plan['install'] );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_switch_release_channel
	 */
	public function test_switch_rejects_an_unknown_channel(): void {
		$result = wp_switch_release_channel( 'nightly' );

		$this->assertWPError( $result );
		$this->assertSame( 'release_channel_invalid', $result->get_error_code() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_switch_release_channel
	 */
	public function test_switch_respects_a_locked_channel(): void {
		add_filter( 'wp_release_channel_locked', '__return_true' );

		$result = wp_switch_release_channel( 'canary' );

		$this->assertWPError( $result );
		$this->assertSame( 'release_channel_locked', $result->get_error_code() );
		$this->assertSame( 'stable', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_switch_release_channel
	 */
	public function test_switch_to_a_more_stable_channel_installs_nothing(): void {
		update_site_option( 'release_channel', 'canary' );
		$this->grant_install_capabilities();

		$this->assertSame( array(), wp_switch_release_channel( 'stable' ) );
		$this->assertSame( 'stable', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_switch_release_channel
	 */
	public function test_switch_without_install_capabilities_only_changes_the_channel(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( array(), wp_switch_release_channel( 'canary' ) );
		$this->assertSame( 'canary', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_switch_release_channel
	 */
	public function test_switch_skips_plugins_the_user_unchecked(): void {
		$this->grant_install_capabilities();
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				++$requests;
				return new WP_Error( 'blocked', 'No requests in tests.' );
			}
		);

		$this->assertSame( array(), wp_switch_release_channel( 'canary', array( 'rc-test-not-installed' ) ) );
		$this->assertSame( 'canary', wp_get_release_channel() );
		$this->assertSame( 0, $requests );
	}

	/**
	 * Logs in a user who can install and activate plugins.
	 */
	private function grant_install_capabilities(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}
		wp_set_current_user( $user_id );
	}
}
