<?php

/**
 * Tests wp_get_global_settings().
 *
 * @group themes
 *
 * @covers ::wp_get_global_settings
 */
class Theme_WpGetGlobalSettings_Test extends WP_UnitTestCase {

	public function tear_down(): void {
		// Required to reset properties in WP_Theme_JSON_Resolver.
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * @ticket 66280
	 */
	public function test_reflects_theme_data_changed_after_a_previous_call(): void {
		wp_get_global_settings();

		// Block registration adds no settings, so inject one through the theme data
		// filter: registering a block refreshes the theme data, which reapplies the filter.
		$filter = static function ( WP_Theme_JSON_Data $theme_json ): WP_Theme_JSON_Data {
			return $theme_json->update_with(
				array(
					'version'  => WP_Theme_JSON::LATEST_SCHEMA,
					'settings' => array(
						'custom' => array( 'cacheProbe' => 'fresh' ),
					),
				)
			);
		};
		add_filter( 'wp_theme_json_data_theme', $filter );
		register_block_type( 'test/block-settings' );

		$settings = wp_get_global_settings();

		unregister_block_type( 'test/block-settings' );

		$this->assertSame(
			'fresh',
			$settings['custom']['cacheProbe'] ?? null,
			'Settings from theme data changed after a previous call should be present.'
		);
	}

	/**
	 * Tests that a missing path returns all settings by default.
	 *
	 * @ticket 59918
	 *
	 * @dataProvider data_missing_paths
	 *
	 * @param array $path    Path to a value that does not exist.
	 * @param array $context Context to pass to the function.
	 */
	public function test_returns_all_settings_for_missing_path_by_default( array $path, array $context ): void {
		$this->assertSame( wp_get_global_settings(), wp_get_global_settings( $path, $context ) );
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
		$this->assertNull( wp_get_global_settings( $path, $context, true ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: array, 1: array}>
	 */
	public static function data_missing_paths(): array {
		return array(
			'top-level key'          => array( array( 'doesNotExist' ), array() ),
			'nested key'             => array( array( 'color', 'doesNotExist' ), array() ),
			'key of a missing block' => array( array( 'color' ), array( 'block_name' => 'test/does-not-exist' ) ),
			'missing block, no path' => array( array(), array( 'block_name' => 'test/does-not-exist' ) ),
		);
	}

	/**
	 * Tests that strict mode does not affect a request for all settings.
	 *
	 * @ticket 59918
	 */
	public function test_returns_all_settings_for_empty_path_in_strict_mode(): void {
		$all_settings = wp_get_global_settings();

		$this->assertNotEmpty( $all_settings );
		$this->assertSame( $all_settings, wp_get_global_settings( array(), array(), true ) );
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
						'version'  => WP_Theme_JSON::LATEST_SCHEMA,
						'settings' => array(
							'custom' => array(
								'strictProbe' => false,
							),
							'blocks' => array(
								'core/paragraph' => array(
									'custom' => array(
										'strictProbe' => 'block',
									),
								),
							),
						),
					)
				);
			}
		);
		wp_clean_theme_json_cache();

		$this->assertFalse(
			wp_get_global_settings( array( 'custom', 'strictProbe' ), array(), true ),
			'An existing falsey setting should be returned as is.'
		);
		$this->assertSame(
			'block',
			wp_get_global_settings( array( 'custom', 'strictProbe' ), array( 'block_name' => 'core/paragraph' ), true ),
			'An existing block setting should be returned.'
		);
	}
}
