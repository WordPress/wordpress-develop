<?php
/**
 * Tests for the Block Templates abstraction layer.
 *
 * @package WordPress
 *
 * @group block-templates
 */
class Tests_Block_Template_Utils extends WP_UnitTestCase {

	/**
	 * Temporary files created by the test.
	 *
	 * @var string[]
	 */
	private $temp_files = array();

	const TEST_THEME = 'block-theme';

	private static $template_post;
	private static $template_part_post;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		/*
		 * Set up a template post corresponding to a different theme.
		 * We do this to ensure resolution and slug creation works as expected,
		 * even with another post of that same name present for another theme.
		 */
		self::$template_post = $factory->post->create_and_get(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => 'my_template',
				'post_title'   => 'My Template',
				'post_content' => 'Content',
				'post_excerpt' => 'Description of my template',
				'tax_input'    => array(
					'wp_theme' => array(
						'this-theme-should-not-resolve',
					),
				),
			)
		);

		wp_set_post_terms( self::$template_post->ID, 'this-theme-should-not-resolve', 'wp_theme' );

		// Set up template post.
		self::$template_post = $factory->post->create_and_get(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => 'my_template',
				'post_title'   => 'My Template',
				'post_content' => 'Content',
				'post_excerpt' => 'Description of my template',
				'tax_input'    => array(
					'wp_theme' => array(
						self::TEST_THEME,
					),
				),
			)
		);

		wp_set_post_terms( self::$template_post->ID, self::TEST_THEME, 'wp_theme' );

		// Set up template part post.
		self::$template_part_post = $factory->post->create_and_get(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'my_template_part',
				'post_title'   => 'My Template Part',
				'post_content' => 'Content',
				'post_excerpt' => 'Description of my template part',
				'tax_input'    => array(
					'wp_theme'              => array(
						self::TEST_THEME,
					),
					'wp_template_part_area' => array(
						WP_TEMPLATE_PART_AREA_HEADER,
					),
				),
			)
		);

		wp_set_post_terms( self::$template_part_post->ID, WP_TEMPLATE_PART_AREA_HEADER, 'wp_template_part_area' );
		wp_set_post_terms( self::$template_part_post->ID, self::TEST_THEME, 'wp_theme' );
	}

	public static function wpTearDownAfterClass() {
		wp_delete_post( self::$template_post->ID );
	}

	/**
	 * Original stylesheet before the test switches themes.
	 *
	 * @var string
	 */
	private $original_stylesheet;

	public function set_up() {
		parent::set_up();
		$this->original_stylesheet = get_stylesheet();
		switch_theme( self::TEST_THEME );
	}

	/**
	 * Tear down after each test.
	 *
	 * @since 6.5.0
	 */
	public function tear_down() {
		foreach ( array_reverse( $this->temp_files ) as $temp_file ) {
			// Cleanup is best effort and must not mask test failures.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $temp_file );
		}
		$this->temp_files = array();

		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'tests/hooked-block' ) ) {
			unregister_block_type( 'tests/hooked-block' );
		}

		if ( get_stylesheet() !== $this->original_stylesheet ) {
			switch_theme( $this->original_stylesheet );
		}

		parent::tear_down();
	}

	/**
	 * @ticket 59338
	 *
	 * @covers ::_inject_theme_attribute_in_template_part_block
	 */
	public function test_inject_theme_attribute_in_template_part_block() {
		$template_part_block = array(
			'blockName'    => 'core/template-part',
			'attrs'        => array(
				'slug'      => 'header',
				'align'     => 'full',
				'tagName'   => 'header',
				'className' => 'site-header',
			),
			'innerHTML'    => '',
			'innerContent' => array(),
			'innerBlocks'  => array(),
		);

		_inject_theme_attribute_in_template_part_block( $template_part_block );
		$expected = array(
			'blockName'    => 'core/template-part',
			'attrs'        => array(
				'slug'      => 'header',
				'align'     => 'full',
				'tagName'   => 'header',
				'className' => 'site-header',
				'theme'     => get_stylesheet(),
			),
			'innerHTML'    => '',
			'innerContent' => array(),
			'innerBlocks'  => array(),
		);
		$this->assertSame(
			$expected,
			$template_part_block,
			'`theme` attribute was not correctly injected in template part block.'
		);
	}

	/**
	 * @ticket 59338
	 *
	 * @covers ::_inject_theme_attribute_in_template_part_block
	 */
	public function test_not_inject_theme_attribute_in_template_part_block_theme_attribute_exists() {
		$template_part_block = array(
			'blockName'    => 'core/template-part',
			'attrs'        => array(
				'slug'      => 'header',
				'align'     => 'full',
				'tagName'   => 'header',
				'className' => 'site-header',
				'theme'     => 'fake-theme',
			),
			'innerHTML'    => '',
			'innerContent' => array(),
			'innerBlocks'  => array(),
		);

		$expected = $template_part_block;
		_inject_theme_attribute_in_template_part_block( $template_part_block );
		$this->assertSame(
			$expected,
			$template_part_block,
			'Existing `theme` attribute in template part block was not respected by attribute injection.'
		);
	}

	/**
	 * @ticket 59338
	 *
	 * @covers ::_inject_theme_attribute_in_template_part_block
	 */
	public function test_not_inject_theme_attribute_non_template_part_block() {
		$non_template_part_block = array(
			'blockName'    => 'core/post-content',
			'attrs'        => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
			'innerBlocks'  => array(),
		);

		$expected = $non_template_part_block;
		_inject_theme_attribute_in_template_part_block( $non_template_part_block );
		$this->assertSame(
			$expected,
			$non_template_part_block,
			'`theme` attribute injection modified non-template-part block.'
		);
	}

	/**
	 * @ticket 59452
	 *
	 * @covers ::_inject_theme_attribute_in_block_template_content
	 *
	 * @expectedDeprecated _inject_theme_attribute_in_block_template_content
	 */
	public function test_inject_theme_attribute_in_block_template_content() {
		$theme                           = get_stylesheet();
		$content_without_theme_attribute = '<!-- wp:template-part {"slug":"header","align":"full", "tagName":"header","className":"site-header"} /-->';
		$template_content                = _inject_theme_attribute_in_block_template_content(
			$content_without_theme_attribute,
			$theme
		);
		$expected                        = sprintf(
			'<!-- wp:template-part {"slug":"header","align":"full","tagName":"header","className":"site-header","theme":"%s"} /-->',
			get_stylesheet()
		);
		$this->assertSame( $expected, $template_content );

		$content_without_theme_attribute_nested = '<!-- wp:group --><!-- wp:template-part {"slug":"header","align":"full", "tagName":"header","className":"site-header"} /--><!-- /wp:group -->';
		$template_content                       = _inject_theme_attribute_in_block_template_content(
			$content_without_theme_attribute_nested,
			$theme
		);
		$expected                               = sprintf(
			'<!-- wp:group --><!-- wp:template-part {"slug":"header","align":"full","tagName":"header","className":"site-header","theme":"%s"} /--><!-- /wp:group -->',
			get_stylesheet()
		);
		$this->assertSame( $expected, $template_content );

		// Does not inject theme when there is an existing theme attribute.
		$content_with_existing_theme_attribute = '<!-- wp:template-part {"slug":"header","theme":"fake-theme","align":"full", "tagName":"header","className":"site-header"} /-->';
		$template_content                      = _inject_theme_attribute_in_block_template_content(
			$content_with_existing_theme_attribute,
			$theme
		);
		$this->assertSame( $content_with_existing_theme_attribute, $template_content );

		// Does not inject theme when there is no template part.
		$content_with_no_template_part = '<!-- wp:post-content /-->';
		$template_content              = _inject_theme_attribute_in_block_template_content(
			$content_with_no_template_part,
			$theme
		);
		$this->assertSame( $content_with_no_template_part, $template_content );
	}

	/**
	 * @ticket 54448
	 * @ticket 59460
	 *
	 * @dataProvider data_remove_theme_attribute_in_block_template_content
	 *
	 * @expectedDeprecated _remove_theme_attribute_in_block_template_content
	 */
	public function test_remove_theme_attribute_in_block_template_content( $template_content, $expected ) {
		$this->assertSame( $expected, _remove_theme_attribute_in_block_template_content( $template_content ) );
	}

	/**
	 * @ticket 59460
	 *
	 * @covers ::_remove_theme_attribute_from_template_part_block
	 * @covers ::traverse_and_serialize_blocks
	 *
	 * @dataProvider data_remove_theme_attribute_in_block_template_content
	 *
	 * @param string $template_content The template markup.
	 * @param string $expected         The expected markup after removing the theme attribute from Template Part blocks.
	 */
	public function test_remove_theme_attribute_from_template_part_block( $template_content, $expected ) {
		$template_content_parsed_blocks = parse_blocks( $template_content );

		$this->assertSame(
			$expected,
			traverse_and_serialize_blocks(
				$template_content_parsed_blocks,
				'_remove_theme_attribute_from_template_part_block'
			)
		);
	}

	public static function data_remove_theme_attribute_in_block_template_content() {
		return array(
			array(
				'<!-- wp:template-part {"slug":"header","theme":"tt1-blocks","align":"full","tagName":"header","className":"site-header"} /-->',
				'<!-- wp:template-part {"slug":"header","align":"full","tagName":"header","className":"site-header"} /-->',
			),
			array(
				'<!-- wp:group --><!-- wp:template-part {"slug":"header","theme":"tt1-blocks","align":"full","tagName":"header","className":"site-header"} /--><!-- /wp:group -->',
				'<!-- wp:group --><!-- wp:template-part {"slug":"header","align":"full","tagName":"header","className":"site-header"} /--><!-- /wp:group -->',
			),
			// Does not modify content when there is no existing theme attribute.
			array(
				'<!-- wp:template-part {"slug":"header","align":"full","tagName":"header","className":"site-header"} /-->',
				'<!-- wp:template-part {"slug":"header","align":"full","tagName":"header","className":"site-header"} /-->',
			),
			// Does not remove theme when there is no template part.
			array(
				'<!-- wp:post-content /-->',
				'<!-- wp:post-content /-->',
			),
		);
	}

	/**
	 * Tests that a skip link is added and a MAIN element without an ID receives the default ID.
	 *
	 * @ticket 64361
	 *
	 * @covers ::_block_template_add_skip_link
	 */
	public function test_block_template_add_skip_link_inserts_link_and_adds_main_id_when_missing() {
		$template_html = '<div class="wp-site-blocks"><main>Content</main></div>';
		$expected      =
			'<a class="skip-link screen-reader-text" id="wp-skip-link" href="#wp--skip-link--target">Skip to content</a>' .
			'<div class="wp-site-blocks"><main id="wp--skip-link--target">Content</main></div>';

		$this->assertEqualHTML( $expected, _block_template_add_skip_link( $template_html ) );
	}

	/**
	 * Tests that an existing MAIN ID is reused for the skip link.
	 *
	 * @ticket 64361
	 *
	 * @covers ::_block_template_add_skip_link
	 */
	public function test_block_template_add_skip_link_uses_existing_main_id() {
		$template_html = '<div class="wp-site-blocks"><main id="custom-id">Content</main></div>';
		$expected      =
			'<a class="skip-link screen-reader-text" id="wp-skip-link" href="#custom-id">Skip to content</a>' .
			'<div class="wp-site-blocks"><main id="custom-id">Content</main></div>';

		$this->assertEqualHTML( $expected, _block_template_add_skip_link( $template_html ) );
	}

	/**
	 * Tests that a boolean MAIN ID is treated as missing and replaced with the default.
	 *
	 * @ticket 64361
	 *
	 * @covers ::_block_template_add_skip_link
	 */
	public function test_block_template_add_skip_link_handles_boolean_main_id() {
		$template_html = '<div class="wp-site-blocks"><main id>Content</main></div>';
		$expected      =
			'<a class="skip-link screen-reader-text" id="wp-skip-link" href="#wp--skip-link--target">Skip to content</a>' .
			'<div class="wp-site-blocks"><main id="wp--skip-link--target">Content</main></div>';

		$this->assertEqualHTML( $expected, _block_template_add_skip_link( $template_html ) );
	}

	/**
	 * Tests that a MAIN ID containing whitespace is preserved and used for the skip link.
	 *
	 * @ticket 64361
	 *
	 * @covers ::_block_template_add_skip_link
	 */
	public function test_block_template_add_skip_link_preserves_whitespace_main_id() {
		$template_html = '<div class="wp-site-blocks"><main id=" my-id ">Content</main></div>';
		$expected      =
			'<a class="skip-link screen-reader-text" id="wp-skip-link" href="#%20my-id%20">Skip to content</a>' .
			'<div class="wp-site-blocks"><main id=" my-id ">Content</main></div>';

		$this->assertEqualHTML( $expected, _block_template_add_skip_link( $template_html ) );
	}

	/**
	 * Tests that no changes are made when there is no MAIN element.
	 *
	 * @ticket 64361
	 *
	 * @covers ::_block_template_add_skip_link
	 */
	public function test_block_template_add_skip_link_does_not_modify_when_main_missing() {
		$template_html = '<div class="wp-site-blocks"><div>Content</div></div>';

		$this->assertSame( $template_html, _block_template_add_skip_link( $template_html ) );
	}

	/**
	 * Should retrieve the template from the theme files.
	 */
	public function test_get_block_template_from_file() {
		$id       = get_stylesheet() . '//' . 'index';
		$template = get_block_template( $id, 'wp_template' );
		$this->assertSame( $id, $template->id );
		$this->assertSame( get_stylesheet(), $template->theme );
		$this->assertSame( 'index', $template->slug );
		$this->assertSame( 'publish', $template->status );
		$this->assertSame( 'theme', $template->source );
		$this->assertSame( 'wp_template', $template->type );

		// Test template parts.
		$id       = get_stylesheet() . '//' . 'small-header';
		$template = get_block_template( $id, 'wp_template_part' );
		$this->assertSame( $id, $template->id );
		$this->assertSame( get_stylesheet(), $template->theme );
		$this->assertSame( 'small-header', $template->slug );
		$this->assertSame( 'publish', $template->status );
		$this->assertSame( 'theme', $template->source );
		$this->assertSame( 'wp_template_part', $template->type );
		$this->assertSame( WP_TEMPLATE_PART_AREA_HEADER, $template->area );
	}

	/**
	 * Should retrieve the template from the CPT.
	 */
	public function test_get_block_template_from_post() {
		$id       = get_stylesheet() . '//' . 'my_template';
		$template = get_block_template( $id, 'wp_template' );
		$this->assertSame( $id, $template->id );
		$this->assertSame( get_stylesheet(), $template->theme );
		$this->assertSame( 'my_template', $template->slug );
		$this->assertSame( 'publish', $template->status );
		$this->assertSame( 'custom', $template->source );
		$this->assertSame( 'wp_template', $template->type );

		// Test template parts.
		$id       = get_stylesheet() . '//' . 'my_template_part';
		$template = get_block_template( $id, 'wp_template_part' );
		$this->assertSame( $id, $template->id );
		$this->assertSame( get_stylesheet(), $template->theme );
		$this->assertSame( 'my_template_part', $template->slug );
		$this->assertSame( 'publish', $template->status );
		$this->assertSame( 'custom', $template->source );
		$this->assertSame( 'wp_template_part', $template->type );
		$this->assertSame( WP_TEMPLATE_PART_AREA_HEADER, $template->area );
	}

	/**
	 * Should flatten nested blocks
	 */
	public function test_flatten_blocks() {
		$content_template_part_inside_group = '<!-- wp:group --><!-- wp:template-part {"slug":"header"} /--><!-- /wp:group -->';
		$blocks                             = parse_blocks( $content_template_part_inside_group );
		$actual                             = _flatten_blocks( $blocks );
		$expected                           = array( $blocks[0], $blocks[0]['innerBlocks'][0] );
		$this->assertSame( $expected, $actual );

		$content_template_part_inside_group_inside_group = '<!-- wp:group --><!-- wp:group --><!-- wp:template-part {"slug":"header"} /--><!-- /wp:group --><!-- /wp:group -->';
		$blocks   = parse_blocks( $content_template_part_inside_group_inside_group );
		$actual   = _flatten_blocks( $blocks );
		$expected = array( $blocks[0], $blocks[0]['innerBlocks'][0], $blocks[0]['innerBlocks'][0]['innerBlocks'][0] );
		$this->assertSame( $expected, $actual );

		$content_without_inner_blocks = '<!-- wp:group /-->';
		$blocks                       = parse_blocks( $content_without_inner_blocks );
		$actual                       = _flatten_blocks( $blocks );
		$expected                     = array( $blocks[0] );
		$this->assertSame( $expected, $actual );
	}

	/**
	 * Should generate block templates export file.
	 *
	 * @ticket 54448
	 * @requires extension zip
	 */
	public function test_wp_generate_block_templates_export_file() {
		$filename = wp_generate_block_templates_export_file();
		if ( is_string( $filename ) ) {
			$this->temp_files[] = $filename;
		}

		$this->assertFileExists( $filename, 'zip file is created at the specified path' );
		$this->assertGreaterThan( 0, filesize( $filename ), 'zip file is larger than 0 bytes' );

		// Open ZIP file and make sure the directories exist.
		$zip = new ZipArchive();
		$zip->open( $filename );
		$has_theme_json               = $zip->locateName( 'theme.json' ) !== false;
		$has_block_templates_dir      = $zip->locateName( 'templates/' ) !== false;
		$has_block_template_parts_dir = $zip->locateName( 'parts/' ) !== false;
		$this->assertTrue( $has_theme_json, 'theme.json exists' );
		$this->assertTrue( $has_block_templates_dir, 'theme/templates directory exists' );
		$this->assertTrue( $has_block_template_parts_dir, 'theme/parts directory exists' );

		// ZIP file contains at least one HTML file.
		$has_html_files = false;
		$num_files      = $zip->numFiles;
		for ( $i = 0; $i < $num_files; $i++ ) {
			$entry_name = $zip->getNameIndex( $i );
			if ( '.html' === substr( $entry_name, -5 ) ) {
				$has_html_files = true;
				break;
			}
		}
		$this->assertTrue( $has_html_files, 'contains at least one html file' );

		$zip->close();
	}

	/**
	 * Tests that template parts strip the "theme" attribute from nested template parts when exported.
	 *
	 * @covers ::wp_generate_block_templates_export_file
	 * @requires extension zip
	 */
	public function test_wp_generate_block_templates_export_file_strips_theme_attribute_from_template_parts() {
		$current_theme = get_stylesheet();

		$template_part_id = wp_insert_post(
			array(
				'post_type'    => 'wp_template_part',
				'post_status'  => 'publish',
				'post_title'   => 'Test Template Part With Nested Part',
				'post_name'    => 'test-nested-part',
				'post_content' => '<!-- wp:template-part {"slug":"inner-part","theme":"old-theme","area":"header"} /-->',
			),
			true
		);
		$this->assertNotWPError( $template_part_id );

		wp_set_post_terms( $template_part_id, array( $current_theme ), 'wp_theme' );
		wp_set_post_terms( $template_part_id, array( 'header' ), 'wp_template_part_area' );

		$filename = wp_generate_block_templates_export_file();
		$this->assertNotWPError( $filename );
		$this->assertFileExists( $filename );

		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $filename ) );

		$part_content = $zip->getFromName( 'parts/test-nested-part.html' );
		$zip->close();

		unlink( $filename );
		wp_delete_post( $template_part_id, true );

		$this->assertNotEmpty( $part_content );
		$this->assertStringNotContainsString( '"theme":', $part_content );
		$this->assertStringContainsString( '<!-- wp:template-part {"slug":"inner-part","area":"header"} /-->', $part_content );
	}
}
