<?php

/**
 * @group post
 * @covers ::post_password_required
 */
class Tests_Post_PostPasswordRequired extends WP_UnitTestCase {
	/**
	 * @var PasswordHash
	 */
	protected static $wp_hasher;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . WPINC . '/class-phpass.php';
		self::$wp_hasher = new PasswordHash( 8, true );
	}

	public function test_post_password_required() {
		$password = 'password';

		// Create a post with a password:
		$post_id = self::factory()->post->create(
			array(
				'post_password' => $password,
			)
		);

		// Password is required:
		$this->assertTrue( post_password_required( $post_id ) );
	}

	public function test_post_password_not_required_with_valid_cookie() {
		$password = 'password';

		// Create a post with a password:
		$post_id = self::factory()->post->create(
			array(
				'post_password' => $password,
			)
		);

		// Set the cookie with the phpass hash:
		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = self::$wp_hasher->HashPassword( $password );

		// Check if the password is required:
		$required = post_password_required( $post_id );

		// Clear the cookie:
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );

		// Password is not required:
		$this->assertFalse( $required );
	}

	/**
	 * Tests that a post password cookie sent as an array does not unlock the post.
	 *
	 * @ticket 66983
	 */
	public function test_post_password_required_with_non_string_cookie() {
		$password = 'password';

		$post_id = self::factory()->post->create(
			array(
				'post_password' => $password,
			)
		);

		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = array( self::$wp_hasher->HashPassword( $password ) );

		$required = post_password_required( $post_id );

		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );

		$this->assertTrue( $required );
	}
}
