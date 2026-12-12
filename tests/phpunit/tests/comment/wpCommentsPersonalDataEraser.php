<?php

/**
 * @group comment
 * @group privacy
 *
 * @covers ::wp_comments_personal_data_eraser
 */
class Tests_Comment_wpCommentsPersonalDataEraser extends WP_UnitTestCase {

	protected static $post_id;

	/**
	 * IDs of comments by an author with more comments than the eraser handles on one page.
	 *
	 * @var int[]
	 */
	protected static $many_comment_ids;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$post_id          = $factory->post->create();
		self::$many_comment_ids = $factory->comment->create_post_comments( self::$post_id, 501, array( 'comment_author_email' => 'many-comments@local.host' ) );
	}

	/**
	 * The `wp_comments_personal_data_eraser()` function should erase user's comments.
	 *
	 * @ticket 43442
	 */
	public function test_wp_comments_personal_data_eraser() {

		$user_id = self::factory()->user->create();

		$args       = array(
			'user_id'              => $user_id,
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_email' => 'personal@local.host',
			'comment_author_url'   => 'https://local.host/',
			'comment_author_IP'    => '192.168.0.1',
			'comment_date'         => '2018-04-14 17:20:00',
			'comment_agent'        => 'COMMENT_AGENT',
			'comment_content'      => 'Comment Content',
		);
		$comment_id = self::factory()->comment->create( $args );

		wp_comments_personal_data_eraser( $args['comment_author_email'] );

		$comment = get_comment( $comment_id );

		$actual = array(
			'comment_ID'           => $comment->comment_ID,
			'user_id'              => $comment->user_id,
			'comment_author'       => $comment->comment_author,
			'comment_author_email' => $comment->comment_author_email,
			'comment_author_url'   => $comment->comment_author_url,
			'comment_author_IP'    => $comment->comment_author_IP,
			'comment_date'         => $comment->comment_date,
			'comment_date_gmt'     => $comment->comment_date_gmt,
			'comment_agent'        => $comment->comment_agent,
			'comment_content'      => $comment->comment_content,
		);

		$expected = array(
			'comment_ID'           => (string) $comment_id,
			'user_id'              => '0', // Anonymized.
			'comment_author'       => 'Anonymous', // Anonymized.
			'comment_author_email' => '', // Anonymized.
			'comment_author_url'   => '', // Anonymized.
			'comment_author_IP'    => '192.168.0.0', // Anonymized.
			'comment_date'         => '2018-04-14 17:20:00',
			'comment_date_gmt'     => '2018-04-14 17:20:00',
			'comment_agent'        => '', // Anonymized.
			'comment_content'      => 'Comment Content',
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Testing the `wp_comments_personal_data_eraser()` function's output on an empty first page.
	 *
	 * @ticket 43442
	 */
	public function test_wp_comments_personal_data_eraser_empty_first_page_output() {

		$actual   = wp_comments_personal_data_eraser( 'nocommentsfound@local.host' );
		$expected = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Testing the `wp_comments_personal_data_eraser()` function's output, for the non-empty first page.
	 *
	 * @ticket 43442
	 */
	public function test_wp_comments_personal_data_eraser_non_empty_first_page_output() {

		$args = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_email' => 'personal@local.host',
			'comment_author_url'   => 'https://local.host/',
			'comment_author_IP'    => '192.168.0.1',
			'comment_date'         => '2018-04-14 17:20:00',
			'comment_agent'        => 'COMMENT_AGENT',
			'comment_content'      => 'Comment Content',
		);
		self::factory()->comment->create( $args );

		$actual   = wp_comments_personal_data_eraser( $args['comment_author_email'] );
		$expected = array(
			'items_removed'  => true,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Testing the `wp_comments_personal_data_eraser()` function's output, for an empty second page.
	 *
	 * The first page is erased first, as the Erase Personal Data screen does.
	 *
	 * @ticket 43442
	 * @ticket 66841
	 */
	public function test_wp_comments_personal_data_eraser_empty_second_page_output() {

		$args = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_email' => 'personal@local.host',
			'comment_author_url'   => 'https://local.host/',
			'comment_author_IP'    => '192.168.0.1',
			'comment_date'         => '2018-04-14 17:20:00',
			'comment_agent'        => 'COMMENT_AGENT',
			'comment_content'      => 'Comment Content',
		);
		self::factory()->comment->create( $args );
		wp_comments_personal_data_eraser( $args['comment_author_email'], 1 );

		$actual   = wp_comments_personal_data_eraser( $args['comment_author_email'], 2 );
		$expected = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Testing the `wp_anonymize_comment` filter, to prevent comment anonymization.
	 *
	 * @ticket 43442
	 */
	public function test_wp_anonymize_comment_filter_to_prevent_comment_anonymization() {

		$args       = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_email' => 'personal@local.host',
			'comment_author_url'   => 'https://local.host/',
			'comment_author_IP'    => '192.168.0.1',
			'comment_date'         => '2018-04-14 17:20:00',
			'comment_agent'        => 'COMMENT_AGENT',
			'comment_content'      => 'Comment Content',
		);
		$comment_id = self::factory()->comment->create( $args );

		add_filter( 'wp_anonymize_comment', '__return_false' );
		$actual = wp_comments_personal_data_eraser( $args['comment_author_email'] );
		remove_filter( 'wp_anonymize_comment', '__return_false' );

		$message = sprintf( 'Comment %d contains personal data but could not be anonymized.', $comment_id );

		$expected = array(
			'items_removed'  => false,
			'items_retained' => true,
			'messages'       => array( $message ),
			'done'           => true,
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Testing the `wp_anonymize_comment` filter, to prevent comment anonymization, with a custom message.
	 *
	 * @ticket 43442
	 */
	public function test_wp_anonymize_comment_filter_to_prevent_comment_anonymization_with_custom_message() {

		$args       = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_email' => 'personal@local.host',
			'comment_author_url'   => 'https://local.host/',
			'comment_author_IP'    => '192.168.0.1',
			'comment_date'         => '2018-04-14 17:20:00',
			'comment_agent'        => 'COMMENT_AGENT',
			'comment_content'      => 'Comment Content',
		);
		$comment_id = self::factory()->comment->create( $args );

		add_filter( 'wp_anonymize_comment', array( $this, 'wp_anonymize_comment_custom_message' ), 10, 3 );
		$actual = wp_comments_personal_data_eraser( $args['comment_author_email'] );
		remove_filter( 'wp_anonymize_comment', array( $this, 'wp_anonymize_comment_custom_message' ) );

		$message = sprintf( 'Some custom message for comment %d.', $comment_id );

		$expected = array(
			'items_removed'  => false,
			'items_retained' => true,
			'messages'       => array( $message ),
			'done'           => true,
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Callback for the `wp_anonymize_comment` filter.
	 *
	 * @param  bool|string $anonymize          Whether to apply the comment anonymization (bool).
	 *                                         Custom prevention message (string). Default true.
	 * @param  WP_Comment  $comment            WP_Comment object.
	 * @param  array       $anonymized_comment Anonymized comment data.
	 * @return string
	 */
	public function wp_anonymize_comment_custom_message( $anonymize, $comment, $anonymized_comment ) {
		return sprintf( 'Some custom message for comment %d.', $comment->comment_ID );
	}

	/**
	 * Testing that `wp_comments_personal_data_eraser()` orders comments by ID.
	 *
	 * @ticket 57700
	 */
	public function test_wp_comments_personal_data_eraser_orders_comments_by_id() {

		$args = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_email' => 'personal@local.host',
			'comment_author_url'   => 'https://local.host/',
			'comment_author_IP'    => '192.168.0.1',
			'comment_date'         => '2018-04-14 17:20:00',
			'comment_agent'        => 'COMMENT_AGENT',
			'comment_content'      => 'Comment Content',
		);
		self::factory()->comment->create( $args );

		$filter = new MockAction();
		add_filter( 'comments_clauses', array( &$filter, 'filter' ) );

		wp_comments_personal_data_eraser( $args['comment_author_email'] );

		$clauses = $filter->get_args()[0][0];

		$this->assertStringContainsString( 'comment_ID', $clauses['orderby'] );
	}

	/**
	 * Tests that erasing page by page, as the Erase Personal Data screen does, erases every comment
	 * when there are more comments than fit on one page.
	 *
	 * @ticket 66841
	 */
	public function test_wp_comments_personal_data_eraser_erases_all_comments_across_pages() {
		$responses = $this->erase_comments_page_by_page( 'many-comments@local.host' );

		$this->assertCount( 2, $responses, 'The eraser should need two pages.' );
		$this->assertTrue( $responses[1]['done'], 'The eraser should report that it is done.' );
		$this->assertSame( array( true, true ), array_column( $responses, 'items_removed' ), 'Each page should report removed comments.' );
		$this->assertSame( array( false, false ), array_column( $responses, 'items_retained' ), 'No page should report retained comments.' );
		$this->assertSame( 0, $this->count_comments_by_email( 'many-comments@local.host' ), 'Every comment should be erased.' );
	}

	/**
	 * Tests that a later page, called on its own, erases the comments that still match.
	 *
	 * @ticket 66841
	 */
	public function test_wp_comments_personal_data_eraser_later_page_erases_comments_that_still_match() {
		$actual = wp_comments_personal_data_eraser( 'many-comments@local.host', 2 );

		$this->assertTrue( $actual['items_removed'], 'The page should erase comments.' );
		$this->assertFalse( $actual['done'], 'A full page should not finish the erasure.' );
		$this->assertSame( 1, $this->count_comments_by_email( 'many-comments@local.host' ), 'The first 500 comments should be erased.' );
		$this->assertSame( 'many-comments@local.host', get_comment( max( self::$many_comment_ids ) )->comment_author_email, 'The last comment should be the one left.' );
	}

	/**
	 * Tests that comments which cannot be anonymized do not stop later comments from being erased.
	 *
	 * Retained comments keep the email address, so each page reads and reports them again.
	 *
	 * @ticket 66841
	 */
	public function test_wp_comments_personal_data_eraser_erases_comments_after_retained_ones() {
		$retained_ids = array_slice( self::$many_comment_ids, 0, 10 );
		add_filter(
			'wp_anonymize_comment',
			static function ( $anonymize, $comment ) use ( $retained_ids ) {
				return ! in_array( (int) $comment->comment_ID, $retained_ids, true );
			},
			10,
			2
		);

		$responses = $this->erase_comments_page_by_page( 'many-comments@local.host' );

		$this->assertCount( 2, $responses, 'The eraser should need two pages.' );
		$this->assertTrue( $responses[1]['done'], 'The eraser should report that it is done.' );
		$this->assertSame( 10, $this->count_comments_by_email( 'many-comments@local.host' ), 'Only the retained comments should keep the email address.' );
		$this->assertTrue( $responses[1]['items_retained'], 'The retained comments should be reported.' );
		$this->assertCount( 20, array_merge( $responses[0]['messages'], $responses[1]['messages'] ), 'Each retained comment should be reported on each page.' );
	}

	/**
	 * Tests that a page on which no comment can be anonymized ends the erasure.
	 *
	 * Without this, every later page would read the same retained comments again.
	 *
	 * @ticket 66841
	 */
	public function test_wp_comments_personal_data_eraser_finishes_when_a_full_page_is_retained() {
		add_filter( 'wp_anonymize_comment', '__return_false' );

		$responses = $this->erase_comments_page_by_page( 'many-comments@local.host' );

		$this->assertCount( 1, $responses, 'The eraser should stop after the first page.' );
		$this->assertTrue( $responses[0]['done'], 'The eraser should report that it is done.' );
		$this->assertFalse( $responses[0]['items_removed'], 'No comments should be reported as removed.' );
		$this->assertTrue( $responses[0]['items_retained'], 'The comments should be reported as retained.' );
		$this->assertCount( 500, $responses[0]['messages'], 'Every retained comment on the page should be reported.' );
	}

	/**
	 * Calls the eraser page by page until it reports that it is done, as privacy-tools.js does.
	 *
	 * @param string $email_address The comment author email address.
	 * @return array[] The eraser responses, at most five.
	 */
	private function erase_comments_page_by_page( $email_address ) {
		$responses = array();

		for ( $page = 1; $page <= 5; $page++ ) {
			$response    = wp_comments_personal_data_eraser( $email_address, $page );
			$responses[] = $response;

			if ( $response['done'] ) {
				break;
			}
		}

		return $responses;
	}

	/**
	 * Counts the comments, approved or not, that still have the given author email address.
	 *
	 * @param string $email_address The comment author email address.
	 * @return int The number of comments.
	 */
	private function count_comments_by_email( $email_address ) {
		return (int) get_comments(
			array(
				'author_email'       => $email_address,
				'include_unapproved' => true,
				'count'              => true,
			)
		);
	}
}
