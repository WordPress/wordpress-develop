<?php

/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Testing wp_ajax_save_wporg_username() functionality.
 *
 * @package WordPress
 * @subpackage UnitTests
 *
 * @group ajax
 *
 * @covers ::wp_ajax_save_wporg_username
 */
class Tests_Admin_Includes_AjaxActions_saveWporgUsername extends WP_Ajax_UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	protected static $admin_id;

	/**
	 * Setup test fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Revokes the super admin grant before the fixture user is deleted.
	 */
	public static function wpTearDownAfterClass(): void {
		if ( is_multisite() ) {
			revoke_super_admin( self::$admin_id );
		}
	}

	/**
	 * Setup before each test method.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::$admin_id );
		delete_user_meta( self::$admin_id, 'wporg_favorites' );
	}

	/**
	 * @ticket 66876
	 */
	public function test_save_username_saves_it(): void {
		$_POST = array(
			'_wpnonce' => wp_create_nonce( 'save_wporg_username_' . self::$admin_id ),
			'username' => 'wporguser',
		);

		$response = json_decode( $this->get_ajax_response( 'save-wporg-username' ), true );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'wporguser', get_user_meta( self::$admin_id, 'wporg_favorites', true ) );
	}

	/**
	 * @ticket 66876
	 */
	public function test_empty_username_clears_saved_username(): void {
		update_user_meta( self::$admin_id, 'wporg_favorites', 'wporguser' );

		$_POST = array(
			'_wpnonce' => wp_create_nonce( 'save_wporg_username_' . self::$admin_id ),
			'username' => '',
		);

		$response = json_decode( $this->get_ajax_response( 'save-wporg-username' ), true );

		$this->assertTrue( $response['success'] );
		$this->assertSame( '', get_user_meta( self::$admin_id, 'wporg_favorites', true ) );
	}

	/**
	 * @ticket 66876
	 */
	public function test_rejects_user_without_capability(): void {
		update_user_meta( self::$admin_id, 'wporg_favorites', 'wporguser' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$_POST = array(
			'_wpnonce' => wp_create_nonce( 'save_wporg_username_' . get_current_user_id() ),
			'username' => '',
		);

		$response = json_decode( $this->get_ajax_response( 'save-wporg-username' ), true );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'wporguser', get_user_meta( self::$admin_id, 'wporg_favorites', true ) );
	}

	/**
	 * @ticket 66876
	 */
	public function test_rejects_invalid_nonce(): void {
		update_user_meta( self::$admin_id, 'wporg_favorites', 'wporguser' );

		$_POST = array(
			'_wpnonce' => 'invalid-nonce',
			'username' => '',
		);

		$this->assertSame( '-1', $this->get_ajax_response( 'save-wporg-username' ) );
		$this->assertSame( 'wporguser', get_user_meta( self::$admin_id, 'wporg_favorites', true ) );
	}
}
