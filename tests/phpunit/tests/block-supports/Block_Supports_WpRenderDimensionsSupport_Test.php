<?php
/**
 * @group block-supports
 *
 * @covers ::wp_render_dimensions_support
 */
class Block_Supports_WpRenderDimensionsSupport_Test extends WP_UnitTestCase {
	/**
	 * @var string|null
	 */
	private $test_block_name;

	/**
	 * Theme root directory.
	 *
	 * @var string
	 */
	private $theme_root;

	/**
	 * Original theme directory.
	 *
	 * @var string
	 */
	private $orig_theme_dir;

	/**
	 * Original stylesheet.
	 *
	 * @ticket 65893
	 *
	 * @var string
	 */
	private $original_stylesheet;

	public function set_up() {
		parent::set_up();
		$this->test_block_name     = null;
		$this->original_stylesheet = get_stylesheet();
		$this->theme_root          = realpath( DIR_TESTDATA . '/themedir1' );
		$this->orig_theme_dir      = $GLOBALS['wp_theme_directories'];

		// /themes is necessary as theme.php functions assume /themes is the root if there is only one root.
		$GLOBALS['wp_theme_directories'] = array( WP_CONTENT_DIR . '/themes', $this->theme_root );

		add_filter( 'theme_root', array( $this, 'filter_set_theme_root' ) );
		add_filter( 'stylesheet_root', array( $this, 'filter_set_theme_root' ) );
		add_filter( 'template_root', array( $this, 'filter_set_theme_root' ) );

		// Clear caches.
		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );
	}

	public function tear_down() {
		$GLOBALS['wp_theme_directories'] = $this->orig_theme_dir;

		// Clear up the filters to modify the theme root.
		remove_filter( 'theme_root', array( $this, 'filter_set_theme_root' ) );
		remove_filter( 'stylesheet_root', array( $this, 'filter_set_theme_root' ) );
		remove_filter( 'template_root', array( $this, 'filter_set_theme_root' ) );

		wp_clean_themes_cache();
		unset( $GLOBALS['wp_themes'] );

		if ( get_stylesheet() !== $this->original_stylesheet ) {
			switch_theme( $this->original_stylesheet );
		}

		unregister_block_type( $this->test_block_name );
		$this->test_block_name = null;
		parent::tear_down();
	}

	public function filter_set_theme_root() {
		return $this->theme_root;
	}

	/**
	 * Tests that dimensions block support works as expected.
	 *
	 * @ticket 60365
	 *
	 * @covers ::wp_render_dimensions_support
	 *
	 * @dataProvider data_dimensions_block_support
	 *
	 * @param string $theme_name          The theme to switch to.
	 * @param string $block_name          The test block name to register.
	 * @param mixed  $dimensions_settings The dimensions block support settings.
	 * @param mixed  $dimensions_style    The dimensions styles within the block attributes.
	 * @param string $expected_wrapper    Expected markup for the block wrapper.
	 * @param string $wrapper             Existing markup for the block wrapper.
	 */
	public function test_dimensions_block_support( $theme_name, $block_name, $dimensions_settings, $dimensions_style, $expected_wrapper, $wrapper ) {
		switch_theme( $theme_name );
		$this->test_block_name = $block_name;

		register_block_type(
			$this->test_block_name,
			array(
				'api_version' => 2,
				'attributes'  => array(
					'style' => array(
						'type' => 'object',
					),
				),
				'supports'    => array(
					'dimensions' => $dimensions_settings,
				),
			)
		);

		$block = array(
			'blockName' => $block_name,
			'attrs'     => array(
				'style' => array(
					'dimensions' => $dimensions_style,
				),
			),
		);

		$actual = wp_render_dimensions_support( $wrapper, $block );

		$this->assertSame(
			$expected_wrapper,
			$actual,
			'Dimensions block wrapper markup should be correct'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_dimensions_block_support() {
		return array(
			'aspect ratio style is applied, with min-height and height unset' => array(
				'theme_name'          => 'block-theme-child-with-fluid-typography',
				'block_name'          => 'test/dimensions-rules-are-output',
				'dimensions_settings' => array(
					'aspectRatio' => true,
				),
				'dimensions_style'    => array(
					'aspectRatio' => '16/9',
				),
				'expected_wrapper'    => '<div class="has-aspect-ratio" style="aspect-ratio:16/9;height:unset;min-height:unset;">Content</div>',
				'wrapper'             => '<div>Content</div>',
			),
			'dimensions style is appended if a style attribute already exists' => array(
				'theme_name'          => 'block-theme-child-with-fluid-typography',
				'block_name'          => 'test/dimensions-rules-are-output',
				'dimensions_settings' => array(
					'aspectRatio' => true,
				),
				'dimensions_style'    => array(
					'aspectRatio' => '16/9',
				),
				'expected_wrapper'    => '<div class="wp-block-test has-aspect-ratio" style="color:red;aspect-ratio:16/9;height:unset;min-height:unset;">Content</div>',
				'wrapper'             => '<div class="wp-block-test" style="color:red;">Content</div>',
			),
			'aspect ratio style is not unset if block has only min-height set' => array(
				'theme_name'          => 'block-theme-child-with-fluid-typography',
				'block_name'          => 'test/dimensions-rules-are-output',
				'dimensions_settings' => array(
					'aspectRatio' => true,
				),
				'dimensions_style'    => array(
					'minHeight' => '100px',
				),
				'expected_wrapper'    => '<div style="min-height:100px">Content</div>',
				'wrapper'             => '<div style="min-height:100px">Content</div>',
			),
			'aspect ratio style is not applied if the block does not support aspect ratio' => array(
				'theme_name'          => 'block-theme-child-with-fluid-typography',
				'block_name'          => 'test/background-rules-are-not-output',
				'dimensions_settings' => array(
					'aspectRatio' => false,
				),
				'dimensions_style'    => array(
					'aspectRatio' => '16/9',
				),
				'expected_wrapper'    => '<div>Content</div>',
				'wrapper'             => '<div>Content</div>',
			),
		);
	}

	/**
	 * Tests that fallback height styles are not added for the default aspect ratio.
	 *
	 * @ticket 65239
	 *
	 * @covers ::wp_render_dimensions_support
	 */
	public function test_default_aspect_ratio_does_not_unset_height_styles() {
		$this->test_block_name = 'test/default-aspect-ratio-does-not-unset-height-styles';
		register_block_type(
			$this->test_block_name,
			array(
				'api_version' => 3,
				'attributes'  => array(
					'style' => array(
						'type' => 'object',
					),
				),
				'supports'    => array(
					'dimensions' => array(
						'aspectRatio' => true,
					),
				),
			)
		);

		$actual = wp_render_dimensions_support(
			'<div class="wp-block-test">Hello</div>',
			array(
				'blockName' => $this->test_block_name,
				'attrs'     => array(
					'style' => array(
						'dimensions' => array(
							'aspectRatio' => 'auto',
						),
					),
				),
			)
		);

		$this->assertStringNotContainsString( 'height:unset', $actual );
		$this->assertStringNotContainsString( 'min-height:unset', $actual );
	}

	/**
	 * A height-only block should not emit aspect-ratio:unset when unused.
	 *
	 * @covers ::wp_render_dimensions_support
	 * @covers ::wp_block_has_global_aspect_ratio
	 */
	public function test_min_height_does_not_unset_aspect_ratio_when_unused() {
		$this->test_block_name = 'test/min-height-does-not-unset-aspect-ratio-when-unused';
		register_block_type(
			$this->test_block_name,
			array(
				'api_version' => 3,
				'attributes'  => array(
					'style' => array(
						'type' => 'object',
					),
				),
				'supports'    => array(
					'dimensions' => array(
						'aspectRatio' => true,
						'minHeight'   => true,
					),
				),
			)
		);

		$actual = wp_render_dimensions_support(
			'<div class="wp-block-test" style="min-height:300px">Hello</div>',
			array(
				'blockName' => $this->test_block_name,
				'attrs'     => array(
					'style' => array(
						'dimensions' => array(
							'minHeight' => '300px',
						),
					),
				),
			)
		);

		$this->assertStringNotContainsString( 'aspect-ratio:unset', $actual );
		$this->assertStringNotContainsString( 'aspect-ratio: unset', $actual );
	}

	/**
	 * A Global Styles aspect ratio is cleared when the block sets a minimum height.
	 *
	 * @covers ::wp_render_dimensions_support
	 * @covers ::wp_block_has_global_aspect_ratio
	 */
	public function test_min_height_unsets_global_aspect_ratio() {
		$this->test_block_name = 'test/min-height-unsets-global-aspect-ratio';
		register_block_type(
			$this->test_block_name,
			array(
				'api_version' => 3,
				'attributes'  => array(
					'style' => array(
						'type' => 'object',
					),
				),
				'supports'    => array(
					'dimensions' => array(
						'aspectRatio' => true,
						'minHeight'   => true,
					),
				),
			)
		);

		$block_name = $this->test_block_name;
		$filter     = static function ( $theme_json ) use ( $block_name ) {
			return $theme_json->update_with(
				array(
					'version' => WP_Theme_JSON::LATEST_SCHEMA,
					'styles'  => array(
						'blocks' => array(
							$block_name => array(
								'dimensions' => array(
									'aspectRatio' => '1/1',
								),
							),
						),
					),
				)
			);
		};

		add_filter( 'wp_theme_json_data_theme', $filter );
		WP_Theme_JSON_Resolver::clean_cached_data();

		try {
			$actual = wp_render_dimensions_support(
				'<div class="wp-block-test" style="min-height:180px">Hello</div>',
				array(
					'blockName' => $block_name,
					'attrs'     => array(
						'style' => array(
							'dimensions' => array(
								'minHeight' => '180px',
							),
						),
					),
				)
			);
		} finally {
			remove_filter( 'wp_theme_json_data_theme', $filter );
			WP_Theme_JSON_Resolver::clean_cached_data();
		}

		$this->assertStringContainsString( 'aspect-ratio:unset', $actual );
	}
}
