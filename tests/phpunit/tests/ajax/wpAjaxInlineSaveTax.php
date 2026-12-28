<?php
/**
 * Admin Ajax functions to be tested.
 */
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

/**
 * Testing the Ajax handler for Quick Editing a taxonomy term.
 *
 * @group ajax
 * @group taxonomy
 *
 * @covers ::wp_ajax_inline_save_tax
 */
class Tests_Ajax_wpAjaxInlineSaveTax extends WP_Ajax_UnitTestCase {

	/**
	 * Tests that Quick Editing a term preserves backslashes in its description.
	 *
	 * @ticket 67176
	 */
	public function test_inline_save_tax_preserves_backslashes_in_description(): void {
		$this->_setRole( 'administrator' );

		$description = 'path\\to\\folder and \\\\server\\share';
		$term        = self::factory()->category->create_and_get(
			array(
				'name'        => 'Backslash Test',
				'description' => wp_slash( $description ),
			)
		);

		$this->assertInstanceOf( WP_Term::class, $term );
		$this->assertSame( $description, $term->description );

		$_POST = wp_slash(
			array(
				'_inline_edit' => wp_create_nonce( 'taxinlineeditnonce' ),
				'tax_type'     => 'cat',
				'tax_ID'       => (string) $term->term_id,
				'taxonomy'     => 'category',
				'name'         => 'Backslash Test Updated',
				'slug'         => 'backslash-test-updated',
			)
		);

		try {
			$this->_handleAjax( 'inline-save-tax' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$updated_term = get_term( $term->term_id, 'category' );
		$this->assertInstanceOf( WP_Term::class, $updated_term );
		$this->assertSame( 'Backslash Test Updated', $updated_term->name );
		$this->assertSame( $description, $updated_term->description );
	}
}
