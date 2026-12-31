<?php

/**
 * @group admin
 * @group taxonomy
 *
 * @covers WP_Terms_List_Table::column_posts
 */
class Admin_WpTermsListTable_ColumnPosts_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-terms-list-table.php';
	}

	/**
	 * Gets the count shown in the Count column for a term.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return string The count, without the link around it.
	 */
	private function get_column_posts_count( $term_id, $taxonomy = 'category' ) {
		$list_table = new WP_Terms_List_Table( array( 'screen' => 'edit-' . $taxonomy ) );

		return wp_strip_all_tags( $list_table->column_posts( get_term( $term_id, $taxonomy ) ) );
	}

	/**
	 * The count of a parent category should match the list of posts it links to,
	 * which includes posts in its child categories.
	 *
	 * @ticket 56241
	 */
	public function test_parent_count_includes_posts_in_child_categories() {
		$parent = self::factory()->category->create();
		$child1 = self::factory()->category->create( array( 'parent' => $parent ) );
		$child2 = self::factory()->category->create( array( 'parent' => $parent ) );

		// One post only in a child, and one post in the parent and the other child.
		self::factory()->post->create( array( 'post_category' => array( $child2 ) ) );
		self::factory()->post->create( array( 'post_category' => array( $parent, $child1 ) ) );

		$this->assertSame( '2', $this->get_column_posts_count( $parent ), 'The parent count should include the post that is only in a child category.' );
		$this->assertSame( '1', $this->get_column_posts_count( $child1 ), 'The count of the first child should be unchanged.' );
		$this->assertSame( '1', $this->get_column_posts_count( $child2 ), 'The count of the second child should be unchanged.' );
	}

	/**
	 * @ticket 56241
	 */
	public function test_parent_count_includes_posts_in_grandchild_categories() {
		$parent     = self::factory()->category->create();
		$child      = self::factory()->category->create( array( 'parent' => $parent ) );
		$grandchild = self::factory()->category->create( array( 'parent' => $child ) );

		self::factory()->post->create( array( 'post_category' => array( $grandchild ) ) );

		$this->assertSame( '1', $this->get_column_posts_count( $parent ), 'The parent count should include posts in grandchild categories.' );
		$this->assertSame( '1', $this->get_column_posts_count( $child ), 'The child count should include posts in its own child categories.' );
	}

	/**
	 * Term counts only include published posts, so posts in child categories that
	 * are not published should not be added to the parent count either.
	 *
	 * @ticket 56241
	 */
	public function test_parent_count_does_not_include_unpublished_posts_in_child_categories() {
		$parent = self::factory()->category->create();
		$child  = self::factory()->category->create( array( 'parent' => $parent ) );

		self::factory()->post->create(
			array(
				'post_category' => array( $child ),
				'post_status'   => 'draft',
			)
		);

		$this->assertSame( '0', $this->get_column_posts_count( $parent ) );
	}

	/**
	 * The count should match the number of published posts in the list it links to.
	 *
	 * @ticket 56241
	 */
	public function test_parent_count_matches_number_of_posts_in_linked_list() {
		$parent = self::factory()->category->create( array( 'slug' => 'parent-category' ) );
		$child  = self::factory()->category->create( array( 'parent' => $parent ) );

		self::factory()->post->create_many( 2, array( 'post_category' => array( $child ) ) );
		self::factory()->post->create( array( 'post_category' => array( $parent ) ) );

		$query = new WP_Query(
			array(
				'category_name' => 'parent-category',
				'post_status'   => 'publish',
				'fields'        => 'ids',
			)
		);

		$this->assertSame( (string) $query->found_posts, $this->get_column_posts_count( $parent ) );
	}

	/**
	 * Counts in non-hierarchical taxonomies should not change.
	 *
	 * @ticket 56241
	 */
	public function test_count_in_non_hierarchical_taxonomy_is_unchanged() {
		$tag = self::factory()->tag->create();

		self::factory()->post->create( array( 'tags_input' => array( get_term( $tag )->name ) ) );

		$this->assertSame( '1', $this->get_column_posts_count( $tag, 'post_tag' ) );
	}
}
