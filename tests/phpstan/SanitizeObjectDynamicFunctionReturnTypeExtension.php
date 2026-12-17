<?php
/**
 * PHPStan dynamic return type extension that types the results of the functions
 * which sanitize every field of a post, term, or bookmark.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicFunctionReturnTypeExtension;
use PHPStan\Type\ObjectShapeType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\UnionType;

/**
 * Types the results of `sanitize_post()`, `sanitize_term()`, `sanitize_category()`,
 * and `sanitize_bookmark()` from the post, term, or bookmark passed in.
 *
 * For example, given a row from the database:
 *
 *     $post = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $wpdb->posts WHERE ID = %d", $id ) );
 *     $post = sanitize_post( $post, 'raw' );
 *
 * PHPStan will infer `object{ ID: int, post_author: decimal-int-string, ..., filter: 'raw' }&stdClass`
 * rather than `stdClass`, since the `'raw'` context casts `ID`, `post_parent`, and
 * `menu_order` to integers and leaves the other fields as they are.
 *
 * Each field is typed by the return type documented for the function which
 * sanitizes a single field, such as `sanitize_post_field()`, given the field's name,
 * its value, and the context. So what a field becomes is documented in one place.
 *
 * Only the `'raw'` context is typed. The other contexts pass every value through
 * filters, and for some fields through escaping, which the field functions do not
 * yet document precisely enough to type an object from. A post, term, or bookmark
 * which is not an object or array shape, like a `WP_Post` or a `stdClass` with
 * unknown properties, is also left with the declared return type.
 *
 * @phpstan-type Sanitize_Config array{
 *     field_function: non-empty-string,
 *     context_arg: int<0, max>,
 *     fields: list<non-empty-string>|null,
 *     sets_filter: bool,
 *     ensures_id: bool,
 *     skips_filtered: bool,
 * }
 */
class SanitizeObjectDynamicFunctionReturnTypeExtension implements DynamicFunctionReturnTypeExtension {

	/**
	 * The fields of a term which sanitize_term() sanitizes.
	 *
	 * @var list<non-empty-string>
	 */
	private const TERM_FIELDS = array( 'term_id', 'name', 'description', 'slug', 'count', 'parent', 'term_group', 'term_taxonomy_id', 'object_id' );

	/**
	 * How each function sanitizes its fields.
	 *
	 * - `field_function`: Function which sanitizes a single field.
	 * - `context_arg`:    Position of the context argument.
	 * - `fields`:         Fields sanitized if set, or null for every field, set or not.
	 * - `sets_filter`:    Whether the context is set as the `filter` field.
	 * - `ensures_id`:     Whether a missing `ID` is set to 0 before the fields are sanitized.
	 * - `skips_filtered`: Whether an object or array already sanitized in the context is returned unchanged.
	 *
	 * @phpstan-var array<non-empty-string, Sanitize_Config>
	 */
	private const FUNCTIONS = array(
		'sanitize_post'     => array(
			'field_function' => 'sanitize_post_field',
			'context_arg'    => 1,
			'fields'         => null,
			'sets_filter'    => true,
			'ensures_id'     => true,
			'skips_filtered' => true,
		),
		'sanitize_term'     => array(
			'field_function' => 'sanitize_term_field',
			'context_arg'    => 2,
			'fields'         => self::TERM_FIELDS,
			'sets_filter'    => true,
			'ensures_id'     => false,
			'skips_filtered' => false,
		),
		// Calls sanitize_term() with the 'category' taxonomy.
		'sanitize_category' => array(
			'field_function' => 'sanitize_term_field',
			'context_arg'    => 1,
			'fields'         => self::TERM_FIELDS,
			'sets_filter'    => true,
			'ensures_id'     => false,
			'skips_filtered' => false,
		),
		'sanitize_bookmark' => array(
			'field_function' => 'sanitize_bookmark_field',
			'context_arg'    => 1,
			'fields'         => array( 'link_id', 'link_url', 'link_name', 'link_image', 'link_target', 'link_category', 'link_description', 'link_visible', 'link_owner', 'link_rating', 'link_updated', 'link_rel', 'link_notes', 'link_rss' ),
			'sets_filter'    => false,
			'ensures_id'     => false,
			'skips_filtered' => false,
		),
	);

	/**
	 * The only context typed.
	 *
	 * @var string
	 */
	private const CONTEXT = 'raw';

	/**
	 * Reflection provider, for the field functions.
	 *
	 * @var ReflectionProvider
	 */
	private ReflectionProvider $reflection_provider;

	/**
	 * Constructor.
	 *
	 * @param ReflectionProvider $reflection_provider Reflection provider.
	 */
	public function __construct( ReflectionProvider $reflection_provider ) {
		$this->reflection_provider = $reflection_provider;
	}

	/**
	 * Determines whether this extension types the given function.
	 *
	 * @param FunctionReflection $functionReflection Function being analyzed.
	 * @return bool
	 */
	public function isFunctionSupported( FunctionReflection $functionReflection ): bool {
		return isset( self::FUNCTIONS[ $functionReflection->getName() ] );
	}

	/**
	 * Types the result of a call from the object or array passed in.
	 *
	 * @link https://developer.wordpress.org/reference/functions/sanitize_post/
	 * @link https://developer.wordpress.org/reference/functions/sanitize_term/
	 * @link https://developer.wordpress.org/reference/functions/sanitize_category/
	 * @link https://developer.wordpress.org/reference/functions/sanitize_bookmark/
	 *
	 * @param FunctionReflection $functionReflection Function being analyzed.
	 * @param FuncCall           $functionCall       The function call node.
	 * @param Scope              $scope              Analysis scope.
	 * @return Type|null Type, or null to use the declared return type.
	 */
	public function getTypeFromFunctionCall( FunctionReflection $functionReflection, FuncCall $functionCall, Scope $scope ): ?Type {
		$config = self::FUNCTIONS[ $functionReflection->getName() ] ?? null;
		$args   = $functionCall->getArgs();
		if ( null === $config || ! isset( $args[0], $args[ $config['context_arg'] ] ) ) {
			return null;
		}

		$context = $scope->getType( $args[ $config['context_arg'] ]->value )->getConstantStrings();
		if ( 1 !== count( $context ) || self::CONTEXT !== $context[0]->getValue() ) {
			return null;
		}

		$field_function_name = new Name( $config['field_function'] );
		if ( ! $this->reflection_provider->hasFunction( $field_function_name, null ) ) {
			return null;
		}
		$field_function = $this->reflection_provider->getFunction( $field_function_name, null );

		$type    = $scope->getType( $args[0]->value );
		$members = $type instanceof UnionType ? $type->getTypes() : array( $type );

		$types = array();
		foreach ( $members as $member ) {
			$sanitized = $this->sanitize( $member, $config, $field_function );
			if ( null === $sanitized ) {
				return null;
			}
			$types[] = $sanitized;
		}

		return TypeCombinator::union( ...$types );
	}

	/**
	 * Types an object or array shape after each of its fields is sanitized.
	 *
	 * @param Type               $type           Type, which is not a union.
	 * @param FunctionReflection $field_function Function which sanitizes one field.
	 * @return Type|null Type, or null if it is not an object or array shape.
	 *
	 * @phpstan-param Sanitize_Config $config How the fields are sanitized.
	 */
	private function sanitize( Type $type, array $config, FunctionReflection $field_function ): ?Type {
		if ( $type->isConstantArray()->yes() ) {
			$array    = $type->getConstantArrays()[0];
			$fields   = array();
			$optional = array();
			foreach ( $array->getKeyTypes() as $i => $key ) {
				$name            = (string) $key->getValue();
				$fields[ $name ] = $array->getValueTypes()[ $i ];
				if ( $array->isOptionalKey( $i ) ) {
					$optional[ $name ] = true;
				}
			}

			$sanitized = $this->sanitize_fields( $fields, $optional, $config, $field_function );
			if ( null === $sanitized ) {
				return $type;
			}

			$builder = ConstantArrayTypeBuilder::createEmpty();
			foreach ( $sanitized['fields'] as $name => $value ) {
				$builder->setOffsetValueType( ( new ConstantStringType( $name ) )->toArrayKey(), $value, isset( $sanitized['optional'][ $name ] ) );
			}
			$array = $builder->getArray();

			return $sanitized['maybe_unchanged'] ? TypeCombinator::union( $type, $array ) : $array;
		}

		if ( ! $type->isObject()->yes() ) {
			return null;
		}

		// An object shape is usually intersected with stdClass, which the traversal keeps.
		$found  = false;
		$result = TypeTraverser::map(
			$type,
			function ( Type $type, callable $traverse ) use ( &$found, $config, $field_function ): Type {
				if ( ! $type instanceof ObjectShapeType ) {
					return $traverse( $type );
				}
				$found = true;

				$fields = array();
				foreach ( $type->getProperties() as $name => $value ) {
					$fields[ (string) $name ] = $value;
				}
				$optional = array();
				foreach ( $type->getOptionalProperties() as $name ) {
					$optional[ (string) $name ] = true;
				}
				$sanitized = $this->sanitize_fields( $fields, $optional, $config, $field_function );
				if ( null === $sanitized ) {
					return $type;
				}

				$object = new ObjectShapeType( $sanitized['fields'], array_keys( $sanitized['optional'] ) );
				return $sanitized['maybe_unchanged'] ? TypeCombinator::union( $type, $object ) : $object;
			}
		);

		return $found ? $result : null;
	}

	/**
	 * Types the fields of an object or array after each is sanitized.
	 *
	 * @param array<string, Type> $fields         Field types, by name.
	 * @param array<string, true> $optional       Names of the optional fields.
	 * @param FunctionReflection  $field_function Function which sanitizes one field.
	 * @return array{ fields: array<string, Type>, optional: array<string, true>, maybe_unchanged: bool }|null {
	 *     Sanitized fields, or null if they are returned unchanged.
	 *
	 *     @type array<string, Type> $fields          Field types, by name.
	 *     @type array<string, true> $optional        Names of the optional fields.
	 *     @type bool                $maybe_unchanged Whether the fields may be returned unchanged instead.
	 * }
	 *
	 * @phpstan-param Sanitize_Config $config How the fields are sanitized.
	 */
	private function sanitize_fields( array $fields, array $optional, array $config, FunctionReflection $field_function ): ?array {
		$context = new ConstantStringType( self::CONTEXT );

		// sanitize_post() returns a post already sanitized in the context unchanged.
		$maybe_unchanged = false;
		if ( $config['skips_filtered'] && isset( $fields['filter'] ) ) {
			if ( $context->isSuperTypeOf( $fields['filter'] )->yes() && ! isset( $optional['filter'] ) ) {
				return null;
			}
			$maybe_unchanged = ! $fields['filter']->isSuperTypeOf( $context )->no();
		}

		if ( $config['ensures_id'] && ( ! isset( $fields['ID'] ) || isset( $optional['ID'] ) ) ) {
			$zero         = new ConstantStringType( '0' );
			$fields['ID'] = isset( $fields['ID'] ) ? TypeCombinator::union( $fields['ID'], $zero ) : $zero;
			unset( $optional['ID'] );
		}

		foreach ( $fields as $name => $value ) {
			if ( null === $config['fields'] ) {
				$fields[ $name ] = $this->sanitize_field( $field_function, $name, $value );
				continue;
			}

			// Only a field which is set is sanitized.
			if ( ! in_array( $name, $config['fields'], true ) || $value->isNull()->yes() ) {
				continue;
			}
			$sanitized = $this->sanitize_field( $field_function, $name, TypeCombinator::removeNull( $value ) );
			if ( $value->isNull()->maybe() ) {
				$sanitized = TypeCombinator::addNull( $sanitized );
			}
			$fields[ $name ] = $sanitized;
		}

		if ( $config['sets_filter'] ) {
			$fields['filter'] = $context;
			unset( $optional['filter'] );
		}

		return array(
			'fields'          => $fields,
			'optional'        => $optional,
			'maybe_unchanged' => $maybe_unchanged,
		);
	}

	/**
	 * Types a field after it is sanitized, from the return type of the field function.
	 *
	 * The function's `$field`, `$value`, and `$context` arguments are the field's name,
	 * its value, and the context. Its other arguments, like the ID, do not affect its
	 * return type, so they are given their declared types.
	 *
	 * @param FunctionReflection $field_function Function which sanitizes one field.
	 * @param string             $name           Field name.
	 * @param Type               $value          Field value.
	 * @return Type
	 */
	private function sanitize_field( FunctionReflection $field_function, string $name, Type $value ): Type {
		$variants = $field_function->getVariants();

		$arg_types = array();
		foreach ( $variants[0]->getParameters() as $parameter ) {
			switch ( $parameter->getName() ) {
				case 'field':
					$arg_types[] = new ConstantStringType( $name );
					break;
				case 'value':
					$arg_types[] = $value;
					break;
				case 'context':
					$arg_types[] = new ConstantStringType( self::CONTEXT );
					break;
				default:
					$arg_types[] = $parameter->getType();
			}
		}

		return ParametersAcceptorSelector::selectFromTypes( $arg_types, $variants, false )->getReturnType();
	}
}
