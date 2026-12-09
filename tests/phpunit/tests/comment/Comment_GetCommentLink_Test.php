<?php

/**
 * @group comment
 *
 * @covers ::get_comment_link
 */
class Comment_GetCommentLink_Test extends WP_UnitTestCase {
	protected static $p;
	protected static $comments = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		$now     = time();
		self::$p = $factory->post->create();

		self::$comments[] = $factory->comment->create(
			array(
				'comment_post_ID'  => self::$p,
				'comment_content'  => '1',
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 100 ),
			)
		);
		self::$comments[] = $factory->comment->create(
			array(
				'comment_post_ID'  => self::$p,
				'comment_content'  => '2',
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 200 ),
			)
		);
		self::$comments[] = $factory->comment->create(
			array(
				'comment_post_ID'  => self::$p,
				'comment_content'  => '3',
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 300 ),
			)
		);
		self::$comments[] = $factory->comment->create(
			array(
				'comment_post_ID'  => self::$p,
				'comment_content'  => '4',
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 400 ),
			)
		);
		self::$comments[] = $factory->comment->create(
			array(
				'comment_post_ID'  => self::$p,
				'comment_content'  => '4',
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 500 ),
			)
		);
		self::$comments[] = $factory->comment->create(
			array(
				'comment_post_ID'  => self::$p,
				'comment_content'  => '4',
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 600 ),
			)
		);
	}

	public function set_up() {
		parent::set_up();

		$this->set_permalink_structure( '' );
	}

	/**
	 * @ticket 34068
	 */
	public function test_default_comments_page_newest_default_page_should_have_cpage() {
		update_option( 'page_comments', 1 );
		update_option( 'default_comments_page', 'newest' );
		update_option( 'comments_per_page', 2 );

		$found = get_comment_link( self::$comments[1] );

		$this->assertStringContainsString( 'cpage=3', $found );
	}

	/**
	 * @ticket 34068
	 */
	public function test_default_comments_page_newest_middle_page_should_have_cpage() {
		update_option( 'page_comments', 1 );
		update_option( 'default_comments_page', 'newest' );
		update_option( 'comments_per_page', 2 );

		$found = get_comment_link( self::$comments[3] );

		$this->assertStringContainsString( 'cpage=2', $found );
	}

	/**
	 * @ticket 34068
	 */
	public function test_default_comments_page_newest_last_page_should_have_cpage() {
		update_option( 'page_comments', 1 );
		update_option( 'default_comments_page', 'newest' );
		update_option( 'comments_per_page', 2 );

		$found = get_comment_link( self::$comments[5] );

		$this->assertStringContainsString( 'cpage=1', $found );
	}

	/**
	 * @ticket 34068
	 */
	public function test_default_comments_page_oldest_default_page_should_not_have_cpage() {
		update_option( 'default_comments_page', 'oldest' );
		update_option( 'comments_per_page', 2 );

		$found = get_comment_link( self::$comments[5] );

		$this->assertStringNotContainsString( 'cpage', $found );
	}

	/**
	 * @ticket 34068
	 */
	public function test_default_comments_page_oldest_middle_page_should_have_cpage() {
		update_option( 'page_comments', 1 );
		update_option( 'default_comments_page', 'oldest' );
		update_option( 'comments_per_page', 2 );

		$found = get_comment_link( self::$comments[3] );

		$this->assertStringContainsString( 'cpage=2', $found );
	}

	/**
	 * @ticket 34068
	 */
	public function test_default_comments_page_oldest_last_page_should_have_cpage() {
		update_option( 'page_comments', 1 );
		update_option( 'default_comments_page', 'oldest' );
		update_option( 'comments_per_page', 2 );

		$found = get_comment_link( self::$comments[1] );

		$this->assertStringContainsString( 'cpage=3', $found );
	}

	/**
	 * @ticket 34946
	 */
	public function test_should_not_contain_comment_page_1_when_pagination_is_disabled() {
		$this->set_permalink_structure( WP_TESTS_DEFAULT_PERMALINK_STRUCTURE );
		update_option( 'page_comments', 0 );

		$found = get_comment_link( self::$comments[1] );

		$this->assertStringNotContainsString( 'comment-page-1', $found );
	}

	/**
	 * Reproduces the original report: get_comment_link() with 'per_page' on a
	 * site where threading is disabled but older comments have a parent.
	 *
	 * @ticket 34475
	 *
	 * @covers ::get_comment_link
	 */
	public function test_comment_link_should_use_correct_page_when_threading_is_disabled_and_replies_exist() {
		update_option( 'thread_comments', 0 );
		update_option( 'page_comments', 1 );
		update_option( 'default_comments_page', 'oldest' );

		$post_id = self::factory()->post->create();
		$now     = time();

		$top_1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 300 ),
			)
		);

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_parent'   => $top_1,
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 200 ),
			)
		);

		$top_2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 100 ),
			)
		);

		$link = get_comment_link( $top_2, array( 'per_page' => 2 ) );

		$this->assertStringContainsString( 'cpage=2', $link );
		$this->assertStringEndsWith( '#comment-' . $top_2, $link );
	}
}
