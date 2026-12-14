<?php

/**
 * Tests for the `wp_admin_headers()` function.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @group functions
 * @group xdebug
 *
 * @covers ::wp_admin_headers
 */
class Tests_Functions_WpAdminHeaders extends WP_UnitTestCase {

	/**
	 * Tests that `wp_admin_headers()` sends the default Referrer-Policy header.
	 *
	 * @ticket 66757
	 *
	 * @requires function xdebug_get_headers
	 */
	public function test_wp_admin_headers_default_policy() {
		ob_start();
		wp_admin_headers();
		$headers = xdebug_get_headers();
		ob_end_clean();

		$this->assertContains( 'Referrer-Policy: strict-origin-when-cross-origin', $headers );
	}

	/**
	 * Tests that the `admin_referrer_policy` filter modifies the Referrer-Policy header.
	 *
	 * @ticket 66757
	 *
	 * @requires function xdebug_get_headers
	 */
	public function test_wp_admin_headers_filtered_policy() {
		add_filter(
			'admin_referrer_policy',
			static function () {
				return 'no-referrer';
			}
		);

		ob_start();
		wp_admin_headers();
		$headers = xdebug_get_headers();
		ob_end_clean();

		$this->assertContains( 'Referrer-Policy: no-referrer', $headers );
	}

	/**
	 * Tests that `wp_admin_headers()` applies the `admin_referrer_policy` filter with the default value.
	 *
	 * @ticket 66757
	 */
	public function test_wp_admin_headers_applies_filter() {
		$filtered_policy = null;

		add_filter(
			'admin_referrer_policy',
			static function ( $policy ) use ( &$filtered_policy ) {
				$filtered_policy = $policy;
				return $policy;
			}
		);

		ob_start();
		wp_admin_headers();
		ob_end_clean();

		$this->assertSame( 'strict-origin-when-cross-origin', $filtered_policy );
	}
}
