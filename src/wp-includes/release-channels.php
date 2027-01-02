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
	}

	return $updated;
}

/**
 * Loads bug reporting for sites on a non-stable release channel.
 *
 * Stable sites never load it.
 *
 * @since 7.3.0
 */
function wp_maybe_load_release_channel_feedback(): void {
	if ( 'stable' === wp_get_release_channel() ) {
		return;
	}

	require_once ABSPATH . WPINC . '/release-channel-feedback.php';

	add_action( 'admin_bar_menu', 'wp_release_channel_feedback_admin_bar_menu', 100 );
	add_filter( 'debug_information', 'wp_release_channel_feedback_debug_information' );
}
