<?php

/**
 * Tests that paginated menu items meta boxes keep the hierarchy of their items.
 *
 * @group menu
 * @group admin
 *
 * @ticket 18282
 */
class Tests_Menu_WpNavMenuItemMetaBoxPagination extends WP_UnitTestCase {

	/**
	 * Original value of the $_nav_menu_placeholder global.
	 *
	 * @var mixed
	 */
	private $original_nav_menu_placeholder;

	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/nav-menu.php';

		$this->original_nav_menu_placeholder = $GLOBALS['_nav_menu_placeholder'] ?? null;
	}

	public function tear_down() {
		$GLOBALS['_nav_menu_placeholder'] = $this->original_nav_menu_placeholder;

		parent::tear_down();
	}

	/**
	 * @covers ::_wp_nav_menu_meta_box_hierarchical_page_ids
	 */
	public function test_hierarchical_page_ids_puts_children_after_their_parent() {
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
	 * @covers ::_wp_nav_menu_meta_box_hierarchical_page_ids
	 */
	public function test_hierarchical_page_ids_adds_ancestors_when_page_starts_in_a_subtree() {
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
	 * @covers ::_wp_nav_menu_meta_box_hierarchical_page_ids
	 */
	public function test_hierarchical_page_ids_shows_items_with_a_missing_parent_at_the_top_level() {
		$parents = array(
			2 => 99,
			3 => 0,
		);

		$this->assertSame( array( 2, 3 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 1, 50 ) );
	}

	/**
	 * @covers ::_wp_nav_menu_meta_box_hierarchical_page_ids
	 */
	public function test_hierarchical_page_ids_keeps_items_in_a_parent_loop() {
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
	 * @covers ::_wp_nav_menu_meta_box_hierarchical_page_ids
	 */
	public function test_hierarchical_page_ids_without_pagination_and_out_of_range() {
		$parents = array(
			2 => 1,
			1 => 0,
		);

		$this->assertSame( array( 1, 2 ), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 1, -1 ), 'A per page value of -1 should show all items.' );
		$this->assertSame( array(), _wp_nav_menu_meta_box_hierarchical_page_ids( $parents, 3, 1 ), 'A page out of range should be empty.' );
	}

	/**
	 * @covers ::wp_nav_menu_item_post_type_meta_box
	 */
	public function test_post_type_meta_box_keeps_children_with_their_parent() {
		// The parent sorts after 50 other pages, and its children sort before them.
		self::factory()->post->create_many( 50, array( 'post_type' => 'page' ) );
		$parent_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Zeta parent',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Alpha child',
				'post_parent' => $parent_id,
			)
		);

		$box = array( 'args' => _wp_nav_menu_meta_box_object( clone get_post_type_object( 'page' ) ) );

		$this->assertSame( 'Zeta parent', $this->get_parent_label( 'wp_nav_menu_item_post_type_meta_box', $box, 'page', 'Alpha child' ) );
	}

	/**
	 * @covers ::wp_nav_menu_item_taxonomy_meta_box
	 */
	public function test_taxonomy_meta_box_keeps_children_with_their_parent() {
		self::factory()->category->create_many( 50 );
		$parent_id = self::factory()->category->create( array( 'name' => 'Zeta parent' ) );
		self::factory()->category->create(
			array(
				'name'   => 'Alpha child',
				'parent' => $parent_id,
			)
		);

		$box = array( 'args' => _wp_nav_menu_meta_box_object( clone get_taxonomy( 'category' ) ) );

		$this->assertSame( 'Zeta parent', $this->get_parent_label( 'wp_nav_menu_item_taxonomy_meta_box', $box, 'category', 'Alpha child' ) );
	}

	/**
	 * Renders page 2 of a meta box's "View All" tab and returns the label of an item's parent.
	 *
	 * @param callable $callback The meta box callback.
	 * @param array    $box      The meta box arguments.
	 * @param string   $name     The post type or taxonomy name.
	 * @param string   $label    The label of the child item.
	 * @return string The label of the parent item, or an empty string if the item is not nested.
	 */
	private function get_parent_label( $callback, $box, $name, $label ) {
		$_REQUEST = array(
			"{$name}-tab" => 'all',
			'paged'       => 2,
		);

		ob_start();
		$callback( null, $box );
		$html = ob_get_clean();

		$doc = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR );
		$xpath = new DOMXPath( $doc );

		// The "View All" list.
		$child = $xpath->query( "//*[@id='{$name}checklist']//li[normalize-space(label)='{$label}']" )->item( 0 );
		$this->assertNotNull( $child, "{$label} should be on page 2." );

		$parent = $xpath->query( 'ancestor::li[1]/label', $child )->item( 0 );

		return $parent ? trim( $parent->textContent ) : '';
	}
}
