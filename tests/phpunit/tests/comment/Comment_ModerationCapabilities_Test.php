<?php

/**
 * Tests the singular meta capabilities for moderating individual comments.
 *
 * @group comment
 * @group capabilities
 *
 * @ticket 39084
 *
 * @covers ::map_meta_cap
 */
class Comment_ModerationCapabilities_Test extends WP_UnitTestCase {

	/**
	 * User IDs keyed by role.
	 *
	 * @var int[]
	 */
	protected static $users = array();

	/**
	 * ID of a post written by the author user.
	 *
	 * @var int
	 */
	protected static $author_post_id;

	/**
	 * ID of a post written by the editor user.
	 *
	 * @var int
	 */
	protected static $editor_post_id;

	/**
	 * The moderation capabilities introduced in 39084.
	 *
	 * @var string[]
	 */
	protected static $moderation_caps = array(
		'approve_comment',
		'unapprove_comment',
		'spam_comment',
		'unspam_comment',
		'delete_comment',
	);

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) as $role ) {
			self::$users[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}

		self::$author_post_id = $factory->post->create( array( 'post_author' => self::$users['author'] ) );
		self::$editor_post_id = $factory->post->create( array( 'post_author' => self::$users['editor'] ) );
	}

	/**
	 * Data provider for the moderation capabilities.
	 *
	 * @return array[]
	 */
	public static function data_moderation_caps() {
		return array(
			'approve_comment'   => array( 'approve_comment' ),
			'unapprove_comment' => array( 'unapprove_comment' ),
			'spam_comment'      => array( 'spam_comment' ),
			'unspam_comment'    => array( 'unspam_comment' ),
			'delete_comment'    => array( 'delete_comment' ),
		);
	}

	/**
	 * Data provider combining every role with every moderation capability.
	 *
	 * @return array[]
	 */
	public static function data_roles_and_moderation_caps() {
		$data = array();

		foreach ( array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) as $role ) {
			foreach ( self::$moderation_caps as $cap ) {
				$data[ "{$role} {$cap}" ] = array( $role, $cap );
			}
		}

		return $data;
	}

	/**
	 * @dataProvider data_moderation_caps
	 *
	 * @param string $cap Moderation capability.
	 */
	public function test_moderation_cap_maps_to_same_caps_as_edit_comment_on_own_post( $cap ) {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$author_post_id ) );

		$this->assertSame(
			map_meta_cap( 'edit_comment', self::$users['author'], $comment_id ),
			map_meta_cap( $cap, self::$users['author'], $comment_id )
		);
	}

	/**
	 * @dataProvider data_moderation_caps
	 *
	 * @param string $cap Moderation capability.
	 */
	public function test_moderation_cap_maps_to_same_caps_as_edit_comment_on_others_post( $cap ) {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$editor_post_id ) );

		$this->assertSame(
			map_meta_cap( 'edit_comment', self::$users['author'], $comment_id ),
			map_meta_cap( $cap, self::$users['author'], $comment_id )
		);
	}

	/**
	 * @dataProvider data_moderation_caps
	 *
	 * @param string $cap Moderation capability.
	 */
	public function test_moderation_cap_maps_to_edit_posts_for_orphaned_comment( $cap ) {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => 0 ) );

		$this->assertSame( array( 'edit_posts' ), map_meta_cap( $cap, self::$users['editor'], $comment_id ) );
	}

	/**
	 * @dataProvider data_moderation_caps
	 *
	 * @param string $cap Moderation capability.
	 */
	public function test_moderation_cap_is_not_allowed_for_non_existent_comment( $cap ) {
		$this->assertSame( array( 'do_not_allow' ), map_meta_cap( $cap, self::$users['administrator'], PHP_INT_MAX ) );
	}

	/**
	 * Each role keeps exactly the access it has today through 'edit_comment'.
	 *
	 * @dataProvider data_roles_and_moderation_caps
	 *
	 * @param string $role Role name.
	 * @param string $cap  Moderation capability.
	 */
	public function test_moderation_cap_matches_edit_comment_for_role( $role, $cap ) {
		$own_comment    = self::factory()->comment->create( array( 'comment_post_ID' => self::$author_post_id ) );
		$others_comment = self::factory()->comment->create( array( 'comment_post_ID' => self::$editor_post_id ) );
		$user_id        = self::$users[ $role ];

		$this->assertSame(
			user_can( $user_id, 'edit_comment', $own_comment ),
			user_can( $user_id, $cap, $own_comment ),
			"{$cap} should match edit_comment for the {$role} role on a comment on the author's post."
		);

		$this->assertSame(
			user_can( $user_id, 'edit_comment', $others_comment ),
			user_can( $user_id, $cap, $others_comment ),
			"{$cap} should match edit_comment for the {$role} role on a comment on the editor's post."
		);
	}

	/**
	 * Filtering 'edit_comment' also applies to the moderation capabilities.
	 *
	 * @dataProvider data_moderation_caps
	 *
	 * @param string $cap Moderation capability.
	 */
	public function test_filtering_edit_comment_applies_to_moderation_cap( $cap ) {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$author_post_id ) );

		add_filter(
			'map_meta_cap',
			static function ( $caps, $requested_cap ) {
				if ( 'edit_comment' === $requested_cap ) {
					return array( 'do_not_allow' );
				}
				return $caps;
			},
			10,
			2
		);

		$this->assertFalse( user_can( self::$users['administrator'], $cap, $comment_id ) );
	}

	/**
	 * A moderation capability can be denied without affecting editing or the other actions.
	 *
	 * @dataProvider data_moderation_caps
	 *
	 * @param string $denied_cap Moderation capability to deny.
	 */
	public function test_moderation_cap_can_be_denied_individually( $denied_cap ) {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$author_post_id ) );

		add_filter(
			'map_meta_cap',
			static function ( $caps, $requested_cap ) use ( $denied_cap ) {
				if ( $denied_cap === $requested_cap ) {
					return array( 'do_not_allow' );
				}
				return $caps;
			},
			10,
			2
		);

		$user_id = self::$users['editor'];

		$this->assertFalse( user_can( $user_id, $denied_cap, $comment_id ), "{$denied_cap} should be denied." );
		$this->assertTrue( user_can( $user_id, 'edit_comment', $comment_id ), 'edit_comment should not be affected.' );

		foreach ( array_diff( self::$moderation_caps, array( $denied_cap ) ) as $other_cap ) {
			$this->assertTrue( user_can( $user_id, $other_cap, $comment_id ), "{$other_cap} should not be affected." );
		}
	}

	/**
	 * A moderation capability can be granted to a user who cannot edit the comment.
	 */
	public function test_moderation_cap_can_be_granted_individually() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$editor_post_id ) );
		$user_id    = self::$users['contributor'];

		add_filter(
			'map_meta_cap',
			static function ( $caps, $requested_cap ) {
				if ( 'approve_comment' === $requested_cap ) {
					return array( 'read' );
				}
				return $caps;
			},
			10,
			2
		);

		$this->assertTrue( user_can( $user_id, 'approve_comment', $comment_id ) );
		$this->assertFalse( user_can( $user_id, 'unapprove_comment', $comment_id ) );
		$this->assertFalse( user_can( $user_id, 'edit_comment', $comment_id ) );
	}

	/**
	 * The comment ID is passed to the 'map_meta_cap' filter for the moderation capabilities.
	 */
	public function test_map_meta_cap_filter_receives_comment_id() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::$author_post_id ) );
		$received   = array();

		add_filter(
			'map_meta_cap',
			static function ( $caps, $requested_cap, $user_id, $args ) use ( &$received ) {
				$received[ $requested_cap ] = $args;
				return $caps;
			},
			10,
			4
		);

		user_can( self::$users['editor'], 'spam_comment', $comment_id );

		$this->assertSame( array( $comment_id ), $received['spam_comment'] );
		$this->assertSame( array( $comment_id ), $received['edit_comment'], 'edit_comment should be checked against the same comment.' );
	}
}
