<?php

require_once ABSPATH . 'wp-admin/includes/dashboard.php';

/**
 * @group admin
 * @group comment
 *
 * @covers ::_wp_dashboard_recent_comments_row
 */
class Tests_Admin_wpDashboardRecentCommentsRow extends WP_UnitTestCase {

	/**
	 * Renders a row and returns the action links passed to the 'comment_row_actions' filter.
	 *
	 * @param int $comment_id Comment ID.
	 * @return string[] Action names.
	 */
	protected function get_row_action_names( $comment_id ) {
		$actions = array();

		add_filter(
			'comment_row_actions',
			static function ( $row_actions ) use ( &$actions ) {
				$actions = $row_actions;
				return $row_actions;
			}
		);

		$comment = get_comment( $comment_id );

		ob_start();
		_wp_dashboard_recent_comments_row( $comment );
		ob_end_clean();

		return array_keys( $actions );
	}

	/**
	 * Data provider.
	 *
	 * @return array[] {
	 *     @type string $denied_cap     Capability to deny.
	 *     @type string $missing_action Row action that should not be shown.
	 * }
	 */
	public static function data_row_actions_respect_moderation_caps() {
		return array(
			'approve_comment'   => array( 'approve_comment', 'approve' ),
			'unapprove_comment' => array( 'unapprove_comment', 'unapprove' ),
			'spam_comment'      => array( 'spam_comment', 'spam' ),
			'delete_comment'    => array( 'delete_comment', 'trash' ),
		);
	}

	/**
	 * @ticket 39084
	 *
	 * @dataProvider data_row_actions_respect_moderation_caps
	 *
	 * @param string $denied_cap     Capability to deny.
	 * @param string $missing_action Row action that should not be shown.
	 */
	public function test_row_actions_respect_moderation_caps( $denied_cap, $missing_action ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		$this->assertContains( $missing_action, $this->get_row_action_names( $comment_id ), "The {$missing_action} action should be shown by default." );

		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) use ( $denied_cap ) {
				return ( $denied_cap === $cap ) ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);

		$actions = $this->get_row_action_names( $comment_id );

		$this->assertNotContains( $missing_action, $actions );
		$this->assertContains( 'view', $actions );
	}

	/**
	 * Users who can moderate but not edit a comment get the moderation actions only.
	 *
	 * @ticket 39084
	 */
	public function test_moderation_actions_without_edit_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				$moderation_caps = array( 'approve_comment', 'unapprove_comment', 'spam_comment', 'delete_comment' );
				return in_array( $cap, $moderation_caps, true ) ? array( 'read' ) : $caps;
			},
			10,
			2
		);

		$actions = $this->get_row_action_names( $comment_id );

		$this->assertSame( array( 'approve', 'unapprove', 'spam', 'trash', 'view' ), $actions );
	}

	/**
	 * @ticket 39084
	 */
	public function test_no_actions_without_any_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		$this->assertSame( array(), $this->get_row_action_names( $comment_id ) );
	}
}
