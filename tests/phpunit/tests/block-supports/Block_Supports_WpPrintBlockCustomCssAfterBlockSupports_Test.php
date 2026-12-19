<?php

/**
 * @group block-supports
 *
 * @covers ::wp_print_block_custom_css_after_block_supports
 */
class Block_Supports_WpPrintBlockCustomCssAfterBlockSupports_Test extends WP_UnitTestCase {
	/**
	 * Theme root directory.
	 *
	 * @var string|null
	 */
	private $theme_root;

	/**
	 * Original theme directory.
	 *
	 * @var string[]|null
	 */
	private $orig_theme_dir;

	public function set_up() {
		parent::set_up();
		$this->theme_root     = realpath( DIR_TESTDATA . '/themedir1' );
		$this->orig_theme_dir = $GLOBALS['wp_theme_directories'];

		// /themes is necessary as theme.php functions assume /themes is the root if there is only one root.
		$GLOBALS['wp_theme_directories'] = array( WP_CONTENT_DIR . '/themes', $this->theme_root );

		add_filter( 'theme_root', array( $this, 'filter_set_theme_root' ) );
		add_filter( 'stylesheet_root', array( $this, 'filter_set_theme_root' ) );
		add_filter( 'template_root', array( $this, 'filter_set_theme_root' ) );

		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );

		global $wp_styles;
		$wp_styles = null;
	}

	public function tear_down() {
		$GLOBALS['wp_theme_directories'] = $this->orig_theme_dir;
		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );

		global $wp_styles;
		$wp_styles = null;

		// Rendering blocks with layout adds rules to the static Style Engine store.
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();

		parent::tear_down();
	}

	public function filter_set_theme_root() {
		return $this->theme_root;
	}

	/**
	 * Tests that block custom CSS is printed after the block supports styles,
	 * so it can override layout styles of the same specificity.
	 *
	 * @ticket 66846
	 *
	 * @dataProvider data_themes
	 *
	 * @param string $theme Theme to switch to.
	 */
	public function test_custom_css_is_printed_after_block_supports_styles( $theme ) {
		$printed_styles = $this->render_grid_group_with_custom_css_and_print_styles( $theme );

		$custom_css_position     = strpos( $printed_styles, 'wp-block-custom-css-inline-css' );
		$block_supports_position = strpos( $printed_styles, 'core-block-supports-inline-css' );

		$this->assertNotFalse( $custom_css_position, 'The block custom CSS should be printed.' );
		$this->assertNotFalse( $block_supports_position, 'The block supports styles should be printed.' );
		$this->assertGreaterThan(
			$block_supports_position,
			$custom_css_position,
			'The block custom CSS should be printed after the block supports styles.'
		);
	}

	/**
	 * Tests that block custom CSS can still be dequeued at the default
	 * `wp_enqueue_scripts` priority.
	 *
	 * @ticket 66846
	 *
	 * @covers ::wp_enqueue_block_custom_css
	 *
	 * @dataProvider data_themes
	 *
	 * @param string $theme Theme to switch to.
	 */
	public function test_custom_css_can_be_dequeued_at_default_priority( $theme ) {
		$dequeue = static function () {
			wp_dequeue_style( 'wp-block-custom-css' );
		};
		add_action( 'wp_enqueue_scripts', $dequeue );

		$printed_styles = $this->render_grid_group_with_custom_css_and_print_styles( $theme );

		remove_action( 'wp_enqueue_scripts', $dequeue );

		$this->assertStringContainsString( 'core-block-supports-inline-css', $printed_styles, 'The block supports styles should be printed.' );
		$this->assertStringNotContainsString( 'wp-block-custom-css-inline-css', $printed_styles, 'The dequeued block custom CSS should not be printed.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_themes() {
		return array(
			'block theme'   => array( 'block-theme' ),
			'classic theme' => array( 'default' ),
		);
	}

	/**
	 * Renders a grid Group block with custom CSS the way the theme would, and
	 * returns the styles printed for it.
	 *
	 * @param string $theme Theme to switch to.
	 * @return string The printed styles.
	 */
	private function render_grid_group_with_custom_css_and_print_styles( $theme ) {
		switch_theme( $theme );

		$block_content = '<!-- wp:group {"style":{"css":"grid-template-columns: 60% 40%;"},"layout":{"type":"grid","columnCount":2}} --><div class="wp-block-group"></div><!-- /wp:group -->';

		if ( wp_is_block_theme() ) {
			// Block themes render the blocks before the styles are enqueued.
			do_blocks( $block_content );
			do_action( 'wp_enqueue_scripts' );
			return get_echo( 'wp_print_styles' );
		}

		// Classic themes render the blocks after the styles are enqueued.
		do_action( 'wp_enqueue_scripts' );
		do_blocks( $block_content );
		return get_echo( 'do_action', array( 'wp_footer' ) );
	}
}
