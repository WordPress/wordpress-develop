<?php
/**
 * Tests for the Plupload error messages localised by wp_default_scripts().
 *
 * @group dependencies
 * @group scripts
 * @group media
 *
 * @covers ::wp_default_scripts
 */
class Dependencies_WpDefaultScripts_Test extends WP_UnitTestCase {

	/**
	 * Returns the localised data printed for the plupload-handlers script.
	 *
	 * @return string
	 */
	private function get_plupload_l10n() {
		$scripts = new WP_Scripts();
		wp_default_scripts( $scripts );

		return (string) $scripts->get_data( 'plupload-handlers', 'data' );
	}

	/**
	 * Tests that the image error message uses the default big image size threshold.
	 *
	 * @ticket 67204
	 */
	public function test_http_error_image_uses_default_threshold() {
		$this->assertStringContainsString( 'Suggested maximum size is 2560 pixels.', $this->get_plupload_l10n() );
	}

	/**
	 * Tests that the image error message uses the filtered big image size threshold.
	 *
	 * @ticket 67204
	 */
	public function test_http_error_image_uses_filtered_threshold() {
		add_filter(
			'big_image_size_threshold',
			static function () {
				return 4096;
			}
		);

		$data = $this->get_plupload_l10n();

		$this->assertStringContainsString( 'Suggested maximum size is 4096 pixels.', $data );
		$this->assertStringNotContainsString( '2560', $data );
	}

	/**
	 * Tests that the image error message omits the size when the threshold is disabled.
	 *
	 * @ticket 67204
	 */
	public function test_http_error_image_omits_size_when_threshold_disabled() {
		add_filter( 'big_image_size_threshold', '__return_false' );

		$data = $this->get_plupload_l10n();

		$this->assertStringContainsString( 'Uploading a smaller image may help.', $data );
		$this->assertStringNotContainsString( 'Suggested maximum size', $data );
	}
}
