<?php
/**
 * Inner blocks bindings: a block bindings source supplies the inner blocks of a
 * block through `metadata.bindings.innerBlocks`. Block markup replaces the
 * fallback inner blocks, an empty string leaves the block empty, and any other
 * value renders the fallback inner blocks.
 *
 * @since 7.3.0
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Determines whether a source value supplies inner blocks: an empty string, or
 * markup whose first block delimiter, after any whitespace, opens a block.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $value The value of the source.
 * @return bool Whether the value supplies inner blocks.
 */
function _block_bindings_is_inner_blocks_value( $value ) {
	if ( '' === $value ) {
		return true;
	}

	$processor = new WP_Block_Processor( $value );
	while ( $processor->next_token() ) {
		if ( $processor->is_html() && ! $processor->is_non_whitespace_html() ) {
			continue;
		}
		return ! $processor->is_html() && $processor->opens_block();
	}
	return false;
}

/**
 * Stops tracking a bound block, and the ones rendering inside it, once its
 * render filters have run.
 *
 * Gives the bound block back its own inner blocks, so that rendering it again
 * without a value renders them.
 *
 * A block that throws stays tracked. If something catches the exception, later
 * bound blocks count as nested for the rest of the page load.
 *
 * @since 7.3.0
 * @access private
 *
 * @global array[] $wp_block_bindings_rendering_inner_blocks The bound blocks whose supplied inner blocks are rendering, with their source calls.
 *
 * @param string   $block_content The rendered block.
 * @param array    $parsed_block  The parsed block.
 * @param WP_Block $instance      The block instance.
 * @return string The rendered block.
 */
function _block_bindings_forget_rendered_inner_blocks( $block_content, $parsed_block, $instance ) {
	global $wp_block_bindings_rendering_inner_blocks;
	foreach ( (array) $wp_block_bindings_rendering_inner_blocks as $index => $rendering ) {
		if ( $rendering['bound_block'] === $instance ) {
			$own                                      = $rendering['own_inner_blocks'];
			$instance->parsed_block                   = array_merge( $instance->parsed_block, $own['parsed_block'] );
			$instance->inner_blocks                   = $own['inner_blocks'];
			$instance->inner_content                  = $own['inner_content'];
			$instance->inner_html                     = $own['inner_html'];
			$wp_block_bindings_rendering_inner_blocks = array_slice( $wp_block_bindings_rendering_inner_blocks, 0, $index );
			break;
		}
	}
	return $block_content;
}

/**
 * Parses the inner blocks a source supplies.
 *
 * The markup never went through the sanitizing on save, so it is sanitized with
 * `wp_kses_post()`. Embeds expand as in post content.
 *
 * @since 7.3.0
 * @access private
 *
 * @global WP_Embed $wp_embed WordPress Embed object.
 *
 * @param string $markup The serialized blocks.
 * @return array[] The parsed blocks.
 */
function _block_bindings_parse_bound_inner_blocks( $markup ) {
	global $wp_embed;

	if ( '' === $markup ) {
		return array();
	}

	$markup = wp_kses_post( $markup );
	$markup = $wp_embed->run_shortcode( $markup );
	$markup = $wp_embed->autoembed( $markup );

	return _block_bindings_strip_custom_css( parse_blocks( $markup ) );
}

/**
 * Removes the custom CSS of the supplied blocks and their inner blocks. Only
 * users who can edit CSS may add it, and the author of the value is unknown.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array[] $blocks The parsed blocks.
 * @return array[] The parsed blocks.
 */
function _block_bindings_strip_custom_css( $blocks ) {
	foreach ( $blocks as &$block ) {
		if ( isset( $block['attrs']['style'] ) ) {
			$block['attrs']['style'] = wp_strip_custom_css_from_style_array( $block['attrs']['style'] );
			if ( empty( $block['attrs']['style'] ) ) {
				unset( $block['attrs']['style'] );
			}
		}
		$block['innerBlocks'] = _block_bindings_strip_custom_css( $block['innerBlocks'] );
	}
	return $blocks;
}

/**
 * Returns the inner content of a block with slots for the given number of inner
 * blocks.
 *
 * Each inner block takes the place of one fallback inner block, and the HTML
 * between them stays. Extra inner blocks go after the last fallback inner
 * block, and leftover fallback inner blocks are removed. With no inner blocks,
 * everything from the first to the last fallback inner block is removed.
 *
 * A block without fallback inner blocks gets the slots before the closing tag
 * of its wrapper, the last top-level element of its markup.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $inner_content The inner content of the block.
 * @param int   $count         The number of inner blocks.
 * @return array|null The inner content, or null if there's no wrapper to put
 *                    the inner blocks in.
 */
function _block_bindings_get_inner_content_with_slots( $inner_content, $count ) {
	if ( ! is_array( $inner_content ) ) {
		return null;
	}

	$slots     = array_fill( 0, $count, null );
	$own_slots = array_keys( $inner_content, null, true );
	if ( $own_slots ) {
		if ( 0 === $count ) {
			return array_merge( array_slice( $inner_content, 0, $own_slots[0] ), array_slice( $inner_content, end( $own_slots ) + 1 ) );
		}

		$own_slot_count = count( $own_slots );
		if ( $count < $own_slot_count ) {
			foreach ( array_reverse( array_slice( $own_slots, $count ) ) as $slot ) {
				array_splice( $inner_content, $slot, 1 );
			}
		} elseif ( $count > $own_slot_count ) {
			array_splice( $inner_content, end( $own_slots ) + 1, 0, array_fill( 0, $count - $own_slot_count, null ) );
		}

		return $inner_content;
	}

	$processor     = WP_HTML_Processor::create_fragment( implode( '', $inner_content ) );
	$tokens        = array();
	$wrapper_depth = null;
	$closer_index  = null;
	while ( $processor->next_token() ) {
		$tokens[] = $processor->serialize_token();
		if ( '#tag' !== $processor->get_token_type() ) {
			continue;
		}
		if ( null === $wrapper_depth && ! $processor->is_tag_closer() ) {
			$wrapper_depth = $processor->get_current_depth();
		} elseif ( $processor->is_tag_closer() && $processor->get_current_depth() === $wrapper_depth - 1 ) {
			$closer_index = count( $tokens ) - 1;
		}
	}
	if ( null === $closer_index || null !== $processor->get_last_error() || $processor->paused_at_incomplete_token() ) {
		return null;
	}

	$before = implode( '', array_slice( $tokens, 0, $closer_index ) );
	$after  = implode( '', array_slice( $tokens, $closer_index ) );
	return array_merge( array( $before ), $slots, array( $after ) );
}

/**
 * Replaces the inner blocks of a bound block with the ones its source supplies.
 *
 * Runs last on the `innerBlocks` value and returns null, so it never becomes an
 * attribute.
 *
 * The block keeps its fallback inner blocks when:
 *
 * - The binding comes from `__default`, not from the block itself.
 * - The value supplies no inner blocks.
 * - The same source call is already rendering, so sources can't loop forever.
 *   A source call is the source, its arguments, the context it uses, and the
 *   block name and attributes.
 * - 100 bound blocks already got inner blocks inside the outermost one.
 * - The block has no element to put them in.
 *
 * @since 7.3.0
 * @access private
 *
 * @global array[] $wp_block_bindings_rendering_inner_blocks    The bound blocks whose supplied inner blocks are rendering, with their source calls.
 * @global int     $wp_block_bindings_inner_blocks_budget_spent How many bound blocks got inner blocks inside the outermost one.
 *
 * @param mixed    $value          The value of the source.
 * @param string   $source_name    The name of the source.
 * @param array    $source_args    The arguments of the binding.
 * @param WP_Block $block_instance The block instance.
 * @param string   $attribute_name The name of the bound attribute.
 * @return mixed The value, or null for `innerBlocks`.
 */
function _block_bindings_replace_inner_blocks( $value, $source_name, $source_args, $block_instance, $attribute_name ) {
	global $wp_block_bindings_rendering_inner_blocks, $wp_block_bindings_inner_blocks_budget_spent;

	if ( 'innerBlocks' !== $attribute_name ) {
		return $value;
	}

	$own_binding_source = $block_instance->parsed_block['attrs']['metadata']['bindings']['innerBlocks']['source'] ?? null;
	$source             = get_block_bindings_source( $source_name );
	if ( null === $source || $own_binding_source !== $source_name || ! is_string( $value ) || ! _block_bindings_is_inner_blocks_value( $value ) ) {
		return null;
	}

	$context     = array_intersect_key( $block_instance->context, array_flip( (array) $source->uses_context ) );
	$source_call = array( $source_name, $source_args, $context, $block_instance->name, $block_instance->attributes );
	wp_recursive_ksort( $source_call );
	foreach ( (array) $wp_block_bindings_rendering_inner_blocks as $rendering ) {
		if ( $rendering['source_call'] === $source_call ) {
			return null;
		}
	}

	$is_nested = ! empty( $wp_block_bindings_rendering_inner_blocks );
	if ( $is_nested && (int) $wp_block_bindings_inner_blocks_budget_spent >= 100 ) {
		return null;
	}

	$blocks        = _block_bindings_parse_bound_inner_blocks( $value );
	$inner_content = _block_bindings_get_inner_content_with_slots( $block_instance->parsed_block['innerContent'] ?? null, count( $blocks ) );
	if ( null === $inner_content ) {
		return null;
	}

	$own_inner_blocks = array(
		'parsed_block'  => array_intersect_key( $block_instance->parsed_block, array_flip( array( 'innerBlocks', 'innerContent', 'innerHTML' ) ) ),
		'inner_blocks'  => $block_instance->inner_blocks,
		'inner_content' => $block_instance->inner_content,
		'inner_html'    => $block_instance->inner_html,
	);

	$block_instance->parsed_block['innerBlocks']  = $blocks;
	$block_instance->parsed_block['innerContent'] = $inner_content;
	$block_instance->parsed_block['innerHTML']    = implode( '', array_filter( $inner_content, 'is_string' ) );
	$block_instance->inner_blocks                 = new WP_Block_List( array() );
	$block_instance->inner_content                = $inner_content;
	$block_instance->refresh_parsed_block_dependents();

	$wp_block_bindings_inner_blocks_budget_spent = $is_nested ? (int) $wp_block_bindings_inner_blocks_budget_spent + 1 : 0;
	$wp_block_bindings_rendering_inner_blocks[]  = array(
		'bound_block'      => $block_instance,
		'source_call'      => $source_call,
		'own_inner_blocks' => $own_inner_blocks,
	);
	add_filter( 'render_block_' . $block_instance->name, '_block_bindings_forget_rendered_inner_blocks', PHP_INT_MAX, 3 );

	return null;
}
add_filter( 'block_bindings_source_value', '_block_bindings_replace_inner_blocks', PHP_INT_MAX, 5 );
