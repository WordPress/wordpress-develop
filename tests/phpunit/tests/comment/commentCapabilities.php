<?php

/**
 * Tests for capability enforcement of registered comment types via map_meta_cap().
 *
 * @group comment
 * @group capabilities
 *
 * @covers ::map_meta_cap
 */
class Tests_Comment_CommentCapabilities extends WP_UnitTestCase {

	/**
	 * Post the comments are attached to.
	 *
	 * @var int
	 */
	protected static int $post_id;

	/**
	 * Administrator user ID (has moderate_comments and can edit the post).
	 *
	 * @var int
	 */
	protected static int $admin_id;

	/**
	 * Subscriber user ID (no comment capabilities).
	 *
	 * @var int
	 */
	protected static int $subscriber_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$admin_id      = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$subscriber_id = $factory->user->create( array( 'role' => 'subscriber' ) );
		self::$post_id       = $factory->post->create( array( 'post_author' => self::$admin_id ) );
	}

	public function set_up(): void {
		parent::set_up();

		// A comment type with an independent capability model.
		register_comment_type( 'review', array( 'capability_type' => 'review' ) );
	}

	/**
	 * Creates a comment of the given type, optionally attributed to a user.
	 *
	 * @param string $comment_type Comment type slug.
	 * @param int    $user_id      Authoring user ID. Default 0 (anonymous).
	 * @return int The new comment ID.
	 */
	private function make_comment( string $comment_type = 'comment', int $user_id = 0 ): int {
		return self::factory()->comment->create(
			array(
				'comment_post_ID' => self::$post_id,
				'comment_type'    => $comment_type,
				'user_id'         => $user_id,
			)
		);
	}

	/**
	 * Gets a registered comment type object, failing the test if it is missing.
	 *
	 * @param string $comment_type Comment type key.
	 * @return WP_Comment_Type The registered comment type object.
	 */
	private function get_registered_comment_type( string $comment_type ): WP_Comment_Type {
		$comment_type_object = get_comment_type_object( $comment_type );
		$this->assertInstanceOf( WP_Comment_Type::class, $comment_type_object, "The {$comment_type} comment type should be registered." );
		return $comment_type_object;
	}

	/*
	 * Default capability model: behavior must match historical core exactly.
	 */

	/**
	 * @ticket 35214
	 */
	public function test_default_edit_comment_follows_parent_post(): void {
		$comment_id = $this->make_comment();

		$this->assertTrue( user_can( self::$admin_id, 'edit_comment', $comment_id ) );
		$this->assertFalse( user_can( self::$subscriber_id, 'edit_comment', $comment_id ) );
	}

	/**
	 * @ticket 35214
	 */
	public function test_orphaned_comment_edit_falls_back_to_edit_posts(): void {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => 0,
				'comment_type'    => 'comment',
			)
		);

		$this->assertTrue( user_can( self::$admin_id, 'edit_comment', $comment_id ) );
		$this->assertFalse( user_can( self::$subscriber_id, 'edit_comment', $comment_id ) );
	}

	/**
	 * @ticket 35214
	 */
	public function test_default_moderate_comment_requires_moderate_comments(): void {
		$comment_id = $this->make_comment();

		$this->assertTrue( user_can( self::$admin_id, 'moderate_comment', $comment_id ) );
		$this->assertFalse( user_can( self::$subscriber_id, 'moderate_comment', $comment_id ) );
	}

	/**
	 * @ticket 35214
	 */
	public function test_default_delete_comment_follows_parent_post(): void {
		$comment_id = $this->make_comment();

		$this->assertTrue( user_can( self::$admin_id, 'delete_comment', $comment_id ) );
		$this->assertFalse( user_can( self::$subscriber_id, 'delete_comment', $comment_id ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage map_meta_cap
	 */
	public function test_moderate_comment_without_comment_id_is_denied(): void {
		$this->assertFalse( user_can( self::$admin_id, 'moderate_comment' ) );
	}

	/*
	 * Independent capability model: gated by the type's own primitives, with no
	 * silent fallback to the default comment capabilities.
	 */

	/**
	 * @ticket 35214
	 */
	public function test_independent_type_moderation_requires_its_own_primitive(): void {
		$review_id  = $this->make_comment( 'review' );
		$comment_id = $this->make_comment( 'comment' );

		$moderator = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$moderator->add_cap( 'moderate_reviews' );

		// The review moderator can moderate reviews but not default comments.
		$this->assertTrue( user_can( $moderator->ID, 'moderate_comment', $review_id ) );
		$this->assertFalse( user_can( $moderator->ID, 'moderate_comment', $comment_id ) );

		// An administrator has moderate_comments but not moderate_reviews: the inverse.
		$this->assertTrue( user_can( self::$admin_id, 'moderate_comment', $comment_id ) );
		$this->assertFalse( user_can( self::$admin_id, 'moderate_comment', $review_id ) );
	}

	/**
	 * @ticket 35214
	 */
	public function test_independent_type_edit_distinguishes_own_and_others(): void {
		$author = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$author->add_cap( 'edit_reviews' );

		$own_review    = $this->make_comment( 'review', $author->ID );
		$others_review = $this->make_comment( 'review', self::$admin_id );

		// edit_reviews grants editing one's own review comments only.
		$this->assertTrue( user_can( $author->ID, 'edit_comment', $own_review ) );
		$this->assertFalse( user_can( $author->ID, 'edit_comment', $others_review ) );

		// edit_others_reviews grants editing any review comment.
		$editor = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$editor->add_cap( 'edit_others_reviews' );

		$this->assertTrue( user_can( $editor->ID, 'edit_comment', $others_review ) );
	}

	/**
	 * @ticket 35214
	 */
	public function test_independent_type_delete_distinguishes_own_and_others(): void {
		$author = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$author->add_cap( 'delete_reviews' );

		$own_review    = $this->make_comment( 'review', $author->ID );
		$others_review = $this->make_comment( 'review', self::$admin_id );

		// delete_reviews grants deleting one's own review comments only.
		$this->assertTrue( user_can( $author->ID, 'delete_comment', $own_review ) );
		$this->assertFalse( user_can( $author->ID, 'delete_comment', $others_review ) );
		$this->assertFalse( user_can( self::$subscriber_id, 'delete_comment', $own_review ) );

		// delete_others_reviews grants deleting any review comment.
		$deleter = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$deleter->add_cap( 'delete_others_reviews' );

		$this->assertTrue( user_can( $deleter->ID, 'delete_comment', $others_review ) );
	}

	/**
	 * An anonymous comment has no owner, so deleting it always takes the "others" primitive.
	 *
	 * @ticket 35214
	 */
	public function test_independent_type_anonymous_comment_delete_requires_others_primitive(): void {
		$anon_review = $this->make_comment( 'review' );

		$author = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$author->add_cap( 'delete_reviews' );

		$this->assertFalse( user_can( $author->ID, 'delete_comment', $anon_review ) );

		$author->add_cap( 'delete_others_reviews' );

		$this->assertTrue( user_can( $author->ID, 'delete_comment', $anon_review ) );
	}

	/**
	 * A comment stored with the legacy empty string type uses the default model
	 * for all three meta capabilities (the null type object fallback).
	 *
	 * @ticket 35214
	 */
	public function test_legacy_empty_type_uses_default_model_for_all_meta_caps(): void {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::$post_id,
				'comment_type'    => '',
			)
		);

		foreach ( array( 'edit_comment', 'delete_comment', 'moderate_comment' ) as $meta_cap ) {
			$this->assertTrue( user_can( self::$admin_id, $meta_cap, $comment_id ), "Admin should have {$meta_cap} on a legacy comment." );
			$this->assertFalse( user_can( self::$subscriber_id, $meta_cap, $comment_id ), "Subscriber should not have {$meta_cap} on a legacy comment." );
		}
	}

	/**
	 * The independent model never consults the parent post: an orphaned comment
	 * of an independent type is fully controlled by the type's primitives.
	 *
	 * @ticket 35214
	 */
	public function test_independent_type_ignores_parent_post_entirely(): void {
		$orphan_review = self::factory()->comment->create(
			array(
				'comment_post_ID' => 0,
				'comment_type'    => 'review',
			)
		);

		$power_user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$power_user->add_cap( 'edit_others_reviews' );
		$power_user->add_cap( 'delete_others_reviews' );
		$power_user->add_cap( 'moderate_reviews' );

		$this->assertTrue( user_can( $power_user->ID, 'edit_comment', $orphan_review ) );
		$this->assertTrue( user_can( $power_user->ID, 'delete_comment', $orphan_review ) );
		$this->assertTrue( user_can( $power_user->ID, 'moderate_comment', $orphan_review ) );

		// The edit_posts fallback for orphaned default comments does not apply.
		$this->assertFalse( user_can( self::$admin_id, 'edit_comment', $orphan_review ) );
	}

	/**
	 * An invalid comment ID maps to do_not_allow for all three meta capabilities.
	 *
	 * @ticket 35214
	 */
	public function test_invalid_comment_id_is_denied_for_all_meta_caps(): void {
		$invalid_id = PHP_INT_MAX;

		foreach ( array( 'edit_comment', 'delete_comment', 'moderate_comment' ) as $meta_cap ) {
			$this->assertSame( array( 'do_not_allow' ), map_meta_cap( $meta_cap, self::$admin_id, $invalid_id ), "{$meta_cap} should map to do_not_allow." );
			$this->assertFalse( user_can( self::$admin_id, $meta_cap, $invalid_id ), "Admin should not have {$meta_cap} for an invalid comment." );
		}

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
			$this->assertFalse( user_can( self::$admin_id, 'edit_comment', $invalid_id ), 'do_not_allow should deny even super admins.' );
			revoke_super_admin( self::$admin_id );
		}
	}

	/**
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage map_meta_cap
	 */
	public function test_delete_comment_without_comment_id_is_denied(): void {
		$this->assertFalse( user_can( self::$admin_id, 'delete_comment' ) );
	}

	/**
	 * An anonymous comment (user_id 0) never matches the "own comment" branch
	 * of the independent model.
	 *
	 * @ticket 35214
	 */
	public function test_anonymous_independent_comment_never_matches_own(): void {
		$anon_review = $this->make_comment( 'review', 0 );

		$author = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$author->add_cap( 'edit_reviews' );

		$this->assertFalse( user_can( $author->ID, 'edit_comment', $anon_review ), 'edit_reviews alone should not grant editing an anonymous comment.' );

		$editor = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$editor->add_cap( 'edit_others_reviews' );

		$this->assertTrue( user_can( $editor->ID, 'edit_comment', $anon_review ), 'edit_others_reviews should grant editing an anonymous comment.' );
	}

	/**
	 * An array capability_type supplies the plural base enforced by map_meta_cap().
	 *
	 * @ticket 35214
	 */
	public function test_array_capability_type_is_enforced_end_to_end(): void {
		register_comment_type( 'story_note', array( 'capability_type' => array( 'story', 'stories' ) ) );

		$story_id = $this->make_comment( 'story_note', self::$admin_id );

		$editor = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$editor->add_cap( 'edit_others_stories' );

		$this->assertTrue( user_can( $editor->ID, 'edit_comment', $story_id ) );
		$this->assertFalse( user_can( self::$subscriber_id, 'edit_comment', $story_id ) );

		$moderator = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$moderator->add_cap( 'moderate_stories' );

		$this->assertTrue( user_can( $moderator->ID, 'moderate_comment', $story_id ) );
		$this->assertFalse( user_can( self::$admin_id, 'moderate_comment', $story_id ) );
	}

	/**
	 * Overriding a single meta capability flips only that action to the
	 * independent model; the other actions keep the default model.
	 *
	 * This also pins the documented footgun: with the default capability_type,
	 * the flipped action is gated by generated primitives no default role has.
	 *
	 * @ticket 35214
	 */
	public function test_single_capability_override_flips_only_that_action(): void {
		register_comment_type(
			'annotation',
			array(
				'capabilities' => array( 'edit_comment' => 'edit_annotation' ),
			)
		);

		$annotation_id = $this->make_comment( 'annotation' );

		// Editing is now independent, gated by 'edit_others_comments' - which even admins lack.
		$this->assertFalse( user_can( self::$admin_id, 'edit_comment', $annotation_id ) );

		// Deletion and moderation stay on the default model.
		$this->assertTrue( user_can( self::$admin_id, 'delete_comment', $annotation_id ) );
		$this->assertTrue( user_can( self::$admin_id, 'moderate_comment', $annotation_id ) );
	}

	/**
	 * Unregistering a type reverts its stored comments to the default model
	 * (the plugin-deactivation scenario).
	 *
	 * @ticket 35214
	 */
	public function test_unregistered_type_falls_back_to_default_model(): void {
		$review_id = $this->make_comment( 'review' );

		$moderator = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$moderator->add_cap( 'moderate_reviews' );

		$this->assertTrue( user_can( $moderator->ID, 'moderate_comment', $review_id ) );
		$this->assertFalse( user_can( self::$admin_id, 'moderate_comment', $review_id ) );

		unregister_comment_type( 'review' );

		$this->assertFalse( user_can( $moderator->ID, 'moderate_comment', $review_id ) );
		$this->assertTrue( user_can( self::$admin_id, 'moderate_comment', $review_id ) );
		$this->assertTrue( user_can( self::$admin_id, 'edit_comment', $review_id ) );
	}

	/**
	 * The default model still consults a trashed parent post normally.
	 *
	 * @ticket 35214
	 */
	public function test_default_model_still_consults_trashed_parent_post(): void {
		$post_id    = self::factory()->post->create( array( 'post_author' => self::$admin_id ) );
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'comment',
			)
		);

		wp_trash_post( $post_id );

		$this->assertTrue( user_can( self::$admin_id, 'edit_comment', $comment_id ) );
		$this->assertFalse( user_can( self::$subscriber_id, 'edit_comment', $comment_id ) );
	}

	/*
	 * Custom meta capability names: current_user_can( 'edit_review', $comment_id )
	 * translates to the generic meta capability, mirroring post type meta caps.
	 */

	/**
	 * @ticket 35214
	 */
	public function test_custom_meta_cap_name_translates_via_map_meta_cap(): void {
		$review_id = $this->make_comment( 'review' );

		$moderator = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$moderator->add_cap( 'moderate_reviews' );

		$this->assertTrue( user_can( $moderator->ID, 'moderate_review', $review_id ) );
		$this->assertFalse( user_can( self::$subscriber_id, 'moderate_review', $review_id ) );

		$this->assertSame(
			map_meta_cap( 'moderate_comment', $moderator->ID, $review_id ),
			map_meta_cap( 'moderate_review', $moderator->ID, $review_id ),
			'The custom name should map exactly like the generic name.'
		);
	}

	/**
	 * @ticket 35214
	 */
	public function test_custom_edit_meta_cap_name_respects_own_others_split(): void {
		$author = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$author->add_cap( 'edit_reviews' );

		$own_review    = $this->make_comment( 'review', $author->ID );
		$others_review = $this->make_comment( 'review', self::$admin_id );

		$this->assertTrue( user_can( $author->ID, 'edit_review', $own_review ) );
		$this->assertFalse( user_can( $author->ID, 'edit_review', $others_review ) );
	}

	/**
	 * Unregistering a type removes its custom meta capability translations.
	 *
	 * @ticket 35214
	 */
	public function test_unregistering_type_removes_custom_meta_cap_translation(): void {
		$review_id = $this->make_comment( 'review' );

		$moderator = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$moderator->add_cap( 'moderate_reviews' );

		$this->assertTrue( user_can( $moderator->ID, 'moderate_review', $review_id ) );

		unregister_comment_type( 'review' );

		$this->assertFalse( user_can( $moderator->ID, 'moderate_review', $review_id ), 'The translation should be removed with the type.' );
	}

	/**
	 * A comment type cannot claim a meta capability name already registered
	 * for a post type; the post type translation is preserved.
	 *
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_comment_type_cannot_claim_post_type_meta_cap_names(): void {
		global $post_type_meta_caps, $comment_type_meta_caps;

		register_post_type(
			'book',
			array(
				'capability_type' => 'book',
				'map_meta_cap'    => true,
			)
		);
		register_comment_type( 'book_note', array( 'capability_type' => 'book' ) );

		$this->assertSame( 'edit_post', ( (array) $post_type_meta_caps )['edit_book'] ?? null, 'The post type translation should be preserved.' );
		$this->assertArrayNotHasKey( 'edit_book', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'delete_book', (array) $comment_type_meta_caps );

		// The colliding base falls back to 'comment', so no 'book' name is generated.
		$this->assertArrayNotHasKey( 'moderate_book', (array) $comment_type_meta_caps );
		$this->assertSame( 'edit_comment', $this->get_registered_comment_type( 'book_note' )->cap->edit_comment );
	}

	/**
	 * A non-string capability name is ignored rather than stored as a translation.
	 *
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage register_comment_type
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_non_string_meta_cap_name_is_not_stored(): void {
		global $comment_type_meta_caps;

		$before = (array) $comment_type_meta_caps;

		get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'comment',
				'capabilities'    => array( 'edit_comment' => array( 'edit_odd' ) ),
			)
		);

		$this->assertSame( $before, (array) $comment_type_meta_caps );
	}

	/**
	 * Overriding only an action's plural primitives moves that action to the
	 * independent model, rather than silently keeping the parent post check.
	 *
	 * @ticket 35214
	 */
	public function test_primitive_only_override_switches_action_to_independent_model(): void {
		register_comment_type(
			'rating',
			array(
				'capabilities' => array(
					'edit_comments'        => 'edit_ratings',
					'edit_others_comments' => 'edit_others_ratings',
				),
			)
		);

		$rating_id = $this->make_comment( 'rating' );

		// The admin authored the parent post but holds no rating capability.
		$this->assertFalse( user_can( self::$admin_id, 'edit_comment', $rating_id ) );

		$editor = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$editor->add_cap( 'edit_others_ratings' );

		$this->assertTrue( user_can( $editor->ID, 'edit_comment', $rating_id ) );

		// Deletion is not overridden, so it still follows the parent post.
		$this->assertTrue( user_can( self::$admin_id, 'delete_comment', $rating_id ) );
		$this->assertFalse( user_can( $editor->ID, 'delete_comment', $rating_id ) );
	}

	/**
	 * A non-string or empty primitive on a type object is denied rather than
	 * passed to WP_User::has_cap().
	 *
	 * @ticket 35214
	 */
	public function test_invalid_primitive_values_are_denied(): void {
		$review_id = $this->make_comment( 'review' );
		$cap       = $this->get_registered_comment_type( 'review' )->cap;

		$cap->moderate_comments      = array( 'moderate_reviews' );
		$cap->edit_others_comments   = '';
		$cap->delete_others_comments = null;

		$this->assertSame( array( 'do_not_allow' ), map_meta_cap( 'moderate_comment', self::$admin_id, $review_id ) );
		$this->assertSame( array( 'do_not_allow' ), map_meta_cap( 'edit_comment', self::$admin_id, $review_id ) );
		$this->assertSame( array( 'do_not_allow' ), map_meta_cap( 'delete_comment', self::$admin_id, $review_id ) );
		$this->assertFalse( user_can( self::$admin_id, 'moderate_comment', $review_id ) );
	}

	/**
	 * A stored type that differs from the registered key only in case resolves
	 * to the registered type, as the REST controller already assumes.
	 *
	 * @ticket 35214
	 */
	public function test_comment_type_lookup_is_case_insensitive(): void {
		/** @var wpdb $wpdb */
		global $wpdb;

		$review_id = $this->make_comment( 'review' );
		$wpdb->update( $wpdb->comments, array( 'comment_type' => 'Review' ), array( 'comment_ID' => $review_id ) );
		clean_comment_cache( $review_id );

		$moderator = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$moderator->add_cap( 'moderate_reviews' );

		$comment = get_comment( $review_id );
		$this->assertInstanceOf( WP_Comment::class, $comment );
		$this->assertSame( 'Review', $comment->comment_type );
		$this->assertTrue( user_can( $moderator->ID, 'moderate_comment', $review_id ) );
		$this->assertFalse( user_can( self::$admin_id, 'moderate_comment', $review_id ) );
		$this->assertFalse( user_can( self::$admin_id, 'edit_comment', $review_id ) );
	}

	/**
	 * Unregistering a type keeps a translation another type still uses.
	 *
	 * @ticket 35214
	 */
	public function test_unregistering_type_keeps_translation_shared_with_another_type(): void {
		register_comment_type( 'review_reply', array( 'capability_type' => 'review' ) );

		$review_id = $this->make_comment( 'review' );

		$moderator = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$moderator->add_cap( 'moderate_reviews' );

		unregister_comment_type( 'review_reply' );

		$this->assertTrue( user_can( $moderator->ID, 'moderate_review', $review_id ) );
	}

	/**
	 * Re-registering a type with a new base drops its old translations.
	 *
	 * @ticket 35214
	 */
	public function test_reregistering_type_drops_stale_translations(): void {
		global $comment_type_meta_caps;

		register_comment_type( 'review', array( 'capability_type' => 'critique' ) );

		$this->assertArrayHasKey( 'moderate_critique', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'moderate_review', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'edit_review', (array) $comment_type_meta_caps );
	}

	/**
	 * A meta capability named after a primitive is not stored as a translation,
	 * so bare checks of that primitive keep working.
	 *
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_meta_cap_named_after_primitive_is_not_stored(): void {
		global $comment_type_meta_caps;

		register_comment_type( 'flag', array( 'capabilities' => array( 'moderate_comment' => 'moderate_comments' ) ) );
		register_comment_type(
			'tip',
			array(
				'capability_type' => 'tip',
				'capabilities'    => array( 'edit_comment' => 'edit_tips' ),
			)
		);

		$this->assertArrayNotHasKey( 'moderate_comments', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'edit_tips', (array) $comment_type_meta_caps );
		$this->assertTrue( user_can( self::$admin_id, 'moderate_comments' ) );
	}

	/**
	 * A post type registered after a comment type takes over shared meta
	 * capability names, as it does when registered first, and gives them back
	 * when unregistered.
	 *
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage register_post_type
	 */
	public function test_post_type_registered_later_takes_over_shared_meta_cap_names(): void {
		global $comment_type_meta_caps;

		register_comment_type( 'book_note', array( 'capability_type' => 'book' ) );
		register_post_type(
			'book',
			array(
				'capability_type' => 'book',
				'map_meta_cap'    => true,
			)
		);

		$this->assertArrayNotHasKey( 'edit_book', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'delete_book', (array) $comment_type_meta_caps );
		$this->assertSame( 'moderate_comment', ( (array) $comment_type_meta_caps )['moderate_book'] ?? null );

		unregister_post_type( 'book' );

		$this->assertSame( 'edit_comment', ( (array) $comment_type_meta_caps )['edit_book'] ?? null );
	}

	/**
	 * A meta capability named after another comment type's primitive is not
	 * stored, whichever type is registered first.
	 *
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_meta_cap_named_after_another_comment_types_primitive_is_not_stored(): void {
		global $comment_type_meta_caps;

		// 'review' (registered in set_up()) owns the edit_reviews primitive.
		register_comment_type( 'tip', array( 'capabilities' => array( 'edit_comment' => 'edit_reviews' ) ) );

		// Claimed first, then registered as a primitive by a later type.
		register_comment_type( 'hint', array( 'capabilities' => array( 'delete_comment' => 'delete_quips' ) ) );
		register_comment_type( 'quip', array( 'capability_type' => 'quip' ) );

		$this->assertArrayNotHasKey( 'edit_reviews', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'delete_quips', (array) $comment_type_meta_caps );

		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'edit_reviews' );
		$this->assertTrue( user_can( $user, 'edit_reviews' ) );
	}

	/**
	 * A meta capability named after a post type primitive is not stored,
	 * whichever is registered first.
	 *
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_meta_cap_named_after_post_type_primitive_is_not_stored(): void {
		global $comment_type_meta_caps;

		register_comment_type( 'tip', array( 'capabilities' => array( 'edit_comment' => 'edit_posts' ) ) );

		register_comment_type( 'hint', array( 'capabilities' => array( 'moderate_comment' => 'publish_books' ) ) );
		register_post_type(
			'book',
			array(
				'capability_type' => 'book',
				'map_meta_cap'    => true,
			)
		);

		$this->assertArrayNotHasKey( 'edit_posts', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'publish_books', (array) $comment_type_meta_caps );
		$this->assertTrue( user_can( self::$admin_id, 'edit_posts' ) );
	}

	/**
	 * The singular capabilities of a post type without `map_meta_cap` are checked
	 * as primitives, so a comment type cannot claim them in either order.
	 *
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage register_comment_type
	 *
	 * @dataProvider data_registration_orders
	 *
	 * @param bool $post_type_first Whether the post type is registered first.
	 */
	public function test_comment_type_cannot_claim_singular_caps_of_unmapped_post_type( bool $post_type_first ): void {
		global $comment_type_meta_caps;

		$post_type_args = array( 'capability_type' => 'book' );

		if ( $post_type_first ) {
			register_post_type( 'book', $post_type_args );
		}

		register_comment_type(
			'book_note',
			array(
				'capability_type' => 'book',
				'capabilities'    => array( 'moderate_comment' => 'read_book' ),
			)
		);

		if ( ! $post_type_first ) {
			register_post_type( 'book', $post_type_args );
		}

		$this->assertArrayNotHasKey( 'edit_book', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'read_book', (array) $comment_type_meta_caps );
		$this->assertArrayNotHasKey( 'delete_book', (array) $comment_type_meta_caps );

		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'edit_book' );
		$this->assertTrue( user_can( $user, 'edit_book' ), 'The bare check should use the granted capability.' );

		// The post ID matches a comment the post author can edit.
		$comment_id = $this->make_comment();
		$this->assertTrue( user_can( self::$admin_id, 'edit_comment', $comment_id ) );
		$this->assertFalse( user_can( self::$admin_id, 'edit_book', $comment_id ), 'The check should not resolve against a comment.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{bool}>
	 */
	public function data_registration_orders(): array {
		return array(
			'post type first'    => array( true ),
			'comment type first' => array( false ),
		);
	}

	/**
	 * The shared helper applies map_meta_cap()'s rule: an action is the type's own
	 * when its meta capability or either plural primitive is renamed, and
	 * moderation when `moderate_comments` is renamed.
	 *
	 * @ticket 35214
	 *
	 * @covers ::_comment_type_uses_own_capabilities
	 *
	 * @dataProvider data_comment_type_uses_own_capabilities
	 *
	 * @param array<string, string> $capabilities Capability overrides.
	 * @param bool[]                $expected     Expected results for edit, delete and moderate.
	 */
	public function test_comment_type_uses_own_capabilities( array $capabilities, array $expected ): void {
		register_comment_type( 'rating', array( 'capabilities' => $capabilities ) );
		$comment_type = $this->get_registered_comment_type( 'rating' );

		foreach ( array( 'edit', 'delete', 'moderate' ) as $index => $action ) {
			$this->assertSame( $expected[ $index ], _comment_type_uses_own_capabilities( $comment_type, $action ), "Unexpected result for '$action'." );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{array<string, string>, array{bool, bool, bool}}>
	 */
	public function data_comment_type_uses_own_capabilities(): array {
		return array(
			'default model'              => array( array(), array( false, false, false ) ),
			'edit meta capability'       => array( array( 'edit_comment' => 'edit_rating' ), array( true, false, false ) ),
			'edit own primitive'         => array( array( 'edit_comments' => 'edit_ratings' ), array( true, false, false ) ),
			'edit others primitive'      => array( array( 'edit_others_comments' => 'edit_others_ratings' ), array( true, false, false ) ),
			'delete meta capability'     => array( array( 'delete_comment' => 'delete_rating' ), array( false, true, false ) ),
			'delete own primitive'       => array( array( 'delete_comments' => 'delete_ratings' ), array( false, true, false ) ),
			'delete others primitive'    => array( array( 'delete_others_comments' => 'delete_others_ratings' ), array( false, true, false ) ),
			'moderation primitive'       => array( array( 'moderate_comments' => 'moderate_ratings' ), array( false, false, true ) ),
			'moderation meta capability' => array( array( 'moderate_comment' => 'moderate_rating' ), array( false, false, false ) ),
		);
	}

	/**
	 * Unregistered types, unknown actions and a damaged `cap` object.
	 *
	 * @ticket 35214
	 *
	 * @covers ::_comment_type_uses_own_capabilities
	 */
	public function test_comment_type_uses_own_capabilities_edge_cases(): void {
		$this->assertFalse( _comment_type_uses_own_capabilities( null, 'edit' ), 'An unregistered type uses the default model.' );

		register_comment_type( 'rating' );
		$comment_type = $this->get_registered_comment_type( 'rating' );

		$this->assertFalse( _comment_type_uses_own_capabilities( $comment_type, 'publish' ), 'An unknown action is not overridden.' );

		// The `cap` object is public; a missing or invalid name fails closed.
		unset( $comment_type->cap->edit_comments );
		$comment_type->cap->delete_comments = array( 'delete_comments' );

		$this->assertTrue( _comment_type_uses_own_capabilities( $comment_type, 'edit' ) );
		$this->assertTrue( _comment_type_uses_own_capabilities( $comment_type, 'delete' ) );
	}

	/**
	 * A type can require edit access to the parent post on top of its own primitives.
	 *
	 * @ticket 66734
	 *
	 * @dataProvider data_own_capability_actions
	 *
	 * @param string $meta_cap  Meta capability to check.
	 * @param string $primitive Primitive that the type maps it to.
	 */
	public function test_requires_edit_post_adds_the_parent_post_check( string $meta_cap, string $primitive ): void {
		register_comment_type(
			'review',
			array(
				'capability_type'    => 'review',
				'requires_edit_post' => true,
			)
		);

		$review_id = $this->make_comment( 'review' );

		$type_only = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$type_only->add_cap( $primitive );

		$both = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$both->add_cap( $primitive );

		$post_only = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->assertFalse( user_can( $type_only->ID, $meta_cap, $review_id ), 'The primitive alone should not be enough.' );
		$this->assertFalse( user_can( $post_only, $meta_cap, $review_id ), 'Edit access to the post alone should not be enough.' );
		$this->assertTrue( user_can( $both->ID, $meta_cap, $review_id ), 'The primitive and edit access to the post should be enough.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function data_own_capability_actions(): array {
		return array(
			'edit'     => array( 'edit_comment', 'edit_others_reviews' ),
			'delete'   => array( 'delete_comment', 'delete_others_reviews' ),
			'moderate' => array( 'moderate_comment', 'moderate_reviews' ),
		);
	}

	/**
	 * Without a parent post, the check falls back to `edit_posts`, never to the global post.
	 *
	 * @ticket 66734
	 */
	public function test_requires_edit_post_falls_back_to_edit_posts_for_orphans(): void {
		register_comment_type(
			'review',
			array(
				'capability_type'    => 'review',
				'requires_edit_post' => true,
			)
		);

		$orphan_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => 0,
				'comment_type'    => 'review',
			)
		);

		$GLOBALS['post'] = get_post( self::$post_id );

		$this->assertSame(
			array( 'moderate_reviews', 'edit_posts' ),
			map_meta_cap( 'moderate_comment', self::$subscriber_id, $orphan_id )
		);
	}

	/**
	 * Actions left on the default model are not changed by the argument.
	 *
	 * @ticket 66734
	 */
	public function test_requires_edit_post_does_not_change_default_model_actions(): void {
		register_comment_type( 'annotation', array( 'requires_edit_post' => true ) );

		$annotation_id = $this->make_comment( 'annotation' );
		$comment_id    = $this->make_comment();

		foreach ( array( 'edit_comment', 'delete_comment', 'moderate_comment' ) as $meta_cap ) {
			$this->assertSame(
				map_meta_cap( $meta_cap, self::$subscriber_id, $comment_id ),
				map_meta_cap( $meta_cap, self::$subscriber_id, $annotation_id ),
				"The argument should not change {$meta_cap} on the default model."
			);
		}
	}

	/**
	 * Keeping the generic `moderate_comment` name does not return moderation to the default model.
	 *
	 * @ticket 66734
	 */
	public function test_generic_moderate_meta_cap_still_uses_the_type_primitive(): void {
		register_comment_type(
			'review',
			array(
				'capability_type' => 'review',
				'capabilities'    => array( 'moderate_comment' => 'moderate_comment' ),
			)
		);

		$review_id = $this->make_comment( 'review' );

		$this->assertSame( array( 'moderate_reviews' ), map_meta_cap( 'moderate_comment', self::$admin_id, $review_id ) );
	}

	/**
	 * A name another type uses for a different action is rejected, so it cannot authorize the wrong one.
	 *
	 * @ticket 66734
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_meta_cap_claimed_for_another_action_is_rejected(): void {
		register_comment_type( 'tip', array( 'capabilities' => array( 'delete_comment' => 'edit_review' ) ) );

		$review_id = $this->make_comment( 'review' );

		$deleter = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$deleter->add_cap( 'delete_reviews' );
		$deleter->add_cap( 'delete_others_reviews' );

		$this->assertFalse( user_can( $deleter->ID, 'edit_review', $review_id ), 'Delete access should not allow editing.' );
		$this->assertTrue( user_can( $deleter->ID, 'delete_review', $review_id ) );
		$this->assertSame( 'delete_comment', $this->get_registered_comment_type( 'tip' )->cap->delete_comment, 'The rejected name should not be advertised.' );

		// The first registration also wins when the translations are rebuilt.
		unregister_comment_type( 'tip' );
		$this->assertSame( array( 'edit_others_reviews' ), map_meta_cap( 'edit_review', $deleter->ID, $review_id ) );
	}

	/**
	 * One type cannot use the same name for two actions.
	 *
	 * @ticket 66734
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_meta_cap_shared_by_two_actions_of_a_type_is_rejected(): void {
		register_comment_type(
			'tip',
			array(
				'capability_type' => 'tip',
				'capabilities'    => array(
					'edit_comment'   => 'manage_tip',
					'delete_comment' => 'manage_tip',
				),
			)
		);

		$tip_id = $this->make_comment( 'tip' );
		$caps   = $this->get_registered_comment_type( 'tip' )->cap;

		$this->assertSame( 'manage_tip', $caps->edit_comment );
		$this->assertSame( 'delete_comment', $caps->delete_comment );
		$this->assertSame( array( 'edit_others_tips' ), map_meta_cap( 'manage_tip', self::$admin_id, $tip_id ) );
		$this->assertSame( array( 'delete_others_tips' ), map_meta_cap( 'delete_comment', self::$admin_id, $tip_id ), 'Deletion should stay on the primitives of the type.' );
	}

	/**
	 * The generic name of one action cannot be used for another.
	 *
	 * @ticket 66734
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_generic_meta_cap_cannot_be_used_for_another_action(): void {
		register_comment_type(
			'tip',
			array(
				'capability_type' => 'tip',
				'capabilities'    => array( 'edit_comment' => 'delete_comment' ),
			)
		);

		$tip_id = $this->make_comment( 'tip' );
		$caps   = $this->get_registered_comment_type( 'tip' )->cap;

		$this->assertSame( 'edit_tip', $caps->edit_comment );
		$this->assertSame( array( 'edit_others_tips' ), map_meta_cap( $caps->edit_comment, self::$admin_id, $tip_id ) );
	}

	/**
	 * A meta capability named after a primitive is not advertised, as it would skip the "others" check.
	 *
	 * @ticket 66734
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_meta_cap_named_after_primitive_is_not_advertised(): void {
		register_comment_type(
			'tip',
			array(
				'capability_type' => 'tip',
				'capabilities'    => array( 'edit_comment' => 'edit_tips' ),
			)
		);

		$tip_id = $this->make_comment( 'tip', self::$admin_id );
		$caps   = $this->get_registered_comment_type( 'tip' )->cap;

		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'edit_tips' );

		$this->assertSame( 'edit_comment', $caps->edit_comment );
		$this->assertFalse( user_can( $user->ID, $caps->edit_comment, $tip_id ), 'Editing the tip of another user should require edit_others_tips.' );
	}

	/**
	 * Registering a type again can move a name to another action without a notice.
	 *
	 * @ticket 66734
	 */
	public function test_reregistering_type_can_reuse_its_own_meta_cap_names_for_other_actions(): void {
		register_comment_type(
			'review',
			array(
				'capability_type' => 'review',
				'capabilities'    => array(
					'edit_comment'   => 'delete_review',
					'delete_comment' => 'edit_review',
				),
			)
		);

		$review_id = $this->make_comment( 'review' );

		$this->assertSame( array( 'delete_others_reviews' ), map_meta_cap( 'edit_review', self::$admin_id, $review_id ) );
		$this->assertSame( array( 'edit_others_reviews' ), map_meta_cap( 'delete_review', self::$admin_id, $review_id ) );
	}

	/**
	 * A comment type cannot change how the block capabilities are mapped.
	 *
	 * @ticket 66734
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_comment_type_cannot_claim_block_capabilities(): void {
		register_comment_type( 'tip', array( 'capabilities' => array( 'edit_comment' => 'edit_blocks' ) ) );

		$this->assertSame( array( 'edit_posts' ), map_meta_cap( 'edit_blocks', self::$admin_id ) );
	}
}
