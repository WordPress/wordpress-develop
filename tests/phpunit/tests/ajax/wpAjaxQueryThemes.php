<?php
/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Testing Ajax handler for querying themes to install.
 *
 * @group ajax
 *
 * @covers ::wp_ajax_query_themes
 */
class Tests_Ajax_wpAjaxQueryThemes extends WP_Ajax_UnitTestCase {

	/**
	 * Arguments passed to the themes_api filter.
	 *
	 * @var object|null
	 */
	private $api_args;

	public function set_up() {
		parent::set_up();

		$this->api_args = null;

		$this->_setRole( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}

		add_filter( 'themes_api', array( $this, 'filter_themes_api' ), 10, 3 );
	}

	/**
	 * Short-circuits the WordPress.org API request with a single fake theme.
	 *
	 * @param false|object|array $result Result to return.
	 * @param string             $action API action.
	 * @param object             $args   Request arguments.
	 * @return object Fake API response.
	 */
	public function filter_themes_api( $result, $action, $args ) {
		$this->api_args = $args;

		return (object) array(
			'info'   => array(
				'page'    => 1,
				'pages'   => 1,
				'results' => 1,
			),
			'themes' => array(
				(object) array(
					'name'           => 'Test Theme',
					'slug'           => 'test-theme-67061',
					'version'        => '1.0',
					'description'    => '<p>Allowed paragraph</p> <b>Disallowed bold</b>',
					'author'         => array( 'display_name' => 'Tester' ),
					'preview_url'    => 'https://example.org/preview',
					'screenshot_url' => '',
					'rating'         => 0,
					'num_ratings'    => 0,
					'homepage'       => '',
					'requires'       => '',
					'requires_php'   => '',
				),
			),
		);
	}

	/**
	 * Makes the query-themes request and returns the decoded response.
	 *
	 * @return array Decoded JSON response.
	 */
	private function query_themes() {
		// _handleAjax() rebuilds $_REQUEST from $_POST and $_GET.
		$_POST['request'] = array( 'browse' => 'popular' );

		try {
			$this->_handleAjax( 'query-themes' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}

	/**
	 * @ticket 67061
	 */
	public function test_should_not_pass_null_context_to_kses_allowed_html_filter() {
		$contexts = array();

		add_filter(
			'wp_kses_allowed_html',
			static function ( $html, $context ) use ( &$contexts ) {
				$contexts[] = $context;
				return $html;
			},
			10,
			2
		);

		$response = $this->query_themes();

		$this->assertTrue( $response['success'] );
		$this->assertContainsOnly( 'string', $contexts, true, 'The filter context should always be a string.' );
	}

	/**
	 * @ticket 67061
	 */
	public function test_should_filter_description_with_theme_allowed_tags() {
		$response = $this->query_themes();

		$this->assertSame(
			'<p>Allowed paragraph</p> Disallowed bold',
			$response['data']['themes'][0]['description']
		);
	}

	/**
	 * @ticket 67061
	 */
	public function test_should_request_default_theme_fields() {
		$this->query_themes();

		$this->assertIsObject( $this->api_args, 'The themes_api filter should receive the request arguments.' );
		$this->assertSame( 'popular', $this->api_args->browse, 'The request arguments should reach the handler.' );
		$this->assertArrayHasKey( 'description', $this->api_args->fields, 'The default theme fields should be requested.' );
		$this->assertTrue( $this->api_args->fields['description'] );
		$this->assertArrayHasKey( 'reviews_url', $this->api_args->fields );
	}
}
