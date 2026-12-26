<?php
/**
 * PHPStan dynamic return type extension that types the return value of
 * `wp_slash()` from the value passed, keeping the shape of an array.
 *
 * For example, given an `array{ID?: int, post_title: string}`, PHPStan will infer
 * that the call returns the same shape, rather than an `array<int|string>`.
 *
 * PHPDoc has no syntax for an array with the keys of another and each of its
 * values transformed, so the `@phpstan-return` tag of `wp_slash()` can only
 * describe the type of all of the values together. It still applies wherever this
 * extension is not registered.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\Accessory\AccessoryNonFalsyStringType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicFunctionReturnTypeExtension;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\UnionType;

/**
 * Resolves the return type of `wp_slash()` from the type of its argument.
 */
class WpSlashDynamicFunctionReturnTypeExtension implements DynamicFunctionReturnTypeExtension {

	/**
	 * How many levels of nested arrays are slashed.
	 *
	 * A type alias that refers to itself is nested without end. An array nested any
	 * deeper keeps its type, which is only inaccurate for a literal string in it.
	 */
	private const MAX_DEPTH = 5;

	/**
	 * Determines whether this extension applies to the given function.
	 *
	 * @param FunctionReflection $functionReflection Function being analyzed.
	 * @return bool
	 */
	public function isFunctionSupported( FunctionReflection $functionReflection ): bool {
		return 'wp_slash' === $functionReflection->getName();
	}

	/**
	 * Resolves the return type of the call from the type of the value passed.
	 *
	 * @link https://developer.wordpress.org/reference/functions/wp_slash/
	 *
	 * @param FunctionReflection $functionReflection Function being analyzed.
	 * @param FuncCall           $functionCall       The function call node.
	 * @param Scope              $scope              Analysis scope.
	 * @return Type|null The type, or null to use the one the function declares.
	 */
	public function getTypeFromFunctionCall( FunctionReflection $functionReflection, FuncCall $functionCall, Scope $scope ): ?Type {
		$args = $functionCall->getArgs();
		if ( ! isset( $args[0] ) || $args[0]->unpack ) {
			return null;
		}

		return $this->slash( $scope->getType( $args[0]->value ) );
	}

	/**
	 * Returns the type of a value of the given type once slashed.
	 *
	 * As in `wp_slash()`, strings are slashed, arrays have each of their values
	 * slashed, and anything else is left as it is.
	 *
	 * @param Type $type  Type of the value.
	 * @param int  $depth Optional. How many arrays the value is nested in. Default 0.
	 * @return Type
	 */
	private function slash( Type $type, int $depth = 0 ): Type {
		return TypeTraverser::map(
			$type,
			function ( Type $type, callable $traverse ) use ( $depth ): Type {
				if ( $type->isString()->no() && $type->isArray()->no() ) {
					return $type;
				}

				// What is returned is not the very value passed, so it is not known to be of the template type.
				if ( $type instanceof TemplateType ) {
					return $this->slash( $type->getBound(), $depth );
				}

				if ( $type instanceof UnionType ) {
					return $traverse( $type );
				}

				if ( $type->isArray()->yes() ) {
					if ( $depth >= self::MAX_DEPTH ) {
						return $type;
					}

					return $type->mapValueType( fn( Type $value_type ): Type => $this->slash( $value_type, $depth + 1 ) );
				}

				if ( $type->isString()->yes() ) {
					return $this->slash_string( $type );
				}

				// What remains may be a string or an array, such as mixed, a callable, or an iterable.
				return $type instanceof MixedType ? $type : new MixedType( true );
			}
		);
	}

	/**
	 * Returns the type of a string of the given type once slashed.
	 *
	 * @param Type $type Type of the string.
	 * @return Type
	 */
	private function slash_string( Type $type ): Type {
		$constant_strings = $type->getConstantStrings();
		if ( 1 === count( $constant_strings ) ) {
			return new ConstantStringType( addslashes( $constant_strings[0]->getValue() ) );
		}

		// A numeric string has no characters to slash.
		if ( $type->isNumericString()->yes() ) {
			return $type;
		}

		if ( $type->isNonFalsyString()->yes() ) {
			return new IntersectionType( array( new StringType(), new AccessoryNonFalsyStringType() ) );
		}

		if ( $type->isNonEmptyString()->yes() ) {
			return new IntersectionType( array( new StringType(), new AccessoryNonEmptyStringType() ) );
		}

		return new StringType();
	}
}
