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

		$children = array();
		$parents  = array();
		$nested   = array();

		foreach ( array( 'A Men', 'B Women' ) as $name ) {
			$root = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => $name,
				)
			);

			$clothing = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => 'C Clothing',
					'parent'   => $root,
				)
			);

			$children[ $name ] = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => 'Z Shirts',
					'parent'   => $clothing,
				)
			);

			$parents[ $name ] = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => 'Y Tops',
					'parent'   => $root,
				)
			);

			$nested[ $name ] = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => 'Z Sweaters',
					'parent'   => $parents[ $name ],
				)
			);
		}

		for ( $i = 0; $i < 46; ++$i ) {
			self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => "Filler $i",
				)
			);
		}

		self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => 'ZZ Top level',
			)
		);

		$first_page  = $this->get_view_all_checklist( $taxonomy, 1 );
		$second_page = $this->get_view_all_checklist( $taxonomy, 2 );

		$this->assertSame( 50, $first_page->query( '//label/input' )->length );
		$this->assertSame( 7, $second_page->query( '//label/input' )->length );

		foreach ( $children as $name => $child ) {
			$label = "//label[input/@value='$child']";

			$this->assertSame( "Z Shirts ($name / C Clothing)", trim( $second_page->evaluate( "string($label)" ) ) );
			$this->assertSame( 'Z Shirts', $second_page->evaluate( "string($label/following-sibling::input[@class='menu-item-title']/@value)" ) );
		}

		foreach ( $parents as $name => $parent ) {
			$child = $nested[ $name ];
			$label = "//li[label/input/@value='$parent']/ul[@class='children']/li/label[input/@value='$child']";

			$this->assertSame( 'Z Sweaters', trim( $second_page->evaluate( "string($label)" ) ) );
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
