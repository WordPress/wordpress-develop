<?php

/**
 * @group comment
 */
class Tests_Comment extends WP_UnitTestCase {
	protected static $user_id;
	protected static $post_id;
	protected static $notify_message = '';

	protected $preprocess_comment_data = array();

	public function set_up() {
		parent::set_up();
		reset_phpmailer_instance();
	}

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user_id = $factory->user->create(
			array(
				'role'       => 'author',
				'user_login' => 'test_wp_user_get',
				'user_pass'  => 'password',
				'user_email' => 'author@example.com',
			)
		);

		self::$post_id = $factory->post->create(
			array(
				'post_author' => self::$user_id,
			)
		);
	}

	/**
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment() {
		$post  = self::factory()->post->create_and_get(
			array(
				'post_title' => 'some-post',
				'post_type'  => 'post',
			)
		);
		$post2 = self::factory()->post->create_and_get(
			array(
				'post_title' => 'some-post-2',
				'post_type'  => 'post',
			)
		);

		$comments = self::factory()->comment->create_post_comments( $post->ID, 5 );

		$result = wp_update_comment(
			array(
				'comment_ID'     => $comments[0],
				'comment_parent' => $comments[1],
			)
		);
		$this->assertSame( 1, $result );

		$comment = get_comment( $comments[0] );
		/*
		 * ::create_post_comments() returns comment IDs as integers,
		 * but WP_Comment::$comment_parent is a string.
		 */
		$this->assertSame( (string) $comments[1], $comment->comment_parent );

		$result = wp_update_comment(
			array(
				'comment_ID'     => $comments[0],
				'comment_parent' => $comments[1],
			)
		);
		$this->assertSame( 0, $result );

		$result = wp_update_comment(
			array(
				'comment_ID'      => $comments[0],
				'comment_post_ID' => $post2->ID,
			)
		);

		$comment = get_comment( $comments[0] );
		// WP_Post::$ID is an integer, but WP_Comment::$comment_post_ID is a string.
		$this->assertSame( (string) $post2->ID, $comment->comment_post_ID );
	}

	public function test_update_comment_from_privileged_user_by_privileged_user() {
		$admin_id_1 = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id_1 );

		$comment_id = wp_new_comment(
			array(
				'comment_post_ID'      => self::$post_id,
				'comment_author'       => 'Author',
				'comment_author_url'   => 'http://example.localhost/',
				'comment_author_email' => 'author@example.com',
				'user_id'              => $admin_id_1,
				'comment_content'      => 'This is a comment',
			)
		);

		wp_set_current_user( 0 );

		$admin_id_2 = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_login' => 'test_wp_admin_get',
				'user_pass'  => 'password',
				'user_email' => 'testadmin@example.com',
			)
		);

		wp_set_current_user( $admin_id_2 );

		wp_update_comment(
			array(
				'comment_ID'      => $comment_id,
				'comment_content' => 'new comment <img onerror=demo src=x>',
			)
		);

		wp_set_current_user( 0 );

		$comment          = get_comment( $comment_id );
		$expected_content = is_multisite()
			? 'new comment '
			: 'new comment <img onerror=demo src=x>';

		$this->assertSame( $expected_content, $comment->comment_content );
	}

	public function test_update_comment_from_unprivileged_user_by_privileged_user() {
		wp_set_current_user( self::$user_id );

		$comment_id = wp_new_comment(
			array(
				'comment_post_ID'      => self::$post_id,
				'comment_author'       => 'Author',
				'comment_author_url'   => 'http://example.localhost/',
				'comment_author_email' => 'author@example.com',
				'user_id'              => self::$user_id,
				'comment_content'      => '<a href="http://example.localhost/something.html">click</a>',
			)
		);

		wp_set_current_user( 0 );

		$admin_id = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_login' => 'test_wp_admin_get',
				'user_pass'  => 'password',
				'user_email' => 'testadmin@example.com',
			)
		);

		wp_set_current_user( $admin_id );

		wp_update_comment(
			array(
				'comment_ID'      => $comment_id,
				'comment_content' => '<a href="http://example.localhost/something.html" disallowed=attribute>click</a>',
			)
		);

		wp_set_current_user( 0 );

		$comment = get_comment( $comment_id );
		$this->assertEqualHTML(
			'<a href="http://example.localhost/something.html" rel="nofollow ugc">click</a>',
			$comment->comment_content,
			'<body>',
			'Comment: ' . $comment->comment_content
		);
	}

	/**
	 * @ticket 30627
	 *
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment_updates_comment_type() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		wp_update_comment(
			array(
				'comment_ID'   => $comment_id,
				'comment_type' => 'pingback',
			)
		);

		$comment = get_comment( $comment_id );
		$this->assertSame( 'pingback', $comment->comment_type );
	}

	/**
	 * @ticket 36784
	 *
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment_updates_comment_meta() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		wp_update_comment(
			array(
				'comment_ID'   => $comment_id,
				'comment_meta' => array(
					'food'  => 'taco',
					'sauce' => 'fire',
				),
			)
		);

		$this->assertSame( 'fire', get_comment_meta( $comment_id, 'sauce', true ) );
	}

	/**
	 * @ticket 30307
	 *
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment_updates_user_id() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		wp_update_comment(
			array(
				'comment_ID' => $comment_id,
				'user_id'    => 1,
			)
		);

		$comment = get_comment( $comment_id );
		$this->assertSame( '1', $comment->user_id );
	}

	/**
	 * @ticket 34954
	 *
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment_with_no_post_id() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => 0 ) );

		$updated_comment_text = 'I should be able to update a comment with a Post ID of zero';

		$update = wp_update_comment(
			array(
				'comment_ID'      => $comment_id,
				'comment_content' => $updated_comment_text,
				'comment_post_ID' => 0,
			)
		);
		$this->assertSame( 1, $update );

		$comment = get_comment( $comment_id );
		$this->assertSame( $updated_comment_text, $comment->comment_content );
	}

	/**
	 * @ticket 39732
	 *
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment_returns_false_for_invalid_comment_or_post_id() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		$update = wp_update_comment(
			array(
				'comment_ID'      => -1,
				'comment_post_ID' => self::$post_id,
			)
		);
		$this->assertFalse( $update );

		$update = wp_update_comment(
			array(
				'comment_ID'      => $comment_id,
				'comment_post_ID' => -1,
			)
		);
		$this->assertFalse( $update );
	}

	/**
	 * @ticket 39732
	 *
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment_is_wp_error() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		add_filter( 'wp_update_comment_data', array( $this, 'wp_update_comment_data_filter' ), 10, 3 );

		$result = wp_update_comment(
			array(
				'comment_ID'   => $comment_id,
				'comment_type' => 'pingback',
			),
			true
		);

		remove_filter( 'wp_update_comment_data', array( $this, 'wp_update_comment_data_filter' ) );

		$this->assertWPError( $result );
	}

	/**
	 * Blocks comments from being updated by returning WP_Error.
	 */
	public function wp_update_comment_data_filter( $data, $comment, $commentarr ) {
		return new WP_Error( 'comment_wrong', 'wp_update_comment_data filter fails for this comment.', 500 );
	}

	/**
	 * @covers ::get_approved_comments
	 */
	public function test_get_approved_comments() {
		$ca1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
			)
		);
		$ca2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
			)
		);
		$ca3 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '0',
			)
		);
		$c2  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
				'comment_type'     => 'pingback',
			)
		);
		$c3  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
				'comment_type'     => 'trackback',
			)
		);
		$c4  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
				'comment_type'     => 'mario',
			)
		);
		$c5  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
				'comment_type'     => 'luigi',
			)
		);

		$found = get_approved_comments( self::$post_id );

		// All comment types will be returned.
		$this->assertSame( array_map( 'strval', array( $ca1, $ca2, $c2, $c3, $c4, $c5 ) ), wp_list_pluck( $found, 'comment_ID' ) );
	}

	/**
	 * @ticket 30412
	 *
	 * @covers ::get_approved_comments
	 */
	public function test_get_approved_comments_with_post_id_0_should_return_empty_array() {
		$ca1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
			)
		);

		$found = get_approved_comments( 0 );

		$this->assertSame( array(), $found );
	}

	/**
	 * Tests that get_cancel_comment_reply_link() returns the expected value.
	 *
	 * @ticket 53962
	 *
	 * @dataProvider data_get_cancel_comment_reply_link
	 *
	 * @covers ::get_cancel_comment_reply_link
	 *
	 * @param string        $text       Text to display for cancel reply link.
	 *                                  If empty, defaults to 'Click here to cancel reply'.
	 * @param string|int    $post       The post the comment thread is being displayed for.
	 *                                  Accepts 'POST_ID', 'POST', or an integer post ID.
	 * @param int|bool|null $replytocom A comment ID (int), whether to generate an approved (true) or unapproved (false) comment,
	 *                                  or null not to create a comment.
	 * @param string        $expected   The expected reply link.
	 */
	public function test_get_cancel_comment_reply_link( $text, $post, $replytocom, $expected ) {
		if ( 'POST_ID' === $post ) {
			$post = self::$post_id;
		} elseif ( 'POST' === $post ) {
			$post = self::factory()->post->get_object_by_id( self::$post_id );
		}

		if ( null === $replytocom ) {
			unset( $_GET['replytocom'] );
		} else {
			$_GET['replytocom'] = $this->create_comment_with_approval_status( $replytocom );
		}

		$this->assertSame( $expected, get_cancel_comment_reply_link( $text, $post ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_get_cancel_comment_reply_link() {
		return array(
			'text as empty string, a valid post ID and an approved comment'    => array(
				'text'       => '',
				'post'       => 'POST_ID',
				'replytocom' => true,
				'expected'   => '<a rel="nofollow" id="cancel-comment-reply-link" href="#respond">Click here to cancel reply.</a>',
			),
			'text as a custom string, a valid post ID and an approved comment' => array(
				'text'       => 'Leave a reply!',
				'post'       => 'POST_ID',
				'replytocom' => true,
				'expected'   => '<a rel="nofollow" id="cancel-comment-reply-link" href="#respond">Leave a reply!</a>',
			),
			'text as empty string, a valid WP_Post object and an approved comment' => array(
				'text'       => '',
				'post'       => 'POST',
				'replytocom' => true,
				'expected'   => '<a rel="nofollow" id="cancel-comment-reply-link" href="#respond">Click here to cancel reply.</a>',
			),
			'text as a custom string, a valid WP_Post object and an approved comment' => array(
				'text'       => 'Leave a reply!',
				'post'       => 'POST',
				'replytocom' => true,
				'expected'   => '<a rel="nofollow" id="cancel-comment-reply-link" href="#respond">Leave a reply!</a>',
			),
			'text as empty string, an invalid post and an approved comment'    => array(
				'text'       => '',
				'post'       => -99999,
				'replytocom' => true,
				'expected'   => '<a rel="nofollow" id="cancel-comment-reply-link" href="#respond" style="display:none;">Click here to cancel reply.</a>',
			),
			'text as a custom string, a valid post, but no replytocom' => array(
				'text'       => 'Leave a reply!',
				'post'       => 'POST',
				'replytocom' => null,
				'expected'   => '<a rel="nofollow" id="cancel-comment-reply-link" href="#respond" style="display:none;">Leave a reply!</a>',
			),
		);
	}

	/**
	 * Tests that comment_form_title() outputs the author of an approved comment.
	 *
	 * @ticket 53962
	 *
	 * @covers ::comment_form_title
	 */
	public function test_should_output_the_author_of_an_approved_comment() {
		// Must be set for `comment_form_title()`.
		$_GET['replytocom'] = $this->create_comment_with_approval_status( true );

		$comment = get_comment( $_GET['replytocom'] );
		comment_form_title( false, false, false, self::$post_id );

		$this->assertInstanceOf(
			'WP_Comment',
			$comment,
			'The comment is not an instance of WP_Comment.'
		);

		$this->assertObjectHasProperty(
			'comment_author',
			$comment,
			'The comment object does not have a "comment_author" property.'
		);

		$this->assertIsString(
			$comment->comment_author,
			'The "comment_author" is not a string.'
		);

		$this->expectOutputString(
			'Leave a Reply to ' . $comment->comment_author,
			'The expected string was not output.'
		);
	}

	/**
	 * Tests that get_comment_id_fields() allows replying to an approved comment.
	 *
	 * @ticket 53962
	 *
	 * @dataProvider data_should_allow_reply_to_an_approved_comment
	 *
	 * @covers ::get_comment_id_fields
	 *
	 * @param string $comment_post The post of the comment.
	 *                             Accepts 'POST', 'NEW_POST', 'POST_ID' and 'NEW_POST_ID'.
	 */
	public function test_should_allow_reply_to_an_approved_comment( $comment_post ) {
		// Must be set for `get_comment_id_fields()`.
		$_GET['replytocom'] = $this->create_comment_with_approval_status( true );

		if ( 'POST_ID' === $comment_post ) {
			$comment_post = self::$post_id;
		} elseif ( 'POST' === $comment_post ) {
			$comment_post = self::factory()->post->get_object_by_id( self::$post_id );
		}

		$expected  = "<input type='hidden' name='comment_post_ID' value='" . self::$post_id . "' id='comment_post_ID' />\n";
		$expected .= "<input type='hidden' name='comment_parent' id='comment_parent' value='" . $_GET['replytocom'] . "' />\n";
		$actual    = get_comment_id_fields( $comment_post );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_allow_reply_to_an_approved_comment() {
		return array(
			'a post ID'        => array( 'comment_post' => 'POST_ID' ),
			'a WP_Post object' => array( 'comment_post' => 'POST' ),
		);
	}

	/**
	 * Tests that get_comment_id_fields() returns an empty string
	 * when the post cannot be retrieved.
	 *
	 * @ticket 53962
	 *
	 * @dataProvider data_non_existent_posts
	 *
	 * @covers ::get_comment_id_fields
	 *
	 * @param bool  $replytocom   Whether to create an approved (true) or unapproved (false) comment.
	 * @param int   $comment_post The post of the comment.
	 *
	 */
	public function test_should_return_empty_string( $replytocom, $comment_post ) {
		if ( is_bool( $replytocom ) ) {
			$replytocom = $this->create_comment_with_approval_status( $replytocom );
		}

		// Must be set for `get_comment_id_fields()`.
		$_GET['replytocom'] = $replytocom;

		$actual = get_comment_id_fields( $comment_post );

		$this->assertSame( '', $actual );
	}

	/**
	 * Tests that comment_form_title() does not output the author.
	 *
	 * @ticket 53962
	 *
	 * @covers ::comment_form_title
	 *
	 * @dataProvider data_parent_comments
	 * @dataProvider data_non_existent_posts
	 *
	 * @param bool   $replytocom   Whether to create an approved (true) or unapproved (false) comment.
	 * @param string $comment_post The post of the comment.
	 *                             Accepts 'POST', 'NEW_POST', 'POST_ID' and 'NEW_POST_ID'.
	 */
	public function test_should_not_output_the_author( $replytocom, $comment_post ) {
		if ( is_bool( $replytocom ) ) {
			$replytocom = $this->create_comment_with_approval_status( $replytocom );
		}

		// Must be set for `comment_form_title()`.
		$_GET['replytocom'] = $replytocom;

		if ( 'NEW_POST_ID' === $comment_post ) {
			$comment_post = self::factory()->post->create();
		} elseif ( 'NEW_POST' === $comment_post ) {
			$comment_post = self::factory()->post->create_and_get();
		} elseif ( 'POST_ID' === $comment_post ) {
			$comment_post = self::$post_id;
		} elseif ( 'POST' === $comment_post ) {
			$comment_post = self::factory()->post->get_object_by_id( self::$post_id );
		}

		$comment_post_id = $comment_post instanceof WP_Post ? $comment_post->ID : $comment_post;

		get_comment( $_GET['replytocom'] );

		comment_form_title( false, false, false, $comment_post_id );

		$this->expectOutputString( 'Leave a Reply' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_non_existent_posts() {
		return array(
			'an unapproved comment and a non-existent post ID' => array(
				'replytocom'   => false,
				'comment_post' => -99999,
			),
			'an approved comment and a non-existent post ID' => array(
				'replytocom'   => true,
				'comment_post' => -99999,
			),
		);
	}

	/**
	 * Tests that get_comment_id_fields() does not allow replies when
	 * the comment does not have a parent post.
	 *
	 * @ticket 53962
	 *
	 * @covers ::get_comment_id_fields
	 *
	 * @dataProvider data_parent_comments
	 *
	 * @param mixed  $replytocom   Whether to create an approved (true) or unapproved (false) comment,
	 *                             or an invalid comment ID.
	 * @param string $comment_post The post of the comment.
	 *                             Accepts 'POST', 'NEW_POST', 'POST_ID' and 'NEW_POST_ID'.
	 */
	public function test_should_not_allow_reply( $replytocom, $comment_post ) {
		if ( is_bool( $replytocom ) ) {
			$replytocom = $this->create_comment_with_approval_status( $replytocom );
		}

		// Must be set for `get_comment_id_fields()`.
		$_GET['replytocom'] = $replytocom;

		if ( 'NEW_POST_ID' === $comment_post ) {
			$comment_post = self::factory()->post->create();
		} elseif ( 'NEW_POST' === $comment_post ) {
			$comment_post = self::factory()->post->create_and_get();
		} elseif ( 'POST_ID' === $comment_post ) {
			$comment_post = self::$post_id;
		} elseif ( 'POST' === $comment_post ) {
			$comment_post = self::factory()->post->get_object_by_id( self::$post_id );
		}

		$comment_post_id = $comment_post instanceof WP_Post ? $comment_post->ID : $comment_post;

		$expected  = "<input type='hidden' name='comment_post_ID' value='" . $comment_post_id . "' id='comment_post_ID' />\n";
		$expected .= "<input type='hidden' name='comment_parent' id='comment_parent' value='0' />\n";
		$actual    = get_comment_id_fields( $comment_post );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_parent_comments() {
		return array(
			'an unapproved parent comment (ID)'      => array(
				'replytocom'   => false,
				'comment_post' => 'POST_ID',
			),
			'an approved parent comment on another post (ID)' => array(
				'replytocom'   => true,
				'comment_post' => 'NEW_POST_ID',
			),
			'an unapproved parent comment on another post (ID)' => array(
				'replytocom'   => false,
				'comment_post' => 'NEW_POST_ID',
			),
			'a parent comment ID that cannot be cast to an integer' => array(
				'replytocom'   => array( 'I cannot be cast to an integer.' ),
				'comment_post' => 'POST_ID',
			),
			'an unapproved parent comment (WP_Post)' => array(
				'replytocom'   => false,
				'comment_post' => 'POST',
			),
			'an approved parent comment on another post (WP_Post)' => array(
				'replytocom'   => true,
				'comment_post' => 'NEW_POST',
			),
			'an unapproved parent comment on another post (WP_Post)' => array(
				'replytocom'   => false,
				'comment_post' => 'NEW_POST',
			),
			'a parent comment WP_Post that cannot be cast to an integer' => array(
				'replytocom'   => array( 'I cannot be cast to an integer.' ),
				'comment_post' => 'POST',
			),
		);
	}

	/**
	 * Helper function to create a comment with an approval status.
	 *
	 * @since 6.2.0
	 *
	 * @param bool $approved Whether or not the comment is approved.
	 * @return int The comment ID.
	 */
	public function create_comment_with_approval_status( $approved ) {
		return self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => ( $approved ) ? '1' : '0',
			)
		);
	}

	/**
	 * Tests that _get_comment_reply_id() returns the expected value.
	 *
	 * @ticket 53962
	 *
	 * @dataProvider data_get_comment_reply_id
	 *
	 * @covers ::_get_comment_reply_id
	 *
	 * @param int|bool|null $replytocom A comment ID (int), whether to generate an approved (true) or unapproved (false) comment,
	 *                                  or null not to create a comment.
	 * @param string|int    $post       The post the comment thread is being displayed for.
	 *                                  Accepts 'POST_ID', 'POST', or an integer post ID.
	 * @param int           $expected   The expected result.
	 */
	public function test_get_comment_reply_id( $replytocom, $post, $expected ) {
		if ( false === $replytocom ) {
			unset( $_GET['replytocom'] );
		} else {
			$_GET['replytocom'] = $this->create_comment_with_approval_status( (bool) $replytocom );
		}

		if ( 'POST_ID' === $post ) {
			$post = self::$post_id;
		} elseif ( 'POST' === $post ) {
			$post = self::factory()->post->get_object_by_id( self::$post_id );
		}

		if ( 'replytocom' === $expected ) {
			$expected = $_GET['replytocom'];
		}

		$this->assertSame( $expected, _get_comment_reply_id( $post ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_get_comment_reply_id() {
		return array(
			'no comment ID set ($_GET["replytocom"])'     => array(
				'replytocom' => false,
				'post'       => 0,
				'expected'   => 0,
			),
			'a non-numeric comment ID'                    => array(
				'replytocom' => 'three',
				'post'       => 0,
				'expected'   => 0,
			),
			'a non-existent comment ID'                   => array(
				'replytocom' => -999999,
				'post'       => 0,
				'expected'   => 0,
			),
			'an unapproved comment'                       => array(
				'replytocom' => false,
				'post'       => 0,
				'expected'   => 0,
			),
			'a post that does not match the parent'       => array(
				'replytocom' => false,
				'post'       => -999999,
				'expected'   => 0,
			),
			'an approved comment and the correct post ID' => array(
				'replytocom' => true,
				'post'       => 'POST_ID',
				'expected'   => 'replytocom',
			),
			'an approved comment and the correct WP_Post object' => array(
				'replytocom' => true,
				'post'       => 'POST',
				'expected'   => 'replytocom',
			),
		);
	}

	/**
	 * @ticket 14279
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_respects_dates() {
		$data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
			'comment_date'         => '2011-01-01 10:00:00',
			'comment_date_gmt'     => '2011-01-01 10:00:00',
		);

		$id = wp_new_comment( $data );

		$comment = get_comment( $id );

		$this->assertSame( $data['comment_date'], $comment->comment_date );
		$this->assertSame( $data['comment_date_gmt'], $comment->comment_date_gmt );
	}

	/**
	 * @ticket 14601
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_respects_author_ip() {
		$data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_IP'    => '192.168.1.1',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
		);

		$id = wp_new_comment( $data );

		$comment = get_comment( $id );

		$this->assertSame( $data['comment_author_IP'], $comment->comment_author_IP );
	}

	/**
	 * @ticket 14601
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_respects_author_ip_empty_string() {
		$data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_IP'    => '',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
		);

		$id = wp_new_comment( $data );

		$comment = get_comment( $id );

		$this->assertSame( $data['comment_author_IP'], $comment->comment_author_IP );
	}

	/**
	 * @ticket 14601
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_respects_comment_agent() {
		$data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_IP'    => '',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_agent'        => 'Mozilla/5.0 (iPhone; CPU iPhone OS 7_0 like Mac OS X; en-us) AppleWebKit/537.51.1 (KHTML, like Gecko) Version/7.0 Mobile/11A465 Safari/9537.53',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
		);

		$id = wp_new_comment( $data );

		$comment = get_comment( $id );

		$this->assertSame( $data['comment_agent'], $comment->comment_agent );
	}

	/**
	 * @ticket 14601
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_should_trim_provided_comment_agent_to_254_chars() {
		$data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_IP'    => '',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_agent'        => 'Mozilla/5.0 (iPhone; CPU iPhone OS 7_0 like Mac OS X; en-us) AppleWebKit/537.51.1 (KHTML, like Gecko) Version/7.0 Mobile/11A465 Safari/9537.53 Opera/9.80 (X11; Linux i686; Ubuntu/14.10) Presto/2.12.388 Version/12.16 Mozilla/5.0 (Macintosh; U; PPC Mac OS X Mach-O; en; rv:1.8.1.4pre) Gecko/20070511 Camino/1.6pre',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
		);

		$id = wp_new_comment( $data );

		$comment = get_comment( $id );

		$this->assertSame( 'Mozilla/5.0 (iPhone; CPU iPhone OS 7_0 like Mac OS X; en-us) AppleWebKit/537.51.1 (KHTML, like Gecko) Version/7.0 Mobile/11A465 Safari/9537.53 Opera/9.80 (X11; Linux i686; Ubuntu/14.10) Presto/2.12.388 Version/12.16 Mozilla/5.0 (Macintosh; U; PPC Mac OS ', $comment->comment_agent );
	}

	/**
	 * @ticket 14601
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_respects_comment_agent_empty_string() {
		$data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_IP'    => '',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_agent'        => '',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
		);

		$id = wp_new_comment( $data );

		$comment = get_comment( $id );

		$this->assertSame( $data['comment_agent'], $comment->comment_agent );
	}

	/**
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_respects_comment_field_lengths() {
		$data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_type'         => '',
			'comment_content'      => str_repeat( 'A', 65536 ),
			'comment_date'         => '2011-01-01 10:00:00',
			'comment_date_gmt'     => '2011-01-01 10:00:00',
		);

		$id = wp_new_comment( $data );

		$comment = get_comment( $id );

		$this->assertSame( 65535, strlen( $comment->comment_content ) );
	}

	/**
	 * @ticket 56244
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_sends_all_expected_parameters_to_preprocess_comment_filter() {
		$user = get_userdata( self::$user_id );
		wp_set_current_user( $user->ID );

		$data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => $user->display_name,
			'comment_author_email' => $user->user_email,
			'comment_author_url'   => $user->user_url,
			'comment_content'      => 'Comment',
			'comment_type'         => '',
			'comment_parent'       => 0,
			'user_id'              => $user->ID,
		);

		add_filter( 'preprocess_comment', array( $this, 'filter_preprocess_comment' ) );

		$comment = wp_new_comment( $data );

		$this->assertNotWPError( $comment );
		$this->assertSameSetsWithIndex(
			array(
				'comment_post_ID'      => self::$post_id,
				'comment_author'       => $user->display_name,
				'comment_author_email' => $user->user_email,
				'comment_author_url'   => $user->user_url,
				'comment_content'      => $data['comment_content'],
				'comment_type'         => '',
				'comment_parent'       => 0,
				'user_ID'              => $user->ID,
				'user_id'              => $user->ID,
				'comment_author_IP'    => '127.0.0.1',
				'comment_agent'        => '',
			),
			$this->preprocess_comment_data
		);
	}

	public function filter_preprocess_comment( $commentdata ) {
		$this->preprocess_comment_data = $commentdata;
		return $commentdata;
	}

	/**
	 * @ticket 32566
	 *
	 * @covers ::wp_notify_moderator
	 */
	public function test_wp_notify_moderator_should_not_throw_notice_when_post_author_is_0() {
		$p = self::factory()->post->create(
			array(
				'post_author' => 0,
			)
		);

		$c = self::factory()->comment->create(
			array(
				'comment_post_ID' => $p,
			)
		);

		$this->assertTrue( wp_notify_moderator( $c ) );
	}

	/**
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_should_send_email_when_comment_is_approved() {
		$c = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::$post_id,
			)
		);

		$sent = wp_new_comment_notify_postauthor( $c );
		$this->assertTrue( $sent );
	}

	/**
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_should_not_send_email_when_comment_is_unapproved() {
		$c = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '0',
			)
		);

		$sent = wp_new_comment_notify_postauthor( $c );
		$this->assertFalse( $sent );
	}

	/**
	 * @ticket 33587
	 *
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_should_not_send_email_when_comment_has_been_marked_as_spam() {
		$c = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => 'spam',
			)
		);

		$sent = wp_new_comment_notify_postauthor( $c );
		$this->assertFalse( $sent );
	}

	/**
	 * @ticket 35006
	 *
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_should_not_send_email_when_comment_has_been_trashed() {
		$c = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => 'trash',
			)
		);

		$sent = wp_new_comment_notify_postauthor( $c );
		$this->assertFalse( $sent );
	}

	/**
	 * @ticket 64217
	 *
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_filter_should_receive_false_for_unapproved_comment(): void {
		$c = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '0',
			)
		);

		update_option( 'comments_notify', 1 );

		$filter = new MockAction();
		add_filter( 'notify_post_author', array( $filter, 'filter' ) );

		$sent = wp_new_comment_notify_postauthor( $c );

		$this->assertSame( 1, $filter->get_call_count() );
		$args = array_first( $filter->get_args() );
		$this->assertFalse( $args[0] ?? null, 'The filter should receive a default of false for an unapproved comment.' );
		$this->assertFalse( $sent, 'No notification should be sent for an unapproved comment by default.' );
	}

	/**
	 * @ticket 64217
	 *
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_filter_should_override_unapproved_comment(): void {
		$c = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '0',
			)
		);

		add_filter( 'notify_post_author', '__return_true' );

		$sent = wp_new_comment_notify_postauthor( $c );

		$this->assertTrue( $sent, 'The notify_post_author filter should be able to force a notification for an unapproved comment.' );
	}

	/**
	 * @ticket 64217
	 *
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_should_not_send_email_for_invalid_comment(): void {
		$filter = new MockAction();
		add_filter( 'notify_post_author', array( $filter, 'filter' ) );

		// An empty ID such as 0 would fall back to the global comment in get_comment().
		$sent = wp_new_comment_notify_postauthor( PHP_INT_MAX );

		$this->assertFalse( $sent, 'No notification should be sent for an invalid comment ID.' );
		$this->assertSame( array(), $filter->get_events(), 'The notify_post_author filter should not fire for an invalid comment ID.' );
	}

	/**
	 * @ticket 64217
	 *
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_filter_should_receive_truthy_default_for_unapproved_note(): void {
		$c = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_approved' => '0',
			)
		);

		update_option( 'wp_notes_notify', 1 );

		$filter = new MockAction();
		add_filter( 'notify_post_author', array( $filter, 'filter' ) );

		$sent = wp_new_comment_notify_postauthor( $c );

		$this->assertTrue( $sent, 'The notification comment should have been sent.' );
		$args = array_first( $filter->get_args() );
		$this->assertTrue( (bool) ( $args[0] ?? null ), 'The filter should receive a truthy default for an unapproved note.' );
	}

	/**
	 * @ticket 64217
	 *
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_filter_should_receive_option_value_for_approved_comment(): void {
		$c = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::$post_id,
			)
		);

		update_option( 'comments_notify', 0 );

		$filter = new MockAction();
		add_filter( 'notify_post_author', array( $filter, 'filter' ) );

		$sent = wp_new_comment_notify_postauthor( $c );

		$args = array_first( $filter->get_args() );
		$this->assertFalse( (bool) ( $args[0] ?? null ), 'The filter should receive the comments_notify option value as the default for an approved comment.' );
		$this->assertFalse( $sent, 'No notification should be sent for an approved comment when comments_notify is disabled.' );
	}

	/**
	 * @ticket 43805
	 *
	 * @covers ::wp_new_comment_notify_postauthor
	 */
	public function test_wp_new_comment_notify_postauthor_content_should_include_link_to_parent() {
		$c1 = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::$post_id,
			)
		);

		$c2 = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::$post_id,
				'comment_parent'  => $c1,
			)
		);

		add_filter( 'comment_notification_text', array( $this, 'save_comment_notification_text' ) );
		wp_new_comment_notify_postauthor( $c2 );
		remove_filter( 'comment_notification_text', array( $this, 'save_comment_notification_text' ) );

		$this->assertStringContainsString( admin_url( "comment.php?action=editcomment&c={$c1}" ), self::$notify_message );
	}

	/**
	 * Ensures that a pingback cannot add lines to the comment notifications.
	 *
	 * The comment author of a pingback is the title of the linking page.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections
	 *
	 * @param string $author Linking page title containing some form of line feed.
	 * @param string $email  Unused, since pingbacks have no author email address.
	 * @param string $url    Linking page URL containing some form of line feed.
	 */
	public function test_pingback_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		/**
		 * @see wp_xmlrpc_server::pingback_ping().
		 */
		$comment_id = wp_new_comment(
			wp_slash(
				array(
					'comment_post_ID'      => self::$post_id,
					'comment_type'         => 'pingback',
					'comment_author'       => $author,
					'comment_author_email' => '',
					'comment_author_url'   => $url,
					'comment_content'      => 'Pingback content.',
				)
			)
		);

		$this->assert_comment_notifications_not_injected( $comment_id );
	}

	/**
	 * Ensures that a trackback cannot add lines to the comment notifications.
	 *
	 * The comment author of a trackback is the name of the linking blog.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections
	 *
	 * @param string $author Linking blog name containing some form of line feed.
	 * @param string $email  Unused, since trackbacks have no author email address.
	 * @param string $url    Linking page URL containing some form of line feed.
	 */
	public function test_trackback_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		/**
		 * @see wp-trackback.php
		 */
		$comment_id = wp_new_comment(
			wp_slash(
				array(
					'comment_post_ID'      => self::$post_id,
					'comment_type'         => 'trackback',
					'comment_author'       => sanitize_text_field( $author ),
					'comment_author_email' => '',
					'comment_author_url'   => sanitize_url( $url ),
					'comment_content'      => 'Trackback content.',
				)
			)
		);

		$this->assert_comment_notifications_not_injected( $comment_id );
	}

	/**
	 * Ensures that an anonymous XML-RPC comment cannot add lines to the comment notifications.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections_with_valid_email
	 *
	 * @param string $author Author name containing some form of line feed.
	 * @param string $email  Author email address containing some form of line feed.
	 * @param string $url    Author URL containing some form of line feed.
	 */
	public function test_xmlrpc_comment_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

		add_filter( 'xmlrpc_allow_anonymous_comments', '__return_true' );

		$server     = new wp_xmlrpc_server();
		$comment_id = $server->wp_newComment(
			array(
				1,
				'',
				'',
				self::$post_id,
				array(
					'author'       => $author,
					'author_email' => $email,
					'author_url'   => $url,
					'content'      => 'XML-RPC content.',
				),
			)
		);

		$this->assert_comment_notifications_not_injected( $comment_id );
	}

	/**
	 * Ensures that an anonymous comment form submission cannot add lines to the comment notifications.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections_with_valid_email
	 *
	 * @param string $author Author name containing some form of line feed.
	 * @param string $email  Author email address containing some form of line feed.
	 * @param string $url    Author URL containing some form of line feed.
	 */
	public function test_comment_form_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		$comment = wp_handle_comment_submission(
			array(
				'comment_post_ID' => self::$post_id,
				'author'          => $author,
				'email'           => $email,
				'url'             => $url,
				'comment'         => 'Comment form content.',
			)
		);

		$this->assertInstanceOf( 'WP_Comment', $comment );
		$this->assert_comment_notifications_not_injected( (int) $comment->comment_ID );
	}

	/**
	 * Ensures that the profile of a logged-in commenter cannot add lines to the comment notifications.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections
	 *
	 * @param string $author Display name containing some form of line feed.
	 * @param string $email  User email address containing some form of line feed.
	 * @param string $url    User URL containing some form of line feed.
	 */
	public function test_logged_in_comment_form_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		wp_set_current_user(
			self::factory()->user->create(
				array(
					'display_name' => $author,
					'user_email'   => $email,
					'user_url'     => $url,
				)
			)
		);

		$comment = wp_handle_comment_submission(
			array(
				'comment_post_ID' => self::$post_id,
				'comment'         => 'Logged-in comment form content.',
			)
		);

		$this->assertInstanceOf( 'WP_Comment', $comment );
		$this->assert_comment_notifications_not_injected( (int) $comment->comment_ID );
	}

	/**
	 * Ensures that author fields in a REST API request cannot add lines to the comment notifications.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections_with_valid_email
	 *
	 * @param string $author Author name containing some form of line feed.
	 * @param string $email  Author email address containing some form of line feed.
	 * @param string $url    Author URL containing some form of line feed.
	 */
	public function test_rest_api_comment_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_body_params(
			array(
				'post'         => self::$post_id,
				'author_name'  => $author,
				'author_email' => $email,
				'author_url'   => $url,
				'content'      => 'REST API content.',
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 201, $response->get_status() );
		$this->assert_comment_notifications_not_injected( $response->get_data()['id'] );
	}

	/**
	 * Ensures that the profile of a logged-in REST API commenter cannot add lines to the comment notifications.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections
	 *
	 * @param string $author Display name containing some form of line feed.
	 * @param string $email  User email address containing some form of line feed.
	 * @param string $url    User URL containing some form of line feed.
	 */
	public function test_logged_in_rest_api_comment_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		wp_set_current_user(
			self::factory()->user->create(
				array(
					'display_name' => $author,
					'user_email'   => $email,
					'user_url'     => $url,
				)
			)
		);

		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_body_params(
			array(
				'post'    => self::$post_id,
				'content' => 'Logged-in REST API content.',
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 201, $response->get_status() );
		$this->assert_comment_notifications_not_injected( $response->get_data()['id'] );
	}

	/**
	 * Ensures that editing a comment cannot add lines to the comment notifications.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections
	 *
	 * @param string $author Author name containing some form of line feed.
	 * @param string $email  Author email address containing some form of line feed.
	 * @param string $url    Author URL containing some form of line feed.
	 */
	public function test_comment_edit_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		wp_update_comment(
			wp_slash(
				array(
					'comment_ID'           => $comment_id,
					'comment_author'       => $author,
					'comment_author_email' => $email,
					'comment_author_url'   => $url,
				)
			)
		);

		$this->assert_comment_notifications_not_injected( $comment_id );
	}

	/**
	 * Ensures that values already stored in a comment cannot add lines to the comment notifications.
	 *
	 * Values may reach the database through plugins, imports, or direct queries
	 * which skip the save filters, so the notifications must not rely on them.
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_line_break_injections
	 *
	 * @param string $author Stored comment author.
	 * @param string $email  Stored comment author email address.
	 * @param string $url    Stored comment author URL.
	 */
	public function test_stored_comment_cannot_inject_into_comment_notifications( string $author, string $email, string $url ) {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'      => self::$post_id,
				'comment_author'       => $author,
				'comment_author_email' => $email,
				'comment_author_url'   => $url,
			)
		);

		$this->assert_comment_notifications_not_injected( $comment_id );
	}

	/**
	 * Data provider.
	 *
	 * Each value tries to end the line it is placed in, then add lines which
	 * replace the sender and add a recipient when read as email headers, or
	 * which look like part of the notification when read in the email body.
	 *
	 * @return array<non-falsy-string, array{ string, string, string }>
	 */
	public static function data_line_break_injections(): array {
		$author = static function ( $line_break ) {
			return "Name{$line_break}From: spoof@example.net{$line_break}Bcc: attacker@example.net{$line_break}X:";
		};

		$email = static function ( $line_break, $colon, $at ) {
			return "name{$line_break}Bcc{$colon}attacker{$at}example.net{$line_break}x@example.com";
		};

		$url = static function ( $line_break ) {
			return "https://example.net/{$line_break}Bcc:attacker@example.net";
		};

		return array(
			'Line feed'                             => array( $author( "\n" ), $email( "\n", ':', '@' ), $url( "\n" ) ),
			'Carriage return'                       => array( $author( "\r" ), $email( "\r", ':', '@' ), $url( "\r" ) ),
			'Carriage return and line feed'         => array( $author( "\r\n" ), $email( "\r\n", ':', '@' ), $url( "\r\n" ) ),
			'Escaped line feed'                     => array( $author( '&#10;' ), $email( '&#10;', '&#58;', '&#64;' ), $url( '&#10;' ) ),
			'Escaped line feed without semicolon'   => array( $author( '&#10' ), $email( '&#10', '&#58', '&#64' ), $url( '&#10' ) ),
			'Escaped line feed in hexadecimal'      => array( $author( '&#xA;' ), $email( '&#xA;', '&#x3A;', '&#x40;' ), $url( '&#xA;' ) ),
			'Escaped line feed with leading zeros'  => array( $author( '&#0010;' ), $email( '&#0010', '&#058', '&#064' ), $url( '&#0010;' ) ),
			'Escaped line feed by name'             => array( $author( '&NewLine;' ), $email( '&NewLine;', '&colon;', '&commat;' ), $url( '&NewLine;' ) ),
			'Escaped carriage return'               => array( $author( '&#13;' ), $email( '&#13', '&#58', '&#64' ), $url( '&#13;' ) ),
			'Escaped carriage return and line feed' => array( $author( '&#13;&#10;' ), $email( '&#13&#10', '&#58', '&#64' ), $url( '&#13;&#10;' ) ),
			'Carriage return and escaped line feed' => array( $author( "\r&#10;" ), $email( "\r&#10", '&#58', '&#64' ), $url( "\r&#10;" ) ),
			'Double-escaped line feed'              => array( $author( '&amp;#10;' ), $email( '&amp#10', '&#58', '&#64' ), $url( '&amp;#10;' ) ),
		);
	}

	/**
	 * Data provider for sources which reject email addresses that fail is_email().
	 *
	 * These sources refuse such submissions before saving them, so a valid
	 * address replaces those emails to still test the other fields.
	 *
	 * @return array<non-falsy-string, array{ string, string, string }>
	 */
	public static function data_line_break_injections_with_valid_email(): array {
		$data = self::data_line_break_injections();

		foreach ( $data as $name => $values ) {
			if ( ! is_email( $values[1] ) ) {
				$data[ $name ][1] = 'commenter@example.com';
			}
		}

		return $data;
	}

	/**
	 * Asserts that the notifications for a comment contain no lines added through its author fields.
	 *
	 * Sends the post author and moderator notifications, then checks the
	 * headers and body of every email sent.
	 *
	 * @param mixed $comment_id Comment ID, or an error value from attempting to create a comment.
	 */
	private function assert_comment_notifications_not_injected( $comment_id ) {
		$this->assertIsInt( $comment_id, 'The comment should have been created.' );

		reset_phpmailer_instance();

		$this->assertTrue( wp_notify_postauthor( $comment_id ), 'The post author notification should have been sent.' );
		$this->assertTrue( wp_notify_moderator( $comment_id ), 'The moderator notification should have been sent.' );

		$mailer = tests_retrieve_phpmailer_instance();

		$this->assertGreaterThanOrEqual( 2, count( $mailer->mock_sent ), 'Both notifications should have been sent.' );

		foreach ( $mailer->mock_sent as $sent ) {
			$this->assertSame( array(), $sent['cc'], 'The notification should not have Cc recipients.' );
			$this->assertSame( array(), $sent['bcc'], 'The notification should not have Bcc recipients.' );
			$this->assertSame( 1, preg_match_all( '/^From:/mi', $sent['header'] ), 'The notification should have one From header.' );
			$this->assertStringNotContainsString( '<spoof@example.net>', $sent['header'], 'The notification should be sent from the site address.' );
			$this->assertLessThanOrEqual( 1, preg_match_all( '/^Reply-To:/mi', $sent['header'] ), 'The notification should have at most one Reply-To header.' );
			$this->assertDoesNotMatchRegularExpression( '/^(From|Bcc|X):/m', $sent['body'], 'The notification body should not contain lines added through the author fields.' );
		}
	}

	/**
	 * @ticket 43805
	 *
	 * @covers ::wp_new_comment_notify_moderator
	 */
	public function test_wp_new_comment_notify_moderator_content_should_include_link_to_parent() {
		$c1 = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::$post_id,
			)
		);

		$c2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_parent'   => $c1,
				'comment_approved' => '0',
			)
		);

		add_filter( 'comment_moderation_text', array( $this, 'save_comment_notification_text' ) );
		wp_new_comment_notify_moderator( $c2 );
		remove_filter( 'comment_moderation_text', array( $this, 'save_comment_notification_text' ) );

		$this->assertStringContainsString( admin_url( "comment.php?action=editcomment&c={$c1}" ), self::$notify_message );
	}

	/**
	 * Callback for the `comment_notification_text` & `comment_moderation_text` filters.
	 *
	 * @param string $notify_message The comment notification or moderation email text.
	 * @return string
	 */
	public function save_comment_notification_text( $notify_message = '' ) {
		self::$notify_message = $notify_message;
		return $notify_message;
	}

	/**
	 * @ticket 12431
	 *
	 * @covers ::get_comment_meta
	 */
	public function test_wp_new_comment_with_meta() {
		$c = self::factory()->comment->create(
			array(
				'comment_approved' => '1',
				'comment_meta'     => array(
					'food'  => 'taco',
					'sauce' => 'fire',
				),
			)
		);

		$this->assertSame( 'fire', get_comment_meta( $c, 'sauce', true ) );
	}

	/**
	 * @ticket 8071
	 *
	 * @covers WP_Comment::get_children
	 */
	public function test_wp_comment_get_children_should_fill_children() {
		$c1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
			)
		);

		$c2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
				'comment_parent'   => $c1,
			)
		);

		$c3 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
				'comment_parent'   => $c2,
			)
		);

		$c4 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
				'comment_parent'   => $c1,
			)
		);

		$c5 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
			)
		);

		$c6 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_approved' => '1',
				'comment_parent'   => $c5,
			)
		);

		$comment  = get_comment( $c1 );
		$children = $comment->get_children();

		// Direct descendants of $c1.
		$this->assertEqualSets( array( $c2, $c4 ), array_values( wp_list_pluck( $children, 'comment_ID' ) ) );

		// Direct descendants of $c2.
		$this->assertEqualSets( array( $c3 ), array_values( wp_list_pluck( $children[ $c2 ]->get_children(), 'comment_ID' ) ) );
	}

	/**
	 * @ticket 27571
	 *
	 * @covers ::get_comment
	 */
	public function test_post_properties_should_be_lazyloaded() {
		$c = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		$post    = get_post( self::$post_id );
		$comment = get_comment( $c );

		$post_fields = array( 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt', 'post_status', 'comment_status', 'ping_status', 'post_name', 'to_ping', 'pinged', 'post_modified', 'post_modified_gmt', 'post_content_filtered', 'post_parent', 'guid', 'menu_order', 'post_type', 'post_mime_type', 'comment_count' );

		foreach ( $post_fields as $pf ) {
			$this->assertTrue( isset( $comment->$pf ), $pf );
			$this->assertSame( $post->$pf, $comment->$pf, $pf );
		}
	}


	/**
	 * Helper function to set up comment for 761 tests.
	 *
	 * @since 4.4.0
	 * @access public
	 */
	public function setup_notify_comment() {
		/**
		 * Prevent flood alert from firing.
		 */
		add_filter( 'comment_flood_filter', '__return_false' );

		/**
		 * Set up a comment for testing.
		 */
		$post = self::factory()->post->create(
			array(
				'post_author' => self::$user_id,
			)
		);

		$comment = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post,
			)
		);

		return array(
			'post'    => $post,
			'comment' => $comment,
		);
	}

	/**
	 * @ticket 761
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_notify_moderator_filter_moderation_notify_option_true_filter_false() {
		$comment_data = $this->setup_notify_comment();

		/**
		 * Test with moderator notification setting on, filter set to off.
		 * Should not send a notification.
		 */
		update_option( 'moderation_notify', 1 );
		add_filter( 'notify_moderator', '__return_false' );

		$notification_sent = $this->try_sending_moderator_notification( $comment_data['comment'], $comment_data['post'] );

		$this->assertFalse( $notification_sent, 'Moderator notification setting on, filter set to off' );

		remove_filter( 'notify_moderator', '__return_false' );
		remove_filter( 'comment_flood_filter', '__return_false' );
	}

	/**
	 * @ticket 761
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_notify_moderator_filter_moderation_notify_option_false_filter_true() {
		$comment_data = $this->setup_notify_comment();

		/**
		 * Test with moderator notification setting off, filter set to on.
		 * Should send a notification.
		 */
		update_option( 'moderation_notify', 0 );
		add_filter( 'notify_moderator', '__return_true' );

		$notification_sent = $this->try_sending_moderator_notification( $comment_data['comment'], $comment_data['post'] );

		$this->assertTrue( $notification_sent, 'Moderator notification setting off, filter set to on' );

		remove_filter( 'notify_moderator', '__return_true' );
		remove_filter( 'comment_flood_filter', '__return_false' );
	}

	/**
	 * @ticket 761
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_notify_post_author_filter_comments_notify_option_true_filter_false() {

		$comment_data = $this->setup_notify_comment();

		/**
		 * Test with author notification setting on, filter set to off.
		 * Should not send a notification.
		 */
		update_option( 'comments_notify', 1 );
		add_filter( 'notify_post_author', '__return_false' );

		$notification_sent = $this->try_sending_author_notification( $comment_data['comment'], $comment_data['post'] );

		$this->assertFalse( $notification_sent, 'Test with author notification setting on, filter set to off' );

		remove_filter( 'notify_post_author', '__return_false' );
		remove_filter( 'comment_flood_filter', '__return_false' );
	}

	/**
	 * @ticket 761
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_notify_post_author_filter_comments_notify_option_false_filter_true() {
		$comment_data = $this->setup_notify_comment();

		/**
		 * Test with author notification setting off, filter set to on.
		 * Should send a notification.
		 */
		update_option( 'comments_notify', 0 );
		add_filter( 'notify_post_author', '__return_true' );

		$notification_sent = $this->try_sending_author_notification( $comment_data['comment'], $comment_data['post'] );

		$this->assertTrue( $notification_sent, 'Test with author notification setting off, filter set to on' );

		remove_filter( 'notify_post_author', '__return_true' );
		remove_filter( 'comment_flood_filter', '__return_false' );
	}

	/**
	 * Helper function to test moderator notifications.
	 *
	 * @since 4.4.0
	 * @access public
	 */
	public function try_sending_moderator_notification( $comment, $post ) {

		// Don't approve comments, triggering notifications.
		add_filter( 'pre_comment_approved', '__return_false' );

		// Moderators are notified when a new comment is added.
		$data = array(
			'comment_post_ID'      => $post,
			'comment_author'       => 'Comment Author',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
		);
		wp_new_comment( $data );

		// Check to see if a notification email was sent to the moderator `admin@example.org`.
		if ( isset( $GLOBALS['phpmailer']->mock_sent )
			&& ! empty( $GLOBALS['phpmailer']->mock_sent )
			&& WP_TESTS_EMAIL === $GLOBALS['phpmailer']->mock_sent[0]['to'][0][0]
		) {
			$email_sent_when_comment_added = true;
			reset_phpmailer_instance();
		} else {
			$email_sent_when_comment_added = false;
		}

		return $email_sent_when_comment_added;
	}

	/**
	 * Helper function to test sending author notifications.
	 *
	 * @since 4.4.0
	 * @access public
	 */
	public function try_sending_author_notification( $comment, $post ) {

		// Approve comments, triggering notifications.
		add_filter( 'pre_comment_approved', '__return_true' );

		// Post authors possibly notified when a comment is approved on their post.
		wp_set_comment_status( $comment, 'approve' );

		// Check to see if a notification email was sent to the post author `author@example.com`.
		if ( isset( $GLOBALS['phpmailer']->mock_sent )
			&& ! empty( $GLOBALS['phpmailer']->mock_sent )
			&& 'author@example.com' === $GLOBALS['phpmailer']->mock_sent[0]['to'][0][0]
		) {
			$email_sent_when_comment_approved = true;
		} else {
			$email_sent_when_comment_approved = false;
		}
		reset_phpmailer_instance();

		// Post authors are notified when a new comment is added to their post.
		$data = array(
			'comment_post_ID'      => $post,
			'comment_author'       => 'Comment Author',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
		);
		wp_new_comment( $data );

		// Check to see if a notification email was sent to the post author `author@example.com`.
		if ( isset( $GLOBALS['phpmailer']->mock_sent ) &&
			! empty( $GLOBALS['phpmailer']->mock_sent ) &&
			'author@example.com' === $GLOBALS['phpmailer']->mock_sent[0]['to'][0][0] ) {
				$email_sent_when_comment_added = true;
				reset_phpmailer_instance();
		} else {
			$email_sent_when_comment_added = false;
		}

		return $email_sent_when_comment_approved || $email_sent_when_comment_added;
	}

	/**
	 * @covers ::_close_comments_for_old_post
	 */
	public function test_close_comments_for_old_post() {
		update_option( 'close_comments_for_old_posts', true );
		// Close comments more than one day old.
		update_option( 'close_comments_days_old', 1 );

		$old_date    = date_create( '-25 hours' );
		$old_post_id = self::factory()->post->create( array( 'post_date' => date_format( $old_date, 'Y-m-d H:i:s' ) ) );

		$old_post_comment_status = _close_comments_for_old_post( true, $old_post_id );
		$this->assertFalse( $old_post_comment_status );

		$new_post_comment_status = _close_comments_for_old_post( true, self::$post_id );
		$this->assertTrue( $new_post_comment_status );
	}

	/**
	 * @covers ::_close_comments_for_old_post
	 */
	public function test_close_comments_for_old_post_undated_draft() {
		$draft_id             = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_type'   => 'post',
			)
		);
		$draft_comment_status = _close_comments_for_old_post( true, $draft_id );

		$this->assertTrue( $draft_comment_status );
	}

	/**
	 * @ticket 35276
	 *
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment_author_id_and_agent() {

		$default_data = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'Comment Author',
			'comment_author_IP'    => '192.168.0.1',
			'comment_agent'        => 'WRONG_AGENT',
			'comment_author_url'   => '',
			'comment_author_email' => '',
			'comment_type'         => '',
			'comment_content'      => 'Comment',
		);

		$comment_id = wp_new_comment( $default_data );

		// Confirm that the IP and Agent are correct on initial save.
		$save = get_comment( $comment_id );
		$this->assertSame( $default_data['comment_author_IP'], $save->comment_author_IP );
		$this->assertSame( $default_data['comment_agent'], $save->comment_agent );

		// Update the comment.
		wp_update_comment(
			array(
				'comment_ID'        => $comment_id,
				'comment_author_IP' => '111.111.1.1',
				'comment_agent'     => 'SHIELD_AGENT',
			)
		);

		// Retrieve and check the new values.
		$updated = get_comment( $comment_id );
		$this->assertSame( '111.111.1.1', $updated->comment_author_IP );
		$this->assertSame( 'SHIELD_AGENT', $updated->comment_agent );
	}

	/**
	 * @covers ::wp_get_comment_fields_max_lengths
	 */
	public function test_wp_get_comment_fields_max_lengths() {
		$expected = array(
			'comment_author'       => 245,
			'comment_author_email' => 100,
			'comment_author_url'   => 200,
			'comment_content'      => 65525,
		);

		$lengths = wp_get_comment_fields_max_lengths();

		$this->assertNotEmpty( $lengths );

		foreach ( $lengths as $field => $length ) {
			$this->assertSame( $expected[ $field ], $length );
		}
	}

	/**
	 * @covers ::wp_update_comment
	 */
	public function test_update_should_invalidate_comment_cache() {
		global $wpdb;

		$c = self::factory()->comment->create( array( 'comment_author' => 'Foo' ) );

		$comment = get_comment( $c );
		$this->assertSame( 'Foo', $comment->comment_author );

		wp_update_comment(
			array(
				'comment_ID'     => $c,
				'comment_author' => 'Bar',
			)
		);

		$comment = get_comment( $c );

		$this->assertSame( 'Bar', $comment->comment_author );
	}

	/**
	 * @covers ::wp_trash_comment
	 */
	public function test_trash_should_invalidate_comment_cache() {
		global $wpdb;

		$c = self::factory()->comment->create();

		$comment = get_comment( $c );

		wp_trash_comment( $c );

		$comment = get_comment( $c );

		$this->assertSame( 'trash', $comment->comment_approved );
	}

	/**
	 * @covers ::wp_untrash_comment
	 */
	public function test_untrash_should_invalidate_comment_cache() {
		global $wpdb;

		$c = self::factory()->comment->create();
		wp_trash_comment( $c );

		$comment = get_comment( $c );
		$this->assertSame( 'trash', $comment->comment_approved );

		wp_untrash_comment( $c );

		$comment = get_comment( $c );

		$this->assertSame( '1', $comment->comment_approved );
	}

	/**
	 * @covers ::wp_spam_comment
	 */
	public function test_spam_should_invalidate_comment_cache() {
		global $wpdb;

		$c = self::factory()->comment->create();

		$comment = get_comment( $c );

		wp_spam_comment( $c );

		$comment = get_comment( $c );

		$this->assertSame( 'spam', $comment->comment_approved );
	}

	/**
	 * @covers ::wp_unspam_comment
	 */
	public function test_unspam_should_invalidate_comment_cache() {
		global $wpdb;

		$c = self::factory()->comment->create();
		wp_spam_comment( $c );

		$comment = get_comment( $c );
		$this->assertSame( 'spam', $comment->comment_approved );

		wp_unspam_comment( $c );

		$comment = get_comment( $c );

		$this->assertSame( '1', $comment->comment_approved );
	}

	/**
	 * Tests that trashing a top-level note also trashes all direct child notes.
	 *
	 * @ticket 64240
	 * @covers ::wp_trash_comment
	 * @dataProvider data_comment_approved_statuses
	 */
	public function test_wp_trash_comment_trashes_child_notes( $approved_status ) {
		// Create a parent note (top-level, comment_parent=0).
		$parent_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => $approved_status,
			)
		);

		// Create child notes under the parent.
		$child_note_1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => $approved_status,
			)
		);

		$child_note_2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => $approved_status,
			)
		);

		$child_note_3 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => $approved_status,
			)
		);

		// Trash the parent note.
		wp_trash_comment( $parent_note );

		// Verify parent note is trashed.
		$this->assertSame( 'trash', get_comment( $parent_note )->comment_approved );

		// Verify all child notes are also trashed.
		$this->assertSame( 'trash', get_comment( $child_note_1 )->comment_approved );
		$this->assertSame( 'trash', get_comment( $child_note_2 )->comment_approved );
		$this->assertSame( 'trash', get_comment( $child_note_3 )->comment_approved );
	}

	/**
	 * Data provider for test_wp_trash_comment_trashes_child_notes.
	 */
	public static function data_comment_approved_statuses() {
		return array(
			array( '1' ),
			array( '0' ),
		);
	}

	/**
	 * Tests that trashing a regular comment does NOT trash its children.
	 *
	 * @ticket 64240
	 * @covers ::wp_trash_comment
	 */
	public function test_wp_trash_comment_does_not_trash_child_comments() {
		// Create a parent comment (default type='comment').
		$parent_comment = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'comment',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		// Create child comments under the parent.
		$child_comment_1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'comment',
				'comment_parent'   => $parent_comment,
				'comment_approved' => '1',
			)
		);

		$child_comment_2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'comment',
				'comment_parent'   => $parent_comment,
				'comment_approved' => '1',
			)
		);

		// Trash the parent comment.
		wp_trash_comment( $parent_comment );

		// Verify parent comment is trashed.
		$this->assertSame( 'trash', get_comment( $parent_comment )->comment_approved );

		// Verify child comments are NOT trashed (maintaining existing behavior).
		$this->assertSame( '1', get_comment( $child_comment_1 )->comment_approved );
		$this->assertSame( '1', get_comment( $child_comment_2 )->comment_approved );
	}

	/**
	 * Tests that trashing a child note does not affect parent or siblings.
	 *
	 * @ticket 64240
	 * @covers ::wp_trash_comment
	 */
	public function test_wp_trash_comment_child_note_does_not_affect_parent_or_siblings() {
		// Create a parent note.
		$parent_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		// Create multiple child notes.
		$child_note_1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => '1',
			)
		);

		$child_note_2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => '1',
			)
		);

		$child_note_3 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => '1',
			)
		);

		// Trash only one child note.
		wp_trash_comment( $child_note_2 );

		// Verify the parent note is still approved.
		$this->assertSame( '1', get_comment( $parent_note )->comment_approved );

		// Verify the trashed child is trashed.
		$this->assertSame( 'trash', get_comment( $child_note_2 )->comment_approved );

		// Verify sibling notes are still approved.
		$this->assertSame( '1', get_comment( $child_note_1 )->comment_approved );
		$this->assertSame( '1', get_comment( $child_note_3 )->comment_approved );
	}

	/**
	 * Tests that only top-level notes trigger child deletion.
	 *
	 * @ticket 64240
	 * @covers ::wp_trash_comment
	 */
	public function test_wp_trash_comment_only_top_level_notes_trigger_child_deletion() {
		// Create a parent note.
		$parent_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		// Create a child note (not top-level, has comment_parent > 0).
		$child_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => '1',
			)
		);

		// Create a sibling note (also not top-level).
		$sibling_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => '1',
			)
		);

		// Trash the child note (which has comment_parent > 0).
		wp_trash_comment( $child_note );

		// Verify the child note is trashed.
		$this->assertSame( 'trash', get_comment( $child_note )->comment_approved );

		// Verify the parent note is NOT trashed.
		$this->assertSame( '1', get_comment( $parent_note )->comment_approved );

		// Verify the sibling note is NOT trashed (no cascade since child is not top-level).
		$this->assertSame( '1', get_comment( $sibling_note )->comment_approved );
	}

	/**
	 * Tests that untrashing a top-level note restores the child notes trashed along with it.
	 *
	 * @ticket 66255
	 *
	 * @covers ::wp_untrash_comment
	 *
	 * @dataProvider data_comment_approved_statuses
	 *
	 * @param string $approved_status The approved status of the notes.
	 */
	public function test_wp_untrash_comment_restores_child_notes( $approved_status ) {
		$parent_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => $approved_status,
			)
		);

		$child_note_1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => $approved_status,
			)
		);

		$child_note_2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => $approved_status,
			)
		);

		wp_trash_comment( $parent_note );

		$this->assertTrue( wp_untrash_comment( $parent_note ), 'Expected the parent note to be restored.' );
		$this->assertSame( $approved_status, get_comment( $parent_note )->comment_approved, 'Expected the parent note to have its original status.' );
		$this->assertSame( $approved_status, get_comment( $child_note_1 )->comment_approved, 'Expected the first child note to be restored.' );
		$this->assertSame( $approved_status, get_comment( $child_note_2 )->comment_approved, 'Expected the second child note to be restored.' );
		$this->assertSame( '', get_comment_meta( $parent_note, '_wp_trash_meta_children', true ), 'Expected the list of trashed children to be deleted.' );
	}

	/**
	 * Tests that untrashing a top-level note does not restore a child note trashed individually beforehand.
	 *
	 * @ticket 66255
	 *
	 * @covers ::wp_trash_comment
	 * @covers ::wp_untrash_comment
	 */
	public function test_wp_untrash_comment_does_not_restore_child_note_trashed_individually() {
		$parent_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$child_note_1 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => '1',
			)
		);

		$child_note_2 = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => '1',
			)
		);

		wp_trash_comment( $child_note_2 );

		$this->assertTrue( wp_trash_comment( $parent_note ), 'Expected the parent note to be trashed.' );
		$this->assertSame( array( $child_note_1 ), get_comment_meta( $parent_note, '_wp_trash_meta_children', true ), 'Expected only the child note trashed along with the parent to be recorded.' );

		$this->assertTrue( wp_untrash_comment( $parent_note ), 'Expected the parent note to be restored.' );
		$this->assertSame( '1', get_comment( $parent_note )->comment_approved, 'Expected the parent note to be restored.' );
		$this->assertSame( '1', get_comment( $child_note_1 )->comment_approved, 'Expected the child note trashed along with the parent to be restored.' );
		$this->assertSame( 'trash', get_comment( $child_note_2 )->comment_approved, 'Expected the child note trashed individually to stay in the Trash.' );
	}

	/**
	 * Tests that untrashing a top-level note does not affect a child note restored individually in the meantime.
	 *
	 * @ticket 66255
	 *
	 * @covers ::wp_untrash_comment
	 */
	public function test_wp_untrash_comment_skips_child_note_restored_individually() {
		$parent_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$child_note = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $parent_note,
				'comment_approved' => '1',
			)
		);

		wp_trash_comment( $parent_note );
		wp_untrash_comment( $child_note );
		wp_set_comment_status( $child_note, 'hold' );

		$this->assertTrue( wp_untrash_comment( $parent_note ), 'Expected the parent note to be restored.' );
		$this->assertSame( '0', get_comment( $child_note )->comment_approved, 'Expected the current status of the child note to be kept.' );
	}

	/**
	 * Tests that trashing a top-level comment of a type other than note does not trash its children.
	 *
	 * @ticket 66255
	 *
	 * @covers ::wp_trash_comment
	 *
	 * @dataProvider data_non_note_comment_types
	 *
	 * @param string $comment_type The comment type of the comments.
	 */
	public function test_wp_trash_comment_does_not_trash_children_of_other_comment_types( $comment_type ) {
		$parent_comment = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => $comment_type,
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$child_comment = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => $comment_type,
				'comment_parent'   => $parent_comment,
				'comment_approved' => '1',
			)
		);

		$this->assertTrue( wp_trash_comment( $parent_comment ), 'Expected the parent comment to be trashed.' );
		$this->assertSame( '1', get_comment( $child_comment )->comment_approved, 'Expected the child comment not to be modified.' );
	}

	/**
	 * Tests that trashing a top-level comment of a type other than note does not record its children.
	 *
	 * @ticket 66255
	 *
	 * @covers ::wp_trash_comment
	 *
	 * @dataProvider data_non_note_comment_types
	 *
	 * @param string $comment_type The comment type of the comments.
	 */
	public function test_wp_trash_comment_does_not_record_children_of_other_comment_types( $comment_type ) {
		$parent_comment = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => $comment_type,
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => $comment_type,
				'comment_parent'   => $parent_comment,
				'comment_approved' => '1',
			)
		);

		wp_trash_comment( $parent_comment );

		$this->assertSame( array(), get_comment_meta( $parent_comment, '_wp_trash_meta_children' ), 'Expected no children to be recorded.' );
	}

	/**
	 * Tests that untrashing a top-level comment of a type other than note does not modify its children.
	 *
	 * @ticket 66255
	 *
	 * @covers ::wp_untrash_comment
	 *
	 * @dataProvider data_non_note_comment_types
	 *
	 * @param string $comment_type The comment type of the comments.
	 */
	public function test_wp_untrash_comment_does_not_modify_children_of_other_comment_types( $comment_type ) {
		$parent_comment = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => $comment_type,
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$trashed_child = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => $comment_type,
				'comment_parent'   => $parent_comment,
				'comment_approved' => '1',
			)
		);

		$held_child = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => $comment_type,
				'comment_parent'   => $parent_comment,
				'comment_approved' => '0',
			)
		);

		wp_trash_comment( $trashed_child );
		wp_trash_comment( $parent_comment );

		// Record the trashed child anyway, to ensure that the comment type is checked before restoring children.
		add_comment_meta( $parent_comment, '_wp_trash_meta_children', array( $trashed_child ) );

		$this->assertTrue( wp_untrash_comment( $parent_comment ), 'Expected the parent comment to be restored.' );
		$this->assertSame( '1', get_comment( $parent_comment )->comment_approved, 'Expected the parent comment to have its original status.' );
		$this->assertSame( 'trash', get_comment( $trashed_child )->comment_approved, 'Expected the trashed child comment to stay in the Trash.' );
		$this->assertSame( '0', get_comment( $held_child )->comment_approved, 'Expected the held child comment not to be modified.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string }>
	 */
	public static function data_non_note_comment_types() {
		return array(
			'comment'   => array( 'comment' ),
			'pingback'  => array( 'pingback' ),
			'trackback' => array( 'trackback' ),
			'custom'    => array( 'review' ),
		);
	}

	/**
	 * Creates an approved reaction on a note.
	 *
	 * @param int    $note_id Parent note comment ID.
	 * @param string $key     Reaction hex key.
	 * @return int Reaction comment ID.
	 */
	private function create_reaction_on_note( $note_id, $key = '2764' ) {
		return self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'reaction',
				'comment_parent'   => $note_id,
				'comment_approved' => '1',
				'comment_content'  => $key,
			)
		);
	}

	/**
	 * Tests that permanently deleting a note deletes its reactions.
	 *
	 * wp_delete_comment() reparents a deleted comment's children one level up.
	 * A reaction only means anything attached to its note, so without a cascade
	 * it would survive as an approved top-level row still carrying the
	 * reactor's identity.
	 *
	 * @ticket 64638
	 * @covers ::wp_delete_comment
	 */
	public function test_wp_delete_comment_deletes_note_reactions() {
		$note_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$reaction_1 = $this->create_reaction_on_note( $note_id );
		$reaction_2 = $this->create_reaction_on_note( $note_id, '1f680' );

		wp_delete_comment( $note_id, true );

		$this->assertNull( get_comment( $reaction_1 ), 'The first reaction outlived its note.' );
		$this->assertNull( get_comment( $reaction_2 ), 'The second reaction outlived its note.' );
		$this->assertSame(
			array(),
			get_comments(
				array(
					'post_id' => self::$post_id,
					'type'    => 'reaction',
					'status'  => 'all',
					'fields'  => 'ids',
				)
			),
			'Reaction rows remained after the note was permanently deleted.'
		);
	}

	/**
	 * Tests that deleting a note reply takes only that reply's reactions.
	 *
	 * @ticket 64638
	 * @covers ::wp_delete_comment
	 */
	public function test_wp_delete_comment_deletes_note_reply_reactions() {
		$note_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$reply_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $note_id,
				'comment_approved' => '1',
			)
		);

		$note_reaction  = $this->create_reaction_on_note( $note_id );
		$reply_reaction = $this->create_reaction_on_note( $reply_id );

		wp_delete_comment( $reply_id, true );

		$this->assertNull( get_comment( $reply_reaction ), "The reply's reaction outlived the reply." );
		$this->assertNotNull( get_comment( $note_reaction ), "The root note's reaction should be untouched." );
	}

	/**
	 * Tests that a regular comment's children are still reparented.
	 *
	 * The reaction cascade must not change how any other comment type behaves.
	 *
	 * @ticket 64638
	 * @covers ::wp_delete_comment
	 */
	public function test_wp_delete_comment_still_reparents_non_note_children() {
		$parent_comment = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'comment',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$child_comment = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'comment',
				'comment_parent'   => $parent_comment,
				'comment_approved' => '1',
			)
		);

		wp_delete_comment( $parent_comment, true );

		$child = get_comment( $child_comment );
		$this->assertNotNull( $child, 'The child comment should survive its parent.' );
		$this->assertSame( '0', $child->comment_parent, 'The child comment should have moved up a level.' );
	}

	/**
	 * Tests that trashing a note carries its reactions along.
	 *
	 * Core cascades a trashed note to its `note` children only, so without this
	 * a reaction stays approved under a trashed note.
	 *
	 * @ticket 64638
	 * @covers ::wp_trash_comment
	 */
	public function test_wp_trash_comment_trashes_note_reactions() {
		if ( ! EMPTY_TRASH_DAYS ) {
			$this->markTestSkipped( 'Trash is disabled, so trashing permanently deletes.' );
		}

		$note_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$reaction_id = $this->create_reaction_on_note( $note_id );

		wp_trash_comment( $note_id );
		$this->assertSame( 'trash', get_comment( $reaction_id )->comment_approved, 'The reaction stayed approved under a trashed note.' );
	}

	/**
	 * Tests that trashing a note reply carries that reply's reactions along.
	 *
	 * @ticket 64638
	 * @covers ::wp_trash_comment
	 */
	public function test_wp_trash_comment_trashes_note_reply_reactions() {
		if ( ! EMPTY_TRASH_DAYS ) {
			$this->markTestSkipped( 'Trash is disabled, so trashing permanently deletes.' );
		}

		$note_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => 0,
				'comment_approved' => '1',
			)
		);

		$reply_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_parent'   => $note_id,
				'comment_approved' => '1',
			)
		);

		$reply_reaction = $this->create_reaction_on_note( $reply_id );

		// Trashing the root cascades to the reply, which brings its reactions.
		wp_trash_comment( $note_id );

		$this->assertSame( 'trash', get_comment( $reply_id )->comment_approved, 'The reply was not trashed.' );
		$this->assertSame( 'trash', get_comment( $reply_reaction )->comment_approved, "The reply's reaction was not trashed." );
	}

	/**
	 * A reaction the user already removed is trashed, not deleted, so deleting
	 * its note must take it along too rather than leave it orphaned.
	 *
	 * @ticket 64638
	 *
	 * @covers ::wp_delete_comment
	 */
	public function test_wp_delete_comment_deletes_trashed_note_reactions() {
		$note_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_approved' => '1',
			)
		);

		$approved = $this->create_reaction_on_note( $note_id );
		$trashed  = $this->create_reaction_on_note( $note_id, '1f680' );
		wp_trash_comment( $trashed );

		wp_delete_comment( $note_id, true );

		$this->assertNull( get_comment( $approved ), 'The approved reaction was not deleted.' );
		$this->assertNull( get_comment( $trashed ), 'The trashed reaction was left behind.' );
	}

	/**
	 * Trashing a note trashes its reactions, so permanently deleting the
	 * trashed note must take those reactions along, as well as any the user
	 * removed earlier.
	 *
	 * @ticket 64638
	 *
	 * @covers ::wp_delete_comment
	 */
	public function test_wp_delete_comment_deletes_reactions_of_trashed_note() {
		if ( ! EMPTY_TRASH_DAYS ) {
			$this->markTestSkipped( 'Trash is disabled, so trashing permanently deletes.' );
		}

		$note_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post_id,
				'comment_type'     => 'note',
				'comment_approved' => '1',
			)
		);

		$removed_id = $this->create_reaction_on_note( $note_id );
		wp_trash_comment( $removed_id );
		$live_id = $this->create_reaction_on_note( $note_id );

		wp_trash_comment( $note_id );
		wp_delete_comment( $note_id, true );

		$this->assertNull( get_comment( $live_id ), 'A reaction trashed with its note outlived it.' );
		$this->assertNull( get_comment( $removed_id ), 'A reaction the user removed outlived its note.' );
	}

	/**
	 * @ticket 61244
	 *
	 * @covers ::get_comment
	 */
	public function test_get_comment_filter() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		$comment = get_comment( $comment_id );
		$this->assertInstanceOf( WP_Comment::class, $comment );
		$this->assertSame( $comment_id, (int) $comment->comment_ID, 'Expected the same comment.' );

		add_filter( 'get_comment', '__return_null' );
		$this->assertNull( get_comment( $comment_id ), 'Expected get_comment() to return null when get_comment filter returns null.' );
	}

	/**
	 * @ticket 64898
	 *
	 * @covers ::get_comment
	 */
	public function test_get_comment_should_only_treat_numeric_values_as_comment_ids(): void {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		$comment = get_comment( (string) $comment_id );
		$this->assertInstanceOf( WP_Comment::class, $comment, 'Expected a numeric string to be treated as a comment ID.' );
		$this->assertSame( (string) $comment_id, $comment->comment_ID, 'Expected the same comment.' );

		$this->assertNull( get_comment( $comment_id . 'abc' ), 'Expected a malformed numeric string not to be cast to a comment ID.' );
		$this->assertNull( get_comment( true ), 'Expected true not to be cast to comment ID 1.' ); // @phpstan-ignore argument.type (Intentionally passing an invalid value.)
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_insert_comment
	 * @covers ::_wp_html_encode_utf8_for_utf8mb3_columns
	 */
	public function test_wp_insert_comment_encodes_emoji_for_utf8mb3_columns(): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID' => self::$post_id,
				'comment_author'  => 'foo😈bar',
				'comment_content' => 'foo😎baz',
			)
		);

		$this->assertIsInt( $comment_id, 'Expected wp_insert_comment() to return the new comment ID.' );

		$comment = get_comment( $comment_id );

		$this->assertSame( 'foo&#x1f608;bar', $comment->comment_author );
		$this->assertSame( 'foo&#x1f60e;baz', $comment->comment_content );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_handle_comment_submission
	 * @covers ::wp_check_comment_data_max_lengths
	 *
	 * @dataProvider data_comment_encoded_length
	 *
	 * @param string $input         Submission field name.
	 * @param string $column        Comment table column name.
	 * @param string $prefix        ASCII prefix before the four-byte characters.
	 * @param int    $count         Number of four-byte characters.
	 * @param bool   $should_insert Whether the encoded value fits the comment field limit.
	 */
	public function test_wp_handle_comment_submission_checks_encoded_length( $input, $column, $prefix, $count, $should_insert ): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );

		$submission = array(
			'comment_post_ID' => self::$post_id,
			'author'          => 'Comment author',
			'email'           => 'author@example.org',
			'comment'         => 'Comment content.',
		);

		$submission[ $input ] = $prefix . str_repeat( '😀', $count );
		$before               = get_comments( array( 'count' => true ) );
		$result               = wp_handle_comment_submission( $submission );

		if ( $should_insert ) {
			$this->assertInstanceOf( WP_Comment::class, $result );
			$this->assertSame( $prefix . str_repeat( '&#x1f600;', $count ), $result->$column );
		} else {
			$this->assertSame( $before, get_comments( array( 'count' => true ) ), 'The overlong comment should not be inserted.' );
			$this->assertWPError( $result );
			$this->assertSame( $column . '_column_length', $result->get_error_code() );
		}
	}

	/**
	 * Submissions at or one byte over the form limit after encoding.
	 *
	 * @return array<non-falsy-string, array{ string, string, string, int, bool }>
	 */
	public static function data_comment_encoded_length(): array {
		return array(
			'245-byte author'     => array( 'author', 'comment_author', 'ab', 27, true ),
			'246-byte author'     => array( 'author', 'comment_author', 'abc', 27, false ),
			'65,525-byte content' => array( 'comment', 'comment_content', 'abcde', 7280, true ),
			'65,526-byte content' => array( 'comment', 'comment_content', 'abcdef', 7280, false ),
		);
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_rejects_overlong_encoded_author_on_retry(): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );
		add_filter(
			'pre_comment_author_name',
			static function ( $author ) {
				return 'Comment author ' . $author;
			}
		);

		$before = get_comments( array( 'count' => true ) );
		$result = wp_handle_comment_submission(
			array(
				'comment_post_ID' => self::$post_id,
				'author'          => 'ab' . str_repeat( '😀', 27 ),
				'email'           => 'author@example.org',
				'comment'         => 'Comment with an overlong filtered author name.',
			)
		);

		$this->assertSame( $before, get_comments( array( 'count' => true ) ), 'The overlong comment should not be inserted.' );
		$this->assertWPError( $result );
		$this->assertSame( 'comment_author_column_length', $result->get_error_code() );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_insert_comment
	 */
	public function test_wp_insert_comment_does_not_encode_emoji_for_utf8mb4_columns(): void {
		global $wpdb;

		if ( 'utf8mb4' !== $wpdb->get_col_charset( $wpdb->comments, 'comment_author' )
			|| 'utf8mb4' !== $wpdb->get_col_charset( $wpdb->comments, 'comment_content' )
		) {
			$this->markTestSkipped( 'This test requires utf8mb4 comment author and content columns.' );
		}

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID' => self::$post_id,
				'comment_author'  => 'foo😈bar',
				'comment_content' => 'foo😎baz',
			)
		);

		$this->assertIsInt( $comment_id, 'Expected wp_insert_comment() to return the new comment ID.' );

		$comment = get_comment( $comment_id );

		$this->assertSame( 'foo😈bar', $comment->comment_author );
		$this->assertSame( 'foo😎baz', $comment->comment_content );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_update_comment
	 * @covers ::_wp_html_encode_utf8_for_utf8mb3_columns
	 */
	public function test_wp_update_comment_encodes_emoji_for_utf8mb3_columns(): void {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$post_id ) );

		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );

		$result = wp_update_comment(
			array(
				'comment_ID'      => $comment_id,
				'comment_author'  => 'foo😈bar',
				'comment_content' => 'foo😎baz',
			)
		);

		$this->assertSame( 1, $result );

		$comment = get_comment( $comment_id );

		$this->assertSame( 'foo&#x1f608;bar', $comment->comment_author );
		$this->assertSame( 'foo&#x1f60e;baz', $comment->comment_content );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_update_comment
	 */
	public function test_wp_update_comment_preserves_reference_case_on_utf8mb3(): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID' => self::$post_id,
				'comment_author'  => 'Bob 😀 &#x1F600;',
				'comment_content' => "Hello 😎 &#x1F60E; \u{10ABCD}",
			)
		);
		$before     = get_comment( $comment_id );

		$result = wp_update_comment(
			array(
				'comment_ID'    => $comment_id,
				'comment_karma' => 1,
			)
		);

		$this->assertSame( 1, $result );

		$after = get_comment( $comment_id );
		$this->assertSame( $before->comment_author, $after->comment_author );
		$this->assertSame( $before->comment_content, $after->comment_content );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_handle_comment_submission
	 * @covers ::wp_check_comment_data
	 *
	 * @dataProvider data_comment_keywords_on_utf8mb3
	 *
	 * @param string $option   Comment keyword list.
	 * @param string $keyword  Keyword to match in the submitted comment.
	 * @param string $expected Expected approval status.
	 */
	public function test_comment_keywords_match_malformed_utf8_on_utf8mb3( $option, $keyword, $expected ): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );
		update_option( 'comment_previously_approved', '0' );
		add_filter(
			"pre_option_{$option}",
			static function () use ( $keyword ) {
				return $keyword;
			}
		);

		$comment = wp_handle_comment_submission(
			array(
				'comment_post_ID' => self::$post_id,
				'author'          => 'Bob',
				'email'           => 'bob@example.org',
				'comment'         => "Hello \xC0 😀",
			)
		);

		$this->assertInstanceOf( WP_Comment::class, $comment );
		$this->assertSame( $expected, $comment->comment_approved );
		$this->assertSame( "Hello \u{FFFD} &#x1f600;", $comment->comment_content );
	}

	/**
	 * @return array<non-falsy-string, array{ string, string, string }>
	 */
	public static function data_comment_keywords_on_utf8mb3(): array {
		return array(
			'moderated word'  => array( 'moderation_keys', 'Hello', '0' ),
			'disallowed word' => array( 'disallowed_keys', 'Hello', 'trash' ),
			'moderated emoji' => array( 'moderation_keys', '😀', '0' ),
		);
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_allow_comment
	 */
	public function test_duplicate_comment_with_emoji_is_rejected_on_utf8mb3(): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );

		$submission = array(
			'comment_post_ID' => self::$post_id,
			'author'          => 'Bob 😀',
			'email'           => 'bob@example.org',
			'comment'         => 'Hello 😀',
		);
		$this->assertInstanceOf( WP_Comment::class, wp_handle_comment_submission( $submission ) );

		$result = wp_handle_comment_submission( $submission );
		$this->assertWPError( $result );
		$this->assertSame( 'comment_duplicate', $result->get_error_code() );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::check_comment
	 */
	public function test_previously_approved_author_with_emoji_is_recognized_on_utf8mb3(): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );
		update_option( 'comment_previously_approved', '1' );

		$author = 'Bob 😀';
		$email  = 'bob@example.org';
		self::factory()->comment->create(
			array(
				'comment_post_ID'      => self::$post_id,
				'comment_author'       => $author,
				'comment_author_email' => $email,
				'comment_approved'     => 1,
			)
		);

		$this->assertTrue( check_comment( $author, $email, '', 'Another comment.', '', '', 'comment' ) );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::comment_exists
	 */
	public function test_comment_exists_finds_author_with_emoji_on_utf8mb3(): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );

		$author = "O'Brien 😀";
		$date   = '2014-05-06 12:00:00';
		wp_insert_comment(
			array(
				'comment_post_ID' => self::$post_id,
				'comment_author'  => wp_slash( $author ),
				'comment_date'    => $date,
			)
		);

		$this->assertSame( (string) self::$post_id, comment_exists( wp_slash( $author ), $date ) );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_new_comment
	 */
	public function test_wp_new_comment_preserves_author_over_form_limit_when_truncating_url(): void {
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_comment_fields' ), 10, 3 );

		// The encoded author is 250 bytes. The column holds 255 and the form allows 245.
		$commentdata = array(
			'comment_post_ID'      => self::$post_id,
			'comment_author'       => 'aaaaaaa' . str_repeat( '😀', 27 ),
			'comment_author_email' => 'ann@example.org',
			'comment_author_url'   => 'https://example.org/' . str_repeat( 'a', 181 ),
			'comment_content'      => 'Hello 😎',
		);

		$approved_data = null;
		add_filter(
			'pre_comment_approved',
			static function ( $approved, $data ) use ( &$approved_data ) {
				$approved_data = $data;
				return $approved;
			},
			10,
			2
		);

		$comment_id = wp_new_comment( $commentdata, true );
		$this->assertIsInt( $comment_id );
		$comment = get_comment( $comment_id );

		$this->assertSame( substr( $commentdata['comment_author_url'], 0, 200 ), $comment->comment_author_url );
		$this->assertSame( 'aaaaaaa' . str_repeat( '&#x1f600;', 27 ), $comment->comment_author );
		$this->assertSame( 'Hello &#x1f60e;', $comment->comment_content );
		$this->assertSame( $commentdata['comment_author'], $approved_data['comment_author'] );
		$this->assertSame( $commentdata['comment_content'], $approved_data['comment_content'] );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::wp_insert_comment
	 * @covers ::wp_update_comment
	 */
	public function test_comment_on_latin1_columns_is_stored_unchanged(): void {
		global $wpdb;

		if ( 'utf8mb4' !== $wpdb->get_col_charset( $wpdb->comments, 'comment_author' )
			|| 'utf8mb4' !== $wpdb->get_col_charset( $wpdb->comments, 'comment_content' )
		) {
			$this->markTestSkipped( 'This test requires utf8mb4 comment author and content columns.' );
		}

		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_latin1_for_comment_fields' ), 10, 3 );

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID' => self::$post_id,
				'comment_author'  => 'José 😀',
				'comment_content' => 'Café 😀',
			)
		);

		$this->assertIsInt( $comment_id, 'Expected wp_insert_comment() to return the new comment ID.' );

		$comment = get_comment( $comment_id );

		$this->assertSame( 'José 😀', $comment->comment_author );
		$this->assertSame( 'Café 😀', $comment->comment_content );

		$result = wp_update_comment(
			array(
				'comment_ID'    => $comment_id,
				'comment_karma' => 1,
			)
		);

		$this->assertSame( 1, $result );
		$this->assertSame( 'José 😀', get_comment( $comment_id )->comment_author, 'Expected wp_update_comment() to leave the author unchanged.' );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::check_comment
	 * @covers ::comment_exists
	 * @covers ::wp_allow_comment
	 */
	public function test_lookups_on_latin1_columns_find_existing_comment(): void {
		update_option( 'comment_previously_approved', '1' );

		$author  = 'José';
		$email   = 'jose@example.org';
		$content = 'Hello.';
		$date    = '2014-05-06 12:00:00';
		self::factory()->comment->create(
			array(
				'comment_post_ID'      => self::$post_id,
				'comment_author'       => $author,
				'comment_author_email' => $email,
				'comment_content'      => $content,
				'comment_date'         => $date,
				'comment_approved'     => 1,
			)
		);

		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_latin1_for_comment_fields' ), 10, 3 );

		$this->assertTrue(
			check_comment( $author, $email, '', 'Another comment.', '', '', 'comment' ),
			'Expected check_comment() to recognize the previously approved author.'
		);
		$this->assertSame(
			(string) self::$post_id,
			comment_exists( $author, $date ),
			'Expected comment_exists() to find the existing comment.'
		);

		$result = wp_allow_comment(
			array(
				'comment_post_ID'      => self::$post_id,
				'comment_parent'       => 0,
				'comment_author'       => $author,
				'comment_author_email' => $email,
				'comment_content'      => $content,
			),
			true
		);

		$this->assertWPError( $result );
		$this->assertSame( 'comment_duplicate', $result->get_error_code() );
	}

	public function filter_pre_get_col_charset_utf8mb3_for_comment_fields( $charset, $table, $column ) {
		global $wpdb;

		if ( $wpdb->comments === $table && in_array( $column, array( 'comment_author', 'comment_content' ), true ) ) {
			return 'utf8mb3';
		}

		return $charset;
	}

	public function filter_pre_get_col_charset_latin1_for_comment_fields( $charset, $table, $column ) {
		global $wpdb;

		if ( $wpdb->comments === $table && in_array( $column, array( 'comment_author', 'comment_content' ), true ) ) {
			return 'latin1';
		}

		return $charset;
	}

	/**
	 * Queries made by metadata observers must see the newly added metadata.
	 *
	 * @ticket 65485
	 * @group cache
	 * @covers ::wp_insert_comment
	 */
	public function test_meta_query_is_fresh_inside_added_comment_meta_action() {
		$result = $this->insert_comment_with_query_observer();

		$this->assertSame( array(), $result['before'] );
		$this->assertSameSets( array( $result['id'] ), $result['during'] );
	}

	/**
	 * A query primed partway through insertion must be fresh after insertion.
	 *
	 * @ticket 65485
	 * @group cache
	 * @covers ::wp_insert_comment
	 */
	public function test_meta_query_is_fresh_after_comment_insertion() {
		$result = $this->insert_comment_with_query_observer();

		$this->assertSame( array(), $result['before'] );
		$this->assertSameSets( array( $result['id'] ), $result['after'] );
	}

	/**
	 * Inserts a comment while observing a query affected by its second meta key.
	 *
	 * @return array Recorded query results and the inserted comment ID.
	 */
	private function insert_comment_with_query_observer() {
		$post_id = self::factory()->post->create();
		$args    = array(
			'post_id'    => $post_id,
			'fields'     => 'ids',
			'meta_key'   => 'target_meta_key',
			'meta_value' => 'present',
		);
		$result  = array();

		// Prime a query before its matching metadata is added, then repeat it afterwards.
		$observer = static function ( $meta_id, $comment_id, $meta_key ) use ( $args, &$result ) {
			if ( 'first_meta_key' === $meta_key ) {
				$result['before'] = get_comments( $args );
			}
			if ( 'target_meta_key' === $meta_key ) {
				$result['during'] = get_comments( $args );
			}
		};

		add_action( 'added_comment_meta', $observer, 20, 3 );
		try {
			$result['id']    = wp_insert_comment(
				array(
					'comment_post_ID' => $post_id,
					'comment_content' => 'Cache observer fixture',
					'comment_meta'    => array(
						'first_meta_key'  => 'present',
						'target_meta_key' => 'present',
					),
				)
			);
			$result['after'] = get_comments( $args );
		} finally {
			remove_action( 'added_comment_meta', $observer, 20 );
		}

		return $result;
	}

	/**
	 * An intentionally absent invalidation callback must remain absent.
	 *
	 * @ticket 65485
	 * @group cache
	 * @covers ::wp_insert_comment
	 */
	public function test_meta_query_invalidation_preserves_absent_callback() {
		remove_action( 'added_comment_meta', 'wp_cache_set_comments_last_changed' );
		try {
			wp_insert_comment(
				array(
					'comment_content' => 'Callback preservation fixture',
					'comment_meta'    => array( 'target_meta_key' => 'present' ),
				)
			);
			$this->assertFalse( has_action( 'added_comment_meta', 'wp_cache_set_comments_last_changed' ) );
		} finally {
			add_action( 'added_comment_meta', 'wp_cache_set_comments_last_changed' );
		}
	}

	/**
	 * The rules for notes and reactions belong to the request handlers.
	 * wp_update_comment() stays unrestricted, like other low-level writers.
	 *
	 * @ticket 66635
	 */
	public function test_wp_update_comment_does_not_restrict_reactions(): void {
		$post_id     = self::factory()->post->create();
		$note_id     = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'note',
				'comment_approved' => 0,
			)
		);
		$reaction_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'reaction',
				'comment_parent'   => $note_id,
				'comment_approved' => 1,
				'comment_content'  => '2764',
			)
		);

		$result = wp_update_comment(
			array(
				'comment_ID'      => $reaction_id,
				'comment_content' => '1f680',
			),
			true
		);

		$this->assertSame( 1, $result );

		$reaction = get_comment( $reaction_id );
		$this->assertInstanceOf( WP_Comment::class, $reaction );
		$this->assertSame( '1f680', $reaction->comment_content );
	}
}
