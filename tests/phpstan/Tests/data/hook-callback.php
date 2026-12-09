<?php
/**
 * Fixture for HookCallbackRule.
 *
 * @package WordPress
 */

// An action callback returning a value is not reported.
add_action( 'init', static function ( $value ): bool { return (bool) $value; } );

// A filter callback returning nothing is.
add_filter( 'the_title', static function ( $value ): void {} );

// So is an `$accepted_args` the callback cannot take, on an action as on a filter.
add_action( 'init', static function ( $a, $b ): void {} );
add_action( 'init', static function ( $value ): bool { return (bool) $value; }, 10, 2 );
add_filter( 'the_title', static function ( $title ): string { return $title; }, 10, 2 );
