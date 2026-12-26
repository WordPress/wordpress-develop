<?php
/**
 * Fixture for WpSlashDynamicFunctionReturnTypeExtension.
 *
 * @package WordPress
 */

declare(strict_types=1);

use function PHPStan\Testing\assertSuperType;
use function PHPStan\Testing\assertType;

/**
 * An array shape keeps its keys, which of them are optional, and whether it is open.
 *
 * @param array{ ID?: int, post_title: string, meta_input?: array<string, string> } $sealed
 * @param array{ post_title: string, ... }                                          $unsealed
 * @param array{ post_title: string, ...<string, non-empty-string|int> }            $typed_unsealed
 * @param array{ data: array{ title?: non-empty-string, parent: int|null } }        $nested
 * @param array{ string, int }                                                      $tuple
 */
function wp_tests_slash_array_shapes( array $sealed, array $unsealed, array $typed_unsealed, array $nested, array $tuple ): void {
	assertType( 'array{ID?: int, post_title: string, meta_input?: array<string, string>}', wp_slash( $sealed ) );
	assertType( 'array{post_title: string, ...}', wp_slash( $unsealed ) );
	assertType( 'array{post_title: string, ...<string, int|non-empty-string>}', wp_slash( $typed_unsealed ) );
	assertType( 'array{data: array{title?: non-empty-string, parent: int|null}}', wp_slash( $nested ) );
	assertType( 'array{string, int}', wp_slash( $tuple ) );
	assertType( 'array{}', wp_slash( array() ) );
}

/**
 * A literal string is slashed, at any depth, while keys are not.
 */
function wp_tests_slash_literals(): void {
	assertType( "'It\\\\\\'s'", wp_slash( "It's" ) );
	assertType( "'draft'", wp_slash( 'draft' ) );
	assertType( "''", wp_slash( '' ) );

	$slashed = wp_slash(
		array(
			"it's"  => "It's",
			'count' => 5,
			'inner' => array( "It's" ),
		)
	);
	assertType( "'It\\\\\\'s'", $slashed["it's"] );
	assertType( '5', $slashed['count'] );
	assertType( "'It\\\\\\'s'", $slashed['inner'][0] );
}

/**
 * A general array keeps the type of its keys, and whether it is a list or is empty.
 *
 * @param array<string, string>               $map
 * @param non-empty-array<int, string>        $non_empty
 * @param list<string>                        $list
 * @param non-empty-list<array{ id: string }> $list_of_shapes
 * @param array<mixed>                        $of_mixed
 */
function wp_tests_slash_general_arrays( array $map, array $non_empty, array $list, array $list_of_shapes, array $of_mixed ): void {
	assertType( 'array<string, string>', wp_slash( $map ) );
	assertType( 'non-empty-array<int, string>', wp_slash( $non_empty ) );
	assertType( 'list<string>', wp_slash( $list ) );
	assertType( 'non-empty-list<array{id: string}>', wp_slash( $list_of_shapes ) );
	assertType( 'array<mixed>', wp_slash( $of_mixed ) );
}

/**
 * Only what holds for any slashed string is kept.
 *
 * @param string           $string
 * @param non-empty-string $non_empty
 * @param non-falsy-string $non_falsy
 * @param numeric-string   $numeric
 * @param class-string     $class_name
 * @param 'a'|"b'"         $either
 */
function wp_tests_slash_strings( string $string, string $non_empty, string $non_falsy, string $numeric, string $class_name, string $either ): void {
	assertType( 'string', wp_slash( $string ) );
	assertType( 'non-empty-string', wp_slash( $non_empty ) );
	assertType( 'non-falsy-string', wp_slash( $non_falsy ) );
	assertType( 'numeric-string', wp_slash( $numeric ) );
	assertType( 'non-falsy-string', wp_slash( $class_name ) );
	assertType( "'a'|'b\\\\\\''", wp_slash( $either ) );
}

/**
 * Anything but a string or an array is returned as it is, objects included.
 *
 * @param int                                   $int
 * @param stdClass                              $object
 * @param array{ object: stdClass, no: null }   $holding_object
 * @param string|int|false                      $scalar
 * @param array{ title: string }|stdClass|false $array_or_object
 * @param mixed                                 $mixed
 * @param callable                              $callable
 */
function wp_tests_slash_other_types( int $int, stdClass $object, array $holding_object, $scalar, $array_or_object, $mixed, $callable ): void {
	assertType( 'int', wp_slash( $int ) );
	assertType( 'null', wp_slash( null ) );
	assertType( 'stdClass', wp_slash( $object ) );
	assertType( 'array{object: stdClass, no: null}', wp_slash( $holding_object ) );
	assertType( 'int|string|false', wp_slash( $scalar ) );
	assertType( 'array{title: string}|stdClass|false', wp_slash( $array_or_object ) );
	assertType( 'mixed', wp_slash( $mixed ) );
	assertType( 'mixed', wp_slash( $callable ) );
}

/**
 * A slashed value is no longer known to be of a template type.
 *
 * @template T of string
 * @template S of array{ title: string }
 *
 * @param T $string
 * @param S $shape
 */
function wp_tests_slash_templates( string $string, array $shape ): void {
	assertType( 'string', wp_slash( $string ) );
	assertType( 'array{title: string}', wp_slash( $shape ) );
}

/**
 * A type alias that refers to itself is still accepted as that type once slashed.
 *
 * @phpstan-type Slash_Block array{ name: non-empty-string|null, inner: list<Slash_Block> }
 *
 * @param Slash_Block $block
 */
function wp_tests_slash_recursive( array $block ): void {
	$slashed = wp_slash( $block );
	assertType( 'non-empty-string|null', $slashed['name'] );
	assertType( 'non-empty-string|null', $slashed['inner'][0]['inner'][0]['inner'][0]['inner'][0]['name'] );
	assertSuperType( 'array{ name: string|null, inner: list<array{ name: string|null, inner: list<mixed> }> }', $slashed );
}
