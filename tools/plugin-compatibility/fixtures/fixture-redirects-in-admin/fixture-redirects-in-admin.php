<?php
/**
 * Plugin Name: Fixture: Redirects in the admin
 * Description: Redirects every admin request, as WooCommerce does after activation to start its setup wizard. Expected to pass.
 * Version: 1.0.0
 */

add_action(
	'admin_init',
	static function () {
		wp_safe_redirect( admin_url( 'index.php' ) );
		exit;
	}
);
