<?php
/**
 * Tests for wp_is_theme_directory_ignored().
 *
 * @group block-templates
 *
 * @covers ::wp_is_theme_directory_ignored
 */
class Block_Templates_WpIsThemeDirectoryIgnored_Test extends WP_UnitTestCase {

	/**
	 * @ticket 67144
	 *
	 * @dataProvider data_wp_is_theme_directory_ignored
	 *
	 * @param string $path     Path relative to the theme directory.
	 * @param bool   $expected Whether the path is expected to be ignored.
	 */
	public function test_wp_is_theme_directory_ignored( $path, $expected ) {
		$this->assertSame( $expected, wp_is_theme_directory_ignored( $path ) );
	}

	/**
	 * Data provider for test_wp_is_theme_directory_ignored().
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function data_wp_is_theme_directory_ignored() {
		return array(
			'ignored directory at the theme root'     => array( 'vendor/package/templates/index.html', true ),
			'theme templates directory'               => array( 'templates/index.html', false ),
			'ignored directory name below theme root' => array( 'templates/vendor/index.html', false ),
		);
	}
}
