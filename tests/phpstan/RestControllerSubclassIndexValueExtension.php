<?php
/**
 * Result cache value for the subclasses that RestControllerSubclassIndex finds.
 *
 * The types RestRequestParamExpressionTypeResolverExtension gives in a REST
 * controller depend on its subclasses, which PHPStan does not track, since the
 * controller does not refer to them. The extension declares a dependency on this
 * value, so that the controller is analyzed again when a subclass is added or
 * removed. A change to a subclass already found is tracked as a dependency on its
 * file instead.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;

/**
 * Gives the hash of the subclass index.
 */
final class RestControllerSubclassIndexValueExtension implements ResultCacheValueExtension {

	/**
	 * The one key there is.
	 */
	public const KEY = 'index';

	/**
	 * Subclass index.
	 *
	 * @var RestControllerSubclassIndex
	 */
	private RestControllerSubclassIndex $index;

	/**
	 * Constructor.
	 *
	 * @param RestControllerSubclassIndex $index Subclass index.
	 */
	public function __construct( RestControllerSubclassIndex $index ) {
		$this->index = $index;
	}

	/**
	 * Gets the current value.
	 *
	 * @param string $key The key.
	 * @return string
	 */
	public function getValue( string $key ): string {
		return $this->index->getHash();
	}

	/**
	 * Gets the key as the result cache stores it.
	 *
	 * @param string $key The key.
	 * @return string
	 */
	public function keyToResultCache( string $key ): string {
		return $key;
	}

	/**
	 * Gets the key back from the result cache.
	 *
	 * @param string $stored_key The stored key.
	 * @return string
	 */
	public function keyFromResultCache( string $stored_key ): string {
		return $stored_key;
	}
}
