<?php
/**
 * Tests for HookCallbackRule.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan\Tests;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use WordPress\PHPStan\HookCallbackRule;

/**
 * @extends RuleTestCase<HookCallbackRule>
 */
final class HookCallbackRuleTest extends RuleTestCase {

	/**
	 * Returns the rule under test.
	 *
	 * @return HookCallbackRule
	 */
	protected function getRule(): Rule {
		return new HookCallbackRule( self::getContainer()->getByType( ReflectionProvider::class ) );
	}

	/**
	 * Returns the configuration the extension tests share.
	 *
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array {
		return array( __DIR__ . '/tests.neon' );
	}

	/**
	 * Tests that the action return check is left out and the other checks are kept.
	 */
	public function test_rule(): void {
		$this->analyse(
			array( __DIR__ . '/data/hook-callback.php' ),
			array(
				array( 'Filter callback return statement is missing.', 12 ),
				array( 'Callback expects 2 parameters, $accepted_args is set to 1.', 15 ),
				array( 'Callback expects 1 parameter, $accepted_args is set to 2.', 16 ),
				array( 'Callback expects 1 parameter, $accepted_args is set to 2.', 17 ),
			)
		);
	}
}
