<?php
/**
 * A class with a readonly property. Requires PHP 8.1 or later.
 */
class WP_Tests_Readonly_Property_Object {

	public readonly string $readonly;

	public $writable;

	public function __construct( $readonly, $writable ) {
		$this->readonly = $readonly;
		$this->writable = $writable;
	}
}
