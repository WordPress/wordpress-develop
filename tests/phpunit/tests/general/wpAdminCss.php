<?php

/**
 * Tests for the `wp_admin_css()` function.
 *
 * @group general
 * @group template
 *
 * @covers ::wp_admin_css
 */
class Tests_General_WpAdminCss extends WP_UnitTestCase {

	private ?WP_Styles $original_wp_styles = null;

	/**
	 * @global WP_Styles|null $wp_styles
	 */
	public function set_up() {
		parent::set_up();

		global $wp_styles;
		$this->original_wp_styles = $wp_styles ?? null;
		$wp_styles                = null;
	}

	/**
	 * @global WP_Styles|null $wp_styles
	 */
	public function tear_down() {
		global $wp_styles;
		$wp_styles = $this->original_wp_styles;

		parent::tear_down();
	}

	/**
	 * Tests that an unregistered file echoes a stylesheet link.
	 *
	 * @ticket 66831
	 */
	public function test_wp_admin_css_echoes_link_for_unregistered_file() {
		$file = 'unregistered-admin-css-66831';

		$expected = sprintf(
			"<link rel='stylesheet' href='%s' />\n",
			esc_url( wp_admin_css_uri( $file ) )
		);

		$this->assertEqualHTML( $expected, get_echo( 'wp_admin_css', array( $file ) ) );
		$this->assertFalse( wp_style_is( $file, 'enqueued' ) );
	}

	/**
	 * Tests that force_echo prints a registered handle immediately.
	 *
	 * @ticket 66831
	 */
	public function test_wp_admin_css_force_echo_prints_registered_handle() {
		$handle = 'force-echo-admin-css-66831';
		$src    = '/force-echo-admin-css-66831.css';
		wp_register_style( $handle, $src );

		$output = get_echo( 'wp_admin_css', array( $handle, true ) );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( array( 'tag_name' => 'LINK' ) ) );
		$this->assertStringContainsString( $src, (string) $processor->get_attribute( 'href' ) );
		$this->assertTrue( wp_style_is( $handle, 'done' ) );
	}

	/**
	 * Tests that a registered handle is printed immediately once the style queue has printed.
	 *
	 * @ticket 66831
	 */
	public function test_wp_admin_css_prints_registered_handle_after_styles_printed() {
		$handle = 'late-admin-css-66831';
		$src    = '/late-admin-css-66831.css';
		wp_register_style( $handle, $src );

		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		do_action( 'wp_print_styles' );

		$output = get_echo( 'wp_admin_css', array( $handle ) );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( array( 'tag_name' => 'LINK' ) ), 'The style link should be printed immediately.' );
		$this->assertStringContainsString( $src, (string) $processor->get_attribute( 'href' ), 'The style href should contain the registered stylesheet.' );
		$this->assertTrue( wp_style_is( $handle, 'done' ), 'The style should be marked as done.' );
	}

	/**
	 * Tests that a css/ prefix is stripped and the registered handle is enqueued.
	 *
	 * @ticket 66831
	 */
	public function test_wp_admin_css_strips_css_prefix_for_registered_handle() {
		$handle = 'prefixed-admin-css-66831';
		wp_register_style( $handle, '/prefixed-admin-css-66831.css' );

		$this->assertSame( '', get_echo( 'wp_admin_css', array( 'css/' . $handle ) ) );
		$this->assertTrue( wp_style_is( $handle, 'enqueued' ) );
	}
}
