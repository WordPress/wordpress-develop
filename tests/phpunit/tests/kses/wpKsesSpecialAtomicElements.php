<?php
/**
 * Verifies parsing peculiarities through `wp_kses()` in contexts where the set of
 * special atomic elements may not parse as they normally would.
 *
 * When the start tag for these elements would be ignored by the tree-building stage
 * of HTML parsing, then they should never continue consuming input until the matching
 * closing tag.
 *
 * @see Tests_HtmlApi_WpHtmlProcessorSpecialAtomicElements
 *
 * @group kses
 *
 * @covers ::wp_kses
 */
class Tests_Kses_WpKsesSpecialAtomicElements extends WP_UnitTestCase {
	/**
	 * These are the special atomic elements whose contents are not DATA (HTML markup),
	 * but rather some other kind, e.g. RCDATA, SCRIPT DATA, etc.
	 *
	 * @var string[]
	 */
	const SPECIAL_ELEMENTS = array( 'iframe', 'noembed', 'noframes', 'script', 'style', 'textarea', 'title', 'xmp' );

	/**
	 * Contents of each special element, ending in a probe element carrying `id="probe"`.
	 *
	 * Where a browser ignores the special element’s start tag, these contents are markup: the
	 * end tags close any TEMPLATE elements opened before, and the probe reaches the document.
	 * Where a browser inserts the special element, they are its text. The character reference
	 * in the probe’s attribute is only decoded in RCDATA, as in TEXTAREA and TITLE elements.
	 *
	 * @var string
	 */
	const CONTENTS = '</template></template><noframes id="probe" title="&amp;"></noframes>';

	/**
	 * Markup following each special element, which a browser always parses as markup.
	 *
	 * Its NOFRAMES element lands where the probe would, had the special element been ignored,
	 * so finding it shows that a missing probe was read as the special element’s text.
	 *
	 * @var string
	 */
	const END = '</template></template><noframes id="end"></noframes>';

	/**
	 * Tags which `wp_kses()` should permit for the sake of these tests, without any of their
	 * attributes. If adding a new tag in any test cases, ensure that it’s also added to this
	 * list. SPAN is left out on purpose, so that `wp_kses()` removes it.
	 *
	 * @var array[]
	 */
	const ALLOWED_KSES_HTML = array(
		'body'     => array(),
		'caption'  => array(),
		'col'      => array(),
		'colgroup' => array(),
		'div'      => array(),
		'iframe'   => array(),
		'meta'     => array(),
		'noembed'  => array(),
		'noframes' => array(),
		'script'   => array(),
		'select'   => array(),
		'style'    => array(),
		'table'    => array(),
		'tbody'    => array(),
		'td'       => array(),
		'template' => array(),
		'textarea' => array(),
		'title'    => array(),
		'tr'       => array(),
		'xmp'      => array(),
	);

	/**
	 * Runs these tests with the HTML API-based parser in `wp_kses()`.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'wp_kses_force_legacy_parser', '__return_false' );
	}

	/**
	 * Ensures that `wp_kses()` reads what follows a special atomic element’s start tag as a
	 * browser does: as markup to sanitize where the browser ignores the start tag, and as the
	 * element’s text where it inserts the element.
	 *
	 * Finding the probe means that the special atomic element was ignored, whereas if the
	 * special atomic element was inserted, the probe will appear inside of it as its text.
	 *
	 * @requires PHP >= 8.4
	 *
	 * @dataProvider data_recognizes_special_atomic_elements_on_kses_output
	 *
	 * @param string $prefix   HTML leading to the special element.
	 * @param string $tag_name Name of the special element.
	 */
	public function test_recognizes_special_atomic_elements_on_kses_output( string $prefix, string $tag_name ) {
		$html     = "{$prefix}<{$tag_name}>" . self::CONTENTS . "</{$tag_name}>" . self::END;
		$document = DOM\HtmlDocument::createFromString( "<!DOCTYPE html><body>{$html}", LIBXML_NOERROR );

		$this->assertNotNull(
			$document->getElementById( 'end' ),
			'Failed to find the terminating HTML fragment in the raw HTML: check test setup.'
		);

		$without_special_atomic_element = wp_kses( $prefix . self::CONTENTS . self::END, self::ALLOWED_KSES_HTML );
		$this->assertSame(
			$prefix,
			substr( $without_special_atomic_element, 0, strlen( $prefix ) ),
			'Failed to preserve the HTML before the special atomic element start tag: check test setup.'
		);

		$this->assert_probe_is_sanitized_markup(
			$without_special_atomic_element,
			'Failed to identify the probe and end elements in the raw HTML without the special atomic element: check test setup.'
		);

		$sanitized = wp_kses( $html, self::ALLOWED_KSES_HTML );

		if ( null !== $document->getElementById( 'probe' ) ) {
			$this->assert_probe_is_sanitized_markup( $sanitized );
			return;
		}

		$element           = "<{$tag_name}>" . self::CONTENTS . "</{$tag_name}>";
		$sanitized_element = wp_kses( $element, self::ALLOWED_KSES_HTML );
		$expected_body     = DOM\HtmlDocument::createFromString( "<!DOCTYPE html><body>{$element}", LIBXML_NOERROR )->body;
		$sanitized_body    = DOM\HtmlDocument::createFromString( "<!DOCTYPE html><body>{$sanitized_element}", LIBXML_NOERROR )->body;

		$expected_content = $expected_body->firstChild->textContent;
		switch ( $tag_name ) {
			case 'iframe':
				$expected_content = '';
				break;

			case 'noembed':
			case 'noframes':
			case 'xmp':
				$expected_content = strtr(
					$expected_content,
					array(
						'<' => '⟨',
						'>' => '⟩',
					)
				);
				break;
		}

		$this->assertSame(
			array( $expected_body->childNodes->length, $expected_content ),
			array( $sanitized_body->childNodes->length, $sanitized_body->firstChild->textContent ),
			'Should have preserved the special atomic element and its text content when appearing by itself inside a BODY: check test setup.'
		);

		$this->assertStringContainsString(
			$sanitized_element,
			$sanitized,
			'Should have preserved the entire special atomic element with its inner text.'
		);
	}

	/**
	 * Data provider.
	 *
	 * The inputs here reach insertion modes where a special atomic element’s start tag
	 * might be ignored based on the surrounding context.
	 *
	 * @return array<non-empty-string, non-empty-string>
	 */
	public static function data_recognizes_special_atomic_elements_on_kses_output() {
		$modes = array(
			'in body'                                   => '',
			'in table'                                  => '<table>',
			'in table text'                             => '<table> ',
			'in caption'                                => '<table><caption>',
			'in column group'                           => '<table><colgroup>',
			'in column group, after COL'                => '<table><colgroup><col>',
			'in column group, in template'              => '<template><col>',
			'in table body'                             => '<table><tbody>',
			'in row'                                    => '<table><tr>',
			'in cell'                                   => '<table><tr><td>',
			// Formerly the "in select" and "in select in table" insertion modes, now removed.
			'in body, in SELECT'                        => '<select>',
			'in cell, in SELECT'                        => '<table><tr><td><select>',
			'in template'                               => '<template>',
			'after body'                                => '</body>',
			// Combinations which change how the contents of a TEMPLATE start.
			'TEMPLATE starting with whitespace and COL' => '<template> <col>',
			'TEMPLATE starting with META and COL'       => '<template><meta><col>',
			'TEMPLATE starting with DIV, then COL'      => '<template><div></div><col>',
			'TEMPLATE starting with COL, nested in a TEMPLATE' => '<template><template><col>',
			'TEMPLATE nested in a TEMPLATE starting with COL' => '<template><col><template>',
			'TEMPLATE starting with COL, after a nested TEMPLATE' => '<template><col><template></template>',
			'after a TEMPLATE starting with COL'        => '<template><col></template>',
		);

		$data = array();
		foreach ( $modes as $mode => $prefix ) {
			foreach ( self::SPECIAL_ELEMENTS as $tag_name ) {
				$data[ "{$mode}: {$tag_name}" ] = array( $prefix, $tag_name );
			}
		}

		return $data;
	}

	/**
	 * Ensures that `wp_kses()` parses based on the output HTML, not just the input HTML.
	 *
	 * In the input, a SPAN starts the contents of the TEMPLATE, so a browser inserts the
	 * special atomic element. SPAN is not allowed, so `wp_kses()` removes it, which leaves
	 * COL first in the output; this leaves the probe outside of the special atomic element
	 * and it needs to be sanitized (which is recognized by the removal of its attributes).
	 *
	 * @requires PHP >= 8.4
	 *
	 * @dataProvider data_sanitizes_what_follows_a_special_atomic_element_after_a_removed_tag
	 *
	 * @param string $tag_name Name of the special atomic element.
	 */
	public function test_sanitizes_what_follows_a_special_atomic_element_after_a_removed_tag( string $tag_name ) {
		$html     = "<template><span><col><{$tag_name}>" . self::CONTENTS . "</{$tag_name}>" . self::END;
		$document = DOM\HtmlDocument::createFromString( "<!DOCTYPE html><body>{$html}", LIBXML_NOERROR );

		$this->assertTrue(
			null === $document->getElementById( 'probe' ) && null !== $document->getElementById( 'end' ),
			'Should have recognized the probe as special atomic element content with the wrapping SPAN in place: check test setup.'
		);

		$sanitized = wp_kses( $html, self::ALLOWED_KSES_HTML );

		$this->assertStringStartsWith(
			'<template><col>',
			$sanitized,
			'Output should have started with the TEMPLATE > COL prefix: check test setup for removed SPAN.'
		);

		$this->assert_probe_is_sanitized_markup( $sanitized );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_sanitizes_what_follows_a_special_atomic_element_after_a_removed_tag() {
		$data = array();
		foreach ( self::SPECIAL_ELEMENTS as $tag_name ) {
			$data[ $tag_name ] = array( $tag_name );
		}

		return $data;
	}

	/**
	 * Asserts that a browser parses the probe in the output of wp_kses() as markup, outside
	 * of any special atomic element’s text, and that the probe has lost its ID.
	 *
	 * Without its ID, the probe is found as one of two NOFRAMES elements, along with the one
	 * which follows it. Had a special atomic element read the probe as text instead, the
	 * probe would be missing from the document, or would appear within that element’s text.
	 *
	 * @param string $sanitized Output of wp_kses().
	 * @param string $context   Optional. Context for the failure messages. Default empty.
	 */
	private function assert_probe_is_sanitized_markup( string $sanitized, string $context = '' ) {
		$document = DOM\HtmlDocument::createFromString( "<!DOCTYPE html><body>{$sanitized}", LIBXML_NOERROR );

		$this->assertSame(
			2,
			$document->getElementsByTagName( 'noframes' )->length,
			"{$context}Should have found the probe, and the NOFRAMES element after it, as markup when parsing the output: {$sanitized}"
		);

		foreach ( self::SPECIAL_ELEMENTS as $tag_name ) {
			foreach ( $document->getElementsByTagName( $tag_name ) as $element ) {
				$this->assertStringNotContainsString(
					'probe',
					$element->textContent,
					"{$context}Should have found the probe outside of any special atomic element’s text when parsing the output: {$sanitized}"
				);
			}
		}

		$this->assertNull(
			$document->getElementById( 'probe' ),
			"{$context}Should have found no probe element when parsing the output: {$sanitized}"
		);
	}
}
