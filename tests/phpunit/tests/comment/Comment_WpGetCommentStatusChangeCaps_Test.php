<?php

/**
 * @group comment
 * @group capabilities
 *
 * @ticket 39084
 *
 * @covers ::_wp_get_comment_status_change_caps
 */
class Comment_WpGetCommentStatusChangeCaps_Test extends WP_UnitTestCase {

	/**
	 * @dataProvider data_status_change_caps
	 *
	 * @param string     $old_status Value of the comment_approved field.
	 * @param string|int $new_status Requested new status.
	 * @param string[]   $expected   Expected capabilities.
	 */
	public function test_status_change_caps( $old_status, $new_status, $expected ) {
		$comment = self::factory()->comment->create_and_get( array( 'comment_approved' => $old_status ) );

		$this->assertSame( $expected, _wp_get_comment_status_change_caps( $comment, $new_status ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_status_change_caps() {
		return array(
			// From unapproved.
			'unapproved to approve'      => array( '0', 'approve', array( 'approve_comment' ) ),
			'unapproved to approved'     => array( '0', 'approved', array( 'approve_comment' ) ),
			'unapproved to 1'            => array( '0', '1', array( 'approve_comment' ) ),
			'unapproved to int 1'        => array( '0', 1, array( 'approve_comment' ) ),
			'unapproved to hold'         => array( '0', 'hold', array() ),
			'unapproved to spam'         => array( '0', 'spam', array( 'spam_comment' ) ),
			'unapproved to trash'        => array( '0', 'trash', array( 'delete_comment' ) ),

			// From approved.
			'approved to hold'           => array( '1', 'hold', array( 'unapprove_comment' ) ),
			'approved to unapproved'     => array( '1', 'unapproved', array( 'unapprove_comment' ) ),
			'approved to 0'              => array( '1', '0', array( 'unapprove_comment' ) ),
			'approved to int 0'          => array( '1', 0, array( 'unapprove_comment' ) ),
			'approved to approve'        => array( '1', 'approve', array() ),
			'approved to spam'           => array( '1', 'spam', array( 'spam_comment' ) ),
			'approved to trash'          => array( '1', 'trash', array( 'delete_comment' ) ),

			// From spam.
			'spam to unspam'             => array( 'spam', 'unspam', array( 'unspam_comment' ) ),
			'spam to approve'            => array( 'spam', 'approve', array( 'unspam_comment', 'approve_comment' ) ),
			'spam to hold'               => array( 'spam', 'hold', array( 'unspam_comment', 'unapprove_comment' ) ),
			'spam to trash'              => array( 'spam', 'trash', array( 'delete_comment' ) ),
			'spam to spam'               => array( 'spam', 'spam', array() ),

			// From trash.
			'trash to untrash'           => array( 'trash', 'untrash', array( 'delete_comment' ) ),
			'trash to approve'           => array( 'trash', 'approve', array( 'delete_comment', 'approve_comment' ) ),
			'trash to hold'              => array( 'trash', 'hold', array( 'delete_comment', 'unapprove_comment' ) ),
			'trash to spam'              => array( 'trash', 'spam', array( 'spam_comment' ) ),
			'trash to trash'             => array( 'trash', 'trash', array() ),

			// Restoring a comment that is not spam or trash is a no-op.
			'approved to unspam'         => array( '1', 'unspam', array() ),
			'approved to untrash'        => array( '1', 'untrash', array() ),

			// Unknown statuses are left to the status handlers to reject.
			'approved to unknown status' => array( '1', 'foo', array() ),
		);
	}

	public function test_status_change_caps_accepts_comment_id() {
		$comment_id = self::factory()->comment->create( array( 'comment_approved' => '0' ) );

		$this->assertSame( array( 'approve_comment' ), _wp_get_comment_status_change_caps( $comment_id, 'approve' ) );
	}

	public function test_status_change_caps_for_non_existent_comment() {
		$this->assertSame( array(), _wp_get_comment_status_change_caps( PHP_INT_MAX, 'approve' ) );
	}
}
