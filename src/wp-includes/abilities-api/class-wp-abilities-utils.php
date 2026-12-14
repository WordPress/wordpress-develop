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
	 * Normalizes the `allowed_abilities` argument of a post type or taxonomy.
	 *
	 * Null is kept, so every ability can use the object. An array keeps its unique string entries.
	 * Any other value lets no ability use the object, rather than all of them, and is reported as
	 * incorrect usage.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $allowed_abilities The `allowed_abilities` argument.
	 * @param string $function_name     The function to report incorrect usage for, such as `register_post_type`.
	 * @return list<string>|null The normalized list of ability names, or null for no limit.
	 */
	public static function normalize_allowed_abilities( $allowed_abilities, string $function_name ): ?array {
		if ( null === $allowed_abilities ) {
			return null;
		}

		if ( ! is_array( $allowed_abilities ) ) {
			_doing_it_wrong(
				$function_name,
				sprintf(
					/* translators: %s: allowed_abilities */
					__( 'The %s argument must be an array of ability names. No ability can use the object.' ),
					'<code>allowed_abilities</code>'
				),
				'7.3.0'
			);

			return array();
		}

		return array_values( array_unique( array_filter( $allowed_abilities, 'is_string' ) ) );
	}

	/**
	 * Determines whether the `show_in_abilities` and `allowed_abilities` values of a post type or
	 * taxonomy expose it to abilities, or to a given ability.
	 *
	 * `$show_in_abilities` must be exactly true. The values come from public properties that can
	 * change after registration, so other values, such as an array, never expose the object.
	 * Without an ability name, that is all that is checked. With one, a null `$allowed_abilities`
	 * lets every ability use the object, a list must include the ability name exactly, and any
	 * other value lets no ability use it.
	 *
	 * @since 7.3.0
	 *
	 * @see wp_is_post_type_exposed_to_abilities()
	 * @see wp_is_taxonomy_exposed_to_abilities()
	 *
	 * @param mixed       $show_in_abilities The `show_in_abilities` value.
	 * @param mixed       $allowed_abilities The `allowed_abilities` value.
	 * @param string|null $ability_name      The ability name, or null to check `$show_in_abilities` only.
	 * @return bool Whether the values expose the object.
	 */
	public static function is_exposed_to_abilities( $show_in_abilities, $allowed_abilities, ?string $ability_name ): bool {
		if ( true !== $show_in_abilities ) {
			return false;
		}

		if ( null === $ability_name || null === $allowed_abilities ) {
			return true;
		}

		return is_array( $allowed_abilities ) && in_array( $ability_name, $allowed_abilities, true );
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
