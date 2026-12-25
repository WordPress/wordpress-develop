<?php declare( strict_types=1 );

/**
 * Tests for the REST list controller for abilities endpoint.
 *
 * @covers WP_REST_Abilities_V1_List_Controller
 *
 * @group abilities-api
 * @group restapi
 */
class Tests_REST_API_WpRestAbilitiesV1ListController extends WP_UnitTestCase {

	/**
	 * REST Server instance.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Test user ID.
	 *
	 * @var int
	 */
	protected static $user_id;

	/**
	 * Set up before class.
	 */
	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		// Create a test user with read capabilities
		self::$user_id = self::factory()->user->create(
			array(
				'role' => 'subscriber',
			)
		);

		self::register_test_categories();
	}

	/**
	 * Tear down after class.
	 */
	public static function tear_down_after_class(): void {
		// Clean up registered test ability categories.
		foreach ( array( 'math', 'system', 'general' ) as $slug ) {
			wp_unregister_ability_category( $slug );
		}

		parent::tear_down_after_class();
	}

	/**
	 * Set up before each test.
	 */
	public function set_up(): void {
		parent::set_up();

		// Set up REST server
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;

		do_action( 'rest_api_init' );

		$this->register_test_abilities();

		// Set default user for tests
		wp_set_current_user( self::$user_id );
	}

	/**
	 * Tear down after each test.
	 */
	public function tear_down(): void {
		// Clean up test abilities.
		foreach ( wp_get_abilities() as $ability ) {
			if ( ! str_starts_with( $ability->get_name(), 'test/' ) ) {
				continue;
			}

			wp_unregister_ability( $ability->get_name() );
		}

		// Reset REST server
		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/**
	 * Register test categories for testing.
	 */
	public static function register_test_categories(): void {
		// Simulates the init hook to allow test ability categories registration.
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_categories_init';

		wp_register_ability_category(
			'math',
			array(
				'label'       => 'Math',
				'description' => 'Mathematical operations and calculations.',
			)
		);

		wp_register_ability_category(
			'system',
			array(
				'label'       => 'System',
				'description' => 'System information and operations.',
			)
		);

		wp_register_ability_category(
			'general',
			array(
				'label'       => 'General',
				'description' => 'General purpose abilities.',
			)
		);

		array_pop( $wp_current_filter );
	}

	/**
	 * Helper to register a test ability.
	 *
	 * @param string $name Ability name.
	 * @param array  $args Ability arguments.
	 */
	private function register_test_ability( string $name, array $args ): void {
		// Simulates the init hook to allow test abilities registration.
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';

		wp_register_ability( $name, $args );

		array_pop( $wp_current_filter );
	}

	/**
	 * Helper to register an ability with a custom boolean meta key.
	 *
	 * The `featured` key stands in for any plugin-defined meta. It is not part
	 * of the well-defined annotations, so the meta schema does not declare its
	 * type by default.
	 */
	private function register_featured_ability(): void {
		$this->register_test_ability(
			'test/featured',
			array(
				'label'               => 'Featured',
				'description'         => 'Declares a custom boolean meta value.',
				'category'            => 'general',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
				'meta'                => array(
					'show_in_rest' => true,
					'featured'     => true,
				),
			)
		);
	}

	/**
	 * Register test abilities for testing.
	 */
	private function register_test_abilities(): void {
		// Register a regular ability.
		$this->register_test_ability(
			'test/calculator',
			array(
				'label'               => 'Calculator',
				'description'         => 'Performs basic calculations',
				'category'            => 'math',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'add', 'subtract', 'multiply', 'divide' ),
						),
						'a'         => array( 'type' => 'number' ),
						'b'         => array( 'type' => 'number' ),
					),
				),
				'output_schema'       => array(
					'type' => 'number',
				),
				'execute_callback'    => static function ( array $input ) {
					switch ( $input['operation'] ) {
						case 'add':
							return $input['a'] + $input['b'];
						case 'subtract':
							return $input['a'] - $input['b'];
						case 'multiply':
							return $input['a'] * $input['b'];
						case 'divide':
							return 0 !== $input['b'] ? $input['a'] / $input['b'] : null;
						default:
							return null;
					}
				},
				'permission_callback' => static function () {
					return current_user_can( 'read' );
				},
				'meta'                => array(
					'show_in_rest' => true,
				),
			)
		);

		// Register a read-only ability.
		$this->register_test_ability(
			'test/system-info',
			array(
				'label'               => 'System Info',
				'description'         => 'Returns system information',
				'category'            => 'system',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'detail_level' => array(
							'type'    => 'string',
							'enum'    => array( 'basic', 'full' ),
							'default' => 'basic',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'php_version' => array( 'type' => 'string' ),
						'wp_version'  => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => static function ( array $input ) {
					$info = array(
						'php_version' => phpversion(),
						'wp_version'  => get_bloginfo( 'version' ),
					);
					if ( 'full' === ( $input['detail_level'] ?? 'basic' ) ) {
						$info['memory_limit'] = ini_get( 'memory_limit' );
					}
					return $info;
				},
				'permission_callback' => static function () {
					return current_user_can( 'read' );
				},
				'meta'                => array(
					'annotations'  => array(
						'readonly' => true,
					),
					'category'     => 'system',
					'show_in_rest' => true,
				),
			)
		);

		// Ability that does not show in REST.
		$this->register_test_ability(
			'test/not-show-in-rest',
			array(
				'label'               => 'Hidden from REST',
				'description'         => 'It does not show in REST.',
				'category'            => 'general',
				'execute_callback'    => static function (): int {
					return 0;
				},
				'permission_callback' => '__return_true',
			)
		);

		// Register multiple abilities for pagination testing
		for ( $i = 1; $i <= 60; $i++ ) {
			$this->register_test_ability(
				"test/ability-{$i}",
				array(
					'label'               => "Test Ability {$i}",
					'description'         => "Test ability number {$i}",
					'category'            => 'general',
					'execute_callback'    => static function () use ( $i ) {
						return "Result from ability {$i}";
					},
					'permission_callback' => '__return_true',
					'meta'                => array(
						'show_in_rest' => true,
					),
				)
			);
		}
	}

	/**
	 * Test listing all abilities.
	 *
	 * @ticket 64098
	 */
	public function test_get_items(): void {
		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertNotEmpty( $data );

		$this->assertCount( 50, $data, 'First page should return exactly 50 items (default per_page)' );

		$ability_names = wp_list_pluck( $data, 'name' );
		$this->assertContains( 'test/calculator', $ability_names );
		$this->assertContains( 'test/system-info', $ability_names );
		$this->assertNotContains( 'test/not-show-in-rest', $ability_names );
	}

	/**
	 * Test getting a specific ability.
	 *
	 * @ticket 64098
	 */
	public function test_get_item(): void {
		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/calculator' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 8, $data, 'Response should contain all fields.' );
		$this->assertSame( 'test/calculator', $data['name'] );
		$this->assertSame( 'Calculator', $data['label'] );
		$this->assertSame( 'Performs basic calculations', $data['description'] );
		$this->assertSame( 'math', $data['category'] );
		$this->assertSame( array(), $data['required_capabilities'] );
		$this->assertArrayHasKey( 'input_schema', $data );
		$this->assertArrayHasKey( 'output_schema', $data );
		$this->assertArrayHasKey( 'meta', $data );
		$this->assertTrue( $data['meta']['show_in_rest'] );
	}

	/**
	 * Test getting a specific ability with only selected fields.
	 *
	 * @ticket 64098
	 */
	public function test_get_item_with_selected_fields(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/calculator' );
		$request->set_param( '_fields', 'name,label' );
		$response = $this->server->dispatch( $request );
		add_filter( 'rest_post_dispatch', 'rest_filter_response_fields', 10, 3 );
		$response = apply_filters( 'rest_post_dispatch', $response, $this->server, $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 2, $data, 'Response should only contain the requested fields.' );
		$this->assertSame( 'test/calculator', $data['name'] );
		$this->assertSame( 'Calculator', $data['label'] );
	}

	/**
	 * Test getting a specific ability with embed context.
	 *
	 * @ticket 64098
	 */
	public function test_get_item_with_embed_context(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/calculator' );
		$request->set_param( 'context', 'embed' );
		$response = $this->server->dispatch( $request );
		add_filter( 'rest_post_dispatch', 'rest_filter_response_fields', 10, 3 );
		$response = apply_filters( 'rest_post_dispatch', $response, $this->server, $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 3, $data, 'Response should only contain the fields for embed context.' );
		$this->assertSame( 'test/calculator', $data['name'] );
		$this->assertSame( 'Calculator', $data['label'] );
		$this->assertSame( 'math', $data['category'] );
	}

	/**
	 * Test getting a non-existent ability returns 404.
	 *
	 * @ticket 64098
	 */
	public function test_get_item_not_found(): void {
		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/non/existent' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 404, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'rest_ability_not_found', $data['code'] );
	}

	/**
	 * Test getting an ability that does not show in REST returns 404.
	 *
	 * @ticket 64098
	 */
	public function test_get_item_not_show_in_rest(): void {
		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/not-show-in-rest' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 404, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'rest_ability_not_found', $data['code'] );
	}

	/**
	 * Test that an ability with only the `public` meta flag is exposed in REST.
	 *
	 * @ticket 65568
	 */
	public function test_get_item_public_meta_exposes_in_rest(): void {
		$this->register_test_ability(
			'test/public-ability',
			array(
				'label'               => 'Public Ability',
				'description'         => 'Exposed in REST via the public meta flag.',
				'category'            => 'general',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
				'meta'                => array(
					'public' => true,
				),
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/public-ability' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertTrue( $data['meta']['public'] );
		$this->assertTrue( $data['meta']['show_in_rest'] );
	}

	/**
	 * Test that an explicit `show_in_rest` value of false hides an ability even when `public` is true.
	 *
	 * @ticket 65568
	 */
	public function test_get_item_public_true_show_in_rest_false_is_hidden(): void {
		$this->register_test_ability(
			'test/public-optout',
			array(
				'label'               => 'Public Opt-out',
				'description'         => 'Opts out of REST exposure despite the public meta flag.',
				'category'            => 'general',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
				),
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/public-optout' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 404, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'rest_ability_not_found', $data['code'] );
	}

	/**
	 * Test permission check for listing abilities.
	 *
	 * @ticket 64098
	 */
	public function test_get_items_permission_denied(): void {
		// Test with non-logged-in user
		wp_set_current_user( 0 );

		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * Test pagination headers.
	 *
	 * @ticket 64098
	 */
	public function test_pagination_headers(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'per_page', 10 );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'X-WP-Total', $headers );
		$this->assertArrayHasKey( 'X-WP-TotalPages', $headers );

		$total_abilities = count( wp_get_abilities() ) - 1; // Exclude the one that doesn't show in REST.
		$this->assertSame( (string) $total_abilities, $headers['X-WP-Total'] );
		$this->assertSame( (string) ceil( $total_abilities / 10 ), $headers['X-WP-TotalPages'] );
	}

	/**
	 * Test HEAD method returns empty body with proper headers.
	 *
	 * @ticket 64098
	 */
	public function test_head_request(): void {
		$request  = new WP_REST_Request( 'HEAD', '/wp-abilities/v1/abilities' );
		$response = $this->server->dispatch( $request );

		// Verify empty response body
		$data = $response->get_data();
		$this->assertEmpty( $data );

		// Verify pagination headers are present
		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'X-WP-Total', $headers );
		$this->assertArrayHasKey( 'X-WP-TotalPages', $headers );
	}

	/**
	 * Test pagination links.
	 *
	 * @ticket 64098
	 */
	public function test_pagination_links(): void {
		// Test first page (should have 'next' link header but no 'prev')
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'per_page', 10 );
		$request->set_param( 'page', 1 );
		$response = $this->server->dispatch( $request );

		$headers     = $response->get_headers();
		$link_header = $headers['Link'] ?? '';

		// Parse Link header for rel="next" and rel="prev"
		$this->assertStringContainsString( 'rel="next"', $link_header );
		$this->assertStringNotContainsString( 'rel="prev"', $link_header );

		// Test middle page (should have both 'next' and 'prev' link headers)
		$request->set_param( 'page', 3 );
		$response = $this->server->dispatch( $request );

		$headers     = $response->get_headers();
		$link_header = $headers['Link'] ?? '';

		$this->assertStringContainsString( 'rel="next"', $link_header );
		$this->assertStringContainsString( 'rel="prev"', $link_header );

		// Test last page (should have 'prev' link header but no 'next')
		$total_abilities = count( wp_get_abilities() );
		$last_page       = ceil( $total_abilities / 10 );
		$request->set_param( 'page', $last_page );
		$response = $this->server->dispatch( $request );

		$headers     = $response->get_headers();
		$link_header = $headers['Link'] ?? '';

		$this->assertStringNotContainsString( 'rel="next"', $link_header );
		$this->assertStringContainsString( 'rel="prev"', $link_header );
	}

	/**
	 * Test that a page beyond the last one returns an empty collection, however large the page number is.
	 *
	 * @ticket 66988
	 *
	 * @dataProvider data_pages_beyond_the_last_page
	 *
	 * @param int|string $page Page number to request.
	 */
	public function test_page_beyond_the_last_page_returns_empty_collection( $page ): void {
		wp_set_current_user( self::$user_id );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_query_params( array( 'page' => 1 ) );
		$first_page = $this->server->dispatch( $request );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_query_params( array( 'page' => $page ) );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data() );

		$headers = $response->get_headers();
		$this->assertSame( $first_page->get_headers()['X-WP-Total'], $headers['X-WP-Total'] );
		$this->assertSame( $first_page->get_headers()['X-WP-TotalPages'], $headers['X-WP-TotalPages'] );
		$this->assertStringContainsString( 'page=' . $headers['X-WP-TotalPages'] . '>; rel="prev"', $headers['Link'] );
		$this->assertStringNotContainsString( 'rel="next"', $headers['Link'] );
	}

	/**
	 * Tests that the `prev` link of an empty collection points to the first page.
	 *
	 * @ticket 66988
	 */
	public function test_prev_link_of_empty_collection_points_to_first_page(): void {
		wp_set_current_user( self::$user_id );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_query_params(
			array(
				'category' => 'missing',
				'page'     => 2,
			)
		);
		$response = $this->server->dispatch( $request );
		$headers  = $response->get_headers();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data() );
		$this->assertSame( 0, (int) $headers['X-WP-TotalPages'] );
		$this->assertStringContainsString( 'page=1>; rel="prev"', $headers['Link'] );
		$this->assertStringNotContainsString( 'rel="next"', $headers['Link'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ int|string }>
	 */
	public static function data_pages_beyond_the_last_page(): array {
		return array(
			'page just out of range'                => array( 999 ),
			'smallest page with an offset overflow' => array( intdiv( PHP_INT_MAX, 50 ) + 2 ),
			'largest integer'                       => array( PHP_INT_MAX ),
			'numeric string above largest integer'  => array( '99999999999999999999999' ),
		);
	}

	/**
	 * Test collection parameters.
	 *
	 * @ticket 64098
	 */
	public function test_collection_params(): void {
		// Test per_page parameter
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'per_page', 5 );
		$response = $this->server->dispatch( $request );

		$data = $response->get_data();
		$this->assertCount( 5, $data );

		// Test page parameter
		$request->set_param( 'page', 2 );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertCount( 5, $data );

		// Verify we got different abilities on page 2
		$page1_request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$page1_request->set_param( 'per_page', 5 );
		$page1_request->set_param( 'page', 1 );
		$page1_response = $this->server->dispatch( $page1_request );
		$page1_names    = wp_list_pluck( $page1_response->get_data(), 'name' );
		$page2_names    = wp_list_pluck( $data, 'name' );

		$this->assertNotSame( $page1_names, $page2_names );
	}

	/**
	 * Test response links for individual abilities.
	 *
	 * @ticket 64098
	 */
	public function test_ability_response_links(): void {
		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/calculator' );
		$response = $this->server->dispatch( $request );

		$links = $response->get_links();
		$this->assertArrayHasKey( 'self', $links );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'wp:action-run', $links );

		// Verify link URLs
		$self_link = $links['self'][0]['href'];
		$this->assertStringContainsString( '/wp-abilities/v1/abilities/test/calculator', $self_link );

		$collection_link = $links['collection'][0]['href'];
		$this->assertStringContainsString( '/wp-abilities/v1/abilities', $collection_link );

		$run_link = $links['wp:action-run'][0]['href'];
		$this->assertStringContainsString( '/wp-abilities/v1/abilities/test/calculator/run', $run_link );
	}

	/**
	 * Test context parameter.
	 *
	 * @ticket 64098
	 */
	public function test_context_parameter(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/calculator' );
		$request->set_param( 'context', 'view' );
		$response = $this->server->dispatch( $request );

		$data = $response->get_data();
		$this->assertArrayHasKey( 'description', $data );

		$request->set_param( 'context', 'embed' );
		$response = $this->server->dispatch( $request );

		$data = $response->get_data();
		$this->assertArrayHasKey( 'name', $data );
		$this->assertArrayHasKey( 'label', $data );
	}

	/**
	 * Test schema retrieval.
	 *
	 * @ticket 64098
	 */
	public function test_get_schema(): void {
		$request  = new WP_REST_Request( 'OPTIONS', '/wp-abilities/v1/abilities' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'schema', $data );
		$schema = $data['schema'];

		$this->assertSame( 'ability', $schema['title'] );
		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'properties', $schema );

		$properties = $schema['properties'];

		// Assert the count of properties to catch when new keys are added
		$this->assertCount( 8, $properties, 'Schema should have exactly 8 properties. If this fails, update this test to include the new property.' );

		// Check all expected properties exist
		$this->assertArrayHasKey( 'name', $properties );
		$this->assertArrayHasKey( 'label', $properties );
		$this->assertArrayHasKey( 'description', $properties );
		$this->assertArrayHasKey( 'input_schema', $properties );
		$this->assertArrayHasKey( 'output_schema', $properties );
		$this->assertArrayHasKey( 'meta', $properties );
		$this->assertArrayHasKey( 'category', $properties );
		$this->assertArrayHasKey( 'required_capabilities', $properties );
	}

	/**
	 * Test that the item schema declares the `public` meta property.
	 *
	 * @ticket 65568
	 */
	public function test_get_schema_meta_declares_public(): void {
		$request  = new WP_REST_Request( 'OPTIONS', '/wp-abilities/v1/abilities' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$meta_properties = $data['schema']['properties']['meta']['properties'];

		$this->assertArrayHasKey( 'public', $meta_properties );
		$this->assertSame( 'boolean', $meta_properties['public']['type'] );
	}

	/**
	 * Test ability name with valid special characters.
	 *
	 * @ticket 64098
	 */
	public function test_ability_name_with_valid_special_characters(): void {
		// Register ability with hyphen (valid).
		$this->register_test_ability(
			'test-hyphen/ability',
			array(
				'label'               => 'Test Hyphen Ability',
				'description'         => 'Test ability with hyphen',
				'category'            => 'general',
				'execute_callback'    => static function ( $input ) {
					return array( 'success' => true );
				},
				'permission_callback' => '__return_true',
				'meta'                => array(
					'show_in_rest' => true,
				),
			)
		);

		// Test valid special characters (hyphen, forward slash)
		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test-hyphen/ability' );
		$response = $this->server->dispatch( $request );

		wp_unregister_ability( 'test-hyphen/ability' );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Data provider for invalid ability names.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function data_invalid_ability_names_provider(): array {
		return array(
			'@ symbol'          => array( 'test@ability' ),
			'space'             => array( 'test ability' ),
			'dot'               => array( 'test.ability' ),
			'hash'              => array( 'test#ability' ),
			'URL encoded space' => array( 'test%20ability' ),
			'angle brackets'    => array( 'test<ability>' ),
			'pipe'              => array( 'test|ability' ),
			'backslash'         => array( 'test\\ability' ),
		);
	}

	/**
	 * Test ability names with invalid special characters.
	 *
	 * @ticket 64098
	 *
	 * @dataProvider data_invalid_ability_names_provider
	 *
	 * @param string $name Invalid ability name to test.
	 */
	public function test_ability_name_with_invalid_special_characters( string $name ): void {
		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/' . $name );
		$response = $this->server->dispatch( $request );
		// Should return 404 as the regex pattern won't match
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * Test extremely long ability names.
	 *
	 * @ticket 64098
	 * @ticket 65644
	 */
	public function test_extremely_long_ability_names(): void {
		// Create a very long but valid ability name
		$long_name = 'test/' . str_repeat( 'a', 1000 );

		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/' . $long_name );
		$response = $this->server->dispatch( $request );

		// Should return 404 as ability doesn't exist
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * Data provider for invalid pagination parameters.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function data_invalid_pagination_params_provider(): array {
		return array(
			'Zero page'            => array( array( 'page' => 0 ) ),
			'Negative page'        => array( array( 'page' => -1 ) ),
			'Non-numeric page'     => array( array( 'page' => 'abc' ) ),
			'Zero per page'        => array( array( 'per_page' => 0 ) ),
			'Negative per page'    => array( array( 'per_page' => -10 ) ),
			'Exceeds maximum'      => array( array( 'per_page' => 1000 ) ),
			'Non-numeric per page' => array( array( 'per_page' => 'all' ) ),
		);
	}

	/**
	 * Test pagination parameters with invalid values.
	 *
	 * @ticket 64098
	 *
	 * @dataProvider data_invalid_pagination_params_provider
	 *
	 * @param array<string, mixed> $params Invalid pagination parameters.
	 */
	public function test_invalid_pagination_parameters( array $params ): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_query_params( $params );

		$response = $this->server->dispatch( $request );

		// Should either use defaults or return error
		$this->assertContains( $response->get_status(), array( 200, 400 ) );

		if ( $response->get_status() !== 200 ) {
			return;
		}

		// Check that reasonable defaults were used
		$data = $response->get_data();
		$this->assertIsArray( $data );
	}

	/**
	 * Test filtering abilities by category.
	 *
	 * @ticket 64098
	 */
	public function test_filter_by_category(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'category', 'math' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );

		// Should only have math category abilities
		foreach ( $data as $ability ) {
			$this->assertSame( 'math', $ability['category'], 'All abilities should be in math category' );
		}

		// Should at least contain the calculator
		$ability_names = wp_list_pluck( $data, 'name' );
		$this->assertContains( 'test/calculator', $ability_names );
		$this->assertNotContains( 'test/system-info', $ability_names, 'System info should not be in math category' );
	}

	/**
	 * Test filtering by non-existent category returns empty results.
	 *
	 * @ticket 64098
	 */
	public function test_filter_by_nonexistent_category(): void {
		// Ensure category doesn't exist - test should fail if it does.
		$this->assertFalse(
			wp_has_ability_category( 'nonexistent' ),
			'The nonexistent category should not be registered - test isolation may be broken'
		);

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'category', 'nonexistent' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertEmpty( $data, 'Should return empty array for non-existent category' );
	}

	/**
	 * Test filtering abilities by namespace.
	 *
	 * @ticket 64990
	 */
	public function test_filter_by_namespace(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'namespace', 'test' );
		$request->set_param( 'per_page', 100 );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$names = wp_list_pluck( $response->get_data(), 'name' );

		$this->assertNotEmpty( $names, 'Expected at least one ability in the test namespace.' );
		foreach ( $names as $name ) {
			$this->assertStringStartsWith( 'test/', $name );
		}
	}

	/**
	 * Test filtering by non-existent namespace returns empty results.
	 *
	 * @ticket 64990
	 */
	public function test_filter_by_nonexistent_namespace(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'namespace', 'nonexistent' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertEmpty( $response->get_data() );
	}

	/**
	 * Test that filtering by namespace still excludes abilities without show_in_rest.
	 *
	 * The 'test/not-show-in-rest' fixture matches the 'test' namespace but is
	 * registered without `show_in_rest => true`, so it must remain excluded.
	 *
	 * @ticket 64990
	 */
	public function test_filter_by_namespace_still_respects_show_in_rest(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'namespace', 'test' );
		$request->set_param( 'per_page', 100 );
		$response = $this->server->dispatch( $request );

		$names = wp_list_pluck( $response->get_data(), 'name' );
		$this->assertNotContains( 'test/not-show-in-rest', $names );
	}

	/**
	 * Test filtering abilities by a well-defined behavioral annotation.
	 *
	 * The 'test/system-info' fixture is the only ability marked read only. The
	 * value is passed as a string, the way it arrives over the query string, so
	 * this also confirms the meta schema coerces it to a boolean before matching.
	 *
	 * @ticket 64990
	 */
	public function test_filter_by_annotation(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'meta', array( 'annotations' => array( 'readonly' => 'true' ) ) );
		$request->set_param( 'per_page', 100 );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$names = wp_list_pluck( $response->get_data(), 'name' );

		$this->assertContains( 'test/system-info', $names );
		$this->assertNotContains( 'test/calculator', $names, 'Abilities not marked read only should be excluded.' );
	}

	/**
	 * Test that a non-matching annotation returns empty results.
	 *
	 * No fixture marks itself destructive, so the result set is empty.
	 *
	 * @ticket 64990
	 */
	public function test_filter_by_non_matching_annotation(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'meta', array( 'annotations' => array( 'destructive' => true ) ) );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertEmpty( $response->get_data() );
	}

	/**
	 * Test filtering abilities by the `open_world` annotation.
	 *
	 * The value is passed as a string, the way it arrives over the query string, so
	 * this confirms the meta schema coerces it to a boolean before matching. An
	 * ability that does not declare the annotation matches neither value.
	 *
	 * @ticket 66799
	 */
	public function test_filter_by_open_world_annotation(): void {
		$abilities = array(
			'test/open-world'    => true,
			'test/bounded-world' => false,
			'test/undeclared'    => null,
		);

		foreach ( $abilities as $name => $open_world ) {
			$meta = array( 'show_in_rest' => true );
			if ( null !== $open_world ) {
				$meta['annotations'] = array( 'open_world' => $open_world );
			}

			$this->register_test_ability(
				$name,
				array(
					'label'               => $name,
					'description'         => 'Used to test filtering by the open world annotation.',
					'category'            => 'general',
					'execute_callback'    => '__return_true',
					'permission_callback' => '__return_true',
					'meta'                => $meta,
				)
			);
		}

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'meta', array( 'annotations' => array( 'open_world' => 'true' ) ) );
		$request->set_param( 'per_page', 100 );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$names = wp_list_pluck( $response->get_data(), 'name' );

		$this->assertContains( 'test/open-world', $names, 'An open world ability should match "true".' );
		$this->assertNotContains( 'test/bounded-world', $names, 'A bounded ability should not match "true".' );
		$this->assertNotContains( 'test/undeclared', $names, 'An ability without the annotation should not match "true".' );

		$request->set_param( 'meta', array( 'annotations' => array( 'open_world' => 'false' ) ) );
		$response = $this->server->dispatch( $request );
		$names    = wp_list_pluck( $response->get_data(), 'name' );

		$this->assertContains( 'test/bounded-world', $names, 'A bounded ability should match "false".' );
		$this->assertNotContains( 'test/open-world', $names, 'An open world ability should not match "false".' );
		$this->assertNotContains( 'test/undeclared', $names, 'An ability without the annotation should not match "false".' );
	}

	/**
	 * Test filtering abilities by several meta conditions at once.
	 *
	 * All conditions must match (AND logic).
	 *
	 * @ticket 64990
	 */
	public function test_filter_by_multiple_meta_conditions(): void {
		$this->register_test_ability(
			'test/read-only-idempotent',
			array(
				'label'               => 'Read Only and Idempotent',
				'description'         => 'Marked both read only and idempotent.',
				'category'            => 'general',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'   => true,
						'idempotent' => true,
					),
				),
			)
		);

		$this->register_test_ability(
			'test/read-only-only',
			array(
				'label'               => 'Read Only',
				'description'         => 'Marked read only but not idempotent.',
				'category'            => 'general',
				'execute_callback'    => '__return_true',
				'permission_callback' => '__return_true',
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly' => true,
					),
				),
			)
		);

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param(
			'meta',
			array(
				'annotations' => array(
					'readonly'   => 'true',
					'idempotent' => 'true',
				),
			)
		);
		$request->set_param( 'per_page', 100 );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$names = wp_list_pluck( $response->get_data(), 'name' );

		$this->assertContains( 'test/read-only-idempotent', $names, 'An ability matching every condition should be included.' );
		$this->assertNotContains( 'test/read-only-only', $names, 'An ability matching only one condition should be excluded.' );
	}

	/**
	 * Test that a caller cannot use the meta filter to reveal abilities hidden from REST.
	 *
	 * The forced `show_in_rest => true` condition must always win, even when the
	 * caller passes `show_in_rest => false` through the meta parameter.
	 *
	 * @ticket 64990
	 */
	public function test_filter_by_meta_cannot_override_show_in_rest(): void {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'meta', array( 'show_in_rest' => false ) );
		$request->set_param( 'per_page', 100 );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$names = wp_list_pluck( $response->get_data(), 'name' );
		$this->assertNotContains( 'test/not-show-in-rest', $names, 'A caller must not reveal hidden abilities through meta.' );
	}

	/**
	 * Test the default behavior for a custom meta key with no declared type.
	 *
	 * Open-ended meta keys arrive over the query string as strings. The meta
	 * schema declares only the well-defined annotations, so a custom key such as
	 * `featured` has no declared type. REST leaves the value "true" as a string,
	 * and the strict meta match never equals the stored boolean. The ability is
	 * excluded.
	 *
	 * @ticket 64990
	 */
	public function test_filter_by_custom_meta_without_declared_type_is_not_coerced(): void {
		$this->register_featured_ability();

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		// The value is passed as a string, the way it arrives over the query string.
		$request->set_param( 'meta', array( 'featured' => 'true' ) );
		$request->set_param( 'per_page', 100 );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$names = wp_list_pluck( $response->get_data(), 'name' );
		$this->assertNotContains( 'test/featured', $names, 'A custom meta key without a declared type should not coerce the query-string value.' );
	}

	/**
	 * Test that a filter can declare a custom meta key's type so its value coerces.
	 *
	 * A plugin can declare the type for its own meta key through the
	 * `rest_abilities_collection_params` filter. REST then coerces the value
	 * "true" to a boolean before matching, so the ability is included. This is
	 * the supported way to make a custom meta key filterable.
	 *
	 * @ticket 64990
	 */
	public function test_filter_can_declare_custom_meta_type_for_coercion(): void {
		$this->register_featured_ability();

		// Declare the type for the custom meta key so REST coerces the value first.
		add_filter(
			'rest_abilities_collection_params',
			static function ( array $query_params ): array {
				$query_params['meta']['properties']['featured'] = array(
					'type' => array( 'boolean', 'null' ),
				);
				return $query_params;
			}
		);

		// Re-register the routes on a fresh server so the collection parameters pick up the filter.
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		// The value is passed as a string, the way it arrives over the query string.
		$request->set_param( 'meta', array( 'featured' => 'true' ) );
		$request->set_param( 'per_page', 100 );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$names = wp_list_pluck( $response->get_data(), 'name' );
		$this->assertContains( 'test/featured', $names, 'A declared schema type should coerce the query-string value before matching.' );
	}

	/**
	 * Test that schema keywords outside the allow-list are stripped from ability schemas in REST response.
	 *
	 * @ticket 65035
	 */
	public function test_unsupported_schema_keywords_stripped_from_response(): void {
		$this->register_test_ability(
			'test/with-unsupported-keywords',
			array(
				'label'               => 'Test Unsupported Keywords',
				'description'         => 'Tests stripping of unsupported schema keywords',
				'category'            => 'general',
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'content' ),
					'properties' => array(
						'content' => array(
							'type'              => 'string',
							'description'       => 'The content value.',
							'example'           => 'example content',
							'examples'          => array( 'example content' ),
							'context'           => array( 'view', 'edit', 'embed' ),
							'readonly'          => true,
							'sanitize_callback' => 'sanitize_text_field',
							'validate_callback' => 'is_string',
							'arg_options'       => array( 'sanitize_callback' => 'wp_kses_post' ),
						),
					),
				),
				'output_schema'       => array(
					'type'              => 'string',
					'example'           => 'example output',
					'examples'          => array( 'example output' ),
					'context'           => array( 'view', 'edit', 'embed' ),
					'readonly'          => true,
					'sanitize_callback' => 'sanitize_text_field',
					'validate_callback' => 'is_string',
					'arg_options'       => array( 'sanitize_callback' => 'wp_kses_post' ),
				),
				'execute_callback'    => static function ( $input ) {
					return $input['content'];
				},
				'permission_callback' => '__return_true',
				'meta'                => array( 'show_in_rest' => true ),
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/with-unsupported-keywords' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertArrayHasKey( 'input_schema', $data );
		$this->assertArrayHasKey( 'properties', $data['input_schema'] );
		$this->assertArrayHasKey( 'content', $data['input_schema']['properties'] );
		$this->assertArrayHasKey( 'output_schema', $data );

		// Verify unsupported schema keywords are stripped from input_schema properties.
		$content_schema = $data['input_schema']['properties']['content'];
		$this->assertArrayNotHasKey( 'sanitize_callback', $content_schema );
		$this->assertArrayNotHasKey( 'validate_callback', $content_schema );
		$this->assertArrayNotHasKey( 'arg_options', $content_schema );
		$this->assertArrayNotHasKey( 'example', $content_schema );
		$this->assertArrayNotHasKey( 'examples', $content_schema );
		$this->assertArrayNotHasKey( 'context', $content_schema );
		$this->assertArrayNotHasKey( 'readonly', $content_schema );

		// Verify valid JSON Schema keywords are preserved.
		$this->assertSame( 'string', $content_schema['type'] );
		$this->assertSame( 'The content value.', $content_schema['description'] );
		$this->assertSame( array( 'content' ), $data['input_schema']['required'] );

		// Verify internal keywords are stripped from output_schema.
		$this->assertArrayNotHasKey( 'sanitize_callback', $data['output_schema'] );
		$this->assertArrayNotHasKey( 'validate_callback', $data['output_schema'] );
		$this->assertArrayNotHasKey( 'arg_options', $data['output_schema'] );
		$this->assertArrayNotHasKey( 'example', $data['output_schema'] );
		$this->assertArrayNotHasKey( 'examples', $data['output_schema'] );
		$this->assertArrayNotHasKey( 'context', $data['output_schema'] );
		$this->assertArrayNotHasKey( 'readonly', $data['output_schema'] );
		$this->assertSame( 'string', $data['output_schema']['type'] );
	}

	/**
	 * Test that per-property `required` booleans become a draft-04 `required` array.
	 *
	 * @ticket 64955
	 */
	public function test_required_property_booleans_converted_to_draft_04_array(): void {
		$this->register_test_ability(
			'test/required-booleans',
			array(
				'label'               => 'Required Booleans',
				'description'         => 'Tests conversion of per-property required booleans.',
				'category'            => 'general',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'title'    => array(
							'type'     => 'string',
							'required' => true,
						),
						'content'  => array(
							'type'     => 'string',
							'required' => true,
						),
						'optional' => array(
							'type' => 'string',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'     => 'integer',
							'required' => true,
						),
					),
				),
				'execute_callback'    => static function (): array {
					return array( 'id' => 1 );
				},
				'permission_callback' => '__return_true',
				'meta'                => array( 'show_in_rest' => true ),
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/required-booleans' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();

		// The `required` array lists the names of the properties flagged as required.
		$this->assertArrayHasKey( 'required', $data['input_schema'] );
		$this->assertSameSets( array( 'title', 'content' ), $data['input_schema']['required'] );

		// The boolean flag is removed from each property sub-schema.
		$this->assertArrayNotHasKey( 'required', $data['input_schema']['properties']['title'] );
		$this->assertArrayNotHasKey( 'required', $data['input_schema']['properties']['content'] );
		$this->assertArrayNotHasKey( 'required', $data['input_schema']['properties']['optional'] );

		// Output schemas are normalized the same way.
		$this->assertSame( array( 'id' ), $data['output_schema']['required'] );
		$this->assertArrayNotHasKey( 'required', $data['output_schema']['properties']['id'] );
	}

	/**
	 * Registers an ability that only administrators can run.
	 */
	private function register_admin_only_ability(): void {
		$this->register_test_ability(
			'test/admin-only',
			array(
				'label'                 => 'Admin only',
				'description'           => 'Requires the manage_options capability.',
				'category'              => 'general',
				'execute_callback'      => '__return_true',
				'required_capabilities' => array( 'manage_options' ),
				'meta'                  => array( 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * Registers an ability that requires two capabilities, only the first of which editors have.
	 */
	private function register_multi_capability_ability(): void {
		$this->register_test_ability(
			'test/multi-capability',
			array(
				'label'                 => 'Multi capability',
				'description'           => 'Requires the edit_posts and manage_options capabilities.',
				'category'              => 'general',
				'execute_callback'      => '__return_true',
				'required_capabilities' => array( 'edit_posts', 'manage_options' ),
				'meta'                  => array( 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * Lists the names of every ability the current user can see in the collection.
	 *
	 * @param array $params Optional. Extra request parameters. Default empty array.
	 * @return string[] Ability names.
	 */
	private function get_listed_ability_names( array $params = array() ): array {
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'per_page', 100 );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		return wp_list_pluck( $response->get_data(), 'name' );
	}

	/**
	 * Test that the response includes the required capabilities.
	 *
	 * @ticket 66325
	 */
	public function test_get_item_includes_required_capabilities(): void {
		$this->register_admin_only_ability();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/admin-only' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'manage_options' ), $response->get_data()['required_capabilities'] );
	}

	/**
	 * Test that the has_required_capabilities parameter can't reveal abilities whose declared capabilities the current user lacks.
	 *
	 * @ticket 66325
	 * @ticket 67043
	 *
	 * @dataProvider data_has_required_capabilities_values
	 *
	 * @param mixed $value The has_required_capabilities parameter value.
	 */
	public function test_filter_by_has_required_capabilities( $value ): void {
		$this->register_admin_only_ability();

		$names = $this->get_listed_ability_names( array( 'has_required_capabilities' => $value ) );

		$this->assertNotContains( 'test/admin-only', $names );
		$this->assertContains( 'test/calculator', $names, 'Abilities without required capabilities stay in the result.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function data_has_required_capabilities_values(): array {
		return array(
			'true'         => array( true ),
			'string true'  => array( 'true' ),
			'false'        => array( false ),
			'string false' => array( 'false' ),
			'string 0'     => array( '0' ),
		);
	}

	/**
	 * Test that the has_required_capabilities parameter keeps abilities whose declared capabilities an administrator has.
	 *
	 * @ticket 66325
	 */
	public function test_filter_by_has_required_capabilities_as_administrator(): void {
		$this->register_admin_only_ability();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' );
		$request->set_param( 'per_page', 100 );
		$request->set_param( 'has_required_capabilities', true );

		$names = wp_list_pluck( $this->server->dispatch( $request )->get_data(), 'name' );
		$this->assertContains( 'test/admin-only', $names );
	}

	/**
	 * Test that the collection leaves out abilities whose required capabilities the current user lacks.
	 *
	 * @ticket 67043
	 */
	public function test_get_items_excludes_abilities_the_user_lacks_capabilities_for(): void {
		$this->register_admin_only_ability();

		$names = $this->get_listed_ability_names();

		$this->assertNotContains( 'test/admin-only', $names );
		$this->assertContains( 'test/calculator', $names, 'Abilities without required capabilities stay in the result.' );
	}

	/**
	 * Test that the collection includes abilities whose required capabilities the current user has.
	 *
	 * @ticket 67043
	 */
	public function test_get_items_includes_abilities_the_user_has_capabilities_for(): void {
		$this->register_admin_only_ability();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertContains( 'test/admin-only', $this->get_listed_ability_names() );
	}

	/**
	 * Test that the collection leaves out an ability unless the current user has every one of its required capabilities.
	 *
	 * @ticket 67043
	 */
	public function test_get_items_requires_every_required_capability(): void {
		$this->register_multi_capability_ability();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNotContains( 'test/multi-capability', $this->get_listed_ability_names(), 'An editor has edit_posts but not manage_options.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertContains( 'test/multi-capability', $this->get_listed_ability_names() );
	}

	/**
	 * Test that capabilities granted at runtime, for example through the user_has_cap filter, reveal the ability.
	 *
	 * @ticket 67043
	 */
	public function test_get_items_respects_capabilities_granted_by_filter(): void {
		$this->register_admin_only_ability();

		add_filter(
			'user_has_cap',
			static function ( array $allcaps ): array {
				$allcaps['manage_options'] = true;
				return $allcaps;
			}
		);

		$this->assertContains( 'test/admin-only', $this->get_listed_ability_names() );
	}

	/**
	 * Test that the pagination headers don't count abilities hidden from the current user.
	 *
	 * @ticket 67043
	 *
	 * @dataProvider data_http_methods_for_collection
	 *
	 * @param string $method HTTP method.
	 */
	public function test_pagination_headers_exclude_abilities_the_user_lacks_capabilities_for( string $method ): void {
		$request = new WP_REST_Request( $method, '/wp-abilities/v1/abilities' );
		$request->set_param( 'per_page', 10 );
		$before = $this->server->dispatch( $request )->get_headers();

		$this->register_admin_only_ability();
		$this->register_multi_capability_ability();

		$after = $this->server->dispatch( $request )->get_headers();

		$this->assertSame( $before['X-WP-Total'], $after['X-WP-Total'] );
		$this->assertSame( $before['X-WP-TotalPages'], $after['X-WP-TotalPages'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_http_methods_for_collection(): array {
		return array(
			'GET'  => array( 'GET' ),
			'HEAD' => array( 'HEAD' ),
		);
	}

	/**
	 * Test that filtering the collection by category or namespace can't reveal hidden abilities.
	 *
	 * @ticket 67043
	 */
	public function test_get_items_filters_do_not_reveal_abilities_the_user_lacks_capabilities_for(): void {
		$this->register_admin_only_ability();

		$this->assertNotContains( 'test/admin-only', $this->get_listed_ability_names( array( 'category' => 'general' ) ) );
		$this->assertNotContains( 'test/admin-only', $this->get_listed_ability_names( array( 'namespace' => 'test' ) ) );
		$this->assertNotContains(
			'test/admin-only',
			$this->get_listed_ability_names( array( 'meta' => array( 'show_in_rest' => true ) ) )
		);
	}

	/**
	 * Test that listing abilities doesn't run their permission callbacks, so abilities gated only by one stay listed.
	 *
	 * Permission callbacks may depend on input, such as a post ID, that a read request doesn't have.
	 *
	 * @ticket 67043
	 */
	public function test_get_items_does_not_run_permission_callbacks(): void {
		$calls = 0;
		$this->register_test_ability(
			'test/callback-gated',
			array(
				'label'               => 'Callback gated',
				'description'         => 'Denies everyone through its permission callback.',
				'category'            => 'general',
				'execute_callback'    => '__return_true',
				'permission_callback' => static function () use ( &$calls ): bool {
					++$calls;
					return false;
				},
				'meta'                => array( 'show_in_rest' => true ),
			)
		);

		$this->assertContains( 'test/callback-gated', $this->get_listed_ability_names() );

		$request  = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/callback-gated' );
		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$this->assertSame( 0, $calls, 'Permission callbacks should not run when reading abilities.' );
	}

	/**
	 * Test that getting an ability whose required capabilities the current user lacks returns the same 404 as a missing ability.
	 *
	 * @ticket 67043
	 */
	public function test_get_item_returns_not_found_when_the_user_lacks_capabilities(): void {
		$this->register_admin_only_ability();

		$hidden  = $this->server->dispatch( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/admin-only' ) );
		$missing = $this->server->dispatch( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/does-not-exist' ) );

		$this->assertSame( 404, $hidden->get_status() );
		$this->assertSame( 'rest_ability_not_found', $hidden->get_data()['code'] );
		$this->assertSame( $missing->get_data(), $hidden->get_data(), 'A hidden ability should be indistinguishable from a missing one.' );
		$this->assertArrayNotHasKey( 'input_schema', $hidden->get_data() );
	}

	/**
	 * Test that getting an ability requires every one of its required capabilities.
	 *
	 * @ticket 67043
	 */
	public function test_get_item_requires_every_required_capability(): void {
		$this->register_multi_capability_ability();
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/multi-capability' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 404, $this->server->dispatch( $request )->get_status(), 'An editor has edit_posts but not manage_options.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, $this->server->dispatch( $request )->get_status() );
	}

	/**
	 * Test that an administrator can get an ability that requires manage_options, including its schemas.
	 *
	 * @ticket 67043
	 */
	public function test_get_item_as_administrator_includes_restricted_ability(): void {
		$this->register_admin_only_ability();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/test/admin-only' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'test/admin-only', $response->get_data()['name'] );
		$this->assertArrayHasKey( 'input_schema', $response->get_data() );
		$this->assertArrayHasKey( 'output_schema', $response->get_data() );
	}
}
