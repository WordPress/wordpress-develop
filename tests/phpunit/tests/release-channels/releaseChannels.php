<?php

/**
 * Tests for the release channels API.
 *
 * @group release-channels
 * @group upgrade
 */
class Tests_Release_Channels extends WP_UnitTestCase {

	/**
	 * URL of the last version check request.
	 *
	 * @var string
	 */
	private string $version_check_url = '';

	/**
	 * Body returned for version check requests.
	 *
	 * @var string
	 */
	private string $version_check_body = '';

	public function tear_down(): void {
		delete_site_option( 'release_channel' );
		parent::tear_down();
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel
	 */
	public function test_defaults_to_stable(): void {
		$this->assertSame( 'stable', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel
	 * @covers ::wp_set_release_channel
	 */
	public function test_set_release_channel_stores_the_channel(): void {
		$this->assertTrue( wp_set_release_channel( 'canary' ) );
		$this->assertSame( 'canary', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel
	 */
	public function test_set_release_channel_rejects_unknown_channel(): void {
		$this->assertFalse( wp_set_release_channel( 'beta' ) );
		$this->assertSame( 'stable', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel
	 */
	public function test_set_release_channel_returns_false_when_unchanged(): void {
		wp_set_release_channel( 'dev' );

		$this->assertFalse( wp_set_release_channel( 'dev' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel
	 * @covers ::wp_is_release_channel_locked
	 */
	public function test_set_release_channel_respects_lock(): void {
		add_filter( 'wp_release_channel_locked', '__return_true' );

		$this->assertTrue( wp_is_release_channel_locked() );
		$this->assertFalse( wp_set_release_channel( 'canary' ) );
		$this->assertSame( 'stable', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel
	 */
	public function test_set_release_channel_clears_core_update_offers(): void {
		set_site_transient( 'update_core', (object) array( 'updates' => array() ) );

		wp_set_release_channel( 'preview' );

		$this->assertFalse( get_site_transient( 'update_core' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel
	 */
	public function test_filter_sets_the_channel(): void {
		add_filter(
			'wp_release_channel',
			static function (): string {
				return 'dev';
			}
		);

		$this->assertSame( 'dev', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel
	 */
	public function test_unknown_stored_channel_falls_back_to_stable(): void {
		update_site_option( 'release_channel', 'nightly' );

		$this->assertSame( 'stable', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_is_release_channel_at_least
	 *
	 * @dataProvider data_is_release_channel_at_least
	 *
	 * @param string $site_channel     The site's channel.
	 * @param string $required_channel The channel to compare against.
	 * @param bool   $expected         Expected result.
	 */
	public function test_is_release_channel_at_least( string $site_channel, string $required_channel, bool $expected ): void {
		wp_set_release_channel( $site_channel );

		$this->assertSame( $expected, wp_is_release_channel_at_least( $required_channel ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public function data_is_release_channel_at_least(): array {
		return array(
			'stable site, stable required' => array( 'stable', 'stable', true ),
			'stable site, canary required' => array( 'stable', 'canary', false ),
			'dev site, preview required'   => array( 'dev', 'preview', true ),
			'dev site, dev required'       => array( 'dev', 'dev', true ),
			'dev site, canary required'    => array( 'dev', 'canary', false ),
			'canary site, dev required'    => array( 'canary', 'dev', true ),
		);
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_is_release_channel_at_least
	 *
	 * @expectedIncorrectUsage wp_is_release_channel_at_least
	 */
	public function test_is_release_channel_at_least_with_unknown_channel(): void {
		$this->assertFalse( wp_is_release_channel_at_least( 'nightly' ) );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_is_release_channel_at_least
	 *
	 * @dataProvider data_release_channels
	 *
	 * @param string $site_channel The site's channel.
	 */
	public function test_is_release_channel_at_least_none_is_never_reached( string $site_channel ): void {
		wp_set_release_channel( $site_channel );

		$this->assertFalse( wp_is_release_channel_at_least( 'none' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_release_channels(): array {
		return array(
			'stable'  => array( 'stable' ),
			'preview' => array( 'preview' ),
			'dev'     => array( 'dev' ),
			'canary'  => array( 'canary' ),
		);
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_set_release_channel
	 */
	public function test_none_is_not_a_site_channel(): void {
		$this->assertFalse( wp_set_release_channel( 'none' ) );
		$this->assertSame( 'stable', wp_get_release_channel() );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_get_release_channel
	 */
	public function test_none_from_the_option_or_filter_falls_back_to_stable(): void {
		update_site_option( 'release_channel', 'none' );
		$this->assertSame( 'stable', wp_get_release_channel(), 'The option should not set the channel to none.' );

		add_filter(
			'wp_release_channel',
			static function (): string {
				return 'none';
			}
		);
		$this->assertSame( 'stable', wp_get_release_channel(), 'The filter should not set the channel to none.' );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_version_check
	 *
	 * @dataProvider data_version_check_sends_release_channel
	 *
	 * @param string      $channel        The site's channel.
	 * @param string|null $update_channel Expected update API channel, or null for none.
	 */
	public function test_version_check_sends_release_channel( string $channel, ?string $update_channel ): void {
		if ( defined( 'WP_AUTO_UPDATE_CORE' ) ) {
			$this->markTestSkipped( 'WP_AUTO_UPDATE_CORE sets the update API channel.' );
		}

		wp_set_release_channel( $channel );
		add_filter( 'pre_http_request', array( $this, 'capture_version_check' ), 10, 3 );

		wp_version_check( array(), true );

		$this->assertNotEmpty( $this->version_check_url, 'The version check request was not made.' );

		parse_str( (string) wp_parse_url( $this->version_check_url, PHP_URL_QUERY ), $query );

		$this->assertSame( $channel, $query['release_channel'] ?? null, 'The release channel was not sent.' );
		$this->assertSame( $update_channel, $query['channel'] ?? null, 'The update API channel does not match.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public function data_version_check_sends_release_channel(): array {
		return array(
			'stable'  => array( 'stable', null ),
			'preview' => array( 'preview', 'rc' ),
			'dev'     => array( 'dev', 'beta' ),
			'canary'  => array( 'canary', 'development' ),
		);
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_version_check
	 */
	public function test_version_check_refetches_when_channel_changes(): void {
		set_site_transient(
			'update_core',
			(object) array(
				'updates'         => array(),
				'last_checked'    => time(),
				'version_checked' => wp_get_wp_version(),
				'release_channel' => 'canary',
			)
		);
		add_filter( 'pre_http_request', array( $this, 'capture_version_check' ), 10, 3 );

		wp_version_check();

		$this->assertNotEmpty( $this->version_check_url, 'Offers for another channel should not be reused.' );
	}

	/**
	 * @ticket 67048
	 *
	 * @covers ::wp_version_check
	 *
	 * @dataProvider data_version_check_pre_release_offers
	 *
	 * @param bool     $chose_stable Whether the site chose Stable.
	 * @param string[] $expected     Expected offered versions.
	 */
	public function test_version_check_pre_release_offers( bool $chose_stable, array $expected ): void {
		if ( defined( 'WP_AUTO_UPDATE_CORE' ) || defined( 'WP_RELEASE_CHANNEL' ) ) {
			$this->markTestSkipped( 'A constant sets the channel.' );
		}

		if ( ! str_contains( wp_get_wp_version(), '-' ) ) {
			$this->markTestSkipped( 'Requires a pre-release build.' );
		}

		if ( $chose_stable ) {
			wp_set_release_channel( 'canary' );
			wp_set_release_channel( 'stable' );
		}

		$this->version_check_body = (string) wp_json_encode(
			array(
				'offers' => array(
					array(
						'response' => 'development',
						'version'  => '99.0-alpha-1',
					),
					array(
						'response' => 'latest',
						'version'  => '7.2',
					),
					array(
						'response' => 'autoupdate',
						'version'  => '99.0-alpha-1',
					),
				),
			)
		);
		add_filter( 'pre_http_request', array( $this, 'capture_version_check' ), 10, 3 );

		wp_version_check( array(), true );

		$current = get_site_transient( 'update_core' );
		$this->assertInstanceOf( stdClass::class, $current );
		$this->assertIsArray( $current->updates );
		$this->assertSame( $expected, wp_list_pluck( $current->updates, 'version' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: bool, 1: string[]}>
	 */
	public function data_version_check_pre_release_offers(): array {
		return array(
			'never chose a channel' => array( false, array( '99.0-alpha-1', '7.2', '99.0-alpha-1' ) ),
			'chose stable'          => array( true, array( '7.2' ) ),
		);
	}

	/**
	 * Captures the version check request and short-circuits it.
	 *
	 * @param false|array<string, mixed> $response    Preempted response.
	 * @param array<string, mixed>       $parsed_args Request arguments.
	 * @param string                     $url         Request URL.
	 * @return false|array<string, mixed> Fake response for version checks.
	 */
	public function capture_version_check( $response, array $parsed_args, string $url ) {
		if ( ! str_contains( $url, 'core/version-check' ) ) {
			return $response;
		}

		$this->version_check_url = $url;

		return array(
			'headers'  => array(),
			'body'     => $this->version_check_body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}
}
