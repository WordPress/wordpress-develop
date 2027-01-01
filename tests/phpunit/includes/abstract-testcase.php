<?php

require_once __DIR__ . '/build-style-attribute-declarations.php';
require_once __DIR__ . '/build-visual-html-tree.php';
require_once __DIR__ . '/factory.php';
require_once __DIR__ . '/trac.php';

/**
 * Defines a basic fixture to run multiple tests.
 *
 * Resets the state of the WordPress installation before and after every test.
 *
 * Includes utility functions and assertions useful for testing WordPress.
 *
 * All WordPress unit tests should inherit from this class.
 */
abstract class WP_UnitTestCase_Base extends PHPUnit_Adapter_TestCase {
	protected static $forced_tickets   = array();
	protected $expected_deprecated     = array();
	protected $caught_deprecated       = array();
	protected $expected_doing_it_wrong = array();

	/** @var non-empty-string[] */
	protected $caught_doing_it_wrong = array();

	/**
	 * URLs of blocked external HTTP requests made during the current test.
	 *
	 * @var list<non-falsy-string>
	 */
	protected array $blocked_http_requests = array();

	protected static $hooks_saved = array();
	protected static $ignore_files;

	/**
	 * Metadata state before each class's fixtures are created, keyed by class.
	 *
	 * @var array[]
	 */
	private static $meta_before_class = array();

	/**
	 * Metadata state before the current test, or null when setup was bypassed.
	 *
	 * @var array|null
	 */
	private $original_meta_state;

	/**
	 * The options table rows before the first test class ran, keyed by option name.
	 *
	 * @var object[]|null
	 */
	private static $original_options = null;

	/**
	 * The network's super admins before the first test class ran, or null if not multisite or unset.
	 *
	 * @var string[]|null
	 */
	private static $original_site_admins = null;

	/**
	 * The value of $GLOBALS['locale'] before each test, or null if it was unset.
	 *
	 * @var string|null
	 */
	protected $original_locale;

	/**
	 * The translation controller's locale before each test, or null if
	 * set_up() did not capture it.
	 *
	 * @var string|null
	 */
	protected $original_translation_locale;

	/**
	 * Fixture factory.
	 *
	 * @deprecated 6.1.0 Use the WP_UnitTestCase_Base::factory() method instead.
	 *
	 * @var WP_UnitTest_Factory
	 */
	protected $factory;

	/**
	 * Fetches the factory object for generating WordPress fixtures.
	 *
	 * @return WP_UnitTest_Factory The fixture factory.
	 */
	protected static function factory() {
		static $factory = null;
		if ( ! $factory ) {
			$factory = new WP_UnitTest_Factory();
		}
		return $factory;
	}

	/**
	 * Retrieves the name of the class the static method is called in.
	 *
	 * @deprecated 5.3.0 Use the PHP native get_called_class() function instead.
	 *
	 * @return string The class name.
	 */
	public static function get_called_class() {
		return get_called_class();
	}

	/**
	 * Runs the routine before setting up all tests.
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public static function set_up_before_class() {
		global $wpdb;

		parent::set_up_before_class();

		$wpdb->suppress_errors = false;
		$wpdb->show_errors     = true;
		$wpdb->db_connect();
		ini_set( 'display_errors', 1 );

		/*
		 * Options and super admins to restore after each class, see restore_options().
		 * An installed site always has options: no rows means the query failed, and
		 * restoring to an empty snapshot would delete them all.
		 */
		if ( null === self::$original_options ) {
			$rows = self::get_option_rows();

			if ( $rows ) {
				self::$original_options     = $rows;
				self::$original_site_admins = is_multisite() ? get_site_option( 'site_admins', null ) : null;
			}
		}

		/*
		 * Start from the data a fresh install has. A process-isolated test runs this
		 * again in its own process, on top of the class fixtures the parent process
		 * already committed, and would collide with them, e.g. a second `User 1`.
		 */
		_delete_all_data();
		self::flush_cache();

		$class                             = get_called_class();
		self::$meta_before_class[ $class ] = self::backup_meta_state();

		if ( method_exists( $class, 'wpSetUpBeforeClass' ) ) {
			call_user_func( array( $class, 'wpSetUpBeforeClass' ), static::factory() );
		}

		self::commit_transaction();
	}

	/**
	 * Runs the routine after all tests have been run.
	 */
	public static function tear_down_after_class() {
		$class = get_called_class();

		if ( method_exists( $class, 'wpTearDownAfterClass' ) ) {
			call_user_func( array( $class, 'wpTearDownAfterClass' ) );
		}

		if ( isset( self::$meta_before_class[ $class ] ) ) {
			self::restore_meta_state( self::$meta_before_class[ $class ] );
			unset( self::$meta_before_class[ $class ] );
		}

		/*
		 * The cache still holds values the tests' rollbacks undid, and the cleanup reads
		 * options, e.g. update_site_option() would not restore `site_admins` if a rolled
		 * back test left the original value in the cache.
		 */
		self::flush_cache();

		_delete_all_data();
		self::restore_options();
		self::flush_cache();

		self::commit_transaction();

		parent::tear_down_after_class();
	}

	/**
	 * Fetches the options table rows, keyed by option name.
	 *
	 * @return object[] The rows.
	 */
	private static function get_option_rows() {
		global $wpdb;

		return $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options}", OBJECT_K );
	}

	/**
	 * Restores the options table rows, and the network's super admins, to the ones
	 * before the first test class ran.
	 *
	 * A test class commits the options it changes while setting up or tearing down,
	 * e.g. a deleted `blogdescription` or super admins replaced with a fixture user,
	 * and they would leak into the next classes.
	 */
	private static function restore_options() {
		global $wpdb;

		// No snapshot if no class ran the parent set_up_before_class(), e.g. Text_Diff_Check_Test.
		if ( null === self::$original_options ) {
			return;
		}

		$current = self::get_option_rows();

		foreach ( array_keys( array_diff_key( $current, self::$original_options ) ) as $name ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
		}

		foreach ( self::$original_options as $name => $row ) {
			if ( isset( $current[ $name ] ) && (array) $current[ $name ] === (array) $row ) {
				continue;
			}

			$wpdb->replace( $wpdb->options, (array) $row );
		}

		if ( null !== self::$original_site_admins ) {
			update_site_option( 'site_admins', self::$original_site_admins );
		}
	}

	/**
	 * Runs the routine before each test is executed.
	 *
	 * @global WP_Rewrite $wp_rewrite WordPress rewrite rules object.
	 */
	public function set_up() {
		global $wp_rewrite;

		set_time_limit( 0 );

		$this->factory = static::factory();

		if ( null === self::$ignore_files ) {
			self::$ignore_files = $this->scan_user_uploads();
		}

		if ( ! self::$hooks_saved ) {
			$this->_backup_hooks();
		}

		$this->original_meta_state = self::backup_meta_state();

		$this->clean_up_global_scope();

		$this->original_locale             = $GLOBALS['locale'] ?? null;
		$this->original_translation_locale = WP_Translation_Controller::get_instance()->get_locale();

		/*
		 * When running core tests, ensure that post types, taxonomies,
		 * and comment types are reset for each test. We skip this step
		 * for non-core tests, given the large number of plugins that
		 * register post types, taxonomies, and comment types at 'init'.
		 */
		if ( defined( 'WP_RUN_CORE_TESTS' ) && WP_RUN_CORE_TESTS ) {
			$this->reset_post_types();
			$this->reset_taxonomies();
			$this->reset_post_statuses();
			$this->reset_comment_types();
			$this->reset__SERVER();

			if ( WP_TESTS_DEFAULT_PERMALINK_STRUCTURE !== $wp_rewrite->permalink_structure ) {
				$this->set_permalink_structure( WP_TESTS_DEFAULT_PERMALINK_STRUCTURE );
			} else {
				// Discard endpoints and extra rules added by previous tests.
				$wp_rewrite->init();
			}
		}

		$this->start_transaction();
		$this->expectDeprecated();
		add_filter( 'wp_die_handler', array( $this, 'get_wp_die_handler' ) );
		add_filter( 'wp_hash_password_options', array( $this, 'wp_hash_password_options' ), 1, 2 );

		if ( defined( 'WP_RUN_CORE_TESTS' ) && WP_RUN_CORE_TESTS
			&& ! in_array( 'external-http', $this->getGroups(), true )
		) {
			add_filter( 'pre_http_request', array( $this, 'block_external_http_request' ), PHP_INT_MAX, 3 );
		}
	}

	/**
	 * Returns the default-excluded groups that apply to a test and were not explicitly requested.
	 *
	 * @param string[] $groups Test groups.
	 * @return string[] Matching excluded groups.
	 */
	public static function get_default_excluded_groups_for_test( array $groups ) {
		$default_excluded_groups = WP_PHPUnit_Util_Getopt::get_skipped_groups();

		foreach ( $groups as $group ) {
			if ( WP_PHPUnit_Util_Getopt::is_group_requested( $group ) ) {
				return array();
			}
		}

		return array_values(
			array_filter(
				$groups,
				static function ( $group ) use ( $default_excluded_groups ) {
					return in_array( $group, $default_excluded_groups, true );
				}
			)
		);
	}

	/**
	 * Sets the bcrypt cost option for password hashing during tests.
	 *
	 * @param array  $options   The options for password hashing.
	 * @param string $algorithm The algorithm to use for hashing.
	 */
	public function wp_hash_password_options( array $options, string $algorithm ): array {
		if ( PASSWORD_BCRYPT === $algorithm ) {
			$options['cost'] = 5;
		}

		return $options;
	}

	/**
	 * After a test method runs, resets any state in WordPress the test method might have changed.
	 *
	 * @global wpdb       $wpdb         WordPress database abstraction object.
	 * @global WP_Query   $wp_the_query Main WordPress query object.
	 * @global WP_Query   $wp_query     WordPress query object.
	 * @global WP         $wp           WordPress environment object.
	 * @global WP_Rewrite $wp_rewrite   WordPress rewrite rules object.
	 */
	public function tear_down() {
		global $wpdb, $wp_the_query, $wp_query, $wp, $wp_rewrite;

		/*
		 * Reset permalinks before the transaction rolls back so the in-memory rewrite state
		 * remains synchronized with the restored database option for subsequent class fixtures.
		 */
		if ( defined( 'WP_RUN_CORE_TESTS' ) && WP_RUN_CORE_TESTS && WP_TESTS_DEFAULT_PERMALINK_STRUCTURE !== $wp_rewrite->permalink_structure ) {
			$this->set_permalink_structure( WP_TESTS_DEFAULT_PERMALINK_STRUCTURE );
		}

		$wpdb->query( 'ROLLBACK' );

		/*
		 * A persistent object cache still holds the values the rollback just undid.
		 * Flush it now: a process-isolated test bootstraps WordPress against it
		 * before its own set_up() runs, and would act on the stale values,
		 * e.g. a rolled back `theme_switched` option rebuilding the sidebars.
		 */
		if ( wp_using_ext_object_cache() ) {
			self::flush_cache();
		}

		if ( is_multisite() ) {
			while ( ms_is_switched() ) {
				restore_current_blog();
			}
		}

		// Reset query, main query, and WP globals similar to wp-settings.php.
		$wp_the_query = new WP_Query();
		$wp_query     = $wp_the_query;
		$wp           = new WP();

		// Reset globals related to the post loop and `setup_postdata()`.
		$post_globals = array( 'post', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );
		foreach ( $post_globals as $global ) {
			$GLOBALS[ $global ] = null;
		}

		/*
		 * Reset globals related to current screen to provide a consistent global starting state
		 * for tests that interact with admin screens. Replaces the need for individual tests
		 * to invoke `set_current_screen( 'front' )` (or an alternative implementation) as a reset.
		 *
		 * The globals are from `WP_Screen::set_current_screen()`.
		 *
		 * Why not invoke `set_current_screen( 'front' )`?
		 * Performance (faster test runs with less memory usage). How so? For each test,
		 * it saves creating an instance of WP_Screen, making two method calls,
		 * and firing of the `current_screen` action.
		 */
		$current_screen_globals = array( 'current_screen', 'taxnow', 'typenow' );
		foreach ( $current_screen_globals as $global ) {
			$GLOBALS[ $global ] = null;
		}

		// Reset the Customizer global so that `is_customize_preview()` is false when the next test runs.
		$GLOBALS['wp_customize'] = null;

		// Reset comment globals.
		$comment_globals = array( 'comment_alt', 'comment_depth', 'comment_thread_alt', 'in_comment_loop' );
		foreach ( $comment_globals as $global ) {
			$GLOBALS[ $global ] = null;
		}

		/*
		 * Reset $wp_sitemap global so that sitemap-related dynamic $wp->public_query_vars
		 * are added when the next test runs.
		 */
		$GLOBALS['wp_sitemaps'] = null;

		// Reset template globals.
		$GLOBALS['wp_stylesheet_path'] = null;
		$GLOBALS['wp_template_path']   = null;

		$this->unregister_all_meta_keys();
		remove_theme_support( 'html5' );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		remove_filter( 'wp_die_handler', array( $this, 'get_wp_die_handler' ) );
		$this->_restore_hooks();
		if ( null !== $this->original_meta_state ) {
			self::restore_meta_state( $this->original_meta_state );

			/*
			 * Release the snapshot. It can hold closures, and PHPUnit serializes the
			 * test case when it reports a failure from a process-isolated test.
			 */
			$this->original_meta_state = null;
		}
		wp_set_current_user( 0 );

		// Restore the locale captured in set_up(); skip it for tests that bypass parent::set_up().
		if ( null !== $this->original_translation_locale ) {
			if ( null === $this->original_locale ) {
				unset( $GLOBALS['locale'] );
			} else {
				$GLOBALS['locale'] = $this->original_locale;
			}
			WP_Translation_Controller::get_instance()->set_locale( $this->original_translation_locale );
		}

		$this->reset_lazyload_queue();

		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
	}

	/**
	 * Cleans the global scope (e.g `$_GET` and `$_POST`).
	 */
	public function clean_up_global_scope() {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		self::flush_cache();
	}

	/**
	 * Allows tests to be skipped on some automated runs.
	 *
	 * For test runs on GitHub Actions for something other than trunk,
	 * we want to skip tests that only need to run for trunk.
	 */
	public function skipOnAutomatedBranches() {
		// https://docs.github.com/en/actions/learn-github-actions/environment-variables#default-environment-variables
		$github_event_name = getenv( 'GITHUB_EVENT_NAME' );
		$github_ref        = getenv( 'GITHUB_REF' );

		if ( $github_event_name ) {
			// We're on GitHub Actions.
			$skipped = array( 'pull_request', 'pull_request_target' );

			if ( in_array( $github_event_name, $skipped, true ) || 'refs/heads/trunk' !== $github_ref ) {
				$this->markTestSkipped( 'For automated test runs, this test is only run on trunk' );
			}
		}
	}

	/**
	 * Allows tests to be skipped when Multisite is not in use.
	 *
	 * Use in conjunction with the ms-required group.
	 */
	public function skipWithoutMultisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Test only runs on Multisite' );
		}
	}

	/**
	 * Allows tests to be skipped when Multisite is in use.
	 *
	 * Use in conjunction with the ms-excluded group.
	 */
	public function skipWithMultisite() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Test does not run on Multisite' );
		}
	}

	/**
	 * Allows tests to be skipped when PHP does not know a time zone.
	 *
	 * PHP can be built on the time zone database of the operating system, which may leave out
	 * old names such as America/Buenos_Aires or US/Pacific. Ubuntu 24.04 and Debian 13 ship
	 * them in a separate tzdata-legacy package.
	 *
	 * @since 7.3.0
	 *
	 * @param string $timezone Time zone name.
	 */
	public function skipWithoutTimezone( $timezone ) {
		if ( ! in_array( $timezone, timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ), true ) ) {
			$this->markTestSkipped( "The {$timezone} time zone is not in the time zone database PHP uses." );
		}
	}

	/**
	 * Allows tests to be skipped if the HTTP request times out.
	 *
	 * @param array|WP_Error $response HTTP response.
	 */
	public function skipTestOnTimeout( $response ) {
		if ( ! is_wp_error( $response ) ) {
			return;
		}
		if ( 'connect() timed out!' === $response->get_error_message() ) {
			$this->markTestSkipped( 'HTTP timeout' );
		}

		if ( false !== strpos( $response->get_error_message(), 'timed out after' ) ) {
			$this->markTestSkipped( 'HTTP timeout' );
		}

		if ( 0 === strpos( $response->get_error_message(), 'stream_socket_client(): unable to connect to tcp://s.w.org:80' ) ) {
			$this->markTestSkipped( 'HTTP timeout' );
		}
	}

	/**
	 * Reset the lazy load meta queue.
	 */
	protected function reset_lazyload_queue() {
		$lazyloader = wp_metadata_lazyloader();
		$lazyloader->reset_queue( 'term' );
		$lazyloader->reset_queue( 'comment' );
		$lazyloader->reset_queue( 'blog' );
	}

	/**
	 * Unregisters existing post types and register defaults.
	 *
	 * Run before each test in order to clean up the global scope, in case
	 * a test forgets to unregister a post type on its own, or fails before
	 * it has a chance to do so.
	 */
	protected function reset_post_types() {
		foreach ( get_post_types( array(), 'objects' ) as $pt ) {
			if ( empty( $pt->tests_no_auto_unregister ) ) {
				_unregister_post_type( $pt->name );
			}
		}
		create_initial_post_types();
	}

	/**
	 * Unregisters existing taxonomies and register defaults.
	 *
	 * Run before each test in order to clean up the global scope, in case
	 * a test forgets to unregister a taxonomy on its own, or fails before
	 * it has a chance to do so.
	 */
	protected function reset_taxonomies() {
		foreach ( get_taxonomies() as $tax ) {
			_unregister_taxonomy( $tax );
		}
		create_initial_taxonomies();
	}

	/**
	 * Unregisters existing comment types and registers defaults.
	 *
	 * Run before each test in order to clean up the global scope, in case
	 * a test forgets to unregister a comment type on its own, or fails before
	 * it has a chance to do so.
	 *
	 * Empties the registry outright, since a custom type registered with '_builtin'
	 * cannot be unregistered.
	 */
	protected function reset_comment_types(): void {
		$GLOBALS['wp_comment_types'] = array();

		create_initial_comment_types();
	}

	/**
	 * Unregisters non-built-in post statuses.
	 */
	protected function reset_post_statuses() {
		foreach ( get_post_stati( array( '_builtin' => false ) ) as $post_status ) {
			_unregister_post_status( $post_status );
		}
	}

	/**
	 * Resets `$_SERVER` variables
	 */
	protected function reset__SERVER() {
		tests_reset__SERVER();
	}

	/**
	 * Saves the hook-related globals so they can be restored later.
	 *
	 * Stores $wp_filter, $wp_actions, $wp_filters, and $wp_current_filter
	 * on a class variable so they can be restored on tear_down() using _restore_hooks().
	 *
	 * @global array                       $wp_filter         All of the filters and actions.
	 * @global array<string, positive-int> $wp_actions        The number of times each action was triggered.
	 * @global array<string, positive-int> $wp_filters        The number of times each filter was triggered.
	 * @global array                       $wp_current_filter The list of current filters with the current one last.
	 */
	protected function _backup_hooks() {
		self::$hooks_saved['wp_filter'] = array();

		foreach ( $GLOBALS['wp_filter'] as $hook_name => $hook_object ) {
			self::$hooks_saved['wp_filter'][ $hook_name ] = clone $hook_object;
		}

		$globals = array( 'wp_actions', 'wp_filters', 'wp_current_filter' );

		foreach ( $globals as $key ) {
			self::$hooks_saved[ $key ] = $GLOBALS[ $key ];
		}
	}

	/**
	 * Restores the hook-related globals to their state at set_up()
	 * so that future tests aren't affected by hooks set during this last test.
	 *
	 * @global array                       $wp_filter         All of the filters and actions.
	 * @global array<string, positive-int> $wp_actions        The number of times each action was triggered.
	 * @global array<string, positive-int> $wp_filters        The number of times each filter was triggered.
	 * @global array                       $wp_current_filter The list of current filters with the current one last.
	 */
	protected function _restore_hooks() {
		if ( isset( self::$hooks_saved['wp_filter'] ) ) {
			$GLOBALS['wp_filter'] = array();

			foreach ( self::$hooks_saved['wp_filter'] as $hook_name => $hook_object ) {
				$GLOBALS['wp_filter'][ $hook_name ] = clone $hook_object;
			}
		}

		$globals = array( 'wp_actions', 'wp_filters', 'wp_current_filter' );

		foreach ( $globals as $key ) {
			if ( isset( self::$hooks_saved[ $key ] ) ) {
				$GLOBALS[ $key ] = self::$hooks_saved[ $key ];
			}
		}
	}

	/**
	 * Flushes the WordPress object cache.
	 *
	 * @global WP_Object_Cache $wp_object_cache WordPress Object Cache object.
	 */
	public static function flush_cache() {
		global $wp_object_cache;

		wp_cache_flush_runtime();

		if ( is_object( $wp_object_cache ) && method_exists( $wp_object_cache, '__remoteset' ) ) {
			$wp_object_cache->__remoteset();
		}

		wp_cache_flush();

		wp_cache_add_global_groups(
			array(
				'blog-details',
				'blog-id-cache',
				'blog-lookup',
				'blog_meta',
				'global-posts',
				'networks',
				'network-queries',
				'sites',
				'site-details',
				'site-options',
				'site-queries',
				'site-transient',
				'theme_files',
				'rss',
				'users',
				'user-queries',
				'user_meta',
				'useremail',
				'userlogins',
				'userslugs',
			)
		);

		wp_cache_add_non_persistent_groups( array( 'counts', 'plugins', 'theme_json' ) );
	}

	/**
	 * Captures registrations and their hooks without re-registering metadata.
	 *
	 * The hooks also include legacy registrations without a registry entry and
	 * callbacks added independently of register_meta().
	 *
	 * @return array Metadata registry and cloned metadata hooks.
	 */
	private static function backup_meta_state() {
		$state = array(
			'keys'  => $GLOBALS['wp_meta_keys'] ?? array(),
			'hooks' => array(),
		);

		foreach ( $GLOBALS['wp_filter'] as $name => $hook ) {
			if ( self::is_meta_hook( $name ) ) {
				$state['hooks'][ $name ] = clone $hook;
			}
		}

		return $state;
	}

	/**
	 * Restores metadata hooks after the ordinary hook baseline has been restored.
	 *
	 * @param array $state Metadata state captured before the test or class.
	 */
	private static function restore_meta_state( $state ) {
		$GLOBALS['wp_meta_keys'] = $state['keys'];

		foreach ( array_keys( $GLOBALS['wp_filter'] ) as $name ) {
			if ( self::is_meta_hook( $name ) ) {
				unset( $GLOBALS['wp_filter'][ $name ] );
			}
		}
		foreach ( $state['hooks'] as $name => $hook ) {
			$GLOBALS['wp_filter'][ $name ] = clone $hook;
		}
	}

	/**
	 * Identifies the dynamic hooks used by metadata registrations and defaults.
	 *
	 * @param string $name Hook name.
	 * @return bool Whether the hook belongs to the metadata state.
	 */
	private static function is_meta_hook( $name ) {
		return (bool) preg_match( '/^(?:sanitize|auth)_.+_meta_|^default_.+_metadata$/', $name );
	}

	/**
	 * Cleans up any registered meta keys.
	 *
	 * @since 5.1.0
	 *
	 * @global array $wp_meta_keys Global registry for meta keys.
	 */
	public function unregister_all_meta_keys() {
		global $wp_meta_keys;

		if ( ! is_array( $wp_meta_keys ) ) {
			return;
		}

		foreach ( $wp_meta_keys as $object_type => $type_keys ) {
			foreach ( $type_keys as $object_subtype => $subtype_keys ) {
				foreach ( $subtype_keys as $key => $value ) {
					unregister_meta_key( $object_type, $key, $object_subtype );
				}
			}
		}
	}

	/**
	 * Starts a database transaction.
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public function start_transaction() {
		global $wpdb;

		$wpdb->query( 'SET autocommit = 0;' );
		$wpdb->query( 'START TRANSACTION;' );

		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	/**
	 * Commits the queries in a transaction.
	 *
	 * @since 4.1.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public static function commit_transaction() {
		global $wpdb;

		$wpdb->query( 'COMMIT;' );
	}

	/**
	 * Replaces the `CREATE TABLE` statement with a `CREATE TEMPORARY TABLE` statement.
	 *
	 * @param string $query The query to replace the statement for.
	 * @return string The altered query.
	 */
	public function _create_temporary_tables( $query ) {
		if ( 0 === strpos( trim( $query ), 'CREATE TABLE' ) ) {
			return substr_replace( trim( $query ), 'CREATE TEMPORARY TABLE', 0, 12 );
		}
		return $query;
	}

	/**
	 * Replaces the `DROP TABLE` statement with a `DROP TEMPORARY TABLE` statement.
	 *
	 * @param string $query The query to replace the statement for.
	 * @return string The altered query.
	 */
	public function _drop_temporary_tables( $query ) {
		if ( 0 === strpos( trim( $query ), 'DROP TABLE' ) ) {
			return substr_replace( trim( $query ), 'DROP TEMPORARY TABLE', 0, 10 );
		}
		return $query;
	}

	/**
	 * Retrieves the `wp_die()` handler.
	 *
	 * @param callable $handler The current die handler.
	 * @return callable The test die handler.
	 */
	public function get_wp_die_handler( $handler ) {
		return array( $this, 'wp_die_handler' );
	}

	/**
	 * Throws an exception when called.
	 *
	 * @since UT (3.7.0)
	 * @since 5.9.0 Added the `$title` and `$args` parameters.
	 *
	 * @throws WPDieException Exception containing the message and the response code.
	 *
	 * @param string|WP_Error $message The `wp_die()` message or WP_Error object.
	 * @param string          $title   The `wp_die()` title.
	 * @param string|array    $args    The `wp_die()` arguments.
	 */
	public function wp_die_handler( $message, $title, $args ) {
		if ( is_wp_error( $message ) ) {
			$message = $message->get_error_message();
		}

		if ( ! is_scalar( $message ) ) {
			$message = '0';
		}

		$code = 0;
		if ( isset( $args['response'] ) ) {
			$code = $args['response'];
		}

		throw new WPDieException( $message, $code );
	}

	/**
	 * Sets up the expectations for testing a deprecated call.
	 *
	 * @since 3.7.0
	 */
	public function expectDeprecated() {
		$method_name = method_exists( $this, 'name' ) ? $this->name() : $this->getName( false );
		$class       = new ReflectionClass( $this );
		$reflectors  = array(
			'class'  => array_merge( array_values( $class->getTraits() ), array( $class ) ),
			'method' => array( $class->getMethod( $method_name ) ),
		);
		$annotations = array(
			'class'  => array(),
			'method' => array(),
		);

		foreach ( $reflectors as $depth => $depth_reflectors ) {
			foreach ( $depth_reflectors as $reflector ) {
				$docblock        = substr( (string) $reflector->getDocComment(), 3, -2 );
				$doc_annotations = array();

				// Parse all tags before filtering so annotation values remain intact.
				if ( preg_match_all( '/@([A-Za-z_-]+)(?:[ \t]+(.*?))?[ \t]*\r?$/m', $docblock, $matches, PREG_SET_ORDER ) ) {
					foreach ( $matches as $match ) {
						if ( in_array( $match[1], array( 'expectedDeprecated', 'expectedIncorrectUsage' ), true ) ) {
							$doc_annotations[ $match[1] ][] = $match[2] ?? '';
						}
					}
				}

				// Later traits and the class replace earlier values for the same annotation.
				$annotations[ $depth ] = array_merge( $annotations[ $depth ], $doc_annotations );
			}
		}

		foreach ( array( 'class', 'method' ) as $depth ) {
			if ( ! empty( $annotations[ $depth ]['expectedDeprecated'] ) ) {
				$this->expected_deprecated = array_merge(
					$this->expected_deprecated,
					$annotations[ $depth ]['expectedDeprecated']
				);
			}

			if ( ! empty( $annotations[ $depth ]['expectedIncorrectUsage'] ) ) {
				$this->expected_doing_it_wrong = array_merge(
					$this->expected_doing_it_wrong,
					$annotations[ $depth ]['expectedIncorrectUsage']
				);
			}
		}

		add_action( 'deprecated_function_run', array( $this, 'deprecated_function_run' ), 10, 3 );
		add_action( 'deprecated_argument_run', array( $this, 'deprecated_function_run' ), 10, 3 );
		add_action( 'deprecated_class_run', array( $this, 'deprecated_function_run' ), 10, 3 );
		add_action( 'deprecated_file_included', array( $this, 'deprecated_function_run' ), 10, 4 );
		add_action( 'deprecated_hook_run', array( $this, 'deprecated_function_run' ), 10, 4 );
		add_action( 'doing_it_wrong_run', array( $this, 'doing_it_wrong_run' ), 10, 3 );

		add_action( 'deprecated_function_trigger_error', '__return_false' );
		add_action( 'deprecated_argument_trigger_error', '__return_false' );
		add_action( 'deprecated_class_trigger_error', '__return_false' );
		add_action( 'deprecated_file_trigger_error', '__return_false' );
		add_action( 'deprecated_hook_trigger_error', '__return_false' );
		add_action( 'doing_it_wrong_trigger_error', '__return_false' );
	}

	/**
	 * Handles a deprecated expectation.
	 *
	 * The DocBlock should contain `@expectedDeprecated` to trigger this.
	 *
	 * @since 3.7.0
	 * @since 6.1.0 Includes the actual unexpected `_doing_it_wrong()` message
	 *              or deprecation notice in the output if one is encountered.
	 */
	public function expectedDeprecated() {
		$errors = array();

		$not_caught_deprecated = array_diff(
			$this->expected_deprecated,
			array_keys( $this->caught_deprecated )
		);

		foreach ( $not_caught_deprecated as $not_caught ) {
			$errors[] = "Failed to assert that $not_caught triggered a deprecation notice.";
		}

		$unexpected_deprecated = array_diff(
			array_keys( $this->caught_deprecated ),
			$this->expected_deprecated
		);

		foreach ( $unexpected_deprecated as $unexpected ) {
			$errors[] = "Unexpected deprecation notice for $unexpected.";
			$errors[] = $this->caught_deprecated[ $unexpected ];
		}

		$not_caught_doing_it_wrong = array_diff(
			$this->expected_doing_it_wrong,
			array_keys( $this->caught_doing_it_wrong )
		);

		foreach ( $not_caught_doing_it_wrong as $not_caught ) {
			$errors[] = "Failed to assert that $not_caught triggered an incorrect usage notice.";
		}

		$unexpected_doing_it_wrong = array_diff(
			array_keys( $this->caught_doing_it_wrong ),
			$this->expected_doing_it_wrong
		);

		foreach ( $unexpected_doing_it_wrong as $unexpected ) {
			$errors[] = "Unexpected incorrect usage notice for $unexpected.";
			$errors[] = $this->caught_doing_it_wrong[ $unexpected ];
		}

		// Perform an assertion, but only if there are expected or unexpected deprecated calls or wrongdoings.
		if ( ! empty( $this->expected_deprecated ) ||
			! empty( $this->expected_doing_it_wrong ) ||
			! empty( $this->caught_deprecated ) ||
			! empty( $this->caught_doing_it_wrong ) ) {
			$this->assertEmpty( $errors, implode( "\n", $errors ) );
		}
	}

	/**
	 * Blocks an external HTTP request that no other filter has answered.
	 *
	 * Added by set_up() for tests that are not in the `external-http` group, and
	 * runs last on the filter so any mock set up by the test itself gets the
	 * first say. Requests reaching this point are recorded and fail the test in
	 * assert_post_conditions().
	 *
	 * @since 7.2.0
	 *
	 * @param false|array|WP_Error $response A preemptive response, or false when none was given.
	 * @param array                $args     Request arguments.
	 * @param string               $url      The request URL.
	 * @return array|WP_Error The preemptive response, or an error for a blocked request.
	 */
	public function block_external_http_request( $response, array $args, string $url ) {
		if ( false !== $response ) {
			return $response;
		}

		$this->blocked_http_requests[] = $url;

		return new WP_Error(
			'test_external_http_blocked',
			'External HTTP requests are blocked in tests that are not in the `external-http` group.'
		);
	}

	/**
	 * Detects post-test failure conditions.
	 *
	 * We use this method to detect expectedDeprecated and expectedIncorrectUsage annotations.
	 *
	 * @since 4.2.0
	 */
	protected function assert_post_conditions() {
		$this->expectedDeprecated();

		if ( $this->blocked_http_requests ) {
			$this->fail(
				"This test made an external HTTP request but is not in the `external-http` group.\n"
				. "Add `@group external-http` to it, or mock the request with the `pre_http_request` filter.\n"
				. '- ' . implode( "\n- ", array_unique( $this->blocked_http_requests ) )
			);
		}
	}

	/**
	 * Declares an expected `_deprecated_function()` or `_deprecated_argument()` call from within a test.
	 *
	 * @since 4.2.0
	 *
	 * @param string $deprecated Name of the function, method, class, or argument that is deprecated.
	 *                           Must match the first parameter of the `_deprecated_function()`
	 *                           or `_deprecated_argument()` call.
	 */
	public function setExpectedDeprecated( $deprecated ) {
		$this->expected_deprecated[] = $deprecated;
	}

	/**
	 * Declares an expected `_doing_it_wrong()` call from within a test.
	 *
	 * @since 4.2.0
	 *
	 * @param string $doing_it_wrong Name of the function, method, or class that appears in
	 *                               the first argument of the source `_doing_it_wrong()` call.
	 */
	public function setExpectedIncorrectUsage( $doing_it_wrong ) {
		$this->expected_doing_it_wrong[] = $doing_it_wrong;
	}

	/**
	 * Redundant PHPUnit 6+ compatibility shim. DO NOT USE!
	 *
	 * This method is only left in place for backward compatibility reasons.
	 *
	 * @since 4.8.0
	 * @deprecated 5.9.0 Use the PHPUnit native expectException*() methods directly.
	 *
	 * @param mixed      $exception
	 * @param string     $message
	 * @param int|string $code
	 */
	public function setExpectedException( $exception, $message = '', $code = null ) {
		$this->expectException( $exception );

		if ( '' !== $message ) {
			$this->expectExceptionMessage( $message );
		}

		if ( null !== $code ) {
			$this->expectExceptionCode( $code );
		}
	}

	/**
	 * Adds a deprecated function to the list of caught deprecated calls.
	 *
	 * @since 3.7.0
	 * @since 6.1.0 Added the `$replacement`, `$version`, and `$message` parameters.
	 *
	 * @param string $function_name The deprecated function.
	 * @param string $replacement   The function that should have been called.
	 * @param string $version       The version of WordPress that deprecated the function.
	 * @param string $message       Optional. A message regarding the change.
	 */
	public function deprecated_function_run( $function_name, $replacement, $version, $message = '' ) {
		if ( ! isset( $this->caught_deprecated[ $function_name ] ) ) {
			switch ( current_action() ) {
				case 'deprecated_function_run':
					if ( $replacement ) {
						$message = sprintf(
							'Function %1$s is deprecated since version %2$s! Use %3$s instead.',
							$function_name,
							$version,
							$replacement
						);
					} else {
						$message = sprintf(
							'Function %1$s is deprecated since version %2$s with no alternative available.',
							$function_name,
							$version
						);
					}
					break;

				case 'deprecated_argument_run':
					if ( $replacement ) {
						$message = sprintf(
							'Function %1$s was called with an argument that is deprecated since version %2$s! %3$s',
							$function_name,
							$version,
							$replacement
						);
					} else {
						$message = sprintf(
							'Function %1$s was called with an argument that is deprecated since version %2$s with no alternative available.',
							$function_name,
							$version
						);
					}
					break;

				case 'deprecated_class_run':
					if ( $replacement ) {
						$message = sprintf(
							'Class %1$s is deprecated since version %2$s! Use %3$s instead.',
							$function_name,
							$version,
							$replacement
						);
					} else {
						$message = sprintf(
							'Class %1$s is deprecated since version %2$s with no alternative available.',
							$function_name,
							$version
						);
					}
					break;

				case 'deprecated_file_included':
					if ( $replacement ) {
						$message = sprintf(
							'File %1$s is deprecated since version %2$s! Use %3$s instead.',
							$function_name,
							$version,
							$replacement
						) . ' ' . $message;
					} else {
						$message = sprintf(
							'File %1$s is deprecated since version %2$s with no alternative available.',
							$function_name,
							$version
						) . ' ' . $message;
					}
					break;

				case 'deprecated_hook_run':
					if ( $replacement ) {
						$message = sprintf(
							'Hook %1$s is deprecated since version %2$s! Use %3$s instead.',
							$function_name,
							$version,
							$replacement
						) . ' ' . $message;
					} else {
						$message = sprintf(
							'Hook %1$s is deprecated since version %2$s with no alternative available.',
							$function_name,
							$version
						) . ' ' . $message;
					}
					break;
			}

			$this->caught_deprecated[ $function_name ] = $message;
		}
	}

	/**
	 * Adds a function called in a wrong way to the list of `_doing_it_wrong()` calls.
	 *
	 * @since 3.7.0
	 * @since 6.1.0 Added the `$message` and `$version` parameters.
	 *
	 * @param string $function_name The function to add.
	 * @param string $message       A message explaining what has been done incorrectly.
	 * @param string $version       The version of WordPress where the message was added.
	 */
	public function doing_it_wrong_run( $function_name, $message, $version ) {
		if ( ! isset( $this->caught_doing_it_wrong[ $function_name ] ) ) {
			if ( $version ) {
				$message .= ' ' . sprintf( '(This message was added in version %s.)', $version );
			}

			$this->caught_doing_it_wrong[ $function_name ] = $message;
		}
	}

	/**
	 * Asserts that the given value is an instance of WP_Error.
	 *
	 * @param mixed  $actual  The value to check.
	 * @param string $message Optional. Message to display when the assertion fails.
	 *
	 * @phpstan-assert WP_Error $actual
	 */
	public function assertWPError( $actual, $message = '' ) {
		$this->assertInstanceOf( 'WP_Error', $actual, $message );
	}

	/**
	 * Asserts that the given value is not an instance of WP_Error.
	 *
	 * @param mixed  $actual  The value to check.
	 * @param string $message Optional. Message to display when the assertion fails.
	 *
	 * @phpstan-assert !WP_Error $actual
	 */
	public function assertNotWPError( $actual, $message = '' ) {
		if ( is_wp_error( $actual ) ) {
			$message .= ' ' . $actual->get_error_message();
		}

		$this->assertNotInstanceOf( 'WP_Error', $actual, $message );
	}

	/**
	 * Asserts that the given value is an instance of IXR_Error.
	 *
	 * @param mixed  $actual  The value to check.
	 * @param string $message Optional. Message to display when the assertion fails.
	 *
	 * @phpstan-assert IXR_Error $actual
	 */
	public function assertIXRError( $actual, $message = '' ) {
		$this->assertInstanceOf( 'IXR_Error', $actual, $message );
	}

	/**
	 * Asserts that the given value is not an instance of IXR_Error.
	 *
	 * @param mixed  $actual  The value to check.
	 * @param string $message Optional. Message to display when the assertion fails.
	 *
	 * @phpstan-assert !IXR_Error $actual
	 */
	public function assertNotIXRError( $actual, $message = '' ) {
		if ( $actual instanceof IXR_Error ) {
			$message .= ' ' . $actual->message;
		}

		$this->assertNotInstanceOf( 'IXR_Error', $actual, $message );
	}

	/**
	 * Asserts that the given fields are present in the given object.
	 *
	 * @since UT (3.7.0)
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param object $actual  The object to check.
	 * @param array  $fields  The fields to check.
	 * @param string $message Optional. Message to display when the assertion fails.
	 */
	public function assertEqualFields( $actual, $fields, $message = '' ) {
		$this->assertIsObject( $actual, $message . ' Passed $actual is not an object.' );
		$this->assertIsArray( $fields, $message . ' Passed $fields is not an array.' );
		$this->assertNotEmpty( $fields, $message . ' Fields array is empty.' );

		foreach ( $fields as $field_name => $field_value ) {
			$this->assertObjectHasProperty( $field_name, $actual, $message . " Property $field_name does not exist on the object." );
			$this->assertSame( $field_value, $actual->$field_name, $message . " Value of property $field_name is not $field_value." );
		}
	}

	/**
	 * Asserts that two values are equal, with whitespace differences discarded.
	 *
	 * @since UT (3.7.0)
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param mixed  $expected The expected value.
	 * @param mixed  $actual   The actual value.
	 * @param string $message  Optional. Message to display when the assertion fails.
	 */
	public function assertDiscardWhitespace( $expected, $actual, $message = '' ) {
		if ( is_string( $expected ) ) {
			$expected = preg_replace( '/\s*/', '', $expected );
		}

		if ( is_string( $actual ) ) {
			$actual = preg_replace( '/\s*/', '', $actual );
		}

		/*
		 * Keep assertEquals() because this helper accepts mixed types and only
		 * normalizes whitespace for strings.
		 */
		$this->assertEquals( $expected, $actual, $message );
	}

	/**
	 * Asserts that two values have the same type and value, with EOL differences discarded.
	 *
	 * @since 5.6.0
	 * @since 5.8.0 Added support for nested arrays.
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param mixed  $expected The expected value.
	 * @param mixed  $actual   The actual value.
	 * @param string $message  Optional. Message to display when the assertion fails.
	 */
	public function assertSameIgnoreEOL( $expected, $actual, $message = '' ) {
		if ( null !== $expected ) {
			$expected = map_deep(
				$expected,
				static function ( $value ) {
					if ( is_string( $value ) ) {
						return str_replace( "\r\n", "\n", $value );
					}

					return $value;
				}
			);
		}

		if ( null !== $actual ) {
			$actual = map_deep(
				$actual,
				static function ( $value ) {
					if ( is_string( $value ) ) {
						return str_replace( "\r\n", "\n", $value );
					}

					return $value;
				}
			);
		}

		$this->assertSame( $expected, $actual, $message );
	}

	/**
	 * Asserts that two values are equal, with EOL differences discarded.
	 *
	 * @since 5.4.0
	 * @since 5.6.0 Turned into an alias for `::assertSameIgnoreEOL()`.
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param mixed  $expected The expected value.
	 * @param mixed  $actual   The actual value.
	 * @param string $message  Optional. Message to display when the assertion fails.
	 */
	public function assertEqualsIgnoreEOL( $expected, $actual, $message = '' ) {
		$this->assertSameIgnoreEOL( $expected, $actual, $message );
	}

	/**
	 * Asserts that the contents of two un-keyed, single arrays are the same, without accounting for the order of elements.
	 *
	 * @since 5.6.0
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param array  $expected Expected array.
	 * @param array  $actual   Array to check.
	 * @param string $message  Optional. Message to display when the assertion fails.
	 */
	public function assertSameSets( $expected, $actual, $message = '' ) {
		$this->assertIsArray( $expected, $message . ' Expected value must be an array.' );
		$this->assertIsArray( $actual, $message . ' Value under test is not an array.' );

		sort( $expected );
		sort( $actual );
		$this->assertSame( $expected, $actual, $message );
	}

	/**
	 * Asserts that the contents of two un-keyed, single arrays are equal, without accounting for the order of elements.
	 *
	 * @since 3.5.0
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param array  $expected Expected array.
	 * @param array  $actual   Array to check.
	 * @param string $message  Optional. Message to display when the assertion fails.
	 */
	public function assertEqualSets( $expected, $actual, $message = '' ) {
		$this->assertIsArray( $expected, $message . ' Expected value must be an array.' );
		$this->assertIsArray( $actual, $message . ' Value under test is not an array.' );

		sort( $expected );
		sort( $actual );
		// Keep assertEquals() so this helper remains the loose counterpart to assertSameSets().
		$this->assertEquals( $expected, $actual, $message );
	}

	/**
	 * Asserts that the contents of two keyed, single arrays are the same, without accounting for the order of elements.
	 *
	 * @since 5.6.0
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param array  $expected Expected array.
	 * @param array  $actual   Array to check.
	 * @param string $message  Optional. Message to display when the assertion fails.
	 */
	public function assertSameSetsWithIndex( $expected, $actual, $message = '' ) {
		$this->assertIsArray( $expected, $message . ' Expected value must be an array.' );
		$this->assertIsArray( $actual, $message . ' Value under test is not an array.' );

		ksort( $expected );
		ksort( $actual );
		$this->assertSame( $expected, $actual, $message );
	}

	/**
	 * Asserts that the contents of two keyed, single arrays are equal, without accounting for the order of elements.
	 *
	 * @since 4.1.0
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param array  $expected Expected array.
	 * @param array  $actual   Array to check.
	 * @param string $message  Optional. Message to display when the assertion fails.
	 */
	public function assertEqualSetsWithIndex( $expected, $actual, $message = '' ) {
		$this->assertIsArray( $expected, $message . ' Expected value must be an array.' );
		$this->assertIsArray( $actual, $message . ' Value under test is not an array.' );

		ksort( $expected );
		ksort( $actual );
		// Keep assertEquals() so this helper remains the loose counterpart to assertSameSetsWithIndex().
		$this->assertEquals( $expected, $actual, $message );
	}

	/**
	 * Asserts that the given variable is a multidimensional array, and that all arrays are non-empty.
	 *
	 * @since 4.8.0
	 * @since 5.9.0 Added the `$message` parameter.
	 *
	 * @param array  $actual  Array to check.
	 * @param string $message Optional. Message to display when the assertion fails.
	 */
	public function assertNonEmptyMultidimensionalArray( $actual, $message = '' ) {
		$this->assertIsArray( $actual, $message . ' Value under test is not an array.' );
		$this->assertNotEmpty( $actual, $message . ' Array is empty.' );

		foreach ( $actual as $sub_array ) {
			$this->assertIsArray( $sub_array, $message . ' Subitem of the array is not an array.' );
			$this->assertNotEmpty( $sub_array, $message . ' Subitem of the array is empty.' );
		}
	}

	/**
	 * Assert that two text strings representing file paths are the same, while ignoring
	 * OS-specific differences in the directory separators.
	 *
	 * This allows for tests to be compatible for running on both *nix based as well as Windows OS.
	 *
	 * @since 6.7.0
	 *
	 * @param string $path_a File or directory path.
	 * @param string $path_b File or directory path.
	 */
	public function assertSamePathIgnoringDirectorySeparators( $path_a, $path_b ) {
		$path_a = $this->normalizeDirectorySeparatorsInPath( $path_a );
		$path_b = $this->normalizeDirectorySeparatorsInPath( $path_b );

		$this->assertSame( $path_a, $path_b );
	}

	/**
	 * Normalize directory separators in a file path to be a forward slash.
	 *
	 * @since 6.7.0
	 *
	 * @param string $path File or directory path.
	 * @return string The normalized file or directory path.
	 */
	public function normalizeDirectorySeparatorsInPath( $path ) {
		if ( ! is_string( $path ) || PHP_OS_FAMILY !== 'Windows' ) {
			return $path;
		}

		return strtr( $path, '\\', '/' );
	}

	/**
	 * Checks each of the WP_Query is_* functions/properties against expected boolean value.
	 *
	 * Any properties that are listed by name as parameters will be expected to be true; all others are
	 * expected to be false. For example, assertQueryTrue( 'is_single', 'is_feed' ) means is_single()
	 * and is_feed() must be true and everything else must be false to pass.
	 *
	 * @since 2.5.0
	 * @since 3.8.0 Moved from `Tests_Query_Conditionals` to `WP_UnitTestCase`.
	 * @since 5.3.0 Formalized the existing `...$prop` parameter by adding it
	 *              to the function signature.
	 *
	 * @global WP_Query $wp_query WordPress Query object.
	 *
	 * @param string ...$prop Any number of WP_Query properties that are expected to be true for the current request.
	 */
	public function assertQueryTrue( ...$prop ) {
		global $wp_query;

		$all = array(
			'is_404',
			'is_admin',
			'is_archive',
			'is_attachment',
			'is_author',
			'is_category',
			'is_comment_feed',
			'is_date',
			'is_day',
			'is_embed',
			'is_feed',
			'is_front_page',
			'is_home',
			'is_privacy_policy',
			'is_month',
			'is_page',
			'is_paged',
			'is_post_type_archive',
			'is_posts_page',
			'is_preview',
			'is_robots',
			'is_favicon',
			'is_sitemap',
			'is_search',
			'is_single',
			'is_singular',
			'is_tag',
			'is_tax',
			'is_time',
			'is_trackback',
			'is_year',
		);

		foreach ( $prop as $true_thing ) {
			$this->assertContains( $true_thing, $all, "Unknown conditional: {$true_thing}." );
		}

		$passed  = true;
		$message = '';

		foreach ( $all as $query_thing ) {
			$result = is_callable( $query_thing ) ? call_user_func( $query_thing ) : $wp_query->$query_thing;

			if ( in_array( $query_thing, $prop, true ) ) {
				if ( ! $result ) {
					$message .= $query_thing . ' is false but is expected to be true. ' . PHP_EOL;
					$passed   = false;
				}
			} elseif ( $result ) {
				$message .= $query_thing . ' is true but is expected to be false. ' . PHP_EOL;
				$passed   = false;
			}
		}

		if ( ! $passed ) {
			$this->fail( $message );
		}
	}

	/**
	 * Check HTML markup (including blocks) for semantic equivalence.
	 *
	 * Given two markup strings, assert that they translate to the same semantic HTML tree,
	 * normalizing tag names, attribute names, and attribute order. Furthermore, attributes
	 * and class names are sorted and deduplicated, and style attributes are compared by
	 * their declarations, as in assertEqualStyleAttribute(), when they have no other text.
	 * Finally, block delimiter comments are recognized and normalized,
	 * applying the same principles.
	 *
	 * @since 6.9.0
	 *
	 * @param string      $expected         The expected HTML.
	 * @param string      $actual           The actual HTML.
	 * @param string|null $fragment_context Optional. The fragment context, for example "<td>" expected HTML
	 *                                      must occur within "<table><tr>" fragment context. Default "<body>".
	 *                                      Only "<body>" or `null` are supported at this time.
	 *                                      Set to `null` to parse a full HTML document.
	 * @param string|null $message          Optional. The assertion error message.
	 */
	public function assertEqualHTML( string $expected, string $actual, ?string $fragment_context = '<body>', $message = 'HTML markup was not equivalent.' ): void {
		try {
			$tree_expected = build_visual_html_tree( $expected, $fragment_context );
			$tree_actual   = build_visual_html_tree( $actual, $fragment_context );
		} catch ( Exception $e ) {
			// For PHP 8.4+, we can retry, using the built-in DOM\HTMLDocument parser.
			if ( class_exists( 'DOM\HtmlDocument' ) ) {
				$dom_expected  = DOM\HtmlDocument::createFromString( $expected, LIBXML_NOERROR );
				$tree_expected = build_visual_html_tree( $dom_expected->saveHtml(), $fragment_context );
				$dom_actual    = DOM\HtmlDocument::createFromString( $actual, LIBXML_NOERROR );
				$tree_actual   = build_visual_html_tree( $dom_actual->saveHtml(), $fragment_context );
			} else {
				throw $e;
			}
		}

		$this->assertSame( $tree_expected, $tree_actual, $message );
	}

	/**
	 * Check style attribute values for the same declarations.
	 *
	 * Given two decoded style attribute values, assert that they have the same declarations
	 * in the same order, in the normalized form of build_style_attribute_declarations(). The
	 * presence of whitespace or a comment inside a value is part of the comparison, so
	 * `rgb(1, 2, 3)` and `rgb(1,2,3)` are different. The assertion fails when either value has
	 * text that is not a declaration, a `;`, whitespace or a comment.
	 *
	 * @since 7.3.0
	 *
	 * @param string $expected The expected style attribute value.
	 * @param string $actual   The actual style attribute value.
	 * @param string $message  Optional. The assertion error message.
	 */
	public function assertEqualStyleAttribute( string $expected, string $actual, string $message = 'Style attribute values were not equivalent.' ): void {
		$declarations_expected = build_style_attribute_declarations( $expected );
		$declarations_actual   = build_style_attribute_declarations( $actual );

		if ( null === $declarations_expected ) {
			$this->fail( "{$message}\nThe expected value has text that is not a declaration: {$expected}" );
		}

		if ( null === $declarations_actual ) {
			$this->fail( "{$message}\nThe actual value has text that is not a declaration: {$actual}" );
		}

		$this->assertSame( implode( "\n", $declarations_expected ), implode( "\n", $declarations_actual ), $message );
	}

	/**
	 * Helper function to convert a single-level array containing text strings to a named data provider.
	 *
	 * The value of the data set will also be used as the name of the data set.
	 *
	 * Typical usage of this method:
	 *
	 *     public function data_provider_for_test_name() {
	 *         $array = array(
	 *             'value1',
	 *             'value2',
	 *         );
	 *
	 *         return $this->text_array_to_dataprovider( $array );
	 *     }
	 *
	 * The returned result will look like:
	 *
	 *     array(
	 *         'value1' => array( 'value1' ),
	 *         'value2' => array( 'value2' ),
	 *     )
	 *
	 * @since 6.1.0
	 *
	 * @param array $input Input array.
	 * @return array Array which is usable as a test data provider with named data sets.
	 */
	public static function text_array_to_dataprovider( $input ) {
		$data = array();

		foreach ( $input as $value ) {
			if ( ! is_string( $value ) ) {
				throw new Exception(
					'All values in the input array should be text strings. Fix the input data.'
				);
			}

			if ( isset( $data[ $value ] ) ) {
				throw new Exception(
					"Attempting to add a duplicate data set for value $value to the data provider. Fix the input data."
				);
			}

			$data[ $value ] = array( $value );
		}

		return $data;
	}

	/**
	 * Sets the global state to as if a given URL has been requested.
	 *
	 * This sets:
	 * - The super globals.
	 * - The globals.
	 * - The query variables.
	 * - The main query.
	 *
	 * @since 3.5.0
	 *
	 * @param string $url The URL for the request.
	 */
	public function go_to( $url ) {
		/*
		 * Note: the WP and WP_Query classes like to silently fetch parameters
		 * from all over the place (globals, GET, etc), which makes it tricky
		 * to run them more than once without very carefully clearing everything.
		 */
		$_GET  = array();
		$_POST = array();
		foreach ( array( 'query_string', 'id', 'postdata', 'authordata', 'day', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages', 'pagenow', 'current_screen' ) as $v ) {
			if ( isset( $GLOBALS[ $v ] ) ) {
				unset( $GLOBALS[ $v ] );
			}
		}
		$parts = parse_url( $url );
		if ( isset( $parts['scheme'] ) ) {
			$req = $parts['path'] ?? '';
			if ( isset( $parts['query'] ) ) {
				$req .= '?' . $parts['query'];
				// Parse the URL query vars into $_GET.
				parse_str( $parts['query'], $_GET );
			}
		} else {
			$req = $url;
		}
		$parts['query'] ??= '';

		$_SERVER['REQUEST_URI'] = $req;
		unset( $_SERVER['PATH_INFO'] );

		self::flush_cache();
		unset( $GLOBALS['wp_query'], $GLOBALS['wp_the_query'] );
		$GLOBALS['wp_the_query'] = new WP_Query();
		$GLOBALS['wp_query']     = $GLOBALS['wp_the_query'];

		$public_query_vars  = $GLOBALS['wp']->public_query_vars;
		$private_query_vars = $GLOBALS['wp']->private_query_vars;

		$GLOBALS['wp']                     = new WP();
		$GLOBALS['wp']->public_query_vars  = $public_query_vars;
		$GLOBALS['wp']->private_query_vars = $private_query_vars;

		_cleanup_query_vars();

		$GLOBALS['wp']->main( $parts['query'] );
	}

	/**
	 * Skips the current test if there is an open Trac ticket associated with it.
	 *
	 * @since 3.5.0
	 *
	 * @param int $ticket_id Ticket number.
	 */
	public function knownWPBug( $ticket_id ) {
		if ( WP_TESTS_FORCE_KNOWN_BUGS || in_array( $ticket_id, self::$forced_tickets, true ) ) {
			return;
		}
		if ( ! TracTickets::isTracTicketClosed( 'https://core.trac.wordpress.org', $ticket_id ) ) {
			$this->markTestSkipped( sprintf( 'WordPress Ticket #%d is not fixed', $ticket_id ) );
		}
	}

	/**
	 * Skips the current test if there is an open Unit Test Trac ticket associated with it.
	 *
	 * @since 3.5.0
	 * @deprecated No longer used since the Unit Test Trac was merged into the Core Trac.
	 *
	 * @param int $ticket_id Ticket number.
	 */
	public function knownUTBug( $ticket_id ) {
		return;
	}

	/**
	 * Skips the current test if there is an open Plugin Trac ticket associated with it.
	 *
	 * @since 3.5.0
	 *
	 * @param int $ticket_id Ticket number.
	 */
	public function knownPluginBug( $ticket_id ) {
		if ( WP_TESTS_FORCE_KNOWN_BUGS || in_array( 'Plugin' . $ticket_id, self::$forced_tickets, true ) ) {
			return;
		}
		if ( ! TracTickets::isTracTicketClosed( 'https://plugins.trac.wordpress.org', $ticket_id ) ) {
			$this->markTestSkipped( sprintf( 'WordPress Plugin Ticket #%d is not fixed', $ticket_id ) );
		}
	}

	/**
	 * Adds a Trac ticket number to the `$forced_tickets` property.
	 *
	 * @since 3.5.0
	 *
	 * @param int $ticket Ticket number.
	 */
	public static function forceTicket( $ticket ) {
		self::$forced_tickets[] = $ticket;
	}

	/**
	 * Custom preparations for the PHPUnit process isolation template.
	 *
	 * When restoring global state between tests, PHPUnit defines all the constants that were already defined, and then
	 * includes included files. This does not work with WordPress, as the included files define the constants.
	 *
	 * This method defines the constants after including files.
	 *
	 * @param Text_Template $template The template to prepare.
	 */
	public function prepareTemplate( Text_Template $template ) {
		$template->setVar( array( 'constants' => '' ) );
		$template->setVar( array( 'wp_constants' => PHPUnit_Util_GlobalState::getConstantsAsString() ) );
		parent::prepareTemplate( $template );
	}

	/**
	 * Creates a unique temporary file name.
	 *
	 * The directory in which the file is created depends on the environment configuration.
	 *
	 * @since 3.5.0
	 *
	 * @return string|bool Path on success, else false.
	 */
	public function temp_filename() {
		$tmp_dir = '';
		$dirs    = array( 'TMP', 'TMPDIR', 'TEMP' );

		foreach ( $dirs as $dir ) {
			if ( isset( $_ENV[ $dir ] ) && ! empty( $_ENV[ $dir ] ) ) {
				$tmp_dir = $dir;
				break;
			}
		}

		if ( empty( $tmp_dir ) ) {
			$tmp_dir = get_temp_dir();
		}

		$tmp_dir = realpath( $tmp_dir );

		return tempnam( $tmp_dir, 'wpunit' );
	}

	/**
	 * Selectively deletes a file.
	 *
	 * Does not delete a file if its path is set in the `$ignore_files` property.
	 *
	 * @param string $file File path.
	 */
	public function unlink( $file ) {
		$exists = is_file( $file );
		if ( $exists && ! in_array( $file, self::$ignore_files, true ) ) {
			//error_log( $file );
			unlink( $file );
		} elseif ( ! $exists ) {
			$this->fail( "Trying to delete a file that doesn't exist: $file" );
		}
	}

	/**
	 * Selectively deletes files from a directory.
	 *
	 * Does not delete files if their paths are set in the `$ignore_files` property.
	 *
	 * @since 4.0.0
	 *
	 * @param string $path Directory path.
	 */
	public function rmdir( $path ) {
		$files = $this->files_in_dir( $path );
		foreach ( $files as $file ) {
			if ( ! in_array( $file, self::$ignore_files, true ) ) {
				$this->unlink( $file );
			}
		}
	}

	/**
	 * Deletes files added to the `uploads` directory during tests.
	 *
	 * This method works in tandem with the `set_up()` and `rmdir()` methods:
	 * - `set_up()` stores the initial `uploads` directory snapshot in the
	 *   `$ignore_files` property, including when the directory is empty.
	 * - `rmdir()` and its helper methods only delete files that are not listed
	 *   in the `$ignore_files` property. If called during `tear_down()` in tests,
	 *   this deletes files added after the initial snapshot.
	 */
	public function remove_added_uploads() {
		$uploads = wp_upload_dir();
		$this->rmdir( $uploads['basedir'] );
	}

	/**
	 * Returns a list of all files contained inside a directory.
	 *
	 * @since 4.0.0
	 *
	 * @param string $dir Path to the directory to scan.
	 * @return string[] List of file paths.
	 */
	public function files_in_dir( $dir ) {
		$files = array();

		$iterator = new RecursiveDirectoryIterator( $dir );
		$objects  = new RecursiveIteratorIterator( $iterator );
		foreach ( $objects as $name => $object ) {
			if ( is_file( $name ) ) {
				$files[] = $name;
			}
		}

		return $files;
	}

	/**
	 * Returns a list of all files contained inside the `uploads` directory.
	 *
	 * @since 4.0.0
	 *
	 * @return string[] List of file paths.
	 */
	public function scan_user_uploads() {
		static $files = null;
		if ( null !== $files ) {
			return $files;
		}

		$uploads = wp_upload_dir();
		$files   = $this->files_in_dir( $uploads['basedir'] );
		return $files;
	}

	/**
	 * Deletes all directories contained inside a directory.
	 *
	 * @since 4.1.0
	 *
	 * @param string $path Path to the directory to scan.
	 */
	public function delete_folders( $path ) {
		if ( ! is_dir( $path ) ) {
			return;
		}

		$matched_dirs = $this->scandir( $path );

		foreach ( array_reverse( $matched_dirs ) as $dir ) {
			rmdir( $dir );
		}

		rmdir( $path );
	}

	/**
	 * Retrieves all directories contained inside a directory.
	 * Hidden directories are ignored.
	 *
	 * This is a helper for the `delete_folders()` method.
	 *
	 * @since 4.1.0
	 * @since 6.1.0 No longer sets a (dynamic) property to keep track of the directories,
	 *              but returns an array of the directories instead.
	 *
	 * @param string $dir Path to the directory to scan.
	 * @return string[] List of directories.
	 */
	public function scandir( $dir ) {
		$matched_dirs = array();

		foreach ( scandir( $dir ) as $path ) {
			if ( 0 !== strpos( $path, '.' ) && is_dir( $dir . '/' . $path ) ) {
				$matched_dirs[] = array( $dir . '/' . $path );
				$matched_dirs[] = $this->scandir( $dir . '/' . $path );
			}
		}

		return array_merge( ...$matched_dirs );
	}

	/**
	 * Converts a microtime string into a float.
	 *
	 * @since 4.1.0
	 *
	 * @param string $microtime Time string generated by `microtime()`.
	 * @return float `microtime()` output as a float.
	 */
	protected function _microtime_to_float( $microtime ) {
		$time_array = explode( ' ', $microtime );
		return array_sum( $time_array );
	}

	/**
	 * Deletes a user from the database in a Multisite-agnostic way.
	 *
	 * @since 4.3.0
	 *
	 * @param int $user_id User ID.
	 * @return bool True if the user was deleted.
	 */
	public static function delete_user( $user_id ) {
		if ( is_multisite() ) {
			return wpmu_delete_user( $user_id );
		}

		return wp_delete_user( $user_id );
	}

	/**
	 * Resets permalinks and flushes rewrites.
	 *
	 * @since 4.4.0
	 *
	 * @global WP_Rewrite $wp_rewrite WordPress rewrite rules object.
	 *
	 * @param string $structure Optional. Permalink structure to set. Default empty.
	 */
	public function set_permalink_structure( $structure = '' ) {
		global $wp_rewrite;

		$wp_rewrite->init();
		$wp_rewrite->set_permalink_structure( $structure );
		$wp_rewrite->flush_rules();
	}

	/**
	 * Creates an attachment post from an uploaded file.
	 *
	 * @since 4.4.0
	 * @since 6.2.0 Returns a WP_Error object on failure.
	 *
	 * @param array $upload         Array of information about the uploaded file, provided by wp_upload_bits().
	 * @param int   $parent_post_id Optional. Parent post ID.
	 * @return int|WP_Error The attachment ID on success, WP_Error object on failure.
	 */
	public function _make_attachment( $upload, $parent_post_id = 0 ) {
		$type = '';
		if ( ! empty( $upload['type'] ) ) {
			$type = $upload['type'];
		} else {
			$mime = wp_check_filetype( $upload['file'] );
			if ( $mime ) {
				$type = $mime['type'];
			}
		}

		$attachment = array(
			'post_title'     => wp_basename( $upload['file'] ),
			'post_content'   => '',
			'post_type'      => 'attachment',
			'post_parent'    => $parent_post_id,
			'post_mime_type' => $type,
			'guid'           => $upload['url'],
		);

		$attachment_id = wp_insert_attachment( $attachment, $upload['file'], $parent_post_id, true );

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		wp_update_attachment_metadata(
			$attachment_id,
			wp_generate_attachment_metadata( $attachment_id, $upload['file'] )
		);

		return $attachment_id;
	}

	/**
	 * Updates the modified and modified GMT date of a post in the database.
	 *
	 * @since 4.8.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $date    Post date, in the format YYYY-MM-DD HH:MM:SS.
	 * @return int|false 1 on success, or false on error.
	 */
	protected function update_post_modified( $post_id, $date ) {
		global $wpdb;
		return $wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => $date,
				'post_modified_gmt' => $date,
			),
			array(
				'ID' => $post_id,
			),
			array(
				'%s',
				'%s',
			),
			array(
				'%d',
			)
		);
	}

	/**
	 * Touches the given file and its directory if it doesn't already exist.
	 *
	 * This can be used to ensure a file that is implicitly relied on in a test exists
	 * without it having to be built.
	 *
	 * @param string $file The file name.
	 */
	public static function touch( $file ) {
		if ( file_exists( $file ) ) {
			return;
		}

		$dir = dirname( $file );

		if ( ! file_exists( $dir ) ) {
			mkdir( $dir, 0777, true );
		}

		touch( $file );
	}

	/**
	 * Wrapper for `wp_safe_remote_request()` that retries on error and skips the test on timeout.
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Optional. Request arguments. Default empty array.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	protected function wp_safe_remote_request( $url, $args = array() ) {
		return self::retry_on_error( 'wp_safe_remote_request', $url, $args );
	}

	/**
	 * Wrapper for `wp_safe_remote_get()` that retries on error and skips the test on timeout.
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Optional. Request arguments. Default empty array.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	protected function wp_safe_remote_get( $url, $args = array() ) {
		return self::retry_on_error( 'wp_safe_remote_get', $url, $args );
	}

	/**
	 * Wrapper for `wp_safe_remote_post()` that retries on error and skips the test on timeout.
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Optional. Request arguments. Default empty array.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	protected function wp_safe_remote_post( $url, $args = array() ) {
		return self::retry_on_error( 'wp_safe_remote_post', $url, $args );
	}

	/**
	 * Wrapper for `wp_safe_remote_head()` that retries on error and skips the test on timeout.
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Optional. Request arguments. Default empty array.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	protected function wp_safe_remote_head( $url, $args = array() ) {
		return self::retry_on_error( 'wp_safe_remote_head', $url, $args );
	}

	/**
	 * Wrapper for `wp_remote_request()` that retries on error and skips the test on timeout.
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Optional. Request arguments. Default empty array.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	protected function wp_remote_request( $url, $args = array() ) {
		return self::retry_on_error( 'wp_remote_request', $url, $args );
	}

	/**
	 * Wrapper for `wp_remote_get()` that retries on error and skips the test on timeout.
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Optional. Request arguments. Default empty array.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	protected function wp_remote_get( $url, $args = array() ) {
		return self::retry_on_error( 'wp_remote_get', $url, $args );
	}

	/**
	 * Wrapper for `wp_remote_post()` that retries on error and skips the test on timeout.
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Optional. Request arguments. Default empty array.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	protected function wp_remote_post( $url, $args = array() ) {
		return self::retry_on_error( 'wp_remote_post', $url, $args );
	}

	/**
	 * Wrapper for `wp_remote_head()` that retries on error and skips the test on timeout.
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Optional. Request arguments. Default empty array.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	protected function wp_remote_head( $url, $args = array() ) {
		return self::retry_on_error( 'wp_remote_head', $url, $args );
	}

	/**
	 * Retries an HTTP API request up to three times and skips the test on timeout.
	 *
	 * @param callable $callback The HTTP API request function to call.
	 * @param string   $url      URL to retrieve.
	 * @param array    $args     Request arguments.
	 * @return array|WP_Error The response or WP_Error on failure.
	 */
	private function retry_on_error( callable $callback, $url, $args ) {
		$attempts = 0;

		while ( $attempts < 3 ) {
			$result = call_user_func( $callback, $url, $args );

			if ( ! is_wp_error( $result ) ) {
				return $result;
			}

			++$attempts;
			sleep( 5 );
		}

		$this->skipTestOnTimeout( $result );

		return $result;
	}
}
