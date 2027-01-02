<?php
/**
 * Block support utility functions.
 *
 * @package WordPress
 * @subpackage Block Supports
 * @since 6.0.0
 */

/**
 * Checks whether serialization of the current block's supported properties
 * should occur.
 *
 * @since 6.0.0
 * @access private
 *
 * @param WP_Block_Type $block_type  Block type.
 * @param string        $feature_set Name of block support feature set..
 * @param string        $feature     Optional name of individual feature to check.
 * @return bool Whether to serialize block support styles & classes.
 */
function wp_should_skip_block_supports_serialization( $block_type, $feature_set, $feature = null ) {
	if ( ! is_object( $block_type ) || ! $feature_set ) {
		return false;
	}

	$path               = array( $feature_set, '__experimentalSkipSerialization' );
	$skip_serialization = _wp_array_get( $block_type->supports, $path, false );

	if ( is_array( $skip_serialization ) ) {
		return in_array( $feature, $skip_serialization, true );
	}

	return $skip_serialization;
}

/**
 * Returns a class name for one instance of a block.
 *
 * The class name is the prefix, a hash of the block, and the number of the
 * block among identical blocks, not among all blocks. So it doesn't change
 * when other blocks render before the block, as with client-side navigation.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array  $block  The block to name.
 * @param string $prefix Prefix for the class name.
 * @return string The class name, such as `wp-elements-1a2b3c4d-1`.
 */
function wp_get_block_instance_class_name( $block, $prefix ) {
	return wp_unique_prefixed_id( wp_unique_id_from_values( $block, $prefix ) . '-' );
}
