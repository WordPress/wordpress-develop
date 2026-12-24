<?php
/**
 * Tests that the fsockopen transport treats the URL scheme case-insensitively.
 *
 * @group http
 *
 * Runs in a separate process, because calling the transport directly loads Requests
 * classes that other HTTP tests expect to load themselves.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 *
 * @covers WpOrg\Requests\Transport\Fsockopen::request
 */
class Http_FsockopenSchemeCase_Test extends WP_UnitTestCase {

	/**
	 * Captures the remote socket the transport would connect to, without
	 * opening a connection.
	 *
	 * @param string $url URL to request.
	 * @return string Remote socket passed to the `fsockopen.remote_socket` hook.
	 */
	private function get_remote_socket( $url ) {
		$captured = null;
		$hooks    = new WpOrg\Requests\Hooks();
		$hooks->register(
			'fsockopen.remote_socket',
			static function ( $remote_socket ) use ( &$captured ) {
				$captured = $remote_socket;
				throw new WpOrg\Requests\Exception( 'Stopped before connecting.', 'test_stop' );
			}
		);

		/*
		 * Call the transport directly: Requests::request() normalises the
		 * scheme through Iri first, which would hide the transport's own check.
		 */
		$transport = new WpOrg\Requests\Transport\Fsockopen();

		try {
			$transport->request(
				$url,
				array(),
				array(),
				array(
					'hooks'           => $hooks,
					'max_bytes'       => false,
					'verify'          => true,
					'verifyname'      => true,
					'connect_timeout' => 1,
					'timeout'         => 1,
				)
			);
		} catch ( WpOrg\Requests\Exception $e ) {
			$this->assertSame( 'test_stop', $e->getType(), 'The request should stop in the test hook.' );
		}

		return $captured;
	}

	/**
	 * @ticket 66757
	 *
	 * @dataProvider data_https_scheme_case
	 *
	 * @param string $url URL with an HTTPS scheme in any letter case.
	 */
	public function test_https_scheme_uses_tls_regardless_of_case( $url ) {
		$this->assertSame( 'ssl://example.org:443', $this->get_remote_socket( $url ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_https_scheme_case() {
		return array(
			'lowercase' => array( 'https://example.org/' ),
			'uppercase' => array( 'HTTPS://example.org/' ),
			'mixed'     => array( 'HtTpS://example.org/' ),
		);
	}

	/**
	 * @ticket 66757
	 */
	public function test_uppercase_http_scheme_does_not_use_tls() {
		$this->assertSame( 'tcp://example.org:80', $this->get_remote_socket( 'HTTP://example.org/' ) );
	}
}
