<?php
/**
 * Offers a local package as a background update. background-update.sh installs this as a must-use plugin.
 */

// Takes the place of the WordPress.org API.
add_filter(
	'pre_http_request',
	function ( $response, $args, $url ) {
		if ( false === strpos( $url, '://api.wordpress.org/core/version-check/' ) ) {
			return $response;
		}

		require getenv( 'PACKAGE_DIR' ) . '/wp-includes/version.php';

		$offer = array(
			'response'        => 'autoupdate',
			'download'        => getenv( 'PACKAGE' ),
			'locale'          => 'en_US',
			'packages'        => array(
				'full'        => getenv( 'PACKAGE' ),
				'no_content'  => '',
				'new_bundled' => '',
				'partial'     => '',
				'rollback'    => '',
			),
			'current'         => $wp_version,
			'version'         => $wp_version,
			'php_version'     => $required_php_version,
			'mysql_version'   => $required_mysql_version,
			'new_bundled'     => '',
			'partial_version' => '',
			'new_files'       => true,
		);

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'offers' => array( $offer ) ) ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

// The update requests upgrade.php on http://localhost/, but the server does not listen on port 80.
add_action(
	'http_api_curl',
	function ( $handle ) {
		curl_setopt( $handle, CURLOPT_CONNECT_TO, array( getenv( 'CONNECT_TO' ) ) );
	}
);

add_filter( 'pre_wp_mail', '__return_false' );

add_action(
	'pre_auto_update',
	function ( $type ) {
		error_log( "Background update of {$type} started by {$_SERVER['SCRIPT_NAME']}" );
	}
);

add_action(
	'automatic_updates_complete',
	function ( $results ) {
		error_log( 'Background update results: ' . print_r( $results, true ) );
	}
);
