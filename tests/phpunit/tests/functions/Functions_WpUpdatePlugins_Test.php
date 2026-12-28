<?php

/**
 * Tests for wp_update_plugins().
 *
 * @group functions
 * @group plugins
 * @group upgrade
 *
 * @covers ::wp_update_plugins
 */
class Functions_WpUpdatePlugins_Test extends WP_UnitTestCase {

	/**
	 * Tests that a response without no_update does not cause a fatal error.
	 *
	 * @ticket 67267
	 */
	public function test_missing_no_update_response_key_is_handled() {
		add_filter(
			'pre_http_request',
			static function () {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '{"plugins":[],"translations":[]}',
				);
			}
		);

		wp_update_plugins();

		$updates = get_site_transient( 'update_plugins' );

		$this->assertIsArray( $updates->response );
		$this->assertIsArray( $updates->translations );
		$this->assertIsArray( $updates->no_update );
	}
}
