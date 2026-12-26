<?php
/**
 * Comment API: WP_Comment_Type class
 *
 * @package WordPress
 * @subpackage Comments
 * @since 7.3.0
 */

/**
 * Core class used for interacting with comment types.
 *
 * Keep the `Comment_Type_Args` type in sync with the `$args` shape on register_comment_type(),
 * which cannot import it.
 *
 * @since 7.3.0
 *
 * @see register_comment_type()
 *
 * @phpstan-type Comment_Type_Args array{
 *     label?:              string,
 *     labels?:             string[],
 *     description?:        string,
 *     exclude_by_default?: bool,
 *     capability_type?:    string|string[],
 *     capabilities?:       array<string, string>,
 *     requires_edit_post?: bool,
 *     _builtin?:           bool,
 *     ...
 * }
 */
#[AllowDynamicProperties]
final class WP_Comment_Type {
	/**
	 * Comment type key.
	 *
	 * @since 7.3.0
	 */
	public string $name;

	/**
	 * Name of the comment type. Usually plural.
	 *
	 * @since 7.3.0
	 */
	public string $label;

	/**
	 * Labels object for this comment type.
	 *
	 * If not set, the default comment labels are used.
	 *
	 * @see get_comment_type_labels()
	 *
	 * @since 7.3.0
	 *
	 * @phpstan-var object{name: string, singular_name: string}&stdClass
	 */
	public stdClass $labels;

	/**
	 * Default labels.
	 *
	 * @since 7.3.0
	 * @var array<string, array<string|null>> $default_labels
	 * @phpstan-var array{
	 *     name:          array{ string, null },
	 *     singular_name: array{ string, null },
	 * }|array{}
	 */
	protected static array $default_labels = array();

	/**
	 * A short descriptive summary of what the comment type is for.
	 *
	 * @since 7.3.0
	 */
	public string $description = '';

	/**
	 * Whether comments of this type are left out of default queries and counts.
	 *
	 * This is not access control. See register_comment_type().
	 *
	 * Default false.
	 *
	 * @since 7.3.0
	 */
	public bool $exclude_by_default = false;

	/**
	 * The base used to build the edit, delete, and moderate capabilities.
	 *
	 * Registered as an array of singular and plural bases, this holds the
	 * singular base. Default 'comment'. Use `cap` for the capability names.
	 *
	 * @since 7.3.0
	 */
	public string $capability_type = 'comment';

	/**
	 * Capabilities for this comment type.
	 *
	 * Built by get_comment_type_capabilities() and enforced by map_meta_cap().
	 *
	 * @since 7.3.0
	 */
	public stdClass $cap;

	/**
	 * Whether actions gated by the type's own capabilities also require edit access to the parent post.
	 *
	 * Default false.
	 *
	 * @since 7.3.0
	 */
	public bool $requires_edit_post = false;

	/**
	 * Whether this comment type is a native or "built-in" comment type.
	 *
	 * Default false.
	 *
	 * @since 7.3.0
	 */
	public bool $_builtin = false;

	/**
	 * Constructor.
	 *
	 * See the register_comment_type() function for accepted arguments for `$args`.
	 *
	 * Will populate object properties from the provided arguments and assign other
	 * default properties based on that information.
	 *
	 * @since 7.3.0
	 *
	 * @see register_comment_type()
	 *
	 * @param string               $comment_type Comment type key.
	 * @param array<string, mixed> $args         Optional. Array of arguments for registering
	 *                                           a comment type. Default empty array.
	 *
	 * @phpstan-param Comment_Type_Args $args
	 */
	public function __construct( string $comment_type, array $args = array() ) {
		$this->name = $comment_type;

		$this->set_props( $args );
	}

	/**
	 * Sets comment type properties.
	 *
	 * See the register_comment_type() function for accepted arguments for `$args`.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $args Array of arguments for registering a comment type.
	 *
	 * @phpstan-param Comment_Type_Args $args
	 */
	public function set_props( array $args ): void {
		// Captured before the filters run, so they cannot add or remove built-in status.
		$is_builtin      = ! empty( $args['_builtin'] );
		$unfiltered_args = $args;

		/**
		 * Filters the arguments for registering a comment type.
		 *
		 * Changes to the `_builtin` argument are ignored. Other arguments can be changed
		 * for built-in types too: setting `exclude_by_default` for 'pingback', for example,
		 * leaves pingbacks out of default results.
		 *
		 * @since 7.3.0
		 *
		 * @param array  $args         Array of arguments for registering a comment type.
		 *                             See the register_comment_type() function for accepted arguments.
		 * @param string $comment_type Comment type key.
		 *
		 * @phpstan-param Comment_Type_Args $args
		 */
		$args = apply_filters( 'register_comment_type_args', $args, $this->name );

		$comment_type = $this->name;

		/**
		 * Filters the arguments for registering a specific comment type.
		 *
		 * The dynamic portion of the filter name, `$comment_type`, refers to the comment type key.
		 * Changes to the `_builtin` argument are ignored.
		 *
		 * Possible hook names include:
		 *
		 *  - `register_comment_comment_type_args`
		 *  - `register_pingback_comment_type_args`
		 *
		 * @since 7.3.0
		 *
		 * @param array  $args         Array of arguments for registering a comment type.
		 *                             See the register_comment_type() function for accepted arguments.
		 * @param string $comment_type Comment type key.
		 *
		 * @phpstan-param Comment_Type_Args $args
		 */
		$args = apply_filters( "register_{$comment_type}_comment_type_args", $args, $this->name );

		// A callback that forgets to return its value must not reset `exclude_by_default` and expose notes.
		if ( ! is_array( $args ) ) {
			$args = $unfiltered_args;
		}

		// No 'label' default, so get_comment_type_labels() can fall back to the default name.
		$defaults = array(
			'labels'             => array(),
			'description'        => '',
			'exclude_by_default' => false,
			'capability_type'    => 'comment',
			'capabilities'       => array(),
			'requires_edit_post' => false,
			'_builtin'           => false,
		);

		$args = array_merge( $defaults, $args );

		$args['name']     = $this->name;
		$args['_builtin'] = $is_builtin;

		// The filters can return anything, so match the declared property types before assigning.
		$args['labels']             = is_array( $args['labels'] ) || is_object( $args['labels'] ) ? (object) (array) $args['labels'] : new stdClass();
		$args['description']        = is_string( $args['description'] ) ? $args['description'] : '';
		$args['exclude_by_default'] = (bool) $args['exclude_by_default'];
		$args['requires_edit_post'] = (bool) $args['requires_edit_post'];

		if ( array_key_exists( 'label', $args ) && ! is_string( $args['label'] ) ) {
			unset( $args['label'] );
		}

		// Validate once, so the bases passed on raise no second notice.
		$capability_type = _get_comment_type_capability_bases( $args['capability_type'] );

		$this->cap = get_comment_type_capabilities(
			(object) array(
				'capability_type' => $capability_type,
				'capabilities'    => $args['capabilities'],
			)
		);

		// The built object is the only source of `cap`, so an argument cannot replace it.
		unset( $args['capabilities'], $args['cap'] );

		// Keep the validated singular base.
		$args['capability_type'] = $capability_type[0];

		foreach ( $args as $property_name => $property_value ) {
			$this->$property_name = $property_value;
		}

		$this->labels = get_comment_type_labels( $this );
		$this->label  = $this->labels->name;
	}

	/**
	 * Returns the default labels for comment types.
	 *
	 * Each label is a pair of non-hierarchical and hierarchical values, matching the
	 * post type and taxonomy shape. Comment types are never hierarchical, so only the
	 * first value is used.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, array<string|null>> The default labels for comment types.
	 *
	 * @phpstan-return array{
	 *     name:          array{ string, null },
	 *     singular_name: array{ string, null },
	 * }
	 */
	public static function get_default_labels(): array {
		if ( ! empty( self::$default_labels ) ) {
			return self::$default_labels;
		}

		self::$default_labels = array(
			'name'          => array( _x( 'Comments', 'comment type general name' ), null ),
			'singular_name' => array( _x( 'Comment', 'comment type singular name' ), null ),
		);

		return self::$default_labels;
	}

	/**
	 * Resets the cache for the default labels.
	 *
	 * @since 7.3.0
	 */
	public static function reset_default_labels(): void {
		self::$default_labels = array();
	}
}
