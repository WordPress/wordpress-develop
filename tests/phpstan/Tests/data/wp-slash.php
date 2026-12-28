<?php
/**
 * Fixture for WpSlashDynamicFunctionReturnTypeExtension.
 *
 * @package WordPress
 */

declare(strict_types=1);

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
 * What is known of a string that is not a literal holds once it is slashed.
 *
 * @param string           $string
 * @param non-empty-string $non_empty
 * @param numeric-string   $numeric
 */
function wp_tests_slash_strings( string $string, string $non_empty, string $numeric ): void {
	assertType( 'string', wp_slash( $string ) );
	assertType( 'non-empty-string', wp_slash( $non_empty ) );
	assertType( 'numeric-string', wp_slash( $numeric ) );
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
 */
function wp_tests_slash_other_types( int $int, stdClass $object, array $holding_object, $scalar, $array_or_object, $mixed ): void {
	assertType( 'int', wp_slash( $int ) );
	assertType( 'null', wp_slash( null ) );
	assertType( 'stdClass', wp_slash( $object ) );
	assertType( 'array{object: stdClass, no: null}', wp_slash( $holding_object ) );
	assertType( 'int|string|false', wp_slash( $scalar ) );
	assertType( 'array{title: string}|stdClass|false', wp_slash( $array_or_object ) );
	assertType( 'mixed', wp_slash( $mixed ) );
}

/**
 * The types that describe the contents of an object are not slashed.
 *
 * @param ArrayObject<string, "it's">                    $generic
 * @param object{ title: "it's" }                        $shape
 * @param array{ title: "it's" }|object{ title: "it's" } $array_or_shape
 */
function wp_tests_slash_objects( ArrayObject $generic, object $shape, $array_or_shape ): void {
	assertType( "ArrayObject<string, 'it\\'s'>", wp_slash( $generic ) );
	assertType( "object{title: 'it\\'s'}", wp_slash( $shape ) );
	assertType( "array{title: 'it\\\\\\'s'}|object{title: 'it\\'s'}", wp_slash( $array_or_shape ) );
}

/**
 * A template type that may be a string or an array is not the same type once slashed, so it
 * becomes the type it is bound to. One that is neither is left as it is, as are array keys.
 *
 * @template TString of string
 * @template TLiteral of "it's"|'draft'
 * @template TShape of array{ title: "it's" }
 * @template TIterable of iterable<int, "it's">
 * @template TAny
 * @template TInt of int
 * @template TObject of ArrayObject<string, "it's">
 * @template TKey of array-key
 *
 * @param TString                   $string
 * @param TLiteral                  $literal
 * @param TShape                    $shape
 * @param TIterable                 $iterable
 * @param TAny                      $any
 * @param TInt                      $int
 * @param TObject                   $object
 * @param array<TKey, "it's">       $keyed
 * @param iterable<TKey, "it's">    $keyed_iterable
 * @param array<int|"it's", "it's"> $literal_key
 * @param list<TString>             $list
 */
function wp_tests_slash_templates( $string, $literal, $shape, $iterable, $any, $int, $object, $keyed, $keyed_iterable, $literal_key, $list ): void {
	assertType( 'string', wp_slash( $string ) );
	assertType( "'draft'|'it\\\\\\'s'", wp_slash( $literal ) );
	assertType( "array{title: 'it\\\\\\'s'}", wp_slash( $shape ) );
	assertType( "array<int, 'it\\\\\\'s'>|Traversable<int, 'it\\'s'>", wp_slash( $iterable ) );
	assertType( 'mixed', wp_slash( $any ) );
	assertType( 'TInt of int (function wp_tests_slash_templates(), argument)', wp_slash( $int ) );
	assertType( "TObject of ArrayObject<string, 'it\\'s'> (function wp_tests_slash_templates(), argument)", wp_slash( $object ) );
	assertType( "array<TKey of (int|string) (function wp_tests_slash_templates(), argument), 'it\\\\\\'s'>", wp_slash( $keyed ) );
	assertType( "array<TKey of (int|string) (function wp_tests_slash_templates(), argument), 'it\\\\\\'s'>|Traversable<TKey of (int|string) (function wp_tests_slash_templates(), argument), 'it\\'s'>", wp_slash( $keyed_iterable ) );
	assertType( "array<'it\\'s'|int, 'it\\\\\\'s'>", wp_slash( $literal_key ) );
	assertType( 'list<string>', wp_slash( $list ) );
}

/**
 * An iterable is slashed when it is an array, and left as it is when it is an object.
 *
 * @param iterable<int, "it's">               $literals
 * @param iterable<int, array{ id: "it's" }>  $shapes
 * @param iterable<string, string>            $strings
 * @param iterable<mixed>                     $of_mixed
 * @param iterable<int, "it's">&Countable     $countable
 * @param ArrayIterator<int, "it's">          $iterator
 */
function wp_tests_slash_iterables( iterable $literals, iterable $shapes, iterable $strings, iterable $of_mixed, iterable $countable, ArrayIterator $iterator ): void {
	assertType( "array<int, 'it\\\\\\'s'>|Traversable<int, 'it\\'s'>", wp_slash( $literals ) );
	assertType( "array<int, array{id: 'it\\\\\\'s'}>|Traversable<int, array{id: 'it\\'s'}>", wp_slash( $shapes ) );
	assertType( 'iterable<string, string>', wp_slash( $strings ) );
	assertType( 'iterable', wp_slash( $of_mixed ) );
	assertType( "Countable&iterable<int, 'it\\'s'>", wp_slash( $countable ) );
	assertType( "ArrayIterator<int, 'it\\'s'>", wp_slash( $iterator ) );
}

/**
 * A callable is left as it is when it is an object. Slashing one that is a string or an
 * array may change the name of its class or function, so it may not be callable afterwards.
 *
 * @param callable(): "it's" $callable
 * @param callable           $any_callable
 * @param callable-string    $function_name
 * @param Closure(): "it's"  $closure
 */
function wp_tests_slash_callables( callable $callable, callable $any_callable, string $function_name, Closure $closure ): void {
	assertType( "array<int, object|string>|(callable(): 'it\\'s'&object)|non-falsy-string", wp_slash( $callable ) );
	assertType( 'array<int, object|string>|callable-object|non-falsy-string', wp_slash( $any_callable ) );
	assertType( 'non-falsy-string', wp_slash( $function_name ) );
	assertType( "Closure(): 'it\\'s'", wp_slash( $closure ) );
}

/**
 * A type alias that refers to itself is slashed at any depth.
 *
 * @phpstan-type Slash_Block array{ name: "it's"|null, attrs: Slash_Value, inner: list<Slash_Block> }
 * @phpstan-type Slash_Value int|"it's"|array<int, Slash_Value>
 *
 * @param Slash_Block $block
 */
function wp_tests_slash_recursive( array $block ): void {
	$slashed = wp_slash( $block );
	assertType( "'it\\\\\\'s'|null", $slashed['name'] );
	assertType( "'it\\\\\\'s'|null", $slashed['inner'][0]['inner'][0]['inner'][0]['name'] );
	if ( is_string( $slashed['attrs'] ) ) {
		assertType( "'it\\\\\\'s'", $slashed['attrs'] );
	}
	if ( is_array( $slashed['attrs'] ) && is_string( $slashed['attrs'][0] ) ) {
		assertType( "'it\\\\\\'s'", $slashed['attrs'][0] );
	}
}

/**
 * The cases that szepeviktor/phpstan-wordpress tests and that are not covered above.
 *
 * Adapted from szepeviktor/phpstan-wordpress, MIT license.
 *
 * @link https://github.com/szepeviktor/phpstan-wordpress/blob/44fe496f0e7cae2c11301ddab64077de420321ff/tests/data/wp-slash.php
 *
 * @param lowercase-string                                                $lowercase
 * @param 'baz'|"foo's bar"                                               $either
 * @param array{ who: 'baz', when: non-falsy-string, where: "foo's bar" } $shape
 * @param array{ outer: array{ inner: "foo's bar" } }|array{ outer: array{ inner: 'baz' } } $union
 * @param array<array{ inner: "foo's bar" }>                              $general
 */
function wp_tests_slash_phpstan_wordpress( string $lowercase, string $either, array $shape, array $union, array $general ): void {
	assertType( 'lowercase-string', wp_slash( $lowercase ) );
	assertType( "'baz'|'foo\\\\\\'s bar'", wp_slash( $either ) );
	assertType( "array{who: 'baz', when: non-falsy-string, where: 'foo\\\\\\'s bar'}", wp_slash( $shape ) );
	assertType( "array{outer: array{inner: 'baz'}}|array{outer: array{inner: 'foo\\\\\\'s bar'}}", wp_slash( $union ) );
	assertType( "array<array{inner: 'foo\\\\\\'s bar'}>", wp_slash( $general ) );
	assertType(
		"array{level1_a: array{level2_a: 'foo\\\\\\'s bar', level2_b: 'level2_b'}, level1_b: array{level2_c: array{level3_a: 'deeper foo\\\\\\'s bar', level3_b: 'level3_b'}, level2_d: 'level2_d'}}",
		wp_slash(
			array(
				'level1_a' => array(
					'level2_a' => "foo's bar",
					'level2_b' => 'level2_b',
				),
				'level1_b' => array(
					'level2_c' => array(
						'level3_a' => "deeper foo's bar",
						'level3_b' => 'level3_b',
					),
					'level2_d' => 'level2_d',
				),
			)
		)
	);
}
