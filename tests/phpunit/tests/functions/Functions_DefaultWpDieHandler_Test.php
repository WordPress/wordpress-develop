<?php

/**
 * Tests for the _default_wp_die_handler() function.
 *
 * @group functions
 *
 * @covers ::_default_wp_die_handler
 */
class Functions_DefaultWpDieHandler_Test extends WP_UnitTestCase {

	/**
	 * Gets the error page printed by the default handler.
	 *
	 * @param array $args Arguments for the handler.
	 * @return string Error page markup.
	 */
	private function get_error_page( $args = array() ) {
		$args['exit'] = false;

		return get_echo( '_default_wp_die_handler', array( 'Something went wrong.', 'Error', $args ) );
	}

	/**
	 * The back link must work under a Content Security Policy that disallows 'unsafe-inline'.
	 *
	 * @ticket 51407
	 */
	public function test_back_link_script_can_carry_a_nonce() {
		add_filter(
			'wp_inline_script_attributes',
			static function ( $attributes ) {
				$attributes['nonce'] = 'abc123';
				return $attributes;
			}
		);

		$html      = $this->get_error_page( array( 'back_link' => true ) );
		$processor = new WP_HTML_Tag_Processor( $html );
		$scripts   = 0;

		while ( $processor->next_tag() ) {
			$href = $processor->get_attribute( 'href' );
			if ( is_string( $href ) ) {
				$this->assertStringStartsNotWith( 'javascript:', $href, 'A link has a javascript: URL.' );
			}

			$this->assertEmpty(
				$processor->get_attribute_names_with_prefix( 'on' ),
				'A ' . $processor->get_tag() . ' element has an inline event handler.'
			);

			if ( 'SCRIPT' === $processor->get_tag() ) {
				++$scripts;
				$this->assertSame( 'abc123', $processor->get_attribute( 'nonce' ), 'The script has no nonce.' );
				$this->assertStringContainsString( 'history.back()', $processor->get_modifiable_text() );
			}
		}

		$this->assertSame( 1, $scripts, 'There should be one script on the page.' );
		// The script finds the link through its previous sibling.
		$this->assertMatchesRegularExpression( '#<p><a href=\'\#\'>&laquo; Back</a></p>\s*<script#', $html );
	}

	/**
	 * @ticket 51407
	 */
	public function test_no_back_link_or_script_by_default() {
		$html = $this->get_error_page();

		$this->assertStringContainsString( 'Something went wrong.', $html );
		$this->assertStringNotContainsString( '&laquo; Back', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}
}
