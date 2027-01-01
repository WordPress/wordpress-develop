<?php

/**
 * Tests for listing and removing installed language packs.
 *
 * @group admin
 * @group l10n
 * @group i18n
 *
 * @ticket 67252
 */
class Tests_Admin_WpLanguagePacks extends WP_UnitTestCase {

	/**
	 * Hash as used in the file names of script translations.
	 */
	const HASH = '0123456789abcdef0123456789abcdef';

	/**
	 * Files created by a test, relative to the languages directory.
	 *
	 * @var string[]
	 */
	private $files = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	public function set_up() {
		parent::set_up();

		add_filter(
			'filesystem_method',
			static function () {
				return 'direct';
			}
		);
	}

	public function tear_down() {
		foreach ( $this->files as $file ) {
			if ( file_exists( WP_LANG_DIR . '/' . $file ) ) {
				unlink( WP_LANG_DIR . '/' . $file );
			}
		}
		$this->files = array();
		$this->flush_file_cache();

		unset( $GLOBALS['wp_filesystem'] );

		parent::tear_down();
	}

	private function flush_file_cache() {
		foreach ( array( '/', '/plugins/', '/themes/' ) as $path ) {
			wp_cache_delete( md5( WP_LANG_DIR . $path ), 'translation_files' );
		}
	}

	/**
	 * Creates a set of translation files.
	 *
	 * @param string $name      File name without extension, relative to the languages directory.
	 * @param string $generator Optional. Generator of the translation.
	 */
	private function create_translation( $name, $generator = 'GlotPress/4.0.3' ) {
		$this->create_file( "$name.po", "msgid \"\"\nmsgstr \"\"\n\"X-Generator: $generator\\n\"\n" );
		$this->create_file( "$name.mo" );
		$this->create_file( "$name.l10n.php", "<?php\nreturn array( 'x-generator' => '$generator', 'messages' => array() );\n" );
		$this->create_file( $name . '-' . self::HASH . '.json', '{}' );
	}

	private function create_file( $file, $contents = 'test' ) {
		$this->assertFileDoesNotExist( WP_LANG_DIR . '/' . $file );
		$this->files[] = $file;
		file_put_contents( WP_LANG_DIR . '/' . $file, $contents );
		$this->flush_file_cache();
	}

	private function create_full_language_pack( $locale ) {
		$this->create_translation( $locale );
		$this->create_translation( "admin-$locale" );
		$this->create_translation( "plugins/test-plugin-$locale" );
		$this->create_translation( "themes/test-theme-$locale" );
	}

	/**
	 * @covers ::wp_get_installed_language_packs
	 */
	public function test_lists_installed_language_packs() {
		$this->create_full_language_pack( 'qaa_QA' );

		$packs = wp_get_installed_language_packs();

		$this->assertArrayHasKey( 'qaa_QA', $packs );
		$this->assertSameSets( array( 'default', 'admin' ), $packs['qaa_QA']['core'] );
		$this->assertSame( array( 'test-plugin' ), $packs['qaa_QA']['plugins'] );
		$this->assertSame( array( 'test-theme' ), $packs['qaa_QA']['themes'] );
		$this->assertSameSets( $this->files, $packs['qaa_QA']['files'] );
		$this->assertSame( array(), $packs['qaa_QA']['custom'] );
		$this->assertGreaterThan( 0, $packs['qaa_QA']['size'] );
		$this->assertTrue( $packs['qaa_QA']['removable'] );
	}

	/**
	 * @covers ::wp_get_locales_in_use
	 */
	public function test_built_in_and_site_locales_are_in_use() {
		if ( is_multisite() ) {
			update_site_option( 'WPLANG', 'es_ES' );
		} else {
			update_option( 'WPLANG', 'es_ES' );
		}

		$in_use = wp_get_locales_in_use();

		$this->assertArrayHasKey( 'en_US', $in_use );
		$this->assertArrayHasKey( 'es_ES', $in_use );
		$this->assertArrayNotHasKey( 'de_DE', $in_use );
	}

	/**
	 * @covers ::wp_get_locales_in_use
	 */
	public function test_user_locales_are_in_use() {
		self::factory()->user->create( array( 'locale' => 'de_DE' ) );

		$this->assertSame( array( '1 user profile' ), wp_get_locales_in_use()['de_DE'] );
	}

	/**
	 * @group ms-required
	 *
	 * @covers ::wp_get_locales_in_use
	 */
	public function test_locales_of_other_sites_are_in_use() {
		$site_id = self::factory()->blog->create();
		update_blog_option( $site_id, 'WPLANG', 'de_DE' );

		$this->assertSame( array( '1 site' ), wp_get_locales_in_use()['de_DE'] );
	}

	/**
	 * @covers ::wp_get_locales_in_use
	 */
	public function test_plugins_can_add_but_not_remove_locales_in_use() {
		self::factory()->user->create( array( 'locale' => 'de_DE' ) );

		add_filter(
			'wp_locales_in_use',
			static function () {
				return array( 'ja_JP' => array( 'Multilingual plugin' ) );
			}
		);

		$in_use = wp_get_locales_in_use();

		$this->assertSame( array( 'Multilingual plugin' ), $in_use['ja_JP'] );
		$this->assertArrayHasKey( 'de_DE', $in_use );
		$this->assertArrayHasKey( 'en_US', $in_use );
	}

	/**
	 * @covers ::wp_delete_language_pack
	 */
	public function test_removes_only_files_of_the_language_pack() {
		$this->create_full_language_pack( 'qaa_QA' );
		$removed = $this->files;

		// Similar locale, custom translations, and unrelated files.
		$this->create_translation( 'qaa_QA_formal' );
		$this->create_translation( 'plugins/custom-plugin-qaa_QA', 'Poedit 3.4.2' );
		$this->create_translation( 'unrelated-qaa_QA' );
		$this->create_file( 'plugins/no-headers-qaa_QA.mo' );
		$this->create_file( 'plugins/test-plugin-qaa_QA-script-handle.json' );
		$this->create_file( 'qaa_QA.txt' );
		$preserved = array_diff( $this->files, $removed );

		$action = new MockAction();
		add_action( 'deleted_language_pack', array( $action, 'action' ), 10, 2 );

		$this->assertTrue( wp_delete_language_pack( 'qaa_QA' ) );

		foreach ( $removed as $file ) {
			$this->assertFileDoesNotExist( WP_LANG_DIR . '/' . $file );
		}
		foreach ( $preserved as $file ) {
			$this->assertFileExists( WP_LANG_DIR . '/' . $file );
		}

		$this->assertNotContains( 'qaa_QA', get_available_languages(), 'The file cache should have been cleared.' );
		$this->assertContains( 'qaa_QA_formal', get_available_languages() );
		$this->assertSame( array( array( 'qaa_QA', array() ) ), $action->get_args() );
	}

	/**
	 * @covers ::wp_delete_language_pack
	 */
	public function test_does_not_remove_language_in_use() {
		$this->create_full_language_pack( 'qaa_QA' );
		self::factory()->user->create( array( 'locale' => 'qaa_QA' ) );

		$result = wp_delete_language_pack( 'qaa_QA' );

		$this->assertWPError( $result );
		$this->assertSame( 'language_in_use', $result->get_error_code() );
		foreach ( $this->files as $file ) {
			$this->assertFileExists( WP_LANG_DIR . '/' . $file );
		}
	}

	/**
	 * @covers ::wp_delete_language_pack
	 */
	public function test_does_not_remove_language_with_custom_core_translation() {
		$this->create_translation( 'qaa_QA', 'Poedit 3.4.2' );
		$this->create_translation( 'plugins/test-plugin-qaa_QA' );

		$result = wp_delete_language_pack( 'qaa_QA' );

		$this->assertWPError( $result );
		$this->assertSame( 'language_custom', $result->get_error_code() );
		foreach ( $this->files as $file ) {
			$this->assertFileExists( WP_LANG_DIR . '/' . $file );
		}
	}

	/**
	 * @dataProvider data_not_installed
	 *
	 * @covers ::wp_delete_language_pack
	 *
	 * @param string $locale Locale.
	 */
	public function test_does_not_remove_language_which_is_not_installed( $locale ) {
		$result = wp_delete_language_pack( $locale );

		$this->assertWPError( $result );
		$this->assertSame( 'language_not_installed', $result->get_error_code() );
	}

	public function data_not_installed() {
		return array(
			'unknown locale' => array( 'qaa_QA' ),
			'empty string'   => array( '' ),
			'path traversal' => array( '../languages/de_DE' ),
		);
	}

	/**
	 * @covers ::wp_delete_language_pack
	 */
	public function test_discards_pending_translation_updates() {
		$this->create_full_language_pack( 'qaa_QA' );

		$update = array(
			'type'     => 'plugin',
			'slug'     => 'test-plugin',
			'language' => 'qaa_QA',
			'version'  => '1.0',
		);
		$other  = array_merge( $update, array( 'language' => 'de_DE' ) );

		set_site_transient( 'update_plugins', (object) array( 'translations' => array( $update ) ) );
		wp_set_deferred_translation_updates( array( $update, $other ) );

		$this->assertTrue( wp_delete_language_pack( 'qaa_QA' ) );
		$this->assertSame( array(), wp_get_translation_updates() );
		$this->assertSame( array( $other ), array_values( wp_get_deferred_translation_updates() ) );
	}

	/**
	 * @covers ::wp_delete_language_pack
	 */
	public function test_reports_files_which_could_not_be_removed() {
		$this->create_full_language_pack( 'qaa_QA' );

		// Use a filesystem which fails to delete a single file, and does not need credentials.
		add_filter( 'request_filesystem_credentials', '__return_true' );
		add_filter(
			'filesystem_method_file',
			static function () {
				return DIR_TESTROOT . '/includes/class-wp-filesystem-failing-delete.php';
			}
		);
		add_filter(
			'filesystem_method',
			static function () {
				return 'Failing_Delete';
			},
			20
		);

		$result = wp_delete_language_pack( 'qaa_QA' );

		$this->assertWPError( $result );
		$this->assertSame( 'could_not_remove_language', $result->get_error_code() );
		$this->assertSame( array( 'qaa_QA.mo' ), $result->get_error_data() );
		$this->assertFileExists( WP_LANG_DIR . '/qaa_QA.mo' );
		$this->assertFileDoesNotExist( WP_LANG_DIR . '/qaa_QA.po' );
	}
}
