<?php
/**
 * PHPStan dynamic return type extension that types the return value of
 * `get_option()` for the options core sanitizes.
 *
 * `get_option()` is declared to return `mixed`, since an option may hold any
 * value. For many of the options core itself registers, though, every write goes
 * through `sanitize_option()`, which normalizes the value to a known type. This
 * extension maps those options to the type `get_option()` returns when reading
 * them, so that `get_option( 'posts_per_page' )` is `int|decimal-int-string|false`
 * rather than `mixed`.
 *
 * The type is the one read back, not the one `sanitize_option()` returns:
 *
 * - The options table stores strings. An option saved as the integer `10` is
 *   read back as `'10'` on the next request, and is only still the integer
 *   while it is held by the same request's `alloptions` cache or by a
 *   persistent object cache. An option sanitized to an integer is therefore
 *   `int|decimal-int-string`.
 * - A value core writes straight to the database, as `populate_options()` does
 *   when installing, never passes through `sanitize_option()`. The map assumes
 *   those install defaults agree with the sanitized type, which they do.
 * - `get_option()` itself, and the callbacks core hooks onto `pre_option_*` and
 *   `option_*`, can change the type further: `users_can_register` is a bool on
 *   Multisite, and `gmt_offset` is a float when a time zone is set. The map
 *   includes those.
 * - When the option does not exist, `get_option()` returns its default, which
 *   is `false` unless a second argument is passed. That type is added to the
 *   mapped one, after the `default_option_{$option}` filter. The defaults
 *   `register_setting()` filters in that way fit the mapped types.
 *
 * Plugins can return anything from the `pre_option_{$option}`, `option_{$option}`,
 * and `default_option_{$option}` filters, and can save anything through the
 * `sanitize_option_{$option}` filter. That is treated as a breach of contract, in
 * the same way that `ApplyFiltersDynamicFunctionReturnTypeExtension` trusts a
 * filter to return the type its hook documents. So is a call made while
 * `WP_SETUP_CONFIG` is defined, when `get_option()` returns `false` regardless of
 * the default.
 *
 * Options outside the map, and calls whose option name is not known, keep the
 * declared `mixed`.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\DynamicFunctionReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Resolves the return type of `get_option()` from the option name.
 */
class GetOptionDynamicFunctionReturnTypeExtension implements DynamicFunctionReturnTypeExtension {

	/**
	 * The type `get_option()` reads for each option core sanitizes, keyed by option name.
	 *
	 * Sourced from the `case` labels of `sanitize_option()`, together with the
	 * settings `register_initial_settings()` registers. `GetOptionDynamicFunctionReturnTypeExtensionTest`
	 * fails when either function gains an option that is neither listed here nor
	 * in {@see self::EXCLUDED_OPTIONS}.
	 *
	 * The type does not include the default returned for a missing option, which
	 * is added at the call.
	 *
	 * @var array<string, string>
	 */
	const READ_TYPES = array(
		// Sanitized with absint(). Read back as a decimal integer string once loaded from the database.
		'close_comments_days_old'    => 'int<0, max>|decimal-int-string',
		'comment_max_links'          => 'int<0, max>|decimal-int-string',
		'comments_per_page'          => 'int<0, max>|decimal-int-string',
		'default_category'           => 'int<0, max>|decimal-int-string',
		'default_email_category'     => 'int<0, max>|decimal-int-string',
		'default_link_category'      => 'int<0, max>|decimal-int-string',
		'large_size_h'               => 'int<0, max>|decimal-int-string',
		'large_size_w'               => 'int<0, max>|decimal-int-string',
		'mailserver_port'            => 'int<0, max>|decimal-int-string',
		'medium_large_size_h'        => 'int<0, max>|decimal-int-string',
		'medium_large_size_w'        => 'int<0, max>|decimal-int-string',
		'medium_size_h'              => 'int<0, max>|decimal-int-string',
		'medium_size_w'              => 'int<0, max>|decimal-int-string',
		'page_for_posts'             => 'int<0, max>|decimal-int-string',
		'page_on_front'              => 'int<0, max>|decimal-int-string',
		'rss_excerpt_length'         => 'int<0, max>|decimal-int-string',
		'site_icon'                  => 'int<0, max>|decimal-int-string',
		'start_of_week'              => 'int<0, max>|decimal-int-string',
		'thread_comments_depth'      => 'int<0, max>|decimal-int-string',
		'thumbnail_size_h'           => 'int<0, max>|decimal-int-string',
		'thumbnail_size_w'           => 'int<0, max>|decimal-int-string',

		// Sanitized with absint(), but users_can_register_signup_filter() replaces it with a bool on Multisite.
		'users_can_register'         => 'int<0, max>|decimal-int-string|bool',

		// Cast with (int), so -1 is kept, as is any value for blog_public.
		'blog_public'                => 'int|decimal-int-string',
		'posts_per_page'             => 'int|decimal-int-string',
		'posts_per_rss'              => 'int|decimal-int-string',

		// Not sanitized, but registered as an integer, and only written as one by core.
		'wp_page_for_privacy_policy' => 'int|decimal-int-string',

		// Sanitized to a string. wp_timezone_override_offset() returns a float from `pre_option_gmt_offset` when a time zone is set.
		'gmt_offset'                 => 'float|string',

		// Not sanitized, but registered as a boolean. Saved as '1' or '' by the settings screens, as a bool through the REST API, and installed as 1.
		'use_smilies'                => 'bool|int<0, 1>|\'0\'|\'1\'|\'\'',

		// Sanitized to, or registered as, a string.
		'admin_email'                => 'string',
		'blacklist_keys'             => 'string', // Deprecated alias of disallowed_keys, which get_option() reads instead.
		'blog_charset'               => 'string',
		'blogdescription'            => 'string',
		'blogname'                   => 'string',
		'category_base'              => 'string',
		'date_format'                => 'string',
		'default_comment_status'     => 'string',
		'default_ping_status'        => 'string',
		'default_post_format'        => 'string',
		'default_role'               => 'string',
		'disallowed_keys'            => 'string',
		'home'                       => 'string',
		'mailserver_login'           => 'string',
		'mailserver_pass'            => 'string',
		'mailserver_url'             => 'string',
		'moderation_keys'            => 'string',
		'new_admin_email'            => 'string',
		'permalink_structure'        => 'string',
		'ping_sites'                 => 'string',
		'show_on_front'              => 'string',
		'siteurl'                    => 'string',
		'tag_base'                   => 'string',
		'time_format'                => 'string',
		'timezone_string'            => 'string',
		'upload_path'                => 'string',
		'wp_random_base'             => 'string',
		'WPLANG'                     => 'string',
	);

	/**
	 * Options that `sanitize_option()` handles but that are deliberately left out of {@see self::READ_TYPES}.
	 *
	 * Each is a network option, read with `get_site_option()` rather than `get_option()`.
	 *
	 * @var list<string>
	 */
	const EXCLUDED_OPTIONS = array(
		'banned_email_domains',
		'fileupload_maxk',
		'illegal_names',
		'limited_email_domains',
	);

	/**
	 * Type string resolver.
	 *
	 * @var TypeStringResolver
	 */
	protected TypeStringResolver $typeStringResolver;

	/**
	 * Resolved read types, keyed by option name.
	 *
	 * @var array<string, Type>
	 */
	protected array $resolvedTypes = array();

	/**
	 * Constructor.
	 *
	 * @param TypeStringResolver $type_string_resolver Type string resolver.
	 */
	public function __construct( TypeStringResolver $type_string_resolver ) {
		$this->typeStringResolver = $type_string_resolver;
	}

	/**
	 * Determines whether this extension applies to the given function.
	 *
	 * @param FunctionReflection $functionReflection Function being analyzed.
	 * @return bool
	 */
	public function isFunctionSupported( FunctionReflection $functionReflection ): bool {
		return 'get_option' === $functionReflection->getName();
	}

	/**
	 * Resolves the return type of the `get_option()` call from the option name.
	 *
	 * @link https://developer.wordpress.org/reference/functions/get_option/
	 *
	 * @param FunctionReflection $functionReflection Function being analyzed.
	 * @param FuncCall           $functionCall       The function call node.
	 * @param Scope              $scope              Analysis scope.
	 * @return Type|null The type, or null to keep the declared `mixed`.
	 */
	public function getTypeFromFunctionCall( FunctionReflection $functionReflection, FuncCall $functionCall, Scope $scope ): ?Type {
		$option_arg  = null;
		$default_arg = null;
		foreach ( $functionCall->getArgs() as $position => $arg ) {
			if ( $arg->unpack ) {
				return null;
			}
			$name = null === $arg->name ? null : $arg->name->toString();
			if ( 'option' === $name || ( null === $name && 0 === $position ) ) {
				$option_arg = $arg;
			} elseif ( 'default_value' === $name || ( null === $name && 1 === $position ) ) {
				$default_arg = $arg;
			}
		}

		if ( ! $option_arg instanceof Arg ) {
			return null;
		}

		$option_names = $scope->getType( $option_arg->value )->getConstantStrings();
		if ( array() === $option_names ) {
			return null;
		}

		$types = array();
		foreach ( $option_names as $option_name ) {
			$type = $this->getReadType( $option_name->getValue() );
			if ( null === $type ) {
				return null;
			}
			$types[] = $type;
		}

		$types[] = $default_arg instanceof Arg
			? $scope->getType( $default_arg->value )
			: new ConstantBooleanType( false );

		return TypeCombinator::union( ...$types );
	}

	/**
	 * Gets the type `get_option()` reads for an option.
	 *
	 * @param string $option_name Option name.
	 * @return Type|null The type, or null when the option is not mapped.
	 */
	protected function getReadType( string $option_name ): ?Type {
		if ( ! isset( self::READ_TYPES[ $option_name ] ) ) {
			return null;
		}
		if ( ! isset( $this->resolvedTypes[ $option_name ] ) ) {
			$this->resolvedTypes[ $option_name ] = $this->typeStringResolver->resolve( self::READ_TYPES[ $option_name ] );
		}
		return $this->resolvedTypes[ $option_name ];
	}
}
