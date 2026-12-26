<?php

/**
 * @group post
 *
 * @covers ::wp_trash_post
 */
class Tests_Post_WpTrashPost extends WP_UnitTestCase {
	/**
	 * @var WP_Post
	 */
	protected $post;

	public function set_up() {
		parent::set_up();

		$this->post = $this->factory()->post->create_and_get(
			array(
				'post_status' => 'draft',
			)
		);
	}

	/**
	 * Tests that wp_trash_post() returns a WP_Post object
	 * and sets the correct post meta to trash a post.
	 *
	 * @ticket 58392
	 *
	 * @covers ::wp_trash_post
	 */
	public function test_trash_post() {
		$result = wp_trash_post( $this->post->ID );

		$this->assertInstanceOf( 'WP_Post', $result, 'wp_trash_post returned value should be an instance of WP_Post.' );

		$trashed = get_posts(
			array(
				'post_status' => 'trash',
				'fields'      => 'ids',
			)
		);

		$this->assertContains( $this->post->ID, $trashed, 'The post should be trashed.' );

		$trashed_post_metas = get_post_meta( $this->post->ID );

		$this->assertArrayHasKey( '_wp_trash_meta_status', $trashed_post_metas, 'Trashed post should have _wp_trash_meta_status meta set.' );
		$this->assertCount( 1, $trashed_post_metas['_wp_trash_meta_status'], 'Trashed post should have only one _wp_trash_meta_status meta set.' );
		$this->assertSame( $this->post->post_status, reset( $trashed_post_metas['_wp_trash_meta_status'] ), 'Trashed post should have _wp_trash_meta_status meta set to previous post status.' );
		$this->assertArrayHasKey( '_wp_trash_meta_time', $trashed_post_metas, 'Trashed post should have _wp_trash_meta_time meta set.' );
		$this->assertCount( 1, $trashed_post_metas['_wp_trash_meta_time'], 'Trashed post should have only one _wp_trash_meta_time meta set.' );
	}

	/**
	 * Tests that wp_trash_post() applies 'pre_trash_post' filters
	 * and passes the expected values to callbacks.
	 *
	 * @ticket 58392
	 *
	 * @covers ::wp_trash_post
	 */
	public function test_pre_trash_post_hook() {
		add_filter(
			'pre_trash_post',
			function ( $trash, $post, $previous_status ) {
				$this->assertNull( $trash, 'pre_trash_post first parameter should be null.' );
				$this->assertSame( $this->post->ID, $post->ID, 'pre_trash_post second parameter should be the trashed post ID.' );
				$this->assertSame( $this->post->post_status, $previous_status, 'pre_trash_post third parameter should be the previous trashed post status.' );

				return $trash;
			},
			10,
			3
		);

		wp_trash_post( $this->post->ID );

		$this->assertGreaterThan( 0, did_filter( 'pre_trash_post' ), 'pre_trash_post filter was not called.' );
	}

	/**
	 * Tests that wp_trash_post() triggers the 'wp_trash_post' action
	 * and passes the expected values to callbacks.
	 *
	 * @ticket 58392
	 *
	 * @covers ::wp_trash_post
	 */
	public function test_wp_trash_post_hook() {
		add_action(
			'wp_trash_post',
			function ( $post_id, $previous_status ) {
				$this->assertSame( $this->post->ID, $post_id, 'wp_trash_post first parameter should be the trashed post ID.' );
				$this->assertSame( $this->post->post_status, $previous_status, 'wp_trash_post second parameter should be the previous trashed post status.' );
			},
			10,
			2
		);

		wp_trash_post( $this->post->ID );

		$this->assertGreaterThan( 0, did_action( 'wp_trash_post' ), 'wp_trash_post action was not called.' );
	}

	/**
	 * Tests that wp_trash_post() triggers the 'trashed_post' action
	 * and passes the expected values to callbacks.
	 *
	 * @ticket 58392
	 *
	 * @covers ::wp_trash_post
	 */
	public function test_trashed_post_hook() {
		add_action(
			'trashed_post',
			function ( $post_id, $previous_status ) {
				$this->assertSame( $this->post->ID, $post_id, 'trashed_post first parameter should be the trashed post ID.' );
				$this->assertSame( $this->post->post_status, $previous_status, 'trashed_post second parameter should be the previous trashed post status.' );
			},
			10,
			2
		);

		wp_trash_post( $this->post->ID );

		$this->assertGreaterThan( 0, did_action( 'trashed_post' ), 'trashed_post action was not called.' );
	}

	/**
	 * Tests that trashing a post again after it left the Trash through an update
	 * stores only its latest status.
	 *
	 * @ticket 66809
	 */
	public function test_trash_post_after_restoring_it_by_update_should_store_one_trash_status() {
		wp_trash_post( $this->post->ID );
		wp_update_post(
			array(
				'ID'          => $this->post->ID,
				'post_status' => 'publish',
			)
		);
		wp_trash_post( $this->post->ID );

		$this->assertSame( array( 'publish' ), get_post_meta( $this->post->ID, '_wp_trash_meta_status' ), 'Trashed post should have one _wp_trash_meta_status meta set to its latest status.' );
		$this->assertCount( 1, get_post_meta( $this->post->ID, '_wp_trash_meta_time' ), 'Trashed post should have only one _wp_trash_meta_time meta set.' );
	}

	/**
	 * Tests that wp_trash_post() replaces trash meta left on a post that is not in the Trash.
	 *
	 * @ticket 66809
	 */
	public function test_trash_post_should_replace_leftover_trash_meta() {
		add_post_meta( $this->post->ID, '_wp_trash_meta_status', 'pending' );
		add_post_meta( $this->post->ID, '_wp_trash_meta_time', 1 );

		$time_before_trash = time();
		wp_trash_post( $this->post->ID );

		$trash_time = get_post_meta( $this->post->ID, '_wp_trash_meta_time' );

		$this->assertSame( array( $this->post->post_status ), get_post_meta( $this->post->ID, '_wp_trash_meta_status' ), 'Trashed post should have one _wp_trash_meta_status meta set to previous post status.' );
		$this->assertCount( 1, $trash_time, 'Trashed post should have only one _wp_trash_meta_time meta set.' );
		$this->assertGreaterThanOrEqual( $time_before_trash, (int) $trash_time[0], 'Trashed post should have _wp_trash_meta_time meta set to the time it was trashed.' );
	}

	/**
	 * Tests that wp_trash_post() replaces comment statuses left on a post that is not in the Trash.
	 *
	 * @ticket 66809
	 *
	 * @covers ::wp_trash_post_comments
	 */
	public function test_trash_post_should_replace_leftover_comment_statuses() {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post->ID,
				'comment_approved' => '1',
			)
		);
		add_post_meta( $this->post->ID, '_wp_trash_meta_comments_status', array( $comment_id => '0' ) );

		wp_trash_post( $this->post->ID );

		$this->assertSame( array( array( $comment_id => '1' ) ), get_post_meta( $this->post->ID, '_wp_trash_meta_comments_status' ), 'Trashed post should have one _wp_trash_meta_comments_status meta set to the current comment statuses.' );

		wp_untrash_post( $this->post->ID );

		$this->assertSame( '1', get_comment( $comment_id )->comment_approved, 'The comment should be approved again.' );
	}

	/**
	 * Tests that comments left in the Trash keep their stored status when the post is trashed again.
	 *
	 * @ticket 66809
	 *
	 * @covers ::wp_trash_post_comments
	 */
	public function test_trash_post_again_should_keep_the_status_of_comments_left_in_the_trash() {
		$approved = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post->ID,
				'comment_approved' => '1',
			)
		);
		$spam     = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post->ID,
				'comment_approved' => 'spam',
			)
		);

		wp_trash_post( $this->post->ID );

		// wp_publish_post() takes the post out of the Trash but not its comments.
		wp_publish_post( $this->post->ID );

		$pending = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post->ID,
				'comment_approved' => '0',
			)
		);

		wp_trash_post( $this->post->ID );
		wp_untrash_post( $this->post->ID );

		$this->assertSame( '1', get_comment( $approved )->comment_approved, 'The approved comment should be approved again.' );
		$this->assertSame( 'spam', get_comment( $spam )->comment_approved, 'The spam comment should be spam again.' );
		$this->assertSame( '0', get_comment( $pending )->comment_approved, 'The pending comment should be pending again.' );
	}
}
