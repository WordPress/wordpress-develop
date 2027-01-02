<?php

/**
 * @group comment
 * @covers ::discover_pingback_server_uri
 */
class Comment_DiscoverPingbackServerUri_Test extends WP_UnitTestCase {

	/**
	 * Queued responses, returned in order by the mocked HTTP API.
	 *
	 * @var array[]
	 */
	protected $responses = array();

	/**
	 * Number of requests that reached the mocked HTTP API.
	 *
	 * @var int
	 */
	protected $request_count = 0;

	public function set_up() {
		parent::set_up();

		add_filter( 'pre_http_request', array( $this, 'mock_request' ) );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_request' ) );
		parent::tear_down();
	}

	public function mock_request() {
		++$this->request_count;

		return array_shift( $this->responses );
	}

	/**
	 * @ticket 23915
	 */
	public function test_returns_first_value_of_repeated_x_pingback_header() {
		$this->responses[] = array(
			'headers'  => array(
				'X-Pingback' => array( 'https://example.org/xmlrpc.php', 'https://example.org/other.php' ),
			),
			'body'     => '',
			'response' => array( 'code' => 200 ),
		);

		$this->assertSame( 'https://example.org/xmlrpc.php', discover_pingback_server_uri( 'https://example.org/post/' ) );
	}

	/**
	 * @ticket 23915
	 */
	public function test_returns_x_pingback_header_when_sent_once() {
		$this->responses[] = array(
			'headers'  => array( 'X-Pingback' => 'https://example.org/xmlrpc.php' ),
			'body'     => '',
			'response' => array( 'code' => 200 ),
		);

		$this->assertSame( 'https://example.org/xmlrpc.php', discover_pingback_server_uri( 'https://example.org/post/' ) );
	}

	/**
	 * @ticket 23915
	 */
	public function test_does_not_fetch_body_when_repeated_content_type_header_includes_binary_type() {
		$this->responses[] = array(
			'headers'  => array(
				'Content-Type' => array( 'text/html', 'image/png' ),
			),
			'body'     => '',
			'response' => array( 'code' => 200 ),
		);

		$this->assertFalse( discover_pingback_server_uri( 'https://example.org/post/' ) );
		$this->assertSame( 1, $this->request_count, 'Only the HEAD request should be made.' );
	}

	/**
	 * @ticket 23915
	 */
	public function test_finds_pingback_link_when_content_type_header_is_repeated() {
		$this->responses[] = array(
			'headers'  => array(
				'Content-Type' => array( 'text/html; charset=UTF-8', 'text/html' ),
			),
			'body'     => '',
			'response' => array( 'code' => 200 ),
		);
		$this->responses[] = array(
			'headers'  => array(),
			'body'     => '<link rel="pingback" href="https://example.org/xmlrpc.php" />',
			'response' => array( 'code' => 200 ),
		);

		$this->assertSame( 'https://example.org/xmlrpc.php', discover_pingback_server_uri( 'https://example.org/post/' ) );
	}
}
