<?php

/**
 * Tests for filter_block_content().
 *
 * @group blocks
 *
 * @covers ::filter_block_content
 */
class Tests_Blocks_FilterBlockContent extends WP_UnitTestCase {

	/**
	 * Tests that a Template Part block's `tagName` attribute is replaced with an
	 * empty string when its value is an array.
	 *
	 * @ticket 67271
	 *
	 * @covers ::filter_block_core_template_part_attributes
	 */
	public function test_template_part_array_tag_name_is_replaced_with_empty_string(): void {
		$this->assertSame(
			'<!-- wp:template-part {"tagName":""} /-->',
			filter_block_content( '<!-- wp:template-part {"tagName":{"object":"value"}} /-->', 'post' )
		);
	}
}
