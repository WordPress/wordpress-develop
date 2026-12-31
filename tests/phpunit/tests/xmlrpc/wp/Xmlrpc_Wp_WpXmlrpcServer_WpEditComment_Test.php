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
	 * Tests that an invalid date returns an error and keeps the existing comment date.
	 *
	 * @ticket 67275
	 *
	 * @dataProvider data_invalid_dates
	 *
	 * @param string $date Invalid date.
	 */
	public function test_invalid_date_does_not_change_comment( string $date ): void {
		$this->make_user_by_role( 'administrator' );
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::factory()->post->create(),
				'comment_content' => 'Original',
				'comment_date'    => '2020-06-15 10:00:00',
			)
		);

		$struct = array(
			'content'          => 'Updated',
			'date_created_gmt' => new IXR_Date( $date ),
		);
		$result = $this->myxmlrpcserver->wp_editComment( array( 1, 'administrator', 'administrator', $comment_id, $struct ) );

		$this->assertIXRError( $result );
		$this->assertSame( 400, $result->code );

		$comment = get_comment( $comment_id );
		$this->assertSame( '2020-06-15 10:00:00', $comment->comment_date );
		$this->assertSame( '2020-06-15 10:00:00', $comment->comment_date_gmt );
		$this->assertSame( 'Original', $comment->comment_content );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string }>
	 */
	public static function data_invalid_dates(): array {
		return array(
			'impossible date' => array( '20261345T99:99:99' ),
			'garbage'         => array( 'garbage' ),
			'zero date'       => array( '00000000T00:00:00Z' ),
		);
	}

	/**
	 * Tests that a valid date is still saved.
	 *
	 * @ticket 67275
	 */
	public function test_valid_date_changes_comment(): void {
		update_option( 'timezone_string', 'America/New_York' );
		$this->make_user_by_role( 'administrator' );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		$struct = array( 'date_created_gmt' => new IXR_Date( '20200615T10:00:00' ) );
		$result = $this->myxmlrpcserver->wp_editComment( array( 1, 'administrator', 'administrator', $comment_id, $struct ) );

		$this->assertTrue( $result );

		$comment = get_comment( $comment_id );
		$this->assertSame( '2020-06-15 06:00:00', $comment->comment_date );
		$this->assertSame( '2020-06-15 10:00:00', $comment->comment_date_gmt );
	}
}
