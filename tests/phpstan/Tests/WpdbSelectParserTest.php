<?php
/**
 * Tests for WpdbSelectParser.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan\Tests;

use PHPUnit\Framework\TestCase;
use WordPress\PHPStan\WpdbSchema;
use WordPress\PHPStan\WpdbSelectParser;

/**
 * Checks what the fixtures of `WpdbQueryDynamicMethodReturnTypeExtensionTest` cannot hold.
 */
final class WpdbSelectParserTest extends TestCase {

	/**
	 * Tests that a clause after a string too long for PCRE is not missed.
	 */
	public function test_parse_long_string(): void {
		$parser = new WpdbSelectParser( new WpdbSchema( __DIR__ . '/data/wpdb-schema.php' ), true );
		$title  = str_repeat( 'a', 100000 );

		$this->assertNotNull( $parser->parse( "SELECT ID FROM {wpdb:posts} WHERE post_title = 'a'" ) );
		$this->assertNull( $parser->parse( "SELECT ID FROM {wpdb:posts} WHERE post_title = '$title' UNION SELECT post_title FROM {wpdb:posts}" ) );
	}
}
