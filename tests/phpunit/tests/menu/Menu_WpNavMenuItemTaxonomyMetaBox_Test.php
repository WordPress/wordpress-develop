<?php

/**
 * @group menu
 * @group admin
 *
 * @covers ::wp_nav_menu_item_taxonomy_meta_box
 */
class Menu_WpNavMenuItemTaxonomyMetaBox_Test extends WP_UnitTestCase {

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
	 * @ticket 18282
	 */
	public function test_view_all_pagination_keeps_children_with_their_parent() {
		// The parent sorts after 50 other categories, and its child sorts before them.
		self::factory()->category->create_many( 50 );
		$parent_id = self::factory()->category->create( array( 'name' => 'Zeta parent' ) );
		self::factory()->category->create(
			array(
				'name'   => 'Alpha child',
				'parent' => $parent_id,
			)
		);

		$_REQUEST = array(
			'category-tab' => 'all',
			'paged'        => 2,
		);

		ob_start();
		wp_nav_menu_item_taxonomy_meta_box( null, array( 'args' => _wp_nav_menu_meta_box_object( clone get_taxonomy( 'category' ) ) ) );
		$doc = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . ob_get_clean(), LIBXML_NOERROR );

		// The parent label of "Alpha child" in the "View All" list.
		$parent = ( new DOMXPath( $doc ) )->query( "//*[@id='categorychecklist']//li[normalize-space(label)='Alpha child']/ancestor::li[1]/label" )->item( 0 );

		$this->assertNotNull( $parent, 'Alpha child should be nested on page 2.' );
		$this->assertSame( 'Zeta parent', trim( $parent->textContent ) );
	}
}
