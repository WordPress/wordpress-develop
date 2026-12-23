<?php
/**
 * Fixture for GetOptionDynamicFunctionReturnTypeExtension.
 *
 * @package WordPress
 */

declare(strict_types=1);

use function PHPStan\Testing\assertType;

// An option sanitized with absint().
assertType( 'int<0, max>|decimal-int-string|false', get_option( 'page_on_front' ) );

// An option cast with (int), which keeps negative numbers.
assertType( 'int|decimal-int-string|false', get_option( 'posts_per_page' ) );

// A URL.
assertType( 'string|false', get_option( 'siteurl' ) );

// A string.
assertType( 'string|false', get_option( 'blogname' ) );

// A boolean registered setting, read back as a string from the database.
assertType( "''|'0'|'1'|bool|int<0, 1>", get_option( 'use_smilies' ) );

// An option a core filter replaces with a bool on Multisite.
assertType( 'bool|int<0, max>|decimal-int-string', get_option( 'users_can_register' ) );

// An option a core filter replaces with a float.
assertType( 'float|string|false', get_option( 'gmt_offset' ) );

// The deprecated alias of an option.
assertType( 'string|false', get_option( 'blacklist_keys' ) );

// An explicit default takes the place of false.
assertType( 'string', get_option( 'date_format', '' ) );
assertType( 'int<0, max>|decimal-int-string', get_option( 'page_for_posts', 0 ) );
assertType( 'int|decimal-int-string|null', get_option( 'posts_per_rss', null ) );
assertType( 'string|false', get_option( 'date_format', false ) );

// A named default.
assertType( '0|string', get_option( 'date_format', default_value: 0 ) );
assertType( 'string|false', get_option( option: 'date_format' ) );

// A network option, read with get_site_option() instead.
assertType( 'mixed', get_option( 'illegal_names' ) );

// An option core does not sanitize.
assertType( 'mixed', get_option( 'active_plugins' ) );
assertType( 'mixed', get_option( 'unknown_option', 'default' ) );

/**
 * A union of option names.
 *
 * @param 'home'|'siteurl'          $url_option     URL option name.
 * @param 'siteurl'|'active_plugins' $mixed_option   Option name, one of which is not mapped.
 * @param string                     $dynamic_option Option name not known until runtime.
 * @param array<int, mixed>          $args           Arguments.
 */
function wp_tests_get_option_names( $url_option, $mixed_option, $dynamic_option, $args ) {
	assertType( 'string|false', get_option( $url_option ) );
	assertType( 'mixed', get_option( $mixed_option ) );

	// An option name that is not constant falls back to the declared type.
	assertType( 'mixed', get_option( $dynamic_option ) );
	assertType( 'mixed', get_option( "{$dynamic_option}_count" ) );

	// Unpacked arguments.
	assertType( 'mixed', get_option( ...$args ) );
}
