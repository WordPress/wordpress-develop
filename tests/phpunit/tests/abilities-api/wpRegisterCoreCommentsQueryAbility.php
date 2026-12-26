<?php

declare( strict_types=1 );

/**
 * Tests for the `core/comments-query` ability.
 *
 * @covers WP_Abilities_Comments
 *
 * @group abilities-api
 * @group comment
 */
class Tests_Abilities_API_WpRegisterCoreCommentsQueryAbility extends WP_UnitTestCase {

	/**
	 * The name of the ability under test.
	 *
	 * @var string
	 */
	private const ABILITY = 'core/comments-query';

	/**
	 * Shared user IDs keyed by fixture name.
	 *
	 * @var array<string, int>
	 */
	private static $user_ids = array();

	/**
	 * Shared post IDs keyed by fixture name.
	 *
	 * @var array<string, int>
	 */
	private static $post_ids = array();

	/**
	 * Shared comment IDs keyed by fixture name.
	 *
	 * @var array<string, int>
	 */
	private static $comment_ids = array();

	/**
	 * Creates the shared users, posts and comments.
	 *
	 * The comments on the published post, newest first: a reply to `approved`, `approved`,
	 * `untyped`, the held comments `own_held` and `guest_held`, `spam`, `trash`, and a
	 * pingback and a note, which the ability never returns.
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
			'private'     => $factory->post->create( array( 'post_status' => 'private' ) ),
			'protected'   => $factory->post->create(
				array(
					'post_status'   => 'publish',
					'post_password' => 'secret',
				)
			),
			'author_post' => $factory->post->create(
				array(
					'post_status' => 'publish',
					'post_author' => self::$user_ids['author'],
				)
			),
		);
		self::$post_ids['attachment'] = $factory->attachment->create_object(
			'image.jpg',
			self::$post_ids['published'],
			array( 'post_mime_type' => 'image/jpeg' )
		);

		$published = self::$post_ids['published'];
		$comment   = static function ( array $args ) use ( $factory, $published ): int {
			static $minute = 0;
			++$minute;

			return $factory->comment->create(
				array_merge(
					array(
						'comment_post_ID'  => $published,
						'comment_approved' => '1',
						'comment_author'   => 'Guest',
						'comment_date'     => sprintf( '2026-11-20 10:%02d:00', $minute ),
						'comment_date_gmt' => sprintf( '2026-11-20 09:%02d:00', $minute ),
						'comment_type'     => 'comment',
					),
					$args
				)
			);
		};

		self::$comment_ids = array(
			'note'       => $comment( array( 'comment_type' => 'note' ) ),
			'pingback'   => $comment( array( 'comment_type' => 'pingback' ) ),
			'trash'      => $comment( array( 'comment_approved' => 'trash' ) ),
			'spam'       => $comment( array( 'comment_approved' => 'spam' ) ),
			'guest_held' => $comment( array( 'comment_approved' => '0' ) ),
			'own_held'   => $comment(
				array(
					'comment_approved' => '0',
					'user_id'          => self::$user_ids['subscriber'],
					'comment_author'   => 'Maya',
				)
			),
			'untyped'    => $comment( array( 'comment_type' => '' ) ),
			'approved'   => $comment( array( 'comment_content' => 'Monday works for me.' ) ),
		);

		self::$comment_ids['reply']                = $comment( array( 'comment_parent' => self::$comment_ids['approved'] ) );
		self::$comment_ids['private']              = $comment( array( 'comment_post_ID' => self::$post_ids['private'] ) );
		self::$comment_ids['protected']            = $comment( array( 'comment_post_ID' => self::$post_ids['protected'] ) );
		self::$comment_ids['attachment']           = $comment( array( 'comment_post_ID' => self::$post_ids['attachment'] ) );
		self::$comment_ids['author_post_held']     = $comment(
			array(
				'comment_post_ID'  => self::$post_ids['author_post'],
				'comment_approved' => '0',
			)
		);
		self::$comment_ids['author_post_approved'] = $comment( array( 'comment_post_ID' => self::$post_ids['author_post'] ) );
	}

	/**
	 * Forgets the shared fixtures.
	 */
	public static function wpTearDownAfterClass(): void {
		self::$user_ids    = array();
		self::$post_ids    = array();
		self::$comment_ids = array();
	}

	/**
	 * Registers the content category and the comment abilities.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->unregister_ability();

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

		$this->register_ability();
	}

	/**
	 * Unregisters the comment abilities and the content category.
	 */
	public function tear_down(): void {
		$this->unregister_ability();

		if ( wp_has_ability_category( 'content' ) ) {
			wp_unregister_ability_category( 'content' );
		}

		parent::tear_down();
	}

	/**
	 * Registers the comment abilities inside a faked init action.
	 */
	private function register_ability(): void {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		try {
			( new WP_Abilities_Comments() )->register();
		} finally {
			array_pop( $wp_current_filter );
		}
	}

	/**
	 * Unregisters the comment abilities, which are registered together, when they are registered.
	 */
	private function unregister_ability(): void {
		foreach ( array( self::ABILITY, 'core/comment-create', 'core/comment-update', 'core/comment-delete' ) as $name ) {
			if ( wp_has_ability( $name ) ) {
				wp_unregister_ability( $name );
			}
		}
	}

	/**
	 * Runs the ability as the given user.
	 *
	 * @param string $user  The fixture name of the user, or `logged_out`.
	 * @param array  $input The ability input.
	 * @return mixed The ability result.
	 */
	private function run_as( string $user, array $input = array() ) {
		wp_set_current_user( 'logged_out' === $user ? 0 : self::$user_ids[ $user ] );

		return wp_get_ability( self::ABILITY )->execute( $input );
	}

	/**
	 * Returns the IDs of the returned comments.
	 *
	 * @param mixed $result The ability result.
	 * @return list<int> The comment IDs, in order.
	 */
	private function get_ids( $result ): array {
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() : 'The result should be an array.' );

		return array_column( $result['items'], 'id' );
	}

	/**
	 * Returns the IDs of the named comment fixtures.
	 *
	 * @param string ...$names The fixture names.
	 * @return list<int> The comment IDs.
	 */
	private function comments( string ...$names ): array {
		return array_map(
			static fn( string $name ): int => self::$comment_ids[ $name ],
			$names
		);
	}

	/**
	 * Recursively removes the documentation keywords from a schema.
	 *
	 * @param mixed $schema The schema.
	 * @return mixed The schema without `description` and `default`.
	 */
	private function strip_documentation( $schema ) {
		if ( ! is_array( $schema ) ) {
			return $schema;
		}

		unset( $schema['description'], $schema['default'] );
		foreach ( $schema['properties'] ?? array() as $name => $property ) {
			$schema['properties'][ $name ] = $this->strip_documentation( $property );
		}
		if ( isset( $schema['items'] ) ) {
			$schema['items'] = $this->strip_documentation( $schema['items'] );
		}

		return $schema;
	}

	/**
	 * Tests that the ability is registered in the `content` category as a read-only ability.
	 *
	 * @ticket 67137
	 */
	public function test_is_registered_as_read_only_content_ability(): void {
		$ability = wp_get_ability( self::ABILITY );

		$this->assertInstanceOf( WP_Ability::class, $ability );
		$this->assertSame( 'content', $ability->get_category() );
		$this->assertSame(
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
			array_intersect_key( $ability->get_meta()['annotations'], array_flip( array( 'readonly', 'destructive', 'idempotent' ) ) )
		);
		$this->assertTrue( $ability->get_meta()['public'] );
	}

	/**
	 * Tests that the schemas have the shape of the core abilities reference.
	 *
	 * @ticket 67137
	 */
	public function test_schemas_have_the_reference_shape(): void {
		$ability = wp_get_ability( self::ABILITY );

		$input = $ability->get_input_schema();
		$this->assertSame( array(), $input['default'], 'The input should default to an empty object.' );
		$this->assertSame(
			array( 'id', 'type', 'post', 'parent', 'author.name', 'date', 'content.rendered', 'status' ),
			$input['properties']['fields']['default']
		);

		$this->assertSame(
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'where'      => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'type'   => array(
								'type' => 'string',
								'enum' => array( 'comment' ),
							),
							'ids'    => array(
								'type'        => 'array',
								'uniqueItems' => true,
								'minItems'    => 1,
								'maxItems'    => 100,
								'items'       => array(
									'type'    => 'integer',
									'minimum' => 1,
								),
							),
							'post'   => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'parent' => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
							'status' => array(
								'type'        => 'array',
								'uniqueItems' => true,
								'minItems'    => 1,
								'items'       => array(
									'type' => 'string',
									'enum' => array( 'approved', 'hold', 'spam', 'trash' ),
								),
							),
						),
					),
					'fields'     => array(
						'type'        => 'array',
						'uniqueItems' => true,
						'items'       => array(
							'type' => 'string',
							'enum' => array( 'id', 'type', 'post', 'parent', 'author', 'author.id', 'author.name', 'date', 'date.site', 'date.gmt', 'content', 'content.raw', 'content.rendered', 'status', 'link' ),
						),
					),
					'pagination' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'page'     => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'per_page' => array(
								'type'    => 'integer',
								'minimum' => 1,
								'maximum' => 100,
							),
						),
					),
				),
			),
			$this->strip_documentation( $input )
		);

		$date = array(
			'type'   => array( 'string', 'null' ),
			'format' => 'date-time',
		);
		$this->assertSame(
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'items', 'pagination' ),
				'properties'           => array(
					'items'      => array(
						'type'  => 'array',
						'items' => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'required'             => array( 'id' ),
							'properties'           => array(
								'id'      => array(
									'type'    => 'integer',
									'minimum' => 1,
								),
								'type'    => array( 'type' => 'string' ),
								'post'    => array(
									'type'    => 'integer',
									'minimum' => 1,
								),
								'parent'  => array(
									'type'    => 'integer',
									'minimum' => 0,
								),
								'author'  => array(
									'type'                 => 'object',
									'additionalProperties' => false,
									'properties'           => array(
										'id'   => array(
											'type'    => 'integer',
											'minimum' => 0,
										),
										'name' => array( 'type' => 'string' ),
									),
								),
								'date'    => array(
									'type'                 => 'object',
									'additionalProperties' => false,
									'properties'           => array(
										'site' => $date,
										'gmt'  => $date,
									),
								),
								'content' => array(
									'type'                 => 'object',
									'additionalProperties' => false,
									'properties'           => array(
										'raw'      => array( 'type' => 'string' ),
										'rendered' => array( 'type' => 'string' ),
									),
								),
								'status'  => array(
									'type' => 'string',
									'enum' => array( 'approved', 'hold', 'spam', 'trash' ),
								),
								'link'    => array(
									'type'   => 'string',
									'format' => 'uri',
								),
							),
						),
					),
					'pagination' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'total', 'total_pages' ),
						'properties'           => array(
							'total'       => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
							'total_pages' => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
						),
					),
				),
			),
			$this->strip_documentation( $ability->get_output_schema() )
		);
	}

	/**
	 * Tests that the ability is not registered when no post type is exposed to abilities.
	 *
	 * @ticket 67137
	 */
	public function test_is_not_registered_without_exposed_post_types(): void {
		$this->unregister_ability();

		foreach ( array( 'post', 'page' ) as $post_type ) {
			get_post_type_object( $post_type )->show_in_abilities = false;
		}

		$this->register_ability();

		$this->assertTrue( get_post_type_object( 'attachment' )->show_in_abilities, 'Precondition: attachments should be exposed.' );
		$this->assertFalse( wp_has_ability( self::ABILITY ), 'Attachments alone should not register the ability.' );
	}

	/**
	 * Tests that a logged-out user cannot query comments.
	 *
	 * @ticket 67137
	 */
	public function test_requires_a_logged_in_user(): void {
		$result = $this->run_as( 'logged_out' );

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	/**
	 * Tests that a list returns the approved reader comments on readable content items, newest
	 * first, with the default fields.
	 *
	 * @ticket 67137
	 */
	public function test_list_returns_readable_approved_comments_with_default_fields(): void {
		$result = $this->run_as( 'subscriber', array( 'pagination' => array( 'per_page' => 100 ) ) );

		$this->assertSame(
			$this->comments( 'author_post_approved', 'reply', 'approved', 'untyped' ),
			$this->get_ids( $result ),
			'Held, spam, and trashed comments, pings, notes, and the comments on unreadable, protected, and attached items should be left out.'
		);
		$this->assertSame(
			array(
				'total'       => 4,
				'total_pages' => 1,
			),
			$result['pagination']
		);

		$approved = $result['items'][2];
		$this->assertSame(
			array(
				'id'      => self::$comment_ids['approved'],
				'type'    => 'comment',
				'post'    => self::$post_ids['published'],
				'parent'  => 0,
				'author'  => array( 'name' => 'Guest' ),
				'date'    => array(
					'site' => '2026-11-20T10:08:00+00:00',
					'gmt'  => '2026-11-20T09:08:00+00:00',
				),
				'content' => array( 'rendered' => "<p>Monday works for me.</p>\n" ),
				'status'  => 'approved',
			),
			$approved
		);
		$this->assertSame( 'comment', $result['items'][3]['type'], 'A comment stored with an empty type should be returned as a comment.' );
	}

	/**
	 * Tests that the totals only count the comments the current user can read.
	 *
	 * @ticket 67137
	 */
	public function test_totals_only_count_readable_comments(): void {
		$result = $this->run_as( 'subscriber', array( 'pagination' => array( 'per_page' => 1 ) ) );

		$this->assertSame(
			array(
				'total'       => 4,
				'total_pages' => 4,
			),
			$result['pagination']
		);

		$result = $this->run_as( 'editor', array( 'pagination' => array( 'per_page' => 1 ) ) );

		$this->assertSame(
			array(
				'total'       => 6,
				'total_pages' => 6,
			),
			$result['pagination'],
			'An editor should also count the comments on the private and the password-protected items.'
		);
	}

	/**
	 * Tests that a page past the last one is an error, and that an empty result is not.
	 *
	 * @ticket 67137
	 */
	public function test_page_past_the_last_one_is_an_error(): void {
		$result = $this->run_as( 'subscriber', array( 'pagination' => array( 'page' => 2 ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'comments_invalid_page_number', $result->get_error_code() );

		$result = $this->run_as(
			'subscriber',
			array(
				'where'      => array( 'parent' => self::$comment_ids['reply'] ),
				'pagination' => array( 'page' => 3 ),
			)
		);

		$this->assertSame(
			array(
				'items'      => array(),
				'pagination' => array(
					'total'       => 0,
					'total_pages' => 0,
				),
			),
			$result
		);
	}

	/**
	 * Tests the `post` and `parent` filters, with paging.
	 *
	 * @ticket 67137
	 */
	public function test_filters_by_post_and_parent(): void {
		$result = $this->run_as(
			'subscriber',
			array(
				'where'      => array(
					'post'   => self::$post_ids['published'],
					'parent' => 0,
				),
				'pagination' => array(
					'per_page' => 1,
					'page'     => 2,
				),
			)
		);

		$this->assertSame( $this->comments( 'untyped' ), $this->get_ids( $result ) );
		$this->assertSame(
			array(
				'total'       => 2,
				'total_pages' => 2,
			),
			$result['pagination']
		);

		$result = $this->run_as( 'subscriber', array( 'where' => array( 'parent' => self::$comment_ids['approved'] ) ) );

		$this->assertSame( $this->comments( 'reply' ), $this->get_ids( $result ) );
	}

	/**
	 * Tests that a `post` the current user cannot read, or of a type that is not exposed, is an error.
	 *
	 * @ticket 67137
	 *
	 * @dataProvider data_unreadable_posts
	 *
	 * @param string $post The fixture name of the post.
	 */
	public function test_unreadable_post_filter_is_an_error( string $post ): void {
		$result = $this->run_as( 'subscriber', array( 'where' => array( 'post' => self::$post_ids[ $post ] ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'comments_invalid_filter', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_unreadable_posts(): array {
		return array(
			'private'            => array( 'private' ),
			'password-protected' => array( 'protected' ),
			'attachment'         => array( 'attachment' ),
		);
	}

	/**
	 * Tests that a lookup by ID covers every status, but only returns and counts readable comments.
	 *
	 * @ticket 67137
	 */
	public function test_lookup_by_ids_returns_readable_comments_in_every_status(): void {
		$ids = $this->comments( 'own_held', 'guest_held', 'spam', 'private', 'approved', 'note', 'pingback' );

		$result = $this->run_as(
			'subscriber',
			array(
				'where'  => array( 'ids' => $ids ),
				'fields' => array( 'content.rendered', 'status' ),
			)
		);

		$this->assertSame( $this->comments( 'approved', 'own_held' ), $this->get_ids( $result ) );
		$this->assertSame( 'hold', $result['items'][1]['status'] );
		$this->assertSame(
			array(
				'total'       => 2,
				'total_pages' => 1,
			),
			$result['pagination']
		);

		$result = $this->run_as(
			'editor',
			array(
				'where'      => array( 'ids' => $ids ),
				'pagination' => array( 'per_page' => 2 ),
			)
		);

		$this->assertSame( $this->comments( 'private', 'approved' ), $this->get_ids( $result ) );
		$this->assertSame(
			array(
				'total'       => 5,
				'total_pages' => 3,
			),
			$result['pagination'],
			'A moderator should count the held and spam comments, but never the note and the pingback.'
		);
	}

	/**
	 * Tests that filtering by a status other than `approved` needs the capability to moderate
	 * comments or a post the current user can edit.
	 *
	 * @ticket 67137
	 */
	public function test_status_filter_requires_moderation_or_an_editable_post(): void {
		wp_set_current_user( self::$user_ids['subscriber'] );
		$result = wp_get_ability( self::ABILITY )->check_permissions( array( 'where' => array( 'status' => array( 'hold' ) ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 'comments_cannot_filter_by_status', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );

		wp_set_current_user( self::$user_ids['author'] );
		$result = wp_get_ability( self::ABILITY )->check_permissions(
			array(
				'where' => array(
					'status' => array( 'hold' ),
					'post'   => self::$post_ids['published'],
				),
			)
		);

		$this->assertWPError( $result, 'An author cannot filter the comments of a post they cannot edit by status.' );
		$this->assertSame( 'comments_cannot_filter_by_status', $result->get_error_code() );

		$result = $this->run_as(
			'author',
			array(
				'where' => array(
					'status' => array( 'hold' ),
					'post'   => self::$post_ids['author_post'],
				),
			)
		);

		$this->assertSame( $this->comments( 'author_post_held' ), $this->get_ids( $result ) );

		$result = $this->run_as( 'subscriber', array( 'where' => array( 'status' => array( 'approved' ) ) ) );

		$this->assertSame( 4, $result['pagination']['total'], 'Any user may filter by the approved status.' );
	}

	/**
	 * Tests that a moderator can list held, spam and trashed comments, but only on content items they can read.
	 *
	 * @ticket 67137
	 */
	public function test_moderator_lists_comments_in_any_status_on_readable_posts(): void {
		$subscriber = get_userdata( self::$user_ids['subscriber'] );
		$subscriber->add_cap( 'moderate_comments' );

		$result = $this->run_as(
			'subscriber',
			array(
				'where'      => array( 'status' => array( 'hold', 'spam', 'trash' ) ),
				'pagination' => array( 'per_page' => 100 ),
			)
		);

		$subscriber->remove_cap( 'moderate_comments' );

		$this->assertSame( $this->comments( 'author_post_held', 'own_held', 'guest_held', 'spam', 'trash' ), $this->get_ids( $result ) );
		$this->assertSame( 5, $result['pagination']['total'] );
	}

	/**
	 * Tests that the comments on unreadable content items are left out of the list and the totals.
	 *
	 * @ticket 67137
	 */
	public function test_list_leaves_out_comments_on_unreadable_items(): void {
		add_filter(
			'map_meta_cap',
			static function ( array $caps, string $cap, int $user_id, array $args ): array {
				if ( 'read_post' === $cap && isset( $args[0] ) && self::$post_ids['private'] === (int) $args[0] ) {
					return array( 'do_not_allow' );
				}

				return $caps;
			},
			10,
			4
		);

		$result = $this->run_as( 'editor', array( 'pagination' => array( 'per_page' => 100 ) ) );

		$this->assertNotContains( self::$comment_ids['private'], $this->get_ids( $result ) );
		$this->assertSame( 5, $result['pagination']['total'] );
	}

	/**
	 * Tests that the raw content is only returned for comments the current user can edit.
	 *
	 * @ticket 67137
	 */
	public function test_raw_content_requires_edit_access(): void {
		$input = array(
			'where'  => array( 'ids' => $this->comments( 'approved' ) ),
			'fields' => array( 'content', 'author', 'link' ),
		);

		$result = $this->run_as( 'subscriber', $input );

		$this->assertSame( array( 'id', 'author', 'content', 'link' ), array_keys( $result['items'][0] ) );
		$this->assertSame( array( 'rendered' ), array_keys( $result['items'][0]['content'] ) );
		$this->assertSame(
			array(
				'id'   => 0,
				'name' => 'Guest',
			),
			$result['items'][0]['author']
		);
		$this->assertSame( get_comment_link( self::$comment_ids['approved'] ), $result['items'][0]['link'] );

		$result = $this->run_as( 'editor', $input );

		$this->assertSame( 'Monday works for me.', $result['items'][0]['content']['raw'] );
	}
}
