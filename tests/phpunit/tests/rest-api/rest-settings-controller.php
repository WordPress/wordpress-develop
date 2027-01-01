<?php
/**
 * Unit tests covering WP_Test_REST_Settings_Controller functionality.
 *
 * @package WordPress
 * @subpackage REST API
 *
 * @group restapi
 */
class WP_Test_REST_Settings_Controller extends WP_Test_REST_Controller_Testcase {

	protected static $administrator;
	protected static $author;

	/**
	 * @var WP_REST_Settings_Controller
	 */
	private $endpoint;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$administrator = $factory->user->create(
			array(
				'role' => 'administrator',
			)
		);

		self::$author = $factory->user->create(
			array(
				'role' => 'author',
			)
		);
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$administrator );
		self::delete_user( self::$author );
	}

	public function set_up() {
		parent::set_up();
		$this->endpoint = new WP_REST_Settings_Controller();
	}

	public function tear_down() {
		$settings_to_unregister = array(
			'mycustomsetting',
			'mycustomsetting1',
			'mycustomsetting2',
			'mycustomarraysetting',
		);

		$registered_settings = get_registered_settings();

		foreach ( $settings_to_unregister as $setting ) {
			if ( isset( $registered_settings[ $setting ] ) ) {
				unregister_setting( 'somegroup', $setting );
			}
		}

		remove_filter( 'map_meta_cap', array( $this, 'deny_manage_privacy_options' ), 10 );

		parent::tear_down();
	}

	/**
	 * Maps `manage_privacy_options` to `do_not_allow`, as happens for a site
	 * administrator on multisite.
	 *
	 * @param string[] $caps Primitive capabilities required.
	 * @param string   $cap  Capability being checked.
	 * @return string[] Primitive capabilities required.
	 */
	public function deny_manage_privacy_options( $caps, $cap ) {
		if ( 'manage_privacy_options' === $cap ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	public function test_register_routes() {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/wp/v2/settings', $routes );
	}

	public function test_get_item() {
		/** Individual settings can't be gotten */
		wp_set_current_user( self::$administrator );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings/title' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * Settings endpoint does not support the context request parameter.
	 *
	 * @ticket 40538
	 */
	public function test_context_param() {
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 2, $data['endpoints'] );
		foreach ( $data['endpoints'] as $endpoint ) {
			$this->assertArrayNotHasKey( 'context', $endpoint['args'] );
		}
	}

	public function test_get_item_is_not_public_not_authenticated() {
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 401, $response->get_status() );
	}

	public function test_get_item_is_not_public_no_permission() {
		wp_set_current_user( self::$author );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_get_items() {
		wp_set_current_user( self::$administrator );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$actual   = array_keys( $data );

		$expected = array(
			'title',
			'description',
			'timezone',
			'date_format',
			'time_format',
			'site_logo',
			'start_of_week',
			'language',
			'use_smilies',
			'default_category',
			'default_post_format',
			'posts_per_page',
			'show_on_front',
			'page_on_front',
			'page_for_posts',
			'page_for_privacy_policy',
			'default_ping_status',
			'default_comment_status',
			'site_icon', // Registered in wp-includes/blocks/site-logo.php
		);

		if ( ! is_multisite() ) {
			$expected[] = 'url';
			$expected[] = 'email';
		}

		sort( $expected );
		sort( $actual );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $expected, $actual );
	}

	public function test_get_item_value_is_cast_to_type() {
		wp_set_current_user( self::$administrator );
		update_option( 'posts_per_page', 'invalid_number' ); // This is cast to (int) 1.
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, $data['posts_per_page'] );
	}

	public function test_get_item_with_custom_setting() {
		wp_set_current_user( self::$administrator );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'   => 'mycustomsettinginrest',
					'schema' => array(
						'enum'    => array( 'validvalue1', 'validvalue2' ),
						'default' => 'validvalue1',
					),
				),
				'type'         => 'string',
			)
		);

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey( 'mycustomsettinginrest', $data );
		$this->assertSame( 'validvalue1', $data['mycustomsettinginrest'] );

		update_option( 'mycustomsetting', 'validvalue2' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 'validvalue2', $data['mycustomsettinginrest'] );
	}

	public function test_get_item_with_custom_array_setting() {
		wp_set_current_user( self::$administrator );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'integer',
						),
					),
				),
				'type'         => 'array',
			)
		);

		// Array is cast to correct types.
		update_option( 'mycustomsetting', array( '1', '2' ) );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array( 1, 2 ), $data['mycustomsetting'] );

		// Empty array works as expected.
		update_option( 'mycustomsetting', array() );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array(), $data['mycustomsetting'] );

		// Invalid value.
		update_option( 'mycustomsetting', array( array( 1 ) ) );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertNull( $data['mycustomsetting'] );

		// No option value.
		delete_option( 'mycustomsetting' );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertNull( $data['mycustomsetting'] );
	}

	public function test_get_item_with_custom_object_setting() {
		wp_set_current_user( self::$administrator );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'schema' => array(
						'type'       => 'object',
						'properties' => array(
							'a' => array(
								'type' => 'integer',
							),
						),
					),
				),
				'type'         => 'object',
			)
		);

		// We have to re-register the route, as the args changes based off registered settings.
		rest_get_server()->override_by_default = true;
		$this->endpoint->register_routes();

		// Object is cast to correct types.
		update_option( 'mycustomsetting', array( 'a' => '1' ) );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array( 'a' => 1 ), $data['mycustomsetting'] );

		// Empty array works as expected.
		update_option( 'mycustomsetting', array() );
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array(), $data['mycustomsetting'] );

		// Invalid value.
		update_option(
			'mycustomsetting',
			array(
				'a' => 1,
				'b' => 2,
			)
		);
		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertNull( $data['mycustomsetting'] );
	}

	public function get_setting_custom_callback( $result, $name, $args ) {
		switch ( $name ) {
			case 'mycustomsetting1':
				return 'filtered1';
		}
		return $result;
	}

	public function test_get_item_with_filter() {
		wp_set_current_user( self::$administrator );

		add_filter( 'rest_pre_get_setting', array( $this, 'get_setting_custom_callback' ), 10, 3 );

		register_setting(
			'somegroup',
			'mycustomsetting1',
			array(
				'show_in_rest' => array(
					'name' => 'mycustomsettinginrest1',
				),
				'type'         => 'string',
			)
		);

		register_setting(
			'somegroup',
			'mycustomsetting2',
			array(
				'show_in_rest' => array(
					'name' => 'mycustomsettinginrest2',
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting1', 'unfiltered1' );
		update_option( 'mycustomsetting2', 'unfiltered2' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );

		$this->assertArrayHasKey( 'mycustomsettinginrest1', $data );
		$this->assertSame( 'unfiltered1', $data['mycustomsettinginrest1'] );

		$this->assertArrayHasKey( 'mycustomsettinginrest2', $data );
		$this->assertSame( 'unfiltered2', $data['mycustomsettinginrest2'] );

		remove_all_filters( 'rest_pre_get_setting' );
	}

	public function test_get_item_with_invalid_value_array_in_options() {
		wp_set_current_user( self::$administrator );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'   => 'mycustomsettinginrest',
					'schema' => array(
						'enum'    => array( 'validvalue1', 'validvalue2' ),
						'default' => 'validvalue1',
					),
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', array( 'A sneaky array!' ) );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertNull( $data['mycustomsettinginrest'] );
	}

	/**
	 * @ticket 48885
	 * @covers WP_REST_Settings_Controller::get_items
	 */
	public function test_get_item_with_read_permission_callbacks() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'                     => 'mycustomsettinginrest',
					'read_permission_callback' => '__return_true',
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', 'hello world' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertArrayHasKey( 'mycustomsettinginrest', $data );
		$this->assertSame( 'hello world', $data['mycustomsettinginrest'] );
	}


	/**
	 * @ticket 48885
	 * @covers WP_REST_Settings_Controller::get_item_permissions_check
	 */
	public function test_get_item_with_read_permission_permission() {
		wp_set_current_user( self::$administrator );
		$user = get_user_by( 'id', self::$administrator );
		$user->add_cap( 'custom_rest_cap' );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'                     => 'mycustomsettinginrest',
					'read_permission_callback' => function () {
						return current_user_can( 'custom_rest_cap' );
					},
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', 'hello world' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertArrayHasKey( 'mycustomsettinginrest', $data );
		$this->assertSame( 'hello world', $data['mycustomsettinginrest'] );
	}

	/**
	 * @ticket 48885
	 * @covers WP_REST_Settings_Controller::get_item_permissions_check
	 */
	public function test_get_item_with_read_permission_invalid_callbacks() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'                     => 'mycustomsettinginrest',
					'read_permission_callback' => 'invalid_callback',
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', 'hello world' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_forbidden', $response, 401 );
	}

	/**
	 * @ticket 48885
	 * @covers WP_REST_Settings_Controller::get_item_permissions_check
	 */
	public function test_get_item_with_read_permission_callbacks_return_false() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'                     => 'mycustomsettinginrest',
					'read_permission_callback' => '__return_false',
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', 'hello world' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_forbidden', $response, 401 );
	}

	/**
	 * @ticket 48885
	 * @covers WP_REST_Settings_Controller::update_item_permissions_check
	 */
	public function test_update_item_with_edit_permission_callbacks() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'                     => 'mycustomsettinginrest',
					'edit_permission_callback' => '__return_true',
					'read_permission_callback' => '__return_true',
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', 'hello world' );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsettinginrest', 'Updated value' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertArrayHasKey( 'mycustomsettinginrest', $data );
		$this->assertSame( 'Updated value', $data['mycustomsettinginrest'] );
	}

	/**
	 * @ticket 48885
	 * @covers WP_REST_Settings_Controller::update_item_permissions_check
	 */
	public function test_update_item_with_edit_permission_permission() {
		wp_set_current_user( self::$administrator );
		$user = get_user_by( 'id', self::$administrator );
		$user->add_cap( 'custom_rest_cap' );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'                     => 'mycustomsettinginrest',
					'edit_permission_callback' => function () {
						return current_user_can( 'custom_rest_cap' );
					},
					'read_permission_callback' => '__return_true',
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', 'hello world' );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsettinginrest', 'Updated value' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertArrayHasKey( 'mycustomsettinginrest', $data );
		$this->assertSame( 'Updated value', $data['mycustomsettinginrest'] );
	}

	/**
	 * @ticket 48885
	 * @covers WP_REST_Settings_Controller::update_item_permissions_check
	 */
	public function test_update_item_with_edit_permission_invalid_callbacks() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'                     => 'mycustomsettinginrest',
					'edit_permission_callback' => 'invalid_callback',
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', 'hello world' );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsettinginrest', 'Updated value' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_cannot_update', $response, 401 );
	}

	/**
	 * @ticket 48885
	 * @covers WP_REST_Settings_Controller::update_item_permissions_check
	 */
	public function test_update_item_with_edit_permission_callbacks_return_false() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'                     => 'mycustomsettinginrest',
					'edit_permission_callback' => '__return_false',
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', 'hello world' );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsettinginrest', 'Updated value' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_cannot_update', $response, 401 );
	}

	public function test_get_item_with_invalid_object_array_in_options() {
		wp_set_current_user( self::$administrator );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'name'   => 'mycustomsettinginrest',
					'schema' => array(
						'enum'    => array( 'validvalue1', 'validvalue2' ),
						'default' => 'validvalue1',
					),
				),
				'type'         => 'string',
			)
		);

		update_option( 'mycustomsetting', (object) array( 'A sneaky array!' ) );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertNull( $data['mycustomsettinginrest'] );
	}

	/**
	 * Settings has no create_item(); POST on the registered route updates.
	 *
	 * @ticket 66073
	 */
	public function test_create_item() {
		wp_set_current_user( self::$administrator );

		$route = '/wp/v2/settings';

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', $route ) );
		$this->assertSame( 200, $response->get_status() );

		$request = new WP_REST_Request( 'POST', $route );
		$request->set_param( 'title', 'Settings title via POST' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Settings title via POST', $data['title'] );
		$this->assertSame( get_option( 'blogname' ), $data['title'] );
	}

	public function test_update_item() {
		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'title', 'The new title!' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'The new title!', $data['title'] );
		$this->assertSame( get_option( 'blogname' ), $data['title'] );
	}

	public function test_update_item_privacy_policy_page() {
		wp_set_current_user( self::$administrator );
		if ( is_multisite() ) {
			grant_super_admin( self::$administrator );
		}
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'page_for_privacy_policy', $page_id );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $page_id, $data['page_for_privacy_policy'] );
		$this->assertSame( $page_id, (int) get_option( 'wp_page_for_privacy_policy' ) );
	}

	public function test_update_item_privacy_policy_page_without_capability() {
		wp_set_current_user( self::$administrator );
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $page_id );
		$other_page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		add_filter( 'map_meta_cap', array( $this, 'deny_manage_privacy_options' ), 10, 2 );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'page_for_privacy_policy', $other_page_id );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $page_id, $data['page_for_privacy_policy'], 'The response should still report the previous page.' );
		$this->assertSame( $page_id, (int) get_option( 'wp_page_for_privacy_policy' ), 'The option should not change.' );
	}

	public function update_setting_custom_callback( $result, $name, $value, $args ) {
		if ( 'title' === $name && 'The new title!' === $value ) {
			// Do not allow changing the title in this case.
			return true;
		}

		return false;
	}

	public function test_update_item_with_array() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'integer',
						),
					),
				),
				'type'         => 'array',
			)
		);

		// We have to re-register the route, as the args changes based off registered settings.
		rest_get_server()->override_by_default = true;
		$this->endpoint->register_routes();
		wp_set_current_user( self::$administrator );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsetting', array( '1', '2' ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array( 1, 2 ), $data['mycustomsetting'] );
		$this->assertSame( array( 1, 2 ), get_option( 'mycustomsetting' ) );

		// Setting an empty array.
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsetting', array() );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array(), $data['mycustomsetting'] );
		$this->assertSame( array(), get_option( 'mycustomsetting' ) );

		// Setting an invalid array.
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsetting', array( 'invalid' ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	public function test_update_item_with_nested_object() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'schema' => array(
						'type'       => 'object',
						'properties' => array(
							'a' => array(
								'type'       => 'object',
								'properties' => array(
									'b' => array(
										'type' => 'number',
									),
								),
							),
						),
					),
				),
				'type'         => 'object',
			)
		);

		// We have to re-register the route, as the args changes based off registered settings.
		rest_get_server()->override_by_default = true;
		$this->endpoint->register_routes();
		wp_set_current_user( self::$administrator );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param(
			'mycustomsetting',
			array(
				'a' => array(
					'b' => 1,
					'c' => 1,
				),
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	public function test_update_item_with_object() {
		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => array(
					'schema' => array(
						'type'       => 'object',
						'properties' => array(
							'a' => array(
								'type' => 'integer',
							),
						),
					),
				),
				'type'         => 'object',
			)
		);

		// We have to re-register the route, as the args changes based off registered settings.
		rest_get_server()->override_by_default = true;
		$this->endpoint->register_routes();
		wp_set_current_user( self::$administrator );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsetting', array( 'a' => 1 ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array( 'a' => 1 ), $data['mycustomsetting'] );
		$this->assertSame( array( 'a' => 1 ), get_option( 'mycustomsetting' ) );

		// Setting an empty object.
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsetting', array() );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( array(), $data['mycustomsetting'] );
		$this->assertSame( array(), get_option( 'mycustomsetting' ) );

		// Provide more keys.
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param(
			'mycustomsetting',
			array(
				'a' => 1,
				'b' => 2,
			)
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );

		// Setting an invalid object.
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsetting', array( 'a' => 'invalid' ) );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	public function test_update_item_with_filter() {
		wp_set_current_user( self::$administrator );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'title', 'The old title!' );
		$request->set_param( 'description', 'The old description!' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'The old title!', $data['title'] );
		$this->assertSame( 'The old description!', $data['description'] );
		$this->assertSame( get_option( 'blogname' ), $data['title'] );
		$this->assertSame( get_option( 'blogdescription' ), $data['description'] );

		add_filter( 'rest_pre_update_setting', array( $this, 'update_setting_custom_callback' ), 10, 4 );

		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'title', 'The new title!' );
		$request->set_param( 'description', 'The new description!' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'The old title!', $data['title'] );
		$this->assertSame( 'The new description!', $data['description'] );
		$this->assertSame( get_option( 'blogname' ), $data['title'] );
		$this->assertSame( get_option( 'blogdescription' ), $data['description'] );

		remove_all_filters( 'rest_pre_update_setting' );
	}

	public function test_update_item_with_invalid_type() {
		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'title', array( 'rendered' => 'This should fail.' ) );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	public function test_update_item_with_integer() {
		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'posts_per_page', 11 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
	}

	public function test_update_item_with_invalid_float_for_integer() {
		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'posts_per_page', 10.5 );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	/**
	 * Setting an item to "null" will essentially restore it to it's default value.
	 */
	public function test_update_item_with_null() {
		update_option( 'posts_per_page', 9 );

		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'posts_per_page', null );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 10, $data['posts_per_page'] );
	}

	/**
	 * A null value deletes the stored value of each setting that a new site gets a value for,
	 * and the response has that value as the default.
	 *
	 * @ticket 66901
	 *
	 * @dataProvider data_update_item_with_null_responds_with_the_default
	 *
	 * @param non-falsy-string $setting  The name of the setting, which is also the name of its option.
	 * @param mixed            $value    A value other than the default.
	 * @param mixed            $expected The default.
	 */
	public function test_update_item_with_null_responds_with_the_default( string $setting, $value, $expected ) {
		update_option( $setting, $value );

		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( $setting, null );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The update should succeed.' );
		$this->assertSame( $expected, $data[ $setting ], 'The response should have the default.' );
		$this->assertNull( get_option( $setting, null ), 'The stored value should be deleted.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ 0: non-falsy-string, 1: mixed, 2: mixed }>
	 */
	public static function data_update_item_with_null_responds_with_the_default(): array {
		return array(
			'date_format'            => array( 'date_format', 'Y-m-d', 'F j, Y' ),
			'time_format'            => array( 'time_format', 'H:i', 'g:i a' ),
			'start_of_week'          => array( 'start_of_week', 3, 1 ),
			'show_on_front'          => array( 'show_on_front', 'page', 'posts' ),
			'default_ping_status'    => array( 'default_ping_status', 'closed', 'open' ),
			'default_comment_status' => array( 'default_comment_status', 'closed', 'open' ),
		);
	}

	public function test_update_item_with_invalid_enum() {
		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'default_ping_status', 'open&closed' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
	}

	/**
	 * A value outside the ones a setting accepts is refused, and the setting keeps its value.
	 *
	 * @ticket 66804
	 *
	 * @dataProvider data_update_item_with_value_outside_schema
	 *
	 * @param non-falsy-string $setting The name of the setting, which is also the name of its option.
	 * @param mixed            $value   The value to send.
	 */
	public function test_update_item_with_value_outside_schema( string $setting, $value ) {
		$stored = get_option( $setting );

		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( $setting, $value );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_invalid_param', $response, 400 );
		$this->assertSame( $stored, get_option( $setting ), 'The setting should keep its stored value.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ 0: non-falsy-string, 1: mixed }>
	 */
	public static function data_update_item_with_value_outside_schema(): array {
		return array(
			'show_on_front that is not posts or page' => array( 'show_on_front', 'banana' ),
			'empty show_on_front'                     => array( 'show_on_front', '' ),
			'start_of_week below Sunday'              => array( 'start_of_week', -1 ),
			'start_of_week above Saturday'            => array( 'start_of_week', 7 ),
		);
	}

	/**
	 * The values a setting accepts are saved.
	 *
	 * @ticket 66804
	 *
	 * @dataProvider data_update_item_with_value_inside_schema
	 *
	 * @param non-falsy-string $setting The name of the setting.
	 * @param mixed            $value   The value to send.
	 */
	public function test_update_item_with_value_inside_schema( string $setting, $value ) {
		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( $setting, $value );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The update should succeed.' );
		$this->assertSame( $value, $data[ $setting ], 'The response should have the new value.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<non-falsy-string, array{ 0: non-falsy-string, 1: mixed }>
	 */
	public static function data_update_item_with_value_inside_schema(): array {
		return array(
			'show_on_front set to page'  => array( 'show_on_front', 'page' ),
			'show_on_front set to posts' => array( 'show_on_front', 'posts' ),
			'start_of_week on Sunday'    => array( 'start_of_week', 0 ),
			'start_of_week on Saturday'  => array( 'start_of_week', 6 ),
		);
	}

	public function test_update_item_with_invalid_stored_value_in_options() {
		wp_set_current_user( self::$administrator );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'show_in_rest' => true,
				'type'         => 'string',
			)
		);
		update_option( 'mycustomsetting', array( 'A sneaky array!' ) );

		wp_set_current_user( self::$administrator );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_param( 'mycustomsetting', null );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_invalid_stored_value', $response, 500 );
	}

	/**
	 * Settings route is not deletable; delete requests should not match a route.
	 *
	 * @ticket 66073
	 */
	public function test_delete_item() {
		wp_set_current_user( self::$administrator );

		$route = '/wp/v2/settings';

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', $route ) );
		$this->assertSame( 200, $response->get_status() );

		$request  = new WP_REST_Request( 'DELETE', $route );
		$response = rest_get_server()->dispatch( $request );

		$this->assertErrorResponse( 'rest_no_route', $response, 404 );
	}

	/**
	 * @doesNotPerformAssertions
	 */
	public function test_prepare_item() {
		// Controller does not implement prepare_item().
	}

	/**
	 * @ticket 40538
	 *
	 * @covers WP_REST_Settings_Controller::get_item_schema
	 */
	public function test_get_item_schema() {
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$properties = $data['schema']['properties'];
		$expected   = array(
			'title',
			'description',
			'timezone',
			'date_format',
			'time_format',
			'site_logo',
			'start_of_week',
			'language',
			'use_smilies',
			'default_category',
			'default_post_format',
			'posts_per_page',
			'show_on_front',
			'page_on_front',
			'page_for_posts',
			'page_for_privacy_policy',
			'default_ping_status',
			'default_comment_status',
			'site_icon',
		);

		if ( ! is_multisite() ) {
			$expected[] = 'url';
			$expected[] = 'email';
		}

		$this->assertSame( 'settings', $data['schema']['title'] );
		$this->assertSameSets( $expected, array_keys( $properties ) );
	}

	/**
	 * @ticket 42875
	 */
	public function test_register_setting_issues_doing_it_wrong_when_show_in_rest_is_true() {
		$this->setExpectedIncorrectUsage( 'register_setting' );

		register_setting(
			'somegroup',
			'mycustomarraysetting',
			array(
				'type'         => 'array',
				'show_in_rest' => true,
			)
		);
	}

	/**
	 * @ticket 42875
	 */
	public function test_register_setting_issues_doing_it_wrong_when_show_in_rest_omits_schema() {
		$this->setExpectedIncorrectUsage( 'register_setting' );

		register_setting(
			'somegroup',
			'mycustomarraysetting',
			array(
				'type'         => 'array',
				'show_in_rest' => array(
					'prepare_callback' => 'rest_sanitize_value_from_schema',
				),
			)
		);
	}

	/**
	 * @ticket 42875
	 */
	public function test_register_setting_issues_doing_it_wrong_when_show_in_rest_omits_schema_items() {
		$this->setExpectedIncorrectUsage( 'register_setting' );

		register_setting(
			'somegroup',
			'mycustomarraysetting',
			array(
				'type'         => 'array',
				'show_in_rest' => array(
					'schema' => array(
						'default' => array( 'Hi!' ),
					),
				),
			)
		);
	}

	/**
	 * @ticket 56493
	 */
	public function test_register_setting_with_custom_additional_properties_value() {
		wp_set_current_user( self::$administrator );

		register_setting(
			'somegroup',
			'mycustomsetting',
			array(
				'type'         => 'object',
				'show_in_rest' => array(
					'schema' => array(
						'type'                 => 'object',
						'properties'           => array(
							'test1' => array(
								'type' => 'string',
							),
						),
						'additionalProperties' => array(
							'type' => 'integer',
						),
					),
				),
			)
		);

		$data    = array(
			'mycustomsetting' => array(
				'test1' => 'my-string',
				'test2' => '2',
				'test3' => 3,
			),
		);
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->add_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $data ) );

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'my-string', $response->data['mycustomsetting']['test1'] );
		$this->assertSame( 2, $response->data['mycustomsetting']['test2'] );
		$this->assertSame( 3, $response->data['mycustomsetting']['test3'] );
	}

	/**
	 * @ticket 61023
	 */
	public function test_provides_setting_metadata_in_schema() {
		$request  = new WP_REST_Request( 'OPTIONS', '/wp/v2/settings' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$title    = $data['schema']['properties']['title'];

		$this->assertSame( 'string', $title['type'] );
		$this->assertSame( 'Title', $title['title'] );
		$this->assertSame( 'Site title.', $title['description'] );
		$this->assertNull( $title['default'] );
	}
}
