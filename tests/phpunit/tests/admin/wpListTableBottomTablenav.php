<?php

/**
 * Tests for the bottom tablenav of empty list tables.
 *
 * @group admin
 * @group 64565
 * @group 63369
 *
 * @covers WP_List_Table::display_tablenav
 */
class Tests_Admin_WpListTableBottomTablenav extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// An empty main query, so WP_Posts_List_Table::has_items() is false.
		$GLOBALS['wp_query'] = new WP_Query();
	}

	/**
	 * Renders the bottom tablenav of an empty list table.
	 *
	 * WP_List_Table::display_tablenav() is protected. It is reached from the test
	 * through the WP_List_Table::__call() compat shim, which allows calls to the
	 * methods listed in WP_List_Table::$compat_methods.
	 *
	 * @param WP_List_Table $table List table.
	 * @return string Output.
	 */
	private function render_bottom( $table ) {
		$this->assertFalse( $table->has_items(), 'The list table should be empty.' );
		ob_start();
		$table->display_tablenav( 'bottom' );
		return ob_get_clean();
	}

	/**
	 * Gets an empty list table.
	 *
	 * @param string $name Table name: 'posts', 'users', 'comments', 'terms' or 'custom'.
	 * @return WP_List_Table List table.
	 */
	private function get_table( $name ) {
		switch ( $name ) {
			case 'posts':
				return _get_list_table( 'WP_Posts_List_Table', array( 'screen' => 'edit-post' ) );
			case 'users':
				return _get_list_table( 'WP_Users_List_Table', array( 'screen' => 'users' ) );
			case 'comments':
				return _get_list_table( 'WP_Comments_List_Table', array( 'screen' => 'edit-comments' ) );
			case 'terms':
				return _get_list_table( 'WP_Terms_List_Table', array( 'screen' => 'edit-category' ) );
			case 'custom':
				return new class() extends WP_List_Table {
					public function __construct() {
						parent::__construct(
							array(
								'plural' => 'customs',
								'screen' => 'custom-64565',
							)
						);
					}
					public function get_columns() {
						return array( 'title' => 'Title' );
					}
					protected function extra_tablenav( $which ) {
						echo '<div class="alignleft actions"><span class="custom-64565">custom:' . esc_html( $which ) . '</span></div>';
					}
				};
		}
	}

	/**
	 * @ticket 64565
	 *
	 * @dataProvider data_bottom_hooks
	 *
	 * @param string $table_name Table name.
	 * @param string $hook_name  Action that fired in the bottom tablenav before 6.9.
	 * @param int    $which_arg  Position of the `$which` argument.
	 */
	public function test_bottom_action_fires_on_empty_list_table( $table_name, $hook_name, $which_arg ) {
		$table = $this->get_table( $table_name );
		$seen  = array();
		add_action(
			$hook_name,
			static function () use ( &$seen, $which_arg, $hook_name ) {
				$which  = func_get_arg( $which_arg );
				$seen[] = $which;
				echo '<span class="marker-64565">' . esc_html( "$hook_name:$which" ) . '</span>';
			},
			10,
			$which_arg + 1
		);

		$output = $this->render_bottom( $table );

		$this->assertSame( array( 'bottom' ), $seen, "$hook_name should fire once with 'bottom'." );
		$this->assertStringContainsString( "$hook_name:bottom", $output, 'Hook output should be printed.' );
		$this->assertStringContainsString( 'class="tablenav bottom"', $output, 'Hook output should be inside the bottom tablenav.' );
	}

	public function data_bottom_hooks() {
		return array(
			'posts: manage_posts_extra_tablenav' => array( 'posts', 'manage_posts_extra_tablenav', 0 ),
			'users: manage_users_extra_tablenav' => array( 'users', 'manage_users_extra_tablenav', 0 ),
			'users: restrict_manage_users'       => array( 'users', 'restrict_manage_users', 0 ),
			'comments: manage_comments_nav'      => array( 'comments', 'manage_comments_nav', 1 ),
		);
	}

	/**
	 * @ticket 64565
	 */
	public function test_custom_subclass_extra_tablenav_renders_on_empty_list_table() {
		$output = $this->render_bottom( $this->get_table( 'custom' ) );

		$this->assertStringContainsString( 'custom:bottom', $output );
		$this->assertStringContainsString( 'class="tablenav bottom"', $output );
	}

	/**
	 * @ticket 63369
	 * @ticket 64565
	 *
	 * @dataProvider data_tables
	 *
	 * @param string $table_name Table name.
	 */
	public function test_no_bottom_tablenav_when_empty_and_nothing_hooked( $table_name ) {
		$output = $this->render_bottom( $this->get_table( $table_name ) );

		$this->assertStringNotContainsString( 'tablenav bottom', $output );
	}

	/**
	 * @ticket 63369
	 * @ticket 64565
	 *
	 * @dataProvider data_tables
	 *
	 * @param string $table_name Table name.
	 */
	public function test_no_bottom_tablenav_when_empty_and_hooks_print_whitespace( $table_name ) {
		$ws = static function () {
			echo "  \n\t ";
		};
		foreach ( array( 'manage_posts_extra_tablenav', 'manage_users_extra_tablenav', 'restrict_manage_users', 'manage_comments_nav' ) as $hook ) {
			add_action( $hook, $ws );
		}

		$output = $this->render_bottom( $this->get_table( $table_name ) );

		$this->assertStringNotContainsString( 'tablenav bottom', $output );
	}

	/**
	 * Output with no text, such as an icon-only button, should still be rendered.
	 *
	 * @ticket 64565
	 *
	 * @dataProvider data_tables_with_extra_tablenav_action
	 *
	 * @param string $table_name Table name.
	 * @param string $hook_name  Action fired in the bottom tablenav.
	 */
	public function test_bottom_tablenav_renders_icon_only_output( $table_name, $hook_name ) {
		$button = '<a href="#" class="button" aria-label="Export"><span class="dashicons dashicons-download"></span></a>';
		add_action(
			$hook_name,
			static function () use ( $button ) {
				echo $button;
			}
		);

		$output = $this->render_bottom( $this->get_table( $table_name ) );

		$this->assertStringContainsString( 'class="tablenav bottom"', $output );
		$this->assertStringContainsString( $button, $output );
	}

	/**
	 * Output that is only a hidden input renders the bottom tablenav, as before 6.9.
	 *
	 * @ticket 64565
	 *
	 * @dataProvider data_tables_with_extra_tablenav_action
	 *
	 * @param string $table_name Table name.
	 * @param string $hook_name  Action fired in the bottom tablenav.
	 */
	public function test_bottom_tablenav_renders_hidden_input_only_output( $table_name, $hook_name ) {
		$input = '<input type="hidden" name="test-64565" value="1" />';
		add_action(
			$hook_name,
			static function () use ( $input ) {
				echo $input;
			}
		);

		$output = $this->render_bottom( $this->get_table( $table_name ) );

		$this->assertStringContainsString( 'class="tablenav bottom"', $output );
		$this->assertStringContainsString( $input, $output );
	}

	public function data_tables_with_extra_tablenav_action() {
		return array(
			'posts'    => array( 'posts', 'manage_posts_extra_tablenav' ),
			'users'    => array( 'users', 'manage_users_extra_tablenav' ),
			'comments' => array( 'comments', 'manage_comments_nav' ),
		);
	}

	public function data_tables() {
		return array(
			'posts'    => array( 'posts' ),
			'users'    => array( 'users' ),
			'comments' => array( 'comments' ),
			'terms'    => array( 'terms' ),
		);
	}

	/**
	 * @ticket 64565
	 *
	 * @group ms-required
	 */
	public function test_sites_bottom_action_fires_on_empty_list_table() {
		$table = _get_list_table( 'WP_MS_Sites_List_Table', array( 'screen' => 'sites-network' ) );
		add_action(
			'manage_sites_extra_tablenav',
			static function ( $which ) {
				echo '<span>sites:' . esc_html( $which ) . '</span>';
			}
		);

		$output = $this->render_bottom( $table );

		$this->assertStringContainsString( 'sites:bottom', $output );
		$this->assertStringContainsString( 'class="tablenav bottom"', $output );
	}

	/**
	 * @ticket 63369
	 *
	 * @group ms-required
	 */
	public function test_sites_no_bottom_tablenav_when_empty_and_nothing_hooked() {
		$table  = _get_list_table( 'WP_MS_Sites_List_Table', array( 'screen' => 'sites-network' ) );
		$output = $this->render_bottom( $table );

		$this->assertStringNotContainsString( 'tablenav bottom', $output );
	}
}
