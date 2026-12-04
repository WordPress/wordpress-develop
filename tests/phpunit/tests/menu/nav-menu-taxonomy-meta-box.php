<?php

/**
 * @group menu
 */
class Tests_Menu_Nav_Menu_Taxonomy_Meta_Box extends WP_UnitTestCase {

	/**
	 * @ticket 64834
	 */
	public function test_view_all_identifies_children_with_parents_on_another_page() {
		require_once ABSPATH . 'wp-admin/includes/nav-menu.php';

		$taxonomy = 'menu_test_category';
		register_taxonomy( $taxonomy, 'post', array( 'hierarchical' => true ) );

		$parent_a = self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => 'A Parent',
			)
		);
		$parent_b = self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => 'B Parent',
			)
		);
		$nearby   = self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => 'C Nearby',
				'parent'   => $parent_a,
			)
		);

		for ( $i = 0; $i < 47; ++$i ) {
			self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => "Filler $i",
				)
			);
		}

		$children = array();
		foreach ( array(
			'A Parent' => $parent_a,
			'B Parent' => $parent_b,
		) as $name => $parent ) {
			$children[ $name ] = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => 'Z Child',
					'parent'   => $parent,
				)
			);
		}

		$first_page  = $this->get_view_all_checklist( $taxonomy, 1 );
		$second_page = $this->get_view_all_checklist( $taxonomy, 2 );

		$this->assertSame( 50, $first_page->query( '//label/input' )->length );
		$this->assertSame( 2, $second_page->query( '//label/input' )->length );
		$this->assertSame( 'C Nearby', trim( $first_page->evaluate( "string(//ul[@class='children']/li/label[input/@value='$nearby'])" ) ) );

		foreach ( $children as $name => $child ) {
			$label = "//label[input/@value='$child']";
			$this->assertSame( "Z Child ($name)", trim( $second_page->evaluate( "string($label)" ) ) );
			$this->assertSame( 'Z Child', $second_page->evaluate( "string($label/following-sibling::input[@class='menu-item-title']/@value)" ) );
		}
	}

	/**
	 * Returns an XPath context for the View All checklist.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $page     Page number.
	 * @return DOMXPath XPath context for the checklist.
	 */
	private function get_view_all_checklist( $taxonomy, $page ) {
		$_REQUEST[ "$taxonomy-tab" ] = 'all';
		$_REQUEST['paged']           = $page;

		ob_start();
		wp_nav_menu_item_taxonomy_meta_box( null, array( 'args' => get_taxonomy( $taxonomy ) ) );
		$html = ob_get_clean();

		unset( $_REQUEST[ "$taxonomy-tab" ], $_REQUEST['paged'] );

		$document = new DOMDocument();
		$document->loadHTML( $html );
		$xpath     = new DOMXPath( $document );
		$checklist = $xpath->query( "//ul[@id='{$taxonomy}checklist']" )->item( 0 );

		$list = new DOMDocument();
		$list->appendChild( $list->importNode( $checklist, true ) );

		return new DOMXPath( $list );
	}
}
