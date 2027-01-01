<?php

/**
 * @group canonical
 * @group rewrite
 * @group feed
 */
class Tests_Canonical_CustomFeeds extends WP_Canonical_UnitTestCase {

	public function set_up() {
		parent::set_up();

		add_feed( 'json', '__return_null' );
		flush_rewrite_rules( false );
	}

	public function tear_down() {
		global $wp_rewrite;

		$wp_rewrite->feeds = array_values( array_diff( $wp_rewrite->feeds, array( 'json' ) ) );

		parent::tear_down();
	}

	/**
	 * @ticket 35794
	 *
	 * @dataProvider data_custom_feed_endings_are_stripped
	 *
	 * @param string $test_url Request URL.
	 * @param string $expected Expected canonical URL.
	 */
	public function test_custom_feed_endings_are_stripped( $test_url, $expected ) {
		$this->assertCanonical( $test_url, $expected, 35794 );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_custom_feed_endings_are_stripped() {
		return array(
			'site feed'          => array( '/feed/json/', '/feed/json/' ),
			'comments feed'      => array( '/comments/feed/json/', '/comments/feed/json/' ),
			'post comments feed' => array( '/2008/03/03/comment-test/feed/json/', '/2008/03/03/comment-test/feed/json/' ),
			'feed without base'  => array( '/json/', '/feed/json/' ),
			'query string feed'  => array( '/?feed=json', '/feed/json/' ),
		);
	}
}
