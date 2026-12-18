<?php
/**
 * Unit tests covering the icons of the admin menu.
 *
 * @package WordPress
 * @subpackage Administration
 * @since 7.2.0
 *
 * @group admin
 * @group menu
 */
class Tests_Admin_WpMenuOutput extends WP_UnitTestCase {

	/**
	 * Defines the admin menu functions.
	 *
	 * The file that defines them also prints the admin menu, so it is included
	 * once with an empty menu and its output is discarded.
	 */
	public static function set_up_before_class() {
		global $menu, $submenu;

		parent::set_up_before_class();

		if ( function_exists( '_wp_menu_output' ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$original_menu    = $menu;
		$original_submenu = $submenu;
		$menu             = array();
		$submenu          = array();

		ob_start();
		require ABSPATH . 'wp-admin/menu-header.php';
		ob_end_clean();

		$menu    = $original_menu;
		$submenu = $original_submenu;
	}

	public function set_up() {
		parent::set_up();

		// Menu items are only linked, and given their icon, for users who can access them.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Dashicons back-compat: the Dashicons of the core menu items are kept in the menu data and rendered as SVG icons.
	 *
	 * @ticket 65089
	 *
	 * @covers ::_wp_menu_output
	 *
	 * @dataProvider data_replaced_dashicons
	 *
	 * @param string $dashicon Dashicon class name.
	 */
	public function test_core_dashicon_is_rendered_as_svg_icon( $dashicon ): void {
		// 0 = menu_title, 1 = capability, 2 = menu_slug, 3 = page_title, 4 = classes, 5 = hookname, 6 = icon_url.
		$menu = array(
			array( 'Item', 'read', 'my-plugin', '', 'menu-top', 'toplevel_page_my-plugin', $dashicon ),
		);
		$html = get_echo( '_wp_menu_output', array( $menu, array() ) );

		$this->assertMatchesRegularExpression( "#<div class='wp-menu-image dashicons-before svg-icon' aria-hidden='true'><svg\\b.*?</svg>\\s*</div>#s", $html );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ 0: non-falsy-string }>
	 */
	public static function data_replaced_dashicons(): array {
		return array(
			'dashboard'  => array( 'dashicons-dashboard' ),
			'posts'      => array( 'dashicons-admin-post' ),
			'media'      => array( 'dashicons-admin-media' ),
			'links'      => array( 'dashicons-admin-links' ),
			'pages'      => array( 'dashicons-admin-page' ),
			'comments'   => array( 'dashicons-admin-comments' ),
			'appearance' => array( 'dashicons-admin-appearance' ),
			'plugins'    => array( 'dashicons-admin-plugins' ),
			'users'      => array( 'dashicons-admin-users' ),
			'tools'      => array( 'dashicons-admin-tools' ),
			'settings'   => array( 'dashicons-admin-settings' ),
			'sites'      => array( 'dashicons-admin-multisite' ),
		);
	}

	/**
	 * Dashicons back-compat: a Dashicon whose replacement icon is not registered is rendered with the Dashicons font.
	 *
	 * @ticket 65089
	 *
	 * @covers ::_wp_menu_output
	 */
	public function test_dashicon_with_unregistered_replacement_is_rendered_as_dashicon(): void {
		$registry = WP_Icons_Registry::get_instance();
		$icon     = $registry->get_registered_icon( 'core-admin/cart' );
		$registry->unregister( 'core-admin/cart' );

		// 0 = menu_title, 1 = capability, 2 = menu_slug, 3 = page_title, 4 = classes, 5 = hookname, 6 = icon_url.
		$menu = array(
			array( 'Item', 'read', 'my-plugin', '', 'menu-top', 'toplevel_page_my-plugin', 'dashicons-cart' ),
		);
		$html = get_echo( '_wp_menu_output', array( $menu, array() ) );

		$registry->register(
			'core-admin/cart',
			array(
				'label'     => $icon['label'],
				'file_path' => $icon['file_path'],
			)
		);

		$this->assertStringContainsString( "<div class='wp-menu-image dashicons-before dashicons-cart' aria-hidden='true'><br /></div>", $html );
	}

	/**
	 * Dashicons back-compat: any other icon value is rendered as before.
	 *
	 * @ticket 65089
	 *
	 * @covers ::_wp_menu_output
	 *
	 * @dataProvider data_unchanged_icons
	 *
	 * @param string $icon     The icon of the menu item.
	 * @param string $expected The expected HTML of the icon element.
	 */
	public function test_other_icon_is_rendered_as_before( $icon, $expected ): void {
		// 0 = menu_title, 1 = capability, 2 = menu_slug, 3 = page_title, 4 = classes, 5 = hookname, 6 = icon_url.
		$menu = array(
			array( 'Item', 'read', 'my-plugin', '', 'menu-top', 'toplevel_page_my-plugin', $icon ),
		);
		$html = get_echo( '_wp_menu_output', array( $menu, array() ) );

		$this->assertStringContainsString( $expected, $html );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ 0: non-falsy-string, 1: non-falsy-string }>
	 */
	public static function data_unchanged_icons(): array {
		return array(
			'other Dashicon' => array(
				'dashicons-heart',
				"<div class='wp-menu-image dashicons-before dashicons-heart' aria-hidden='true'><br /></div>",
			),
			'image URL'      => array(
				'https://example.org/icon.png',
				"<div class='wp-menu-image dashicons-before' aria-hidden='true'><img src=\"https://example.org/icon.png\" alt=\"\" /></div>",
			),
			'none'           => array(
				'none',
				"<div class='wp-menu-image dashicons-before' aria-hidden='true'><br /></div>",
			),
			'div'            => array(
				'div',
				"<div class='wp-menu-image dashicons-before' aria-hidden='true'><br /></div>",
			),
			'base64 SVG'     => array(
				'data:image/svg+xml;base64,PHN2Zy8+',
				"<div class='wp-menu-image svg' style=\"background-image:url('data:image/svg+xml;base64,PHN2Zy8+')\" aria-hidden='true'><br /></div>",
			),
		);
	}

	/**
	 * @ticket 65089
	 *
	 * @covers ::_wp_menu_output
	 */
	public function test_icon_name_is_rendered_as_svg_icon(): void {
		// 0 = menu_title, 1 = capability, 2 = menu_slug, 3 = page_title, 4 = classes, 5 = hookname, 6 = icon_url.
		$menu = array(
			array( 'Item', 'read', 'my-plugin', '', 'menu-top', 'toplevel_page_my-plugin', 'core-admin/pin' ),
		);
		$html = get_echo( '_wp_menu_output', array( $menu, array() ) );

		$this->assertStringContainsString( "<div class='wp-menu-image dashicons-before svg-icon' aria-hidden='true'>" . wp_get_icon( 'core-admin/pin' ) . '</div>', $html );
	}

	/**
	 * @ticket 65089
	 *
	 * @covers ::_wp_menu_output
	 *
	 * @expectedIncorrectUsage _wp_menu_output
	 */
	public function test_unregistered_icon_name_leaves_icon_element_empty(): void {
		// 0 = menu_title, 1 = capability, 2 = menu_slug, 3 = page_title, 4 = classes, 5 = hookname, 6 = icon_url.
		$menu = array(
			array( 'Item', 'read', 'my-plugin', '', 'menu-top', 'toplevel_page_my-plugin', 'my-plugin/not-registered' ),
		);
		$html = get_echo( '_wp_menu_output', array( $menu, array() ) );

		$this->assertStringContainsString( "<div class='wp-menu-image dashicons-before' aria-hidden='true'><br /></div>", $html );
	}

	/**
	 * A hidden count description on a top-level menu title is associated with the
	 * link via aria-describedby, keeping the count out of the accessible name.
	 *
	 * @ticket 65793
	 *
	 * @covers ::_wp_menu_output
	 */
	public function test_top_level_count_description_is_associated_via_aria_describedby(): void {
		$menu = array(
			array(
				'Plugins <span class="update-plugins count-2" aria-hidden="true"><span class="plugin-count">2</span></span>',
				'read',
				'plugins.php',
				'',
				'menu-top menu-icon-plugins',
				'menu-plugins',
				'dashicons-admin-plugins',
			),
		);

		$menu[0]['count_description'] = array(
			'id'   => 'wp-menu-plugins-count-description',
			'html' => '<span id="wp-menu-plugins-count-description" hidden>2 plugin updates available</span>',
		);

		$output = get_echo( '_wp_menu_output', array( $menu, array() ) );

		$this->assertStringContainsString( 'aria-describedby="wp-menu-plugins-count-description"', $output );
		$this->assertStringContainsString( 'id="wp-menu-plugins-count-description"', $output );
		$this->assertStringContainsString( '2 plugin updates available', $output );
	}

	/**
	 * A hidden count description on a submenu title is associated with the submenu link.
	 *
	 * @ticket 65793
	 *
	 * @covers ::_wp_menu_output
	 */
	public function test_submenu_count_description_is_associated_via_aria_describedby(): void {
		$menu = array(
			array( 'Dashboard', 'read', 'index.php', '', 'menu-top', 'menu-dashboard', 'dashicons-dashboard' ),
		);

		$submenu = array(
			'index.php' => array(
				10 => array(
					'Updates <span class="update-plugins count-2" aria-hidden="true"><span class="update-count">2</span></span>',
					'read',
					'update-core.php',
				),
			),
		);

		$submenu['index.php'][10]['count_description'] = array(
			'id'   => 'wp-menu-updates-count-description',
			'html' => '<span id="wp-menu-updates-count-description" hidden>2 updates available</span>',
		);

		$output = get_echo( '_wp_menu_output', array( $menu, $submenu ) );

		$this->assertStringContainsString( 'aria-describedby="wp-menu-updates-count-description"', $output );
		$this->assertStringContainsString( '2 updates available', $output );
	}

	/**
	 * The count description id must appear once even when the top-level item has a
	 * submenu, since the submenu head repeats the top-level title.
	 *
	 * @ticket 65793
	 *
	 * @covers ::_wp_menu_output
	 */
	public function test_count_description_id_is_not_duplicated_by_submenu_head(): void {
		$menu = array(
			array(
				'Plugins <span class="update-plugins count-2" aria-hidden="true"><span class="plugin-count">2</span></span>',
				'read',
				'plugins.php',
				'',
				'menu-top menu-icon-plugins',
				'menu-plugins',
				'dashicons-admin-plugins',
			),
		);

		$menu[0]['count_description'] = array(
			'id'   => 'wp-menu-plugins-count-description',
			'html' => '<span id="wp-menu-plugins-count-description" hidden>2 plugin updates available</span>',
		);

		$submenu = array(
			'plugins.php' => array(
				5  => array( 'Installed Plugins', 'activate_plugins', 'plugins.php' ),
				10 => array( 'Add New Plugin', 'install_plugins', 'plugin-install.php' ),
			),
		);

		$output = get_echo( '_wp_menu_output', array( $menu, $submenu ) );

		$this->assertSame( 1, substr_count( $output, 'id="wp-menu-plugins-count-description"' ) );
		$this->assertStringContainsString( 'aria-describedby="wp-menu-plugins-count-description"', $output );
	}

	/**
	 * The count description association is driven by the item's explicit
	 * 'count_description' entry, not by parsing the title HTML, so it works
	 * regardless of the markup shape of the title.
	 *
	 * @ticket 65793
	 *
	 * @covers ::_wp_menu_output
	 */
	public function test_count_description_is_independent_of_title_html_shape(): void {
		$menu = array(
			array(
				// Title markup that would not match a fixed id-then-class regex.
				'Plugins <span class="plugin-count" data-count="2" id="custom-bubble">2</span>',
				'read',
				'plugins.php',
				'',
				'menu-top menu-icon-plugins',
				'menu-plugins',
				'dashicons-admin-plugins',
			),
		);

		$menu[0]['count_description'] = array(
			'id'   => 'wp-menu-plugins-count-description',
			'html' => '<span id="wp-menu-plugins-count-description" hidden>2 plugin updates available</span>',
		);

		$output = get_echo( '_wp_menu_output', array( $menu, array() ) );

		$this->assertStringContainsString( 'aria-describedby="wp-menu-plugins-count-description"', $output );
	}

	/**
	 * Menu items without a count description do not receive an aria-describedby attribute.
	 *
	 * @ticket 65793
	 *
	 * @covers ::_wp_menu_output
	 */
	public function test_menu_without_count_description_has_no_aria_describedby(): void {
		$menu = array(
			array( 'Media', 'upload_files', 'upload.php', '', 'menu-top menu-icon-media', 'menu-media', 'dashicons-admin-media' ),
		);

		$output = get_echo( '_wp_menu_output', array( $menu, array() ) );

		$this->assertStringNotContainsString( 'aria-describedby', $output );
	}

	/**
	 * A count description without an 'html' key still sets aria-describedby
	 * and does not raise a warning.
	 *
	 * @ticket 65793
	 *
	 * @covers ::_wp_menu_output
	 */
	public function test_count_description_without_html_key(): void {
		$menu = array(
			array( 'Orders', 'read', 'orders.php', '', 'menu-top', 'menu-orders', 'dashicons-cart' ),
		);

		$menu[0]['count_description'] = array( 'id' => 'orders-count-description' );

		$submenu = array(
			'orders.php' => array(
				5 => array(
					'All Orders',
					'read',
					'orders.php',
					'count_description' => array( 'id' => 'all-orders-count-description' ),
				),
			),
		);

		$output = get_echo( '_wp_menu_output', array( $menu, $submenu ) );

		$this->assertStringContainsString( 'aria-describedby="orders-count-description"', $output );
		$this->assertStringContainsString( 'aria-describedby="all-orders-count-description"', $output );
	}
}
