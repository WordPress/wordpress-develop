<?php

/**
 * @group formatting
 * @group emoji
 */
class Tests_Formatting_Emoji extends WP_UnitTestCase {

	private static $png_cdn = 'https://s.w.org/images/core/emoji/17.0.2/72x72/';
	private static $svg_cdn = 'https://s.w.org/images/core/emoji/17.0.2/svg/';

	/**
	 * Tests that the emoji detection script is hooked onto the front end footer
	 * when the footer scripts have not yet been printed.
	 *
	 * @ticket 64076
	 * @ticket 65310
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @covers ::print_emoji_detection_script
	 */
	public function test_print_emoji_detection_script_on_front_end(): void {
		$this->assertFalse( is_admin(), 'Expected to not be in the admin.' );
		$this->assertFalse(
			has_action( 'wp_print_footer_scripts', '_print_emoji_detection_script' ),
			'Expected _print_emoji_detection_script to not yet be hooked onto wp_print_footer_scripts.'
		);

		print_emoji_detection_script();

		$this->assertSame(
			10,
			has_action( 'wp_print_footer_scripts', '_print_emoji_detection_script' ),
			'Expected _print_emoji_detection_script to be hooked onto wp_print_footer_scripts.'
		);
		$this->assertFalse(
			has_action( 'admin_print_footer_scripts', '_print_emoji_detection_script' ),
			'Expected _print_emoji_detection_script to not be hooked onto admin_print_footer_scripts.'
		);
	}

	/**
	 * Tests that the emoji detection script is printed directly when the front
	 * end footer scripts have already been printed.
	 *
	 * @ticket 64076
	 * @ticket 65310
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @covers ::print_emoji_detection_script
	 */
	public function test_print_emoji_detection_script_on_front_end_after_footer_scripts_printed(): void {
		// `_print_emoji_detection_script()` assumes `wp-includes/js/wp-emoji-loader.js` is present:
		self::touch( ABSPATH . WPINC . '/js/wp-emoji-loader.js' );

		$this->assertFalse( is_admin(), 'Expected to not be in the admin.' );

		// Fire (and discard the output of) the footer scripts action so it counts as already done.
		get_echo( 'do_action', array( 'wp_print_footer_scripts' ) );
		$this->assertGreaterThanOrEqual(
			1,
			did_action( 'wp_print_footer_scripts' ),
			'Expected the wp_print_footer_scripts action to have fired.'
		);

		$output = get_echo( 'print_emoji_detection_script' );

		$this->assertStringContainsString(
			'wp-emoji-settings',
			$output,
			'Expected the emoji detection script to be printed directly.'
		);
		$this->assertFalse(
			has_action( 'wp_print_footer_scripts', '_print_emoji_detection_script' ),
			'Expected _print_emoji_detection_script to not be hooked since it was printed directly.'
		);

		// A subsequent call should short-circuit via the static $printed guard and print nothing.
		$output = get_echo( 'print_emoji_detection_script' );
		$this->assertSame(
			'',
			$output,
			'Expected nothing to be printed on a subsequent call due to the static $printed guard.'
		);
	}

	/**
	 * Tests that the emoji detection script is hooked onto the admin footer
	 * when the footer scripts have not yet been printed.
	 *
	 * @ticket 64076
	 * @ticket 65310
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @covers ::print_emoji_detection_script
	 */
	public function test_print_emoji_detection_script_in_admin(): void {
		set_current_screen( 'edit-post' );
		$this->assertTrue( is_admin(), 'Expected to be in the admin.' );
		$this->assertFalse(
			has_action( 'admin_print_footer_scripts', '_print_emoji_detection_script' ),
			'Expected _print_emoji_detection_script to not yet be hooked onto admin_print_footer_scripts.'
		);

		print_emoji_detection_script();

		$this->assertSame(
			10,
			has_action( 'admin_print_footer_scripts', '_print_emoji_detection_script' ),
			'Expected _print_emoji_detection_script to be hooked onto admin_print_footer_scripts.'
		);
		$this->assertFalse(
			has_action( 'wp_print_footer_scripts', '_print_emoji_detection_script' ),
			'Expected _print_emoji_detection_script to not be hooked onto wp_print_footer_scripts.'
		);
	}

	/**
	 * Tests that the emoji detection script is printed directly when the admin
	 * footer scripts have already been printed.
	 *
	 * @ticket 64076
	 * @ticket 65310
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @covers ::print_emoji_detection_script
	 */
	public function test_print_emoji_detection_script_in_admin_after_footer_scripts_printed(): void {
		// `_print_emoji_detection_script()` assumes `wp-includes/js/wp-emoji-loader.js` is present:
		self::touch( ABSPATH . WPINC . '/js/wp-emoji-loader.js' );

		set_current_screen( 'edit-post' );
		$this->assertTrue( is_admin(), 'Expected to be in the admin.' );

		// Fire (and discard the output of) the footer scripts action so it counts as already done.
		get_echo( 'do_action', array( 'admin_print_footer_scripts' ) );
		$this->assertGreaterThanOrEqual(
			1,
			did_action( 'admin_print_footer_scripts' ),
			'Expected the admin_print_footer_scripts action to have fired.'
		);

		$output = get_echo( 'print_emoji_detection_script' );

		$this->assertStringContainsString(
			'wp-emoji-settings',
			$output,
			'Expected the emoji detection script to be printed directly.'
		);
		$this->assertFalse(
			has_action( 'admin_print_footer_scripts', '_print_emoji_detection_script' ),
			'Expected _print_emoji_detection_script to not be hooked since it was printed directly.'
		);

		// A subsequent call should short-circuit via the static $printed guard and print nothing.
		$output = get_echo( 'print_emoji_detection_script' );
		$this->assertSame(
			'',
			$output,
			'Expected nothing to be printed on a subsequent call due to the static $printed guard.'
		);
	}

	/**
	 * @ticket 63842
	 *
	 * @covers ::_print_emoji_detection_script
	 */
	public function test_script_tag_printing() {
		// `_print_emoji_detection_script()` assumes `wp-includes/js/wp-emoji-loader.js` is present:
		self::touch( ABSPATH . WPINC . '/js/wp-emoji-loader.js' );
		$output = get_echo( '_print_emoji_detection_script' );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag() );
		$this->assertSame( 'SCRIPT', $processor->get_tag() );
		$this->assertSame( 'wp-emoji-settings', $processor->get_attribute( 'id' ) );
		$this->assertSame( 'application/json', $processor->get_attribute( 'type' ) );
		$text     = $processor->get_modifiable_text();
		$settings = json_decode( $text, true );
		$this->assertIsArray( $settings );

		$this->assertEqualSets(
			array( 'baseUrl', 'ext', 'svgUrl', 'svgExt', 'source' ),
			array_keys( $settings )
		);
		$this->assertSame( self::$png_cdn, $settings['baseUrl'] );
		$this->assertSame( '.png', $settings['ext'] );
		$this->assertSame( self::$svg_cdn, $settings['svgUrl'] );
		$this->assertSame( '.svg', $settings['svgExt'] );
		$this->assertIsArray( $settings['source'] );
		$this->assertArrayHasKey( 'wpemoji', $settings['source'] );
		$this->assertArrayHasKey( 'twemoji', $settings['source'] );
		$this->assertTrue( $processor->next_tag() );
		$this->assertSame( 'SCRIPT', $processor->get_tag() );
		$this->assertSame( 'module', $processor->get_attribute( 'type' ) );
		$this->assertNull( $processor->get_attribute( 'src' ) );
		$this->assertFalse( $processor->next_tag() );
	}

	/**
	 * @ticket 36525
	 *
	 * @covers ::_print_emoji_detection_script
	 */
	public function test_unfiltered_emoji_cdns() {
		// `_print_emoji_detection_script()` assumes `wp-includes/js/wp-emoji-loader.js` is present:
		self::touch( ABSPATH . WPINC . '/js/wp-emoji-loader.js' );
		$output = get_echo( '_print_emoji_detection_script' );

		$this->assertStringContainsString( wp_json_encode( self::$png_cdn, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $output );
		$this->assertStringContainsString( wp_json_encode( self::$svg_cdn, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $output );
	}

	public function _filtered_emoji_svg_cdn( $cdn = '' ) {
		return 'https://s.wordpress.org/images/core/emoji/svg/';
	}

	/**
	 * @ticket 36525
	 *
	 * @covers ::_print_emoji_detection_script
	 */
	public function test_filtered_emoji_svn_cdn() {
		$filtered_svn_cdn = $this->_filtered_emoji_svg_cdn();

		add_filter( 'emoji_svg_url', array( $this, '_filtered_emoji_svg_cdn' ) );

		// `_print_emoji_detection_script()` assumes `wp-includes/js/wp-emoji-loader.js` is present:
		self::touch( ABSPATH . WPINC . '/js/wp-emoji-loader.js' );
		$output = get_echo( '_print_emoji_detection_script' );

		$this->assertStringContainsString( wp_json_encode( self::$png_cdn, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $output );
		$this->assertStringNotContainsString( wp_json_encode( self::$svg_cdn, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $output );
		$this->assertStringContainsString( wp_json_encode( $filtered_svn_cdn, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $output );

		remove_filter( 'emoji_svg_url', array( $this, '_filtered_emoji_svg_cdn' ) );
	}

	public function _filtered_emoji_png_cdn( $cdn = '' ) {
		return 'https://s.wordpress.org/images/core/emoji/png_cdn/';
	}

	/**
	 * @ticket 36525
	 *
	 * @covers ::_print_emoji_detection_script
	 */
	public function test_filtered_emoji_png_cdn() {
		$filtered_png_cdn = $this->_filtered_emoji_png_cdn();

		add_filter( 'emoji_url', array( $this, '_filtered_emoji_png_cdn' ) );

		// `_print_emoji_detection_script()` assumes `wp-includes/js/wp-emoji-loader.js` is present:
		self::touch( ABSPATH . WPINC . '/js/wp-emoji-loader.js' );
		$output = get_echo( '_print_emoji_detection_script' );

		$this->assertStringContainsString( wp_json_encode( $filtered_png_cdn, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $output );
		$this->assertStringNotContainsString( wp_json_encode( self::$png_cdn, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $output );
		$this->assertStringContainsString( wp_json_encode( self::$svg_cdn, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $output );

		remove_filter( 'emoji_url', array( $this, '_filtered_emoji_png_cdn' ) );
	}

	/**
	 * @ticket 41501
	 *
	 * @covers ::_wp_emoji_list
	 */
	public function test_wp_emoji_list_returns_data() {
		$default = _wp_emoji_list();
		$this->assertNotEmpty( $default, 'Default should not be empty' );

		$entities = _wp_emoji_list( 'entities' );
		$this->assertNotEmpty( $entities, 'Entities should not be empty' );
		$this->assertIsArray( $entities, 'Entities should be an array' );
		// Emoji 17 contains 4007 entities, this number will only increase.
		$this->assertGreaterThanOrEqual( 4007, count( $entities ), 'Entities should contain at least 4007 items' );
		$this->assertSame( $default, $entities, 'Entities should be returned by default' );

		$partials = _wp_emoji_list( 'partials' );
		$this->assertNotEmpty( $partials, 'Partials should not be empty' );
		$this->assertIsArray( $partials, 'Partials should be an array' );
		// Emoji 17 contains 1438 partials, this number will only increase.
		$this->assertGreaterThanOrEqual( 1438, count( $partials ), 'Partials should contain at least 1438 items' );

		$this->assertNotSame( $default, $partials );
	}

	public static function data_wp_encode_emoji() {
		return array(
			array(
				// Not emoji.
				'’',
				'’',
			),
			array(
				// Simple emoji.
				'🙂',
				'&#x1f642;',
			),
			array(
				// Bird, ZWJ, black large square, emoji selector.
				'🐦‍⬛',
				'&#x1f426;&#x200d;&#x2b1b;',
			),
			array(
				// Unicode 10.
				'🧚',
				'&#x1f9da;',
			),
			array(
				// Hairy creature (Unicode 17).
				'🫈',
				'&#x1fac8;',
			),
		);
	}

	/**
	 * @ticket 35293
	 * @dataProvider data_wp_encode_emoji
	 *
	 * @covers ::wp_encode_emoji
	 */
	public function test_wp_encode_emoji( $emoji, $expected ) {
		$this->assertSame( $expected, wp_encode_emoji( $emoji ) );
	}

	public static function data_wp_staticize_emoji() {
		$data = array(
			array(
				// Not emoji.
				'’',
				'’',
			),
			array(
				// Simple emoji.
				'🙂',
				'<img src="' . self::$png_cdn . '1f642.png" alt="🙂" class="wp-smiley" style="height: 1em; max-height: 1em;" />',
			),
			array(
				// Skin tone, gender, ZWJ, emoji selector.
				'👮🏼‍♀️',
				'<img src="' . self::$png_cdn . '1f46e-1f3fc-200d-2640-fe0f.png" alt="👮🏼‍♀️" class="wp-smiley" style="height: 1em; max-height: 1em;" />',
			),
			array(
				// Unicode 10.
				'🧚',
				'<img src="' . self::$png_cdn . '1f9da.png" alt="🧚" class="wp-smiley" style="height: 1em; max-height: 1em;" />',
			),
			array(
				// Hairy creature (Unicode 17).
				'🫈',
				'<img src="' . self::$png_cdn . '1fac8.png" alt="🫈" class="wp-smiley" style="height: 1em; max-height: 1em;" />',
			),
		);

		return $data;
	}

	/**
	 * @ticket 35293
	 * @dataProvider data_wp_staticize_emoji
	 *
	 * @covers ::wp_staticize_emoji
	 */
	public function test_wp_staticize_emoji( $emoji, $expected ) {
		$this->assertSame( $expected, wp_staticize_emoji( $emoji ) );
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::_wp_encode_field_values_for_database
	 */
	public function test_wp_encode_field_values_for_database_only_encodes_requested_utf8mb3_fields(): void {
		$data = array(
			'legacy_field'  => '™🙂𠮷',
			'modern_field'  => '™🙂𠮷',
			'ignored_field' => '™🙂𠮷',
		);

		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_legacy_field' ), 10, 3 );

		$result = _wp_encode_field_values_for_database( $data, 'some_table', array( 'legacy_field', 'modern_field' ) );

		remove_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb3_for_legacy_field' ), 10 );

		$this->assertSame(
			'™&#x1F642;&#x20BB7;',
			$result['legacy_field'],
			'Expected four-byte characters to be encoded for a field on a utf8/utf8mb3 column.'
		);
		$this->assertSame(
			'™🙂𠮷',
			$result['modern_field'],
			'Expected four-byte characters to be left alone for a field on a utf8mb4 column.'
		);
		$this->assertSame(
			'™🙂𠮷',
			$result['ignored_field'],
			'Expected a field not passed in $fields to be left alone entirely.'
		);
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::_wp_encode_field_values_for_database
	 */
	public function test_wp_encode_field_values_for_database_recognizes_the_utf8_alias(): void {
		$data = array( 'legacy_field' => '🙂' );

		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8' ) );

		$result = _wp_encode_field_values_for_database( $data, 'some_table', array( 'legacy_field' ) );

		remove_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8' ) );

		$this->assertSame(
			'&#x1F642;',
			$result['legacy_field'],
			'Expected emoji to be encoded for a field reporting the deprecated utf8 charset alias.'
		);
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::_wp_encode_field_values_for_database
	 */
	public function test_wp_encode_field_values_for_database_ignores_fields_missing_from_data(): void {
		$data = array( 'present_field' => '🙂' );

		// Short-circuits wpdb::get_col_charset() so this doesn't hit a real,
		// nonexistent 'some_table' table in the test database.
		add_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb4' ) );

		$result = _wp_encode_field_values_for_database( $data, 'some_table', array( 'present_field', 'absent_field' ) );

		remove_filter( 'pre_get_col_charset', array( $this, 'filter_pre_get_col_charset_utf8mb4' ) );

		$this->assertArrayNotHasKey(
			'absent_field',
			$result,
			'Expected a field missing from $data to not be added by _wp_encode_field_values_for_database().'
		);
	}

	/**
	 * @ticket 65700
	 *
	 * @covers ::_wp_escape_html_for_mysql_charset
	 *
	 * @dataProvider data_escape_html_for_mysql_charset
	 *
	 * @param string $charset  MySQL charset name.
	 * @param string $input    Input bytes.
	 * @param string $expected Expected output.
	 */
	public function test_escape_html_for_mysql_charset( $charset, $input, $expected ): void {
		$this->assertSame( $expected, _wp_escape_html_for_mysql_charset( $charset, $input ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ string, string, string }>
	 */
	public static function data_escape_html_for_mysql_charset(): array {
		return array(
			'latin1, four-byte character'  => array( 'latin1', '🅰', '🅰' ),
			'latin1, invalid UTF-8 byte'   => array( 'latin1', "\xC0", "\xC0" ),
			'latin1, U+00C0 as UTF-8'      => array( 'latin1', "\xC3\x80", "\xC3\x80" ),
			'utf8mb3, four-byte character' => array( 'utf8mb3', '🅰', '&#x1F170;' ),
			'utf8mb4, four-byte character' => array( 'utf8mb4', '🅰', '🅰' ),
			'utf8mb3, invalid UTF-8 byte'  => array( 'utf8mb3', "\xC0", "\u{FFFD}" ),
			'utf8mb4, invalid UTF-8 byte'  => array( 'utf8mb4', "\xC0", "\u{FFFD}" ),
			'utf8mb3, ZWJ sequence'        => array( 'utf8mb3', "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", "&#x1F468;\u{200D}&#x1F469;\u{200D}&#x1F467;" ),
			'utf8mb3, range boundaries'    => array( 'utf8mb3', "\u{FFFF}\u{10000}\u{10FFFF}", "\u{FFFF}&#x10000;&#x10FFFF;" ),
		);
	}

	public function filter_pre_get_col_charset_utf8mb3_for_legacy_field( $charset, $table, $column ) {
		return 'legacy_field' === $column ? 'utf8mb3' : 'utf8mb4';
	}

	public function filter_pre_get_col_charset_utf8() {
		return 'utf8';
	}

	public function filter_pre_get_col_charset_utf8mb4() {
		return 'utf8mb4';
	}
}
