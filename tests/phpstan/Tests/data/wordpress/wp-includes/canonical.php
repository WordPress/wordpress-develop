<?php
/**
 * Canonical hook documentation that the fixtures inherit through reference comments.
 *
 * @package WordPress
 */

/**
 * Fires the hooks documented here.
 *
 * @param string $value   Value.
 * @param string $context Context.
 * @param string $type    Type.
 */
function wp_tests_canonical_hooks( $value, $context, $type ) {
	/**
	 * Filters a value, documented with two parameters.
	 *
	 * @param string $value   The value.
	 * @param string $context The context.
	 */
	$value = apply_filters( 'documented_filter', $value, $context );

	/**
	 * Fires an action documented with one parameter.
	 *
	 * @param string $context The context.
	 */
	do_action( 'documented_action', $context );

	/**
	 * Filters the template hierarchy for a type. A dynamic canonical name.
	 *
	 * @param string[] $templates Templates.
	 */
	$templates = apply_filters( "{$type}_template_hierarchy", array() );

	/**
	 * Filters arguments documented with hash notation.
	 *
	 * @param array $args {
	 *     Arguments.
	 *
	 *     @type string $post_type Post type.
	 *     @type int    $per_page  Per page.
	 * }
	 */
	$args = apply_filters( 'documented_hash_filter', array() );

	/**
	 * A dynamic name anchored on nothing but a separator.
	 *
	 * @param string $value Value.
	 */
	$value = apply_filters( "{$context}_{$type}", $value );

	/** This filter is documented in wp-includes/elsewhere.php */
	$value = apply_filters( 'only_referenced_here', $value );

	/**
	 * Dynamic filter sharing a pattern with the action below (two parameters).
	 *
	 * @param string $value   The value.
	 * @param string $context The context.
	 */
	$value = apply_filters( "edit_item_{$context}", $value, $context );

	/**
	 * Dynamic action sharing a pattern with the filter above (one parameter).
	 *
	 * @param string $type The item type.
	 */
	do_action( "edit_item_{$type}", $type );

	return $value;
}

/**
 * Declares a PHPStan type alias imported by the hook function below.
 *
 * @phpstan-type Canonical_Item array{id: int, name: string}
 */
class WP_Tests_Canonical_Alias_Owner {}

/**
 * Fires a filter whose docblock references a type alias imported on this function.
 *
 * @phpstan-import-type Canonical_Item from WP_Tests_Canonical_Alias_Owner
 *
 * @param array $item Item data.
 * @return array
 */
function wp_tests_canonical_aliased_hook( $item ) {
	/**
	 * Filters an aliased item shape.
	 *
	 * @param array $item Item data.
	 *
	 * @phpstan-param Canonical_Item $item
	 */
	return apply_filters( 'documented_aliased_filter', $item );
}
