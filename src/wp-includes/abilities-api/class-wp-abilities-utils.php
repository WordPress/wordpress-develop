<?php
/**
 * Abilities API: WP_Abilities_Utils class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Core class with the helpers that the core abilities share.
 *
 * This class is for internal core usage and is not supposed to be used by extenders
 * (plugins and/or themes). Its helpers may become part of the public API later.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Utils {

	/**
	 * Returns the field paths that the `fields` input of an ability accepts, in output order.
	 *
	 * Each field is followed by the path of each sub-field its schema declares, such as
	 * `title`, `title.raw` and `title.rendered`. To check whether a path is requested, use
	 * rest_is_field_included(): a field includes all of its sub-fields, while a sub-field
	 * path includes only that sub-field.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, array<string, mixed>> $properties The schemas of the fields, keyed by field name.
	 * @return list<string> The field paths.
	 */
	public static function get_field_paths( array $properties ): array {
		$paths = array();
		foreach ( $properties as $name => $schema ) {
			$paths[] = $name;

			foreach ( array_keys( (array) ( $schema['properties'] ?? array() ) ) as $sub_field ) {
				$paths[] = "{$name}.{$sub_field}";
			}
		}

		return $paths;
	}

	/**
	 * Checks whether the current user can read an attachment through the media abilities.
	 *
	 * An attachment that inherits its status is read through its parent. Before any
	 * capability is checked, the parent chain is walked while its posts inherit their
	 * status, to find loops:
	 *
	 * - A loop of two or more posts is not readable. The status lookup of attachments
	 *   that are each other's parent never ends, so the loop must be found first.
	 * - An attachment that is its own parent counts as unattached.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post The attachment.
	 * @return bool Whether the attachment can be read.
	 */
	public static function is_readable_media( WP_Post $post ): bool {
		$seen    = array( $post->ID => true );
		$current = $post;
		while ( 'inherit' === $current->post_status && (int) $current->post_parent > 0 && (int) $current->post_parent !== $current->ID ) {
			if ( isset( $seen[ (int) $current->post_parent ] ) ) {
				return false;
			}

			$current = get_post( (int) $current->post_parent );
			if ( ! $current instanceof WP_Post ) {
				break;
			}

			$seen[ $current->ID ] = true;
		}

		return self::can_read_media_or_parent( $post );
	}

	/**
	 * Checks whether the current user can read an attachment or one of its parents.
	 *
	 * The parent chain must already be known to be free of loops. A post is readable when:
	 *
	 * - Its status is public, such as `publish`, or the current user can read it.
	 * - It inherits its status and has no parent, or its parent no longer exists.
	 * - It inherits its status, its parent's post type has `show_in_abilities` on, and
	 *   the parent is readable by this same check.
	 *
	 * The parent only matters when the current user cannot read the post itself.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post The attachment or a parent of it.
	 * @return bool Whether the post can be read.
	 */
	private static function can_read_media_or_parent( WP_Post $post ): bool {
		$status_object = get_post_status_object( $post->post_status );
		if ( ( $status_object && $status_object->public ) || current_user_can( 'read_post', $post->ID ) ) {
			return true;
		}

		if ( 'inherit' !== $post->post_status ) {
			return false;
		}

		$parent_id = (int) $post->post_parent;
		$parent    = $parent_id > 0 && $parent_id !== $post->ID ? get_post( $parent_id ) : null;
		if ( ! $parent instanceof WP_Post ) {
			return true;
		}

		$parent_type = get_post_type_object( $parent->post_type );

		return $parent_type instanceof WP_Post_Type && $parent_type->show_in_abilities && self::can_read_media_or_parent( $parent );
	}

	/**
	 * Formats a date in the site's timezone, for the output of an ability.

	 *
	 * @since 7.3.0
	 *
	 * @param DateTimeImmutable|string|false $date The date, such as the result of get_post_datetime(), or a date
	 *                                             stored in GMT, such as the `user_registered` column.
	 * @return string|null The ISO 8601 date, or null when there is no valid date.
	 */
	public static function format_site_date( $date ): ?string {
		return self::format_date( $date, wp_timezone() );
	}

	/**
	 * Formats a date in GMT, for the output of an ability.
	 *
	 * @since 7.3.0
	 *
	 * @param DateTimeImmutable|string|false $date The date, such as the result of get_post_datetime(), or a date
	 *                                             stored in GMT, such as the `user_registered` column.
	 * @return string|null The ISO 8601 date, or null when there is no valid date.
	 */
	public static function format_gmt_date( $date ): ?string {
		return self::format_date( $date, new DateTimeZone( 'UTC' ) );
	}

	/**
	 * Formats a date as an ISO 8601 string that the `date-time` format accepts.
	 *
	 * @since 7.3.0
	 *
	 * @param DateTimeImmutable|string|false $date     The date, or a date stored in GMT.
	 * @param DateTimeZone                   $timezone The timezone to format the date in.
	 * @return string|null The ISO 8601 date, or null when there is no valid date.
	 */
	private static function format_date( $date, DateTimeZone $timezone ): ?string {
		if ( is_string( $date ) ) {
			// The timezone is set, since the PHP default timezone may not be UTC.
			$date = date_create_immutable_from_format( 'Y-m-d H:i:s', $date, new DateTimeZone( 'UTC' ) );
		}

		if ( ! $date ) {
			return null;
		}

		/*
		 * A malformed stored date can still parse, since out-of-range parts roll over: a zero
		 * date formats with a negative year, and converting a date at either end of the range
		 * can push its year outside four digits. The `date-time` format rejects these, which
		 * would fail output validation for the whole call, so they are reported as null.
		 */
		$formatted = $date->setTimezone( $timezone )->format( 'c' );

		return false !== rest_parse_date( $formatted ) ? $formatted : null;
	}
}
