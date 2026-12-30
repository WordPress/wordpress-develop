<?php

/**
 * Tests for the header and footer of multisite front-end screens (Sign-up and Activation).
 *
 * @group ms-required
 * @group multisite
 *
 * @covers ::wpmu_get_header
 * @covers ::wpmu_get_footer
 * @covers ::_wpmu_use_block_theme_template_parts
 */
class Tests_Multisite_WpmuGetHeader extends WP_UnitTestCase {

	/**
	 * Original stylesheet before the test switches themes.
	 *
	 * @var string
	 */
	private $original_stylesheet;

	public function set_up() {
		parent::set_up();
		$this->original_stylesheet = get_stylesheet();
	}

	public function tear_down() {
		global $wpmu_block_theme_footer_html;
		$wpmu_block_theme_footer_html = null;

		if ( get_stylesheet() !== $this->original_stylesheet ) {
			switch_theme( $this->original_stylesheet );
		}

		parent::tear_down();
	}

	/**
	 * Renders the header, a content marker, and the footer.
	 *
	 * @param string $name Name of the header and footer files.
	 * @return string The rendered HTML.
	 */
	private function render_screen( $name = 'wp-signup' ) {
		ob_start();
		wpmu_get_header( $name );
		echo '<p id="screen-content">Content</p>';
		wpmu_get_footer( $name );
		return ob_get_clean();
	}

	public function test_block_theme_renders_template_parts_instead_of_theme_compat() {
		switch_theme( 'block-theme' );

		$html = $this->render_screen();

		$this->assertStringContainsString( '<div class="wp-site-blocks">', $html, 'The block theme wrapper should be rendered.' );
		$this->assertStringContainsString( '<p id="screen-content">Content</p>', $html, 'The screen content should be rendered.' );
		$this->assertStringNotContainsString( 'id="headerimg"', $html, 'The legacy theme compat header should not be used.' );
		$this->assertStringNotContainsString( 'binarybonsai', $html, 'The legacy theme compat footer should not be used.' );
	}

	public function test_block_theme_output_is_a_complete_document() {
		switch_theme( 'block-theme' );

		$html = $this->render_screen();

		$this->assertStringStartsWith( '<!DOCTYPE html>', ltrim( $html ), 'The output should start with a doctype.' );
		$this->assertSame( 1, substr_count( $html, '<title>' ), 'The title tag should be rendered once.' );
		$this->assertStringContainsString( 'name="viewport"', $html, 'The viewport meta tag should be rendered.' );
		$this->assertSame(
			substr_count( $html, '<div' ),
			substr_count( $html, '</div>' ),
			'The block theme wrappers should be balanced.'
		);
		$this->assertStringEndsWith( '</html>', trim( $html ), 'The output should end with the closing html tag.' );
	}

	public function test_block_theme_fires_header_and_footer_actions() {
		switch_theme( 'block-theme' );

		$header_action = new MockAction();
		$footer_action = new MockAction();
		add_action( 'get_header', array( $header_action, 'action' ) );
		add_action( 'get_footer', array( $footer_action, 'action' ) );

		$this->render_screen( 'wp-activate' );

		$this->assertSame( 1, $header_action->get_call_count(), 'The get_header action should fire once.' );
		$this->assertSame( 1, $footer_action->get_call_count(), 'The get_footer action should fire once.' );
	}

	public function test_classic_theme_loads_header_and_footer_files() {
		switch_theme( 'default' );

		$html = $this->render_screen();

		$this->assertStringContainsString( '<p id="screen-content">Content</p>', $html, 'The screen content should be rendered.' );
		$this->assertStringNotContainsString( 'wp-site-blocks', $html, 'The block theme wrapper should not be rendered.' );
	}

	public function test_use_block_theme_template_parts_is_false_for_classic_theme() {
		switch_theme( 'default' );

		$this->assertFalse( _wpmu_use_block_theme_template_parts( 'wp-signup' ) );
	}

	public function test_use_block_theme_template_parts_is_true_for_block_theme_without_header_file() {
		switch_theme( 'block-theme' );

		$this->assertTrue( _wpmu_use_block_theme_template_parts( 'wp-signup' ) );
	}
}
