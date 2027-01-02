<?php declare( strict_types=1 );

/**
 * Tests for wp_supports_abilities() and for the parts of core that depend on it.
 *
 * @group abilities-api
 */
class Abilities_Api_WpSupportsAbilities_Test extends WP_UnitTestCase {

	/**
	 * The registry instances to restore after each test, keyed by class name.
	 *
	 * @var array<string, object|null>
	 */
	private $registry_instances = array();

	/**
	 * What the registration functions returned for the test category and ability.
	 *
	 * @var array<string, object|null>
	 */
	private $registered = array();

	/**
	 * Starts each test without the registries, as in a new request.
	 */
	public function set_up(): void {
		parent::set_up();

		foreach ( array( WP_Abilities_Registry::class, WP_Ability_Categories_Registry::class ) as $class_name ) {
			$this->registry_instances[ $class_name ] = $this->get_instance_property( $class_name )->getValue();
			$this->get_instance_property( $class_name )->setValue( null, null );
		}
	}

	/**
	 * Restores the registries and the REST server.
	 */
	public function tear_down(): void {
		foreach ( $this->registry_instances as $class_name => $instance ) {
			$this->get_instance_property( $class_name )->setValue( null, $instance );
		}

		$GLOBALS['wp_rest_server'] = null;

		parent::tear_down();
	}

	/**
	 * Tests that the Abilities API is supported by default.
	 *
	 * @ticket 66911
	 *
	 * @covers ::wp_supports_abilities
	 */
	public function test_defaults_to_true(): void {
		$this->assertTrue( wp_supports_abilities() );
	}

	/**
	 * Tests that the filter can turn the Abilities API off and on.
	 *
	 * @ticket 66911
	 *
	 * @covers ::wp_supports_abilities
	 */
	public function test_filter_turns_abilities_off_and_on(): void {
		add_filter( 'wp_supports_abilities', '__return_false' );
		$this->assertFalse( wp_supports_abilities(), 'The filter should turn the API off.' );
		$this->assertFalse( wp_supports_abilities( 'rest' ), 'The filter should turn the REST channel off.' );

		add_filter( 'wp_supports_abilities', '__return_true', 20 );
		$this->assertTrue( wp_supports_abilities(), 'A later callback should turn the API back on.' );
	}

	/**
	 * Tests that a plugin cannot turn the API back on when the constant is false.
	 *
	 * This test runs in a separate process so that it can define a constant
	 * without impacting other tests.
	 *
	 * @ticket 66911
	 *
	 * @covers ::wp_supports_abilities
	 * @covers WP_Abilities_Registry::get_instance
	 * @covers WP_Ability_Categories_Registry::get_instance
	 * @covers ::create_initial_rest_routes
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_false_constant_wins_over_filter(): void {
		define( 'WP_ABILITIES_SUPPORT', false );

		$filter = new MockAction();
		add_filter( 'wp_supports_abilities', array( $filter, 'filter' ) );
		add_filter( 'wp_supports_abilities', '__return_true', PHP_INT_MAX );

		$this->assertFalse( wp_supports_abilities(), 'The constant should turn the API off.' );
		$this->assertFalse( wp_supports_abilities( 'rest' ), 'The constant should turn the REST channel off.' );
		$this->assertSame( array(), wp_get_abilities(), 'No abilities should be registered.' );
		$this->assertSame( array(), wp_get_ability_categories(), 'No ability categories should be registered.' );
		$this->assertSame( 0, did_action( 'wp_abilities_api_init' ), 'The abilities should not be initialized.' );
		$this->assertSame( 0, did_action( 'wp_abilities_api_categories_init' ), 'The ability categories should not be initialized.' );
		$this->assertSame( array(), $this->get_abilities_routes(), 'The REST routes should not be registered.' );
		$this->assertSame( 0, $filter->get_call_count(), 'The filter should not run.' );
	}

	/**
	 * Tests that the filter still applies when the constant is true.
	 *
	 * This test runs in a separate process so that it can define a constant
	 * without impacting other tests.
	 *
	 * @ticket 66911
	 *
	 * @covers ::wp_supports_abilities
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_true_constant_can_be_filtered(): void {
		define( 'WP_ABILITIES_SUPPORT', true );

		$this->assertTrue( wp_supports_abilities(), 'The constant should keep the API on.' );

		add_filter( 'wp_supports_abilities', '__return_false' );
		$this->assertFalse( wp_supports_abilities(), 'The filter should turn the API off.' );
	}

	/**
	 * Tests that the registries are not created and their actions do not fire when the API is off.
	 *
	 * @ticket 66911
	 *
	 * @covers WP_Abilities_Registry::get_instance
	 * @covers WP_Ability_Categories_Registry::get_instance
	 */
	public function test_registries_are_not_initialized_when_off(): void {
		$init = new MockAction();
		add_action( 'wp_abilities_api_init', array( $init, 'action' ) );
		add_action( 'wp_abilities_api_categories_init', array( $init, 'action' ) );
		add_filter( 'wp_supports_abilities', '__return_false' );

		$this->assertNull( WP_Abilities_Registry::get_instance(), 'The abilities registry should not be available.' );
		$this->assertNull( WP_Ability_Categories_Registry::get_instance(), 'The categories registry should not be available.' );
		$this->assertSame( 0, $init->get_call_count(), 'The init actions should not fire.' );
	}

	/**
	 * Tests that the public functions return empty values, without notices, when the API is off.
	 *
	 * @ticket 66911
	 *
	 * @covers ::wp_has_ability
	 * @covers ::wp_get_ability
	 * @covers ::wp_get_abilities
	 * @covers ::wp_unregister_ability
	 * @covers ::wp_has_ability_category
	 * @covers ::wp_get_ability_category
	 * @covers ::wp_get_ability_categories
	 * @covers ::wp_unregister_ability_category
	 */
	public function test_functions_return_empty_values_when_off(): void {
		add_filter( 'wp_supports_abilities', '__return_false' );

		$this->assertFalse( wp_has_ability( 'core/get-site-info' ) );
		$this->assertNull( wp_get_ability( 'core/get-site-info' ) );
		$this->assertSame( array(), wp_get_abilities() );
		$this->assertNull( wp_unregister_ability( 'core/get-site-info' ) );
		$this->assertFalse( wp_has_ability_category( 'site' ) );
		$this->assertNull( wp_get_ability_category( 'site' ) );
		$this->assertSame( array(), wp_get_ability_categories() );
		$this->assertNull( wp_unregister_ability_category( 'site' ) );
	}

	/**
	 * Tests that nothing is registered when the API is off, even if other code fires the init actions.
	 *
	 * @ticket 66911
	 *
	 * @covers ::wp_register_ability
	 * @covers ::wp_register_ability_category
	 */
	public function test_nothing_is_registered_when_init_actions_fire_while_off(): void {
		$this->add_test_ability_callbacks();
		add_filter( 'wp_supports_abilities', '__return_false' );

		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );

		$this->assertSame(
			array(
				'category' => null,
				'ability'  => null,
			),
			$this->registered,
			'Both registrations should run and return null.'
		);

		// A registry created later should not contain them either.
		remove_all_actions( 'wp_abilities_api_categories_init' );
		remove_all_actions( 'wp_abilities_api_init' );
		remove_filter( 'wp_supports_abilities', '__return_false' );

		$this->assertFalse( wp_has_ability_category( 'test' ), 'The category should not be registered.' );
		$this->assertFalse( wp_has_ability( 'test/ability' ), 'The ability should not be registered.' );
	}

	/**
	 * Tests that abilities registered earlier in the request are not available once the API is off.
	 *
	 * @ticket 66911
	 *
	 * @covers WP_Abilities_Registry::get_instance
	 */
	public function test_registered_abilities_are_not_available_once_off(): void {
		$this->add_test_ability_callbacks();
		$this->assertTrue( wp_has_ability( 'test/ability' ), 'The ability should be registered while the API is on.' );

		add_filter( 'wp_supports_abilities', '__return_false' );
		$this->assertFalse( wp_has_ability( 'test/ability' ), 'The ability should not be available while the API is off.' );
	}

	/**
	 * Tests that the REST routes are registered only when the API is on.
	 *
	 * @ticket 66911
	 *
	 * @covers ::create_initial_rest_routes
	 */
	public function test_rest_routes_are_registered_only_when_on(): void {
		$this->assertContains( '/wp-abilities/v1/abilities', $this->get_abilities_routes(), 'The routes should be registered while the API is on.' );
		$this->assertContains( 'wp-abilities/v1', rest_get_server()->get_namespaces(), 'The namespace should be listed while the API is on.' );

		add_filter( 'wp_supports_abilities', '__return_false' );

		$this->assertSame( array(), $this->get_abilities_routes(), 'No routes should be registered while the API is off.' );
		$this->assertNotContains( 'wp-abilities/v1', rest_get_server()->get_namespaces(), 'The namespace should not be listed while the API is off.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' ) );
		$this->assertSame( 404, $response->get_status(), 'A request should not find the route while the API is off.' );
		$this->assertSame( 'rest_no_route', $response->get_data()['code'] );
	}

	/**
	 * Tests that the channel filter can turn off only the REST channel.
	 *
	 * @ticket 66911
	 *
	 * @covers ::wp_supports_abilities
	 * @covers ::create_initial_rest_routes
	 */
	public function test_channel_filter_turns_off_only_rest(): void {
		$this->add_test_ability_callbacks();
		add_filter(
			'wp_supports_abilities_channel',
			static function ( bool $is_enabled, string $channel ): bool {
				return 'rest' === $channel ? false : $is_enabled;
			},
			10,
			2
		);

		$this->assertFalse( wp_supports_abilities( 'rest' ), 'The REST channel should be off.' );
		$this->assertTrue( wp_supports_abilities( 'mcp' ), 'Other channels should stay on.' );
		$this->assertTrue( wp_supports_abilities(), 'The API should stay on.' );
		$this->assertSame( array(), $this->get_abilities_routes(), 'The REST routes should not be registered.' );
		$this->assertTrue( wp_get_ability( 'test/ability' )->execute(), 'PHP code should still run the ability.' );
	}

	/**
	 * Tests that no channel can be on when the API is off.
	 *
	 * @ticket 66911
	 *
	 * @covers ::wp_supports_abilities
	 */
	public function test_channel_filter_cannot_turn_on_channel_when_api_is_off(): void {
		$filter = new MockAction();
		add_filter( 'wp_supports_abilities', '__return_false' );
		add_filter( 'wp_supports_abilities_channel', array( $filter, 'filter' ) );
		add_filter( 'wp_supports_abilities_channel', '__return_true', PHP_INT_MAX );

		$this->assertFalse( wp_supports_abilities( 'rest' ), 'The REST channel should be off.' );
		$this->assertSame( 0, $filter->get_call_count(), 'The channel filter should not run.' );
	}

	/**
	 * Adds callbacks that register a test category and ability on the init actions.
	 */
	private function add_test_ability_callbacks(): void {
		add_action(
			'wp_abilities_api_categories_init',
			function (): void {
				$this->registered['category'] = wp_register_ability_category(
					'test',
					array(
						'label'       => 'Test',
						'description' => 'Test category.',
					)
				);
			}
		);
		add_action(
			'wp_abilities_api_init',
			function (): void {
				$this->registered['ability'] = wp_register_ability(
					'test/ability',
					array(
						'label'               => 'Test',
						'description'         => 'Test ability.',
						'category'            => 'test',
						'execute_callback'    => '__return_true',
						'permission_callback' => '__return_true',
					)
				);
			}
		);
	}

	/**
	 * Starts a new REST server and returns its Abilities API routes.
	 *
	 * @return string[] The routes.
	 */
	private function get_abilities_routes(): array {
		$GLOBALS['wp_rest_server'] = null;

		return array_values(
			array_filter(
				array_keys( rest_get_server()->get_routes() ),
				static function ( string $route ): bool {
					return str_starts_with( $route, '/wp-abilities/' );
				}
			)
		);
	}

	/**
	 * Returns the property that holds the instance of a registry.
	 *
	 * @param string $class_name The class name of the registry.
	 * @return ReflectionProperty The property.
	 */
	private function get_instance_property( string $class_name ): ReflectionProperty {
		$property = new ReflectionProperty( $class_name, 'instance' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}

		return $property;
	}
}
