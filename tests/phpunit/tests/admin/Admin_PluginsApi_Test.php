<?php

/**
 * @group admin
 *
 * @covers ::plugins_api
 */
class Admin_PluginsApi_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	}

	/**
	 * Tests that the search term is sent to the API unchanged.
	 *
	 * @dataProvider data_search_terms
	 *
	 * @param string $search The search term.
	 */
	public function test_should_send_the_search_term_unchanged( $search ) {
		$query = $this->get_api_request_query(
			array(
				'search'   => $search,
				'per_page' => 10,
			)
		);

		$this->assertSame( $search, $query['request']['search'], 'The search term should not be changed.' );
		$this->assertSame( '10', $query['request']['per_page'], 'The arguments after the search term should not be lost.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_search_terms(): array {
		return array(
			'an ampersand' => array( 'tabs & accordion' ),
			'a hash'       => array( 'image#' ),
		);
	}

	/**
	 * Tests that boolean arguments are sent as "0" and "1".
	 */
	public function test_should_send_boolean_arguments_as_zero_and_one() {
		$query = $this->get_api_request_query(
			array(
				'fields' => array(
					'icons'             => true,
					'short_description' => false,
				),
			)
		);

		$this->assertSame( '1', $query['request']['fields']['icons'] );
		$this->assertSame( '0', $query['request']['fields']['short_description'] );
	}

	/**
	 * Calls plugins_api() and returns the query arguments of the API request.
	 *
	 * @param array $args Plugin API arguments.
	 * @return array The query arguments of the API request.
	 */
	private function get_api_request_query( array $args ) {
		$request_url = '';

		add_filter(
			'pre_http_request',
			static function ( $response, $parsed_args, $url ) use ( &$request_url ) {
				$request_url = $url;

				return array(
					'headers'  => array(),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'body'     => wp_json_encode(
						array(
							'info'    => array( 'results' => 0 ),
							'plugins' => array(),
						)
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);

		plugins_api( 'query_plugins', $args );

		parse_str( (string) wp_parse_url( $request_url, PHP_URL_QUERY ), $query );

		return $query;
	}
}
