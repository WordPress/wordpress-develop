<?php
/**
 * A block bindings source can supply the inner blocks of a Group or Column.
 * Block markup replaces the saved children, an empty string removes them,
 * and any other value keeps them.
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
 * Parses the inner blocks a source supplies.
 *
 * The markup never went through the sanitizing on save, so it is sanitized with
 * `wp_kses_post()`. Embeds expand as in post content and can add oEmbed
 * cache entries to the post being rendered.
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
	if ( $wp_embed instanceof WP_Embed ) {
		$markup = $wp_embed->run_shortcode( $markup );
		$markup = $wp_embed->autoembed( $markup );
	}

	$blocks = array();
	foreach ( parse_blocks( $markup ) as $block ) {
		// Whitespace between serialized blocks doesn't occupy a fallback slot.
		if ( null === $block['blockName'] && '' === trim( $block['innerHTML'] ) ) {
			continue;
		}
		$blocks[] = filter_block_kses( $block, 'post' );
	}

	return _block_bindings_strip_custom_css( $blocks );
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
		if ( isset( $block['attrs']['style'] ) && is_array( $block['attrs']['style'] ) ) {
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
 * block, and leftover fallback inner blocks are removed.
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

	$own_slots = array_keys( $inner_content, null, true );
	if ( $own_slots ) {
		$own_slot_count = count( $own_slots );
		if ( $count < $own_slot_count ) {
			foreach ( array_slice( $own_slots, $count ) as $slot ) {
				unset( $inner_content[ $slot ] );
			}
			return array_values( $inner_content );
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
	return array_merge( array( $before ), array_fill( 0, $count, null ), array( $after ) );
}
