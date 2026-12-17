<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-media-item-ability.php';

/**
 * Tests for the core/media-delete ability.
 *
 * @covers WP_Abilities_Media
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreMediaDeleteAbility extends WP_Abilities_Media_Item_UnitTestCase {

	/**
	 * The name of the ability under test.
	 *
	 * @var string
	 */
	protected const ABILITY = 'core/media-delete';

	/**
	 * The message of a call that cannot trash.
	 *
	 * @var string
	 */
	private const TRASH_NOT_SUPPORTED = 'The Trash is disabled for media on this site. Set `permanent` to true to delete the attachment.';

	/**
	 * The message of a deletion Core did not carry out.
	 *
	 * @var string
	 */
	private const DELETE_FAILED = 'The attachment could not be deleted.';

	/**
	 * The message of a move to the Trash Core did not carry out.
	 *
	 * @var string
	 */
	private const TRASH_FAILED = 'The attachment could not be moved to the Trash.';

	/**
	 * Creates the shared fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::create_shared_fixtures( $factory );
	}

	/**
	 * Returns a delete input for a shared attachment.
	 *
	 * @param string    $attachment The attachment, as a fixture name.
	 * @param bool|null $permanent  Optional. The `permanent` value, or null to leave it out. Default null.
	 * @return array<string, mixed> The input.
	 */
	private function delete_input( string $attachment, ?bool $permanent = null ): array {
		$input = array( 'where' => array( 'id' => self::$post_ids[ $attachment ] ?? REST_TESTS_IMPOSSIBLY_HIGH_NUMBER ) );

		if ( null !== $permanent ) {
			$input['permanent'] = $permanent;
		}

		return $input;
	}

	/**
	 * Returns the `permanent` values that ask for the Trash.
	 *
	 * @return array<string, array{permanent: bool|null}> The values, null for a missing key.
	 */
	public static function data_trash_requests(): array {
		return array(
			'false'   => array( false ),
			'missing' => array( null ),
		);
	}

	/**
	 * Returns an input for the given `where` value.
	 *
	 * @param array<string, mixed> $where The `where` value.
	 * @return array<string, mixed> The input.
	 */
	protected function build_input( array $where ): array {
		return array(
			'where'     => $where,
			'permanent' => true,
		);
	}

	/**
	 * The ability is registered with its label, category, meta and annotations.
	 *
	 * @ticket 66719
	 */
	public function test_registers_the_delete_ability(): void {
		$this->assert_registration( 'Delete Media', false, true, true );
	}

	/**
	 * The input takes the attachment ID and the permanent flag, and the output is the outcome.
	 *
	 * @ticket 66719
	 */
	public function test_schemas(): void {
		$this->register_abilities();
		$ability = wp_get_ability( self::ABILITY );
		$input   = $ability->get_input_schema();
		$output  = $ability->get_output_schema();

		$this->assert_object_schema( $input, array( 'where' ), array( 'where', 'permanent' ), 'The input schema' );
		$this->assert_where_id_schema( $input['properties']['where'] );
		$this->assert_object_schema( $output, array( 'outcome' ), array( 'outcome' ), 'The output schema' );
		$this->assertSame( array( 'deleted', 'trashed' ), $output['properties']['outcome']['enum'] ?? null, 'The outcome should be deleted or trashed.' );
	}

	/**
	 * Returns keys that are not part of the input, and where they are sent.
	 *
	 * @return array<string, array{location: string|null, key: string, value: mixed}> The cases.
	 */
	public static function data_keys_outside_the_allow_list(): array {
		return array(
			'force'        => array( null, 'force', true ),
			'where status' => array( 'where', 'status', 'trash' ),
		);
	}

	/**
	 * A key outside the allow-list fails input validation, and nothing is deleted.
	 *
	 * @ticket 66719
	 * @dataProvider data_keys_outside_the_allow_list
	 *
	 * @param string|null $location Where the key is sent, or null for the top level.
	 * @param string      $key      The key.
	 * @param mixed       $value    The value.
	 */
	public function test_key_outside_the_allow_list_fails_input_validation( ?string $location, string $key, $value ): void {
		$this->login_as( 'administrator' );
		$this->register_abilities();

		$input = $this->delete_input( 'unattached', true );
		if ( null === $location ) {
			$input[ $key ] = $value;
		} else {
			$input[ $location ][ $key ] = $value;
		}

		$before = $this->snapshot( self::$post_ids['unattached'] );

		$this->assert_invalid_input( $this->run_ability( $input ), 'A key outside the allow-list' );
		$this->assertSame( $before, $this->snapshot( self::$post_ids['unattached'] ), 'Nothing should be written.' );
	}

	/**
	 * The lookup comes before the Trash checks.
	 *
	 * @ticket 66719
	 */
	public function test_lookup_comes_first(): void {
		$this->login_as( 'contributor' );
		$this->register_abilities();
		$this->force_permission();

		$this->assert_not_found( $this->run_ability( $this->delete_input( 'missing' ) ), 'A trash request for a missing attachment' );
	}

	/**
	 * Returns attachments of every status.
	 *
	 * @return array<string, array{attachment: string}> The attachments, as fixture names.
	 */
	public static function data_attachments_of_every_status(): array {
		return array(
			'inherit' => array( 'unattached' ),
			'private' => array( 'private' ),
			'trashed' => array( 'trashed' ),
		);
	}

	/**
	 * A permanent deletion removes the attachment whatever its status.
	 *
	 * @ticket 66719
	 * @dataProvider data_attachments_of_every_status
	 *
	 * @param string $attachment The attachment, as a fixture name.
	 */
	public function test_permanent_deletion( string $attachment ): void {
		$this->login_as( 'administrator' );
		$this->register_abilities();

		$this->assertSame( array( 'outcome' => 'deleted' ), $this->run_ability( $this->delete_input( $attachment, true ) ), 'The outcome should be deleted.' );
		$this->assertNull( get_post( self::$post_ids[ $attachment ] ), 'The attachment should no longer exist.' );
	}

	/**
	 * A permanent deletion removes the stored file and its sub-sizes.
	 *
	 * @ticket 66719
	 * @requires extension gd
	 */
	public function test_permanent_deletion_removes_the_files(): void {
		$id    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$file  = get_attached_file( $id );
		$sizes = wp_get_attachment_metadata( $id )['sizes'] ?? array();

		$this->assertFileExists( $file, 'The stored file should exist before the deletion.' );

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$this->assertSame(
			array( 'outcome' => 'deleted' ),
			$this->run_ability(
				array(
					'where'     => array( 'id' => $id ),
					'permanent' => true,
				)
			),
			'The outcome should be deleted.'
		);
		$this->assertNull( get_post( $id ), 'The attachment should no longer exist.' );
		$this->assertFileDoesNotExist( $file, 'The stored file should be removed.' );

		foreach ( $sizes as $name => $size ) {
			$this->assertFileDoesNotExist( dirname( $file ) . '/' . $size['file'], "The {$name} sub-size {$size['file']} should be removed." );
		}
	}

	/**
	 * When the site cannot trash attachments, a trash request is refused and nothing is
	 * deleted.
	 *
	 * @ticket 66719
	 * @dataProvider data_trash_requests
	 *
	 * @param bool|null $permanent The `permanent` value, null for a missing key.
	 */
	public function test_trash_not_supported( ?bool $permanent ): void {
		$this->assertFalse( MEDIA_TRASH, 'The test expects the default MEDIA_TRASH value.' );

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$before = $this->snapshot( self::$post_ids['unattached'] );
		$result = $this->run_ability( $this->delete_input( 'unattached', $permanent ) );

		$this->assert_error( $result, 'media_trash_not_supported', 501, 'A trash request' );
		$this->assert_error_message( $result, self::TRASH_NOT_SUPPORTED, 'A trash request' );
		$this->assertSame( $before, $this->snapshot( self::$post_ids['unattached'] ), 'Nothing should change.' );
	}

	/**
	 * When the site cannot trash attachments, a trash request for a trashed attachment is
	 * refused as unsupported, before the Trash state is read.
	 *
	 * @ticket 66719
	 */
	public function test_trash_not_supported_comes_before_already_trashed(): void {
		$this->assertFalse( MEDIA_TRASH, 'The test expects the default MEDIA_TRASH value.' );

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$this->assert_error( $this->run_ability( $this->delete_input( 'trashed' ) ), 'media_trash_not_supported', 501, 'A trash request for a trashed attachment' );
		$this->assertSame( 'trash', get_post( self::$post_ids['trashed'] )->post_status, 'The attachment should stay in the Trash.' );
	}

	/**
	 * When the site can trash attachments, a trash request moves the attachment to the Trash.
	 *
	 * @ticket 66719
	 * @dataProvider data_trash_requests
	 *
	 * @param bool|null $permanent The `permanent` value, null for a missing key.
	 */
	public function test_trash_request_moves_the_attachment_to_the_trash( ?bool $permanent ): void {
		$this->skip_unless_media_trash();

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$this->assertSame( array( 'outcome' => 'trashed' ), $this->run_ability( $this->delete_input( 'unattached', $permanent ) ), 'The outcome should be trashed.' );
		$this->assertSame( 'trash', get_post_status( self::$post_ids['unattached'] ), 'The attachment should be in the Trash.' );
	}

	/**
	 * When the site can trash attachments, a trash request for a trashed attachment is refused
	 * and the attachment stays in the Trash.
	 *
	 * @ticket 66719
	 */
	public function test_trash_request_for_a_trashed_attachment_is_refused(): void {
		$this->skip_unless_media_trash();

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$before = $this->snapshot( self::$post_ids['trashed'] );
		$result = $this->run_ability( $this->delete_input( 'trashed' ) );

		$this->assert_error( $result, 'media_already_trashed', 410, 'A trash request for a trashed attachment' );
		$this->assert_error_message( $result, 'The attachment is already in the Trash. Set `permanent` to true to delete it.', 'A trash request for a trashed attachment' );
		$this->assertSame( $before, $this->snapshot( self::$post_ids['trashed'] ), 'Nothing should change.' );
	}

	/**
	 * Skips the test unless the site can trash attachments.
	 */
	private function skip_unless_media_trash(): void {
		if ( ! MEDIA_TRASH || EMPTY_TRASH_DAYS < 1 ) {
			$this->markTestSkipped( 'The Trash is disabled for media: set MEDIA_TRASH to true and EMPTY_TRASH_DAYS above 0 to run this test.' );
		}
	}

	/**
	 * When a filter makes Core skip the permanent deletion, the call fails and the attachment
	 * stays.
	 *
	 * @ticket 66719
	 */
	public function test_skipped_deletion_fails(): void {
		add_filter( 'pre_delete_attachment', '__return_false' );

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$result = $this->run_ability( $this->delete_input( 'unattached', true ) );

		$this->assert_error( $result, 'media_delete_failed', 500, 'A skipped deletion' );
		$this->assert_error_message( $result, self::DELETE_FAILED, 'A skipped deletion' );
		$this->assertInstanceOf( WP_Post::class, get_post( self::$post_ids['unattached'] ), 'The attachment should still exist.' );
	}

	/**
	 * When the site can trash attachments and a filter makes Core skip the move to the Trash,
	 * the call fails and the attachment stays out of the Trash.
	 *
	 * @ticket 66719
	 */
	public function test_skipped_trash_fails(): void {
		$this->skip_unless_media_trash();

		add_filter( 'pre_trash_post', '__return_false' );

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$result = $this->run_ability( $this->delete_input( 'unattached' ) );

		$this->assert_error( $result, 'media_delete_failed', 500, 'A skipped move to the Trash' );
		$this->assert_error_message( $result, self::TRASH_FAILED, 'A skipped move to the Trash' );
		$this->assertSame( 'inherit', get_post( self::$post_ids['unattached'] )->post_status, 'The attachment should stay out of the Trash.' );
	}

	/**
	 * The own author deletes an own attachment.
	 *
	 * @ticket 66719
	 */
	public function test_own_author_deletes_an_own_attachment(): void {
		$this->login_as( 'author' );
		$this->register_abilities();

		$this->assertSame( array( 'outcome' => 'deleted' ), $this->run_ability( $this->delete_input( 'pdf', true ) ), 'The outcome should be deleted.' );
		$this->assertNull( get_post( self::$post_ids['pdf'] ), 'The attachment should no longer exist.' );
	}

	/**
	 * The attachment deletion hook fires once for the attachment on a permanent deletion.
	 *
	 * @ticket 66719
	 */
	public function test_permanent_deletion_runs_the_attachment_hook(): void {
		$deleted = array();
		add_action(
			'delete_attachment',
			static function ( int $post_id ) use ( &$deleted ): void {
				$deleted[] = $post_id;
			}
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$this->assertSame( array( 'outcome' => 'deleted' ), $this->run_ability( $this->delete_input( 'editor_image', true ) ), 'The outcome of the deletion by the editor should be deleted.' );
		$this->assertSame( array( self::$post_ids['editor_image'] ), $deleted, 'The attachment deletion hook should fire once for the attachment.' );
	}
}
