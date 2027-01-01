<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-content-existing-post-ability.php';

/**
 * Tests for the core/content-delete ability shipped with the Abilities API.
 *
 * @covers WP_Abilities_Content
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreContentDeleteAbility extends WP_Abilities_Content_Existing_Post_UnitTestCase {

	/**
	 * The name of the ability under test.
	 *
	 * @var string
	 */
	protected const ABILITY = 'core/content-delete';

	/**
	 * The label of the ability under test.
	 *
	 * @var string
	 */
	protected const LABEL = 'Delete Content';

	/**
	 * The annotations of the ability under test.
	 *
	 * @var array<string, bool|null>
	 */
	protected const ANNOTATIONS = array(
		'readonly'    => false,
		'destructive' => true,
		'idempotent'  => true,
		'open_world'  => null,
	);

	/**
	 * The input that the shared tests send next to `where`.
	 *
	 * @var array<string, mixed>
	 */
	protected const OTHER_INPUT = array( 'permanent' => true );

	/**
	 * Builds the input that deletes a post.
	 *
	 * @param int       $post_id   The post ID.
	 * @param bool|null $permanent The `permanent` value, or null to send none.
	 * @return array<string, mixed> The input.
	 */
	private function delete_input( int $post_id, ?bool $permanent = null ): array {
		$input = array( 'where' => $this->build_where( $post_id ) );
		if ( null !== $permanent ) {
			$input['permanent'] = $permanent;
		}

		return $input;
	}

	/**
	 * Asserts that a post was moved to the Trash and the result says so.
	 *
	 * @param mixed  $result  The ability result.
	 * @param int    $post_id The post ID.
	 * @param string $context What the call was, for the assertion messages.
	 */
	private function assert_trashed( $result, int $post_id, string $context ): void {
		$this->assertSame( array( 'outcome' => 'trashed' ), $result, "{$context}: the outcome should be trashed." );
		$this->assertSame( 'trash', get_post_status( $post_id ), "{$context}: the post should be in the Trash." );
	}

	/**
	 * Asserts that a post was deleted permanently and the result says so.
	 *
	 * @param mixed  $result  The ability result.
	 * @param int    $post_id The post ID.
	 * @param string $context What the call was, for the assertion messages.
	 */
	private function assert_deleted( $result, int $post_id, string $context ): void {
		$this->assertSame( array( 'outcome' => 'deleted' ), $result, "{$context}: the outcome should be deleted." );
		$this->assertNull( get_post( $post_id ), "{$context}: the post should no longer exist." );
	}

	/**
	 * The input schema takes `where`, with the post type and ID, and `permanent`.
	 *
	 * @ticket 66706
	 */
	public function test_input_schema(): void {
		$schema = $this->get_registered_ability()->get_input_schema();

		$this->assertSame( 'object', $schema['type'], 'The input should be an object.' );
		$this->assertFalse( $schema['additionalProperties'], 'The input should reject unknown keys.' );
		$this->assertSame( array( 'where' ), $schema['required'], 'The input should require where.' );
		$this->assertSame( array( 'where', 'permanent' ), array_keys( $schema['properties'] ), 'The input should take where and permanent.' );
		$this->assertSame( 'boolean', $schema['properties']['permanent']['type'], 'Permanent should be a boolean.' );

		$update_where = wp_get_ability( 'core/content-update' )->get_input_schema()['properties']['where'];

		$this->assertSame( $this->strip_descriptions( $update_where ), $this->strip_descriptions( $schema['properties']['where'] ), 'The where should be the same as on update.' );
	}

	/**
	 * The output holds the outcome only.
	 *
	 * @ticket 66706
	 */
	public function test_output_schema(): void {
		$schema = $this->get_registered_ability()->get_output_schema();

		$this->assertSame( 'object', $schema['type'], 'The output should be an object.' );
		$this->assertFalse( $schema['additionalProperties'], 'The output should not take unknown keys.' );
		$this->assertSame( array( 'outcome' ), $schema['required'], 'The output should require the outcome.' );
		$this->assertSame( array( 'outcome' ), array_keys( $schema['properties'] ), 'The output should hold the outcome only.' );
		$this->assertSame( 'string', $schema['properties']['outcome']['type'], 'The outcome should be a string.' );
		$this->assertSame( array( 'trashed', 'deleted' ), $schema['properties']['outcome']['enum'], 'The outcome should be one of trashed and deleted.' );
	}

	/**
	 * A page is deleted permanently with `permanent`.
	 *
	 * @ticket 66706
	 */
	public function test_deletes_a_page_permanently(): void {
		$post_id = self::$post_ids['admin_page'];

		$this->login_as( 'administrator' );

		$this->assert_deleted( $this->run_ability( $this->delete_input( $post_id, true ) ), $post_id, 'Deleting a page permanently' );
	}

	/**
	 * Returns the cases of the capability matrix that a role may delete and that are not in the
	 * Trash.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The cases.
	 */
	public static function data_posts_outside_the_trash_a_role_may_delete(): array {
		return array_filter(
			self::data_posts_a_role_may_write(),
			static function ( array $test_case ): bool {
				return ! str_starts_with( $test_case[2], 'trash_' );
			}
		);
	}

	/**
	 * Returns the cases of the capability matrix that a role may delete and that are in the Trash.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The cases.
	 */
	public static function data_posts_in_the_trash_a_role_may_delete(): array {
		return array_filter(
			self::data_posts_a_role_may_write(),
			static function ( array $test_case ): bool {
				return str_starts_with( $test_case[2], 'trash_' );
			}
		);
	}

	/**
	 * Each role may delete permanently the posts it may delete, in any status, the Trash included.
	 *
	 * @ticket 66706
	 * @dataProvider data_posts_a_role_may_write
	 *
	 * @param string $role   The role to delete as.
	 * @param string $owner  The role of the author of the post, or `other`.
	 * @param string $status The matrix status of the post.
	 */
	public function test_role_may_delete_permanently_a_post_it_may_delete( string $role, string $owner, string $status ): void {
		$post_id = self::$post_ids[ "{$owner}:{$status}" ];

		$this->login_as( $role );

		$this->assert_deleted( $this->run_ability( $this->delete_input( $post_id, true ) ), $post_id, 'Deleting a post the role may delete' );
	}

	/**
	 * Each role may move to the Trash the posts it may delete.
	 *
	 * @ticket 66706
	 * @dataProvider data_posts_outside_the_trash_a_role_may_delete
	 *
	 * @param string $role   The role to delete as.
	 * @param string $owner  The role of the author of the post, or `other`.
	 * @param string $status The matrix status of the post.
	 */
	public function test_role_may_trash_a_post_it_may_delete( string $role, string $owner, string $status ): void {
		$post_id = self::$post_ids[ "{$owner}:{$status}" ];

		$this->login_as( $role );

		$this->assert_trashed( $this->run_ability( $this->delete_input( $post_id ) ), $post_id, 'Trashing a post the role may delete' );
	}

	/**
	 * `permanent` set to false also moves a post to the Trash.
	 *
	 * @ticket 66706
	 */
	public function test_permanent_set_to_false_trashes_a_post(): void {
		$post_id = self::$post_ids['administrator:publish'];

		$this->login_as( 'administrator' );

		$this->assert_trashed( $this->run_ability( $this->delete_input( $post_id, false ) ), $post_id, 'Deleting a post with permanent set to false' );
	}

	/**
	 * Trashing a post that is already in the Trash is the 410 error, and asks for `permanent`.
	 *
	 * @ticket 66706
	 * @dataProvider data_posts_in_the_trash_a_role_may_delete
	 *
	 * @param string $role   The role to delete as.
	 * @param string $owner  The role of the author of the post, or `other`.
	 * @param string $status The matrix status of the post.
	 */
	public function test_trashing_a_post_in_the_trash_fails( string $role, string $owner, string $status ): void {
		$post_id = self::$post_ids[ "{$owner}:{$status}" ];

		$this->login_as( $role );

		$result = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id ), $post_id );

		$this->assert_error( $result, 'content_already_trashed', 410, 'Trashing a trashed post the role may delete' );
		$this->assertSame( 'The item is already in the Trash. Set `permanent` to true to delete it.', $result->get_error_message(), 'The message should be the already-trashed message.' );
	}

	/**
	 * Each role is refused for the posts it may not delete, whatever their status, and nothing is
	 * written. The permission callback does not read `permanent`, so a trash covers both.
	 *
	 * @ticket 66706
	 * @dataProvider data_posts_a_role_may_not_write
	 *
	 * @param string $role   The role to delete as.
	 * @param string $owner  The role of the author of the post, or `other`.
	 * @param string $status The matrix status of the post.
	 */
	public function test_role_is_refused_for_a_post_it_may_not_delete( string $role, string $owner, string $status ): void {
		$post_id = self::$post_ids[ "{$owner}:{$status}" ];

		$this->login_as( $role );

		$result = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id ), $post_id );

		$this->assert_refused( $result, 'Trashing a post the role may not delete' );
	}

	/**
	 * A user who may edit a post but not delete it is refused.
	 *
	 * @ticket 66706
	 */
	public function test_user_who_may_edit_but_not_delete_a_post_is_refused(): void {
		$post_id = self::$post_ids['author:publish'];

		$this->login_as( 'author' );
		wp_get_current_user()->add_cap( 'delete_published_posts', false );

		$this->assertTrue( current_user_can( 'edit_post', $post_id ), 'Precondition: the author should be able to edit their published post.' );
		$this->assertFalse( current_user_can( 'delete_post', $post_id ), 'Precondition: the author should not be able to delete their published post.' );

		$result = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id ), $post_id, 'A refused trash should write nothing.' );

		$this->assert_refused( $result, 'Trashing a post the user may edit but not delete' );
	}

	/**
	 * Attachments are not exposed by the content abilities, although their post type has
	 * `show_in_abilities` on: the media abilities handle them. Neither a trash nor a permanent
	 * delete reaches them.
	 *
	 * @ticket 66719
	 */
	public function test_attachments_cannot_be_deleted(): void {
		$post_id = self::$post_ids['attachment'];

		$this->assertTrue( get_post_type_object( 'attachment' )->show_in_abilities, 'Precondition: the attachment post type should have show_in_abilities on.' );

		$this->assert_invalid_input( $this->delete_input( $post_id ), $post_id, 'Trashing an attachment' );
		$this->assert_invalid_input( $this->delete_input( $post_id, true ), $post_id, 'Deleting an attachment permanently' );
	}

	/**
	 * A post that cannot be moved to the Trash is not deleted in its place: the call fails
	 * and asks for `permanent`, which then deletes the post.
	 *
	 * Attachments only support the Trash when `MEDIA_TRASH` is on, so the test lets every
	 * ability use them.
	 *
	 * @ticket 66706
	 */
	public function test_post_without_trash_support_needs_permanent(): void {
		$post_id = self::$post_ids['attachment'];

		get_post_type_object( 'attachment' )->allowed_abilities = null;

		$this->login_as( 'administrator' );

		$this->assertFalse( MEDIA_TRASH, 'Precondition: attachments should not support the Trash.' );

		$result = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id ), $post_id, 'A post without Trash support should be left as it was.' );

		$this->assert_error( $result, 'content_trash_not_supported', 501, 'Trashing a post without Trash support' );
		$this->assertSame( 'The item does not support trashing. Set `permanent` to true to delete it.', $result->get_error_message(), 'The message should ask for a permanent delete.' );

		$this->assert_deleted( $this->run_ability( $this->delete_input( $post_id, true ) ), $post_id, 'Deleting a post without Trash support permanently' );
	}

	/**
	 * Without a Trash, a post is not deleted in its place: the call fails and asks for
	 * `permanent`, which then deletes the post.
	 *
	 * The Trash can only be turned off with `EMPTY_TRASH_DAYS`, which is defined before the
	 * tests run, so the test runs only when the test configuration sets it to 0.
	 *
	 * @ticket 66706
	 */
	public function test_post_without_trash_needs_permanent(): void {
		if ( EMPTY_TRASH_DAYS > 0 ) {
			$this->markTestSkipped( 'The Trash is enabled: set EMPTY_TRASH_DAYS to 0 to run this test.' );
		}

		$post_id = self::$post_ids['admin_post'];

		$this->login_as( 'administrator' );

		$result = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id ), $post_id, 'A post without a Trash should be left as it was.' );

		$this->assert_error( $result, 'content_trash_not_supported', 501, 'Trashing a post without a Trash' );
		$this->assertSame( 'The Trash is disabled on this site. Set `permanent` to true to delete the item.', $result->get_error_message(), 'The message should ask for a permanent delete.' );

		$this->assert_deleted( $this->run_ability( $this->delete_input( $post_id, true ) ), $post_id, 'Deleting a post without a Trash permanently' );
	}

	/**
	 * An editor may delete neither the front page, the posts page, nor the privacy policy page.
	 *
	 * @ticket 66706
	 * @dataProvider data_special_pages
	 *
	 * @param string $page The page, as a fixture name.
	 */
	public function test_editor_cannot_delete_a_special_page( string $page ): void {
		$this->set_special_pages();
		$post_id = self::$post_ids[ $page ];

		$this->login_as( 'editor' );

		$trash     = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id ), $post_id, 'A refused trash should write nothing.' );
		$permanent = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id, true ), $post_id, 'A refused permanent delete should write nothing.' );

		$this->assert_refused( $trash, 'An editor trashing a special page' );
		$this->assert_refused( $permanent, 'An editor deleting a special page' );
	}

	/**
	 * Logs in as the administrator and, on multisite, makes them a super admin.
	 *
	 * @return string Who the user is, for the assertion messages.
	 */
	private function login_as_administrator_or_super_admin(): string {
		$user = 'An administrator';
		if ( is_multisite() ) {
			grant_super_admin( self::$user_ids['administrator'] );
			$user = 'A super admin';
		}

		$this->login_as( 'administrator' );

		return $user;
	}

	/**
	 * On a single site an administrator, and on multisite a super admin, may move the special
	 * pages to the Trash.
	 *
	 * @ticket 66706
	 * @dataProvider data_special_pages
	 *
	 * @param string $page The page, as a fixture name.
	 */
	public function test_administrator_or_super_admin_can_trash_a_special_page( string $page ): void {
		$this->set_special_pages();
		$post_id = self::$post_ids[ $page ];

		$user = $this->login_as_administrator_or_super_admin();

		$this->assert_trashed( $this->run_ability( $this->delete_input( $post_id ) ), $post_id, "{$user} trashing a special page" );
	}

	/**
	 * On a single site an administrator, and on multisite a super admin, may delete the special
	 * pages permanently.
	 *
	 * The page is not trashed before the permanent delete: trashing the front page or the posts
	 * page clears the option that makes it special.
	 *
	 * @ticket 66706
	 * @dataProvider data_special_pages
	 *
	 * @param string $page The page, as a fixture name.
	 */
	public function test_administrator_or_super_admin_can_delete_a_special_page_permanently( string $page ): void {
		$this->set_special_pages();
		$post_id = self::$post_ids[ $page ];

		$user = $this->login_as_administrator_or_super_admin();

		$this->assert_deleted( $this->run_ability( $this->delete_input( $post_id, true ) ), $post_id, "{$user} deleting a special page" );
	}

	/**
	 * On multisite, a site administrator may move the front page and the posts page to the Trash.
	 *
	 * @group ms-required
	 *
	 * @ticket 66706
	 * @dataProvider data_special_pages_other_than_the_privacy_policy_page
	 *
	 * @param string $page The page, as a fixture name.
	 */
	public function test_site_administrator_can_trash_the_front_page_and_the_posts_page_on_multisite( string $page ): void {
		$this->set_special_pages();
		$post_id = self::$post_ids[ $page ];

		$this->login_as( 'administrator' );

		$this->assert_trashed( $this->run_ability( $this->delete_input( $post_id ) ), $post_id, 'A site administrator trashing a special page' );
	}

	/**
	 * On multisite, a site administrator may not move the privacy policy page to the Trash, which
	 * needs `manage_privacy_options`.
	 *
	 * @group ms-required
	 *
	 * @ticket 66706
	 */
	public function test_site_administrator_cannot_trash_the_privacy_policy_page_on_multisite(): void {
		$this->set_special_pages();
		$post_id = self::$post_ids['privacy_page'];

		$this->login_as( 'administrator' );

		$result = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id ), $post_id );

		$this->assert_refused( $result, 'A site administrator trashing the privacy policy page' );
	}

	/**
	 * Returns values for the pre-trash and pre-delete filters that stop the operation.
	 *
	 * @return array<string, array{0: bool, 1: mixed}> The cases.
	 */
	public static function data_operations_that_are_stopped(): array {
		return array(
			'trash, false'                    => array( false, false ),
			'trash, truthy without trashing'  => array( false, true ),
			'delete, false'                   => array( true, false ),
			'delete, truthy without deleting' => array( true, true ),
		);
	}

	/**
	 * When the trash or delete call fails or does not act, the result is the 500 error, which
	 * names the operation that failed, and the post is left as it was.
	 *
	 * @ticket 66706
	 * @dataProvider data_operations_that_are_stopped
	 *
	 * @param bool  $permanent Whether the delete is permanent.
	 * @param mixed $value     The value that the pre-trash or pre-delete filter returns.
	 */
	public function test_operation_that_does_not_act_is_an_error( bool $permanent, $value ): void {
		$post_id = self::$post_ids['admin_post'];

		add_filter(
			$permanent ? 'pre_delete_post' : 'pre_trash_post',
			static function () use ( $value ) {
				return $value;
			}
		);

		$this->login_as( 'administrator' );

		$result = $this->run_ability_that_writes_nothing( $this->delete_input( $post_id, $permanent ), $post_id );

		$this->assert_error( $result, 'content_delete_failed', 500, 'An operation that does not act' );
		$this->assertSame( $permanent ? 'The item could not be deleted.' : 'The item could not be moved to the Trash.', $result->get_error_message(), 'The message should name the operation that failed.' );
	}

	/**
	 * Returns keys that are not part of the input, and where they are sent.
	 *
	 * @return array<string, array{0: string|null, 1: string, 2: mixed}> The cases.
	 */
	public static function data_keys_outside_the_allow_list(): array {
		return array(
			'force'        => array( null, 'force', true ),
			'ID'           => array( null, 'ID', 1 ),
			'where status' => array( 'where', 'status', 'trash' ),
			'where ID'     => array( 'where', 'ID', 1 ),
		);
	}
}
