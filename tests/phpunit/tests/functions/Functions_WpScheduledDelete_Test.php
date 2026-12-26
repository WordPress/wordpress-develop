<?php

/**
 * Tests for the wp_scheduled_delete() function.
 *
 * @group functions
 *
 * @covers ::wp_scheduled_delete
 */
class Functions_WpScheduledDelete_Test extends WP_UnitTestCase {

	protected static $comment_id;
	protected static $page_id;

	public function tear_down() {
		// Remove comment.
		if ( self::$comment_id ) {
			wp_delete_comment( self::$comment_id );
		}

		// Remove page.
		if ( self::$page_id ) {
			wp_delete_post( self::$page_id );
		}

		parent::tear_down();
	}

	/**
	 * Tests that old trashed posts/pages are deleted.
	 *
	 * @ticket 59938
	 */
	public function test_wp_scheduled_delete() {
		self::$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'trash',
			)
		);
		add_post_meta( self::$page_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS + 1 ) );
		add_post_meta( self::$page_id, '_wp_trash_meta_status', 'published' );

		$this->assertInstanceOf( 'WP_Post', get_post( self::$page_id ) );

		wp_scheduled_delete();

		$this->assertNull( get_post( self::$page_id ) );
	}

	/**
	 * Tests that old trashed posts/pages are not deleted if status is not 'trash'.
	 *
	 * Ensures that the trash meta status is removed.
	 *
	 * @ticket 59938
	 */
	public function test_wp_scheduled_delete_status_not_trash() {
		self::$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'published',
			)
		);
		add_post_meta( self::$page_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS + 1 ) );
		add_post_meta( self::$page_id, '_wp_trash_meta_status', 'published' );

		$this->assertInstanceOf( 'WP_Post', get_post( self::$page_id ) );

		wp_scheduled_delete();

		$this->assertInstanceOf( 'WP_Post', get_post( self::$page_id ) );
		$this->assertSame( '', get_post_meta( self::$page_id, '_wp_trash_meta_time', true ) );
		$this->assertSame( '', get_post_meta( self::$page_id, '_wp_trash_meta_status', true ) );
	}


	/**
	 * Tests that old trashed posts/pages are not deleted if not old enough.
	 *
	 * @ticket 59938
	 */
	public function test_wp_scheduled_delete_page_not_old_enough() {
		self::$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'trash',
			)
		);
		add_post_meta( self::$page_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS - 1 ) );
		add_post_meta( self::$page_id, '_wp_trash_meta_status', 'published' );

		$this->assertInstanceOf( 'WP_Post', get_post( self::$page_id ) );

		wp_scheduled_delete();

		$this->assertInstanceOf( 'WP_Post', get_post( self::$page_id ) );
		$this->assertIsNumeric( get_post_meta( self::$page_id, '_wp_trash_meta_time', true ) );
		$this->assertSame( 'published', get_post_meta( self::$page_id, '_wp_trash_meta_status', true ) );
	}

	/**
	 * Tests that a post trashed again after it left the Trash through an update
	 * is not deleted because of its earlier trash time.
	 *
	 * @ticket 66809
	 */
	public function test_wp_scheduled_delete_post_trashed_again_after_update() {
		$post_id = self::factory()->post->create();
		wp_trash_post( $post_id );
		update_post_meta( $post_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS + 1 ) );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);
		wp_trash_post( $post_id );

		wp_scheduled_delete();

		$this->assertSame( 'trash', get_post_status( $post_id ), 'The post should stay in the Trash.' );
	}

	/**
	 * Tests that the comments of an old trashed post that is no longer in the Trash are restored.
	 *
	 * @ticket 66809
	 */
	public function test_wp_scheduled_delete_status_not_trash_restores_comments() {
		$post_id    = self::factory()->post->create();
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		wp_trash_post( $post_id );
		update_post_meta( $post_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS + 1 ) );
		wp_publish_post( $post_id );

		wp_scheduled_delete();

		$this->assertSame( '1', get_comment( $comment_id )->comment_approved, 'The comment should be approved again.' );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_wp_trash_meta_comments_status' ), 'The _wp_trash_meta_comments_status meta should be deleted.' );
	}

	/**
	 * Tests that the comment count of a post includes the comments that are restored.
	 *
	 * @ticket 66809
	 */
	public function test_wp_scheduled_delete_updates_the_comment_count_after_restoring_comments() {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create_many( 2, array( 'comment_post_ID' => $post_id ) );
		wp_trash_post( $post_id );
		update_post_meta( $post_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS + 1 ) );
		wp_publish_post( $post_id );

		// A new comment updates the count while the other comments are still in the Trash.
		self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		$this->assertSame( '1', get_comments_number( $post_id ), 'Only the new comment should be counted before the others are restored.' );

		wp_scheduled_delete();

		$this->assertSame( '3', get_comments_number( $post_id ), 'The restored comments should be counted.' );
	}

	/**
	 * Tests that old trashed comments are deleted.
	 *
	 * @ticket 59938
	 */
	public function test_wp_scheduled_delete_comment() {
		self::$comment_id = self::factory()->comment->create(
			array(
				'comment_approved' => 'trash',
			)
		);
		add_comment_meta( self::$comment_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS + 1 ) );
		add_post_meta( self::$comment_id, '_wp_trash_meta_status', 'published' );

		$this->assertInstanceOf( 'WP_Comment', get_comment( self::$comment_id ) );

		wp_scheduled_delete();

		$this->assertNull( get_comment( self::$comment_id ) );
	}

	/**
	 * Tests that old trashed comments are not deleted if status is not 'trash'.
	 *
	 * Ensures that the trash meta status is removed.
	 *
	 * @ticket 59938
	 */
	public function test_wp_scheduled_delete_comment_status_not_trash() {
		self::$comment_id = self::factory()->comment->create(
			array(
				'comment_approved' => '1',
			)
		);
		add_comment_meta( self::$comment_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS + 1 ) );
		add_comment_meta( self::$comment_id, '_wp_trash_meta_status', 'published' );

		$this->assertInstanceOf( 'WP_Comment', get_comment( self::$comment_id ) );

		wp_scheduled_delete();

		$this->assertInstanceOf( 'WP_Comment', get_comment( self::$comment_id ) );
		$this->assertSame( '', get_comment_meta( self::$comment_id, '_wp_trash_meta_time', true ) );
		$this->assertSame( '', get_comment_meta( self::$comment_id, '_wp_trash_meta_status', true ) );
	}


	/**
	 * Tests that old trashed comments are not deleted if not old enough.
	 *
	 * @ticket 59938
	 */
	public function test_wp_scheduled_delete_comment_not_old_enough() {
		self::$comment_id = self::factory()->comment->create(
			array(
				'comment_approved' => 'trash',
			)
		);
		add_comment_meta( self::$comment_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS - 1 ) );
		add_comment_meta( self::$comment_id, '_wp_trash_meta_status', 'published' );

		$this->assertInstanceOf( 'WP_Comment', get_comment( self::$comment_id ) );

		wp_scheduled_delete();

		$this->assertInstanceOf( 'WP_Comment', get_comment( self::$comment_id ) );
		$this->assertIsNumeric( get_comment_meta( self::$comment_id, '_wp_trash_meta_time', true ) );
		$this->assertSame( 'published', get_comment_meta( self::$comment_id, '_wp_trash_meta_status', true ) );
	}

	/**
	 * Tests that old trashed comments of default-excluded types are deleted.
	 *
	 * @ticket 65537
	 */
	public function test_wp_scheduled_delete_excluded_comment_type(): void {
		self::$comment_id = self::factory()->comment->create(
			array(
				'comment_approved' => 'trash',
				'comment_type'     => 'note',
			)
		);
		add_comment_meta( self::$comment_id, '_wp_trash_meta_time', time() - ( DAY_IN_SECONDS * EMPTY_TRASH_DAYS + 1 ) );
		add_comment_meta( self::$comment_id, '_wp_trash_meta_status', '1' );

		wp_scheduled_delete();

		$this->assertNull( get_comment( self::$comment_id ) );
	}
}
