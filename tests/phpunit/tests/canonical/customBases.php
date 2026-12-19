<?php

/**
 * @group canonical
 * @group rewrite
 * @group query
 */
class Tests_Canonical_CustomBases extends WP_Canonical_UnitTestCase {

	public function set_up() {
		parent::set_up();
		global $wp_rewrite;
		$wp_rewrite->comments_base = 'kommentare';
		$wp_rewrite->feed_base     = 'flux';
		$wp_rewrite->init();
		$wp_rewrite->flush_rules();
	}

	public function tear_down() {
		global $wp_rewrite;
		$wp_rewrite->comments_base = 'comments';
		$wp_rewrite->feed_base     = 'feed';
		$wp_rewrite->init();
		$wp_rewrite->flush_rules();
		parent::tear_down();
	}

	/**
	 * @ticket 43274
	 *
	 * @dataProvider data_redirect_canonical_with_custom_bases
	 */
	public function test_redirect_canonical_with_custom_bases( $test_url, $expected ) {
		$this->assertCanonical( $test_url, $expected, 43274 );
	}

	public static function data_redirect_canonical_with_custom_bases() {
		return array(
			'comments feed query var'             => array( '/?feed=comments-rss2', '/kommentare/feed/' ),
			'comments atom feed query var'        => array( '/?feed=comments-atom', '/kommentare/flux/atom/' ),
			'canonical comments atom feed'        => array( '/kommentare/flux/atom/', '/kommentare/flux/atom/' ),
			'atom feed query var'                 => array( '/?feed=atom', '/flux/atom/' ),
			'canonical atom feed'                 => array( '/flux/atom/', '/flux/atom/' ),
			'singular comments atom feed'         => array( '/2008/03/03/comment-test/?feed=comments-atom', '/2008/03/03/comment-test/flux/atom/' ),
			'default feed keeps the feed segment' => array( '/?feed=rss2', '/feed/' ),
		);
	}
}
