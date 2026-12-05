<?php
/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Testing the Ajax handler for saving the user's WordPress.org username.
 *
 * @group ajax
 *
 * @covers ::wp_ajax_save_wporg_username
 */
class Tests_Ajax_wpAjaxSaveWporgUsername extends WP_Ajax_UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * Subscriber user ID.
	 *
	 * @var int
	 */
	private static $subscriber_id;

	/**
	 * Sets up the users.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id      = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$subscriber_id = $factory->user->create( array( 'role' => 'subscriber' ) );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Revokes the super admin grant before the fixture users are deleted.
	 */
	public static function wpTearDownAfterClass() {
		if ( is_multisite() ) {
			revoke_super_admin( self::$admin_id );
		}
	}

	/**
	 * Tests that a username is saved.
	 *
	 * @ticket 66876
	 */
	public function test_should_save_username() {
		wp_set_current_user( self::$admin_id );

		$response = $this->make_request( 'wporg-user' );

		$this->assertTrue( $response['success'], 'The request should succeed.' );
		$this->assertSame( 'wporg-user', get_user_option( 'wporg_favorites' ), 'The username should be saved.' );
	}

	/**
	 * Tests that an empty username clears the saved username.
	 *
	 * @ticket 66876
	 */
	public function test_should_clear_saved_username_when_empty() {
		wp_set_current_user( self::$admin_id );
		update_user_meta( self::$admin_id, 'wporg_favorites', 'wporg-user' );

		$response = $this->make_request( '' );

		$this->assertTrue( $response['success'], 'The request should succeed.' );
		$this->assertFalse( get_user_option( 'wporg_favorites' ), 'The saved username should be cleared.' );
	}

	/**
	 * Tests that a request without a username returns an error and keeps the saved username.
	 *
	 * @ticket 66876
	 */
	public function test_should_return_error_without_username() {
		wp_set_current_user( self::$admin_id );
		update_user_meta( self::$admin_id, 'wporg_favorites', 'wporg-user' );

		$response = $this->make_request( null );

		$this->assertFalse( $response['success'], 'The request should fail.' );
		$this->assertSame( 'wporg-user', get_user_option( 'wporg_favorites' ), 'The saved username should be kept.' );
	}

	/**
	 * Tests that a user who cannot install themes or plugins gets an error.
	 *
	 * @ticket 66876
	 */
	public function test_should_return_error_for_user_without_capability() {
		wp_set_current_user( self::$subscriber_id );

		$response = $this->make_request( 'wporg-user' );

		$this->assertFalse( $response['success'], 'The request should fail.' );
		$this->assertFalse( get_user_option( 'wporg_favorites' ), 'No username should be saved.' );
	}

	/**
	 * Tests that an invalid nonce is rejected.
	 *
	 * @ticket 66876
	 */
	public function test_should_reject_invalid_nonce() {
		wp_set_current_user( self::$admin_id );
		update_user_meta( self::$admin_id, 'wporg_favorites', 'wporg-user' );

		$_POST['_wpnonce'] = 'invalid';
		$_POST['username'] = '';

		$this->assertSame( '-1', $this->get_ajax_response( 'save-wporg-username' ) );
		$this->assertSame( 'wporg-user', get_user_option( 'wporg_favorites' ), 'The saved username should be kept.' );
	}

	/**
	 * Sends a request to save the username.
	 *
	 * @param string|null $username The username, or null to leave it out.
	 * @return array The decoded response.
	 */
	private function make_request( $username ) {
		$_POST['_wpnonce'] = wp_create_nonce( 'save_wporg_username_' . get_current_user_id() );

		if ( null !== $username ) {
			$_POST['username'] = $username;
		}

		return json_decode( $this->get_ajax_response( 'save-wporg-username' ), true );
	}
}
