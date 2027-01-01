<?php
/**
 * Verifies HTML API parsing when the set of special atomic elements are only conditionally
 * recognized, ensuring that what follows is parsed as markup and not as the ignored content.
 *
 * Covers: IFRAME, NOEMBED, NOFRAMES, SCRIPT, STYLE, TEXTAREA, TITLE, and XMP.
 *
 * The special atomic elements all have a special form of content that is parsed with a
 * different tokenization than normal markup. The Tag Processor automatically consumes
 * this input to present the entire element as if it were a single void element containing
 * text content.
 *
 * However, it’s only in the tree-building stage of parsing where the tokenizer switches
 * into these different modes. The Tag Processor must be instructed before parsing whether
 * to ignore the start tag for these special atomic elements (and switch into their associated
 * tokenizing modes), or to ignore them and stay in the current mode.
 *
 * @package WordPress
 * @subpackage HTML-API
 *
 * @since 7.2.0
 *
 * @group html-api
 *
 * @coversDefaultClass WP_HTML_Processor
 */
class Tests_HtmlApi_WpHtmlProcessorSpecialAtomicElements extends WP_UnitTestCase {
	/**
	 * Elements whose start tag, once inserted, switches the tokenizer out of the data state.
	 *
	 * @var string[]
	 */
	const SPECIAL_ELEMENTS = array( 'IFRAME', 'NOEMBED', 'NOFRAMES', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'XMP' );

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
	 * Verifies that the HTML Processor agrees with DOM\HTMLDocument on whether a special element
	 * is inserted, and whether what follows its start tag is parsed as text or markup.
	 *
	 * Finding the probe means that the special atomic element was ignored, whereas if the
	 * special atomic element was inserted, the probe will appear inside of it as its text.
	 *
	 * @covers ::next_token
	 *
	 * @requires PHP >= 8.4
	 *
	 * @dataProvider data_ignored_special_atomic_elements_do_not_mask_following_markup
	 *
	 * @param string $prefix   HTML leading to the special element.
	 * @param string $tag_name Name of the special element.
	 */
	public function test_ignored_special_atomic_elements_do_not_mask_following_markup( string $prefix, string $tag_name ) {
		$this->assertSame(
			array(
				'special elements' => 0,
				'probes'           => 1,
				'ends'             => 1,
				'text'             => null,
			),
			$this->find_marked_elements( $prefix . self::CONTENTS . self::END, $tag_name ),
			'Failed to find the probe and end elements in the raw HTML without the special atomic element: check test setup.'
		);

		$tag      = strtolower( $tag_name );
		$html     = "{$prefix}<{$tag}>" . self::CONTENTS . "</{$tag}>" . self::END;
		$document = DOM\HtmlDocument::createFromString( $html, LIBXML_NOERROR );

		$this->assertNotNull(
			$document->getElementById( 'end' ),
			'Failed to find the terminating HTML fragment in the raw HTML: check test setup.'
		);

		if ( null !== $document->getElementById( 'probe' ) ) {
			$expected = array(
				'special elements' => 0,
				'probes'           => 1,
				'ends'             => 1,
				'text'             => null,
			);
		} else {
			$without_wrapper = DOM\HtmlDocument::createFromString( "<!DOCTYPE html><body><{$tag}>" . self::CONTENTS . "</{$tag}>", LIBXML_NOERROR );
			$expected        = array(
				'special elements' => 1,
				'probes'           => 0,
				'ends'             => 1,
				'text'             => $without_wrapper->body->firstChild->textContent,
			);
		}

		$this->assertSame(
			$expected,
			$this->find_marked_elements( $html, $tag_name ),
			'Should have recognized the special atomic elements, the probe elements, and the terminating HTML as DOM\HTMLDocument does.'
		);
	}

	/**
	 * Data provider.
	 *
	 * The inputs here reach insertion modes where a special atomic element’s start tag
	 * might be ignored based on its surrounding context.
	 *
	 * @return array<non-empty-string, non-empty-string>
	 */
	public static function data_ignored_special_atomic_elements_do_not_mask_following_markup() {
		$modes = array(
			'initial'                                   => '',
			'before html'                               => '<!DOCTYPE html>',
			'before head'                               => '<html>',
			'in head'                                   => '<head>',
			'in head noscript'                          => '<head><noscript>',
			'after head'                                => '<head></head>',
			'in body'                                   => '<body>',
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
			'after body'                                => '<body></body>',
			'in frameset'                               => '<frameset>',
			'after frameset'                            => '<frameset></frameset>',
			'after after body'                          => '<body></body></html>',
			'after after frameset'                      => '<frameset></frameset></html>',
			// Combinations which change how the contents of a TEMPLATE start, or whether a FRAMESET is inserted.
			'TEMPLATE starting with whitespace and COL' => '<template> <col>',
			'TEMPLATE starting with META and COL'       => '<template><meta><col>',
			'TEMPLATE starting with SPAN and COL'       => '<template><span><col>',
			'TEMPLATE starting with DIV, then COL'      => '<template><div></div><col>',
			'TEMPLATE starting with COL, nested in a TEMPLATE' => '<template><template><col>',
			'TEMPLATE nested in a TEMPLATE starting with COL' => '<template><col><template>',
			'TEMPLATE starting with COL, after a nested TEMPLATE' => '<template><col><template></template>',
			'after a TEMPLATE starting with COL'        => '<template><col></template>',
			'TEMPLATE starting with COL, then FRAMESET' => '<template><col><frameset>',
			'FRAMESET, then TEMPLATE starting with COL' => '<frameset><template><col>',
			'BODY, then an ignored FRAMESET'            => '<body><frameset>',
			'BODY, then an ignored FRAMESET and a TEMPLATE starting with COL' => '<body><frameset><template><col>',
		);

		$data = array();
		foreach ( $modes as $mode => $prefix ) {
			foreach ( self::SPECIAL_ELEMENTS as $tag_name ) {
				$data[ "{$mode}: " . strtolower( $tag_name ) ] = array( $prefix, $tag_name );
			}
		}

		return $data;
	}

	/**
	 * Counts the special element, the probe, and the NOFRAMES element following them, as the
	 * HTML Processor parses the given HTML, skipping the test where it cannot.
	 *
	 * @param string $html     Input HTML.
	 * @param string $tag_name Name of the special element.
	 * @return array Counts of each, and the text of the special element, if found.
	 */
	private function find_marked_elements( string $html, string $tag_name ): array {
		$processor = WP_HTML_Processor::create_full_parser( $html );
		$found     = array(
			'special elements' => 0,
			'probes'           => 0,
			'ends'             => 0,
			'text'             => null,
		);

		while ( $processor->next_tag() ) {
			$id = $processor->get_attribute( 'id' );
			if ( 'probe' === $id ) {
				++$found['probes'];
			} elseif ( 'end' === $id ) {
				++$found['ends'];
			} elseif ( $tag_name === $processor->get_tag() ) {
				++$found['special elements'];
				$found['text'] = $processor->get_modifiable_text();
			}
		}

		$exception = $processor->get_unsupported_exception();
		if ( null !== $exception ) {
			$this->markTestSkipped( "Unsupported markup: {$exception->getMessage()}" );
		}

		return $found;
	}
}
