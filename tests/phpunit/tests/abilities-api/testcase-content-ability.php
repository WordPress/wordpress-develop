<?php

declare( strict_types=1 );

/**
 * Base test case for the content abilities: core/content-query, core/content-create,
 * core/content-update, and core/content-delete.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */
abstract class WP_Abilities_Content_UnitTestCase extends WP_UnitTestCase {

	/**
	 * The content abilities, which every content test unregisters before and after it runs.
	 *
	 * @since 7.3.0
	 *
	 * @var list<string>
	 */
	public const CONTENT_ABILITIES = array( 'core/content-query', 'core/content-create', 'core/content-update', 'core/content-delete' );

	/**
	 * Unregisters the content abilities and registers the content category.
	 *
	 * @since 7.3.0
	 */
	public function set_up(): void {
		parent::set_up();

		foreach ( self::CONTENT_ABILITIES as $ability_name ) {
			if ( wp_has_ability( $ability_name ) ) {
				wp_unregister_ability( $ability_name );
			}
		}

		if ( ! wp_has_ability_category( 'content' ) ) {
			global $wp_current_filter;
			$wp_current_filter[] = 'wp_abilities_api_categories_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Faking the action context to register within it.
			wp_register_ability_category(
				'content',
				array(
					'label'       => 'Content',
					'description' => 'Content.',
				)
			);
		}
	}

	/**
	 * Unregisters the content abilities and the category, and resets the post types and taxonomies.
	 *
	 * @since 7.3.0
	 */
	public function tear_down(): void {
		foreach ( self::CONTENT_ABILITIES as $ability_name ) {
			if ( wp_has_ability( $ability_name ) ) {
				wp_unregister_ability( $ability_name );
			}
		}

		if ( wp_has_ability_category( 'content' ) ) {
			wp_unregister_ability_category( 'content' );
		}

		/*
		 * Keep these resets even though the parent set_up() also resets the post types and
		 * taxonomies. A test may turn off `show_in_abilities` on `post` and `page`, or on
		 * `category` and `post_tag`, and the next class's wpSetUpBeforeClass() runs before the
		 * next set_up(). A class that registers the core abilities there, such as
		 * Tests_REST_API_WpRestAbilitiesContentController, would then register no content
		 * ability, or abilities without `terms`, and its tests would fail.
		 */
		$this->reset_post_types();
		$this->reset_taxonomies();

		parent::tear_down();
	}
}
