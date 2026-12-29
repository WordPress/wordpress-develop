<?php

require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

/**
 * Direct filesystem which fails to delete `qaa_QA.mo`.
 */
class WP_Filesystem_Failing_Delete extends WP_Filesystem_Direct {
	public function __construct( $arg ) {
		parent::__construct( $arg );
		$this->method = 'direct';
	}

	public function delete( $file, $recursive = false, $type = false ) {
		if ( 'qaa_QA.mo' === basename( $file ) ) {
			return false;
		}

		return parent::delete( $file, $recursive, $type );
	}
}
