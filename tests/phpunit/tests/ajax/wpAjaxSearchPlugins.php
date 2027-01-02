<?php
/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Testing the Ajax handler for searching installed plugins.
 *
 * @group ajax
 * @group plugins
 *
 * @covers ::wp_ajax_search_plugins
 */
class Tests_Ajax_wpAjaxSearchPlugins extends WP_Ajax_UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * The static properties of WP_Plugin_Dependencies that the tests change.
	 *
	 * @var string[]
	 */
	private static $static_properties = array(
		'plugins',
		'plugin_dirnames',
		'dependencies',
		'dependency_slugs',
		'dependent_slugs',
		'dependency_api_data',
		'dependency_filepaths',
		'circular_dependencies_slugs',
		'initialized',
	);

	/**
	 * The original values of the static properties.
	 *
	 * @var array
	 */
	private $original_properties = array();

	/**
	 * Original global $pagenow value.
	 *
	 * @var string
	 */
	private $original_pagenow;

	/**
	 * Sets up the administrator user.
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
	 * Saves static properties and $pagenow before each test.
	 */
	public function set_up() {
		parent::set_up();

		$this->original_pagenow = $GLOBALS['pagenow'];

		foreach ( self::$static_properties as $property ) {
			$this->original_properties[ $property ] = $this->get_property( $property );
		}
	}

	/**
	 * Restores static properties, transients, and $pagenow after each test.
	 */
	public function tear_down() {
		foreach ( self::$static_properties as $property ) {
			$this->set_property( $property, $this->original_properties[ $property ] );
		}

		delete_site_transient( 'wp_plugin_dependencies_plugin_data' );
		delete_site_transient( 'wp_plugin_dependencies_plugin_timeout_dependency-slug' );
		$GLOBALS['pagenow'] = $this->original_pagenow;

		parent::tear_down();
	}

	/**
	 * Gets a static property from WP_Plugin_Dependencies.
	 *
	 * @param string $property Property name.
	 * @return mixed Property value.
	 */
	private function get_property( $property ) {
		$reflection = new ReflectionProperty( WP_Plugin_Dependencies::class, $property );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		return $reflection->getValue();
	}

	/**
	 * Sets a static property on WP_Plugin_Dependencies.
	 *
	 * @param string $property Property name.
	 * @param mixed  $value    Property value.
	 */
	private function set_property( $property, $value ) {
		$reflection = new ReflectionProperty( WP_Plugin_Dependencies::class, $property );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}

		$reflection->setValue( null, $value );
	}

	/**
	 * Tests that searching plugins via Ajax preserves dependency names and View details links.
	 *
	 * @ticket 67154
	 */
	public function test_search_plugins_preserves_dependency_name_and_link() {
		wp_set_current_user( self::$admin_id );
		$GLOBALS['pagenow'] = 'admin-ajax.php';

		$plugins = array(
			'dependent-plugin/dependent-plugin.php' => array(
				'Name'            => 'Dependent Plugin',
				'Title'           => 'Dependent Plugin',
				'Description'     => '',
				'Author'          => '',
				'AuthorURI'       => '',
				'PluginURI'       => '',
				'TextDomain'      => '',
				'Network'         => false,
				'slug'            => 'dependent-plugin',
				'Version'         => '1.0.0',
				'RequiresPlugins' => 'dependency-slug',
			),
		);

		$this->set_property( 'plugins', $plugins );
		$this->set_property( 'plugin_dirnames', null );
		$this->set_property( 'dependencies', null );
		$this->set_property( 'dependency_slugs', null );
		$this->set_property( 'dependent_slugs', null );
		$this->set_property( 'dependency_api_data', null );
		$this->set_property( 'dependency_filepaths', null );
		$this->set_property( 'circular_dependencies_slugs', null );
		$this->set_property( 'initialized', false );

		set_site_transient( 'wp_plugin_dependencies_plugin_timeout_dependency-slug', true, 12 * HOUR_IN_SECONDS );
		set_site_transient(
			'wp_plugin_dependencies_plugin_data',
			array(
				'dependency-slug' => array(
					'name'         => 'Dependency Plugin',
					'Name'         => 'Dependency Plugin',
					'slug'         => 'dependency-slug',
					'version'      => '1.0.0',
					'last_updated' => '2026-01-01',
				),
			)
		);

		$filter_plugins = static function () use ( $plugins ) {
			return $plugins;
		};
		add_filter( 'all_plugins', $filter_plugins );

		$GLOBALS['status'] = 'all';
		$GLOBALS['page']   = 1;
		$GLOBALS['totals'] = array();

		$_POST = array(
			'_ajax_nonce' => wp_create_nonce( 'updates' ),
			'action'      => 'search-plugins',
			'pagenow'     => is_multisite() ? 'plugins-network' : 'plugins',
			's'           => 'Dependent',
		);

		try {
			$this->_handleAjax( 'search-plugins' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		remove_filter( 'all_plugins', $filter_plugins );

		$response = json_decode( $this->_last_response, true );

		$this->assertTrue( $response['success'] );
		$this->assertStringContainsString( 'open-plugin-details-modal', $response['data']['items'] );
		$this->assertStringContainsString( '>Dependency Plugin</a>', $response['data']['items'] );
	}
}
