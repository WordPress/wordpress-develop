<?php

/**
 * Tests for the list/grid view mode of WP_Plugins_List_Table.
 *
 * @group admin
 * @group ms-excluded
 *
 * @covers WP_Plugins_List_Table
 */
class Tests_Admin_wpPluginsListTableViewMode extends WP_UnitTestCase {

	/**
	 * @var WP_Plugins_List_Table
	 */
	public $table;

	/**
	 * An admin user ID.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * @var array
	 */
	public $fake_plugin = array(
		'fake-plugin.php' => array(
			'Name'        => 'Fake Plugin',
			'PluginURI'   => 'https://wordpress.org/',
			'Version'     => '1.0.0',
			'Description' => 'A fake plugin for testing.',
			'Author'      => 'WordPress',
			'AuthorURI'   => 'https://wordpress.org/',
			'TextDomain'  => 'fake-plugin',
			'DomainPath'  => '/languages',
			'Network'     => false,
			'Title'       => 'Fake Plugin',
			'AuthorName'  => 'WordPress',
			'RequiresWP'  => '',
			'RequiresPHP' => '',
		),
	);

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::$admin_id );
		unset( $_REQUEST['mode'] );
		$this->set_saved_mode( null );
	}

	public function tear_down() {
		unset( $_REQUEST['mode'] );
		$this->set_saved_mode( null );

		parent::tear_down();
	}

	/**
	 * Sets the saved view mode user setting.
	 *
	 * Seeds the in-memory settings, as set_user_setting() does nothing once
	 * headers have been sent, which is always the case when running PHPUnit.
	 *
	 * @param string|null $mode Saved mode, or null to clear the setting.
	 */
	private function set_saved_mode( $mode ) {
		global $_updated_user_settings;

		$_updated_user_settings = null === $mode ? null : array( 'plugins_list_mode' => $mode );
	}

	/**
	 * Creates a list table and prepares its items.
	 *
	 * @return WP_Plugins_List_Table
	 */
	private function get_prepared_table() {
		global $s;

		$s = '';

		add_filter( 'all_plugins', array( $this, 'filter_all_plugins' ) );

		$table = _get_list_table( 'WP_Plugins_List_Table', array( 'screen' => 'plugins' ) );
		$table->prepare_items();

		remove_filter( 'all_plugins', array( $this, 'filter_all_plugins' ) );

		return $table;
	}

	public function filter_all_plugins() {
		return $this->fake_plugin;
	}

	/**
	 * Gets the CSS classes of the table element.
	 *
	 * @param WP_Plugins_List_Table $table List table.
	 * @return string[]
	 */
	private function get_table_classes( $table ) {
		$method = new ReflectionMethod( $table, 'get_table_classes' );

		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( $table );
	}

	public function test_list_view_is_the_default() {
		$table = $this->get_prepared_table();

		$this->assertNotContains( 'is-grid-view', $this->get_table_classes( $table ) );
	}

	public function test_grid_mode_request_enables_grid_view() {
		$_REQUEST['mode'] = 'grid';

		$table = $this->get_prepared_table();

		$this->assertContains( 'is-grid-view', $this->get_table_classes( $table ) );
	}

	public function test_saved_grid_mode_is_used_without_a_request() {
		$this->set_saved_mode( 'grid' );

		$table = $this->get_prepared_table();

		$this->assertContains( 'is-grid-view', $this->get_table_classes( $table ) );
	}

	public function test_list_mode_request_overrides_saved_grid_mode() {
		$this->set_saved_mode( 'grid' );
		$_REQUEST['mode'] = 'list';

		$table = $this->get_prepared_table();

		$this->assertNotContains( 'is-grid-view', $this->get_table_classes( $table ) );
	}

	public function test_unknown_mode_falls_back_to_list_view() {
		$_REQUEST['mode'] = 'masonry';

		$table = $this->get_prepared_table();

		$this->assertNotContains( 'is-grid-view', $this->get_table_classes( $table ) );
	}

	public function test_view_switcher_is_displayed_in_the_top_tablenav() {
		$table = $this->get_prepared_table();

		$method = new ReflectionMethod( $table, 'extra_tablenav' );

		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		ob_start();
		$method->invoke( $table, 'top' );
		$top = ob_get_clean();

		ob_start();
		$method->invoke( $table, 'bottom' );
		$bottom = ob_get_clean();

		$this->assertStringContainsString( 'view-switch', $top );
		$this->assertStringContainsString( 'id="view-switch-grid"', str_replace( "'", '"', $top ) );
		$this->assertStringNotContainsString( 'view-switch', $bottom );
	}

	/**
	 * Renders a single row for an incompatible plugin in the current view mode.
	 *
	 * @return string
	 */
	private function render_incompatible_row() {
		global $status, $page, $s, $totals;

		$status = 'all';
		$page   = 1;
		$s      = '';
		$totals = array();

		$plugins                                  = $this->fake_plugin;
		$plugins['fake-plugin.php']['RequiresWP'] = '99.0';

		add_filter(
			'all_plugins',
			static function () use ( $plugins ) {
				return $plugins;
			}
		);

		$table = _get_list_table( 'WP_Plugins_List_Table', array( 'screen' => 'plugins' ) );
		$table->prepare_items();

		ob_start();
		$table->single_row( array( 'fake-plugin.php', $plugins['fake-plugin.php'] ) );
		return ob_get_clean();
	}

	public function test_incompatible_notice_is_a_separate_row_in_list_view() {
		$html = $this->render_incompatible_row();

		$this->assertStringContainsString( 'plugin-update-tr', $html );
		$this->assertStringNotContainsString( 'plugin-card-notices', $html );
	}

	public function test_incompatible_notice_is_inside_the_card_in_grid_view() {
		$_REQUEST['mode'] = 'grid';

		$html = $this->render_incompatible_row();

		$this->assertStringContainsString( 'plugin-card-notices', $html );
		$this->assertStringNotContainsString( 'plugin-update-tr', $html );
		$this->assertSame( 1, substr_count( $html, '<tr' ), 'Grid view should render one row per plugin.' );
		$this->assertSame( 1, substr_count( $html, '</tr>' ) );
	}

	public function test_rows_added_by_other_plugins_are_kept_as_separate_rows_in_grid_view() {
		$_REQUEST['mode'] = 'grid';

		$callback = static function () {
			echo '<tr class="third-party-row"><td>Extra</td></tr>';
		};
		add_action( 'after_plugin_row', $callback );

		$html = $this->render_incompatible_row();

		remove_action( 'after_plugin_row', $callback );

		$this->assertStringContainsString( 'third-party-row', $html );
		$this->assertSame( 3, substr_count( $html, '</tr>' ) );
	}
}
