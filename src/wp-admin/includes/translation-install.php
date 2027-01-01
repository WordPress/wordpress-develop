<?php
/**
 * WordPress Translation Installation Administration API
 *
 * @package WordPress
 * @subpackage Administration
 */


/**
 * Retrieve translations from WordPress Translation API.
 *
 * @since 4.0.0
 *
 * @param string       $type Type of translations. Accepts 'plugins', 'themes', 'core'.
 * @param array|object $args Translation API arguments. Optional.
 * @return array|WP_Error {
 *     On success an associative array of translations, WP_Error on failure.
 *
 *     @type array $translations {
 *         List of translations, each an array of data.
 *
 *         @type array ...$0 {
 *             @type string   $language     Language code.
 *             @type string   $version      WordPress version.
 *             @type string   $updated      Date the translation was last updated, in MySQL datetime format.
 *             @type string   $english_name English name of the language.
 *             @type string   $native_name  Native name of the language.
 *             @type string   $package      URL to download the translation package.
 *             @type string[] $iso          Array of ISO language codes.
 *             @type array    $strings      Array of translated strings used in the installation process.
 *         }
 *     }
 * }
 */
function translations_api( $type, $args = null ) {
	if ( ! in_array( $type, array( 'plugins', 'themes', 'core' ), true ) ) {
		return new WP_Error( 'invalid_type', __( 'Invalid translation type.' ) );
	}

	/**
	 * Allows a plugin to override the WordPress.org Translation Installation API entirely.
	 *
	 * @since 4.0.0
	 *
	 * @param false|array $result The result array. Default false.
	 * @param string      $type   The type of translations being requested.
	 * @param object      $args   Translation API arguments.
	 */
	$res = apply_filters( 'translations_api', false, $type, $args );

	if ( false === $res ) {
		$url      = 'http://api.wordpress.org/translations/' . $type . '/1.0/';
		$http_url = $url;
		$ssl      = wp_http_supports( array( 'ssl' ) );
		if ( $ssl ) {
			$url = set_url_scheme( $url, 'https' );
		}

		$options = array(
			'timeout' => 3,
			'body'    => array(
				'wp_version' => wp_get_wp_version(),
				'locale'     => get_locale(),
				'version'    => $args['version'], // Version of plugin, theme or core.
			),
		);

		if ( 'core' !== $type ) {
			$options['body']['slug'] = $args['slug']; // Plugin or theme slug.
		}

		$request = wp_remote_post( $url, $options );

		if ( $ssl && is_wp_error( $request ) ) {
			wp_trigger_error(
				__FUNCTION__,
				sprintf(
					/* translators: %s: Support forums URL. */
					__( 'An unexpected error occurred. Something may be wrong with WordPress.org or this server&#8217;s configuration. If you continue to have problems, please try the <a href="%s">support forums</a>.' ),
					__( 'https://wordpress.org/support/forums/' )
				) . ' ' . __( '(WordPress could not establish a secure connection to WordPress.org. Please contact your server administrator.)' ),
				headers_sent() || WP_DEBUG ? E_USER_WARNING : E_USER_NOTICE
			);

			$request = wp_remote_post( $http_url, $options );
		}

		if ( is_wp_error( $request ) ) {
			$res = new WP_Error(
				'translations_api_failed',
				sprintf(
					/* translators: %s: Support forums URL. */
					__( 'An unexpected error occurred. Something may be wrong with WordPress.org or this server&#8217;s configuration. If you continue to have problems, please try the <a href="%s">support forums</a>.' ),
					__( 'https://wordpress.org/support/forums/' )
				),
				$request->get_error_message()
			);
		} else {
			$res = json_decode( wp_remote_retrieve_body( $request ), true );
			if ( ! is_object( $res ) && ! is_array( $res ) ) {
				$res = new WP_Error(
					'translations_api_failed',
					sprintf(
						/* translators: %s: Support forums URL. */
						__( 'An unexpected error occurred. Something may be wrong with WordPress.org or this server&#8217;s configuration. If you continue to have problems, please try the <a href="%s">support forums</a>.' ),
						__( 'https://wordpress.org/support/forums/' )
					),
					wp_remote_retrieve_body( $request )
				);
			}
		}
	}

	/**
	 * Filters the Translation Installation API response results.
	 *
	 * @since 4.0.0
	 *
	 * @param array|WP_Error $res  {
	 *     On success an associative array of translations, WP_Error on failure.
	 *
	 *     @type array $translations {
	 *         List of translations, each an array of data.
	 *
	 *         @type array ...$0 {
	 *             @type string   $language     Language code.
	 *             @type string   $version      WordPress version.
	 *             @type string   $updated      Date the translation was last updated, in MySQL datetime format.
	 *             @type string   $english_name English name of the language.
	 *             @type string   $native_name  Native name of the language.
	 *             @type string   $package      URL to download the translation package.
	 *             @type string[] $iso          Array of ISO language codes.
	 *             @type array    $strings      Array of translated strings used in the installation process.
	 *         }
	 *     }
	 * }
	 * @param string         $type The type of translations being requested.
	 * @param object         $args Translation API arguments.
	 */
	return apply_filters( 'translations_api_result', $res, $type, $args );
}

/**
 * Get available translations from the WordPress.org API.
 *
 * @since 4.0.0
 *
 * @see translations_api()
 *
 * @return array {
 *     Array of translations keyed by the language code, each an associative array of data.
 *     If the API response results in an error, an empty array will be returned.
 *
 *     @type array ...$0 {
 *         @type string   $language     Language code.
 *         @type string   $version      WordPress version.
 *         @type string   $updated      Date the translation was last updated, in MySQL datetime format.
 *         @type string   $english_name English name of the language.
 *         @type string   $native_name  Native name of the language.
 *         @type string   $package      URL to download the translation package.
 *         @type string[] $iso          Array of ISO language codes.
 *         @type array    $strings      Array of translated strings used in the installation process.
 *     }
 * }
 */
function wp_get_available_translations() {
	if ( ! wp_installing() ) {
		$translations = get_site_transient( 'available_translations' );
		if ( false !== $translations ) {
			return $translations;
		}
	}

	$api = translations_api( 'core', array( 'version' => wp_get_wp_version() ) );

	if ( is_wp_error( $api ) || empty( $api['translations'] ) ) {
		return array();
	}

	$translations = array();
	// Key the array with the language code.
	foreach ( $api['translations'] as $translation ) {
		$translations[ $translation['language'] ] = $translation;
	}

	if ( ! defined( 'WP_INSTALLING' ) ) {
		set_site_transient( 'available_translations', $translations, 3 * HOUR_IN_SECONDS );
	}

	return $translations;
}

/**
 * Output the select form for the language selection on the installation screen.
 *
 * @since 4.0.0
 *
 * @global string $wp_local_package Locale code of the package.
 *
 * @param array[] $languages Array of available languages (populated via the Translation API).
 */
function wp_install_language_form( $languages ) {
	global $wp_local_package;

	$installed_languages = get_available_languages();

	echo "<label for='language'>Select a default language</label>\n";
	echo "<select size='14' name='language' id='language'>\n";
	echo '<option value="" lang="en" selected="selected" data-continue="Continue" data-installed="1">English (United States)</option>';
	echo "\n";

	if ( ! empty( $wp_local_package ) && isset( $languages[ $wp_local_package ] ) ) {
		if ( isset( $languages[ $wp_local_package ] ) ) {
			$language = $languages[ $wp_local_package ];
			printf(
				'<option value="%s" lang="%s" data-continue="%s"%s>%s</option>' . "\n",
				esc_attr( $language['language'] ),
				esc_attr( current( $language['iso'] ) ),
				esc_attr( $language['strings']['continue'] ? $language['strings']['continue'] : 'Continue' ),
				in_array( $language['language'], $installed_languages, true ) ? ' data-installed="1"' : '',
				esc_html( $language['native_name'] )
			);

			unset( $languages[ $wp_local_package ] );
		}
	}

	foreach ( $languages as $language ) {
		printf(
			'<option value="%s" lang="%s" data-continue="%s"%s>%s</option>' . "\n",
			esc_attr( $language['language'] ),
			esc_attr( current( $language['iso'] ) ),
			esc_attr( $language['strings']['continue'] ? $language['strings']['continue'] : 'Continue' ),
			in_array( $language['language'], $installed_languages, true ) ? ' data-installed="1"' : '',
			esc_html( $language['native_name'] )
		);
	}
	echo "</select>\n";
	echo '<p class="step"><span class="spinner"></span><input id="language-continue" type="submit" class="button button-primary button-large" value="Continue" /></p>';
}

/**
 * Download a language pack.
 *
 * @since 4.0.0
 *
 * @see wp_get_available_translations()
 *
 * @param string $download Language code to download.
 * @return string|false Returns the language code if successfully downloaded
 *                      (or already installed), or false on failure.
 */
function wp_download_language_pack( $download ) {
	// Check if the translation is already installed.
	if ( in_array( $download, get_available_languages(), true ) ) {
		return $download;
	}

	if ( ! wp_is_file_mod_allowed( 'download_language_pack' ) ) {
		return false;
	}

	// Confirm the translation is one we can download.
	$translations = wp_get_available_translations();
	if ( ! $translations ) {
		return false;
	}
	foreach ( $translations as $translation ) {
		if ( $translation['language'] === $download ) {
			$translation_to_load = true;
			break;
		}
	}

	if ( empty( $translation_to_load ) ) {
		return false;
	}
	$translation = (object) $translation;

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	$skin              = new Automatic_Upgrader_Skin();
	$upgrader          = new Language_Pack_Upgrader( $skin );
	$translation->type = 'core';
	$result            = $upgrader->upgrade( $translation, array( 'clear_update_cache' => false ) );

	if ( ! $result || is_wp_error( $result ) ) {
		return false;
	}

	return $translation->language;
}

/**
 * Check if WordPress has access to the filesystem without asking for
 * credentials.
 *
 * @since 4.0.0
 *
 * @return bool Returns true on success, false on failure.
 */
function wp_can_install_language_pack() {
	if ( ! wp_is_file_mod_allowed( 'can_install_language_pack' ) ) {
		return false;
	}

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	$skin     = new Automatic_Upgrader_Skin();
	$upgrader = new Language_Pack_Upgrader( $skin );
	$upgrader->init();

	$check = $upgrader->fs_connect( array( WP_CONTENT_DIR, WP_LANG_DIR ) );

	if ( ! $check || is_wp_error( $check ) ) {
		return false;
	}

	return true;
}

/**
 * Retrieves the language packs installed in the languages directory, keyed by locale.
 *
 * Only translations generated by GlotPress, the software behind translate.wordpress.org,
 * are treated as language pack files. All other translations are considered custom
 * and are reported separately, so that they can be preserved.
 *
 * @since 7.3.0
 *
 * @return array[] {
 *     Array of installed language packs keyed by locale.
 *
 *     @type array ...$0 {
 *         @type string[] $core      Text domains of the core translations in the language pack.
 *         @type string[] $plugins   Text domains of the plugin translations in the language pack.
 *         @type string[] $themes    Text domains of the theme translations in the language pack.
 *         @type string[] $files     Language pack files, relative to the languages directory.
 *         @type string[] $custom    Custom translation files, relative to the languages directory.
 *         @type int      $size      Total size of the language pack files in bytes.
 *         @type bool     $removable Whether the language pack can be removed. False if there are no
 *                                   language pack files, or if the main core translation is custom.
 *     }
 * }
 *
 * @phpstan-return array<string, array{
 *     core: string[],
 *     plugins: string[],
 *     themes: string[],
 *     files: string[],
 *     custom: string[],
 *     size: int,
 *     removable: bool,
 * }>
 */
function wp_get_installed_language_packs() {
	$packs        = array();
	$core_domains = array( 'default', 'admin', 'admin-network', 'continents-cities' );

	foreach ( array( 'core', 'plugins', 'themes' ) as $type ) {
		$subdir = 'core' === $type ? '' : "$type/";
		$dir    = WP_LANG_DIR . '/' . $subdir;

		if ( ! is_dir( $dir ) ) {
			continue;
		}

		$dir_files = scandir( $dir );
		if ( ! $dir_files ) {
			continue;
		}

		// Group the files by name, without the extension and the hash used for script translations.
		$groups = array();
		foreach ( $dir_files as $file ) {
			if ( preg_match( '/^(.+?)(?:\.(?:po|mo|l10n\.php)|-[0-9a-f]{32}\.json)$/', $file, $match ) && is_file( $dir . $file ) ) {
				$groups[ $match[1] ][] = $file;
			}
		}

		$translations = wp_get_installed_translations( $type );

		foreach ( $groups as $name => $files ) {
			if ( ! preg_match( '/^(?:(.+)-)?([a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?)$/', $name, $match ) ) {
				continue;
			}

			$domain = '' === $match[1] ? 'default' : $match[1];
			$locale = $match[2];

			if ( ! isset( $packs[ $locale ] ) ) {
				$packs[ $locale ] = array(
					'core'      => array(),
					'plugins'   => array(),
					'themes'    => array(),
					'files'     => array(),
					'custom'    => array(),
					'size'      => 0,
					'removable' => false,
				);
			}

			$generator = $translations[ $domain ][ $locale ]['X-Generator'] ?? '';
			$is_pack   = str_starts_with( $generator, 'GlotPress/' )
				&& ( 'core' !== $type || in_array( $domain, $core_domains, true ) );

			if ( $is_pack ) {
				$packs[ $locale ][ $type ][] = $domain;
			}

			foreach ( $files as $file ) {
				if ( $is_pack ) {
					$packs[ $locale ]['files'][] = $subdir . $file;
					$packs[ $locale ]['size']   += (int) filesize( $dir . $file );
				} else {
					$packs[ $locale ]['custom'][] = $subdir . $file;
				}
			}
		}
	}

	foreach ( $packs as $locale => $pack ) {
		/*
		 * A locale stays available, and keeps receiving translation updates,
		 * for as long as its main core translation exists.
		 */
		$has_custom_core = array_intersect( array( "$locale.mo", "$locale.l10n.php" ), $pack['custom'] );

		// Skip custom files which merely look like they belong to a locale.
		if ( ! $pack['files'] && ! $has_custom_core ) {
			unset( $packs[ $locale ] );
			continue;
		}

		$packs[ $locale ]['removable'] = $pack['files'] && ! $has_custom_core;
	}

	ksort( $packs );

	return $packs;
}

/**
 * Retrieves the locales which are in use, along with the reasons why.
 *
 * Takes into account the built-in US English locale, the site language, and the languages
 * selected in user profiles. On multisite, all networks and sites are checked.
 *
 * @since 7.3.0
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @return array<string, string[]> Array of human-readable reasons keyed by locale.
 */
function wp_get_locales_in_use() {
	global $wpdb;

	$in_use = array(
		'en_US' => array( __( 'Built-in language' ) ),
	);

	if ( is_multisite() ) {
		$network_ids = get_networks(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $network_ids as $network_id ) {
			$locale = get_network_option( $network_id, 'WPLANG' );

			if ( $locale && is_string( $locale ) ) {
				$in_use[ $locale ]['network'] = __( 'Network default language' );
			}
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		// Query the options directly, to avoid loading all autoloaded options of every site into memory.
		$site_counts = array();
		$suppress    = $wpdb->suppress_errors();
		foreach ( $site_ids as $site_id ) {
			$table  = $wpdb->get_blog_prefix( $site_id ) . 'options';
			$locale = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $table, 'WPLANG' ) );

			if ( $locale ) {
				$site_counts[ $locale ] = ( $site_counts[ $locale ] ?? 0 ) + 1;
			}
		}
		$wpdb->suppress_errors( $suppress );

		foreach ( $site_counts as $locale => $count ) {
			$in_use[ $locale ]['sites'] = sprintf(
				/* translators: %s: Number of sites. */
				_n( '%s site', '%s sites', $count ),
				number_format_i18n( $count )
			);
		}
	} else {
		$locale = get_option( 'WPLANG' );

		if ( $locale && is_string( $locale ) ) {
			$in_use[ $locale ]['site'] = __( 'Site language' );
		}
	}

	// The locale can also be set by the WPLANG constant or the 'locale' filter.
	$locales = array( get_locale() );
	if ( defined( 'WPLANG' ) && WPLANG ) {
		$locales[] = WPLANG;
	}

	foreach ( $locales as $locale ) {
		if ( empty( $in_use[ $locale ] ) ) {
			$in_use[ $locale ]['site'] = __( 'Site language' );
		}
	}

	$user_counts = $wpdb->get_results( "SELECT meta_value AS locale, COUNT(*) AS count FROM $wpdb->usermeta WHERE meta_key = 'locale' AND meta_value <> '' GROUP BY meta_value" );

	foreach ( (array) $user_counts as $row ) {
		$in_use[ $row->locale ]['users'] = sprintf(
			/* translators: %s: Number of users. */
			_n( '%s user profile', '%s user profiles', (int) $row->count ),
			number_format_i18n( (int) $row->count )
		);
	}

	$in_use = array_map( 'array_values', $in_use );

	/**
	 * Filters the locales which are in use.
	 *
	 * Allows plugins, for example multilingual plugins, to flag additional locales as in use
	 * and thereby prevent the removal of their language packs. Locales detected by WordPress
	 * can not be removed from the list.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, string[]> $in_use Array of human-readable reasons keyed by locale.
	 */
	$filtered = apply_filters( 'wp_locales_in_use', $in_use );

	if ( ! is_array( $filtered ) ) {
		return $in_use;
	}

	return array_map(
		static function ( $reasons ) {
			return array_filter( (array) $reasons, 'is_string' );
		},
		$filtered + $in_use
	);
}

/**
 * Removes an installed language pack.
 *
 * Deletes the core, plugin, and theme translations of a locale. Custom translations
 * and unrelated files are preserved. Locales which are in use can not be removed.
 *
 * @since 7.3.0
 *
 * @see wp_get_installed_language_packs()
 * @see wp_get_locales_in_use()
 *
 * @global WP_Filesystem_Base $wp_filesystem WordPress filesystem subclass.
 *
 * @param string $locale Locale of the language pack to remove.
 * @return true|WP_Error True on success, WP_Error on failure. If some of the files could not be
 *                       removed, the error data contains their paths relative to the languages directory.
 */
function wp_delete_language_pack( $locale ) {
	global $wp_filesystem;

	$packs = wp_get_installed_language_packs();

	if ( ! isset( $packs[ $locale ] ) ) {
		return new WP_Error( 'language_not_installed', __( 'The language is not installed.' ) );
	}

	if ( array_key_exists( $locale, wp_get_locales_in_use() ) ) {
		return new WP_Error( 'language_in_use', __( 'The language is in use and cannot be removed.' ) );
	}

	if ( ! $packs[ $locale ]['removable'] ) {
		return new WP_Error( 'language_custom', __( 'The language uses a custom translation and cannot be removed.' ) );
	}

	if ( ! wp_can_install_language_pack() ) {
		return new WP_Error( 'fs_unavailable', __( 'Could not access filesystem.' ) );
	}

	$lang_dir = $wp_filesystem->wp_lang_dir();
	if ( ! $lang_dir ) {
		return new WP_Error( 'fs_no_lang_dir', __( 'Unable to locate WordPress language directory.' ) );
	}

	$lang_dir = trailingslashit( $lang_dir );
	$failed   = array();

	foreach ( $packs[ $locale ]['files'] as $file ) {
		if ( ! $wp_filesystem->delete( $lang_dir . $file, false, 'f' ) && $wp_filesystem->exists( $lang_dir . $file ) ) {
			$failed[] = $file;
		}
	}

	foreach ( array( '/', '/plugins/', '/themes/' ) as $path ) {
		wp_cache_delete( md5( WP_LANG_DIR . $path ), 'translation_files' );
	}

	// Discard pending translation updates, as they would install the language again.
	wp_clean_update_cache();

	$deferred_updates = wp_get_deferred_translation_updates();
	if ( $deferred_updates ) {
		wp_set_deferred_translation_updates( wp_list_filter( $deferred_updates, array( 'language' => $locale ), 'NOT' ) );
	}

	/**
	 * Fires after an attempt to remove a language pack.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $locale Locale of the language pack.
	 * @param string[] $failed Files which could not be removed, relative to the languages directory.
	 */
	do_action( 'deleted_language_pack', $locale, $failed );

	if ( $failed ) {
		return new WP_Error( 'could_not_remove_language', __( 'Some translation files could not be removed.' ), $failed );
	}

	return true;
}
