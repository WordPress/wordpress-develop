<?php

declare( strict_types=1 );

/**
 * Tests dispatching the user abilities through the Abilities REST run endpoint.
 *
 * @covers WP_Abilities_Users
 *
 * @group abilities-api
 * @group restapi
 */
class Tests_REST_API_WpRestAbilitiesUsersController extends WP_UnitTestCase {

	/**
	 * The REST server instance for the current test.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	protected static $admin_id;

	/**
	 * Subscriber user ID.
	 *
	 * @var int
	 */
	protected static $subscriber_id;

	/**
	 * Administrator user ID, a super admin on multisite.
	 *
	 * @var int
	 */
	protected static $manager_id;

	/**
	 * Editor user ID.
	 *
	 * @var int
	 */
	protected static $editor_id;

	/**
	 * The run route for the core/users-query ability.
	 *
	 * @var string
	 */
	const RUN_ROUTE = '/wp-abilities/v1/abilities/core/users-query/run';

	/**
	 * The run route for the core/user-create ability.
	 *
	 * @var string
	 */
	const CREATE_ROUTE = '/wp-abilities/v1/abilities/core/user-create/run';

	/**
	 * The run route for the core/user-update ability.
	 *
	 * @var string
	 */
	const UPDATE_ROUTE = '/wp-abilities/v1/abilities/core/user-update/run';

	/**
	 * The run route for the core/user-delete ability.
	 *
	 * @var string
	 */
	const DELETE_ROUTE = '/wp-abilities/v1/abilities/core/user-delete/run';

	/**
	 * Sets up users and registers the core abilities.
	 *
	 * @since 7.2.0
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( $factory ): void {
		self::$admin_id      = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$subscriber_id = $factory->user->create( array( 'role' => 'subscriber' ) );
		self::$manager_id    = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$editor_id     = $factory->user->create( array( 'role' => 'editor' ) );

		if ( is_multisite() ) {
			grant_super_admin( self::$manager_id );
		}

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );

		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $ability_category ) {
			wp_unregister_ability_category( $ability_category->get_slug() );
		}

		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );

		/*
		 * Restore the hooks right away instead of after the class. The first test of a run
		 * snapshots the hooks and every test resets them to that snapshot, so changes left
		 * here would leak into every later test whenever this class runs first.
		 */
		remove_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		remove_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		add_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		add_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
	}

	/**
	 * Cleans up registered abilities and categories.
	 *
	 * @since 7.2.0
	 */
	public static function wpTearDownAfterClass(): void {
		if ( is_multisite() ) {
			revoke_super_admin( self::$manager_id );
		}

		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $ability_category ) {
			wp_unregister_ability_category( $ability_category->get_slug() );
		}
	}

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );

		wp_set_current_user( self::$admin_id );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/**
	 * Builds a GET run request with the given ability input.
	 *
	 * @param array<string, mixed> $input The ability input.
	 * @return WP_REST_Request The request.
	 */
	private function run_request( array $input ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET', self::RUN_ROUTE );
		$request->set_query_params( array( 'input' => $input ) );
		return $request;
	}

	/**
	 * Creates an author with a published post.
	 *
	 * @param array<string, mixed> $args Optional. Arguments for the user. Default empty array.
	 * @return int The author's user ID.
	 */
	private function create_public_author( array $args = array() ): int {
		$author_id = self::factory()->user->create( array_merge( array( 'role' => 'author' ), $args ) );
		self::factory()->post->create(
			array(
				'post_author' => $author_id,
				'post_status' => 'publish',
			)
		);

		return $author_id;
	}

	/**
	 * @ticket 64657
	 */
	public function test_logged_out_user_receives_401(): void {
		wp_set_current_user( 0 );

		$response = $this->server->dispatch( $this->run_request( array( 'where' => array( 'ids' => array( self::$admin_id ) ) ) ) );

		$this->assertSame( 401, $response->get_status(), 'A logged-out request should be rejected as unauthenticated.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_subscriber_filtering_by_roles_receives_403(): void {
		wp_set_current_user( self::$subscriber_id );

		$response = $this->server->dispatch( $this->run_request( array( 'where' => array( 'roles' => array( 'administrator' ) ) ) ) );

		$this->assertSame( 403, $response->get_status(), 'Filtering by role should require permission to list users.' );
		$this->assertSame( 'rest_ability_cannot_execute', $response->get_data()['code'], 'The error should come from the permission check.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_subscriber_reading_a_public_author_receives_public_fields(): void {
		$author_id = $this->create_public_author( array( 'display_name' => 'Public REST Author' ) );

		wp_set_current_user( self::$subscriber_id );

		$response = $this->server->dispatch(
			$this->run_request(
				array(
					'where'  => array( 'ids' => array( $author_id ) ),
					'fields' => array( 'id', 'name', 'username', 'email', 'roles' ),
				)
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'A subscriber should be able to read an author with a published post.' );
		$this->assertSame( $author_id, $data['items'][0]['id'], 'The lookup should return the requested author.' );
		$this->assertSame( 'Public REST Author', $data['items'][0]['name'], 'The display name should be returned to a subscriber.' );
		$this->assertArrayNotHasKey( 'username', $data['items'][0], 'The username should not be returned to a subscriber.' );
		$this->assertArrayNotHasKey( 'email', $data['items'][0], 'The email address should not be returned to a subscriber.' );
		$this->assertArrayNotHasKey( 'roles', $data['items'][0], 'The roles should not be returned to a subscriber.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_editor_reading_a_user_without_public_posts_receives_an_empty_list(): void {
		$user_id = self::factory()->user->create(
			array(
				'role'          => 'author',
				'user_nicename' => 'rest-users-pending-author',
				'description'   => 'Pending REST author biography.',
			)
		);
		self::factory()->post->create(
			array(
				'post_author' => $user_id,
				'post_status' => 'pending',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->server->dispatch(
			$this->run_request(
				array(
					'where'  => array( 'slugs' => array( 'rest-users-pending-author' ) ),
					'fields' => array( 'id', 'name', 'description', 'email' ),
				)
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'An editor should be able to query a user of the site without public posts.' );
		$this->assertSame( array(), $data['items'], 'A user without public posts should not be returned to an editor.' );
		$this->assertSame(
			array(
				'total'       => 0,
				'total_pages' => 0,
			),
			$data['pagination'],
			'The empty result should report zero totals.'
		);
	}

	/**
	 * @ticket 64657
	 */
	public function test_subscriber_filtering_a_public_author_by_email_or_username_is_rejected(): void {
		$this->create_public_author(
			array(
				'user_login' => 'rest_users_username_lookup',
				'user_email' => 'rest-users-email-lookup@example.org',
			)
		);

		wp_set_current_user( self::$subscriber_id );

		$response = $this->server->dispatch( $this->run_request( array( 'where' => array( 'email' => 'rest-users-email-lookup@example.org' ) ) ) );

		$this->assertSame( 400, $response->get_status(), 'Filtering by email should fail validation, since email is not a filter.' );
		$this->assertSame( 'ability_invalid_input', $response->get_data()['code'], 'The email error should come from input validation.' );

		$response = $this->server->dispatch( $this->run_request( array( 'where' => array( 'usernames' => array( 'rest_users_username_lookup' ) ) ) ) );

		$this->assertSame( 403, $response->get_status(), 'Filtering by username should require permission to list users, even for a public author.' );
		$this->assertSame( 'rest_ability_cannot_execute', $response->get_data()['code'], 'The username error should come from the permission check.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_subscriber_query_only_lists_public_authors(): void {
		$author_id = $this->create_public_author();

		wp_set_current_user( self::$subscriber_id );

		$response = $this->server->dispatch( $this->run_request( array( 'fields' => array( 'id' ) ) ) );
		$user_ids = wp_list_pluck( $response->get_data()['items'], 'id' );

		$this->assertSame( 200, $response->get_status(), 'A subscriber should be able to query users.' );
		$this->assertContains( $author_id, $user_ids, 'An author with a published post should be listed for a subscriber.' );
		$this->assertNotContains( self::$admin_id, $user_ids, 'A user without published posts should not be listed for a subscriber.' );
		$this->assertNotContains( self::$subscriber_id, $user_ids, 'The subscriber should not be listed without published posts.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_admin_query_lists_users_without_published_posts(): void {
		$response = $this->server->dispatch( $this->run_request( array( 'fields' => array( 'id' ) ) ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'An administrator should be able to query users.' );
		$this->assertArrayHasKey( 'items', $data, 'Collection mode should return the users as items.' );
		$this->assertContains( self::$subscriber_id, wp_list_pluck( $data['items'], 'id' ), 'A user without published posts should be listed for an administrator.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_admin_query_ids_limits_results(): void {
		$first  = self::factory()->user->create( array( 'user_login' => 'rest_users_include_a' ) );
		$second = self::factory()->user->create( array( 'user_login' => 'rest_users_include_b' ) );
		$third  = self::factory()->user->create( array( 'user_login' => 'rest_users_include_c' ) );

		$response = $this->server->dispatch(
			$this->run_request(
				array(
					// Deliberately pass IDs in the opposite of the expected login order.
					'where'  => array( 'ids' => array( $third, $first ) ),
					'fields' => array( 'id' ),
				)
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The ID list query should succeed.' );
		$this->assertSame( array( $first, $third ), wp_list_pluck( $data['items'], 'id' ), 'Included users should be returned by login, regardless of the order of the ID list.' );
		$this->assertNotContains( $second, wp_list_pluck( $data['items'], 'id' ), 'Users outside the ID list should not be returned.' );
		$this->assertSame( 2, $data['pagination']['total'], 'The total should only count the included users.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_get_single_user_by_id(): void {
		$response = $this->server->dispatch( $this->run_request( array( 'where' => array( 'ids' => array( self::$subscriber_id ) ) ) ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The ID lookup should succeed.' );
		$this->assertSame( self::$subscriber_id, $data['items'][0]['id'], 'The ID lookup should return the requested user.' );
		$this->assertCount( 1, $data['items'], 'A single-user lookup should return only the requested user.' );
		$this->assertSame(
			array(
				'total'       => 1,
				'total_pages' => 1,
			),
			$data['pagination'],
			'A single-user lookup should report one user on one page.'
		);
	}

	/**
	 * @ticket 64657
	 */
	public function test_get_single_user_by_slug(): void {
		$user_id = self::factory()->user->create( array( 'user_nicename' => 'rest-users-slug' ) );

		$response = $this->server->dispatch( $this->run_request( array( 'where' => array( 'slugs' => array( 'rest-users-slug' ) ) ) ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The slug lookup should succeed.' );
		$this->assertSame( $user_id, $data['items'][0]['id'], 'The slug lookup should return the matching user.' );
		$this->assertSame( 'rest-users-slug', $data['items'][0]['slug'], 'The slug lookup should return the user slug.' );
		$this->assertCount( 1, $data['items'], 'A slug lookup should return only the matching user.' );
		$this->assertSame(
			array(
				'total'       => 1,
				'total_pages' => 1,
			),
			$data['pagination'],
			'A slug lookup should report one user on one page.'
		);
	}

	/**
	 * @ticket 64657
	 */
	public function test_wrong_http_method_returns_405(): void {
		$request = new WP_REST_Request( 'POST', self::RUN_ROUTE );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'input' => array( 'where' => array( 'ids' => array( self::$admin_id ) ) ) ) ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 405, $response->get_status(), 'A POST request to the read-only ability should be rejected.' );
		$this->assertSame( 'rest_ability_invalid_method', $response->get_data()['code'], 'The error should identify the invalid HTTP method.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_pagination_returns_totals_in_body(): void {
		self::factory()->user->create_many( 3 );

		$response = $this->server->dispatch(
			$this->run_request(
				array(
					'pagination' => array(
						'page'     => 1,
						'per_page' => 2,
					),
				)
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The paginated query should succeed.' );
		$this->assertCount( 2, $data['items'], 'The first page should be limited to per_page users.' );
		$this->assertGreaterThanOrEqual( 5, $data['pagination']['total'], 'The total should count users across all pages.' );
		$this->assertSame( (int) ceil( $data['pagination']['total'] / 2 ), $data['pagination']['total_pages'], 'The total pages should match the total and per_page.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_out_of_range_page_returns_404(): void {
		$response = $this->server->dispatch(
			$this->run_request(
				array(
					'pagination' => array(
						'page'     => 999,
						'per_page' => 1,
					),
				)
			)
		);

		$this->assertSame( 404, $response->get_status(), 'Requesting a page past the last one should return a 404 error.' );
		$this->assertSame( 'users_invalid_page_number', $response->get_data()['code'], 'The error should identify the invalid page number.' );
	}

	/**
	 * A GET request delivers every value as a string, and a list as a comma-separated string.
	 *
	 * @ticket 64657
	 */
	public function test_query_string_values_are_accepted(): void {
		$first  = self::factory()->user->create( array( 'user_login' => 'rest_users_query_string_a' ) );
		$second = self::factory()->user->create( array( 'user_login' => 'rest_users_query_string_b' ) );

		$response = $this->server->dispatch(
			$this->run_request(
				array(
					'where'      => array( 'ids' => $second . ',' . $first ),
					'fields'     => 'id,name',
					'pagination' => array(
						'page'     => '2',
						'per_page' => '1',
					),
				)
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'String values from a query string should be accepted.' );
		$this->assertSame( array( $second ), wp_list_pluck( $data['items'], 'id' ), 'The second page of one user should hold the second included user by login.' );
		$this->assertSameSets( array( 'id', 'name' ), array_keys( $data['items'][0] ), 'Only the fields from the comma-separated list should be returned.' );
		$this->assertSame( 2, $data['pagination']['total'], 'The total should count both included users.' );
		$this->assertSame( 2, $data['pagination']['total_pages'], 'The total pages should be computed from the string per_page value.' );
	}

	/**
	 * @ticket 64657
	 */
	public function test_has_published_posts_accepts_the_string_true(): void {
		$author_id     = $this->create_public_author();
		$non_author_id = self::factory()->user->create( array( 'role' => 'author' ) );

		$response = $this->server->dispatch(
			$this->run_request(
				array(
					'where'  => array(
						'ids'                 => $author_id . ',' . $non_author_id,
						'has_published_posts' => 'true',
					),
					'fields' => 'id',
				)
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The string "true" should be accepted for has_published_posts.' );
		$this->assertSame( array( $author_id ), wp_list_pluck( $data['items'], 'id' ), 'Only the included user with a published post should be returned.' );
	}

	/**
	 * Builds a run request: a POST or PUT request carries the input in a JSON body, and
	 * other requests carry it in the query string.
	 *
	 * @param string       $method The HTTP method.
	 * @param string       $route  The run route.
	 * @param array<mixed> $input  The ability input.
	 * @return WP_REST_Request The request.
	 */
	private function write_request( string $method, string $route, array $input ): WP_REST_Request {
		$request = new WP_REST_Request( $method, $route );
		$params  = array( 'input' => $input );

		if ( in_array( $method, array( 'POST', 'PUT' ), true ) ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		} else {
			$request->set_query_params( $params );
		}

		return $request;
	}

	/**
	 * A user is created through the run route with a POST request.
	 *
	 * @ticket 66720
	 */
	public function test_creates_a_user_with_a_post_request(): void {
		wp_set_current_user( self::$manager_id );

		$response = $this->server->dispatch(
			$this->write_request(
				'POST',
				self::CREATE_ROUTE,
				array(
					'data'   => array(
						'username' => 'uwtruncreated',
						'email'    => 'uwt-run-created@example.test',
					),
					'fields' => array( 'id', 'username' ),
				)
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'Creating a user should succeed.' );
		$this->assertSame( 'uwtruncreated', $data['username'] ?? null, 'The output should hold the new username.' );
		$this->assertSame( $data['id'] ?? null, get_user_by( 'login', 'uwtruncreated' )->ID ?? 0, 'The output ID should be the new user.' );
	}

	/**
	 * A user is updated through the run route with a PUT request.
	 *
	 * @ticket 66720
	 */
	public function test_updates_a_user_with_a_put_request(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( self::$manager_id );

		$response = $this->server->dispatch(
			$this->write_request(
				'PUT',
				self::UPDATE_ROUTE,
				array(
					'where' => array( 'id' => $user_id ),
					'data'  => array( 'name' => 'Updated By Run' ),
				)
			)
		);

		$this->assertSame( 200, $response->get_status(), 'Updating a user should succeed.' );
		$this->assertSame( $user_id, $response->get_data()['id'] ?? null, 'The output should hold the user ID.' );
		$this->assertSame( 'Updated By Run', get_userdata( $user_id )->display_name, 'The name should be stored.' );
	}

	/**
	 * A user is deleted through the run route with a DELETE request that carries the input
	 * in the query string.
	 *
	 * @ticket 66720
	 */
	public function test_deletes_a_user_with_a_delete_request(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( self::$manager_id );

		$response = $this->server->dispatch(
			$this->write_request(
				'DELETE',
				self::DELETE_ROUTE,
				array(
					'where'     => array( 'id' => (string) $user_id ),
					'reassign'  => 'false',
					'permanent' => is_multisite() ? 'false' : 'true',
				)
			)
		);

		$this->assertSame( 200, $response->get_status(), 'Deleting a user should succeed.' );
		$this->assertSame( array( 'outcome' => is_multisite() ? 'removed' : 'deleted' ), $response->get_data(), 'The output should give the outcome.' );
		$this->assertFalse( is_user_member_of_blog( $user_id, get_current_blog_id() ), 'The user should be gone from the site.' );
	}

	/**
	 * The create ability takes POST requests only, and the update and delete abilities take
	 * DELETE and PUT requests only. A request with another method is refused.
	 *
	 * @ticket 66720
	 *
	 * @dataProvider data_wrong_methods
	 *
	 * @param string $method The HTTP method.
	 * @param string $route  The run route.
	 */
	public function test_write_abilities_wrong_http_method_returns_405( string $method, string $route ): void {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( self::$manager_id );

		$inputs = array(
			self::CREATE_ROUTE => array(
				'data' => array(
					'username' => 'uwtrunmethod',
					'email'    => 'uwt-run-method@example.test',
				),
			),
			self::UPDATE_ROUTE => array(
				'where' => array( 'id' => $user_id ),
				'data'  => array( 'name' => 'Wrong Method' ),
			),
			self::DELETE_ROUTE => array(
				'where'     => array( 'id' => (string) $user_id ),
				'reassign'  => (string) self::$editor_id,
				'permanent' => is_multisite() ? 'false' : 'true',
			),
		);

		$response = $this->server->dispatch( $this->write_request( $method, $route, $inputs[ $route ] ) );

		$this->assertSame( 405, $response->get_status(), 'The method should be refused.' );
		$this->assertSame( 'rest_ability_invalid_method', $response->get_data()['code'] ?? null, 'The error should identify the invalid HTTP method.' );
		$this->assertFalse( get_user_by( 'login', 'uwtrunmethod' ), 'No user should be created.' );
		$this->assertSame( 'author', get_userdata( $user_id )->roles[0] ?? null, 'The user should stay.' );
		$this->assertNotSame( 'Wrong Method', get_userdata( $user_id )->display_name, 'The user should not be updated.' );
	}

	/**
	 * Returns HTTP methods the user write abilities do not take.
	 *
	 * @return array<string, array{method: string, route: string}> The method and the route.
	 */
	public static function data_wrong_methods(): array {
		return array(
			'create with GET'    => array( 'GET', self::CREATE_ROUTE ),
			'create with DELETE' => array( 'DELETE', self::CREATE_ROUTE ),
			'update with GET'    => array( 'GET', self::UPDATE_ROUTE ),
			'update with POST'   => array( 'POST', self::UPDATE_ROUTE ),
			'delete with GET'    => array( 'GET', self::DELETE_ROUTE ),
			'delete with POST'   => array( 'POST', self::DELETE_ROUTE ),
		);
	}

	/**
	 * Refused calls of the user write abilities carry their status.
	 *
	 * @ticket 66720
	 * @ticket 67066
	 *
	 * @dataProvider data_refused_calls
	 *
	 * @param string $route      The run route.
	 * @param string $caller     The caller: `manager`, `editor`, `subscriber`, or an empty string to log out.
	 * @param string $input_name The input to send.
	 * @param int    $status     The expected status.
	 * @param string $code       The expected error code.
	 */
	public function test_refused_calls_carry_their_status( string $route, string $caller, string $input_name, int $status, string $code ): void {
		$user_id = self::factory()->user->create(
			array(
				'role'       => 'author',
				'user_login' => 'uwtruntaken',
				'user_email' => 'uwt-run-taken@example.test',
			)
		);
		$callers = array(
			''           => 0,
			'manager'    => self::$manager_id,
			'editor'     => self::$editor_id,
			'subscriber' => self::$subscriber_id,
		);
		$inputs  = array(
			'new user'       => array(
				'data' => array(
					'username' => 'uwtrunrefused',
					'email'    => 'uwt-run-refused@example.test',
				),
			),
			'no email'       => array( 'data' => array( 'username' => 'uwtrunrefused' ) ),
			'taken username' => array(
				'data' => array(
					'username' => 'uwtruntaken',
					'email'    => 'uwt-run-other@example.test',
				),
			),
			'update missing' => array(
				'where' => array( 'id' => 987654321 ),
				'data'  => array( 'name' => 'Refused' ),
			),
			'update author'  => array(
				'where' => array( 'id' => $user_id ),
				'data'  => array( 'name' => 'Refused' ),
			),
			'delete author'  => array(
				'where'     => array( 'id' => $user_id ),
				'reassign'  => false,
				'permanent' => ! is_multisite(),
			),
			'delete missing' => array(
				'where'     => array( 'id' => 987654321 ),
				'reassign'  => false,
				'permanent' => ! is_multisite(),
			),
			'reassign self'  => array(
				'where'     => array( 'id' => $user_id ),
				'reassign'  => $user_id,
				'permanent' => ! is_multisite(),
			),
			'not permanent'  => array(
				'where'     => array( 'id' => $user_id ),
				'reassign'  => false,
				'permanent' => is_multisite(),
			),
			'delete caller'  => array(
				'where'     => array( 'id' => self::$manager_id ),
				'reassign'  => false,
				'permanent' => ! is_multisite(),
			),
		);

		wp_set_current_user( $callers[ $caller ] );

		$methods  = array(
			self::CREATE_ROUTE => 'POST',
			self::UPDATE_ROUTE => 'PUT',
			self::DELETE_ROUTE => 'DELETE',
		);
		$response = $this->server->dispatch( $this->write_request( $methods[ $route ], $route, $inputs[ $input_name ] ) );

		$this->assertSame( $status, $response->get_status(), "The call should be refused with status {$status}." );
		$this->assertSame( $code, $response->get_data()['code'] ?? null, "The error code should be {$code}." );
		$this->assertFalse( get_user_by( 'login', 'uwtrunrefused' ), 'No user should be created.' );
		$this->assertTrue( is_user_member_of_blog( $user_id, get_current_blog_id() ), 'The author should stay.' );
		$this->assertNotSame( 'Refused', get_userdata( $user_id )->display_name, 'The author should not be updated.' );
	}

	/**
	 * Returns calls of the user write abilities that are refused.
	 *
	 * @return array<string, array{route: string, caller: string, input_name: string, status: int, code: string}>
	 *         The route, the caller, the input, the status and the error code.
	 */
	public static function data_refused_calls(): array {
		return array(
			'create while logged out'        => array( self::CREATE_ROUTE, '', 'new user', 401, 'rest_ability_cannot_execute' ),
			'create by a subscriber'         => array( self::CREATE_ROUTE, 'subscriber', 'new user', 403, 'rest_ability_cannot_execute' ),
			'create with invalid input'      => array( self::CREATE_ROUTE, 'manager', 'no email', 400, 'ability_invalid_input' ),
			'create with a taken username'   => array( self::CREATE_ROUTE, 'manager', 'taken username', 400, 'user_exists' ),
			'update of a missing user'       => array( self::UPDATE_ROUTE, 'manager', 'update missing', 403, 'user_not_found' ),
			'update of another user'         => array( self::UPDATE_ROUTE, 'editor', 'update author', 403, 'rest_ability_cannot_execute' ),
			'delete by a subscriber'         => array( self::DELETE_ROUTE, 'subscriber', 'delete author', 403, 'rest_ability_cannot_execute' ),
			'delete of a missing user'       => array( self::DELETE_ROUTE, 'manager', 'delete missing', 403, 'user_not_found' ),
			'delete reassigning to the user' => array( self::DELETE_ROUTE, 'manager', 'reassign self', 400, 'user_invalid_reassign' ),
			'delete the site cannot do'      => array( self::DELETE_ROUTE, 'manager', 'not permanent', 501, is_multisite() ? 'user_delete_not_supported' : 'user_trash_not_supported' ),
			'delete of the caller'           => array( self::DELETE_ROUTE, 'manager', 'delete caller', 403, 'user_cannot_delete' ),
		);
	}

	/**
	 * A DELETE request carries `reassign` in the query string, where false and a user ID
	 * are sent as text, and a PUT request carries it in a JSON body, where null can be sent.
	 * An empty string and true are refused without deleting anything. The other values are
	 * covered by the ability tests.
	 *
	 * @ticket 66720
	 *
	 * @dataProvider data_reassign_values_by_method
	 *
	 * @param string      $method   The HTTP method.
	 * @param string|null $reassign The reassign value; `heir as text` stands for the
	 *                              editor's ID as a string.
	 * @param string|null $owner    Who owns the post afterwards: `heir`, `nobody` when no
	 *                              one is reassigned, or null when refused.
	 * @param string      $code     The expected error code when refused.
	 */
	public function test_delete_takes_reassign_from_the_request( string $method, ?string $reassign, ?string $owner, string $code ): void {
		$user_id = self::factory()->user->create(
			array(
				'role'       => 'author',
				'user_login' => 'uwtrunreassign',
				'user_email' => 'uwt-run-reassign@example.test',
			)
		);
		$post_id = self::factory()->post->create(
			array(
				'post_author' => $user_id,
				'post_status' => 'publish',
			)
		);
		$input   = array(
			'where'     => array( 'id' => $user_id ),
			'reassign'  => 'heir as text' === $reassign ? (string) self::$editor_id : $reassign,
			'permanent' => ! is_multisite(),
		);
		if ( 'DELETE' === $method ) {
			$input['where']['id'] = (string) $user_id;
			$input['permanent']   = is_multisite() ? 'false' : 'true';
		}

		wp_set_current_user( self::$manager_id );

		$response = $this->server->dispatch( $this->write_request( $method, self::DELETE_ROUTE, $input ) );
		$post     = get_post( $post_id );

		if ( null === $owner ) {
			$this->assertSame( 400, $response->get_status(), 'The reassign value should be refused.' );
			$this->assertSame( $code, $response->get_data()['code'] ?? null, "The error code should be {$code}." );
			$this->assertTrue( is_user_member_of_blog( $user_id, get_current_blog_id() ), 'The user should stay.' );
			$this->assertSame( $user_id, (int) $post->post_author, 'The post should keep its author.' );
			$this->assertSame( 'publish', $post->post_status, 'The post should stay published.' );
			return;
		}

		$this->assertSame( 200, $response->get_status(), 'The user should be deleted.' );

		if ( 'nobody' === $owner && ! is_multisite() ) {
			$this->assertSame( 'trash', $post->post_status, 'The post should go to the trash.' );
		} else {
			$this->assertSame( 'heir' === $owner ? self::$editor_id : $user_id, (int) $post->post_author, 'The post should belong to the expected user.' );
			$this->assertSame( 'publish', $post->post_status, 'The post should stay published.' );
		}
	}

	/**
	 * Returns reassign values as each HTTP method carries them.
	 *
	 * @return array<string, array{method: string, reassign: string|null, owner: string|null, code: string}>
	 *         The method, the value, who owns the post afterwards, and the error code when refused.
	 */
	public static function data_reassign_values_by_method(): array {
		return array(
			'DELETE, false as text' => array( 'DELETE', 'false', 'nobody', '' ),
			'DELETE, ID as text'    => array( 'DELETE', 'heir as text', 'heir', '' ),
			'DELETE, empty text'    => array( 'DELETE', '', null, 'ability_invalid_input' ),
			'DELETE, true as text'  => array( 'DELETE', 'true', null, 'user_invalid_reassign' ),
			'PUT, null'             => array( 'PUT', null, 'nobody', '' ),
		);
	}
}
