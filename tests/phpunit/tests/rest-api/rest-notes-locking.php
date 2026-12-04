<?php
/**
 * Tests for note locking.
 *
 * @package WordPress
 * @subpackage REST API
 */

/**
 * @group restapi
 * @group comment
 *
 * @covers ::wp_note_action_is_locked
 * @covers ::_wp_filter_note_action_lock
 * @covers ::wp_get_note_lock_actions
 * @covers ::wp_register_note_lock_meta
 * @covers WP_REST_Comments_Controller::create_item_permissions_check
 * @covers WP_REST_Comments_Controller::update_item_permissions_check
 * @covers WP_REST_Comments_Controller::delete_item_permissions_check
 */
class Tests_REST_Notes_Locking extends WP_Test_REST_TestCase {

	/**
	 * The post the notes are attached to.
	 *
	 * @var WP_Post
	 */
	protected static $post;

	/**
	 * An administrator.
	 *
	 * @var int
	 */
	protected static $admin_id;

	/**
	 * An editor, who owns the review thread.
	 *
	 * @var int
	 */
	protected static $editor_id;

	/**
	 * An author, who may edit their own post but not lock its notes.
	 *
	 * @var int
	 */
	protected static $author_id;

	/**
	 * Arguments the `note_action_is_locked` filter was called with.
	 *
	 * @var array<int, array{0: bool, 1: string, 2: WP_Post, 3: WP_Comment|null}>
	 */
	protected array $filter_calls = array();

	/**
	 * Creates the shared fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory Factory instance.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$admin_id  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );
		self::$author_id = $factory->user->create( array( 'role' => 'author' ) );

		self::$post = $factory->post->create_and_get(
			array(
				'post_author' => self::$author_id,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Deletes the shared fixtures.
	 */
	public static function wpTearDownAfterClass(): void {
		wp_delete_post( self::$post->ID, true );

		self::delete_user( self::$admin_id );
		self::delete_user( self::$editor_id );
		self::delete_user( self::$author_id );
	}

	public function set_up(): void {
		parent::set_up();

		/*
		 * The test case unregisters every meta key on set up, discarding what
		 * `init` registered.
		 */
		wp_register_note_lock_meta();

		wp_set_current_user( self::$editor_id );
	}

	/**
	 * Locks every note action on the shared post.
	 */
	protected function lock_post(): void {
		update_post_meta( self::$post->ID, '_wp_notes_locked', true );
	}

	/**
	 * Dispatches a request to create a note.
	 *
	 * @param array<string, mixed> $params Optional. Extra request parameters. Default empty array.
	 * @return WP_REST_Response The response.
	 */
	protected function create_note( array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_param( 'post', self::$post->ID );
		$request->set_param( 'type', 'note' );
		$request->set_param( 'content', 'A note.' );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Creates a note directly, bypassing the REST gate, so that a thread can be
	 * seeded on a post that is already locked.
	 *
	 * @param array{comment_post_ID?: int, comment_parent?: int, comment_type?: string, comment_content?: string, comment_approved?: string} $args Optional. Extra comment arguments. Default empty array.
	 * @return int The note ID.
	 */
	protected function seed_note( array $args = array() ): int {
		return (int) wp_insert_comment(
			array_merge(
				array(
					'comment_post_ID'  => self::$post->ID,
					'comment_type'     => 'note',
					'comment_content'  => 'Seeded note.',
					'comment_approved' => '0',
					'user_id'          => self::$editor_id,
				),
				$args
			)
		);
	}

	/**
	 * Dispatches a request to update a note.
	 *
	 * @param int                  $note_id Note ID.
	 * @param array<string, mixed> $params  Request parameters.
	 * @return WP_REST_Response The response.
	 */
	protected function update_note( int $note_id, array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/comments/' . $note_id );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Dispatches a request to delete a note.
	 *
	 * @param int  $note_id Note ID.
	 * @param bool $force   Optional. Whether to bypass the trash. Default true.
	 * @return WP_REST_Response The response.
	 */
	protected function delete_note( int $note_id, bool $force = true ): WP_REST_Response {
		$request = new WP_REST_Request( 'DELETE', '/wp/v2/comments/' . $note_id );
		$request->set_param( 'force', $force );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Reads the comment ID out of a REST response.
	 *
	 * @param WP_REST_Response $response The response.
	 * @return int The comment ID.
	 */
	protected function get_response_id( WP_REST_Response $response ): int {
		$data = $response->get_data();
		$this->assertIsArray( $data, 'The response should hold a comment.' );
		$this->assertIsInt( $data['id'] ?? null, 'The response should hold a comment ID.' );

		return $data['id'];
	}

	/**
	 * Records every `note_action_is_locked` call, leaving the value untouched.
	 *
	 * @param bool            $locked  Whether the action is locked.
	 * @param string          $action  The action name.
	 * @param WP_Post         $post    The post.
	 * @param WP_Comment|null $comment The note being mutated, if there is one.
	 * @return bool The unchanged value.
	 */
	public function record_filter_call( $locked, $action, $post, $comment ) {
		$this->filter_calls[] = array( $locked, $action, $post, $comment );

		return $locked;
	}

	/**
	 * Locks deletion and nothing else.
	 *
	 * @param bool   $locked Whether the action is locked.
	 * @param string $action The action name.
	 * @return bool Whether the action is locked.
	 */
	public function lock_deletion_only( $locked, $action ) {
		return 'delete' === $action ? true : $locked;
	}

	/**
	 * Every note flow works when nothing is locked.
	 */
	public function test_unlocked_post_allows_every_note_action(): void {
		$created = $this->create_note();
		$this->assertSame( 201, $created->get_status(), 'The note should have been created.' );
		$note_id = $this->get_response_id( $created );

		$reply = $this->create_note(
			array(
				'parent'  => $note_id,
				'content' => 'A reply.',
			)
		);
		$this->assertSame( 201, $reply->get_status(), 'The reply should have been created.' );

		$edited = $this->update_note( $note_id, array( 'content' => 'An edited note.' ) );
		$this->assertSame( 200, $edited->get_status(), 'The note should have been edited.' );

		$resolved = $this->update_note( $note_id, array( 'status' => 'approved' ) );
		$this->assertSame( 200, $resolved->get_status(), 'The note should have been resolved.' );

		$marker = $this->create_note(
			array(
				'parent'  => $note_id,
				'content' => '',
				'status'  => 'approved',
				'meta'    => array( '_wp_note_status' => 'resolved' ),
			)
		);
		$this->assertSame( 201, $marker->get_status(), 'The resolution marker note should have been created.' );

		$deleted = $this->delete_note( $note_id );
		$this->assertSame( 200, $deleted->get_status(), 'The note should have been deleted.' );
	}

	/**
	 * The per-post meta locks every mutation.
	 */
	public function test_locked_post_rejects_every_note_mutation(): void {
		$note_id  = $this->seed_note();
		$reply_id = $this->seed_note( array( 'comment_parent' => $note_id ) );

		$this->lock_post();

		$this->assertErrorResponse( 'rest_notes_locked', $this->create_note(), 403, 'Note creation should be locked.' );
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->create_note( array( 'parent' => $note_id ) ),
			403,
			'Replies should be locked.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->create_note(
				array(
					'parent'  => $note_id,
					'content' => '',
					'status'  => 'approved',
					'meta'    => array( '_wp_note_status' => 'resolved' ),
				)
			),
			403,
			'Resolution marker notes should be locked.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->update_note( $note_id, array( 'content' => 'Edited.' ) ),
			403,
			'Note edits should be locked.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->update_note( $note_id, array( 'status' => 'approved' ) ),
			403,
			'Resolving should be locked.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->delete_note( $reply_id, false ),
			403,
			'Trashing a reply should be locked.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->delete_note( $note_id ),
			403,
			'Deleting a note should be locked.'
		);
	}

	/**
	 * Administrators are bound by the lock too.
	 */
	public function test_lock_binds_administrators(): void {
		$note_id = $this->seed_note();
		$this->lock_post();

		wp_set_current_user( self::$admin_id );

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->create_note(),
			403,
			'Note creation should be locked for administrators.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->delete_note( $note_id ),
			403,
			'Deletion should be locked for administrators.'
		);
	}

	/**
	 * Regular comments are untouched by a lock.
	 */
	public function test_lock_does_not_affect_regular_comments(): void {
		$this->lock_post();
		wp_set_current_user( self::$admin_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_param( 'post', self::$post->ID );
		$request->set_param( 'content', 'A regular comment.' );
		$created = rest_get_server()->dispatch( $request );

		$this->assertSame( 201, $created->get_status(), 'The comment should have been created.' );
		$comment_id = $this->get_response_id( $created );

		$edited = $this->update_note( $comment_id, array( 'content' => 'An edited comment.' ) );
		$this->assertSame( 200, $edited->get_status(), 'The comment should have been edited.' );

		$deleted = $this->delete_note( $comment_id );
		$this->assertSame( 200, $deleted->get_status(), 'The comment should have been deleted.' );
	}

	/**
	 * Reading notes stays open on a locked post.
	 */
	public function test_lock_does_not_affect_reading_notes(): void {
		$note_id = $this->seed_note();
		$this->lock_post();

		$request = new WP_REST_Request( 'GET', '/wp/v2/comments' );
		$request->set_param( 'post', self::$post->ID );
		$request->set_param( 'type', 'note' );
		$request->set_param( 'status', 'all' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), 'Notes should be readable.' );
		$data = $response->get_data();
		$this->assertIsArray( $data, 'The response should hold a list of notes.' );
		$this->assertSame(
			array( $note_id ),
			wp_list_pluck( $data, 'id' ),
			'The seeded note should have been listed.'
		);
	}

	/**
	 * The filter can lock notes site-wide, with no meta set.
	 */
	public function test_filter_can_lock_every_post(): void {
		add_filter( 'note_action_is_locked', '__return_true' );

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->create_note(),
			403,
			'The site-wide filter should have locked note creation.'
		);
	}

	/**
	 * The filter can lock a single action, and receives the expected arguments.
	 */
	public function test_filter_can_lock_a_single_action(): void {
		$note_id = $this->seed_note();

		add_filter( 'note_action_is_locked', array( $this, 'record_filter_call' ), 5, 4 );
		add_filter( 'note_action_is_locked', array( $this, 'lock_deletion_only' ), 10, 2 );

		$created = $this->create_note();
		$this->assertSame( 201, $created->get_status(), 'Creation should have stayed open.' );

		$edited = $this->update_note( $note_id, array( 'content' => 'Edited.' ) );
		$this->assertSame( 200, $edited->get_status(), 'Editing should have stayed open.' );

		$resolved = $this->update_note( $note_id, array( 'status' => 'approved' ) );
		$this->assertSame( 200, $resolved->get_status(), 'Resolving should have stayed open.' );

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->delete_note( $note_id ),
			403,
			'Deletion should have been locked.'
		);

		$this->assertSame(
			array( 'create', 'edit', 'resolve', 'delete' ),
			wp_list_pluck( $this->filter_calls, 1 ),
			'The filter should have classified each request.'
		);

		list( $locked, , $post, $comment ) = $this->filter_calls[0];
		$this->assertFalse( $locked, 'The default should have been unlocked.' );
		$this->assertSame( self::$post->ID, $post->ID, 'The filter should have received the target post.' );
		$this->assertNull( $comment, 'There should have been no comment on create.' );

		list( , , , $delete_comment ) = $this->filter_calls[3];
		$this->assertInstanceOf( WP_Comment::class, $delete_comment, 'The filter should have received the note.' );
		$this->assertSame( (string) $note_id, $delete_comment->comment_ID, 'The targeted note should have been passed.' );
	}

	/**
	 * The filter can exempt a capability from a lock.
	 */
	public function test_filter_can_exempt_a_capability(): void {
		$editors_note = $this->seed_note();
		$admins_note  = $this->seed_note();

		$this->lock_post();
		add_filter(
			'note_action_is_locked',
			static function ( $locked, $action ) {
				return 'delete' === $action && current_user_can( 'manage_options' ) ? false : $locked;
			},
			10,
			2
		);

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->delete_note( $editors_note ),
			403,
			'The editor should have been blocked from deleting.'
		);

		wp_set_current_user( self::$admin_id );
		$deleted = $this->delete_note( $admins_note );
		$this->assertSame( 200, $deleted->get_status(), 'The administrator should have deleted the note.' );
	}

	/**
	 * Writing the lock meta takes more than authoring the post.
	 */
	public function test_lock_meta_write_requires_edit_others_posts(): void {
		wp_set_current_user( self::$author_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post->ID );
		$request->set_param( 'meta', array( '_wp_notes_locked' => true ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status(), 'The author should have been refused.' );
		$this->assertFalse(
			(bool) get_post_meta( self::$post->ID, '_wp_notes_locked', true ),
			'The post should have stayed unlocked.'
		);

		wp_set_current_user( self::$editor_id );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . self::$post->ID );
		$request->set_param( 'meta', array( '_wp_notes_locked' => true ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), 'The editor should have locked the post.' );
		$data = $response->get_data();
		$this->assertIsArray( $data, 'The response should hold the post.' );
		$this->assertIsArray( $data['meta'], 'The response should hold the post meta.' );
		$this->assertTrue(
			$data['meta']['_wp_notes_locked'],
			'The lock should have round-tripped as a boolean.'
		);
	}

	/**
	 * The meta is only registered for post types that support notes.
	 */
	public function test_lock_meta_is_only_registered_for_note_capable_post_types(): void {
		register_post_type( 'wptests_no_notes', array( 'supports' => array( 'editor' ) ) );
		wp_register_note_lock_meta();

		$this->assertTrue(
			registered_meta_key_exists( 'post', '_wp_notes_locked', 'post' ),
			'The meta should be registered for a post type that supports notes.'
		);
		$this->assertFalse(
			registered_meta_key_exists( 'post', '_wp_notes_locked', 'wptests_no_notes' ),
			'The meta should not be registered for a post type without notes support.'
		);

		unregister_post_type( 'wptests_no_notes' );
	}

	/**
	 * The permission checks leave targets they cannot resolve to the controller.
	 */
	public function test_lock_leaves_unresolvable_targets_alone(): void {
		add_filter( 'note_action_is_locked', '__return_true' );
		wp_set_current_user( self::$admin_id );

		$this->assertErrorResponse(
			'rest_comment_invalid_id',
			$this->delete_note( 999999 ),
			null,
			'A missing comment should have been left to the controller.'
		);

		$orphan   = $this->seed_note( array( 'comment_post_ID' => 999999 ) );
		$response = $this->delete_note( $orphan );
		$this->assertNotSame( 500, $response->get_status(), 'An orphaned note should not have been fatal.' );
		$this->assertNotSame(
			'rest_notes_locked',
			is_wp_error( $response->as_error() ) ? $response->as_error()->get_error_code() : '',
			'A note whose post is gone should have been left to the controller.'
		);
	}

	/**
	 * The editor settings advertise the locked actions for both lock states.
	 *
	 * @covers ::get_block_editor_settings
	 */
	public function test_editor_settings_expose_locked_actions(): void {
		$context = new WP_Block_Editor_Context( array( 'post' => self::$post ) );

		$settings = get_block_editor_settings( array(), $context );
		$this->assertSame(
			array(
				'unlocked'   => array(),
				'locked'     => array( 'create', 'reply', 'edit', 'resolve', 'delete', 'react' ),
				'postLocked' => false,
			),
			$settings['lockedNoteActions'],
			'Nothing should be locked until the post is locked.'
		);

		add_filter(
			'note_action_is_locked',
			static function ( $locked, $action ) {
				if ( 'delete' === $action ) {
					return true;
				}
				return 'react' === $action ? false : $locked;
			},
			10,
			2
		);

		$settings = get_block_editor_settings( array(), $context );
		$this->assertSame(
			array(
				'unlocked'   => array( 'delete' ),
				'locked'     => array( 'create', 'reply', 'edit', 'resolve', 'delete' ),
				'postLocked' => false,
			),
			$settings['lockedNoteActions'],
			'The filter should shape both lock states.'
		);

		$this->lock_post();
		$settings = get_block_editor_settings( array(), $context );
		$this->assertSame(
			array(
				'unlocked'   => array( 'delete' ),
				'locked'     => array( 'create', 'reply', 'edit', 'resolve', 'delete' ),
				'postLocked' => true,
			),
			$settings['lockedNoteActions'],
			'The current lock state should be exposed for post types whose REST response omits meta.'
		);
	}

	/**
	 * A status change cannot carry other field changes past the edit lock.
	 */
	public function test_status_change_does_not_bypass_edit_lock(): void {
		$note_id = $this->seed_note();

		add_filter(
			'note_action_is_locked',
			static function ( $locked, $action ) {
				return 'edit' === $action ? true : $locked;
			},
			10,
			2
		);

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->update_note(
				$note_id,
				array(
					'status'      => 'approved',
					'author_name' => 'Changed',
				)
			),
			403,
			'An attribution change alongside resolving should be locked.'
		);

		$resolved = $this->update_note( $note_id, array( 'status' => 'approved' ) );
		$this->assertSame( 200, $resolved->get_status(), 'Resolving alone should be allowed.' );
	}

	/**
	 * A resolution marker cannot be used to get around the create or reply lock.
	 */
	public function test_resolution_marker_does_not_bypass_create_or_reply_locks(): void {
		$note_id = $this->seed_note();

		add_filter(
			'note_action_is_locked',
			static function ( $locked, $action ) {
				return in_array( $action, array( 'create', 'reply' ), true ) ? true : $locked;
			},
			10,
			2
		);

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->create_note(
				array(
					'content' => 'A new thread.',
					'meta'    => array( '_wp_note_status' => 'resolved' ),
				)
			),
			403,
			'A top-level marker should count as creating a note.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->create_note(
				array(
					'parent'  => $note_id,
					'content' => 'Reopening with a reply.',
					'meta'    => array( '_wp_note_status' => 'reopen' ),
				)
			),
			403,
			'A marker with text should count as a reply.'
		);

		$marker = $this->create_note(
			array(
				'parent'  => $note_id,
				'content' => '',
				'status'  => 'approved',
				'meta'    => array( '_wp_note_status' => 'resolved' ),
			)
		);
		$this->assertSame( 201, $marker->get_status(), 'An empty marker should only count as resolving.' );
	}

	/**
	 * Trashing a note through a status change counts as deleting it, and so
	 * does restoring it.
	 */
	public function test_trash_and_restore_status_changes_count_as_delete(): void {
		$note_id    = $this->seed_note();
		$trashed_id = $this->seed_note( array( 'comment_approved' => 'trash' ) );

		add_filter( 'note_action_is_locked', array( $this, 'lock_deletion_only' ), 10, 2 );

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->update_note( $note_id, array( 'status' => 'trash' ) ),
			403,
			'Trashing through the status should be locked.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->update_note( $trashed_id, array( 'status' => 'hold' ) ),
			403,
			'Restoring a trashed note should be locked.'
		);

		$resolved = $this->update_note( $note_id, array( 'status' => 'approved' ) );
		$this->assertSame( 200, $resolved->get_status(), 'Resolving should be allowed.' );
	}

	/**
	 * Moving a note onto a locked post is refused, even when its own post is unlocked.
	 */
	public function test_moving_a_note_onto_a_locked_post_is_locked(): void {
		$note_id = $this->seed_note();
		$target  = self::factory()->post->create(
			array(
				'post_author' => self::$editor_id,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $target, '_wp_notes_locked', true );

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->update_note( $note_id, array( 'post' => $target ) ),
			403,
			'Moving a note onto a locked post should be locked.'
		);
	}

	/**
	 * Moving a reply onto another post as a new thread is checked as creating one.
	 */
	public function test_moving_a_reply_out_as_a_thread_checks_the_create_lock(): void {
		$note_id  = $this->seed_note();
		$reply_id = $this->seed_note( array( 'comment_parent' => $note_id ) );
		$target   = self::factory()->post->create(
			array(
				'post_author' => self::$editor_id,
				'post_status' => 'publish',
			)
		);
		$this->assertIsInt( $target, 'The target post should have been created.' );

		add_filter(
			'note_action_is_locked',
			static function ( $locked, $action, WP_Post $post ) use ( $target ) {
				return 'create' === $action && $target === $post->ID ? true : $locked;
			},
			10,
			3
		);

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->update_note(
				$reply_id,
				array(
					'post'   => $target,
					'parent' => 0,
				)
			),
			403,
			'Moving a reply out as a new thread should be locked.'
		);
	}

	/**
	 * A lock covers adding and removing reactions.
	 */
	public function test_locked_post_rejects_reactions(): void {
		$note_id     = $this->seed_note();
		$reaction_id = $this->seed_note(
			array(
				'comment_type'     => 'reaction',
				'comment_parent'   => $note_id,
				'comment_content'  => '1f44d',
				'comment_approved' => '1',
			)
		);

		$this->lock_post();

		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->create_note(
				array(
					'type'    => 'reaction',
					'parent'  => $note_id,
					'content' => '1f389',
				)
			),
			403,
			'Adding a reaction should be locked.'
		);
		$this->assertErrorResponse(
			'rest_notes_locked',
			$this->delete_note( $reaction_id ),
			403,
			'Removing a reaction should be locked.'
		);
	}

	/**
	 * Writing the lock meta checks the post type's own capability.
	 */
	public function test_lock_meta_write_uses_the_post_type_capabilities(): void {
		register_post_type(
			'wptests_product',
			array(
				'show_in_rest'    => true,
				'supports'        => array( 'editor' => array( 'notes' => true ) ),
				'capability_type' => 'product',
				'map_meta_cap'    => true,
			)
		);
		wp_register_note_lock_meta();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		/** This action is documented in wp-includes/rest-api.php */
		do_action( 'rest_api_init', $wp_rest_server );

		$product_id = self::factory()->post->create(
			array(
				'post_type'   => 'wptests_product',
				'post_status' => 'publish',
				'post_author' => self::$author_id,
			)
		);
		$lock       = static function () use ( $product_id ): WP_REST_Response {
			$request = new WP_REST_Request( 'POST', '/wp/v2/wptests_product/' . $product_id );
			$request->set_param( 'meta', array( '_wp_notes_locked' => true ) );
			return rest_get_server()->dispatch( $request );
		};

		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );
		wp_get_current_user()->add_cap( 'edit_products' );
		wp_get_current_user()->add_cap( 'edit_published_products' );

		$this->assertSame(
			403,
			$lock()->get_status(),
			'edit_others_posts alone should not be enough to lock a product.'
		);

		wp_get_current_user()->add_cap( 'edit_others_products' );
		$this->assertSame( 200, $lock()->get_status(), 'edit_others_products should allow the lock.' );

		unregister_post_type( 'wptests_product' );
	}

	/**
	 * A post type registered after `init` still gets the lock meta.
	 */
	public function test_lock_meta_is_registered_for_late_post_types(): void {
		register_post_type(
			'wptests_late',
			array( 'supports' => array( 'editor' => array( 'notes' => true ) ) )
		);

		/** This action is documented in wp-includes/rest-api.php */
		do_action( 'rest_api_init', rest_get_server() );

		$this->assertTrue(
			registered_meta_key_exists( 'post', '_wp_notes_locked', 'wptests_late' ),
			'The meta should be registered on a post type added late.'
		);

		unregister_post_type( 'wptests_late' );
	}
}
