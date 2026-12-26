<?php
/**
 * WordPress Administration release channels API.
 *
 * @package WordPress
 * @subpackage Administration
 * @since 7.3.0
 */

/**
 * Installs and activates the plugins the site's release channel calls for.
 *
 * Only plugins that aren't installed yet are installed. Plugins already
 * installed are left as they are, so a plugin the user deactivated stays
 * off. Newly installed plugins are activated on the current site and, when
 * plugin auto-updates are enabled, set to update automatically. A plugin
 * whose dependencies aren't active, or a network-only plugin on multisite,
 * is left installed but inactive. Leaving a channel removes nothing.
 *
 * Callers are responsible for capability checks.
 *
 * @since 7.3.0
 *
 * @param string[] $skip Optional. WordPress.org slugs of plugins not to install. Default empty array.
 * @return array<string, string|WP_Error>|WP_Error Plugin file for each installed plugin,
 *                                                 or a WP_Error for each that failed, keyed by slug.
 *                                                 WP_Error if plugins can't be installed on this site.
 */
function wp_install_release_channel_plugins( array $skip = array() ) {
	if ( ! wp_is_file_mod_allowed( 'release_channel_plugins' ) ) {
		return new WP_Error(
			'release_channel_plugins_disallowed',
			__( 'Plugins cannot be installed on this site.' )
		);
	}

	require_once ABSPATH . 'wp-admin/includes/plugin.php';

	$installed = array();

	foreach ( array_keys( get_plugins() ) as $plugin_file ) {
		$installed[ _wp_get_release_channel_plugin_slug( $plugin_file ) ] = true;
	}

	$slugs = array();

	foreach ( wp_get_plugins_for_release_channel() as $slug ) {
		if ( ! isset( $installed[ $slug ] ) && ! in_array( $slug, $skip, true ) ) {
			$slugs[] = $slug;
		}
	}

	$results = array();
	$pending = array();

	foreach ( $slugs as $slug ) {
		$plugin_file = _wp_install_release_channel_plugin( $slug );

		if ( is_wp_error( $plugin_file ) ) {
			$results[ $slug ] = $plugin_file;
		} else {
			$pending[ $slug ] = $plugin_file;
		}
	}

	/*
	 * Activate plugins once their dependencies are active, so a plugin that
	 * requires another one from the same list doesn't depend on list order.
	 */
	do {
		$activated = false;

		foreach ( $pending as $slug => $plugin_file ) {
			if ( _wp_get_release_channel_plugin_unmet_dependencies( $plugin_file ) ) {
				continue;
			}

			$results[ $slug ] = _wp_activate_release_channel_plugin( $slug, $plugin_file );
			unset( $pending[ $slug ] );
			$activated = true;
		}
	} while ( $activated && $pending );

	foreach ( $pending as $slug => $plugin_file ) {
		$results[ $slug ] = new WP_Error(
			'release_channel_plugin_unmet_dependencies',
			sprintf(
				/* translators: 1: Plugin slug, 2: Comma-separated list of plugin slugs. */
				__( 'The %1$s plugin requires these plugins to be installed and activated first: %2$s.' ),
				$slug,
				implode( ', ', _wp_get_release_channel_plugin_unmet_dependencies( $plugin_file ) )
			)
		);
	}

	$ordered = array();

	foreach ( $slugs as $slug ) {
		$ordered[ $slug ] = $results[ $slug ];
	}

	return $ordered;
}

/**
 * Installs one release channel plugin.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $slug WordPress.org plugin slug.
 * @return string|WP_Error Plugin file on success, WP_Error on failure.
 */
function _wp_install_release_channel_plugin( string $slug ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/update.php';

	$api = plugins_api(
		'plugin_information',
		array(
			'slug'   => $slug,
			'fields' => array(
				'sections'       => false,
				'language_packs' => true,
			),
		)
	);

	if ( is_wp_error( $api ) ) {
		return $api;
	}

	if ( ! is_object( $api ) || empty( $api->download_link ) || ! is_string( $api->download_link ) ) {
		return new WP_Error(
			'release_channel_plugin_not_found',
			/* translators: %s: Plugin slug. */
			sprintf( __( 'The %s plugin could not be found.' ), $slug )
		);
	}

	$skin     = new Automatic_Upgrader_Skin();
	$upgrader = new Plugin_Upgrader( $skin );
	$result   = $upgrader->install( $api->download_link );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	if ( is_wp_error( $skin->result ) ) {
		return $skin->result;
	}

	$plugin_file = $upgrader->plugin_info();

	if ( ! $result || ! $plugin_file ) {
		return new WP_Error(
			'release_channel_plugin_install_failed',
			/* translators: %s: Plugin slug. */
			sprintf( __( 'The %s plugin could not be installed.' ), $slug )
		);
	}

	return $plugin_file;
}

/**
 * Activates one newly installed release channel plugin and turns on its auto-updates.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $slug        WordPress.org plugin slug.
 * @param string $plugin_file Plugin file, relative to the plugins directory.
 * @return string|WP_Error Plugin file on success, WP_Error on failure.
 */
function _wp_activate_release_channel_plugin( string $slug, string $plugin_file ) {
	// activate_plugin() would turn a network-only plugin on for the whole network.
	if ( is_multisite() && is_network_only_plugin( $plugin_file ) ) {
		return new WP_Error(
			'release_channel_plugin_network_only',
			/* translators: %s: Plugin slug. */
			sprintf( __( 'The %s plugin can only be activated for the whole network.' ), $slug )
		);
	}

	$activated = activate_plugin( $plugin_file );

	// A plugin that printed output while activating is still active.
	if ( is_wp_error( $activated ) && ! is_plugin_active( $plugin_file ) ) {
		return $activated;
	}

	if ( wp_is_auto_update_enabled_for_type( 'plugin' ) ) {
		$auto_updates = (array) get_site_option( 'auto_update_plugins', array() );

		if ( ! in_array( $plugin_file, $auto_updates, true ) ) {
			$auto_updates[] = $plugin_file;
			update_site_option( 'auto_update_plugins', $auto_updates );
		}
	}

	return is_wp_error( $activated ) ? $activated : $plugin_file;
}

/**
 * Gets the WordPress.org slug for an installed plugin file.
 *
 * Matches how plugin dependencies identify plugins, including single-file
 * plugins such as Hello Dolly.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $plugin_file Plugin file, relative to the plugins directory.
 * @return string Plugin slug.
 */
function _wp_get_release_channel_plugin_slug( string $plugin_file ): string {
	if ( 'hello.php' === $plugin_file ) {
		return 'hello-dolly';
	}

	return str_contains( $plugin_file, '/' ) ? dirname( $plugin_file ) : basename( $plugin_file, '.php' );
}

/**
 * Lists the plugins a newly installed plugin requires that aren't active.
 *
 * WP_Plugin_Dependencies reads plugin headers once per request, so it doesn't
 * know about plugins installed after that. This reads the new plugin's
 * Requires Plugins header directly instead.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $plugin_file Plugin file, relative to the plugins directory.
 * @return string[] Slugs of required plugins that aren't installed and active.
 */
function _wp_get_release_channel_plugin_unmet_dependencies( string $plugin_file ): array {
	$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );

	if ( empty( $plugin_data['RequiresPlugins'] ) ) {
		return array();
	}

	$active = array();

	foreach ( array_keys( get_plugins() ) as $installed_file ) {
		if ( is_plugin_active( $installed_file ) ) {
			$active[ _wp_get_release_channel_plugin_slug( $installed_file ) ] = true;
		}
	}

	$unmet = array();

	foreach ( explode( ',', $plugin_data['RequiresPlugins'] ) as $dependency ) {
		/** This filter is documented in wp-includes/class-wp-plugin-dependencies.php */
		$dependency = apply_filters( 'wp_plugin_dependencies_slug', trim( $dependency ) );

		// Skip slugs that plugin dependencies would ignore too.
		if ( ! is_string( $dependency ) || ! preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/mu', $dependency ) ) {
			continue;
		}

		if ( ! isset( $active[ $dependency ] ) && ! in_array( $dependency, $unmet, true ) ) {
			$unmet[] = $dependency;
		}
	}

	return $unmet;
}
