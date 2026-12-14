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
	 * `allowed_abilities` never exposes an object that is not exposed to abilities.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_list_does_not_expose_an_object_without_show_in_abilities( string $kind ): void {
		$this->register( $kind, array( 'allowed_abilities' => array( 'acme/query' ) ) );

		$this->assertNotContains( self::NAME, $this->get_for_ability( $kind, 'acme/query' ), 'The object should not be listed.' );
		$this->assertFalse( $this->is_exposed( $kind, self::NAME, 'acme/query' ), 'The object should not be exposed to a listed ability.' );
		$this->assertFalse( $this->is_exposed( $kind, self::NAME ), 'The object should not pass the gate.' );
	}

	/**
	 * An empty list lets no ability use the object. The gate alone still passes, since it
	 * only reads `show_in_abilities`.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_empty_list_lets_no_ability_use_the_object( string $kind ): void {
		$this->register(
			$kind,
			array(
				'show_in_abilities' => true,
				'allowed_abilities' => array(),
			)
		);

		$this->assertNotContains( self::NAME, $this->get_for_ability( $kind, 'acme/query' ), 'The object should not be listed.' );
		$this->assertFalse( $this->is_exposed( $kind, self::NAME, 'acme/query' ), 'The object should not be exposed to an ability.' );
		$this->assertTrue( $this->is_exposed( $kind, self::NAME ), 'The object should pass the gate.' );
	}

	/**
	 * Returns ability names that do not match the listed `core/content-query`.
	 *
	 * @return array<string, array{0: string}> The ability name.
	 */
	public static function data_names_that_do_not_match(): array {
		return array(
			'prefix'         => array( 'core/content' ),
			'longer name'    => array( 'core/content-query-extra' ),
			'other case'     => array( 'Core/Content-Query' ),
			'wildcard'       => array( '*' ),
			'namespace only' => array( 'core' ),
		);
	}

	/**
	 * Ability names are matched exactly, so a prefix or a wildcard never matches.
	 *
	 * @ticket 66844
	 * @dataProvider data_names_that_do_not_match
	 *
	 * @param string $ability_name The ability name to check.
	 */
	public function test_ability_names_are_matched_exactly( string $ability_name ): void {
		foreach ( array_keys( self::data_kinds() ) as $label ) {
			$kind = self::data_kinds()[ $label ][0];
			$this->register(
				$kind,
				array(
					'show_in_abilities' => true,
					'allowed_abilities' => array( 'core/content-query' ),
				)
			);

			$this->assertFalse( $this->is_exposed( $kind, self::NAME, $ability_name ), "The {$label} should not be exposed to {$ability_name}." );
		}
	}

	/**
	 * A wildcard in the list matches only the literal name `*`, so it can be given a meaning later.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_wildcard_in_the_list_has_no_meaning( string $kind ): void {
		$this->register(
			$kind,
			array(
				'show_in_abilities' => true,
				'allowed_abilities' => array( '*' ),
			)
		);

		$this->assertFalse( $this->is_exposed( $kind, self::NAME, 'core/content-query' ), 'A wildcard should not expose the object to an ability.' );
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
	 * Returns `allowed_abilities` values that are not a list.
	 *
	 * @return array<string, array{0: mixed}> The value.
	 */
	public static function data_values_that_are_not_a_list(): array {
		return array(
			'string' => array( 'acme/query' ),
			'true'   => array( true ),
			'false'  => array( false ),
			'object' => array( (object) array( 'acme/query' ) ),
		);
	}

	/**
	 * A value that is not a list lets no ability use the post type, rather than all of them,
	 * and is reported as incorrect usage.
	 *
	 * @ticket 66844
	 * @dataProvider data_values_that_are_not_a_list
	 * @expectedIncorrectUsage register_post_type
	 *
	 * @param mixed $value The `allowed_abilities` value.
	 */
	public function test_post_type_value_that_is_not_a_list_lets_no_ability_use_it( $value ): void {
		$object = $this->register(
			'post_type',
			array(
				'show_in_abilities' => true,
				'allowed_abilities' => $value,
			)
		);

		$this->assertSame( array(), $object->allowed_abilities, 'The value should become an empty list.' );
		$this->assertFalse( $this->is_exposed( 'post_type', self::NAME, 'acme/query' ), 'The post type should not be exposed to an ability.' );
	}

	/**
	 * A value that is not a list lets no ability use the taxonomy, rather than all of them,
	 * and is reported as incorrect usage.
	 *
	 * @ticket 66844
	 * @dataProvider data_values_that_are_not_a_list
	 * @expectedIncorrectUsage register_taxonomy
	 *
	 * @param mixed $value The `allowed_abilities` value.
	 */
	public function test_taxonomy_value_that_is_not_a_list_lets_no_ability_use_it( $value ): void {
		$object = $this->register(
			'taxonomy',
			array(
				'show_in_abilities' => true,
				'allowed_abilities' => $value,
			)
		);

		$this->assertSame( array(), $object->allowed_abilities, 'The value should become an empty list.' );
		$this->assertFalse( $this->is_exposed( 'taxonomy', self::NAME, 'acme/query' ), 'The taxonomy should not be exposed to an ability.' );
	}

	/**
	 * The helpers read the object at each call, and only an exact `true` passes the gate, so
	 * values set after registration are held to the same rule.
	 *
	 * @ticket 66844
	 * @dataProvider data_kinds
	 *
	 * @param string $kind The kind: `post_type` or `taxonomy`.
	 */
	public function test_values_changed_after_registration_follow_the_same_rule( string $kind ): void {
		$object = $this->register( $kind, array( 'show_in_abilities' => true ) );

		$object->allowed_abilities = 'acme/query';
		$this->assertFalse( $this->is_exposed( $kind, self::NAME, 'acme/query' ), 'A list changed to a string should let no ability use the object.' );

		$object->allowed_abilities = array( 'acme/query' );
		$this->assertTrue( $this->is_exposed( $kind, self::NAME, 'acme/query' ), 'A list set after registration should apply.' );
		$this->assertFalse( $this->is_exposed( $kind, self::NAME, 'acme/update' ), 'A list set after registration should limit the abilities.' );

		$object->show_in_abilities = array( 'readonly' => true );
		$this->assertFalse( $this->is_exposed( $kind, self::NAME ), 'A non-empty array should not pass the gate.' );
		$this->assertNotContains( self::NAME, $this->get_for_ability( $kind, 'acme/query' ), 'A non-empty array should not list the object.' );

		$object->show_in_abilities = 1;
		$this->assertFalse( $this->is_exposed( $kind, self::NAME ), 'A truthy value other than true should not pass the gate.' );
	}

	/**
	 * Extenders add their ability to an existing post type with the `register_post_type_args`
	 * filter, or take the post type over from the other abilities.
	 *
	 * @ticket 66844
	 */
	public function test_post_type_args_filter_can_limit_a_core_post_type(): void {
		$this->assertContains( 'page', wp_get_post_types_for_ability( 'core/content-update' ), 'Precondition: pages should be listed for any ability.' );

		add_filter(
			'register_post_type_args',
			static function ( array $args, string $post_type ): array {
				if ( 'page' === $post_type ) {
					$args['allowed_abilities'] = array( 'core/content-query', 'acme/page-builder' );
				}

				return $args;
			},
			10,
			2
		);
		$this->reset_post_types();

		$this->assertSame( array( 'core/content-query', 'acme/page-builder' ), get_post_type_object( 'page' )->allowed_abilities, 'The filter should set the list.' );
		$this->assertContains( 'page', wp_get_post_types_for_ability( 'acme/page-builder' ), 'Pages should be listed for the added ability.' );
		$this->assertContains( 'page', wp_get_post_types_for_ability( 'core/content-query' ), 'Pages should be listed for the kept ability.' );
		$this->assertNotContains( 'page', wp_get_post_types_for_ability( 'core/content-update' ), 'Pages should not be listed for the left out ability.' );
		$this->assertContains( 'post', wp_get_post_types_for_ability( 'core/content-update' ), 'Posts should keep every ability.' );
	}

	/**
	 * Extenders limit an existing taxonomy with the `register_taxonomy_args` filter.
	 *
	 * @ticket 66844
	 */
	public function test_taxonomy_args_filter_can_limit_a_taxonomy(): void {
		add_filter(
			'register_taxonomy_args',
			static function ( array $args, string $taxonomy ): array {
				if ( self::NAME === $taxonomy ) {
					$args['allowed_abilities'] = array( 'acme/term-query' );
				}

				return $args;
			},
			10,
			2
		);

		$this->register( 'taxonomy', array( 'show_in_abilities' => true ) );

		$this->assertSame( array( self::NAME ), array_values( array_intersect( array( self::NAME ), wp_get_taxonomies_for_ability( 'acme/term-query' ) ) ), 'The taxonomy should be listed for the added ability.' );
		$this->assertNotContains( self::NAME, wp_get_taxonomies_for_ability( 'core/terms-query' ), 'The taxonomy should not be listed for another ability.' );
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
		$this->assertSameSets( array_values( get_taxonomies( array( 'show_in_abilities' => true ) ) ), $taxonomies, 'Every taxonomy exposed without a list should be listed.' );
	}

	/**
	 * A taxonomy is not exposed to abilities by default.
	 *
	 * @ticket 66844
	 */
	public function test_taxonomy_is_not_exposed_by_default(): void {
		$taxonomy = $this->register( 'taxonomy', array() );

		$this->assertFalse( $taxonomy->show_in_abilities, 'The gate should default to false.' );
		$this->assertNull( $taxonomy->allowed_abilities, 'The list should default to null.' );
		$this->assertFalse( wp_is_taxonomy_exposed_to_abilities( self::NAME ), 'The taxonomy should not pass the gate.' );
	}
}
