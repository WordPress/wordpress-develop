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
 * plugin auto-updates are enabled, set to update automatically. Leaving a
 * channel removes nothing.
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

	$results = array();

	foreach ( wp_get_plugins_for_release_channel() as $slug ) {
		if ( isset( $installed[ $slug ] ) || in_array( $slug, $skip, true ) ) {
			continue;
		}

		$results[ $slug ] = _wp_install_release_channel_plugin( $slug );
	}

	return $results;
}

/**
 * Installs, activates and turns on auto-updates for one release channel plugin.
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

	// activate_plugin() would turn a network-only plugin on for the whole network.
	if ( is_multisite() && is_network_only_plugin( $plugin_file ) ) {
		return new WP_Error(
			'release_channel_plugin_network_only',
			/* translators: %s: Plugin slug. */
			sprintf( __( 'The %s plugin can only be activated for the whole network.' ), $slug )
		);
	}

	$unmet_dependencies = _wp_get_release_channel_plugin_unmet_dependencies( $plugin_file );

	if ( $unmet_dependencies ) {
		return new WP_Error(
			'release_channel_plugin_unmet_dependencies',
			sprintf(
				/* translators: 1: Plugin slug, 2: Comma-separated list of plugin slugs. */
				__( 'The %1$s plugin requires these plugins to be installed and activated first: %2$s.' ),
				$slug,
				implode( ', ', $unmet_dependencies )
			)
		);
	}

	$activated = activate_plugin( $plugin_file );

	if ( is_wp_error( $activated ) ) {
		return $activated;
	}

	if ( wp_is_auto_update_enabled_for_type( 'plugin' ) ) {
		$auto_updates = (array) get_site_option( 'auto_update_plugins', array() );

		if ( ! in_array( $plugin_file, $auto_updates, true ) ) {
			$auto_updates[] = $plugin_file;
			update_site_option( 'auto_update_plugins', $auto_updates );
		}
	}

	return $plugin_file;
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
		$dependency = strtolower( trim( $dependency ) );

		if ( '' !== $dependency && ! isset( $active[ $dependency ] ) ) {
			$unmet[] = $dependency;
		}
	}

	return $unmet;
}
