<?php
/**
 * Tests for wp_get_block_hooks_post_types and its use in the REST API.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 * @group restapi
 * @covers ::wp_get_block_hooks_post_types
 */
class Blocks_GetBlockHooksPostTypes_Test extends WP_Test_REST_TestCase {
	/**
	 * @var int
	 */
	protected static $admin_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public function set_up() {
		parent::set_up();

		register_post_type(
			'tests_editor',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor' ),
			)
		);
		register_post_type(
			'tests_no_editor',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title' ),
			)
		);
		register_block_type(
			'tests/hooked-block',
			array(
				'block_hooks' => array(
					'core/post-content' => 'last_child',
				),
			)
		);

		wp_set_current_user( self::$admin_id );

		// Build the server after registering the post types so their routes exist.
		global $wp_rest_server;
		$wp_rest_server = new Spy_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;

		unregister_block_type( 'tests/hooked-block' );
		unregister_post_type( 'tests_editor' );
		unregister_post_type( 'tests_no_editor' );

		parent::tear_down();
	}

	/**
	 * @ticket 67116
	 */
	public function test_includes_core_and_editor_post_types_only() {
		$post_types = wp_get_block_hooks_post_types();

		foreach ( array( 'post', 'page', 'wp_block', 'wp_navigation', 'tests_editor' ) as $post_type ) {
			$this->assertContains( $post_type, $post_types, "'$post_type' should be included." );
		}
		$this->assertNotContains( 'tests_no_editor', $post_types );
	}

	/**
	 * @ticket 67116
	 */
	public function test_rest_response_inserts_hooked_blocks_for_editor_post_type() {
		$post_id = self::factory()->post->create(
			array(
				'post_type'    => 'tests_editor',
				'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
			)
		);

		$data = $this->get_rest_data( 'tests_editor', $post_id );

		$this->assertStringContainsString( 'tests/hooked-block', $data['content']['raw'] );
	}

	/**
	 * @ticket 67116
	 */
	public function test_rest_block_hooks_post_types_filter_can_remove_post_type() {
		add_filter(
			'rest_block_hooks_post_types',
			static function ( $post_types ) {
				return array_diff( $post_types, array( 'tests_editor' ) );
			}
		);

		$post_id = self::factory()->post->create(
			array(
				'post_type'    => 'tests_editor',
				'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
			)
		);

		$data = $this->get_rest_data( 'tests_editor', $post_id );

		$this->assertStringNotContainsString( 'tests/hooked-block', $data['content']['raw'] );
	}

	/**
	 * @ticket 67116
	 */
	public function test_rest_update_saves_ignored_hooked_blocks_meta_for_editor_post_type() {
		$post_id = self::factory()->post->create( array( 'post_type' => 'tests_editor' ) );

		$request = new WP_REST_Request( 'POST', "/wp/v2/tests_editor/$post_id" );
		$request->set_param( 'content', '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains(
			'tests/hooked-block',
			json_decode( get_post_meta( $post_id, '_wp_ignored_hooked_blocks', true ), true )
		);
	}

	/**
	 * Returns the REST response data for a post in the edit context.
	 *
	 * @param string $rest_base Post type REST base.
	 * @param int    $post_id   Post ID.
	 * @return array Response data.
	 */
	private function get_rest_data( $rest_base, $post_id ) {
		$request = new WP_REST_Request( 'GET', "/wp/v2/$rest_base/$post_id" );
		$request->set_param( 'context', 'edit' );

		return rest_get_server()->dispatch( $request )->get_data();
	}
}
