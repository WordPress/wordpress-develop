<?php

declare( strict_types=1 );

/**
 * Base test case for the content abilities: core/content-query, core/content-create,
 * core/content-update, and core/content-delete.
 *
 * @package WordPress
 * @subpackage Abilities API
 */
abstract class WP_Abilities_Content_UnitTestCase extends WP_UnitTestCase {

	/**
	 * The content abilities, which every content test unregisters before and after it runs.
	 *
	 * @var list<string>
	 */
	public const CONTENT_ABILITIES = array( 'core/content-query', 'core/content-create', 'core/content-update', 'core/content-delete' );

	/**
	 * The name of the ability under test, set by each test class.
	 *
	 * @var string
	 */
	protected const ABILITY = '';

	/**
	 * Shared user IDs keyed by role or fixture name.
	 *
	 * @var array<string, int>
	 */
	protected static $user_ids = array();

	/**
	 * Shared post IDs keyed by fixture name.
	 *
	 * @var array<string, int>
	 */
	protected static $post_ids = array();

	/**
	 * Forgets the shared fixtures, so a test class never reads the ones of another.
	 */
	public static function wpTearDownAfterClass(): void {
		self::$user_ids = array();
		self::$post_ids = array();
	}

	/**
	 * Unregisters the content abilities and registers the content category.
	 */
	public function set_up(): void {
		parent::set_up();

		foreach ( self::CONTENT_ABILITIES as $ability_name ) {
			if ( wp_has_ability( $ability_name ) ) {
				wp_unregister_ability( $ability_name );
			}
		}

		if ( ! wp_has_ability_category( 'content' ) ) {
			global $wp_current_filter;
			$wp_current_filter[] = 'wp_abilities_api_categories_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Faking the action context to register within it.
			wp_register_ability_category(
				'content',
				array(
					'label'       => 'Content',
					'description' => 'Content.',
				)
			);
		}
	}

	/**
	 * Unregisters the content abilities and the category, and resets the post types and statuses.
	 */
	public function tear_down(): void {
		foreach ( self::CONTENT_ABILITIES as $ability_name ) {
			if ( wp_has_ability( $ability_name ) ) {
				wp_unregister_ability( $ability_name );
			}
		}

		if ( wp_has_ability_category( 'content' ) ) {
			wp_unregister_ability_category( 'content' );
		}

		/*
		 * Keep these resets even though the parent set_up() also runs them. A test may turn off
		 * `show_in_abilities` on `post` and `page`, or register a post status, and the next
		 * class's wpSetUpBeforeClass() runs before the next set_up(). A class that registers the
		 * core abilities there, such as Tests_REST_API_WpRestAbilitiesContentController, would
		 * then register no content ability, or list the test status in its input schemas.
		 */
		$this->reset_post_types();
		$this->reset_post_statuses();

		parent::tear_down();
	}

	/**
	 * Registers the content abilities inside a faked init action.
	 */
	protected function register_abilities(): void {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Faking the action context to register within it.
		( new WP_Abilities_Content() )->register();
	}

	/**
	 * Registers the content abilities and returns the callbacks of the ability under test.
	 *
	 * The callbacks call private methods, so tests that skip input validation or the
	 * permission check capture them from the registration arguments.
	 *
	 * @return array<string, callable> The permission and execute callbacks, keyed by argument name.
	 */
	protected function get_ability_callbacks(): array {
		$ability   = static::ABILITY;
		$callbacks = array();

		add_filter(
			'wp_register_ability_args',
			static function ( array $args, string $name ) use ( &$callbacks, $ability ): array {
				if ( $ability === $name ) {
					$callbacks = array(
						'permission_callback' => $args['permission_callback'],
						'execute_callback'    => $args['execute_callback'],
					);
				}

				return $args;
			},
			10,
			2
		);

		$this->register_abilities();

		$this->assertArrayHasKey( 'execute_callback', $callbacks, "The {$ability} ability should be registered with callbacks." );

		return $callbacks;
	}

	/**
	 * Logs in as the shared user with the given role or fixture name.
	 *
	 * @param string $role The role or fixture name.
	 */
	protected function login_as( string $role ): void {
		wp_set_current_user( self::$user_ids[ $role ] );
	}

	/**
	 * Creates an attachment without a file.
	 *
	 * @param string $file      The name of the attached file.
	 * @param string $mime_type The MIME type.
	 * @param int    $parent_id Optional. The ID of the post the attachment is attached to. Default 0.
	 * @return int The attachment ID.
	 */
	protected function create_attachment( string $file, string $mime_type, int $parent_id = 0 ): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_mime_type' => $mime_type,
				'post_parent'    => $parent_id,
			)
		);
	}
}
