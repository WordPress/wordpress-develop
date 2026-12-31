<?php

/**
 * Tests for wp_normalize_html_unicode().
 *
 * @group formatting
 *
 * @covers ::wp_normalize_html_unicode
 */
class Tests_Formatting_WpNormalizeHtmlUnicode extends WP_UnitTestCase {

	/**
	 * Tests that text is normalized to NFC.
	 *
	 * @ticket 66093
	 *
	 * @requires extension intl
	 *
	 * @dataProvider data_normalizes_text
	 *
	 * @param string $html     HTML to normalize.
	 * @param string $expected Expected normalized HTML.
	 */
	public function test_normalizes_text( string $html, string $expected ) {
		$this->assertSame( $expected, wp_normalize_html_unicode( $html ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_normalizes_text() {
		// "Anaïs" with the "ï" decomposed into "i" and U+0308 COMBINING DIAERESIS.
		$decomposed = "Ana\u{0069}\u{0308}s";
		$composed   = "Ana\u{00EF}s";

		return array(
			'text node'                => array(
				"<p>{$decomposed}</p>",
				"<p>{$composed}</p>",
			),
			'several text nodes'       => array(
				"<h1>{$decomposed}</h1><p>Hello <em>{$decomposed}</em></p>",
				"<h1>{$composed}</h1><p>Hello <em>{$composed}</em></p>",
			),
			'attribute value'          => array(
				"<img src=\"a.jpg\" alt=\"{$decomposed}\">",
				"<img src=\"a.jpg\" alt=\"{$composed}\">",
			),
			'title element'            => array(
				"<title>{$decomposed}</title>",
				"<title>{$composed}</title>",
			),
			'full document'            => array(
				"<!DOCTYPE html>\n<html lang=\"fr\"><head><title>{$decomposed}</title></head><body><p title=\"{$decomposed}\">{$decomposed}</p></body></html>",
				"<!DOCTYPE html>\n<html lang=\"fr\"><head><title>{$composed}</title></head><body><p title=\"{$composed}\">{$composed}</p></body></html>",
			),
			'only changed text varies' => array(
				"<p>&copy; 2026 &amp; {$composed}</p><p>{$decomposed}</p>",
				"<p>&copy; 2026 &amp; {$composed}</p><p>{$composed}</p>",
			),
		);
	}

	/**
	 * Tests that HTML is returned unchanged when there is nothing to normalize
	 * or when normalizing would change more than the text.
	 *
	 * @ticket 66093
	 *
	 * @requires extension intl
	 *
	 * @dataProvider data_leaves_html_unchanged
	 *
	 * @param string $html HTML which should be returned unchanged.
	 */
	public function test_leaves_html_unchanged( string $html ) {
		$this->assertSame( $html, wp_normalize_html_unicode( $html ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_leaves_html_unchanged() {
		$decomposed = "Ana\u{0069}\u{0308}s";

		return array(
			'empty string'                        => array( '' ),
			'ASCII only'                          => array( '<p class="greeting">Hello, world!</p>' ),
			'already NFC'                         => array( "<p>Ana\u{00EF}s</p>" ),
			/*
			 * Normalizing the raw markup would compose ">" and U+0338 COMBINING LONG SOLIDUS
			 * OVERLAY into U+226F NOT GREATER-THAN, breaking the P tag.
			 */
			'combining character after tag'       => array( "<p>\u{0338} is an overlay</p>" ),
			'combining character after attribute' => array( "<p title=\"x\">\u{0338}</p>" ),
			'script contents'                     => array( "<script>var name = \"{$decomposed}\";</script>" ),
			'style contents'                      => array( "<style>p::before { content: \"{$decomposed}\"; }</style>" ),
			'textarea contents'                   => array( "<textarea name=\"bio\">{$decomposed}</textarea>" ),
			'invalid UTF-8'                       => array( "<p>{$decomposed}\xFF</p>" ),
		);
	}

	/**
	 * Tests that HTML is returned unchanged when the site does not use UTF-8.
	 *
	 * @ticket 66093
	 *
	 * @requires extension intl
	 */
	public function test_leaves_html_unchanged_when_site_is_not_utf8() {
		update_option( 'blog_charset', 'ISO-8859-1' );

		$html = "<p>Ana\u{0069}\u{0308}s</p>";
		$this->assertSame( $html, wp_normalize_html_unicode( $html ) );
	}
}
