<?php
/**
 * Tests for wp_remote_request_multiple(), wp_safe_remote_request_multiple() and WP_Http::request_multiple().
 *
 * @group http
 *
 * @covers ::wp_remote_request_multiple
 * @covers ::wp_safe_remote_request_multiple
 * @covers WP_Http::request_multiple
 */
class Http_WpRemoteRequestMultiple_Test extends WP_UnitTestCase {

	/**
	 * URL of a script that redirects as many times as requested.
	 */
	const REDIRECTION_SCRIPT = 'http://api.wordpress.org/core/tests/1.0/redirection.php';

	/**
	 * URL of a file that is served with a direct 200 response.
	 */
	const FILE_URL = 'https://s.w.org/screenshots/3.9/dashboard.png';

	/**
	 * @ticket 37459
	 */
	public function test_should_return_an_empty_array_when_there_are_no_requests() {
		$this->assertSame( array(), wp_remote_request_multiple( array() ) );
	}

	/**
	 * @ticket 37459
	 */
	public function test_should_key_and_order_the_responses_like_the_requests() {
		$this->allow_requests_rejected_before_sending();
		add_filter( 'pre_http_request', array( $this, 'short_circuit_example_org' ), 10, 3 );

		$responses = wp_remote_request_multiple(
			array(
				'first'  => 'https://example.org/first',
				// This request is not short-circuited and is answered after the others, but must keep its place.
				'second' => 'ssl://example.org/second',
				7        => array( 'url' => 'https://example.org/third' ),
				'fourth' => array(
					'url'  => 'https://example.org/fourth',
					'args' => array( 'method' => 'POST' ),
				),
			)
		);

		$this->assertSame( array( 'first', 'second', 7, 'fourth' ), array_keys( $responses ), 'The responses should be keyed and ordered like the requests.' );
		$this->assertSame( 'https://example.org/first', wp_remote_retrieve_response_message( $responses['first'] ) );
		$this->assertWPError( $responses['second'] );
		$this->assertSame( 'https://example.org/third', wp_remote_retrieve_response_message( $responses[7] ) );
		$this->assertSame( 'https://example.org/fourth', wp_remote_retrieve_response_message( $responses['fourth'] ) );
	}

	/**
	 * @ticket 37459
	 */
	public function test_should_filter_each_request_individually() {
		$methods = array();

		add_filter(
			'http_request_args',
			static function ( $parsed_args, $url ) use ( &$methods ) {
				$methods[ $url ] = $parsed_args['method'];
				return $parsed_args;
			},
			10,
			2
		);
		add_filter( 'pre_http_request', array( $this, 'short_circuit_example_org' ), 10, 3 );

		wp_remote_request_multiple(
			array(
				'https://example.org/get',
				array(
					'url'  => 'https://example.org/post',
					'args' => array( 'method' => 'POST' ),
				),
				array(
					'url'  => 'https://example.org/head',
					'args' => 'method=HEAD',
				),
			)
		);

		$this->assertSame(
			array(
				'https://example.org/get'  => 'GET',
				'https://example.org/post' => 'POST',
				'https://example.org/head' => 'HEAD',
			),
			$methods
		);
	}

	/**
	 * @ticket 37459
	 */
	public function test_should_perform_each_request_in_full() {
		$blocking = null;

		// A filter must not turn blocking off again either.
		add_filter(
			'http_request_args',
			static function ( $parsed_args ) {
				$parsed_args['blocking'] = false;

				return $parsed_args;
			}
		);

		add_filter(
			'pre_http_request',
			static function ( $response, $parsed_args ) use ( &$blocking ) {
				$blocking = $parsed_args['blocking'];

				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			},
			10,
			2
		);

		wp_remote_request_multiple(
			array(
				array(
					'url'  => 'https://example.org/',
					'args' => array( 'blocking' => false ),
				),
			)
		);

		$this->assertTrue( $blocking, 'Batched requests should always be blocking.' );
	}

	/**
	 * @ticket 37459
	 */
	public function test_should_return_a_null_short_circuit_value_as_is() {
		add_filter( 'pre_http_request', '__return_null' );

		$responses = wp_remote_request_multiple( array( 'first' => 'https://example.org/first' ) );

		$this->assertSame( array( 'first' => null ), $responses, 'A null short-circuit value should be returned like any other.' );
		$this->assertNull( wp_remote_request( 'https://example.org/first' ), 'A single request should still return a null short-circuit value as is.' );
	}

	/**
	 * @ticket 37459
	 */
	public function test_should_return_a_wp_error_for_a_request_that_cannot_be_prepared() {
		$this->allow_requests_rejected_before_sending();
		add_filter( 'pre_http_request', array( $this, 'short_circuit_example_org' ), 10, 3 );

		$responses = wp_remote_request_multiple(
			array(
				'valid'   => 'https://example.org/',
				'invalid' => 'not a url',
				'missing' => array( 'args' => array( 'method' => 'POST' ) ),
			)
		);

		$this->assertSame( 200, wp_remote_retrieve_response_code( $responses['valid'] ) );
		$this->assertWPError( $responses['invalid'] );
		$this->assertSame( 'http_request_failed', $responses['invalid']->get_error_code() );
		$this->assertWPError( $responses['missing'] );
		$this->assertSame( 'http_request_failed', $responses['missing']->get_error_code() );
	}

	/**
	 * @ticket 37459
	 */
	public function test_should_return_a_wp_error_for_a_request_the_requests_library_rejects() {
		$this->allow_requests_rejected_before_sending();

		$responses = wp_remote_request_multiple( array( 'ssl' => 'ssl://example.org/' ) );

		$this->assertWPError( $responses['ssl'] );
		$this->assertSame( 'http_request_failed', $responses['ssl']->get_error_code() );
		$this->assertSame( 'Only HTTP(S) requests are handled.', $responses['ssl']->get_error_message() );
	}

	/**
	 * @ticket 37459
	 */
	public function test_safe_variant_should_reject_unsafe_urls_for_every_request() {
		$reject_unsafe_urls = array();

		add_filter(
			'http_request_args',
			static function ( $parsed_args, $url ) use ( &$reject_unsafe_urls ) {
				$reject_unsafe_urls[ $url ] = $parsed_args['reject_unsafe_urls'];
				return $parsed_args;
			},
			10,
			2
		);
		add_filter( 'pre_http_request', array( $this, 'short_circuit_example_org' ), 10, 3 );

		$responses = wp_safe_remote_request_multiple(
			array(
				'https://example.org/string',
				array( 'url' => 'https://example.org/no-args' ),
				array(
					'url'  => 'https://example.org/string-args',
					'args' => 'method=HEAD',
				),
				array(
					'url'  => 'https://example.org/array-args',
					'args' => array( 'reject_unsafe_urls' => false ),
				),
			)
		);

		$this->assertSame(
			array(
				'https://example.org/string'      => true,
				'https://example.org/no-args'     => true,
				'https://example.org/string-args' => true,
				'https://example.org/array-args'  => true,
			),
			$reject_unsafe_urls
		);

		foreach ( $responses as $response ) {
			$this->assertSame( 200, wp_remote_retrieve_response_code( $response ) );
		}
	}

	/**
	 * @ticket 37459
	 * @group external-http
	 */
	public function test_should_send_the_requests_and_return_their_responses() {
		$file = $this->temp_filename();

		$responses = wp_remote_request_multiple(
			array(
				'redirected'   => array(
					'url'  => self::REDIRECTION_SCRIPT . '?code=301&rt=2',
					'args' => array( 'redirection' => 5 ),
				),
				'not_followed' => array(
					'url'  => self::REDIRECTION_SCRIPT . '?code=302&rt=1',
					'args' => array( 'redirection' => 0 ),
				),
				'head'         => array(
					'url'  => self::FILE_URL,
					'args' => array( 'method' => 'HEAD' ),
				),
				'stream'       => array(
					'url'  => self::FILE_URL,
					'args' => array(
						'stream'   => true,
						'filename' => $file,
						'timeout'  => 30,
					),
				),
			)
		);

		foreach ( $responses as $response ) {
			$this->skipTestOnTimeout( $response );
		}

		$this->assertSame( array( 'redirected', 'not_followed', 'head', 'stream' ), array_keys( $responses ) );

		$this->assertNotWPError( $responses['redirected'] );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $responses['redirected'] ) );

		$this->assertNotWPError( $responses['not_followed'] );
		$this->assertSame( 302, wp_remote_retrieve_response_code( $responses['not_followed'] ) );

		$this->assertNotWPError( $responses['head'] );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $responses['head'] ) );
		$this->assertSame( 'image/png', wp_remote_retrieve_header( $responses['head'], 'Content-Type' ) );
		$this->assertSame( '', wp_remote_retrieve_body( $responses['head'] ) );

		$this->assertNotWPError( $responses['stream'] );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $responses['stream'] ) );
		$this->assertSame( $file, $responses['stream']['filename'] );
		$this->assertSame( 153204, filesize( $file ) );

		unlink( $file );
	}

	/**
	 * @ticket 37459
	 * @group external-http
	 */
	public function test_should_process_each_response_individually() {
		$filtered = array();
		$debugged = array();

		add_filter(
			'http_response',
			static function ( $response, $parsed_args, $url ) use ( &$filtered ) {
				$filtered[] = $url;
				return $response;
			},
			10,
			3
		);
		add_action(
			'http_api_debug',
			static function ( $response, $context, $transport, $parsed_args, $url ) use ( &$debugged ): void {
				$debugged[] = $url;
			},
			10,
			5
		);

		$requests  = $this->get_head_requests( 2 );
		$responses = wp_remote_request_multiple( $requests );

		foreach ( $responses as $response ) {
			$this->skipTestOnTimeout( $response );
		}

		$urls = wp_list_pluck( $requests, 'url' );

		$this->assertSame( $urls, $filtered, "The 'http_response' filter should be applied to each response." );
		$this->assertSame( $urls, $debugged, "The 'http_api_debug' action should fire for each response." );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_HTTP_Requests_Hooks::dispatch
	 */
	public function test_should_fire_the_requests_before_request_hook_for_each_batched_request() {
		$this->allow_requests_rejected_before_sending();

		$urls = array();

		add_action(
			'requests-requests.before_request',
			static function ( &$url ) use ( &$urls ): void {
				$urls[] = $url;
				// Rewrite the URL so that the Requests library rejects it before anything is sent.
				$url = str_replace( 'https://', 'ftp://', $url );
			}
		);

		$responses = wp_remote_request_multiple(
			array(
				'first'  => 'https://example.org/first',
				'second' => 'https://example.org/second',
			)
		);

		$this->assertSame( array( 'https://example.org/first', 'https://example.org/second' ), $urls, 'The hook should fire once for each request.' );

		foreach ( $responses as $response ) {
			$this->assertWPError( $response );
			$this->assertSame( 'Only HTTP(S) requests are handled.', $response->get_error_message() );
		}
	}

	/**
	 * @ticket 37459
	 */
	public function test_should_not_send_the_requests_again_when_the_batch_fails() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();

		$count = 0;

		add_action(
			'http_api_curl',
			static function () use ( &$count ): void {
				++$count;
			}
		);
		// Make the batch fail before the transfers start, so that nothing leaves the process.
		add_action(
			'requests-curl.before_multi_exec',
			static function (): void {
				throw new WpOrg\Requests\Exception( 'Batch failed.', 'test' );
			}
		);

		$responses = wp_remote_request_multiple(
			array(
				'first'  => 'https://example.org/first',
				'second' => array(
					'url'  => 'https://example.org/second',
					'args' => array( 'method' => 'POST' ),
				),
			)
		);

		$this->assertSame( 2, $count, 'Each request should only be prepared for sending once.' );

		foreach ( $responses as $response ) {
			$this->assertWPError( $response );
			$this->assertSame( 'http_request_failed', $response->get_error_code() );
			$this->assertSame( 'Batch failed.', $response->get_error_message() );
		}
	}

	/**
	 * @ticket 37459
	 * @group external-http
	 */
	public function test_should_send_the_other_requests_when_one_cannot_be_batched() {
		$responses = wp_remote_request_multiple(
			array(
				'ssl'  => 'ssl://example.org/',
				'head' => array(
					'url'  => self::FILE_URL,
					'args' => array( 'method' => 'HEAD' ),
				),
			)
		);

		$this->skipTestOnTimeout( $responses['head'] );

		$this->assertWPError( $responses['ssl'] );
		$this->assertNotWPError( $responses['head'] );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $responses['head'] ) );
	}

	/**
	 * @ticket 37459
	 * @group external-http
	 *
	 * @covers WP_HTTP_Requests_Hooks::dispatch
	 */
	public function test_should_fire_http_api_curl_for_each_batched_request() {
		$this->skip_without_curl();

		$count = 0;

		add_action(
			'http_api_curl',
			static function () use ( &$count ): void {
				++$count;
			}
		);

		$responses = wp_remote_request_multiple( $this->get_head_requests( 2 ) );

		foreach ( $responses as $response ) {
			$this->skipTestOnTimeout( $response );
		}

		$this->assertSame( 2, $count );
	}

	/**
	 * @ticket 37459
	 * @group external-http
	 */
	public function test_should_send_at_most_concurrency_requests_at_once() {
		$this->skip_without_curl();

		$batches = 0;

		add_action(
			'requests-curl.before_multi_exec',
			static function () use ( &$batches ): void {
				++$batches;
			}
		);

		$responses = wp_remote_request_multiple( $this->get_head_requests( 3 ), array( 'concurrency' => 2 ) );

		foreach ( $responses as $response ) {
			$this->skipTestOnTimeout( $response );
		}

		$this->assertSame( 2, $batches );
	}

	/**
	 * @ticket 37459
	 * @group external-http
	 */
	public function test_should_apply_the_concurrency_filter() {
		$this->skip_without_curl();

		$batches = 0;

		add_action(
			'requests-curl.before_multi_exec',
			static function () use ( &$batches ): void {
				++$batches;
			}
		);
		add_filter(
			'http_request_multiple_concurrency',
			static function () {
				return 1;
			}
		);

		$responses = wp_remote_request_multiple( $this->get_head_requests( 3 ) );

		foreach ( $responses as $response ) {
			$this->skipTestOnTimeout( $response );
		}

		$this->assertSame( 3, $batches );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_send_the_cookies_of_batched_requests() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();

		$headers = array();

		add_action(
			'requests-requests.before_request',
			static function ( $url, $request_headers ) use ( &$headers ): void {
				$headers[ $url ] = $request_headers;
			},
			10,
			2
		);
		$this->fail_batches_before_sending();

		wp_remote_request_multiple(
			array(
				array(
					'url'  => 'https://example.org/first',
					'args' => array( 'cookies' => array( 'flavor' => 'oatmeal' ) ),
				),
				'https://example.org/second',
			)
		);

		$this->assertSame( 'flavor=oatmeal', $headers['https://example.org/first']['Cookie'] ?? null, 'The cookies of the request should be sent.' );
		$this->assertArrayNotHasKey( 'Cookie', $headers['https://example.org/second'], 'A request without cookies should not send any.' );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_fire_curl_before_send_once_for_each_batched_request() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();

		$count = 0;

		// The proxy settings are applied to cURL handles through this hook.
		add_action(
			'requests-curl.before_send',
			static function () use ( &$count ): void {
				++$count;
			}
		);
		$this->fail_batches_before_sending();

		wp_remote_request_multiple( array( 'https://example.org/first', 'https://example.org/second' ) );

		$this->assertSame( 2, $count );
	}

	/**
	 * @ticket 37459
	 *
	 * @group external-http
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_return_the_same_error_as_a_single_request_for_a_curl_error() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();

		// Nothing listens on port 1, so the connection is refused without leaving the machine.
		$url = 'http://127.0.0.1:1/';

		$single    = wp_remote_get( $url );
		$responses = wp_remote_request_multiple( array( $url ) );

		$this->assertWPError( $single );
		$this->assertWPError( $responses[0] );
		// The messages end with the time the connection attempt took, which may differ.
		$this->assertMatchesRegularExpression( '/^cURL error 7: /', $single->get_error_message() );
		$this->assertMatchesRegularExpression( '/^cURL error 7: /', $responses[0]->get_error_message() );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_return_a_wp_error_when_the_stream_file_cannot_be_opened() {
		$this->allow_requests_rejected_before_sending();

		// A directory cannot be opened as a file.
		$directory = get_temp_dir() . 'request-multiple-' . uniqid();
		mkdir( $directory );

		$args = array(
			'stream'   => true,
			'filename' => $directory,
		);

		$responses = wp_remote_request_multiple(
			array(
				array(
					'url'  => 'http://127.0.0.1:1/',
					'args' => $args,
				),
			)
		);

		rmdir( $directory );

		$this->assertWPError( $responses[0] );
		$this->assertSame( 'http_request_failed', $responses[0]->get_error_code() );
		$this->assertStringContainsString( 'fopen(', $responses[0]->get_error_message() );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_not_stream_two_batched_requests_to_the_same_file() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();
		$this->fail_batches_before_sending();

		$filename = get_temp_dir() . 'request-multiple-' . uniqid() . '.txt';
		$args     = array(
			'stream'   => true,
			'filename' => $filename,
		);

		$responses = wp_remote_request_multiple(
			array(
				'first'  => array(
					'url'  => 'http://127.0.0.1:1/first',
					'args' => $args,
				),
				'second' => array(
					'url'  => 'http://127.0.0.1:1/second',
					'args' => $args,
				),
			)
		);

		if ( file_exists( $filename ) ) {
			unlink( $filename );
		}

		$this->assertWPError( $responses['first'] );
		$this->assertSame( 'Batch failed.', $responses['first']->get_error_message(), 'The first request should not have been rejected.' );
		$this->assertWPError( $responses['second'] );
		$this->assertStringContainsString( 'same file', $responses['second']->get_error_message() );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_only_fail_the_request_whose_host_cannot_be_encoded() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();
		$this->fail_batches_before_sending();

		$responses = wp_remote_request_multiple(
			array(
				'good' => 'https://example.org/',
				// The encoded host name is longer than the 63 characters allowed for a label.
				'bad'  => 'https://' . str_repeat( 'ä', 70 ) . '.example/',
			)
		);

		$this->assertWPError( $responses['bad'] );
		$this->assertSame( 'Encoded string is too long', $responses['bad']->get_error_message(), 'The request whose host cannot be encoded should fail on its own.' );
		$this->assertWPError( $responses['good'] );
		$this->assertSame( 'Batch failed.', $responses['good']->get_error_message(), 'The other request should have been sent.' );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_fire_requests_before_request_with_the_same_arguments_as_for_a_single_request() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();

		$arguments = array();

		add_action(
			'requests-requests.before_request',
			static function ( $url, $headers, $data, $type, $options ) use ( &$arguments ): void {
				$arguments[] = array( $url, $type, array_keys( $options ) );

				// Stop the request before it is sent.
				throw new WpOrg\Requests\Exception( 'Stopped.', 'test' );
			},
			10,
			5
		);

		$url = 'https://xn--bcher-kva.example/';

		wp_remote_request( 'https://bücher.example/', array( 'method' => 'post' ) );
		wp_remote_request_multiple(
			array(
				array(
					'url'  => 'https://bücher.example/',
					'args' => array( 'method' => 'post' ),
				),
			)
		);

		$this->assertCount( 2, $arguments );
		$this->assertSame( array( $url, 'POST' ), array_slice( $arguments[0], 0, 2 ), 'The single request should be normalized.' );
		$this->assertSame( array( $url, 'POST' ), array_slice( $arguments[1], 0, 2 ), 'The batched request should be normalized like the single request.' );
		$this->assertSameSets( $arguments[0][2], $arguments[1][2], 'The batched request should have the same options as the single request.' );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_detect_two_batched_requests_streaming_to_the_same_file_through_different_paths() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();
		$this->fail_batches_before_sending();

		$name = 'request-multiple-' . uniqid() . '.txt';

		$responses = wp_remote_request_multiple(
			array(
				'first'  => array(
					'url'  => 'http://127.0.0.1:1/first',
					'args' => array(
						'stream'   => true,
						'filename' => get_temp_dir() . $name,
					),
				),
				'second' => array(
					'url'  => 'http://127.0.0.1:1/second',
					'args' => array(
						'stream'   => true,
						'filename' => get_temp_dir() . './' . $name,
					),
				),
			)
		);

		if ( file_exists( get_temp_dir() . $name ) ) {
			unlink( get_temp_dir() . $name );
		}

		$this->assertWPError( $responses['first'] );
		$this->assertSame( 'Batch failed.', $responses['first']->get_error_message(), 'The first request should not have been rejected.' );
		$this->assertWPError( $responses['second'] );
		$this->assertStringContainsString( 'same file', $responses['second']->get_error_message() );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_detect_two_batched_requests_streaming_to_the_same_file_through_symbolic_links() {
		if ( ! function_exists( 'symlink' ) ) {
			$this->markTestSkipped( 'This test requires symbolic links.' );
		}

		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();
		$this->fail_batches_before_sending();

		$directory = get_temp_dir() . 'request-multiple-' . uniqid();
		mkdir( $directory );
		touch( $directory . '/target.txt' );

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Creating links may not be allowed.
		if ( ! @symlink( $directory . '/target.txt', $directory . '/first.txt' ) || ! @symlink( $directory . '/target.txt', $directory . '/second.txt' ) ) {
			$this->remove_directory( $directory );
			$this->markTestSkipped( 'Symbolic links cannot be created.' );
		}

		$responses = $this->stream_two_requests_to( $directory . '/first.txt', $directory . '/second.txt' );

		$this->remove_directory( $directory );

		$this->assertSame( 'Batch failed.', $responses['first']->get_error_message(), 'The first request should not have been rejected.' );
		$this->assertStringContainsString( 'same file', $responses['second']->get_error_message() );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_detect_two_batched_requests_streaming_to_the_same_file_through_hard_links() {
		if ( ! function_exists( 'link' ) ) {
			$this->markTestSkipped( 'This test requires hard links.' );
		}

		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();
		$this->fail_batches_before_sending();

		$directory = get_temp_dir() . 'request-multiple-' . uniqid();
		mkdir( $directory );
		file_put_contents( $directory . '/first.txt', 'Existing content.' );

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Creating links may not be allowed.
		if ( ! @link( $directory . '/first.txt', $directory . '/second.txt' ) ) {
			$this->remove_directory( $directory );
			$this->markTestSkipped( 'Hard links cannot be created.' );
		}

		$responses = $this->stream_two_requests_to( $directory . '/first.txt', $directory . '/second.txt' );

		$this->remove_directory( $directory );

		$this->assertSame( 'Batch failed.', $responses['first']->get_error_message(), 'The first request should not have been rejected.' );
		$this->assertStringContainsString( 'same file', $responses['second']->get_error_message() );
	}

	/**
	 * @ticket 37459
	 *
	 * @group external-http
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_fire_curl_after_send_for_a_failed_transfer_like_a_single_request() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();

		$count = 0;

		add_action(
			'requests-curl.after_send',
			static function () use ( &$count ): void {
				++$count;
			}
		);

		// Nothing listens on port 1, so the connection is refused without leaving the machine.
		wp_remote_get( 'http://127.0.0.1:1/' );

		$this->assertSame( 1, $count, 'The hook should fire for a single request.' );

		wp_remote_request_multiple( array( 'http://127.0.0.1:1/' ) );

		$this->assertSame( 2, $count, 'The hook should fire for a batched request as well.' );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_send_a_request_whose_response_cannot_be_decompressed_again_without_compression() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();

		/*
		 * The server claims that the response is compressed whenever compression is accepted,
		 * but it is not, so it can only be read when the request is sent without compression.
		 */
		$server = $this->start_local_server(
			implode(
				"\n",
				array(
					'<?php',
					'file_put_contents( getenv( "REQUEST_LOG" ), "sent\\n", FILE_APPEND );',
					'if ( false !== strpos( $_SERVER["HTTP_ACCEPT_ENCODING"] ?? "", "gzip" ) ) {',
					'	header( "Content-Encoding: gzip" );',
					'	echo "Not compressed.";',
					'} else {',
					'	echo "Readable.";',
					'}',
				)
			)
		);

		$responses = wp_remote_request_multiple(
			array(
				array(
					'url'  => $server['url'],
					'args' => array( 'method' => 'POST' ),
				),
			)
		);

		$sent = substr_count( (string) file_get_contents( $server['log'] ), 'sent' );

		$this->stop_local_server( $server );

		$this->assertNotWPError( $responses[0] );
		$this->assertSame( 'Readable.', wp_remote_retrieve_body( $responses[0] ) );
		$this->assertSame( 2, $sent, 'The request should be sent once with and once without compression, like a single request.' );
	}

	/**
	 * @ticket 37459
	 *
	 * @covers WP_Http::request_multiple
	 */
	public function test_should_accept_a_stringable_object_as_url_from_requests_before_request() {
		$this->skip_without_curl();
		$this->allow_requests_rejected_before_sending();
		$this->fail_batches_before_sending();

		add_action(
			'requests-requests.before_request',
			static function ( &$url ): void {
				$url = new class() {
					public function __toString() {
						return 'https://example.org/';
					}
				};
			}
		);

		$responses = wp_remote_request_multiple( array( 'https://example.com/' ) );

		$this->assertWPError( $responses[0] );
		$this->assertSame( 'Batch failed.', $responses[0]->get_error_message(), 'The request should have been sent.' );
	}

	/**
	 * Streams the responses of two batched requests to the given files.
	 *
	 * @param string $first  The file of the first request.
	 * @param string $second The file of the second request.
	 * @return array The responses, keyed 'first' and 'second'.
	 */
	private function stream_two_requests_to( $first, $second ) {
		return wp_remote_request_multiple(
			array(
				'first'  => array(
					'url'  => 'http://127.0.0.1:1/first',
					'args' => array(
						'stream'   => true,
						'filename' => $first,
					),
				),
				'second' => array(
					'url'  => 'http://127.0.0.1:1/second',
					'args' => array(
						'stream'   => true,
						'filename' => $second,
					),
				),
			)
		);
	}

	/**
	 * Removes a directory and the files and links in it.
	 *
	 * @param string $directory The directory.
	 */
	private function remove_directory( $directory ) {
		foreach ( scandir( $directory ) as $file ) {
			if ( '.' !== $file && '..' !== $file ) {
				unlink( $directory . '/' . $file );
			}
		}

		rmdir( $directory );
	}

	/**
	 * Starts PHP's built-in web server on the loopback interface, or skips the test if it cannot.
	 *
	 * @param string $script The script that handles every request. The REQUEST_LOG environment
	 *                       variable holds the path of a file it can write to.
	 * @return array {
	 *     The server.
	 *
	 *     @type string   $url       The URL of the server.
	 *     @type string   $log       The path of the file that the script can write to.
	 *     @type string   $directory The directory of the script.
	 *     @type resource $process   The server process.
	 * }
	 */
	private function start_local_server( $script ) {
		if ( ! function_exists( 'proc_open' ) ) {
			$this->markTestSkipped( 'This test requires proc_open().' );
		}

		// Let the system pick a free port.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Handle bind failures below.
		$socket = @stream_socket_server( 'tcp://127.0.0.1:0', $errno, $errstr );

		if ( false === $socket ) {
			if ( '1' === getenv( 'WP_TESTS_SKIP_HTTP_LOOPBACK' ) ) {
				$this->markTestSkipped( 'Loopback listening is restricted on this test host.' );
			}

			$this->fail(
				sprintf(
					'Could not reserve a local TCP port for the HTTP test server (%d: %s).',
					(int) $errno,
					$errstr ? $errstr : 'unknown error'
				)
			);
		}

		$address = stream_socket_get_name( $socket, false );
		fclose( $socket );

		$directory = get_temp_dir() . 'request-multiple-server-' . uniqid();
		mkdir( $directory );
		file_put_contents( $directory . '/index.php', $script );
		touch( $directory . '/requests.log' );

		$environment = array( 'REQUEST_LOG' => $directory . '/requests.log' );

		if ( false !== getenv( 'PATH' ) ) {
			$environment['PATH'] = getenv( 'PATH' );
		}

		$null_device = ( '\\' === DIRECTORY_SEPARATOR ) ? 'NUL' : '/dev/null';
		$process     = proc_open(
			array( PHP_BINARY, '-S', $address, '-t', $directory, $directory . '/index.php' ),
			array(
				1 => array( 'file', $null_device, 'w' ),
				2 => array( 'file', $null_device, 'w' ),
			),
			$pipes,
			$directory,
			$environment
		);

		$server = array(
			'url'       => 'http://' . $address . '/',
			'log'       => $directory . '/requests.log',
			'directory' => $directory,
			'process'   => $process,
		);

		// Wait for the server to accept connections.
		for ( $attempt = 0; $attempt < 50; $attempt++ ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The server may not be ready yet.
			$connection = @stream_socket_client( 'tcp://' . $address, $errno, $errstr, 0.1 );

			if ( false !== $connection ) {
				fclose( $connection );

				return $server;
			}

			usleep( 100000 );
		}

		$this->stop_local_server( $server );
		$this->markTestSkipped( 'The local server could not be started.' );
	}

	/**
	 * Stops a server started with start_local_server() and removes its files.
	 *
	 * @param array $server The server.
	 */
	private function stop_local_server( $server ) {
		if ( is_resource( $server['process'] ) ) {
			proc_terminate( $server['process'] );
			proc_close( $server['process'] );
		}

		$this->remove_directory( $server['directory'] );
	}

	/**
	 * Short-circuits requests to example.org with a 200 response whose message is the request URL.
	 *
	 * @param false|array|WP_Error $response    A preemptive return value of an HTTP request.
	 * @param array                $parsed_args HTTP request arguments.
	 * @param string               $url         The request URL.
	 * @return false|array|WP_Error The short-circuited response for example.org, $response otherwise.
	 */
	public function short_circuit_example_org( $response, $parsed_args, $url ) {
		if ( 0 !== strpos( $url, 'https://example.org/' ) ) {
			return $response;
		}

		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 200,
				'message' => $url,
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Returns HEAD requests for distinct URLs that are served with a direct 200 response.
	 *
	 * @param int $count Number of requests.
	 * @return array Requests, see wp_remote_request_multiple().
	 */
	private function get_head_requests( $count ) {
		$requests = array();

		for ( $i = 1; $i <= $count; $i++ ) {
			$requests[] = array(
				'url'  => self::FILE_URL . '?' . $i,
				'args' => array( 'method' => 'HEAD' ),
			);
		}

		return $requests;
	}

	/**
	 * Lets requests reach WP_Http, for tests whose URLs are rejected before anything is sent.
	 *
	 * The test suite blocks external requests on the 'pre_http_request' filter, which runs
	 * before WP_Http validates the URL. The tests calling this only use URLs that WP_Http or
	 * the Requests library reject before a transport is used, so no request leaves the process.
	 */
	private function allow_requests_rejected_before_sending() {
		remove_filter( 'pre_http_request', array( $this, 'block_external_http_request' ), PHP_INT_MAX );
	}

	/**
	 * Makes batches of requests fail before the cURL transport starts the transfers.
	 *
	 * Everything that happens before a request is sent still happens, but nothing leaves the process.
	 */
	private function fail_batches_before_sending() {
		add_action(
			'requests-curl.before_multi_exec',
			static function (): void {
				throw new WpOrg\Requests\Exception( 'Batch failed.', 'test' );
			}
		);
	}

	/**
	 * Skips the current test when the cURL transport of the Requests library is not available.
	 */
	private function skip_without_curl() {
		if ( ! WpOrg\Requests\Transport\Curl::test() ) {
			$this->markTestSkipped( 'This test requires the cURL transport.' );
		}
	}
}
