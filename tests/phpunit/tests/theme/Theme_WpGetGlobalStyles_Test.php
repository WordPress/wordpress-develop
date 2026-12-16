<?php

/**
 * Tests wp_get_global_styles().
 *
 * @group themes
 *
 * @covers ::wp_get_global_styles
 */
class Theme_WpGetGlobalStyles_Test extends WP_UnitTestCase {

	public function tear_down(): void {
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * @ticket 66280
	 */
	public function test_reflects_blocks_registered_after_a_previous_call(): void {
		wp_get_global_styles();

		register_block_type(
			'test/block-gap',
			array(
				'supports' => array(
					'__experimentalStyle' => array(
						'spacing' => array( 'blockGap' => '77px' ),
					),
				),
			)
		);

		$styles = wp_get_global_styles();

		unregister_block_type( 'test/block-gap' );

		$this->assertSame(
			'77px',
			$styles['blocks']['test/block-gap']['spacing']['blockGap'] ?? null,
			'Styles for a block registered after a previous call should be present.'
		);
	}

	/**
	 * Tests that a missing path returns all styles by default.
	 *
	 * @ticket 59918
	 *
	 * @dataProvider data_missing_paths
	 *
	 * @param array $path    Path to a value that does not exist.
	 * @param array $context Context to pass to the function.
	 */
	public function test_returns_all_styles_for_missing_path_by_default( array $path, array $context ): void {
		$this->assertSame( wp_get_global_styles(), wp_get_global_styles( $path, $context ) );
	}

	/**
	 * Tests that a missing path returns null in strict mode.
	 *
	 * @ticket 59918
	 *
	 * @dataProvider data_missing_paths
	 *
	 * @param array $path    Path to a value that does not exist.
	 * @param array $context Context to pass to the function.
	 */
	public function test_returns_null_for_missing_path_in_strict_mode( array $path, array $context ): void {
		$this->assertNull( wp_get_global_styles( $path, $context, true ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: array, 1: array}>
	 */
	public static function data_missing_paths(): array {
		return array(
			'top-level key'          => array( array( 'doesNotExist' ), array() ),
			'nested key'             => array( array( 'spacing', 'doesNotExist' ), array() ),
			'key of a missing block' => array( array( 'spacing' ), array( 'block_name' => 'test/does-not-exist' ) ),
			'missing block, no path' => array( array(), array( 'block_name' => 'test/does-not-exist' ) ),
		);
	}

	/**
	 * Tests that strict mode does not affect a request for all styles.
	 *
	 * @ticket 59918
	 */
	public function test_returns_all_styles_for_empty_path_in_strict_mode(): void {
		$all_styles = wp_get_global_styles();

		$this->assertNotEmpty( $all_styles );
		$this->assertSame( $all_styles, wp_get_global_styles( array(), array(), true ) );
	}

	/**
	 * Tests that strict mode returns values that exist, including falsey ones.
	 *
	 * @ticket 59918
	 */
	public function test_returns_existing_values_in_strict_mode(): void {
		add_filter(
			'wp_theme_json_data_theme',
			static function ( WP_Theme_JSON_Data $theme_json ): WP_Theme_JSON_Data {
				return $theme_json->update_with(
					array(
						'version' => WP_Theme_JSON::LATEST_SCHEMA,
						'styles'  => array(
							'typography' => array(
								'lineHeight' => '0',
							),
							'blocks'     => array(
								'core/paragraph' => array(
									'typography' => array(
										'lineHeight' => '2',
									),
								),
							),
						),
					)
				);
			}
		);
		wp_clean_theme_json_cache();

		$this->assertSame(
			'0',
			wp_get_global_styles( array( 'typography', 'lineHeight' ), array(), true ),
			'An existing falsey style should be returned as is.'
		);
		$this->assertSame(
			'2',
			wp_get_global_styles( array( 'typography', 'lineHeight' ), array( 'block_name' => 'core/paragraph' ), true ),
			'An existing block style should be returned.'
		);
	}
}
