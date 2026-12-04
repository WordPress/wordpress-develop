<?php

declare( strict_types=1 );

/**
 * Base test case for the media abilities: core/media-query.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */
abstract class WP_Abilities_Media_UnitTestCase extends WP_UnitTestCase {

	/**
	 * The name of the ability under test, set by each test class.
	 *
	 * @since 7.3.0
	 *
	 * @var string
	 */
	protected const ABILITY = '';

	/**
	 * The media abilities, which every test unregisters before and after it runs.
	 *
	 * @since 7.3.0
	 *
	 * @var list<string>
	 */
	protected const MEDIA_ABILITIES = array( 'core/media-query' );

	/**
	 * The top-level keys of an item with the default fields.
	 *
	 * @since 7.3.0
	 *
	 * @var list<string>
	 */
	protected const DEFAULT_KEYS = array( 'id', 'status', 'date', 'slug', 'title', 'media_type', 'mime_type', 'source_url' );

	/**
	 * The values the `fields` input takes, in schema order.
	 *
	 * @since 7.3.0
	 *
	 * @var list<string>
	 */
	protected const FIELDS = array(
		'id',
		'status',
		'date',
		'date.site',
		'date.gmt',
		'modified',
		'modified.site',
		'modified.gmt',
		'slug',
		'link',
		'title',
		'title.raw',
		'title.rendered',
		'caption',
		'caption.raw',
		'caption.rendered',
		'description',
		'description.raw',
		'description.rendered',
		'alt_text',
		'media_type',
		'mime_type',
		'source_url',
		'filename',
		'filesize',
		'media_details',
		'media_details.width',
		'media_details.height',
		'media_details.length',
		'media_details.sizes',
		'post',
		'author',
		'author.id',
		'author.name',
		'author.slug',
	);

	/**
	 * The roles the shared fixtures add, keyed by role name, with their capabilities.
	 *
	 * @since 7.3.0
	 *
	 * @var array<string, array<string, bool>>
	 */
	protected const ROLES = array(
		'mdt_uploader'       => array(
			'read'         => true,
			'upload_files' => true,
		),
		'mdt_other_editor'   => array(
			'read'               => true,
			'edit_others_posts'  => true,
			'edit_private_posts' => true,
		),
		'mdt_private_reader' => array(
			'read'               => true,
			'read_private_posts' => true,
		),
		'mdt_no_caps'        => array(),
	);

	/**
	 * Shared user IDs keyed by role or fixture name.
	 *
	 * @since 7.3.0
	 *
	 * @var array<string, int>
	 */
	protected static $user_ids = array();

	/**
	 * Shared post and attachment IDs keyed by fixture name.
	 *
	 * @since 7.3.0
	 *
	 * @var array<string, int>
	 */
	protected static $post_ids = array();

	/**
	 * Creates the shared users, posts and attachments.
	 *
	 * The attachments are rows without files, so no test class leaves a file behind.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	protected static function create_shared_fixtures( WP_UnitTest_Factory $factory ): void {
		foreach ( self::ROLES as $role => $capabilities ) {
			add_role( $role, $role, $capabilities );
		}

		self::$user_ids = array(
			'administrator'        => $factory->user->create( array( 'role' => 'administrator' ) ),
			'editor'               => $factory->user->create( array( 'role' => 'editor' ) ),
			'author'               => $factory->user->create( array( 'role' => 'author' ) ),
			'author_without_posts' => $factory->user->create( array( 'role' => 'author' ) ),
			'contributor'          => $factory->user->create( array( 'role' => 'contributor' ) ),
			'subscriber'           => $factory->user->create( array( 'role' => 'subscriber' ) ),
			'uploader'             => $factory->user->create( array( 'role' => 'mdt_uploader' ) ),
			'other_editor'         => $factory->user->create( array( 'role' => 'mdt_other_editor' ) ),
			'private_reader'       => $factory->user->create( array( 'role' => 'mdt_private_reader' ) ),
			'no_caps'              => $factory->user->create( array( 'role' => 'mdt_no_caps' ) ),
		);

		$posts = array(
			'post'         => $factory->post->create(
				array(
					'post_author' => self::$user_ids['editor'],
					'post_status' => 'publish',
					'post_date'   => '2020-05-15 10:00:00',
				)
			),
			'page'         => $factory->post->create(
				array(
					'post_type'   => 'page',
					'post_author' => self::$user_ids['editor'],
					'post_status' => 'publish',
					'post_date'   => '2019-03-10 10:00:00',
				)
			),
			'private_post' => $factory->post->create(
				array(
					'post_author' => self::$user_ids['editor'],
					'post_status' => 'private',
				)
			),
		);

		$attachments = array(
			'unattached'     => array( self::$user_ids['author'], 0, 'inherit', 'image/jpeg', 'mdt-unattached.jpg' ),
			'attached'       => array( self::$user_ids['author'], $posts['post'], 'inherit', 'image/jpeg', 'mdt-attached.jpg' ),
			'private_parent' => array( self::$user_ids['editor'], $posts['private_post'], 'inherit', 'image/jpeg', 'mdt-private-parent.jpg' ),
			'private'        => array( self::$user_ids['editor'], 0, 'private', 'image/jpeg', 'mdt-private.jpg' ),
			'trashed'        => array( self::$user_ids['editor'], 0, 'trash', 'image/jpeg', 'mdt-trashed.jpg' ),
			'pdf'            => array( self::$user_ids['author'], 0, 'inherit', 'application/pdf', 'mdt-document.pdf' ),
			'audio'          => array( self::$user_ids['author'], 0, 'inherit', 'audio/mpeg', 'mdt-sound.mp3' ),
			'editor_image'   => array( self::$user_ids['editor'], 0, 'inherit', 'image/jpeg', 'mdt-editor-image.jpg' ),
		);

		foreach ( $attachments as $name => list( $author, $parent, $status, $mime_type, $file ) ) {
			$posts[ $name ] = $factory->attachment->create_object(
				array(
					'file'           => '2026/01/' . $file,
					'post_author'    => $author,
					'post_parent'    => $parent,
					'post_status'    => $status,
					'post_mime_type' => $mime_type,
					'post_title'     => 'Fixture ' . $name,
				)
			);
		}

		update_post_meta( $posts['trashed'], '_wp_trash_meta_status', 'inherit' );

		self::$post_ids = $posts;
	}

	/**
	 * Forgets the shared fixtures and removes the roles they added.
	 *
	 * @since 7.3.0
	 */
	public static function wpTearDownAfterClass(): void {
		foreach ( array_keys( self::ROLES ) as $role ) {
			remove_role( $role );
		}

		self::$user_ids = array();
		self::$post_ids = array();
	}

	/**
	 * Unregisters the media abilities and registers the content category.
	 *
	 * @since 7.3.0
	 */
	public function set_up(): void {
		parent::set_up();

		$this->unregister_media_abilities();

		if ( ! wp_has_ability_category( 'content' ) ) {
			global $wp_current_filter;
			$wp_current_filter[] = 'wp_abilities_api_categories_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Faking the action context to register within it.
			wp_register_ability_category(
				'content',
				array(
					'label'       => 'Content',
					'description' => 'Content.',
				)
			);
		}
	}

	/**
	 * Unregisters the media abilities and the category, removes the files a test added to the
	 * uploads folder, and resets the post types.
	 *
	 * @since 7.3.0
	 */
	public function tear_down(): void {
		$this->unregister_media_abilities();

		if ( wp_has_ability_category( 'content' ) ) {
			wp_unregister_ability_category( 'content' );
		}

		$this->remove_added_uploads();

		/*
		 * A test may turn off `show_in_abilities` on the attachment or post type, and the next class's
		 * wpSetUpBeforeClass() runs before the next set_up() resets the post types.
		 */
		$this->reset_post_types();

		parent::tear_down();
	}

	/**
	 * Unregisters the media abilities that are registered.
	 *
	 * @since 7.3.0
	 */
	private function unregister_media_abilities(): void {
		foreach ( self::MEDIA_ABILITIES as $ability_name ) {
			if ( wp_has_ability( $ability_name ) ) {
				wp_unregister_ability( $ability_name );
			}
		}
	}

	/**
	 * Registers the media abilities inside a faked init action.
	 *
	 * @since 7.3.0
	 */
	protected function register_abilities(): void {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Faking the action context to register within it.
		( new WP_Abilities_Media() )->register();
	}

	/**
	 * Runs the registered ability under test with the given input.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input The ability input.
	 * @return mixed The ability result.
	 */
	protected function run_ability( $input ) {
		$ability = static::ABILITY;

		$this->assertTrue( wp_has_ability( $ability ), "The {$ability} ability should be registered." );

		return wp_get_ability( $ability )->execute( $input );
	}

	/**
	 * Logs in as the shared user with the given role or fixture name, or logs out for
	 * `logged_out`.
	 *
	 * @since 7.3.0
	 *
	 * @param string $role The role or fixture name.
	 */
	protected function login_as( string $role ): void {
		wp_set_current_user( 'logged_out' === $role ? 0 : self::$user_ids[ $role ] );
	}

	/**
	 * Makes every input pass schema validation. The input is still converted to the schema
	 * types.
	 *
	 * @since 7.3.0
	 */
	protected function skip_input_validation(): void {
		add_filter( 'wp_ability_validate_input', '__return_true' );
	}

	/**
	 * Returns the callbacks hooked to a filter, keyed by priority.
	 *
	 * @since 7.3.0
	 *
	 * @param string $hook_name The filter name.
	 * @return array<int, array<string, mixed>> The callbacks, or an empty array when none is hooked.
	 */
	protected static function get_hook_callbacks( string $hook_name ): array {
		global $wp_filter;

		return isset( $wp_filter[ $hook_name ] ) ? $wp_filter[ $hook_name ]->callbacks : array();
	}

	/**
	 * Asserts that a result is an error with the given code and status.
	 *
	 * @since 7.3.0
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
	 * Asserts that a result is the error of an input the schema rejects.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $result  The ability result.
	 * @param string $context What the call was, for the assertion messages.
	 */
	protected function assert_invalid_input( $result, string $context ): void {
		$this->assertWPError( $result, "{$context}: the call should fail." );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code(), "{$context}: the schema should reject the input." );
	}

	/**
	 * Asserts that a result is an error with the given code and status and one `params`
	 * entry, keyed by the given input path, with a reason as its value.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $result  The ability result.
	 * @param string $code    The expected error code.
	 * @param string $path    The expected input path.
	 * @param string $context What the call was, for the assertion messages.
	 */
	protected function assert_error_with_params( $result, string $code, string $path, string $context ): void {
		$this->assert_error( $result, $code, 400, $context );

		$params = $result->get_error_data()['params'] ?? null;
		$this->assertIsArray( $params, "{$context}: the error should carry params." );
		$this->assertSame( array( $path ), array_keys( $params ), "{$context}: the params should hold only the input path {$path}." );
		$this->assertIsString( $params[ $path ], "{$context}: the params entry should hold the reason." );
		$this->assertNotSame( '', $params[ $path ], "{$context}: the reason should not be empty." );
	}

	/**
	 * Asserts the message of an error result.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $result  The ability result.
	 * @param string $message The expected message.
	 * @param string $context What the call was, for the assertion messages.
	 */
	protected function assert_error_message( $result, string $message, string $context ): void {
		$this->assertWPError( $result, "{$context}: the call should fail before its message is read." );
		$this->assertSame( $message, $result->get_error_message(), "{$context}: the error message should be the fixed message." );
	}

	/**
	 * Asserts that a result is the error of a call that the permission callback refused.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $result  The ability result.
	 * @param string $context What the call was, for the assertion messages.
	 */
	protected function assert_refused( $result, string $context ): void {
		$this->assertWPError( $result, "{$context}: the call should fail." );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code(), "{$context}: the permission callback should refuse the call." );
	}

	/**
	 * Asserts that a value is an empty object.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $value   The value.
	 * @param string $message The assertion message.
	 */
	protected function assert_empty_object( $value, string $message ): void {
		$this->assertSame( '{}', wp_json_encode( $value ), $message );
	}

	/**
	 * Asserts the shape of an object schema: no other properties, the required keys, and
	 * the property names in order.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed        $schema     The schema.
	 * @param list<string> $required   The required keys.
	 * @param list<string> $properties The property names, in order.
	 * @param string       $context    What the schema is, for the messages.
	 */
	protected function assert_object_schema( $schema, array $required, array $properties, string $context ): void {
		$this->assertIsArray( $schema, "{$context} should be a schema." );
		$this->assertSame( 'object', $schema['type'] ?? null, "{$context} should be an object." );
		$this->assertFalse( $schema['additionalProperties'] ?? null, "{$context} should allow no other properties." );
		$this->assertSame( $required, $schema['required'] ?? array(), "{$context} should require these keys." );
		$this->assertSame( $properties, array_keys( $schema['properties'] ?? array() ), "{$context} should have these properties." );
	}

	/**
	 * Asserts the output schema of one attachment.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $schema The schema.
	 */
	protected function assert_item_schema( $schema ): void {
		$names = array_values( array_filter( self::FIELDS, static fn( string $field ): bool => ! str_contains( $field, '.' ) ) );

		$this->assert_object_schema( $schema, array( 'id' ), $names, 'The item schema' );
		$this->assertSame( 'string', $schema['properties']['media_type']['type'] ?? null, 'The media_type field should be a string.' );
		$this->assertArrayNotHasKey( 'enum', $schema['properties']['media_type'] ?? array(), 'The media_type field should accept any media type.' );
		$this->assertSame( array( 'string', 'null' ), $schema['properties']['date']['properties']['gmt']['type'] ?? null, 'A date should be nullable.' );
		$this->assertSame( array( 'width', 'height', 'mime_type', 'source_url' ), $schema['properties']['media_details']['properties']['sizes']['additionalProperties']['required'] ?? null, 'A size should require its four keys.' );
	}

	/**
	 * Asserts the schema of the `fields` input.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $schema The schema.
	 */
	protected function assert_fields_schema( $schema ): void {
		$this->assertTrue( $schema['uniqueItems'] ?? null, 'The fields should be unique.' );
		$this->assertSame( self::FIELDS, $schema['items']['enum'] ?? null, 'The fields input should take every field path.' );
	}

	/**
	 * Asserts the registration of the ability under test: label, category, `public` meta and
	 * annotations.
	 *
	 * @since 7.3.0
	 *
	 * @param string $label       The expected label.
	 * @param bool   $read_only   The expected `readonly` annotation.
	 * @param bool   $destructive The expected `destructive` annotation.
	 * @param bool   $idempotent  The expected `idempotent` annotation.
	 */
	protected function assert_registration( string $label, bool $read_only, bool $destructive, bool $idempotent ): void {
		$this->register_abilities();

		$ability = wp_get_ability( static::ABILITY );

		$this->assertInstanceOf( WP_Ability::class, $ability, 'The ability should be registered.' );
		$this->assertSame( $label, $ability->get_label(), 'The label should match.' );
		$this->assertSame( 'content', $ability->get_category(), 'The ability should be in the content category.' );
		$this->assertTrue( $ability->get_meta_item( 'public', false ), 'The ability should be marked public.' );

		$annotations = $ability->get_meta_item( 'annotations', array() );
		$this->assertSame( $read_only, $annotations['readonly'] ?? null, 'The readonly annotation should match.' );
		$this->assertSame( $destructive, $annotations['destructive'] ?? null, 'The destructive annotation should match.' );
		$this->assertSame( $idempotent, $annotations['idempotent'] ?? null, 'The idempotent annotation should match.' );
	}
}
