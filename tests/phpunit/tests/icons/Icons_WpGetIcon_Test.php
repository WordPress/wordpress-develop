<?php
/**
 * Unit tests covering the wp_get_icon() function.
 *
 * @package WordPress
 * @subpackage Icons
 * @since 7.1.0
 *
 * @group icons
 *
 * @covers ::wp_get_icon
 */
class Icons_WpGetIcon_Test extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		/*
		 * Other suites reset the icon registries, wiping collections and icons that
		 * `init` only registers once. Re-register them when missing so order-dependent
		 * tests pass.
		 */
		if ( ! WP_Icon_Collections_Registry::get_instance()->is_registered( 'core' ) ) {
			_wp_register_default_icon_collections();
		}
		if ( ! WP_Icons_Registry::get_instance()->is_registered( 'core/plus' ) ) {
			_wp_register_default_icons();
		}
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_returns_svg_for_known_icon() {
		$output = wp_get_icon( 'core/plus' );
		$this->assertStringStartsWith( '<svg ', $output );
		$this->assertStringContainsString( '</svg>', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_returns_empty_string_for_unknown_icon() {
		$output = wp_get_icon( 'this-icon-does-not-exist' );
		$this->assertSame( '', $output );
	}

	/**
	 * @ticket 64847
	 * @ticket 66338
	 */
	public function test_wp_get_icon_default_attributes() {
		$output = wp_get_icon( 'core/plus' );
		$this->assertStringContainsStringIgnoringCase( 'viewbox="0 0 24 24"', $output );
		$this->assertStringContainsString( 'width="24"', $output );
		$this->assertStringContainsString( 'height="24"', $output );
		$this->assertStringContainsString( 'aria-hidden="true"', $output );
		$this->assertStringContainsString( 'focusable="false"', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_custom_size() {
		$output = wp_get_icon( 'core/plus', array( 'size' => 32 ) );
		$this->assertStringContainsString( 'width="32"', $output );
		$this->assertStringContainsString( 'height="32"', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_size_null_leaves_dimensions_untouched() {
		$output    = wp_get_icon( 'core/plus', array( 'size' => null ) );
		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'svg' ) );
		$this->assertNull( $processor->get_attribute( 'width' ) );
		$this->assertNull( $processor->get_attribute( 'height' ) );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_size_zero_outputs_zero_dimensions() {
		$output = wp_get_icon( 'core/plus', array( 'size' => 0 ) );
		$this->assertStringContainsString( 'width="0"', $output );
		$this->assertStringContainsString( 'height="0"', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_custom_class() {
		$output = wp_get_icon( 'core/plus', array( 'class' => 'my-button-icon' ) );
		$this->assertStringContainsString( 'class="my-button-icon"', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_multiple_classes() {
		$output = wp_get_icon( 'core/plus', array( 'class' => 'foo bar baz' ) );
		$this->assertStringContainsString( 'class="foo bar baz"', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_with_label() {
		$output = wp_get_icon( 'core/plus', array( 'label' => 'Add item' ) );
		$this->assertStringContainsString( 'role="img"', $output );
		$this->assertStringContainsString( 'aria-label="Add item"', $output );
		$this->assertStringNotContainsString( 'aria-hidden', $output );
		$this->assertStringNotContainsString( 'focusable', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_without_label_is_hidden() {
		$output = wp_get_icon( 'core/plus' );
		$this->assertStringContainsString( 'aria-hidden="true"', $output );
		$this->assertStringContainsString( 'focusable="false"', $output );
		$this->assertStringNotContainsString( 'role="img"', $output );
		$this->assertStringNotContainsString( 'aria-label', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_contains_svg_content() {
		$output = wp_get_icon( 'core/plus' );
		$this->assertStringContainsString( '<path ', $output );
	}

	/**
	 * @ticket 64847
	 */
	public function test_wp_get_icon_escapes_attributes() {
		$output = wp_get_icon( 'core/plus', array( 'class' => '"><script>alert(1)</script>' ) );
		$this->assertStringNotContainsString( '<script>', $output );
	}

	public function test_zero_is_a_class_name(): void {
		$output = wp_get_icon( 'core/plus', array( 'class' => '0' ) );
		$this->assertStringContainsString( 'class="0"', $output );
	}

	public function test_zero_is_an_accessible_label(): void {
		$output = wp_get_icon( 'core/plus', array( 'label' => '0' ) );
		$this->assertStringContainsString( 'aria-label="0"', $output );
		$this->assertStringContainsString( 'role="img"', $output );
		$this->assertStringNotContainsString( 'aria-hidden', $output );
		$this->assertStringNotContainsString( 'focusable', $output );
	}
}
