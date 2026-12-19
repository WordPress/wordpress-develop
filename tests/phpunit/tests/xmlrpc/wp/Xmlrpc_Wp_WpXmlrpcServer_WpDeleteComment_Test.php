<?php

/**
 * @group xmlrpc
 *
 * @covers wp_xmlrpc_server::wp_deleteComment
 */
class Xmlrpc_Wp_WpXmlrpcServer_WpDeleteComment_Test extends WP_XMLRPC_UnitTestCase {

	public function test_invalid_username_password() {
		$comment_id = self::factory()->comment->create();

		$result = $this->myxmlrpcserver->wp_deleteComment( array( 1, 'username', 'password', $comment_id ) );
		$this->assertIXRError( $result );
		$this->assertSame( 403, $result->code );
	}

	public function test_invalid_comment() {
		$this->make_user_by_role( 'editor' );

		$result = $this->myxmlrpcserver->wp_deleteComment( array( 1, 'editor', 'editor', PHP_INT_MAX ) );
		$this->assertIXRError( $result );
		$this->assertSame( 404, $result->code );
	}

	public function test_editor_can_delete_comment() {
		$this->make_user_by_role( 'editor' );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		$result = $this->myxmlrpcserver->wp_deleteComment( array( 1, 'editor', 'editor', $comment_id ) );
		$this->assertNotIXRError( $result );
		$this->assertTrue( $result );
		$this->assertSame( 'trash', wp_get_comment_status( $comment_id ) );
	}

	public function test_author_cannot_delete_comment_on_others_post() {
		$this->make_user_by_role( 'author' );
		$editor_id  = $this->make_user_by_role( 'editor' );
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::factory()->post->create( array( 'post_author' => $editor_id ) ),
			)
		);

		$result = $this->myxmlrpcserver->wp_deleteComment( array( 1, 'author', 'author', $comment_id ) );
		$this->assertIXRError( $result );
		$this->assertSame( 403, $result->code );
	}

	/**
	 * @ticket 39084
	 */
	public function test_delete_requires_delete_comment_capability() {
		$this->make_user_by_role( 'editor' );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return ( 'delete_comment' === $cap ) ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);

		$result = $this->myxmlrpcserver->wp_deleteComment( array( 1, 'editor', 'editor', $comment_id ) );
		$this->assertIXRError( $result );
		$this->assertSame( 403, $result->code );
		$this->assertSame( __( 'Sorry, you are not allowed to delete this comment.' ), $result->message );
		$this->assertSame( 'approved', wp_get_comment_status( $comment_id ) );
	}

	/**
	 * @ticket 39084
	 */
	public function test_delete_does_not_require_edit_comment_capability() {
		$this->make_user_by_role( 'contributor' );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return ( 'delete_comment' === $cap ) ? array( 'read' ) : $caps;
			},
			10,
			2
		);

		$result = $this->myxmlrpcserver->wp_deleteComment( array( 1, 'contributor', 'contributor', $comment_id ) );
		$this->assertNotIXRError( $result );
		$this->assertTrue( $result );
	}
}
