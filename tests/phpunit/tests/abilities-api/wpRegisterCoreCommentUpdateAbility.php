<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-comment-write-ability.php';

/**
 * Tests for the `core/comment-update` ability.
 *
 * @covers WP_Abilities_Comments
 *
 * @group abilities-api
 * @group comment
 */
class Tests_Abilities_API_WpRegisterCoreCommentUpdateAbility extends WP_Abilities_Comments_Write_UnitTestCase {

	/**
	 * The name of the ability under test.
	 *
	 * @var string
	 */
	protected const ABILITY = 'core/comment-update';

	/**
	 * Builds the input that updates a comment.
	 *
	 * @param int   $comment_id The comment ID.
	 * @param array $data       The `data` to send.
	 * @param array $fields     Optional. The `fields` to return.
	 * @return array The input.
	 */
	private function update_input( int $comment_id, array $data, array $fields = array( 'status' ) ): array {
		return array(
			'where'  => array( 'id' => $comment_id ),
			'data'   => $data,
			'fields' => $fields,
		);
	}

	/**
	 * Tests that the ability is registered in the `content` category, and that it is idempotent.
	 *
	 * @ticket 67138
	 */
	public function test_is_registered_as_a_write_ability(): void {
		$ability = wp_get_ability( self::ABILITY );

		$this->assertInstanceOf( WP_Ability::class, $ability );
		$this->assertSame( 'content', $ability->get_category() );
		$this->assertSame(
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
				'open_world'  => true,
			),
			$ability->get_meta()['annotations']
		);
		$this->assertTrue( $ability->get_meta()['public'] );
	}

	/**
	 * Tests that the status can be set to `approved`, `hold` and `spam` by a moderator.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_moderation
	 *
	 * @param string $from The stored `comment_approved` value to start from.
	 * @param string $to   The status to set.
	 */
	public function test_moderates_a_comment( string $from, string $to ): void {
		$comment_id = $this->create_comment( array( 'comment_approved' => $from ) );

		$result = $this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => $to ) ) );

		$this->assertSame(
			array(
				'id'     => $comment_id,
				'status' => $to,
			),
			$result
		);
		$this->assertSame( $to, $this->get_status( $comment_id ) );
	}

	/**
	 * Data provider for the moderation, including setting the status a comment already has.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function data_moderation(): array {
		return array(
			'hold to approved'     => array( '0', 'approved' ),
			'approved to hold'     => array( '1', 'hold' ),
			'approved to spam'     => array( '1', 'spam' ),
			'approved to approved' => array( '1', 'approved' ),
			'spam to spam'         => array( 'spam', 'spam' ),
			'spam to approved'     => array( 'spam', 'approved' ),
			'spam to hold'         => array( 'spam', 'hold' ),
			'trash to approved'    => array( 'trash', 'approved' ),
			'trash to hold'        => array( 'trash', 'hold' ),
			'trash to spam'        => array( 'trash', 'spam' ),
		);
	}

	/**
	 * Tests that `unspam` and `untrash` put a comment back to the status it had before.
	 *
	 * @ticket 67138
	 */
	public function test_unspam_and_untrash_restore_the_previous_status(): void {
		$comment_id = $this->create_comment();

		$result = $this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => 'spam' ) ) );
		$this->assertSame( 'spam', $result['status'] );
		$result = $this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => 'unspam' ) ) );
		$this->assertSame( 'approved', $result['status'] );

		wp_trash_comment( $comment_id );
		$this->assertSame( 'trash', $this->get_status( $comment_id ) );
		$result = $this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => 'untrash' ) ) );
		$this->assertSame( 'approved', $result['status'] );
	}

	/**
	 * Tests that a comment with no known previous status goes to `hold`.
	 *
	 * @ticket 67138
	 */
	public function test_restoring_without_a_previous_status_holds_the_comment(): void {
		$spam  = $this->create_comment( array( 'comment_approved' => 'spam' ) );
		$trash = $this->create_comment( array( 'comment_approved' => 'trash' ) );

		$this->assertSame( 'hold', $this->run_as( 'editor', $this->update_input( $spam, array( 'status' => 'unspam' ) ) )['status'] );
		$this->assertSame( 'hold', $this->run_as( 'editor', $this->update_input( $trash, array( 'status' => 'untrash' ) ) )['status'] );
	}

	/**
	 * Tests that `unspam` and `untrash` leave a comment in any other status as it is, even when
	 * the comment is in the other one of spam and the Trash.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_restore_no_ops
	 *
	 * @param string $from   The stored `comment_approved` value.
	 * @param string $status The status to set.
	 * @param string $after  The status the comment keeps.
	 */
	public function test_restoring_leaves_other_comments_as_they_are( string $from, string $status, string $after ): void {
		$comment_id = $this->create_comment( array( 'comment_approved' => $from ) );

		$result = $this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => $status ) ) );

		$this->assertSame( $after, $result['status'] );
		$this->assertSame( $after, $this->get_status( $comment_id ) );
	}

	/**
	 * Data provider for the restores that change nothing.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public function data_restore_no_ops(): array {
		return array(
			'unspam on approved'  => array( '1', 'unspam', 'approved' ),
			'unspam on hold'      => array( '0', 'unspam', 'hold' ),
			'unspam on trash'     => array( 'trash', 'unspam', 'trash' ),
			'untrash on approved' => array( '1', 'untrash', 'approved' ),
			'untrash on hold'     => array( '0', 'untrash', 'hold' ),
			'untrash on spam'     => array( 'spam', 'untrash', 'spam' ),
		);
	}

	/**
	 * Tests that setting `spam` runs the spam hooks.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_statuses_before_spam
	 *
	 * @param string $from The stored `comment_approved` value.
	 */
	public function test_spam_runs_the_spam_hooks( string $from ): void {
		$spam    = new MockAction();
		$spammed = new MockAction();
		add_action( 'spam_comment', array( $spam, 'action' ) );
		add_action( 'spammed_comment', array( $spammed, 'action' ) );

		$comment_id = $this->create_comment( array( 'comment_approved' => $from ) );
		$result     = $this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => 'spam' ) ) );

		$this->assertSame( 'spam', $result['status'] );
		$this->assertSame( 1, $spam->get_call_count() );
		$this->assertSame( 1, $spammed->get_call_count() );
	}

	/**
	 * Data provider for the statuses a comment can be marked as spam from.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_statuses_before_spam(): array {
		return array(
			'approved' => array( '1' ),
			'hold'     => array( '0' ),
			'trash'    => array( 'trash' ),
		);
	}

	/**
	 * Tests that `spam` followed by `unspam` gives an approved comment its status back.
	 *
	 * @ticket 67138
	 */
	public function test_unspam_after_spam_restores_an_approved_comment(): void {
		$comment_id = $this->create_comment( array( 'comment_approved' => '1' ) );

		$this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => 'spam' ) ) );
		$this->assertSame( '1', (string) get_comment_meta( $comment_id, '_wp_trash_meta_status', true ) );

		$result = $this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => 'unspam' ) ) );
		$this->assertSame( 'approved', $result['status'] );
	}

	/**
	 * Tests that moving an approved comment from spam or the Trash to `hold` does not email the
	 * post author, as the comment never goes back to approved.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_restored_statuses_without_email
	 *
	 * @param string $from The stored `comment_approved` value.
	 */
	public function test_moving_to_hold_sends_no_email( string $from ): void {
		$comment_id = $this->create_comment(
			array(
				'comment_post_ID'  => self::$post_ids['author_post'],
				'comment_approved' => $from,
			)
		);
		update_comment_meta( $comment_id, '_wp_trash_meta_status', '1' );
		reset_phpmailer_instance();

		$result = $this->run_as( 'editor', $this->update_input( $comment_id, array( 'status' => 'hold' ) ) );

		$this->assertSame( 'hold', $result['status'] );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent(), 'The post author is not emailed.' );
	}

	/**
	 * Data provider for the statuses a comment is restored from.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_restored_statuses_without_email(): array {
		return array(
			'spam'  => array( 'spam' ),
			'trash' => array( 'trash' ),
		);
	}

	/**
	 * Tests that a comment in the Trash or in spam is restored with the restore hooks before it
	 * is given another status.
	 *
	 * @ticket 67138
	 */
	public function test_setting_a_status_restores_the_comment_first(): void {
		$untrashed = new MockAction();
		$unspammed = new MockAction();
		add_action( 'untrashed_comment', array( $untrashed, 'action' ) );
		add_action( 'unspammed_comment', array( $unspammed, 'action' ) );

		$trashed = $this->create_comment( array( 'comment_approved' => 'trash' ) );
		$spam    = $this->create_comment( array( 'comment_approved' => 'spam' ) );
		delete_comment_meta( $trashed, '_wp_trash_meta_status' );
		update_comment_meta( $trashed, '_wp_trash_meta_status', '1' );

		$this->run_as( 'editor', $this->update_input( $trashed, array( 'status' => 'hold' ) ) );
		$this->run_as( 'editor', $this->update_input( $spam, array( 'status' => 'approved' ) ) );

		$this->assertSame( 1, $untrashed->get_call_count() );
		$this->assertSame( 1, $unspammed->get_call_count() );
		$this->assertSame( '', (string) get_comment_meta( $trashed, '_wp_trash_meta_status', true ), 'The trash meta is removed.' );
	}

	/**
	 * Tests that the text changes, that the status stays, and that repeating the call is harmless.
	 *
	 * @ticket 67138
	 */
	public function test_changes_the_text(): void {
		$comment_id = $this->create_comment( array( 'comment_approved' => '0' ) );
		$input      = $this->update_input( $comment_id, array( 'content' => 'The meeting is on Monday.' ), array( 'content.raw', 'status' ) );

		$expected = array(
			'id'      => $comment_id,
			'content' => array( 'raw' => 'The meeting is on Monday.' ),
			'status'  => 'hold',
		);
		$this->assertSame( $expected, $this->run_as( 'editor', $input ) );
		$this->assertSame( $expected, $this->run_as( 'editor', $input ), 'Repeating the call is not an error.' );

		$comment = get_comment( $comment_id );
		$this->assertSame( 'The meeting is on Monday.', $comment->comment_content );
		$this->assertSame( 'Guest', $comment->comment_author );
		$this->assertSame( self::$post_ids['published'], (int) $comment->comment_post_ID );
	}

	/**
	 * Tests that the text and the status can change in one call.
	 *
	 * @ticket 67138
	 */
	public function test_changes_the_text_and_the_status(): void {
		$comment_id = $this->create_comment( array( 'comment_approved' => '0' ) );

		$result = $this->run_as(
			'editor',
			$this->update_input(
				$comment_id,
				array(
					'content' => 'Fixed.',
					'status'  => 'approved',
				),
				array( 'content.raw', 'status' )
			)
		);

		$this->assertSame( array( 'raw' => 'Fixed.' ), $result['content'] );
		$this->assertSame( 'approved', $result['status'] );
	}

	/**
	 * Tests that the new text is filtered as for any comment, so a user without the capability to
	 * post unfiltered HTML cannot add a script.
	 *
	 * @ticket 67138
	 */
	public function test_filters_the_new_text(): void {
		$comment_id = $this->create_comment( array( 'comment_post_ID' => self::$post_ids['author_post'] ) );

		$result = $this->run_as( 'author', $this->update_input( $comment_id, array( 'content' => 'Hi <script>alert(1)</script>there' ), array( 'content.raw' ) ) );

		$this->assertIsArray( $result );
		$this->assertStringNotContainsString( '<script', get_comment( $comment_id )->comment_content );
	}

	/**
	 * Tests who can change what: the text needs `edit_comment`, and the status needs
	 * `edit_comment` or `moderate_comments`.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_permissions
	 *
	 * @param string $user    The fixture name of the user.
	 * @param string $post    The fixture name of the post the comment is on.
	 * @param array  $data    The `data` to send.
	 * @param bool   $allowed Whether the user may make the change.
	 */
	public function test_permissions( string $user, string $post, array $data, bool $allowed ): void {
		$comment_id = $this->create_comment( array( 'comment_post_ID' => self::$post_ids[ $post ] ) );

		$result = $this->run_as( $user, $this->update_input( $comment_id, $data ) );

		if ( $allowed ) {
			$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() : '' );
		} else {
			$this->assertErrorCode( $result, 'ability_invalid_permissions' );
		}
	}

	/**
	 * Data provider for the permissions.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array, 3: bool}>
	 */
	public function data_permissions(): array {
		return array(
			'moderator edits text'             => array( 'editor', 'published', array( 'content' => 'New' ), true ),
			'moderator sets status'            => array( 'editor', 'published', array( 'status' => 'spam' ), true ),
			'author edits text on own post'    => array( 'author', 'author_post', array( 'content' => 'New' ), true ),
			'author sets status on own post'   => array( 'author', 'author_post', array( 'status' => 'hold' ), true ),
			'author edits text on other post'  => array( 'author', 'published', array( 'content' => 'New' ), false ),
			'author sets status on other post' => array( 'author', 'published', array( 'status' => 'hold' ), false ),
			'subscriber edits text'            => array( 'subscriber', 'published', array( 'content' => 'New' ), false ),
			'subscriber sets status'           => array( 'subscriber', 'published', array( 'status' => 'spam' ), false ),
			'logged out'                       => array( 'logged_out', 'published', array( 'status' => 'spam' ), false ),
		);
	}

	/**
	 * Tests that a user with only `moderate_comments` changes the status but not the text.
	 *
	 * @ticket 67138
	 */
	public function test_moderate_comments_alone_does_not_allow_editing_the_text(): void {
		$comment_id = $this->create_comment( array( 'comment_post_ID' => self::$post_ids['published'] ) );
		$user_id    = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $user_id )->add_cap( 'moderate_comments' );
		wp_set_current_user( $user_id );
		$ability = wp_get_ability( self::ABILITY );

		$this->assertIsArray( $ability->execute( $this->update_input( $comment_id, array( 'status' => 'hold' ) ) ) );
		$this->assertErrorCode( $ability->execute( $this->update_input( $comment_id, array( 'content' => 'New' ) ) ), 'ability_invalid_permissions' );
	}

	/**
	 * Tests that a comment that is not a readable reader comment is not found, which a
	 * moderator is told, and anyone who cannot edit posts is only refused.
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
		$input      = $this->update_input( $comment_id, array( 'status' => 'hold' ) );

		$this->assertNotFoundFor( 'editor', $input );
		wp_set_current_user( self::$user_ids['subscriber'] );
		$this->assertFalse( wp_get_ability( self::ABILITY )->check_permissions( $input ) );
		$this->assertNotSame( 'hold', $this->get_status( $comment_id ), 'The comment is left as it was.' );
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
	 * Tests that a comment ID that does not exist is not found.
	 *
	 * @ticket 67138
	 */
	public function test_unknown_comment_is_not_found(): void {
		$this->assertNotFoundFor( 'editor', $this->update_input( 999999, array( 'status' => 'hold' ) ) );
	}

	/**
	 * Tests that the input is validated: `trash` is a job for `core/comment-delete`, and nothing
	 * else than the text and the status can change.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_invalid_input
	 *
	 * @param array $data The `data` to send.
	 */
	public function test_rejects_invalid_input( array $data ): void {
		$input = $this->update_input( $this->create_comment(), $data );

		$this->assertErrorCode( $this->run_as( 'editor', $input ), 'ability_invalid_input' );
	}

	/**
	 * Data provider for invalid `data`.
	 *
	 * @return array<string, array{0: array}>
	 */
	public function data_invalid_input(): array {
		return array(
			'no data'        => array( array() ),
			'trash'          => array( array( 'status' => 'trash' ) ),
			'unknown status' => array( array( 'status' => 'pending' ) ),
			'empty text'     => array( array( 'content' => '' ) ),
			'the post'       => array(
				array(
					'content' => 'Hi',
					'post'    => 1,
				),
			),
			'the parent'     => array(
				array(
					'content' => 'Hi',
					'parent'  => 1,
				),
			),
		);
	}
}
