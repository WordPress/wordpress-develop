<?php

/**
 * @group block-supports
 *
 * @covers ::wp_get_block_instance_class_name
 */
class Block_Supports_WpGetBlockInstanceClassName_Test extends WP_UnitTestCase {
	/**
	 * Tests that a block is numbered among identical blocks only, so its class
	 * name doesn't change when other blocks render before it.
	 *
	 * @ticket 66836
	 */
	public function test_get_block_instance_class_name() {
		$block = array( 'blockName' => 'core/group' );
		$other = array( 'blockName' => 'core/columns' );
		// A prefix only this test uses, so the counts start at 1.
		$prefix = 'instance-test--';
		$hash   = wp_unique_id_from_values( $block, $prefix );

		$this->assertSame( "$hash-1", wp_get_block_instance_class_name( $block, $prefix ) );
		$this->assertSame( "$hash-2", wp_get_block_instance_class_name( $block, $prefix ), 'An identical block should be numbered 2.' );
		$this->assertSame( wp_unique_id_from_values( $other, $prefix ) . '-1', wp_get_block_instance_class_name( $other, $prefix ), 'A different block should be numbered 1.' );
	}
}
