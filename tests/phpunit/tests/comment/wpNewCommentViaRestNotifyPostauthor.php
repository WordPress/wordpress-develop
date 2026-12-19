<?php

/**
 * Tests for the post author notification sent when a note is saved through the REST API.
 *
 * @group comment
 * @group notes
 *
 * @covers ::wp_new_comment_via_rest_notify_postauthor
 */
class Tests_Comment_WpNewCommentViaRestNotifyPostauthor extends WP_UnitTestCase {

	/**
	 * Author of the post the notes are attached to.
	 */
	private static WP_User $post_author;

	/**
	 * A user who writes notes.
	 */
	private static WP_User $note_author;

	/**
	 * Post the notes are attached to.
	 */
	private static WP_Post $post;

	/**
	 * Recipients of the wp_mail() calls in the current test.
	 *
	 * @var list<string>
	 */
	private array $sent_to = array();

	/**
	 * Sets up shared fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$post_author = $factory->user->create_and_get( array( 'role' => 'author' ) );
		self::$note_author = $factory->user->create_and_get( array( 'role' => 'editor' ) );
		self::$post        = $factory->post->create_and_get( array( 'post_author' => self::$post_author->ID ) );
	}

	public function set_up(): void {
		parent::set_up();
		update_option( 'wp_notes_notify', 1 );
		$this->sent_to = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
	}

	/**
	 * Records wp_mail() recipients and short-circuits delivery.
	 *
	 * @param null|bool            $short_circuit Short-circuit value.
	 * @param array<string, mixed> $atts          wp_mail() arguments.
	 * @return bool Always true.
	 */
	public function capture_mail( ?bool $short_circuit, array $atts ): bool {
		foreach ( (array) $atts['to'] as $to ) {
			if ( is_string( $to ) ) {
				$this->sent_to[] = $to;
			}
		}
		return true;
	}

	/**
	 * @ticket 66891
	 */
	public function test_creating_a_note_notifies_the_post_author(): void {
		wp_set_current_user( self::$note_author->ID );

		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_param( 'post', self::$post->ID );
		$request->set_param( 'type', 'note' );
		$request->set_param( 'content', 'A new note.' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( self::$post_author->user_email ), $this->sent_to );
	}

	/**
	 * @ticket 66891
	 */
	public function test_editing_a_note_does_not_notify_the_post_author_again(): void {
		$note_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post->ID,
				'comment_type'     => 'note',
				'comment_approved' => '0',
				'user_id'          => self::$note_author->ID,
				'comment_content'  => 'A new note.',
			)
		);

		wp_set_current_user( self::$note_author->ID );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/comments/' . $note_id );
		$request->set_param( 'content', 'An edited note.' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $this->sent_to );
	}
}
