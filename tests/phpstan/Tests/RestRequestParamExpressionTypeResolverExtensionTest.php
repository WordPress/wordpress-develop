<?php
/**
 * Tests for RestRequestParamExpressionTypeResolverExtension.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan\Tests;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Testing\TypeInferenceTestCase;
use WordPress\PHPStan\RestRouteArgsResolver;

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
	 * Tests that the classes bound to a property are dependencies of the methods typed from them.
	 *
	 * The autosave controller's args come from the schema of whichever controller
	 * its `$parent_controller` is, so the result cache has to analyze it again when
	 * that controller changes.
	 */
	public function test_dependency_classes_include_bound_classes(): void {
		$resolver = self::getContainer()->getByType( RestRouteArgsResolver::class );
		// The fixtures are excluded from the analysis of these tests, so their classes are named in strings.
		$class = self::createReflectionProvider()->getClass( 'WordPress\PHPStan\Tests\data\RestRequestParamsAutosaveLikeController' );

		$names = array_map(
			static fn ( ClassReflection $dependency ): string => $dependency->getName(),
			$resolver->getDependencyClasses( $class, 'create_item' )
		);

		$this->assertContains( 'WordPress\PHPStan\Tests\data\RestRequestParamsPostsLikeController', $names );
		$this->assertContains( 'WordPress\PHPStan\Tests\data\RestRequestParamsOtherPostsLikeController', $names );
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
