<?php

/**
 * Tests theme stylesheet versioning.
 *
 * @group themes
 */
class Tests_Theme_EnqueueStyles extends WP_UnitTestCase {

	/**
	 * Original theme directories.
	 *
	 * @var string[]
	 */
	private $original_theme_directories;

	/**
	 * Original stylesheet.
	 *
	 * @var string
	 */
	private $original_stylesheet;

	public function set_up() {
		global $wp_theme_directories;

		parent::set_up();

		$this->original_theme_directories = $wp_theme_directories;
		$this->original_stylesheet        = get_stylesheet();
		$wp_theme_directories             = array( WP_CONTENT_DIR . '/themes', realpath( DIR_TESTDATA . '/themedir1' ) );

		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );
	}

	public function tear_down() {
		global $wp_theme_directories;

		if ( get_stylesheet() !== $this->original_stylesheet ) {
			switch_theme( $this->original_stylesheet );
		}

		$wp_theme_directories = $this->original_theme_directories;
		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );

		parent::tear_down();
	}

	public function test_twentytwentyfive_stylesheet_uses_parent_theme_version() {
		$this->assert_theme_stylesheet_uses_parent_version(
			'twentytwentyfive',
			'twentytwentyfive_enqueue_styles',
			'twentytwentyfive-style'
		);
	}

	public function test_twentytwentytwo_stylesheet_uses_parent_theme_version() {
		$this->assert_theme_stylesheet_uses_parent_version(
			'twentytwentytwo',
			'twentytwentytwo_styles',
			'twentytwentytwo-style'
		);
	}

	/**
	 * Asserts the stylesheet uses its parent theme's version when a child theme is active.
	 *
	 * @param string $theme_slug The slug of the theme whose function is being tested.
	 * @param string $callback   The theme's stylesheet enqueue callback.
	 * @param string $handle     The enqueued stylesheet handle.
	 */
	private function assert_theme_stylesheet_uses_parent_version( $theme_slug, $callback, $handle ) {
		global $wp_filter;

		$hooks_to_restore = array();
		foreach ( array( 'after_setup_theme', 'wp_enqueue_scripts', 'init' ) as $hook_name ) {
			$hooks_to_restore[ $hook_name ] = isset( $wp_filter[ $hook_name ] ) ? clone $wp_filter[ $hook_name ] : null;
		}

		try {
			switch_theme( $theme_slug );
			require_once WP_CONTENT_DIR . '/themes/' . $theme_slug . '/functions.php';

			switch_theme( 'block-theme', 'block-theme-child' );

			$parent_version = wp_get_theme( get_template() )->get( 'Version' );
			$child_version  = wp_get_theme()->get( 'Version' );
			$this->assertNotSame( $parent_version, $child_version, 'The fixture must distinguish parent and child theme versions.' );

			wp_deregister_style( $handle );
			$callback();

			$this->assertSame( $parent_version, wp_styles()->registered[ $handle ]->ver );
		} finally {
			foreach ( $hooks_to_restore as $hook_name => $hook ) {
				if ( null === $hook ) {
					unset( $wp_filter[ $hook_name ] );
				} else {
					$wp_filter[ $hook_name ] = $hook;
				}
			}
		}
	}
}
