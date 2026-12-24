<?php
/**
 * Tests that SSH2 connection credentials are redacted from stack traces.
 *
 * @group filesystem
 */
class Filesystem_SensitiveSshCredentials_Test extends WP_UnitTestCase {

	/**
	 * Loads the filesystem classes that are not autoloaded during tests.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-ssh2.php';
	}

	/**
	 * Tests that the parameter which receives SSH2 credentials is marked as sensitive.
	 *
	 * The $opt argument carries the SSH password, the key passphrase and the
	 * public and private key paths.
	 *
	 * @requires PHP 8.2
	 */
	public function test_ssh_credentials_parameter_is_marked_as_sensitive() {
		$reflection = new ReflectionParameter( array( 'WP_Filesystem_SSH2', '__construct' ), 'opt' );

		$this->assertCount( 1, $reflection->getAttributes( 'SensitiveParameter' ) );
	}
}
