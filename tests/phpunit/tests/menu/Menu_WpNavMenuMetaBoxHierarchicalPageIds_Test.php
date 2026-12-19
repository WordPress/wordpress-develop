<?php

/**
 * @group menu
 * @group admin
 *
 * @covers ::_wp_nav_menu_meta_box_hierarchical_page_ids
 */
class Menu_WpNavMenuMetaBoxHierarchicalPageIds_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
	}

	/**
	 * @ticket 18282
	 */
	public function test_puts_children_after_their_parent() {
		// Display order is by title: the children sort before their parent.
		$parents = array(
			11 => 10,
			12 => 10,
			1  => 0,
			10 => 0,
			13 => 12,
		);

		$this->assertSame( array( 1, 10, 11, 12, 13 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 1, 50 ) );
	}

	/**
	 * @ticket 18282
	 */
	public function test_adds_ancestors_when_page_starts_in_a_subtree() {
		$parents = array(
			1 => 0,
			2 => 1,
			3 => 2,
			4 => 2,
			5 => 0,
		);

		$this->assertSame( array( 1, 2, 3 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 3, 1 ), 'Page 3 should show the ancestors of item 3.' );
		$this->assertSame( array( 1, 2, 4, 5 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 2, 3 ), 'Page 2 should show the ancestors of item 4.' );
	}

	/**
	 * @ticket 18282
	 */
	public function test_shows_items_with_a_missing_parent_at_the_top_level() {
		$parents = array(
			2 => 99,
			3 => 0,
		);

		$this->assertSame( array( 2, 3 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 1, 50 ) );
	}

	/**
	 * @ticket 18282
	 */
	public function test_keeps_items_in_a_parent_loop() {
		$parents = array(
			1 => 0,
			2 => 3,
			3 => 2,
			4 => 4,
			5 => 0,
		);

		$this->assertSame( array( 1, 5, 2, 3, 4 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 1, 50 ), 'Items in a loop should be added at the end.' );
		$this->assertSame( array( 2, 3, 4 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 2, 3 ), 'Ancestors in a loop should be added once.' );
	}

	/**
	 * @ticket 18282
	 */
	public function test_without_pagination_and_out_of_range() {
		$parents = array(
			2 => 1,
			1 => 0,
		);

		$this->assertSame( array( 1, 2 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 1, -1 ), 'A per page value of -1 should show all items.' );
		$this->assertSame( array(), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 3, 1 ), 'A page out of range should be empty.' );
	}
}
