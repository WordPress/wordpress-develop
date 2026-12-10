<?php

/**
 * @group admin
 *
 * @covers ::themes_api
 */
class Admin_ThemesApi_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/theme.php';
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
			'an ampersand' => array( 'food & drink' ),
			'a hash'       => array( 'dark#' ),
		);
	}

	/**
	 * Calls themes_api() and returns the query arguments of the API request.
	 *
	 * @param array $args Theme API arguments.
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
							'info'   => array( 'results' => 0 ),
							'themes' => array(),
						)
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);

		themes_api( 'query_themes', $args );

		parse_str( (string) wp_parse_url( $request_url, PHP_URL_QUERY ), $query );

		return $query;
	}
}
