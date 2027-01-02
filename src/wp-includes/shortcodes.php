<?php
/**
 * WordPress API for creating bbcode-like tags or what WordPress calls
 * "shortcodes". The tag and attribute parsing or regular expression code is
 * based on the Textpattern tag parser.
 *
 * A few examples are below:
 *
 * [shortcode /]
 * [shortcode foo="bar" baz="bing" /]
 * [shortcode foo="bar"]content[/shortcode]
 *
 * Shortcode tags support attributes and enclosed content, but does not entirely
 * support inline shortcodes in other shortcodes. You will have to call the
 * shortcode parser in your function to account for that.
 *
 * {@internal
 * Please be aware that the above note was made during the beta of WordPress 2.6
 * and in the future may not be accurate. Please update the note when it is no
 * longer the case.}}
 *
 * To apply shortcode tags to content:
 *
 *     $out = do_shortcode( $content );
 *
 * @link https://developer.wordpress.org/plugins/shortcodes/
 *
 * @package WordPress
 * @subpackage Shortcodes
 * @since 2.5.0
 */

/**
 * Container for storing shortcode tags and their hook to call for the shortcode.
 *
 * @since 2.5.0
 *
 * @name $shortcode_tags
 * @var array
 * @global array $shortcode_tags
 */
$shortcode_tags = array();

/**
 * Adds a new shortcode.
 *
 * Care should be taken through prefixing or other means to ensure that the
 * shortcode tag being added is unique and will not conflict with other,
 * already-added shortcode tags. In the event of a duplicated tag, the tag
 * loaded last will take precedence.
 *
 * @since 2.5.0
 *
 * @global array $shortcode_tags
 *
 * @param string   $tag      Shortcode tag to be searched in post content.
 * @param callable $callback The callback function to run when the shortcode is found.
 *                           Every shortcode callback is passed three parameters by default,
 *                           including an array of attributes (`$atts`), the shortcode content
 *                           or null if not set (`$content`), and finally the shortcode tag
 *                           itself (`$shortcode_tag`), in that order.
 *
 * @phpstan-param non-empty-string $tag
 */
function add_shortcode( $tag, $callback ) {
	global $shortcode_tags;

	if ( '' === trim( $tag ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			__( 'Invalid shortcode name: Empty name given.' ),
			'4.4.0'
		);
		return;
	}

	if ( 0 !== preg_match( '@[<>&/\[\]\x00-\x20=]@', $tag ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			sprintf(
				/* translators: 1: Shortcode name, 2: Space-separated list of reserved characters. */
				__( 'Invalid shortcode name: %1$s. Do not use spaces or reserved characters: %2$s' ),
				$tag,
				'& / < > [ ] ='
			),
			'4.4.0'
		);
		return;
	}

	$shortcode_tags[ $tag ] = $callback;
}

/**
 * Removes hook for shortcode.
 *
 * @since 2.5.0
 *
 * @global array $shortcode_tags
 *
 * @param string $tag Shortcode tag to remove hook for.
 */
function remove_shortcode( $tag ) {
	global $shortcode_tags;

	unset( $shortcode_tags[ $tag ] );
}

/**
 * Clears all shortcodes.
 *
 * This function clears all of the shortcode tags by replacing the shortcodes global with
 * an empty array. This is actually an efficient method for removing all shortcodes.
 *
 * @since 2.5.0
 *
 * @global array $shortcode_tags
 */
function remove_all_shortcodes() {
	global $shortcode_tags;

	$shortcode_tags = array();
}

/**
 * Determines whether a registered shortcode exists named $tag.
 *
 * @since 3.6.0
 *
 * @global array $shortcode_tags List of shortcode tags and their callback hooks.
 *
 * @param string $tag Shortcode tag to check.
 * @return bool Whether the given shortcode exists.
 *
 * @phpstan-assert-if-true =non-empty-string $tag
 */
function shortcode_exists( $tag ) {
	global $shortcode_tags;
	return array_key_exists( $tag, $shortcode_tags );
}

/**
 * Determines whether the passed content contains the specified shortcode.
 *
 * @since 3.6.0
 *
 * @global array $shortcode_tags
 *
 * @param string $content Content to search for shortcodes.
 * @param string $tag     Shortcode tag to check.
 * @return bool Whether the passed content contains the given shortcode.
 *
 * @phpstan-assert-if-true =non-falsy-string $content
 * @phpstan-assert-if-true =non-empty-string $tag
 * @phpstan-return ( $tag is '' ? false : ( $content is empty ? false : bool ) )
 */
function has_shortcode( $content, $tag ) {
	if ( true !== apply_filters( 'shortcodes_force_legacy_parser', false ) ) {
		return WP_Shortcode_Processor::contains_any_shortcode( $content, $tag );
	}

	if ( ! str_contains( $content, '[' ) ) {
		return false;
	}

	if ( shortcode_exists( $tag ) ) {
		preg_match_all( '/' . get_shortcode_regex() . '/', $content, $matches, PREG_SET_ORDER );
		if ( empty( $matches ) ) {
			return false;
		}

		foreach ( $matches as $shortcode ) {
			if ( $tag === $shortcode[2] ) {
				return true;
			} elseif ( ! empty( $shortcode[5] ) && has_shortcode( $shortcode[5], $tag ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Returns a list of registered shortcode names found in the given content.
 *
 * Example usage:
 *
 *     get_shortcode_tags_in_content( '[audio src="file.mp3"][/audio] [foo] [gallery ids="1,2,3"]' );
 *     // array( 'audio', 'gallery' )
 *
 * @since 6.3.2
 *
 * @param string $content The content to check.
 * @return string[] An array of registered shortcode names found in the content.
 *
 * @phpstan-return list<string>
 */
function get_shortcode_tags_in_content( $content ) {
	if ( true !== apply_filters( 'shortcodes_force_legacy_parser', false ) ) {
		$processor = new WP_Shortcode_Processor( $content, null, WP_Shortcode_Processor::MODE_RECURSIVE );
		$seen      = array();

		while ( $processor->next_shortcode() ) {
			$seen[ $processor->get_name() ] = true;
		}

		return array_keys( $seen );
	}

	if ( ! str_contains( $content, '[' ) ) {
		return array();
	}

	preg_match_all( '/' . get_shortcode_regex() . '/', $content, $matches, PREG_SET_ORDER );
	if ( empty( $matches ) ) {
		return array();
	}

	$tags = array();
	foreach ( $matches as $shortcode ) {
		$tags[] = $shortcode[2];

		if ( ! empty( $shortcode[5] ) ) {
			$deep_tags = get_shortcode_tags_in_content( $shortcode[5] );
			if ( ! empty( $deep_tags ) ) {
				$tags = array_merge( $tags, $deep_tags );
			}
		}
	}

	return $tags;
}

/**
 * Searches content for shortcodes and filter shortcodes through their hooks.
 *
 * This function is an alias for do_shortcode().
 *
 * @since 5.4.0
 *
 * @see do_shortcode()
 *
 * @param string $content     Content to search for shortcodes.
 * @param bool   $ignore_html When true, shortcodes inside HTML elements will be skipped.
 *                            Default false.
 * @return string Content with shortcodes filtered out.
 */
function apply_shortcodes( $content, $ignore_html = false ) {
	return do_shortcode( $content, $ignore_html );
}

/**
 * Searches content for shortcodes and filter shortcodes through their hooks.
 *
 * If there are no shortcode tags defined, then the content will be returned
 * without any filtering. This might cause issues when plugins are disabled but
 * the shortcode will still show up in the post or content.
 *
 * @since 2.5.0
 *
 * @global array $shortcode_tags List of shortcode tags and their callback hooks.
 *
 * @param string $content     Content to search for shortcodes.
 * @param bool   $ignore_html When true, shortcodes inside HTML elements will be skipped.
 *                            Default false.
 * @return string Content with shortcodes filtered out.
 */
function do_shortcode( $content, $ignore_html = false ) {
	global $shortcode_tags;

	if ( ! str_contains( $content, '[' ) ) {
		return $content;
	}

	if ( empty( $shortcode_tags ) || ! is_array( $shortcode_tags ) ) {
		return $content;
	}

	// Find all registered tag names in $content.
	preg_match_all( '@\[([^<>&/\[\]\x00-\x20=]++)@', $content, $matches );
	$tagnames = array_intersect( array_keys( $shortcode_tags ), $matches[1] );

	if ( empty( $tagnames ) ) {
		return $content;
	}

	// Ensure this context is only added once if shortcodes are nested.
	$has_filter   = has_filter( 'wp_get_attachment_image_context', '_filter_do_shortcode_context' );
	$filter_added = false;

	if ( ! $has_filter ) {
		$filter_added = add_filter( 'wp_get_attachment_image_context', '_filter_do_shortcode_context' );
	}

	$content = do_shortcodes_in_html_tags( $content, $ignore_html, $tagnames );

	$pattern = get_shortcode_regex( $tagnames );
	$content = preg_replace_callback( "/$pattern/", 'do_shortcode_tag', $content );

	// Always restore square braces so we don't break things like <!--[if IE ]>.
	$content = unescape_invalid_shortcodes( $content );

	// Only remove the filter if it was added in this scope.
	if ( $filter_added ) {
		remove_filter( 'wp_get_attachment_image_context', '_filter_do_shortcode_context' );
	}

	return $content;
}

/**
 * Filter the `wp_get_attachment_image_context` hook during shortcode rendering.
 *
 * When wp_get_attachment_image() is called during shortcode rendering, we need to make clear
 * that the context is a shortcode and not part of the theme's template rendering logic.
 *
 * @since 6.3.0
 * @access private
 *
 * @return string The filtered context value for wp_get_attachment_images when doing shortcodes.
 */
function _filter_do_shortcode_context() {
	return 'do_shortcode';
}

/**
 * Retrieves the shortcode regular expression for searching.
 *
 * The regular expression combines the shortcode tags in the regular expression
 * in a regex class.
 *
 * The regular expression contains 6 different sub matches to help with parsing.
 *
 * 1 - An extra [ to allow for escaping shortcodes with double [[]]
 * 2 - The shortcode name
 * 3 - The shortcode argument list
 * 4 - The self closing /
 * 5 - The content of a shortcode when it wraps some content.
 * 6 - An extra ] to allow for escaping shortcodes with double [[]]
 *
 * @since 2.5.0
 * @since 4.4.0 Added the `$tagnames` parameter.
 *
 * @global array $shortcode_tags
 *
 * @param array $tagnames Optional. List of shortcodes to find. Defaults to all registered shortcodes.
 * @return string The shortcode search regular expression.
 *
 * @phpstan-return non-falsy-string
 */
function get_shortcode_regex( $tagnames = null ) {
	global $shortcode_tags;

	if ( empty( $tagnames ) ) {
		$tagnames = array_keys( $shortcode_tags );
	}
	$tagregexp = implode( '|', array_map( 'preg_quote', $tagnames ) );

	/*
	 * WARNING! Do not change this regex without changing do_shortcode_tag() and strip_shortcode_tag().
	 * Also, see shortcode_unautop() and shortcode.js.
	 */

	// phpcs:disable Squiz.Strings.ConcatenationSpacing.PaddingFound -- don't remove regex indentation
	return '\\['                             // Opening bracket.
		. '(\\[?)'                           // 1: Optional second opening bracket for escaping shortcodes: [[tag]].
		. "($tagregexp)"                     // 2: Shortcode name.
		. '(?![\\w-])'                       // Not followed by word character or hyphen.
		. '('                                // 3: Unroll the loop: Inside the opening shortcode tag.
		.     '[^\\]\\/]*'                   // Not a closing bracket or forward slash.
		.     '(?:'
		.         '\\/(?!\\])'               // A forward slash not followed by a closing bracket.
		.         '[^\\]\\/]*'               // Not a closing bracket or forward slash.
		.     ')*?'
		. ')'
		. '(?:'
		.     '(\\/)'                        // 4: Self closing tag...
		.     '\\]'                          // ...and closing bracket.
		. '|'
		.     '\\]'                          // Closing bracket.
		.     '(?:'
		.         '('                        // 5: Unroll the loop: Optionally, anything between the opening and closing shortcode tags.
		.             '[^\\[]*+'             // Not an opening bracket.
		.             '(?:'
		.                 '\\[(?!\\/\\2\\])' // An opening bracket not followed by the closing shortcode tag.
		.                 '[^\\[]*+'         // Not an opening bracket.
		.             ')*+'
		.         ')'
		.         '\\[\\/\\2\\]'             // Closing shortcode tag.
		.     ')?'
		. ')'
		. '(\\]?)';                          // 6: Optional second closing bracket for escaping shortcodes: [[tag]].
	// phpcs:enable
}

/**
 * Regular Expression callable for do_shortcode() for calling shortcode hook.
 *
 * @see get_shortcode_regex() for details of the match array contents.
 *
 * @since 2.5.0
 * @access private
 *
 * @global array $shortcode_tags
 *
 * @param array $m {
 *     Regular expression match array.
 *
 *     @type string $0 Entire matched shortcode text.
 *     @type string $1 Optional second opening bracket for escaping shortcodes.
 *     @type string $2 Shortcode name.
 *     @type string $3 Shortcode arguments list.
 *     @type string $4 Optional self closing slash.
 *     @type string $5 Content of a shortcode when it wraps some content.
 *     @type string $6 Optional second closing bracket for escaping shortcodes.
 * }
 * @return string Shortcode output.
 */
function do_shortcode_tag( $m ) {
	global $shortcode_tags;

	// Allow [[foo]] syntax for escaping a tag.
	if ( '[' === $m[1] && ']' === $m[6] ) {
		return substr( $m[0], 1, -1 );
	}

	$tag  = $m[2];
	$attr = shortcode_parse_atts( $m[3] );

	if ( ! is_callable( $shortcode_tags[ $tag ] ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			/* translators: %s: Shortcode tag. */
			sprintf( __( 'Attempting to parse a shortcode without a valid callback: %s' ), $tag ),
			'4.3.0'
		);
		return $m[0];
	}

	/**
	 * Filters whether to call a shortcode callback.
	 *
	 * Returning a non-false value from filter will short-circuit the
	 * shortcode generation process, returning that value instead.
	 *
	 * @since 4.7.0
	 * @since 6.5.0 The `$attr` parameter is always an array.
	 *
	 * @param false|string $output Short-circuit return value. Either false or the value to replace the shortcode with.
	 * @param string       $tag    Shortcode name.
	 * @param array        $attr   Shortcode attributes array, can be empty if the original arguments string cannot be parsed.
	 * @param array        $m      Regular expression match array.
	 */
	$return = apply_filters( 'pre_do_shortcode_tag', false, $tag, $attr, $m );
	if ( false !== $return ) {
		return $return;
	}

	$content = $m[5] ?? null;

	$output = $m[1] . call_user_func( $shortcode_tags[ $tag ], $attr, $content, $tag ) . $m[6];

	/**
	 * Filters the output created by a shortcode callback.
	 *
	 * @since 4.7.0
	 * @since 6.5.0 The `$attr` parameter is always an array.
	 *
	 * @param string $output Shortcode output.
	 * @param string $tag    Shortcode name.
	 * @param array  $attr   Shortcode attributes array, can be empty if the original arguments string cannot be parsed.
	 * @param array  $m      Regular expression match array.
	 */
	return apply_filters( 'do_shortcode_tag', $output, $tag, $attr, $m );
}

/**
 * Searches only inside HTML elements for shortcodes and process them.
 *
 * Any [ or ] characters remaining inside elements will be HTML encoded
 * to prevent interference with shortcodes that are outside the elements.
 * Assumes $content processed by KSES already.  Users with unfiltered_html
 * capability may get unexpected output if angle braces are nested in tags.
 *
 * @since 4.2.3
 *
 * @param string $content     Content to search for shortcodes.
 * @param bool   $ignore_html When true, all square braces inside elements will be encoded.
 * @param array  $tagnames    List of shortcodes to find.
 * @return string Content with shortcodes filtered out.
 */
function do_shortcodes_in_html_tags( $content, $ignore_html, $tagnames ) {
	// Normalize entities in unfiltered HTML before adding placeholders.
	$trans   = array(
		'&#91;' => '&#091;',
		'&#93;' => '&#093;',
	);
	$content = strtr( $content, $trans );
	$trans   = array(
		'[' => '&#91;',
		']' => '&#93;',
	);

	$pattern = get_shortcode_regex( $tagnames );
	$textarr = wp_html_split( $content );

	foreach ( $textarr as &$element ) {
		if ( '' === $element || '<' !== $element[0] ) {
			continue;
		}

		$noopen  = ! str_contains( $element, '[' );
		$noclose = ! str_contains( $element, ']' );
		if ( $noopen || $noclose ) {
			// This element does not contain shortcodes.
			if ( $noopen xor $noclose ) {
				// Need to encode stray '[' or ']' chars.
				$element = strtr( $element, $trans );
			}
			continue;
		}

		if ( $ignore_html || str_starts_with( $element, '<!--' ) || str_starts_with( $element, '<![CDATA[' ) ) {
			// Encode all '[' and ']' chars.
			$element = strtr( $element, $trans );
			continue;
		}

		$attributes = wp_kses_attr_parse( $element );
		if ( false === $attributes ) {
			// Some plugins are doing things like [name] <[email]>.
			if ( 1 === preg_match( '%^<\s*\[\[?[^\[\]]+\]%', $element ) ) {
				$element = preg_replace_callback( "/$pattern/", 'do_shortcode_tag', $element );
			}

			// Looks like we found some unexpected unfiltered HTML. Skipping it for confidence.
			$element = strtr( $element, $trans );
			continue;
		}

		// Get element name.
		$front   = array_shift( $attributes );
		$back    = array_pop( $attributes );
		$matches = array();
		preg_match( '%[a-zA-Z0-9]+%', $front, $matches );
		$elname = $matches[0];

		// Look for shortcodes in each attribute separately.
		foreach ( $attributes as &$attr ) {
			$open  = strpos( $attr, '[' );
			$close = strpos( $attr, ']' );
			if ( false === $open || false === $close ) {
				continue; // Go to next attribute. Square braces will be escaped at end of loop.
			}
			$double = strpos( $attr, '"' );
			$single = strpos( $attr, "'" );
			if ( ( false === $single || $open < $single ) && ( false === $double || $open < $double ) ) {
				/*
				 * $attr like '[shortcode]' or 'name = [shortcode]' implies unfiltered_html.
				 * In this specific situation we assume KSES did not run because the input
				 * was written by an administrator, so we should avoid changing the output
				 * and we do not need to run KSES here.
				 */
				$attr = preg_replace_callback( "/$pattern/", 'do_shortcode_tag', $attr );
			} else {
				/*
				 * $attr like 'name = "[shortcode]"' or "name = '[shortcode]'".
				 * We do not know if $content was unfiltered. Assume KSES ran before shortcodes.
				 */
				$count    = 0;
				$new_attr = preg_replace_callback( "/$pattern/", 'do_shortcode_tag', $attr, -1, $count );
				if ( $count > 0 ) {
					// Sanitize the shortcode output using KSES.
					$new_attr = wp_kses_one_attr( $new_attr, $elname );
					if ( '' !== trim( $new_attr ) ) {
						// The shortcode is safe to use now.
						$attr = $new_attr;
					}
				}
			}
		}
		$element = $front . implode( '', $attributes ) . $back;

		// Now encode any remaining '[' or ']' chars.
		$element = strtr( $element, $trans );
	}

	$content = implode( '', $textarr );

	return $content;
}

/**
 * Removes placeholders added by do_shortcodes_in_html_tags().
 *
 * @since 4.2.3
 *
 * @param string $content Content to search for placeholders.
 * @return string Content with placeholders removed.
 *
 * @phpstan-pure
 */
function unescape_invalid_shortcodes( $content ) {
	// Clean up entire string, avoids re-parsing HTML.
	$trans = array(
		'&#91;' => '[',
		'&#93;' => ']',
	);

	$content = strtr( $content, $trans );

	return $content;
}

/**
 * Retrieves the shortcode attributes regex.
 *
 * @since 4.4.0
 *
 * @return string The shortcode attribute regular expression.
 *
 * @phpstan-return non-falsy-string
 * @phpstan-pure
 */
function get_shortcode_atts_regex() {
	return '/([\w-]+)\s*=\s*"([^"]*)"(?:\s|$)|([\w-]+)\s*=\s*\'([^\']*)\'(?:\s|$)|([\w-]+)\s*=\s*([^\s\'"]+)(?:\s|$)|"([^"]*)"(?:\s|$)|\'([^\']*)\'(?:\s|$)|(\S+)(?:\s|$)/';
}

/**
 * Retrieves all attributes from the shortcodes tag.
 *
 * The attributes list has the attribute name as the key and the value of the
 * attribute as the value in the key/value pair. This allows for easier
 * retrieval of the attributes, since all attributes have to be known.
 *
 * @since 2.5.0
 * @since 6.5.0 The function now always returns an array,
 *              even if the original arguments string cannot be parsed or is empty.
 * @since 7.1.5 A hex or octal escape that decodes to <, >, " or ' produces a character reference.
 *
 * @param string $text Shortcode arguments list.
 * @return array Array of attribute values keyed by attribute name.
 *               Returns empty array if there are no attributes
 *               or if the original arguments string cannot be parsed.
 */
function shortcode_parse_atts( $text ) {
	// Decodes like stripcslashes(), except that a hex or octal escape that decodes
	// to `<`, `>`, `"` or `'` produces `&lt;`, `&gt;`, `&quot;` or `&#039;`.
	$decode = static function ( $value ) {
		if ( ! str_contains( $value, '\\' ) ) {
			return $value;
		}

		return preg_replace_callback(
			'/\\\\(?:x[0-9A-Fa-f]{1,2}|[0-7]{1,3}|.)/s',
			static function ( $matches ) {
				$decoded = stripcslashes( $matches[0] );

				// A two-byte escape cannot decode to a structural character that the raw value lacks.
				if ( 2 === strlen( $matches[0] ) ) {
					return $decoded;
				}

				$structural = array(
					'<' => '&lt;',
					'>' => '&gt;',
					'"' => '&quot;',
					"'" => '&#039;',
				);

				return $structural[ $decoded ] ?? $decoded;
			},
			$value
		);
	};

	$atts    = array();
	$pattern = get_shortcode_atts_regex();
	$text    = preg_replace( "/[\x{00a0}\x{200b}]+/u", ' ', $text );
	if ( preg_match_all( $pattern, $text, $match, PREG_SET_ORDER ) ) {
		foreach ( $match as $m ) {
			if ( ! empty( $m[1] ) ) {
				$atts[ strtolower( $m[1] ) ] = $decode( $m[2] );
			} elseif ( ! empty( $m[3] ) ) {
				$atts[ strtolower( $m[3] ) ] = $decode( $m[4] );
			} elseif ( ! empty( $m[5] ) ) {
				$atts[ strtolower( $m[5] ) ] = $decode( $m[6] );
			} elseif ( isset( $m[7] ) && strlen( $m[7] ) ) {
				$atts[] = $decode( $m[7] );
			} elseif ( isset( $m[8] ) && strlen( $m[8] ) ) {
				$atts[] = $decode( $m[8] );
			} elseif ( isset( $m[9] ) ) {
				$atts[] = $decode( $m[9] );
			}
		}

		// Reject any unclosed HTML elements.
		foreach ( $atts as &$value ) {
			if ( str_contains( $value, '<' ) ) {
				if ( 1 !== preg_match( '/^[^<]*+(?:<[^>]*+>[^<]*+)*+$/', $value ) ) {
					$value = '';
				}
			}
		}
	}

	return $atts;
}

/**
 * Combines user attributes with known attributes and fill in defaults when needed.
 *
 * The pairs should be considered to be all of the attributes which are
 * supported by the caller and given as a list. The returned attributes will
 * only contain the attributes in the $pairs list.
 *
 * If the $atts list has unsupported attributes, then they will be ignored and
 * removed from the final returned list.
 *
 * @since 2.5.0
 *
 * @param array  $pairs     Entire list of supported attributes and their defaults.
 * @param array  $atts      User defined attributes in shortcode tag.
 * @param string $shortcode Optional. The name of the shortcode, provided for context to enable filtering
 * @return array Combined and filtered attribute list.
 */
function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$atts = (array) $atts;
	$out  = array();
	foreach ( $pairs as $name => $default ) {
		if ( array_key_exists( $name, $atts ) ) {
			$out[ $name ] = $atts[ $name ];
		} else {
			$out[ $name ] = $default;
		}
	}

	if ( $shortcode ) {
		/**
		 * Filters shortcode attributes.
		 *
		 * If the third parameter of the shortcode_atts() function is present then this filter is available.
		 * The third parameter, $shortcode, is the name of the shortcode.
		 *
		 * @since 3.6.0
		 * @since 4.4.0 Added the `$shortcode` parameter.
		 *
		 * @param array  $out       The output array of shortcode attributes.
		 * @param array  $pairs     The supported attributes and their defaults.
		 * @param array  $atts      The user defined shortcode attributes.
		 * @param string $shortcode The shortcode name.
		 */
		$out = apply_filters( "shortcode_atts_{$shortcode}", $out, $pairs, $atts, $shortcode );
	}

	return $out;
}

/**
 * Removes all shortcode tags from the given content.
 *
 * @since 2.5.0
 *
 * @global array $shortcode_tags
 *
 * @param string $content Content to remove shortcode tags.
 * @return string Content without shortcode tags.
 */
function strip_shortcodes( $content ) {
	global $shortcode_tags;

	if ( ! str_contains( $content, '[' ) ) {
		return $content;
	}

	if ( empty( $shortcode_tags ) || ! is_array( $shortcode_tags ) ) {
		return $content;
	}

	$tags_to_remove = array_keys( $shortcode_tags );

	/**
	 * Filters the list of shortcode tags to remove from the content.
	 *
	 * @since 4.7.0
	 *
	 * @param array  $tags_to_remove Array of shortcode tags to remove.
	 * @param string $content        Content shortcodes are being removed from.
	 */
	$tags_to_remove = apply_filters( 'strip_shortcodes_tagnames', $tags_to_remove, $content );

	if ( true !== apply_filters( 'shortcodes_force_legacy_parser', false ) ) {
		$unwanted  = array_fill_keys( $tags_to_remove, true );
		$buffer    = '';
		$was_at    = 0;
		$processor = new WP_Shortcode_Processor( $content );
		while ( $processor->next_shortcode() ) {
			if ( isset( $unwanted[ $processor->get_name() ] ) ) {
				$span    = $processor->get_span();
				$buffer .= substr( $content, $was_at, $span->start - $was_at );
				$was_at  = $span->start + $span->length;
			}
		}

		if ( 0 === $was_at ) {
			return $content;
		}

		if ( $was_at < strlen( $content ) ) {
			$buffer .= substr( $content, $was_at );
		}

		return $buffer;
	}

	// Find all registered tag names in $content.
	preg_match_all( '@\[([^<>&/\[\]\x00-\x20=]++)@', $content, $matches );

	$tagnames = array_intersect( $tags_to_remove, $matches[1] );

	if ( empty( $tagnames ) ) {
		return $content;
	}

	$content = do_shortcodes_in_html_tags( $content, true, $tagnames );

	$pattern = get_shortcode_regex( $tagnames );
	$content = preg_replace_callback( "/$pattern/", 'strip_shortcode_tag', $content );

	// Always restore square braces so we don't break things like <!--[if IE ]>.
	$content = unescape_invalid_shortcodes( $content );

	return $content;
}

/**
 * Strips a shortcode tag based on RegEx matches against post content.
 *
 * @since 3.3.0
 *
 * @param array $m RegEx matches against post content.
 * @return string|false The content stripped of the tag, otherwise false.
 */
function strip_shortcode_tag( $m ) {
	// Allow [[foo]] syntax for escaping a tag.
	if ( '[' === $m[1] && ']' === $m[6] ) {
		return substr( $m[0], 1, -1 );
	}

	return $m[1] . $m[6];
}

class WP_Shortcode_Processor {
	private $document;

	private $html_processor;

	private $recursion_mode = self::MODE_NON_RECURSIVE;

	private $parsing_spans = array();

	private $paused_parsing_spans = array();

	/**
	 * @var WP_Token_Map
	 */
	private $registered_shortcodes;

	private $bytes_already_parsed = 0;

	private $shortcode_starts_at = -1;

	private $shortcode_length = -1;

	private $shortcode_name = null;

	private $content_start_at = -1;

	private $content_length = -1;

	private $is_self_closing = false;

	private $closing_tags = array();

	private $closing_tags_at = array();

	private $closing_tags_lengths = array();

	public function __construct( string $document, ?array $recognized_tags = null, string $recursion_mode = self::MODE_NON_RECURSIVE ) {
		global $shortcode_tags;

		$this->document       = $document;
		$this->recursion_mode = $recursion_mode;

		$this->html_processor = new class( $document ) extends WP_HTML_Tag_Processor {
			public function attribute_thingy( $attribute_name ) {
				if ( true === $this->get_attribute( $attribute_name ) ) {
					return null;
				}

				$lexical_updates = $this->lexical_updates;
				$this->set_attribute( $attribute_name, true );
				$replacement = $this->lexical_updates[ $attribute_name ];
				$span
			}

			public function get_span() {
				$this->set_bookmark( 'here' );
				return $this->bookmarks['here'];
			}
		};

		/**
		 * @todo Optimize passing in a cached lookup.
		 */
		$this->registered_shortcodes = WP_Token_Map::from_array(
			array_fill_keys( $recognized_tags ?? array_keys( $shortcode_tags ), '' )
		);

		$this->find_closers();

		$this->parsing_spans[] = new WP_HTML_Span( 0, strlen( $document ) );
	}

	/**
	 * @see \has_shortcode()
	 *
	 * @param string $document
	 * @param string[] $shortcode_tag_names
	 * @return bool
	 */
	public static function contains_any_shortcode( string $document, string ...$shortcode_tag_names ): bool {
		/**
		 * @todo Fast lookup that starts with linear contiguous scans under a certain count
		 *       but then switches to a constant-time lookup after a certain size, to prevent
		 *       N✕M iteration when the sought-after key doesn’t exist. Quick filter?
		 */
		$sought_names = array_fill_keys( $shortcode_tag_names, true );
		$processor    = new self( $document, null, self::MODE_RECURSIVE );

		while ( $processor->next_shortcode() ) {
			if ( isset( $sought_names[ $processor->get_name() ] ) ) {
				return true;
			}
		}

		return false;
	}

	public static function find_all_shortcode_spans( string $document, ?array $recognized_tags = null ) {
		$processor = new self( $document, $recognized_tags, self::MODE_RECURSIVE );

		$shortcodes = array();
		while ( $processor->next_shortcode() ) {
			$shortcodes[] = array( $processor->shortcode_starts_at, $processor->shortcode_length, $processor->content_start_at, $processor->content_length );
			$shortcode    = substr( $document, $processor->shortcode_starts_at, $processor->shortcode_length );
			echo "\e[33m@ {$processor->shortcode_starts_at}\e[90m: \e[34m{$shortcode}\e[m\n";
		}

		return $shortcodes;
	}

	public function get_name(): ?string {
		return $this->shortcode_name;
	}

	public function get_span(): ?WP_HTML_Span {
		if ( $this->shortcode_starts_at < 0 ) {
			return null;
		}

		return new WP_HTML_Span( $this->shortcode_starts_at, $this->shortcode_length );
	}

	/**
	 * Run a single forward pass to detect potential closing shortcode tags.
	 *
	 * This pass at the start avoids a potentially quadratic search over the same
	 * content when finding closings for open tags, because it’s not known in advance
	 * if a shortcode tag is followed by a closer or not. If no closers exist, then
	 * for each opening shortcode tag, it would otherwise be necessary to scan the
	 * full document for each opener. This pre-scan limits the extent of that search.
	 *
	 * @since 7.2.0
	 */
	private function find_closers() {
		$document = $this->document;
		$at       = 0;
		$end      = strlen( $document );

		while ( $at < $end ) {
			$next_closer_at = strpos( $document, '[/', $at );
			if ( false === $next_closer_at ) {
				return;
			}

			$name_at = $next_closer_at + 2;

			$name_length = strcspn(
				$document,
				"\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0A\x0B\x0C\x0D\x0E\x0F" .
				"\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F\x20" .
				'&/<=>[]',
				$name_at
			);

			if ( 0 === $name_length ) {
				$at = $name_at;
				continue;
			}

			$after_name_at = $name_at + $name_length;

			if ( ']' !== ( $document[ $after_name_at ] ?? '' ) ) {
				$at = $after_name_at;
				continue;
			}

			$name = substr( $document, $name_at, $name_length );

			// Only shortcodes with registered names are recognized as shortcodes.
			if ( ! $this->registered_shortcodes->contains( $name ) ) {
				$at = $after_name_at;
				continue;
			}

			$this->closing_tags[ $name ]  = true;
			$this->closing_tags_at[]      = $next_closer_at;
			$this->closing_tags_lengths[] = $after_name_at + 1 - $next_closer_at;
			$at                           = $after_name_at + 1;
		}
	}

	private function enter_next_parsing_span(): void {
		array_shift( $this->parsing_spans );

		$parsing_span = $this->parsing_spans[0] ?? null;
		if ( null === $parsing_span ) {
			$this->bytes_already_parsed = strlen( $this->document );
			return;
		}

		// Are we re-entering a paused span?
		$unpaused_at                = array_pop( $this->paused_parsing_spans );
		$this->bytes_already_parsed = $unpaused_at ?? $parsing_span->start;
	}

	public function next_shortcode() {
		$parsing_span = $this->parsing_spans[0] ?? null;

		if ( null === $parsing_span ) {
			return false;
		}

		$document = $this->document;
		$at       = $this->bytes_already_parsed;
		$end      = $parsing_span->start + $parsing_span->length;

		$this->shortcode_starts_at = -1;
		$this->shortcode_length    = -1;
		$this->content_start_at    = -1;
		$this->content_length      = -1;
		$this->is_self_closing     = false;

		while ( $at < $end ) {
			$next_bracket_at = $at + strcspn( $document, '[', $at, $end - $at );
			if ( $next_bracket_at >= $end ) {
				$this->enter_next_parsing_span();
				return $this->next_shortcode();
			}

			$is_escaped_shortcode = '[' === ( $document[ $next_bracket_at + 1 ] ?? '' );
			$name_at              = $is_escaped_shortcode ? $next_bracket_at + 2 : $next_bracket_at + 1;

			// This only scans openers, because the closers have already been found.
			if ( '/' === ( $document[ $name_at ] ?? '' ) ) {
				$at = $name_at + 1;
				continue;
			}

			$name_length = strcspn(
				$document,
				"\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0A\x0B\x0C\x0D\x0E\x0F" .
				"\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F\x20" .
				'&/<=>[]',
				$name_at,
				$end - $name_at
			);

			if ( 0 === $name_length ) {
				$at = $name_at;
				continue;
			}

			$after_name = $name_at + $name_length;

			// Only shortcodes with registered names are recognized as shortcodes.
			$matched_length = 0;
			if (
				null === $this->registered_shortcodes->read_token( $document, $name_at, $matched_length, 'ascii-case-insensitive' ) ||
				$matched_length !== $name_length
			) {
				$at = $after_name;
				continue;
			}

			$end_at = $after_name + strcspn( $document, ']', $after_name, $end - $after_name );
			if ( $end_at >= $end ) {
				$this->enter_next_parsing_span();
				return $this->next_shortcode();
			}

			// This is a fully-escaped token, ignore.
			if ( $is_escaped_shortcode && ']' === ( $document[ $end_at + 1 ] ?? '' ) && ( $end_at + 1 ) < $end ) {
				$at = $end_at + 1;
				continue;
			}

			$this->shortcode_starts_at = $name_at - 1;
			$this->shortcode_length    = $end_at + 1 - $name_at + 1;

			if ( '/' === $document[ $end_at - 1 ] ) {
				$this->is_self_closing      = true;
				$this->bytes_already_parsed = $end_at + 1;
				return true;
			}

			/*
			 * Try to find a matching closing tag. If it exists, this has content,
			 * otherwise it’s just a standalone shortcode without content.
			 */
			$name                 = substr( $document, $name_at, $name_length );
			$this->shortcode_name = $name;

			// If no closer could potentially exist, this is a standalone tag.
			if ( ! isset( $this->closing_tags[ $name ] ) ) {
				$this->bytes_already_parsed = $end_at + 1;
				return true;
			}

			/*
			 * @todo Replace with a binary search if that is measured faster.
			 *       In most cases this list will be short, so it’s probably
			 *       better with a linear scan.
			 */
			foreach ( $this->closing_tags_at as $i => $closer_byte_offset ) {
				if ( $closer_byte_offset <= $end_at ) {
					continue;
				}

				$closer_length      = $this->closing_tags_lengths[ $i ];
				$closer_name_length = $closer_length - 3;

				// No closer exists within this parsing span.
				if ( $closer_byte_offset + $closer_length > $end ) {
					break;
				}

				// The search for the closing tag is a byte-for-byte match.
				if (
					$closer_name_length === $name_length &&
					0 === substr_compare( $document, $name, $closer_byte_offset + 2, $name_length )
				) {
					// Escaped shortcodes can capture content inside them too.
					if ( $is_escaped_shortcode && ']' === ( $document[ $closer_byte_offset + $closer_length ] ?? '' ) ) {
						$at = $closer_byte_offset + $closer_length + 1;
						continue 2;
					}

					// This has content.
					$this->bytes_already_parsed = $closer_byte_offset + $closer_length;
					$this->shortcode_length     = $this->bytes_already_parsed - $this->shortcode_starts_at;
					$this->content_start_at     = $end_at + 1;
					$this->content_length       = $closer_byte_offset - $end_at - 1;

					if ( self::MODE_RECURSIVE === $this->recursion_mode ) {
						$this->paused_parsing_spans[] = $this->bytes_already_parsed;
						array_unshift(
							$this->parsing_spans,
							new WP_HTML_Span( $this->content_start_at, $this->content_length )
						);
						$this->bytes_already_parsed = $this->content_start_at;
					}

					return true;
				}
			}

			// This is a standalone tag.
			$this->bytes_already_parsed = $end_at + 1;
			return true;
		}

		$this->enter_next_parsing_span();
		return $this->next_shortcode();
	}

	const MODE_RECURSIVE = 'recursive';

	const MODE_NON_RECURSIVE = 'non-recursive';
}
