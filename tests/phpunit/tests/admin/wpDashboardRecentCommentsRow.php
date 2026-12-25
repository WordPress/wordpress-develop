<?php

/**
 * @group admin
 * @group dashboard
 *
 * @covers ::_wp_dashboard_recent_comments_row
 */
class Tests_Admin_wpDashboardRecentCommentsRow extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/dashboard.php';

		update_option( 'show_avatars', 1 );
		add_filter( 'get_avatar_comment_types', array( $this, 'filter_avatar_comment_types' ) );
	}

	public function filter_avatar_comment_types( $types ) {
		$types[] = 'example_review';
		return $types;
	}

	/**
	 * @ticket 66889
	 *
	 * @dataProvider data_comment_types
	 *
	 * @param string $comment_type Comment type.
	 */
	public function test_row_wrapper_has_avatar_class_when_avatar_is_rendered( $comment_type ) {
		$comment = self::factory()->comment->create_and_get(
			array(
				'comment_post_ID' => self::factory()->post->create(),
				'comment_type'    => $comment_type,
			)
		);

		$output = get_echo( '_wp_dashboard_recent_comments_row', array( &$comment ) );

		$this->assertStringContainsString( '<img', $output, 'An avatar should be rendered.' );
		$this->assertMatchesRegularExpression( '/class="dashboard-comment-wrap[^"]*\shas-avatar"/', $output );
	}

	/**
	 * @ticket 66889
	 *
	 * @dataProvider data_comment_types
	 *
	 * @param string $comment_type Comment type.
	 */
	public function test_row_wrapper_has_no_avatar_class_when_avatars_are_disabled( $comment_type ) {
		update_option( 'show_avatars', 0 );

		$comment = self::factory()->comment->create_and_get(
			array(
				'comment_post_ID' => self::factory()->post->create(),
				'comment_type'    => $comment_type,
			)
		);

		$output = get_echo( '_wp_dashboard_recent_comments_row', array( &$comment ) );

		$this->assertStringNotContainsString( 'has-avatar', $output );
	}

	/**
	 * @ticket 66889
	 */
	public function test_row_wrapper_has_no_avatar_class_when_avatar_is_not_rendered() {
		$comment = self::factory()->comment->create_and_get(
			array(
				'comment_post_ID' => self::factory()->post->create(),
				'comment_type'    => 'pingback',
			)
		);

		$output = get_echo( '_wp_dashboard_recent_comments_row', array( &$comment ) );

		$this->assertStringNotContainsString( 'has-avatar', $output, 'Pingbacks do not get avatars by default.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_comment_types() {
		return array(
			'regular comment' => array( 'comment' ),
			'custom type'     => array( 'example_review' ),
		);
	}
}
