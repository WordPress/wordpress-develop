<?php

/**
 * Tests for `walk_page_tree()` and `walk_page_dropdown_tree()`.
 *
 * @group post
 * @group walker
 */
class Tests_Post_WalkPageTree extends WP_UnitTestCase {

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

		$pages = array(
			new WP_Post(
				(object) array(
					'ID'          => 1,
					'post_parent' => 0,
				)
			),
			new WP_Post(
				(object) array(
					'ID'          => 2,
					'post_parent' => 1,
				)
			),
		);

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

		$pages = array(
			new WP_Post(
				(object) array(
					'ID'          => 1,
					'post_parent' => 0,
				)
			),
			new WP_Post(
				(object) array(
					'ID'          => 2,
					'post_parent' => 1,
				)
			),
		);

		$output = walk_page_dropdown_tree(
			$pages,
			0,
			array(
				'walker' => $custom_walker,
			)
		);

		$this->assertSame( 'custom-dropdown-tree:2', $output );
	}
}
