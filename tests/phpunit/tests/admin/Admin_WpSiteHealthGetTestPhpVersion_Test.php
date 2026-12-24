<?php

/**
 * @group admin
 * @group site-health
 *
 * @covers WP_Site_Health::get_test_php_version
 */
class Admin_WpSiteHealthGetTestPhpVersion_Test extends WP_UnitTestCase {

	/**
	 * Minimum patch version map to return from the filter.
	 *
	 * @var string[]
	 */
	private $patch_versions = array();

	/**
	 * Number of times the filter ran.
	 *
	 * @var int
	 */
	private $filter_calls = 0;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	}

	public function set_up() {
		parent::set_up();

		// Report the running branch as recommended, so the test reaches the "good" result.
		set_site_transient(
			'php_check_' . md5( PHP_VERSION ),
			array(
				'recommended_version'          => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
				'minimum_version'              => '7.4',
				'is_supported'                 => true,
				'is_secure'                    => true,
				'is_acceptable'                => true,
				'is_lower_than_future_minimum' => false,
			)
		);

		add_filter( 'wp_php_minimum_secure_patch_versions', array( $this, 'filter_patch_versions' ) );
	}

	public function tear_down() {
		delete_site_transient( 'php_check_' . md5( PHP_VERSION ) );
		parent::tear_down();
	}

	/**
	 * Replaces the minimum patch version map.
	 *
	 * @return string[]
	 */
	public function filter_patch_versions() {
		++$this->filter_calls;
		return $this->patch_versions;
	}

	/**
	 * Runs the PHP version test with the given minimum patch version for the running branch.
	 *
	 * @param string|null $minimum Minimum patch version, or null to leave the branch out of the map.
	 * @return array Site Health test result.
	 */
	private function run_test( $minimum ) {
		$this->patch_versions = array( '1.0' => '1.0.1' );

		if ( null !== $minimum ) {
			$this->patch_versions[ PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION ] = $minimum;
		}

		$site_health = new WP_Site_Health();
		$result      = $site_health->get_test_php_version();

		$this->assertSame( 1, $this->filter_calls, 'The minimum patch version filter should run once.' );

		return $result;
	}

	/**
	 * A PHP version below the minimum secure patch for its branch is reported as recommended.
	 *
	 * @ticket 67227
	 */
	public function test_older_patch_version_is_recommended() {
		$minimum = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . ( PHP_RELEASE_VERSION + 1 );
		$result  = $this->run_test( $minimum );

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( 'may be missing security fixes', $result['label'] );
		$this->assertStringContainsString( $minimum, $result['description'] );
	}

	/**
	 * A PHP version equal to the minimum secure patch for its branch stays good.
	 *
	 * @ticket 67227
	 */
	public function test_equal_patch_version_is_good() {
		$result = $this->run_test( PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION );

		$this->assertSame( 'good', $result['status'] );
	}

	/**
	 * A PHP version above the minimum secure patch for its branch stays good.
	 *
	 * @ticket 67227
	 */
	public function test_newer_patch_version_is_good() {
		$this->assertSame( 'good', $this->run_test( PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.0' )['status'] );
	}

	/**
	 * A branch missing from the map is not checked, so the result stays good.
	 *
	 * @ticket 67227
	 */
	public function test_unknown_branch_is_good() {
		$this->assertSame( 'good', $this->run_test( null )['status'] );
	}
}
