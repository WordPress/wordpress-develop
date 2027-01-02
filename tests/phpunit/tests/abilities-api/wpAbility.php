<?php declare( strict_types=1 );

/**
 * Tests for the abilities registry functionality.
 *
 * @covers WP_Ability
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpAbility extends WP_UnitTestCase {

	/**
	 * Name of the ability used in tests.
	 *
	 * @var string
	 */
	public static $test_ability_name = 'test/calculator';

	/**
	 * Properties of the ability used in tests.
	 *
	 * @var array<string, mixed>
	 */
	public static $test_ability_properties = array();

	/**
	 * Set up each test method.
	 */
	public function set_up(): void {
		parent::set_up();

		self::$test_ability_properties = array(
			'label'               => 'Calculator',
			'description'         => 'Calculates the result of math operations.',
			'category'            => 'math',
			'output_schema'       => array(
				'type'        => 'number',
				'description' => 'The result of performing a math operation.',
			),
			'execute_callback'    => static function (): int {
				return 0;
			},
			'permission_callback' => static function (): bool {
				return true;
			},
			'meta'                => array(
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
				),
			),
		);
	}

	/**
	 * Tear down after each test.
	 */
	public function tear_down(): void {
		parent::tear_down();
	}

	/**
	 * Direct instantiation of WP_Ability with invalid properties should throw an exception.
	 *
	 * @ticket 64098
	 *
	 * @covers WP_Ability::__construct
	 * @covers WP_Ability::prepare_properties
	 */
	public function test_wp_ability_invalid_properties_throws_exception() {
		$this->expectException( InvalidArgumentException::class );
		new WP_Ability(
			'test/invalid',
			array(
				'label'            => '',
				'description'      => '',
				'execute_callback' => null,
			)
		);
	}

	/**
	 * Tests that a key which PHP casts to an integer is reported as an invalid property, like any other unknown one.
	 *
	 * @ticket 66739
	 *
	 * @covers WP_Ability::__construct
	 *
	 * @dataProvider data_integer_keys
	 *
	 * @expectedIncorrectUsage WP_Ability::__construct
	 *
	 * @param string $key Key that PHP casts to an integer.
	 */
	public function test_integer_key_is_reported_as_invalid_property( string $key ): void {
		$properties         = self::$test_ability_properties;
		$properties[ $key ] = 'value';

		$ability = new WP_Ability( self::$test_ability_name, $properties );

		$this->assertSame( 'Calculator', $ability->get_label(), 'The valid properties should still be set.' );
		$this->assertStringContainsString(
			"Property \"<code>{$key}</code>\" is not a valid property",
			$this->caught_doing_it_wrong['WP_Ability::__construct'] ?? '',
			'The notice should name the key.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ key: string }>
	 */
	public function data_integer_keys(): array {
		return array(
			'the key of a value passed without one' => array( 'key' => '0' ),
			'a positive integer'                    => array( 'key' => '123' ),
			'a negative integer'                    => array( 'key' => '-5' ),
		);
	}

	/*
	 * Tests that getting non-existing metadata item returns default value.
	 *
	 * @ticket 64098
	 */
	public function test_meta_get_non_existing_item_returns_default() {
		$ability = new WP_Ability( self::$test_ability_name, self::$test_ability_properties );

		$this->assertNull(
			$ability->get_meta_item( 'non_existing' ),
			'Non-existing metadata item should return null.'
		);
	}

	/**
	 * Tests that getting non-existing metadata item with custom default returns that default.
	 *
	 * @ticket 64098
	 */
	public function test_meta_get_non_existing_item_with_custom_default() {
		$ability = new WP_Ability( self::$test_ability_name, self::$test_ability_properties );

		$this->assertSame(
			'default_value',
			$ability->get_meta_item( 'non_existing', 'default_value' ),
			'Non-existing metadata item should return custom default value.'
		);
	}

	/**
	 * Tests getting all annotations when selective overrides are applied.
	 *
	 * @ticket 64098
	 */
	public function test_get_merged_annotations_from_meta() {
		$ability = new WP_Ability( self::$test_ability_name, self::$test_ability_properties );

		$this->assertSame(
			array_merge(
				self::$test_ability_properties['meta']['annotations'],
				array(
					'idempotent' => null,
					'open_world' => null,
				)
			),
			$ability->get_meta_item( 'annotations' )
		);
	}

	/**
	 * Tests getting default annotations when not provided.
	 *
	 * @ticket 64098
	 */
	public function test_get_default_annotations_from_meta() {
		$args = self::$test_ability_properties;
		unset( $args['meta']['annotations'] );

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertSame(
			array(
				'readonly'    => null,
				'destructive' => null,
				'idempotent'  => null,
				'open_world'  => null,
			),
			$ability->get_meta_item( 'annotations' )
		);
	}

	/**
	 * Tests getting all annotations when values overridden.
	 *
	 * @ticket 64098
	 */
	public function test_get_overridden_annotations_from_meta() {
		$annotations = array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => false,
			'open_world'  => true,
		);
		$args        = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'annotations' => $annotations,
				),
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertSame( $annotations, $ability->get_meta_item( 'annotations' ) );
	}

	/**
	 * Tests that the `open_world` annotation preserves explicit values and stays unspecified otherwise.
	 *
	 * @ticket 66799
	 *
	 * @dataProvider data_open_world_annotation
	 *
	 * @param array     $annotations Annotations passed at registration.
	 * @param bool|null $expected    Expected `open_world` value.
	 */
	public function test_open_world_annotation( array $annotations, $expected ) {
		$args                 = self::$test_ability_properties;
		$args['meta']         = array( 'annotations' => $annotations );
		$ability              = new WP_Ability( self::$test_ability_name, $args );
		$resolved_annotations = $ability->get_meta_item( 'annotations' );

		$this->assertArrayHasKey( 'open_world', $resolved_annotations, 'The annotation should always be present.' );
		$this->assertSame( $expected, $resolved_annotations['open_world'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: array, 1: bool|null}>
	 */
	public function data_open_world_annotation(): array {
		return array(
			'explicit true'  => array( array( 'open_world' => true ), true ),
			'explicit false' => array( array( 'open_world' => false ), false ),
			'explicit null'  => array( array( 'open_world' => null ), null ),
			'omitted'        => array( array( 'readonly' => true ), null ),
		);
	}

	/**
	 * Tests that invalid `annotations` value throws an exception.
	 *
	 * @ticket 64098
	 */
	public function test_annotations_from_meta_throws_exception() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'annotations' => 5,
				),
			)
		);

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The ability meta should provide a valid `annotations` array.' );

		new WP_Ability( self::$test_ability_name, $args );
	}

	/**
	 * Tests that `show_in_rest` metadata defaults to false when not provided.
	 *
	 * @ticket 64098
	 */
	public function test_meta_show_in_rest_defaults_to_false() {
		$ability = new WP_Ability( self::$test_ability_name, self::$test_ability_properties );

		$this->assertFalse(
			$ability->get_meta_item( 'show_in_rest' ),
			'`show_in_rest` metadata should default to false.'
		);
	}

	/**
	 * Tests that `show_in_rest` metadata can be set to true.
	 *
	 * @ticket 64098
	 */
	public function test_meta_show_in_rest_can_be_set_to_true() {
		$args    = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'show_in_rest' => true,
				),
			)
		);
		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertTrue(
			$ability->get_meta_item( 'show_in_rest' ),
			'`show_in_rest` metadata should be true.'
		);
	}

	/**
	 * Tests that `show_in_rest` can be set to false.
	 *
	 * @ticket 64098
	 */
	public function test_show_in_rest_can_be_set_to_false() {
		$args    = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'show_in_rest' => false,
				),
			)
		);
		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertFalse(
			$ability->get_meta_item( 'show_in_rest' ),
			'`show_in_rest` metadata should be false.'
		);
	}

	/**
	 * Tests that invalid `show_in_rest` value throws an exception.
	 *
	 * @ticket 64098
	 */
	public function test_show_in_rest_throws_exception() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'show_in_rest' => 5,
				),
			)
		);

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The ability meta should provide a valid `show_in_rest` boolean.' );

		new WP_Ability( self::$test_ability_name, $args );
	}

	/**
	 * Tests that `public` metadata seeds `show_in_rest` to true when it is not set explicitly.
	 *
	 * @ticket 65568
	 */
	public function test_meta_public_true_defaults_show_in_rest_to_true() {
		$args    = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'public' => true,
				),
			)
		);
		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertTrue(
			$ability->get_meta_item( 'show_in_rest' ),
			'`show_in_rest` metadata should default to the `public` value.'
		);
		$this->assertTrue(
			$ability->get_meta_item( 'public' ),
			'`public` metadata should be stored as provided.'
		);
	}

	/**
	 * Tests that an explicit `show_in_rest` value of false wins over `public` set to true.
	 *
	 * @ticket 65568
	 */
	public function test_meta_explicit_show_in_rest_false_wins_over_public_true() {
		$args    = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'public'       => true,
					'show_in_rest' => false,
				),
			)
		);
		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertFalse(
			$ability->get_meta_item( 'show_in_rest' ),
			'An explicit `show_in_rest` value of false should win over `public` set to true.'
		);
	}

	/**
	 * Tests that `public` metadata defaults to false when not provided.
	 *
	 * @ticket 65568
	 */
	public function test_meta_public_defaults_to_false_when_unset() {
		$ability = new WP_Ability( self::$test_ability_name, self::$test_ability_properties );

		$this->assertArrayHasKey(
			'public',
			$ability->get_meta(),
			'`public` metadata should always be present in the stored meta.'
		);
		$this->assertFalse(
			$ability->get_meta_item( 'public' ),
			'`public` metadata should default to false when not provided.'
		);
		$this->assertFalse(
			$ability->get_meta_item( 'show_in_rest' ),
			'`show_in_rest` metadata should still default to false.'
		);
	}

	/**
	 * Tests that a null `public` value is treated as unset.
	 *
	 * @ticket 65568
	 */
	public function test_meta_public_null_is_treated_as_unset() {
		$args    = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'public' => null,
				),
			)
		);
		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertFalse(
			$ability->get_meta_item( 'public' ),
			'A null `public` value should use the default value of false.'
		);
		$this->assertFalse(
			$ability->get_meta_item( 'show_in_rest' ),
			'`show_in_rest` should use its default value when `public` is null.'
		);
	}

	/**
	 * Tests that invalid `public` value throws an exception.
	 *
	 * @ticket 65568
	 */
	public function test_meta_public_throws_exception_for_non_boolean() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'meta' => array(
					'public' => 5,
				),
			)
		);

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The ability meta should provide a valid `public` boolean.' );

		new WP_Ability( self::$test_ability_name, $args );
	}

	/**
	 * Data provider for testing the execution of the ability.
	 *
	 * @return array<string, array{0: array, 1: callable, 2: mixed, 3: mixed}> Data sets with different configurations.
	 */
	public static function data_execute_input() {
		return array(
			'null input'    => array(
				array(
					'type'        => array( 'null', 'integer' ),
					'description' => 'The null or integer to convert to integer.',
				),
				static function ( $input ): int {
					return null === $input ? 0 : (int) $input;
				},
				null,
				0,
			),
			'boolean input' => array(
				array(
					'type'        => 'boolean',
					'description' => 'The boolean to convert to integer.',
				),
				static function ( bool $input ): int {
					return $input ? 1 : 0;
				},
				true,
				1,
			),
			'integer input' => array(
				array(
					'type'        => 'integer',
					'description' => 'The integer to add 5 to.',
				),
				static function ( int $input ): int {
					return 5 + $input;
				},
				2,
				7,
			),
			'number input'  => array(
				array(
					'type'        => 'number',
					'description' => 'The floating number to round.',
				),
				static function ( float $input ): int {
					return (int) round( $input );
				},
				2.7,
				3,
			),
			'string input'  => array(
				array(
					'type'        => 'string',
					'description' => 'The string to measure the length of.',
				),
				static function ( string $input ): int {
					return strlen( $input );
				},
				'Hello world!',
				12,
			),
			'object input'  => array(
				array(
					'type'                 => 'object',
					'description'          => 'An object containing two numbers to add.',
					'properties'           => array(
						'a' => array(
							'type'        => 'integer',
							'description' => 'First number.',
							'required'    => true,
						),
						'b' => array(
							'type'        => 'integer',
							'description' => 'Second number.',
							'required'    => true,
						),
					),
					'additionalProperties' => false,
				),
				static function ( array $input ): int {
					return $input['a'] + $input['b'];
				},
				array(
					'a' => 2,
					'b' => 3,
				),
				5,
			),
			'array input'   => array(
				array(
					'type'        => 'array',
					'description' => 'An array containing two numbers to add.',
					'minItems'    => 2,
					'maxItems'    => 2,
					'items'       => array(
						'type' => 'integer',
					),
				),
				static function ( array $input ): int {
					return $input[0] + $input[1];
				},
				array( 2, 3 ),
				5,
			),
		);
	}

	/**
	 * Tests the execution of the ability.
	 *
	 * @ticket 64098
	 *
	 * @dataProvider data_execute_input
	 *
	 * @param array    $input_schema      The input schema for the ability.
	 * @param callable $execute_callback  The execute callback for the ability.
	 * @param mixed    $input             The input to pass to the execute method.
	 * @param mixed    $result            The expected result from the execute method.
	 */
	public function test_execute_input( $input_schema, $execute_callback, $input, $result ) {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => $input_schema,
				'execute_callback' => $execute_callback,
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertSame( $result, $ability->execute( $input ) );
	}

	/**
	 * Data provider for top-level `required` validation behavior.
	 *
	 * Each schema variant is paired with both a valid and an invalid input so the
	 * inert behavior of a top-level `required` boolean — and the meaningful
	 * behavior of a draft-04 `required` array on an object — are sealed.
	 *
	 * @return array<string, array{0: array, 1: mixed, 2: bool}> Data sets.
	 */
	public static function data_validate_input_top_level_required() {
		$required_true   = array(
			'type'     => 'string',
			'required' => true,
		);
		$required_false  = array(
			'type'     => 'string',
			'required' => false,
		);
		$required_unset  = array(
			'type' => 'string',
		);
		$object_required = array(
			'type'       => 'object',
			'properties' => array(
				'a' => array( 'type' => 'integer' ),
				'b' => array( 'type' => 'integer' ),
			),
			'required'   => array( 'a', 'b' ),
		);

		return array(
			// A top-level `required: true` is inert: only `type` is enforced.
			'required true: valid input'           => array( $required_true, 'hello', true ),
			'required true: invalid input'         => array( $required_true, 123, false ),

			// A top-level `required: false` is equally inert and does not permit null.
			'required false: valid input'          => array( $required_false, 'hello', true ),
			'required false: invalid input'        => array( $required_false, 123, false ),
			'required false: null still invalid'   => array( $required_false, null, false ),

			// Omitting `required` behaves identically to setting it.
			'required unset: valid input'          => array( $required_unset, 'hello', true ),
			'required unset: invalid input'        => array( $required_unset, 123, false ),

			// A draft-04 `required` array on an object type IS honored.
			'object required array: valid input'   => array(
				$object_required,
				array(
					'a' => 1,
					'b' => 2,
				),
				true,
			),
			'object required array: invalid input' => array( $object_required, array( 'a' => 1 ), false ),
		);
	}

	/**
	 * Tests how a top-level `required` keyword is handled during input validation.
	 *
	 * For a non-object root type, a top-level `required` flag is inert: validation
	 * gates solely on `type`, so the outcome is identical whether `required` is
	 * `true`, `false`, or omitted — and `required: false` notably does not make a
	 * `null` value acceptable. For an object root type, a draft-04 `required` array
	 * of property names is honored and enforces the presence of those properties.
	 *
	 * @ticket 64955
	 *
	 * @covers WP_Ability::validate_input
	 *
	 * @dataProvider data_validate_input_top_level_required
	 *
	 * @param array $input_schema The input schema under test.
	 * @param mixed $input        The input value to validate.
	 * @param bool  $is_valid     Whether the input is expected to pass validation.
	 */
	public function test_validate_input_top_level_required( $input_schema, $input, $is_valid ) {
		$ability = new WP_Ability(
			self::$test_ability_name,
			array_merge(
				self::$test_ability_properties,
				array( 'input_schema' => $input_schema )
			)
		);

		$result = $ability->validate_input( $input );

		if ( $is_valid ) {
			$this->assertTrue( $result, 'Expected the input to pass validation.' );
		} else {
			$this->assertWPError( $result, 'Expected the input to fail validation.' );
		}
	}

	/**
	 * A static method to be used as a callback in tests.
	 *
	 * @param string $input An input string.
	 * @return int The length of the input string.
	 */
	public static function my_static_execute_callback( string $input ): int {
		return strlen( $input );
	}

	/**
	 * An instance method to be used as a callback in tests.
	 *
	 * @param string $input An input string.
	 * @return int The length of the input string.
	 */
	public function my_instance_execute_callback( string $input ): int {
		return strlen( $input );
	}

	/**
	 * Data provider for testing different types of execute callbacks.
	 *
	 * @return array<string, array{0: callable}> Data sets with different execute callbacks.
	 */
	public static function data_execute_callback() {
		return array(
			'function name string'       => array(
				'strlen',
			),
			'closure'                    => array(
				static function ( string $input ): int {
					return strlen( $input );
				},
			),
			'static class method string' => array(
				'Tests_Abilities_API_WpAbility::my_static_execute_callback',
			),
			'static class method array'  => array(
				array( 'Tests_Abilities_API_WpAbility', 'my_static_execute_callback' ),
			),
			'object method'              => array(
				array(
					new class() {
						public function my_instance_execute_callback( string $input ): int {
							return strlen( $input );
						}
					},
					'my_instance_execute_callback',
				),
			),
		);
	}

	/**
	 * Tests the execution of the ability with different types of callbacks.
	 *
	 * @ticket 64098
	 *
	 * @dataProvider data_execute_callback
	 *
	 * @param callable $execute_callback The execute callback to test.
	 */
	public function test_execute_with_different_callbacks( $execute_callback ) {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'string',
					'description' => 'Test input string.',
				),
				'execute_callback' => $execute_callback,
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertSame( 6, $ability->execute( 'hello!' ) );
	}

	/**
	 * Tests the execution of the ability with no input.
	 *
	 * @ticket 64098
	 */
	public function test_execute_no_input() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function (): int {
					return 42;
				},
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertSame( 42, $ability->execute() );
	}

	/**
	 * Tests that an exception thrown by the execute callback is converted to a WP_Error
	 * instead of being propagated as an uncaught throwable.
	 *
	 * @ticket 65058
	 */
	public function test_execute_catches_callback_exception() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function (): int {
					throw new RuntimeException( 'boom' );
				},
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertWPError( $result, 'Ability::execute() should return WP_Error when the callback throws.' );
		$this->assertSame( 'ability_callback_exception', $result->get_error_code() );
		$this->assertStringContainsString( 'boom', $result->get_error_message() );
	}

	/**
	 * Tests that an exception thrown by the permission callback is converted to a WP_Error
	 * instead of being propagated as an uncaught throwable.
	 *
	 * @ticket 65058
	 */
	public function test_check_permissions_catches_callback_exception() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'permission_callback' => static function (): bool {
					throw new RuntimeException( 'permission exploded' );
				},
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->check_permissions();

		$this->assertWPError( $result, 'Ability::check_permissions() should return WP_Error when the callback throws.' );
		$this->assertSame( 'ability_callback_exception', $result->get_error_code() );
		$this->assertStringContainsString( 'permission exploded', $result->get_error_message() );
	}

	/**
	 * Tests that before_execute_ability action is fired with correct parameters.
	 *
	 * @ticket 64098
	 */
	public function test_before_execute_ability_action() {
		$action_ability_name = null;
		$action_input        = null;
		$action_ability      = null;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'integer',
					'description' => 'Test input parameter.',
				),
				'execute_callback' => static function ( int $input ): int {
					return $input * 2;
				},
			)
		);

		add_action(
			'wp_before_execute_ability',
			static function ( $ability_name, $input, $ability ) use ( &$action_ability_name, &$action_input, &$action_ability ) {
				$action_ability_name = $ability_name;
				$action_input        = $input;
				$action_ability      = $ability;
			},
			10,
			3
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 5 );

		$this->assertSame( self::$test_ability_name, $action_ability_name, 'Action should receive correct ability name' );
		$this->assertSame( 5, $action_input, 'Action should receive correct input' );
		$this->assertSame( $ability, $action_ability, 'Action should receive the ability instance' );
		$this->assertSame( 10, $result, 'Ability should execute correctly' );
	}

	/**
	 * Tests that before_execute_ability action is fired with null input when no input schema is defined.
	 *
	 * @ticket 64098
	 */
	public function test_before_execute_ability_action_no_input() {
		$action_ability_name = null;
		$action_input        = null;
		$action_ability      = null;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function (): int {
					return 42;
				},
			)
		);

		add_action(
			'wp_before_execute_ability',
			static function ( $ability_name, $input, $ability ) use ( &$action_ability_name, &$action_input, &$action_ability ) {
				$action_ability_name = $ability_name;
				$action_input        = $input;
				$action_ability      = $ability;
			},
			10,
			3
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertSame( self::$test_ability_name, $action_ability_name, 'Action should receive correct ability name' );
		$this->assertNull( $action_input, 'Action should receive null input when no input provided' );
		$this->assertSame( $ability, $action_ability, 'Action should receive the ability instance' );
		$this->assertSame( 42, $result, 'Ability should execute correctly' );
	}

	/**
	 * Tests that after_execute_ability action is fired with correct parameters.
	 *
	 * @ticket 64098
	 */
	public function test_after_execute_ability_action() {
		$action_ability_name = null;
		$action_input        = null;
		$action_result       = null;
		$action_ability      = null;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'integer',
					'description' => 'Test input parameter.',
				),
				'execute_callback' => static function ( int $input ): int {
					return $input * 3;
				},
			)
		);

		add_action(
			'wp_after_execute_ability',
			static function ( $ability_name, $input, $result, $ability ) use ( &$action_ability_name, &$action_input, &$action_result, &$action_ability ) {
				$action_ability_name = $ability_name;
				$action_input        = $input;
				$action_result       = $result;
				$action_ability      = $ability;
			},
			10,
			4
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 7 );

		$this->assertSame( self::$test_ability_name, $action_ability_name, 'Action should receive correct ability name' );
		$this->assertSame( 7, $action_input, 'Action should receive correct input' );
		$this->assertSame( 21, $action_result, 'Action should receive correct result' );
		$this->assertSame( $ability, $action_ability, 'Action should receive the ability instance' );
		$this->assertSame( 21, $result, 'Ability should execute correctly' );
	}

	/**
	 * Tests that after_execute_ability action is fired with null input when no input schema is defined.
	 *
	 * @ticket 64098
	 */
	public function test_after_execute_ability_action_no_input() {
		$action_ability_name = null;
		$action_input        = null;
		$action_result       = null;
		$action_ability      = null;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'output_schema'    => array(),
				'execute_callback' => static function (): string {
					return 'test-result';
				},
			)
		);

		add_action(
			'wp_after_execute_ability',
			static function ( $ability_name, $input, $result, $ability ) use ( &$action_ability_name, &$action_input, &$action_result, &$action_ability ) {
				$action_ability_name = $ability_name;
				$action_input        = $input;
				$action_result       = $result;
				$action_ability      = $ability;
			},
			10,
			4
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertSame( self::$test_ability_name, $action_ability_name, 'Action should receive correct ability name' );
		$this->assertNull( $action_input, 'Action should receive null input when no input provided' );
		$this->assertSame( 'test-result', $action_result, 'Action should receive correct result' );
		$this->assertSame( $ability, $action_ability, 'Action should receive the ability instance' );
		$this->assertSame( 'test-result', $result, 'Ability should execute correctly' );
	}

	/**
	 * Tests that neither action is fired when execution fails due to permission issues.
	 *
	 * @ticket 64098
	 */
	public function test_actions_not_fired_on_permission_failure() {
		$before_action_fired = false;
		$after_action_fired  = false;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'permission_callback' => static function (): bool {
					return false;
				},
			)
		);

		add_action(
			'wp_before_execute_ability',
			static function () use ( &$before_action_fired ) {
				$before_action_fired = true;
			}
		);

		add_action(
			'wp_after_execute_ability',
			static function () use ( &$after_action_fired ) {
				$after_action_fired = true;
			}
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertFalse( $before_action_fired, 'before_execute_ability action should not be fired on permission failure' );
		$this->assertFalse( $after_action_fired, 'after_execute_ability action should not be fired on permission failure' );
		$this->assertWPError( $result, 'Should return WP_Error on permission failure' );
	}

	/**
	 * Tests that after_execute_ability action is not fired when execution callback returns WP_Error.
	 *
	 * @ticket 64098
	 */
	public function test_after_action_not_fired_on_execution_error() {
		$before_action_fired = false;
		$after_action_fired  = false;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function () {
					return new WP_Error( 'test_error', 'Test execution error' );
				},
			)
		);

		add_action(
			'wp_before_execute_ability',
			static function () use ( &$before_action_fired ) {
				$before_action_fired = true;
			}
		);

		add_action(
			'wp_after_execute_ability',
			static function () use ( &$after_action_fired ) {
				$after_action_fired = true;
			}
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertTrue( $before_action_fired, 'before_execute_ability action should be fired even if execution fails' );
		$this->assertFalse( $after_action_fired, 'after_execute_ability action should not be fired when execution returns WP_Error' );
		$this->assertWPError( $result, 'Should return WP_Error from execution callback' );
	}

	/**
	 * Tests that after_execute_ability action is not fired when output validation fails.
	 *
	 * @ticket 64098
	 */
	public function test_after_action_not_fired_on_output_validation_error() {
		$before_action_fired = false;
		$after_action_fired  = false;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'output_schema'    => array(
					'type'        => 'string',
					'description' => 'Expected string output.',
				),
				'execute_callback' => static function (): int {
					return 42;
				},
			)
		);

		add_action(
			'wp_before_execute_ability',
			static function () use ( &$before_action_fired ) {
				$before_action_fired = true;
			}
		);

		add_action(
			'wp_after_execute_ability',
			static function () use ( &$after_action_fired ) {
				$after_action_fired = true;
			}
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertTrue( $before_action_fired, 'before_execute_ability action should be fired even if output validation fails' );
		$this->assertFalse( $after_action_fired, 'after_execute_ability action should not be fired when output validation fails' );
		$this->assertWPError( $result, 'Should return WP_Error for output validation failure' );
	}

	/**
	 * Tests that the wp_ability_normalize_input filter can transform input and receives the
	 * expected ability name and instance (verified via args-as-guards on the transformation).
	 *
	 * @ticket 64989
	 */
	public function test_normalize_input_filter_can_transform_input() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'string',
					'description' => 'Test input string.',
				),
				'output_schema'    => array(
					'type'        => 'integer',
					'description' => 'Result integer.',
				),
				'execute_callback' => static function ( string $input ): int {
					return strlen( $input );
				},
			)
		);

		$callback = static function ( $input, $ability_name, $ability ) {
			if ( self::$test_ability_name !== $ability_name || ! $ability instanceof WP_Ability ) {
				return $input;
			}
			return $input . '-transformed';
		};

		add_filter( 'wp_ability_normalize_input', $callback, 10, 3 );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 'hello' );

		remove_filter( 'wp_ability_normalize_input', $callback, 10 );

		$this->assertSame( strlen( 'hello-transformed' ), $result, 'Result should reflect the transformed input flowing through the execute callback.' );
	}

	/**
	 * Tests that returning a WP_Error from wp_ability_normalize_input halts execution.
	 *
	 * @ticket 64989
	 */
	public function test_normalize_input_filter_wp_error_halts_execution() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'string',
					'description' => 'Test input string.',
				),
				'execute_callback' => static function ( string $input ) {
					return strlen( $input );
				},
			)
		);

		$filter = static function () {
			return new WP_Error( 'normalize_halt', 'Halted from filter.' );
		};

		add_filter( 'wp_ability_normalize_input', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 'hello' );

		remove_filter( 'wp_ability_normalize_input', $filter );

		$this->assertWPError( $result, 'Filter returning WP_Error should propagate as the execute() result.' );
		$this->assertSame( 'normalize_halt', $result->get_error_code(), 'WP_Error code should be preserved.' );
	}

	/**
	 * Tests that the wp_ability_permission_result filter can grant permission that the
	 * callback denied, with the filter's args verified via args-as-guards.
	 *
	 * @ticket 64989
	 */
	public function test_permission_result_filter_can_grant_permission() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'        => array(
					'type'        => 'integer',
					'description' => 'Test input integer.',
				),
				'output_schema'       => array(
					'type'        => 'integer',
					'description' => 'Result integer.',
				),
				'execute_callback'    => static function ( int $input ): int {
					return $input;
				},
				'permission_callback' => static function (): bool {
					return false;
				},
			)
		);

		$filter = static function ( $permission, $ability_name, $input, $ability ) {
			if ( false !== $permission ) {
				return $permission;
			}
			if ( self::$test_ability_name !== $ability_name || 7 !== $input || ! $ability instanceof WP_Ability ) {
				return $permission;
			}
			return true;
		};

		add_filter( 'wp_ability_permission_result', $filter, 10, 4 );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 7 );

		remove_filter( 'wp_ability_permission_result', $filter, 10 );

		$this->assertSame( 7, $result, 'Filter should override the permission denial; reaching the execute callback proves all args matched expectations.' );
	}

	/**
	 * Tests that the wp_ability_permission_result filter can deny permission granted by the callback.
	 *
	 * @ticket 64989
	 */
	public function test_permission_result_filter_can_deny_permission() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback'    => static function (): int {
					return 1;
				},
				'permission_callback' => static function (): bool {
					return true;
				},
			)
		);

		$filter = static function () {
			return false;
		};

		add_filter( 'wp_ability_permission_result', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		remove_filter( 'wp_ability_permission_result', $filter );

		$this->assertWPError( $result, 'Denied permission should produce a WP_Error.' );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	/**
	 * Tests that the wp_ability_permission_result filter can convert a WP_Error denial from the
	 * callback into a grant, proving the filter receives the WP_Error verbatim.
	 *
	 * @ticket 64989
	 */
	public function test_permission_result_filter_can_convert_wp_error_to_grant() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback'    => static function (): int {
					return 1;
				},
				'permission_callback' => static function (): WP_Error {
					return new WP_Error( 'callback_denied', 'Denied by callback.' );
				},
			)
		);

		$filter = static function ( $permission ) {
			if ( ! is_wp_error( $permission ) || 'callback_denied' !== $permission->get_error_code() ) {
				return $permission;
			}
			return true;
		};

		add_filter( 'wp_ability_permission_result', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		remove_filter( 'wp_ability_permission_result', $filter );

		$this->assertSame( 1, $result, 'Filter received the WP_Error denial and converted it to a grant; execute callback returned its value.' );
	}

	/**
	 * Tests that the wp_ability_permission_result filter fires when check_permissions() is
	 * called directly (not via execute()).
	 *
	 * @ticket 64989
	 */
	public function test_permission_result_filter_fires_on_direct_check_permissions_call() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'permission_callback' => static function (): bool {
					return true;
				},
			)
		);

		$filter = static function () {
			return false;
		};

		add_filter( 'wp_ability_permission_result', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->check_permissions();

		remove_filter( 'wp_ability_permission_result', $filter );

		$this->assertFalse( $result, 'check_permissions() should return the filtered value when called directly.' );
	}

	/**
	 * Tests that a non-bool, non-WP_Error return from the wp_ability_permission_result filter is
	 * coerced to false so check_permissions() honors its documented bool|WP_Error return type.
	 *
	 * @ticket 64989
	 */
	public function test_permission_result_filter_invalid_value_coerced_to_false() {
		$filter = static function () {
			return 'not-a-bool';
		};

		add_filter( 'wp_ability_permission_result', $filter );

		$ability = new WP_Ability( self::$test_ability_name, self::$test_ability_properties );
		$result  = $ability->check_permissions();

		remove_filter( 'wp_ability_permission_result', $filter );

		$this->assertFalse( $result, 'Non-bool, non-WP_Error filter return is coerced to false.' );
	}

	/**
	 * Tests that returning a custom value from wp_pre_execute_ability short-circuits the
	 * pipeline. The pipeline is configured to fail (permission denial) so a real run would
	 * surface a WP_Error; receiving the short-circuit value proves the bypass. Filter args
	 * are verified via args-as-guards on the short-circuit value.
	 *
	 * @ticket 64989
	 */
	public function test_pre_execute_ability_filter_short_circuits_pipeline() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'        => array(
					'type'        => 'integer',
					'description' => 'Test input integer.',
				),
				'execute_callback'    => static function (): int {
					return 1;
				},
				'permission_callback' => static function (): bool {
					return false;
				},
			)
		);

		$filter = static function ( $pre, $ability_name, $input, $ability ) {
			if ( self::$test_ability_name !== $ability_name || 99 !== $input || ! $ability instanceof WP_Ability ) {
				return $pre;
			}
			return 'short-circuited';
		};

		add_filter( 'wp_pre_execute_ability', $filter, 10, 4 );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 99 );

		remove_filter( 'wp_pre_execute_ability', $filter, 10 );

		$this->assertSame( 'short-circuited', $result, 'Short-circuit value bypasses the pipeline; matching args allowed the filter to set it.' );
	}

	/**
	 * Tests that returning the default value from wp_pre_execute_ability lets the pipeline run.
	 *
	 * @ticket 64989
	 */
	public function test_pre_execute_ability_filter_default_value_runs_pipeline() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function (): int {
					return 5;
				},
			)
		);

		$filter = static function ( $pre ) {
			return $pre;
		};

		add_filter( 'wp_pre_execute_ability', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		remove_filter( 'wp_pre_execute_ability', $filter );

		$this->assertSame( 5, $result, 'Pipeline should run and return the execute_callback value when filter returns the default value.' );
	}

	/**
	 * Tests that returning null explicitly from wp_pre_execute_ability short-circuits with null.
	 *
	 * @ticket 64989
	 */
	public function test_pre_execute_ability_filter_null_short_circuits() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback'    => static function (): int {
					return 1;
				},
				'permission_callback' => static function (): bool {
					return false;
				},
			)
		);

		$filter = static function () {
			return null;
		};

		add_filter( 'wp_pre_execute_ability', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		remove_filter( 'wp_pre_execute_ability', $filter );

		$this->assertNull( $result, 'Null from filter should be returned as-is and bypass the pipeline.' );
	}

	/**
	 * Tests that returning a freshly constructed object from wp_pre_execute_ability is treated as a
	 * short-circuit value, not confused with the WP_Filter_Sentinel default. This proves the
	 * sentinel disambiguates arbitrary object returns.
	 *
	 * @ticket 64989
	 */
	public function test_pre_execute_ability_filter_object_short_circuits() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback'    => static function (): int {
					return 1;
				},
				'permission_callback' => static function (): bool {
					return false;
				},
			)
		);

		$envelope = (object) array( 'status' => 'approval_pending' );
		$filter   = static function () use ( $envelope ) {
			return $envelope;
		};

		add_filter( 'wp_pre_execute_ability', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		remove_filter( 'wp_pre_execute_ability', $filter );

		$this->assertSame( $envelope, $result, 'Object from filter is returned as-is; WP_Filter_Sentinel keeps it distinct from the default.' );
	}

	/**
	 * Tests that returning a WP_Error from wp_pre_execute_ability short-circuits with the error.
	 *
	 * @ticket 64989
	 */
	public function test_pre_execute_ability_filter_wp_error_short_circuits() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function (): int {
					return 1;
				},
			)
		);

		$filter = static function () {
			return new WP_Error( 'pre_short_circuit', 'Cached error.' );
		};

		add_filter( 'wp_pre_execute_ability', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		remove_filter( 'wp_pre_execute_ability', $filter );

		$this->assertWPError( $result, 'WP_Error from filter should be returned as-is.' );
		$this->assertSame( 'pre_short_circuit', $result->get_error_code() );
	}

	/**
	 * Tests that the wp_ability_execute_result filter can transform the result, with all
	 * filter args verified via args-as-guards.
	 *
	 * @ticket 64989
	 */
	public function test_execute_result_filter_can_transform_result() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'integer',
					'description' => 'Test input integer.',
				),
				'execute_callback' => static function ( int $input ): int {
					return $input * 2;
				},
			)
		);

		$filter = static function ( $result, $ability_name, $input, $ability ) {
			if ( 10 !== $result ) {
				return $result;
			}
			if ( self::$test_ability_name !== $ability_name || 5 !== $input || ! $ability instanceof WP_Ability ) {
				return $result;
			}
			return 99;
		};

		add_filter( 'wp_ability_execute_result', $filter, 10, 4 );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 5 );

		remove_filter( 'wp_ability_execute_result', $filter, 10 );

		$this->assertSame( 99, $result, 'Filter received expected args and transformed the result.' );
	}

	/**
	 * Tests that the wp_ability_execute_result filter can repair an invalid execute result so
	 * output validation passes — also proves the filter runs before output validation.
	 *
	 * @ticket 64989
	 */
	public function test_execute_result_filter_can_fix_invalid_output() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function (): string {
					return 'not-a-number';
				},
			)
		);

		$filter = static function () {
			return 42;
		};

		add_filter( 'wp_ability_execute_result', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		remove_filter( 'wp_ability_execute_result', $filter );

		$this->assertSame( 42, $result, 'Filter should repair invalid output before validation runs.' );
	}

	/**
	 * Tests that the wp_ability_execute_result filter runs before the wp_after_execute_ability action.
	 *
	 * @ticket 64989
	 */
	public function test_execute_result_filter_runs_before_after_execute_action() {
		$order = array();

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function (): int {
					return 1;
				},
			)
		);

		$filter = static function ( $result ) use ( &$order ) {
			$order[] = 'filter';
			return $result;
		};

		$action = static function () use ( &$order ) {
			$order[] = 'action';
		};

		add_filter( 'wp_ability_execute_result', $filter );
		add_action( 'wp_after_execute_ability', $action );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$ability->execute();

		remove_filter( 'wp_ability_execute_result', $filter );
		remove_action( 'wp_after_execute_ability', $action );

		$this->assertSame( array( 'filter', 'action' ), $order, 'execute_result filter must run before wp_after_execute_ability action.' );
	}

	/**
	 * Tests that the wp_ability_execute_result filter receives a WP_Error from the execute
	 * callback and can pass it through (verified via args-as-guards on the WP_Error code).
	 *
	 * @ticket 64989
	 */
	public function test_execute_result_filter_receives_wp_error_from_do_execute() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback' => static function () {
					return new WP_Error( 'execute_failed', 'Something went wrong.' );
				},
			)
		);

		$filter = static function ( $result ) {
			if ( ! is_wp_error( $result ) || 'execute_failed' !== $result->get_error_code() ) {
				return new WP_Error( 'unexpected_input' );
			}
			return $result;
		};

		add_filter( 'wp_ability_execute_result', $filter );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		remove_filter( 'wp_ability_execute_result', $filter );

		$this->assertWPError( $result );
		$this->assertSame( 'execute_failed', $result->get_error_code(), 'Filter saw the expected WP_Error and passed it through.' );
	}

	/**
	 * Tests wp_ability_validate_input filter receives all parameters.
	 *
	 * @ticket 64311
	 */
	public function test_validate_input_filter_receives_all_parameters() {
		$captured = array();

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'string',
					'description' => 'Test input string.',
				),
				'execute_callback' => static function ( string $input ): int {
					return strlen( $input );
				},
			)
		);

		add_filter(
			'wp_ability_validate_input',
			static function ( $is_valid, $input, $ability_name ) use ( &$captured ) {
				$captured = array( $is_valid, $input, $ability_name );
				return $is_valid;
			},
			10,
			3
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$ability->execute( 'hello' );

		$this->assertTrue( $captured[0] );
		$this->assertSame( 'hello', $captured[1] );
		$this->assertSame( self::$test_ability_name, $captured[2] );
	}

	/**
	 * Tests wp_ability_validate_input filter can override validation failure.
	 *
	 * @ticket 64311
	 */
	public function test_validate_input_filter_overrides_validation_failure() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'integer',
					'description' => 'Test input integer.',
				),
				'output_schema'    => array(
					'type'        => 'integer',
					'description' => 'Result integer.',
				),
				'execute_callback' => static function () {
					return 99;
				},
			)
		);

		add_filter(
			'wp_ability_validate_input',
			static function ( $is_valid ) {
				return true;
			},
			10,
			1
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 'invalid' );

		$this->assertSame( 99, $result );
	}

	/**
	 * Tests wp_ability_validate_input filter receives WP_Error on validation failure.
	 *
	 * @ticket 64311
	 */
	public function test_validate_input_filter_receives_error_on_invalid_input() {
		$error_code = null;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'integer',
					'description' => 'Test input integer.',
				),
				'execute_callback' => static function ( int $input ): int {
					return $input * 2;
				},
			)
		);

		add_filter(
			'wp_ability_validate_input',
			static function ( $is_valid ) use ( &$error_code ) {
				if ( is_wp_error( $is_valid ) ) {
					$error_code = $is_valid->get_error_code();
				}
				return $is_valid;
			},
			10,
			1
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$ability->execute( 'invalid' );

		$this->assertSame( 'ability_invalid_input', $error_code );
	}

	/**
	 * Tests wp_ability_validate_input filter can replace error with custom error.
	 *
	 * @ticket 64311
	 */
	public function test_validate_input_filter_replaces_error_with_custom() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'integer',
					'description' => 'Test input integer.',
				),
				'execute_callback' => static function ( int $input ): int {
					return $input * 2;
				},
			)
		);

		add_filter(
			'wp_ability_validate_input',
			static function () {
				return new WP_Error( 'custom_error', 'Custom message.' );
			},
			10,
			1
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 'invalid' );

		$this->assertWPError( $result );
		$this->assertSame( 'custom_error', $result->get_error_code() );
	}

	/**
	 * Tests wp_ability_validate_output filter receives all parameters.
	 *
	 * @ticket 64311
	 */
	public function test_validate_output_filter_receives_all_parameters() {
		$captured = array();

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'output_schema'    => array(
					'type'        => 'integer',
					'description' => 'The result integer.',
				),
				'execute_callback' => static function (): int {
					return 42;
				},
			)
		);

		add_filter(
			'wp_ability_validate_output',
			static function ( $is_valid, $output, $ability_name ) use ( &$captured ) {
				$captured = array( $is_valid, $output, $ability_name );
				return $is_valid;
			},
			10,
			3
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$ability->execute();

		$this->assertTrue( $captured[0] );
		$this->assertSame( 42, $captured[1] );
		$this->assertSame( self::$test_ability_name, $captured[2] );
	}

	/**
	 * Tests wp_ability_validate_output filter can override validation failure.
	 *
	 * @ticket 64311
	 */
	public function test_validate_output_filter_overrides_validation_failure() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'output_schema'    => array(
					'type'        => 'string',
					'description' => 'The result string.',
				),
				'execute_callback' => static function (): int {
					return 42;
				},
			)
		);

		add_filter(
			'wp_ability_validate_output',
			static function () {
				return true;
			},
			10,
			1
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertSame( 42, $result );
	}

	/**
	 * Tests wp_ability_validate_output filter receives execution context on validation failure.
	 *
	 * @ticket 64311
	 */
	public function test_validate_output_filter_receives_error_on_invalid_output() {
		$received_error   = null;
		$received_message = null;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'output_schema'    => array(
					'type'        => 'string',
					'description' => 'The result string.',
				),
				'execute_callback' => static function (): int {
					return 42;
				},
			)
		);

		add_filter(
			'wp_ability_validate_output',
			static function ( $is_valid ) use ( &$received_error, &$received_message ) {
				$received_error   = $is_valid;
				$received_message = $is_valid->get_error_message();
				return $is_valid;
			},
			10,
			1
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertWPError( $received_error );
		$this->assertSame( 'ability_output_schema_mismatch', $received_error->get_error_code() );
		$this->assertSame( 'Ability "test/calculator" returned a result that failed validation. Reason: output is not of type string.', $received_message );
		$this->assertSame( $received_error, $result );
	}

	/**
	 * Custom output errors are returned unchanged.
	 *
	 * @ticket 64311
	 */
	public function test_validate_output_filter_replaces_error_with_custom() {
		$original = new WP_Error( 'custom_output_error', 'Rejected.', array( 'status' => 422 ) );
		add_filter(
			'wp_ability_validate_output',
			static function () use ( $original ) {
				return $original;
			}
		);

		$args                          = self::$test_ability_properties;
		$args['output_schema']['type'] = 'string';
		$ability                       = new WP_Ability( self::$test_ability_name, $args );
		$result                        = $ability->execute();

		$this->assertSame( $original, $result );
	}

	/**
	 * Tests that wp_ability_invoked action fires with correct parameters and raw input before normalization.
	 *
	 * @ticket 65248
	 */
	public function test_ability_invoked_action_fires_with_correct_params() {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'        => 'integer',
					'description' => 'Test input parameter.',
					'default'     => 42,
				),
				'execute_callback' => static function ( int $input ): int {
					return $input;
				},
			)
		);

		$action = new MockAction();
		add_action( 'wp_ability_invoked', array( $action, 'action' ), 10, 3 );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$ability->execute();

		$action_args = $action->get_args();
		$this->assertSame( self::$test_ability_name, $action_args[0][0], 'Action should receive correct ability name.' );
		$this->assertNull( $action_args[0][1], 'Action should receive raw null input, not the schema default.' );
		$this->assertSame( $ability, $action_args[0][2], 'Action should receive the ability instance.' );
	}

	/**
	 * Tests that wp_ability_invoked action fires when execution is short-circuited.
	 *
	 * @ticket 65248
	 */
	public function test_ability_invoked_action_fires_on_pre_execute_short_circuit() {
		$action = new MockAction();
		add_action( 'wp_ability_invoked', array( $action, 'action' ) );

		add_filter(
			'wp_pre_execute_ability',
			static function () {
				return 'short-circuited';
			}
		);

		$ability = new WP_Ability( self::$test_ability_name, self::$test_ability_properties );
		$ability->execute();

		$this->assertSame( 1, $action->get_call_count(), 'wp_ability_invoked should fire before a pre-execute short-circuit.' );
	}

	/**
	 * Tests that wp_ability_invoked action fires on permission failure.
	 *
	 * @ticket 65248
	 */
	public function test_ability_invoked_action_fires_on_permission_failure() {
		$action = new MockAction();
		add_action( 'wp_ability_invoked', array( $action, 'action' ) );

		$ability = new WP_Ability(
			self::$test_ability_name,
			array_merge(
				self::$test_ability_properties,
				array(
					'permission_callback' => static function (): bool {
						return false;
					},
				)
			)
		);
		$ability->execute();

		$this->assertSame( 1, $action->get_call_count(), 'wp_ability_invoked should fire before permission failure.' );
	}

	/**
	 * Tests that wp_ability_invoked action fires on input validation failure.
	 *
	 * @ticket 65248
	 */
	public function test_ability_invoked_action_fires_on_validation_failure() {
		$action = new MockAction();
		add_action( 'wp_ability_invoked', array( $action, 'action' ) );

		$ability = new WP_Ability(
			self::$test_ability_name,
			array_merge(
				self::$test_ability_properties,
				array(
					'input_schema'     => array(
						'type'        => 'integer',
						'description' => 'Int input.',
					),
					'execute_callback' => static function ( int $input ): int {
						return $input;
					},
				)
			)
		);
		$ability->execute( 'not_an_integer' );

		$this->assertSame( 1, $action->get_call_count(), 'wp_ability_invoked should fire before input validation failure.' );
	}

	/**
	 * Tests that a `validate_callback` in an input schema is ignored.
	 *
	 * The REST API invokes a `validate_callback` per request argument, so it is a
	 * reasonable thing to expect here too — but abilities do not reuse that
	 * request-layer machinery, and a server-only PHP callback could not be honored
	 * by the clients that consume the schema anyway. Custom validation belongs in
	 * the `wp_ability_validate_input` filter.
	 *
	 * @ticket 64098
	 */
	public function test_validate_input_ignores_schema_validate_callback() {
		$callback_invoked = false;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema' => array(
					'type'              => 'string',
					'validate_callback' => static function () use ( &$callback_invoked ) {
						$callback_invoked = true;
						return new WP_Error( 'should_not_run', 'Schema validate_callback must not be invoked.' );
					},
				),
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		// 'hello' satisfies the JSON Schema (type string); the validate_callback would
		// reject every value if it were ever invoked.
		$result = $ability->validate_input( 'hello' );

		$this->assertTrue( $result, 'Input should pass on JSON Schema alone.' );
		$this->assertFalse( $callback_invoked, 'Schema validate_callback must not run during input validation.' );
	}

	/**
	 * Tests that a `validate_callback` in an output schema is ignored.
	 *
	 * Output is validated the same way as input, so the same reasoning applies: the
	 * schema callback never runs. Custom output validation belongs in the
	 * `wp_ability_validate_output` filter.
	 *
	 * @ticket 64098
	 */
	public function test_validate_output_ignores_schema_validate_callback() {
		$callback_invoked = false;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'output_schema'    => array(
					'type'              => 'string',
					'validate_callback' => static function () use ( &$callback_invoked ) {
						$callback_invoked = true;
						return new WP_Error( 'should_not_run', 'Schema validate_callback must not be invoked.' );
					},
				),
				'execute_callback' => static function (): string {
					return 'result';
				},
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		// The execute callback returns a valid string; the output validate_callback would
		// reject it if it ran, so a returned result proves the callback was ignored.
		$result = $ability->execute();

		$this->assertSame( 'result', $result, 'Output should pass on JSON Schema alone, so execute() returns the result.' );
		$this->assertFalse( $callback_invoked, 'Schema validate_callback must not run during output validation.' );
	}

	/**
	 * Tests that schema coercion ignores a custom `sanitize_callback`.
	 *
	 * Schema-based coercion does not invoke REST argument callbacks embedded in
	 * the schema. Only supported JSON Schema keywords affect coercion.
	 *
	 * @ticket 64098
	 */
	public function test_execute_ignores_schema_sanitize_callback() {
		$callback_invoked = false;

		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'              => 'string',
					'sanitize_callback' => static function ( $value ) use ( &$callback_invoked ) {
						$callback_invoked = true;
						return 'sanitized';
					},
				),
				'output_schema'    => array(
					'type' => 'string',
				),
				'execute_callback' => static function ( $input ): string {
					return $input;
				},
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		// The execute callback echoes its input, so an unmodified return value proves
		// the custom sanitize_callback never ran.
		$result = $ability->execute( 'raw value' );

		$this->assertSame( 'raw value', $result, 'String input should remain unchanged by schema coercion.' );
		$this->assertFalse( $callback_invoked, 'Schema sanitize_callback must not run.' );
	}

	/**
	 * Data provider for input coerced to the ability input schema through the ability class.
	 *
	 * Covers fields nested inside an object as well as a top-level scalar or array input.
	 *
	 * @return array<string, array{0: array, 1: mixed, 2: mixed}> Schema, raw input, and the
	 *                                                            expected coerced value.
	 */
	public static function data_input_is_coerced(): array {
		$object_schema = array(
			'type'       => 'object',
			'properties' => array(
				'count' => array( 'type' => 'integer' ),
				'flag'  => array( 'type' => 'boolean' ),
				'tags'  => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
		);

		$tags_object_schema = array(
			'type'       => 'object',
			'properties' => array(
				'tags' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
		);

		// Two-mode schema mirroring real read abilities: select by id, or return a collection.
		$one_of_schema = array(
			'type'  => 'object',
			'oneOf' => array(
				array(
					'title'                => 'by_id',
					'type'                 => 'object',
					'properties'           => array(
						'id' => array( 'type' => 'integer' ),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				array(
					'title'                => 'collection',
					'type'                 => 'object',
					'properties'           => array(
						'per_page' => array( 'type' => 'integer' ),
						'fields'   => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
					'required'             => array( 'per_page' ),
					'additionalProperties' => false,
				),
			),
		);

		// Object nested two levels deep, to confirm coercion walks `properties` recursively.
		$deep_schema = array(
			'type'       => 'object',
			'properties' => array(
				'a' => array(
					'type'       => 'object',
					'properties' => array(
						'b' => array(
							'type'       => 'object',
							'properties' => array(
								'id'    => array( 'type' => 'integer' ),
								'is_ok' => array( 'type' => 'boolean' ),
								'parts' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
			),
		);

		$list   = array(
			'type'  => 'array',
			'items' => array( 'type' => 'integer' ),
		);
		$object = array(
			'type'       => 'object',
			'properties' => array( 'ids' => $list ),
		);
		return array(
			// Fields nested inside an object.
			'object boolean false'           => array(
				$object_schema,
				array( 'flag' => 'false' ),
				array( 'flag' => false ),
			),
			'object all fields at once'      => array(
				$object_schema,
				array(
					'count' => '10',
					'flag'  => 'true',
					'tags'  => 'a,b',
				),
				array(
					'count' => 10,
					'flag'  => true,
					'tags'  => array( 'a', 'b' ),
				),
			),
			'object bracket array preserved' => array(
				$tags_object_schema,
				array( 'tags' => array( 'a', 'b' ) ),
				array( 'tags' => array( 'a', 'b' ) ),
			),
			'oneOf id mode'                  => array(
				$one_of_schema,
				array( 'id' => '5' ),
				array( 'id' => 5 ),
			),
			'oneOf collection mode'          => array(
				$one_of_schema,
				array(
					'per_page' => '2',
					'fields'   => 'id,name',
				),
				array(
					'per_page' => 2,
					'fields'   => array( 'id', 'name' ),
				),
			),
			'deeply nested object'           => array(
				$deep_schema,
				array(
					'a' => array(
						'b' => array(
							'id'    => '22',
							'is_ok' => 'true',
							'parts' => 'x,y',
						),
					),
				),
				array(
					'a' => array(
						'b' => array(
							'id'    => 22,
							'is_ok' => true,
							'parts' => array( 'x', 'y' ),
						),
					),
				),
			),

			// Top-level (non-object) input.
			'top-level integer'              => array( array( 'type' => 'integer' ), '10', 10 ),
			'top-level number'               => array( array( 'type' => 'number' ), '3.5', 3.5 ),
			'top-level boolean true'         => array( array( 'type' => 'boolean' ), 'true', true ),
			'top-level boolean false'        => array( array( 'type' => 'boolean' ), 'false', false ),
			'top-level string unchanged'     => array( array( 'type' => 'string' ), 'hello', 'hello' ),
			// A numeric string against a `string` schema must stay a string, not become an integer.
			'numeric string stays string'    => array( array( 'type' => 'string' ), '10', '10' ),
			'text-field format'              => array(
				array(
					'type'   => 'string',
					'format' => 'text-field',
				),
				"  <strong>Hello</strong>\nworld  ",
				'Hello world',
			),
			'textarea-field format'          => array(
				array(
					'type'   => 'string',
					'format' => 'textarea-field',
				),
				"  <strong>Hello</strong>\nworld  ",
				"Hello\nworld",
			),
			'uri format'                     => array(
				array(
					'type'   => 'string',
					'format' => 'uri',
				),
				'https://example.org/hello world',
				'https://example.org/hello%20world',
			),
			'top-level array of integers'    => array(
				array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'1,2,3',
				array( 1, 2, 3 ),
			),
			'integer number'                 => array( array( 'type' => 'number' ), 10, 10.0 ),
			'stdClass object input'          => array( $object, (object) array( 'ids' => '1,2' ), array( 'ids' => array( 1, 2 ) ) ),
			'default'                        => array(
				array(
					'type'    => 'integer',
					'default' => '10',
				),
				null,
				10,
			),
			'null'                           => array( array( 'type' => array( 'integer', 'null' ) ), null, null ),
			'no schema'                      => array( array(), null, null ),
			'whitespace array'               => array( $list, "1 \t2", array( 1, 2 ) ),
		);
	}

	/**
	 * Tests that `prepare_input()` sanitizes input to the ability input schema.
	 *
	 * @ticket 65594
	 *
	 * @dataProvider data_input_is_coerced
	 *
	 * @param array $schema   Ability input schema.
	 * @param mixed $input    Raw ability input.
	 * @param mixed $expected Expected input value after preparation.
	 */
	public function test_prepare_input( array $schema, $input, $expected ): void {
		$args                 = self::$test_ability_properties;
		$args['input_schema'] = $schema;
		$ability              = new WP_Ability( self::$test_ability_name, $args );

		$this->assertSame( $expected, $ability->prepare_input( $input ) );
	}

	/**
	 * Provides representative inputs for execution lifecycle integration.
	 *
	 * @return array
	 */
	public static function data_input_coercion(): array {
		return array_intersect_key(
			self::data_input_is_coerced(),
			array_flip( array( 'integer number', 'stdClass object input', 'default', 'text-field format', 'top-level string unchanged' ) )
		);
	}

	/**
	 * Tests that normalize_input() turns missing input into an empty array for object and array schemas.
	 *
	 * @ticket 67010
	 * @dataProvider data_normalize_input_without_input
	 *
	 * @param array $schema   Input schema.
	 * @param mixed $expected Expected normalized input.
	 */
	public function test_normalize_input_without_input( array $schema, $expected ): void {
		$args                 = self::$test_ability_properties;
		$args['input_schema'] = $schema;
		$ability              = new WP_Ability( self::$test_ability_name, $args );

		$this->assertSame( $expected, $ability->normalize_input( null ) );
	}

	/**
	 * Data provider for test_normalize_input_without_input().
	 *
	 * @return array<string, array{0: array, 1: mixed}>
	 */
	public function data_normalize_input_without_input(): array {
		return array(
			'object'           => array( array( 'type' => 'object' ), array() ),
			'array'            => array( array( 'type' => 'array' ), array() ),
			'object or string' => array( array( 'type' => array( 'object', 'string' ) ), array() ),
			'nullable object'  => array( array( 'type' => array( 'object', 'null' ) ), null ),
			'default'          => array(
				array(
					'type'    => 'object',
					'default' => array( 'limit' => 5 ),
				),
				array( 'limit' => 5 ),
			),
			'null default'     => array(
				array(
					'type'    => 'object',
					'default' => null,
				),
				null,
			),
			'scalar'           => array( array( 'type' => 'string' ), null ),
			'no type'          => array( array( 'description' => 'Any input.' ), null ),
			'empty schema'     => array( array(), null ),
		);
	}

	/**
	 * Tests coercion after validation and consistent input throughout execution.
	 *
	 * @ticket 66383
	 * @dataProvider data_input_coercion
	 *
	 * @param array $schema   Input schema.
	 * @param mixed $input    Original input.
	 * @param mixed $expected Expected callback input.
	 */
	public function test_execute_coerces_validated_input( array $schema, $input, $expected ): void {
		$seen                        = array( 'validation' => array() );
		$args                        = self::$test_ability_properties;
		$args['input_schema']        = $schema;
		$args['permission_callback'] = static function ( $value = null ) use ( &$seen ) {
			$seen['permission'] = $value;
			return true;
		};
		$args['execute_callback']    = static function ( $value = null ) use ( &$seen ) {
			$seen['execute'] = $value;
			return 0;
		};
		$ability                     = new WP_Ability( self::$test_ability_name, $args );

		$normalized = $ability->normalize_input( $input );

		add_action(
			'wp_ability_invoked',
			static function ( $name, $value ) use ( &$seen ) {
				$seen['invoked'] = $value;
			},
			10,
			2
		);
		add_filter(
			'wp_ability_validate_input',
			static function ( $valid, $value ) use ( &$seen ) {
				$seen['validation'][] = $value;
				return $valid;
			},
			10,
			2
		);
		add_action(
			'wp_before_execute_ability',
			static function ( $name, $value ) use ( &$seen ) {
				$seen['before'] = $value;
			},
			10,
			2
		);

		$this->assertSame( 0, $ability->execute( $input ) );
		$this->assertSame( $input, $seen['invoked'] );
		$expected_validation = array( $normalized );
		if ( $expected !== $normalized ) {
			$expected_validation[] = $expected;
		}
		$this->assertSame( $expected_validation, $seen['validation'], 'Validate normalized input, then sanitized input only when it changes.' );
		$this->assertSame( $expected, $seen['permission'] );
		$this->assertSame( $expected, $seen['before'] );
		$this->assertSame( $expected, $seen['execute'] );
	}

	/**
	 * Provides input that sanitization rejects or makes invalid.
	 *
	 * @return array
	 */
	public static function data_input_sanitization_errors(): array {
		$unique = array(
			'type'        => 'array',
			'items'       => array( 'type' => 'integer' ),
			'uniqueItems' => true,
		);
		$object = array(
			'type'       => 'object',
			'properties' => array(
				'flag' => array( 'type' => 'boolean' ),
				'ids'  => $unique,
			),
		);
		$input  = array(
			'flag' => 'false',
			'ids'  => '1,01',
		);

		$text = array(
			'type'       => 'object',
			'properties' => array(
				'title' => array(
					'type'      => 'string',
					'format'    => 'text-field',
					'minLength' => 1,
				),
			),
		);

		return array(
			'top-level array'                => array( $unique, array( '1', '01' ), 'input has duplicate items.' ),
			'nested object'                  => array( $object, $input, 'input[ids] has duplicate items.' ),
			'object in list'                 => array(
				array(
					'type'  => 'array',
					'items' => $object,
				),
				array( $input ),
				'input[0][ids] has duplicate items.',
			),
			'whitespace below minLength'     => array( $text, array( 'title' => '   ' ), 'input[title] must be at least 1 character long.' ),
			'markup below minLength'         => array( $text, array( 'title' => '<b></b>' ), 'input[title] must be at least 1 character long.' ),
			// An out-of-range numeric string is cast to `PHP_INT_MAX`, which is not a multiple of 10.
			'integer cast breaks multipleOf' => array(
				array(
					'type'       => 'object',
					'properties' => array(
						'count' => array(
							'type'       => 'integer',
							'multipleOf' => 10,
						),
					),
				),
				array( 'count' => '1e19' ),
				'input[count] must be a multiple of 10.',
			),
		);
	}

	/**
	 * Tests that sanitization errors stop permission checks, execution, and execution hooks.
	 *
	 * @ticket 66383
	 * @dataProvider data_input_sanitization_errors
	 *
	 * @param array  $schema  Input schema.
	 * @param mixed  $input   Input accepted by validation but rejected by sanitization.
	 * @param string $message Expected error message fragment.
	 */
	public function test_input_sanitization_errors( array $schema, $input, string $message ): void {
		$args                 = self::$test_ability_properties;
		$args['input_schema'] = $schema;
		$unexpected_callback  = function () {
			$this->fail( 'Sanitization errors must stop permission checks and execution.' );
		};

		$args['permission_callback'] = $unexpected_callback;
		$args['execute_callback']    = $unexpected_callback;
		$ability                     = new WP_Ability( self::$test_ability_name, $args );

		add_action( 'wp_before_execute_ability', $unexpected_callback );
		add_action( 'wp_after_execute_ability', $unexpected_callback );

		$this->assertTrue( $ability->validate_input( $input ), 'The error should arise during sanitization.' );
		$error = $ability->prepare_input( $input );
		$this->assertWPError( $error );
		$this->assertSame( 'ability_invalid_input', $error->get_error_code() );
		$this->assertStringContainsString( $message, $error->get_error_message() );
		$this->assertEquals( $error, $ability->execute( $input ), 'Execution should propagate the sanitization error.' );
	}

	/**
	 * Tests that sanitization cannot rescue invalid input or bypass validation filters.
	 *
	 * @ticket 66383
	 */
	public function test_sanitization_respects_input_validation(): void {
		$seen                        = array();
		$args                        = self::$test_ability_properties;
		$args['input_schema']        = array(
			'type'                 => 'object',
			'properties'           => array( 'count' => array( 'type' => 'integer' ) ),
			'additionalProperties' => false,
		);
		$args['permission_callback'] = static function ( $input ) use ( &$seen ) {
			$seen[] = $input;
			return true;
		};
		$ability                     = new WP_Ability( self::$test_ability_name, $args );
		foreach ( array(
			array( 'count' => 'invalid' ),
			array(
				'count' => '10',
				'extra' => true,
			),
		) as $input ) {
			$result = $ability->execute( $input );
			$this->assertWPError( $result );
			$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
		}
		$this->assertSame( array(), $seen );

		$reject = static function () {
			return new WP_Error( 'custom_rejection' );
		};
		add_filter( 'wp_ability_validate_input', $reject );
		$result = $ability->execute( array( 'count' => '10' ) );
		remove_filter( 'wp_ability_validate_input', $reject );
		$this->assertWPError( $result );
		$this->assertSame( 'custom_rejection', $result->get_error_code() );
		$this->assertSame( array(), $seen );

		add_filter( 'wp_ability_validate_input', '__return_true' );
		$this->assertSame(
			0,
			$ability->execute(
				array(
					'count' => '10',
					'extra' => true,
				)
			)
		);
		remove_filter( 'wp_ability_validate_input', '__return_true' );
		$this->assertSame( array( array( 'count' => 10 ) ), $seen );
	}

	/**
	 * Validation filters can reject the sanitized value before callbacks receive it.
	 *
	 * @ticket 66665
	 */
	public function test_validation_filter_can_reject_sanitized_input(): void {
		$args                 = self::$test_ability_properties;
		$args['input_schema'] = array( 'type' => 'integer' );
		$ability              = new WP_Ability( self::$test_ability_name, $args );
		$error                = new WP_Error( 'sanitized_input_rejected' );
		$seen                 = array();
		$validate             = static function ( $valid, $input ) use ( &$seen, $error ) {
			$seen[] = $input;
			return is_int( $input ) ? $error : $valid;
		};

		add_filter( 'wp_ability_validate_input', $validate, 10, 2 );
		$result = $ability->execute( '2' );
		remove_filter( 'wp_ability_validate_input', $validate );

		$this->assertSame( array( '2', 2 ), $seen, 'The filter should receive both raw and sanitized input.' );
		$this->assertSame( $error, $result, 'Execution should propagate the filter rejection unchanged.' );
	}

	/**
	 * Returns the test ability properties with required capabilities and no permission callback.
	 *
	 * @param string[] $capabilities The required capabilities.
	 * @return array<string, mixed> The ability properties.
	 */
	private function get_properties_with_required_capabilities( array $capabilities ): array {
		$args = self::$test_ability_properties;
		unset( $args['permission_callback'] );
		$args['required_capabilities'] = $capabilities;

		return $args;
	}

	/**
	 * Creates an ability with a custom class, which skips the base class's callback validation.
	 *
	 * @param array<string, mixed> $args The ability properties.
	 * @return WP_Ability The ability instance.
	 */
	private function create_custom_class_ability( array $args ): WP_Ability {
		return new class( self::$test_ability_name, $args ) extends WP_Ability {};
	}

	/**
	 * Data provider for required capabilities that default to an empty array.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function data_required_capabilities_default_to_empty_array(): array {
		return array(
			'not set' => array( array() ),
			'null'    => array( array( 'required_capabilities' => null ) ),
		);
	}

	/**
	 * Tests that required capabilities default to an empty array.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::prepare_properties
	 * @covers WP_Ability::get_required_capabilities
	 *
	 * @dataProvider data_required_capabilities_default_to_empty_array
	 *
	 * @param array<string, mixed> $overrides The properties to merge into the test ability properties.
	 */
	public function test_required_capabilities_default_to_empty_array( array $overrides ) {
		$ability = new WP_Ability( self::$test_ability_name, array_merge( self::$test_ability_properties, $overrides ) );

		$this->assertSame( array(), $ability->get_required_capabilities() );
	}

	/**
	 * Data provider for input and output schemas that default to an empty array.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function data_schemas_default_to_empty_array(): array {
		return array(
			'not set' => array( array() ),
			'null'    => array(
				array(
					'input_schema'  => null,
					'output_schema' => null,
				),
			),
		);
	}

	/**
	 * Tests that input and output schemas default to an empty array.
	 *
	 * @ticket 67037
	 *
	 * @covers WP_Ability::prepare_properties
	 * @covers WP_Ability::get_input_schema
	 * @covers WP_Ability::get_output_schema
	 *
	 * @dataProvider data_schemas_default_to_empty_array
	 *
	 * @param array<string, mixed> $overrides The properties to merge into the test ability properties.
	 */
	public function test_schemas_default_to_empty_array( array $overrides ) {
		$args = self::$test_ability_properties;
		unset( $args['output_schema'] );

		$ability = new WP_Ability( self::$test_ability_name, array_merge( $args, $overrides ) );

		$this->assertSame( array(), $ability->get_input_schema(), 'The input schema should be an empty array.' );
		$this->assertSame( array(), $ability->get_output_schema(), 'The output schema should be an empty array.' );
	}

	/**
	 * Tests that an ability can declare required capabilities without a permission callback.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::prepare_properties
	 * @covers WP_Ability::get_required_capabilities
	 */
	public function test_required_capabilities_replace_permission_callback() {
		$ability = new WP_Ability(
			self::$test_ability_name,
			$this->get_properties_with_required_capabilities( array( 'edit_posts', 'manage_options' ) )
		);

		$this->assertSame( array( 'edit_posts', 'manage_options' ), $ability->get_required_capabilities() );
	}

	/**
	 * Tests that an empty list of required capabilities doesn't replace the permission callback.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::prepare_properties
	 */
	public function test_empty_required_capabilities_without_permission_callback_throws_exception() {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The ability properties must provide a valid `permission_callback` function or a non-empty `required_capabilities` list.' );

		new WP_Ability( self::$test_ability_name, $this->get_properties_with_required_capabilities( array() ) );
	}

	/**
	 * Tests that an invalid permission callback throws even when required capabilities are set.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::prepare_properties
	 */
	public function test_invalid_permission_callback_with_required_capabilities_throws_exception() {
		$args                        = $this->get_properties_with_required_capabilities( array( 'read' ) );
		$args['permission_callback'] = 'not_a_callable_function';

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The ability properties must provide a valid `permission_callback` function.' );

		new WP_Ability( self::$test_ability_name, $args );
	}

	/**
	 * Data provider for invalid required capabilities.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function data_invalid_required_capabilities(): array {
		return array(
			'string'           => array( 'manage_options' ),
			'empty string'     => array( array( '' ) ),
			'whitespace only'  => array( array( " \t" ) ),
			'non-string'       => array( array( 'read', 1 ) ),
			'associative'      => array( array( 'cap' => 'manage_options' ) ),
			'non-sequential'   => array( array( 1 => 'manage_options' ) ),
			'nested array'     => array( array( array( 'manage_options' ) ) ),
			'boolean'          => array( true ),
			'null in the list' => array( array( null ) ),
		);
	}

	/**
	 * Tests that invalid required capabilities throw an exception.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::prepare_properties
	 *
	 * @dataProvider data_invalid_required_capabilities
	 *
	 * @param mixed $capabilities The invalid required capabilities.
	 */
	public function test_invalid_required_capabilities_throw_exception( $capabilities ) {
		$args                          = self::$test_ability_properties;
		$args['required_capabilities'] = $capabilities;

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The ability properties should provide a valid `required_capabilities` list of non-empty strings.' );

		new WP_Ability( self::$test_ability_name, $args );
	}

	/**
	 * Data provider for permission checks based on required capabilities.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function data_check_permissions_with_required_capabilities(): array {
		return array(
			'user has all capabilities'    => array( 'administrator', true ),
			'user misses one capability'   => array( 'editor', false ),
			'user misses all capabilities' => array( 'subscriber', false ),
		);
	}

	/**
	 * Tests that check_permissions() grants access only when the user has all required capabilities.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::check_permissions
	 *
	 * @dataProvider data_check_permissions_with_required_capabilities
	 *
	 * @param string $role     The role of the current user.
	 * @param bool   $expected The expected permission result.
	 */
	public function test_check_permissions_with_required_capabilities( string $role, bool $expected ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$ability = new WP_Ability(
			self::$test_ability_name,
			$this->get_properties_with_required_capabilities( array( 'edit_posts', 'manage_options' ) )
		);

		$this->assertSame( $expected, $ability->check_permissions() );
	}

	/**
	 * Tests that the permission callback doesn't run when a required capability is missing.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::check_permissions
	 */
	public function test_check_permissions_skips_permission_callback_when_capability_is_missing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$callback_calls              = 0;
		$args                        = $this->get_properties_with_required_capabilities( array( 'manage_options' ) );
		$args['permission_callback'] = static function () use ( &$callback_calls ): bool {
			++$callback_calls;
			return true;
		};

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertFalse( $ability->check_permissions() );
		$this->assertSame( 0, $callback_calls, 'The permission callback should not run when a required capability is missing.' );
	}

	/**
	 * Tests that the permission callback runs with the input when all required capabilities pass.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::check_permissions
	 */
	public function test_check_permissions_runs_permission_callback_after_required_capabilities() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$args                        = $this->get_properties_with_required_capabilities( array( 'manage_options' ) );
		$args['input_schema']        = array( 'type' => 'integer' );
		$args['permission_callback'] = static function ( int $input ) {
			return 7 === $input ? true : new WP_Error( 'wrong_input', 'Wrong input.' );
		};

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertTrue( $ability->check_permissions( 7 ) );

		$result = $ability->check_permissions( 3 );
		$this->assertWPError( $result );
		$this->assertSame( 'wrong_input', $result->get_error_code() );
	}

	/**
	 * Tests that the wp_ability_permission_result filter fires when a required capability is missing.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::check_permissions
	 */
	public function test_permission_result_filter_can_grant_missing_required_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$filter = static function ( $permission, $ability_name ) {
			if ( false === $permission && self::$test_ability_name === $ability_name ) {
				return true;
			}
			return $permission;
		};

		add_filter( 'wp_ability_permission_result', $filter, 10, 2 );

		$ability = new WP_Ability(
			self::$test_ability_name,
			$this->get_properties_with_required_capabilities( array( 'manage_options' ) )
		);
		$result  = $ability->execute();

		remove_filter( 'wp_ability_permission_result', $filter, 10 );

		$this->assertSame( 0, $result, 'The filter should be able to grant a missing required capability.' );
	}

	/**
	 * Data provider for custom class abilities without a valid permission check.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function data_check_permissions_custom_class_without_valid_permission_check(): array {
		return array(
			'no permission callback or capabilities'       => array(
				array( 'permission_callback' => null ),
			),
			'invalid permission callback'                  => array(
				array( 'permission_callback' => 'not_a_callable_function' ),
			),
			'invalid permission callback and capabilities' => array(
				array(
					'permission_callback'   => 'not_a_callable_function',
					'required_capabilities' => array( 'manage_options' ),
				),
			),
		);
	}

	/**
	 * Tests that check_permissions() returns an error when a custom class has no valid
	 * permission callback, even if the user has all required capabilities.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::check_permissions
	 *
	 * @dataProvider data_check_permissions_custom_class_without_valid_permission_check
	 *
	 * @param array<string, mixed> $overrides The properties to merge into the test ability properties.
	 */
	public function test_check_permissions_custom_class_without_valid_permission_check( array $overrides ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$result = $this->create_custom_class_ability( array_merge( self::$test_ability_properties, $overrides ) )->check_permissions();

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permission_callback', $result->get_error_code() );
	}

	/**
	 * Tests that check_permissions() works for a custom class with only required capabilities.
	 *
	 * @ticket 66325
	 *
	 * @covers WP_Ability::check_permissions
	 */
	public function test_check_permissions_custom_class_with_required_capabilities_only() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$ability = $this->create_custom_class_ability( $this->get_properties_with_required_capabilities( array( 'manage_options' ) ) );

		$this->assertTrue( $ability->check_permissions() );
	}

	/**
	 * A filter rejection includes retry guidance unless the ability is explicitly read-only.
	 *
	 * @ticket 66433
	 * @dataProvider data_output_retry_guidance
	 *
	 * @param bool|null $is_readonly The normalized read-only annotation.
	 * @param string    $expected    Expected error message.
	 */
	public function test_output_retry_guidance( $is_readonly, $expected ) {
		add_filter( 'wp_ability_validate_output', '__return_false' );
		$args                                    = self::$test_ability_properties;
		$args['meta']['annotations']['readonly'] = $is_readonly;
		$ability                                 = new WP_Ability( self::$test_ability_name, $args );

		$result = $ability->execute();

		$this->assertWPError( $result );
		$this->assertSame( 'ability_output_rejected', $result->get_error_code() );
		$this->assertSame( $expected, $result->get_error_message() );
	}

	/**
	 * @return array[] Read-only annotations and their expected messages.
	 */
	public static function data_output_retry_guidance() {
		$readonly_message = 'Ability "test/calculator" returned a result that failed validation. Reason: Not specified.';
		$write_message    = 'Ability "test/calculator" ran, but its result failed validation. The requested action may already have taken effect. Check the outcome before retrying. Reason: Not specified.';

		return array(
			'read-only'     => array( true, $readonly_message ),
			'not read-only' => array( false, $write_message ),
			'default'       => array( null, $write_message ),
		);
	}

	/**
	 * Data provider for permission callbacks that fail with an error.
	 *
	 * @return array<string, array{0: callable, 1: string}>
	 */
	public static function data_permission_callback_errors(): array {
		return array(
			'returned WP_Error' => array(
				static function (): WP_Error {
					return new WP_Error( 'private_reason', 'Private reason: the account is locked.', array( 'user_id' => 42 ) );
				},
				'Private reason: the account is locked.',
			),
			'thrown exception'  => array(
				static function (): bool {
					throw new RuntimeException( 'Private reason: the database is offline.' );
				},
				'Private reason: the database is offline.',
			),
		);
	}

	/**
	 * A permission callback that fails with an error stops execution, and the caller only gets a
	 * generic permission error. The reason is reported to developers, not to the caller.
	 *
	 * @ticket 66549
	 *
	 * @covers WP_Ability::execute
	 *
	 * @expectedIncorrectUsage WP_Ability::execute
	 *
	 * @dataProvider data_permission_callback_errors
	 *
	 * @param callable $permission_callback The permission callback that fails.
	 * @param string   $reason              The reason the permission callback gives.
	 */
	public function test_execute_hides_permission_callback_error_from_caller( callable $permission_callback, string $reason ) {
		$executed = false;
		$args     = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback'    => static function () use ( &$executed ): int {
					$executed = true;
					return 1;
				},
				'permission_callback' => $permission_callback,
			)
		);

		$developer_message = '';
		add_action(
			'doing_it_wrong_run',
			static function ( $function_name, $message ) use ( &$developer_message ) {
				if ( 'WP_Ability::execute' === $function_name ) {
					$developer_message = $message;
				}
			},
			10,
			2
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute();

		$this->assertWPError( $result, 'Execution should fail when the permission callback fails.' );
		$this->assertSame( array( 'ability_invalid_permissions' ), $result->get_error_codes(), 'Only the generic permission error should be returned.' );
		$this->assertSame( 'Ability "test/calculator" does not have necessary permission.', $result->get_error_message(), 'The error message should not include the reason.' );
		$this->assertNull( $result->get_error_data(), 'The error should not carry data from the permission callback.' );
		$this->assertFalse( $executed, 'The execute callback should not run.' );
		$this->assertStringContainsString( $reason, $developer_message, 'The reason should be reported to developers.' );
	}

	/**
	 * Input given to an ability without an input schema is rejected before the permission and
	 * execute callbacks run, since it cannot be validated.
	 *
	 * @ticket 66549
	 *
	 * @covers WP_Ability::execute
	 * @covers WP_Ability::validate_input
	 */
	public function test_execute_rejects_input_when_ability_has_no_input_schema() {
		$permission_checked = false;
		$executed           = false;
		$args               = array_merge(
			self::$test_ability_properties,
			array(
				'execute_callback'    => static function () use ( &$executed ): int {
					$executed = true;
					return 1;
				},
				'permission_callback' => static function () use ( &$permission_checked ): bool {
					$permission_checked = true;
					return true;
				},
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( array( 'unexpected' => 'value' ) );

		$this->assertWPError( $result, 'Input without an input schema should be rejected.' );
		$this->assertSame( 'ability_missing_input_schema', $result->get_error_code(), 'The error code should say the input schema is missing.' );
		$this->assertSame( 'Ability "test/calculator" does not define an input schema required to validate the provided input.', $result->get_error_message(), 'The error message should say the input schema is missing.' );
		$this->assertFalse( $permission_checked, 'The permission callback should not run.' );
		$this->assertFalse( $executed, 'The execute callback should not run.' );
	}

	/**
	 * A `wp_ability_validate_input` filter that returns false rejects valid input before the
	 * permission and execute callbacks run.
	 *
	 * @ticket 66549
	 *
	 * @covers WP_Ability::execute
	 * @covers WP_Ability::validate_input
	 */
	public function test_execute_stops_when_validate_input_filter_returns_false() {
		$permission_checked = false;
		$executed           = false;
		$args               = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'        => array( 'type' => 'integer' ),
				'execute_callback'    => static function ( int $input ) use ( &$executed ): int {
					$executed = true;
					return $input;
				},
				'permission_callback' => static function () use ( &$permission_checked ): bool {
					$permission_checked = true;
					return true;
				},
			)
		);

		add_filter( 'wp_ability_validate_input', '__return_false' );

		$ability = new WP_Ability( self::$test_ability_name, $args );
		$result  = $ability->execute( 5 );

		$this->assertWPError( $result, 'Input rejected by the filter should fail validation.' );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code(), 'The error code should say the input is invalid.' );
		$this->assertSame( 'Invalid input.', $result->get_error_message(), 'The error message should say the input is invalid.' );
		$this->assertFalse( $permission_checked, 'The permission callback should not run.' );
		$this->assertFalse( $executed, 'The execute callback should not run.' );
	}

	/**
	 * An ability of a custom class whose execute callback cannot be called returns an error
	 * instead of a fatal error.
	 *
	 * @ticket 66549
	 *
	 * @covers WP_Ability::execute
	 * @covers WP_Ability::do_execute
	 */
	public function test_execute_custom_class_without_valid_execute_callback_returns_error() {
		$args = array_merge(
			self::$test_ability_properties,
			array( 'execute_callback' => 'not_a_callable_function' )
		);

		$result = $this->create_custom_class_ability( $args )->execute();

		$this->assertWPError( $result, 'Execution should fail without a valid execute callback.' );
		$this->assertSame( 'ability_invalid_execute_callback', $result->get_error_code(), 'The error code should say the execute callback is invalid.' );
		$this->assertSame( 'Ability "test/calculator" does not have a valid execute callback.', $result->get_error_message(), 'The error message should say the execute callback is invalid.' );
	}

	/**
	 * Tests that an empty stdClass object passes `prepare_input()` and `execute()`
	 * when the schema allows `array` or `object` with `minItems`.
	 *
	 * @ticket 67294
	 *
	 * @covers WP_Ability::prepare_input
	 * @covers WP_Ability::execute
	 *
	 * @dataProvider data_empty_stdclass_with_array_or_object_schema
	 *
	 * @param array $schema   Input schema.
	 * @param mixed $input    Input value to pass to `validate_input()` and `execute()`.
	 * @param mixed $expected Expected prepared/executed return value.
	 */
	public function test_empty_stdclass_passes_prepare_and_execute_with_min_items( array $schema, $input, $expected ): void {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => $schema,
				'output_schema'    => array(),
				'execute_callback' => static function ( $prepared ) {
					return $prepared;
				},
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$this->assertTrue( $ability->validate_input( $input ), 'Direct validate_input() should accept the input.' );
		$this->assertSame( $expected, $ability->prepare_input( $input ), 'prepare_input() should succeed and return the sanitized value.' );
		$this->assertSame( $expected, $ability->execute( $input ), 'execute() should pass the sanitized value to the callback.' );
	}

	/**
	 * Data provider for empty `stdClass` inputs with `array`/`object` multi-type schemas.
	 *
	 * @return array<string, array{0: array, 1: mixed, 2: mixed}>
	 */
	public static function data_empty_stdclass_with_array_or_object_schema(): array {
		$array_or_object = array(
			'type'     => array( 'array', 'object' ),
			'minItems' => 1,
		);

		return array(
			'top-level empty stdClass'     => array(
				$array_or_object,
				new stdClass(),
				array(),
			),
			'top-level non-empty list'     => array(
				$array_or_object,
				array( 'red' ),
				array( 'red' ),
			),
			'top-level non-empty stdClass' => array(
				$array_or_object,
				(object) array( 'id' => 2 ),
				array( 'id' => 2 ),
			),
			'nested empty stdClass'        => array(
				array(
					'type'       => 'object',
					'properties' => array(
						'filter' => $array_or_object,
					),
				),
				array( 'filter' => new stdClass() ),
				array( 'filter' => array() ),
			),
			'nested empty stdClass in obj' => array(
				array(
					'type'       => 'object',
					'properties' => array(
						'filter' => $array_or_object,
					),
				),
				(object) array( 'filter' => new stdClass() ),
				array( 'filter' => array() ),
			),
			're-indexed single item list'  => array(
				array(
					'type'  => 'array',
					'items' => $array_or_object,
				),
				array( 1 => new stdClass() ),
				array( array() ),
			),
			're-indexed multi-item list'   => array(
				array(
					'type'  => 'array',
					'items' => $array_or_object,
				),
				array(
					1 => array( 'x' ),
					2 => new stdClass(),
				),
				array(
					array( 'x' ),
					array(),
				),
			),
		);
	}

	/**
	 * Tests that an empty list still fails `minItems` and that `wp_ability_validate_input`
	 * still receives the sanitized value for an empty `stdClass`.
	 *
	 * @ticket 67294
	 *
	 * @covers WP_Ability::prepare_input
	 * @covers WP_Ability::execute
	 */
	public function test_empty_list_still_fails_min_items_and_filter_receives_sanitized_empty_object(): void {
		$args = array_merge(
			self::$test_ability_properties,
			array(
				'input_schema'     => array(
					'type'     => array( 'array', 'object' ),
					'minItems' => 1,
				),
				'output_schema'    => array(),
				'execute_callback' => static function ( $prepared ) {
					return $prepared;
				},
			)
		);

		$ability = new WP_Ability( self::$test_ability_name, $args );

		$list_error = $ability->execute( array() );
		$this->assertWPError( $list_error, 'An empty list should still fail minItems.' );
		$this->assertSame( 'ability_invalid_input', $list_error->get_error_code(), 'Empty list should return ability_invalid_input.' );

		$seen = array();
		add_filter(
			'wp_ability_validate_input',
			static function ( $is_valid, $value ) use ( &$seen ) {
				$seen[] = $value;
				return $is_valid;
			},
			10,
			2
		);

		$result = $ability->execute( new stdClass() );
		$this->assertSame( array(), $result, 'Empty stdClass should execute and return sanitized empty array.' );
		$this->assertCount( 2, $seen, 'wp_ability_validate_input should run before and after sanitization.' );
		$this->assertInstanceOf( stdClass::class, $seen[0], 'First validation pass should receive the original stdClass.' );
		$this->assertSame( array(), $seen[1], 'Second validation pass should receive the sanitized empty array.' );
	}
}
