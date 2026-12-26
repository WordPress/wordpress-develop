<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-content-ability.php';

/**
 * Base test case for the abilities that write content: core/content-create,
 * core/content-update, and core/content-delete.
 *
 * @package WordPress
 * @subpackage Abilities API
 */
abstract class WP_Abilities_Content_Write_UnitTestCase extends WP_Abilities_Content_UnitTestCase {

	/**
	 * A GMT date that stays in the future.
	 *
	 * @var string
	 */
	protected const FUTURE_GMT = '2099-06-01T12:00:00';

	/**
	 * The label of the ability under test, set by each test class.
	 *
	 * @var string
	 */
	protected const LABEL = '';

	/**
	 * The annotations of the ability under test, set by each test class.
	 *
	 * @var array<string, bool|null>
	 */
	protected const ANNOTATIONS = array();

	/**
	 * The roles of the matrix tests.
	 *
	 * @var list<string>
	 */
	protected const ROLES = array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' );

	/**
	 * Registers the content abilities and returns the ability under test.
	 *
	 * @return WP_Ability The ability under test.
	 */
	protected function get_registered_ability(): WP_Ability {
		$this->register_abilities();

		$ability = wp_get_ability( static::ABILITY );
		$this->assertInstanceOf( WP_Ability::class, $ability, 'The ability should be registered.' );

		return $ability;
	}

	/**
	 * Runs the ability under test with the given input.
	 *
	 * Registers the content abilities unless the test already did.
	 *
	 * @param mixed $input The ability input.
	 * @return mixed The ability result.
	 */
	protected function run_ability( $input ) {
		$ability = static::ABILITY;

		if ( ! wp_has_ability( $ability ) ) {
			$this->register_abilities();
		}
		$this->assertTrue( wp_has_ability( $ability ), "The {$ability} ability should be registered." );

		return wp_get_ability( $ability )->execute( $input );
	}

	/**
	 * Creates a published post with one revision, keeps the revision as the `revision` fixture,
	 * and returns the ID of the post.
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 * @return int The ID of the post that has the revision.
	 */
	protected static function create_revision_fixture( WP_UnitTest_Factory $factory ): int {
		$post_id = $factory->post->create(
			array(
				'post_author'  => self::$user_ids['administrator'],
				'post_status'  => 'publish',
				'post_content' => 'First version.',
			)
		);
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => 'Second version.',
			)
		);
		self::$post_ids['revision'] = (int) array_key_first( wp_get_post_revisions( $post_id ) );

		return $post_id;
	}

	/**
	 * Takes a snapshot of the stored content: the number of posts per type and status,
	 * revisions included, the number of meta rows and term relationships, and, when a post
	 * is given, the row and meta of that post.
	 *
	 * @param int|null $post_id Optional. The post ID. Default null.
	 * @return array<string, mixed> The snapshot.
	 */
	public static function snapshot( ?int $post_id = null ): array {
		global $wpdb;

		$snapshot = array(
			'posts' => $wpdb->get_results( "SELECT post_type, post_status, COUNT(*) AS total FROM {$wpdb->posts} GROUP BY post_type, post_status ORDER BY post_type, post_status", ARRAY_A ),
			'meta'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta}" ),
			'terms' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships}" ),
		);

		if ( null !== $post_id ) {
			$snapshot['post']      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $post_id ), ARRAY_A );
			$snapshot['post_meta'] = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $post_id ), ARRAY_A );
		}

		return $snapshot;
	}

	/**
	 * Runs the ability and asserts that the call wrote nothing.
	 *
	 * @param mixed    $input   The ability input.
	 * @param int|null $post_id Optional. The ID of the post that should be left as it was.
	 *                          Default null.
	 * @param string   $message Optional. The assertion message. Default 'Nothing should be written.'.
	 * @return mixed The ability result.
	 */
	protected function run_ability_that_writes_nothing( $input, ?int $post_id = null, string $message = 'Nothing should be written.' ) {
		$before = self::snapshot( $post_id );
		$result = $this->run_ability( $input );

		$this->assertSame( $before, self::snapshot( $post_id ), $message );

		return $result;
	}

	/**
	 * Calls the execute callback directly, without input validation or the permission check,
	 * and asserts that the call wrote nothing.
	 *
	 * @param mixed    $input   The ability input.
	 * @param int|null $post_id Optional. The ID of the post that should be left as it was.
	 *                          Default null.
	 * @return mixed The execute callback result.
	 */
	protected function execute_callback_that_writes_nothing( $input, ?int $post_id = null ) {
		$execute = $this->get_ability_callbacks()['execute_callback'];

		$before = self::snapshot( $post_id );
		$result = $execute( $input );

		$this->assertSame( $before, self::snapshot( $post_id ), 'The direct call should write nothing.' );

		return $result;
	}

	/**
	 * Asserts that a result is an error with the given code and status.
	 *
	 * @param mixed  $result  The ability result.
	 * @param string $code    The expected error code.
	 * @param int    $status  The expected error status.
	 * @param string $context What the call was, for the assertion messages.
	 */
	protected function assert_error( $result, string $code, int $status, string $context ): void {
		$this->assertWPError( $result, "{$context}: the call should fail." );
		$this->assertSame( $code, $result->get_error_code(), "{$context}: the error code should be {$code}." );

		$data = $result->get_error_data();
		$this->assertIsArray( $data, "{$context}: the error should carry data." );
		$this->assertSame( $status, $data['status'] ?? null, "{$context}: the error status should be {$status}." );
	}

	/**
	 * Asserts that a result is the error of a call that the permission callback refused.
	 *
	 * @param mixed  $result  The ability result.
	 * @param string $context What the call was, for the assertion messages.
	 */
	protected function assert_refused( $result, string $context ): void {
		$this->assertWPError( $result, "{$context}: the call should fail." );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code(), "{$context}: the permission callback should refuse the call." );
	}

	/**
	 * Asserts that a result is the invalid attribute error for the given attribute.
	 *
	 * @param mixed       $result    The ability result.
	 * @param string      $attribute The attribute name, or the path of a nested key, such as
	 *                               `author.id`.
	 * @param string      $context   What the call was, for the assertion messages.
	 * @param string|null $expected  Optional. The expected message. Default null, which only
	 *                               requires a message.
	 */
	protected function assert_invalid_attribute( $result, string $attribute, string $context, ?string $expected = null ): void {
		$this->assert_error( $result, 'content_invalid_attribute', 400, $context );

		$message = $result->get_error_message();
		if ( null === $expected ) {
			$this->assertNotSame( '', $message, "{$context}: the message should give the reason." );
		} else {
			$this->assertSame( $expected, $message, "{$context}: the message should give the reason." );
		}
		$param = 'data[' . str_replace( '.', '][', $attribute ) . ']';
		$this->assertSame( array( $param => $message ), $result->get_error_data()['params'] ?? array(), "{$context}: the params should hold only the input path of the attribute, with the reason." );
	}

	/**
	 * Asserts that input validation rejects an input of an administrator and that nothing is
	 * written.
	 *
	 * @param mixed    $input   The ability input.
	 * @param int|null $post_id The ID of the post that should be left as it was, or null when
	 *                          the call would create a post.
	 * @param string   $context What the call was, for the assertion messages.
	 */
	protected function assert_invalid_input( $input, ?int $post_id, string $context ): void {
		$this->login_as( 'administrator' );

		$result = $this->run_ability_that_writes_nothing( $input, $post_id, "{$context}: nothing should be written." );

		$this->assertWPError( $result, "{$context}: the call should fail." );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code(), "{$context}: the schema should reject the input." );
	}

	/**
	 * Asserts that a result is the not-found error.
	 *
	 * @param mixed  $result  The ability result.
	 * @param string $context What the call was, for the assertion messages.
	 */
	protected function assert_not_found( $result, string $context ): void {
		$this->assert_error( $result, 'content_not_found', 404, $context );
		$this->assertSame( 'The requested content was not found.', $result->get_error_message(), "{$context}: the message should be the not-found message." );
	}

	/**
	 * Removes the `description` keywords of a schema at every depth.
	 *
	 * @param array<string, mixed> $schema The schema.
	 * @return array<string, mixed> The schema without descriptions.
	 */
	protected function strip_descriptions( array $schema ): array {
		unset( $schema['description'] );
		foreach ( $schema as $key => $value ) {
			if ( is_array( $value ) ) {
				$schema[ $key ] = $this->strip_descriptions( $value );
			}
		}

		return $schema;
	}

	/**
	 * The ability is registered in the content category with its label and annotations.
	 *
	 * @ticket 66706
	 */
	public function test_registers_the_ability(): void {
		$ability = $this->get_registered_ability();

		$this->assertSame( static::LABEL, $ability->get_label(), 'The ability should have its label.' );
		$this->assertSame( 'content', $ability->get_category(), 'The ability should use the content category.' );
		$this->assertTrue( $ability->get_meta_item( 'public', false ), 'The ability should be marked public.' );
		$this->assertSameSetsWithIndex( static::ANNOTATIONS, $ability->get_meta_item( 'annotations', array() ), 'The ability should have its annotations.' );
	}

	/**
	 * The ability is not registered when no post type is exposed to abilities.
	 *
	 * @ticket 66706
	 */
	public function test_is_not_registered_without_exposed_post_types(): void {
		foreach ( array( 'post', 'page' ) as $post_type ) {
			get_post_type_object( $post_type )->show_in_abilities = false;
		}

		$this->register_abilities();

		$ability = static::ABILITY;

		$this->assertFalse( wp_has_ability( $ability ), "The {$ability} ability should not be registered without an exposed post type." );
	}

	/**
	 * Returns inputs for which the permission callback returns false, even for an administrator.
	 *
	 * @return array<string, array{0: mixed}> The inputs.
	 */
	abstract public static function data_inputs_refused_by_the_permission_callback(): array;

	/**
	 * The permission callback returns false for missing or malformed input, and for input that
	 * names a post type that is not exposed to abilities.
	 *
	 * @ticket 66706
	 * @dataProvider data_inputs_refused_by_the_permission_callback
	 *
	 * @param mixed $input The input.
	 */
	public function test_permission_callback_returns_false_for_malformed_or_unexposed_input( $input ): void {
		$this->login_as( 'administrator' );

		$permission = $this->get_ability_callbacks()['permission_callback'];

		$this->assertFalse( $permission( $input ), 'The permission callback should return false.' );
	}

	/**
	 * Builds the input of a call on a post of type `post`, made by an author or a contributor.
	 *
	 * @param string $role The role: `author` for a call an author may make, or `contributor`
	 *                     for a call a contributor may not make.
	 * @return array<string, mixed> The input.
	 */
	abstract protected function build_call_input( string $role ): array;

	/**
	 * Returns users that the permission callback refuses.
	 *
	 * @return array<string, array{0: string|null}> The role, or null to stay logged out.
	 */
	public static function data_users_refused_by_the_permission_callback(): array {
		return array(
			'logged out' => array( null ),
			'subscriber' => array( 'subscriber' ),
		);
	}

	/**
	 * A logged-out user and a subscriber are refused before the ability runs.
	 *
	 * @ticket 66706
	 * @dataProvider data_users_refused_by_the_permission_callback
	 *
	 * @param string|null $role The role to log in as, or null to stay logged out.
	 */
	public function test_permission_callback_refuses_a_logged_out_user_and_a_subscriber( ?string $role ): void {
		if ( null !== $role ) {
			$this->login_as( $role );
		}

		$input = $this->build_call_input( 'contributor' );

		$this->assert_refused( $this->run_ability_that_writes_nothing( $input, $input['where']['id'] ?? null ), 'A logged-out user or a subscriber' );
	}

	/**
	 * The permission callback returns true for a call the user may make.
	 *
	 * @ticket 66706
	 */
	public function test_permission_callback_returns_true_for_a_call_the_user_may_make(): void {
		$this->login_as( 'author' );

		$permission = $this->get_ability_callbacks()['permission_callback'];

		$this->assertTrue( $permission( $this->build_call_input( 'author' ) ), 'The permission callback should return true.' );
	}

	/**
	 * A permission result that a filter turns into a grant is the final permission decision:
	 * the call runs without a second capability check.
	 *
	 * @ticket 66706
	 */
	public function test_permission_result_granted_by_a_filter_is_final(): void {
		$this->login_as( 'contributor' );

		$input   = $this->build_call_input( 'contributor' );
		$post_id = $input['where']['id'] ?? null;
		$this->assert_refused( $this->run_ability( $input ), 'Precondition: a call without the filter' );

		add_filter( 'wp_ability_permission_result', '__return_true' );

		$before = self::snapshot( $post_id );

		$this->assertIsArray( $this->run_ability( $input ), 'A call granted by a filter should succeed.' );
		$this->assertNotSame( $before, self::snapshot( $post_id ), 'A call granted by a filter should write the post.' );
	}

	/**
	 * A post type whose `show_in_abilities` is turned off after registration cannot be written.
	 *
	 * @ticket 66706
	 */
	public function test_type_no_longer_exposed_cannot_be_written(): void {
		$this->login_as( 'administrator' );
		$callbacks = $this->get_ability_callbacks();

		get_post_type_object( 'post' )->show_in_abilities = false;

		$input   = $this->build_call_input( 'contributor' );
		$post_id = $input['where']['id'] ?? null;
		$before  = self::snapshot( $post_id );

		$this->assert_refused( $this->run_ability( $input ), 'A regular call for a type that is no longer exposed' );
		$this->assert_not_found( $callbacks['execute_callback']( $input ), 'A direct call for a type that is no longer exposed' );
		$this->assertSame( $before, self::snapshot( $post_id ), 'Nothing should be written.' );
	}

	/**
	 * The ability is not registered when every exposed post type is limited to other abilities.
	 *
	 * @ticket 66844
	 */
	public function test_is_not_registered_when_every_post_type_is_limited_to_other_abilities(): void {
		foreach ( array( 'post', 'page' ) as $post_type ) {
			get_post_type_object( $post_type )->allowed_abilities = array( 'core/content-query' );
		}

		$this->register_abilities();

		$ability = static::ABILITY;

		$this->assertFalse( wp_has_ability( $ability ), "The {$ability} ability should not be registered without a post type it can use." );
		$this->assertTrue( wp_has_ability( 'core/content-query' ), 'The query ability should still be registered.' );
	}

	/**
	 * A post type limited to other abilities after registration cannot be written, not even
	 * through a direct call to the execute callback.
	 *
	 * @ticket 66844
	 */
	public function test_type_limited_to_other_abilities_cannot_be_written(): void {
		$this->login_as( 'administrator' );
		$callbacks = $this->get_ability_callbacks();

		get_post_type_object( 'post' )->allowed_abilities = array( 'core/content-query', 'acme/other' );

		$input   = $this->build_call_input( 'contributor' );
		$post_id = $input['where']['id'] ?? null;
		$before  = self::snapshot( $post_id );

		$this->assert_refused( $this->run_ability( $input ), 'A regular call for a type limited to other abilities' );
		$this->assert_not_found( $callbacks['execute_callback']( $input ), 'A direct call for a type limited to other abilities' );
		$this->assertSame( $before, self::snapshot( $post_id ), 'Nothing should be written.' );
	}

	/**
	 * A post type limited to the ability under test can be written by it.
	 *
	 * @ticket 66844
	 */
	public function test_type_limited_to_the_ability_can_be_written(): void {
		get_post_type_object( 'post' )->allowed_abilities = array( static::ABILITY, 'core/content-query' );

		$this->login_as( 'author' );

		$result = $this->run_ability( $this->build_call_input( 'author' ) );

		$this->assertIsArray( $result, 'A call on a type limited to the ability should succeed.' );
	}

	/**
	 * The current user is checked at each call, also on the same instance.
	 *
	 * @ticket 66706
	 */
	public function test_each_call_checks_the_current_user(): void {
		$first_input   = $this->build_call_input( 'author' );
		$second_input  = $this->build_call_input( 'contributor' );
		$first_post_id = $first_input['where']['id'] ?? null;

		$this->login_as( 'author' );
		$first_before = self::snapshot( $first_post_id );
		$first        = $this->run_ability( $first_input );

		$this->login_as( 'contributor' );
		$second = $this->run_ability_that_writes_nothing( $second_input, $second_input['where']['id'] ?? null, 'The second call should write nothing.' );

		$this->assertIsArray( $first, 'The first call as an author should succeed.' );
		$this->assertNotSame( $first_before, self::snapshot( $first_post_id ), 'The first call should write the post.' );
		$this->assert_refused( $second, 'The second call as a contributor' );
	}
}
