<?php
/**
 * Tests for multi-record A/AAAA validation in wp_http_validate_url() and IP pinning in WP_Http.
 *
 * @group http
 *
 * @covers ::wp_http_validate_url
 * @covers ::_wp_http_validate_url
 * @covers ::_wp_http_resolve_host_ips
 * @covers ::_wp_http_validate_resolved_ips
 * @covers ::_wp_http_is_disallowed_ip
 * @covers ::_wp_http_is_disallowed_ipv4_parts
 * @covers ::_wp_http_format_curl_resolve_entry
 * @covers WP_Http::validate_redirects
 */
class Http_WpHttpValidateUrlIpPinning_Test extends WP_UnitTestCase {

	/**
	 * Tests that _wp_http_is_disallowed_ip() classifies IPv4 and IPv6 addresses accurately.
	 *
	 * @ticket 57363
	 *
	 * @dataProvider data_is_disallowed_ip
	 *
	 * @param mixed $ip       IP address candidate.
	 * @param bool  $expected Expected disallowed status.
	 */
	public function test_is_disallowed_ip( $ip, bool $expected ) {
		$this->assertSame( $expected, _wp_http_is_disallowed_ip( $ip ) );
	}

	/**
	 * Data provider for test_is_disallowed_ip().
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function data_is_disallowed_ip(): array {
		return array(
			// IPv4: 0.0.0.0/8 (this network).
			'ipv4 0.0.0.0/8 start'                => array( '0.0.0.0', true ),
			'ipv4 0.0.0.0/8 end'                  => array( '0.255.255.255', true ),
			'ipv4 1.0.0.1 public'                 => array( '1.0.0.1', false ),

			// IPv4: 10.0.0.0/8 (private).
			'ipv4 10.0.0.0/8 start'               => array( '10.0.0.0', true ),
			'ipv4 10.0.0.0/8 end'                 => array( '10.255.255.255', true ),
			'ipv4 11.0.0.1 public'                => array( '11.0.0.1', false ),

			// IPv4: 100.64.0.0/10 (CGNAT).
			'ipv4 before 100.64.0.0/10'           => array( '100.63.255.255', false ),
			'ipv4 100.64.0.0/10 start'            => array( '100.64.0.0', true ),
			'ipv4 100.64.0.0/10 end'              => array( '100.127.255.255', true ),
			'ipv4 after 100.64.0.0/10'            => array( '100.128.0.0', false ),

			// IPv4: 127.0.0.0/8 (loopback).
			'ipv4 before 127.0.0.0/8'             => array( '126.255.255.255', false ),
			'ipv4 127.0.0.1 loopback'             => array( '127.0.0.1', true ),
			'ipv4 127.0.0.0/8 end'                => array( '127.255.255.255', true ),
			'ipv4 after 127.0.0.0/8'              => array( '128.0.0.1', false ),

			// IPv4: 169.254.0.0/16 (link-local and cloud metadata).
			'ipv4 before 169.254.0.0/16'          => array( '169.253.255.255', false ),
			'ipv4 169.254.0.0/16 start'           => array( '169.254.0.0', true ),
			'ipv4 169.254.169.254 metadata'       => array( '169.254.169.254', true ),
			'ipv4 169.254.0.0/16 end'             => array( '169.254.255.255', true ),
			'ipv4 after 169.254.0.0/16'           => array( '169.255.0.0', false ),

			// IPv4: 172.16.0.0/12 (private).
			'ipv4 before 172.16.0.0/12'           => array( '172.15.255.255', false ),
			'ipv4 172.16.0.0/12 start'            => array( '172.16.0.0', true ),
			'ipv4 172.16.0.0/12 end'              => array( '172.31.255.255', true ),
			'ipv4 after 172.16.0.0/12'            => array( '172.32.0.0', false ),

			// IPv4: 192.0.0.0/24, 192.0.2.0/24, 192.88.99.0/24, 192.168.0.0/16.
			'ipv4 192.0.0.0/24 start'             => array( '192.0.0.0', true ),
			'ipv4 192.0.0.0/24 end'               => array( '192.0.0.255', true ),
			'ipv4 192.0.1.1 public'               => array( '192.0.1.1', false ),
			'ipv4 192.0.2.0/24 test-net-1'        => array( '192.0.2.1', true ),
			'ipv4 192.0.3.1 public'               => array( '192.0.3.1', false ),
			'ipv4 192.88.99.0/24 6to4 anycast'    => array( '192.88.99.1', true ),
			'ipv4 192.88.100.1 public'            => array( '192.88.100.1', false ),
			'ipv4 192.168.0.0/16 start'           => array( '192.168.0.0', true ),
			'ipv4 192.168.0.0/16 end'             => array( '192.168.255.255', true ),
			'ipv4 192.169.0.1 public'             => array( '192.169.0.1', false ),

			// IPv4: 198.18.0.0/15, 198.51.100.0/24, 203.0.113.0/24.
			'ipv4 before 198.18.0.0/15'           => array( '198.17.255.255', false ),
			'ipv4 198.18.0.0/15 start'            => array( '198.18.0.0', true ),
			'ipv4 198.18.0.0/15 end'              => array( '198.19.255.255', true ),
			'ipv4 after 198.18.0.0/15'            => array( '198.20.0.0', false ),
			'ipv4 198.51.100.0/24 test-net-2'     => array( '198.51.100.10', true ),
			'ipv4 198.51.101.1 public'            => array( '198.51.101.1', false ),
			'ipv4 203.0.113.0/24 test-net-3'      => array( '203.0.113.10', true ),
			'ipv4 203.0.114.1 public'             => array( '203.0.114.1', false ),

			// IPv4: 224.0.0.0/4 (multicast) and 240.0.0.0/4 (reserved/broadcast).
			'ipv4 before multicast'               => array( '223.255.255.255', false ),
			'ipv4 224.0.0.0/4 start'              => array( '224.0.0.0', true ),
			'ipv4 224.0.0.0/4 end'                => array( '239.255.255.255', true ),
			'ipv4 240.0.0.0/4 start'              => array( '240.0.0.0', true ),
			'ipv4 255.255.255.255 broadcast'      => array( '255.255.255.255', true ),

			// Public IPv4 addresses.
			'ipv4 public example'                 => array( '93.184.215.14', false ),
			'ipv4 public dns'                     => array( '8.8.8.8', false ),

			// IPv6: unspecified, loopback, and deprecated IPv4-compatible.
			'ipv6 unspecified ::'                 => array( '::', true ),
			'ipv6 loopback ::1'                   => array( '::1', true ),
			'ipv6 deprecated ipv4-compat'         => array( '::127.0.0.1', true ),

			// IPv6: IPv4-mapped ::ffff:0:0/96 unwrapped to IPv4 rules.
			'ipv6 mapped loopback dotted'         => array( '::ffff:127.0.0.1', true ),
			'ipv6 mapped loopback hex'            => array( '::ffff:7f00:1', true ),
			'ipv6 mapped metadata'                => array( '::ffff:169.254.169.254', true ),
			'ipv6 mapped private 10/8'            => array( '::ffff:10.0.0.1', true ),
			'ipv6 mapped private 192.168/16'      => array( '::ffff:192.168.1.1', true ),
			'ipv6 mapped public 93.184.215.14'    => array( '::ffff:93.184.215.14', false ),
			'ipv6 mapped public 8.8.8.8'          => array( '::ffff:8.8.8.8', false ),

			// IPv6: Unique local fc00::/7.
			'ipv6 before fc00::/7'                => array( 'fbff::1', false ),
			'ipv6 fc00::1 ula'                    => array( 'fc00::1', true ),
			'ipv6 fd12::1 ula'                    => array( 'fd12:3456:789a::1', true ),
			'ipv6 fc00::/7 end'                   => array( 'fdff:ffff:ffff:ffff:ffff:ffff:ffff:ffff', true ),

			// IPv6: Link-local fe80::/10 and deprecated site-local fec0::/10.
			'ipv6 before fe80::/10'               => array( 'fe7f::1', false ),
			'ipv6 fe80::1 link-local'             => array( 'fe80::1', true ),
			'ipv6 fe80::/10 end'                  => array( 'febf:ffff:ffff:ffff:ffff:ffff:ffff:ffff', true ),
			'ipv6 fec0::1 deprecated site-local'  => array( 'fec0::1', true ),

			// IPv6: Multicast ff00::/8.
			'ipv6 ff00::1 multicast'              => array( 'ff00::1', true ),
			'ipv6 ff02::1 all-nodes multicast'    => array( 'ff02::1', true ),

			// IPv6: NAT64 64:ff9b::/96 (embedded IPv4 checked) and local-use 64:ff9b:1::/48.
			'ipv6 nat64 loopback dotted'          => array( '64:ff9b::127.0.0.1', true ),
			'ipv6 nat64 loopback hex'             => array( '64:ff9b::7f00:1', true ),
			'ipv6 nat64 metadata'                 => array( '64:ff9b::169.254.169.254', true ),
			'ipv6 nat64 private 10/8'             => array( '64:ff9b::10.0.0.1', true ),
			'ipv6 nat64 public'                   => array( '64:ff9b::93.184.215.14', false ),
			'ipv6 nat64 local-use 64:ff9b:1::/48' => array( '64:ff9b:1::1', true ),

			// IPv6: Documentation 2001:db8::/32.
			'ipv6 2001:db8::1 documentation'      => array( '2001:db8::1', true ),
			'ipv6 2001:db8::/32 end'              => array( '2001:db8:ffff:ffff:ffff:ffff:ffff:ffff', true ),
			'ipv6 2001:4860:: public'             => array( '2001:4860:4860::8888', false ),

			// IPv6: Discard-only 100::/64.
			'ipv6 100:: discard start'            => array( '100::', true ),
			'ipv6 100::1 discard'                 => array( '100::1', true ),
			'ipv6 100::/64 end'                   => array( '100::ffff:ffff:ffff:ffff', true ),
			'ipv6 outside 100::/64'               => array( '100:0:0:1::1', false ),

			// IPv6: 6to4 2002::/16 (embedded IPv4 checked).
			'ipv6 6to4 loopback'                  => array( '2002:7f00:0001::1', true ),
			'ipv6 6to4 metadata'                  => array( '2002:a9fe:a9fe::1', true ),
			'ipv6 6to4 public'                    => array( '2002:5db8:d70e::1', false ),

			// Public IPv6 unicast.
			'ipv6 public unicast'                 => array( '2606:2800:21f:cb07:6820:80da:af6b:8b2c', false ),

			// Malformed and non-canonical representations fail closed.
			'empty string'                        => array( '', true ),
			'non-string null'                     => array( null, true ),
			'hostname string'                     => array( 'example.com', true ),
			'octal ipv4'                          => array( '0177.0.0.1', true ),
			'hex ipv4'                            => array( '0x7f000001', true ),
			'short ipv4'                          => array( '127.1', true ),
			'decimal dword ipv4'                  => array( '2130706433', true ),
			'ipv6 with zone id'                   => array( 'fe80::1%eth0', true ),
		);
	}

	/**
	 * Tests that _wp_http_validate_resolved_ips() rejects if any resolved A/AAAA address is disallowed.
	 *
	 * @ticket 57363
	 *
	 * @dataProvider data_validate_resolved_ips
	 *
	 * @param string[] $ips            Resolved IP list.
	 * @param bool     $external_host  Whether http_request_host_is_external allows the host.
	 * @param bool     $expected       Expected validation outcome.
	 */
	public function test_validate_resolved_ips( array $ips, bool $external_host, bool $expected ) {
		if ( $external_host ) {
			add_filter( 'http_request_host_is_external', '__return_true' );
		}

		$this->assertSame(
			$expected,
			_wp_http_validate_resolved_ips( $ips, 'dual.example.com', 'https://dual.example.com/path' )
		);
	}

	/**
	 * Data provider for test_validate_resolved_ips().
	 *
	 * @return array<string, array{0: string[], 1: bool, 2: bool}>
	 */
	public static function data_validate_resolved_ips(): array {
		return array(
			'empty ip list fails closed'                   => array(
				array(),
				false,
				false,
			),
			'empty ip list fails even when filter is true' => array(
				array(),
				true,
				false,
			),
			'single public ipv4'                           => array(
				array( '93.184.215.14' ),
				false,
				true,
			),
			'single public ipv6'                           => array(
				array( '2606:2800:21f:cb07:6820:80da:af6b:8b2c' ),
				false,
				true,
			),
			'dual-stack all public'                        => array(
				array( '93.184.215.14', '2606:2800:21f:cb07:6820:80da:af6b:8b2c' ),
				false,
				true,
			),
			'multi-A public plus loopback fails closed'    => array(
				array( '93.184.215.14', '127.0.0.1' ),
				false,
				false,
			),
			'multi-A public plus metadata fails closed'    => array(
				array( '93.184.215.14', '169.254.169.254' ),
				false,
				false,
			),
			'dual-stack public A plus loopback AAAA fails' => array(
				array( '93.184.215.14', '::1' ),
				false,
				false,
			),
			'dual-stack public A plus ULA AAAA fails'      => array(
				array( '93.184.215.14', 'fd00::1' ),
				false,
				false,
			),
			'dual-stack public A plus mapped metadata AAAA' => array(
				array( '93.184.215.14', '::ffff:169.254.169.254' ),
				false,
				false,
			),
			'dual-stack public A plus NAT64 loopback AAAA' => array(
				array( '93.184.215.14', '64:ff9b::127.0.0.1' ),
				false,
				false,
			),
			'mixed records allowed via external filter'    => array(
				array( '93.184.215.14', '10.0.0.5', 'fd00::5' ),
				true,
				true,
			),
		);
	}

	/**
	 * Tests that http_request_host_is_external is evaluated once per host even with multiple disallowed IPs.
	 *
	 * @ticket 57363
	 */
	public function test_validate_resolved_ips_invokes_external_filter_once() {
		$calls = array();

		add_filter(
			'http_request_host_is_external',
			static function ( $external, $host, $url ) use ( &$calls ) {
				$calls[] = array( $external, $host, $url );
				return true;
			},
			10,
			3
		);

		$result = _wp_http_validate_resolved_ips(
			array( '127.0.0.1', '::1', '10.0.0.1' ),
			'internal.example',
			'https://internal.example/endpoint'
		);

		$this->assertTrue( $result );
		$this->assertSame(
			array(
				array( false, 'internal.example', 'https://internal.example/endpoint' ),
			),
			$calls
		);
	}

	/**
	 * Tests that _wp_http_resolve_host_ips() handles canonical IPv4 literals and rejects non-canonical IPv4 forms.
	 *
	 * @ticket 57363
	 */
	public function test_resolve_host_ips_literals_and_non_canonical_forms() {
		$this->assertSame( array( '93.184.215.14' ), _wp_http_resolve_host_ips( '93.184.215.14' ) );
		$this->assertSame( array( '93.184.215.14' ), _wp_http_resolve_host_ips( '93.184.215.14.' ) );
		$this->assertSame( array(), _wp_http_resolve_host_ips( '0177.0.0.1' ) );
		$this->assertSame( array(), _wp_http_resolve_host_ips( '0x7f000001' ) );
		$this->assertSame( array(), _wp_http_resolve_host_ips( '2130706433' ) );
		$this->assertSame( array(), _wp_http_resolve_host_ips( '127.1' ) );
		$this->assertSame( array(), _wp_http_resolve_host_ips( '' ) );
		$this->assertSame( array(), _wp_http_resolve_host_ips( '...' ) );

		$this->assertFalse( wp_http_validate_url( 'http://0177.0.0.1/caniload.php' ) );
		$this->assertFalse( wp_http_validate_url( 'http://0x7f000001/caniload.php' ) );
		$this->assertFalse( wp_http_validate_url( 'http://2130706433/caniload.php' ) );
		$this->assertFalse( wp_http_validate_url( 'http://127.1/caniload.php' ) );
	}

	/**
	 * Tests _wp_http_validate_url() populates resolved IPs for localhost only when allowed and port is valid.
	 *
	 * @ticket 57363
	 */
	public function test_internal_validate_url_populates_resolved_ips_for_allowed_localhost() {
		$localhost_ips = _wp_http_resolve_host_ips( 'localhost' );
		if ( empty( $localhost_ips ) ) {
			$this->markTestSkipped( 'localhost did not resolve in this test environment.' );
		}

		$resolved = array( 'stale' );
		$this->assertFalse( _wp_http_validate_url( 'http://localhost/caniload.php', $resolved ) );
		$this->assertSame( array(), $resolved, 'Failed validation must reset $resolved_ips to an empty array.' );

		add_filter( 'http_request_host_is_external', '__return_true' );

		$this->assertSame(
			'http://localhost/caniload.php',
			_wp_http_validate_url( 'http://localhost/caniload.php', $resolved )
		);
		$this->assertNotEmpty( $resolved );
		$this->assertContains( '127.0.0.1', $resolved, 'Resolved IPs must include the A record for localhost.' );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS lookups may emit warnings on failure.
		$localhost_aaaa = function_exists( 'dns_get_record' ) && defined( 'DNS_AAAA' ) ? @dns_get_record( 'localhost', DNS_AAAA ) : false;
		if ( ! empty( $localhost_aaaa ) && is_array( $localhost_aaaa ) ) {
			$this->assertContains( '::1', $resolved, 'Resolved IPs must include the AAAA record for localhost.' );
		}

		$unsafe_port_ips = array( 'stale' );
		$this->assertFalse( _wp_http_validate_url( 'http://localhost:81/caniload.php', $unsafe_port_ips ) );
		$this->assertSame( array(), $unsafe_port_ips, 'Disallowed port must clear $resolved_ips.' );
	}

	/**
	 * Tests formatting of CURLOPT_RESOLVE entries.
	 *
	 * @ticket 57363
	 *
	 * @dataProvider data_format_curl_resolve_entry
	 *
	 * @param string        $url      Request URL.
	 * @param string[]      $ips      Resolved IP list.
	 * @param bool|null     $multi_ip Whether multiple comma-separated IPs are enabled.
	 * @param string|false  $expected Expected CURLOPT_RESOLVE entry or false when skipped.
	 */
	public function test_format_curl_resolve_entry( string $url, array $ips, ?bool $multi_ip, $expected ) {
		$this->assertSame( $expected, _wp_http_format_curl_resolve_entry( $url, $ips, $multi_ip ) );
	}

	/**
	 * Data provider for test_format_curl_resolve_entry().
	 *
	 * @return array<string, array{0: string, 1: string[], 2: bool|null, 3: string|false}>
	 */
	public static function data_format_curl_resolve_entry(): array {
		return array(
			'http default port 80'               => array(
				'http://example.com/path',
				array( '93.184.215.14' ),
				true,
				'example.com:80:93.184.215.14',
			),
			'https default port 443'             => array(
				'https://example.com/path',
				array( '93.184.215.14' ),
				true,
				'example.com:443:93.184.215.14',
			),
			'explicit port 8080'                 => array(
				'https://example.com:8080/path',
				array( '93.184.215.14' ),
				true,
				'example.com:8080:93.184.215.14',
			),
			'uppercase host normalized'          => array(
				'https://Example.COM/path',
				array( '93.184.215.14' ),
				true,
				'example.com:443:93.184.215.14',
			),
			'trailing dot preserved for libcurl' => array(
				'https://example.com./path',
				array( '93.184.215.14' ),
				true,
				'example.com.:443:93.184.215.14',
			),
			'single ipv6 bracketed'              => array(
				'https://example.com/path',
				array( '2606:2800:21f:cb07:6820:80da:af6b:8b2c' ),
				true,
				'example.com:443:[2606:2800:21f:cb07:6820:80da:af6b:8b2c]',
			),
			'pre-bracketed ipv6 not doubled'     => array(
				'https://example.com/path',
				array( '[2001:4860:4860::8888]' ),
				true,
				'example.com:443:[2001:4860:4860::8888]',
			),
			'dual-stack multi-ip'                => array(
				'https://example.com/path',
				array( '93.184.215.14', '2606:2800:21f:cb07:6820:80da:af6b:8b2c' ),
				true,
				'example.com:443:93.184.215.14,[2606:2800:21f:cb07:6820:80da:af6b:8b2c]',
			),
			'single-ip fallback for old libcurl' => array(
				'https://example.com/path',
				array( '93.184.215.14', '93.184.215.15' ),
				false,
				'example.com:443:93.184.215.14',
			),
			'ipv4 literal host skipped'          => array(
				'http://93.184.215.14/path',
				array( '93.184.215.14' ),
				true,
				false,
			),
			'ipv6 literal host skipped'          => array(
				'http://[2001:4860:4860::8888]/path',
				array( '2001:4860:4860::8888' ),
				true,
				false,
			),
			'empty resolved ip list skipped'     => array(
				'https://example.com/path',
				array(),
				true,
				false,
			),
			'non-http scheme skipped'            => array(
				'ftp://example.com/path',
				array( '93.184.215.14' ),
				true,
				false,
			),
		);
	}

	/**
	 * Tests that reject_unsafe_urls requests pin validated IPs via CURLOPT_RESOLVE, while normal requests do not.
	 *
	 * Pre-populates the cURL handle's DNS cache with an unreachable loopback IP (127.0.0.254)
	 * at priority -10 on curl.before_request. A request with IP pinning overwrites CURLOPT_RESOLVE
	 * with the validated localhost address and connects to the local fixture server; a request
	 * without reject_unsafe_urls leaves the pre-populated entry untouched and fails to connect.
	 *
	 * @ticket 57363
	 */
	public function test_safe_request_pins_validated_ip_with_curlopt_resolve() {
		$this->skip_without_curl_resolve();
		$this->allow_local_requests_past_test_blocker();

		$server = $this->start_local_server( '<?php echo "PINNED_OK";' );
		$port   = $server['port'];

		$this->poison_curl_resolve_before_pinning( array( "localhost:{$port}:127.0.0.254" ) );

		add_filter(
			'http_request_host_is_external',
			static function ( $external, $host ) {
				return 'localhost' === $host ? true : $external;
			},
			10,
			2
		);
		add_filter(
			'http_allowed_safe_ports',
			static function () use ( $port ) {
				return array( 80, 443, 8080, $port );
			}
		);

		try {
			$safe_response   = wp_safe_remote_get( "http://localhost:{$port}/", array( 'timeout' => 2 ) );
			$unsafe_response = wp_remote_get( "http://localhost:{$port}/", array( 'timeout' => 2 ) );
		} finally {
			$this->stop_local_server( $server );
		}

		$this->assertNotWPError( $safe_response, 'Safe request should connect using the pinned validated IP.' );
		$this->assertSame( 'PINNED_OK', wp_remote_retrieve_body( $safe_response ) );
		$this->assertWPError( $unsafe_response, 'Non-reject_unsafe_urls request must not alter CURLOPT_RESOLVE.' );
	}

	/**
	 * Tests that IP pinning applies across redirect hops validated by WP_Http::validate_redirects()
	 * and blocks redirects to disallowed targets.
	 *
	 * @ticket 57363
	 */
	public function test_safe_request_pins_redirect_hops_and_rejects_unsafe_redirect() {
		$this->skip_without_curl_resolve();
		$this->allow_local_requests_past_test_blocker();

		$hop2  = $this->start_local_server( '<?php echo "REDIRECT_PINNED_OK";' );
		$port2 = $hop2['port'];
		$hop1  = $this->start_local_server(
			sprintf(
				'<?php if ( "/unsafe" === ( $_SERVER["REQUEST_URI"] ?? "" ) ) { header( "Location: http://127.0.0.1:%d/blocked", true, 302 ); exit; } header( "Location: http://localhost:%d/landed", true, 302 );',
				$port2,
				$port2
			)
		);
		$port1 = $hop1['port'];

		/*
		 * Start hop 1 on an IP literal (127.0.0.1) so initial request pinning is skipped
		 * and $pinned_entries starts empty. Hop 2 redirects to hostname `localhost`, so
		 * hop 2 succeeds if and only if WP_Http::validate_redirects() records the redirect
		 * target's validated IPs for CURLOPT_RESOLVE.
		 */
		$this->poison_curl_resolve_before_pinning(
			array(
				"localhost:{$port2}:127.0.0.254",
			)
		);

		add_filter(
			'http_request_host_is_external',
			static function ( $external, $host, $url ) use ( $port1 ) {
				if ( 'localhost' === $host ) {
					return true;
				}
				if ( '127.0.0.1' === $host && str_starts_with( $url, "http://127.0.0.1:{$port1}/" ) ) {
					return true;
				}
				return $external;
			},
			10,
			3
		);
		add_filter(
			'http_allowed_safe_ports',
			static function () use ( $port1, $port2 ) {
				return array( 80, 443, 8080, $port1, $port2 );
			}
		);

		try {
			$redirect_ok      = wp_safe_remote_get( "http://127.0.0.1:{$port1}/safe", array( 'timeout' => 2 ) );
			$redirect_blocked = wp_safe_remote_get( "http://127.0.0.1:{$port1}/unsafe", array( 'timeout' => 2 ) );
		} finally {
			$this->stop_local_server( $hop1 );
			$this->stop_local_server( $hop2 );
		}

		$this->assertNotWPError( $redirect_ok, 'Redirect hop validated by WP_Http::validate_redirects() should be pinned.' );
		$this->assertSame( 'REDIRECT_PINNED_OK', wp_remote_retrieve_body( $redirect_ok ) );

		$this->assertWPError( $redirect_blocked, 'Redirect to disallowed IP literal 127.0.0.1 must be rejected.' );
		$this->assertSame( 'http_request_failed', $redirect_blocked->get_error_code() );
	}

	/**
	 * Tests that wp_safe_remote_request_multiple() pins validated IPs for batched cURL requests.
	 *
	 * @ticket 57363
	 */
	public function test_safe_request_multiple_pins_validated_ips() {
		$this->skip_without_curl_resolve();
		$this->allow_local_requests_past_test_blocker();

		$server = $this->start_local_server( '<?php echo "MULTI_PINNED_OK";' );
		$port   = $server['port'];

		$this->poison_curl_resolve_before_pinning( array( "localhost:{$port}:127.0.0.254" ) );

		add_filter(
			'http_request_host_is_external',
			static function ( $external, $host ) {
				return 'localhost' === $host ? true : $external;
			},
			10,
			2
		);
		add_filter(
			'http_allowed_safe_ports',
			static function () use ( $port ) {
				return array( 80, 443, 8080, $port );
			}
		);

		try {
			$responses = wp_safe_remote_request_multiple(
				array(
					'first' => array(
						'url'  => "http://localhost:{$port}/first",
						'args' => array( 'timeout' => 2 ),
					),
				)
			);
		} finally {
			$this->stop_local_server( $server );
		}

		$this->assertArrayHasKey( 'first', $responses );
		$this->assertNotWPError( $responses['first'] );
		$this->assertSame( 'MULTI_PINNED_OK', wp_remote_retrieve_body( $responses['first'] ) );
	}

	/**
	 * Tests that IP pinning is skipped when a proxy is configured for the request.
	 *
	 * @ticket 57363
	 */
	public function test_safe_request_skips_pinning_when_proxy_is_configured() {
		$this->skip_without_curl_resolve();
		$this->allow_local_requests_past_test_blocker();

		$server = $this->start_local_server( '<?php echo "UNREACHED";' );
		$port   = $server['port'];

		$this->poison_curl_resolve_before_pinning( array( "localhost:{$port}:127.0.0.254" ) );

		/*
		 * Inject a dummy proxy object in requests.before_request (priority 0, before
		 * WP_Http's proxy detection at priority 100), then clear it on curl.before_send
		 * so cURL connects directly and reveals whether CURLOPT_RESOLVE was skipped.
		 */
		add_action(
			'requests-requests.before_request',
			static function ( &$url, &$headers, &$data, &$type, &$options ) {
				$options['proxy'] = new WpOrg\Requests\Proxy\Http( '127.0.0.254:1' );
			},
			10,
			5
		);

		add_filter(
			'http_request_host_is_external',
			static function ( $external, $host ) {
				return 'localhost' === $host ? true : $external;
			},
			10,
			2
		);
		add_filter(
			'http_allowed_safe_ports',
			static function () use ( $port ) {
				return array( 80, 443, 8080, $port );
			}
		);

		try {
			$response = wp_safe_remote_get( "http://localhost:{$port}/", array( 'timeout' => 2 ) );
		} finally {
			$this->stop_local_server( $server );
		}

		$this->assertWPError( $response, 'Pinning must be skipped when a proxy is active for the request.' );
	}

	/**
	 * Registers a priority -10 curl.before_request hook that pre-populates CURLOPT_RESOLVE
	 * with an unreachable loopback address before WP_Http's priority 0 pinning hook runs.
	 *
	 * @param string[] $entries CURLOPT_RESOLVE entries to pre-populate.
	 */
	private function poison_curl_resolve_before_pinning( array $entries ) {
		add_action(
			'requests-requests.before_request',
			static function ( &$url, &$headers, &$data, &$type, &$options ) use ( $entries ) {
				if ( isset( $options['hooks'] ) && $options['hooks'] instanceof WpOrg\Requests\HookManager ) {
					$options['hooks']->register(
						'curl.before_request',
						static function ( &$handle ) use ( $entries ) {
							if ( WpOrg\Requests\Utility\InputValidator::is_curl_handle( $handle ) ) {
								curl_setopt( $handle, CURLOPT_RESOLVE, $entries );
							}
						},
						-10
					);
				}
			},
			10,
			5
		);
	}

	/**
	 * Removes the test suite's pre_http_request external blocker for local loopback server tests.
	 */
	private function allow_local_requests_past_test_blocker() {
		remove_filter( 'pre_http_request', array( $this, 'block_external_http_request' ), PHP_INT_MAX );
	}

	/**
	 * Skips the test when the cURL transport or CURLOPT_RESOLVE is unavailable.
	 */
	private function skip_without_curl_resolve() {
		if ( ! defined( 'CURLOPT_RESOLVE' ) || ! WpOrg\Requests\Transport\Curl::test() ) {
			$this->markTestSkipped( 'This test requires the cURL transport with CURLOPT_RESOLVE support.' );
		}
	}

	/**
	 * Starts PHP's built-in web server on 127.0.0.1 with an ephemeral port.
	 *
	 * @param string $script PHP script source to serve.
	 * @return array{url: string, port: int, directory: string, process: resource}
	 */
	private function start_local_server( string $script ) {
		if ( ! function_exists( 'proc_open' ) ) {
			$this->markTestSkipped( 'This test requires proc_open().' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bind failure is handled below.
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

		$port      = (int) substr( (string) strrchr( (string) $address, ':' ), 1 );
		$directory = get_temp_dir() . 'wp-http-pin-server-' . uniqid();
		mkdir( $directory );
		file_put_contents( $directory . '/index.php', $script );

		$environment = array();
		if ( false !== getenv( 'PATH' ) ) {
			$environment['PATH'] = getenv( 'PATH' );
		}

		$null_device = ( '\\' === DIRECTORY_SEPARATOR ) ? 'NUL' : '/dev/null';
		$process     = proc_open(
			array( PHP_BINARY, '-S', (string) $address, '-t', $directory, $directory . '/index.php' ),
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
			'port'      => $port,
			'directory' => $directory,
			'process'   => $process,
		);

		for ( $attempt = 0; $attempt < 50; $attempt++ ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Server startup polling.
			$connection = @stream_socket_client( 'tcp://' . $address, $errno, $errstr, 0.1 );
			if ( false !== $connection ) {
				fclose( $connection );
				return $server;
			}
			usleep( 50000 );
		}

		$this->stop_local_server( $server );
		$this->markTestSkipped( 'The local HTTP server could not be started.' );
	}

	/**
	 * Stops a server started with start_local_server() and deletes its temporary files.
	 *
	 * @param array{url: string, port: int, directory: string, process: mixed} $server Server metadata.
	 */
	private function stop_local_server( array $server ) {
		if ( is_resource( $server['process'] ) ) {
			proc_terminate( $server['process'] );
			proc_close( $server['process'] );
		}

		if ( is_dir( $server['directory'] ) ) {
			foreach ( scandir( $server['directory'] ) as $file ) {
				if ( '.' !== $file && '..' !== $file ) {
					unlink( $server['directory'] . '/' . $file );
				}
			}
			rmdir( $server['directory'] );
		}
	}
}
