<?php

require_once __DIR__ . '/base.php';

/**
 * @group block-templates
 * @covers ::_build_block_template_result_from_file
 */
class Block_Templates_BuildBlockTemplateResultFromFile_Test extends WP_Block_Templates_UnitTestCase {
	/**
	 * Set up each test method.
	 */
	public function set_up() {
		parent::set_up();

		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
				'labels'      => array(
					'name'          => 'Books',
					'singular_name' => 'Book',
				),
			)
		);
		register_taxonomy(
			'genre',
			'book',
			array(
				'public' => true,
				'labels' => array(
					'name'          => 'Genres',
					'singular_name' => 'Genre',
				),
			)
		);
	}

	/**
	 * Tear down each test method.
	 *
	 * @since 6.7.0
	 */
	public function tear_down() {
		unregister_taxonomy( 'genre' );
		unregister_taxonomy( 'book_genre' );
		unregister_post_type( 'book' );
		unregister_post_type( 'novel' );

		$registry = WP_Block_Type_Registry::get_instance();

		if ( $registry->is_registered( 'tests/my-block' ) ) {
			$registry->unregister( 'tests/my-block' );
		}

		parent::tear_down();
	}

	/**
	 * @ticket 54335
	 */
	public function test_should_build_template() {
		$template = _build_block_template_result_from_file(
			array(
				'slug' => 'single',
				'path' => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template'
		);

		$this->assertSame( get_stylesheet() . '//single', $template->id );
		$this->assertSame( get_stylesheet(), $template->theme );
		$this->assertSame( 'single', $template->slug );
		$this->assertSame( 'publish', $template->status );
		$this->assertSame( 'theme', $template->source );
		$this->assertSame( 'Single Posts', $template->title );
		$this->assertSame( 'Displays a single post on your website unless a custom template has been applied to that post or a dedicated template exists.', $template->description );
		$this->assertSame( 'wp_template', $template->type );
		$this->assertEmpty( $template->modified );
	}

	/**
	 * @ticket 59325
	 */
	public function test_should_build_template_using_custom_properties() {
		$template = _build_block_template_result_from_file(
			array(
				'slug'  => 'custom',
				'title' => 'Custom Title',
				'path'  => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template'
		);

		$this->assertSame( 'custom', $template->slug );
		$this->assertSame( 'Custom Title', $template->title );
		$this->assertTrue( $template->is_custom );
	}

	/**
	 * @ticket 59325
	 */
	public function test_should_enforce_default_properties_when_building_template() {
		$template = _build_block_template_result_from_file(
			array(
				'slug'  => 'single',
				'title' => 'Custom title',
				'path'  => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template'
		);

		$this->assertSame( 'single', $template->slug );
		$this->assertSame( 'Single Posts', $template->title );
		$this->assertSame( 'Displays a single post on your website unless a custom template has been applied to that post or a dedicated template exists.', $template->description );
		$this->assertFalse( $template->is_custom );
	}

	/**
	 * @ticket 59325
	 */
	public function test_should_respect_post_types_property_when_building_template() {
		$template = _build_block_template_result_from_file(
			array(
				'slug'      => 'single',
				'postTypes' => array( 'post' ),
				'path'      => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template'
		);

		$this->assertSameSets( array( 'post' ), $template->post_types );
	}

	/**
	 * @ticket 59325
	 *
	 * @dataProvider data_build_template_injects_theme_attribute
	 *
	 * @param string $filename The template's filename.
	 * @param string $expected The expected block markup.
	 */
	public function test_should_build_template_and_inject_theme_attribute( $filename, $expected ) {
		$template = _build_block_template_result_from_file(
			array(
				'slug' => 'single',
				'path' => DIR_TESTDATA . "/templates/$filename",
			),
			'wp_template'
		);
		$this->assertSame( $expected, $template->content );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_build_template_injects_theme_attribute() {
		return array(
			'a template with a template part block'  => array(
				'filename' => 'template-with-template-part.html',
				'expected' => sprintf(
					'<!-- wp:template-part {"slug":"header","align":"full","tagName":"header","className":"site-header","theme":"%s"} /-->',
					self::TEST_THEME
				),
			),
			'a template with a template part block nested inside another block' => array(
				'filename' => 'template-with-nested-template-part.html',
				'expected' => sprintf(
					'<!-- wp:group -->
<!-- wp:template-part {"slug":"header","align":"full","tagName":"header","className":"site-header","theme":"%s"} /-->
<!-- /wp:group -->',
					self::TEST_THEME
				),
			),
			'a template with a template part block with an existing theme attribute' => array(
				'filename' => 'template-with-template-part-with-existing-theme-attribute.html',
				'expected' => '<!-- wp:template-part {"slug":"header","theme":"fake-theme","align":"full","tagName":"header","className":"site-header"} /-->',
			),
			'a template with no template part block' => array(
				'filename' => 'template.html',
				'expected' => '<!-- wp:paragraph -->
<p>Just a paragraph</p>
<!-- /wp:paragraph -->',
			),
		);
	}

	/**
	 * @ticket 54335
	 */
	public function test_should_build_template_part() {
		$template_part = _build_block_template_result_from_file(
			array(
				'slug' => 'header',
				'path' => DIR_TESTDATA . '/templates/template.html',
				'area' => WP_TEMPLATE_PART_AREA_HEADER,
			),
			'wp_template_part'
		);
		$this->assertSame( get_stylesheet() . '//header', $template_part->id );
		$this->assertSame( get_stylesheet(), $template_part->theme );
		$this->assertSame( 'header', $template_part->slug );
		$this->assertSame( 'publish', $template_part->status );
		$this->assertSame( 'theme', $template_part->source );
		$this->assertSame( 'header', $template_part->title );
		$this->assertSame( '', $template_part->description );
		$this->assertSame( 'wp_template_part', $template_part->type );
		$this->assertSame( WP_TEMPLATE_PART_AREA_HEADER, $template_part->area );
		$this->assertEmpty( $template_part->modified );
	}

	/**
	 * @ticket 59325
	 */
	public function test_should_ignore_post_types_property_when_building_template_part() {
		$template = _build_block_template_result_from_file(
			array(
				'slug'      => 'header',
				'postTypes' => array( 'post' ),
				'path'      => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template_part'
		);

		$this->assertEmpty( $template->post_types );
	}

	/**
	 * @ticket 60506
	 */
	public function test_should_inject_hooked_block_into_template_part() {
		register_block_type(
			'tests/my-block',
			array(
				'block_hooks' => array(
					'core/paragraph' => 'after',
				),
			)
		);

		$template_part = _build_block_template_result_from_file(
			array(
				'slug'      => 'header',
				'postTypes' => array( 'post' ),
				'path'      => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template_part'
		);
		$this->assertStringEndsWith( '<!-- wp:tests/my-block /-->', $template_part->content );
	}

	/**
	 * @ticket 60506
	 * @ticket 60854
	 */
	public function test_should_injected_hooked_block_into_template_part_first_child() {
		register_block_type(
			'tests/my-block',
			array(
				'block_hooks' => array(
					'core/template-part' => 'first_child',
				),
			)
		);

		$template_part = _build_block_template_result_from_file(
			array(
				'slug'      => 'header',
				'postTypes' => array( 'post' ),
				'path'      => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template_part'
		);
		$this->assertStringStartsWith( '<!-- wp:tests/my-block /-->', $template_part->content );
	}

	/**
	 * @ticket 60506
	 * @ticket 60854
	 */
	public function test_should_injected_hooked_block_into_template_part_last_child() {
		register_block_type(
			'tests/my-block',
			array(
				'block_hooks' => array(
					'core/template-part' => 'last_child',
				),
			)
		);

		$template_part = _build_block_template_result_from_file(
			array(
				'slug'      => 'header',
				'postTypes' => array( 'post' ),
				'path'      => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template_part'
		);
		$this->assertStringEndsWith( '<!-- wp:tests/my-block /-->', $template_part->content );
	}

	/**
	 * Tests that template hierarchy files for a single post type or taxonomy are not custom templates.
	 *
	 * @dataProvider data_should_recognize_post_type_and_taxonomy_hierarchy_templates
	 *
	 * @param string $slug        Template slug.
	 * @param string $title       Expected title.
	 * @param string $description Expected description.
	 */
	public function test_should_recognize_post_type_and_taxonomy_hierarchy_templates( $slug, $title, $description ) {
		$template = _build_block_template_result_from_file(
			array(
				'slug' => $slug,
				'path' => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template'
		);

		$this->assertFalse( $template->is_custom, 'The template should not be a custom template.' );
		$this->assertSame( $title, $template->title, 'The template title does not match.' );
		$this->assertSame( $description, $template->description, 'The template description does not match.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_should_recognize_post_type_and_taxonomy_hierarchy_templates() {
		return array(
			'single post'     => array( 'single-post', 'Single item: Post', 'Displays a single item: Post.' ),
			'CPT archive'     => array( 'archive-book', 'Archive: Book', 'Displays an archive with the latest posts of type: Book.' ),
			'custom taxonomy' => array( 'taxonomy-genre', 'Genre Archives', 'Displays taxonomy: Genre.' ),
		);
	}

	/**
	 * Tests that slugs the template hierarchy does not use for a single post type or taxonomy stay custom templates.
	 *
	 * @dataProvider data_should_not_recognize_other_templates_as_hierarchy_templates
	 *
	 * @param string $slug Template slug.
	 */
	public function test_should_not_recognize_other_templates_as_hierarchy_templates( $slug ) {
		$template = _build_block_template_result_from_file(
			array(
				'slug' => $slug,
				'path' => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template'
		);

		$this->assertTrue( $template->is_custom, 'The template should be a custom template.' );
		$this->assertSame( $slug, $template->title, 'The template title should be its slug.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_should_not_recognize_other_templates_as_hierarchy_templates() {
		return array(
			'single page'             => array( 'single-page' ),
			'archive without archive' => array( 'archive-post' ),
			'category taxonomy'       => array( 'taxonomy-category' ),
		);
	}

	/**
	 * Tests that the slug is added to the title when another post type or taxonomy has the same name.
	 */
	public function test_should_add_slug_to_title_when_names_are_shared() {
		register_post_type(
			'novel',
			array(
				'public'      => true,
				'has_archive' => true,
				'labels'      => array(
					'name'          => 'Books',
					'singular_name' => 'Book',
				),
			)
		);
		register_taxonomy(
			'book_genre',
			'book',
			array(
				'public' => true,
				'labels' => array(
					'name'          => 'Genres',
					'singular_name' => 'Genre',
				),
			)
		);

		$titles = array();
		foreach ( array( 'single-book', 'archive-book', 'archive-novel', 'taxonomy-genre' ) as $slug ) {
			$titles[ $slug ] = _build_block_template_result_from_file(
				array(
					'slug' => $slug,
					'path' => DIR_TESTDATA . '/templates/template.html',
				),
				'wp_template'
			)->title;
		}

		$this->assertSame(
			array(
				'single-book'    => 'Single item: Book (book)',
				// A name equal to the slug, like "Book" for `book`, does not get the slug added.
				'archive-book'   => 'Archive: Book',
				'archive-novel'  => 'Archive: Book (novel)',
				'taxonomy-genre' => 'Genre Archives (genre)',
			),
			$titles
		);
	}

	/**
	 * Tests that a template declared in `customTemplates` in theme.json stays a custom template.
	 */
	public function test_should_keep_theme_json_custom_template_with_hierarchy_slug_custom() {
		$template = _build_block_template_result_from_file(
			array(
				'slug'      => 'single-book',
				'title'     => 'Featured Book',
				'postTypes' => array( 'book' ),
				'path'      => DIR_TESTDATA . '/templates/template.html',
			),
			'wp_template'
		);

		$this->assertTrue( $template->is_custom, 'The template should be a custom template.' );
		$this->assertSame( 'Featured Book', $template->title, 'The template title should come from theme.json.' );
	}
}
