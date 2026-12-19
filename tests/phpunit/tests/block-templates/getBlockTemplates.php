<?php

require_once __DIR__ . '/base.php';

/**
 * @group block-templates
 * @covers ::get_block_templates
 */
class Tests_Block_Templates_GetBlockTemplates extends WP_Block_Templates_UnitTestCase {

	/**
	 * Whether the theme already supported block templates before the test added it.
	 *
	 * @var bool
	 */
	private $had_block_templates_support;

	public function set_up() {
		parent::set_up();

		/*
		 * `wp_enable_block_templates()` runs on `after_setup_theme`, which does
		 * not run again for the theme the test case switches to, so the support
		 * it would have added is added here instead.
		 */
		$this->had_block_templates_support = current_theme_supports( 'block-templates' );
		add_theme_support( 'block-templates' );
	}

	public function tear_down() {
		if ( ! $this->had_block_templates_support ) {
			remove_theme_support( 'block-templates' );
		}

		parent::tear_down();
	}

	/**
	 * Removes the page only `page-home` template from the templates a page can use.
	 *
	 * @param string[] $templates Templates the post type can use, keyed by slug.
	 * @param WP_Theme $theme     The theme.
	 * @param WP_Post  $post      The post being edited, or null.
	 * @param string   $post_type Post type the templates are for.
	 * @return string[] The templates the post type can use.
	 */
	public function remove_page_home_template( $templates, $theme, $post, $post_type ) {
		if ( 'page' === $post_type ) {
			unset( $templates['page-home'] );
		}

		return $templates;
	}

	/**
	 * Removes the `custom-hero-template` template, which every post type can use,
	 * from the templates a page can use.
	 *
	 * @param string[] $templates Templates the post type can use, keyed by slug.
	 * @param WP_Theme $theme     The theme.
	 * @param WP_Post  $post      The post being edited, or null.
	 * @param string   $post_type Post type the templates are for.
	 * @return string[] The templates the post type can use.
	 */
	public function remove_hero_template_from_pages( $templates, $theme, $post, $post_type ) {
		if ( 'page' === $post_type ) {
			unset( $templates['custom-hero-template'] );
		}

		return $templates;
	}

	/**
	 * Returns the slugs of the given templates.
	 *
	 * @param WP_Block_Template[] $templates The templates.
	 * @return string[] Their slugs.
	 */
	private function get_slugs( $templates ) {
		return wp_list_pluck( $templates, 'slug' );
	}

	/**
	 * @ticket 66898
	 */
	public function test_drops_a_template_the_theme_templates_filter_removed() {
		$slugs = $this->get_slugs( get_block_templates( array( 'post_type' => 'page' ) ) );
		$this->assertContains( 'page-home', $slugs, 'The template should be offered before the filter removes it.' );

		add_filter( 'theme_templates', array( $this, 'remove_page_home_template' ), 10, 4 );

		$slugs = $this->get_slugs( get_block_templates( array( 'post_type' => 'page' ) ) );
		$this->assertNotContains( 'page-home', $slugs, 'The template the filter removed should not be offered.' );
	}

	/**
	 * @ticket 66898
	 */
	public function test_applies_the_theme_templates_filter_per_post_type() {
		add_filter( 'theme_templates', array( $this, 'remove_hero_template_from_pages' ), 10, 4 );

		$slugs = $this->get_slugs( get_block_templates( array( 'post_type' => 'page' ) ) );
		$this->assertNotContains( 'custom-hero-template', $slugs, 'The template should not be offered for the post type the filter removed it for.' );

		$slugs = $this->get_slugs( get_block_templates( array( 'post_type' => 'post' ) ) );
		$this->assertContains( 'custom-hero-template', $slugs, 'The template should still be offered for a post type the filter left alone.' );
	}

	/**
	 * A query without a post type asks for every template rather than the ones a
	 * post can use, as the site editor's template list does, so the filter does
	 * not apply to it.
	 *
	 * @ticket 66898
	 */
	public function test_leaves_a_query_without_a_post_type_alone() {
		add_filter( 'theme_templates', array( $this, 'remove_page_home_template' ), 10, 4 );

		$slugs = $this->get_slugs( get_block_templates() );
		$this->assertContains( 'page-home', $slugs, 'A query without a post type should return every template.' );
	}

	/**
	 * A template the filter adds without a template file behind it still cannot be
	 * offered, because there is no `WP_Block_Template` to return for it. The list
	 * should be left as it was rather than gaining an entry for it.
	 *
	 * @ticket 66898
	 */
	public function test_ignores_a_template_the_theme_templates_filter_added() {
		$expected = $this->get_slugs( get_block_templates( array( 'post_type' => 'page' ) ) );

		add_filter(
			'theme_templates',
			static function ( $templates ) {
				$templates['no-such-template'] = 'No such template';

				return $templates;
			}
		);

		$actual = $this->get_slugs( get_block_templates( array( 'post_type' => 'page' ) ) );
		$this->assertSame( $expected, $actual, 'A template the filter added should not change the list.' );
	}

	/**
	 * `WP_Theme::get_post_templates()` and `WP_Theme::get_page_templates()` both
	 * query the block templates again, so a request with nothing hooked to the
	 * filter should not reach them.
	 *
	 * @ticket 66898
	 */
	public function test_does_not_query_the_templates_again_when_no_filter_is_registered() {
		$calls = 0;

		add_filter(
			'get_block_templates',
			static function ( $query_result ) use ( &$calls ) {
				++$calls;

				return $query_result;
			},
			1
		);

		get_block_templates( array( 'post_type' => 'page' ) );

		$this->assertSame( 1, $calls, 'The templates should be queried once when no filter is registered.' );
	}

	/**
	 * A callback on the filter is free to query the templates of a post type
	 * itself. That query must not run the filters again, which would not end.
	 *
	 * @ticket 66898
	 */
	public function test_a_filter_that_queries_the_templates_does_not_run_again() {
		$depth = 0;

		add_filter(
			'theme_templates',
			static function ( $templates ) use ( &$depth ) {
				++$depth;

				// Bail out rather than recurse without end if the guard regresses.
				if ( $depth < 5 ) {
					get_block_templates( array( 'post_type' => 'page' ) );
				}

				return $templates;
			}
		);

		get_block_templates( array( 'post_type' => 'page' ) );

		$this->assertSame( 1, $depth, 'The filter should not run again for the query its own callback makes.' );
	}
}
