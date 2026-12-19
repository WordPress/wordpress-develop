<?php

/**
 * @group menu
 *
 * @covers ::wp_nav_menu_item_taxonomy_meta_box
 */
class Tests_Menu_WpNavMenuItemTaxonomyMetaBox extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
	}

	public function tear_down() {
		unset( $_REQUEST['quick-search-taxonomy-category'] );

		parent::tear_down();
	}

	/**
	 * Returns the markup of the search results list of the Categories meta box.
	 *
	 * @param string $search The search query.
	 * @return string The search results list, or an empty string if it isn't found.
	 */
	private function get_search_results_markup( $search ) {
		$_REQUEST['quick-search-taxonomy-category'] = $search;

		$box    = array( 'args' => get_taxonomy( 'category' ) );
		$markup = get_echo( 'wp_nav_menu_item_taxonomy_meta_box', array( null, $box ) );

		preg_match( '#<ul id="category-search-checklist".*?</ul>#s', $markup, $matches );

		return $matches ? $matches[0] : '';
	}

	/**
	 * @ticket 41351
	 */
	public function test_search_should_return_terms_not_assigned_to_any_posts() {
		self::factory()->category->create( array( 'name' => 'Unassigned Search Target' ) );

		$markup = $this->get_search_results_markup( 'Unassigned Search' );

		$this->assertStringContainsString( 'Unassigned Search Target', $markup );
		$this->assertStringNotContainsString( 'No results found.', $markup );
	}

	/**
	 * @ticket 41351
	 */
	public function test_search_should_return_terms_assigned_to_posts() {
		$term_id = self::factory()->category->create( array( 'name' => 'Assigned Search Target' ) );
		self::factory()->post->create( array( 'post_category' => array( $term_id ) ) );

		$markup = $this->get_search_results_markup( 'Assigned Search' );

		$this->assertStringContainsString( 'Assigned Search Target', $markup );
	}

	/**
	 * @ticket 41351
	 */
	public function test_search_should_not_return_terms_not_matching_the_query() {
		self::factory()->category->create( array( 'name' => 'Unassigned Search Target' ) );
		self::factory()->category->create( array( 'name' => 'Unrelated Category' ) );

		$markup = $this->get_search_results_markup( 'Unassigned Search' );

		$this->assertStringContainsString( 'Unassigned Search Target', $markup );
		$this->assertStringNotContainsString( 'Unrelated Category', $markup );
	}
}
