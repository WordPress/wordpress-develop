<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-content-write-ability.php';

/**
 * Base test case for the abilities that write an existing post named by `where`:
 * core/content-update and core/content-delete.
 *
 * @package WordPress
 * @subpackage Abilities API
 */
abstract class WP_Abilities_Content_Existing_Post_UnitTestCase extends WP_Abilities_Content_Write_UnitTestCase {

	/**
	 * The input that each test class sends next to `where`.
	 *
	 * @var array<string, mixed>
	 */
	protected const OTHER_INPUT = array();

	/**
	 * The statuses of the matrix posts. `trash_<status>` is a post trashed from `<status>`.
	 *
	 * @var list<string>
	 */
	protected const MATRIX_STATUSES = array( 'draft', 'pending', 'publish', 'future', 'private', 'trash_draft', 'trash_publish' );

	/**
	 * Creates the users and posts shared by the tests that write an existing post: a user per
	 * role and an `other` editor, one post per owner and matrix status, the posts that
	 * data_posts_that_are_not_posts() names, and the pages that data_special_pages() names.
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		foreach ( self::ROLES as $role ) {
			self::$user_ids[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}
		self::$user_ids['other'] = $factory->user->create( array( 'role' => 'editor' ) );

		// One post per owner and status, for the matrix tests.
		foreach ( array_merge( self::ROLES, array( 'other' ) ) as $owner ) {
			foreach ( self::MATRIX_STATUSES as $status ) {
				$stored_status = str_replace( 'trash_', '', $status );
				$post_id       = $factory->post->create(
					array(
						'post_author'   => self::$user_ids[ $owner ],
						'post_status'   => $stored_status,
						'post_title'    => "Matrix {$owner} {$status}",
						'post_date_gmt' => 'future' === $stored_status ? str_replace( 'T', ' ', self::FUTURE_GMT ) : '',
					)
				);
				if ( $stored_status !== $status ) {
					wp_trash_post( $post_id );
				}
				self::$post_ids[ "{$owner}:{$status}" ] = $post_id;
			}
		}

		self::$post_ids['admin_post'] = $factory->post->create(
			array(
				'post_author' => self::$user_ids['administrator'],
				'post_status' => 'publish',
				'post_title'  => 'Launch notes',
				'post_name'   => 'shared-slug',
			)
		);

		// A plain page, and the pages that set_special_pages() makes special.
		foreach ( array( 'admin_page', 'front_page', 'posts_page', 'privacy_page' ) as $page ) {
			self::$post_ids[ $page ] = $factory->post->create(
				array(
					'post_author' => self::$user_ids['administrator'],
					'post_type'   => 'page',
					'post_status' => 'publish',
				)
			);
		}

		self::$post_ids['attachment'] = $factory->attachment->create_object(
			'image.jpg',
			self::$post_ids['admin_post'],
			array(
				'post_mime_type' => 'image/jpeg',
				'post_author'    => self::$user_ids['administrator'],
			)
		);

		self::$post_ids['autosave'] = (int) _wp_put_post_revision( get_post( self::create_revision_fixture( $factory ) ), true );

		// Posts of core types that are not exposed.
		foreach ( array(
			'reusable_block' => 'wp_block',
			'template'       => 'wp_template',
			'menu_item'      => 'nav_menu_item',
		) as $fixture => $post_type ) {
			self::$post_ids[ $fixture ] = $factory->post->create(
				array(
					'post_author' => self::$user_ids['administrator'],
					'post_type'   => $post_type,
					'post_status' => 'publish',
				)
			);
		}
	}

	/**
	 * Builds the input that names a post with the given `where`.
	 *
	 * @param mixed $where The `where`.
	 * @return array<string, mixed> The input.
	 */
	protected function build_input( $where ): array {
		return array_merge( array( 'where' => $where ), static::OTHER_INPUT );
	}

	/**
	 * Builds the `where` that names a post by its type and ID.
	 *
	 * @param int         $post_id The post ID.
	 * @param string|null $type    Optional. The post type, or null for the type of the post. Default null.
	 * @return array{type: string|false, id: int} The `where`.
	 */
	protected function build_where( int $post_id, ?string $type = null ): array {
		return array(
			'type' => $type ?? get_post_type( $post_id ),
			'id'   => $post_id,
		);
	}

	/**
	 * Builds the input that names a post by its type and ID.
	 *
	 * @param int         $post_id The post ID.
	 * @param string|null $type    Optional. The post type, or null for the type of the post. Default null.
	 * @return array<string, mixed> The input.
	 */
	protected function build_post_input( int $post_id, ?string $type = null ): array {
		return $this->build_input( $this->build_where( $post_id, $type ) );
	}

	/**
	 * Builds the input of a call on a post of type `post`: on a draft of the author, or on a
	 * post of the administrator, which a contributor may not write.
	 *
	 * @param string $role The role: `author` or `contributor`.
	 * @return array<string, mixed> The input.
	 */
	protected function build_call_input( string $role ): array {
		return $this->build_post_input( self::$post_ids[ 'author' === $role ? 'author:draft' : 'admin_post' ] );
	}

	/**
	 * Returns whether each role may edit and delete each matrix post.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: bool}> The cases.
	 */
	public static function data_capability_matrix(): array {
		$denied = array(
			'author:other'      => true,
			'contributor:other' => true,
			'subscriber:own'    => true,
			'subscriber:other'  => true,
		);

		// A contributor may only write their own posts that were never published.
		$denied_to_own_contributor = array( 'publish', 'future', 'trash_publish' );

		$cases = array();
		foreach ( self::ROLES as $role ) {
			foreach ( array( 'own', 'other' ) as $owner ) {
				foreach ( self::MATRIX_STATUSES as $status ) {
					$allowed = ! isset( $denied[ "{$role}:{$owner}" ] )
						&& ! ( 'contributor' === $role && 'own' === $owner && in_array( $status, $denied_to_own_contributor, true ) );

					$cases[ "{$role}, {$owner}, {$status}" ] = array( $role, 'own' === $owner ? $role : 'other', $status, $allowed );
				}
			}
		}

		return $cases;
	}

	/**
	 * Returns the cases of the capability matrix that a role may write.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The role, the owner of the
	 *                                                               post, and its matrix status.
	 */
	public static function data_posts_a_role_may_write(): array {
		return self::filter_capability_matrix( true );
	}

	/**
	 * Returns the cases of the capability matrix that a role may not write.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The role, the owner of the
	 *                                                               post, and its matrix status.
	 */
	public static function data_posts_a_role_may_not_write(): array {
		return self::filter_capability_matrix( false );
	}

	/**
	 * Returns the cases of the capability matrix with the given outcome, without the outcome.
	 *
	 * @param bool $allowed Whether to return the cases a role may write, or the others.
	 * @return array<string, array{0: string, 1: string, 2: string}> The cases.
	 */
	protected static function filter_capability_matrix( bool $allowed ): array {
		$cases = array();
		foreach ( self::data_capability_matrix() as $label => $case ) {
			if ( $allowed === $case[3] ) {
				$cases[ $label ] = array( $case[0], $case[1], $case[2] );
			}
		}

		return $cases;
	}

	/**
	 * Returns inputs for which the permission callback returns false, even for an administrator.
	 *
	 * Each input but the missing one holds the OTHER_INPUT of the test class.
	 *
	 * @return array<string, array{0: mixed}> The inputs.
	 */
	public static function data_inputs_refused_by_the_permission_callback(): array {
		$cases = array(
			'no input' => array( null ),
			'no where' => array( static::OTHER_INPUT ),
		);

		$wheres = array(
			'where that is a string' => 'post',
			'type that is a list'    => array(
				'type' => array( 'post' ),
				'id'   => 1,
			),
			'unexposed type'         => array(
				'type' => 'attachment',
				'id'   => 1,
			),
		);
		foreach ( $wheres as $label => $where ) {
			$cases[ $label ] = array( array_merge( array( 'where' => $where ), static::OTHER_INPUT ) );
		}

		return $cases;
	}

	/**
	 * Returns the special pages of the site.
	 *
	 * @return array<string, array{0: string}> The pages, as fixture names.
	 */
	public static function data_special_pages(): array {
		return array(
			'front page'          => array( 'front_page' ),
			'posts page'          => array( 'posts_page' ),
			'privacy policy page' => array( 'privacy_page' ),
		);
	}

	/**
	 * Returns the special pages of the site other than the privacy policy page, which takes
	 * a different path in the capability checks.
	 *
	 * @return array<string, array{0: string}> The pages, as fixture names.
	 */
	public static function data_special_pages_other_than_the_privacy_policy_page(): array {
		return array(
			'front page' => array( 'front_page' ),
			'posts page' => array( 'posts_page' ),
		);
	}

	/**
	 * Makes the shared pages the front page, the posts page, and the privacy policy page of the site.
	 */
	protected function set_special_pages(): void {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::$post_ids['front_page'] );
		update_option( 'page_for_posts', self::$post_ids['posts_page'] );
		update_option( 'wp_page_for_privacy_policy', self::$post_ids['privacy_page'] );
	}

	/**
	 * Returns the forms a `where` can take in input that was not prepared.
	 *
	 * @return array<string, array{0: string, 1: bool}> The type of the ID, and whether `where` is
	 *                                                  an object.
	 */
	public static function data_unprepared_where_forms(): array {
		return array(
			'integer ID'              => array( 'integer', false ),
			'float ID'                => array( 'float', false ),
			'where that is an object' => array( 'integer', true ),
		);
	}

	/**
	 * Builds a `where` for a post in one of the forms of unprepared input.
	 *
	 * @param int    $post_id   The post ID.
	 * @param string $id_type   The type to send the ID as.
	 * @param bool   $as_object Whether to send `where` as an object.
	 * @return array<string, mixed>|stdClass The `where`.
	 */
	protected function build_unprepared_where( int $post_id, string $id_type, bool $as_object ) {
		$id = $post_id;
		settype( $id, $id_type );

		$where = array(
			'type' => get_post_type( $post_id ),
			'id'   => $id,
		);

		return $as_object ? (object) $where : $where;
	}

	/**
	 * Returns posts that cannot be reached as a `post`.
	 *
	 * @return array<string, array{0: string}> The posts, as fixture names.
	 */
	public static function data_posts_that_are_not_posts(): array {
		return array(
			'revision'       => array( 'revision' ),
			'attachment'     => array( 'attachment' ),
			'page'           => array( 'admin_page' ),
			'missing'        => array( 'missing' ),
			'reusable block' => array( 'reusable_block' ),
			'template'       => array( 'template' ),
			'menu item'      => array( 'menu_item' ),
			'autosave'       => array( 'autosave' ),
		);
	}

	/**
	 * Returns ID values that are not a whole number of at least 1.
	 *
	 * @return array<string, array{0: mixed}> The IDs.
	 */
	public static function data_ids_that_are_not_whole_numbers_of_at_least_1(): array {
		return array(
			'fraction' => array( 1.5 ),
			'zero'     => array( 0 ),
		);
	}

	/**
	 * The permission callback returns false for a post the user cannot write, in every form the
	 * post can be named in input that was not prepared.
	 *
	 * @ticket 66706
	 * @dataProvider data_unprepared_where_forms
	 *
	 * @param string $id_type   The type to send the ID as.
	 * @param bool   $as_object Whether to send `where` as an object.
	 */
	public function test_permission_callback_returns_false_for_a_post_the_user_cannot_write( string $id_type, bool $as_object ): void {
		$this->login_as( 'contributor' );

		$permission = $this->get_ability_callbacks()['permission_callback'];
		$where      = $this->build_unprepared_where( self::$post_ids['admin_post'], $id_type, $as_object );

		$this->assertFalse( $permission( $this->build_input( $where ) ), 'The permission callback should return false.' );
	}

	/**
	 * Returns callers who name a post that does not exist, or a post of another type.
	 *
	 * A caller who can delete posts but not edit them gets the not-found error on delete only.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string|null, 3: string|null, 4: bool}>
	 *         The caller, as a fixture name, the type that `where` names, the post as a fixture
	 *         name or null for an ID that no post has, a capability to grant the caller or null,
	 *         and whether the permission callback returns the not-found error.
	 */
	public static function data_callers_naming_a_missing_post(): array {
		return array(
			'subscriber, missing post'                 => array( 'subscriber', 'post', null, null, false ),
			'subscriber, page named as a post'         => array( 'subscriber', 'post', 'admin_page', null, false ),
			'subscriber who can delete posts, missing' => array( 'subscriber', 'post', null, 'delete_posts', 'core/content-delete' === static::ABILITY ),
			'subscriber who can edit posts, missing'   => array( 'subscriber', 'post', null, 'edit_posts', true ),
			'contributor, missing post'                => array( 'contributor', 'post', null, null, true ),
			'contributor, page named as a post'        => array( 'contributor', 'post', 'admin_page', null, true ),
			'author, missing page'                     => array( 'author', 'page', null, null, false ),
			'author, post named as a page'             => array( 'author', 'page', 'admin_post', null, false ),
			'author who can edit pages, missing page'  => array( 'author', 'page', null, 'edit_pages', true ),
			'editor, missing page'                     => array( 'editor', 'page', null, null, true ),
			'administrator, missing post'              => array( 'administrator', 'post', null, null, true ),
		);
	}

	/**
	 * Returns the callers naming a missing post who get the not-found error, without the outcome.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string|null, 3: string|null}> The cases.
	 */
	public static function data_callers_who_get_the_not_found_error(): array {
		return static::filter_callers_naming_a_missing_post( true );
	}

	/**
	 * Returns the callers naming a missing post who get false, without the outcome.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string|null, 3: string|null}> The cases.
	 */
	public static function data_callers_who_get_false_for_a_missing_post(): array {
		return static::filter_callers_naming_a_missing_post( false );
	}

	/**
	 * Returns the callers naming a missing post with the given outcome, without the outcome.
	 *
	 * @param bool $not_found Whether to return the callers who get the not-found error, or the others.
	 * @return array<string, array{0: string, 1: string, 2: string|null, 3: string|null}> The cases.
	 */
	protected static function filter_callers_naming_a_missing_post( bool $not_found ): array {
		$cases = array();
		foreach ( static::data_callers_naming_a_missing_post() as $label => $case ) {
			if ( $not_found === $case[4] ) {
				$cases[ $label ] = array( $case[0], $case[1], $case[2], $case[3] );
			}
		}

		return $cases;
	}

	/**
	 * Logs in as a caller and returns the input that names a missing post.
	 *
	 * @param string      $caller The caller, as a fixture name.
	 * @param string      $type   The type that `where` names.
	 * @param string|null $post   The post, as a fixture name, or null for an ID that no post has.
	 * @param string|null $cap    A capability to grant the caller, or null.
	 * @return array<string, mixed> The input.
	 */
	private function login_as_caller_naming_a_missing_post( string $caller, string $type, ?string $post, ?string $cap ): array {
		$this->login_as( $caller );
		if ( null !== $cap ) {
			wp_get_current_user()->add_cap( $cap );
		}

		return $this->build_post_input( null === $post ? REST_TESTS_IMPOSSIBLY_HIGH_NUMBER : self::$post_ids[ $post ], $type );
	}

	/**
	 * For a `where` that names no post of its type, the permission callback returns the not-found
	 * error to a caller who can edit posts of that type or, on delete, delete them. The call is
	 * refused.
	 *
	 * @ticket 66706
	 * @ticket 67066
	 * @dataProvider data_callers_who_get_the_not_found_error
	 *
	 * @param string      $caller The caller, as a fixture name.
	 * @param string      $type   The type that `where` names.
	 * @param string|null $post   The post, as a fixture name, or null for an ID that no post has.
	 * @param string|null $cap    A capability to grant the caller, or null.
	 */
	public function test_permission_callback_returns_the_not_found_error_to_callers_who_can_write_posts_of_the_type( string $caller, string $type, ?string $post, ?string $cap ): void {
		$input      = $this->login_as_caller_naming_a_missing_post( $caller, $type, $post, $cap );
		$permission = $this->get_ability_callbacks()['permission_callback'];

		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		$this->assert_not_found( $permission( $input ), 'The permission callback for a missing post' );

		$this->assert_refused( $this->run_ability_that_writes_nothing( $input, null === $post ? null : self::$post_ids[ $post ] ), 'A missing post' );
	}

	/**
	 * For a `where` that names no post of its type, the permission callback returns false to every
	 * caller who cannot write posts of that type, as for a post they cannot write. The call is
	 * refused.
	 *
	 * @ticket 66706
	 * @ticket 67066
	 * @dataProvider data_callers_who_get_false_for_a_missing_post
	 *
	 * @param string      $caller The caller, as a fixture name.
	 * @param string      $type   The type that `where` names.
	 * @param string|null $post   The post, as a fixture name, or null for an ID that no post has.
	 * @param string|null $cap    A capability to grant the caller, or null.
	 */
	public function test_permission_callback_returns_false_to_callers_who_cannot_write_posts_of_the_type( string $caller, string $type, ?string $post, ?string $cap ): void {
		$input      = $this->login_as_caller_naming_a_missing_post( $caller, $type, $post, $cap );
		$permission = $this->get_ability_callbacks()['permission_callback'];

		$this->assertFalse( $permission( $input ), 'The permission callback should return false, as for a post the caller cannot write.' );

		$this->assert_refused( $this->run_ability_that_writes_nothing( $input, null === $post ? null : self::$post_ids[ $post ] ), 'A missing post' );
	}

	/**
	 * The permission callback returns false, not the not-found error, for a logged-out user, also
	 * when the post does not exist.
	 *
	 * @ticket 67066
	 */
	public function test_permission_callback_returns_false_for_a_logged_out_user_before_the_post_lookup(): void {
		$permission = $this->get_ability_callbacks()['permission_callback'];

		$this->assertFalse( $permission( $this->build_post_input( REST_TESTS_IMPOSSIBLY_HIGH_NUMBER, 'post' ) ), 'The permission callback should return false.' );
	}

	/**
	 * A post that does not exist when the permission callback runs is not written, also when it
	 * exists by the time the ability would run: the call is refused before that.
	 *
	 * @ticket 67066
	 */
	public function test_post_created_after_the_permission_check_is_not_written(): void {
		// The ID is free once the shared post is deleted, which is rolled back after the test.
		$post_id = self::$post_ids['other:pending'];
		wp_delete_post( $post_id, true );

		add_action(
			'wp_before_execute_ability',
			static function () use ( $post_id ): void {
				self::factory()->post->create(
					array(
						'import_id'   => $post_id,
						'post_author' => self::$user_ids['other'],
					)
				);
			}
		);

		$this->login_as( 'contributor' );
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );

		$fired  = did_action( 'wp_before_execute_ability' );
		$result = $this->run_ability_that_writes_nothing( $this->build_post_input( $post_id, 'post' ), $post_id );

		$this->assert_refused( $result, 'A post that does not exist at the permission check' );
		$this->assertSame( $fired, did_action( 'wp_before_execute_ability' ), 'The action that fires before the ability runs should not fire.' );
	}

	/**
	 * An ID that is not a whole number of at least 1 fails input validation, and called directly,
	 * it is the not-found error.
	 *
	 * @ticket 66706
	 * @dataProvider data_ids_that_are_not_whole_numbers_of_at_least_1
	 *
	 * @param mixed $id The ID.
	 */
	public function test_id_that_is_not_a_whole_number_of_at_least_1_fails_input_validation( $id ): void {
		$post_id = self::$post_ids['admin_post'];
		$input   = $this->build_input(
			array(
				'type' => 'post',
				'id'   => $id,
			)
		);

		$this->login_as( 'administrator' );
		$this->assert_not_found( $this->execute_callback_that_writes_nothing( $input, $post_id ), 'A direct call with an ID that is not a whole number of at least 1' );

		$this->assert_invalid_input( $input, $post_id, 'An ID that is not a whole number of at least 1' );
	}

	/**
	 * Returns keys that are not part of the input, and where they are sent.
	 *
	 * @return array<string, array{0: string|null, 1: string, 2: mixed}> Where the key is sent, or
	 *                                                                  null for the top level, the
	 *                                                                  key, and the value.
	 */
	abstract public static function data_keys_outside_the_allow_list(): array;

	/**
	 * A key outside the allow-list fails input validation.
	 *
	 * @ticket 66706
	 * @dataProvider data_keys_outside_the_allow_list
	 *
	 * @param string|null $location Where the key is sent, or null for the top level.
	 * @param string      $key      The key.
	 * @param mixed       $value    The value.
	 */
	public function test_key_outside_the_allow_list_fails_input_validation( ?string $location, string $key, $value ): void {
		$post_id = self::$post_ids['admin_post'];

		$input = $this->build_post_input( $post_id );
		if ( null === $location ) {
			$input[ $key ] = $value;
		} else {
			$input[ $location ][ $key ] = $value;
		}

		$this->assert_invalid_input( $input, $post_id, 'A key outside the allow-list' );
	}

	/**
	 * A revision, an autosave, an attachment, a post of another exposed or non-exposed type, and a
	 * missing post are not found as a `post`, even by an administrator: the permission callback
	 * returns the not-found error and the call is refused.
	 *
	 * @ticket 66706
	 * @ticket 67066
	 * @dataProvider data_posts_that_are_not_posts
	 *
	 * @param string $post The post, as a fixture name.
	 */
	public function test_post_of_another_type_is_not_found( string $post ): void {
		$post_id = self::$post_ids[ $post ] ?? REST_TESTS_IMPOSSIBLY_HIGH_NUMBER;
		$input   = $this->build_post_input( $post_id, 'post' );

		$this->login_as( 'administrator' );
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );

		$permission = $this->get_ability_callbacks()['permission_callback'];

		$this->assert_not_found( $permission( $input ), 'The permission callback for a post that is not a post' );
		$this->assert_refused( $this->run_ability_that_writes_nothing( $input, $post_id ), 'A post that is not a post' );
	}

	/**
	 * Called directly, a post of a type that is not exposed is not found.
	 *
	 * @ticket 66706
	 */
	public function test_direct_call_for_a_type_that_is_not_exposed_is_not_found(): void {
		register_post_type( 'cw_unexposed', array( 'public' => true ) );
		$post_id = self::factory()->post->create( array( 'post_type' => 'cw_unexposed' ) );

		$this->login_as( 'administrator' );
		$this->assert_not_found( $this->execute_callback_that_writes_nothing( $this->build_post_input( $post_id ), $post_id ), 'A direct call for a type that is not exposed' );
	}

	/**
	 * Returns malformed `where` values for a direct call, or null to send none.
	 *
	 * @return array<string, array{0: array<string, mixed>|null}> The values.
	 */
	public static function data_malformed_where_values(): array {
		return array(
			'no where' => array( null ),
			'no type'  => array( array( 'id' => 1 ) ),
			'no ID'    => array( array( 'type' => 'post' ) ),
		);
	}

	/**
	 * Called directly, a malformed `where` is the not-found error.
	 *
	 * @ticket 66706
	 * @dataProvider data_malformed_where_values
	 *
	 * @param array<string, mixed>|null $where The `where`, or null to send none.
	 */
	public function test_direct_call_with_a_malformed_where_is_not_found( ?array $where ): void {
		$input = $this->build_input( $where );
		if ( null === $where ) {
			unset( $input['where'] );
		}

		$this->login_as( 'administrator' );
		$this->assert_not_found( $this->execute_callback_that_writes_nothing( $input, self::$post_ids['admin_post'] ), 'A direct call with a malformed where' );
	}
}
