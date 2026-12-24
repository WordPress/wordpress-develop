<?php
/**
 * Tests for WP_AI_Client_Cache.
 *
 * @group ai-client
 * @covers WP_AI_Client_Cache
 */
class Ai_Client_WpAiClientCache_Test extends WP_UnitTestCase {

	/**
	 * Cache instance under test.
	 *
	 * @var WP_AI_Client_Cache
	 */
	private $cache;

	/**
	 * Sets up a fresh cache instance before each test.
	 */
	public function set_up() {
		parent::set_up();
		$this->cache = new WP_AI_Client_Cache();
	}

	/**
	 * Test that the cache implements the scoped PSR-16 CacheInterface.
	 *
	 * @ticket 64591
	 */
	public function test_implements_cache_interface() {
		$this->assertInstanceOf(
			WordPress\AiClientDependencies\Psr\SimpleCache\CacheInterface::class,
			$this->cache
		);
	}

	/**
	 * Test that get returns default value on cache miss.
	 *
	 * @ticket 64591
	 */
	public function test_get_returns_default_on_miss() {
		$this->assertNull( $this->cache->get( 'nonexistent' ) );
		$this->assertSame( 'fallback', $this->cache->get( 'nonexistent', 'fallback' ) );
	}

	/**
	 * Test set and get round-trip.
	 *
	 * @ticket 64591
	 */
	public function test_set_and_get() {
		$this->assertTrue( $this->cache->set( 'key1', 'value1' ) );
		$this->assertSame( 'value1', $this->cache->get( 'key1' ) );
	}

	/**
	 * Test delete removes cached item.
	 *
	 * @ticket 64591
	 */
	public function test_delete() {
		$this->cache->set( 'key1', 'value1' );
		$this->assertTrue( $this->cache->delete( 'key1' ) );
		$this->assertNull( $this->cache->get( 'key1' ) );
	}

	/**
	 * Test has returns false on cache miss.
	 *
	 * @ticket 64591
	 */
	public function test_has_returns_false_on_miss() {
		$this->assertFalse( $this->cache->has( 'nonexistent' ) );
	}

	/**
	 * Test has returns true on cache hit.
	 *
	 * @ticket 64591
	 */
	public function test_has_returns_true_on_hit() {
		$this->cache->set( 'key1', 'value1' );
		$this->assertTrue( $this->cache->has( 'key1' ) );
	}

	/**
	 * Test getMultiple returns values and defaults.
	 *
	 * @ticket 64591
	 */
	public function test_get_multiple() {
		$this->cache->set( 'key1', 'value1' );
		$this->cache->set( 'key2', 'value2' );

		$result = $this->cache->getMultiple( array( 'key1', 'key2', 'key3' ), 'default' );

		$this->assertSame( 'value1', $result['key1'] );
		$this->assertSame( 'value2', $result['key2'] );
		$this->assertSame( 'default', $result['key3'] );
	}

	/**
	 * Test setMultiple stores multiple values.
	 *
	 * @ticket 64591
	 */
	public function test_set_multiple() {
		$this->assertTrue(
			$this->cache->setMultiple(
				array(
					'key1' => 'value1',
					'key2' => 'value2',
				)
			)
		);

		$this->assertSame( 'value1', $this->cache->get( 'key1' ) );
		$this->assertSame( 'value2', $this->cache->get( 'key2' ) );
	}

	/**
	 * Test deleteMultiple removes multiple items.
	 *
	 * @ticket 64591
	 */
	public function test_delete_multiple() {
		$this->cache->set( 'key1', 'value1' );
		$this->cache->set( 'key2', 'value2' );

		$this->assertTrue( $this->cache->deleteMultiple( array( 'key1', 'key2' ) ) );
		$this->assertNull( $this->cache->get( 'key1' ) );
		$this->assertNull( $this->cache->get( 'key2' ) );
	}

	/**
	 * Test clear flushes the cache group.
	 *
	 * @ticket 64591
	 */
	public function test_clear() {
		$this->cache->set( 'key1', 'value1' );

		// WordPress default object cache supports flush_group.
		$result = $this->cache->clear();

		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			$this->assertTrue( $result );
			$this->assertNull( $this->cache->get( 'key1' ) );
		} else {
			$this->assertFalse( $result );
		}
	}

	/**
	 * Test that get returns a stored false value instead of the default.
	 *
	 * @ticket 64591
	 */
	public function test_get_returns_stored_false() {
		$this->cache->set( 'key_false', false );
		$this->assertFalse( $this->cache->get( 'key_false', 'default' ) );
	}

	/**
	 * Test that get returns a stored null value instead of the default.
	 *
	 * @ticket 64591
	 */
	public function test_get_returns_stored_null() {
		$this->cache->set( 'key_null', null );
		$this->assertNull( $this->cache->get( 'key_null', 'default' ) );
	}

	/**
	 * Test that getMultiple returns a stored false value instead of the default.
	 *
	 * @ticket 64591
	 */
	public function test_get_multiple_returns_stored_false() {
		$this->cache->set( 'key_false', false );

		$result = $this->cache->getMultiple( array( 'key_false' ), 'default' );

		$this->assertFalse( $result['key_false'] );
	}

	/**
	 * Test that getMultiple returns a stored null value instead of the default.
	 *
	 * @ticket 64591
	 */
	public function test_get_multiple_returns_stored_null() {
		$this->cache->set( 'key_null', null );

		$result = $this->cache->getMultiple( array( 'key_null' ), 'default' );

		$this->assertNull( $result['key_null'] );
	}

	/**
	 * Test set with integer TTL.
	 *
	 * @ticket 64591
	 */
	public function test_ttl_with_integer() {
		$this->assertTrue( $this->cache->set( 'key1', 'value1', 3600 ) );
		$this->assertSame( 'value1', $this->cache->get( 'key1' ) );
	}

	/**
	 * Test set with DateInterval TTL.
	 *
	 * @ticket 64591
	 */
	public function test_ttl_with_date_interval() {
		$ttl = new DateInterval( 'PT1H' );
		$this->assertTrue( $this->cache->set( 'key1', 'value1', $ttl ) );
		$this->assertSame( 'value1', $this->cache->get( 'key1' ) );
	}

	/**
	 * Tests that a zero or negative TTL does not store the item, as PSR-16 treats it as already expired.
	 *
	 * @ticket 67239
	 *
	 * @dataProvider data_expired_ttls
	 *
	 * @param int|DateInterval $ttl An expired TTL.
	 */
	public function test_set_with_expired_ttl_does_not_store_the_item( $ttl ) {
		$this->assertTrue( $this->cache->set( 'key1', 'value1', $ttl ) );
		$this->assertFalse( $this->cache->has( 'key1' ) );
		$this->assertNull( $this->cache->get( 'key1' ) );
	}

	/**
	 * Tests that a zero or negative TTL deletes an item that is already cached.
	 *
	 * @ticket 67239
	 *
	 * @dataProvider data_expired_ttls
	 *
	 * @param int|DateInterval $ttl An expired TTL.
	 */
	public function test_set_with_expired_ttl_deletes_an_existing_item( $ttl ) {
		$this->cache->set( 'key1', 'old value' );

		$this->assertTrue( $this->cache->set( 'key1', 'new value', $ttl ) );
		$this->assertFalse( $this->cache->has( 'key1' ) );
	}

	/**
	 * Tests that a zero or negative TTL in setMultiple() deletes the items instead of storing them.
	 *
	 * @ticket 67239
	 *
	 * @dataProvider data_expired_ttls
	 *
	 * @param int|DateInterval $ttl An expired TTL.
	 */
	public function test_set_multiple_with_expired_ttl_does_not_store_the_items( $ttl ) {
		$this->cache->set( 'key1', 'old value' );

		$this->assertTrue(
			$this->cache->setMultiple(
				array(
					'key1' => 'value1',
					'key2' => 'value2',
				),
				$ttl
			)
		);
		$this->assertSame(
			array(
				'key1' => null,
				'key2' => null,
			),
			$this->cache->getMultiple( array( 'key1', 'key2' ) )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: int|DateInterval}>
	 */
	public function data_expired_ttls() {
		$negative_interval         = new DateInterval( 'PT1H' );
		$negative_interval->invert = 1;

		return array(
			'zero'                  => array( 0 ),
			'negative integer'      => array( -10 ),
			'zero DateInterval'     => array( new DateInterval( 'PT0S' ) ),
			'negative DateInterval' => array( $negative_interval ),
		);
	}

	/**
	 * Tests that deleting a key that is not cached succeeds, as PSR-16 only reports errors as failures.
	 *
	 * @ticket 67239
	 */
	public function test_delete_returns_true_for_a_missing_key() {
		$this->assertTrue( $this->cache->delete( 'missing_key' ) );
	}

	/**
	 * Tests that deleting keys that are not all cached succeeds.
	 *
	 * @ticket 67239
	 */
	public function test_delete_multiple_returns_true_for_missing_keys() {
		$this->cache->set( 'key1', 'value1' );

		$this->assertTrue( $this->cache->deleteMultiple( array( 'key1', 'missing_key' ) ) );
		$this->assertFalse( $this->cache->has( 'key1' ) );
	}

	/**
	 * Test that the cache group filter is respected.
	 *
	 * @ticket 65127
	 */
	public function test_cache_group_filter_is_respected() {
		add_filter(
			'wp_ai_client_cache_group',
			function ( $group ) {
				return 'wp_ai_client_tests_group';
			}
		);

		$set = $this->cache->set( 'ai_test_key', 'ai_value', 3600 );
		$this->assertTrue( $set );

		$value = wp_cache_get( 'ai_test_key', 'wp_ai_client_tests_group' );
		$this->assertSame( 'ai_value', $value );
	}

	/**
	 * Test that a non-string cache group filter value is cast to string.
	 *
	 * @ticket 65127
	 */
	public function test_cache_group_filter_returns_non_string() {
		add_filter(
			'wp_ai_client_cache_group',
			function ( $group ) {
				return 12345;
			}
		);

		$set = $this->cache->set( 'ai_test_key', 'ai_value', 3600 );
		$this->assertTrue( $set );

		$value = wp_cache_get( 'ai_test_key', '12345' );
		$this->assertSame( 'ai_value', $value );
	}
}
