<?php

declare( strict_types=1 );

/**
 * Base test case for the comment write abilities.
 *
 * Creates the users and content items the abilities act on, and registers the abilities
 * under test. Each test creates the comments it needs with {@see self::create_comment()}.
 *
 * @group abilities-api
 * @group comment
 */
abstract class WP_Abilities_Comments_Write_UnitTestCase extends WP_UnitTestCase {

	/**
	 * Shared user IDs keyed by fixture name.
	 *
	 * @var array<string, int>
	 */
	protected static $user_ids = array();

	/**
	 * Shared post IDs keyed by fixture name.
	 *
	 * @var array<string, int>
	 */
	protected static $post_ids = array();

	/**
	 * Creates the shared users and posts.
	 *
	 * The `editor` can moderate comments. The `author` owns the `author_post`, so can edit the
	 * comments on it without being able to moderate every comment.
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( $factory ): void {
		self::$user_ids = array(
			'editor'     => $factory->user->create( array( 'role' => 'editor' ) ),
			'author'     => $factory->user->create( array( 'role' => 'author' ) ),
			'subscriber' => $factory->user->create( array( 'role' => 'subscriber' ) ),
		);

		self::$post_ids               = array(
			'published'   => $factory->post->create( array( 'post_status' => 'publish' ) ),
			'author_post' => $factory->post->create(
				array(
					'post_status' => 'publish',
					'post_author' => self::$user_ids['author'],
				)
			),
			'closed'      => $factory->post->create(
				array(
					'post_status'    => 'publish',
					'comment_status' => 'closed',
				)
			),
			'private'     => $factory->post->create( array( 'post_status' => 'private' ) ),
			'draft'       => $factory->post->create( array( 'post_status' => 'draft' ) ),
			'trashed'     => $factory->post->create( array( 'post_status' => 'trash' ) ),
		);
		self::$post_ids['attachment'] = $factory->attachment->create_object(
			'image.jpg',
			self::$post_ids['published'],
			array( 'post_mime_type' => 'image/jpeg' )
		);
	}

	/**
	 * Forgets the shared fixtures.
	 */
	public static function wpTearDownAfterClass(): void {
		self::$user_ids = array();
		self::$post_ids = array();
	}

	/**
	 * Registers the content category and the comment abilities.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->unregister_abilities();

		global $wp_current_filter;
		if ( ! wp_has_ability_category( 'content' ) ) {
			$wp_current_filter[] = 'wp_abilities_api_categories_init';
			try {
				wp_register_ability_category(
					'content',
					array(
						'label'       => 'Content',
						'description' => 'Content.',
					)
				);
			} finally {
				array_pop( $wp_current_filter );
			}
		}

		$wp_current_filter[] = 'wp_abilities_api_init';
		try {
			( new WP_Abilities_Comments() )->register();
		} finally {
			array_pop( $wp_current_filter );
		}
	}

	/**
	 * Unregisters the comment abilities and the content category.
	 */
	public function tear_down(): void {
		$this->unregister_abilities();

		if ( wp_has_ability_category( 'content' ) ) {
			wp_unregister_ability_category( 'content' );
		}

		parent::tear_down();
	}

	/**
	 * Unregisters the comment abilities.
	 */
	private function unregister_abilities(): void {
		foreach ( array( 'core/comments-query', 'core/comment-create', 'core/comment-update', 'core/comment-delete' ) as $name ) {
			if ( wp_has_ability( $name ) ) {
				wp_unregister_ability( $name );
			}
		}
	}

	/**
	 * Runs the ability under test as the given user.
	 *
	 * @param string $user  The fixture name of the user, or `logged_out`.
	 * @param array  $input The ability input.
	 * @return mixed The ability result.
	 */
	protected function run_as( string $user, array $input = array() ) {
		wp_set_current_user( 'logged_out' === $user ? 0 : self::$user_ids[ $user ] );

		return wp_get_ability( static::ABILITY )->execute( $input );
	}

	/**
	 * Creates a comment, by default an approved reader comment by a guest on the published post.
	 *
	 * @param array $args Comment arguments that override the defaults.
	 * @return int The comment ID.
	 */
	protected function create_comment( array $args = array() ): int {
		return self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'  => self::$post_ids['published'],
					'comment_approved' => '1',
					'comment_author'   => 'Guest',
					'comment_content'  => 'The meeting is on Mondya.',
					'comment_type'     => 'comment',
				),
				$args
			)
		);
	}

	/**
	 * Returns the status of a comment as the abilities name it.
	 *
	 * @param int $comment_id The comment ID.
	 * @return string|null The status, or null when the comment does not exist.
	 */
	protected function get_status( int $comment_id ): ?string {
		$comment = get_comment( $comment_id );
		if ( ! $comment instanceof WP_Comment ) {
			return null;
		}

		$names = array(
			'1'     => 'approved',
			'0'     => 'hold',
			'spam'  => 'spam',
			'trash' => 'trash',
		);

		return $names[ $comment->comment_approved ] ?? $comment->comment_approved;
	}

	/**
	 * Asserts that a result is a WP_Error with the given code and HTTP status.
	 *
	 * @param mixed  $result The ability result.
	 * @param string $code   The expected error code.
	 * @param int    $status The expected HTTP status, or 0 to skip the check.
	 */
	protected function assertErrorCode( $result, string $code, int $status = 0 ): void {
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		if ( $status ) {
			$this->assertSame( $status, $result->get_error_data( $code )['status'] ?? null );
		}
	}

	/**
	 * Asserts that the permission callback returns the not found error to the given user, and
	 * that the call is refused.
	 *
	 * WP_Ability::execute() does not return an error of the permission callback, so the call
	 * is refused with the generic permissions error and reported as incorrect usage.
	 *
	 * @param string $user  The fixture name of the user.
	 * @param array  $input The ability input.
	 */
	protected function assertNotFoundFor( string $user, array $input ): void {
		wp_set_current_user( self::$user_ids[ $user ] );
		$ability = wp_get_ability( static::ABILITY );

		$this->assertErrorCode( $ability->check_permissions( $input ), 'comment_not_found', 404 );

		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		$this->assertErrorCode( $ability->execute( $input ), 'ability_invalid_permissions' );
	}
}
