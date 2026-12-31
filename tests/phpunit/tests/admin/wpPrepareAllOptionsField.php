<?php
/**
 * Tests for _wp_prepare_all_options_field().
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group option
 *
 * @covers ::_wp_prepare_all_options_field
 */
class Tests_Admin_wpPrepareAllOptionsField extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/options.php';
	}

	/**
	 * Tests that options whose names contain characters rewritten by PHP in POST keys
	 * or the `page_options` comma delimiter are disabled while preserving their display value.
	 *
	 * @ticket 66864
	 *
	 * @dataProvider data_uneditable_option_names
	 *
	 * @param string $option_name  Option name.
	 * @param string $option_value Stored option value.
	 * @param string $expected_val Expected display value.
	 */
	public function test_disables_options_with_unsafe_post_field_names( $option_name, $option_value, $expected_val ) {
		$option = (object) array(
			'option_name'  => $option_name,
			'option_value' => $option_value,
		);

		$result = _wp_prepare_all_options_field( $option );

		$this->assertTrue(
			$result['disabled'],
			"Option '{$option_name}' should be disabled on the All Settings screen."
		);
		$this->assertSame(
			$expected_val,
			$result['value'],
			"Option '{$option_name}' should preserve its display value."
		);
	}

	/**
	 * Data provider for test_disables_options_with_unsafe_post_field_names().
	 *
	 * @return array[]
	 */
	public static function data_uneditable_option_names() {
		return array(
			'dot in name'              => array( 'test.dot', 'ciao', 'ciao' ),
			'multiple dots in name'    => array( 'litespeed.conf.cache', '1', '1' ),
			'space in name'            => array( 'test space', 'hello', 'hello' ),
			'leading space in name'    => array( ' leading_space', 'hello', 'hello' ),
			'tab in name'              => array( "test\ttab", 'hello', 'hello' ),
			'open bracket in name'     => array( 'test[0]', 'bracketed', 'bracketed' ),
			'comma in name'            => array( 'test,comma', 'delimited', 'delimited' ),
			'dot with serialized str'  => array( 'test.serialized', serialize( 'ciao' ), 'ciao' ),
			'dot with multiline value' => array( 'litespeed.conf.rules', "line 1\nline 2", "line 1\nline 2" ),
		);
	}

	/**
	 * Tests that standard editable option names remain enabled.
	 *
	 * @ticket 66864
	 *
	 * @dataProvider data_editable_option_names
	 *
	 * @param string $option_name  Option name.
	 * @param string $option_value Stored option value.
	 * @param string $expected_val Expected display value.
	 */
	public function test_allows_options_with_safe_post_field_names( $option_name, $option_value, $expected_val ) {
		$option = (object) array(
			'option_name'  => $option_name,
			'option_value' => $option_value,
		);

		$result = _wp_prepare_all_options_field( $option );

		$this->assertFalse(
			$result['disabled'],
			"Option '{$option_name}' should remain editable on the All Settings screen."
		);
		$this->assertSame(
			$expected_val,
			$result['value'],
			"Option '{$option_name}' should return its expected display value."
		);
	}

	/**
	 * Data provider for test_allows_options_with_safe_post_field_names().
	 *
	 * @return array[]
	 */
	public static function data_editable_option_names() {
		return array(
			'underscore in name'      => array( 'test_nodot', 'ciao', 'ciao' ),
			'hyphen in name'          => array( 'test-dash', 'hello', 'hello' ),
			'plain name'              => array( 'blogname', 'My Site', 'My Site' ),
			'serialized string value' => array( 'test_serialized_str', serialize( 'ciao' ), 'ciao' ),
			'multiline value'         => array( 'test_multiline', "line 1\nline 2", "line 1\nline 2" ),
		);
	}

	/**
	 * Tests that serialized non-string options are disabled and show SERIALIZED DATA.
	 *
	 * @ticket 66864
	 */
	public function test_disables_serialized_array_options() {
		$option = (object) array(
			'option_name'  => 'test_serialized_array',
			'option_value' => serialize( array( 'a' => 1 ) ),
		);

		$result = _wp_prepare_all_options_field( $option );

		$this->assertTrue(
			$result['disabled'],
			'Serialized non-string options should be disabled.'
		);
		$this->assertSame(
			'SERIALIZED DATA',
			$result['value'],
			'Serialized non-string options should display the SERIALIZED DATA placeholder.'
		);
	}

	/**
	 * Tests that connector API key options are masked and disabled.
	 *
	 * @ticket 66864
	 */
	public function test_masks_and_disables_connector_api_key_options() {
		$option = (object) array(
			'option_name'  => 'connectors_openai_api_key',
			'option_value' => 'sk-1234567890abcdef',
		);

		$result = _wp_prepare_all_options_field( $option );

		$this->assertTrue(
			$result['disabled'],
			'Connector API key options should be disabled.'
		);
		$this->assertSame(
			_wp_connectors_mask_api_key( 'sk-1234567890abcdef' ),
			$result['value'],
			'Connector API key options should be masked.'
		);
	}
}
