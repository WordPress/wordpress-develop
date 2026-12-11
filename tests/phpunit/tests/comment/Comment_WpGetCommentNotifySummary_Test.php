<?php

/**
 * Tests for _wp_get_comment_notify_summary() and its use in
 * wp_notify_postauthor() and wp_notify_moderator().
 *
 * @group comment
 * @group mail
 *
 * @covers ::_wp_get_comment_notify_summary
 */
class Comment_WpGetCommentNotifySummary_Test extends WP_UnitTestCase {

	/**
	 * Post fixture, authored by an editor.
	 *
	 * @var int
	 */
	private static $post_id;

	/**
	 * Post fixture, authored by a contributor.
	 *
	 * @var int
	 */
	private static $contributor_post_id;

	/**
	 * Editor fixture.
	 *
	 * @var int
	 */
	private static $editor_id;

	/**
	 * Notification text captured from the notification filters.
	 *
	 * @var string[]
	 */
	private $captured_text = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$editor_id = $factory->user->create(
			array(
				'role'       => 'editor',
				'user_email' => 'editor@example.org',
			)
		);

		$contributor_id = $factory->user->create(
			array(
				'role'       => 'contributor',
				'user_email' => 'contributor@example.org',
			)
		);

		self::$post_id = $factory->post->create(
			array(
				'post_author' => self::$editor_id,
				'post_title'  => 'Notify summary post',
			)
		);

		self::$contributor_post_id = $factory->post->create(
			array(
				'post_author' => $contributor_id,
				'post_title'  => 'Contributor post',
			)
		);
	}

	public function set_up() {
		parent::set_up();
		reset_phpmailer_instance();
		$this->captured_text = array();
	}

	public function tear_down() {
		reset_phpmailer_instance();
		parent::tear_down();
	}

	/**
	 * Creates a comment on the editor's post.
	 *
	 * @param array $args Arguments passed to the comment factory.
	 * @return int Comment ID.
	 */
	private function create_comment( array $args = array() ) {
		return self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'      => self::$post_id,
					'comment_author'       => 'Jane Commenter',
					'comment_author_email' => 'jane@example.com',
					'comment_author_url'   => 'https://jane.example.com/',
					'comment_author_IP'    => '',
					'comment_content'      => 'This is the comment text.',
				),
				$args
			)
		);
	}

	/**
	 * Callback for the `comment_notification_text` and `comment_moderation_text` filters.
	 *
	 * @param string $text Notification text.
	 * @return string Unchanged notification text.
	 */
	public function capture_notification_text( $text ) {
		$this->captured_text[ current_filter() ] = $text;
		return $text;
	}

	/**
	 * Sends both notifications for a comment and returns the captured text of each.
	 *
	 * @param int $comment_id Comment ID.
	 * @return array {
	 *     @type string $postauthor Post author notification text.
	 *     @type string $moderator  Moderator notification text.
	 * }
	 */
	private function get_notification_texts( $comment_id ) {
		add_filter( 'comment_notification_text', array( $this, 'capture_notification_text' ) );
		add_filter( 'comment_moderation_text', array( $this, 'capture_notification_text' ) );

		$this->assertTrue( wp_notify_postauthor( $comment_id ), 'The post author notification should have been sent.' );
		$this->assertTrue( wp_notify_moderator( $comment_id ), 'The moderator notification should have been sent.' );

		$this->assertArrayHasKey( 'comment_notification_text', $this->captured_text, 'The post author notification text should have been captured.' );
		$this->assertArrayHasKey( 'comment_moderation_text', $this->captured_text, 'The moderator notification text should have been captured.' );

		return array(
			'postauthor' => $this->captured_text['comment_notification_text'],
			'moderator'  => $this->captured_text['comment_moderation_text'],
		);
	}

	/**
	 * @ticket 33735
	 *
	 * @dataProvider data_invalid_comments
	 *
	 * @param mixed $comment Invalid comment value.
	 */
	public function test_should_return_empty_string_for_invalid_comment( $comment ) {
		$this->assertSame( '', _wp_get_comment_notify_summary( $comment ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_invalid_comments() {
		return array(
			'zero'                 => array( 0 ),
			'non-existent ID'      => array( PHP_INT_MAX ),
			'negative ID'          => array( -1 ),
			'non-numeric string'   => array( 'abc' ),
			'null'                 => array( null ),
			'comment without post' => array( new WP_Comment( (object) array( 'comment_ID' => 1 ) ) ),
		);
	}

	/**
	 * @ticket 33735
	 */
	public function test_should_accept_comment_id_and_object() {
		$comment_id = $this->create_comment();

		$this->assertSame(
			_wp_get_comment_notify_summary( $comment_id ),
			_wp_get_comment_notify_summary( get_comment( $comment_id ) )
		);
	}

	/**
	 * @ticket 33735
	 */
	public function test_comment_summary_should_contain_comment_details() {
		$comment_id = $this->create_comment( array( 'comment_author_IP' => '192.0.2.1' ) );

		$summary = _wp_get_comment_notify_summary( $comment_id );

		$this->assertStringContainsString( 'Author: Jane Commenter (IP address: 192.0.2.1, ', $summary, 'The author line is missing.' );
		$this->assertStringContainsString( "Email: jane@example.com\r\n", $summary, 'The email line is missing.' );
		$this->assertStringContainsString( "URL: https://jane.example.com/\r\n", $summary, 'The URL line is missing.' );
		$this->assertStringContainsString( "Comment: \r\nThis is the comment text.\r\n\r\n", $summary, 'The comment text is missing.' );
		$this->assertStringNotContainsString( 'Website:', $summary, 'A regular comment should not use the pingback/trackback layout.' );
	}

	/**
	 * @ticket 33735
	 *
	 * @dataProvider data_ping_types
	 *
	 * @param string $type           Comment type.
	 * @param string $excerpt_label  Expected excerpt label.
	 */
	public function test_ping_summary_should_contain_website_details( $type, $excerpt_label ) {
		$comment_id = $this->create_comment(
			array(
				'comment_type'         => $type,
				'comment_author'       => 'Linking Site',
				'comment_author_email' => '',
				'comment_author_url'   => 'https://linking.example.net/post/',
				'comment_author_IP'    => '192.0.2.5',
				'comment_content'      => 'An excerpt of the linking page.',
			)
		);

		$summary = _wp_get_comment_notify_summary( $comment_id );

		$this->assertStringContainsString( 'Website: Linking Site (IP address: 192.0.2.5, ', $summary, 'The website line is missing.' );
		$this->assertStringContainsString( "URL: https://linking.example.net/post/\r\n", $summary, 'The URL line is missing.' );
		$this->assertStringContainsString( "{$excerpt_label} \r\nAn excerpt of the linking page.\r\n\r\n", $summary, 'The excerpt is missing.' );
		$this->assertStringNotContainsString( 'Email:', $summary, 'A ping should not have an email line.' );
		$this->assertStringNotContainsString( 'Author:', $summary, 'A ping should not have an author line.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_ping_types() {
		return array(
			'pingback'  => array( 'pingback', 'Pingback excerpt:' ),
			'trackback' => array( 'trackback', 'Trackback excerpt:' ),
		);
	}

	/**
	 * @ticket 33735
	 */
	public function test_note_summary_should_contain_note_text() {
		$comment_id = $this->create_comment(
			array(
				'comment_type'    => 'note',
				'comment_content' => 'Please rephrase this paragraph.',
			)
		);

		$summary = _wp_get_comment_notify_summary( $comment_id );

		$this->assertStringContainsString( 'Author: Jane Commenter (IP address: ', $summary, 'The author line is missing.' );
		$this->assertStringContainsString( "Email: jane@example.com\r\n", $summary, 'The email line is missing.' );
		$this->assertStringContainsString( "Note: \r\nPlease rephrase this paragraph.\r\n\r\n", $summary, 'The note text is missing.' );
		$this->assertStringNotContainsString( 'URL:', $summary, 'A note should not have a URL line.' );
		$this->assertStringNotContainsString( 'Comment:', $summary, 'A note should not be labelled as a comment.' );
	}

	/**
	 * @ticket 33735
	 */
	public function test_empty_note_summary_should_say_resolved_or_reopened() {
		$comment_id = $this->create_comment(
			array(
				'comment_type'    => 'note',
				'comment_content' => '',
			)
		);

		$this->assertStringContainsString( "Note: \r\nresolved/reopened\r\n\r\n", _wp_get_comment_notify_summary( $comment_id ) );
	}

	/**
	 * @ticket 33735
	 */
	public function test_reply_summary_should_link_to_parent_comment() {
		$parent_id  = $this->create_comment();
		$comment_id = $this->create_comment( array( 'comment_parent' => $parent_id ) );

		$this->assertStringContainsString(
			'In reply to: ' . admin_url( "comment.php?action=editcomment&c={$parent_id}#wpbody-content" ) . "\r\n",
			_wp_get_comment_notify_summary( $comment_id )
		);
	}

	/**
	 * @ticket 33735
	 */
	public function test_reply_summary_should_not_link_to_parent_comment_when_disabled() {
		$parent_id  = $this->create_comment();
		$comment_id = $this->create_comment( array( 'comment_parent' => $parent_id ) );

		$this->assertStringNotContainsString( 'In reply to:', _wp_get_comment_notify_summary( $comment_id, false ) );
	}

	/**
	 * @ticket 33735
	 */
	public function test_top_level_comment_summary_should_not_link_to_parent_comment() {
		$this->assertStringNotContainsString( 'In reply to:', _wp_get_comment_notify_summary( $this->create_comment() ) );
	}

	/**
	 * Notifications are plain text, so entities in the comment should be decoded.
	 *
	 * @ticket 33735
	 */
	public function test_summary_should_decode_special_characters() {
		$comment_id = $this->create_comment(
			array(
				'comment_content'    => 'Tom &amp; Jerry &lt;3',
				'comment_author_url' => 'https://jane.example.com/?a=1&b=2',
			)
		);

		$summary = _wp_get_comment_notify_summary( $comment_id );

		$this->assertStringContainsString( 'Tom & Jerry <3', $summary, 'Entities in the comment text should be decoded.' );
		$this->assertStringContainsString( "URL: https://jane.example.com/?a=1&b=2\r\n", $summary, 'The URL should not be HTML-encoded.' );
	}

	/**
	 * The summary uses the comment template functions, so their filters apply.
	 *
	 * @ticket 33735
	 */
	public function test_summary_should_apply_comment_field_filters() {
		$comment_id = $this->create_comment();

		$callback = static function ( $value ) {
			return 'Filtered ' . $value;
		};

		add_filter( 'get_comment_author', $callback );
		add_filter( 'get_comment_text', $callback );

		$summary = _wp_get_comment_notify_summary( $comment_id );

		$this->assertStringContainsString( 'Author: Filtered Jane Commenter (', $summary, 'The get_comment_author filter should apply.' );
		$this->assertStringContainsString( "Comment: \r\nFiltered This is the comment text.", $summary, 'The get_comment_text filter should apply.' );
	}

	/**
	 * @ticket 33735
	 */
	public function test_summary_should_use_display_name_for_registered_user_without_author_name() {
		$comment_id = $this->create_comment(
			array(
				'comment_author' => '',
				'user_id'        => self::$editor_id,
			)
		);

		$this->assertStringContainsString(
			'Author: ' . get_userdata( self::$editor_id )->display_name . ' (',
			_wp_get_comment_notify_summary( $comment_id )
		);
	}

	/**
	 * Values added through filters on the comment fields must not be able to add
	 * lines to the notification either.
	 *
	 * @ticket 33735
	 *
	 * @dataProvider data_line_breaks
	 *
	 * @param string $line_break Line break characters.
	 */
	public function test_summary_should_not_allow_line_breaks_in_author_fields( $line_break ) {
		$comment_id = $this->create_comment(
			array(
				'comment_author'       => "Name{$line_break}Bcc: attacker@example.net",
				'comment_author_email' => "jane@example.com{$line_break}Bcc: attacker@example.net",
			)
		);

		add_filter(
			'get_comment_author_url',
			static function () use ( $line_break ) {
				return "https://example.net/{$line_break}Bcc: attacker@example.net";
			}
		);

		$summary = _wp_get_comment_notify_summary( $comment_id );

		$this->assertDoesNotMatchRegularExpression( '/^Bcc:/m', $summary );
		$this->assertStringContainsString( 'Author: Name Bcc: attacker@example.net (', $summary, 'The author line breaks should be replaced by spaces.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_line_breaks() {
		return array(
			'line feed'                     => array( "\n" ),
			'carriage return'               => array( "\r" ),
			'carriage return and line feed' => array( "\r\n" ),
		);
	}

	/**
	 * @ticket 33735
	 */
	public function test_comment_notify_summary_filter_should_receive_summary_and_comment() {
		$comment_id = $this->create_comment();
		$filter     = new MockAction();

		add_filter( 'comment_notify_summary', array( $filter, 'filter' ), 10, 2 );

		$summary = _wp_get_comment_notify_summary( $comment_id );
		$args    = $filter->get_args();

		$this->assertSame( 1, $filter->get_call_count(), 'The filter should run once.' );
		$this->assertSame( $summary, $args[0][0], 'The filter should receive the summary.' );
		$this->assertInstanceOf( 'WP_Comment', $args[0][1], 'The filter should receive a WP_Comment object.' );
		$this->assertSame( (string) $comment_id, $args[0][1]->comment_ID, 'The filter should receive the summarized comment.' );
	}

	/**
	 * @ticket 33735
	 */
	public function test_comment_notify_summary_filter_should_change_summary() {
		$comment_id = $this->create_comment();

		add_filter(
			'comment_notify_summary',
			static function () {
				return "Custom summary\r\n\r\n";
			}
		);

		$this->assertSame( "Custom summary\r\n\r\n", _wp_get_comment_notify_summary( $comment_id ) );
	}

	/**
	 * @ticket 33735
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 *
	 * @dataProvider data_comment_types
	 *
	 * @param string $type Comment type.
	 */
	public function test_notifications_should_contain_summary( $type ) {
		$comment_id = $this->create_comment( array( 'comment_type' => $type ) );
		$summary    = _wp_get_comment_notify_summary( $comment_id );
		$texts      = $this->get_notification_texts( $comment_id );

		$this->assertStringContainsString( $summary, $texts['postauthor'], 'The post author notification should contain the summary.' );
		$this->assertStringContainsString( $summary, $texts['moderator'], 'The moderator notification should contain the summary.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_comment_types() {
		return array(
			'comment'   => array( 'comment' ),
			'pingback'  => array( 'pingback' ),
			'trackback' => array( 'trackback' ),
		);
	}

	/**
	 * Notes are only sent to the post author, so only that notification is checked.
	 *
	 * @ticket 33735
	 *
	 * @covers ::wp_notify_postauthor
	 */
	public function test_note_notification_should_contain_summary() {
		$comment_id = $this->create_comment( array( 'comment_type' => 'note' ) );

		add_filter( 'comment_notification_text', array( $this, 'capture_notification_text' ) );

		$this->assertTrue( wp_notify_postauthor( $comment_id ), 'The post author notification should have been sent.' );
		$this->assertStringContainsString(
			_wp_get_comment_notify_summary( $comment_id ),
			$this->captured_text['comment_notification_text']
		);
	}

	/**
	 * @ticket 33735
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 */
	public function test_comment_notify_summary_filter_should_apply_to_notifications() {
		$comment_id = $this->create_comment();

		add_filter(
			'comment_notify_summary',
			static function ( $summary, $comment ) {
				return $summary . 'Custom meta: ' . $comment->comment_ID . "\r\n\r\n";
			},
			10,
			2
		);

		$texts = $this->get_notification_texts( $comment_id );

		$this->assertStringContainsString( "Custom meta: {$comment_id}\r\n", $texts['postauthor'], 'The filter should apply to the post author notification.' );
		$this->assertStringContainsString( "Custom meta: {$comment_id}\r\n", $texts['moderator'], 'The filter should apply to the moderator notification.' );
	}

	/**
	 * Both notifications used to describe pings differently; they now share one layout.
	 *
	 * @ticket 33735
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 */
	public function test_ping_notifications_should_use_the_same_excerpt_label() {
		$comment_id = $this->create_comment( array( 'comment_type' => 'pingback' ) );
		$texts      = $this->get_notification_texts( $comment_id );

		$this->assertStringContainsString( 'Pingback excerpt:', $texts['postauthor'], 'The post author notification should use the excerpt label.' );
		$this->assertStringContainsString( 'Pingback excerpt:', $texts['moderator'], 'The moderator notification should use the excerpt label.' );
		$this->assertStringNotContainsString( 'Comment:', $texts['postauthor'], 'A pingback should not be labelled as a comment.' );
	}

	/**
	 * @ticket 33735
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 */
	public function test_notifications_should_keep_type_specific_headings_and_subjects() {
		$comment_id = $this->create_comment( array( 'comment_type' => 'trackback' ) );
		$texts      = $this->get_notification_texts( $comment_id );
		$sent       = tests_retrieve_phpmailer_instance()->mock_sent;

		$this->assertStringStartsWith( 'New trackback on your post "Notify summary post"', $texts['postauthor'], 'The post author heading is wrong.' );
		$this->assertStringContainsString( 'You can see all trackbacks on this post here:', $texts['postauthor'], 'The post author "see all" line is wrong.' );
		$this->assertStringStartsWith( 'A new trackback on the post "Notify summary post" is waiting for your approval', $texts['moderator'], 'The moderator heading is wrong.' );
		$this->assertStringContainsString( '] Trackback: "Notify summary post"', $sent[0]['subject'], 'The post author subject is wrong.' );
		$this->assertStringContainsString( '] Please moderate: "Notify summary post"', $sent[1]['subject'], 'The moderator subject is wrong.' );
	}

	/**
	 * @ticket 33735
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 */
	public function test_notification_text_should_follow_summary_with_links() {
		$comment_id = $this->create_comment();
		$texts      = $this->get_notification_texts( $comment_id );
		$summary    = _wp_get_comment_notify_summary( $comment_id );

		$this->assertStringContainsString(
			$summary . "You can see all comments on this post here:\r\n" . get_permalink( self::$post_id ) . "#comments\r\n",
			$texts['postauthor'],
			'The post author notification should list the comments link after the summary.'
		);
		$this->assertStringContainsString(
			get_permalink( self::$post_id ) . "\r\n\r\n" . $summary . 'Approve it: ',
			$texts['moderator'],
			'The moderator notification should put the summary between the permalink and the moderation links.'
		);
	}

	/**
	 * The post author notification only links to the parent comment
	 * when the post author can edit it.
	 *
	 * @ticket 33735
	 *
	 * @covers ::wp_notify_postauthor
	 * @covers ::wp_notify_moderator
	 */
	public function test_parent_link_should_respect_post_author_capabilities() {
		$parent_id  = $this->create_comment( array( 'comment_post_ID' => self::$contributor_post_id ) );
		$comment_id = $this->create_comment(
			array(
				'comment_post_ID' => self::$contributor_post_id,
				'comment_parent'  => $parent_id,
			)
		);

		$texts = $this->get_notification_texts( $comment_id );

		$this->assertStringNotContainsString( 'In reply to:', $texts['postauthor'], 'A post author who cannot edit the parent should not get a link to it.' );
		$this->assertStringContainsString( 'In reply to:', $texts['moderator'], 'The moderator should get a link to the parent.' );
	}

	/**
	 * @ticket 33735
	 *
	 * @covers ::wp_notify_postauthor
	 */
	public function test_parent_link_should_be_sent_to_post_author_who_can_edit_it() {
		$parent_id  = $this->create_comment();
		$comment_id = $this->create_comment( array( 'comment_parent' => $parent_id ) );

		$texts = $this->get_notification_texts( $comment_id );

		$this->assertStringContainsString(
			'In reply to: ' . admin_url( "comment.php?action=editcomment&c={$parent_id}#wpbody-content" ),
			$texts['postauthor']
		);
	}
}
