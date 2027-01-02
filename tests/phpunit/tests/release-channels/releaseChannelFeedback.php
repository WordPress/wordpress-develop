<?php
/**
 * Tests for bug reporting on non-stable release channels.
 *
 * @group release-channels
 *
 * @covers ::wp_maybe_load_release_channel_feedback
 */
class Tests_Release_Channels_Release_Channel_Feedback extends WP_UnitTestCase {

	public function tear_down(): void {
		delete_site_option( 'release_channel' );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Puts the site on a channel and loads the reporter for it.
	 *
	 * @param string $channel Release channel slug.
	 */
	private function load_for_channel( string $channel ): void {
		update_site_option( 'release_channel', $channel );
		remove_action( 'admin_bar_menu', 'wp_release_channel_feedback_admin_bar_menu', 100 );
		remove_filter( 'debug_information', 'wp_release_channel_feedback_debug_information' );
		wp_maybe_load_release_channel_feedback();
	}

	/**
	 * Returns the admin bar after the reporter has added its nodes.
	 */
	private function get_admin_bar(): WP_Admin_Bar {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$wp_admin_bar = new WP_Admin_Bar();
		$wp_admin_bar->add_group( array( 'id' => 'top-secondary' ) );
		wp_release_channel_feedback_admin_bar_menu( $wp_admin_bar );
		return $wp_admin_bar;
	}

	/**
	 * Makes the current screen a block editor screen.
	 */
	private function use_block_editor_screen(): void {
		set_current_screen( 'post' );
		$screen = get_current_screen();
		$this->assertInstanceOf( WP_Screen::class, $screen );
		$screen->is_block_editor( true );
	}

	/**
	 * Returns the test site's host name.
	 */
	private function get_site_host(): string {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$this->assertIsString( $host );
		return $host;
	}

	/**
	 * Returns the decoded query args of a report URL.
	 *
	 * @param string $url Report URL.
	 * @return array<int|string, mixed> Query args.
	 */
	private function get_query_args( string $url ): array {
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		$this->assertIsString( $query );
		parse_str( $query, $args );
		return $args;
	}

	/**
	 * @ticket 67048
	 */
	public function test_is_not_hooked_on_stable(): void {
		$this->load_for_channel( 'stable' );

		$this->assertFalse( has_action( 'admin_bar_menu', 'wp_release_channel_feedback_admin_bar_menu' ) );
		$this->assertFalse( has_filter( 'debug_information', 'wp_release_channel_feedback_debug_information' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @dataProvider data_non_stable_channels
	 *
	 * @param string $channel Release channel slug.
	 */
	public function test_is_hooked_on_non_stable_channels( string $channel ): void {
		$this->load_for_channel( $channel );

		$this->assertSame( 100, has_action( 'admin_bar_menu', 'wp_release_channel_feedback_admin_bar_menu' ) );
		$this->assertSame( 10, has_filter( 'debug_information', 'wp_release_channel_feedback_debug_information' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public function data_non_stable_channels(): array {
		return array(
			'preview' => array( 'preview' ),
			'dev'     => array( 'dev' ),
			'canary'  => array( 'canary' ),
		);
	}

	/**
	 * @ticket 67048
	 */
	public function test_admin_bar_has_a_report_menu_for_admins(): void {
		$this->load_for_channel( 'canary' );
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			// Site Health is limited to super admins on multisite.
			grant_super_admin( $admin_id );
		}
		wp_set_current_user( $admin_id );

		$wp_admin_bar = $this->get_admin_bar();

		$this->assertNotNull( $wp_admin_bar->get_node( 'release-channel-feedback' ) );
		$this->assertNotNull( $wp_admin_bar->get_node( 'release-channel-feedback-core' ) );
		$this->assertNotNull( $wp_admin_bar->get_node( 'release-channel-feedback-gutenberg' ) );
		$this->assertNotNull( $wp_admin_bar->get_node( 'release-channel-feedback-prompt' ) );
	}

	/**
	 * @ticket 67048
	 */
	public function test_admin_bar_has_no_report_menu_for_subscribers(): void {
		$this->load_for_channel( 'canary' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertNull( $this->get_admin_bar()->get_node( 'release-channel-feedback' ) );
	}

	/**
	 * @ticket 67048
	 */
	public function test_block_editor_reports_go_to_gutenberg(): void {
		$this->load_for_channel( 'canary' );
		$this->use_block_editor_screen();

		$this->assertSame( 'gutenberg', wp_get_release_channel_feedback_tracker() );
	}

	/**
	 * @ticket 67048
	 */
	public function test_other_admin_reports_go_to_core(): void {
		$this->load_for_channel( 'canary' );
		set_current_screen( 'options-general' );

		$this->assertSame( 'core', wp_get_release_channel_feedback_tracker() );
	}

	/**
	 * @ticket 67048
	 */
	public function test_trac_report_is_prefilled(): void {
		$this->load_for_channel( 'dev' );

		$url  = wp_get_release_channel_feedback_url( 'core' );
		$args = $this->get_query_args( $url );

		$this->assertStringStartsWith( 'https://core.trac.wordpress.org/newticket?', $url );
		$this->assertSame( 'dev', $args['keywords'] );
		$this->assertSame( 'trunk', $args['version'] );
		$this->assertIsString( $args['description'] );
		$this->assertStringContainsString( '== Steps to reproduce ==', $args['description'] );
		$this->assertStringContainsString( '* Release channel: dev', $args['description'] );
		$this->assertStringContainsString( '* WordPress: ' . wp_get_wp_version(), $args['description'] );
	}

	/**
	 * @ticket 67048
	 */
	public function test_github_report_is_prefilled(): void {
		$this->load_for_channel( 'canary' );

		$url  = wp_get_release_channel_feedback_url( 'gutenberg' );
		$args = $this->get_query_args( $url );

		$this->assertStringStartsWith( 'https://github.com/WordPress/gutenberg/issues/new?', $url );
		$this->assertSame( '[Type] Bug', $args['labels'] );
		$this->assertIsString( $args['body'] );
		$this->assertStringContainsString( '### Step-by-step reproduction instructions', $args['body'] );
		$this->assertStringContainsString( '* Release channel: canary', $args['body'] );
	}

	/**
	 * @ticket 67048
	 */
	public function test_report_leaves_out_the_site_url(): void {
		$this->load_for_channel( 'canary' );

		$this->assertStringNotContainsString( rawurlencode( home_url() ), wp_get_release_channel_feedback_url( 'core' ) );
		$this->assertStringNotContainsString( $this->get_site_host(), wp_get_release_channel_feedback_url( 'gutenberg' ) );
	}

	/**
	 * @ticket 67048
	 */
	public function test_site_health_shows_the_channel(): void {
		$this->load_for_channel( 'preview' );

		$info = wp_release_channel_feedback_debug_information( array() );

		$this->assertArrayHasKey( 'wp-release-channel', $info );
		$this->assertIsArray( $info['wp-release-channel'] );
		$this->assertIsArray( $info['wp-release-channel']['fields'] );
		$this->assertIsArray( $info['wp-release-channel']['fields']['channel'] );
		$this->assertSame( 'preview', $info['wp-release-channel']['fields']['channel']['value'] );
	}

	/**
	 * @ticket 67048
	 */
	public function test_ai_prompt_names_both_trackers_and_the_environment(): void {
		$this->load_for_channel( 'canary' );
		$this->use_block_editor_screen();

		$prompt = wp_get_release_channel_feedback_prompt();

		$this->assertStringContainsString( 'https://core.trac.wordpress.org/newticket', $prompt );
		$this->assertStringContainsString( 'https://github.com/WordPress/gutenberg/issues/new', $prompt );
		$this->assertStringContainsString( 'probably belongs in Gutenberg', $prompt );
		$this->assertStringContainsString( '- Release channel: canary', $prompt );
		$this->assertStringNotContainsString( $this->get_site_host(), $prompt );
	}

	/**
	 * @ticket 67048
	 */
	public function test_ai_prompt_script_carries_the_prompt(): void {
		$this->load_for_channel( 'dev' );

		$script = wp_get_release_channel_feedback_script();

		$this->assertStringContainsString( '#wp-admin-bar-release-channel-feedback-prompt a', $script );
		$this->assertStringContainsString( 'release channel and ran into a problem', $script );
		$this->assertStringNotContainsString( '</script', $script );
	}

	/**
	 * Escaping an admin bar link strips encoded line breaks, so the script
	 * swaps in the full report URL when the link is opened.
	 *
	 * @ticket 67048
	 */
	public function test_report_script_keeps_line_breaks(): void {
		$this->load_for_channel( 'canary' );

		$script = wp_get_release_channel_feedback_script();

		$this->assertStringContainsString( 'newticket?description=%3D%3D%20Steps%20to%20reproduce%20%3D%3D%0A1.', $script );
		$this->assertStringContainsString( 'issues/new?labels=', $script );
		$this->assertStringContainsString( '"release-channel-feedback-core"', $script );
		$this->assertStringContainsString( '"release-channel-feedback-gutenberg"', $script );
		$this->assertStringContainsString( '"release-channel-feedback"', $script );
	}
}
