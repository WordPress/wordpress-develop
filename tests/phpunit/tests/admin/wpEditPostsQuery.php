<?php

/**
 * Tests for wp_edit_posts_query().
 *
 * @group admin
 * @group post
 *
 * @covers ::wp_edit_posts_query
 */
class Tests_Admin_WpEditPostsQuery extends WP_UnitTestCase {

	/**
	 * Author user ID (has edit_posts, lacks edit_others_posts).
	 *
	 * @var int
	 */
	private static $author_id;

	/**
	 * Other author user ID.
	 *
	 * @var int
	 */
	private static $other_author_id;

	/**
	 * Editor user ID (has edit_others_posts).
	 *
	 * @var int
	 */
	private static $editor_id;

	/**
	 * Current user's published post ID.
	 *
	 * @var int
	 */
	private static $own_publish_id;

	/**
	 * Current user's draft post ID.
	 *
	 * @var int
	 */
	private static $own_draft_id;

	/**
	 * Other user's published post ID.
	 *
	 * @var int
	 */
	private static $other_publish_id;

	/**
	 * Other user's draft post ID.
	 *
	 * @var int
	 */
	private static $other_draft_id;

	/**
	 * Other user's pending post ID.
	 *
	 * @var int
	 */
	private static $other_pending_id;

	/**
	 * Other user's scheduled (future) post ID.
	 *
	 * @var int
	 */
	private static $other_future_id;

	/**
	 * Set up shared fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$author_id       = $factory->user->create( array( 'role' => 'author' ) );
		self::$other_author_id = $factory->user->create( array( 'role' => 'author' ) );
		self::$editor_id       = $factory->user->create( array( 'role' => 'editor' ) );

		self::$own_publish_id   = $factory->post->create(
			array(
				'post_author' => self::$author_id,
				'post_status' => 'publish',
				'post_title'  => 'Own Published Post',
			)
		);
		self::$own_draft_id     = $factory->post->create(
			array(
				'post_author' => self::$author_id,
				'post_status' => 'draft',
				'post_title'  => 'Own Draft Post',
			)
		);
		self::$other_publish_id = $factory->post->create(
			array(
				'post_author' => self::$other_author_id,
				'post_status' => 'publish',
				'post_title'  => 'Other Published Post',
			)
		);
		self::$other_draft_id   = $factory->post->create(
			array(
				'post_author' => self::$other_author_id,
				'post_status' => 'draft',
				'post_title'  => 'Other Draft Post',
			)
		);
		self::$other_pending_id = $factory->post->create(
			array(
				'post_author' => self::$other_author_id,
				'post_status' => 'pending',
				'post_title'  => 'Other Pending Post',
			)
		);
		self::$other_future_id  = $factory->post->create(
			array(
				'post_author' => self::$other_author_id,
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', strtotime( '+2 days' ) ),
				'post_title'  => 'Other Future Post',
			)
		);
	}

	/**
	 * Set up admin screen context for each test.
	 */
	public function set_up() {
		parent::set_up();
		set_current_screen( 'edit-post' );
	}

	/**
	 * Restore screen context after each test.
	 */
	public function tear_down() {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * @ticket 67065
	 */
	public function test_author_all_view_hides_others_non_public_posts() {
		wp_set_current_user( self::$author_id );

		wp_edit_posts_query( array( 'post_type' => 'post' ) );

		global $wp_query;
		$found_ids = wp_list_pluck( $wp_query->posts, 'ID' );

		$this->assertSameSets(
			array( self::$own_publish_id, self::$own_draft_id, self::$other_publish_id ),
			$found_ids,
			'Author should see their own posts and others published posts, but not others drafts, pending, or scheduled posts.'
		);
	}

	/**
	 * @ticket 67065
	 */
	public function test_author_draft_view_shows_only_own_drafts() {
		wp_set_current_user( self::$author_id );

		wp_edit_posts_query(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
			)
		);

		global $wp_query;
		$found_ids = wp_list_pluck( $wp_query->posts, 'ID' );

		$this->assertSame(
			array( self::$own_draft_id ),
			$found_ids,
			'Author draft view should only return their own draft posts.'
		);
	}

	/**
	 * @ticket 67065
	 */
	public function test_editor_still_sees_all_authors_non_public_posts() {
		wp_set_current_user( self::$editor_id );

		wp_edit_posts_query( array( 'post_type' => 'post' ) );

		global $wp_query;
		$found_ids = wp_list_pluck( $wp_query->posts, 'ID' );

		$this->assertSameSets(
			array(
				self::$own_publish_id,
				self::$own_draft_id,
				self::$other_publish_id,
				self::$other_draft_id,
				self::$other_pending_id,
				self::$other_future_id,
			),
			$found_ids,
			'Editor with edit_others_posts should still see all posts regardless of author.'
		);
	}
}
