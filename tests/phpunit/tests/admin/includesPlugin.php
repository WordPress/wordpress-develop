<?php
/**
 * @group plugins
 * @group admin
 */
class Tests_Admin_IncludesPlugin extends WP_UnitTestCase {

	/**
	 * Admin user ID.
	 *
	 * @var int $admin_id
	 */
	public static $admin_id;

	public function set_up() {
		parent::set_up();
		$this->reset_menu_globals();

		// go_to() in earlier tests unsets $pagenow, which get_admin_page_parent() reads.
		$GLOBALS['pagenow'] = 'index.php';
	}

	public function tear_down() {
		$this->reset_menu_globals();
		parent::tear_down();
	}

	/**
	 * Resets the global menu registries modified by the menu API tests.
	 */
	private function reset_menu_globals() {
		global $menu, $submenu, $admin_page_hooks, $_registered_pages, $_parent_pages,
			$_wp_menu_nopriv, $_wp_submenu_nopriv, $_wp_nopriv_pages;

		$menu               = array();
		$submenu            = array();
		$admin_page_hooks   = array();
		$_registered_pages  = array();
		$_parent_pages      = array();
		$_wp_menu_nopriv    = array();
		$_wp_submenu_nopriv = array();
		$_wp_nopriv_pages   = array();

		unset( $GLOBALS['plugin_page'] );
	}

	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
		self::_back_up_mu_plugins();
	}

	public static function wpTearDownAfterClass() {
		self::_restore_mu_plugins();
	}

	/**
	 * Appends X-WP-Test-Extra for get_plugins() extra-header tests.
	 *
	 * @param string[] $headers Extra header names.
	 * @return string[] Extra header names.
	 */
	public function filter_x_wp_test_extra_header( $headers ) {
		$headers[] = 'X-WP-Test-Extra';
		return $headers;
	}

	public function test_get_plugin_data() {
		$data = get_plugin_data( DIR_TESTDATA . '/plugins/hello.php' );

		$default_headers = array(
			'Name'        => 'Hello Dolly',
			'Title'       => '<a href="http://wordpress.org/#">Hello Dolly</a>',
			'PluginURI'   => 'http://wordpress.org/#',
			'Description' => 'This is not just a plugin, it symbolizes the hope and enthusiasm of an entire generation summed up in two words sung most famously by Louis Armstrong: Hello, Dolly. When activated you will randomly see a lyric from Hello, Dolly in the upper right of your admin screen on every page. <cite>By <a href="http://ma.tt/">Matt Mullenweg</a>.</cite>',
			'Author'      => '<a href="http://ma.tt/">Matt Mullenweg</a>',
			'AuthorURI'   => 'http://ma.tt/',
			'Version'     => '1.7.2',
			'TextDomain'  => 'hello-dolly',
			'DomainPath'  => '',
		);

		$this->assertIsArray( $data );

		foreach ( $default_headers as $name => $value ) {
			$this->assertArrayHasKey( $name, $data );
			$this->assertSame( $value, $data[ $name ] );
		}
	}

	/**
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_adds_extra_headers_to_existing_cache() {
		wp_clean_plugins_cache( false );

		$before = get_plugins();
		$this->assertNotEmpty( $before, 'Plugin list was empty before the extra header was registered.' );
		$this->assertArrayNotHasKey(
			'X-WP-Test-Extra',
			reset( $before ),
			'Extra header was present before the filter was added.'
		);

		add_filter( 'extra_plugin_headers', array( $this, 'filter_x_wp_test_extra_header' ) );

		$after = get_plugins();
		$this->assertArrayHasKey(
			'X-WP-Test-Extra',
			reset( $after ),
			'Extra header was missing after the filter was added.'
		);
	}

	/**
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_keeps_cached_fields_when_adding_extra_headers() {
		wp_clean_plugins_cache( false );
		get_plugins();

		$cache = wp_cache_get( 'plugins', 'plugins' );
		$file  = key( $cache[''] );

		$cache[''][ $file ]['Version'] = 'cached-version';

		wp_cache_set( 'plugins', $cache, 'plugins' );

		add_filter( 'extra_plugin_headers', array( $this, 'filter_x_wp_test_extra_header' ) );

		$after = get_plugins();
		$this->assertSame(
			'cached-version',
			$after[ $file ]['Version'],
			'Cached Version was replaced when the extra header was merged.'
		);
		$this->assertArrayHasKey(
			'X-WP-Test-Extra',
			$after[ $file ],
			'Extra header was missing from the cached row.'
		);
	}

	/**
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_rereads_extra_header_values_after_cache_was_warm() {
		$plugin = $this->_create_plugin( "<?php\n/*\nPlugin Name: Extra Header Cache Test\nX-WP-Test-Extra: from-file\n*/" );

		try {
			wp_clean_plugins_cache( false );

			$before = get_plugins();
			$this->assertArrayHasKey( $plugin[0], $before, 'Test plugin was missing from the first scan.' );
			$this->assertArrayNotHasKey(
				'X-WP-Test-Extra',
				$before[ $plugin[0] ],
				'Extra header was present before the filter was added.'
			);

			add_filter( 'extra_plugin_headers', array( $this, 'filter_x_wp_test_extra_header' ) );

			$after = get_plugins();
			$this->assertSame(
				'from-file',
				$after[ $plugin[0] ]['X-WP-Test-Extra'],
				'Extra header value was not read from the plugin file.'
			);
		} finally {
			unlink( $plugin[1] );
		}
	}

	/**
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_folder_argument_does_not_scan_other_plugins() {
		wp_clean_plugins_cache( false );
		get_plugins( '/custom-internationalized-plugin' );

		$cache = wp_cache_get( 'plugins', 'plugins' );
		$this->assertArrayNotHasKey( '', $cache, 'A folder scan filled the full plugin list.' );
		$this->assertArrayHasKey(
			'/custom-internationalized-plugin',
			$cache,
			'Folder scan was not cached under its folder key.'
		);
		$this->assertArrayHasKey(
			'custom-internationalized-plugin.php',
			$cache['/custom-internationalized-plugin'],
			'Folder scan omitted its own plugin file.'
		);
		$this->assertArrayNotHasKey(
			'hello.php',
			$cache['/custom-internationalized-plugin'],
			'Folder scan included a plugin from outside that folder.'
		);
	}

	/**
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_fills_remaining_plugins_after_a_folder_call() {
		wp_clean_plugins_cache( false );
		get_plugins( '/custom-internationalized-plugin' );
		get_plugins();

		$cache = wp_cache_get( 'plugins', 'plugins' );
		$this->assertArrayHasKey( 'hello.php', $cache[''], 'Full scan omitted hello.php after a folder scan.' );
		$this->assertArrayHasKey(
			'custom-internationalized-plugin/custom-internationalized-plugin.php',
			$cache[''],
			'Full scan omitted the plugin already cached by folder.'
		);
	}

	/**
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_folder_cache_adds_extra_headers() {
		wp_clean_plugins_cache( false );

		$before = get_plugins( '/custom-internationalized-plugin' );
		$this->assertArrayHasKey(
			'custom-internationalized-plugin.php',
			$before,
			'Folder scan omitted its own plugin file.'
		);
		$this->assertArrayNotHasKey(
			'X-WP-Test-Extra',
			$before['custom-internationalized-plugin.php'],
			'Extra header was present before the filter was added.'
		);

		add_filter( 'extra_plugin_headers', array( $this, 'filter_x_wp_test_extra_header' ) );

		$after = get_plugins( '/custom-internationalized-plugin' );
		$this->assertArrayHasKey(
			'X-WP-Test-Extra',
			$after['custom-internationalized-plugin.php'],
			'Extra header was missing from the cached folder list.'
		);
	}

	/**
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_caches_a_missing_folder() {
		wp_clean_plugins_cache( false );

		$missing = get_plugins( '/this-plugin-folder-does-not-exist' );
		$this->assertSame( array(), $missing, 'A missing folder did not return an empty list.' );

		$cache = wp_cache_get( 'plugins', 'plugins' );
		$this->assertArrayHasKey(
			'/this-plugin-folder-does-not-exist',
			$cache,
			'A missing folder was not cached.'
		);
		$this->assertSame(
			array(),
			$cache['/this-plugin-folder-does-not-exist'],
			'A missing folder was cached as a non-empty list.'
		);
	}

	/**
	 * A later folder read still merges after another cache key already absorbed the new headers.
	 *
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_merges_extra_headers_into_each_cached_folder() {
		wp_clean_plugins_cache( false );
		get_plugins();
		get_plugins( '/custom-internationalized-plugin' );

		add_filter( 'extra_plugin_headers', array( $this, 'filter_x_wp_test_extra_header' ) );

		$all = get_plugins();
		$this->assertArrayHasKey(
			'X-WP-Test-Extra',
			$all['custom-internationalized-plugin/custom-internationalized-plugin.php'],
			'Extra header was missing from the full list.'
		);

		$folder = get_plugins( '/custom-internationalized-plugin' );
		$this->assertArrayHasKey(
			'X-WP-Test-Extra',
			$folder['custom-internationalized-plugin.php'],
			'Extra header was missing from the folder list after the full list was merged.'
		);
	}

	/**
	 * A full scan does not list foo/sub/*.php. A folder scan does, including
	 * when the full list is already warm. Seeding the full list from a folder
	 * cache must not add those deeper files.
	 *
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_does_not_mix_folder_and_full_scan_depth() {
		$dir       = WP_PLUGIN_DIR . '/wp-test-nested-plugin';
		$root_file = $dir . '/wp-test-nested-plugin.php';
		$sub_file  = $dir . '/sub/nested.php';

		mkdir( $dir );
		mkdir( $dir . '/sub' );
		file_put_contents( $root_file, "<?php\n/*\nPlugin Name: Nested Root\n*/" );
		file_put_contents( $sub_file, "<?php\n/*\nPlugin Name: Nested Deep\n*/" );

		try {
			wp_clean_plugins_cache( false );

			$all_first = get_plugins();
			$this->assertArrayNotHasKey(
				'wp-test-nested-plugin/sub/nested.php',
				$all_first,
				'Full scan listed a nested plugin file.'
			);

			$folder = get_plugins( '/wp-test-nested-plugin' );
			$this->assertArrayHasKey(
				'wp-test-nested-plugin.php',
				$folder,
				'Folder scan omitted its own plugin file.'
			);
			$this->assertArrayHasKey(
				'sub/nested.php',
				$folder,
				'Folder scan omitted the nested file while the full list was warm.'
			);

			wp_clean_plugins_cache( false );

			$folder_first = get_plugins( '/wp-test-nested-plugin' );
			$this->assertArrayHasKey(
				'sub/nested.php',
				$folder_first,
				'Folder-first scan omitted the nested file.'
			);

			$all_second = get_plugins();
			$this->assertArrayHasKey(
				'wp-test-nested-plugin/wp-test-nested-plugin.php',
				$all_second,
				'Full scan omitted the plugin root file after a folder scan.'
			);
			$this->assertArrayNotHasKey(
				'wp-test-nested-plugin/sub/nested.php',
				$all_second,
				'Full scan listed a nested file seeded from the folder cache.'
			);
		} finally {
			unlink( $sub_file );
			unlink( $root_file );
			rmdir( $dir . '/sub' );
			rmdir( $dir );
		}
	}

	/**
	 * Rows seeded from a folder cache still gain extra headers when a freshly scanned row sorts first.
	 *
	 * @ticket 66057
	 * @covers ::get_plugins
	 */
	public function test_get_plugins_merges_extra_headers_into_seeded_rows() {
		$early = $this->_create_plugin( "<?php\n/*\nPlugin Name: 000 Extra Sort First\n*/", 'extra-sort-first.php' );

		try {
			wp_clean_plugins_cache( false );
			get_plugins( '/custom-internationalized-plugin' );

			add_filter( 'extra_plugin_headers', array( $this, 'filter_x_wp_test_extra_header' ) );

			$all = get_plugins();
			$this->assertSame(
				'extra-sort-first.php',
				array_key_first( $all ),
				'Freshly scanned plugin did not sort first.'
			);
			$this->assertArrayHasKey(
				'X-WP-Test-Extra',
				$all['extra-sort-first.php'],
				'Extra header was missing from the freshly scanned row.'
			);
			$this->assertArrayHasKey(
				'X-WP-Test-Extra',
				$all['custom-internationalized-plugin/custom-internationalized-plugin.php'],
				'Extra header was missing from the row seeded from the folder cache.'
			);
		} finally {
			unlink( $early[1] );
		}
	}

	public function test_menu_page_url() {
		$current_user = get_current_user_id();
		wp_set_current_user( self::$admin_id );
		update_option( 'siteurl', 'http://example.com' );

		// Add some pages.
		add_options_page( 'Test Settings', 'Test Settings', 'manage_options', 'testsettings', 'mt_settings_page' );
		add_management_page( 'Test Tools', 'Test Tools', 'manage_options', 'testtools', 'mt_tools_page' );
		add_menu_page( 'Test Toplevel', 'Test Toplevel', 'manage_options', 'mt-top-level-handle', 'mt_toplevel_page' );
		add_submenu_page( 'mt-top-level-handle', 'Test Sublevel', 'Test Sublevel', 'manage_options', 'sub-page', 'mt_sublevel_page' );
		add_submenu_page( 'mt-top-level-handle', 'Test Sublevel 2', 'Test Sublevel 2', 'manage_options', 'sub-page2', 'mt_sublevel_page2' );
		add_theme_page( 'With Spaces', 'With Spaces', 'manage_options', 'With Spaces', 'mt_tools_page' );
		add_pages_page( 'Appending Query Arg', 'Test Pages', 'edit_pages', 'testpages', 'mt_pages_page' );

		$expected['testsettings']        = 'http://example.com/wp-admin/options-general.php?page=testsettings';
		$expected['testtools']           = 'http://example.com/wp-admin/tools.php?page=testtools';
		$expected['mt-top-level-handle'] = 'http://example.com/wp-admin/admin.php?page=mt-top-level-handle';
		$expected['sub-page']            = 'http://example.com/wp-admin/admin.php?page=sub-page';
		$expected['sub-page2']           = 'http://example.com/wp-admin/admin.php?page=sub-page2';
		$expected['not_registered']      = '';
		$expected['With Spaces']         = 'http://example.com/wp-admin/themes.php?page=With%20Spaces';
		$expected['testpages']           = 'http://example.com/wp-admin/edit.php?post_type=page&#038;page=testpages';

		foreach ( $expected as $name => $value ) {
			$this->assertSame( $value, menu_page_url( $name, false ) );
		}

		wp_set_current_user( $current_user );
	}

	/**
	 * @ticket 14060
	 *
	 * @covers ::wp_admin_page_exists
	 */
	public function test_wp_admin_page_exists_returns_true_when_no_plugin_page_is_set() {
		unset( $GLOBALS['plugin_page'] );

		$this->assertTrue( wp_admin_page_exists() );
	}

	/**
	 * @ticket 14060
	 *
	 * @covers ::wp_admin_page_exists
	 */
	public function test_wp_admin_page_exists_returns_true_for_a_registered_page() {
		global $pagenow, $plugin_page;

		wp_set_current_user( self::$admin_id );

		add_options_page( 'Test Settings', 'Test Settings', 'manage_options', 'testsettings', 'mt_settings_page' );

		$original_pagenow = $pagenow;
		$pagenow          = 'options-general.php';
		$plugin_page      = 'testsettings';

		$exists = wp_admin_page_exists();

		$pagenow = $original_pagenow;

		$this->assertTrue( $exists );
	}

	/**
	 * @ticket 14060
	 *
	 * @covers ::wp_admin_page_exists
	 */
	public function test_wp_admin_page_exists_returns_false_for_an_unregistered_page() {
		global $plugin_page, $_registered_pages;

		$plugin_page       = 'does-not-exist';
		$_registered_pages = array();

		$this->assertFalse( wp_admin_page_exists() );
	}

	/**
	 * Pages the current user cannot access are not added to $_registered_pages,
	 * but they do exist and must not be reported as missing.
	 *
	 * @ticket 14060
	 *
	 * @covers ::wp_admin_page_exists
	 */
	public function test_wp_admin_page_exists_returns_true_for_a_registered_page_the_user_cannot_access() {
		global $plugin_page;

		wp_set_current_user( self::$admin_id );

		add_menu_page( 'Test Toplevel', 'Test Toplevel', 'manage_options', 'mt-top-level-handle', 'mt_toplevel_page' );

		// Register a submenu page requiring a capability no user has.
		wp_set_current_user( 0 );
		add_submenu_page( 'mt-top-level-handle', 'No Priv', 'No Priv', 'do_not_allow', 'mt-no-priv', 'mt_no_priv_page' );

		$plugin_page = 'mt-no-priv';

		$this->assertTrue( wp_admin_page_exists() );
	}

	/**
	 * The no-privilege menu registries are reset in menu.php after the
	 * `_admin_menu` hook fires, so pages registered before that must still
	 * be considered to exist.
	 *
	 * @ticket 14060
	 *
	 * @covers ::wp_admin_page_exists
	 */
	public function test_wp_admin_page_exists_returns_true_for_an_inaccessible_page_after_nopriv_registries_are_reset() {
		global $plugin_page, $_wp_menu_nopriv, $_wp_submenu_nopriv;

		wp_set_current_user( 0 );

		add_submenu_page( 'options-general.php', 'No Priv', 'No Priv', 'do_not_allow', 'mt-no-priv', 'mt_no_priv_page' );

		// Simulate menu.php resetting the registries.
		$_wp_menu_nopriv    = array();
		$_wp_submenu_nopriv = array();

		$plugin_page = 'mt-no-priv';

		$this->assertTrue( wp_admin_page_exists() );
	}

	/**
	 * A page listed only in $_wp_submenu_nopriv, for example by code that fills
	 * that registry directly, must still be considered to exist.
	 *
	 * @ticket 14060
	 *
	 * @covers ::wp_admin_page_exists
	 */
	public function test_wp_admin_page_exists_checks_the_submenu_nopriv_registry() {
		global $plugin_page, $_registered_pages, $_wp_menu_nopriv, $_wp_submenu_nopriv, $_wp_nopriv_pages;

		$_registered_pages  = array();
		$_wp_menu_nopriv    = array();
		$_wp_nopriv_pages   = array();
		$_wp_submenu_nopriv = array(
			'options-general.php' => array( 'mt-only-in-submenu-nopriv' => true ),
		);

		$plugin_page = 'mt-only-in-submenu-nopriv';
		$this->assertTrue( wp_admin_page_exists(), 'A page in $_wp_submenu_nopriv should exist.' );

		$plugin_page = 'mt-not-registered-anywhere';
		$this->assertFalse( wp_admin_page_exists(), 'A page in no registry should not exist.' );
	}

	/**
	 * Tests the position parameter.
	 *
	 * @ticket 39776
	 *
	 * @covers ::add_submenu_page
	 *
	 * @param int $position          The position passed for the new item.
	 * @param int $expected_position Where the new item is expected to appear.
	 *
	 * @dataProvider data_submenu_position
	 */
	public function test_submenu_position( $position, $expected_position ) {
		global $submenu;
		global $menu;
		$current_user = get_current_user_id();
		$admin_user   = self::$admin_id;
		wp_set_current_user( $admin_user );
		set_current_screen( 'dashboard' );

		// Setup a menu with some items.
		$parent = add_menu_page( 'Test Toplevel', 'Test Toplevel', 'manage_options', 'mt-top-level-handle', 'mt_toplevel_page' );
		foreach ( self::submenus_to_add() as $menu_to_add ) {
			add_submenu_page( $parent, $menu_to_add[0], $menu_to_add[1], $menu_to_add[2], $menu_to_add[3], $menu_to_add[4] );
		}

		// Insert the new page.
		add_submenu_page( $parent, 'New Page', 'New Page', 'manage_options', 'custom-position', 'custom_pos', $position );
		wp_set_current_user( $current_user );

		// Clean up the temporary user.
		self::delete_user( $admin_user );

		// Verify the menu was inserted at the expected position.
		$this->assertSame( 'custom-position', $submenu[ $parent ][ $expected_position ][2] );
	}

	/**
	 * Tests the position parameter for menu helper functions.
	 *
	 * @ticket 39776
	 * @group ms-excluded
	 *
	 * @covers ::add_management_page
	 * @covers ::add_options_page
	 * @covers ::add_theme_page
	 * @covers ::add_plugins_page
	 * @covers ::add_users_page
	 * @covers ::add_dashboard_page
	 * @covers ::add_posts_page
	 * @covers ::add_media_page
	 * @covers ::add_links_page
	 * @covers ::add_pages_page
	 * @covers ::add_comments_page
	 *
	 * @param int $position          The position passed for the new item.
	 * @param int $expected_position Where the new item is expected to appear.
	 *
	 * @dataProvider data_submenu_position
	 */
	public function test_submenu_helpers_position( $position, $expected_position ) {
		global $submenu;
		global $menu;

		// Reset menus.
		$submenu = array();
		$menu    = array();

		$current_user = get_current_user_id();
		$admin_user   = self::$admin_id;
		wp_set_current_user( $admin_user );
		set_current_screen( 'dashboard' );

		// Test the helper functions that use `add_submenu_page`. Each helper adds to a specific menu root.
		$helper_functions = array(
			array(
				'callback'  => 'add_management_page',
				'menu_root' => 'tools.php',
			),
			array(
				'callback'  => 'add_options_page',
				'menu_root' => 'options-general.php',
			),
			array(
				'callback'  => 'add_theme_page',
				'menu_root' => 'themes.php',
			),
			array(
				'callback'  => 'add_plugins_page',
				'menu_root' => 'plugins.php',
			),
			array(
				'callback'  => 'add_users_page',
				'menu_root' => 'users.php',
			),
			array(
				'callback'  => 'add_dashboard_page',
				'menu_root' => 'index.php',
			),
			array(
				'callback'  => 'add_posts_page',
				'menu_root' => 'edit.php',
			),
			array(
				'callback'  => 'add_media_page',
				'menu_root' => 'upload.php',
			),
			array(
				'callback'  => 'add_links_page',
				'menu_root' => 'link-manager.php',
			),
			array(
				'callback'  => 'add_pages_page',
				'menu_root' => 'edit.php?post_type=page',
			),
			array(
				'callback'  => 'add_comments_page',
				'menu_root' => 'edit-comments.php',
			),
		);

		$actual_positions = array();

		foreach ( $helper_functions as $helper_function ) {

			// Build up demo pages on the menu root.
			foreach ( self::submenus_to_add() as $menu_to_add ) {
				add_menu_page( $menu_to_add[0], $menu_to_add[1], $menu_to_add[2], $helper_function['menu_root'], $helper_function['menu_root'] );
			}

			$test = 'test_' . $helper_function['callback'];

			// Call the helper function, passing the desired position.
			call_user_func_array( $helper_function['callback'], array( $test, $test, 'manage_options', 'custom-position', '', $position ) );

			$actual_positions[ $test ] = $submenu[ $helper_function['menu_root'] ][ $expected_position ][2];
		}

		// Clean up the temporary user.
		self::delete_user( $admin_user );

		foreach ( $actual_positions as $test => $actual_position ) {
			// Verify the menu was inserted at the expected position.
			$this->assertSame( 'custom-position', $actual_position, 'Menu not inserted at the expected position with ' . $test );
		}
	}

	/**
	 * Helper to store the menus that are to be added, so getting the length is programmatically done.
	 *
	 * @since 5.3.0
	 *
	 * @return array {
	 *     @type array {
	 *         @type string Page title.
	 *         @type string Menu_title.
	 *         @type string Capability.
	 *         @type string Menu slug.
	 *         @type string Function.
	 *     }
	 * }
	 */
	private static function submenus_to_add() {
		return array(
			array( 'Submenu Position', 'Submenu Position', 'manage_options', 'sub-page', '' ),
			array( 'Submenu Position 2', 'Submenu Position 2', 'manage_options', 'sub-page2', '' ),
			array( 'Submenu Position 3', 'Submenu Position 3', 'manage_options', 'sub-page3', '' ),
			array( 'Submenu Position 4', 'Submenu Position 4', 'manage_options', 'sub-page4', '' ),
			array( 'Submenu Position 5', 'Submenu Position 5', 'manage_options', 'sub-page5', '' ),
		);
	}

	/**
	 * Data provider for test_submenu_helpers_position().
	 *
	 * @since 5.3.0
	 *
	 * @return array {
	 *     @type array {
	 *         @type int|null Passed position.
	 *         @type int      Expected position.
	 *     }
	 * }
	 */
	public static function data_submenu_position() {
		$menu_count = count( self::submenus_to_add() );
		return array(
			array( null, $menu_count ),        // Insert at the end of the menu if null is passed. Default behavior.
			array( 0, 0 ),                     // Insert at the beginning of the menu if 0 is passed.
			array( -1, 0 ),                    // Negative numbers are treated the same as passing 0.
			array( -7, 0 ),                    // Negative numbers are treated the same as passing 0.
			array( '-7', 0 ),                  // Negative numbers are treated the same as passing 0.
			array( 1, 1 ),                     // Insert as the second item.
			array( '1', 1 ),                   // Insert as the second item.
			array( 1.5, 1 ),                   // Insert as the second item.
			array( '1.5', 1 ),                 // Insert as the second item.
			array( 3, 3 ),                     // Insert as the 4th item.
			array( '3', 3 ),                   // Insert as the 4th item.
			array( '3e0', 3 ),                 // Insert as the 4th item.
			array( 3.5, 3 ),                   // Insert as the 4th item.
			array( '3.5', 3 ),                 // Insert as the 4th item.
			array( $menu_count, $menu_count ), // Numbers equal to the number of items are added at the end.
			array( 123456, $menu_count ),      // Numbers higher than the number of items are added at the end.
		);
	}

	/**
	 * Test that when a submenu has the same slug as a parent item, that it's just appended and ignores the position.
	 *
	 * @ticket 48599
	 */
	public function test_position_when_parent_slug_child_slug_are_the_same() {
		global $submenu, $menu;

		// Reset menus.
		$submenu      = array();
		$menu         = array();
		$current_user = get_current_user_id();
		$admin_user   = self::$admin_id;
		wp_set_current_user( $admin_user );
		set_current_screen( 'dashboard' );

		// Setup a menu with some items.
		add_menu_page( 'Main Menu', 'Main Menu', 'manage_options', 'main_slug', 'main_page_callback' );
		add_submenu_page( 'main_slug', 'SubMenu 1', 'SubMenu 1', 'manage_options', 'main_slug', 'submenu_callback_1', 1 );
		add_submenu_page( 'main_slug', 'SubMenu 2', 'SubMenu 2', 'manage_options', 'submenu_page2', 'submenu_callback_2', 2 );
		add_submenu_page( 'main_slug', 'SubMenu 3', 'SubMenu 3', 'manage_options', 'submenu_page3', 'submenu_callback_3', 3 );

		// Clean up the temporary user.
		wp_set_current_user( $current_user );
		self::delete_user( $admin_user );

		// Verify the menu was inserted at the expected position.
		$this->assertSame( 'main_slug', $submenu['main_slug'][0][2] );
		$this->assertSame( 'submenu_page2', $submenu['main_slug'][1][2] );
		$this->assertSame( 'submenu_page3', $submenu['main_slug'][2][2] );
	}

	/**
	 * Passing a string as position will fail in submenu.
	 *
	 * @ticket 48599
	 */
	public function test_passing_string_as_position_fires_doing_it_wrong_submenu() {
		$this->setExpectedIncorrectUsage( 'add_submenu_page' );
		global $submenu, $menu;

		// Reset menus.
		$submenu      = array();
		$menu         = array();
		$current_user = get_current_user_id();
		$admin_user   = self::$admin_id;
		wp_set_current_user( $admin_user );
		set_current_screen( 'dashboard' );

		// Setup a menu with some items.
		add_menu_page( 'Main Menu', 'Main Menu', 'manage_options', 'main_slug', 'main_page_callback' );
		add_submenu_page( 'main_slug', 'SubMenu 1', 'SubMenu 1', 'manage_options', 'submenu_page_1', 'submenu_callback_1', 'First' );

		// Clean up the temporary user.
		wp_set_current_user( $current_user );
		self::delete_user( $admin_user );

		// Verify the menu was inserted at the expected position.
		$this->assertSame( 'submenu_page_1', $submenu['main_slug'][1][2] );
	}

	/**
	 * Passing a string as position will fail in menu.
	 *
	 * @ticket 54798
	 */
	public function test_passing_float_as_position_does_not_override_int() {
		global $submenu, $menu;

		// Reset menus.
		$submenu      = array();
		$menu         = array();
		$current_user = get_current_user_id();
		$admin_user   = self::$admin_id;
		wp_set_current_user( $admin_user );
		set_current_screen( 'dashboard' );

		// Setup a menu with some items.
		add_menu_page( 'Main Menu 1', 'Main Menu 1', 'manage_options', 'main_slug_1', 'main_page_callback_1', 'icon_url_1', 1 );
		add_menu_page( 'Main Menu 2', 'Main Menu 2', 'manage_options', 'main_slug_2', 'main_page_callback_2', 'icon_url_2', 2 );
		add_menu_page( 'Main Menu 1.5', 'Main Menu 1.5', 'manage_options', 'main_slug_15', 'main_page_callback_15', 'icon_url_15', 1.5 );

		// Clean up the temporary user.
		wp_set_current_user( $current_user );
		self::delete_user( $admin_user );

		// Verify the menus were inserted.
		$this->assertSame( 'main_slug_1', $menu[1][2] );
		$this->assertSame( 'main_slug_2', $menu[2][2] );
		// Verify the menu was inserted correctly on passing float as position.
		$this->assertSame( 'main_slug_15', $menu['1.5'][2] );
	}

	public function test_is_plugin_active_true() {
		activate_plugin( 'hello.php' );
		$test = is_plugin_active( 'hello.php' );
		$this->assertTrue( $test );

		deactivate_plugins( 'hello.php' );
	}

	public function test_is_plugin_active_false() {
		deactivate_plugins( 'hello.php' );
		$test = is_plugin_active( 'hello.php' );
		$this->assertFalse( $test );
	}

	public function test_is_plugin_inactive_true() {
		deactivate_plugins( 'hello.php' );
		$test = is_plugin_inactive( 'hello.php' );
		$this->assertTrue( $test );
	}

	public function test_is_plugin_inactive_false() {
		activate_plugin( 'hello.php' );
		$test = is_plugin_inactive( 'hello.php' );
		$this->assertFalse( $test );

		deactivate_plugins( 'hello.php' );
	}

	/**
	 * @covers ::get_plugin_files
	 */
	public function test_get_plugin_files_single() {
		$name = 'hello.php';
		$this->assertSame( array( $name ), get_plugin_files( $name ) );
	}

	/**
	 * @covers ::get_plugin_files
	 */
	public function test_get_plugin_files_folder() {
		$plugin_dir = WP_PLUGIN_DIR . '/list_files_test_plugin';
		@mkdir( $plugin_dir );
		$plugin = $this->_create_plugin( '', 'list_files_test_plugin.php', $plugin_dir );

		$sub_dir = trailingslashit( dirname( $plugin[1] ) ) . 'subdir';
		mkdir( $sub_dir );
		file_put_contents( $sub_dir . '/subfile.php', '<?php // Silence.' );

		$plugin_files = get_plugin_files( plugin_basename( $plugin[1] ) );
		$expected     = array(
			'list_files_test_plugin/list_files_test_plugin.php',
			'list_files_test_plugin/subdir/subfile.php',
		);

		unlink( $sub_dir . '/subfile.php' );
		unlink( $plugin[1] );
		rmdir( $sub_dir );
		rmdir( $plugin_dir );

		$this->assertSame( $expected, $plugin_files );
	}

	/**
	 * @covers ::get_mu_plugins
	 */
	public function test_get_mu_plugins_when_mu_plugins_exists_but_is_empty() {
		mkdir( WPMU_PLUGIN_DIR );

		$mu_plugins = get_mu_plugins();

		rmdir( WPMU_PLUGIN_DIR );

		$this->assertSame( array(), $mu_plugins );
	}

	/**
	 * @covers ::get_mu_plugins
	 */
	public function test_get_mu_plugins_when_mu_plugins_directory_does_not_exist() {
		$this->assertFileDoesNotExist( WPMU_PLUGIN_DIR );
		$this->assertSame( array(), get_mu_plugins() );
	}

	/**
	 * @covers ::get_mu_plugins
	 */
	public function test_get_mu_plugins_should_ignore_index_php_containing_silence_is_golden() {
		mkdir( WPMU_PLUGIN_DIR );

		$this->_create_plugin( '<?php\n//Silence is golden.', 'index.php', WPMU_PLUGIN_DIR );

		$mu_plugins = get_mu_plugins();

		unlink( WPMU_PLUGIN_DIR . '/index.php' );
		rmdir( WPMU_PLUGIN_DIR );

		$this->assertSame( array(), $mu_plugins );
	}

	/**
	 * @covers ::get_mu_plugins
	 */
	public function test_get_mu_plugins_should_not_ignore_index_php_containing_something_other_than_silence_is_golden() {
		mkdir( WPMU_PLUGIN_DIR );

		$this->_create_plugin( '<?php\n//Silence is not golden.', 'index.php', WPMU_PLUGIN_DIR );
		$found = get_mu_plugins();

		// Clean up.
		unlink( WPMU_PLUGIN_DIR . '/index.php' );
		rmdir( WPMU_PLUGIN_DIR );

		$this->assertSame( array( 'index.php' ), array_keys( $found ) );
	}

	/**
	 * @covers ::get_mu_plugins
	 */
	public function test_get_mu_plugins_should_ignore_files_without_php_extensions() {
		mkdir( WPMU_PLUGIN_DIR );

		$this->_create_plugin( '<?php\n//Test', 'foo.php', WPMU_PLUGIN_DIR );
		$this->_create_plugin( '<?php\n//Test 2', 'bar.txt', WPMU_PLUGIN_DIR );
		$found = get_mu_plugins();

		// Clean up.
		unlink( WPMU_PLUGIN_DIR . '/foo.php' );
		unlink( WPMU_PLUGIN_DIR . '/bar.txt' );
		rmdir( WPMU_PLUGIN_DIR );

		$this->assertSame( array( 'foo.php' ), array_keys( $found ) );
	}

	/**
	 * @covers ::_sort_uname_callback
	 */
	public function test__sort_uname_callback() {
		$this->assertLessThan( 0, _sort_uname_callback( array( 'Name' => 'a' ), array( 'Name' => 'b' ) ) );
		$this->assertGreaterThan( 0, _sort_uname_callback( array( 'Name' => 'c' ), array( 'Name' => 'b' ) ) );
		$this->assertSame( 0, _sort_uname_callback( array( 'Name' => 'a' ), array( 'Name' => 'a' ) ) );
	}

	/**
	 * @covers ::get_dropins
	 */
	public function test_get_dropins_empty() {
		$this->_back_up_drop_ins();

		$this->assertSame( array(), get_dropins() );

		// Clean up.
		$this->_restore_drop_ins();
	}

	/**
	 * @covers ::get_dropins
	 */
	public function test_get_dropins_not_empty() {
		$this->_back_up_drop_ins();

		$p1 = $this->_create_plugin( "<?php\n//Test", 'advanced-cache.php', WP_CONTENT_DIR );
		$p2 = $this->_create_plugin( "<?php\n//Test", 'not-a-dropin.php', WP_CONTENT_DIR );

		$dropins = get_dropins();

		unlink( $p1[1] );
		unlink( $p2[1] );

		$this->assertSame( array( 'advanced-cache.php' ), array_keys( $dropins ) );

		// Clean up.
		$this->_restore_drop_ins();
	}

	/**
	 * @covers ::is_network_only_plugin
	 */
	public function test_is_network_only_plugin_hello() {
		$this->assertFalse( is_network_only_plugin( 'hello.php' ) );
	}

	/**
	 * @covers ::is_network_only_plugin
	 */
	public function test_is_network_only_plugin() {
		$p = $this->_create_plugin( "<?php\n/*\nPlugin Name: test\nNetwork: true" );

		$network_only = is_network_only_plugin( $p[0] );

		unlink( $p[1] );

		$this->assertTrue( $network_only );
	}

	/**
	 * @covers ::activate_plugins
	 */
	public function test_activate_plugins_single_no_array() {
		$name = 'hello.php';
		activate_plugins( $name );
		$this->assertTrue( is_plugin_active( $name ) );
		deactivate_plugins( $name );
	}

	/**
	 * @covers ::activate_plugins
	 */
	public function test_activate_plugins_single_array() {
		$name = 'hello.php';
		activate_plugins( array( $name ) );
		$this->assertTrue( is_plugin_active( $name ) );
		deactivate_plugins( $name );
	}


	/**
	 * @covers ::is_uninstallable_plugin
	 */
	public function test_is_uninstallable_plugin() {
		$this->assertFalse( is_uninstallable_plugin( 'hello' ) );
	}

	/**
	 * @covers ::is_uninstallable_plugin
	 */
	public function test_is_uninstallable_plugin_true() {
		$plugin = $this->_create_plugin();

		$uninstallable_plugins               = (array) get_option( 'uninstall_plugins' );
		$uninstallable_plugins[ $plugin[0] ] = true;
		update_option( 'uninstall_plugins', $uninstallable_plugins );

		$is_uninstallable = is_uninstallable_plugin( $plugin[0] );

		unset( $uninstallable_plugins[ $plugin[0] ] );
		update_option( 'uninstall_plugins', $uninstallable_plugins );

		unlink( $plugin[1] );

		$this->assertTrue( $is_uninstallable );
	}

	/**
	 * Generate a plugin.
	 *
	 * This creates a single-file plugin.
	 *
	 * @since 4.2.0
	 *
	 * @access private
	 *
	 * @param string $data     Optional. Data for the plugin file. Default is a dummy plugin header.
	 * @param string $filename Optional. Filename for the plugin file. Default is a random string.
	 * @param string $dir_path Optional. Path for directory where the plugin should live.
	 * @return array Two-membered array of filename and full plugin path.
	 */
	private function _create_plugin( $data = "<?php\n/*\nPlugin Name: Test\n*/", $filename = false, $dir_path = false ) {
		if ( false === $filename ) {
			$filename = __FUNCTION__ . '.php';
		}

		if ( false === $dir_path ) {
			$dir_path = WP_PLUGIN_DIR;
		}

		$filename  = wp_unique_filename( $dir_path, $filename );
		$full_name = $dir_path . '/' . $filename;

		$file = fopen( $full_name, 'w' );
		fwrite( $file, $data );
		fclose( $file );

		return array( $filename, $full_name );
	}

	/**
	 * Move existing mu-plugins to wp-content/mu-plugin-backup.
	 *
	 * @since 4.2.0
	 *
	 * @access private
	 */
	private static function _back_up_mu_plugins() {
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			$mu_bu_dir = WP_CONTENT_DIR . '/mu-plugin-backup';
			rename( WPMU_PLUGIN_DIR, $mu_bu_dir );
		}
	}

	/**
	 * Restore backed-up mu-plugins.
	 *
	 * @since 4.2.0
	 *
	 * @access private
	 */
	private static function _restore_mu_plugins() {
		$mu_bu_dir = WP_CONTENT_DIR . '/mu-plugin-backup';

		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			rmdir( WPMU_PLUGIN_DIR );
		}

		if ( is_dir( $mu_bu_dir ) ) {
			rename( $mu_bu_dir, WPMU_PLUGIN_DIR );
		}
	}

	/**
	 * Move existing drop-ins to wp-content/drop-ins-backup.
	 *
	 * @since 4.2.0
	 *
	 * @access private
	 */
	private function _back_up_drop_ins() {
		$di_bu_dir = WP_CONTENT_DIR . '/drop-ins-backup';
		if ( ! is_dir( $di_bu_dir ) ) {
			mkdir( $di_bu_dir );
		}

		foreach ( _get_dropins() as $file_to_move => $v ) {
			if ( file_exists( WP_CONTENT_DIR . '/' . $file_to_move ) ) {
				rename( WP_CONTENT_DIR . '/' . $file_to_move, $di_bu_dir . '/' . $file_to_move );
			}
		}
	}

	/**
	 * Restore backed-up drop-ins.
	 *
	 * @since 4.2.0
	 *
	 * @access private
	 */
	private function _restore_drop_ins() {
		$di_bu_dir = WP_CONTENT_DIR . '/drop-ins-backup';

		foreach ( _get_dropins() as $file_to_move => $v ) {
			if ( file_exists( $di_bu_dir . '/' . $file_to_move ) ) {
				rename( $di_bu_dir . '/' . $file_to_move, WP_CONTENT_DIR . '/' . $file_to_move );
			}
		}

		if ( is_dir( $di_bu_dir ) ) {
			rmdir( $di_bu_dir );
		}
	}
}
