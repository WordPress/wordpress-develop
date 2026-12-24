<?php
/**
 * Tests for the editor choice cache in _wp_image_editor_choose().
 *
 * @group media
 * @group image
 *
 * @covers ::_wp_image_editor_choose
 */
class Media_WpImageEditorChoose_Test extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		Media_WpImageEditorChoose_Mock_Editor::$test_calls         = 0;
		Media_WpImageEditorChoose_Mock_Partial_Editor::$test_calls = 0;
		wp_cache_delete( 'wp_image_editor_choose', 'image_editor' );
	}

	/**
	 * Tests that a repeated call is served from the cache.
	 *
	 * @ticket 66757
	 */
	public function test_second_call_is_served_from_cache() {
		add_filter( 'wp_image_editors', array( $this, 'filter_mock_editor' ) );

		$first  = _wp_image_editor_choose( array( 'mime_type' => 'image/jpeg' ) );
		$second = _wp_image_editor_choose( array( 'mime_type' => 'image/jpeg' ) );

		$this->assertSame( 'Media_WpImageEditorChoose_Mock_Editor', $first, 'The mock editor should be chosen.' );
		$this->assertSame( $first, $second, 'The cached editor should be returned.' );
		$this->assertSame( 1, Media_WpImageEditorChoose_Mock_Editor::$test_calls, 'The editor should only be tested once.' );
	}

	/**
	 * Tests that different arguments do not share a cache entry.
	 *
	 * @ticket 66757
	 */
	public function test_different_args_are_evaluated_separately() {
		add_filter( 'wp_image_editors', array( $this, 'filter_mock_editor' ) );

		_wp_image_editor_choose( array( 'mime_type' => 'image/jpeg' ) );
		$result = _wp_image_editor_choose( array( 'mime_type' => 'image/gif' ) );

		$this->assertFalse( $result, 'The mock editor does not support GIF.' );
		$this->assertSame( 2, Media_WpImageEditorChoose_Mock_Editor::$test_calls, 'Different args should not share a cache entry.' );
	}

	/**
	 * Tests that changing the editors list re-evaluates the choice.
	 *
	 * @ticket 66757
	 */
	public function test_changing_editors_filter_re_evaluates() {
		add_filter( 'wp_image_editors', array( $this, 'filter_mock_editor' ) );
		$first = _wp_image_editor_choose( array( 'mime_type' => 'image/jpeg' ) );
		remove_filter( 'wp_image_editors', array( $this, 'filter_mock_editor' ) );

		add_filter( 'wp_image_editors', array( $this, 'filter_partial_then_mock_editor' ) );
		$second = _wp_image_editor_choose( array( 'mime_type' => 'image/jpeg' ) );

		$this->assertSame( 'Media_WpImageEditorChoose_Mock_Editor', $first );
		$this->assertSame( 'Media_WpImageEditorChoose_Mock_Partial_Editor', $second, 'The new editor list should be used.' );
		$this->assertSame( 1, Media_WpImageEditorChoose_Mock_Partial_Editor::$test_calls, 'The new editor list should be tested.' );
	}

	/**
	 * Tests that the output type fallback is cached per output type.
	 *
	 * @ticket 66757
	 */
	public function test_output_type_fallback_is_cached_per_output_type() {
		add_filter( 'wp_image_editors', array( $this, 'filter_mock_then_partial_editor' ) );

		$webp = array(
			'mime_type'        => 'image/jpeg',
			'output_mime_type' => 'image/webp',
		);
		$heic = array(
			'mime_type'        => 'image/jpeg',
			'output_mime_type' => 'image/heic',
		);

		$this->assertSame( 'Media_WpImageEditorChoose_Mock_Editor', _wp_image_editor_choose( $webp ), 'The editor supporting WebP output should be preferred.' );
		$this->assertSame( 'Media_WpImageEditorChoose_Mock_Partial_Editor', _wp_image_editor_choose( $heic ), 'The fallback editor should be used when no editor supports HEIC output.' );
		$this->assertSame( 'Media_WpImageEditorChoose_Mock_Editor', _wp_image_editor_choose( $webp ), 'The cached WebP choice should not be replaced by the fallback.' );
		$this->assertSame( 'Media_WpImageEditorChoose_Mock_Partial_Editor', _wp_image_editor_choose( $heic ), 'The fallback choice should be cached.' );
		$this->assertSame( 2, Media_WpImageEditorChoose_Mock_Editor::$test_calls, 'Each output type should be evaluated once.' );
	}

	public function filter_mock_editor() {
		return array( 'Media_WpImageEditorChoose_Mock_Editor' );
	}

	public function filter_mock_then_partial_editor() {
		return array( 'Media_WpImageEditorChoose_Mock_Editor', 'Media_WpImageEditorChoose_Mock_Partial_Editor' );
	}

	public function filter_partial_then_mock_editor() {
		return array( 'Media_WpImageEditorChoose_Mock_Partial_Editor', 'Media_WpImageEditorChoose_Mock_Editor' );
	}
}

/**
 * Mock editor supporting JPEG and WebP.
 */
class Media_WpImageEditorChoose_Mock_Editor {

	public static $test_calls = 0;

	public static function test( $args = array() ) {
		++static::$test_calls;
		return true;
	}

	public static function supports_mime_type( $mime_type ) {
		return in_array( $mime_type, array( 'image/jpeg', 'image/webp' ), true );
	}
}

/**
 * Mock editor supporting JPEG and AVIF.
 */
class Media_WpImageEditorChoose_Mock_Partial_Editor {

	public static $test_calls = 0;

	public static function test( $args = array() ) {
		++static::$test_calls;
		return true;
	}

	public static function supports_mime_type( $mime_type ) {
		return in_array( $mime_type, array( 'image/jpeg', 'image/avif' ), true );
	}
}
