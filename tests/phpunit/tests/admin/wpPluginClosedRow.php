<?php
/**
 * Tests for the notice shown for plugins that were closed on WordPress.org.
 *
 * @group admin
 * @group plugins
 *
 * @covers ::wp_get_plugin_closure
 * @covers ::wp_get_plugin_closure_reasons
 * @covers ::wp_plugin_closed_row
 */
class Tests_Admin_WpPluginClosedRow extends WP_UnitTestCase {

	/**
	 * Sets up shared fixtures.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-plugins-list-table.php';
	}

	public function set_up() {
		parent::set_up();

		// On multisite, the notice is only shown in the network admin.
		set_current_screen( is_multisite() ? 'plugins-network' : 'plugins' );
	}

	public function tear_down() {
		delete_site_transient( 'update_plugins' );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Stores closure data in the update_plugins transient.
	 *
	 * @param array $closed Closure data, keyed by plugin file.
	 */
	private function set_closed( $closed ) {
		$current         = new stdClass();
		$current->closed = array();

		foreach ( $closed as $file => $closure ) {
			$current->closed[ $file ] = (object) $closure;
		}

		set_site_transient( 'update_plugins', $current );
	}

	/**
	 * @ticket 30465
	 */
	public function test_returns_false_for_plugin_that_is_not_closed() {
		$this->set_closed( array() );

		$this->assertFalse( wp_get_plugin_closure( 'hello.php' ) );
	}

	/**
	 * A closure without a reason is still within its embargo period, and must not be shown.
	 *
	 * @ticket 30465
	 */
	public function test_returns_false_while_reason_is_not_public() {
		$this->set_closed(
			array(
				'example/example.php' => array(
					'slug'      => 'example',
					'closed_on' => '2026-12-01',
				),
			)
		);

		$this->assertFalse( wp_get_plugin_closure( 'example/example.php' ) );
	}

	/**
	 * @ticket 30465
	 */
	public function test_returns_closure_details() {
		$this->set_closed(
			array(
				'display-widgets/display-widgets.php' => array(
					'slug'          => 'display-widgets',
					'closed_on'     => '2021-01-30',
					'closed_reason' => 'security-issue',
				),
			)
		);

		$closure = wp_get_plugin_closure( 'display-widgets/display-widgets.php' );

		$this->assertIsObject( $closure );
		$this->assertSame( 'display-widgets', $closure->slug );
		$this->assertSame( 'security-issue', $closure->reason );
		$this->assertSame( '2021-01-30', $closure->closed_on );
	}

	/**
	 * @ticket 30465
	 */
	public function test_invalid_date_is_treated_as_unknown() {
		$this->set_closed(
			array(
				'hello.php' => array(
					'closed_on'     => false,
					'closed_reason' => 'unused',
				),
			)
		);

		$closure = wp_get_plugin_closure( 'hello.php' );

		$this->assertFalse( $closure->closed_on );
		$this->assertSame( 'hello', $closure->slug, 'The slug should fall back to the plugin file name.' );
	}

	/**
	 * @ticket 30465
	 */
	public function test_reason_codes_match_the_plugin_directory() {
		$this->assertSame(
			array(
				'security-issue',
				'author-request',
				'guideline-violation',
				'licensing-trademark-violation',
				'merged-into-core',
				'unused',
				'unknown',
			),
			array_keys( wp_get_plugin_closure_reasons() )
		);
	}

	/**
	 * @ticket 30465
	 */
	public function test_row_shows_date_reason_and_link() {
		$this->set_closed(
			array(
				'display-widgets/display-widgets.php' => array(
					'slug'          => 'display-widgets',
					'closed_on'     => '2021-01-30',
					'closed_reason' => 'security-issue',
				),
			)
		);

		$output = get_echo(
			'wp_plugin_closed_row',
			array(
				'display-widgets/display-widgets.php',
				array( 'Name' => 'Display Widgets' ),
			)
		);

		$this->assertStringContainsString( 'id="display-widgets-closed"', $output );
		$this->assertStringContainsString( 'data-plugin="display-widgets/display-widgets.php"', $output );
		$this->assertStringContainsString( 'class="closed-message notice inline notice-warning notice-alt"', $output );
		$this->assertStringContainsString(
			'Display Widgets has been closed as of ' . date_i18n( get_option( 'date_format' ), strtotime( '2021-01-30' ) ) . ' and is no longer available for new installs.',
			$output
		);
		$this->assertStringContainsString( 'Reason: Security Issue.', $output );
		$this->assertStringContainsString( 'href="https://developer.wordpress.org/plugins/wordpress-org/alerts-and-warnings/"', $output );
	}

	/**
	 * @ticket 30465
	 */
	public function test_row_without_date_and_with_unrecognized_reason() {
		$this->set_closed(
			array(
				'hello.php' => array(
					'closed_reason' => 'some-new-reason',
				),
			)
		);

		$output = get_echo( 'wp_plugin_closed_row', array( 'hello.php', array( 'Name' => 'Hello Dolly' ) ) );

		$this->assertStringContainsString( 'Hello Dolly has been closed and is no longer available for new installs.', $output );
		$this->assertStringNotContainsString( 'Reason:', $output, 'An unrecognized reason code should not be shown.' );
		$this->assertStringNotContainsString( 'some-new-reason', $output );
	}

	/**
	 * @ticket 30465
	 */
	public function test_row_is_not_shown_while_reason_is_not_public() {
		$this->set_closed(
			array(
				'hello.php' => array(
					'closed_on' => '2026-12-01',
				),
			)
		);

		$this->assertFalse( wp_plugin_closed_row( 'hello.php', array( 'Name' => 'Hello Dolly' ) ) );
	}

	/**
	 * @ticket 30465
	 */
	public function test_row_escapes_plugin_name_and_slug() {
		$this->set_closed(
			array(
				'evil/evil.php' => array(
					'slug'          => '"><script>alert(1)</script>',
					'closed_reason' => 'unused',
				),
			)
		);

		$output = get_echo(
			'wp_plugin_closed_row',
			array( 'evil/evil.php', array( 'Name' => '<script>alert(2)</script>Evil' ) )
		);

		$this->assertStringNotContainsString( '<script>', $output );
	}

	/**
	 * Stores a closure reported by a third-party update server.
	 */
	private function set_third_party_closure() {
		$this->set_closed(
			array(
				'shop/shop.php' => array(
					'id'            => 'https://example.com/shop',
					'slug'          => 'shop',
					'closed_on'     => '2026-11-01',
					'closed_reason' => 'shop-discontinued',
				),
			)
		);
	}

	/**
	 * @ticket 30465
	 */
	public function test_closure_source() {
		$this->set_closed(
			array(
				'display-widgets/display-widgets.php' => array(
					'id'            => 'w.org/plugins/display-widgets',
					'closed_reason' => 'security-issue',
				),
				'shop/shop.php'                       => array(
					'id'            => 'https://example.com/shop',
					'closed_reason' => 'unused',
				),
			)
		);

		$this->assertTrue( wp_get_plugin_closure( 'display-widgets/display-widgets.php' )->is_wporg );
		$this->assertFalse( wp_get_plugin_closure( 'shop/shop.php' )->is_wporg );
	}

	/**
	 * @ticket 30465
	 */
	public function test_third_party_row_has_no_wporg_link_and_hides_unknown_reason() {
		$this->set_third_party_closure();

		$output = get_echo( 'wp_plugin_closed_row', array( 'shop/shop.php', array( 'Name' => 'Shop' ) ) );

		$this->assertStringContainsString( 'Shop has been closed as of', $output );
		$this->assertStringNotContainsString( 'alerts-and-warnings', $output, 'The WordPress.org documentation does not apply.' );
		$this->assertStringNotContainsString( 'Reason:', $output );
	}

	/**
	 * @ticket 30465
	 */
	public function test_plugin_closure_reasons_filter_adds_escaped_label() {
		$this->set_third_party_closure();

		add_filter(
			'plugin_closure_reasons',
			static function ( $reasons ) {
				$reasons['shop-discontinued'] = 'Discontinued <b>';
				return $reasons;
			}
		);

		$output = get_echo( 'wp_plugin_closed_row', array( 'shop/shop.php', array( 'Name' => 'Shop' ) ) );

		$this->assertStringContainsString( 'Reason: Discontinued &lt;b&gt;.', $output );
	}

	/**
	 * @ticket 30465
	 */
	public function test_in_plugin_closed_message_action() {
		$this->set_third_party_closure();

		$action = new MockAction();
		add_action( 'in_plugin_closed_message-shop/shop.php', array( $action, 'action' ), 10, 2 );

		$output = get_echo( 'wp_plugin_closed_row', array( 'shop/shop.php', array( 'Name' => 'Shop' ) ) );

		$this->assertSame( 1, $action->get_call_count() );
		$this->assertSame( 'shop', $action->get_args()[0][1]->slug, 'The closure data should be passed.' );
		$this->assertStringEndsWith( '</p></div></td></tr>', $output );
	}

	/**
	 * @ticket 30465
	 *
	 * @group ms-required
	 */
	public function test_row_is_not_shown_on_a_site_plugins_screen_in_multisite() {
		$this->set_closed(
			array(
				'hello.php' => array(
					'closed_on'     => '2020-04-15',
					'closed_reason' => 'unused',
				),
			)
		);

		set_current_screen( 'plugins' );

		$this->assertSame( '', get_echo( 'wp_plugin_closed_row', array( 'hello.php', array( 'Name' => 'Hello Dolly' ) ) ) );
	}
}
