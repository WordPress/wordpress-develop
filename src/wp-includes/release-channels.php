<?php
/**
 * Release channels API.
 *
 * Release channels let a site opt into earlier builds and features. Stable is
 * the default and behaves like a site without channels.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Returns the release channels, from most to least stable.
 *
 * @since 7.3.0
 *
 * @return string[] Release channel slugs.
 */
function wp_get_release_channels(): array {
	return array( 'stable', 'preview', 'dev', 'canary' );
}

/**
 * Checks whether a value is a known release channel.
 *
 * @since 7.3.0
 *
 * @param mixed $channel Value to check.
 * @return bool Whether the value is a release channel slug.
 *
 * @phpstan-assert-if-true 'stable'|'preview'|'dev'|'canary' $channel
 */
function wp_is_valid_release_channel( $channel ): bool {
	return is_string( $channel ) && in_array( $channel, wp_get_release_channels(), true );
}

/**
 * Returns the site's release channel.
 *
 * The `WP_RELEASE_CHANNEL` constant takes precedence over the option and the
 * filter. An unknown value falls back to 'stable'.
 *
 * @since 7.3.0
 *
 * @return string Release channel slug.
 */
function wp_get_release_channel(): string {
	if ( defined( 'WP_RELEASE_CHANNEL' ) ) {
		return wp_is_valid_release_channel( WP_RELEASE_CHANNEL ) ? WP_RELEASE_CHANNEL : 'stable';
	}

	/**
	 * Filters the site's release channel.
	 *
	 * Not applied when the `WP_RELEASE_CHANNEL` constant is defined.
	 *
	 * @since 7.3.0
	 *
	 * @param string $channel Release channel slug: 'stable', 'preview', 'dev' or 'canary'.
	 */
	$channel = apply_filters( 'wp_release_channel', get_site_option( 'release_channel', 'stable' ) );

	return wp_is_valid_release_channel( $channel ) ? $channel : 'stable';
}

/**
 * Checks whether the site is on a release channel or a less stable one.
 *
 * For example, `wp_is_release_channel_at_least( 'dev' )` is true on Dev and Canary.
 * 'none' is never reached, so a feature can name it to stay off on every channel.
 *
 * @since 7.3.0
 *
 * @param string $channel Release channel slug, or 'none'.
 * @return bool Whether the site's channel is `$channel` or less stable.
 */
function wp_is_release_channel_at_least( string $channel ): bool {
	if ( 'none' === $channel ) {
		return false;
	}

	$channels = wp_get_release_channels();
	$required = array_search( $channel, $channels, true );

	if ( false === $required ) {
		_doing_it_wrong(
			__FUNCTION__,
			sprintf(
				/* translators: %s: Release channel slug. */
				__( '"%s" is not a release channel.' ),
				esc_html( $channel )
			),
			'7.3.0'
		);
		return false;
	}

	return array_search( wp_get_release_channel(), $channels, true ) >= $required;
}

/**
 * Checks whether the release channel is locked.
 *
 * A locked channel can't be changed from the admin.
 *
 * @since 7.3.0
 *
 * @return bool Whether the release channel is locked.
 */
function wp_is_release_channel_locked(): bool {
	/**
	 * Filters whether the release channel is locked.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $locked Whether the channel is locked. Default true when
	 *                     the `WP_RELEASE_CHANNEL` constant is defined.
	 */
	return (bool) apply_filters( 'wp_release_channel_locked', defined( 'WP_RELEASE_CHANNEL' ) );
}

/**
 * Sets the site's release channel.
 *
 * On multisite the channel applies to the whole network. Moving to a more
 * stable channel never downgrades: the installed build stays until that
 * channel catches up.
 *
 * @since 7.3.0
 *
 * @param string $channel Release channel slug.
 * @return bool True if the channel changed, false if it is unknown, locked or unchanged.
 */
function wp_set_release_channel( string $channel ): bool {
	if ( ! wp_is_valid_release_channel( $channel ) || wp_is_release_channel_locked() ) {
		return false;
	}

	$updated = update_site_option( 'release_channel', $channel );

	if ( $updated ) {
		// Fetch offers for the new channel on the next version check.
		delete_site_transient( 'update_core' );

		// Consent covers non-stable channels only, so going back to Stable withdraws it.
		if ( 'stable' === $channel ) {
			delete_site_option( 'release_channel_usage_consent' );
		}
	}

	return $updated;
}

/**
 * Checks whether usage data consent is turned off for the site.
 *
 * Defining `WP_DISABLE_RELEASE_CHANNEL_USAGE_DATA` as true turns consent off
 * and hides the consent prompt.
 *
 * @since 7.3.0
 *
 * @return bool Whether usage data consent is turned off.
 */
function wp_is_release_channel_usage_consent_disabled(): bool {
	return defined( 'WP_DISABLE_RELEASE_CHANNEL_USAGE_DATA' ) && WP_DISABLE_RELEASE_CHANNEL_USAGE_DATA;
}

/**
 * Checks whether the site agreed to share usage data and crash reports.
 *
 * Consent is only recorded for now. Nothing is collected or sent yet.
 * Always false on the Stable channel.
 *
 * @since 7.3.0
 *
 * @return bool Whether the site consented to usage data and crash reports.
 */
function wp_has_release_channel_usage_consent(): bool {
	if ( 'stable' === wp_get_release_channel() || wp_is_release_channel_usage_consent_disabled() ) {
		return false;
	}

	if ( ! get_site_option( 'release_channel_usage_consent' ) ) {
		return false;
	}

	/**
	 * Filters whether the site consented to usage data and crash reports.
	 *
	 * Only applied when the site opted in, so it can turn consent off but not on.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $consent Whether the site consented. Always true when the filter runs.
	 */
	return (bool) apply_filters( 'release_channel_usage_consent', true );
}

/**
 * Records or withdraws consent to usage data and crash reports.
 *
 * Consent is stored as the time it was given. It can only be given on a
 * non-stable channel.
 *
 * @since 7.3.0
 *
 * @param bool $consent Whether the site consents.
 * @return bool True if consent was stored or withdrawn, false otherwise.
 */
function wp_set_release_channel_usage_consent( bool $consent ): bool {
	if ( ! $consent ) {
		return delete_site_option( 'release_channel_usage_consent' );
	}

	if ( 'stable' === wp_get_release_channel() || wp_is_release_channel_usage_consent_disabled() ) {
		return false;
	}

	if ( get_site_option( 'release_channel_usage_consent' ) ) {
		return true;
	}

	return update_site_option( 'release_channel_usage_consent', time() );
}

/**
 * Returns the plugins release channels install.
 *
 * Keys are WordPress.org plugin slugs. Each value is the most stable channel
 * that installs the plugin, so a plugin listed for 'dev' is also installed
 * on Canary.
 *
 * @since 7.3.0
 *
 * @return array<string, string> Release channel slugs, keyed by plugin slug.
 */
function wp_get_release_channel_plugins(): array {
	$plugins = array(
		'gutenberg'           => 'preview',
		'ai'                  => 'canary',
		'mcp-adapter'         => 'canary',
		'performance-lab'     => 'canary',
		'preferred-languages' => 'canary',
		'presence-api'        => 'canary',
		'two-factor'          => 'canary',
	);

	/**
	 * Filters the plugins release channels install.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, string> $plugins Release channel slugs, keyed by WordPress.org plugin slug.
	 */
	$plugins = apply_filters( 'wp_release_channel_plugins', $plugins );

	if ( ! is_array( $plugins ) ) {
		return array();
	}

	return array_filter(
		$plugins,
		static function ( $channel, $slug ): bool {
			return is_string( $slug ) && '' !== $slug && wp_is_valid_release_channel( $channel );
		},
		ARRAY_FILTER_USE_BOTH
	);
}

/**
 * Returns the plugins a release channel installs.
 *
 * @since 7.3.0
 *
 * @param string $channel Optional. Release channel slug. Default the site's channel.
 * @return string[] WordPress.org plugin slugs.
 */
function wp_get_plugins_for_release_channel( string $channel = '' ): array {
	$channels = wp_get_release_channels();
	$position = array_search( '' === $channel ? wp_get_release_channel() : $channel, $channels, true );

	if ( false === $position ) {
		return array();
	}

	$slugs = array();

	foreach ( wp_get_release_channel_plugins() as $slug => $plugin_channel ) {
		if ( array_search( $plugin_channel, $channels, true ) <= $position ) {
			$slugs[] = $slug;
		}
	}

	return $slugs;
}
