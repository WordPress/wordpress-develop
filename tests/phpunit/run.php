<?php
/**
 * Runs PHPUnit with the configuration file that matches the installed version of PHPUnit.
 *
 * Uses the current PHP executable (such as Composer's `@php`) without POSIX shell
 * command substitution so `composer test` works natively on Windows as well as
 * macOS, Linux, and Docker.
 *
 * When an explicit `-c`, `--configuration`, or `--no-configuration` option is passed,
 * automatic configuration selection is skipped so the caller's override is honored.
 *
 * Usage:
 *
 *     composer test
 *     composer test -- --version
 *     composer test -- --filter test_name
 *     composer test -- -c tests/phpunit/multisite.xml
 *
 * @package WordPress
 */

if ( 'cli' !== PHP_SAPI ) {
	fwrite( STDERR, "This script must be run from the command line.\n" );
	exit( 1 );
}

$root    = dirname( __DIR__, 2 );
$phpunit = $root . '/vendor/phpunit/phpunit/phpunit';

// $argv is only populated when register_argc_argv is on, so read it defensively.
$args = array();
foreach ( (array) ( $_SERVER['argv'] ?? array() ) as $arg ) {
	if ( is_string( $arg ) ) {
		$args[] = $arg;
	}
}
array_shift( $args );

// Respect explicit configuration options passed by the caller.
$has_explicit_config = false;
foreach ( $args as $arg ) {
	if ( '--' === $arg ) {
		break;
	}

	if (
		'-c' === $arg ||
		'--configuration' === $arg ||
		'--no-configuration' === $arg ||
		0 === strpos( $arg, '-c' ) ||
		0 === strpos( $arg, '--configuration=' )
	) {
		$has_explicit_config = true;
		break;
	}
}

$phpunit_args = $args;

if ( ! $has_explicit_config ) {
	$config_process = proc_open(
		array( PHP_BINARY, __DIR__ . '/phpunit-config.php' ),
		array(
			1 => array( 'pipe', 'w' ),
			2 => STDERR,
		),
		$config_pipes
	);

	if ( ! is_resource( $config_process ) ) {
		fwrite( STDERR, "Failed to determine the PHPUnit configuration file.\n" );
		exit( 1 );
	}

	$config = trim( (string) stream_get_contents( $config_pipes[1] ) );
	fclose( $config_pipes[1] );
	$config_exit = proc_close( $config_process );

	if ( 0 !== $config_exit || '' === $config ) {
		exit( 0 !== $config_exit ? $config_exit : 1 );
	}

	array_unshift( $phpunit_args, '-c', $config );
}

$process = proc_open(
	array( PHP_BINARY, $phpunit, ...$phpunit_args ),
	array(
		0 => STDIN,
		1 => STDOUT,
		2 => STDERR,
	),
	$pipes
);

if ( ! is_resource( $process ) ) {
	fwrite( STDERR, "Failed to start PHPUnit.\n" );
	exit( 1 );
}

exit( proc_close( $process ) );
