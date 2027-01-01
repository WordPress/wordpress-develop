<?php

/**
 * @group taxonomy
 */
class Tests_Term_WpTerm extends WP_UnitTestCase {
	protected static int $term_id;

	public function set_up() {
		parent::set_up();
		register_taxonomy( 'wptests_tax', 'post' );
	}

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		global $wpdb;

		register_taxonomy( 'wptests_tax', 'post' );

		// Ensure that there is a term with ID 1.
		if ( ! get_term( 1 ) ) {
			$wpdb->insert(
				$wpdb->terms,
				array(
					'term_id' => 1,
				)
			);

			$wpdb->insert(
				$wpdb->term_taxonomy,
				array(
					'term_id'  => 1,
					'taxonomy' => 'wptests_tax',
				)
			);

			clean_term_cache( 1, 'wptests_tax' );
		}

		self::$term_id = $factory->term->create( array( 'taxonomy' => 'wptests_tax' ) );
	}

	/**
	 * @ticket 37738
	 */
	public function test_get_instance_should_work_for_numeric_string() {
		$found = WP_Term::get_instance( (string) self::$term_id );

		$this->assertSame( self::$term_id, $found->term_id );
	}

	/**
	 * @ticket 37738
	 */
	public function test_get_instance_should_fail_for_negative_number() {
		$found = WP_Term::get_instance( -self::$term_id );

		$this->assertFalse( $found );
	}

	/**
	 * @ticket 37738
	 */
	public function test_get_instance_should_fail_for_non_numeric_string() {
		$found = WP_Term::get_instance( 'abc' );

		$this->assertFalse( $found );
	}

	/**
	 * @ticket 37738
	 */
	public function test_get_instance_should_succeed_for_float_that_is_equal_to_post_id() {
		$found = WP_Term::get_instance( 1.0 );

		$this->assertSame( 1, $found->term_id );
	}

	/**
	 * @ticket 40671
	 */
	public function test_get_instance_should_respect_taxonomy_when_term_id_is_found_in_cache() {
		global $wpdb;

		register_taxonomy( 'wptests_tax2', 'post' );

		// Ensure that cache is primed.
		WP_Term::get_instance( self::$term_id, 'wptests_tax' );

		$found = WP_Term::get_instance( self::$term_id, 'wptests_tax2' );
		$this->assertFalse( $found );
	}

	/**
	 * Tests that a cached value which cannot be used as a term is treated as a cache miss.
	 *
	 * @ticket 65962
	 *
	 * @dataProvider data_get_instance_treats_a_poisoned_cache_value_as_a_cache_miss
	 *
	 * @param mixed $cache_value Value to poison the object cache with.
	 */
	public function test_get_instance_treats_a_poisoned_cache_value_as_a_cache_miss( $cache_value ): void {
		wp_cache_set( self::$term_id, $cache_value, 'terms' );

		$num_queries = get_num_queries();

		$term = WP_Term::get_instance( self::$term_id );

		$this->assertInstanceOf( WP_Term::class, $term, 'A term object was not returned.' );
		$this->assertSame( self::$term_id, $term->term_id, 'The wrong term was returned.' );
		$this->assertSame( 'wptests_tax', $term->taxonomy, 'The term was returned without its taxonomy.' );
		$this->assertSame( $num_queries + 1, get_num_queries(), 'The term was not fetched from the database.' );
	}

	/**
	 * Tests that a poisoned cache value is treated as a miss when a taxonomy is given.
	 *
	 * The taxonomy comparison reads a property off whatever is cached, so the guard has to
	 * reject an unusable value before that point.
	 *
	 * @ticket 65962
	 *
	 * @dataProvider data_get_instance_treats_a_poisoned_cache_value_as_a_cache_miss
	 *
	 * @param mixed $cache_value Value to poison the object cache with.
	 */
	public function test_get_instance_treats_a_poisoned_cache_value_as_a_cache_miss_with_a_taxonomy( $cache_value ): void {
		wp_cache_set( self::$term_id, $cache_value, 'terms' );

		$term = WP_Term::get_instance( self::$term_id, 'wptests_tax' );

		$this->assertInstanceOf( WP_Term::class, $term, 'A term object was not returned.' );
		$this->assertSame( self::$term_id, $term->term_id, 'The wrong term was returned.' );
	}

	/**
	 * Tests that the refetched term replaces the poisoned cache value.
	 *
	 * Otherwise the poisoned value survives and every subsequent lookup queries the database again.
	 *
	 * @ticket 65962
	 *
	 * @dataProvider data_get_instance_treats_a_poisoned_cache_value_as_a_cache_miss
	 *
	 * @param mixed $cache_value Value to poison the object cache with.
	 */
	public function test_get_instance_replaces_a_poisoned_cache_value( $cache_value ): void {
		wp_cache_set( self::$term_id, $cache_value, 'terms' );

		// Prime the object cache, replacing the poisoned value.
		WP_Term::get_instance( self::$term_id );

		$num_queries = get_num_queries();

		$term = WP_Term::get_instance( self::$term_id );

		$this->assertInstanceOf( WP_Term::class, $term, 'A term object was not returned.' );
		$this->assertSame( self::$term_id, $term->term_id, 'The wrong term was returned.' );
		$this->assertSame( $num_queries, get_num_queries(), 'The database was queried again.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ mixed }>
	 */
	public static function data_get_instance_treats_a_poisoned_cache_value_as_a_cache_miss(): array {
		return array(
			'true'                       => array( true ),
			'a non-numeric string'       => array( 'not-a-term' ),
			'an array of term data'      => array(
				array(
					'term_id'  => 1,
					'taxonomy' => 'wptests_tax',
				),
			),
			'an object without term_id'  => array(
				(object) array(
					'taxonomy' => 'wptests_tax',
				),
			),
			'an object without taxonomy' => array(
				(object) array(
					'term_id' => 1,
				),
			),
			'a WP_Term without term_id'  => array( new WP_Term( new stdClass() ) ),
		);
	}

	/**
	 * Tests that `term_group` defaults to the integer 0 when the term data does not include it.
	 *
	 * @ticket 66739
	 *
	 * @covers WP_Term::__construct
	 *
	 * @dataProvider data_term_group
	 *
	 * @param object $data     Term data passed to the constructor.
	 * @param int    $expected Expected term group.
	 */
	public function test_term_group( object $data, int $expected ): void {
		$term = new WP_Term( $data );

		$this->assertSame( $expected, $term->term_group );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ 0: object, 1: int }>
	 */
	public static function data_term_group(): array {
		return array(
			'term data without term_group' => array( new stdClass(), 0 ),
			'term data with a term_group'  => array( (object) array( 'term_group' => 2 ), 2 ),
		);
	}

	/**
	 * Tests that a cache miss is not stored while cache addition is suspended.
	 *
	 * @ticket 66006
	 *
	 * @covers WP_Term::get_instance
	 */
	public function test_get_instance_does_not_cache_a_miss_while_cache_addition_is_suspended(): void {
		clean_term_cache( self::$term_id, 'wptests_tax' );
		$this->assertFalse( wp_cache_get( self::$term_id, 'terms' ), 'The term was cached before the test began.' );

		$suspend = wp_suspend_cache_addition();
		wp_suspend_cache_addition( true );

		$term = WP_Term::get_instance( self::$term_id, 'wptests_tax' );

		wp_suspend_cache_addition( $suspend );

		$this->assertInstanceOf( WP_Term::class, $term, 'A term object was not returned.' );
		$this->assertSame( self::$term_id, $term->term_id, 'The wrong term was returned.' );
		$this->assertFalse( wp_cache_get( self::$term_id, 'terms' ), 'The term was added to the cache.' );
	}

	/**
	 * Tests that a poisoned cache value is removed, and nothing is added in its place,
	 * while cache addition is suspended.
	 *
	 * @ticket 66006
	 *
	 * @covers WP_Term::get_instance
	 *
	 * @dataProvider data_get_instance_treats_a_poisoned_cache_value_as_a_cache_miss
	 *
	 * @param mixed $cache_value Value to poison the object cache with.
	 */
	public function test_get_instance_removes_a_poisoned_cache_value_while_cache_addition_is_suspended( $cache_value ): void {
		wp_cache_set( self::$term_id, $cache_value, 'terms' );

		$suspend = wp_suspend_cache_addition();
		wp_suspend_cache_addition( true );

		$term = WP_Term::get_instance( self::$term_id, 'wptests_tax' );

		wp_suspend_cache_addition( $suspend );

		$found = false;
		wp_cache_get( self::$term_id, 'terms', false, $found );

		$this->assertInstanceOf( WP_Term::class, $term, 'A term object was not returned.' );
		$this->assertSame( self::$term_id, $term->term_id, 'The wrong term was returned.' );
		$this->assertFalse( $found, 'The poisoned value is still cached, or the term was added to the cache.' );
	}

	/**
	 * Tests that a term cached under another taxonomy is left in the cache.
	 *
	 * It is a valid entry for that taxonomy, so it is not an unusable value to remove.
	 *
	 * @ticket 66006
	 *
	 * @covers WP_Term::get_instance
	 */
	public function test_get_instance_keeps_a_term_cached_under_another_taxonomy(): void {
		register_taxonomy( 'wptests_tax2', 'post' );

		// Prime the object cache.
		WP_Term::get_instance( self::$term_id, 'wptests_tax' );

		$this->assertFalse( WP_Term::get_instance( self::$term_id, 'wptests_tax2' ), 'A term was returned for the wrong taxonomy.' );

		$cached = wp_cache_get( self::$term_id, 'terms' );

		$this->assertIsObject( $cached, 'The cached term was removed.' );
		$this->assertSame( 'wptests_tax', $cached->taxonomy, 'The cached term was replaced.' );
	}
}
