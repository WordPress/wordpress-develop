<?php
/**
 * PHPStan rule checking the callback registered with add_action() or add_filter().
 *
 * This is szepeviktor/phpstan-wordpress's HookCallbackRule without its check that
 * an action callback returns nothing. That check is sound advice for a plugin,
 * where a function returning a value is likely a filter callback registered on the
 * wrong function, but core registers functions that happen to return a value on
 * actions as a matter of course: `wp_save_post_revision()` on `post_updated`,
 * `redirect_canonical()` on `template_redirect`, `print_head_scripts()` on
 * `admin_print_scripts`. WordPress discards an action callback's return value, so
 * none of those registrations is a defect, and giving each function a `void`
 * return type to satisfy the check would change public API.
 *
 * The rule's other checks are kept: that `$accepted_args` agrees with the
 * parameters the callback declares, and that a filter callback returns a value.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PHPStan\Type\Type;
use SzepeViktor\PHPStan\WordPress\HookCallbackRule as BaseHookCallbackRule;

/**
 * Reports hook callbacks registered with the wrong `$accepted_args`, and filter
 * callbacks that return nothing.
 */
final class HookCallbackRule extends BaseHookCallbackRule {

	/**
	 * Accepts any return type from an action callback, whose return value
	 * WordPress discards.
	 *
	 * @param Type $returnType The callback's return type.
	 */
	protected function validateActionReturnType( Type $returnType ): void {}
}
