<?php

/**
 * @group phpunit
 * @group ms-required
 */
class Tests_Includes_TearDownAfterClass extends WP_UnitTestCase {

	/**
	 * The super admins before the class fixtures ran.
	 *
	 * @var string[]
	 */
	private static $site_admins;

	/**
	 * The network user count before the class fixtures ran.
	 *
	 * @var int
	 */
	private static $user_count;

	/**
	 * The site the class fixtures created.
	 *
	 * @var int
	 */
	private static $site_id;

	/**
	 * Replaces the super admins and commits them, as the REST posts tests do, and
	 * creates a site, which adds the `blog_count` and `site_meta_supported` network options.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$site_admins = get_site_option( 'site_admins' );
		self::$user_count  = get_user_count();

		$factory->user->create( array( 'user_login' => 'superadmin' ) );
		update_site_option( 'site_admins', array( 'superadmin' ) );

		self::$site_id = $factory->blog->create();
	}

	/**
	 * Deletes the site: the class cleanup keeps sites, and later classes count them.
	 */
	public static function wpTearDownAfterClass() {
		wp_delete_site( self::$site_id );
	}

	/**
	 * Leaves the original super admins in the cache after the rollback, while the
	 * database still has the class fixture ones.
	 */
	public function test_site_admins_changed_in_a_test() {
		update_site_option( 'site_admins', self::$site_admins );

		$this->assertSame( self::$site_admins, get_site_option( 'site_admins' ) );
	}

	public static function tear_down_after_class() {
		parent::tear_down_after_class();

		self::assertSame(
			self::$site_admins,
			get_site_option( 'site_admins' ),
			'The class cleanup should restore the super admins from before the class fixtures.'
		);

		self::assertSame(
			self::$user_count,
			get_user_count(),
			'The class cleanup should restore the user count from before the class fixtures.'
		);

		self::assertFalse(
			get_network_option( null, 'blog_count' ),
			'The class cleanup should delete the network site count the class fixtures added.'
		);

		self::assertFalse(
			get_network_option( null, 'site_meta_supported' ),
			'The class cleanup should delete the network site meta flag the class fixtures added.'
		);
	}
}

/**
 * Runs after the class above, and so after its cleanup.
 *
 * @group phpunit
 * @group ms-required
 */
class Tests_Includes_TearDownAfterClass_Isolated extends WP_UnitTestCase {

	/**
	 * An isolated test no longer reinstalls WordPress, so it sees what the class cleanup left.
	 *
	 * @depends Tests_Includes_TearDownAfterClass::test_site_admins_changed_in_a_test
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_default_administrator_is_super_admin() {
		$this->assertTrue( is_super_admin( 1 ) );
	}
}
