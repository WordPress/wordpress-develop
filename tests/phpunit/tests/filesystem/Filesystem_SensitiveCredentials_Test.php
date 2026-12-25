<?php
/**
 * Tests that FTP and SSH2 connection credentials are redacted from stack traces.
 *
 * @group filesystem
 */
class Filesystem_SensitiveCredentials_Test extends WP_UnitTestCase {

	/**
	 * Loads the filesystem classes that are not autoloaded during tests.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-ftpext.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-ftpsockets.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-ssh2.php';
		require_once ABSPATH . 'wp-admin/includes/class-ftp.php';
	}

	/**
	 * Tests that parameters which receive FTP or SSH2 credentials are marked as sensitive.
	 *
	 * @ticket 67240
	 *
	 * @requires PHP 8.2
	 *
	 * @dataProvider data_sensitive_parameters
	 *
	 * @param string|string[] $callback  Function name, or class and method name.
	 * @param string          $parameter Parameter name.
	 */
	public function test_credential_parameters_are_marked_as_sensitive( $callback, string $parameter ) {
		$reflection = new ReflectionParameter( $callback, $parameter );

		$this->assertCount( 1, $reflection->getAttributes( 'SensitiveParameter' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string|string[], 1: string }>
	 */
	public static function data_sensitive_parameters(): array {
		return array(
			'WP_Filesystem()'                         => array( 'WP_Filesystem', 'args' ),
			'get_filesystem_method()'                 => array( 'get_filesystem_method', 'args' ),
			'WP_Filesystem_SSH2::__construct()'       => array( array( 'WP_Filesystem_SSH2', '__construct' ), 'opt' ),
			'WP_Filesystem_FTPext::__construct()'     => array( array( 'WP_Filesystem_FTPext', '__construct' ), 'opt' ),
			'WP_Filesystem_ftpsockets::__construct()' => array( array( 'WP_Filesystem_ftpsockets', '__construct' ), 'opt' ),
			'ftp_base::login()'                       => array( array( 'ftp_base', 'login' ), 'pass' ),
		);
	}
}
