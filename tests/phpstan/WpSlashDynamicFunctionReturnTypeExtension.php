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
 * @link https://github.com/szepeviktor/phpstan-wordpress/blob/44fe496f0e7cae2c11301ddab64077de420321ff/src/WpSlashDynamicFunctionReturnTypeExtension.php Strings are typed as in szepeviktor/phpstan-wordpress, MIT license.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Type\Accessory\AccessoryNonFalsyStringType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\CallableType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicFunctionReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\IterableType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\UnionType;
use Traversable;

/**
 * Resolves the return type of `wp_slash()` from the type of its argument.
 */
class WpSlashDynamicFunctionReturnTypeExtension implements DynamicFunctionReturnTypeExtension {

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
	 * As in `wp_slash()`, strings are slashed, arrays have each of their values
	 * slashed, and anything else is left as it is. Slashing only changes the type of a
	 * literal string: any other type of string, such as `non-empty-string`, stays one.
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

		return TypeTraverser::map(
			$scope->getType( $args[0]->value ),
			static function ( Type $type, callable $traverse ): Type {
				if ( $type instanceof ConstantStringType ) {
					return new ConstantStringType( addslashes( $type->getValue() ) );
				}

				// Objects are not traversed, as the types they are generic over are not slashed.
				if ( $type->isString()->no() && $type->isArray()->no() ) {
					return $type;
				}

				// An iterable is either an array, which is slashed, or an object, which is not.
				if ( $type instanceof IterableType ) {
					$array   = new ArrayType( $type->getKeyType(), $type->getItemType() );
					$slashed = $traverse( $array );
					if ( $slashed === $array ) {
						return $type;
					}

					return TypeCombinator::union(
						$slashed,
						new GenericObjectType( Traversable::class, array( $type->getKeyType(), $type->getItemType() ) )
					);
				}

				/*
				 * A callable is either an object, which is not slashed, or the name of a function
				 * or method as a string or an array. A name with a namespace has backslashes to
				 * slash, and is then no longer callable.
				 */
				if ( $type instanceof CallableType ) {
					return TypeCombinator::union(
						TypeCombinator::intersect( $type, new ObjectWithoutClassType() ),
						new IntersectionType( array( new StringType(), new AccessoryNonFalsyStringType() ) ),
						new ArrayType( new IntegerType(), new UnionType( array( new ObjectWithoutClassType(), new StringType() ) ) )
					);
				}

				/*
				 * Traversing keeps everything about an array but the types of its values, and
				 * ends at a type alias that refers to itself. The key type of an array without
				 * a known shape is traversed as well, which only matters for literal keys that
				 * contain a character to slash.
				 */
				return $traverse( $type );
			}
		);
	}
}
