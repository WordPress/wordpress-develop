<?php

declare( strict_types=1 );

/**
 * Tests running the media abilities through the Abilities API run route.
 *
 * @covers WP_Abilities_Media
 *
 * @group abilities-api
 * @group restapi
 */
class Tests_REST_API_WpRestAbilitiesMediaController extends WP_UnitTestCase {

	/**
	 * The server instance for the current test.
	 *
	 * @since 7.3.0
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Shared user IDs keyed by role.
	 *
	 * @since 7.3.0
	 *
	 * @var array<string, int>
	 */
	protected static $user_ids = array();

	/**
	 * Shared attachment IDs keyed by fixture name.
	 *
	 * @since 7.3.0
	 *
	 * @var array<string, int>
	 */
	protected static $attachment_ids = array();

	/**
	 * Creates the shared users and attachments and registers the core abilities.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		foreach ( array( 'administrator', 'editor', 'author', 'subscriber' ) as $role ) {
			self::$user_ids[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}

		foreach ( array( 'query' ) as $name ) {
			self::$attachment_ids[ $name ] = $factory->attachment->create_object(
				array(
					'file'           => "2026/01/mdt-route-{$name}.jpg",
					'post_author'    => self::$user_ids['author'],
					'post_parent'    => 0,
					'post_status'    => 'inherit',
					'post_mime_type' => 'image/jpeg',
					'post_title'     => "Route {$name}",
				)
			);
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
	 * Unregisters the abilities and categories and forgets the shared fixtures.
	 *
	 * @since 7.3.0
	 */
	public static function wpTearDownAfterClass(): void {
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $ability_category ) {
			wp_unregister_ability_category( $ability_category->get_slug() );
		}

		self::$user_ids       = array();
		self::$attachment_ids = array();
	}

	/**
	 * Sets up the server.
	 *
	 * @since 7.3.0
	 */
	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
	}

	/**
	 * Removes the server.
	 *
	 * @since 7.3.0
	 */
	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/**
	 * Returns the run route of a media ability.
	 *
	 * @since 7.3.0
	 *
	 * @param string $operation The operation.
	 * @return string The route.
	 */
	private static function route( string $operation ): string {
		return "/wp-abilities/v1/abilities/core/media-{$operation}/run";
	}

	/**
	 * Dispatches a run request with the input in the query string.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $method    The HTTP method.
	 * @param string               $operation The operation.
	 * @param array<string, mixed> $input     The input, with string values as a query string has them.
	 * @return WP_REST_Response The response.
	 */
	private function dispatch_query( string $method, string $operation, array $input ): WP_REST_Response {
		$request = new WP_REST_Request( $method, self::route( $operation ) );
		$request->set_query_params( array( 'input' => $input ) );

		return $this->server->dispatch( $request );
	}

	/**
	 * Dispatches a run request with the input in a JSON body.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $method    The HTTP method.
	 * @param string               $operation The operation.
	 * @param array<string, mixed> $input     The input.
	 * @return WP_REST_Response The response.
	 */
	private function dispatch_json( string $method, string $operation, array $input ): WP_REST_Response {
		$request = new WP_REST_Request( $method, self::route( $operation ) );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'input' => $input ) ) );

		return $this->server->dispatch( $request );
	}

	/**
	 * Asserts the status and error code of a response.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Response $response The response.
	 * @param int              $status   The expected status.
	 * @param string           $code     The expected error code.
	 * @param string           $context  What the request was, for the assertion messages.
	 */
	private function assert_error_response( WP_REST_Response $response, int $status, string $code, string $context ): void {
		$this->assertSame( $status, $response->get_status(), "{$context}: the status should be {$status}." );
		$this->assertSame( $code, $response->get_data()['code'] ?? null, "{$context}: the error code should be {$code}." );
	}

	/**
	 * Dispatches a request that should be refused and asserts the error.
	 *
	 * GET requests carry the input in the query string, POST requests in a JSON body.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $operation The operation.
	 * @param string               $method    The HTTP method.
	 * @param array<string, mixed> $input     The input.
	 * @param int                  $status    The expected status.
	 * @param string               $code      The expected error code.
	 * @param string               $context   What the request is, for the assertion messages.
	 */
	private function assert_refused_request( string $operation, string $method, array $input, int $status, string $code, string $context ): void {
		$in_query_string = 'POST' !== $method;

		$response = $in_query_string
			? $this->dispatch_query( $method, $operation, $input )
			: $this->dispatch_json( $method, $operation, $input );

		$this->assert_error_response( $response, $status, $code, $context );
	}

	/**
	 * A query runs with GET and the input in the query string.
	 *
	 * @ticket 66719
	 * @since 7.3.0
	 */
	public function test_query_runs_with_get(): void {
		wp_set_current_user( self::$user_ids['editor'] );

		$response = $this->dispatch_query(
			'GET',
			'query',
			array(
				'where'  => array( 'ids' => array( (string) self::$attachment_ids['query'] ) ),
				'fields' => array( 'id', 'title.raw' ),
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'A query should succeed.' );
		$this->assertSame(
			array(
				array(
					'id'    => self::$attachment_ids['query'],
					'title' => array( 'raw' => 'Route query' ),
				),
			),
			$data['items'],
			'The query should list the attachment with the selected fields.'
		);
	}

	/**
	 * A query with input the schema refuses is a bad request.
	 *
	 * @ticket 66719
	 * @since 7.3.0
	 */
	public function test_query_with_invalid_input_is_a_bad_request(): void {
		wp_set_current_user( self::$user_ids['editor'] );

		$response = $this->dispatch_query( 'GET', 'query', array( 'where' => array( 'status' => array( 'mdt-bogus' ) ) ) );

		$this->assert_error_response( $response, 400, 'ability_invalid_input', 'A query with an unknown status' );
	}

	/**
	 * Returns requests sent with a method their ability does not accept.
	 *
	 * @return array<string, array{operation: string, method: string, role: string, input: array<string, mixed>}> The cases.
	 */
	public static function data_wrong_methods(): array {
		return array(
			'query with POST' => array( 'query', 'POST', 'editor', array() ),
		);
	}

	/**
	 * A request with a method its ability does not accept is refused as a wrong method.
	 *
	 * @ticket 66719
	 * @dataProvider data_wrong_methods
	 * @since 7.3.0
	 *
	 * @param string               $operation The operation.
	 * @param string               $method    The HTTP method.
	 * @param string               $role      The role of the caller.
	 * @param array<string, mixed> $input     The input.
	 */
	public function test_wrong_method_is_refused( string $operation, string $method, string $role, array $input ): void {
		wp_set_current_user( self::$user_ids[ $role ] );

		$this->assert_refused_request( $operation, $method, $input, 405, 'rest_ability_invalid_method', $this->dataName() );
	}

	/**
	 * Returns requests the caller may not make.
	 *
	 * @return array<string, array{operation: string, method: string, role: string|null, input: array<string, mixed>, status: int, code: string}> The cases, a null role for a logged-out caller.
	 */
	public static function data_refused_requests(): array {
		return array(
			'logged-out query'                   => array( 'query', 'GET', null, array(), 401, 'rest_ability_cannot_execute' ),
			'query of the Trash by a subscriber' => array( 'query', 'GET', 'subscriber', array( 'where' => array( 'status' => array( 'trash' ) ) ), 403, 'rest_ability_cannot_execute' ),
		);
	}

	/**
	 * A request the caller may not make is refused with its status and error code.
	 *
	 * @ticket 66719
	 * @dataProvider data_refused_requests
	 * @since 7.3.0
	 *
	 * @param string               $operation The operation.
	 * @param string               $method    The HTTP method.
	 * @param string|null          $role      The role of the caller, or null for a logged-out caller.
	 * @param array<string, mixed> $input     The input.
	 * @param int                  $status    The expected status.
	 * @param string               $code      The expected error code.
	 */
	public function test_refused_request_returns_the_error( string $operation, string $method, ?string $role, array $input, int $status, string $code ): void {
		wp_set_current_user( null === $role ? 0 : self::$user_ids[ $role ] );

		$this->assert_refused_request( $operation, $method, $input, $status, $code, $this->dataName() );
	}
}
