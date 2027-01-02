<?php

/**
 * @group wp
 * @group sitemaps
 *
 * @covers WP::handle_404
 */
class Wp_Handle404_Test extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		/*
		 * Priming the server re-registers the sitemap query vars. tear_down()
		 * replaces the $wp global with a fresh WP instance, which carries only
		 * the built-in public query vars, and nulls $GLOBALS['wp_sitemaps'] so
		 * that this call re-runs WP_Sitemaps::init() and adds them back.
		 */
		wp_sitemaps_get_server();
	}

	/**
	 * A sitemap request must not be turned into a 404 by an empty main query.
	 *
	 * Whether the sitemap exists is decided later by WP_Sitemaps::render_sitemaps(),
	 * so some of these URLs still 404 in a full request, just not from here.
	 *
	 * @ticket 65945
	 *
	 * @dataProvider data_sitemap_requests
	 *
	 * @param non-falsy-string $url Sitemap URL to request.
	 */
	public function test_sitemap_requests_should_not_be_404ed_by_an_empty_main_query( string $url ) {
		$this->go_to( home_url( $url ) );

		$this->assertTrue( is_sitemap(), 'The request should be recognized as a sitemap request.' );
		$this->assertFalse( is_404(), 'WP::handle_404() should not have set a 404.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ non-falsy-string }>
	 */
	public static function data_sitemap_requests(): array {
		return array(
			'index'                     => array( '/?sitemap=index' ),
			'posts provider'            => array( '/?sitemap=posts&sitemap-subtype=post' ),
			'posts provider, paged'     => array( '/?sitemap=posts&sitemap-subtype=post&paged=2' ),
			'pages provider, paged'     => array( '/?sitemap=posts&sitemap-subtype=page&paged=2' ),
			'taxonomies provider'       => array( '/?sitemap=taxonomies&sitemap-subtype=category' ),
			'taxonomies provider,paged' => array( '/?sitemap=taxonomies&sitemap-subtype=category&paged=3' ),
			'users provider, paged'     => array( '/?sitemap=users&paged=2' ),
		);
	}

	/**
	 * A legacy sitemap stylesheet query var must not bypass 404 handling.
	 *
	 * @ticket 65945
	 */
	public function test_legacy_sitemap_stylesheet_query_var_does_not_bypass_404() {
		global $wp;

		$public_query_vars = $wp->public_query_vars;
		$wp->add_query_var( 'sitemap-stylesheet' );

		$this->go_to( home_url( '/this-page-does-not-exist/?sitemap-stylesheet=sitemap' ) );
		$wp->public_query_vars = $public_query_vars;

		$this->assertTrue( is_404(), 'A legacy sitemap stylesheet query var should not bypass 404 handling.' );
	}

	/**
	 * A genuinely unknown URL must still 404.
	 *
	 * @ticket 65945
	 */
	public function test_non_sitemap_request_should_still_404() {
		$this->go_to( home_url( '/this-page-does-not-exist/' ) );

		$this->assertFalse( is_sitemap(), 'The request should not be a sitemap request.' );
		$this->assertTrue( is_404(), 'An unknown URL should still be a 404.' );
	}

	/**
	 * An unregistered sitemap provider must not be turned into a 404 here.
	 *
	 * render_sitemaps() sends that status itself, covered in Tests_Sitemaps_Sitemaps.
	 *
	 * @ticket 65945
	 */
	public function test_unregistered_sitemap_provider_should_not_404_in_handle_404() {
		$this->go_to( home_url( '/?sitemap=this-provider-does-not-exist' ) );

		$this->assertTrue( is_sitemap(), 'The request should be recognized as a sitemap request.' );
		$this->assertFalse( is_404(), 'WP::handle_404() should not have set a 404.' );
	}

	/**
	 * A `page` query variable that is not a string must not cause a fatal error.
	 *
	 * @ticket 66986
	 *
	 * @dataProvider data_paginated_post_requests
	 *
	 * @param string $query_string Query string to append to the post's URL.
	 * @param bool   $expected_404 Whether the request is expected to be a 404.
	 */
	public function test_page_query_var_for_paginated_post( string $query_string, bool $expected_404 ) {
		$post_id = self::factory()->post->create(
			array(
				'post_content' => 'Page 1<!--nextpage-->Page 2',
			)
		);

		$this->go_to( home_url( "/?p={$post_id}{$query_string}" ) );

		$this->assertSame( $expected_404, is_404() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ string, bool }>
	 */
	public static function data_paginated_post_requests(): array {
		return array(
			'no page'             => array( '', false ),
			'existing page'       => array( '&page=2', false ),
			'page out of range'   => array( '&page=3', true ),
			'page as an array'    => array( '&page[]=a', true ),
			'page as a 2-d array' => array( '&page[0][]=2', true ),
		);
	}

	/**
	 * A `page` query variable that is not a string is a 404 for a post without pagination,
	 * the same as any other page number.
	 *
	 * @ticket 66986
	 */
	public function test_page_query_var_as_array_for_post_without_pagination() {
		$post_id = self::factory()->post->create(
			array(
				'post_content' => 'Page 1',
			)
		);

		$this->go_to( home_url( "/?p={$post_id}&page[]=a" ) );

		$this->assertTrue( is_404() );
	}
}
