<?php

/**
 * @group l10n
 * @group i18n
 */
class Tests_L10n extends WP_UnitTestCase {

	/**
	 * Long Dummy Text.
	 *
	 * @since 5.0.0
	 *
	 * @var string $long_text
	 */
	private $long_text = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat. Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur. Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia deserunt mollit anim id est laborum.';

	/**
	 * Editor user ID.
	 *
	 * @var int $editor_id
	 */
	public static $editor_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );
	}

	/**
	 * @ticket 35961
	 *
	 * @covers ::_n_noop
	 */
	public function test_n_noop() {
		$text_domain   = 'text-domain';
		$nooped_plural = _n_noop( '%s post', '%s posts', $text_domain );

		$this->assertSame( 'text-domain', $nooped_plural['domain'] );
		$this->assertSame( '%s posts', translate_nooped_plural( $nooped_plural, 0, $text_domain ) );
		$this->assertSame( '%s post', translate_nooped_plural( $nooped_plural, 1, $text_domain ) );
		$this->assertSame( '%s posts', translate_nooped_plural( $nooped_plural, 2, $text_domain ) );
	}

	/**
	 * @ticket 35961
	 *
	 * @covers ::_nx_noop
	 */
	public function test_nx_noop() {
		$text_domain   = 'text-domain';
		$nooped_plural = _nx_noop( '%s post', '%s posts', 'my-context', $text_domain );

		$this->assertSame( 'text-domain', $nooped_plural['domain'] );
		$this->assertSame( 'my-context', $nooped_plural['context'] );
		$this->assertSame( '%s posts', translate_nooped_plural( $nooped_plural, 0, $text_domain ) );
		$this->assertSame( '%s post', translate_nooped_plural( $nooped_plural, 1, $text_domain ) );
		$this->assertSame( '%s posts', translate_nooped_plural( $nooped_plural, 2, $text_domain ) );
	}

	/**
	 * @ticket 35073
	 *
	 * @covers ::before_last_bar
	 */
	public function test_before_last_bar() {
		$this->assertSame( 'no-bar-at-all', before_last_bar( 'no-bar-at-all' ) );
		$this->assertSame( 'before-last-bar', before_last_bar( 'before-last-bar|after-bar' ) );
		$this->assertSame( 'first-before-bar|second-before-bar', before_last_bar( 'first-before-bar|second-before-bar|after-last-bar' ) );
	}

	/**
	 * @ticket 35950
	 *
	 * @covers ::get_available_languages
	 */
	public function test_get_available_languages() {
		$array = get_available_languages();
		$this->assertIsArray( $array );

		$array = get_available_languages( '.' );
		$this->assertEmpty( $array );

		$array = get_available_languages( DIR_TESTDATA . '/languages/' );
		$this->assertEqualSets(
			array(
				'de_DE',
				'en_GB',
				'es_ES',
				'ja_JP',
				'de_CH',
			),
			$array
		);
	}

	/**
	 * @ticket 35284
	 * @ticket 60554
	 *
	 * @covers ::wp_get_installed_translations
	 * @covers ::wp_get_pomo_file_data
	 * @covers ::wp_get_l10n_php_file_data
	 */
	public function test_wp_get_installed_translations_for_core() {
		$installed_translations = wp_get_installed_translations( 'core' );
		$this->assertIsArray( $installed_translations );
		$textdomains_expected = array( 'admin', 'admin-network', 'continents-cities', 'default' );
		$this->assertSameSets( $textdomains_expected, array_keys( $installed_translations ) );

		$this->assertNotEmpty( $installed_translations['default']['en_GB'] );
		$data_en_gb = $installed_translations['default']['en_GB'];
		$this->assertSame( '2016-10-26 00:01+0200', $data_en_gb['PO-Revision-Date'] );
		$this->assertSame( 'Development (4.4.x)', $data_en_gb['Project-Id-Version'] );
		$this->assertSame( 'Poedit 1.8.10', $data_en_gb['X-Generator'] );

		$this->assertNotEmpty( $installed_translations['admin']['es_ES'] );
		$data_es_es = $installed_translations['admin']['es_ES'];
		$this->assertSame( '2016-10-25 18:29+0200', $data_es_es['PO-Revision-Date'] );
		$this->assertSame( 'Administration', $data_es_es['Project-Id-Version'] );
		$this->assertSame( 'Poedit 1.8.10', $data_es_es['X-Generator'] );

		$this->assertNotEmpty( $installed_translations['default']['de_CH'] );
		$data_en_gb = $installed_translations['default']['de_CH'];
		$this->assertSame( '2024-01-31 19:08:22+0000', $data_en_gb['PO-Revision-Date'] );
		$this->assertSame( 'WordPress - 6.4.x - Development', $data_en_gb['Project-Id-Version'] );
		$this->assertSame( 'GlotPress/4.0.0-beta.2', $data_en_gb['X-Generator'] );
	}

	/**
	 * @ticket 35284
	 *
	 * @covers ::wp_get_pomo_file_data
	 */
	public function test_wp_get_pomo_file_data() {
		$file  = DIR_TESTDATA . '/pomo/empty.po';
		$array = wp_get_pomo_file_data( $file );
		$this->assertArrayHasKey( 'POT-Creation-Date', $array );
		$this->assertArrayHasKey( 'PO-Revision-Date', $array );
		$this->assertArrayHasKey( 'Project-Id-Version', $array );
		$this->assertArrayHasKey( 'X-Generator', $array );

		$file  = DIR_TESTDATA . '/pomo/mo.pot';
		$array = wp_get_pomo_file_data( $file );
		$this->assertNotEmpty( $array['POT-Creation-Date'] );
		$this->assertNotEmpty( $array['PO-Revision-Date'] );
		$this->assertNotEmpty( $array['Project-Id-Version'] );
		$this->assertArrayHasKey( 'X-Generator', $array );

		$file  = DIR_TESTDATA . '/languages/es_ES.po';
		$array = wp_get_pomo_file_data( $file );
		$this->assertArrayHasKey( 'POT-Creation-Date', $array );
		$this->assertNotEmpty( $array['PO-Revision-Date'] );
		$this->assertNotEmpty( $array['Project-Id-Version'] );
		$this->assertNotEmpty( $array['X-Generator'] );
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::the_excerpt
	 */
	public function test_length_of_excerpt_should_be_counted_by_words() {
		global $post;

		switch_to_locale( 'en_US' );

		$args = array(
			'post_content' => $this->long_text,
			'post_excerpt' => '',
		);

		$post = self::factory()->post->create_and_get( $args );
		setup_postdata( $post );

		$expect = "<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat. Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur. Excepteur sint occaecat [&hellip;]</p>\n";
		the_excerpt();

		restore_previous_locale();

		$this->expectOutputString( $expect );
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::the_excerpt
	 */
	public function test_length_of_excerpt_should_be_counted_by_chars() {
		global $post;

		switch_to_locale( 'ja_JP' );

		$args = array(
			'post_content' => $this->long_text,
			'post_excerpt' => '',
		);

		$post = self::factory()->post->create_and_get( $args );
		setup_postdata( $post );

		$expect = "<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore  [&hellip;]</p>\n";
		the_excerpt();

		restore_previous_locale();

		$this->expectOutputString( $expect );
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::the_excerpt
	 */
	public function test_length_of_excerpt_should_be_counted_by_chars_in_japanese() {
		global $post;

		switch_to_locale( 'ja_JP' );

		$args = array(
			'post_content' => str_repeat( 'あ', 200 ),
			'post_excerpt' => '',
		);

		$post = self::factory()->post->create_and_get( $args );
		setup_postdata( $post );

		$expect = '<p>' . str_repeat( 'あ', 110 ) . " [&hellip;]</p>\n";
		the_excerpt();

		restore_previous_locale();

		$this->expectOutputString( $expect );
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::the_excerpt_rss
	 */
	public function test_length_of_excerpt_rss_should_be_counted_by_words() {
		global $post;

		switch_to_locale( 'en_US' );

		$args = array(
			'post_content' => $this->long_text,
			'post_excerpt' => '',
		);

		$post = self::factory()->post->create_and_get( $args );
		setup_postdata( $post );

		$expect = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat. Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur. Excepteur sint occaecat [&#8230;]';
		the_excerpt_rss();

		restore_previous_locale();

		$this->expectOutputString( $expect );
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::the_excerpt_rss
	 */
	public function test_length_of_excerpt_rss_should_be_counted_by_chars() {
		global $post;

		switch_to_locale( 'ja_JP' );

		$args = array(
			'post_content' => $this->long_text,
			'post_excerpt' => '',
		);

		$post = self::factory()->post->create_and_get( $args );
		setup_postdata( $post );

		$expect = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore  [&#8230;]';

		the_excerpt_rss();

		restore_previous_locale();

		$this->expectOutputString( $expect );
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::wp_dashboard_recent_drafts
	 */
	public function test_length_of_draft_should_be_counted_by_words() {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';

		switch_to_locale( 'en_US' );

		/*
		 * The recent drafts list is only displayed on the Dashboard screen for users
		 * with the 'edit_posts' capability.
		 *
		 * This means the current user needs to be set to Editor as a prerequisite
		 * for the call to the wp_dashboard_recent_drafts() function.
		 *
		 * This allows the subsequent call to get_edit_post_link() to work as expected
		 * and return a string instead of null, which would otherwise cause a PHP 8.1
		 * "passing null to non-nullable" deprecation notice.
		 */
		wp_set_current_user( self::$editor_id );

		$args = array(
			'post_content' => $this->long_text,
			'post_excerpt' => '',
			'post_status'  => 'draft',
		);

		self::factory()->post->create( $args );

		$expect = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do&hellip;';
		$this->expectOutputRegex( '/' . $expect . '/' );

		wp_dashboard_recent_drafts();

		restore_previous_locale();
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::wp_dashboard_recent_drafts
	 */
	public function test_length_of_draft_should_be_counted_by_chars() {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';

		switch_to_locale( 'ja_JP' );

		/*
		 * The recent drafts list is only displayed on the Dashboard screen for users
		 * with the 'edit_posts' capability.
		 *
		 * This means the current user needs to be set to Editor as a prerequisite
		 * for the call to the wp_dashboard_recent_drafts() function.
		 *
		 * This allows the subsequent call to get_edit_post_link() to work as expected
		 * and return a string instead of null, which would otherwise cause a PHP 8.1
		 * "passing null to non-nullable" deprecation notice.
		 */
		wp_set_current_user( self::$editor_id );

		$args = array(
			'post_content' => $this->long_text,
			'post_excerpt' => '',
			'post_status'  => 'draft',
		);

		$post = self::factory()->post->create( $args );

		$expect = 'Lorem ipsum dolor sit amet, consectetur &hellip;';
		$this->expectOutputRegex( '/' . $expect . '/' );

		wp_dashboard_recent_drafts();

		restore_previous_locale();
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::wp_dashboard_recent_drafts
	 */
	public function test_length_of_draft_should_be_counted_by_chars_in_japanese() {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';

		switch_to_locale( 'ja_JP' );

		/*
		 * The recent drafts list is only displayed on the Dashboard screen for users
		 * with the 'edit_posts' capability.
		 *
		 * This means the current user needs to be set to Editor as a prerequisite
		 * for the call to the wp_dashboard_recent_drafts() function.
		 *
		 * This allows the subsequent call to get_edit_post_link() to work as expected
		 * and return a string instead of null, which would otherwise cause a PHP 8.1
		 * "passing null to non-nullable" deprecation notice.
		 */
		wp_set_current_user( self::$editor_id );

		$args = array(
			'post_content' => str_repeat( 'あ', 200 ),
			'post_excerpt' => '',
			'post_status'  => 'draft',
		);

		self::factory()->post->create( $args );

		$expect = str_repeat( 'あ', 40 ) . '&hellip;';
		$this->expectOutputRegex( '/' . $expect . '/' );

		wp_dashboard_recent_drafts();

		restore_previous_locale();
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::get_comment_excerpt
	 */
	public function test_length_of_comment_excerpt_should_be_counted_by_words() {
		switch_to_locale( 'en_US' );

		$args            = array(
			'comment_content' => $this->long_text,
		);
		$comment_id      = self::factory()->comment->create( $args );
		$expect          = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut&hellip;';
		$comment_excerpt = get_comment_excerpt( $comment_id );

		restore_previous_locale();

		$this->assertSame( $expect, $comment_excerpt );
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::get_comment_excerpt
	 */
	public function test_length_of_comment_excerpt_should_be_counted_by_chars() {
		switch_to_locale( 'ja_JP' );

		$args            = array(
			'comment_content' => $this->long_text,
		);
		$comment_id      = self::factory()->comment->create( $args );
		$expect          = 'Lorem ipsum dolor sit amet, consectetur &hellip;';
		$comment_excerpt = get_comment_excerpt( $comment_id );

		restore_previous_locale();

		$this->assertSame( $expect, $comment_excerpt );
	}

	/**
	 * @ticket 44541
	 *
	 * @covers ::get_comment_excerpt
	 */
	public function test_length_of_comment_excerpt_should_be_counted_by_chars_in_Japanese() {
		switch_to_locale( 'ja_JP' );

		$args            = array(
			'comment_content' => str_repeat( 'あ', 200 ),
		);
		$comment_id      = self::factory()->comment->create( $args );
		$expect          = str_repeat( 'あ', 40 ) . '&hellip;';
		$comment_excerpt = get_comment_excerpt( $comment_id );

		restore_previous_locale();

		$this->assertSame( $expect, $comment_excerpt );
	}

	/**
	 * @ticket 30049
	 *
	 * @covers ::wp_can_query_options_early
	 */
	public function test_wp_can_query_options_early() {
		$this->assertTrue( wp_can_query_options_early() );
	}

	/**
	 * @ticket 30049
	 *
	 * @covers ::wp_can_query_options_early
	 */
	public function test_wp_can_query_options_early_without_database_connection() {
		global $wpdb;

		$ready       = $wpdb->ready;
		$wpdb->ready = false;

		$actual = wp_can_query_options_early();

		$wpdb->ready = $ready;

		$this->assertFalse( $actual );
	}

	/**
	 * @ticket 30049
	 *
	 * @covers ::wp_get_locale_from_database_early
	 *
	 * @dataProvider data_wp_get_locale_from_database_early
	 *
	 * @param string|false $option_value Value of the WPLANG option, or false if not set.
	 * @param string|false $expected     Expected locale.
	 */
	public function test_wp_get_locale_from_database_early( $option_value, $expected ) {
		if ( false === $option_value ) {
			delete_option( 'WPLANG' );
			delete_site_option( 'WPLANG' );
		} else {
			update_option( 'WPLANG', $option_value );
		}

		$this->assertSame( $expected, wp_get_locale_from_database_early() );
	}

	public static function data_wp_get_locale_from_database_early() {
		return array(
			'Option not set' => array( false, false ),
			'English'        => array( '', '' ),
			'German'         => array( 'de_DE', 'de_DE' ),
		);
	}

	/**
	 * @ticket 30049
	 *
	 * @covers ::wp_get_locale_from_database_early
	 */
	public function test_wp_get_locale_from_database_early_without_database_connection() {
		global $wpdb;

		update_option( 'WPLANG', 'de_DE' );

		$ready       = $wpdb->ready;
		$wpdb->ready = false;

		$actual = wp_get_locale_from_database_early();

		$wpdb->ready = $ready;

		$this->assertFalse( $actual );
	}

	/**
	 * @ticket 30049
	 *
	 * @covers ::get_locales_from_accept_language_header
	 *
	 * @dataProvider data_get_locales_from_accept_language_header
	 *
	 * @param mixed    $input         Header value, or 'missing' to unset the header.
	 * @param string[] $expected      Expected list of locales.
	 * @param bool     $has_transient Whether the list of available translations is cached.
	 */
	public function test_get_locales_from_accept_language_header( $input, $expected, $has_transient = false ) {
		if ( 'missing' === $input ) {
			unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );
		} else {
			$_SERVER['HTTP_ACCEPT_LANGUAGE'] = $input;
		}

		if ( $has_transient ) {
			set_site_transient( 'available_translations', self::get_available_translations_fixture() );
		} else {
			delete_site_transient( 'available_translations' );
		}

		$actual = get_locales_from_accept_language_header();

		unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );
		delete_site_transient( 'available_translations' );

		$this->assertSame( $expected, $actual, 'Parsed locales list does not match expected list.' );
	}

	/**
	 * Returns a subset of the data returned by the translations API,
	 * to avoid relying on external HTTP requests in tests.
	 *
	 * @return array[] Available translations.
	 */
	private static function get_available_translations_fixture() {
		$translations = array(
			'bn_BD'          => array( 'bn' ),
			'ca'             => array( 'ca', 'cat' ),
			'de_AT'          => array( 'de' ),
			'de_CH'          => array( 'de' ),
			'de_CH_informal' => array( 'de' ),
			'de_DE'          => array( 'de' ),
			'de_DE_formal'   => array( 'de' ),
			'el'             => array( 'el', 'ell' ),
			'en_GB'          => array( 'en', 'eng', 'eng' ),
			'es_ES'          => array( 'es', 'spa', 'spa' ),
			'fr_BE'          => array( 'fr', 'fra' ),
			'fr_CA'          => array( 'fr', 'fra' ),
			'fr_FR'          => array( 'fr' ),
			'kir'            => array( 'ky', 'kir', 'kir' ),
			'pt_BR'          => array( 'pt', 'por' ),
			'pt_PT'          => array( 'pt' ),
			'zh_TW'          => array( 'zh', 'zho' ),
		);

		$result = array();

		foreach ( $translations as $language => $iso ) {
			$result[ $language ] = array(
				'language' => $language,
				'iso'      => array_combine( range( 1, count( $iso ) ), $iso ),
			);
		}

		return $result;
	}

	public static function data_get_locales_from_accept_language_header() {
		return array(
			'Missing header'                          => array(
				'missing', // Will be handled specially in the test.
				array(),
			),
			'Null header'                             => array(
				null,
				array(),
			),
			'Empty header'                            => array(
				false,
				array(),
			),
			'Invalid type'                            => array(
				array(),
				array(),
			),
			'Wildcard'                                => array(
				'*',
				array(),
			),
			'Only separators'                         => array(
				' ; , ;q=1, ',
				array(),
			),
			'English first'                           => array(
				'en-US, de',
				array(),
			),
			'English first, with transient'           => array(
				'en, de',
				array(),
				true,
			),
			'Two-letter locales'                      => array(
				'de, fr, el, bn, ky',
				array(
					'de',
					'de_DE',
					'fr',
					'fr_FR',
					'el',
					'el_EL',
					'bn',
					'bn_BN',
					'ky',
					'ky_KY',
				),
			),
			'Two-letter locales, with transient'      => array(
				'de, fr, el, bn, ky',
				array(
					'de_DE',
					'de_AT',
					'de_CH',
					'de_CH_informal',
					'de_DE_formal',
					'fr_FR',
					'fr_BE',
					'fr_CA',
					'el',
					'bn_BD',
					'kir',
				),
				true,
			),
			'Case-insensitive'                        => array(
				'DE-ch, FR',
				array(
					'de_CH',
					'fr',
					'fr_FR',
				),
			),
			'Case-insensitive, with transient'        => array(
				'DE-ch, FR',
				array(
					'de_CH',
					'fr_FR',
					'fr_BE',
					'fr_CA',
				),
				true,
			),
			'Script subtag'                           => array(
				'zh-Hant-TW',
				array( 'zh_TW' ),
			),
			'Script subtag, with transient'           => array(
				'zh-Hant-TW',
				array( 'zh_TW' ),
				true,
			),
			// en-GB-oxendict is supported by Chrome, ca-valencia by Firefox.
			'Longer variants'                         => array(
				'en-GB-oxendict, de-DE, ca-valencia, ca',
				array(
					'en_GB_oxendict',
					'de_DE',
					'ca_valencia',
					'ca',
					'ca_CA',
				),
			),
			'Longer variants, with transient'         => array(
				'en-GB-oxendict, de-DE, ca-valencia, ca',
				array(
					'de_DE',
					'ca',
				),
				true,
			),
			'Multiple types, weighed'                 => array(
				'fr-BE, fr;q=0.7, en;q=0.6, de;q=0.8, es-ES;q=0.5',
				array(
					'fr_BE',
					'de',
					'de_DE',
					'fr',
					'fr_FR',
				),
			),
			'Multiple types, weighed, with transient' => array(
				'fr-BE, fr;q=0.7, en;q=0.6, de;q=0.8, es-ES;q=0.5',
				array(
					'fr_BE',
					'de_DE',
					'de_AT',
					'de_CH',
					'de_CH_informal',
					'de_DE_formal',
					'fr_FR',
					'fr_CA',
				),
				true,
			),
			'Multiple types, weighed, with wildcard'  => array(
				'fr-BE, fr;q=0.7, *;q=0.6, de;q=0.8, es-ES;q=0.5',
				array(
					'fr_BE',
					'de',
					'de_DE',
					'fr',
					'fr_FR',
				),
			),
			'Multiple types, weighed, with wildcard, with transient' => array(
				'fr-BE, fr;q=0.7, *;q=0.6, de;q=0.8, es-ES;q=0.5',
				array(
					'fr_BE',
					'de_DE',
					'de_AT',
					'de_CH',
					'de_CH_informal',
					'de_DE_formal',
					'fr_FR',
					'fr_CA',
				),
				true,
			),
			'Equal weights keep original order'       => array(
				'pt-BR;q=0.8, es-ES;q=0.8, de-DE;q=0.8',
				array(
					'pt_BR',
					'es_ES',
					'de_DE',
				),
			),
			'Zero weight is not acceptable'           => array(
				'fr;q=0, de-DE',
				array( 'de_DE' ),
			),
			'Invalid weights are ignored'             => array(
				'fr;q=2, es;q=abc, it;q=0.5555, de-DE;q=0.5',
				array( 'de_DE' ),
			),
			'Other parameters are ignored'            => array(
				'it;level=1;q=0.5, de-DE',
				array(
					'de_DE',
					'it',
					'it_IT',
				),
			),
			'Invalid codes are ignored'               => array(
				'x-<script>, ../../de_DE, de-DE',
				array( 'de_DE' ),
			),
		);
	}
}
