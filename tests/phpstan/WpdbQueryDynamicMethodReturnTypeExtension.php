<?php
/**
 * PHPStan dynamic return type extension that types the results of the `wpdb`
 * query methods from the columns their query selects.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectShapeType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;

/**
 * Types the results of `wpdb::get_var()`, `get_row()`, `get_col()`, and
 * `get_results()` from the columns their query selects, and the result of
 * `query()` from the statement its query begins with.
 *
 * For example, given:
 *
 *     $post = $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_title FROM $wpdb->posts WHERE ID = %d", $id ) );
 *
 * PHPStan will infer `(object{ ID: decimal-int-string, post_title: string }&stdClass)|null`
 * rather than `stdClass|null`, with no need for an inline `@var` tag.
 *
 * The query's text comes from `WpdbQueryVisitor`, or from the query's type
 * when that is a constant string. `WpdbSelectParser` reads the columns from it,
 * typed from the core schema by `WpdbSchema`.
 *
 * The method's declared return type is kept, and refined: each `stdClass` row
 * in it becomes an object shape, each row array an array shape, and each
 * value the column's type. So the cases in which a method returns null or an
 * empty array, which depend on its arguments rather than the query, are as
 * declared. Where the columns are not known well enough to refine a type, it
 * is left as declared.
 *
 * This assumes `wpdb` itself, with mysqli, which returns every value as a
 * string or null. A drop-in replacing it could return other types. It also
 * assumes that a filter of the query does not change its columns, whether the
 * `query` filter, which `wpdb::query()` applies to every query, or one applied
 * to the query before the call.
 *
 * A `*` over a core table is expanded to the columns of the core schema only
 * with the `wpdbTablesMatchSchema` parameter, since a plugin may have added
 * columns to the table on a site. It is true for core, which is analyzed
 * against its own schema.
 *
 * The `wpdbTables` parameter declares the column types of other tables, like
 * those of plugins and themes, and of columns they add to core tables, such
 * as the `term_order` column which ordering plugins add to `terms`. A table
 * is named by its `wpdb` property or by its name after the prefix. A `*`
 * over a declared table is expanded to the columns declared, so each must be
 * declared, in order.
 *
 * @phpstan-type Column array{ name: string|null, type: Type, optional: bool }
 */
class WpdbQueryDynamicMethodReturnTypeExtension implements DynamicMethodReturnTypeExtension {

	/**
	 * Resolver for the column types, which are PHPDoc type strings.
	 *
	 * @var TypeStringResolver
	 */
	private TypeStringResolver $type_string_resolver;

	/**
	 * Schema of the known tables.
	 *
	 * @var WpdbSchema
	 */
	private WpdbSchema $schema;

	/**
	 * Parser for the select list of a query.
	 *
	 * @var WpdbSelectParser
	 */
	private WpdbSelectParser $parser;

	/**
	 * Resolved column types, keyed by PHPDoc type string.
	 *
	 * @var array<string, Type>
	 */
	private array $types = array();

	/**
	 * Constructor.
	 *
	 * @param TypeStringResolver                   $type_string_resolver Resolver for PHPDoc type strings.
	 * @param bool                                 $tables_match_schema  Whether the core tables have only the columns
	 *                                                                   of the core schema, so that a `*` over one of
	 *                                                                   them can be expanded. True for core itself,
	 *                                                                   but not where plugins may have added columns.
	 * @param array<string, array<string, string>> $tables               Tables of plugins and themes, and columns they
	 *                                                                   add to core tables, keyed by table name
	 *                                                                   without the prefix, each with the PHPDoc type
	 *                                                                   of each column, in order.
	 */
	public function __construct( TypeStringResolver $type_string_resolver, bool $tables_match_schema, array $tables ) {
		$this->type_string_resolver = $type_string_resolver;
		$this->schema               = new WpdbSchema( null, $tables );
		$this->parser               = new WpdbSelectParser( $this->schema, $tables_match_schema );
	}

	/**
	 * Gets the class whose methods this extension types.
	 *
	 * @return string
	 */
	public function getClass(): string {
		return 'wpdb';
	}

	/**
	 * Determines whether this extension types the given method.
	 *
	 * @param MethodReflection $methodReflection Method being analyzed.
	 * @return bool
	 */
	public function isMethodSupported( MethodReflection $methodReflection ): bool {
		return in_array( strtolower( $methodReflection->getName() ), WpdbQueryVisitor::METHODS, true );
	}

	/**
	 * Types the result of a query method call from its query.
	 *
	 * @link https://developer.wordpress.org/reference/classes/wpdb/query/
	 * @link https://developer.wordpress.org/reference/classes/wpdb/get_var/
	 * @link https://developer.wordpress.org/reference/classes/wpdb/get_row/
	 * @link https://developer.wordpress.org/reference/classes/wpdb/get_col/
	 * @link https://developer.wordpress.org/reference/classes/wpdb/get_results/
	 *
	 * @param MethodReflection        $methodReflection Method being analyzed.
	 * @param MethodCall              $methodCall       The method call node.
	 * @param Scope&DependencyTracker $scope            Analysis scope.
	 * @return Type|null Type, or null to use the declared return type.
	 */
	public function getTypeFromMethodCall( MethodReflection $methodReflection, MethodCall $methodCall, Scope $scope ): ?Type {
		$args = $methodCall->getArgs();
		if ( ! isset( $args[0] ) ) {
			return null;
		}

		$query     = null;
		$constants = $scope->getType( $args[0]->value )->getConstantStrings();
		if ( 1 === count( $constants ) ) {
			$query = $constants[0]->getValue();
		} else {
			$attribute = $methodCall->getAttribute( WpdbQueryVisitor::ATTRIBUTE );
			if ( is_string( $attribute ) ) {
				$query = $attribute;
			}
		}
		if ( null === $query ) {
			return null;
		}

		if ( 'query' === strtolower( $methodReflection->getName() ) ) {
			$is_ddl = self::is_ddl_query( $query );
			if ( null === $is_ddl ) {
				return null;
			}

			// The declared type is narrowed to the true or the number of rows, either of which can be false instead.
			$declared = ParametersAcceptorSelector::selectFromArgs( $scope, $args, $methodReflection->getVariants() )->getReturnType();
			$narrowed = TypeCombinator::remove( $declared, $is_ddl ? new IntegerType() : new ConstantBooleanType( true ) );
			return $narrowed->equals( $declared ) ? null : $narrowed;
		}

		// So that the file is analyzed again when the schema changes.
		$scope->trackFileDependency( $this->schema->get_schema_file() );

		$result = $this->parser->parse( $query );
		if ( null === $result || array() === $result['columns'] ) {
			return null;
		}

		$columns = array();
		foreach ( $result['columns'] as $column ) {
			$columns[] = array(
				'name'     => $column['name'],
				'type'     => $this->resolve_type( $column['type'] ),
				'optional' => $column['optional'],
			);
		}

		switch ( strtolower( $methodReflection->getName() ) ) {
			case 'get_var':
				$value = $this->get_positional_value_type( $columns, $result['complete'], $args[1]->value ?? null, $scope );
				return null !== $value ? TypeCombinator::addNull( $value ) : null;

			case 'get_col':
				$value = $this->get_positional_value_type( $columns, $result['complete'], $args[1]->value ?? null, $scope );
				return null !== $value ? TypeCombinator::intersect( new ArrayType( new IntegerType(), $value ), new AccessoryArrayListType() ) : null;

			default:
				/*
				 * For an `$output` of more than one value, the declared conditional return type joins the row arrays of
				 * `ARRAY_A` and `ARRAY_N` into one `array<mixed>`, which could then only be refined as one or the other.
				 */
				if ( isset( $args[1] ) && 1 !== count( $scope->getType( $args[1]->value )->getConstantStrings() ) ) {
					return null;
				}

				$declared = ParametersAcceptorSelector::selectFromArgs( $scope, $args, $methodReflection->getVariants() )->getReturnType();
				$refined  = $this->refine_rows( $declared, $columns, $result['complete'] );
				return $refined->equals( $declared ) ? null : $refined;
		}
	}

	/**
	 * Determines whether `query()` returns true for a query, rather than the number of rows, from the statement it
	 * begins with.
	 *
	 * For `CREATE`, `ALTER`, `TRUNCATE`, and `DROP`, `query()` returns the result of `mysqli_query()`, which is
	 * true for these statements, other than for the few which give a result set, like `ALTER TABLE ... ANALYZE
	 * PARTITION`, for which it is a `mysqli_result`. That is left out, as the declared type leaves it out.
	 * For any other statement, it returns the number of rows affected or selected. On an error, it returns
	 * false before either. It tells the statements apart as this does, by the keyword at the start of the query.
	 *
	 * @param string $query Query, as reconstructed by `WpdbQueryVisitor`.
	 * @return bool|null Whether the query is one of those statements, or null if the start of the query is unknown.
	 */
	private static function is_ddl_query( string $query ): ?bool {
		$ddl_keywords = array( 'create', 'alter', 'truncate', 'drop' );

		// The text before the first placeholder, which is all that is known of the start of the query.
		$position = strpos( $query, '{' );
		$known    = (string) preg_replace( '/^\s*/', '', false === $position ? $query : substr( $query, 0, $position ) );

		if ( preg_match( '/^(?:' . implode( '|', $ddl_keywords ) . ')\s/i', $known ) ) {
			return true;
		}

		// Unknown text could begin the query, or complete one of the keywords, as in `DROP{?}`.
		if ( false !== $position ) {
			if ( '' === $known ) {
				return null;
			}
			foreach ( $ddl_keywords as $keyword ) {
				if ( 0 === stripos( $keyword, $known ) ) {
					return null;
				}
			}
		}

		return false;
	}

	/**
	 * Gets the type `get_var()` or `get_col()` returns for the value in a row.
	 *
	 * Both return null for an empty string as well as for SQL NULL, since `get_col()` uses `get_var()`.
	 *
	 * @param array[]                   $columns  Columns.
	 * @param bool                      $complete Whether the columns are all known.
	 * @param \PhpParser\Node\Expr|null $x        The column index argument, if any.
	 * @param Scope                     $scope    Analysis scope.
	 * @return Type|null Type, or null if unknown.
	 * @phpstan-param non-empty-list<Column> $columns
	 */
	private function get_positional_value_type( array $columns, bool $complete, ?\PhpParser\Node\Expr $x, Scope $scope ): ?Type {
		if ( ! self::are_positions_known( $columns, $complete ) ) {
			return null;
		}

		$types   = array();
		$indexes = array( 0 );
		if ( null !== $x ) {
			$indexes = array();
			foreach ( $scope->getType( $x )->getConstantScalarValues() as $value ) {
				if ( ! is_int( $value ) ) {
					return null;
				}
				$indexes[] = $value;
			}
			if ( array() === $indexes ) {
				// Any column.
				return null;
			}
		}

		foreach ( $indexes as $index ) {
			if ( ! isset( $columns[ $index ] ) ) {
				// An index past the last column, for which the value is null.
				$types[] = new NullType();
				continue;
			}
			$type     = $columns[ $index ]['type'];
			$non_null = TypeCombinator::removeNull( $type );
			$types[]  = TypeCombinator::intersect( $non_null, new StringType(), new AccessoryNonEmptyStringType() );
			if ( ! $type->isNull()->no() || ! $non_null->isSuperTypeOf( new ConstantStringType( '' ) )->no() ) {
				$types[] = new NullType();
			}
		}

		return TypeCombinator::union( ...$types );
	}

	/**
	 * Determines whether the position of each value in a row is that of its column.
	 *
	 * A later column with the name of an earlier one replaces its value, rather than having a position of its own, as a
	 * column whose name is not known may do. A column only present on some sites or servers shifts those after it.
	 *
	 * @param array[] $columns  Columns.
	 * @param bool    $complete Whether the columns are all known.
	 * @return bool Whether the positions are known.
	 * @phpstan-param list<Column> $columns
	 */
	private static function are_positions_known( array $columns, bool $complete ): bool {
		if ( ! $complete || in_array( true, array_column( $columns, 'optional' ), true ) ) {
			return false;
		}
		$names = array_column( $columns, 'name' );
		return 1 === count( $columns ) || ( ! in_array( null, $names, true ) && count( array_unique( $names ) ) === count( $names ) );
	}

	/**
	 * Refines the rows in a declared return type of `get_row()` or `get_results()`.
	 *
	 * @param Type    $declared Declared return type.
	 * @param array[] $columns  Columns.
	 * @param bool    $complete Whether the columns are all known.
	 * @return Type
	 * @phpstan-param list<Column> $columns
	 */
	private function refine_rows( Type $declared, array $columns, bool $complete ): Type {
		$properties = $complete ? $this->get_properties( $columns ) : null;

		$object_row = null;
		$assoc_row  = null;
		if ( null !== $properties ) {
			$shape    = array();
			$optional = array();
			$builder  = ConstantArrayTypeBuilder::createEmpty();
			foreach ( $properties as $name => $property ) {
				// A numeric name, like that of `SELECT 1`, is an integer key.
				$name           = (string) $name;
				$shape[ $name ] = $property['type'];
				if ( $property['optional'] ) {
					$optional[] = $name;
				}
				$builder->setOffsetValueType( ( new ConstantStringType( $name ) )->toArrayKey(), $property['type'], $property['optional'] );
			}
			$object_row = TypeCombinator::intersect( new ObjectShapeType( $shape, $optional ), new ObjectType( 'stdClass' ) );
			$assoc_row  = $builder->getArray();
		}

		$list_row = null;
		if ( self::are_positions_known( $columns, $complete ) ) {
			$builder = ConstantArrayTypeBuilder::createEmpty();
			foreach ( $columns as $index => $column ) {
				$builder->setOffsetValueType( new ConstantIntegerType( $index ), $column['type'] );
			}
			$list_row = $builder->getArray();
		}

		return self::replace_rows(
			$declared,
			array(
				'object' => $object_row,
				'assoc'  => $assoc_row,
				'list'   => $list_row,
			)
		);
	}

	/**
	 * Replaces the rows in a declared return type of `get_row()` or `get_results()`.
	 *
	 * An array is rebuilt rather than traversed, since traversing a `list<mixed>` would reach its `list` accessory
	 * apart from its value type, and the accessory alone also reads as an array of mixed.
	 *
	 * The keys of the rows with `OBJECT_K`, which are the values of the first column, are left as declared. An integer
	 * column does not make them integers, since PHP keeps a value past `PHP_INT_MAX`, which a `BIGINT UNSIGNED` may
	 * hold, as a string key.
	 *
	 * @param Type                                                          $type Type.
	 * @param array{ object: Type|null, assoc: Type|null, list: Type|null } $rows {
	 *     Types to replace with, each null to leave as is.
	 *
	 *     @type Type|null $object Row object, replacing `stdClass`.
	 *     @type Type|null $assoc  Associative row array, replacing an `array<mixed>`.
	 *     @type Type|null $list   List row array, replacing a `list<mixed>`.
	 * }
	 * @return Type
	 */
	private static function replace_rows( Type $type, array $rows ): Type {
		return TypeTraverser::map(
			$type,
			static function ( Type $type, callable $traverse ) use ( $rows ): Type {
				if ( $type instanceof ObjectType && 'stdClass' === $type->getClassName() ) {
					return $rows['object'] ?? $type;
				}

				if ( ! $type->isArray()->yes() ) {
					return $traverse( $type );
				}

				$value   = $type->getIterableValueType();
				$is_list = $type->isList()->yes();

				// A row array.
				if ( $value instanceof MixedType ) {
					return ( $is_list ? $rows['list'] : $rows['assoc'] ) ?? $type;
				}

				$array = new ArrayType( $type->getIterableKeyType(), self::replace_rows( $value, $rows ) );
				return $is_list ? TypeCombinator::intersect( $array, new AccessoryArrayListType() ) : $array;
			}
		);
	}

	/**
	 * Gets the properties of a row object, which are the columns by name.
	 *
	 * A later column replaces an earlier one with the same name, as in the row object.
	 *
	 * @param array[] $columns Columns.
	 * @return array<string, array{ type: Type, optional: bool }>|null Properties, or null if a column's name is unknown.
	 * @phpstan-param list<Column> $columns
	 */
	private function get_properties( array $columns ): ?array {
		$properties = array();
		foreach ( $columns as $column ) {
			if ( null === $column['name'] ) {
				return null;
			}

			$earlier = $properties[ $column['name'] ] ?? null;
			if ( null !== $earlier && $column['optional'] ) {
				// It only replaces the earlier one when present.
				$properties[ $column['name'] ] = array(
					'type'     => TypeCombinator::union( $earlier['type'], $column['type'] ),
					'optional' => $earlier['optional'],
				);
				continue;
			}

			$properties[ $column['name'] ] = array(
				'type'     => $column['type'],
				'optional' => $column['optional'],
			);
		}
		return $properties;
	}

	/**
	 * Resolves a PHPDoc type string, once.
	 *
	 * @param string $type_string PHPDoc type.
	 * @return Type
	 */
	private function resolve_type( string $type_string ): Type {
		if ( ! isset( $this->types[ $type_string ] ) ) {
			$this->types[ $type_string ] = $this->type_string_resolver->resolve( $type_string );
		}
		return $this->types[ $type_string ];
	}
}
