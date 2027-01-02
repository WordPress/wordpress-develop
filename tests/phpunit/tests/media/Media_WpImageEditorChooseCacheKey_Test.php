<?php

/**
 * Tests for the _wp_image_editor_choose() function.
 *
 * @group media
 *
 * @covers ::_wp_image_editor_choose
 */
class Media_WpImageEditorChooseCacheKey_Test extends WP_UnitTestCase {

	/**
	 * Clears the editor choice cache before each test.
	 */
	public function set_up() {
		parent::set_up();
		wp_cache_delete( 'wp_image_editor_choose', 'image_editor' );
	}

	/**
	 * Tests that two different paths with the same MIME type share one cache entry.
	 *
	 * @ticket 67211
	 */
	public function test_different_paths_with_same_mime_type_share_one_cache_entry() {
		$first  = _wp_image_editor_choose(
			array(
				'path'      => DIR_TESTDATA . '/images/canola.jpg',
				'mime_type' => 'image/jpeg',
			)
		);
		$second = _wp_image_editor_choose(
			array(
				'path'      => DIR_TESTDATA . '/images/33772.jpg',
				'mime_type' => 'image/jpeg',
			)
		);

		$this->assertSame( $first, $second, 'Both paths should resolve to the same editor.' );

		$editors = wp_cache_get( 'wp_image_editor_choose', 'image_editor' );
		$this->assertIsArray( $editors, 'The editor choice should be cached.' );
		$this->assertCount( 1, $editors, 'Both paths should share one cache entry.' );
	}
}
