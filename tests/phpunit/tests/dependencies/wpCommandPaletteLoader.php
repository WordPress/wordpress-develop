<?php
/**
 * Tests for loading the Command Palette on demand.
 *
 * @package WordPress
 * @subpackage Script Loader
 *
 * @group dependencies
 * @group scripts
 * @group admin-bar
 *
 * @covers ::wp_enqueue_command_palette_assets
 * @covers ::wp_load_command_palette_on_demand
 * @covers ::wp_other_enqueued_scripts_need_command_palette
 * @covers ::wp_print_command_palette_assets_template
 * @covers ::wp_admin_bar_command_palette_menu
 */
class Tests_Dependencies_WpCommandPaletteLoader extends WP_UnitTestCase {

	/**
	 * Globals each test replaces, with the values they had before it.
	 *
	 * @var array<string, mixed>
	 */
	private $original_globals = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
	}

	/**
	 * Gives each test fresh script and style registries and an admin screen.
	 */
	public function set_up(): void {
		parent::set_up();

		foreach ( array( 'wp_scripts', 'wp_styles', 'menu', 'submenu' ) as $name ) {
			$this->original_globals[ $name ] = $GLOBALS[ $name ] ?? null;
			unset( $GLOBALS[ $name ] );
		}

		$GLOBALS['menu']    = array();
		$GLOBALS['submenu'] = array();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'options-general' );
	}

	/**
	 * Restores the globals the test replaced.
	 */
	public function tear_down(): void {
		foreach ( $this->original_globals as $name => $value ) {
			if ( null === $value ) {
				unset( $GLOBALS[ $name ] );
			} else {
				$GLOBALS[ $name ] = $value;
			}
		}

		set_current_screen( 'front' );

		parent::tear_down();
	}

	/**
	 * Runs the admin screen's enqueue action, as wp-admin/admin-header.php does.
	 */
	private function enqueue_admin_screen_assets(): void {
		do_action( 'admin_enqueue_scripts', 'options-general.php' );
	}

	/**
	 * Marks the loader as printed, as the admin footer does before the template is printed.
	 */
	private function mark_loader_printed(): void {
		wp_scripts()->done[] = 'wp-command-palette-loader';
	}

	/**
	 * Tells whether the toolbar has the Command Palette button.
	 *
	 * @return bool Whether the button is added.
	 */
	private function admin_bar_has_command_palette_button(): bool {
		$admin_bar = new WP_Admin_Bar();
		wp_admin_bar_command_palette_menu( $admin_bar );

		return null !== $admin_bar->get_node( 'command-palette' );
	}

	/**
	 * Tests that admin screens enqueue the palette as before and decide after every other
	 * callback whether to load it on demand.
	 *
	 * @ticket 66642
	 */
	public function test_palette_functions_are_hooked(): void {
		$this->assertSame( 10, has_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' ) );
		$this->assertSame( PHP_INT_MAX, has_action( 'admin_enqueue_scripts', 'wp_load_command_palette_on_demand' ) );
		$this->assertSame( 20, has_action( 'admin_print_footer_scripts', 'wp_print_command_palette_assets_template' ) );
	}

	/**
	 * Tests that a classic screen only keeps the loader, not the palette's scripts and styles.
	 *
	 * @ticket 66642
	 */
	public function test_classic_screen_loads_palette_on_demand(): void {
		$this->enqueue_admin_screen_assets();

		$this->assertTrue( wp_script_is( 'wp-command-palette-loader', 'enqueued' ), 'Expected the loader to be enqueued.' );
		$this->assertFalse( wp_script_is( 'wp-core-commands', 'enqueued' ), 'Expected wp-core-commands not to be enqueued.' );
		$this->assertFalse( wp_script_is( 'wp-commands', 'enqueued' ), 'Expected wp-commands not to be enqueued.' );
		$this->assertFalse( wp_style_is( 'wp-commands', 'enqueued' ), 'Expected the wp-commands style not to be enqueued.' );
		$this->assertFalse( wp_script_is( 'react', 'enqueued' ), 'Expected react not to be enqueued.' );
	}

	/**
	 * Tests that the palette's settings are attached to wp-core-commands even when it is loaded
	 * on demand, so it still initializes with the menu commands.
	 *
	 * @ticket 66642
	 */
	public function test_palette_initialization_includes_menu_commands(): void {
		$GLOBALS['menu'] = array(
			array( 'Settings', 'manage_options', 'options-general.php' ),
		);

		$this->enqueue_admin_screen_assets();

		$after = implode( '', wp_scripts()->get_data( 'wp-core-commands', 'after' ) );

		$this->assertStringContainsString( 'wp.coreCommands.initializeCommandPalette(', $after );
		$this->assertStringContainsString( '"url":"options-general.php"', $after );
	}

	/**
	 * Tests that a screen with another script that needs the commands package, such as the
	 * block editor, keeps loading the whole palette up front and fires the palette's action.
	 *
	 * @ticket 66642
	 */
	public function test_palette_stays_up_front_when_another_script_needs_it(): void {
		$action = new MockAction();
		add_action( 'enqueue_command_palette_assets', array( $action, 'action' ) );
		wp_register_script( 'test-editor', '/test-editor.js', array( 'wp-commands' ) );
		wp_enqueue_script( 'test-editor' );

		$this->enqueue_admin_screen_assets();

		$this->assertTrue( wp_script_is( 'wp-core-commands', 'enqueued' ), 'Expected wp-core-commands to be enqueued.' );
		$this->assertTrue( wp_style_is( 'wp-commands', 'enqueued' ), 'Expected the wp-commands style to be enqueued.' );
		$this->assertTrue( wp_script_is( 'wp-command-palette-loader', 'enqueued' ), 'Expected the loader to be enqueued.' );
		$this->assertSame( 1, $action->get_call_count(), 'Expected the palette\'s action to fire once.' );
	}

	/**
	 * Tests that enqueuing the palette's assets outside the admin enqueue action loads all of
	 * them up front and fires the palette's action.
	 *
	 * @ticket 66642
	 */
	public function test_direct_call_loads_palette_up_front(): void {
		$action = new MockAction();
		add_action( 'enqueue_command_palette_assets', array( $action, 'action' ) );

		wp_enqueue_command_palette_assets();

		$this->assertTrue( wp_script_is( 'wp-command-palette-loader', 'enqueued' ), 'Expected the loader to be enqueued.' );
		$this->assertTrue( wp_script_is( 'wp-commands', 'enqueued' ), 'Expected wp-commands to be enqueued.' );
		$this->assertTrue( wp_script_is( 'wp-core-commands', 'enqueued' ), 'Expected wp-core-commands to be enqueued.' );
		$this->assertTrue( wp_style_is( 'wp-commands', 'enqueued' ), 'Expected the wp-commands style to be enqueued.' );
		$this->assertCount(
			1,
			wp_scripts()->get_data( 'wp-core-commands', 'after' ),
			'Expected the palette to be initialized once.'
		);
		$this->assertSame( 1, $action->get_call_count(), 'Expected the palette\'s action to fire once.' );
	}

	/**
	 * Tests that removing the palette from the admin enqueue action still turns it off.
	 *
	 * @ticket 66642
	 */
	public function test_removing_palette_action_turns_palette_off(): void {
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );

		$this->enqueue_admin_screen_assets();
		$printed_scripts = get_echo( array( wp_scripts(), 'do_items' ), array( false ) );
		$this->assertStringNotContainsString( 'core-commands', $printed_scripts, 'Expected the palette\'s scripts not to be printed.' );

		$this->assertFalse( wp_script_is( 'wp-command-palette-loader', 'enqueued' ), 'Expected the loader not to be enqueued.' );
		$this->assertFalse( $this->admin_bar_has_command_palette_button(), 'Expected no toolbar button.' );
		$this->assertSame( '', get_echo( 'wp_print_command_palette_assets_template' ), 'Expected no template.' );
	}

	/**
	 * Tests that dequeuing the palette's scripts on the admin enqueue action still turns it off.
	 *
	 * @ticket 66642
	 */
	public function test_dequeuing_palette_scripts_turns_palette_off(): void {
		add_action(
			'admin_enqueue_scripts',
			static function () {
				wp_dequeue_script( 'wp-commands' );
				wp_dequeue_script( 'wp-core-commands' );
			},
			100
		);

		$this->enqueue_admin_screen_assets();
		$this->assertFalse( wp_script_is( 'wp-command-palette-loader', 'enqueued' ), 'Expected the loader to be dequeued.' );
		$this->assertFalse( $this->admin_bar_has_command_palette_button(), 'Expected no toolbar button.' );

		$printed_scripts = get_echo( array( wp_scripts(), 'do_items' ), array( false ) );
		$this->assertStringNotContainsString( 'core-commands', $printed_scripts, 'Expected the palette\'s scripts not to be printed.' );
		$this->assertSame( '', get_echo( 'wp_print_command_palette_assets_template' ), 'Expected no template.' );
	}

	/**
	 * Tests that code checking whether `wp-commands` is enqueued, as plugins adding commands do,
	 * still finds it, and that its script loads the palette up front.
	 *
	 * @ticket 66642
	 */
	public function test_plugin_checking_for_commands_package_still_adds_its_commands(): void {
		$commands_package_was_enqueued = null;

		add_action(
			'admin_enqueue_scripts',
			static function () use ( &$commands_package_was_enqueued ) {
				$commands_package_was_enqueued = wp_script_is( 'wp-commands', 'enqueued' );

				if ( $commands_package_was_enqueued ) {
					wp_enqueue_script( 'test-plugin-commands', '/test-plugin-commands.js', array( 'wp-commands' ) );
				}
			}
		);

		$this->enqueue_admin_screen_assets();

		$this->assertTrue( $commands_package_was_enqueued, 'Expected wp-commands to be enqueued while plugins enqueue their scripts.' );
		$this->assertTrue( wp_script_is( 'test-plugin-commands', 'enqueued' ), 'Expected the plugin\'s commands to be enqueued.' );
		$this->assertTrue( wp_script_is( 'wp-core-commands', 'enqueued' ), 'Expected the palette to stay on the page.' );
	}

	/**
	 * Tests that the template holds the palette's scripts, their inline scripts and its styles,
	 * leaving out what the page already printed.
	 *
	 * @ticket 66642
	 */
	public function test_template_holds_palette_assets_not_yet_printed(): void {
		$this->enqueue_admin_screen_assets();
		$this->mark_loader_printed();
		wp_scripts()->done[] = 'wp-i18n';

		$output = get_echo( 'wp_print_command_palette_assets_template' );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'TEMPLATE' ), 'Expected a template element.' );
		$this->assertSame( 'wp-command-palette-assets', $processor->get_attribute( 'id' ) );

		$this->assertMatchesRegularExpression( '#<script[^>]+src="[^"]*/dist/core-commands(\.min)?\.js#', $output );
		$this->assertMatchesRegularExpression( '#<script[^>]+src="[^"]*/dist/commands(\.min)?\.js#', $output );
		$this->assertMatchesRegularExpression( '#<script[^>]+src="[^"]*/vendor/react(\.min)?\.js#', $output );
		$this->assertMatchesRegularExpression( '#<link[^>]+href=[\'"][^\'"]*/css/dist/commands/style(\.min)?\.css#', $output );
		$this->assertMatchesRegularExpression( '#<link[^>]+href=[\'"][^\'"]*/css/dist/components/style(\.min)?\.css#', $output );
		$this->assertStringContainsString( 'wp.coreCommands.initializeCommandPalette(', $output );
		$this->assertDoesNotMatchRegularExpression( '#/dist/i18n(\.min)?\.js#', $output, 'Expected scripts already on the page not to be printed again.' );
		$this->assertStringEndsWith( "</template>\n", $output );
	}

	/**
	 * Tests that the palette's action does not fire while the screen enqueues its assets when the
	 * palette is loaded on demand, but when the template is printed.
	 *
	 * @ticket 66642
	 */
	public function test_action_fires_with_template_when_palette_loads_on_demand(): void {
		$action = new MockAction();
		add_action( 'enqueue_command_palette_assets', array( $action, 'action' ) );

		$this->enqueue_admin_screen_assets();
		$this->assertSame( 0, $action->get_call_count(), 'Expected the action not to fire while the screen enqueues its assets.' );

		$this->mark_loader_printed();
		get_echo( 'wp_print_command_palette_assets_template' );
		$this->assertSame( 1, $action->get_call_count(), 'Expected the action to fire with the template.' );
	}

	/**
	 * Tests that scripts and styles enqueued on the palette's action go into the template,
	 * with their localized data, while what the page itself enqueued stays out of it.
	 *
	 * @ticket 66642
	 */
	public function test_template_holds_assets_enqueued_on_action(): void {
		wp_register_script( 'test-page-script', '/test-page-script.js' );
		wp_enqueue_script( 'test-page-script' );

		add_action(
			'enqueue_command_palette_assets',
			static function () {
				wp_enqueue_script( 'test-palette-commands', '/test-palette-commands.js', array( 'wp-commands' ) );
				wp_localize_script( 'test-palette-commands', 'testPaletteCommands', array( 'label' => 'Test command' ) );
				wp_enqueue_style( 'test-palette-commands', '/test-palette-commands.css' );
			}
		);

		$this->enqueue_admin_screen_assets();
		$this->mark_loader_printed();

		$output = get_echo( 'wp_print_command_palette_assets_template' );

		$this->assertStringContainsString( '/test-palette-commands.js', $output );
		$this->assertStringContainsString( 'var testPaletteCommands = {"label":"Test command"};', $output );
		$this->assertStringContainsString( '/test-palette-commands.css', $output );
		$this->assertStringNotContainsString( '/test-page-script.js', $output, 'Expected the page\'s own scripts not to be printed into the template.' );
	}

	/**
	 * Tests that no template is printed when the palette is already on the page, or the loader is not.
	 *
	 * @ticket 66642
	 *
	 * @dataProvider data_template_is_not_printed
	 *
	 * @param string[] $done_handles Script handles already printed.
	 */
	public function test_template_is_not_printed( array $done_handles ): void {
		$this->enqueue_admin_screen_assets();
		wp_scripts()->done = array_merge( wp_scripts()->done, $done_handles );

		$this->assertSame( '', get_echo( 'wp_print_command_palette_assets_template' ) );
	}

	/**
	 * Data provider for test_template_is_not_printed().
	 *
	 * @return array<string, array{ 0: string[] }>
	 */
	public function data_template_is_not_printed(): array {
		return array(
			'loader not printed'      => array( array() ),
			'palette already printed' => array( array( 'wp-command-palette-loader', 'wp-core-commands' ) ),
		);
	}

	/**
	 * Tests that the toolbar button is added when the loader is enqueued, and opens the palette
	 * through it rather than through an inline handler that needs wp-data on the page.
	 *
	 * @ticket 66642
	 */
	public function test_admin_bar_button_relies_on_loader(): void {
		$this->enqueue_admin_screen_assets();

		$admin_bar = new WP_Admin_Bar();
		wp_admin_bar_command_palette_menu( $admin_bar );
		$node = $admin_bar->get_node( 'command-palette' );

		$this->assertNotNull( $node, 'Expected the command palette button.' );
		$this->assertArrayNotHasKey( 'onclick', $node->meta );
	}

	/**
	 * Tests that the toolbar button is left out when the palette is not available.
	 *
	 * @ticket 66642
	 */
	public function test_admin_bar_button_requires_loader(): void {
		$this->assertFalse( $this->admin_bar_has_command_palette_button() );
	}
}
