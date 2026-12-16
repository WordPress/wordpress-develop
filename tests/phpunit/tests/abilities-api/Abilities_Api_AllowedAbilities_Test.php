<?php

declare( strict_types=1 );

/**
 * Tests for the helpers that tell which abilities can use a post type or a taxonomy.
 *
 * Most tests run for both a post type and a taxonomy, since the two sets of helpers share
 * one rule.
 *
 * @package WordPress
 * @subpackage Abilities API
 *
 * @group abilities-api
 *
 * @covers ::wp_get_post_types_for_ability
 * @covers ::wp_is_post_type_exposed_to_abilities
 * @covers ::wp_get_taxonomies_for_ability
 * @covers ::wp_is_taxonomy_exposed_to_abilities
 * @covers WP_Abilities_Utils::normalize_allowed_abilities
 */
class Abilities_Api_AllowedAbilities_Test extends WP_UnitTestCase {

	/**
	 * The name of the post type or taxonomy that each test registers.
	 *
	 * @var string
	 */
	private const NAME = 'aa_object';

	/**
	 * Unregisters the post type and the taxonomy that a test registered.
	 */
	public function tear_down(): void {
		unregister_post_type( self::NAME );
		unregister_taxonomy( self::NAME );

		parent::tear_down();
	}

	/**
	 * Returns the kinds of objects that the helpers cover.
	 *
	 * @return array<string, array{0: string}> The kind: `post_type` or `taxonomy`.
	 */
	public static function data_kinds(): array {
		return array(
			'post type' => array( 'post_type' ),
			'taxonomy'  => array( 'taxonomy' ),
		);
	}

	/**
	 * Registers the post type or taxonomy of the test.
	 *
	 * @param string               $kind The kind: `post_type` or `taxonomy`.
	 * @param array<string, mixed> $args The registration arguments.
	 * @return WP_Post_Type|WP_Taxonomy The registered object.
	 */
	private function register( string $kind, array $args ) {
		if ( 'post_type' === $kind ) {
			return register_post_type( self::NAME, $args );
		}

		register_taxonomy( self::NAME, 'post', $args );

		return get_taxonomy( self::NAME );
	}

	/**
	 * Returns the names that the list helper of the kind returns for an ability.
	 *
	 * @param string $kind         The kind: `post_type` or `taxonomy`.
	 * @param string $ability_name The ability name.
	 * @return string[] The names.
	 */
	private function get_for_ability( string $kind, string $ability_name ): array {
		return 'post_type' === $kind ? wp_get_post_types_for_ability( $ability_name ) : wp_get_taxonomies_for_ability( $ability_name );
	}

	/**
	 * Returns what the check helper of the kind returns.
	 *
	 * @param string      $kind         The kind: `post_type` or `taxonomy`.
	 * @param mixed       $type         The name or object to check.
	 * @param string|null $ability_name The ability name, or null to check the gate only.
	 * @return bool Whether the object is exposed.
	 */
	private function is_exposed( string $kind, $type, ?string $ability_name = null ): bool {
		return 'post_type' === $kind
			? wp_is_post_type_exposed_to_abilities( $type, $ability_name )
			: wp_is_taxonomy_exposed_to_abilities( $type, $ability_name );
	}

	/**
	 * Without `allowed_abilities`, every ability can use an object exposed to abilities.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_every_ability_can_use_an_object_without_a_list( string $kind ): void {
		$object = $this->register( $kind, array( 'show_in_abilities' => true ) );

		$this->assertNull( $object->allowed_abilities, 'The list should default to null.' );
		$this->assertContains( self::NAME, $this->get_for_ability( $kind, 'core/anything' ), 'The object should be listed for any ability.' );
		$this->assertTrue( $this->is_exposed( $kind, self::NAME, 'acme/anything' ), 'The object should be exposed to any ability.' );
		$this->assertTrue( $this->is_exposed( $kind, self::NAME ), 'The object should pass the gate.' );
	}

	/**
	 * With `allowed_abilities`, only the listed abilities can use the object, while the gate
	 * alone still passes.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_only_listed_abilities_can_use_an_object_with_a_list( string $kind ): void {
		$this->register(
			$kind,
			array(
				'show_in_abilities' => true,
				'allowed_abilities' => array( 'acme/query', 'acme/update' ),
			)
		);

		$this->assertContains( self::NAME, $this->get_for_ability( $kind, 'acme/query' ), 'The object should be listed for a listed ability.' );
		$this->assertNotContains( self::NAME, $this->get_for_ability( $kind, 'core/content-query' ), 'The object should not be listed for another ability.' );
		$this->assertTrue( $this->is_exposed( $kind, self::NAME, 'acme/update' ), 'The object should be exposed to a listed ability.' );
		$this->assertFalse( $this->is_exposed( $kind, self::NAME, 'acme/delete' ), 'The object should not be exposed to another ability.' );
		$this->assertTrue( $this->is_exposed( $kind, self::NAME ), 'The object should pass the gate.' );
	}

	/**
	 * The list keeps its unique string entries, as a list.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_list_is_normalized( string $kind ): void {
		$object = $this->register(
			$kind,
			array(
				'show_in_abilities' => true,
				'allowed_abilities' => array(
					'a' => 'acme/query',
					'b' => 1,
					'c' => 'acme/query',
					'd' => null,
					'e' => 'acme/update',
				),
			)
		);

		$this->assertSame( array( 'acme/query', 'acme/update' ), $object->allowed_abilities, 'The list should keep its unique strings.' );
	}

	/**
	 * Returns the kinds of objects with `allowed_abilities` values that are not a list.
	 *
	 * @return array<string, array{0: string, 1: mixed}> The kind and the value.
	 */
	public static function data_values_that_are_not_a_list(): array {
		$values = array(
			'string' => 'acme/query',
			'true'   => true,
			'false'  => false,
			'object' => (object) array( 'acme/query' ),
		);

		$data = array();
		foreach ( self::data_kinds() as $kind_label => list( $kind ) ) {
			foreach ( $values as $value_label => $value ) {
				$data[ "{$kind_label}, {$value_label}" ] = array( $kind, $value );
			}
		}

		return $data;
	}

	/**
	 * A value that is not a list lets no ability use the object, rather than all of them, and
	 * is reported as incorrect usage.
	 *
	 * @ticket 66844
	 * @dataProvider data_values_that_are_not_a_list
	 *
	 * @param string $kind  The kind: `post_type` or `taxonomy`.
	 * @param mixed  $value The `allowed_abilities` value.
	 */
	public function test_value_that_is_not_a_list_lets_no_ability_use_the_object( string $kind, $value ): void {
		$this->setExpectedIncorrectUsage( 'post_type' === $kind ? 'register_post_type' : 'register_taxonomy' );

		$object = $this->register(
			$kind,
			array(
				'show_in_abilities' => true,
				'allowed_abilities' => $value,
			)
		);

		$this->assertSame( array(), $object->allowed_abilities, 'The value should become an empty list.' );
		$this->assertFalse( $this->is_exposed( $kind, self::NAME, 'acme/query' ), 'The object should not be exposed to an ability.' );
	}

	/**
	 * The helpers read the object at each call, so values set after registration apply.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_values_set_after_registration_apply( string $kind ): void {
		$object = $this->register( $kind, array( 'show_in_abilities' => true ) );

		$object->allowed_abilities = array( 'acme/query' );

		$this->assertTrue( $this->is_exposed( $kind, self::NAME, 'acme/query' ), 'A list set after registration should apply.' );
		$this->assertNotContains( self::NAME, $this->get_for_ability( $kind, 'acme/update' ), 'A list set after registration should limit the abilities.' );

		$object->show_in_abilities = false;

		$this->assertFalse( $this->is_exposed( $kind, self::NAME ), 'A gate turned off after registration should apply.' );
	}

	/**
	 * Extenders set the list of an existing post type or taxonomy, including the core ones,
	 * with the `register_post_type_args` or `register_taxonomy_args` filter.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_args_filter_can_limit_an_object( string $kind ): void {
		add_filter(
			"register_{$kind}_args",
			static function ( array $args, string $name ): array {
				if ( self::NAME === $name ) {
					$args['allowed_abilities'] = array( 'acme/query' );
				}

				return $args;
			},
			10,
			2
		);

		$this->register( $kind, array( 'show_in_abilities' => true ) );

		$this->assertContains( self::NAME, $this->get_for_ability( $kind, 'acme/query' ), 'The object should be listed for the added ability.' );
		$this->assertNotContains( self::NAME, $this->get_for_ability( $kind, 'acme/update' ), 'The object should not be listed for another ability.' );
	}

	/**
	 * The check helpers take a name or an object, and anything else, or a name that is not
	 * registered, is not exposed.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_check_takes_a_name_or_an_object( string $kind ): void {
		$object = $this->register( $kind, array( 'show_in_abilities' => true ) );

		$this->assertTrue( $this->is_exposed( $kind, $object, 'acme/query' ), 'An object should be checked.' );
		$this->assertFalse( $this->is_exposed( $kind, 'aa_missing', 'acme/query' ), 'A name that is not registered should not be exposed.' );
		$this->assertFalse( $this->is_exposed( $kind, array( self::NAME ) ), 'An array should not be exposed.' );
		$this->assertFalse( $this->is_exposed( $kind, 42 ), 'An integer should not be exposed.' );
		$this->assertFalse( $this->is_exposed( $kind, null ), 'Null should not be exposed.' );
	}

	/**
	 * The list helpers return a list of names.
	 *
	 * @ticket 66844
	 */
	public function test_list_helpers_return_lists(): void {
		$post_types = wp_get_post_types_for_ability( 'core/content-query' );
		$taxonomies = wp_get_taxonomies_for_ability( 'core/terms-query' );

		$this->assertSame( array_values( $post_types ), $post_types, 'The post types should be a list.' );
		$this->assertSameSets( array( 'post', 'page' ), $post_types, 'The core post types exposed to abilities should be listed.' );
		$this->assertSame( array_values( $taxonomies ), $taxonomies, 'The taxonomies should be a list.' );
		$this->assertSameSets( array( 'category', 'post_tag' ), $taxonomies, 'The core taxonomies exposed to abilities should be listed.' );
	}
}
