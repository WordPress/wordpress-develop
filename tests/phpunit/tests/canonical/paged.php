<?php
/**
 * @group canonical
 * @group rewrite
 * @group query
 */
class Tests_Canonical_Paged extends WP_Canonical_UnitTestCase {

	/**
	 * ID of a post split into three pages with <!--nextpage-->.
	 *
	 * @var int
	 */
	public static $paginated_post_id;

	/**
	 * ID of a post without <!--nextpage--> pagination.
	 *
	 * @var int
	 */
	public static $non_paginated_post_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		$para = 'This is a paragraph.
			This is a paragraph.
			This is a paragraph.';
		$next = '<!--nextpage-->';

		self::$paginated_post_id = $factory->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => "{$para}{$next}{$para}{$next}{$para}",
			)
		);

		self::$non_paginated_post_id = $factory->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => $para,
			)
		);
	}

	/**
	 * @dataProvider data_redirect_canonical_with_nextpage_pagination
	 *
	 * @param string $page          Page number to test, with trailing slash.
	 * @param string $expected_page Expected page number to be redirected to.
	 * @param int    $ticket        The ticket the test refers to.
	 */
	public function test_redirect_canonical_with_nextpage_pagination( $page, $expected_page, $ticket = 0 ) {
		$link = parse_url( get_permalink( self::$paginated_post_id ), PHP_URL_PATH );

		$this->assertCanonical( $link . $page, $link . $expected_page, $ticket );
	}

	/**
	 * Data provider for test_redirect_canonical_with_nextpage_pagination().
	 *
	 * @return array[] Test parameters {
	 *     @type string $page          Page number to test, with trailing slash.
	 *     @type string $expected_page Expected page number to be redirected to.
	 *     @type int    $ticket        The ticket the test refers to. Can be skipped if unknown.
	 * }
	 */
	public function data_redirect_canonical_with_nextpage_pagination() {
		return array(
			'page 0'            => array( '0/', '', 53362 ),
			'page 1'            => array( '1/', '', 53362 ),
			'existing page'     => array( '3/', '3/', 45337 ),
			'non-existing page' => array( '4/', '', 45337 ),
		);
	}

	/**
	 * @ticket 53362
	 *
	 * @dataProvider data_redirect_canonical_without_nextpage_pagination
	 *
	 * @param string $page Page number to test, with trailing slash.
	 */
	public function test_redirect_canonical_without_nextpage_pagination( $page ) {
		$link = parse_url( get_permalink( self::$non_paginated_post_id ), PHP_URL_PATH );

		$this->assertCanonical( $link . $page, $link, 53362 );
	}

	/**
	 * Data provider for test_redirect_canonical_without_nextpage_pagination().
	 *
	 * @return array[] Test parameters {
	 *     @type string $page Page number to test, with trailing slash.
	 * }
	 */
	public function data_redirect_canonical_without_nextpage_pagination() {
		return array(
			'page 0' => array( '0/' ),
			'page 1' => array( '1/' ),
			'page 2' => array( '2/' ),
		);
	}
}
