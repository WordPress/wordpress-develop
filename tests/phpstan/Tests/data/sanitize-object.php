<?php
/**
 * Fixture for SanitizeObjectDynamicFunctionReturnTypeExtension.
 *
 * @package WordPress
 */

declare(strict_types=1);

use function PHPStan\Testing\assertType;

/**
 * In the 'raw' context, sanitize_post() casts the integer fields, leaves the others as they are, and sets the filter.
 *
 * @param object{ ID: decimal-int-string, post_author: decimal-int-string, post_title: string, post_parent: decimal-int-string, menu_order: decimal-int-string, ancestors: list<decimal-int-string> }&stdClass $post_object Post row.
 * @param array{ ID: decimal-int-string, post_title: string, post_parent?: decimal-int-string } $post_array Post array.
 * @param object{ post_title: string }&stdClass $post_without_id Post without an ID.
 */
function wp_tests_sanitize_post_raw( object $post_object, array $post_array, object $post_without_id ): void {
	assertType( "object{ID: int, post_author: decimal-int-string, post_title: string, post_parent: int, menu_order: int, ancestors: array<int<0, max>>, filter: 'raw'}&stdClass", sanitize_post( $post_object, 'raw' ) );
	assertType( "array{ID: int, post_title: string, post_parent?: int, filter: 'raw'}", sanitize_post( $post_array, 'raw' ) );
	assertType( "object{post_title: string, ID: int, filter: 'raw'}&stdClass", sanitize_post( $post_without_id, 'raw' ) );
}

/**
 * A post already sanitized in the context is returned as it is.
 *
 * @param object{ ID: int, post_title: string, filter: 'raw' }&stdClass $raw_post     Post sanitized in the 'raw' context.
 * @param object{ ID: decimal-int-string, filter: string }&stdClass  $unknown_post Post sanitized in an unknown context.
 */
function wp_tests_sanitize_post_already_filtered( object $raw_post, object $unknown_post ): void {
	assertType( "object{ID: int, post_title: string, filter: 'raw'}&stdClass", sanitize_post( $raw_post, 'raw' ) );
	assertType( "(object{ID: int, filter: 'raw'}&stdClass)|(object{ID: decimal-int-string, filter: string}&stdClass)", sanitize_post( $unknown_post, 'raw' ) );
}

/**
 * Other contexts, and posts which are not shapes, have the declared type.
 *
 * @param object{ ID: decimal-int-string, post_title: string }&stdClass $post_object Post row.
 * @param string                                                     $context     Context.
 */
function wp_tests_sanitize_post_declared( object $post_object, WP_Post $wp_post, stdClass $std_post, string $context ): void {
	assertType( 'stdClass', sanitize_post( $post_object ) );
	assertType( 'stdClass', sanitize_post( $post_object, 'display' ) );
	assertType( 'stdClass', sanitize_post( $post_object, $context ) );
	assertType( 'WP_Post', sanitize_post( $wp_post, 'raw' ) );
	assertType( 'stdClass', sanitize_post( $std_post, 'raw' ) );
}

/**
 * Of a union, each member is sanitized, unless one is not a shape.
 *
 * @param (object{ ID: decimal-int-string }&stdClass)|array{ ID: decimal-int-string } $post_shapes Post object or array.
 * @param (object{ ID: decimal-int-string }&stdClass)|WP_Post                        $post_mixed  Post row or object.
 */
function wp_tests_sanitize_post_union( $post_shapes, $post_mixed ): void {
	assertType( "array{ID: int, filter: 'raw'}|(object{ID: int, filter: 'raw'}&stdClass)", sanitize_post( $post_shapes, 'raw' ) );
	assertType( 'stdClass|WP_Post', sanitize_post( $post_mixed, 'raw' ) );
}

/**
 * sanitize_term() and sanitize_category() sanitize only the term fields which are set, so a null stays null.
 *
 * @param object{ term_id: decimal-int-string, name: string, parent: decimal-int-string|null, taxonomy: string, custom: decimal-int-string }&stdClass $term Term row.
 * @param array{ term_id: decimal-int-string, slug: string, count?: decimal-int-string } $term_array Term array.
 */
function wp_tests_sanitize_term_raw( object $term, array $term_array ): void {
	assertType( "object{term_id: int<0, max>, name: string, parent: int<0, max>|null, taxonomy: string, custom: decimal-int-string, filter: 'raw'}&stdClass", sanitize_term( $term, 'category', 'raw' ) );
	assertType( "array{term_id: int<0, max>, slug: string, count?: int<0, max>, filter: 'raw'}", sanitize_term( $term_array, 'post_tag', 'raw' ) );
	assertType( "object{term_id: int<0, max>, name: string, parent: int<0, max>|null, taxonomy: string, custom: decimal-int-string, filter: 'raw'}&stdClass", sanitize_category( $term, 'raw' ) );
	assertType( 'object', sanitize_term( $term, 'category', 'display' ) );
}

/**
 * sanitize_bookmark() sanitizes only the bookmark fields which are set, and sets no filter.
 *
 * @param object{ link_id: decimal-int-string, link_name: string, link_target: string, link_visible: string, link_rating: decimal-int-string, link_category: decimal-int-string }&stdClass $bookmark Bookmark row.
 */
function wp_tests_sanitize_bookmark_raw( object $bookmark ): void {
	assertType( "object{link_id: int, link_name: string, link_target: ''|'_blank'|'_top', link_visible: string|null, link_rating: int, link_category: array<int, int<0, max>>}&stdClass", sanitize_bookmark( $bookmark, 'raw' ) );
}
