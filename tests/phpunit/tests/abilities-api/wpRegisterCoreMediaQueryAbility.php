<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-media-ability.php';

/**
 * Tests for the core/media-query ability.
 *
 * @covers WP_Abilities_Media
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreMediaQueryAbility extends WP_Abilities_Media_UnitTestCase {

	/**
	 * The name of the ability under test.
	 *
	 * @var string
	 */
	protected const ABILITY = 'core/media-query';

	/**
	 * The result of a query that matches nothing, on any page.
	 *
	 * @var array<string, array<mixed>>
	 */
	private const EMPTY_RESULT = array(
		'items'      => array(),
		'pagination' => array(
			'total'       => 0,
			'total_pages' => 0,
		),
	);

	/**
	 * Creates the shared fixtures, and the attachments of the order and paging tests.
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::create_shared_fixtures( $factory );

		$order_parent = $factory->post->create( array( 'post_author' => self::$user_ids['editor'] ) );
		$dates        = array(
			'order_a' => '2022-02-02 10:00:00',
			'order_b' => '2022-02-02 10:00:00',
			'order_c' => '2022-03-03 10:00:00',
			'order_d' => '2022-01-01 10:00:00',
		);

		self::$post_ids['order_parent'] = $order_parent;
		foreach ( $dates as $name => $date ) {
			self::$post_ids[ $name ] = $factory->attachment->create_object(
				array(
					'file'           => "2026/01/mdt-{$name}.jpg",
					'post_parent'    => $order_parent,
					'post_mime_type' => 'image/jpeg',
					'post_author'    => self::$user_ids['editor'],
					'post_date'      => $date,
				)
			);
		}

		$paging_parent                   = $factory->post->create( array( 'post_author' => self::$user_ids['editor'] ) );
		self::$post_ids['paging_parent'] = $paging_parent;
		for ( $i = 1; $i <= 11; $i++ ) {
			self::$post_ids[ "paging_{$i}" ] = $factory->attachment->create_object(
				array(
					'file'           => "2026/01/mdt-paging-{$i}.jpg",
					'post_parent'    => $paging_parent,
					'post_mime_type' => 'image/jpeg',
					'post_author'    => self::$user_ids['editor'],
				)
			);
		}

		self::$post_ids['no_posts_author_image'] = $factory->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-no-posts-author.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_author'    => self::$user_ids['author_without_posts'],
			)
		);
	}

	/**
	 * Runs the query and returns the IDs of the items.
	 *
	 * @param array<string, mixed> $input The input.
	 * @return list<int> The item IDs.
	 */
	private function query_ids( array $input ): array {
		$input['fields'] = array( 'id' );
		$result          = $this->run_ability( $input );

		$this->assertIsArray( $result, 'The query should succeed.' );

		return wp_list_pluck( $result['items'], 'id' );
	}

	/**
	 * Returns the item of one attachment, with the given fields.
	 *
	 * @param int               $id     The attachment ID.
	 * @param list<string>|null $fields The fields, or null for the defaults.
	 * @param list<string>      $status Optional. The statuses to query. Default `inherit`.
	 * @return array<string, mixed> The item.
	 */
	private function query_item( int $id, ?array $fields, array $status = array( 'inherit' ) ): array {
		$input = array(
			'where' => array(
				'ids'    => array( $id ),
				'status' => $status,
			),
		);

		if ( null !== $fields ) {
			$input['fields'] = $fields;
		}

		$result = $this->run_ability( $input );

		$this->assertIsArray( $result, 'The query should succeed.' );
		$this->assertCount( 1, $result['items'], 'The query should return the attachment.' );

		return $result['items'][0];
	}

	/**
	 * The ability is registered with its label, category, meta and annotations.
	 *
	 * @ticket 66719
	 */
	public function test_registers_the_query_ability(): void {
		$this->assert_registration( 'Query Media', true, false, true );
	}

	/**
	 * The ability is not registered when the attachment type has `show_in_abilities` off.
	 *
	 * @ticket 66719
	 */
	public function test_does_not_register_the_query_ability_when_attachments_are_hidden(): void {
		get_post_type_object( 'attachment' )->show_in_abilities = false;

		$this->register_abilities();

		$this->assertFalse( wp_has_ability( self::ABILITY ), 'The ability should not register when the attachment type has show_in_abilities off.' );
	}

	/**
	 * The input takes the filters, the fields and the pagination, and the output is a page of
	 * attachments with its totals.
	 *
	 * @ticket 66719
	 */
	public function test_schemas(): void {
		$this->register_abilities();
		$ability = wp_get_ability( self::ABILITY );
		$input   = $ability->get_input_schema();
		$where   = $input['properties']['where'] ?? array();
		$output  = $ability->get_output_schema();

		$this->assert_object_schema( $input, array(), array( 'where', 'fields', 'pagination' ), 'The input schema' );
		$this->assertSame( array(), $input['default'] ?? null, 'The input should default to no filters.' );
		$this->assert_object_schema( $where, array(), array( 'ids', 'slugs', 'status', 'media_type', 'mime_type', 'attached_to', 'author' ), 'The where schema' );
		$this->assert_object_schema( $where['properties']['attached_to'] ?? null, array( 'id' ), array( 'id' ), 'The attached_to filter schema' );
		$this->assertSame( 100, $where['properties']['ids']['maxItems'] ?? null, 'At most 100 IDs should be taken.' );
		$this->assertSame( 100, $where['properties']['slugs']['maxItems'] ?? null, 'At most 100 slugs should be taken.' );
		$this->assertSame( array( 'inherit', 'private', 'trash' ), $where['properties']['status']['items']['enum'] ?? null, 'The statuses should be the attachment ones.' );
		$this->assertSame( array( 'application', 'audio', 'image', 'text', 'video' ), $where['properties']['media_type']['items']['enum'] ?? null, 'The media types should be the type groups.' );
		$this->assertSame( '^[-.a-zA-Z0-9]+/[-.+a-zA-Z0-9]+$', $where['properties']['mime_type']['items']['pattern'] ?? null, 'A MIME type should be a full type.' );
		$this->assertSame( 1, $where['properties']['author']['minProperties'] ?? null, 'The author should need an ID or a slug.' );
		$this->assertSame( 100, $input['properties']['pagination']['properties']['per_page']['maximum'] ?? null, 'At most 100 items should be on a page.' );
		$this->assert_fields_schema( $input['properties']['fields'] );

		$this->assert_object_schema( $output, array( 'items', 'pagination' ), array( 'items', 'pagination' ), 'The output schema' );
		$this->assert_item_schema( $output['properties']['items']['items'] ?? null );
		$this->assert_object_schema( $output['properties']['pagination'], array( 'total', 'total_pages' ), array( 'total', 'total_pages' ), 'The output pagination schema' );
	}

	/**
	 * Returns logged-in roles: the check only needs a logged-in user, so the lowest role
	 * and a role without capabilities cover it.
	 *
	 * @return array<string, array{role: string}> The roles.
	 */
	public static function data_logged_in_roles(): array {
		return array(
			'subscriber'                => array( 'subscriber' ),
			'role without capabilities' => array( 'no_caps' ),
		);
	}

	/**
	 * The permission callback passes for every logged-in caller without a status filter.
	 *
	 * @ticket 66719
	 * @dataProvider data_logged_in_roles
	 *
	 * @param string $role The role.
	 */
	public function test_permission_callback_passes_for_a_logged_in_caller( string $role ): void {
		$this->login_as( $role );
		$this->register_abilities();

		$ability = wp_get_ability( self::ABILITY );

		$this->assertTrue( $ability->check_permissions( array() ), 'The permission callback should pass without input.' );
	}

	/**
	 * The permission callback refuses a logged-out caller, and a call when the attachment type
	 * has `show_in_abilities` off.
	 *
	 * @ticket 66719
	 */
	public function test_permission_callback_refuses_logged_out_callers_and_hidden_attachments(): void {
		$this->register_abilities();
		$ability = wp_get_ability( self::ABILITY );

		$this->login_as( 'logged_out' );
		$this->assertFalse( $ability->check_permissions( array() ), 'A logged-out caller should be refused.' );

		$this->login_as( 'administrator' );
		get_post_type_object( 'attachment' )->show_in_abilities = false;
		$this->assertFalse( $ability->check_permissions( array() ), 'An administrator should be refused when the attachment type has show_in_abilities off.' );
	}

	/**
	 * Attachments are limited to the media abilities, so the content abilities and the
	 * abilities of extenders cannot use them.
	 *
	 * @ticket 66844
	 */
	public function test_attachments_are_limited_to_the_media_abilities(): void {
		$this->assertSame( array( 'core/media-query' ), get_post_type_object( 'attachment' )->allowed_abilities, 'The attachment post type should list the media abilities.' );
		$this->assertContains( 'attachment', wp_get_post_types_for_ability( 'core/media-query' ), 'The media query should be able to use attachments.' );
		$this->assertNotContains( 'attachment', wp_get_post_types_for_ability( 'core/content-query' ), 'The content query should not be able to use attachments.' );
		$this->assertNotContains( 'attachment', wp_get_post_types_for_ability( 'acme/gallery' ), 'Another ability should not be able to use attachments.' );
	}

	/**
	 * An extender can let their own ability use attachments with the `register_post_type_args`
	 * filter.
	 *
	 * @ticket 66844
	 */
	public function test_post_type_args_filter_can_add_an_ability_to_attachments(): void {
		$add_ability = static function ( array $args, string $post_type ): array {
			if ( 'attachment' === $post_type ) {
				$args['allowed_abilities'][] = 'acme/gallery';
			}

			return $args;
		};

		add_filter( 'register_post_type_args', $add_ability, 10, 2 );
		$this->reset_post_types();
		$for_gallery = wp_get_post_types_for_ability( 'acme/gallery' );
		$for_media   = wp_get_post_types_for_ability( 'core/media-query' );

		// Removed before tear_down() registers the post types again, so the next class starts clean.
		remove_filter( 'register_post_type_args', $add_ability );

		$this->assertContains( 'attachment', $for_gallery, 'The filter should add the ability.' );
		$this->assertContains( 'attachment', $for_media, 'The media query should keep attachments.' );
	}

	/**
	 * The ability is not registered when the list of the attachment post type leaves it out.
	 *
	 * @ticket 66844
	 */
	public function test_does_not_register_the_query_ability_when_the_list_leaves_it_out(): void {
		get_post_type_object( 'attachment' )->allowed_abilities = array( 'acme/gallery' );

		$this->register_abilities();

		$this->assertFalse( wp_has_ability( self::ABILITY ), 'The ability should not register when the list leaves it out.' );
	}

	/**
	 * The permission callback refuses a call when the list of the attachment post type leaves
	 * the ability out after it registered.
	 *
	 * @ticket 66844
	 */
	public function test_permission_callback_refuses_when_the_list_leaves_the_query_out(): void {
		$this->login_as( 'administrator' );
		$this->register_abilities();
		$ability = wp_get_ability( self::ABILITY );

		$this->assertTrue( $ability->check_permissions( array() ), 'Precondition: an administrator should be allowed.' );

		get_post_type_object( 'attachment' )->allowed_abilities = array( 'acme/gallery' );

		$this->assertFalse( $ability->check_permissions( array() ), 'An administrator should be refused when the list leaves the query out.' );
	}

	/**
	 * An attachment of a published post stays listed when the post type of the parent is
	 * limited to other abilities, since the parent is only referenced.
	 *
	 * @ticket 66844
	 */
	public function test_attachment_of_a_post_type_limited_to_other_abilities_is_listed(): void {
		$this->login_as( 'no_caps' );
		$this->register_abilities();

		get_post_type_object( 'post' )->allowed_abilities = array( 'acme/shop' );

		$input = array( 'where' => array( 'ids' => array( self::$post_ids['attached'] ) ) );

		$this->assertSame( array( self::$post_ids['attached'] ), $this->query_ids( $input ), 'The attachment should be listed.' );
	}

	/**
	 * A logged-out call is refused with the generic error, and input the schema refuses is
	 * answered before the permission callback.
	 *
	 * @ticket 66719
	 */
	public function test_generic_errors(): void {
		$this->login_as( 'logged_out' );
		$this->register_abilities();

		$this->assert_refused( $this->run_ability( array() ), 'A logged-out query' );

		$invalid = $this->run_ability( array( 'pagination' => array( 'per_page' => 0 ) ) );
		$this->assertWPError( $invalid, 'An invalid query should fail.' );
		$this->assertSame( 'ability_invalid_input', $invalid->get_error_code(), 'Invalid input should be answered before the permission callback.' );
	}

	/**
	 * Without a status filter, and without `ids` or `slugs`, only attachments in the
	 * `inherit` status are listed.
	 *
	 * @ticket 66719
	 */
	public function test_default_status_is_inherit(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$ids = $this->query_ids(
			array(
				'where'      => array(
					'author' => array( 'id' => self::$user_ids['editor'] ),
				),
				'pagination' => array( 'per_page' => 100 ),
			)
		);

		$this->assertContains( self::$post_ids['editor_image'], $ids, 'The attachment in the inherit status should be listed.' );
		$this->assertNotContains( self::$post_ids['private'], $ids, 'The private attachment should not be listed.' );
		$this->assertNotContains( self::$post_ids['trashed'], $ids, 'The trashed attachment should not be listed.' );
	}

	/**
	 * Without a status filter, a query by `ids` or `slugs` lists the attachments in the
	 * `inherit` and `private` statuses, and not the trashed ones.
	 *
	 * @ticket 66719
	 */
	public function test_default_statuses_with_ids_or_slugs_are_inherit_and_private(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$names    = array( 'unattached', 'private', 'trashed' );
		$expected = array( self::$post_ids['unattached'], self::$post_ids['private'] );

		$by_ids = $this->query_ids(
			array(
				'where' => array(
					'ids' => array_map( static fn( $name ) => self::$post_ids[ $name ], $names ),
				),
			)
		);
		$this->assertSameSets( $expected, $by_ids, 'A query by ID should list the attachments in the inherit and private statuses.' );

		$by_slugs = $this->query_ids(
			array(
				'where' => array(
					'slugs' => array_map( static fn( $name ) => get_post_field( 'post_name', self::$post_ids[ $name ] ), $names ),
				),
			)
		);
		$this->assertSameSets( $expected, $by_slugs, 'A query by slug should list the attachments in the inherit and private statuses.' );
	}

	/**
	 * Without a status filter, a subscriber finds their own private attachment by ID and by
	 * slug, while the private attachment of another user is neither listed nor counted.
	 *
	 * @ticket 66719
	 */
	public function test_subscriber_finds_their_own_private_attachment_by_ids_or_slugs(): void {
		$own = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-subscriber-private.jpg',
				'post_name'      => 'mdt-subscriber-private',
				'post_status'    => 'private',
				'post_mime_type' => 'image/jpeg',
				'post_author'    => self::$user_ids['subscriber'],
			)
		);

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$expected = array(
			'items'      => array(
				array( 'id' => $own ),
			),
			'pagination' => array(
				'total'       => 1,
				'total_pages' => 1,
			),
		);

		$by_ids = $this->run_ability(
			array(
				'where'  => array( 'ids' => array( $own, self::$post_ids['private'] ) ),
				'fields' => array( 'id' ),
			)
		);
		$this->assertSame( $expected, $by_ids, 'A query by ID should list only the subscriber\'s own private attachment.' );

		$by_slugs = $this->run_ability(
			array(
				'where'  => array( 'slugs' => array( 'mdt-subscriber-private', get_post_field( 'post_name', self::$post_ids['private'] ) ) ),
				'fields' => array( 'id' ),
			)
		);
		$this->assertSame( $expected, $by_slugs, 'A query by slug should list only the subscriber\'s own private attachment.' );
	}

	/**
	 * Returns status filters with the roles that may and may not use them.
	 *
	 * @return array<string, array{role: string, status: list<string>, allowed: bool}> The cases.
	 */
	public static function data_status_filters(): array {
		return array(
			'subscriber, inherit'          => array( 'subscriber', array( 'inherit' ), true ),
			'subscriber, private'          => array( 'subscriber', array( 'private' ), false ),
			'subscriber, trash'            => array( 'subscriber', array( 'trash' ), false ),
			'subscriber, inherit, private' => array( 'subscriber', array( 'inherit', 'private' ), false ),
			'read and upload, private'     => array( 'uploader', array( 'private' ), false ),
			'read and upload, trash'       => array( 'uploader', array( 'trash' ), false ),
			'read private, private'        => array( 'private_reader', array( 'private' ), true ),
			'read private, trash'          => array( 'private_reader', array( 'trash' ), false ),
			'contributor, private'         => array( 'contributor', array( 'private' ), true ),
			'contributor, trash'           => array( 'contributor', array( 'trash' ), true ),
			'author, inherit, private'     => array( 'author', array( 'inherit', 'private' ), true ),
			'editor, all statuses'         => array( 'editor', array( 'inherit', 'private', 'trash' ), true ),
			'administrator, trash'         => array( 'administrator', array( 'trash' ), true ),
		);
	}

	/**
	 * A status filter needs `read_private_posts` or `edit_posts` for `private` and
	 * `edit_posts` for `trash`; one status the caller may not use refuses the call, and a
	 * caller who may use a status gets the attachments in that status.
	 *
	 * @ticket 66719
	 * @dataProvider data_status_filters
	 *
	 * @param string       $role    The role.
	 * @param list<string> $status  The status filter.
	 * @param bool         $allowed Whether the caller may use it.
	 */
	public function test_status_filter_capabilities( string $role, array $status, bool $allowed ): void {
		$own = array();
		if ( $allowed ) {
			foreach ( $status as $own_status ) {
				$own[] = self::factory()->attachment->create_object(
					array(
						'file'           => "2026/01/mdt-own-{$own_status}.jpg",
						'post_status'    => $own_status,
						'post_mime_type' => 'image/jpeg',
						'post_author'    => self::$user_ids[ $role ],
					)
				);
			}
		}

		$this->login_as( $role );
		$this->register_abilities();

		$result = $this->run_ability(
			array(
				'where' => array(
					'status' => $status,
					'ids'    => empty( $own ) ? array( self::$post_ids['unattached'] ) : $own,
				),
			)
		);

		if ( $allowed ) {
			$this->assertIsArray( $result, 'The caller should be allowed to filter by these statuses.' );
			$this->assertSameSets( $own, wp_list_pluck( $result['items'], 'id' ), 'The attachments in the allowed statuses should be listed.' );
			return;
		}

		$this->assert_refused( $result, 'A forbidden status filter' );
	}

	/**
	 * The status filter lists the attachments in the requested statuses.
	 *
	 * @ticket 66719
	 */
	public function test_status_filter_selects_statuses(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$ids = array( self::$post_ids['unattached'], self::$post_ids['private'], self::$post_ids['trashed'] );

		$this->assertSame(
			array( self::$post_ids['trashed'] ),
			$this->query_ids(
				array(
					'where' => array(
						'ids'    => $ids,
						'status' => array( 'trash' ),
					),
				)
			),
			'The trash filter should list only the trashed attachment.'
		);
		$this->assertSameSets(
			array( self::$post_ids['unattached'], self::$post_ids['private'] ),
			$this->query_ids(
				array(
					'where' => array(
						'ids'    => $ids,
						'status' => array( 'inherit', 'private' ),
					),
				)
			),
			'The inherit and private filter should list both attachments.'
		);
	}

	/**
	 * IDs select attachments; an ID of another post type or of nothing matches nothing.
	 *
	 * @ticket 66719
	 */
	public function test_ids_select_attachments_only(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$ids = $this->query_ids(
			array(
				'where' => array(
					'ids' => array( self::$post_ids['unattached'], self::$post_ids['pdf'], self::$post_ids['post'], self::$post_ids['page'], REST_TESTS_IMPOSSIBLY_HIGH_NUMBER ),
				),
			)
		);

		$this->assertSameSets( array( self::$post_ids['unattached'], self::$post_ids['pdf'] ), $ids, 'Only the attachments should be listed.' );
	}

	/**
	 * Slugs are sanitized as post slugs; a slug of nothing matches nothing, and a list of
	 * slugs that sanitize to nothing is an invalid filter.
	 *
	 * @ticket 66719
	 */
	public function test_slugs_are_sanitized_as_post_slugs(): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-team-photo.jpg',
				'post_name'      => 'mdt-team-photo',
				'post_mime_type' => 'image/jpeg',
			)
		);

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$this->assertSame( array( $id ), $this->query_ids( array( 'where' => array( 'slugs' => array( 'MDT-Team-Photo', 'mdt-no-such-slug' ) ) ) ), 'The slug should match after sanitizing.' );
		$this->assertSame( self::EMPTY_RESULT, $this->run_ability( array( 'where' => array( 'slugs' => array( 'mdt-no-such-slug' ) ) ) ), 'A slug of nothing should match nothing.' );
		$this->assert_error_with_params( $this->run_ability( array( 'where' => array( 'slugs' => array( '!!!' ) ) ) ), 'media_invalid_filter', 'where[slugs]', 'A slug that sanitizes to nothing' );
	}

	/**
	 * A media type selects every type of its group, and several groups add up.
	 *
	 * @ticket 66719
	 */
	public function test_media_type_selects_groups(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$ids = array( self::$post_ids['unattached'], self::$post_ids['pdf'], self::$post_ids['audio'] );

		$this->assertSame(
			array( self::$post_ids['pdf'] ),
			$this->query_ids(
				array(
					'where' => array(
						'ids'        => $ids,
						'media_type' => array( 'application' ),
					),
				)
			),
			'The application group should select the PDF.'
		);
		$this->assertSameSets(
			array( self::$post_ids['unattached'], self::$post_ids['audio'] ),
			$this->query_ids(
				array(
					'where' => array(
						'ids'        => $ids,
						'media_type' => array( 'image', 'audio' ),
					),
				)
			),
			'The image and audio groups should select the image and the audio file.'
		);
	}

	/**
	 * The MIME filters also match attachments of a type the current user may not upload.
	 *
	 * @ticket 66719
	 */
	public function test_mime_filters_match_types_outside_the_upload_list(): void {
		$legacy = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-legacy.mdtimg',
				'post_mime_type' => 'image/x-mdt-legacy',
			)
		);

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$this->assertNotContains( 'image/x-mdt-legacy', get_allowed_mime_types(), 'The legacy type should not be an allowed upload type.' );
		$this->assertSame(
			array( $legacy ),
			$this->query_ids(
				array(
					'where' => array(
						'ids'        => array( $legacy, self::$post_ids['pdf'] ),
						'media_type' => array( 'image' ),
					),
				)
			),
			'The image group should select the attachment of the legacy type.'
		);
		$this->assertSame(
			array( $legacy ),
			$this->query_ids(
				array(
					'where' => array(
						'ids'       => array( $legacy, self::$post_ids['pdf'] ),
						'mime_type' => array( 'image/x-mdt-legacy' ),
					),
				)
			),
			'The exact MIME type should select the attachment of the legacy type.'
		);
	}

	/**
	 * A MIME type selects attachments of exactly that type.
	 *
	 * @ticket 66719
	 */
	public function test_mime_type_selects_exact_types(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$ids = $this->query_ids(
			array(
				'where' => array(
					'ids'       => array( self::$post_ids['unattached'], self::$post_ids['pdf'], self::$post_ids['audio'] ),
					'mime_type' => array( 'application/pdf', 'audio/mpeg' ),
				),
			)
		);

		$this->assertSameSets( array( self::$post_ids['pdf'], self::$post_ids['audio'] ), $ids, 'The MIME types should select the PDF and the audio file.' );
	}

	/**
	 * A full MIME type that no attachment has matches nothing.
	 *
	 * @ticket 66719
	 */
	public function test_mime_type_without_attachments_matches_nothing(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$result = $this->run_ability( array( 'where' => array( 'mime_type' => array( 'application/x-php' ) ) ) );

		$this->assertSame( self::EMPTY_RESULT, $result, 'A full MIME type without attachments should match nothing.' );
	}

	/**
	 * Returns media type and MIME type filters with the attachments they match together.
	 *
	 * @return array<string, array{media_types: list<string>, mime_types: list<string>, expected: list<string>}> The filters, and the attachments as fixture names.
	 */
	public static function data_media_type_and_mime_type_together(): array {
		return array(
			'MIME type of the media type'        => array( array( 'application' ), array( 'application/pdf' ), array( 'pdf' ) ),
			'some MIME types of the media types' => array( array( 'image', 'audio' ), array( 'image/jpeg', 'application/pdf' ), array( 'unattached' ) ),
			'MIME type in capitals'              => array( array( 'image' ), array( 'Image/JPEG', 'application/pdf' ), array( 'unattached' ) ),
			'MIME type of another media type'    => array( array( 'audio' ), array( 'application/pdf' ), array() ),
		);
	}

	/**
	 * A media type and a MIME type together select the attachments that match both.
	 *
	 * @ticket 66719
	 * @dataProvider data_media_type_and_mime_type_together
	 *
	 * @param list<string> $media_types The media type filter.
	 * @param list<string> $mime_types  The MIME type filter.
	 * @param list<string> $expected    The keys of the attachments that should match.
	 */
	public function test_media_type_and_mime_type_together_must_both_match( array $media_types, array $mime_types, array $expected ): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$result = $this->run_ability(
			array(
				'where' => array(
					'ids'        => array( self::$post_ids['unattached'], self::$post_ids['pdf'], self::$post_ids['audio'] ),
					'media_type' => $media_types,
					'mime_type'  => $mime_types,
				),
			)
		);

		$this->assertIsArray( $result, 'The query should succeed.' );
		$this->assertSameSets(
			array_map( static fn( string $key ): int => self::$post_ids[ $key ], $expected ),
			wp_list_pluck( $result['items'], 'id' ),
			'Only the attachments that match both filters should be selected.'
		);
		$this->assertSame( count( $expected ), $result['pagination']['total'], 'The total should count only the attachments that match both filters.' );
	}

	/**
	 * An attached_to filter selects the attachments of that content item, and 0 selects unattached ones.
	 *
	 * @ticket 66719
	 */
	public function test_attached_to_filter_selects_the_attachments_of_a_content_item(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$this->assertSame( array( self::$post_ids['attached'] ), $this->query_ids( array( 'where' => array( 'attached_to' => array( 'id' => self::$post_ids['post'] ) ) ) ), 'The attached_to filter should select the attachment of the post.' );

		$unattached = $this->query_ids(
			array(
				'where' => array(
					'attached_to' => array( 'id' => 0 ),
					'ids'         => array( self::$post_ids['unattached'], self::$post_ids['attached'] ),
				),
			)
		);
		$this->assertSame( array( self::$post_ids['unattached'] ), $unattached, 'An attached_to filter of 0 should select the unattached attachment.' );
	}

	/**
	 * Returns attached_to filters that list nothing, with the total they give.
	 *
	 * @return array<string, array{post: string, total: int}> The posts, as fixture names, and the totals.
	 */
	public static function data_attached_to_filters_that_select_nothing(): array {
		return array(
			'missing post'             => array( 'missing', 0 ),
			'post without attachments' => array( 'page', 0 ),
			'private post'             => array( 'private_post', 1 ),
			'attachment'               => array( 'unattached', 0 ),
		);
	}

	/**
	 * A content item that does not exist, has no attachments or whose attachments the caller
	 * cannot read lists no attachment and no error, with the given totals.
	 *
	 * @ticket 66719
	 * @dataProvider data_attached_to_filters_that_select_nothing
	 *
	 * @param string $post  The post, as a fixture name.
	 * @param int    $total The expected total, which is also the expected number of pages.
	 */
	public function test_attached_to_filter_that_selects_nothing( string $post, int $total ): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$result = $this->run_ability(
			array(
				'where'  => array( 'attached_to' => array( 'id' => self::$post_ids[ $post ] ?? REST_TESTS_IMPOSSIBLY_HIGH_NUMBER ) ),
				'fields' => array( 'id' ),
			)
		);

		$this->assertIsArray( $result, 'The query should succeed.' );
		$this->assertSame( array(), $result['items'], 'No attachment should be listed.' );
		$this->assertSame(
			array(
				'total'       => $total,
				'total_pages' => $total,
			),
			$result['pagination'] ?? null,
			"The totals should be {$total}."
		);
	}

	/**
	 * An author filter with an ID matches the stored author, without a lookup of the user,
	 * so it also matches a user the caller may not see.
	 *
	 * @ticket 66719
	 */
	public function test_author_id_filter(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$ids = array( self::$post_ids['unattached'], self::$post_ids['no_posts_author_image'] );

		$this->assertSame(
			array( self::$post_ids['no_posts_author_image'] ),
			$this->query_ids(
				array(
					'where' => array(
						'ids'    => $ids,
						'author' => array( 'id' => self::$user_ids['author_without_posts'] ),
					),
				)
			),
			'The author ID should select the attachment of that user, also one the caller may not see.'
		);
		$this->assertSame(
			self::EMPTY_RESULT,
			$this->run_ability( array( 'where' => array( 'author' => array( 'id' => REST_TESTS_IMPOSSIBLY_HIGH_NUMBER ) ) ) ),
			'The ID of no user should match nothing.'
		);
	}

	/**
	 * An author filter with a slug matches the attachments of a user the caller may see.
	 *
	 * @ticket 66719
	 */
	public function test_author_slug_filter_for_a_visible_user(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$ids = $this->query_ids(
			array(
				'where' => array(
					'ids'    => array( self::$post_ids['unattached'], self::$post_ids['editor_image'] ),
					'author' => array( 'slug' => get_userdata( self::$user_ids['editor'] )->user_nicename ),
				),
			)
		);

		$this->assertSame( array( self::$post_ids['editor_image'] ), $ids, 'The slug of a user with published posts should select that user\'s attachment.' );
	}

	/**
	 * Returns author filters that match nothing for a subscriber.
	 *
	 * @return array<string, array{filter: string}> The filters, as cases.
	 */
	public static function data_author_filters_that_match_nothing(): array {
		return array(
			'slug of no user'                       => array( 'slug_of_nobody' ),
			'slug of a user the caller may not see' => array( 'slug_of_invisible_user' ),
			'ID and slug of different users'        => array( 'id_and_other_slug' ),
		);
	}

	/**
	 * A slug of no user or of a user the caller may not see, and an ID and a slug of
	 * different users, match nothing and give zeros.
	 *
	 * @ticket 66719
	 * @dataProvider data_author_filters_that_match_nothing
	 *
	 * @param string $filter The filter, as a case name.
	 */
	public function test_author_filter_that_matches_nothing( string $filter ): void {
		$filters = array(
			'slug_of_nobody'         => array( 'slug' => 'mdt-nobody' ),
			'slug_of_invisible_user' => array( 'slug' => get_userdata( self::$user_ids['author_without_posts'] )->user_nicename ),
			'id_and_other_slug'      => array(
				'id'   => self::$user_ids['editor'],
				'slug' => get_userdata( self::$user_ids['author'] )->user_nicename,
			),
		);

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$this->assertSame( self::EMPTY_RESULT, $this->run_ability( array( 'where' => array( 'author' => $filters[ $filter ] ) ) ), 'The author filter should match nothing.' );
	}

	/**
	 * Filters combine with AND.
	 *
	 * @ticket 66719
	 */
	public function test_filters_combine_with_and(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$ids = $this->query_ids(
			array(
				'where' => array(
					'ids'        => array( self::$post_ids['unattached'], self::$post_ids['pdf'], self::$post_ids['editor_image'] ),
					'media_type' => array( 'image' ),
					'author'     => array( 'id' => self::$user_ids['author'] ),
				),
			)
		);

		$this->assertSame( array( self::$post_ids['unattached'] ), $ids, 'Only the attachment that matches every filter should be listed.' );
	}

	/**
	 * Items are ordered by date, newest first, then by ID, highest first, also across pages.
	 *
	 * @ticket 66719
	 */
	public function test_order_is_date_then_id_descending(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$expected = array( self::$post_ids['order_c'], self::$post_ids['order_b'], self::$post_ids['order_a'], self::$post_ids['order_d'] );
		$where    = array( 'attached_to' => array( 'id' => self::$post_ids['order_parent'] ) );

		$this->assertSame( $expected, $this->query_ids( array( 'where' => $where ) ), 'The items should be ordered by date, then ID.' );

		$page_1 = $this->query_ids(
			array(
				'where'      => $where,
				'pagination' => array(
					'per_page' => 2,
					'page'     => 1,
				),
			)
		);
		$page_2 = $this->query_ids(
			array(
				'where'      => $where,
				'pagination' => array(
					'per_page' => 2,
					'page'     => 2,
				),
			)
		);

		$this->assertSame( array_slice( $expected, 0, 2 ), $page_1, 'The first page should hold the first two items.' );
		$this->assertSame( array_slice( $expected, 2, 2 ), $page_2, 'The second page should hold the next two items.' );
	}

	/**
	 * Rows of another post type that another callback adds to the rows of the query are
	 * never listed.
	 *
	 * @ticket 66719
	 */
	public function test_rows_of_another_post_type_are_never_listed(): void {
		$page = get_post( self::$post_ids['page'] );
		add_filter(
			'the_posts',
			static function ( array $posts ) use ( $page ): array {
				$posts[] = $page;
				return $posts;
			}
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$ids = $this->query_ids( array( 'where' => array( 'attached_to' => array( 'id' => self::$post_ids['order_parent'] ) ) ) );

		$this->assertNotContains( self::$post_ids['page'], $ids, 'The added page should not be listed.' );
		$this->assertSame( array( 'attachment' ), array_values( array_unique( array_map( 'get_post_type', $ids ) ) ), 'Only attachments should be listed.' );
	}

	/**
	 * A page holds 10 items by default, and 100 when IDs or slugs are sent.
	 *
	 * @ticket 66719
	 */
	public function test_per_page_defaults(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$all = array();
		for ( $i = 1; $i <= 11; $i++ ) {
			$all[] = self::$post_ids[ "paging_{$i}" ];
		}

		$result = $this->run_ability(
			array(
				'where'  => array( 'attached_to' => array( 'id' => self::$post_ids['paging_parent'] ) ),
				'fields' => array( 'id' ),
			)
		);

		$this->assertCount( 10, $result['items'], 'A page should hold 10 items by default.' );
		$this->assertSame(
			array(
				'total'       => 11,
				'total_pages' => 2,
			),
			$result['pagination'],
			'The pagination should count every match.'
		);

		$this->assertCount( 11, $this->query_ids( array( 'where' => array( 'ids' => $all ) ) ), 'A page should hold up to 100 items when IDs are sent.' );

		$slugs = array_map(
			static function ( int $id ): string {
				return get_post_field( 'post_name', $id );
			},
			$all
		);
		$this->assertCount( 11, $this->query_ids( array( 'where' => array( 'slugs' => $slugs ) ) ), 'A page should hold up to 100 items when slugs are sent.' );
	}

	/**
	 * Returns attachments with the roles that may and may not read them.
	 *
	 * @return array<string, array{attachment: string, role: string, readable: bool}> The cases.
	 */
	public static function data_row_check(): array {
		return array(
			'unattached, subscriber'                   => array( 'unattached', 'subscriber', true ),
			'attached to a published post, subscriber' => array( 'attached', 'subscriber', true ),
			'attached to a published post, no capabilities' => array( 'attached', 'no_caps', true ),
			'attached to a private post, subscriber'   => array( 'private_parent', 'subscriber', false ),
			'attached to a private post, contributor'  => array( 'private_parent', 'contributor', false ),
			'attached to a private post, editing role' => array( 'private_parent', 'other_editor', false ),
			'attached to a private post, editor'       => array( 'private_parent', 'editor', true ),
		);
	}

	/**
	 * The row check lists an attachment only when the caller may read it.
	 *
	 * @ticket 66719
	 * @dataProvider data_row_check
	 *
	 * @param string $attachment The attachment, as a fixture name.
	 * @param string $role       The role.
	 * @param bool   $readable   Whether the caller may read it.
	 */
	public function test_row_check( string $attachment, string $role, bool $readable ): void {
		$this->login_as( $role );
		$this->register_abilities();

		$ids = $this->query_ids( array( 'where' => array( 'ids' => array( self::$post_ids[ $attachment ] ) ) ) );

		$this->assertSame( $readable ? array( self::$post_ids[ $attachment ] ) : array(), $ids, 'The attachment should be listed only when the caller may read it.' );
	}

	/**
	 * A private attachment is listed for its author and for a caller with
	 * `read_private_posts`, and not for another contributor.
	 *
	 * @ticket 66719
	 */
	public function test_private_attachments_are_listed_for_callers_who_may_read_them(): void {
		$own = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-own-private.jpg',
				'post_status'    => 'private',
				'post_mime_type' => 'image/jpeg',
				'post_author'    => self::$user_ids['contributor'],
			)
		);

		$this->register_abilities();
		$input = array(
			'where'  => array(
				'ids'    => array( $own, self::$post_ids['private'] ),
				'status' => array( 'private' ),
			),
			'fields' => array( 'id' ),
		);

		$this->login_as( 'contributor' );
		$contributor = $this->run_ability( $input );

		$this->assertSame( array( $own ), wp_list_pluck( $contributor['items'], 'id' ), 'The contributor should see only their own private attachment.' );
		$this->assertSame( 1, $contributor['pagination']['total'], 'The total should leave out the private attachment of another user.' );

		$this->login_as( 'editor' );
		$editor = $this->run_ability( $input );

		$this->assertSameSets( array( $own, self::$post_ids['private'] ), wp_list_pluck( $editor['items'], 'id' ), 'The editor should see both private attachments.' );
		$this->assertSame( 2, $editor['pagination']['total'], 'The total should count both private attachments for the editor.' );
	}

	/**
	 * An attachment whose parent no longer exists counts as unattached and is listed.
	 *
	 * @ticket 66719
	 */
	public function test_attachment_whose_parent_no_longer_exists_is_listed(): void {
		global $wpdb;

		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-orphan.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$wpdb->update( $wpdb->posts, array( 'post_parent' => REST_TESTS_IMPOSSIBLY_HIGH_NUMBER ), array( 'ID' => $id ) );
		clean_post_cache( $id );

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$this->assertSame( array( $id ), $this->query_ids( array( 'where' => array( 'ids' => array( $id ) ) ) ), 'An attachment of a missing parent should be listed.' );
	}

	/**
	 * An attachment whose parent has a public status other than `publish` is listed for a
	 * caller without any capability.
	 *
	 * @ticket 66719
	 */
	public function test_attachment_of_a_parent_in_a_public_custom_status_is_listed(): void {
		register_post_status(
			'mdt_public_archive',
			array(
				'label'  => 'Public archive',
				'public' => true,
			)
		);

		$parent = self::factory()->post->create(
			array(
				'post_status' => 'mdt_public_archive',
				'post_author' => self::$user_ids['editor'],
			)
		);
		$id     = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-public-archive.jpg',
				'post_parent'    => $parent,
				'post_mime_type' => 'image/jpeg',
				'post_author'    => self::$user_ids['editor'],
			)
		);

		$this->login_as( 'no_caps' );
		$this->register_abilities();

		$ids = $this->query_ids( array( 'where' => array( 'ids' => array( $id ) ) ) );

		$this->assertSame( array( $id ), $ids, 'An attachment of a parent in a public status should be listed.' );
	}

	/**
	 * An attachment of a published post is listed for a caller without any capability only
	 * while the parent's type has `show_in_abilities` on.
	 *
	 * @ticket 66719
	 */
	public function test_attachment_of_a_published_post_needs_the_parent_type_shown(): void {
		$this->login_as( 'no_caps' );
		$this->register_abilities();

		$input = array( 'where' => array( 'ids' => array( self::$post_ids['attached'] ) ) );

		$this->assertSame( array( self::$post_ids['attached'] ), $this->query_ids( $input ), 'The attachment should be listed while the post type has show_in_abilities on.' );

		get_post_type_object( 'post' )->show_in_abilities = false;

		$this->assertSame( array(), $this->query_ids( $input ), 'The attachment should not be listed while the post type has show_in_abilities off.' );
	}

	/**
	 * An attachment of a published post stays listed for a subscriber while the parent's type
	 * has `show_in_abilities` off: the parent only matters when the caller cannot read the
	 * attachment itself.
	 *
	 * @ticket 66719
	 */
	public function test_attachment_of_a_published_post_is_listed_for_a_reader_while_the_parent_type_is_hidden(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$input = array( 'where' => array( 'ids' => array( self::$post_ids['attached'] ) ) );

		get_post_type_object( 'post' )->show_in_abilities = false;

		$this->assertTrue( current_user_can( 'read_post', self::$post_ids['attached'] ), 'The subscriber should be able to read the attachment.' );
		$this->assertSame( array( self::$post_ids['attached'] ), $this->query_ids( $input ), 'The attachment should be listed while the post type has show_in_abilities off.' );
	}

	/**
	 * Two attachments that are each other's parent end the query without an error and are
	 * not listed.
	 *
	 * @ticket 66719
	 */
	public function test_attachments_in_a_parent_loop_are_not_listed(): void {
		global $wpdb;

		$first  = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-loop-1.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$second = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-loop-2.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$wpdb->update( $wpdb->posts, array( 'post_parent' => $second ), array( 'ID' => $first ) );
		$wpdb->update( $wpdb->posts, array( 'post_parent' => $first ), array( 'ID' => $second ) );
		clean_post_cache( $first );
		clean_post_cache( $second );

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$result = $this->run_ability(
			array(
				'where'  => array( 'ids' => array( $first, $second ) ),
				'fields' => array( 'id' ),
			)
		);

		$this->assertNotWPError( $result, 'A parent loop should not make the query fail.' );
		$this->assertSame( array(), $result['items'], 'No attachment of the loop should be listed.' );
	}

	/**
	 * A parent chain that loops back through a published post ends at that post, so the
	 * attachment is read through it and is listed.
	 *
	 * @ticket 66719
	 */
	public function test_parent_loop_through_a_published_post_is_listed(): void {
		global $wpdb;

		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-loop-published.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$post_id       = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$wpdb->update( $wpdb->posts, array( 'post_parent' => $post_id ), array( 'ID' => $attachment_id ) );
		$wpdb->update( $wpdb->posts, array( 'post_parent' => $attachment_id ), array( 'ID' => $post_id ) );
		clean_post_cache( $attachment_id );
		clean_post_cache( $post_id );

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$this->assertSame( array( $attachment_id ), $this->query_ids( array( 'where' => array( 'ids' => array( $attachment_id ) ) ) ), 'An attachment whose parent loop goes through a published post should be listed.' );
	}

	/**
	 * An attachment that is its own parent counts as unattached and is listed.
	 *
	 * @ticket 66719
	 */
	public function test_attachment_that_is_its_own_parent_is_listed(): void {
		global $wpdb;

		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-self-parent.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$wpdb->update( $wpdb->posts, array( 'post_parent' => $id ), array( 'ID' => $id ) );
		clean_post_cache( $id );

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$this->assertSame( array( $id ), $this->query_ids( array( 'where' => array( 'ids' => array( $id ) ) ) ), 'An attachment that is its own parent should be listed.' );
	}

	/**
	 * The total counts an attachment the row check withholds, so a page can hold fewer items
	 * than the total.
	 *
	 * @ticket 66719
	 */
	public function test_total_counts_a_withheld_attachment(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$result = $this->run_ability(
			array(
				'where'  => array( 'ids' => array( self::$post_ids['private_parent'], self::$post_ids['unattached'] ) ),
				'fields' => array( 'id' ),
			)
		);

		$this->assertSame( array( self::$post_ids['unattached'] ), wp_list_pluck( $result['items'], 'id' ), 'Only the readable attachment should be listed.' );
		$this->assertSame(
			array(
				'total'       => 2,
				'total_pages' => 1,
			),
			$result['pagination'],
			'The total should count the withheld attachment.'
		);
	}

	/**
	 * When nothing matches every page is empty; a page past the last one is an error when
	 * something matches.
	 *
	 * @ticket 66719
	 */
	public function test_pages_past_the_end(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$this->assertSame(
			self::EMPTY_RESULT,
			$this->run_ability(
				array(
					'where'      => array( 'ids' => array( REST_TESTS_IMPOSSIBLY_HIGH_NUMBER ) ),
					'pagination' => array( 'page' => 3 ),
				)
			),
			'Every page of a query that matches nothing should be empty.'
		);

		$result = $this->run_ability(
			array(
				'where'      => array( 'ids' => array( self::$post_ids['unattached'] ) ),
				'pagination' => array( 'page' => 2 ),
			)
		);

		$this->assert_error( $result, 'media_invalid_page_number', 404, 'A page past the last one' );
		$this->assert_error_message( $result, 'The page number requested is larger than the number of pages available.', 'A page past the last one' );
	}

	/**
	 * Returns `where` values outside the input schema.
	 *
	 * @return array<string, array{where: array<string, mixed>}> The cases.
	 */
	public static function data_filter_values_outside_the_schema(): array {
		return array(
			'ID list of zero'          => array( array( 'ids' => array( 0 ) ) ),
			'status outside the set'   => array( array( 'status' => array( 'publish' ) ) ),
			'MIME type group'          => array( array( 'mime_type' => array( 'image' ) ) ),
			'MIME type wildcard'       => array( array( 'mime_type' => array( 'image/*' ) ) ),
			'MIME types in one string' => array( array( 'mime_type' => array( 'image/jpeg,image/png' ) ) ),
			'attached_to below zero'   => array( array( 'attached_to' => array( 'id' => -1 ) ) ),
			'attached_to without ID'   => array( array( 'attached_to' => array() ) ),
			'attached_to as an ID'     => array( array( 'attached_to' => 1 ) ),
			'empty author'             => array( array( 'author' => array() ) ),
		);
	}

	/**
	 * A filter value outside the input schema is invalid input.
	 *
	 * @ticket 66719
	 * @dataProvider data_filter_values_outside_the_schema
	 *
	 * @param array<string, mixed> $where The filters.
	 */
	public function test_filter_value_outside_the_schema_is_invalid_input( array $where ): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$this->assert_invalid_input( $this->run_ability( array( 'where' => $where ) ), 'A filter value outside the schema' );
	}

	/**
	 * Returns `where` values that a callback receives only when validation is skipped, with
	 * the path of the error.
	 *
	 * @return array<string, array{where: array<string, mixed>, path: string}> The cases.
	 */
	public static function data_unusable_filter_values(): array {
		return array(
			'empty slug list'      => array( array( 'slugs' => array() ), 'where[slugs]' ),
			'slug list of nothing' => array( array( 'slugs' => array( '' ) ), 'where[slugs]' ),
		);
	}

	/**
	 * With validation skipped, a filter value that cannot be applied is an invalid filter.
	 *
	 * @ticket 66719
	 * @dataProvider data_unusable_filter_values
	 *
	 * @param array<string, mixed> $where The filters.
	 * @param string               $path  The path of the error.
	 */
	public function test_unusable_filter_value_is_an_invalid_filter( array $where, string $path ): void {
		$this->login_as( 'editor' );
		$this->register_abilities();
		$this->skip_input_validation();

		$this->assert_error_with_params( $this->run_ability( array( 'where' => $where ) ), 'media_invalid_filter', $path, 'An unusable filter value' );
	}

	/**
	 * Returns page numbers below 1.
	 *
	 * @return array<string, array{page: int}> The page numbers.
	 */
	public static function data_page_numbers_below_one(): array {
		return array(
			'zero'             => array( 0 ),
			'negative'         => array( -2 ),
			'smallest integer' => array( PHP_INT_MIN ),
		);
	}

	/**
	 * With validation skipped, a page number below 1 reads the first page.
	 *
	 * @ticket 66719
	 * @dataProvider data_page_numbers_below_one
	 *
	 * @param int $page The page number.
	 */
	public function test_page_number_below_one_reads_the_first_page( int $page ): void {
		$this->login_as( 'editor' );
		$this->register_abilities();
		$this->skip_input_validation();

		$where    = array( 'attached_to' => array( 'id' => self::$post_ids['order_parent'] ) );
		$expected = $this->run_ability(
			array(
				'where'      => $where,
				'pagination' => array( 'per_page' => 2 ),
			)
		);
		$result   = $this->run_ability(
			array(
				'where'      => $where,
				'pagination' => array(
					'per_page' => 2,
					'page'     => $page,
				),
			)
		);

		$this->assertIsArray( $expected, 'The first page should be read.' );
		$this->assertSame( 4, $expected['pagination']['total'] ?? null, 'The query should match four attachments.' );
		$this->assertSame( $expected, $result, 'The result should be the first page.' );
	}

	/**
	 * Returns page sizes outside the allowed range, with the page size the query runs with.
	 *
	 * @return array<string, array{per_page: int, expected: int}> The page sizes.
	 */
	public static function data_page_sizes_out_of_range(): array {
		return array(
			'zero'              => array( 0, 10 ),
			'negative'          => array( -1, 10 ),
			'smallest integer'  => array( PHP_INT_MIN, 10 ),
			'above the maximum' => array( 101, 100 ),
			'largest integer'   => array( PHP_INT_MAX, 100 ),
		);
	}

	/**
	 * With validation skipped, a page size below 1 reads the default page size, and one above
	 * the maximum reads the maximum.
	 *
	 * @ticket 66719
	 * @dataProvider data_page_sizes_out_of_range
	 *
	 * @param int $per_page The page size.
	 * @param int $expected The page size the query should run with.
	 */
	public function test_page_size_out_of_range_is_clamped( int $per_page, int $expected ): void {
		$this->login_as( 'editor' );
		$this->register_abilities();
		$this->skip_input_validation();

		$query_page_sizes = array();
		add_action(
			'pre_get_posts',
			static function ( WP_Query $query ) use ( &$query_page_sizes ): void {
				$query_page_sizes[] = $query->get( 'posts_per_page' );
			}
		);

		$result = $this->run_ability( array( 'pagination' => array( 'per_page' => $per_page ) ) );

		$this->assertIsArray( $result, 'The query should succeed.' );
		$this->assertSame( $expected, $query_page_sizes[0] ?? null, 'The query should run with the clamped page size.' );
	}

	/**
	 * Returns `fields` values that select the default fields.
	 *
	 * @return array<string, array{fields: list<string>|null}> The values.
	 */
	public static function data_default_field_inputs(): array {
		return array(
			'no fields'    => array( null ),
			'empty fields' => array( array() ),
		);
	}

	/**
	 * Without fields, an item holds the default fields, with only the rendered title; an
	 * empty field list counts as not sent.
	 *
	 * @ticket 66719
	 * @dataProvider data_default_field_inputs
	 *
	 * @param list<string>|null $fields The fields, or null to send none.
	 */
	public function test_default_fields( ?array $fields ): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$id   = self::$post_ids['unattached'];
		$item = $this->query_item( $id, $fields );

		$this->assertSameSets( self::DEFAULT_KEYS, array_keys( $item ), 'The item should hold the default fields.' );
		$this->assertSame( array( 'rendered' ), array_keys( $item['title'] ), 'The title should hold only the rendered value.' );
		$this->assertSame( $id, $item['id'], 'The ID should be the attachment ID.' );
		$this->assertSame( 'inherit', $item['status'], 'The status should be the stored one.' );
		$this->assertSame( 'image', $item['media_type'], 'The media type should be image.' );
		$this->assertSame( 'image/jpeg', $item['mime_type'], 'The MIME type should be the stored one.' );
		$this->assertSame( wp_get_attachment_url( $id ), $item['source_url'], 'The source URL should be the attachment URL.' );
	}

	/**
	 * Returns field lists with the keys and sub-keys they select for an editor.
	 *
	 * @return array<string, array{fields: list<string>, expected: array<string, list<string>|null>}> The cases.
	 */
	public static function data_field_selections(): array {
		return array(
			'ID only'                 => array( array( 'id' ), array( 'id' => null ) ),
			'dates'                   => array(
				array( 'date.gmt', 'modified' ),
				array(
					'id'       => null,
					'date'     => array( 'gmt' ),
					'modified' => array( 'site', 'gmt' ),
				),
			),
			'author with attached_to' => array(
				array( 'author.slug', 'attached_to' ),
				array(
					'id'          => null,
					'author'      => array( 'slug' ),
					'attached_to' => array( 'id' ),
				),
			),
			'whole top-level keys'    => array(
				array( 'link', 'caption', 'description', 'alt_text', 'filename', 'author' ),
				array(
					'id'          => null,
					'link'        => null,
					'caption'     => array( 'raw', 'rendered' ),
					'description' => array( 'raw', 'rendered' ),
					'alt_text'    => null,
					'filename'    => null,
					'author'      => array( 'id', 'name', 'slug' ),
				),
			),
		);
	}

	/**
	 * `fields` selects exactly the keys and sub-keys asked for, next to the ID.
	 *
	 * @ticket 66719
	 * @dataProvider data_field_selections
	 *
	 * @param list<string>                     $fields   The fields.
	 * @param array<string, list<string>|null> $expected The expected keys, with their sub-keys.
	 */
	public function test_fields_select_exact_keys( array $fields, array $expected ): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( self::$post_ids['unattached'], $fields );

		$this->assertSameSets( array_keys( $expected ), array_keys( $item ), 'The item should hold exactly the selected keys.' );
		foreach ( $expected as $key => $sub_keys ) {
			if ( null !== $sub_keys ) {
				$this->assertSameSets( $sub_keys, array_keys( $item[ $key ] ), "The {$key} key should hold exactly the selected sub-keys." );
			}
		}
	}

	/**
	 * Raw values need `edit_post` on the item; an object left without any sub-field is left
	 * out.
	 *
	 * @ticket 66719
	 */
	public function test_raw_values_need_edit_post(): void {
		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$id = self::$post_ids['editor_image'];

		$item = $this->query_item( $id, array( 'title', 'caption', 'description' ) );
		$this->assertSame( array( 'rendered' ), array_keys( $item['title'] ), 'The title should hold only the rendered value.' );
		$this->assertSame( array( 'rendered' ), array_keys( $item['caption'] ), 'The caption should hold only the rendered value.' );
		$this->assertSame( array( 'rendered' ), array_keys( $item['description'] ), 'The description should hold only the rendered value.' );

		$this->assertSame( array( 'id' ), array_keys( $this->query_item( $id, array( 'title.raw' ) ) ), 'A title left without a sub-field should be left out.' );
	}

	/**
	 * Rendered values: the title without a status prefix, an empty caption as an excerpt of
	 * the description, and the description through the content filters, with the global post
	 * the same after the call.
	 *
	 * @ticket 66719
	 */
	public function test_rendered_values(): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-rendered.jpg',
				'post_status'    => 'private',
				'post_mime_type' => 'image/jpeg',
				'post_author'    => self::$user_ids['editor'],
				'post_title'     => 'Secret title',
				'post_excerpt'   => '',
				'post_content'   => 'Description words.',
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$GLOBALS['post'] = get_post( self::$post_ids['post'] );
		$global_before   = $GLOBALS['post'];

		$item = $this->query_item( $id, array( 'title.rendered', 'caption.rendered', 'description.rendered' ), array( 'private' ) );

		$this->assertSame( $global_before, $GLOBALS['post'], 'The global post should be the same after the call.' );
		$this->assertSame( 'Secret title', $item['title']['rendered'], 'The rendered title should have no status prefix.' );
		$this->assertStringContainsString( 'Description words.', $item['caption']['rendered'], 'An empty caption should render an excerpt of the description.' );

		$rendered = $item['description']['rendered'];
		$this->assertStringContainsString( '<p class="attachment">', $rendered, 'The rendered description should hold the attachment markup.' );
		$this->assertLessThan( strpos( $rendered, 'Description words.' ), strpos( $rendered, '<p class="attachment">' ), 'The attachment markup should come before the text.' );
	}

	/**
	 * Core's title prefixes work as before after a call that returns rendered titles.
	 *
	 * @ticket 66719
	 */
	public function test_title_prefixes_work_after_the_call(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$private_before   = self::get_hook_callbacks( 'private_title_format' );
		$protected_before = self::get_hook_callbacks( 'protected_title_format' );

		$this->query_item( self::$post_ids['private'], array( 'title.rendered' ), array( 'private' ) );

		$this->assertSame( $private_before, self::get_hook_callbacks( 'private_title_format' ), 'The private title format filter should have the callbacks it had before.' );
		$this->assertSame( $protected_before, self::get_hook_callbacks( 'protected_title_format' ), 'The protected title format filter should have the callbacks it had before.' );
		$this->assertStringStartsWith( 'Private: ', get_the_title( self::$post_ids['private_post'] ), 'The title of a private post should still have the prefix.' );
	}

	/**
	 * Stored values are returned as stored: status, slug, MIME type, link, alt text, parent
	 * and the media type.
	 *
	 * @ticket 66719
	 */
	public function test_stored_values(): void {
		update_post_meta( self::$post_ids['attached'], '_wp_attachment_image_alt', 'Stored alt' );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$fields   = array( 'status', 'slug', 'mime_type', 'link', 'alt_text', 'attached_to', 'media_type' );
		$attached = $this->query_item( self::$post_ids['attached'], $fields );
		$pdf      = $this->query_item( self::$post_ids['pdf'], $fields );

		$this->assertSame( 'inherit', $attached['status'], 'The status should be the stored one.' );
		$this->assertSame( get_post_field( 'post_name', self::$post_ids['attached'] ), $attached['slug'], 'The slug should be the stored one.' );
		$this->assertSame( get_permalink( self::$post_ids['attached'] ), $attached['link'], 'The link should be the permalink.' );
		$this->assertSame( 'Stored alt', $attached['alt_text'], 'The alt text should be the stored one.' );
		$this->assertSame( array( 'id' => self::$post_ids['post'] ), $attached['attached_to'], 'The attached_to ID should be the parent ID.' );
		$this->assertSame( 'image', $attached['media_type'], 'An image should have the media type image.' );
		$this->assertSame( 'application/pdf', $pdf['mime_type'], 'The MIME type should be the stored one.' );
		$this->assertSame( '', $pdf['alt_text'], 'A missing alt text should be an empty string.' );
		$this->assertSame( array( 'id' => 0 ), $pdf['attached_to'], 'An unattached attachment should have the attached_to ID 0.' );
		$this->assertSame( 'application', $pdf['media_type'], 'A PDF should have the media type application.' );
	}

	/**
	 * Returns stored MIME types with a file name and the media type they give.
	 *
	 * @return array<string, array{mime_type: string, file: string, media_type: string}> The cases.
	 */
	public static function data_stored_mime_types(): array {
		return array(
			'SVG image'               => array( 'image/svg+xml', 'mdt-type-logo.svg', 'image' ),
			'image without a file'    => array( 'image/jpeg', '', 'image' ),
			'type stored in capitals' => array( 'Image/PNG', 'mdt-type-capitals.png', 'image' ),
			'video'                   => array( 'video/mp4', 'mdt-type-clip.mp4', 'video' ),
			'type outside the filter' => array( 'font/woff2', 'mdt-type-font.woff2', 'font' ),
			'type without a slash'    => array( 'import', 'mdt-type-import.xml', 'import' ),
			'no type'                 => array( '', 'mdt-type-none.bin', '' ),
		);
	}

	/**
	 * The media type is the part of the stored MIME type before the slash, in lowercase, and
	 * a media type the filter lists finds the attachment again.
	 *
	 * @ticket 66719
	 * @dataProvider data_stored_mime_types
	 *
	 * @param string $mime_type  The stored MIME type.
	 * @param string $file       The stored file, or an empty string for none.
	 * @param string $media_type The expected media type.
	 */
	public function test_media_type_is_the_part_of_the_mime_type_before_the_slash( string $mime_type, string $file, string $media_type ): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '' === $file ? '' : '2026/01/' . $file,
				'post_mime_type' => $mime_type,
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( $id, array( 'media_type', 'mime_type' ) );

		$this->assertSame( $mime_type, $item['mime_type'], 'The MIME type should be the stored one.' );
		$this->assertSame( $media_type, $item['media_type'], 'The media type should be the part of the MIME type before the slash.' );

		if ( in_array( $media_type, array( 'application', 'audio', 'image', 'text', 'video' ), true ) ) {
			$this->assertSame(
				array( $id ),
				$this->query_ids(
					array(
						'where' => array(
							'ids'        => array( $id ),
							'media_type' => array( $media_type ),
						),
					)
				),
				'The media type filter should find the attachment by its media type.'
			);
		}
	}

	/**
	 * The file name and file size are left out when the attachment has no file, and the
	 * source URL is then the attachment's GUID.
	 *
	 * @ticket 66719
	 */
	public function test_file_keys_are_left_out_without_a_file(): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '',
				'post_mime_type' => 'image/jpeg',
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( $id, array( 'source_url', 'filename', 'filesize' ) );

		$this->assertSameSets( array( 'id', 'source_url' ), array_keys( $item ), 'The file name and file size should be left out.' );
		$this->assertNotEmpty( get_the_guid( $id ), 'The attachment should have a GUID.' );
		$this->assertSame( get_the_guid( $id ), $item['source_url'], 'The source URL should be the GUID.' );
		$this->assertSame( wp_get_attachment_url( $id ), $item['source_url'], 'The source URL should be the attachment URL.' );
	}

	/**
	 * For a large image stored with a scaled copy, the file name is the original upload's,
	 * and the file size is the stored one, the scaled copy's, without checking a file.
	 *
	 * @ticket 66719
	 */
	public function test_file_size_of_a_scaled_image_is_the_stored_one(): void {
		add_filter(
			'big_image_size_threshold',
			static function () {
				return 1000;
			}
		);

		$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image-large.jpg' );

		$original = wp_get_original_image_path( $id );
		$scaled   = get_attached_file( $id );
		$metadata = wp_get_attachment_metadata( $id );

		$this->assertNotSame( $original, $scaled, 'The attached file should be a scaled copy.' );
		$this->assertSame( wp_filesize( $scaled ), $metadata['filesize'], 'The stored file size should be the scaled copy\'s.' );
		$this->assertNotSame( wp_filesize( $original ), $metadata['filesize'], 'The original and the scaled copy should differ in size.' );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$file_checks = new MockAction();
		add_filter( 'pre_wp_filesize', array( $file_checks, 'filter' ) );

		$item = $this->query_item( $id, array( 'filename', 'filesize' ) );

		$this->assertSame( wp_basename( $original ), $item['filename'], 'The file name should be the original file\'s.' );
		$this->assertSame( $metadata['filesize'], $item['filesize'], 'The file size should be the stored one.' );
		$this->assertSame( 0, $file_checks->get_call_count(), 'No file should be checked for its size.' );
	}

	/**
	 * For an image stored without a file size, the size is read from the original file.
	 *
	 * @ticket 66719
	 */
	public function test_file_size_is_read_from_the_original_file_when_none_is_stored(): void {
		$id = self::$post_ids['unattached'];

		add_filter(
			'get_attached_file',
			static function () {
				return DIR_TESTDATA . '/images/canola.jpg';
			}
		);
		wp_update_attachment_metadata( $id, array( 'original_image' => 'test-image-large.jpg' ) );

		$original = DIR_TESTDATA . '/images/test-image-large.jpg';

		$this->assertSame( $original, wp_get_original_image_path( $id ), 'The original file should not be the attached one.' );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( $id, array( 'filename', 'filesize' ) );

		$this->assertSame( 'test-image-large.jpg', $item['filename'], 'The file name should be the original file\'s.' );
		$this->assertSame( filesize( $original ), $item['filesize'], 'The file size should be the original file\'s.' );
	}

	/**
	 * For a file that is not a scaled copy, the file size is the one stored in the metadata,
	 * also when the file cannot be read.
	 *
	 * @ticket 66719
	 */
	public function test_file_size_of_a_file_that_is_not_scaled_comes_from_the_metadata(): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-document.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);
		wp_update_attachment_metadata( $id, array( 'filesize' => 4321 ) );

		$this->assertFalse( wp_get_original_image_path( $id ), 'A PDF should have no original image.' );
		$this->assertFileDoesNotExist( get_attached_file( $id ), 'The attached file should not exist.' );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( $id, array( 'filename', 'filesize' ) );

		$this->assertSame( 'mdt-document.pdf', $item['filename'], 'The file name should be the attached file\'s.' );
		$this->assertSame( 4321, $item['filesize'], 'The file size should be the stored one.' );
	}

	/**
	 * The source URL is null when the attachment URL is false, both when it is asked for and
	 * with the default fields.
	 *
	 * @ticket 66719
	 */
	public function test_source_url_is_null_when_the_attachment_url_is_false(): void {
		add_filter( 'wp_get_attachment_url', '__return_empty_string' );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$this->assertFalse( wp_get_attachment_url( self::$post_ids['unattached'] ), 'The attachment URL should be false.' );

		$item = $this->query_item( self::$post_ids['unattached'], array( 'source_url' ) );

		$this->assertSame(
			array(
				'id'         => self::$post_ids['unattached'],
				'source_url' => null,
			),
			$item,
			'The source URL should be null.'
		);

		$item = $this->query_item( self::$post_ids['unattached'], null );

		$this->assertArrayHasKey( 'source_url', $item, 'The default fields should hold the source URL.' );
		$this->assertNull( $item['source_url'], 'The source URL should be null with the default fields.' );
	}

	/**
	 * The media details hold only the width, height, length and sizes, as integers, with a
	 * full size next to the sub-sizes; a sub-size without a file or a height is left out.
	 *
	 * @ticket 66719
	 */
	public function test_media_details_from_the_stored_metadata(): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-meta.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'width'      => '640',
				'height'     => 480,
				'length'     => '12',
				'file'       => '2026/01/mdt-meta.jpg',
				'filesize'   => 1234,
				'sizes'      => array(
					'thumbnail' => array(
						'file'      => 'mdt-meta-150x150.jpg',
						'width'     => 150,
						'height'    => 150,
						'mime-type' => 'image/jpeg',
					),
					'broken'    => array(
						'file'      => 'mdt-meta-broken.jpg',
						'width'     => 10,
						'mime-type' => 'image/jpeg',
					),
					'medium'    => array(
						'width'     => 300,
						'height'    => 225,
						'mime-type' => 'image/jpeg',
					),
				),
				'image_meta' => array( 'title' => 'Not returned' ),
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$details = $this->query_item( $id, array( 'media_details' ) )['media_details'];

		$this->assertSameSets( array( 'width', 'height', 'length', 'sizes' ), array_keys( $details ), 'The media details should hold only the width, height, length and sizes.' );
		$this->assertSame( 640, $details['width'], 'The width should be an integer.' );
		$this->assertSame( 480, $details['height'], 'The height should be an integer.' );
		$this->assertSame( 12, $details['length'], 'The length should be an integer.' );
		$this->assertSameSets( array( 'thumbnail', 'full' ), array_keys( (array) $details['sizes'] ), 'The sizes should hold the complete sub-size and the full size.' );

		$sizes = (array) $details['sizes'];
		$this->assertSame(
			array(
				'width'      => 150,
				'height'     => 150,
				'mime_type'  => 'image/jpeg',
				'source_url' => dirname( wp_get_attachment_url( $id ) ) . '/mdt-meta-150x150.jpg',
			),
			(array) $sizes['thumbnail'],
			'The sub-size should hold its width, height, MIME type and URL.'
		);
		$this->assertSame(
			array(
				'width'      => 640,
				'height'     => 480,
				'mime_type'  => 'image/jpeg',
				'source_url' => wp_get_attachment_url( $id ),
			),
			(array) $sizes['full'],
			'The full size should hold the width, height, MIME type and URL of the file.'
		);
	}

	/**
	 * The full size is still added when no stored sub-size is complete, without a PHP warning
	 * or notice.
	 *
	 * @ticket 66719
	 */
	public function test_full_size_is_added_when_no_sub_size_is_complete(): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-meta-only-broken.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'width'  => 640,
				'height' => 480,
				'file'   => '2026/01/mdt-meta-only-broken.jpg',
				'sizes'  => array(
					'thumbnail' => array(
						'file'      => 'mdt-meta-only-broken-150x150.jpg',
						'width'     => 150,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$details = $this->query_item( $id, array( 'media_details' ) )['media_details'];
		$this->assertSame( array( 'full' ), array_keys( (array) $details['sizes'] ), 'The sizes should hold exactly the full size.' );
	}

	/**
	 * For a file that is not an image, every size is left out when the stored full size
	 * lacks its height, and the call succeeds without a PHP warning or notice.
	 *
	 * @ticket 66719
	 */
	public function test_sizes_of_a_file_whose_full_size_lacks_a_height_are_left_out(): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-meta-document.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'filesize' => 7175,
				'sizes'    => array(
					'full'      => array(
						'file'      => 'mdt-meta-document-pdf.jpg',
						'width'     => 1088,
						'mime-type' => 'image/jpeg',
					),
					'thumbnail' => array(
						'file'      => 'mdt-meta-document-pdf-116x150.jpg',
						'width'     => 116,
						'height'    => 150,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$details = $this->query_item( $id, array( 'media_details' ) )['media_details'];

		$this->assertArrayHasKey( 'sizes', (array) $details, 'The media details should hold the sizes.' );
		$this->assert_empty_object( $details['sizes'], 'Every size should be left out.' );
	}

	/**
	 * For a file that is not an image, the full size is its preview image and has the MIME
	 * type stored for that preview, not the MIME type of the file.
	 *
	 * @ticket 66719
	 */
	public function test_full_size_of_a_pdf_has_the_preview_mime_type(): void {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-meta-preview.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'filesize' => 7175,
				'sizes'    => array(
					'full'      => array(
						'file'      => 'mdt-meta-preview-pdf.jpg',
						'width'     => 1088,
						'height'    => 1408,
						'mime-type' => 'image/jpeg',
					),
					'thumbnail' => array(
						'file'      => 'mdt-meta-preview-pdf-116x150.jpg',
						'width'     => 116,
						'height'    => 150,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$sizes = (array) $this->query_item( $id, array( 'media_details.sizes' ) )['media_details']['sizes'];

		$this->assertArrayHasKey( 'full', $sizes, 'The sizes should hold the full size.' );
		$this->assertSame( 'image/jpeg', $sizes['full']['mime_type'], 'The full size should have the MIME type of the preview image.' );
		$this->assertSame( 'image/jpeg', $sizes['thumbnail']['mime_type'], 'The sub-size should have its stored MIME type.' );
	}

	/**
	 * The sizes are an empty object without sub-sizes, and the media details are an empty
	 * object without metadata.
	 *
	 * @ticket 66719
	 */
	public function test_media_details_without_sizes_or_metadata(): void {
		$with_meta = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-no-sizes.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		wp_update_attachment_metadata(
			$with_meta,
			array(
				'width'  => 10,
				'height' => 10,
				'file'   => '2026/01/mdt-no-sizes.jpg',
				'sizes'  => array(),
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$details = $this->query_item( $with_meta, array( 'media_details' ) )['media_details'];
		$this->assert_empty_object( $details['sizes'], 'The sizes should be an empty object without sub-sizes.' );

		$without = $this->query_item( self::$post_ids['unattached'], array( 'media_details' ) );
		$this->assert_empty_object( $without['media_details'], 'The media details should be an empty object without metadata.' );
	}

	/**
	 * Without metadata, the media details asked for only through a sub-path are left out.
	 *
	 * @ticket 66719
	 */
	public function test_media_details_asked_for_through_a_sub_path_are_left_out_without_metadata(): void {
		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( self::$post_ids['unattached'], array( 'media_details.sizes' ) );

		$this->assertSame( array( 'id' ), array_keys( $item ), 'The item should hold only the ID.' );
	}

	/**
	 * Dates are returned as a site date and a GMT date.
	 *
	 * @ticket 66719
	 */
	public function test_dates(): void {
		update_option( 'timezone_string', 'America/New_York' );

		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-dates.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_date'      => '2021-03-04 05:06:07',
				'post_date_gmt'  => '2021-03-04 10:06:07',
			)
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( $id, array( 'date' ) );

		$this->assertSame( '2021-03-04T05:06:07-05:00', $item['date']['site'], 'The site date should be the stored date.' );
		$this->assertSame( '2021-03-04T10:06:07+00:00', $item['date']['gmt'], 'The GMT date should be the stored GMT date.' );
	}

	/**
	 * Returns the date fields with their columns.
	 *
	 * @return array<string, array{field: string, column: string, gmt_column: string}> The cases.
	 */
	public static function data_date_columns(): array {
		return array(
			'date'     => array( 'date', 'post_date', 'post_date_gmt' ),
			'modified' => array( 'modified', 'post_modified', 'post_modified_gmt' ),
		);
	}

	/**
	 * Without a stored GMT date, the GMT date is derived from the site date.
	 *
	 * @ticket 66719
	 * @dataProvider data_date_columns
	 *
	 * @param string $field      The output field.
	 * @param string $column     The site date column.
	 * @param string $gmt_column The GMT date column.
	 */
	public function test_gmt_date_is_derived_from_the_site_date( string $field, string $column, string $gmt_column ): void {
		global $wpdb;

		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 2 );

		$id = self::factory()->attachment->create_object(
			array(
				'file'           => "2026/01/mdt-derived-{$field}.jpg",
				'post_mime_type' => 'image/jpeg',
			)
		);
		$wpdb->update(
			$wpdb->posts,
			array(
				$column     => '2021-03-04 05:06:07',
				$gmt_column => '0000-00-00 00:00:00',
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( $id, array( $field ) );

		$this->assertSame( '2021-03-04T05:06:07+02:00', $item[ $field ]['site'], 'The site date should be the stored site date.' );
		$this->assertSame( '2021-03-04T03:06:07+00:00', $item[ $field ]['gmt'], 'The GMT date should be derived from the site date.' );
	}

	/**
	 * Without either stored column, the site and GMT dates are null.
	 *
	 * @ticket 66719
	 * @dataProvider data_date_columns
	 *
	 * @param string $field      The output field.
	 * @param string $column     The site date column.
	 * @param string $gmt_column The GMT date column.
	 */
	public function test_dates_are_null_without_a_stored_date( string $field, string $column, string $gmt_column ): void {
		global $wpdb;

		$id = self::factory()->attachment->create_object(
			array(
				'file'           => "2026/01/mdt-no-{$field}.jpg",
				'post_mime_type' => 'image/jpeg',
			)
		);
		$wpdb->update(
			$wpdb->posts,
			array(
				$column     => '0000-00-00 00:00:00',
				$gmt_column => '0000-00-00 00:00:00',
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( $id, array( $field ) );

		$this->assertSame(
			array(
				'site' => null,
				'gmt'  => null,
			),
			$item[ $field ],
			'The site and GMT dates should be null without a stored date.'
		);
	}

	/**
	 * A stored date at the Unix epoch is returned: a timestamp of zero is a date, not a
	 * date that could not be parsed.
	 *
	 * @ticket 66719
	 * @dataProvider data_date_columns
	 *
	 * @param string $field      The output field.
	 * @param string $column     The site date column.
	 * @param string $gmt_column The GMT date column.
	 */
	public function test_date_at_the_unix_epoch_is_returned( string $field, string $column, string $gmt_column ): void {
		global $wpdb;

		$id = self::factory()->attachment->create_object(
			array(
				'file'           => "2026/01/mdt-epoch-{$field}.jpg",
				'post_mime_type' => 'image/jpeg',
			)
		);
		$wpdb->update(
			$wpdb->posts,
			array(
				$column     => '1970-01-01 00:00:00',
				$gmt_column => '1970-01-01 00:00:00',
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$item = $this->query_item( $id, array( $field ) );

		$this->assertSame(
			array(
				'site' => '1970-01-01T00:00:00+00:00',
				'gmt'  => '1970-01-01T00:00:00+00:00',
			),
			$item[ $field ],
			'A date at the Unix epoch should be returned.'
		);
	}

	/**
	 * Returns viewers and authors, with whether the viewer may see the author.
	 *
	 * @return array<string, array{viewer: string, attachment: string, author: string, visible: bool}> The cases.
	 */
	public static function data_author_visibility(): array {
		return array(
			'subscriber, user with published posts' => array( 'subscriber', 'editor_image', 'editor', true ),
			'subscriber, user without posts'        => array( 'subscriber', 'no_posts_author_image', 'author_without_posts', false ),
			'administrator, user without posts'     => array( 'administrator', 'no_posts_author_image', 'author_without_posts', true ),
			'the user themself'                     => array( 'author_without_posts', 'no_posts_author_image', 'author_without_posts', true ),
		);
	}

	/**
	 * The author's ID is always returned; the name and slug only when the caller may see the
	 * user.
	 *
	 * @ticket 66719
	 * @dataProvider data_author_visibility
	 *
	 * @param string $viewer     The role of the caller.
	 * @param string $attachment The attachment, as a fixture name.
	 * @param string $author     The author, as a fixture name.
	 * @param bool   $visible    Whether the caller may see the author.
	 */
	public function test_author_visibility( string $viewer, string $attachment, string $author, bool $visible ): void {
		$this->login_as( $viewer );
		$this->register_abilities();

		$user     = get_userdata( self::$user_ids[ $author ] );
		$expected = array(
			'id'   => $user->ID,
			'name' => $visible ? $user->display_name : null,
			'slug' => $visible ? $user->user_nicename : null,
		);

		$item = $this->query_item( self::$post_ids[ $attachment ], array( 'author' ) );

		$this->assertSame( $expected, $item['author'], 'The author should be named only when the caller may see the user.' );
	}

	/**
	 * Returns post types the only published post of an author can be in without making the
	 * author visible.
	 *
	 * @return array<string, array{args: array<string, bool>}> The post type arguments.
	 */
	public static function data_post_types_that_do_not_show_the_author(): array {
		return array(
			'public, not exposed to abilities'   => array(
				array(
					'public'            => true,
					'show_in_abilities' => false,
				),
			),
			'exposed to abilities, not viewable' => array(
				array(
					'public'            => false,
					'show_in_abilities' => true,
				),
			),
		);
	}

	/**
	 * A published post in a post type that is not exposed to abilities or not viewable does
	 * not make its author visible.
	 *
	 * @ticket 66719
	 * @dataProvider data_post_types_that_do_not_show_the_author
	 *
	 * @param array<string, bool> $args The post type arguments.
	 */
	public function test_author_of_a_post_type_that_does_not_show_the_author( array $args ): void {
		register_post_type( 'mdt_author_type', $args );

		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create(
			array(
				'post_type'   => 'mdt_author_type',
				'post_status' => 'publish',
				'post_author' => $author,
			)
		);
		$attachment = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-author-type.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_author'    => $author,
			)
		);

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$item = $this->query_item( $attachment, array( 'author' ) );

		$this->assertSame(
			array(
				'id'   => $author,
				'name' => null,
				'slug' => null,
			),
			$item['author'],
			'The author should not be named.'
		);
	}

	/**
	 * A published post in a post type limited to other abilities still makes its author
	 * visible, as the author is only referenced.
	 *
	 * @ticket 66844
	 */
	public function test_author_of_a_post_type_limited_to_other_abilities_is_visible(): void {
		register_post_type(
			'mdt_limited_type',
			array(
				'public'            => true,
				'show_in_abilities' => true,
				'allowed_abilities' => array( 'acme/other' ),
			)
		);

		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create(
			array(
				'post_type'   => 'mdt_limited_type',
				'post_status' => 'publish',
				'post_author' => $author,
			)
		);
		$attachment = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-limited-type.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_author'    => $author,
			)
		);

		$this->login_as( 'subscriber' );
		$this->register_abilities();

		$item = $this->query_item( $attachment, array( 'author' ) );

		$this->assertSame( $author, $item['author']['id'], 'The author should be returned.' );
		$this->assertSame( get_userdata( $author )->user_nicename, $item['author']['slug'], 'The author should be named.' );
	}

	/**
	 * Whether the author is visible is worked out for each caller, also in the same request.
	 *
	 * @ticket 66719
	 */
	public function test_author_visibility_is_worked_out_for_each_caller(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create(
			array(
				'post_status' => 'private',
				'post_author' => $author,
			)
		);
		$attachment = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/01/mdt-private-post-author.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_author'    => $author,
			)
		);
		$user       = get_userdata( $author );

		$input = array(
			'where'  => array( 'ids' => array( $attachment ) ),
			'fields' => array( 'author' ),
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$editor_result = $this->run_ability( $input );

		$this->login_as( 'subscriber' );
		$subscriber_result = $this->run_ability( $input );

		$this->assertIsArray( $editor_result, 'The query of the editor should succeed.' );
		$this->assertIsArray( $subscriber_result, 'The query of the subscriber should succeed.' );
		$this->assertSame(
			array(
				'id'   => $author,
				'name' => $user->display_name,
				'slug' => $user->user_nicename,
			),
			$editor_result['items'][0]['author'] ?? null,
			'An editor should see the author of a private post.'
		);
		$this->assertSame(
			array(
				'id'   => $author,
				'name' => null,
				'slug' => null,
			),
			$subscriber_result['items'][0]['author'] ?? null,
			'A subscriber should not see an author whose only post is private.'
		);
	}
}
