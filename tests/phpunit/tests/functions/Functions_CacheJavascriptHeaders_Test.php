<?php
/**
 * Tests for the deprecated cache_javascript_headers() function.
 *
 * @group functions
 *
 * @covers ::cache_javascript_headers
 */
class Functions_CacheJavascriptHeaders_Test extends WP_UnitTestCase {

	/**
	 * @ticket 54861
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @expectedDeprecated cache_javascript_headers
	 */
	public function test_cache_javascript_headers_is_deprecated() {
		cache_javascript_headers();
	}
}
