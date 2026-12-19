<?php

/**
 * @group xmlrpc
 */
class Xmlrpc_Wp_WpXmlrpcServer_WpEditComment_Test extends WP_XMLRPC_UnitTestCase {

	public function test_author_can_edit_own_comment() {
		$author_id = $this->make_user_by_role( 'author' );
		$post_id   = self::factory()->post->create(
			array(
				'post_title'  => 'Post test by author',
				'post_author' => $author_id,
			)
		);

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'    => $post_id,
				'comment_author'     => 'Commenter 1',
				'comment_author_url' => 'http://example.com/1/',
				'comment_approved'   => 1,
			)
		);

		$result = $this->myxmlrpcserver->wp_editComment(
			array(
				1,
				'author',
				'author',
				$comment_id,
				array(
					'status' => 'hold',
				),
			)
		);
		$this->assertNotIXRError( $result );
		$this->assertTrue( $result );
	}

	public function test_author_cannot_edit_others_comment() {
		$this->make_user_by_role( 'author' );
		$editor_id = $this->make_user_by_role( 'editor' );
		$post_id   = self::factory()->post->create(
			array(
				'post_title'  => 'Post test by editor',
				'post_author' => $editor_id,
			)
		);

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'    => $post_id,
				'comment_author'     => 'Commenter 2',
				'comment_author_url' => 'http://example.com/2/',
				'comment_approved'   => 0,
			)
		);

		$result = $this->myxmlrpcserver->wp_editComment( array( 1, 'author', 'author', $comment_id, array( 'status' => 'hold' ) ) );
		$this->assertIXRError( $result );
		$this->assertSame( 403, $result->code );
		$this->assertSame( __( 'Sorry, you are not allowed to moderate or edit this comment.' ), $result->message );
	}

	public function test_trash_comment() {
		$this->make_user_by_role( 'administrator' );
		$post_id = self::factory()->post->create();

		$comment_data = array(
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Test commenter',
			'comment_author_url'   => 'http://example.com/',
			'comment_author_email' => 'example@example.com',
			'comment_content'      => 'Comment content',
			'comment_approved'     => '1',
		);
		$comment_id   = wp_insert_comment( $comment_data );

		$this->assertSame( '1', get_comment( $comment_id )->comment_approved );

		$this->myxmlrpcserver->wp_editComment(
			array(
				1,
				'administrator',
				'administrator',
				$comment_id,
				array(
					'status' => 'trash',
				),
			)
		);

		$this->assertSame( 'trash', get_comment( $comment_id )->comment_approved );
	}

	/**
	 * Reactions are immutable, whoever asks: XML-RPC needs no nonce, so it
	 * must not be the one writer that lets a reaction be rewritten.
	 *
	 * @ticket 66635
	 */
	public function test_cannot_edit_reaction(): void {
		$contributor_id = $this->make_user_by_role( 'contributor' );
		$admin_id       = $this->make_user_by_role( 'administrator' );
		$draft_id       = self::factory()->post->create(
			array(
				'post_author' => $contributor_id,
				'post_status' => 'draft',
			)
		);
		$note_id        = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $draft_id,
				'comment_type'     => 'note',
				'comment_approved' => 0,
				'user_id'          => $admin_id,
				'comment_content'  => 'Editorial note',
			)
		);
		$reaction_id    = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $draft_id,
				'comment_type'     => 'reaction',
				'comment_parent'   => $note_id,
				'comment_approved' => 1,
				'user_id'          => $admin_id,
				'comment_content'  => '2764',
			)
		);

		$result = $this->myxmlrpcserver->wp_editComment(
			array(
				1,
				'contributor',
				'contributor',
				$reaction_id,
				array(
					'content' => 'rewritten',
					'author'  => 'Forged',
				),
			)
		);

		$this->assertIXRError( $result );

		$reaction = get_comment( $reaction_id );
		$this->assertInstanceOf( WP_Comment::class, $reaction );
		$this->assertSame( '2764', $reaction->comment_content );
		$this->assertSame( $admin_id, (int) $reaction->user_id );
	}

	/**
	 * Denies a single meta capability via the 'map_meta_cap' filter.
	 *
	 * @param string $denied_cap Capability to deny.
	 */
	private function deny_cap( $denied_cap ) {
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) use ( $denied_cap ) {
				return ( $denied_cap === $cap ) ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[] {
	 *     @type string $initial_status  Value of the comment_approved field.
	 *     @type string $new_status      Status passed to wp.editComment.
	 *     @type string $required_cap    Capability the change requires.
	 *     @type string $expected_status Status after the change succeeds.
	 * }
	 */
	public static function data_status_change_caps() {
		return array(
			'approve'           => array( '0', 'approve', 'approve_comment', 'approved' ),
			'hold'              => array( '1', 'hold', 'unapprove_comment', 'unapproved' ),
			'spam'              => array( '1', 'spam', 'spam_comment', 'spam' ),
			'trash'             => array( '1', 'trash', 'delete_comment', 'trash' ),
			'approve from spam' => array( 'spam', 'approve', 'unspam_comment', 'approved' ),
		);
	}

	/**
	 * @ticket 39084
	 *
	 * @dataProvider data_status_change_caps
	 *
	 * @param string $initial_status  Value of the comment_approved field.
	 * @param string $new_status      Status passed to wp.editComment.
	 * @param string $required_cap    Capability the change requires.
	 * @param string $expected_status Status after the change succeeds.
	 */
	public function test_status_change_requires_singular_capability( $initial_status, $new_status, $required_cap, $expected_status ) {
		$this->make_user_by_role( 'editor' );
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create(),
				'comment_approved' => $initial_status,
			)
		);

		$this->deny_cap( $required_cap );

		$result = $this->myxmlrpcserver->wp_editComment( array( 1, 'editor', 'editor', $comment_id, array( 'status' => $new_status ) ) );

		$this->assertIXRError( $result );
		$this->assertSame( 403, $result->code );
		$this->assertSame( $initial_status, get_comment( $comment_id )->comment_approved );
	}

	/**
	 * @ticket 39084
	 *
	 * @dataProvider data_status_change_caps
	 *
	 * @param string $initial_status  Value of the comment_approved field.
	 * @param string $new_status      Status passed to wp.editComment.
	 * @param string $required_cap    Capability the change requires.
	 * @param string $expected_status Status after the change succeeds.
	 */
	public function test_status_change_is_allowed_with_singular_capability( $initial_status, $new_status, $required_cap, $expected_status ) {
		$this->make_user_by_role( 'editor' );
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create(),
				'comment_approved' => $initial_status,
			)
		);

		// Deny every moderation capability the change does not need.
		$needed_caps = _wp_get_comment_status_change_caps( $comment_id, $new_status );
		$this->assertContains( $required_cap, $needed_caps );

		foreach ( array_diff( array( 'approve_comment', 'unapprove_comment', 'spam_comment', 'unspam_comment', 'delete_comment' ), $needed_caps ) as $cap ) {
			$this->deny_cap( $cap );
		}

		$result = $this->myxmlrpcserver->wp_editComment( array( 1, 'editor', 'editor', $comment_id, array( 'status' => $new_status ) ) );

		$this->assertNotIXRError( $result );
		$this->assertSame( $expected_status, wp_get_comment_status( $comment_id ) );
	}

	/**
	 * Editing a comment without changing its status does not require the moderation capabilities.
	 *
	 * @ticket 39084
	 */
	public function test_editing_content_does_not_require_moderation_capabilities() {
		$this->make_user_by_role( 'editor' );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		foreach ( array( 'approve_comment', 'unapprove_comment', 'spam_comment', 'unspam_comment', 'delete_comment' ) as $cap ) {
			$this->deny_cap( $cap );
		}

		$result = $this->myxmlrpcserver->wp_editComment(
			array(
				1,
				'editor',
				'editor',
				$comment_id,
				array(
					'content' => 'Updated content',
					'status'  => 'approve',
				),
			)
		);

		$this->assertNotIXRError( $result );
		$this->assertSame( 'Updated content', get_comment( $comment_id )->comment_content );
	}
}
