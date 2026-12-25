<?php
/**
 * Plugin Name: Fixture: Requires a plugin that redirects in the admin
 * Description: Healthy itself. WP-CLI 3 loads the admin for plugin commands, where its dependency's redirect would end the activation early. Expected to pass.
 * Version: 1.0.0
 * Requires Plugins: fixture-redirects-in-admin
 */

add_action( 'wp_footer', '__return_null' );
