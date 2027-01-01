<?php
/**
 * @group canonical
 * @group rewrite
 * @group query
 */
class Tests_Canonical_Paged extends WP_Canonical_UnitTestCase {

	public function test_redirect_canonical_with_nextpage_pagination() {
		$para = 'This is a paragraph.
			This is a paragraph.
			This is a paragraph.';
		$next = '<!--nextpage-->';

		$post_id = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => "{$para}{$next}{$para}{$next}{$para}",
			)
		);

		$link = parse_url( get_permalink( $post_id ), PHP_URL_PATH );

		// Existing page should be displayed as is.
		$this->assertCanonical( $link . '3/', $link . '3/' );
		// Non-existing page should redirect to the permalink.
		$this->assertCanonical( $link . '4/', $link );
	}

	/**
	 * Tests that paginated term archives keep a term slug that matches a feed name.
	 *
	 * @ticket 46061
	 *
	 * @dataProvider data_paged_term_archive_keeps_feed_named_slug
	 *
	 * @param string $taxonomy  Taxonomy of the term.
	 * @param string $slug      Term slug.
	 * @param string $test_url  Requested URL.
	 * @param string $expected  Expected canonical URL.
	 */
	public function test_paged_term_archive_keeps_feed_named_slug( $taxonomy, $slug, $test_url, $expected ) {
		update_option( 'posts_per_page', 1 );

		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'slug'     => $slug,
			)
		);
		foreach ( self::factory()->post->create_many( 2 ) as $post_id ) {
			wp_set_object_terms( $post_id, $term_id, $taxonomy );
		}

		$this->assertCanonical( $test_url, $expected );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_paged_term_archive_keeps_feed_named_slug() {
		return array(
			'tag feed, page 2'         => array( 'post_tag', 'feed', '/tag/feed/page/2/', '/tag/feed/page/2/' ),
			'tag rss, page 2'          => array( 'post_tag', 'rss', '/tag/rss/page/2/', '/tag/rss/page/2/' ),
			'tag rss2, page 2'         => array( 'post_tag', 'rss2', '/tag/rss2/page/2/', '/tag/rss2/page/2/' ),
			'tag rdf, page 2'          => array( 'post_tag', 'rdf', '/tag/rdf/page/2/', '/tag/rdf/page/2/' ),
			'tag atom, page 2'         => array( 'post_tag', 'atom', '/tag/atom/page/2/', '/tag/atom/page/2/' ),
			'category atom, page 2'    => array( 'category', 'atom', '/category/atom/page/2/', '/category/atom/page/2/' ),
			'tag rss, page 1'          => array( 'post_tag', 'rss', '/tag/rss/page/1/', '/tag/rss/' ),
			'tag rss, paged query var' => array( 'post_tag', 'rss', '/tag/rss/?paged=2', '/tag/rss/page/2/' ),
		);
	}
}
