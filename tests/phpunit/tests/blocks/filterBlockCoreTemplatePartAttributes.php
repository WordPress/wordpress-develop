<?php
/**
 * Tests for filter_block_core_template_part_attributes().
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 * @group kses
 *
 * @covers ::filter_block_core_template_part_attributes
 */
class Tests_Blocks_FilterBlockCoreTemplatePartAttributes extends WP_UnitTestCase {

	/**
	 * Tests that non-string `tagName` attribute values are sanitized to an empty string without fatal errors.
	 *
	 * @ticket 67271
	 *
	 * @dataProvider data_non_string_tag_name_values
	 *
	 * @param mixed $tag_name Non-string value passed as `tagName`.
	 */
	public function test_non_string_tag_name_returns_empty_string( $tag_name ) {
		$this->assertSame(
			'',
			filter_block_core_template_part_attributes( $tag_name, 'tagName', 'post' )
		);
	}

	/**
	 * Data provider for non-string `tagName` attribute values.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function data_non_string_tag_name_values() {
		return array(
			'associative array' => array( array( 'object' => 'value' ) ),
			'indexed array'     => array( array( 'div' ) ),
			'empty array'       => array( array() ),
			'integer'           => array( 123 ),
			'float'             => array( 1.5 ),
			'boolean true'      => array( true ),
			'boolean false'     => array( false ),
			'null'              => array( null ),
		);
	}

	/**
	 * Tests that allowed and disallowed string `tagName` values are filtered as expected.
	 *
	 * @ticket 67271
	 *
	 * @dataProvider data_string_tag_name_values
	 *
	 * @param string $tag_name The `tagName` attribute value.
	 * @param string $expected The expected sanitized value.
	 */
	public function test_string_tag_name_filtering( $tag_name, $expected ) {
		$this->assertSame(
			$expected,
			filter_block_core_template_part_attributes( $tag_name, 'tagName', 'post' )
		);
	}

	/**
	 * Data provider for string `tagName` attribute values.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function data_string_tag_name_values() {
		return array(
			'allowed header tag'    => array( 'header', 'header' ),
			'allowed div tag'       => array( 'div', 'div' ),
			'allowed section tag'   => array( 'section', 'section' ),
			'disallowed script tag' => array( 'script', '' ),
			'disallowed iframe tag' => array( 'iframe', '' ),
			'empty string'          => array( '', '' ),
		);
	}

	/**
	 * Tests that non-`tagName` attributes are returned unchanged regardless of type.
	 *
	 * @ticket 67271
	 *
	 * @dataProvider data_non_tag_name_attributes
	 *
	 * @param mixed      $attribute_value The attribute value.
	 * @param string|int $attribute_name  The attribute name.
	 */
	public function test_non_tag_name_attributes_returned_unchanged( $attribute_value, $attribute_name ) {
		$this->assertSame(
			$attribute_value,
			filter_block_core_template_part_attributes( $attribute_value, $attribute_name, 'post' )
		);
	}

	/**
	 * Data provider for non-`tagName` attributes.
	 *
	 * @return array<string, array{0: mixed, 1: string|int}>
	 */
	public static function data_non_tag_name_attributes() {
		return array(
			'slug string'       => array( 'header', 'slug' ),
			'layout array'      => array( array( 'type' => 'constrained' ), 'layout' ),
			'numeric array key' => array( 'value', 0 ),
			'null attribute'    => array( null, 'theme' ),
		);
	}

	/**
	 * Tests that a custom `$allowed_html` array is respected for `tagName`.
	 *
	 * @ticket 67271
	 */
	public function test_custom_allowed_html_array() {
		$allowed_html = array(
			'header' => array(),
		);

		$this->assertSame(
			'header',
			filter_block_core_template_part_attributes( 'header', 'tagName', $allowed_html ),
			'Allowed tag in custom allowed_html array should be preserved.'
		);
		$this->assertSame(
			'',
			filter_block_core_template_part_attributes( 'div', 'tagName', $allowed_html ),
			'Tag omitted from custom allowed_html array should be sanitized to empty string.'
		);
	}

	/**
	 * Tests that `filter_block_content()` safely sanitizes Template Part blocks with non-string `tagName` attributes.
	 *
	 * @ticket 67271
	 *
	 * @covers ::filter_block_content
	 * @covers ::filter_block_kses_value
	 *
	 * @dataProvider data_filter_block_content_template_part
	 *
	 * @param string $block_content The serialized block markup to filter.
	 * @param string $expected      The expected filtered block markup.
	 */
	public function test_filter_block_content_with_template_part_tag_name( $block_content, $expected ) {
		$this->assertSame(
			$expected,
			filter_block_content( $block_content, 'post' )
		);
	}

	/**
	 * Data provider for `filter_block_content()` with Template Part `tagName` attributes.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function data_filter_block_content_template_part() {
		return array(
			'object tagName'     => array(
				'<!-- wp:template-part {"tagName":{"object":"value"}} /-->',
				'<!-- wp:template-part {"tagName":""} /-->',
			),
			'array tagName'      => array(
				'<!-- wp:template-part {"tagName":["div"]} /-->',
				'<!-- wp:template-part {"tagName":""} /-->',
			),
			'float tagName'      => array(
				'<!-- wp:template-part {"tagName":1.5} /-->',
				'<!-- wp:template-part {"tagName":""} /-->',
			),
			'boolean tagName'    => array(
				'<!-- wp:template-part {"tagName":true} /-->',
				'<!-- wp:template-part {"tagName":""} /-->',
			),
			'disallowed tagName' => array(
				'<!-- wp:template-part {"tagName":"script","slug":"header"} /-->',
				'<!-- wp:template-part {"tagName":"","slug":"header"} /-->',
			),
			'allowed tagName'    => array(
				'<!-- wp:template-part {"tagName":"header","slug":"header"} /-->',
				'<!-- wp:template-part {"tagName":"header","slug":"header"} /-->',
			),
		);
	}
}
