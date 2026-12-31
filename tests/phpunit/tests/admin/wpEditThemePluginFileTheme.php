<?php

/**
 * Tests for editing theme files with wp_edit_theme_plugin_file().
 *
 * @group admin
 * @group themes
 *
 * @covers ::wp_edit_theme_plugin_file
 */
class Tests_Admin_wpEditThemePluginFileTheme extends WP_UnitTestCase {

	/**
	 * The slug of the test theme.
	 *
	 * @var string
	 */
	const SLUG = 'editor-test-theme';

	/**
	 * The edited content of the theme functions file.
	 *
	 * @var string
	 */
	const EDITED_PHP = "<?php\n// Edited.\n";

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * Loopback request URLs made by the current test.
	 *
	 * @var string[]
	 */
	private $loopback_requests = array();

	/**
	 * The stylesheet that was active before the test.
	 *
	 * @var string
	 */
	private $original_stylesheet;

	/**
	 * Sets up the user.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Revokes the super admin grant before the fixture user is deleted.
	 */
	public static function wpTearDownAfterClass() {
		if ( is_multisite() ) {
			revoke_super_admin( self::$admin_id );
		}
	}

	/**
	 * Creates and activates the test theme, and records loopback requests.
	 */
	public function set_up() {
		parent::set_up();

		if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
			$this->markTestSkipped( 'File editing is disabled via DISALLOW_FILE_EDIT.' );
		}

		if ( ! is_writable( get_theme_root() ) ) {
			$this->markTestSkipped( 'The theme root is not writable.' );
		}

		$this->remove_theme();

		$dir = get_theme_root() . '/' . self::SLUG;
		$this->assertTrue( mkdir( $dir ), 'The test theme directory should be created.' );
		$this->assertNotFalse( file_put_contents( $dir . '/style.css', "/*\nTheme Name: Editor Test Theme\n*/\n" ), 'style.css should be written.' );
		$this->assertNotFalse( file_put_contents( $dir . '/index.php', "<?php\n" ), 'index.php should be written.' );
		$this->assertNotFalse( file_put_contents( $dir . '/functions.php', "<?php\n" ), 'functions.php should be written.' );

		wp_clean_themes_cache();

		$this->original_stylesheet = get_stylesheet();
		switch_theme( self::SLUG );
		$this->assertSame( self::SLUG, get_stylesheet(), 'The test theme should be active.' );

		$this->loopback_requests = array();
		add_filter( 'pre_http_request', array( $this, 'record_loopback' ), 10, 3 );

		wp_set_current_user( self::$admin_id );
	}

	/**
	 * Restores the original theme and removes the test theme.
	 */
	public function tear_down() {
		switch_theme( $this->original_stylesheet );
		$this->remove_theme();

		parent::tear_down();
	}

	/**
	 * Tests that the editor loopback is sent to the network admin theme editor on multisite.
	 *
	 * The site admin theme editor redirects to the network admin without the query string,
	 * which drops the scrape key, so the loopback must not be sent there.
	 *
	 * @ticket 55515
	 * @group ms-required
	 */
	public function test_should_send_editor_loopback_to_network_admin_on_multisite() {
		$this->assertTrue( wp_edit_theme_plugin_file( $this->get_request() ), 'The file should be saved.' );
		$this->assertSame( self::EDITED_PHP, file_get_contents( get_theme_root() . '/' . self::SLUG . '/functions.php' ), 'The new content should be written.' );
		$this->assertCount( 2, $this->loopback_requests, 'The editor and the home page should be checked.' );

		$editor_url = strtok( $this->loopback_requests[0], '?' );

		$this->assertSame( network_admin_url( 'theme-editor.php' ), $editor_url, 'The editor loopback should target the network admin theme editor.' );
		$this->assertNotSame( admin_url( 'theme-editor.php' ), $editor_url, 'The editor loopback should not target the site admin theme editor, which redirects.' );
	}

	/**
	 * Tests that the editor loopback is sent to the site admin theme editor on single site.
	 *
	 * @ticket 55515
	 * @group ms-excluded
	 */
	public function test_should_send_editor_loopback_to_site_admin_on_single_site() {
		$this->assertTrue( wp_edit_theme_plugin_file( $this->get_request() ), 'The file should be saved.' );
		$this->assertCount( 2, $this->loopback_requests, 'The editor and the home page should be checked.' );
		$this->assertSame( admin_url( 'theme-editor.php' ), strtok( $this->loopback_requests[0], '?' ), 'The editor loopback should target the theme editor.' );
	}

	/**
	 * Records loopback requests and answers them with a passing scrape result.
	 *
	 * @param false|array $response A preemptive response.
	 * @param array       $args     The request arguments.
	 * @param string      $url      The request URL.
	 * @return false|array The response.
	 */
	public function record_loopback( $response, $args, $url ) {
		if ( ! str_contains( $url, 'wp_scrape_key' ) ) {
			return $response;
		}

		$this->loopback_requests[] = $url;

		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$key = $query['wp_scrape_key'];

		if ( 1 === count( $this->loopback_requests ) ) {
			$this->assertSame( self::SLUG, $query['theme'] ?? null, 'The editor loopback should specify the edited theme.' );
			$this->assertSame( 'functions.php', $query['file'] ?? null, 'The editor loopback should specify the edited file.' );
		}

		return array(
			'headers'  => array(),
			'body'     => "<html></html>\n###### wp_scraping_result_start:{$key} ######\ntrue\n###### wp_scraping_result_end:{$key} ######\n",
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Returns a valid request to edit the functions file of the test theme.
	 *
	 * @return array The request.
	 */
	private function get_request() {
		return array(
			'theme'      => self::SLUG,
			'file'       => 'functions.php',
			'newcontent' => self::EDITED_PHP,
			'nonce'      => wp_create_nonce( 'edit-theme_' . self::SLUG . '_functions.php' ),
		);
	}

	/**
	 * Removes the test theme and clears the themes cache.
	 */
	private function remove_theme() {
		$dir = get_theme_root() . '/' . self::SLUG;

		if ( is_dir( $dir ) ) {
			$this->rmdir( $dir );
			$this->delete_folders( $dir );
		}

		wp_clean_themes_cache();
	}
}
