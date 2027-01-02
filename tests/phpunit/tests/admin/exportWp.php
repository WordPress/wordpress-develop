<?php

/**
 * @group admin
 * @group export
 *
 * @covers ::export_wp
 *
 * Tests run in a separate process to prevent "headers already sent" error.
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class Tests_Admin_ExportWp extends WP_UnitTestCase {
	/**
	 * Post IDs for posts, pages, and attachments.
	 *
	 * The structure is shown for understanding how to
	 * lookup / reference the information within it.
	 *
	 * IDs will be created in this order.
	 *
	 * @var array {
	 *      @type array $data {
	 *          Data for each post, page, or attachment.
	 *
	 *          @type int $post_id        The ID for the post, page, or attachment.
	 *          @type int $post_author    The author's ID.
	 *          @type int $xml_item_index The XML item index for this post, page, or attachment.
	 *                                    This number is based upon all of the posts, pages, and attachments
	 *                                    in the self::$post_ids static property.
	 *      }
	 * }
	 */
	private static $post_ids = array(
		'post 1'                => array(),
		'attachment for post 1' => array(),
		'post 2'                => array(),
		'attachment for post 2' => array(),
		'page 1'                => array(),
		'attachment for page 1' => array(),
		'page 2'                => array(),
		'attachment for page 2' => array(),
	);

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/export.php';

		$dataset = array(
			'post 1' => array(
				'post_title' => 'Test Post 1',
				'post_type'  => 'post',
			),
			'post 2' => array(
				'post_title' => 'Test Post 2',
				'post_type'  => 'post',
			),
			'page 1' => array(
				'post_title' => 'Test Page 1',
				'post_type'  => 'page',
			),
			'page 2' => array(
				'post_title' => 'Test Page 2',
				'post_type'  => 'page',
			),
		);

		$xml_item_index = -1;

		foreach ( $dataset as $post_key => $post_data ) {
			$attachment_key           = "attachment for $post_key";
			$post_data['post_author'] = $factory->user->create( array( 'role' => 'editor' ) );

			$post_id = $factory->post->create( $post_data );

			$attachment_id = $factory->attachment->create(
				array(
					'file'           => 'test-image.jpg',
					'post_parent'    => $post_id,
					'post_mime_type' => 'image/jpeg',
				)
			);
			set_post_thumbnail( $post_id, $attachment_id );

			self::$post_ids[ $post_key ]       = array(
				'post_id'        => $post_id,
				'post_author'    => $post_data['post_author'],
				'xml_item_index' => ++$xml_item_index,
			);
			self::$post_ids[ $attachment_key ] = array(
				'post_id'        => $attachment_id,
				'post_author'    => $post_data['post_author'],
				'xml_item_index' => ++$xml_item_index,
			);
		}
	}

	/**
	 * @dataProvider data_should_include_attachments
	 *
	 * @ticket 17379
	 *
	 * @param array $args            Arguments to pass to export_wp().
	 * @param array $expected {
	 *     The expected data.
	 *
	 *     @type array $items {
	 *         The expected XML items count assertion arguments.
	 *
	 *         @type int    $number_of_items The expected number of XML items.
	 *         @type string $message         The assertion failure message.
	 *     }
	 *     @type array $ids A list of self::$post_ids keys.
	 */
	public function test_should_include_attachments( array $args, array $expected ) {
		$this->populate_args_post_authors( $args, $expected['ids'] );

		$xml = $this->get_the_export( $args );

		$expected_number_of_items = $expected['items']['number_of_items'];
		$this->assertCount( $expected_number_of_items, $xml->channel->item, $expected['items']['message'] );

		// Test each XML item's post ID to valid the post, page, and attachment (when appropriate) were exported.
		foreach ( $expected['ids'] as $post_ids_key ) {
			$xml_item = $this->get_xml_item( $xml, $post_ids_key, $expected_number_of_items );

			$this->assertSame(
				$this->get_expected_id( $post_ids_key ),
				(int) $xml_item->post_id,
				"In the XML, the {$post_ids_key}'s ID should match the expected content"
			);
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function data_should_include_attachments() {
		return array(
			'for all content'           => array(
				'args'     => array(
					'content' => 'all',
				),
				'expected' => array(
					'items' => array(
						'number_of_items' => 8,
						'message'         => 'The number of items should be 8 = 2 pages, 2 posts and 4 attachments',
					),
					'ids'   => array(
						'post 1',
						'post 2',
						'page 1',
						'page 2',
						'attachment for page 1',
						'attachment for post 2',
						'attachment for page 1',
						'attachment for page 2',
					),
				),
			),
			'for all posts'             => array(
				'args'     => array(
					'content' => 'post',
				),
				'expected' => array(
					'items' => array(
						'number_of_items' => 4,
						'message'         => 'The number of items should be 4 = 2 posts and 2 attachments',
					),
					'ids'   => array(
						'post 1',
						'post 2',
						'attachment for post 1',
						'attachment for post 2',
					),
				),
			),
			'for all pages'             => array(
				'args'     => array(
					'content' => 'page',
				),
				'expected' => array(
					'items' => array(
						'number_of_items' => 4,
						'message'         => 'The number of items should be 4 = 2 pages and 2 attachments',
					),
					'ids'   => array(
						'page 1',
						'attachment for page 1',
						'page 2',
						'attachment for page 2',
					),
				),
			),
			'for specific author posts' => array(
				'args'     => array(
					'content' => 'post',
					'author'  => '', // The test will populate the author's ID.
				),
				'expected' => array(
					'items' => array(
						'number_of_items' => 2,
						'message'         => 'The number of items should be 2 = 1 post and 1 attachment',
					),
					'ids'   => array(
						'post 1',
						'attachment for post 1',
					),
				),
			),
			'for specific author pages' => array(
				'args'     => array(
					'content' => 'page',
					'author'  => '', // The test will populate the author's ID.
				),
				'expected' => array(
					'items' => array(
						'number_of_items' => 2,
						'message'         => 'The number of items should be 2 = 1 page and 1 attachment',
					),
					'ids'   => array(
						'page 2',
						'attachment for page 2',
					),
				),
			),
		);
	}

	/**
	 * Gets the export results.
	 *
	 * @since 6.5.0
	 *
	 * @param array $args Arguments to pass to export_wp().
	 * @return SimpleXMLElement|false Returns the XML object on success, otherwise false is returned.
	 */
	private function get_the_export( $args ) {
		ob_start();
		export_wp( $args );
		$results = ob_get_clean();

		return simplexml_load_string( $results );
	}

	/**
	 * Gets the expected ID.
	 *
	 * @since 6.5.0
	 *
	 * @param string $post_ids_key The key to lookup in the $post_ids static property.
	 * @return int Expected ID.
	 */
	private function get_expected_id( $post_ids_key ) {
		$post_info = self::$post_ids[ $post_ids_key ];

		return $post_info['post_id'];
	}

	/**
	 * Gets the XML item for the given post or attachment in the self::$post_ids.
	 *
	 * @since 6.5.0
	 *
	 * @param SimpleXMLElement $xml             XML object.
	 * @param string           $post_ids_key    The key to lookup in the $post_ids static property.
	 * @param int              $number_of_items The number of expected XML items.
	 * @return SimpleXMLElement The XML item.
	 */
	private function get_xml_item( $xml, $post_ids_key, $number_of_items ) {
		$post_info = self::$post_ids[ $post_ids_key ];

		if ( $post_info['xml_item_index'] < $number_of_items ) {
			$xml_item_index = $post_info['xml_item_index'];
		} elseif ( 2 === $number_of_items ) {
			$xml_item_index = 0 === $post_info['xml_item_index'] % 2 ? 0 : 1;
		} else {
			$xml_item_index = $post_info['xml_item_index'] - $number_of_items;
		}

		return $xml->channel->item[ $xml_item_index ]->children( 'wp', true );
	}

	/**
	 * Populates the post author in the given args.
	 *
	 * @since 6.5.0
	 *
	 * @param array $args Passed by reference. export_wp() arguments to process.
	 */
	private function populate_args_post_authors( array &$args, $expected_ids ) {
		if ( ! isset( $args['author'] ) ) {
			return;
		}
		$post_ids_key   = $expected_ids[0];
		$args['author'] = self::$post_ids[ $post_ids_key ]['post_author'];
	}

	/**
	 * @ticket 61244
	 */
	public function test_export_wp_should_not_include_empty_comments_when_filtered() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Test Post' ) );
		self::factory()->comment->create_post_comments( $post_id, 3 );

		// Add filter to make get_comment return null.
		add_action(
			'export_wp',
			static function () {
				add_filter( 'get_comment', '__return_null' );
			}
		);

		$xml_obj      = $this->get_the_export( array() );
		$comment_tags = $xml_obj->xpath( '//wp:comment' );
		$this->assertCount( 0, $comment_tags, 'No <wp:comment> tags should be present when comments are filtered out.' );
	}

	/**
	 * @ticket 61244
	 */
	public function test_export_wp_includes_comments_when_not_filtered() {
		$post_id       = self::factory()->post->create( array( 'post_title' => 'Test Post' ) );
		$comment_count = 3;
		self::factory()->comment->create_post_comments( $post_id, $comment_count );

		$xml_obj      = $this->get_the_export( array() );
		$comment_tags = $xml_obj->xpath( '//wp:comment' );
		$this->assertCount( $comment_count, $comment_tags, 'Export should include all comments when not filtered.' );
	}

	/**
	 * Tests that export handles posts with NULL postmeta values without fatal errors.
	 *
	 * @ticket 64347
	 */
	public function test_export_with_null_postmeta_values() {
		global $wpdb;

		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Test Post with NULL Meta',
				'post_content' => 'Test content',
				'post_type'    => 'post',
			)
		);

		// Add multiple types of postmeta values.
		add_post_meta( $post_id, 'string_meta', 'normal string' );
		add_post_meta( $post_id, 'numeric_string_meta', 123 );
		add_post_meta( $post_id, 'empty_string_meta', '' );
		add_post_meta(
			$post_id,
			'array_meta',
			array(
				'key' => 'value',
			)
		);

		// Directly insert NULL and non-string values into postmeta.
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $post_id,
				'meta_key'   => 'null_meta',
				'meta_value' => null,
			),
			array( '%d', '%s', '%s' )
		);

		$xml = $this->get_the_export(
			array(
				'content' => 'post',
			)
		);

		$this->assertNotFalse( $xml, 'Export should not fail with NULL postmeta values' );
		$this->assertGreaterThan( 0, count( $xml->channel->item ), 'Export should contain items' );

		// Post should be present in export.
		$found_post = false;
		foreach ( $xml->channel->item as $item ) {
			$wp_item = $item->children( 'wp', true );
			if ( (int) $wp_item->post_id === $post_id ) {
				$found_post = true;
				break;
			}
		}

		$this->assertTrue( $found_post, 'Post with NULL metadata should be included in export' );
	}

	/**
	 * Tests that export handles comments with NULL values without fatal errors.
	 *
	 * @ticket 64347
	 */
	public function test_export_with_null_comment_values() {
		global $wpdb;

		$post_id = self::factory()->post->create(
			array(
				'post_title' => 'Test Post for Comments',
				'post_type'  => 'post',
			)
		);

		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_content' => 'Test comment',
			)
		);

		// Insert NULL comment meta.
		$wpdb->insert(
			$wpdb->commentmeta,
			array(
				'comment_id' => $comment_id,
				'meta_key'   => 'null_comment_meta',
				'meta_value' => null,
			),
			array( '%d', '%s', '%s' )
		);

		$xml = $this->get_the_export(
			array(
				'content' => 'post',
			)
		);

		$this->assertNotFalse( $xml, 'Export should not fail with NULL comment meta values' );
		$this->assertGreaterThan( 0, count( $xml->channel->item ), 'Export should contain items' );
	}

	/**
	 * Tests that export handles term meta with NULL values without fatal errors.
	 *
	 * @ticket 64347
	 */
	public function test_export_with_null_term_meta_values() {
		global $wpdb;

		// Create term.
		$term = self::factory()->term->create(
			array(
				'taxonomy' => 'category',
				'name'     => 'Test Category',
			)
		);

		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Test Post with Category',
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);

		wp_set_object_terms( $post_id, $term, 'category' );

		// Insert NULL term meta.
		$wpdb->insert(
			$wpdb->termmeta,
			array(
				'term_id'    => $term,
				'meta_key'   => 'null_term_meta',
				'meta_value' => null,
			),
			array( '%d', '%s', '%s' )
		);

		$xml = $this->get_the_export(
			array(
				'content' => 'all',
			)
		);

		$this->assertNotFalse( $xml, 'Export should not fail with NULL term meta values' );
		$this->assertGreaterThan( 0, count( $xml->channel->item ), 'Export should contain items' );
	}

	/**
	 * Ensure that posts types with 'can_export' set to false are not included in the export.
	 *
	 * @ticket 64964
	 */
	public function test_export_does_not_include_excluded_post_types() {
		register_post_type(
			'wpexport_excluded',
			array( 'can_export' => false )
		);

		$excluded_post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Excluded Post Type',
				'post_type'   => 'wpexport_excluded',
				'post_status' => 'publish',
			)
		);

		$xml = $this->get_the_export(
			array(
				'content' => 'all',
			)
		);

		$found_post = false;
		foreach ( $xml->channel->item as $item ) {
			$wp_item = $item->children( 'wp', true );
			if ( (int) $wp_item->post_id === $excluded_post_id ) {
				$found_post = true;
				break;
			}
		}

		$this->assertFalse( $found_post, 'Posts of excluded post types should not be included in export' );
	}

	/**
	 * Tests that exporting a custom post type includes its terms, their ancestors, and their meta.
	 *
	 * @ticket 47446
	 */
	public function test_export_custom_post_type_should_include_assigned_terms_with_meta() {
		register_post_type( 'wpexport_cpt' );
		register_taxonomy( 'wpexport_tax', 'wpexport_cpt', array( 'hierarchical' => true ) );

		/*
		 * Create the child before its parent, so that the expected order
		 * cannot come from the term IDs.
		 */
		$child  = self::factory()->term->create(
			array(
				'taxonomy'    => 'wpexport_tax',
				'slug'        => 'child-term',
				'description' => 'Child description',
			)
		);
		$parent = self::factory()->term->create(
			array(
				'taxonomy' => 'wpexport_tax',
				'slug'     => 'parent-term',
			)
		);
		wp_update_term( $child, 'wpexport_tax', array( 'parent' => $parent ) );
		self::factory()->term->create(
			array(
				'taxonomy' => 'wpexport_tax',
				'slug'     => 'unused-term',
			)
		);

		add_term_meta( $child, 'child_key', 'child value' );
		add_term_meta( $parent, 'parent_key', 'parent value' );

		// Assign the child to two posts, to verify that it is only exported once.
		$post_ids = self::factory()->post->create_many( 2, array( 'post_type' => 'wpexport_cpt' ) );
		foreach ( $post_ids as $post_id ) {
			wp_set_object_terms( $post_id, $child, 'wpexport_tax' );
		}

		$xml   = $this->get_the_export( array( 'content' => 'wpexport_cpt' ) );
		$terms = $xml->channel->children( 'wp', true )->term;

		$this->assertCount( 2, $terms, 'Only the assigned term and its parent should be exported.' );

		$this->assertSame( 'parent-term', (string) $terms[0]->term_slug, 'The parent should be exported first.' );
		$this->assertSame( 'parent_key', (string) $terms[0]->termmeta->meta_key, 'The parent meta key should be exported.' );
		$this->assertSame( 'parent value', (string) $terms[0]->termmeta->meta_value, 'The parent meta value should be exported.' );

		$this->assertSame( 'child-term', (string) $terms[1]->term_slug, 'The child should be exported after its parent.' );
		$this->assertSame( 'wpexport_tax', (string) $terms[1]->term_taxonomy, 'The taxonomy should be exported.' );
		$this->assertSame( 'parent-term', (string) $terms[1]->term_parent, 'The child should reference its parent.' );
		$this->assertSame( 'Child description', (string) $terms[1]->term_description, 'The description should be exported.' );
		$this->assertSame( 'child_key', (string) $terms[1]->termmeta->meta_key, 'The child meta key should be exported.' );
		$this->assertSame( 'child value', (string) $terms[1]->termmeta->meta_value, 'The child meta value should be exported.' );
	}

	/**
	 * Tests that exporting posts includes the assigned categories and tags with their meta.
	 *
	 * @ticket 47446
	 */
	public function test_export_posts_should_include_assigned_categories_and_tags_with_meta() {
		$category = self::factory()->category->create( array( 'slug' => 'export-category' ) );
		$tag      = self::factory()->tag->create( array( 'slug' => 'export-tag' ) );
		self::factory()->tag->create( array( 'slug' => 'unused-tag' ) );

		add_term_meta( $category, 'category_key', 'category value' );
		add_term_meta( $tag, 'tag_key', 'tag value' );

		$post_id = self::factory()->post->create();
		wp_set_object_terms( $post_id, $category, 'category' );
		wp_set_object_terms( $post_id, $tag, 'post_tag' );

		$xml = $this->get_the_export( array( 'content' => 'post' ) );
		$wp  = $xml->channel->children( 'wp', true );

		$category_meta = array();
		foreach ( $wp->category as $exported_category ) {
			$category_meta[ (string) $exported_category->category_nicename ] = (string) $exported_category->termmeta->meta_value;
		}

		$this->assertArrayHasKey( 'export-category', $category_meta, 'The assigned category should be exported.' );
		$this->assertSame( 'category value', $category_meta['export-category'], 'The category meta should be exported.' );

		$this->assertCount( 1, $wp->tag, 'Only the assigned tag should be exported.' );
		$this->assertSame( 'export-tag', (string) $wp->tag[0]->tag_slug, 'The assigned tag should be exported.' );
		$this->assertSame( 'tag value', (string) $wp->tag[0]->termmeta->meta_value, 'The tag meta should be exported.' );
	}

	/**
	 * Tests that filtering posts by a child category also exports the parent category.
	 *
	 * @ticket 47446
	 */
	public function test_export_filtered_by_child_category_should_include_parent_category() {
		$parent = self::factory()->category->create( array( 'slug' => 'parent-category' ) );
		$child  = self::factory()->category->create(
			array(
				'slug'   => 'child-category',
				'parent' => $parent,
			)
		);

		$post_id = self::factory()->post->create();
		wp_set_object_terms( $post_id, $child, 'category' );

		$xml        = $this->get_the_export(
			array(
				'content'  => 'post',
				'category' => $child,
			)
		);
		$categories = $xml->channel->children( 'wp', true )->category;

		$this->assertCount( 2, $categories, 'The filtered category and its parent should be exported.' );
		$this->assertSame( 'parent-category', (string) $categories[0]->category_nicename, 'The parent should be exported first.' );
		$this->assertSame( 'child-category', (string) $categories[1]->category_nicename, 'The child should be exported after its parent.' );
		$this->assertSame( 'parent-category', (string) $categories[1]->category_parent, 'The child should reference its parent.' );
	}
}
