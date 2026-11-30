<?php
/**
 * Tests for RestRequestParamExpressionTypeResolverExtension.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan\Tests;

use PHPStan\Testing\TypeInferenceTestCase;

/**
 * Checks the type PHPStan infers for the parameters of a REST request against the
 * `assertType()` calls in the fixtures.
 */
final class RestRequestParamExpressionTypeResolverExtensionTest extends TypeInferenceTestCase {

	/**
	 * Gathers the assertions from the fixtures.
	 *
	 * @return iterable<string, mixed[]>
	 */
	public function data_file_asserts(): iterable {
		yield from self::gatherAssertTypes( __DIR__ . '/data/RestRequestParamsTestController.php' );
		yield from self::gatherAssertTypes( __DIR__ . '/data/RestRequestParamsSubclasses.php' );
	}

	/**
	 * @dataProvider data_file_asserts
	 *
	 * @param string $assert_type Kind of assertion.
	 * @param string $file        Fixture file.
	 * @param mixed  ...$args     Assertion arguments.
	 */
	public function test_file_asserts( string $assert_type, string $file, ...$args ): void {
		$this->assertFileAsserts( $assert_type, $file, ...$args );
	}

	/**
	 * Returns the configuration registering the extension.
	 *
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array {
		return array( __DIR__ . '/tests.neon' );
	}
}
