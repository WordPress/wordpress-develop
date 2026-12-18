<?php
/**
 * Core Abilities registration.
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 6.9.0
 */

declare( strict_types = 1 );

require_once __DIR__ . '/abilities/class-wp-abilities-content.php';
require_once __DIR__ . '/abilities/class-wp-abilities-media.php';
require_once __DIR__ . '/abilities/class-wp-abilities-settings.php';
require_once __DIR__ . '/abilities/class-wp-abilities-terms.php';
require_once __DIR__ . '/abilities/class-wp-abilities-users.php';

/**
 * Registers the core ability categories.
 *
 * @since 6.9.0
 * @since 7.2.0 Added the `content` category.
 */
function wp_register_core_ability_categories(): void {
	wp_register_ability_category(
		'site',
		array(
			'label'       => __( 'Site' ),
			'description' => __( 'Abilities that retrieve or modify site information and settings.' ),
		)
	);

	wp_register_ability_category(
		'user',
		array(
			'label'       => __( 'User' ),
			'description' => __( 'Abilities that retrieve or modify user information and settings.' ),
		)
	);

	wp_register_ability_category(
		'content',
		array(
			'label'       => __( 'Content' ),
			'description' => __( 'Abilities that retrieve or manage posts and other content.' ),
		)
	);
}

/**
 * Registers the default core abilities.
 *
 * @since 6.9.0
 * @since 7.2.0 Added the `core/content-query`, `core/settings-get`, and `core/users-query` abilities.
 * @since 7.3.0 Added the `core/content-create`, `core/content-update`, `core/content-delete`, `core/settings-update`, `core/user-create`, `core/user-update`, `core/user-delete`, `core/terms-query`, `core/media-query`, `core/term-create`, `core/term-update`, and `core/term-delete` abilities.
 *              Added the `site_health` field to the `core/get-environment-info` ability.
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 */
function wp_register_core_abilities(): void {
	$category_site = 'site';
	$category_user = 'user';

	$site_info_properties = array(
		'name'        => array(
			'type'        => 'string',
			'title'       => __( 'Site Title' ),
			'description' => __( 'The site title.' ),
		),
		'description' => array(
			'type'        => 'string',
			'title'       => __( 'Tagline' ),
			'description' => __( 'The site tagline.' ),
		),
		'url'         => array(
			'type'        => 'string',
			'title'       => __( 'Site Address (URL)' ),
			'description' => __( 'The public URL where visitors access the site. May differ from the WordPress installation URL.' ),
		),
		'wpurl'       => array(
			'type'        => 'string',
			'title'       => __( 'WordPress Address (URL)' ),
			'description' => __( 'The URL where WordPress core files are served. May differ from the public site URL.' ),
		),
		'admin_email' => array(
			'type'        => 'string',
			'title'       => __( 'Administration Email Address' ),
			'description' => __( 'The site administrator email address.' ),
		),
		'charset'     => array(
			'type'        => 'string',
			'title'       => __( 'Site Charset' ),
			'description' => __( 'The site character encoding.' ),
		),
		'language'    => array(
			'type'        => 'string',
			'title'       => __( 'Site Language' ),
			'description' => __( 'The site locale in dash form (e.g. en-US).' ),
		),
		'version'     => array(
			'type'        => 'string',
			'title'       => __( 'WordPress Version' ),
			'description' => __( 'The WordPress core version running on this site.' ),
		),
	);
	$site_info_fields     = array_keys( $site_info_properties );

	wp_register_ability(
		'core/get-site-info',
		array(
			'label'                 => __( 'Get Site Information' ),
			'description'           => __( 'Returns site information configured in WordPress. By default returns all fields, or optionally a filtered subset.' ),
			'category'              => $category_site,
			'input_schema'          => array(
				'type'                 => 'object',
				'properties'           => array(
					'fields' => array(
						'type'        => 'array',
						'items'       => array(
							'type' => 'string',
							'enum' => $site_info_fields,
						),
						'description' => __( 'Optional: Limit response to specific fields. If omitted, all fields are returned.' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'         => array(
				'type'                 => 'object',
				'properties'           => $site_info_properties,
				'additionalProperties' => false,
			),
			'execute_callback'      => static function ( $input = array() ) use ( $site_info_fields ): array {
				$input            = rest_sanitize_object( $input );
				$requested_fields = rest_sanitize_array( $input['fields'] ?? array() );
				if ( empty( $requested_fields ) ) {
					$requested_fields = $site_info_fields;
				}

				$result = array();
				foreach ( $requested_fields as $field ) {
					if ( 'language' === $field ) {
						$result[ $field ] = str_replace( '_', '-', get_locale() );
					} else {
						$result[ $field ] = get_bloginfo( $field );
					}
				}

				return $result;
			},
			'required_capabilities' => array( 'manage_options' ),
			'meta'                  => array(
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'      => true,
			),
		)
	);

	$user_info_properties = array(
		'id'              => array(
			'type'        => 'integer',
			'title'       => __( 'User ID' ),
			'description' => __( 'Unique identifier for the user.' ),
		),
		'display_name'    => array(
			'type'        => 'string',
			'title'       => __( 'Display Name' ),
			'description' => __( 'Public-facing name selected by the user.' ),
		),
		'user_nicename'   => array(
			'type'        => 'string',
			'title'       => __( 'User Nicename' ),
			'description' => __( 'URL-friendly slug for the user. Defaults to the username.' ),
		),
		'user_login'      => array(
			'type'        => 'string',
			'title'       => __( 'Username' ),
			'description' => __( 'Login identifier for the user. Cannot be changed once set.' ),
		),
		'roles'           => array(
			'type'        => 'array',
			'title'       => __( 'Roles' ),
			'description' => __( 'Roles assigned to the user, such as administrator, editor, author, contributor, or subscriber.' ),
			'items'       => array(
				'type' => 'string',
			),
		),
		'locale'          => array(
			'type'        => 'string',
			'title'       => __( 'Language' ),
			'description' => __( 'Locale code for the user, such as en_US.' ),
		),
		'first_name'      => array(
			'type'        => 'string',
			'title'       => __( 'First Name' ),
			'description' => __( 'Given name.' ),
		),
		'last_name'       => array(
			'type'        => 'string',
			'title'       => __( 'Last Name' ),
			'description' => __( 'Family name.' ),
		),
		'nickname'        => array(
			'type'        => 'string',
			'title'       => __( 'Nickname' ),
			'description' => __( 'Informal name. Defaults to the username.' ),
		),
		'description'     => array(
			'type'        => 'string',
			'title'       => __( 'Biographical Info' ),
			'description' => __( 'User-authored biography. May be empty.' ),
		),
		'user_url'        => array(
			'type'        => 'string',
			'title'       => __( 'Website' ),
			'description' => __( 'Personal website URL.' ),
		),
		'user_email'      => array(
			'type'        => 'string',
			'title'       => __( 'Email' ),
			'description' => __( 'Email address of the user.' ),
		),
		'user_registered' => array(
			'type'                 => 'object',
			'title'                => __( 'Registration Date' ),
			'description'          => __( 'Date the user registered.' ),
			'additionalProperties' => false,
			'properties'           => array(
				'site' => array(
					'type'        => array( 'string', 'null' ),
					'format'      => 'date-time',
					'description' => __( "The registration date, in ISO 8601 format using the site's timezone. Null when the stored date is not a valid date." ),
				),
				'gmt'  => array(
					'type'        => array( 'string', 'null' ),
					'format'      => 'date-time',
					'description' => __( 'The registration date, in ISO 8601 format as GMT. Null when the stored date is not a valid date.' ),
				),
			),
		),
	);

	// The fields that the ability has returned since WordPress 6.9. Fields added later are returned only on request.
	$user_info_default_fields = array( 'id', 'display_name', 'user_nicename', 'user_login', 'roles', 'locale' );

	wp_register_ability(
		'core/get-user-info',
		array(
			'label'               => __( 'Get User Information' ),
			'description'         => __( 'Returns profile details for the current authenticated user to support personalization, auditing, and access-aware behavior. By default returns only the basic fields. Use `fields` to request others, such as the first name or the email address.' ),
			'category'            => $category_user,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'fields' => array(
						'type'        => 'array',
						'items'       => array(
							'type' => 'string',
							'enum' => WP_Abilities_Utils::get_field_paths( $user_info_properties ),
						),
						'default'     => $user_info_default_fields,
						'description' => sprintf(
							/* translators: %s: The names of the default fields. */
							__( 'Optional: The fields to return. A field such as `user_registered` returns all of its sub-fields, while a path such as `user_registered.gmt` returns only that sub-field. If omitted or empty, the default fields are returned: %s.' ),
							'`' . implode( '`, `', $user_info_default_fields ) . '`'
						),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type'                 => 'object',
				'properties'           => $user_info_properties,
				'additionalProperties' => false,
			),
			'execute_callback'    => static function ( $input = array() ) use ( $user_info_default_fields ): array {
				$input            = rest_sanitize_object( $input );
				$requested_fields = rest_sanitize_array( $input['fields'] ?? array() );
				if ( empty( $requested_fields ) ) {
					$requested_fields = $user_info_default_fields;
				}
				$current_user = wp_get_current_user();

				$all = array(
					'id'              => $current_user->ID,
					'display_name'    => $current_user->display_name,
					'user_nicename'   => $current_user->user_nicename,
					'user_login'      => $current_user->user_login,
					// Ensure roles are encoded as a JSON array, regardless of their array keys.
					'roles'           => array_values( $current_user->roles ),
					'locale'          => get_user_locale( $current_user ),
					'first_name'      => $current_user->first_name,
					'last_name'       => $current_user->last_name,
					'nickname'        => $current_user->nickname,
					'description'     => $current_user->description,
					'user_url'        => $current_user->user_url,
					'user_email'      => $current_user->user_email,
					'user_registered' => array(
						'site' => WP_Abilities_Utils::format_site_date( $current_user->user_registered ),
						'gmt'  => WP_Abilities_Utils::format_gmt_date( $current_user->user_registered ),
					),
				);

				// A path such as `user_registered.gmt` returns only that sub-field.
				$all['user_registered'] = array_filter(
					$all['user_registered'],
					static function ( string $key ) use ( $requested_fields ): bool {
						return rest_is_field_included( "user_registered.{$key}", $requested_fields );
					},
					ARRAY_FILTER_USE_KEY
				);

				return array_filter(
					$all,
					static function ( string $field ) use ( $requested_fields ): bool {
						return rest_is_field_included( $field, $requested_fields );
					},
					ARRAY_FILTER_USE_KEY
				);
			},
			'permission_callback' => static function (): bool {
				return is_user_logged_in();
			},
			'meta'                => array(
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'      => true,
			),
		)
	);

	// Keeps the response small. The counts still cover every cached result.
	$site_health_max_issues = 10;

	/*
	 * Builds the Site Health summary from the cached test results only. The cache holds
	 * the identifier, status, and check time of each test, but no translated text, so
	 * the labels come from the registered tests in the current locale. Only the requested
	 * sub-fields are returned, and the registered tests are read only for `issues`.
	 */
	$get_site_health_summary = static function ( array $requested_fields ) use ( $site_health_max_issues ): array {
		if ( ! class_exists( 'WP_Site_Health' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		}

		/*
		 * A cache saved before 7.3.0 only holds counts. Then the counts and the status are
		 * known, but no issue can be listed until the tests run again.
		 */
		$counts = WP_Site_Health::get_site_status_counts();
		$detail = WP_Site_Health::get_site_status_detail();

		$status = 'unknown';
		foreach ( array( 'critical', 'recommended', 'good' ) as $candidate ) {
			if ( $counts[ $candidate ] > 0 ) {
				$status = $candidate;
				break;
			}
		}

		$issues   = array_filter(
			$detail['results'],
			static function ( array $result ): bool {
				return 'good' !== $result['status'];
			}
		);
		$position = array_flip( array_keys( $issues ) );

		// Critical issues first, then the most recently checked. The cached order breaks ties.
		uksort(
			$issues,
			static function ( $a, $b ) use ( $issues, $position ): int {
				$by_severity = ( 'critical' === $issues[ $b ]['status'] ) <=> ( 'critical' === $issues[ $a ]['status'] );
				if ( 0 !== $by_severity ) {
					return $by_severity;
				}

				$newest_first = $issues[ $b ]['timestamp'] <=> $issues[ $a ]['timestamp'];
				if ( 0 !== $newest_first ) {
					return $newest_first;
				}

				return $position[ $a ] <=> $position[ $b ];
			}
		);

		$truncated = count( $issues ) > $site_health_max_issues;
		$issues    = array_slice( $issues, 0, $site_health_max_issues, true );
		if ( ! rest_is_field_included( 'site_health.issues', $requested_fields ) ) {
			$issues = array();
		}

		$format_check_time = static function ( int $timestamp ): array {
			$date = $timestamp > 0 ? date_create_immutable( '@' . $timestamp ) : false;

			return array(
				'site' => WP_Abilities_Utils::format_site_date( $date ),
				'gmt'  => WP_Abilities_Utils::format_gmt_date( $date ),
			);
		};

		/*
		 * Listing the registered tests does not run them. The cached identifier is the `test`
		 * value of a result. It matches the key of the registered test, or for some direct
		 * tests, such as `is_in_debug_mode`, the name of the test method.
		 */
		$labels = array();
		if ( $issues ) {
			$tests = WP_Site_Health::get_tests();
			foreach ( array( 'direct', 'async' ) as $type ) {
				foreach ( $tests[ $type ] as $identifier => $test ) {
					if ( ! is_array( $test ) || ! isset( $test['label'] ) || ! is_string( $test['label'] ) ) {
						continue;
					}

					$labels[ $identifier ] = $test['label'];
					if ( 'direct' === $type && isset( $test['test'] ) && is_string( $test['test'] ) && ! isset( $labels[ $test['test'] ] ) ) {
						$labels[ $test['test'] ] = $test['label'];
					}
				}
			}
		}

		$issue_list = array();
		foreach ( $issues as $test => $result ) {
			$test         = (string) $test;
			$issue_list[] = array(
				'test'         => $test,
				'label'        => $labels[ $test ] ?? $test,
				'severity'     => $result['status'],
				'last_checked' => $format_check_time( $result['timestamp'] ),
			);
		}

		$summary = array(
			'status'       => $status,
			'counts'       => $counts,
			'issues'       => $issue_list,
			'truncated'    => $truncated,
			'last_checked' => $format_check_time( $detail['timestamp'] ),
		);

		// A path such as `site_health.status` returns only that sub-field.
		return array_filter(
			$summary,
			static function ( string $key ) use ( $requested_fields ): bool {
				return rest_is_field_included( "site_health.{$key}", $requested_fields );
			},
			ARRAY_FILTER_USE_KEY
		);
	};

	// The schema of a check time, in the site's timezone and in GMT like other dates in ability output.
	$get_check_time_schema = static function ( string $description ): array {
		return array(
			'type'                 => 'object',
			'title'                => __( 'Last Checked' ),
			'description'          => $description,
			'properties'           => array(
				'site' => array(
					'type'        => array( 'string', 'null' ),
					'format'      => 'date-time',
					'description' => __( 'The time in ISO 8601 format using the site\'s timezone. Null when no time is cached.' ),
				),
				'gmt'  => array(
					'type'        => array( 'string', 'null' ),
					'format'      => 'date-time',
					'description' => __( 'The time in ISO 8601 format as GMT. Null when no time is cached.' ),
				),
			),
			'required'             => array( 'site', 'gmt' ),
			'additionalProperties' => false,
		);
	};

	$environment_info_properties = array(
		'environment'    => array(
			'type'        => 'string',
			'title'       => __( 'Environment Type' ),
			'description' => __( 'The site\'s runtime environment classification.' ),
			'enum'        => array( 'production', 'staging', 'development', 'local' ),
		),
		'php_version'    => array(
			'type'        => 'string',
			'title'       => __( 'PHP Version' ),
			'description' => __( 'The PHP runtime version executing WordPress.' ),
		),
		'db_server_info' => array(
			'type'        => 'string',
			'title'       => __( 'Database Server Info' ),
			'description' => __( 'The database server vendor and version string reported by the driver.' ),
		),
		'wp_version'     => array(
			'type'        => 'string',
			'title'       => __( 'WordPress Version' ),
			'description' => __( 'The WordPress core version running on this site.' ),
		),
		'site_health'    => array(
			'type'                 => 'object',
			'title'                => __( 'Site Health' ),
			'description'          => __( 'A summary of the cached Site Health test results. The tests are never run to build it. They run when someone opens the Site Health screen, and once a week as a scheduled event. The summary can change between calls when the cache is updated. Use the last checked times to judge how current it is.' ),
			'properties'           => array(
				'status'       => array(
					'type'        => 'string',
					'title'       => __( 'Overall Status' ),
					'description' => __( 'The most severe status of the cached results. It is "unknown" when no results are cached, which is different from all tests passing.' ),
					'enum'        => array( 'unknown', 'good', 'recommended', 'critical' ),
				),
				'counts'       => array(
					'type'                 => 'object',
					'title'                => __( 'Counts' ),
					'description'          => __( 'The number of cached test results with each status. They count all results, including those left out of the issues list.' ),
					'properties'           => array(
						'good'        => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'title'       => __( 'Passed Tests' ),
							'description' => __( 'The number of tests that passed.' ),
						),
						'recommended' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'title'       => __( 'Recommended Improvements' ),
							'description' => __( 'The number of tests that found a recommended improvement.' ),
						),
						'critical'    => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'title'       => __( 'Critical Issues' ),
							'description' => __( 'The number of tests that found a critical issue.' ),
						),
					),
					'required'             => array( 'good', 'recommended', 'critical' ),
					'additionalProperties' => false,
				),
				'issues'       => array(
					'type'        => 'array',
					'title'       => __( 'Issues' ),
					'description' => sprintf(
						/* translators: %d: The maximum number of listed issues. */
						__( 'The tests with a critical or recommended status, critical ones first, then the most recently checked. At most %d are listed. The Site Health screen shows the details and the steps to fix each issue.' ),
						$site_health_max_issues
					),
					'maxItems'    => $site_health_max_issues,
					'items'       => array(
						'type'                 => 'object',
						'properties'           => array(
							'test'         => array(
								'type'        => 'string',
								'title'       => __( 'Test' ),
								'description' => __( 'The identifier of the test.' ),
							),
							'label'        => array(
								'type'        => 'string',
								'title'       => __( 'Label' ),
								'description' => __( 'The name of the test in the current locale. It names what was checked, not the result. It is the test identifier when the test is no longer registered.' ),
							),
							'severity'     => array(
								'type'        => 'string',
								'title'       => __( 'Severity' ),
								'description' => __( 'The status of the test result.' ),
								'enum'        => array( 'recommended', 'critical' ),
							),
							'last_checked' => $get_check_time_schema( __( 'When the test last ran.' ) ),
						),
						'required'             => array( 'test', 'label', 'severity', 'last_checked' ),
						'additionalProperties' => false,
					),
				),
				'truncated'    => array(
					'type'        => 'boolean',
					'title'       => __( 'Truncated' ),
					'description' => __( 'Whether more issues are cached than the issues list shows.' ),
				),
				'last_checked' => $get_check_time_schema( __( 'When test results were last saved to the cache. Both times are null when no test results are cached.' ) ),
			),
			'additionalProperties' => false,
		),
	);
	$environment_info_fields     = array_keys( $environment_info_properties );

	wp_register_ability(
		'core/get-environment-info',
		array(
			'label'                 => __( 'Get Environment Info' ),
			'description'           => __( 'Returns core details about the site\'s runtime context for diagnostics and compatibility (environment, PHP runtime, database server info, WordPress version, cached Site Health summary). By default returns all fields, or optionally a filtered subset.' ),
			'category'              => $category_site,
			'input_schema'          => array(
				'type'                 => 'object',
				'properties'           => array(
					'fields' => array(
						'type'        => 'array',
						'items'       => array(
							'type' => 'string',
							'enum' => WP_Abilities_Utils::get_field_paths( $environment_info_properties ),
						),
						'default'     => $environment_info_fields,
						'description' => __( 'Optional: The fields to return. A field such as `site_health` returns all of its sub-fields, while a path such as `site_health.status` returns only that sub-field. If omitted or empty, all fields are returned.' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'         => array(
				'type'                 => 'object',
				'properties'           => $environment_info_properties,
				'additionalProperties' => false,
			),
			'execute_callback'      => static function ( $input = array() ) use ( $environment_info_fields, $get_site_health_summary ): array {
				global $wpdb;

				$input = rest_sanitize_object( $input );
				/** @var array{ fields?: string[]|string } $input */
				$requested_fields = rest_sanitize_array( $input['fields'] ?? array() );
				if ( empty( $requested_fields ) ) {
					$requested_fields = $environment_info_fields;
				}

				$db_server_info = '';
				if ( method_exists( $wpdb, 'db_server_info' ) ) {
					$db_server_info = $wpdb->db_server_info() ?? '';
				}

				$all = array(
					'environment'    => wp_get_environment_type(),
					'php_version'    => phpversion(),
					'db_server_info' => $db_server_info,
					'wp_version'     => get_bloginfo( 'version' ),
				);

				// Only build the Site Health summary when it is requested, since it reads the cache and the registered tests.
				if ( rest_is_field_included( 'site_health', $requested_fields ) ) {
					$all['site_health'] = $get_site_health_summary( $requested_fields );
				}

				return array_filter(
					$all,
					static function ( string $field ) use ( $requested_fields ): bool {
						return rest_is_field_included( $field, $requested_fields );
					},
					ARRAY_FILTER_USE_KEY
				);
			},
			'required_capabilities' => array( 'view_site_health_checks' ),
			'meta'                  => array(
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'      => true,
			),
		)
	);

	// Register the settings abilities (`core/settings-get` and `core/settings-update`).
	( new WP_Abilities_Settings() )->register();

	// Register the user abilities: `core/users-query`, `core/user-create`, `core/user-update`, and `core/user-delete`.
	( new WP_Abilities_Users() )->register();

	// Register the content abilities (query, create, update, and delete).
	( new WP_Abilities_Content() )->register();

	// Register the term abilities (query, create, update, and delete).
	( new WP_Abilities_Terms() )->register();

	// Register the media abilities.
	( new WP_Abilities_Media() )->register();
}
