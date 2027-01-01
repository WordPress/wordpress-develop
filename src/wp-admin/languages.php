<?php
/**
 * Manage Languages administration panel.
 *
 * @package WordPress
 * @subpackage Administration
 * @since 7.3.0
 */

/** WordPress Administration Bootstrap */
require_once __DIR__ . '/admin.php';

/** WordPress Translation Installation API */
require_once ABSPATH . 'wp-admin/includes/translation-install.php';

if ( ! current_user_can( 'install_languages' ) || ! current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) {
	wp_die( __( 'Sorry, you are not allowed to manage languages on this site.' ), 403 );
}

if ( is_multisite() && ! is_network_admin() ) {
	wp_redirect( network_admin_url( 'languages.php' ) );
	exit;
}

// Used in the HTML title tag.
$title        = __( 'Manage Languages' );
$parent_file  = is_network_admin() ? 'settings.php' : 'options-general.php';
$submenu_file = $parent_file;
$page_url     = self_admin_url( 'languages.php' );

$translations = wp_get_available_translations();

/**
 * Returns the display name of a locale.
 *
 * @param string $language_code Locale.
 * @return string Native name of the language, or the locale if the name is not known.
 */
$get_language_name = static function ( $language_code ) use ( $translations ) {
	if ( 'en_US' === $language_code ) {
		return 'English (United States)';
	}

	return $translations[ $language_code ]['native_name'] ?? $language_code;
};

// Note: This file runs in the global scope. Do not use `$locale`, as that would change the current locale.
$notices   = array();
$requested = array();

if ( isset( $_REQUEST['locales'] ) && is_array( $_REQUEST['locales'] ) ) {
	$requested = array_unique( array_filter( wp_unslash( $_REQUEST['locales'] ), 'is_string' ) );
}

if ( isset( $_POST['action'] ) && 'delete' === $_POST['action'] ) {
	check_admin_referer( 'delete-language-packs' );

	$deleted = 0;

	foreach ( $requested as $language_code ) {
		$result = wp_delete_language_pack( $language_code );

		if ( ! is_wp_error( $result ) ) {
			++$deleted;
			continue;
		}

		$message = '<p>' . sprintf(
			/* translators: 1: Language name, 2: Error message. */
			__( '<strong>%1$s:</strong> %2$s' ),
			esc_html( $get_language_name( $language_code ) ),
			esc_html( $result->get_error_message() )
		) . '</p>';

		$failed_files = $result->get_error_data();
		if ( is_array( $failed_files ) ) {
			$message .= '<ul class="ul-disc"><li><code>' . implode( '</code></li><li><code>', array_map( 'esc_html', $failed_files ) ) . '</code></li></ul>';
		}

		$notices[] = array( 'error', $message );
	}

	if ( ! $notices ) {
		wp_redirect( add_query_arg( 'deleted', $deleted, $page_url ) );
		exit;
	}
} else {
	$deleted = isset( $_GET['deleted'] ) ? absint( $_GET['deleted'] ) : 0;
}

if ( $deleted ) {
	$notices[] = array(
		'success',
		'<p>' . sprintf(
			/* translators: %s: Number of languages. */
			_n( '%s language removed.', '%s languages removed.', $deleted ),
			number_format_i18n( $deleted )
		) . '</p>',
	);
}

$packs      = wp_get_installed_language_packs();
$in_use     = wp_get_locales_in_use();
$can_delete = wp_can_install_language_pack();
$to_confirm = array();

if ( $can_delete && isset( $_GET['action'] ) && 'confirm-delete' === $_GET['action'] ) {
	foreach ( $requested as $language_code ) {
		if ( isset( $packs[ $language_code ] ) && $packs[ $language_code ]['removable'] && ! array_key_exists( $language_code, $in_use ) ) {
			$to_confirm[ $language_code ] = $packs[ $language_code ];
		}
	}

	if ( ! $to_confirm ) {
		$notices[] = array( 'error', '<p>' . __( 'Please select at least one unused language to remove.' ) . '</p>' );
	}
}

get_current_screen()->add_help_tab(
	array(
		'id'      => 'overview',
		'title'   => __( 'Overview' ),
		'content' =>
			'<p>' . __( 'This screen lists all installed languages and lets you remove the ones which are not in use. Removing a language deletes its translation files for WordPress, plugins, and themes. Your content is not changed.' ) . '</p>' .
			'<p>' . __( 'Languages which are in use cannot be removed. Custom translations are always preserved.' ) . '</p>' .
			'<p>' . __( 'You can install a removed language again by selecting it in the language setting.' ) . '</p>',
	)
);

require_once ABSPATH . 'wp-admin/admin-header.php';
?>
<div class="wrap">
<h1><?php echo esc_html( $title ); ?></h1>

<?php
foreach ( $notices as $notice ) {
	wp_admin_notice(
		$notice[1],
		array(
			'type'           => $notice[0],
			'dismissible'    => true,
			'paragraph_wrap' => false,
		)
	);
}

if ( $to_confirm ) :
	// Map the text domains to names. By convention, they match the directory names.
	$plugin_names = array();
	foreach ( get_plugins() as $plugin_file => $plugin_data ) {
		$plugin_names[ dirname( $plugin_file ) ] = $plugin_data['Name'];
	}

	$theme_names = array();
	foreach ( wp_get_themes() as $stylesheet => $theme ) {
		$theme_names[ $stylesheet ] = $theme->get( 'Name' );
	}
	?>
	<form method="post" action="<?php echo esc_url( $page_url ); ?>">
		<?php wp_nonce_field( 'delete-language-packs' ); ?>
		<input type="hidden" name="action" value="delete" />
		<p><?php _e( 'You are about to remove the following translations:' ); ?></p>

		<?php foreach ( $to_confirm as $language_code => $pack ) : ?>
			<input type="hidden" name="locales[]" value="<?php echo esc_attr( $language_code ); ?>" />
			<h2>
				<?php
				printf(
					/* translators: 1: Language name, 2: Locale, 3: File size. */
					__( '%1$s (%2$s, %3$s)' ),
					esc_html( $get_language_name( $language_code ) ),
					esc_html( $language_code ),
					esc_html( (string) size_format( $pack['size'], 1 ) )
				);
				?>
			</h2>
			<ul class="ul-disc">
				<?php if ( $pack['core'] ) : ?>
					<li><?php _e( 'WordPress' ); ?></li>
				<?php endif; ?>
				<?php foreach ( $pack['plugins'] as $slug ) : ?>
					<li>
						<?php
						/* translators: %s: Plugin name. */
						printf( __( 'Plugin: %s' ), esc_html( $plugin_names[ $slug ] ?? $slug ) );
						?>
					</li>
				<?php endforeach; ?>
				<?php foreach ( $pack['themes'] as $slug ) : ?>
					<li>
						<?php
						/* translators: %s: Theme name. */
						printf( __( 'Theme: %s' ), esc_html( $theme_names[ $slug ] ?? $slug ) );
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $pack['custom'] ) : ?>
				<p><?php _e( 'The following custom translation files will be preserved:' ); ?></p>
				<ul class="ul-disc">
					<?php foreach ( $pack['custom'] as $file ) : ?>
						<li><code><?php echo esc_html( $file ); ?></code></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endforeach; ?>

		<p><?php _e( 'Your content will not be changed, and you can install these languages again later.' ); ?></p>
		<p class="submit">
			<?php submit_button( __( 'Yes, remove these translations' ), 'primary', 'submit', false ); ?>
			<a class="button" href="<?php echo esc_url( $page_url ); ?>"><?php _e( 'Cancel' ); ?></a>
		</p>
	</form>
	<?php
else :
	// Always list US English, which is built in and has no language pack.
	$locales       = array_unique( array_merge( array( 'en_US' ), array_keys( $packs ) ) );
	$has_removable = false;

	if ( ! $can_delete ) {
		wp_admin_notice(
			__( 'Languages cannot be removed because WordPress does not have direct access to the filesystem.' ),
			array( 'type' => 'warning' )
		);
	}
	?>
	<p><?php _e( 'Languages which are not in use can be removed to free up disk space and to stop receiving translation updates for them.' ); ?></p>

	<form method="get" action="<?php echo esc_url( $page_url ); ?>">
		<input type="hidden" name="action" value="confirm-delete" />
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<td id="cb" class="manage-column column-cb check-column">
						<input id="cb-select-all-1" type="checkbox" />
						<label for="cb-select-all-1"><span class="screen-reader-text">
							<?php
							/* translators: Hidden accessibility text. */
							_e( 'Select All' );
							?>
						</span></label>
					</td>
					<th scope="col"><?php _e( 'Language' ); ?></th>
					<th scope="col"><?php _e( 'Status' ); ?></th>
					<th scope="col"><?php _e( 'Translations' ); ?></th>
					<th scope="col"><?php _e( 'Size' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $locales as $language_code ) :
				$pack          = $packs[ $language_code ] ?? null;
				$is_in_use     = array_key_exists( $language_code, $in_use );
				$is_removable  = $can_delete && $pack && $pack['removable'] && ! $is_in_use;
				$has_removable = $has_removable || $is_removable;
				$checkbox_id   = 'locale-' . $language_code;
				$contents      = array();

				if ( $pack && $pack['core'] ) {
					$contents[] = __( 'WordPress' );
				}

				if ( $pack && $pack['plugins'] ) {
					$contents[] = sprintf(
						/* translators: %s: Number of plugins. */
						_n( '%s plugin', '%s plugins', count( $pack['plugins'] ) ),
						number_format_i18n( count( $pack['plugins'] ) )
					);
				}

				if ( $pack && $pack['themes'] ) {
					$contents[] = sprintf(
						/* translators: %s: Number of themes. */
						_n( '%s theme', '%s themes', count( $pack['themes'] ) ),
						number_format_i18n( count( $pack['themes'] ) )
					);
				}
				?>
				<tr>
					<th scope="row" class="check-column">
						<?php if ( $is_removable ) : ?>
							<input type="checkbox" name="locales[]" id="<?php echo esc_attr( $checkbox_id ); ?>" value="<?php echo esc_attr( $language_code ); ?>" />
							<label for="<?php echo esc_attr( $checkbox_id ); ?>"><span class="screen-reader-text">
								<?php
								/* translators: Hidden accessibility text. %s: Language name. */
								printf( __( 'Select %s' ), esc_html( $get_language_name( $language_code ) ) );
								?>
							</span></label>
						<?php endif; ?>
					</th>
					<td><strong><?php echo esc_html( $get_language_name( $language_code ) ); ?></strong> <code><?php echo esc_html( $language_code ); ?></code></td>
					<td>
						<?php
						if ( $is_in_use && $in_use[ $language_code ] ) {
							/* translators: %s: List of places where the language is used. */
							printf( __( 'In use: %s' ), esc_html( wp_sprintf_l( '%l', $in_use[ $language_code ] ) ) );
						} elseif ( $is_in_use ) {
							_e( 'In use' );
						} elseif ( ! $pack['removable'] ) {
							_e( 'Custom translation' );
						} else {
							_e( 'Not in use' );
						}
						?>
					</td>
					<td><?php echo $contents ? esc_html( wp_sprintf_l( '%l', $contents ) ) : '&#8212;'; ?></td>
					<td><?php echo $pack && $pack['size'] ? esc_html( (string) size_format( $pack['size'], 1 ) ) : '&#8212;'; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $has_removable ) {
			submit_button( __( 'Remove selected languages' ), 'secondary', '' );
		}
		?>
	</form>
<?php endif; ?>
</div>
<?php
require_once ABSPATH . 'wp-admin/admin-footer.php';
