<?php

declare( strict_types=1 );

require_once __DIR__ . '/testcase-content-write-ability.php';
require_once __DIR__ . '/trait-content-data-write-tests.php';

/**
 * Tests for the core/content-create ability shipped with the Abilities API.
 *
 * @covers WP_Abilities_Content
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCoreContentCreateAbility extends WP_Abilities_Content_Write_UnitTestCase {

	use WP_Abilities_Content_Data_Write_Tests;

	/**
	 * The name of the ability under test.
	 *
	 * @since 7.3.0
	 *
	 * @var string
	 */
	protected const ABILITY = 'core/content-create';

	/**
	 * The label of the ability under test.
	 *
	 * @since 7.3.0
	 *
	 * @var string
	 */
	protected const LABEL = 'Create Content';

	/**
	 * The annotations of the ability under test.
	 *
	 * @since 7.3.0
	 *
	 * @var array<string, bool>
	 */
	protected const ANNOTATIONS = array(
		'readonly'    => false,
		'destructive' => false,
		'idempotent'  => false,
	);

	/**
	 * Creates shared users and posts.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( $factory ): void {
		foreach ( self::ROLES as $role ) {
			self::$user_ids[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}

		self::create_data_write_fixtures( $factory );

		self::$post_ids['published_post'] = $factory->post->create(
			array(
				'post_author' => self::$user_ids['administrator'],
				'post_status' => 'publish',
				'post_name'   => 'shared-slug',
			)
		);

		foreach ( array( 'published_page', 'other_parent_page', 'trashed_page' ) as $key ) {
			self::$post_ids[ $key ] = $factory->post->create(
				array(
					'post_author' => self::$user_ids['administrator'],
					'post_type'   => 'page',
					'post_status' => 'publish',
				)
			);
		}
		wp_trash_post( self::$post_ids['trashed_page'] );

		// A child page whose `child` slug data_draft_page_slugs_by_parent() reads.
		$factory->post->create(
			array(
				'post_author' => self::$user_ids['administrator'],
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_parent' => self::$post_ids['published_page'],
				'post_name'   => 'child',
			)
		);

		self::create_revision_fixture( $factory );
	}

	/**
	 * Returns null: the shared tests create a post.
	 *
	 * @since 7.3.0
	 *
	 * @param string $role The role, as a fixture name.
	 * @return null No post ID.
	 */
	protected function get_write_post_id( string $role ): ?int {
		return null;
	}

	/**
	 * Builds the input that creates a post with the given data.
	 *
	 * @since 7.3.0
	 *
	 * @param int|null             $post_id Unused: the call creates a post.
	 * @param array<string, mixed> $data    The data. A type in the data takes the place of `$type`.
	 * @param list<string>|null    $fields  Optional. The fields, or null for the default. Default null.
	 * @param string               $type    Optional. The post type. Default 'post'.
	 * @return array<string, mixed> The input.
	 */
	protected function build_write_input( ?int $post_id, array $data, ?array $fields = null, string $type = 'post' ): array {
		$input = array( 'data' => array_merge( array( 'type' => $type ), $data ) );
		if ( null !== $fields ) {
			$input['fields'] = $fields;
		}

		return $input;
	}

	/**
	 * Runs the create ability with the given data.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $data   The data. The type is `post` unless the data names another.
	 * @param list<string>|null    $fields Optional. The fields, or null for the default. Default null.
	 * @return mixed The ability result.
	 */
	private function create_post( array $data, ?array $fields = null ) {
		return $this->run_ability( $this->build_write_input( null, $data, $fields ) );
	}

	/**
	 * Asserts that a result is the post item of a successful create and returns the stored post.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $result  The ability result.
	 * @param int|null $post_id Optional. Unused: the call created a post. Default null.
	 * @param string   $context Optional. What the call was, for the assertion messages. Default 'The create call'.
	 * @return WP_Post The post with the returned ID.
	 */
	protected function assert_data_written( $result, ?int $post_id = null, string $context = 'The create call' ): WP_Post {
		$this->assertIsArray( $result, "{$context} should succeed." );
		$this->assertArrayHasKey( 'id', $result, "{$context} should return the created post with its ID." );
		$this->assertIsInt( $result['id'], "{$context} should return the ID as an integer." );

		$post = get_post( $result['id'] );
		$this->assertInstanceOf( WP_Post::class, $post, "{$context} should return the ID of a stored post." );

		return $post;
	}

	/**
	 * Registers a post type exposed to abilities with the given supported features.
	 *
	 * @since 7.3.0
	 *
	 * @param string       $name     The post type name.
	 * @param list<string> $supports The supported features.
	 */
	private function register_exposed_post_type( string $name, array $supports ): void {
		register_post_type(
			$name,
			array(
				'public'            => true,
				'show_in_abilities' => true,
				'supports'          => $supports,
			)
		);
	}

	/**
	 * The input schema takes `data`, with the post type and the allowed attributes, and `fields`.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_input_schema(): void {
		$this->register_abilities();

		$this->assertTrue( wp_has_ability( self::ABILITY ), 'The create ability should be registered.' );

		$schema = wp_get_ability( self::ABILITY )->get_input_schema();

		$this->assertSame( 'object', $schema['type'], 'The input should be an object.' );
		$this->assertFalse( $schema['additionalProperties'], 'The input should reject unknown keys.' );
		$this->assertSame( array( 'data' ), $schema['required'], 'The input should require data.' );
		$this->assertSame( array( 'data', 'fields' ), array_keys( $schema['properties'] ), 'The input should take data and fields.' );

		$data = $schema['properties']['data'];

		$this->assertSame( 'object', $data['type'], 'The data should be an object.' );
		$this->assertFalse( $data['additionalProperties'], 'The data should reject unknown keys.' );
		$this->assertSame( array( 'type' ), $data['required'], 'The data should require the post type.' );
		$this->assertSame( array( 'type', 'title', 'content', 'excerpt', 'status', 'slug', 'date', 'author', 'parent', 'terms' ), array_keys( $data['properties'] ), 'The data should take the post type and the allowed attributes.' );

		$properties = $data['properties'];

		$this->assertSame( 'string', $properties['type']['type'], 'The post type should be a string.' );
		$this->assertSameSets( array( 'post', 'page' ), $properties['type']['enum'], 'The post type should list the exposed post types.' );
		$this->assertSame( 'string', $properties['title']['type'], 'The title should be a string.' );
		$this->assertSame( 'string', $properties['content']['type'], 'The content should be a string.' );
		$this->assertSame( 'string', $properties['excerpt']['type'], 'The excerpt should be a string.' );
		$this->assertSame( 'string', $properties['status']['type'], 'The status should be a string.' );
		$this->assertSameSets( array( 'publish', 'future', 'draft', 'pending', 'private' ), $properties['status']['enum'], 'The status should list the statuses that are not internal.' );
		$this->assertSame( 'string', $properties['slug']['type'], 'The slug should be a string.' );
		$this->assertArrayNotHasKey( 'minLength', $properties['slug'], 'The slug should take an empty string, since the update ability shares the data schema and takes the empty slug of a draft back.' );
		$this->assertSame( 'integer', $properties['author']['type'], 'The author should be an integer.' );
		$this->assertSame( 1, $properties['author']['minimum'], 'The author should be at least 1.' );
		$this->assertSame( 'integer', $properties['parent']['type'], 'The parent should be an integer.' );
		$this->assertSame( 0, $properties['parent']['minimum'], 'The parent should be at least 0.' );

		$date = $properties['date'];

		$this->assertSame( 'object', $date['type'], 'The date should be an object.' );
		$this->assertFalse( $date['additionalProperties'], 'The date should reject unknown keys.' );
		$this->assertSame( 1, $date['minProperties'], 'The date should hold at least one value.' );
		$this->assertSame( array( 'site', 'gmt' ), array_keys( $date['properties'] ), 'The date should take a site and a GMT value.' );
		$this->assertSame( 'string', $date['properties']['site']['type'], 'The site date should be a string.' );
		$this->assertSame( 'date-time', $date['properties']['site']['format'], 'The site date should be a date-time.' );
		$this->assertSame( 'string', $date['properties']['gmt']['type'], 'The GMT date should be a string.' );
		$this->assertSame( 'date-time', $date['properties']['gmt']['format'], 'The GMT date should be a date-time.' );

		$terms = $properties['terms'];

		$this->assertSame( 'object', $terms['type'], 'The terms should be an object.' );
		$this->assertFalse( $terms['additionalProperties'], 'The terms should reject unknown taxonomies.' );
		$this->assertSame( 1, $terms['minProperties'], 'The terms should hold at least one taxonomy.' );
		$this->assertSame( array( 'category', 'post_tag' ), array_keys( $terms['properties'] ), 'The terms should take the exposed taxonomies of the exposed post types.' );
		foreach ( $terms['properties'] as $taxonomy => $term_ids ) {
			$this->assertSame( 'array', $term_ids['type'], "The {$taxonomy} terms should be a list." );
			$this->assertTrue( $term_ids['uniqueItems'], "The {$taxonomy} terms should reject duplicate IDs." );
			$this->assertArrayNotHasKey( 'minItems', $term_ids, "The {$taxonomy} terms should take an empty list, which removes the terms." );
			$this->assertSame( 'integer', $term_ids['items']['type'], "The {$taxonomy} term IDs should be integers." );
			$this->assertSame( 1, $term_ids['items']['minimum'], "The {$taxonomy} term IDs should be at least 1." );
		}

		$this->assertTrue( wp_has_ability( 'core/content-query' ), 'The query ability should be registered next to the create ability.' );

		$query_schema = wp_get_ability( 'core/content-query' )->get_input_schema();

		$this->assertSame(
			$this->strip_descriptions( $query_schema['properties']['fields'] ),
			$this->strip_descriptions( $schema['properties']['fields'] ),
			'The fields should be the same list as the fields of the query.'
		);
	}

	/**
	 * The schema enums are built from the site when the ability is registered.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_schema_enums_list_the_exposed_post_types_and_registered_statuses(): void {
		$this->register_exposed_post_type( 'cw_book', array( 'title' ) );
		register_post_type( 'cw_unexposed', array( 'public' => true ) );
		register_post_status(
			'cw_archived',
			array(
				'label'  => 'Archived',
				'public' => true,
			)
		);

		$this->register_abilities();

		$this->assertTrue( wp_has_ability( self::ABILITY ), 'The create ability should be registered.' );

		$properties = wp_get_ability( self::ABILITY )->get_input_schema()['properties']['data']['properties'];

		$this->assertSameSets( array( 'post', 'page', 'cw_book' ), $properties['type']['enum'], 'The post type should list every exposed post type and no other.' );
		$this->assertContains( 'cw_archived', $properties['status']['enum'], 'The status should list a custom status.' );
	}

	/**
	 * A post created with only a type and a title is a draft, returned in the default fields.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_creates_a_draft_with_the_default_fields(): void {
		$this->login_as( 'administrator' );

		$result = $this->create_post( array( 'title' => 'Launch notes' ) );

		$post = $this->assert_data_written( $result );

		$this->assertSameSets( array( 'id', 'type', 'status', 'date', 'slug', 'title' ), array_keys( $result ), 'The default fields should be returned.' );
		$this->assertSame( 'post', $result['type'], 'The type should be post.' );
		$this->assertSame( 'draft', $result['status'], 'The post should be a draft.' );
		$this->assertSameSets( array( 'site', 'gmt' ), array_keys( $result['date'] ), 'The date should be given in site time and GMT.' );
		$this->assertNotFalse( rest_parse_date( $result['date']['site'] ), 'The site date should be a date-time.' );
		$this->assertNotFalse( rest_parse_date( $result['date']['gmt'] ), 'The GMT date should be a date-time.' );
		$this->assertSame( '', $result['slug'], 'A draft without a slug should have an empty slug.' );
		$this->assertSame( array( 'rendered' => 'Launch notes' ), $result['title'], 'The title should be returned rendered.' );
		$this->assertSame( 'Launch notes', $post->post_title, 'The title should be stored.' );
	}

	/**
	 * A published child page is returned in the chosen fields.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_creates_a_published_child_page_with_chosen_fields(): void {
		$this->set_permalink_structure( '/%postname%/' );

		$parent_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'products',
			)
		);

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$result = $this->create_post(
			array(
				'type'    => 'page',
				'title'   => 'Pricing',
				'content' => "<!-- wp:paragraph -->\n<p>Plans start at 9 euro per month.</p>\n<!-- /wp:paragraph -->",
				'status'  => 'publish',
				'parent'  => $parent_id,
				'slug'    => 'pricing',
			),
			array( 'status', 'link', 'title.rendered', 'content.rendered', 'parent', 'author' )
		);

		$user = wp_get_current_user();
		$post = $this->assert_data_written( $result );

		$this->assertSameSets( array( 'id', 'status', 'link', 'title', 'content', 'parent', 'author' ), array_keys( $result ), 'The chosen fields should be returned.' );
		$this->assertSame( 'publish', $result['status'], 'The page should be published.' );
		$this->assertSame( home_url( '/products/pricing/' ), $result['link'], 'The link should include the parent.' );
		$this->assertSame( array( 'rendered' => 'Pricing' ), $result['title'], 'The title should be returned rendered.' );
		$this->assertSame( $parent_id, $result['parent'], 'The parent should be returned.' );
		$this->assertSame(
			array(
				'id'   => $user->ID,
				'name' => $user->display_name,
				'slug' => $user->user_nicename,
			),
			$result['author'],
			'The current user should be returned as the author.'
		);

		// The rendered markup comes from the regular content filters, as for any query item.
		$query = wp_get_ability( 'core/content-query' )->execute(
			array(
				'where'  => array(
					'type' => 'page',
					'ids'  => array( $post->ID ),
				),
				'fields' => array( 'content.rendered' ),
			)
		);

		$this->assertSame( $query['items'][0]['content'] ?? null, $result['content'], 'The content should be rendered as the query renders it.' );
		$this->assertStringContainsString( 'Plans start at 9 euro per month.</p>', $result['content']['rendered'], 'The rendered content should hold the paragraph.' );
	}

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
	 * A logged-out user and a user without `create_posts` are refused before the ability runs.
	 *
	 * @ticket 66706
	 * @dataProvider data_users_refused_by_the_permission_callback
	 * @since 7.3.0
	 *
	 * @param string|null $role The role to log in as, or null to stay logged out.
	 */
	public function test_permission_callback_refuses_users_who_cannot_create_posts( ?string $role ): void {
		if ( null !== $role ) {
			$this->login_as( $role );
		}

		$result = $this->run_ability_that_writes_nothing( $this->build_write_input( null, array( 'title' => 'Refused' ) ) );

		$this->assert_refused( $result, 'A user who cannot create posts' );
	}

	/**
	 * Returns inputs for which the permission callback returns false, even for an administrator.
	 *
	 * @return array<string, array{0: mixed}> The inputs.
	 */
	public static function data_inputs_refused_by_the_permission_callback(): array {
		return array(
			'no input'              => array( null ),
			'no data'               => array( array() ),
			'data that is a string' => array( array( 'data' => 'post' ) ),
			'no type'               => array( array( 'data' => array( 'title' => 'x' ) ) ),
			'type that is a list'   => array( array( 'data' => array( 'type' => array( 'post' ) ) ) ),
			'type that is a number' => array( array( 'data' => array( 'type' => 1 ) ) ),
			'attachment type'       => array( array( 'data' => array( 'type' => 'attachment' ) ) ),
			'unregistered type'     => array( array( 'data' => array( 'type' => 'cw_missing' ) ) ),
			'parent that is a word' => array(
				array(
					'data' => array(
						'type'   => 'page',
						'parent' => 'top',
					),
				),
			),
			'terms that is a word'  => array(
				array(
					'data' => array(
						'type'  => 'post',
						'terms' => 'news',
					),
				),
			),
			'tag ID that is a word' => array(
				array(
					'data' => array(
						'type'  => 'post',
						'terms' => array( 'post_tag' => array( 'news' ) ),
					),
				),
			),
		);
	}

	/**
	 * The permission callback returns true for a user who may create posts of an exposed type.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_permission_callback_returns_true_for_a_user_who_may_create_posts(): void {
		$this->login_as( 'contributor' );

		$permission = $this->get_ability_callbacks()['permission_callback'];

		$this->assertTrue( $permission( array( 'data' => array( 'type' => 'post' ) ) ), 'The permission callback should return true.' );
	}

	/**
	 * Returns the outcome of creating a post per role and requested status: the role, the
	 * requested status or null to send none, and the stored status or null when the permission
	 * callback refuses the call.
	 *
	 * @return array<string, array{0: string, 1: string|null, 2: string|null}> The cases.
	 */
	public static function data_create_by_role_and_status(): array {
		$cases = array();
		foreach ( array( 'administrator', 'editor', 'author', 'contributor' ) as $role ) {
			$cases[ "{$role}, no status" ] = array( $role, null, 'draft' );
			foreach ( array( 'draft', 'pending', 'publish', 'future', 'private' ) as $status ) {
				// A contributor may only create drafts and pending posts.
				$cases[ "{$role}, {$status}" ] = array( $role, $status, 'contributor' !== $role || in_array( $status, array( 'draft', 'pending' ), true ) ? $status : null );
			}
		}

		return $cases + array(
			// A custom status that makes a post visible needs `publish_posts`.
			'author, cw_public'        => array( 'author', 'cw_public', 'cw_public' ),
			'author, cw_private'       => array( 'author', 'cw_private', 'cw_private' ),
			'author, cw_viewable'      => array( 'author', 'cw_viewable', 'cw_viewable' ),
			'contributor, cw_public'   => array( 'contributor', 'cw_public', null ),
			'contributor, cw_private'  => array( 'contributor', 'cw_private', null ),
			'contributor, cw_viewable' => array( 'contributor', 'cw_viewable', null ),
			// A custom status that is neither public, private, nor publicly viewable needs nothing beyond `create_posts`.
			'contributor, cw_hidden'   => array( 'contributor', 'cw_hidden', 'cw_hidden' ),
		);
	}

	/**
	 * Each role may create posts in the statuses it may set, as their own author.
	 *
	 * `future`, `publish`, `private`, and custom statuses that make a post visible need
	 * `publish_posts`. A scheduled post is sent with a date in the future, and a draft or a
	 * pending post sent without a date has a floating date.
	 *
	 * @ticket 66706
	 * @dataProvider data_create_by_role_and_status
	 * @since 7.3.0
	 *
	 * @param string      $role     The role to create as.
	 * @param string|null $status   The requested status, or null to send none.
	 * @param string|null $expected The stored status, or null when the call is refused.
	 */
	public function test_create_by_role_and_status( string $role, ?string $status, ?string $expected ): void {
		$this->register_custom_statuses();

		$this->login_as( $role );

		$data = array( 'title' => 'Matrix post' );
		if ( null !== $status ) {
			$data['status'] = $status;
		}
		if ( 'future' === $status ) {
			$data['date'] = array( 'gmt' => self::FUTURE_GMT );
		}

		$before = $this->snapshot();
		$result = $this->create_post( $data, array( 'status' ) );

		if ( null === $expected ) {
			$this->assert_refused( $result, 'Creating a post in a status the role may not set' );
			$this->assertSame( $before, $this->snapshot(), 'Nothing should be written.' );
			return;
		}

		$post = $this->assert_data_written( $result );

		$this->assertSame( $expected, $result['status'], 'The returned status should be the stored status.' );
		$this->assertSame( $expected, $post->post_status, 'The post should be stored in the expected status.' );
		$this->assertSame( self::$user_ids[ $role ], (int) $post->post_author, 'The current user should be the author.' );
		$this->assertSame( 'post', $post->post_type, 'The post should have the requested type.' );
		if ( in_array( $expected, array( 'draft', 'pending' ), true ) ) {
			$this->assertSame( '0000-00-00 00:00:00', $post->post_date_gmt, 'A draft or a pending post sent without a date should have no GMT date.' );
		}
	}

	/**
	 * A permission result that a filter turns into a grant is the final permission decision:
	 * the call runs without a second capability check.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_permission_result_granted_by_a_filter_is_final(): void {
		$this->login_as( 'contributor' );

		$input = $this->build_write_input(
			null,
			array(
				'title'  => 'Granted by a filter',
				'status' => 'publish',
			)
		);
		$this->assert_refused( $this->run_ability( $input ), 'Precondition: a call without the filter' );

		add_filter( 'wp_ability_permission_result', '__return_true' );

		$post = $this->assert_data_written( $this->run_ability( $input ), null, 'A call granted by a filter' );

		$this->assertSame( 'publish', $post->post_status, 'A call granted by a filter should create the post in the sent status.' );
	}

	/**
	 * A type whose `show_in_abilities` is turned off after registration cannot be created.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_type_no_longer_exposed_cannot_be_created(): void {
		$this->login_as( 'administrator' );
		$callbacks = $this->get_ability_callbacks();

		get_post_type_object( 'post' )->show_in_abilities = false;

		$input  = $this->build_write_input( null, array( 'title' => 'Hidden' ) );
		$before = $this->snapshot();

		$this->assert_refused( $this->run_ability( $input ), 'The regular call for a type that is no longer exposed' );
		$this->assert_not_found( $callbacks['execute_callback']( $input ), 'A direct call for a type that is no longer exposed' );
		$this->assertSame( $before, $this->snapshot(), 'Nothing should be written.' );
	}

	/**
	 * Returns direct-call inputs without an exposed post type.
	 *
	 * @return array<string, array{0: array<string, mixed>}> The inputs.
	 */
	public static function data_direct_inputs_without_an_exposed_type(): array {
		return array(
			'no data'        => array( array() ),
			'no type'        => array( array( 'data' => array( 'title' => 'x' ) ) ),
			'attachment'     => array( array( 'data' => array( 'type' => 'attachment' ) ) ),
			'revision'       => array( array( 'data' => array( 'type' => 'revision' ) ) ),
			'unexposed type' => array( array( 'data' => array( 'type' => 'cw_unexposed' ) ) ),
		);
	}

	/**
	 * Called directly, input without an exposed post type is the not-found error.
	 *
	 * @ticket 66706
	 * @dataProvider data_direct_inputs_without_an_exposed_type
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input The input.
	 */
	public function test_direct_call_without_an_exposed_type_is_not_found( array $input ): void {
		register_post_type( 'cw_unexposed', array( 'public' => true ) );

		$this->login_as( 'administrator' );
		$execute = $this->get_ability_callbacks()['execute_callback'];

		$before = $this->snapshot();
		$result = $execute( $input );

		$this->assert_not_found( $result, 'A direct call without an exposed type' );
		$this->assertSame( $before, $this->snapshot(), 'Nothing should be written.' );
	}

	/**
	 * A status that is no longer registered when the call runs is an invalid status.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_status_no_longer_registered_is_rejected(): void {
		register_post_status(
			'cw_temporary',
			array(
				'label'  => 'Temporary',
				'public' => true,
			)
		);

		$this->login_as( 'administrator' );
		$this->register_abilities();

		_unregister_post_status( 'cw_temporary' );

		$result = $this->run_ability_that_writes_nothing(
			$this->build_write_input(
				null,
				array(
					'title'  => 'Temporary',
					'status' => 'cw_temporary',
				)
			)
		);

		$this->assert_invalid_attribute( $result, 'status', 'A status that is no longer registered', 'The status must be a registered post status that is not internal.' );
	}

	/**
	 * Returns authors that a role may name: the role and the author, as fixture names.
	 *
	 * @return array<string, array{0: string, 1: string}> The cases.
	 */
	public static function data_authors_a_role_may_name(): array {
		return array(
			'oneself without edit_others_posts'   => array( 'contributor', 'contributor' ),
			'another user with edit_others_posts' => array( 'editor', 'author' ),
		);
	}

	/**
	 * A user without `edit_others_posts` may name themselves as the author, and a user with
	 * `edit_others_posts` may name another existing user.
	 *
	 * @ticket 66706
	 * @dataProvider data_authors_a_role_may_name
	 * @since 7.3.0
	 *
	 * @param string $role   The role to create as.
	 * @param string $author The author, as a fixture name.
	 */
	public function test_naming_an_author_the_role_may_name( string $role, string $author ): void {
		$this->login_as( $role );

		$result = $this->create_post(
			array(
				'title'  => 'Named author',
				'author' => self::$user_ids[ $author ],
			)
		);

		$this->assertSame( self::$user_ids[ $author ], (int) $this->assert_data_written( $result )->post_author, 'The named user should be the author.' );
	}

	/**
	 * Returns new posts sent with an empty slug: the role to create as, the status, and the
	 * slug the post gets.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The role, the status, and the stored slug.
	 */
	public static function data_new_posts_with_an_empty_slug(): array {
		return array(
			'draft'          => array( 'author', 'draft', '' ),
			'pending post'   => array( 'contributor', 'pending', '' ),
			'published post' => array( 'author', 'publish', 'empty-slug' ),
		);
	}

	/**
	 * An empty slug counts as not sent, since a new post has no slug yet: a draft or a pending
	 * post gets none, also from a user who may not publish posts, and a published post gets its
	 * slug from the title.
	 *
	 * @ticket 66706
	 * @dataProvider data_new_posts_with_an_empty_slug
	 * @since 7.3.0
	 *
	 * @param string $role     The role to create as.
	 * @param string $status   The status of the new post.
	 * @param string $expected The stored slug.
	 */
	public function test_empty_slug_counts_as_not_sent( string $role, string $status, string $expected ): void {
		$this->login_as( $role );

		$result = $this->create_post(
			array(
				'title'  => 'Empty slug',
				'status' => $status,
				'slug'   => '',
			),
			array( 'slug' )
		);

		$this->assertSame( $expected, $this->assert_data_written( $result )->post_name, 'The post should get the slug of a post created without one.' );
		$this->assertSame( $expected, $result['slug'], 'The stored slug should be returned.' );
	}

	/**
	 * A readable parent of another type is an invalid parent.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_parent_of_another_type_is_an_invalid_parent(): void {
		$parent_id = self::$post_ids['published_post'];

		$this->login_as( 'page_writer' );

		$this->assertTrue( current_user_can( 'read_post', $parent_id ), 'Precondition: the user should be able to read the parent.' );

		$result = $this->run_ability_that_writes_nothing(
			$this->build_write_input(
				null,
				array(
					'type'   => 'page',
					'title'  => 'Child',
					'parent' => $parent_id,
				)
			)
		);

		$this->assert_invalid_attribute( $result, 'parent', 'A parent of another type', 'The parent must be 0, or a post of the same post type that is neither the post itself nor one of its descendants.' );
	}

	/**
	 * Returns parents a new page may have: the role to create as, and the parent as a fixture
	 * name, or null for 0.
	 *
	 * @return array<string, array{0: string, 1: string|null}> The cases.
	 */
	public static function data_parents_that_can_be_used(): array {
		return array(
			'readable page'                       => array( 'page_writer', 'published_page' ),
			'page in the Trash the user may read' => array( 'editor', 'trashed_page' ),
			'top level'                           => array( 'page_writer', null ),
		);
	}

	/**
	 * A readable page of the same type can be the parent, also from the Trash, and a parent of
	 * `0` is accepted.
	 *
	 * @ticket 66706
	 * @dataProvider data_parents_that_can_be_used
	 * @since 7.3.0
	 *
	 * @param string      $role       The role to create as.
	 * @param string|null $parent_key The parent, as a fixture name, or null for 0.
	 */
	public function test_parent_is_stored( string $role, ?string $parent_key ): void {
		$parent_id = null === $parent_key ? 0 : self::$post_ids[ $parent_key ];

		$this->login_as( $role );

		$result = $this->create_post(
			array(
				'type'   => 'page',
				'title'  => 'Child',
				'parent' => $parent_id,
			),
			array( 'parent' )
		);

		$this->assertSame( $parent_id, $this->assert_data_written( $result )->post_parent, 'The parent should be stored.' );
		$this->assertSame( $parent_id, $result['parent'], 'The parent should be returned.' );
	}

	/**
	 * Returns attributes that a post type does not support: the post type, the attribute, the
	 * value, the expected error message and, when it is not an administrator, the role of the
	 * current user. An author value is a user and a string parent value is a post, as fixture names.
	 *
	 * @return array<string, array{0: string, 1: string, 2: mixed, 3: string, 4?: string}> The cases.
	 */
	public static function data_unsupported_attributes(): array {
		$no_parent  = 'The parent attribute is only supported for hierarchical post types.';
		$no_title   = 'The title attribute is only supported for post types that support the title feature.';
		$no_excerpt = 'The excerpt attribute is only supported for post types that support the excerpt feature.';
		$no_author  = 'The author attribute is only supported for post types that support the author feature.';

		return array(
			'excerpt of a page'                 => array( 'page', 'excerpt', 'An excerpt', $no_excerpt ),
			'parent of a post'                  => array( 'post', 'parent', 1, $no_parent ),
			'existing parent of a post'         => array( 'post', 'parent', 'published_post', $no_parent ),
			'parent 0 of a post'                => array( 'post', 'parent', 0, $no_parent ),
			'title without title support'       => array( 'cw_no_title', 'title', 'A title', $no_title ),
			'content without editor support'    => array( 'cw_title_only', 'content', 'Some content', 'The content attribute is only supported for post types that support the editor feature.' ),
			'excerpt without excerpt support'   => array( 'cw_title_only', 'excerpt', 'An excerpt', $no_excerpt ),
			'author without author support'     => array( 'cw_title_only', 'author', 'administrator', $no_author ),
			'another author as an author'       => array( 'cw_title_only', 'author', 'editor', $no_author, 'author' ),
			'empty title without title support' => array( 'cw_no_title', 'title', '', $no_title ),
		);
	}

	/**
	 * An attribute the post type does not support is rejected, even when it would change nothing.
	 *
	 * @ticket 66706
	 * @dataProvider data_unsupported_attributes
	 * @since 7.3.0
	 *
	 * @param string $type      The post type.
	 * @param string $attribute The attribute.
	 * @param mixed  $value     The value.
	 * @param string $message   The expected error message.
	 * @param string $role      Optional. The role of the current user. Default 'administrator'.
	 */
	public function test_unsupported_attribute_is_rejected( string $type, string $attribute, $value, string $message, string $role = 'administrator' ): void {
		$this->register_exposed_post_type( 'cw_no_title', array( 'editor' ) );
		$this->register_exposed_post_type( 'cw_title_only', array( 'title' ) );

		$this->login_as( $role );

		// The fixtures do not exist yet when the provider runs.
		if ( 'author' === $attribute ) {
			$value = self::$user_ids[ $value ];
		} elseif ( 'parent' === $attribute && is_string( $value ) ) {
			$value = self::$post_ids[ $value ];
		}

		$data = array(
			'type'     => $type,
			$attribute => $value,
		);
		$data[ 'cw_no_title' === $type ? 'content' : 'title' ] = 'Unsupported';

		$result = $this->run_ability_that_writes_nothing( array( 'data' => $data ) );

		$this->assert_invalid_attribute( $result, $attribute, 'An unsupported attribute', $message );
	}

	/**
	 * An empty title is valid next to other content.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_empty_title_is_valid(): void {
		$this->login_as( 'administrator' );

		$result = $this->create_post(
			array(
				'title'   => '',
				'content' => 'Only content.',
			)
		);

		$post = $this->assert_data_written( $result );

		$this->assertSame( '', $post->post_title, 'The empty title should be stored.' );
		$this->assertSame( 'Only content.', $post->post_content, 'The content should be stored.' );
	}

	/**
	 * The `wp_after_insert_post` action fires once, as in any regular save.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_wp_after_insert_post_fires_once(): void {
		$this->login_as( 'administrator' );

		$before = did_action( 'wp_after_insert_post' );

		$this->assert_data_written( $this->create_post( array( 'title' => 'Hooks' ) ) );

		$this->assertSame( 1, did_action( 'wp_after_insert_post' ) - $before, 'wp_after_insert_post should fire once.' );
	}

	/**
	 * Returns slugs and the slug they are stored as.
	 *
	 * @return array<string, array{0: string, 1: string}> The sent and the stored slugs.
	 */
	public static function data_slugs(): array {
		return array(
			'plain'               => array( 'launch-notes', 'launch-notes' ),
			'with capitals'       => array( 'Launch Notes!', 'launch-notes' ),
			'accented characters' => array( 'tęst-acceńted-chäræcters', 'test-accented-charaecters' ),
		);
	}

	/**
	 * A slug is sanitized and stored.
	 *
	 * @ticket 66706
	 * @dataProvider data_slugs
	 * @since 7.3.0
	 *
	 * @param string $slug     The sent slug.
	 * @param string $expected The stored slug.
	 */
	public function test_slug_is_sanitized_and_stored( string $slug, string $expected ): void {
		$this->login_as( 'administrator' );

		$result = $this->create_post(
			array(
				'title' => 'Slug',
				'slug'  => $slug,
			),
			array( 'slug' )
		);

		$this->assertSame( $expected, $this->assert_data_written( $result )->post_name, 'The sanitized slug should be stored.' );
		$this->assertSame( $expected, $result['slug'], 'The stored slug should be returned.' );
	}

	/**
	 * Returns statuses for which the slug of a new post is made unique against another post.
	 *
	 * @return array<string, array{0: string|null}> The statuses, or null for the default.
	 */
	public static function data_statuses_with_unique_slugs(): array {
		return array(
			'default status' => array( null ),
			'draft'          => array( 'draft' ),
			'pending'        => array( 'pending' ),
			'publish'        => array( 'publish' ),
		);
	}

	/**
	 * A new post never takes the slug of another post, also as a draft or a pending post.
	 *
	 * @ticket 66706
	 * @dataProvider data_statuses_with_unique_slugs
	 * @since 7.3.0
	 *
	 * @param string|null $status The status, or null to send none.
	 */
	public function test_slug_of_another_post_is_made_unique( ?string $status ): void {
		$this->login_as( 'administrator' );

		$data = array(
			'title' => 'Shared',
			'slug'  => 'shared-slug',
		);
		if ( null !== $status ) {
			$data['status'] = $status;
		}

		$result = $this->create_post( $data );

		$this->assertSame( 'shared-slug-2', $this->assert_data_written( $result )->post_name, 'The slug should be made unique.' );
	}

	/**
	 * Returns parents for a draft page with the slug of an existing child page, and the slug the
	 * page is stored with.
	 *
	 * @return array<string, array{0: string, 1: string}> The parents, as fixture names, and the slugs.
	 */
	public static function data_draft_page_slugs_by_parent(): array {
		return array(
			'shared parent'    => array( 'published_page', 'child-2' ),
			'different parent' => array( 'other_parent_page', 'child' ),
		);
	}

	/**
	 * The slug of a draft page is made unique among the pages that share its parent only.
	 *
	 * @ticket 66706
	 * @dataProvider data_draft_page_slugs_by_parent
	 * @since 7.3.0
	 *
	 * @param string $parent_key The parent, as a fixture name.
	 * @param string $expected   The stored slug.
	 */
	public function test_draft_page_slug_is_unique_among_its_siblings( string $parent_key, string $expected ): void {
		$this->login_as( 'administrator' );

		$result = $this->create_post(
			array(
				'type'   => 'page',
				'title'  => 'Child',
				'slug'   => 'child',
				'parent' => self::$post_ids[ $parent_key ],
			)
		);

		$this->assertSame( $expected, $this->assert_data_written( $result )->post_name, 'The slug should be unique among the siblings.' );
	}

	/**
	 * Returns sent dates that all name 2016-12-12 14:00 in America/New_York.
	 *
	 * @return array<string, array{0: array<string, string>}> The sent dates.
	 */
	public static function data_dates(): array {
		return array(
			'site without offset' => array( array( 'site' => '2016-12-12T14:00:00' ) ),
			'GMT without offset'  => array( array( 'gmt' => '2016-12-12T19:00:00' ) ),
			'site with an offset' => array( array( 'site' => '2016-12-12T18:00:00-01:00' ) ),
			'GMT with an offset'  => array( array( 'gmt' => '2016-12-12T18:00:00-01:00' ) ),
			'both, the site wins' => array(
				array(
					'site' => '2016-12-12T14:00:00',
					'gmt'  => '2001-01-01T00:00:00',
				),
			),
		);
	}

	/**
	 * A sent date sets both the local and the GMT date of a new draft.
	 *
	 * @ticket 66706
	 * @dataProvider data_dates
	 * @since 7.3.0
	 *
	 * @param array<string, string> $date The sent date.
	 */
	public function test_date_is_stored_local_and_gmt( array $date ): void {
		update_option( 'timezone_string', 'America/New_York' );

		$this->login_as( 'administrator' );

		$result = $this->create_post(
			array(
				'title' => 'Dated',
				'date'  => $date,
			)
		);

		$post = $this->assert_data_written( $result );

		$this->assertSame( 'draft', $post->post_status, 'The post should be a draft.' );
		$this->assertSame( '2016-12-12 14:00:00', $post->post_date, 'The local date should be stored.' );
		$this->assertSame( '2016-12-12 19:00:00', $post->post_date_gmt, 'The GMT date should be stored.' );
	}

	/**
	 * The current user is checked at each call, also on the same instance.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_each_call_checks_the_current_user(): void {
		$input = $this->build_write_input( null, array( 'title' => 'Twice' ) );

		$this->login_as( 'author' );
		$first = $this->run_ability( $input );

		$this->login_as( 'subscriber' );
		$second = $this->run_ability_that_writes_nothing( $input, null, 'The second call should write nothing.' );

		$this->assertSame( self::$user_ids['author'], (int) $this->assert_data_written( $first )->post_author, 'The first call should create a post for the author.' );
		$this->assert_refused( $second, 'The second call as a subscriber' );
	}

	/**
	 * A type that gets `show_in_abilities` after the abilities were registered is not in the type
	 * enum, so a create of that type fails input validation.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_type_exposed_after_registration_fails_input_validation(): void {
		register_post_type(
			'cw_late',
			array(
				'public'   => true,
				'supports' => array( 'title' ),
			)
		);

		$this->register_abilities();

		get_post_type_object( 'cw_late' )->show_in_abilities = true;

		$this->assert_invalid_input( $this->build_write_input( null, array( 'title' => 'Exposed too late' ), null, 'cw_late' ), null, 'A type exposed after registration' );
	}

	/**
	 * Registers an exposed post type whose create capability differs from its edit capability.
	 *
	 * @since 7.3.0
	 */
	private function register_type_with_its_own_create_capability(): void {
		register_post_type(
			'cw_book',
			array(
				'public'            => true,
				'show_in_abilities' => true,
				'supports'          => array( 'title', 'editor' ),
				'capability_type'   => 'cw_book',
				'map_meta_cap'      => true,
				'capabilities'      => array( 'create_posts' => 'create_cw_books' ),
			)
		);

		$caps = get_post_type_object( 'cw_book' )->cap;

		$this->assertSame( 'create_cw_books', $caps->create_posts, 'Precondition: the type should have its own create capability.' );
		$this->assertSame( 'edit_cw_books', $caps->edit_posts, 'Precondition: the type should have its own edit capability.' );
	}

	/**
	 * A user with only the create capability of a type may create a draft of it, but may not
	 * publish it.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_user_with_only_the_create_capability_creates_a_draft_and_cannot_publish(): void {
		$this->register_type_with_its_own_create_capability();

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $user_id )->add_cap( 'create_cw_books' );
		wp_set_current_user( $user_id );

		$this->assertFalse( current_user_can( 'edit_cw_books' ), 'Precondition: the user should not have the edit capability.' );

		$draft = $this->create_post(
			array(
				'type'  => 'cw_book',
				'title' => 'Draft book',
			)
		);

		$post = $this->assert_data_written( $draft );

		$this->assertSame( 'cw_book', $post->post_type, 'The draft should be of the custom type.' );
		$this->assertSame( 'draft', $post->post_status, 'The new post should be a draft.' );
		$this->assertSame( $user_id, (int) $post->post_author, 'The user should be the author of the draft.' );

		$published = $this->run_ability_that_writes_nothing(
			$this->build_write_input(
				null,
				array(
					'type'   => 'cw_book',
					'title'  => 'Published book',
					'status' => 'publish',
				)
			),
			null,
			'Nothing should be written for the refused publish.'
		);

		$this->assert_refused( $published, 'Publishing with only the create capability' );
	}

	/**
	 * A user with only the edit capability of a type, and not its create capability, may not
	 * create a post of it.
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_user_with_only_the_edit_capability_cannot_create(): void {
		$this->register_type_with_its_own_create_capability();

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $user_id )->add_cap( 'edit_cw_books' );
		wp_set_current_user( $user_id );

		$this->assertFalse( current_user_can( 'create_cw_books' ), 'Precondition: the user should not have the create capability.' );

		$result = $this->run_ability_that_writes_nothing(
			$this->build_write_input(
				null,
				array(
					'type'  => 'cw_book',
					'title' => 'Book',
				)
			)
		);

		$this->assert_refused( $result, 'A user with only the edit capability' );
	}

	/**
	 * On multisite, after switching to a second site, a user who is an editor only on the first
	 * site may not create posts there.
	 *
	 * @group ms-required
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_editor_of_the_first_site_only_is_refused_on_the_second_site(): void {
		$blog_id = self::factory()->blog->create();

		$this->assertFalse( is_user_member_of_blog( self::$user_ids['editor'], $blog_id ), 'Precondition: the editor should not be a member of the second site.' );

		$this->login_as( 'editor' );
		$first_before = $this->snapshot();

		switch_to_blog( $blog_id );

		$result = $this->run_ability_that_writes_nothing( $this->build_write_input( null, array( 'title' => 'Second site' ) ), null, 'Nothing should be written on the second site.' );

		restore_current_blog();

		$this->assert_refused( $result, 'A call on the second site' );
		$this->assertSame( $first_before, $this->snapshot(), 'Nothing should be written on the first site.' );
	}

	/**
	 * On multisite, after switching to a second site, an editor of that site who names a user who
	 * is a member only of the first site gets the invalid author error.
	 *
	 * @group ms-required
	 *
	 * @ticket 66706
	 * @since 7.3.0
	 */
	public function test_member_of_the_first_site_only_is_an_invalid_author_on_the_second_site(): void {
		$blog_id   = self::factory()->blog->create();
		$editor_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		add_user_to_blog( $blog_id, $editor_id, 'editor' );

		$this->assertFalse( is_user_member_of_blog( self::$user_ids['author'], $blog_id ), 'Precondition: the author should not be a member of the second site.' );

		wp_set_current_user( $editor_id );
		switch_to_blog( $blog_id );

		$result = $this->run_ability_that_writes_nothing(
			$this->build_write_input(
				null,
				array(
					'title'  => 'Second site',
					'author' => self::$user_ids['author'],
				)
			)
		);

		restore_current_blog();

		$this->assert_invalid_attribute( $result, 'author', 'An author who is a member of the first site only', 'The author must be an existing user of this site.' );
	}

	/**
	 * The `terms` attribute and the `terms` output list the taxonomies exposed to abilities
	 * that an exposed post type uses, in registration order.
	 *
	 * @ticket 66904
	 * @since 7.3.0
	 */
	public function test_terms_list_the_exposed_taxonomies_of_the_exposed_post_types(): void {
		register_post_type( 'cw_unexposed', array( 'public' => true ) );
		register_taxonomy( 'cw_genre', 'page', array( 'show_in_abilities' => true ) );
		register_taxonomy( 'cw_hidden', 'post' );
		register_taxonomy( 'cw_elsewhere', 'cw_unexposed', array( 'show_in_abilities' => true ) );

		$this->register_abilities();

		$this->assertTrue( wp_has_ability( self::ABILITY ), 'The create ability should be registered.' );

		$ability  = wp_get_ability( self::ABILITY );
		$expected = array( 'category', 'post_tag', 'cw_genre' );

		$this->assertSame( $expected, array_keys( $ability->get_input_schema()['properties']['data']['properties']['terms']['properties'] ), 'The terms attribute should take each exposed taxonomy of an exposed post type and no other.' );
		$this->assertSame( $expected, array_keys( $ability->get_output_schema()['properties']['terms']['properties'] ), 'The terms output should hold each exposed taxonomy of an exposed post type and no other.' );

		$field_paths = $ability->get_input_schema()['properties']['fields']['items']['enum'];

		$this->assertSame( array( 'terms', 'terms.category', 'terms.post_tag', 'terms.cw_genre' ), array_values( preg_grep( '/^terms/', $field_paths ) ), 'The fields should list the terms and the path of each taxonomy.' );
	}

	/**
	 * Without a taxonomy exposed to abilities, there is no `terms` attribute or output.
	 *
	 * @ticket 66904
	 * @since 7.3.0
	 */
	public function test_terms_are_left_out_without_an_exposed_taxonomy(): void {
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			get_taxonomy( $taxonomy )->show_in_abilities = false;
		}

		$this->register_abilities();

		$this->assertTrue( wp_has_ability( self::ABILITY ), 'The create ability should be registered.' );

		$ability = wp_get_ability( self::ABILITY );

		$this->assertArrayNotHasKey( 'terms', $ability->get_input_schema()['properties']['data']['properties'], 'The data should not take terms.' );
		$this->assertArrayNotHasKey( 'terms', $ability->get_output_schema()['properties'], 'The output should not hold terms.' );
		$this->assertNotContains( 'terms', $ability->get_input_schema()['properties']['fields']['items']['enum'], 'The fields should not list the terms.' );
	}

	/**
	 * A post created with terms and only some fields returns them, as in the shape's example.
	 *
	 * @ticket 66904
	 * @since 7.3.0
	 */
	public function test_creates_a_published_post_with_terms(): void {
		$categories = self::factory()->category->create_many( 2 );
		$tag        = self::factory()->tag->create();

		$this->login_as( 'editor' );
		$this->register_abilities();

		$result = $this->run_ability(
			array(
				'data'   => array(
					'type'   => 'post',
					'title'  => 'Beta opens today',
					'status' => 'publish',
					'terms'  => array(
						'category' => $categories,
						'post_tag' => array( $tag ),
					),
				),
				'fields' => array( 'status', 'slug', 'terms' ),
			)
		);

		$post = $this->assert_data_written( $result );

		$this->assertSame( array( 'id', 'status', 'slug', 'terms' ), array_keys( $result ), 'The output should hold the ID and the requested fields.' );
		$this->assertSame( 'publish', $result['status'], 'The post should be published.' );
		$this->assertSame( 'beta-opens-today', $result['slug'], 'The slug should come from the title.' );
		$this->assertEqualsCanonicalizing( $categories, $result['terms']['category'], 'The categories should be returned.' );
		$this->assertSame( array( $tag ), $result['terms']['post_tag'], 'The tag should be returned.' );

		$query = wp_get_ability( 'core/content-query' )->execute(
			array(
				'where'  => array(
					'type' => 'post',
					'ids'  => array( $post->ID ),
				),
				'fields' => array( 'terms' ),
			)
		);

		$this->assertSame( $query['items'][0]['terms'] ?? null, $result['terms'], 'The terms should be the ones the query returns.' );
	}

	/**
	 * A post created without categories gets the default category, as any saved post does.
	 *
	 * @ticket 66904
	 * @since 7.3.0
	 */
	public function test_post_created_without_categories_gets_the_default_category(): void {
		$tag = self::factory()->tag->create();

		$this->login_as( 'editor' );
		$this->register_abilities();

		$result = $this->run_ability(
			array(
				'data'   => array(
					'type'  => 'post',
					'title' => 'Only tagged',
					'terms' => array( 'post_tag' => array( $tag ) ),
				),
				'fields' => array( 'terms' ),
			)
		);

		$this->assert_data_written( $result );

		$this->assertSame(
			array(
				'category' => array( (int) get_option( 'default_category' ) ),
				'post_tag' => array( $tag ),
			),
			$result['terms'],
			'The post should be in the default category, with the tag.'
		);
	}
}
