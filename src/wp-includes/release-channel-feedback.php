<?php
/**
 * Bug reporting for sites on a non-stable release channel.
 *
 * Only loaded when the site is on Preview, Dev or Canary. Adds a "Report a
 * problem" item to the admin bar that opens a pre-filled report in the right
 * tracker, and adds the channel to Site Health's debug data.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Returns the trackers a release channel tester can report to.
 *
 * @since 7.3.0
 *
 * @return array<string, string> Tracker label, keyed by tracker slug.
 */
function wp_get_release_channel_feedback_trackers(): array {
	return array(
		'core'      => __( 'WordPress core (Trac)' ),
		'gutenberg' => __( 'Block editor (GitHub)' ),
	);
}

/**
 * Returns the tracker that best fits the current screen.
 *
 * Block editor and Site Editor screens go to Gutenberg, everything else goes
 * to core Trac.
 *
 * @since 7.3.0
 *
 * @return string Tracker slug: 'core' or 'gutenberg'.
 */
function wp_get_release_channel_feedback_tracker(): string {
	$screen = is_admin() && function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( $screen instanceof WP_Screen && ( $screen->is_block_editor() || 'site-editor' === $screen->id ) ) {
		return 'gutenberg';
	}

	return 'core';
}

/**
 * Returns the environment details to pre-fill in a report.
 *
 * Kept to a short, safe list: no URLs, paths or plugin list. Testers can paste
 * the full Site Health info if a report needs it.
 *
 * @since 7.3.0
 *
 * @return array<string, string> Value, keyed by label.
 */
function wp_get_release_channel_feedback_environment(): array {
	$theme       = wp_get_theme();
	$environment = array(
		'WordPress'       => wp_get_wp_version(),
		'Release channel' => wp_get_release_channel(),
		'PHP'             => PHP_VERSION,
		'Theme'           => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
	);

	if ( defined( 'GUTENBERG_VERSION' ) && is_string( GUTENBERG_VERSION ) ) {
		$environment['Gutenberg'] = GUTENBERG_VERSION;
	}

	$screen = is_admin() && function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen instanceof WP_Screen ) {
		$environment['Screen'] = $screen->id;
	}

	return $environment;
}

/**
 * Returns the URL of a pre-filled report for a tracker.
 *
 * Reports open in the tracker's own new-ticket or new-issue form, so the
 * tester sees everything before anything is sent.
 *
 * @since 7.3.0
 *
 * @param string $tracker Tracker slug: 'core' or 'gutenberg'.
 * @return string Report URL.
 */
function wp_get_release_channel_feedback_url( string $tracker ): string {
	$environment = '';
	foreach ( wp_get_release_channel_feedback_environment() as $label => $value ) {
		$environment .= "* {$label}: {$value}\n";
	}

	if ( 'gutenberg' === $tracker ) {
		$body = "### Description\n\n\n\n" .
			"### Step-by-step reproduction instructions\n\n1. \n\n" .
			"### Expected\n\n\n\n" .
			"### Actual\n\n\n\n" .
			"### Environment info\n\n{$environment}\n" .
			"- [ ] The problem still happens with other plugins deactivated.\n";

		return 'https://github.com/WordPress/gutenberg/issues/new?' . http_build_query(
			array(
				'labels' => '[Type] Bug',
				'body'   => $body,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	$description = "== Steps to reproduce ==\n1. \n\n" .
		"== Expected ==\n\n\n" .
		"== Actual ==\n\n\n" .
		"== Environment ==\n{$environment}\n" .
		"Does the problem still happen with other plugins deactivated?\n";

	return 'https://core.trac.wordpress.org/newticket?' . http_build_query(
		array(
			'description' => $description,
			'version'     => 'trunk',
			'keywords'    => wp_get_release_channel(),
		),
		'',
		'&',
		PHP_QUERY_RFC3986
	);
}

/**
 * Returns a prompt a tester can paste into an AI assistant to file the report.
 *
 * The prompt names both trackers and how each expects reports, so the
 * assistant can pick the right one, check for an existing report and help
 * write it up. The tester still describes the problem and submits it.
 *
 * @since 7.3.0
 *
 * @return string Prompt text.
 */
function wp_get_release_channel_feedback_prompt(): string {
	$channel     = wp_get_release_channel();
	$environment = '';
	foreach ( wp_get_release_channel_feedback_environment() as $label => $value ) {
		$environment .= "- {$label}: {$value}\n";
	}

	$suggested = 'gutenberg' === wp_get_release_channel_feedback_tracker()
		? 'This happened in the block editor, so it probably belongs in Gutenberg.'
		: 'This happened outside the block editor, so it probably belongs in WordPress core Trac.';

	return "I'm testing WordPress on the {$channel} release channel and ran into a problem. Please help me report it.\n\n" .
		"1. Ask me for the steps to reproduce, what I expected and what happened instead, if I haven't said below.\n" .
		"2. Pick the right tracker. {$suggested}\n" .
		"   - WordPress core: https://core.trac.wordpress.org/newticket - uses Trac WikiFormatting; set Version to trunk and add the keyword {$channel}.\n" .
		"   - Block editor and Site Editor: https://github.com/WordPress/gutenberg/issues/new?template=Bug_report.yml - use the Bug report form.\n" .
		"3. Search that tracker for an existing report first, and link it if there is one.\n" .
		"4. Write the report with a short summary, steps to reproduce, expected and actual results, and the environment below. Leave out site URLs and anything private.\n" .
		"5. Show me the final report before it is submitted, or give me a pre-filled link to open and submit myself.\n\n" .
		"Environment:\n{$environment}\n" .
		"The problem:\n";
}

/**
 * Adds the "Report a problem" menu to the admin bar.
 *
 * @since 7.3.0
 *
 * @param WP_Admin_Bar $wp_admin_bar The admin bar instance.
 */
function wp_release_channel_feedback_admin_bar_menu( WP_Admin_Bar $wp_admin_bar ): void {
	if ( ! current_user_can( 'view_site_health_checks' ) ) {
		return;
	}

	$wp_admin_bar->add_node(
		array(
			'id'     => 'release-channel-feedback',
			'parent' => 'top-secondary',
			'title'  => __( 'Report a problem' ),
			'href'   => wp_get_release_channel_feedback_url( wp_get_release_channel_feedback_tracker() ),
			'meta'   => array( 'target' => '_blank' ),
		)
	);

	foreach ( wp_get_release_channel_feedback_trackers() as $tracker => $label ) {
		$wp_admin_bar->add_node(
			array(
				'id'     => 'release-channel-feedback-' . $tracker,
				'parent' => 'release-channel-feedback',
				'title'  => $label,
				'href'   => wp_get_release_channel_feedback_url( $tracker ),
				'meta'   => array( 'target' => '_blank' ),
			)
		);
	}

	$wp_admin_bar->add_node(
		array(
			'id'     => 'release-channel-feedback-prompt',
			'parent' => 'release-channel-feedback',
			'title'  => __( 'Copy a prompt for your AI assistant' ),
			'href'   => '#',
		)
	);

	wp_add_inline_script( 'admin-bar', wp_get_release_channel_feedback_script() );
}

/**
 * Returns the script behind the "Report a problem" menu.
 *
 * It copies the AI assistant prompt to the clipboard, and opens the full
 * report URLs: esc_url() strips encoded line breaks from admin bar links.
 *
 * @since 7.3.0
 *
 * @return string JavaScript.
 */
function wp_get_release_channel_feedback_script(): string {
	$reports = array(
		'release-channel-feedback' => wp_get_release_channel_feedback_url( wp_get_release_channel_feedback_tracker() ),
	);
	foreach ( array_keys( wp_get_release_channel_feedback_trackers() ) as $tracker ) {
		$reports[ 'release-channel-feedback-' . $tracker ] = wp_get_release_channel_feedback_url( $tracker );
	}

	$data = wp_json_encode(
		array(
			'reports' => $reports,
			'prompt'  => wp_get_release_channel_feedback_prompt(),
			'copied'  => __( 'Copied. Paste it into your AI assistant.' ),
			'manual'  => __( 'Copy this prompt and paste it into your AI assistant:' ),
		),
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES
	);

	return <<<JS
( function ( data ) {
	var openReport = function ( event ) {
		var link = event.target.closest && event.target.closest( '#wpadminbar a' );
		var id   = link && link.parentNode.id.replace( 'wp-admin-bar-', '' );
		if ( id && data.reports.hasOwnProperty( id ) ) {
			link.href = data.reports[ id ];
		}
	};
	document.addEventListener( 'click', openReport );
	document.addEventListener( 'auxclick', openReport );
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest && event.target.closest( '#wp-admin-bar-release-channel-feedback-prompt a' );
		if ( ! link ) {
			return;
		}
		event.preventDefault();
		var label = link.textContent;
		var done = function () {
			link.textContent = data.copied;
			setTimeout( function () {
				link.textContent = label;
			}, 3000 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( data.prompt ).then( done, function () {
				window.prompt( data.manual, data.prompt );
			} );
		} else {
			window.prompt( data.manual, data.prompt );
		}
	} );
} )( {$data} );
JS;
}

/**
 * Adds the release channel to Site Health's debug data.
 *
 * @since 7.3.0
 *
 * @param array<string, mixed> $info Debug information sections.
 * @return array<string, mixed> Debug information sections.
 */
function wp_release_channel_feedback_debug_information( array $info ): array {
	$fields = array(
		'channel' => array(
			'label' => __( 'Release channel' ),
			'value' => wp_get_release_channel(),
		),
		'locked'  => array(
			'label' => __( 'Locked' ),
			'value' => wp_is_release_channel_locked() ? __( 'Yes' ) : __( 'No' ),
			'debug' => wp_is_release_channel_locked(),
		),
	);

	if ( function_exists( 'wp_get_release_channel_plugins' ) ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = wp_get_release_channel_plugins();
		$active  = array();
		foreach ( is_array( $plugins ) ? array_keys( $plugins ) : array() as $slug ) {
			foreach ( array_keys( get_plugins( '/' . $slug ) ) as $file ) {
				if ( is_plugin_active( $slug . '/' . $file ) ) {
					$active[] = $slug;
					break;
				}
			}
		}

		$fields['plugins'] = array(
			'label' => __( 'Active channel plugins' ),
			'value' => $active ? implode( ', ', $active ) : __( 'None' ),
		);
	}

	$info['wp-release-channel'] = array(
		'label'  => __( 'Release channel' ),
		'fields' => $fields,
	);

	return $info;
}
