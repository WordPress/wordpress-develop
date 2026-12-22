<?php
/**
 * Abilities API: WP_Abilities_Environment class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the `core/get-environment-info` ability.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Environment {

	/**
	 * The ability category used for the environment ability.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private const CATEGORY = 'site';

	/**
	 * The original runtime fields and a compact summary of cached Site Health results.
	 *
	 * @since 7.3.0
	 * @var list<string>
	 */
	private const DEFAULT_FIELDS = array(
		'environment',
		'php_version',
		'db_server_info',
		'wp_version',
		'site_health.highest_severity',
		'site_health.counts',
		'site_health.last_checked',
	);

	/**
	 * Maximum number of issues returned when issue details are requested.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_ISSUES = 10;

	/**
	 * Registers the ability on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$properties = $this->get_properties();

		wp_register_ability(
			'core/get-environment-info',
			array(
				'label'                 => __( 'Get Environment Info' ),
				'description'           => __( 'Returns the environment, PHP version, database server information, WordPress version, and a cached Site Health summary. Request `site_health` in `fields` to include individual issues.' ),
				'category'              => self::CATEGORY,
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(
						/*
						 * WP_Abilities_Utils::get_fields_input_schema() is not used here. It adds `uniqueItems`,
						 * which would reject duplicate field names that this ability accepted in 7.2.
						 */
						'fields' => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => WP_Abilities_Utils::get_field_paths( $properties ),
							),
							'default'     => self::DEFAULT_FIELDS,
							'description' => sprintf(
								/* translators: %s: Comma-separated list of default field paths. */
								__( 'Request `site_health` for all Site Health fields or a path such as `site_health.highest_severity` for one field. Omitting `fields` or passing an empty list returns %s.' ),
								'`' . implode( '`, `', self::DEFAULT_FIELDS ) . '`'
							),
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'properties'           => $properties,
					'additionalProperties' => false,
				),
				'execute_callback'      => function ( $input = array() ): array {
					$input  = rest_sanitize_object( $input );
					$fields = array_filter( rest_sanitize_array( $input['fields'] ?? array() ), 'is_string' );

					return $this->get_environment_info( $fields ? $fields : self::DEFAULT_FIELDS );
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
	}

	/**
	 * Returns the requested environment fields.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string[] $fields Requested field paths.
	 * @return array<string, mixed> Environment information.
	 */
	private function get_environment_info( array $fields ): array {
		global $wpdb;

		$info = array();
		if ( rest_is_field_included( 'environment', $fields ) ) {
			$info['environment'] = wp_get_environment_type();
		}
		if ( rest_is_field_included( 'php_version', $fields ) ) {
			$info['php_version'] = phpversion();
		}
		if ( rest_is_field_included( 'db_server_info', $fields ) ) {
			$info['db_server_info'] = method_exists( $wpdb, 'db_server_info' ) ? ( $wpdb->db_server_info() ?? '' ) : '';
		}
		if ( rest_is_field_included( 'wp_version', $fields ) ) {
			$info['wp_version'] = get_bloginfo( 'version' );
		}
		if ( rest_is_field_included( 'site_health', $fields ) ) {
			$info['site_health'] = $this->get_site_health_summary( $fields );
		}

		return $info;
	}

	/**
	 * Returns the requested parts of the cached Site Health summary.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $fields Requested field paths.
	 * @return array<string, mixed> Site Health summary.
	 */
	private function get_site_health_summary( array $fields ): array {
		if ( ! class_exists( 'WP_Site_Health' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		}

		$include_issues = rest_is_field_included( 'site_health.issues', $fields );
		$cached         = WP_Site_Health::get_site_status_summary( null, $include_issues ? self::MAX_ISSUES : 0 );
		$counts         = $cached['counts'];
		$summary        = array();

		if ( rest_is_field_included( 'site_health.highest_severity', $fields ) ) {
			$summary['highest_severity'] = 'unknown';
			foreach ( array( 'critical', 'recommended', 'good' ) as $severity ) {
				if ( $counts[ $severity ] > 0 ) {
					$summary['highest_severity'] = $severity;
					break;
				}
			}
		}

		if ( rest_is_field_included( 'site_health.counts', $fields ) ) {
			$summary['counts'] = $counts;
		}

		if ( $include_issues ) {
			$summary['issues'] = array();
			$labels            = $cached['issues'] ? $this->get_test_labels() : array();
			foreach ( $cached['issues'] as $test => $result ) {
				$summary['issues'][] = array(
					'test'         => (string) $test,
					'label'        => $labels[ $test ] ?? (string) $test,
					'severity'     => $result['status'],
					'last_checked' => $this->format_check_time( $result['timestamp'] ),
				);
			}
		}

		if ( rest_is_field_included( 'site_health.truncated', $fields ) ) {
			// A counts-only cache has no issue details to truncate.
			$summary['truncated'] = $cached['timestamp'] > 0 && $counts['critical'] + $counts['recommended'] > self::MAX_ISSUES;
		}

		if ( rest_is_field_included( 'site_health.last_checked', $fields ) ) {
			$summary['last_checked'] = $this->format_check_time( $cached['timestamp'] );
		}

		return $summary;
	}

	/**
	 * Looks up localized labels without running the registered tests.
	 *
	 * Some direct tests use their method name as the result identifier. For example,
	 * the test registered as `debug_enabled` reports `is_in_debug_mode`.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, string> Labels keyed by test identifier.
	 */
	private function get_test_labels(): array {
		$tests  = WP_Site_Health::get_tests();
		$labels = array();
		foreach ( array( 'direct', 'async' ) as $type ) {
			foreach ( $tests[ $type ] as $identifier => $test ) {
				if ( ! is_array( $test ) || ! isset( $test['label'] ) || ! is_string( $test['label'] ) ) {
					continue;
				}

				$labels[ $identifier ] = $test['label'];
				if ( 'direct' === $type && isset( $test['test'] ) && is_string( $test['test'] ) ) {
					$labels[ $test['test'] ] ??= $test['label'];
				}
			}
		}

		return $labels;
	}

	/**
	 * Formats a check time in the site's timezone and in GMT.
	 *
	 * @since 7.3.0
	 *
	 * @param int $timestamp Unix timestamp, or zero when no time is available.
	 * @return array{site: string|null, gmt: string|null} The two dates.
	 */
	private function format_check_time( int $timestamp ): array {
		$date = $timestamp > 0 ? date_create_immutable( '@' . $timestamp ) : false;

		return array(
			'site' => WP_Abilities_Utils::format_site_date( $date ),
			'gmt'  => WP_Abilities_Utils::format_gmt_date( $date ),
		);
	}

	/**
	 * Returns the field definitions shared by the input and output schemas.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, array<string, mixed>> The field definitions.
	 */
	private function get_properties(): array {
		return array(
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
				'description'          => __( 'A summary of cached Site Health results. Reading it never runs tests. Results may change between calls as the cache is updated or tests expire.' ),
				'properties'           => array(
					'highest_severity' => array(
						'type'        => 'string',
						'title'       => __( 'Highest Severity' ),
						'description' => __( 'The most severe cached test result. Returns "critical" if any issue is critical, "recommended" if the only issues are recommended improvements, "good" if all tests passed, or "unknown" if no results are cached. The Dashboard can still rate the site as good when there are recommended improvements.' ),
						'enum'        => array( 'unknown', 'good', 'recommended', 'critical' ),
					),
					'counts'           => array(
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
					'issues'           => array(
						'type'        => 'array',
						'title'       => __( 'Issues' ),
						'description' => sprintf(
							/* translators: %d: The maximum number of listed issues. */
							__( 'Up to %d cached issues, critical first, then most recently checked within each severity. Older caches with only counts have no issue details. Visit the Site Health screen for details and suggested fixes.' ),
							self::MAX_ISSUES
						),
						'maxItems'    => self::MAX_ISSUES,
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
								'last_checked' => $this->get_check_time_schema( __( 'When the test last ran.' ) ),
							),
							'required'             => array( 'test', 'label', 'severity', 'last_checked' ),
							'additionalProperties' => false,
						),
					),
					'truncated'        => array(
						'type'        => 'boolean',
						'title'       => __( 'Truncated' ),
						'description' => __( 'Whether more issues have cached details than fit in the issues list.' ),
					),
					'last_checked'     => $this->get_check_time_schema( __( 'When the cache of individual test results was last updated. Individual tests may have run earlier. Both times are null when only counts or no results have been saved.' ) ),
				),
				'additionalProperties' => false,
			),
		);
	}

	/**
	 * Returns the schema for a cached check time.
	 *
	 * @since 7.3.0
	 *
	 * @param string $description What the timestamp represents.
	 * @return array<string, mixed> The check time schema.
	 */
	private function get_check_time_schema( string $description ): array {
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
	}
}
