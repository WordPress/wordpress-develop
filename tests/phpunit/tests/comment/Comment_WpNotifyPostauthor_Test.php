<?php

/**
 * Tests for the post author notification email.
 *
 * @group comment
 * @group notes
 *
 * @covers ::wp_notify_postauthor
 */
class Comment_WpNotifyPostauthor_Test extends WP_UnitTestCase {

	/**
	 * Post the comments and notes are attached to.
	 */
	private static WP_Post $post;

	/**
	 * Author of the post, who receives the notification.
	 */
	private static WP_User $post_author;

	/**
	 * A user who writes comments and notes on the post.
	 */
	private static WP_User $commenter;

	/**
	 * Captured wp_mail() calls for the current test.
	 *
	 * @var list<array{
	 *     to: list<non-falsy-string>,
	 *     subject: string,
	 *     message: string,
	 * }>
	 */
	private array $sent = array();

	/**
	 * Sets up shared fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$post_author = $factory->user->create_and_get( array( 'role' => 'editor' ) );
		self::$commenter   = $factory->user->create_and_get( array( 'role' => 'editor' ) );

		self::$post = $factory->post->create_and_get( array( 'post_author' => self::$post_author->ID ) );
	}

	public function set_up() {
		parent::set_up();
		// Short-circuit wp_mail() and record what would have been sent.
		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
	}

	/**
	 * Records wp_mail() calls and short-circuits delivery.
	 *
	 * @param null  $short_circuit Short-circuit value.
	 * @param array $atts          wp_mail() arguments.
	 * @return bool Always true to indicate a "sent" message.
	 *
	 * @phpstan-param array{
	 *     to: non-falsy-string|list<non-falsy-string>,
	 *     subject: string,
	 *     message: string,
	 *     ...
	 * } $atts
	 * @phpstan-return true
	 */
	public function capture_mail( $short_circuit, array $atts ): bool {
		$this->sent[] = array(
			'to'      => (array) $atts['to'],
			'subject' => $atts['subject'],
			'message' => $atts['message'],
		);

		return true;
	}

	/**
	 * Inserts a comment on the shared post, written by the commenter.
	 *
	 * @param string $content Comment content, as stored.
	 * @param string $type    Optional. Comment type. Default 'comment'.
	 * @return int The comment ID.
	 */
	private function insert_comment( string $content, string $type = 'comment' ): int {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'      => self::$post->ID,
				'comment_type'         => $type,
				'comment_content'      => $content,
				'user_id'              => self::$commenter->ID,
				'comment_author'       => self::$commenter->display_name,
				'comment_author_email' => self::$commenter->user_email,
			)
		);
		$this->assertIsInt( $comment_id, 'The comment should have been created.' );
		return $comment_id;
	}

	/**
	 * Notifies the post author about a comment and returns the message they receive.
	 *
	 * @param string $content Comment content, as stored.
	 * @param string $type    Optional. Comment type. Default 'comment'.
	 * @return string The email message.
	 */
	private function notify_post_author( string $content, string $type = 'comment' ): string {
		$this->assertTrue( wp_notify_postauthor( $this->insert_comment( $content, $type ) ), 'The notification should have been sent.' );
		$this->assertCount( 1, $this->sent, 'One email should have been sent.' );
		$this->assertSame( array( self::$post_author->user_email ), $this->sent[0]['to'], 'The email should be sent to the post author.' );

		return $this->sent[0]['message'];
	}

	/**
	 * An @mention is stored as a span around the name. The email is plain text,
	 * so the post author should read the name, not the markup.
	 *
	 * @ticket 67190
	 */
	public function test_note_email_drops_the_markup_around_a_mention() {
		$message = $this->notify_post_author( 'Hi <span class="wp-note-mention user-7">@Reviewer</span>, please check the intro.', 'note' );

		$this->assertStringContainsString( "Note: \r\nHi @Reviewer, please check the intro.", $message, 'The mention should read as the name.' );
		$this->assertStringNotContainsString( '<span', $message, 'The email should not contain the mention markup.' );
	}

	/**
	 * Only the mention chips are unwrapped. The rest of the note, including the
	 * formatting the author chose, is placed in the email as it is, like a comment.
	 *
	 * @ticket 67190
	 */
	public function test_note_email_keeps_the_rest_of_the_content_as_is() {
		$message = $this->notify_post_author( '<strong>Bold</strong> &lt;code&gt;<br><span class="wp-note-mention user-7">@Reviewer</span>', 'note' );

		$this->assertStringContainsString( "Note: \r\n<strong>Bold</strong> <code><br>@Reviewer", $message );
	}

	/**
	 * A note without content marks a thread as resolved or reopened, which the email says.
	 *
	 * @ticket 67190
	 */
	public function test_note_email_keeps_the_wording_for_an_empty_note() {
		$message = $this->notify_post_author( '', 'note' );

		$this->assertStringContainsString( "Note: \r\nresolved/reopened", $message );
	}

	/**
	 * The content of a regular comment is placed in the email as it always was,
	 * a mention chip included.
	 *
	 * @ticket 67190
	 */
	public function test_comment_email_leaves_the_content_as_is() {
		$content = 'A <strong>bold</strong> <a href="https://example.com/">claim</a> by <span class="wp-note-mention user-7">@Reviewer</span>.';
		$message = $this->notify_post_author( $content );

		$this->assertStringContainsString( $content, $message );
	}
}
