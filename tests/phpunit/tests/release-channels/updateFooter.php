<?php

/**
 * Tests for the release channel note in the admin footer.
 *
 * @group release-channels
 * @group upgrade
 *
 * @covers ::wp_release_channel_update_footer
 */
class Tests_Release_Channels_Update_Footer extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/update.php';
	}

	public function tear_down(): void {
		delete_site_option( 'release_channel' );
		parent::tear_down();
	}

	/**
	 * @ticket 67048
	 */
	public function test_stable_channel_leaves_footer_unchanged(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( 'Version 7.3', wp_release_channel_update_footer( 'Version 7.3' ) );
	}

	/**
	 * @ticket 67048
	 */
	public function test_empty_footer_stays_empty(): void {
		wp_set_release_channel( 'canary' );

		$this->assertSame( '', wp_release_channel_update_footer( '' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @dataProvider data_non_stable_channels
	 *
	 * @param string $channel Release channel slug.
	 * @param string $label   Expected label.
	 */
	public function test_non_stable_channel_is_shown_as_text_without_capability( string $channel, string $label ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_set_release_channel( $channel );

		$footer = wp_release_channel_update_footer( 'Version 7.3' );

		$this->assertStringStartsWith( 'Version 7.3 ', $footer );
		$this->assertStringContainsString( $label, $footer );
		$this->assertStringNotContainsString( '<a ', $footer );
	}

	/**
	 * @ticket 67048
	 *
	 * @dataProvider data_non_stable_channels
	 *
	 * @param string $channel Release channel slug.
	 * @param string $label   Expected label.
	 */
	public function test_non_stable_channel_links_to_updates_screen_with_capability( string $channel, string $label ): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}
		wp_set_current_user( $user_id );
		wp_set_release_channel( $channel );

		$footer = wp_release_channel_update_footer( 'Version 7.3' );

		$this->assertStringStartsWith( 'Version 7.3 ', $footer );
		$this->assertStringContainsString(
			'<a href="' . esc_url( network_admin_url( 'update-core.php#release-channel' ) ) . '">' . $label . '</a>',
			$footer
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function data_non_stable_channels(): array {
		return array(
			'preview' => array( 'preview', 'Preview channel' ),
			'dev'     => array( 'dev', 'Dev channel' ),
			'canary'  => array( 'canary', 'Canary channel' ),
		);
	}
}
