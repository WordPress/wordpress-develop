<?php

if ( ! class_exists( '_WP_Editors', false ) ) {
	require_once ABSPATH . WPINC . '/class-wp-editor.php';
}

/**
 * @group editor
 *
 * @coversDefaultClass _WP_Editors
 */
class Tests_Editor_wpEditors extends WP_UnitTestCase {

	/**
	 * Tests that a CSP nonce can be added to the editor settings, translations,
	 * and initialization script, in the order the browser receives them.
	 *
	 * @ticket 66857
	 *
	 * @covers ::editor_js
	 * @covers ::print_tinymce_scripts
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_editor_js_prints_filterable_inline_scripts() {
		add_filter( 'user_can_richedit', '__return_true' );
		add_filter(
			'wp_inline_script_attributes',
			static function ( array $attributes ): array {
				$attributes['nonce'] = 'test-editor-nonce';
				return $attributes;
			}
		);

		$settings = _WP_Editors::parse_settings( 'content', array() );
		_WP_Editors::editor_settings( 'content', $settings );

		$processor = new WP_HTML_Tag_Processor( get_echo( array( _WP_Editors::class, 'editor_js' ) ) );
		$scripts   = array();
		while ( $processor->next_tag( 'SCRIPT' ) ) {
			if ( null !== $processor->get_attribute( 'src' ) ) {
				continue;
			}

			$this->assertSame( 'test-editor-nonce', $processor->get_attribute( 'nonce' ) );
			$scripts[] = $processor->get_modifiable_text();
		}

		$this->assertCount( 3, $scripts );
		$this->assertStringContainsString( 'tinyMCEPreInit =', $scripts[0] );
		$this->assertStringContainsString( 'tinymce.addI18n(', $scripts[1] );
		$this->assertStringContainsString( 'tinymce.init(', $scripts[2] );
		$this->assertStringContainsString( 'quicktags(', $scripts[2] );
	}

	/**
	 * Tests that TinyMCE callbacks keep their original source when safe to embed.
	 *
	 * @ticket 66857
	 *
	 * @covers ::editor_js
	 *
	 * @dataProvider data_editor_js_callbacks
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $callback JavaScript supplied by a plugin.
	 * @param string $expected Expected callback in the pre-initialization script.
	 */
	public function test_editor_js_preserves_callback_source( $callback, $expected ) {
		add_filter( 'user_can_richedit', '__return_true' );
		add_filter(
			'tiny_mce_before_init',
			static function ( array $settings ) use ( $callback ): array {
				$settings['setup'] = $callback;
				return $settings;
			}
		);
		add_filter(
			'wp_inline_script_attributes',
			static function ( array $attributes ): array {
				$attributes['nonce'] = 'test-editor-nonce';
				return $attributes;
			}
		);

		$settings = _WP_Editors::parse_settings( 'content', array() );
		_WP_Editors::editor_settings( 'content', $settings );

		$processor = new WP_HTML_Tag_Processor( get_echo( array( _WP_Editors::class, 'editor_js' ) ) );
		$this->assertTrue( $processor->next_tag( 'SCRIPT' ) );
		$this->assertSame( 'test-editor-nonce', $processor->get_attribute( 'nonce' ) );
		$this->assertStringContainsString( 'setup:' . $expected, $processor->get_modifiable_text() );
	}

	/**
	 * Data provider for test_editor_js_preserves_callback_source().
	 *
	 * @return array
	 */
	public static function data_editor_js_callbacks() {
		$raw = 'function() { return String.raw`<script>`; }';

		return array(
			'raw template with an opening tag' => array( $raw, $raw ),
			'mixed case and CRLF line breaks'  => array(
				"function() {\r\nreturn String.raw`<ScRiPt type='text/plain'>`;\r\n}",
				"function() {\nreturn String.raw`<ScRiPt type='text/plain'>`;\n}",
			),
			'embedded closing tag'             => array(
				'function() { return "<script></script>"; }',
				'function() { return "<\u0073cript></\u0073cript>"; }',
			),
			'double-escaped script data'       => array(
				'function() { return "<!--<script>"; }',
				'function() { return "<!--<\u0073cript>"; }',
			),
		);
	}

	/**
	 * Tests that the legacy language script receives a nonce before TinyMCE starts.
	 *
	 * @ticket 66857
	 *
	 * @covers ::editor_js
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_editor_js_prints_legacy_language_script_before_initialization() {
		add_filter( 'user_can_richedit', '__return_true' );
		add_filter(
			'mce_external_plugins',
			static function () {
				return array( 'legacy' => content_url( 'plugins/legacy/plugin.js' ) );
			}
		);
		add_filter(
			'mce_external_languages',
			static function () {
				return array( 'legacy' => DIR_TESTDATA . '/languages/plugins/legacy-tinymce.php' );
			}
		);
		add_filter(
			'wp_script_attributes',
			static function ( array $attributes ): array {
				$attributes['nonce'] = 'test-external-nonce';
				return $attributes;
			}
		);

		$settings = _WP_Editors::parse_settings( 'content', array() );
		_WP_Editors::editor_settings( 'content', $settings );

		$processor = new WP_HTML_Tag_Processor( get_echo( array( _WP_Editors::class, 'editor_js' ) ) );
		$scripts   = array();
		while ( $processor->next_tag( 'SCRIPT' ) ) {
			$src = $processor->get_attribute( 'src' );
			if ( is_string( $src ) && str_contains( $src, '/langs/wp-langs-en.js' ) ) {
				$this->assertSame( 'test-external-nonce', $processor->get_attribute( 'nonce' ) );
				$scripts[] = 'language';
			} elseif ( null === $src && str_contains( $processor->get_modifiable_text(), 'tinymce.init(' ) ) {
				$scripts[] = 'init';
			}
		}

		$this->assertSame( array( 'language', 'init' ), $scripts );
	}

	/**
	 * Tests that the default settings script accepts a nonce even without TinyMCE.
	 *
	 * @ticket 66857
	 *
	 * @covers ::print_default_editor_scripts
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_print_default_editor_scripts_without_richedit_supports_a_nonce() {
		add_filter( 'user_can_richedit', '__return_false' );
		add_filter(
			'wp_inline_script_attributes',
			static function ( array $attributes ): array {
				$attributes['nonce'] = 'test-editor-nonce';
				return $attributes;
			}
		);

		$processor = new WP_HTML_Tag_Processor( get_echo( array( _WP_Editors::class, 'print_default_editor_scripts' ) ) );
		$this->assertTrue( $processor->next_tag( 'SCRIPT' ) );
		$this->assertSame( 'test-editor-nonce', $processor->get_attribute( 'nonce' ) );
		$this->assertStringContainsString( 'window.wp.editor.getDefaultSettings', $processor->get_modifiable_text() );
		$this->assertStringNotContainsString( 'tinyMCEPreInit', $processor->get_modifiable_text() );
	}

	/**
	 * @covers ::wp_link_query
	 */
	public function test_wp_link_query_returns_false_when_nothing_found() {
		$actual = _WP_Editors::wp_link_query( array( 's' => 'foobarbaz' ) );

		$this->assertFalse( $actual );
	}

	/**
	 * @covers ::wp_link_query
	 */
	public function test_wp_link_query_returns_search_results() {
		$post   = self::factory()->post->create_and_get( array( 'post_status' => 'publish' ) );
		$actual = _WP_Editors::wp_link_query( array( 's' => $post->post_title ) );

		$this->assertSameSets(
			array(
				array(
					'ID'        => $post->ID,
					'title'     => $post->post_title,
					'permalink' => get_permalink( $post->ID ),
					'info'      => mysql2date( __( 'Y/m/d' ), $post->post_date ),
				),
			),
			$actual
		);
	}

	/**
	 * @ticket 41825
	 *
	 * @covers ::wp_link_query
	 */
	public function test_wp_link_query_returns_filtered_result_when_nothing_found() {
		add_filter( 'wp_link_query', array( $this, 'wp_link_query_callback' ) );
		$actual = _WP_Editors::wp_link_query( array( 's' => 'foobarbaz' ) );
		remove_filter( 'wp_link_query', array( $this, 'wp_link_query_callback' ) );

		$this->assertSameSets(
			array(
				array(
					'ID'        => 123,
					'title'     => 'foo',
					'permalink' => 'bar',
					'info'      => 'baz',
				),
			),
			$actual
		);
	}

	/**
	 * @covers ::wp_link_query
	 */
	public function test_wp_link_query_returns_filtered_search_results() {
		$post = self::factory()->post->create_and_get( array( 'post_status' => 'publish' ) );

		add_filter( 'wp_link_query', array( $this, 'wp_link_query_callback' ) );
		$actual = _WP_Editors::wp_link_query( array( 's' => $post->post_title ) );
		remove_filter( 'wp_link_query', array( $this, 'wp_link_query_callback' ) );

		$this->assertSameSets(
			array(
				array(
					'ID'        => $post->ID,
					'title'     => $post->post_title,
					'permalink' => get_permalink( $post->ID ),
					'info'      => mysql2date( __( 'Y/m/d' ), $post->post_date ),
				),
				array(
					'ID'        => 123,
					'title'     => 'foo',
					'permalink' => 'bar',
					'info'      => 'baz',
				),
			),
			$actual
		);
	}

	public function wp_link_query_callback( $results ) {
		return array_merge(
			$results,
			array(
				array(
					'ID'        => 123,
					'title'     => 'foo',
					'permalink' => 'bar',
					'info'      => 'baz',
				),
			)
		);
	}

	/**
	 * Tests that the editor height is kept between 50 and 5000 pixels.
	 *
	 * @ticket 64898
	 *
	 * @covers ::parse_settings
	 *
	 * @dataProvider data_parse_settings_editor_height
	 *
	 * @param int $editor_height The requested editor height.
	 * @param int $expected      The expected editor height.
	 */
	public function test_parse_settings_should_limit_the_editor_height( $editor_height, $expected ) {
		$settings = _WP_Editors::parse_settings( 'wptests_editor', array( 'editor_height' => $editor_height ) );

		$this->assertSame( $expected, $settings['editor_height'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ editor_height: int, expected: int }>
	 */
	public static function data_parse_settings_editor_height() {
		return array(
			'below the minimum' => array(
				'editor_height' => 10,
				'expected'      => 50,
			),
			'the minimum'       => array(
				'editor_height' => 50,
				'expected'      => 50,
			),
			'within the range'  => array(
				'editor_height' => 300,
				'expected'      => 300,
			),
			'the maximum'       => array(
				'editor_height' => 5000,
				'expected'      => 5000,
			),
			'above the maximum' => array(
				'editor_height' => 9000,
				'expected'      => 5000,
			),
		);
	}

	/**
	 * Tests that the editor height saved by the user for the content editor is kept between 50 and 5000 pixels.
	 *
	 * @ticket 64898
	 *
	 * @covers ::parse_settings
	 *
	 * @dataProvider data_parse_settings_saved_editor_height
	 *
	 * @param string $saved_height The editor height saved in the user settings.
	 * @param int    $expected     The expected editor height.
	 */
	public function test_parse_settings_should_limit_the_saved_editor_height( $saved_height, $expected ) {
		global $_updated_user_settings;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		// get_all_user_settings() reads this global before the cookie and the user option.
		$_updated_user_settings = array( 'ed_size' => $saved_height );

		$settings = _WP_Editors::parse_settings(
			'content',
			array(
				'editor_height' => 300,
				'tinymce'       => array( 'wp_autoresize_on' => false ),
			)
		);

		$_updated_user_settings = null;

		$this->assertSame( $expected, $settings['editor_height'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ saved_height: string, expected: int }>
	 */
	public static function data_parse_settings_saved_editor_height() {
		return array(
			'below the minimum' => array(
				'saved_height' => '10',
				'expected'     => 50,
			),
			'within the range'  => array(
				'saved_height' => '600',
				'expected'     => 600,
			),
			'above the maximum' => array(
				'saved_height' => '9000',
				'expected'     => 5000,
			),
		);
	}
}
