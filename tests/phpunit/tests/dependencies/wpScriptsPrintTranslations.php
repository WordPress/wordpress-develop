<?php

/**
 * Tests for WP_Scripts::print_translations() inline script escaping.
 *
 * @group dependencies
 * @group scripts
 * @group l10n
 * @covers WP_Scripts::print_translations
 */
class Tests_Dependencies_WpScriptsPrintTranslations extends WP_UnitTestCase {

	/**
	 * Original $wp_scripts global.
	 *
	 * @var WP_Scripts|null
	 */
	protected $old_wp_scripts;

	public function set_up() {
		parent::set_up();
		$this->old_wp_scripts  = $GLOBALS['wp_scripts'] ?? null;
		$GLOBALS['wp_scripts'] = new WP_Scripts();
	}

	public function tear_down() {
		$GLOBALS['wp_scripts'] = $this->old_wp_scripts;
		parent::tear_down();
	}

	/**
	 * Tests that angle brackets in translation JSON are escaped so they cannot close the script tag.
	 *
	 * @ticket 54893
	 */
	public function test_print_translations_escapes_script_tags_in_json() {
		$payload = array(
			'domain'      => 'messages',
			'locale_data' => array(
				'messages' => array(
					''      => array(
						'domain' => 'messages',
					),
					'Hello' => array( '</script><script>alert(1)</script>' ),
				),
			),
		);

		add_filter(
			'pre_load_script_translations',
			static function () use ( $payload ) {
				return wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
			}
		);

		wp_register_script( 'test-escape-json', '/test.js', array(), null );
		wp_set_script_translations( 'test-escape-json', 'default', DIR_TESTDATA . '/languages' );

		global $wp_scripts;
		$output = get_echo(
			static function () use ( $wp_scripts ) {
				$wp_scripts->print_translations( 'test-escape-json' );
			}
		);

		$this->assertStringContainsString(
			'\u003C/script\u003E\u003Cscript\u003Ealert(1)\u003C/script\u003E',
			$output,
			'Angle brackets inside translation JSON should be Unicode-escaped.'
		);
		$this->assertSame(
			1,
			substr_count( strtolower( $output ), '</script>' ),
			'Only the closing tag for the translations inline script element should be present.'
		);
	}

	/**
	 * Tests that the text domain is safely JSON-encoded inside the inline script.
	 *
	 * @ticket 54893
	 */
	public function test_print_translations_escapes_domain_for_inline_script() {
		$payload = wp_json_encode(
			array(
				'domain'      => 'messages',
				'locale_data' => array(
					'messages' => array(
						'' => array( 'domain' => 'messages' ),
					),
				),
			)
		);

		add_filter(
			'pre_load_script_translations',
			static function () use ( $payload ) {
				return $payload;
			}
		);

		$domain = 'my-domain"</script><script>alert(1)</script>';
		wp_register_script( 'test-escape-domain', '/test.js', array(), null );
		wp_set_script_translations( 'test-escape-domain', $domain, DIR_TESTDATA . '/languages' );

		global $wp_scripts;
		$result = $wp_scripts->print_translations( 'test-escape-domain', false );

		$this->assertIsString(
			$result,
			'Valid translation JSON should still return the inline script string.'
		);
		$this->assertStringContainsString(
			'\\u003C/script\\u003E\\u003Cscript\\u003Ealert(1)\\u003C/script\\u003E',
			$result,
			'Domain should have angle brackets Unicode-escaped when embedded in the inline script.'
		);
		$this->assertStringNotContainsString(
			'</script>',
			$result,
			'Unescaped closing script tag must not appear in the returned script body.'
		);
	}

	/**
	 * Tests that invalid or non-object translation JSON returns false without printing.
	 *
	 * @ticket 54893
	 *
	 * @dataProvider data_invalid_json_translations
	 *
	 * @param string $invalid_json Malformed or non-object JSON payload.
	 */
	public function test_print_translations_returns_false_for_invalid_json( $invalid_json ) {
		add_filter(
			'pre_load_script_translations',
			static function () use ( $invalid_json ) {
				return $invalid_json;
			}
		);

		wp_register_script( 'test-invalid-json', '/test.js', array(), null );
		wp_set_script_translations( 'test-invalid-json', 'default', DIR_TESTDATA . '/languages' );

		global $wp_scripts;
		ob_start();
		$result = $wp_scripts->print_translations( 'test-invalid-json' );
		$output = ob_get_clean();

		$this->assertFalse(
			$result,
			'Invalid or non-object translation JSON should return false.'
		);
		$this->assertSame(
			'',
			$output,
			'Nothing should be printed when translation JSON is invalid.'
		);
	}

	/**
	 * Data provider for invalid or non-object translation JSON payloads.
	 *
	 * @return array[]
	 */
	public static function data_invalid_json_translations() {
		return array(
			'raw script tag'      => array( '<script>alert(1)</script>' ),
			'malformed json'      => array( '{invalid' ),
			'js breakout attempt' => array( '{} ); alert(1); //' ),
			'json array'          => array( '[]' ),
			'json string'         => array( '"hello"' ),
			'json number'         => array( '123' ),
		);
	}
}
