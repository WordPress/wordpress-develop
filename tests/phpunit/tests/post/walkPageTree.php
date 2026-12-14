<?php

/**
 * Tests for `walk_page_tree()` and `walk_page_dropdown_tree()`.
 *
 * @group post
 * @group walker
 */
class Tests_Post_WalkPageTree extends WP_UnitTestCase {

	/**
	 * Parent page ID.
	 *
	 * @var int
	 */
	private static $parent_id;

	/**
	 * Child page ID.
	 *
	 * @var int
	 */
	private static $child_id;

	/**
	 * Creates pages for testing before any tests run.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$parent_id = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Parent Page',
				'menu_order' => 1,
			)
		);

		self::$child_id = $factory->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Child Page',
				'post_parent' => self::$parent_id,
				'menu_order'  => 2,
			)
		);
	}

	/**
	 * Tests that `walk_page_tree()` renders hierarchical page list items using `Walker_Page`.
	 *
	 * @ticket 66757
	 *
	 * @covers ::walk_page_tree
	 */
	public function test_walk_page_tree_default_walker() {
		$pages  = array( get_post( self::$parent_id ), get_post( self::$child_id ) );
		$output = walk_page_tree( $pages, 0, self::$child_id, array() );

		$this->assertStringContainsString( 'Parent Page', $output );
		$this->assertStringContainsString( 'Child Page', $output );
		$this->assertStringContainsString( 'page_item_has_children', $output );
		$this->assertStringContainsString( 'current_page_item', $output );
	}

	/**
	 * Tests that `walk_page_tree()` uses a custom walker when provided in `$args['walker']`.
	 *
	 * @ticket 66757
	 *
	 * @covers ::walk_page_tree
	 */
	public function test_walk_page_tree_custom_walker() {
		$custom_walker = new class() extends Walker_Page {
			public function walk( $elements, $max_depth, ...$args ) {
				return 'custom-page-tree:' . count( $elements );
			}
		};

		$pages  = array( get_post( self::$parent_id ), get_post( self::$child_id ) );
		$output = walk_page_tree(
			$pages,
			0,
			0,
			array(
				'walker' => $custom_walker,
			)
		);

		$this->assertSame( 'custom-page-tree:2', $output );
	}

	/**
	 * Tests that `walk_page_tree()` returns an empty string when `$pages` is empty.
	 *
	 * @ticket 66757
	 *
	 * @covers ::walk_page_tree
	 */
	public function test_walk_page_tree_empty_pages() {
		$this->assertSame( '', walk_page_tree( array(), 0, 0, array() ) );
	}

	/**
	 * Tests that `walk_page_dropdown_tree()` renders `<option>` elements using `Walker_PageDropdown`.
	 *
	 * @ticket 66757
	 *
	 * @covers ::walk_page_dropdown_tree
	 */
	public function test_walk_page_dropdown_tree_default_walker() {
		$pages  = array( get_post( self::$parent_id ), get_post( self::$child_id ) );
		$output = walk_page_dropdown_tree(
			$pages,
			0,
			array(
				'selected' => self::$child_id,
			)
		);

		$this->assertStringContainsString( '<option class="level-0" value="' . self::$parent_id . '">Parent Page</option>', $output );
		$this->assertStringContainsString( '<option class="level-1" value="' . self::$child_id . '" selected="selected">', $output );
		$this->assertStringContainsString( 'Child Page</option>', $output );
	}

	/**
	 * Tests that `walk_page_dropdown_tree()` uses a custom walker when provided in `$args[2]['walker']`.
	 *
	 * @ticket 66757
	 *
	 * @covers ::walk_page_dropdown_tree
	 */
	public function test_walk_page_dropdown_tree_custom_walker() {
		$custom_walker = new class() extends Walker_PageDropdown {
			public function walk( $elements, $max_depth, ...$args ) {
				return 'custom-dropdown-tree:' . count( $elements );
			}
		};

		$pages  = array( get_post( self::$parent_id ), get_post( self::$child_id ) );
		$output = walk_page_dropdown_tree(
			$pages,
			0,
			array(
				'walker' => $custom_walker,
			)
		);

		$this->assertSame( 'custom-dropdown-tree:2', $output );
	}

	/**
	 * Tests that `walk_page_dropdown_tree()` returns an empty string when `$pages` is empty.
	 *
	 * @ticket 66757
	 *
	 * @covers ::walk_page_dropdown_tree
	 */
	public function test_walk_page_dropdown_tree_empty_pages() {
		$this->assertSame( '', walk_page_dropdown_tree( array(), 0, array() ) );
	}
}
