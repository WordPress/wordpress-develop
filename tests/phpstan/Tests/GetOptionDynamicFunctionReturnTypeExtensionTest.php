<?php
/**
 * Tests for GetOptionDynamicFunctionReturnTypeExtension.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan\Tests;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\TypeInferenceTestCase;
use PHPStan\Type\ErrorType;
use PHPStan\Type\MixedType;
use WordPress\PHPStan\GetOptionDynamicFunctionReturnTypeExtension;

/**
 * Checks the type PHPStan infers for `get_option()` against the `assertType()`
 * calls in the fixture, and checks that the map of read types keeps up with
 * the options core sanitizes and registers.
 */
final class GetOptionDynamicFunctionReturnTypeExtensionTest extends TypeInferenceTestCase {

	/**
	 * Gathers the assertions from the fixture.
	 *
	 * @return iterable<string, mixed[]>
	 */
	public function data_file_asserts(): iterable {
		yield from self::gatherAssertTypes( __DIR__ . '/data/get-option.php' );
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
	 * Tests that every option `sanitize_option()` handles is either mapped or deliberately excluded.
	 *
	 * The map is maintained by hand, since the type an option is read back as
	 * depends on more than its sanitization: on the database returning strings,
	 * on the caches, and on the callbacks core hooks onto the option's filters.
	 * This catches an option being added to `sanitize_option()` without the map
	 * being updated to match.
	 */
	public function test_read_types_cover_sanitize_option(): void {
		$function = self::find_function( 'formatting.php', 'sanitize_option' );

		$switch = ( new NodeFinder() )->findFirstInstanceOf( $function, Switch_::class );
		$this->assertInstanceOf( Switch_::class, $switch, 'The switch statement of sanitize_option() was not found.' );

		$options = array();
		foreach ( $switch->cases as $case ) {
			$this->assertInstanceOf( Case_::class, $case );
			$this->assertInstanceOf( String_::class, $case->cond, 'Each case of sanitize_option() is expected to name an option.' );
			$options[] = $case->cond->value;
		}

		$this->assertNotEmpty( $options );
		$this->assert_options_covered( $options, 'sanitize_option()' );

		// An excluded option has to still be sanitized, or the exclusion is stale.
		$this->assertSame(
			array(),
			array_values( array_diff( GetOptionDynamicFunctionReturnTypeExtension::EXCLUDED_OPTIONS, $options ) ),
			'These excluded options are no longer handled by sanitize_option().'
		);
	}

	/**
	 * Tests that every setting `register_initial_settings()` registers is mapped.
	 */
	public function test_read_types_cover_register_initial_settings(): void {
		$function = self::find_function( 'option.php', 'register_initial_settings' );

		$calls = ( new NodeFinder() )->find(
			$function,
			static function ( Node $node ): bool {
				return $node instanceof FuncCall
					&& $node->name instanceof Name
					&& 'register_setting' === $node->name->toString();
			}
		);

		$options = array();
		foreach ( $calls as $call ) {
			$this->assertInstanceOf( FuncCall::class, $call );
			$args = $call->getArgs();
			$this->assertArrayHasKey( 1, $args );
			$this->assertInstanceOf( String_::class, $args[1]->value, 'Each setting is expected to be registered by a literal name.' );
			$options[] = $args[1]->value->value;
		}

		$this->assertNotEmpty( $options );
		$this->assert_options_covered( $options, 'register_initial_settings()' );
	}

	/**
	 * Tests that each type in the map is one PHPStan can read, and is narrower than `mixed`.
	 */
	public function test_read_types_resolve(): void {
		$resolver = self::getContainer()->getByType( TypeStringResolver::class );

		foreach ( GetOptionDynamicFunctionReturnTypeExtension::READ_TYPES as $option => $type_string ) {
			$type = $resolver->resolve( $type_string );
			$this->assertNotInstanceOf( ErrorType::class, $type, "The type of {$option} does not resolve." );
			$this->assertNotInstanceOf( MixedType::class, $type, "The type of {$option} is mixed." );
		}
	}

	/**
	 * Asserts that each option is either mapped or deliberately excluded.
	 *
	 * @param string[] $options Option names.
	 * @param string   $source  Where the option names come from, for the failure message.
	 */
	private function assert_options_covered( array $options, string $source ): void {
		$missing = array_values(
			array_diff(
				$options,
				array_keys( GetOptionDynamicFunctionReturnTypeExtension::READ_TYPES ),
				GetOptionDynamicFunctionReturnTypeExtension::EXCLUDED_OPTIONS
			)
		);

		$this->assertSame(
			array(),
			$missing,
			"These options handled by {$source} are missing from GetOptionDynamicFunctionReturnTypeExtension::READ_TYPES."
		);
	}

	/**
	 * Parses a file in `src/wp-includes` and finds the declaration of a function in it.
	 *
	 * @param string $file          File name, relative to `src/wp-includes`.
	 * @param string $function_name Function name.
	 * @return Function_ Function declaration.
	 */
	private static function find_function( string $file, string $function_name ): Function_ {
		$code = file_get_contents( dirname( __DIR__, 3 ) . '/src/wp-includes/' . $file );
		self::assertIsString( $code );

		$stmts = ( new ParserFactory() )->createForHostVersion()->parse( $code );
		self::assertIsArray( $stmts );

		$function = ( new NodeFinder() )->findFirst(
			$stmts,
			static function ( Node $node ) use ( $function_name ): bool {
				return $node instanceof Function_ && $function_name === $node->name->toString();
			}
		);
		self::assertInstanceOf( Function_::class, $function, "{$function_name}() was not found in {$file}." );

		return $function;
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
