<?php

/**
 * Tests for wp-includes/template-loader.php.
 *
 * @group template
 * @coversNothing
 */
class Template_TemplateLoader_Test extends WP_UnitTestCase {

	/**
	 * Original value of `$_SERVER['REQUEST_METHOD']`.
	 *
	 * @var string|null
	 */
	private $original_request_method;

	public function set_up() {
		parent::set_up();

		$this->original_request_method = $_SERVER['REQUEST_METHOD'] ?? null;

		add_filter( 'wp_using_themes', '__return_false' );
	}

	public function tear_down() {
		if ( null === $this->original_request_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->original_request_method;
		}

		parent::tear_down();
	}

	/**
	 * Requires the template loader on a robots.txt request, which returns early.
	 *
	 * @return MockAction The action that records `do_robots` calls.
	 */
	private function load_template_loader_for_robots_request(): MockAction {
		$do_robots = new MockAction();

		remove_all_actions( 'do_robots' );
		add_action( 'do_robots', array( $do_robots, 'action' ) );

		$this->go_to( home_url( '/?robots=1' ) );

		require ABSPATH . WPINC . '/template-loader.php';

		return $do_robots;
	}

	/**
	 * @ticket 58263
	 */
	public function test_should_not_warn_when_request_method_is_missing() {
		unset( $_SERVER['REQUEST_METHOD'] );

		$do_robots = $this->load_template_loader_for_robots_request();

		$this->assertSame( 1, $do_robots->get_call_count() );
	}

	/**
	 * @ticket 58263
	 */
	public function test_should_not_apply_exit_on_http_head_filter_when_request_method_is_missing() {
		unset( $_SERVER['REQUEST_METHOD'] );

		$exit_on_http_head = new MockAction();
		add_filter( 'exit_on_http_head', array( $exit_on_http_head, 'filter' ) );

		$this->load_template_loader_for_robots_request();

		$this->assertSame( 0, $exit_on_http_head->get_call_count() );
	}

	/**
	 * @ticket 58263
	 */
	public function test_should_continue_loading_for_get_requests() {
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$do_robots = $this->load_template_loader_for_robots_request();

		$this->assertSame( 1, $do_robots->get_call_count() );
	}
}
