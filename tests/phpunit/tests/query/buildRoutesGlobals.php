<?php

/**
 * Tests that auto-generated build route and page loaders do not leak temporary variables into $GLOBALS.
 *
 * @group query
 * @ticket 65412
 */
class Tests_Query_BuildRoutesGlobals extends WP_UnitTestCase {

	/**
	 * Tests that loading build/routes.php does not pollute $GLOBALS['page_slug'] or other temporary globals.
	 *
	 * @ticket 65412
	 */
	public function test_build_routes_does_not_leak_page_slug_global() {
		$leaked_globals = array(
			'page_slug',
			'routes_file',
			'routes',
			'routes_by_page',
			'route',
			'page_routes',
			'page_slug_underscore',
			'global_name',
		);

		foreach ( $leaked_globals as $var_name ) {
			$this->assertArrayNotHasKey(
				$var_name,
				$GLOBALS,
				sprintf( 'Expected $GLOBALS["%s"] not to be polluted by wp-includes/build/routes.php.', $var_name )
			);
		}
	}

	/**
	 * Tests that font library routes data is still explicitly registered in $GLOBALS.
	 *
	 * @ticket 65412
	 */
	public function test_build_routes_registers_font_library_routes_data() {
		if ( ! file_exists( ABSPATH . WPINC . '/build/routes/registry.php' ) ) {
			$this->markTestSkipped( 'Build routes registry is not present.' );
		}

		$this->assertArrayHasKey(
			'wp_font_library_routes_data',
			$GLOBALS,
			'Expected wp_font_library_routes_data global to be registered.'
		);
		$this->assertIsArray(
			$GLOBALS['wp_font_library_routes_data'],
			'Expected wp_font_library_routes_data to be an array of route definitions.'
		);
	}

	/**
	 * Tests that loading build/pages.php does not leak $file into $GLOBALS.
	 *
	 * @ticket 65412
	 */
	public function test_build_pages_does_not_leak_file_global() {
		$this->assertArrayNotHasKey(
			'file',
			$GLOBALS,
			'Expected $GLOBALS["file"] not to be polluted by wp-includes/build/pages.php.'
		);
	}
}
