<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-comment-write-ability.php';

/**
 * Tests for the `core/comment-create` ability.
 *
 * @covers WP_Abilities_Comments
 *
 * @group abilities-api
 * @group comment
 */
class Tests_Abilities_API_WpRegisterCoreCommentCreateAbility extends WP_Abilities_Comments_Write_UnitTestCase {

	/**
	 * The name of the ability under test.
	 *
	 * @var string
	 */
	protected const ABILITY = 'core/comment-create';

	/**
	 * Builds the input that adds a comment.
	 *
	 * @param array $data   The `data` values that override the defaults.
	 * @param array $fields Optional. The `fields` to return.
	 * @return array The input.
	 */
	private function create_input( array $data = array(), array $fields = array() ): array {
		$input = array(
			'data' => array_merge(
				array(
					'post'    => self::$post_ids['published'],
					'content' => 'Is the meeting still on?',
				),
				$data
			),
		);
		if ( $fields ) {
			$input['fields'] = $fields;
		}

		return $input;
	}

	/**
	 * Tests that the ability is registered in the `content` category, and that it is not read-only.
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
				'idempotent'  => false,
				'open_world'  => true,
			),
			$ability->get_meta()['annotations']
		);
		$this->assertTrue( $ability->get_meta()['public'] );
	}

	/**
	 * Tests that a logged-out user cannot add a comment.
	 *
	 * @ticket 67138
	 */
	public function test_requires_a_logged_in_user(): void {
		$this->assertErrorCode( $this->run_as( 'logged_out', $this->create_input() ), 'ability_invalid_permissions' );
	}

	/**
	 * Tests that a comment is added as the current user, with the default fields, and that
	 * WordPress sets the moderation status.
	 *
	 * @ticket 67138
	 */
	public function test_adds_a_comment_as_the_current_user(): void {
		$result = $this->run_as( 'editor', $this->create_input() );

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() : '' );
		$this->assertSame( array( 'id', 'type', 'post', 'parent', 'author', 'date', 'content', 'status' ), array_keys( $result ) );
		$this->assertSame( 'comment', $result['type'] );
		$this->assertSame( self::$post_ids['published'], $result['post'] );
		$this->assertSame( 0, $result['parent'] );
		$this->assertStringContainsString( 'Is the meeting still on?', $result['content']['rendered'] );
		$this->assertSame( 'approved', $result['status'], 'A moderator\'s comment is approved.' );

		$comment = get_comment( $result['id'] );
		$this->assertSame( self::$user_ids['editor'], (int) $comment->user_id );
		$this->assertSame( 'comment', $comment->comment_type );
	}

	/**
	 * Tests that a comment by a user who cannot moderate is held.
	 *
	 * @ticket 67138
	 */
	public function test_comment_that_needs_moderation_is_held(): void {
		$result = $this->run_as( 'subscriber', $this->create_input( array(), array( 'status', 'author.id' ) ) );

		$this->assertSame( 'hold', $result['status'] );
		$this->assertSame( self::$user_ids['subscriber'], $result['author']['id'] );
	}

	/**
	 * Tests that only the requested fields are returned, and that the `type` can be sent.
	 *
	 * @ticket 67138
	 */
	public function test_returns_the_requested_fields(): void {
		$result = $this->run_as( 'editor', $this->create_input( array( 'type' => 'comment' ), array( 'content.raw', 'post' ) ) );

		$this->assertSame( array( 'id', 'post', 'content' ), array_keys( $result ) );
		$this->assertSame( array( 'raw' => 'Is the meeting still on?' ), $result['content'] );
	}

	/**
	 * Tests that a reply keeps its parent.
	 *
	 * @ticket 67138
	 */
	public function test_adds_a_reply(): void {
		$parent = $this->create_comment();

		$result = $this->run_as( 'editor', $this->create_input( array( 'parent' => $parent ), array( 'parent' ) ) );

		$this->assertSame( $parent, $result['parent'] );
		$this->assertSame( $parent, (int) get_comment( $result['id'] )->comment_parent );
	}

	/**
	 * Tests that a reply needs a readable reader comment on the same post, which is approved.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_invalid_parents
	 *
	 * @param array $args The arguments of the parent comment.
	 * @param string $code The expected error code.
	 */
	public function test_rejects_an_invalid_parent( array $args, string $code ): void {
		if ( isset( $args['comment_post_ID'] ) ) {
			$args['comment_post_ID'] = self::$post_ids[ $args['comment_post_ID'] ];
		}
		$parent = $this->create_comment( $args );

		$this->assertErrorCode( $this->run_as( 'editor', $this->create_input( array( 'parent' => $parent ) ) ), $code );
	}

	/**
	 * Data provider for the invalid parents.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public function data_invalid_parents(): array {
		return array(
			'on another post' => array( array( 'comment_post_ID' => 'author_post' ), 'comment_invalid_parent' ),
			'a note'          => array( array( 'comment_type' => 'note' ), 'comment_invalid_parent' ),
			'an unapproved'   => array( array( 'comment_approved' => '0' ), 'comment_reply_to_unapproved_comment' ),
		);
	}

	/**
	 * Tests that a reply to a comment that does not exist is rejected.
	 *
	 * @ticket 67138
	 */
	public function test_rejects_a_parent_that_does_not_exist(): void {
		$this->assertErrorCode( $this->run_as( 'editor', $this->create_input( array( 'parent' => 999999 ) ) ), 'comment_invalid_parent', 400 );
	}

	/**
	 * Tests that a comment is not added to an item that closed its comments.
	 *
	 * @ticket 67138
	 */
	public function test_rejects_a_comment_on_a_closed_item(): void {
		$result = $this->run_as( 'subscriber', $this->create_input( array( 'post' => self::$post_ids['closed'] ) ) );

		$this->assertErrorCode( $result, 'comment_closed', 403 );
	}

	/**
	 * Tests that a comment cannot be added to an item the user cannot read, or that is not exposed.
	 *
	 * @ticket 67138
	 *
	 * @dataProvider data_unreadable_posts
	 *
	 * @param string $post The fixture name of the post.
	 */
	public function test_rejects_a_comment_on_an_unreadable_item( string $post ): void {
		$result = $this->run_as( 'subscriber', $this->create_input( array( 'post' => self::$post_ids[ $post ] ) ) );

		$this->assertErrorCode( $result, 'ability_invalid_permissions' );
	}

	/**
	 * Data provider for the items a subscriber cannot comment on.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_unreadable_posts(): array {
		return array(
			'private'    => array( 'private' ),
			'draft'      => array( 'draft' ),
			'trashed'    => array( 'trashed' ),
			'attachment' => array( 'attachment' ),
		);
	}

	/**
	 * Tests that a post that does not exist is rejected.
	 *
	 * @ticket 67138
	 */
	public function test_rejects_a_post_that_does_not_exist(): void {
		$this->assertErrorCode( $this->run_as( 'editor', $this->create_input( array( 'post' => 999999 ) ) ), 'ability_invalid_permissions' );
	}

	/**
	 * Tests that the usual duplicate check applies.
	 *
	 * @ticket 67138
	 */
	public function test_rejects_a_duplicate_comment(): void {
		$this->assertIsArray( $this->run_as( 'subscriber', $this->create_input() ) );

		$this->assertErrorCode( $this->run_as( 'subscriber', $this->create_input() ), 'comment_duplicate', 409 );
	}

	/**
	 * Tests that the usual flood check applies.
	 *
	 * @ticket 67138
	 */
	public function test_rejects_a_comment_that_comes_too_fast(): void {
		// The check compares with the last comment of the same author.
		$this->assertIsArray( $this->run_as( 'subscriber', $this->create_input() ) );

		add_filter( 'comment_flood_filter', '__return_true' );

		$result = $this->run_as( 'subscriber', $this->create_input( array( 'content' => 'And another thing.' ) ) );

		$this->assertErrorCode( $result, 'comment_flood', 429 );
	}

	/**
	 * Tests that a comment with no text once filtered is rejected, with an error status.
	 *
	 * @ticket 67138
	 */
	public function test_rejects_a_blank_comment(): void {
		$this->assertErrorCode( $this->run_as( 'editor', $this->create_input( array( 'content' => '   ' ) ) ), 'require_valid_comment', 400 );
	}

	/**
	 * Tests that the comment text is filtered as for any comment.
	 *
	 * @ticket 67138
	 */
	public function test_filters_the_comment_text(): void {
		$result = $this->run_as( 'subscriber', $this->create_input( array( 'content' => 'Hello <script>alert(1)</script>' ), array( 'content.raw' ) ) );

		$this->assertIsArray( $result );
		$this->assertStringNotContainsString( '<script', get_comment( $result['id'] )->comment_content );
	}

	/**
	 * Tests that the input is validated: the data is required, and so are the post and the text.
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
			'no data'          => array( array() ),
			'no text'          => array( array( 'data' => array( 'post' => 1 ) ) ),
			'no post'          => array( array( 'data' => array( 'content' => 'Hi' ) ) ),
			'empty text'       => array(
				array(
					'data' => array(
						'post'    => 1,
						'content' => '',
					),
				),
			),
			'a note'           => array(
				array(
					'data' => array(
						'post'    => 1,
						'content' => 'Hi',
						'type'    => 'note',
					),
				),
			),
			'an unknown value' => array(
				array(
					'data' => array(
						'post'    => 1,
						'content' => 'Hi',
						'status'  => 'approved',
					),
				),
			),
		);
	}
}
