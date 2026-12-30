<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-comment-write-ability.php';

/**
 * Tests for the `core/comment-delete` ability.
 *
 * @covers WP_Abilities_Comments
 *
 * @group abilities-api
 * @group comment
 */
class Tests_Abilities_API_WpRegisterCoreCommentDeleteAbility extends WP_Abilities_Comments_Write_UnitTestCase {

	/**
	 * The name of the ability under test.
	 *
	 * @var string
	 */
	protected const ABILITY = 'core/comment-delete';

	/**
	 * Tests that the ability is registered in the `content` category, and that it is destructive.
	 *
	 * @ticket 67138
	 */
	public function test_is_registered_as_a_destructive_ability(): void {
		$ability = wp_get_ability( self::ABILITY );

		$this->assertInstanceOf( WP_Ability::class, $ability );
		$this->assertSame( 'content', $ability->get_category() );
		$this->assertSame(
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
				'open_world'  => false,
			),
			$ability->get_meta()['annotations']
		);
		$this->assertTrue( $ability->get_meta()['public'] );
	}

	/**
	 * Tests that a comment goes to the Trash with the status it had, and that
	 * `core/comment-update` can restore it.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_statuses
	 *
	 * @param string $stored The stored `comment_approved` value.
	 * @param string $status The status the comment is given back.
	 */
	public function test_moves_a_comment_to_the_trash( string $stored, string $status ): void {
		$comment_id = $this->create_comment( array( 'comment_approved' => $stored ) );

		$this->assertSame( array( 'outcome' => 'trashed' ), $this->run_as( 'editor', array( 'where' => array( 'id' => $comment_id ) ) ) );
		$this->assertSame( 'trash', $this->get_status( $comment_id ) );

		wp_set_current_user( self::$user_ids['editor'] );
		$restored = wp_get_ability( 'core/comment-update' )->execute(
			array(
				'where'  => array( 'id' => $comment_id ),
				'data'   => array( 'status' => 'untrash' ),
				'fields' => array( 'status' ),
			)
		);
		$this->assertSame( $status, $restored['status'] );
	}

	/**
	 * Data provider for the statuses a comment can have before it is trashed.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function data_statuses(): array {
		return array(
			'approved' => array( '1', 'approved' ),
			'hold'     => array( '0', 'hold' ),
			'spam'     => array( 'spam', 'spam' ),
		);
	}

	/**
	 * Tests that a replies stay where they are when their comment goes to the Trash.
	 *
	 * @ticket 67138
	 */
	public function test_replies_stay_when_a_comment_is_trashed(): void {
		$parent = $this->create_comment();
		$reply  = $this->create_comment( array( 'comment_parent' => $parent ) );

		$this->run_as( 'editor', array( 'where' => array( 'id' => $parent ) ) );

		$this->assertSame( $parent, (int) get_comment( $reply )->comment_parent );
		$this->assertSame( 'approved', $this->get_status( $reply ) );
	}

	/**
	 * Tests that a comment in the Trash cannot be trashed again.
	 *
	 * @ticket 67138
	 */
	public function test_a_comment_in_the_trash_is_already_trashed(): void {
		$comment_id = $this->create_comment();
		$input      = array( 'where' => array( 'id' => $comment_id ) );

		$this->assertIsArray( $this->run_as( 'editor', $input ) );

		$this->assertErrorCode( $this->run_as( 'editor', $input ), 'comment_already_trashed', 410 );
	}

	/**
	 * Tests that a comment is deleted for good, also from the Trash or from spam, and that its
	 * direct replies move up to its parent.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_deleted_statuses
	 *
	 * @param string $stored The stored `comment_approved` value.
	 */
	public function test_deletes_a_comment_permanently( string $stored ): void {
		$grandparent = $this->create_comment();
		$comment_id  = $this->create_comment(
			array(
				'comment_approved' => $stored,
				'comment_parent'   => $grandparent,
			)
		);
		$reply       = $this->create_comment( array( 'comment_parent' => $comment_id ) );

		$result = $this->run_as(
			'editor',
			array(
				'where'     => array( 'id' => $comment_id ),
				'permanent' => true,
			)
		);

		$this->assertSame( array( 'outcome' => 'deleted' ), $result );
		$this->assertNull( get_comment( $comment_id ) );
		$this->assertSame( $grandparent, (int) get_comment( $reply )->comment_parent );
	}

	/**
	 * Data provider for the statuses a comment can be deleted from.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_deleted_statuses(): array {
		return array(
			'approved' => array( '1' ),
			'hold'     => array( '0' ),
			'spam'     => array( 'spam' ),
			'trash'    => array( 'trash' ),
		);
	}

	/**
	 * Tests that `permanent` set to false trashes the comment.
	 *
	 * @ticket 67138
	 */
	public function test_permanent_false_trashes_the_comment(): void {
		$comment_id = $this->create_comment();

		$result = $this->run_as(
			'editor',
			array(
				'where'     => array( 'id' => $comment_id ),
				'permanent' => false,
			)
		);

		$this->assertSame( array( 'outcome' => 'trashed' ), $result );
	}

	/**
	 * Tests that, without a Trash, only a permanent delete works.
	 *
	 * The Trash can only be turned off with `EMPTY_TRASH_DAYS`, which is defined before the
	 * tests run.
	 *
	 * @ticket 67138
	 */
	public function test_trashing_needs_the_trash(): void {
		if ( EMPTY_TRASH_DAYS > 0 ) {
			$this->markTestSkipped( 'The Trash is enabled: set EMPTY_TRASH_DAYS to 0 to run this test.' );
		}

		$comment_id = $this->create_comment();

		$this->assertErrorCode( $this->run_as( 'editor', array( 'where' => array( 'id' => $comment_id ) ) ), 'comment_trash_not_supported', 501 );
		$this->assertSame( 'approved', $this->get_status( $comment_id ) );
	}

	/**
	 * Tests who can delete: the capability to moderate comments, or to edit the comment.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_permissions
	 *
	 * @param string $user    The fixture name of the user.
	 * @param string $post    The fixture name of the post the comment is on.
	 * @param bool   $allowed Whether the user may delete the comment.
	 */
	public function test_permissions( string $user, string $post, bool $allowed ): void {
		$comment_id = $this->create_comment( array( 'comment_post_ID' => self::$post_ids[ $post ] ) );

		$result = $this->run_as(
			$user,
			array(
				'where'     => array( 'id' => $comment_id ),
				'permanent' => true,
			)
		);

		if ( $allowed ) {
			$this->assertSame( array( 'outcome' => 'deleted' ), $result );
		} else {
			$this->assertErrorCode( $result, 'ability_invalid_permissions' );
			$this->assertSame( 'approved', $this->get_status( $comment_id ) );
		}
	}

	/**
	 * Data provider for the permissions.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public function data_permissions(): array {
		return array(
			'moderator'            => array( 'editor', 'published', true ),
			'author on own post'   => array( 'author', 'author_post', true ),
			'author on other post' => array( 'author', 'published', false ),
			'subscriber'           => array( 'subscriber', 'published', false ),
			'logged out'           => array( 'logged_out', 'published', false ),
		);
	}

	/**
	 * Tests that a comment that is not a readable reader comment is not found.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_comments_that_are_not_found
	 *
	 * @param array $args The arguments of the comment, with a post fixture name as `comment_post_ID`.
	 */
	public function test_comment_that_is_not_readable_is_not_found( array $args ): void {
		if ( isset( $args['comment_post_ID'] ) ) {
			$args['comment_post_ID'] = self::$post_ids[ $args['comment_post_ID'] ];
		}
		$comment_id = $this->create_comment( $args );
		$input      = array(
			'where'     => array( 'id' => $comment_id ),
			'permanent' => true,
		);

		$this->assertNotFoundFor( 'editor', $input );
		wp_set_current_user( self::$user_ids['subscriber'] );
		$this->assertFalse( wp_get_ability( self::ABILITY )->check_permissions( $input ) );
		$this->assertInstanceOf( WP_Comment::class, get_comment( $comment_id ), 'The comment is kept.' );
	}

	/**
	 * Data provider for comments the ability does not find.
	 *
	 * @return array<string, array{0: array}>
	 */
	public function data_comments_that_are_not_found(): array {
		return array(
			'a note'            => array( array( 'comment_type' => 'note' ) ),
			'a pingback'        => array( array( 'comment_type' => 'pingback' ) ),
			'on an attachment'  => array( array( 'comment_post_ID' => 'attachment' ) ),
			'on a trashed post' => array(
				array(
					'comment_post_ID'  => 'trashed',
					'comment_approved' => 'spam',
				),
			),
		);
	}

	/**
	 * Tests that the input is validated.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_invalid_input
	 *
	 * @param array $input The ability input.
	 */
	public function test_rejects_invalid_input( array $input ): void {
		$this->assertErrorCode( $this->run_as( 'editor', $input ), 'ability_invalid_input' );
	}

	/**
	 * Data provider for invalid input.
	 *
	 * @return array<string, array{0: array}>
	 */
	public function data_invalid_input(): array {
		return array(
			'no where'          => array( array() ),
			'no id'             => array( array( 'where' => array() ) ),
			'a note type'       => array(
				array(
					'where' => array(
						'id'   => 1,
						'type' => 'note',
					),
				),
			),
			'permanent as text' => array(
				array(
					'where'     => array( 'id' => 1 ),
					'permanent' => 'yes',
				),
			),
		);
	}
}
