<?php
require_once __DIR__ . '/class-basic-object.php';

/**
 * Retrieves PHPUnit runner version.
 *
 * @return string|int The version number, or 0 if PHPUnit is not loaded.
 */
function tests_get_phpunit_version() {
	if ( class_exists( 'PHPUnit\Runner\Version' ) ) {
		$version = PHPUnit\Runner\Version::id();
	} elseif ( class_exists( 'PHPUnit_Runner_Version' ) ) {
		$version = PHPUnit_Runner_Version::id();
	} else {
		$version = 0;
	}

	return $version;
}

/**
 * Resets various `$_SERVER` variables that can get altered during tests.
 */
function tests_reset__SERVER() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	$_SERVER['HTTP_HOST']       = WP_TESTS_DOMAIN;
	$_SERVER['REMOTE_ADDR']     = '127.0.0.1';
	$_SERVER['REQUEST_METHOD']  = 'GET';
	$_SERVER['REQUEST_URI']     = '';
	$_SERVER['SERVER_NAME']     = WP_TESTS_DOMAIN;
	$_SERVER['SERVER_PORT']     = '80';
	$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';

	unset( $_SERVER['HTTP_REFERER'] );
	unset( $_SERVER['HTTPS'] );
}

/**
 * Adds hooks before loading WP.
 *
 * @since UT (3.7.0)
 *
 * @see add_filter()
 * @global WP_Hook[] $wp_filter A multidimensional array of all hooks and the callbacks hooked to them.
 *
 * @param string   $hook_name     The name of the filter to add the callback to.
 * @param callable $callback      The callback to be run when the filter is applied.
 * @param int      $priority      Optional. Used to specify the order in which the functions
 *                                associated with a particular action are executed.
 *                                Lower numbers correspond with earlier execution,
 *                                and functions with the same priority are executed
 *                                in the order in which they were added to the action. Default 10.
 * @param int      $accepted_args Optional. The number of arguments the function accepts. Default 1.
 * @return true Always returns true.
 */
function tests_add_filter( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
	global $wp_filter;

	if ( function_exists( 'add_filter' ) ) {
		add_filter( $hook_name, $callback, $priority, $accepted_args );
	} else {
		$idx = _test_filter_build_unique_id( $hook_name, $callback, $priority );

		$wp_filter[ $hook_name ][ $priority ][ $idx ] = array(
			'function'      => $callback,
			'accepted_args' => $accepted_args,
		);
	}

	return true;
}

/**
 * Generates a unique function ID based on the given arguments.
 *
 * @since UT (3.7.0)
 *
 * @see _wp_filter_build_unique_id()
 *
 * @param string                $hook_name Unused. The name of the filter to build ID for.
 * @param callable|string|array $callback  The callback to generate ID for. The callback may
 *                                         or may not exist.
 * @param int                   $priority  Unused. The order in which the functions
 *                                         associated with a particular action are executed.
 * @return string|null Unique function ID for usage as array key, or null if it couldn't be determined.
 */
function _test_filter_build_unique_id( $hook_name, $callback, $priority ) {
	if ( is_string( $callback ) ) {
		return $callback;
	}

	if ( is_object( $callback ) ) {
		/*
		 * The prefix keeps the ID from being the decimal representation of an integer. PHP casts such a
		 * string to int when it is used as an array key, which would change the type of the keys in
		 * WP_Hook::$callbacks and break consumers that pass them to string functions.
		 */
		return 'spl_object_id:' . spl_object_id( $callback );
	}

	if ( ! isset( $callback[1] ) || ! is_string( $callback[1] ) ) {
		return null;
	}

	if ( is_object( $callback[0] ) ) {
		// Object class calling.
		return ( (string) spl_object_id( $callback[0] ) ) . $callback[1];
	} elseif ( is_string( $callback[0] ) ) {
		// Static calling.
		return $callback[0] . '::' . $callback[1];
	}

	return null;
}

/**
 * Deletes all data from the database, except:
 * - The default category.
 * - The default user.
 */
function _delete_all_data() {
	global $wpdb;

	// Retrieve all attachment posts, and delete them along with the attached media.
	$attachments = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment'" );
	foreach ( $attachments as $attachment ) {
		wp_delete_attachment( $attachment, true );
	}

	foreach ( array(
		$wpdb->posts,
		$wpdb->postmeta,
		$wpdb->comments,
		$wpdb->commentmeta,
		$wpdb->term_relationships,
		$wpdb->termmeta,
	) as $table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table}" );
	}

	foreach ( array(
		$wpdb->terms,
		$wpdb->term_taxonomy,
	) as $table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table} WHERE term_id != 1" );
	}

	$wpdb->query( "UPDATE {$wpdb->term_taxonomy} SET count = 0" );

	$wpdb->query( "DELETE FROM {$wpdb->users} WHERE ID != 1" );
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE user_id != 1" );

	// The raw deletes skip the network user count update.
	if ( is_multisite() ) {
		wp_update_network_user_counts();
	}
}

/**
 * Deletes all posts from the database.
 */
function _delete_all_posts() {
	global $wpdb;

	$all_posts = $wpdb->get_results( "SELECT ID, post_type from {$wpdb->posts}", ARRAY_A );
	if ( ! $all_posts ) {
		return;
	}

	foreach ( $all_posts as $data ) {
		if ( 'attachment' === $data['post_type'] ) {
			wp_delete_attachment( $data['ID'], true );
		} else {
			wp_delete_post( $data['ID'], true );
		}
	}
}

/**
 * Handles the WP die handler by outputting the given values as text.
 *
 * @since UT (3.7.0)
 * @since 6.1.0 The `$message` parameter can accept a `WP_Error` object.
 *
 * @param string|WP_Error $message Error message or WP_Error object.
 * @param string          $title   Error title.
 * @param array           $args    Arguments passed to wp_die().
 */
function _wp_die_handler( $message, $title = '', $args = array() ) {
	if ( ! $GLOBALS['_wp_die_disabled'] ) {
		_wp_die_handler_txt( $message, $title, $args );
	} else {
		// Ignore at our peril.
	}
}

/**
 * Disables the WP die handler.
 *
 * @since UT (3.7.0)
 */
function _disable_wp_die() {
	$GLOBALS['_wp_die_disabled'] = true;
}

/**
 * Enables the WP die handler.
 *
 * @since UT (3.7.0)
 */
function _enable_wp_die() {
	$GLOBALS['_wp_die_disabled'] = false;
}

/**
 * Returns the die handler.
 *
 * @since UT (3.7.0)
 *
 * @return string The die handler.
 */
function _wp_die_handler_filter() {
	return '_wp_die_handler';
}

/**
 * Returns the die handler.
 *
 * @since 4.9.0
 *
 * @return string The die handler.
 */
function _wp_die_handler_filter_exit() {
	return '_wp_die_handler_exit';
}

/**
 * Dies without an exit.
 *
 * @since 4.0.0
 * @since 6.1.0 The `$message` parameter can accept a `WP_Error` object.
 *
 * @param string|WP_Error $message Error message or WP_Error object.
 * @param string          $title   Error title.
 * @param array           $args    Arguments passed to wp_die().
 */
function _wp_die_handler_txt( $message, $title, $args ) {
	list( $message, $title, $args ) = _wp_die_process_input( $message, $title, $args );

	$message = html_entity_decode( strip_tags( $message ) );
	$title   = html_entity_decode( strip_tags( $title ) );

	echo "\033[0;31m";
	echo "\nwp_die() called\n";
	echo "Message: $message\n";
	echo "\033[0m";

	if ( ! empty( $title ) ) {
		echo "Title: $title\n";
	}

	if ( ! empty( $args ) ) {
		echo "Args:\n";
		foreach ( $args as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				$value = var_export( $value, true );
			}

			echo "\t$key: $value\n";
		}
	}
}

/**
 * Dies with an exit.
 *
 * @since 4.9.0
 * @since 6.1.0 The `$message` parameter can accept a `WP_Error` object.
 *
 * @param string|WP_Error $message Error message or WP_Error object.
 * @param string          $title   Error title.
 * @param array           $args    Arguments passed to wp_die().
 */
function _wp_die_handler_exit( $message, $title, $args ) {
	list( $message, $title, $args ) = _wp_die_process_input( $message, $title, $args );

	$message = html_entity_decode( strip_tags( $message ) );
	$title   = html_entity_decode( strip_tags( $title ) );

	echo "\033[0;31m";
	echo "\nwp_die() called\n";
	echo "Message: $message\n";
	echo "\033[0m";

	if ( ! empty( $title ) ) {
		echo "Title: $title\n";
	}

	if ( ! empty( $args ) ) {
		echo "Args:\n";
		foreach ( $args as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				$value = var_export( $value, true );
			}

			echo "\t$key: $value\n";
		}
	}

	exit( 1 );
}

/*
 * Permalink structure used by default in the test suite, matching the default
 * for new installs. Tests that need plain permalinks should call
 * `$this->set_permalink_structure( '' )`.
 */
define( 'WP_TESTS_DEFAULT_PERMALINK_STRUCTURE', '/%year%/%monthnum%/%day%/%postname%/' );

/**
 * Set a permalink structure.
 *
 * Hooked as a callback to the 'populate_options' action, we use this function to set a permalink structure during
 * `wp_install()`, so that WP doesn't attempt to do a time-consuming remote request.
 *
 * @since 4.2.0
 */
function _set_default_permalink_structure_for_tests() {
	update_option( 'permalink_structure', WP_TESTS_DEFAULT_PERMALINK_STRUCTURE );
}

/**
 * Helper used with the `upload_dir` filter to remove the /year/month sub directories from the uploads path and URL.
 *
 * @return array The altered array.
 */
function _upload_dir_no_subdir( $uploads ) {
	$subdir = $uploads['subdir'];

	$uploads['subdir'] = '';
	$uploads['path']   = str_replace( $subdir, '', $uploads['path'] );
	$uploads['url']    = str_replace( $subdir, '', $uploads['url'] );

	return $uploads;
}

/**
 * Helper used with the `upload_dir` filter to set https upload URL.
 *
 * @return array The altered array.
 */
function _upload_dir_https( $uploads ) {
	$uploads['url']     = str_replace( 'http://', 'https://', $uploads['url'] );
	$uploads['baseurl'] = str_replace( 'http://', 'https://', $uploads['baseurl'] );

	return $uploads;
}

/**
 * Builds the upload base URL used throughout the test suite.
 *
 * @param string $path   Path/filename to append after the uploads URL. No leading slash needed.
 * @param string $scheme URL scheme, 'http' or 'https'.
 * @return string The upload URL.
 */
function _upload_get_url( $path = '', $scheme = 'http' ) {
	$uploads = defined( 'UPLOADS' ) ? UPLOADS : 'wp-content/uploads';

	return $scheme . '://' . WP_TESTS_DOMAIN . '/' . trailingslashit( $uploads ) . ltrim( $path, '/' );
}

/**
 * Use the Spy_REST_Server class for the REST server.
 *
 * @return string The server class name.
 */
function _wp_rest_server_class_filter() {
	return 'Spy_REST_Server';
}

// Skip `setcookie` calls in auth_cookie functions due to warning:
// Cannot modify header information - headers already sent by...
tests_add_filter( 'send_auth_cookies', '__return_false' );

/**
 * After the init action has been run once, trying to re-register block types can cause
 * _doing_it_wrong warnings. To avoid this, unhook the block registration functions.
 *
 * @since 5.0.0
 */
function _unhook_block_registration() {
	// Block types.
	require __DIR__ . '/unregister-blocks-hooks.php';
	remove_action( 'init', 'register_core_block_types_from_metadata' );
	remove_action( 'init', 'register_block_core_legacy_widget' );
	remove_action( 'init', 'register_block_core_widget_group' );
	remove_action( 'init', 'register_core_block_types_from_metadata' );

	// Block binding sources.
	remove_action( 'init', '_register_block_bindings_pattern_overrides_source' );
	remove_action( 'init', '_register_block_bindings_post_data_source' );
	remove_action( 'init', '_register_block_bindings_post_meta_source' );
	remove_action( 'init', '_register_block_bindings_term_data_source' );
}
tests_add_filter( 'init', '_unhook_block_registration', 1000 );

/**
 * After the init action has been run once, trying to re-register font collections can cause
 * errors. To avoid this, unhook the font registration functions.
 *
 * @since 6.5.0
 */
function _unhook_font_registration() {
	remove_action( 'init', '_wp_register_default_font_collections' );
}
tests_add_filter( 'init', '_unhook_font_registration', 1000 );

/**
 * After the init action has been run once, trying to re-register icon collections and icons
 * can cause errors. To avoid this, unhook the icon registration functions.
 *
 * @since 7.1.0
 */
function _unhook_icon_registration() {
	remove_action( 'init', '_wp_register_default_icon_collections', 0 );
	remove_action( 'init', '_wp_register_default_icons' );
}
tests_add_filter( 'init', '_unhook_icon_registration', 1000 );

/**
 * After the init action has been run once, trying to re-register connector settings can cause
 * duplicate registrations. To avoid this, unhook the connector registration functions.
 *
 * @since 7.0.0
 */
function _unhook_connector_registration() {
	remove_action( 'init', '_wp_register_default_connector_settings', 20 );
	remove_action( 'init', '_wp_connectors_pass_default_keys_to_ai_client', 20 );
}
tests_add_filter( 'init', '_unhook_connector_registration', 1000 );

/**
 * Before the abilities API categories init action runs, unhook the core ability
 * categories registration function to prevent core categories from being registered
 * during tests.
 *
 * @since 6.9.0
 */
function _unhook_core_ability_categories_registration() {
	remove_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
}
tests_add_filter( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );

/**
 * Before the abilities API init action runs, unhook the core abilities
 * registration function to prevent core abilities from being registered during tests.
 *
 * @since 6.9.0
 */
function _unhook_core_abilities_registration() {
	remove_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
}
tests_add_filter( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
