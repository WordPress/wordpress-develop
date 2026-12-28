<?php
/**
 * Unit tests covering WP_HTML_Tag_Processor modifiable text functionality.
 *
 * @package WordPress
 * @subpackage HTML-API
 * @group html-api
 *
 * @coversDefaultClass WP_HTML_Tag_Processor
 */
class Tests_HtmlApi_WpHtmlTagProcessorModifiableText extends WP_UnitTestCase {
	/**
	 * Ensures that calls to `get_modifiable_text()` don't change the
	 * parser state in a way that would corrupt repeated calls.
	 *
	 * @ticket 61576
	 */
	public function test_get_modifiable_text_is_idempotent() {
		$processor = new WP_HTML_Tag_Processor( "<pre>\nFirst newline ignored.</pre>" );

		// Find the text node in the middle.
		while ( '#text' !== $processor->get_token_name() && $processor->next_token() ) {
			continue;
		}

		$this->assertSame(
			'#text',
			$processor->get_token_name(),
			'Failed to find text node under test: check test setup.'
		);

		// The count of 5 isn't important; but calling this multiple times is.
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame(
				'First newline ignored.',
				$processor->get_modifiable_text(),
				'Should have returned the same modifiable text regardless of how many times it was called.'
			);
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_get_modifiable_text_replacements() {
		return array(
			'shorter'     => array( 'just some text', 'shorter text' ),
			'same length' => array( 'just some text', 'different text' ),
			'longer'      => array( 'just some text', 'a bit longer text' ),
		);
	}

	/**
	 * Ensures that `get_modifiable_text()` reads enqueued updates when read
	 * from after writing; guarantees consistency through writes.
	 *
	 * @ticket 61617
	 * @ticket 62241
	 *
	 * @dataProvider data_get_modifiable_text_replacements
	 *
	 * @param string $initial     Initial text.
	 * @param string $replacement Replacement text.
	 */
	public function test_get_modifiable_text_is_consistent_after_writes( $initial, $replacement ) {
		$processor = new WP_HTML_Tag_Processor( $initial );
		$processor->next_token();

		$this->assertSame(
			'#text',
			$processor->get_token_name(),
			"Should have found text node but found '{$processor->get_token_name()}' instead: check test setup."
		);

		$this->assertSame(
			$initial,
			$processor->get_modifiable_text(),
			'Should have found initial test text: check test setup.'
		);

		$processor->set_modifiable_text( $replacement );
		$this->assertSame(
			$replacement,
			$processor->get_modifiable_text(),
			'Should have found enqueued updated text.'
		);
		$this->assertSame(
			$replacement,
			$processor->get_updated_html(),
			'Should match updated HTML.'
		);
		$this->assertSame(
			$replacement,
			$processor->get_modifiable_text(),
			'Should have found updated text.'
		);
	}

	/**
	 * Ensures that `get_modifiable_text()` reads enqueued updates when read from
	 * after writing; guarantees consistency through writes after closed tag element.
	 *
	 * @ticket 62241
	 *
	 * @dataProvider data_get_modifiable_text_replacements
	 *
	 * @param string $initial     Initial text.
	 * @param string $replacement Replacement text.
	 */
	public function test_get_modifiable_text_is_consistent_after_writes_when_text_after_closed_tag_element( $initial, $replacement ) {
		$html_before = '<p>some content</p>';
		$processor   = new WP_HTML_Tag_Processor( $html_before . $initial );
		// Move to the text node after the closing p tag.
		$processor->next_token();
		$processor->next_token();
		$processor->next_token();
		$processor->next_token();

		$this->assertSame(
			'#text',
			$processor->get_token_name(),
			"Should have found text node but found '{$processor->get_token_name()}' instead: check test setup."
		);

		$this->assertSame(
			$initial,
			$processor->get_modifiable_text(),
			'Should have found initial test text: check test setup.'
		);

		$processor->set_modifiable_text( $replacement );
		$this->assertSame(
			$replacement,
			$processor->get_modifiable_text(),
			'Should have found enqueued updated text.'
		);

		$this->assertSame(
			$html_before . $replacement,
			$processor->get_updated_html(),
			'Should match updated HTML.'
		);

		$this->assertSame(
			$replacement,
			$processor->get_modifiable_text(),
			'Should have found updated text.'
		);
	}

	/**
	 * Ensures that `get_modifiable_text()` reads enqueued updates when read from after
	 * writing when starting from an empty text; guarantees consistency through writes.
	 *
	 * @ticket 61617
	 */
	public function test_get_modifiable_text_is_consistent_after_writes_to_empty_text() {
		$after     = 'different text';
		$processor = new WP_HTML_Tag_Processor( '<script></script>' );
		$processor->next_token();

		$this->assertSame(
			'SCRIPT',
			$processor->get_token_name(),
			"Should have found text node but found '{$processor->get_token_name()}' instead: check test setup."
		);

		$this->assertSame(
			'',
			$processor->get_modifiable_text(),
			'Should have found initial test text: check test setup.'
		);

		$processor->set_modifiable_text( $after );
		$this->assertSame(
			$after,
			$processor->get_modifiable_text(),
			'Should have found enqueued updated text.'
		);

		$processor->get_updated_html();
		$this->assertSame(
			$after,
			$processor->get_modifiable_text(),
			'Should have found updated text.'
		);
	}

	/**
	 * Ensures that updates to modifiable text that are shorter than the
	 * original text do not cause the parser to lose its orientation.
	 *
	 * @ticket 61617
	 */
	public function test_setting_shorter_modifiable_text() {
		$processor = new WP_HTML_Tag_Processor( '<div><textarea>very long text</textarea><div id="not a <span>">' );

		// Find the test node in the middle.
		while ( 'TEXTAREA' !== $processor->get_token_name() && $processor->next_token() ) {
			continue;
		}

		$this->assertSame(
			'TEXTAREA',
			$processor->get_token_name(),
			'Failed to find the test TEXTAREA node; check the test setup.'
		);

		$processor->set_modifiable_text( 'short' );
		$processor->get_updated_html();
		$this->assertSame(
			'short',
			$processor->get_modifiable_text(),
			'Should have updated modifiable text to something shorter than the original.'
		);

		$this->assertTrue(
			$processor->next_token(),
			'Should have advanced to the last token in the input.'
		);

		$this->assertSame(
			'DIV',
			$processor->get_token_name(),
			'Should have recognized the final DIV in the input.'
		);

		$this->assertSame(
			'not a <span>',
			$processor->get_attribute( 'id' ),
			'Should have read in the id from the last DIV as "not a <span>"'
		);
	}

	/**
	 * Ensures that reads to modifiable text after setting it reads the updated
	 * enqueued values, and not the original value.
	 *
	 * @ticket 61617
	 */
	public function test_modifiable_text_reads_updates_after_setting() {
		$processor = new WP_HTML_Tag_Processor( 'This is text<!-- this is not -->' );

		$processor->next_token();
		$this->assertSame(
			'#text',
			$processor->get_token_name(),
			'Failed to find first text node: check test setup.'
		);

		$update = 'This is new text';
		$processor->set_modifiable_text( $update );
		$this->assertSame(
			$update,
			$processor->get_modifiable_text(),
			'Failed to read updated enqueued value of text node.'
		);

		$processor->next_token();
		$this->assertSame(
			'#comment',
			$processor->get_token_name(),
			'Failed to advance to comment: check test setup.'
		);

		$this->assertSame(
			' this is not ',
			$processor->get_modifiable_text(),
			'Failed to read modifiable text for next token; did it read the old enqueued value from the previous token?'
		);
	}

	/**
	 * Ensures that when ignoring a newline after LISTING and PRE tags, that this
	 * happens appropriately after seeking.
	 */
	public function test_get_modifiable_text_ignores_newlines_after_seeking() {
		$processor = new WP_HTML_Tag_Processor(
			<<<HTML
<span>\nhere</span>
<listing>\ngone</listing>
<pre>reset last known ignore-point</pre>
<div>\nhere</div>
HTML
		);

		$processor->next_tag( 'SPAN' );
		$processor->next_token();
		$processor->set_bookmark( 'span' );

		$this->assertSame(
			"\nhere",
			$processor->get_modifiable_text(),
			'Should not have removed the leading newline from the first SPAN.'
		);

		$processor->next_tag( 'LISTING' );
		$processor->next_token();
		$processor->set_bookmark( 'listing' );

		$this->assertSame(
			'gone',
			$processor->get_modifiable_text(),
			'Should have stripped the leading newline from the LISTING element on first traversal.'
		);

		$processor->next_tag( 'DIV' );
		$processor->next_token();
		$processor->set_bookmark( 'div' );

		$this->assertSame(
			"\nhere",
			$processor->get_modifiable_text(),
			'Should not have removed the leading newline from the last DIV.'
		);

		$processor->seek( 'span' );
		$this->assertSame(
			"\nhere",
			$processor->get_modifiable_text(),
			'Should not have removed the leading newline from the first SPAN on its second traversal.'
		);

		$processor->seek( 'listing' );

		$this->assertSame(
			'gone',
			$processor->get_modifiable_text(),
			'Should have removed the leading newline from the LISTING element after seeking back to it.'
		);

		$processor->seek( 'div' );
		$this->assertSame(
			"\nhere",
			$processor->get_modifiable_text(),
			'Should not have removed the leading newline from the last DIV on its second traversal.'
		);
	}

	/**
	 * Ensures that modifiable text updates are not applied where they aren't supported.
	 *
	 * @ticket 61617
	 *
	 * @dataProvider data_tokens_not_supporting_modifiable_text_updates
	 *
	 * @expectedIncorrectUsage WP_HTML_Tag_Processor::set_modifiable_text
	 *
	 * @param string $html             Contains HTML with a token not supporting modifiable text updates.
	 * @param int    $advance_n_tokens Count of times to run `next_token()` before reaching target node.
	 */
	public function test_rejects_updates_on_unsupported_match_locations( string $html, int $advance_n_tokens ) {
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( --$advance_n_tokens >= 0 ) {
			$processor->next_token();
		}

		$this->assertFalse(
			$processor->set_modifiable_text( 'Bazinga!' ),
			'Should have prevented modifying the text at the target node.'
		);

		$this->assertSame(
			$html,
			$processor->get_updated_html(),
			'Should not have modified the input document in any way.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_tokens_not_supporting_modifiable_text_updates() {
		return array(
			'Before parsing'               => array( 'nothing to see here', 0 ),
			'After parsing'                => array( 'nothing here either', 2 ),
			'Incomplete document'          => array( '<tag without="an end', 1 ),
			'Presumptuous closer'          => array( 'before</>after', 2 ),
			'Invalid (CDATA)'              => array( '<![CDATA[this is a comment]]>', 1 ),
			'Invalid (shortest comment)'   => array( '<!-->', 1 ),
			'Invalid (shorter comment)'    => array( '<!--->', 1 ),
			'Invalid (markup declaration)' => array( '<!run>', 1 ),
			'Invalid (PI-like node)'       => array( '<?xml is not html ?>', 1 ),
		);
	}

	/**
	 * Ensures that modifiable text updates are applied as expected to supported nodes.
	 *
	 * @ticket 61617
	 *
	 * @dataProvider data_tokens_with_basic_modifiable_text_updates
	 *
	 * @param string $html             Contains HTML with a token supporting modifiable text updates.
	 * @param int    $advance_n_tokens Count of times to run `next_token()` before reaching target node.
	 * @param string $raw_replacement  This should be escaped properly when replaced as modifiable text.
	 * @param string $transformed      Expected output after updating modifiable text.
	 */
	public function test_updates_basic_modifiable_text_on_supported_nodes( string $html, int $advance_n_tokens, string $raw_replacement, string $transformed ) {
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( --$advance_n_tokens >= 0 ) {
			$processor->next_token();
		}

		$this->assertTrue(
			$processor->set_modifiable_text( $raw_replacement ),
			'Should have modified the text at the target node.'
		);

		$this->assertEqualHTML(
			$transformed,
			$processor->get_updated_html(),
			'<body>',
			"Should have transformed the HTML as expected when modifying the target node's modifiable text."
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_tokens_with_basic_modifiable_text_updates() {
		return array(
			'Text node (start)'       => array( 'Text', 1, 'Blubber', 'Blubber' ),
			'Text node (middle)'      => array( '<em>Bold move</em>', 2, 'yo', '<em>yo</em>' ),
			'PI node'                 => array( 'before<?wp-bit data?>after', 2, 'other', 'before<?wp-bit other?>after' ),
			'PI node (no separator)'  => array( '<?wp-bit?>', 1, '{"just": "kidding"}', '<?wp-bit {"just": "kidding"}?>' ),
			'Text node (end)'         => array( '<img>of a dog', 2, 'of a cat', '<img>of a cat' ),
			'Encoded text node'       => array( '<figcaption>birds and dogs</figcaption>', 2, '<birds> & <dogs>', '<figcaption>&lt;birds&gt; &amp; &lt;dogs&gt;</figcaption>' ),
			'IFRAME tag'              => array( 'before<iframe>old content</iframe>after', 2, '<p>raw & text</p>', 'before<iframe><p>raw & text</p></iframe>after' ),
			'NOEMBED tag'             => array( 'before<noembed>old content</noembed>after', 2, '<p>raw & text</p>', 'before<noembed><p>raw & text</p></noembed>after' ),
			'NOFRAMES tag'            => array( 'before<noframes>old content</noframes>after', 2, '<p>raw & text</p>', 'before<noframes><p>raw & text</p></noframes>after' ),
			'XMP tag'                 => array( 'before<xmp>old content</xmp>after', 2, '<p>raw & text</p>', 'before<xmp><p>raw & text</p></xmp>after' ),
			'SCRIPT tag'              => array( 'before<script></script>after', 2, 'const img = "<img> & <br>";', 'before<script>const img = "<img> & <br>";</script>after' ),
			'STYLE tag'               => array( '<style></style>', 1, 'p::before { content: "<img> & </style>"; }', '<style>p::before { content: "<img> & \3c\2fstyle>"; }</style>' ),
			'TEXTAREA tag'            => array( 'a<textarea>has no need to escape</textarea>b', 2, "so it <doesn't>", "a<textarea>so it <doesn't></textarea>b" ),
			'TEXTAREA (escape)'       => array( 'a<textarea>has no need to escape</textarea>b', 2, 'but it does for </textarea>', 'a<textarea>but it does for &lt;/textarea></textarea>b' ),
			'TEXTAREA (escape+attrs)' => array( 'a<textarea>has no need to escape</textarea>b', 2, 'but it does for </textarea not an="attribute">', 'a<textarea>but it does for &lt;/textarea not an="attribute"></textarea>b' ),
			'TITLE tag'               => array( 'a<title>has no need to escape</title>b', 2, "so it <doesn't>", "a<title>so it <doesn't></title>b" ),
			'TITLE (escape)'          => array( 'a<title>has no need to escape</title>b', 2, 'but it does for </title>', 'a<title>but it does for &lt;/title></title>b' ),
			'TITLE (escape+attrs)'    => array( 'a<title>has no need to escape</title>b', 2, 'but it does for </title not an="attribute">', 'a<title>but it does for &lt;/title not an="attribute"></title>b' ),
		);
	}

	/**
	 * Ensures that processing instruction data updates re-parse to the value which was set.
	 *
	 * The processing instruction syntax cannot represent every data value verbatim:
	 * a separating space must be added when the data would abut the target, and
	 * the update always writes the `?>` form of the closer, whose `?` is dropped
	 * when parsing, so that data ending in `?` remains intact.
	 *
	 * @ticket 61530
	 *
	 * @dataProvider data_processing_instruction_data_updates
	 *
	 * @param string $html     Contains a processing instruction as its first token.
	 * @param string $new_data Data to set on the processing instruction.
	 * @param string $expected Expected document after the update.
	 */
	public function test_sets_processing_instruction_data( string $html, string $new_data, string $expected ): void {
		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_token();

		$this->assertSame(
			'#processing-instruction',
			$processor->get_token_name(),
			'Should have found a processing instruction: check test setup.'
		);

		$target = $processor->get_tag();

		$this->assertTrue(
			$processor->set_modifiable_text( $new_data ),
			'Should have set the processing instruction data.'
		);

		$this->assertSame(
			$new_data,
			$processor->get_modifiable_text(),
			'Should have read back the enqueued data before flushing the update.'
		);

		$this->assertSame(
			$expected,
			$processor->get_updated_html(),
			'Should have updated the document as expected.'
		);

		$this->assertSame(
			$new_data,
			$processor->get_modifiable_text(),
			'Should have read back the data after flushing the update.'
		);

		$this->assertSame(
			$target,
			$processor->get_tag(),
			'Should not have changed the processing instruction target.'
		);

		$reparsed = new WP_HTML_Tag_Processor( $expected );
		$reparsed->next_token();

		$this->assertSame(
			'#processing-instruction',
			$reparsed->get_token_name(),
			'Should have found a processing instruction when re-parsing the updated document.'
		);

		$this->assertSame(
			$target,
			$reparsed->get_tag(),
			'Should have preserved the target when re-parsing the updated document.'
		);

		$this->assertSame(
			$new_data,
			$reparsed->get_modifiable_text(),
			'Should have found the set data when re-parsing the updated document.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function data_processing_instruction_data_updates(): array {
		return array(
			'Replace data'                     => array( '<?wp-bit before?>', 'after', '<?wp-bit after?>' ),
			'Bare closer rewritten'            => array( '<?wp-bit before>', 'after', '<?wp-bit after?>' ),
			'Separator inserted'               => array( '<?wp-bit?>', '{"just": "kidding"}', '<?wp-bit {"just": "kidding"}?>' ),
			'Separator inserted (bare closer)' => array( '<?wp-bit>', 'data', '<?wp-bit data?>' ),
			'Data abutting target'             => array( '<?wp-bit?data>', 'x', '<?wp-bit x?>' ),
			'Data ending in ?'                 => array( '<?wp-bit d>', 'd?', '<?wp-bit d??>' ),
			'Data ending in ? (?> closer)'     => array( '<?wp-bit x?>', 'd?', '<?wp-bit d??>' ),
			'Data of only ?'                   => array( '<?wp-bit?>', '?', '<?wp-bit ??>' ),
			'Emptied (?> closer)'              => array( '<?wp-bit data?>', '', '<?wp-bit ?>' ),
			'Emptied (bare closer)'            => array( '<?wp-bit data>', '', '<?wp-bit ?>' ),
			'Empty data set on empty data'     => array( '<?wp-bit?>', '', '<?wp-bit ?>' ),
			'Whitespace run normalized'        => array( "<?wp-bit \t\n old?>", 'new', '<?wp-bit new?>' ),
		);
	}

	/**
	 * Ensures that repeated processing instruction data updates replace
	 * each other instead of accumulating syntax adjustments.
	 *
	 * @ticket 61530
	 */
	public function test_replaces_previous_processing_instruction_data_update(): void {
		$processor = new WP_HTML_Tag_Processor( '<?wp-bit?>' );
		$processor->next_token();

		$this->assertTrue(
			$processor->set_modifiable_text( 'first?' ),
			'Should have set the initial processing instruction data.'
		);

		$this->assertTrue(
			$processor->set_modifiable_text( 'second' ),
			'Should have replaced the pending processing instruction data.'
		);

		$this->assertSame(
			'<?wp-bit second?>',
			$processor->get_updated_html(),
			'Should have applied only the last update to the document.'
		);
	}

	/**
	 * Ensures that RCDATA contents are eagerly escaped, despite being
	 * optional, to protect downstream parsers from misparsing.
	 *
	 * @ticket 65984
	 *
	 * @dataProvider data_rcdata_element_names
	 *
	 * @param 'TITLE'|'TEXTAREA' $element_name Which RCDATA element to verify.
	 */
	public function test_escapes_rcdata_content( string $element_name ): void {
		$text      = 'the <img> is text';
		$html      = "<{$element_name}>{$text}</{$element_name}>";
		$processor = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue(
			$processor->next_token(),
			"Failed to advance into the {$element_name} element: check test setup."
		);

		/*
		 * While this may look like a no-op, it should change the inner text
		 * from `<img>` to `&lt;img&gt;`, which will be asserted below.
		 */
		$this->assertTrue(
			$processor->set_modifiable_text( $text ),
			'Failed to set the modifiable text: check test setup.'
		);

		$output = $processor->get_updated_html();

		// The updated output must still remain equivalent to the input.
		$this->assertEqualHTML(
			$html,
			$output,
			'<body>',
			'Failed to update modifiable text without changing the parsed HTML.'
		);

		// Ensure that the content is not left unescaped.
		$this->assertStringNotContainsString(
			'<img>',
			$output,
			'Should have escaped the <img> into &lt;img&lt;.'
		);

		// Finally, ensure that weaker parsers still interpret this correctly.
		if ( class_exists( '\DOMDocument' ) ) {
			$dom = new \DOMDocument();
			$dom->loadHTML( $output, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING );

			$first_child = $dom->getElementsByTagName( strtolower( $element_name ) )->item( 0 )->childNodes[0];

			$this->assertSame(
				$first_child->nodeValue,
				$text,
				'Failed to protect weaker parsers from detecting elements as RCDATA content.'
			);
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_rcdata_element_names(): array {
		return array(
			array( 'TEXTAREA' ),
			array( 'TITLE' ),
		);
	}

	/**
	 * Ensures that updates with potentially-compromising values aren't accepted.
	 *
	 * For example, a modifiable text update that would change the structure of the HTML
	 * document is not allowed, like attempting to set `-->` within a comment or `</script>`
	 * within a text/plain SCRIPT tag.
	 *
	 * @ticket 61617
	 * @ticket 62797
	 * @ticket 65824
	 *
	 * @dataProvider data_unallowed_modifiable_text_updates
	 *
	 * @expectedIncorrectUsage WP_HTML_Tag_Processor::set_modifiable_text
	 *
	 * @param string $html_with_nonempty_modifiable_text Will be used to find the test element.
	 * @param string $invalid_update                     Update containing possibly-compromising text.
	 */
	public function test_rejects_dangerous_updates( string $html_with_nonempty_modifiable_text, string $invalid_update ) {
		$processor = new WP_HTML_Tag_Processor( $html_with_nonempty_modifiable_text );

		while ( '' === $processor->get_modifiable_text() && $processor->next_token() ) {
			continue;
		}

		$original_text = $processor->get_modifiable_text();
		$this->assertNotEmpty( $original_text, 'Should have found non-empty text: check test setup.' );

		$this->assertFalse(
			$processor->set_modifiable_text( $invalid_update ),
			'Should have rejected possibly-compromising modifiable text update.'
		);

		// Flush updates.
		$processor->get_updated_html();

		$this->assertSame(
			$original_text,
			$processor->get_modifiable_text(),
			'Should have preserved the original modifiable text before the rejected update.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_unallowed_modifiable_text_updates() {
		return array(
			'Comment with -->'                        => array( '<!-- this is a comment -->', 'Comments end in -->' ),
			'Comment with --!>'                       => array( '<!-- this is a comment -->', 'Invalid but legitimate comments end in --!>' ),
			'IFRAME with </iframe>'                   => array( '<iframe>Replace me</iframe>', 'Just a </iframe>' ),
			'NOEMBED with </NOEMBED>'                 => array( '<noembed>Replace me</noembed>', 'Just a </NOEMBED>' ),
			'NOFRAMES with </noframes attributes>'    => array( '<noframes>Replace me</noframes>', 'before</noframes sneaky>after' ),
			'XMP with </xmp>'                         => array( '<xmp>Replace me</xmp>', 'Just a </xmp>' ),
			'PI with >'                               => array( '<?wp-bit some data?>', 'Processing instructions end at the first >' ),
			'PI with leading space'                   => array( '<?wp-bit some data?>', ' leading whitespace is skipped after the target' ),
			'PI with leading tab'                     => array( '<?wp-bit some data?>', "\tleading whitespace is skipped after the target" ),
			'PI with only whitespace'                 => array( '<?wp-bit some data?>', ' ' ),
			'Non-JS SCRIPT with <script>'             => array( '<script type="text/html">Replace me</script>', '<!-- Just a <script>' ),
			'Non-JS SCRIPT with </script>'            => array( '<script type="text/plain">Replace me</script>', 'Just a </script>' ),
			'Non-JS SCRIPT with <script attributes>'  => array( '<script language="text">Replace me</script>', '<!-- <script sneaky>after' ),
			'Non-JS SCRIPT with </script attributes>' => array( '<script language="text">Replace me</script>', 'before</script sneaky>after' ),
			'XMP with </xmp/>'                        => array( '<xmp>Replace me</xmp>', 'Also closed by </xmp/>' ),
			'XMP with </xmp\f>'                       => array( '<xmp>Replace me</xmp>', "Also closed by </xmp\f>" ),
			'Non-JS SCRIPT with </script\r>'          => array( '<script language="text">Replace me</script>', "before</script\r>after" ),
		);
	}

	/**
	 * Ensures that raw text which resembles a closing tag, but cannot close its
	 * element, is allowed as modifiable text.
	 *
	 * @ticket 65824
	 *
	 * @dataProvider data_raw_text_resembling_a_closing_tag
	 *
	 * @param string $html     HTML whose first tag holds the raw text to replace.
	 * @param string $update   Text resembling, but not forming, that element's closing tag.
	 * @param string $expected Expected document after the update.
	 */
	public function test_allows_raw_text_which_cannot_close_its_element( string $html, string $update, string $expected ): void {
		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag();

		$this->assertTrue(
			$processor->set_modifiable_text( $update ),
			'Should have allowed text which cannot close the element.'
		);

		$this->assertSame(
			$expected,
			$processor->get_updated_html(),
			'Should have updated the document as expected.'
		);

		$reparsed = new WP_HTML_Tag_Processor( $expected );
		$reparsed->next_tag();

		$this->assertSame(
			$update,
			$reparsed->get_modifiable_text(),
			'Should have preserved the text when re-parsing the updated document.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_raw_text_resembling_a_closing_tag(): array {
		return array(
			'IFRAME with </iframely>'          => array( '<iframe>Replace me</iframe>', 'Just a </iframely>', '<iframe>Just a </iframely></iframe>' ),
			'NOEMBED with </NOEMBEDDED>'       => array( '<noembed>Replace me</noembed>', 'Just a </NOEMBEDDED>', '<noembed>Just a </NOEMBEDDED></noembed>' ),
			'NOFRAMES with </noframes->'       => array( '<noframes>Replace me</noframes>', 'before</noframes->after', '<noframes>before</noframes->after</noframes>' ),
			'XMP with </xmp-tag>'              => array( '<xmp>Replace me</xmp>', 'Just a </xmp-tag>', '<xmp>Just a </xmp-tag></xmp>' ),
			'XMP ending in </xmp'              => array( '<xmp>Replace me</xmp>', 'Trailing </xmp', '<xmp>Trailing </xmp</xmp>' ),
			'Non-JS SCRIPT with <scriptish>'   => array( '<script type="text/plain">Replace me</script>', '<!-- <scriptish> -->', '<script type="text/plain"><!-- <scriptish> --></script>' ),
			'Non-JS SCRIPT with </scriptx>'    => array( '<script type="text/plain">Replace me</script>', 'Just a </scriptx>', '<script type="text/plain">Just a </scriptx></script>' ),
			'Non-JS SCRIPT ending in <script'  => array( '<script type="text/plain">Replace me</script>', '<!-- <script', '<script type="text/plain"><!-- <script</script>' ),
			'Non-JS SCRIPT ending in </script' => array( '<script type="text/plain">Replace me</script>', 'Trailing </script', '<script type="text/plain">Trailing </script</script>' ),
		);
	}

	/**
	 * Ensures that JavaScript script tag contents are safely updated.
	 *
	 * @ticket 62797
	 *
	 * @dataProvider data_script_tag_text_updates
	 *
	 * @param string $html     HTML containing a SCRIPT tag to be modified.
	 * @param string $update   Update containing possibly-compromising text.
	 * @param string $expected Expected result.
	 */
	public function test_safely_updates_script_tag_contents( string $html, string $update, string $expected ) {
		$processor = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag( 'SCRIPT' ) );
		$this->assertTrue( $processor->set_modifiable_text( $update ) );
		$this->assertSame( $expected, $processor->get_updated_html() );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_script_tag_text_updates(): array {
		return array(
			'Simple update'                         => array( '<script></script>', '{}', '<script>{}</script>' ),
			'Needs no replacement'                  => array( '<script></script>', '<!--<scriptish>', '<script><!--<scriptish></script>' ),
			'var script;1<script>0'                 => array( '<script></script>', 'var script;1<script>0', '<script>var script;1<\u0073cript>0</script>' ),
			'1</script>/'                           => array( '<script></script>', '1</script>/', '<script>1</\u0073cript>/</script>' ),
			'var SCRIPT;1<SCRIPT>0'                 => array( '<script></script>', 'var SCRIPT;1<SCRIPT>0', '<script>var SCRIPT;1<\u0053CRIPT>0</script>' ),
			'1</SCRIPT>/'                           => array( '<script></script>', '1</SCRIPT>/', '<script>1</\u0053CRIPT>/</script>' ),
			'"</script>"'                           => array( '<script></script>', '"</script>"', '<script>"</\u0073cript>"</script>' ),
			'"</ScRiPt>"'                           => array( '<script></script>', '"</ScRiPt>"', '<script>"</\u0053cRiPt>"</script>' ),
			'Tricky script open tag with \r'        => array( '<script></script>', "<!-- <script\r>", "<script><!-- <\\u0073cript\r></script>" ),
			'Tricky script open tag with \r\n'      => array( '<script></script>', "<!-- <script\r\n>", "<script><!-- <\\u0073cript\r\n></script>" ),
			'Tricky script close tag with \r'       => array( '<script></script>', "// </script\r>", "<script>// </\\u0073cript\r></script>" ),
			'Tricky script close tag with \r\n'     => array( '<script></script>', "// </script\r\n>", "<script>// </\\u0073cript\r\n></script>" ),
			'Module tag'                            => array( '<script type="module"></script>', '"<script>"', '<script type="module">"<\u0073cript>"</script>' ),
			'Tag with type'                         => array( '<script type="text/javascript"></script>', '"<script>"', '<script type="text/javascript">"<\u0073cript>"</script>' ),
			'Tag with language'                     => array( '<script language="javascript"></script>', '"<script>"', '<script language="javascript">"<\u0073cript>"</script>' ),
			'Non-JS script, save HTML-like content' => array( '<script type="text/html"></script>', '<h1>This & that</h1>', '<script type="text/html"><h1>This & that</h1></script>' ),
		);
	}

	/**
	 * @ticket 64419
	 */
	public function test_complex_javascript_and_json_auto_escaping() {
		$processor = new WP_HTML_Tag_Processor( "<script></script>\n<script></script>\n<hr>" );
		$processor->next_tag( 'SCRIPT' );
		$processor->set_attribute( 'type', 'importmap' );
		$importmap_data = array(
			'imports' => array(
				'</SCRIPT>\\<!--\\<script>' => './script',
			),
		);

		$importmap = json_encode(
			$importmap_data,
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS
		);

		$processor->set_modifiable_text( "\n{$importmap}\n" );
		$decoded_importmap = json_decode( $processor->get_modifiable_text(), true );
		$this->assertSame( JSON_ERROR_NONE, json_last_error(), 'JSON failed to decode correctly.' );
		$this->assertSame( $importmap_data, $decoded_importmap );
		$processor->next_tag( 'SCRIPT' );
		$processor->set_attribute( 'type', 'module' );
		$javascript = <<<'JS'
import '</SCRIPT>\\<!--\\<script>';
JS;
		$processor->set_modifiable_text( "\n{$javascript}\n" );

		$expected = <<<'HTML'
<script type="importmap">
{"imports":{"</\u0053CRIPT>\\<!--\\<\u0073cript>":"./script"}}
</script>
<script type="module">
import '</\u0053CRIPT>\\<!--\\<\u0073cript>';
</script>
<hr>
HTML;

		$updated_html = $processor->get_updated_html();
		$this->assertEqualHTML( $expected, $updated_html );

		// Reprocess to ensure JSON survives HTML round-trip:
		$processor = new WP_HTML_Tag_Processor( $updated_html );
		$processor->next_tag( 'SCRIPT' );
		$this->assertSame( 'importmap', $processor->get_attribute( 'type' ) );
		$importmap_json    = $processor->get_modifiable_text();
		$decoded_importmap = json_decode( $importmap_json, true );
		$this->assertSame( JSON_ERROR_NONE, json_last_error(), 'Importmap JSON failed to decode.' );
		$this->assertSame(
			$importmap_data,
			$decoded_importmap,
			'JSON was not equal after re-processing updated HTML.'
		);
	}

	/**
	 * @ticket 64419
	 */
	public function test_json_auto_escaping() {
		// This is not a typical JSON encoding or escaping, but it is valid.
		$json_text             = '"Escaped BS: \\\\; Escaped BS+LT: \\\\<; Unescaped LT: <; Script closer: </script>"';
		$expected_decoded_json = 'Escaped BS: \\; Escaped BS+LT: \\<; Unescaped LT: <; Script closer: </script>';
		$decoded_json          = json_decode( $json_text );
		$this->assertSame( JSON_ERROR_NONE, json_last_error(), 'JSON failed to decode.' );
		$this->assertSame(
			$expected_decoded_json,
			$decoded_json,
			'Decoded JSON did not match expected value.'
		);

		$processor = new WP_HTML_Tag_Processor( '<script type="application/json"></script>' );
		$processor->next_tag( 'SCRIPT' );

		$processor->set_modifiable_text( "\n{$json_text}\n" );

		$expected = <<<'HTML'
<script type="application/json">
"Escaped BS: \\; Escaped BS+LT: \\<; Unescaped LT: <; Script closer: </\u0073cript>"
</script>
HTML;

		$updated_html = $processor->get_updated_html();
		$this->assertEqualHTML( $expected, $updated_html );

		// Reprocess to ensure JSON value survives HTML round-trip:
		$processor = new WP_HTML_Tag_Processor( $updated_html );
		$processor->next_tag( 'SCRIPT' );
		$decoded_json_from_html = json_decode( $processor->get_modifiable_text(), true );
		$this->assertSame( JSON_ERROR_NONE, json_last_error(), 'JSON failed to decode.' );
		$this->assertSame(
			$expected_decoded_json,
			$decoded_json_from_html
		);
	}

	/**
	 * TEXTAREA elements ignore the first newline in their content.
	 * Setting the modifiable text with a leading newline should ensure that the leading newline
	 * is present in the resulting element.
	 *
	 * @ticket 64609
	 */
	public function test_modifiable_text_special_textarea(): void {
		$processor = new WP_HTML_Tag_Processor( '<textarea></textarea>' );
		$processor->next_token();
		$processor->set_modifiable_text( "\nAFTER NEWLINE" );
		$this->assertSame(
			"\nAFTER NEWLINE",
			$processor->get_modifiable_text(),
			'Should have preserved the leading newline in the content.'
		);
		$this->assertEqualHTML(
			<<<'HTML'
			<textarea>

			AFTER NEWLINE</textarea>
			HTML,
			$processor->get_updated_html(),
			'<body>',
			'Should have preserved the leading newline in the content.'
		);
	}

	/**
	 * Ensures that `set_modifiable_text()` returns false for elements that are
	 * not special "atomic" elements.
	 *
	 * This includes atomic-like foreign elements as well as non-atomic foreign elements.
	 *
	 * @ticket 64751
	 * @dataProvider data_set_modifiable_fails_non_atomic_tags
	 *
	 * @expectedIncorrectUsage WP_HTML_Tag_Processor::set_modifiable_text
	 */
	public function test_set_modifiable_fails_non_atomic_tags(
		string $html,
		string $parsing_namespace,
		string $target_tag
	): void {
		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->change_parsing_namespace( $parsing_namespace );
		$this->assertTrue( $processor->next_tag( $target_tag ), 'Failed to find target tag.' );
		$this->assertFalse(
			$processor->set_modifiable_text( 'test' ),
			"set_modifiable_text() should return false for {$parsing_namespace}:{$target_tag}."
		);
		$this->assertSame(
			$html,
			$processor->get_updated_html(),
			'HTML should be unchanged after rejected set_modifiable_text().'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function data_set_modifiable_fails_non_atomic_tags(): array {
		return array(
			// Plain HTML tags.
			'html DIV'                   => array( '<div>', 'html', 'DIV' ),

			// Foreign elements with non-atomic tags.
			'svg PATH'                   => array( '<path></path>', 'svg', 'PATH' ),
			'svg PATH (self-closing)'    => array( '<path />', 'svg', 'PATH' ),
			'math MTEXT'                 => array( '<mtext></mtext>', 'math', 'MTEXT' ),
			'math MSPACE (self-closing)' => array( '<mspace />', 'math', 'MSPACE' ),

			// Foreign elements with atomic-like tags.
			'svg TEXTAREA'               => array( '<textarea></textarea>', 'svg', 'TEXTAREA' ),
			'svg TITLE'                  => array( '<title></title>', 'svg', 'TITLE' ),
			'svg STYLE'                  => array( '<style></style>', 'svg', 'STYLE' ),
			'svg SCRIPT'                 => array( '<script></script>', 'svg', 'SCRIPT' ),
			'math TEXTAREA'              => array( '<textarea></textarea>', 'math', 'TEXTAREA' ),
			'math TITLE'                 => array( '<title></title>', 'math', 'TITLE' ),
			'math STYLE'                 => array( '<style></style>', 'math', 'STYLE' ),
			'math SCRIPT'                => array( '<script></script>', 'math', 'SCRIPT' ),
		);
	}

	/**
	 * PRE elements ignore the first newline in their content.
	 * Setting the modifiable text with a leading newline should ensure that the leading newline
	 * is present in the resulting element.
	 *
	 * @ticket 64776
	 */
	public function test_modifiable_text_special_pre() {
		$set_text  = "\nAFTER NEWLINE";
		$processor = new WP_HTML_Tag_Processor( '<pre>REPLACEME<!--x--></pre>' );
		$processor->next_tag();
		$processor->next_token();
		$this->assertSame( '#text', $processor->get_token_type() );
		$processor->set_modifiable_text( $set_text );
		$this->assertSame( $set_text, $processor->get_modifiable_text() );
		$this->assertEqualHTML(
			<<<HTML
			<pre>
			{$set_text}<!--x--></pre>
			HTML,
			$processor->get_updated_html(),
			'<body>',
			'Should have preserved the leading newline in the content.'
		);
	}

	/**
	 * LISTING elements ignore the first newline in their content.
	 * Setting the modifiable text with a leading newline should ensure that the leading newline
	 * is present in the resulting element.
	 *
	 * @ticket 64776
	 */
	public function test_modifiable_text_special_listing() {
		$set_text  = "\nAFTER NEWLINE";
		$processor = new WP_HTML_Tag_Processor( '<listing>REPLACEME<!--x--></listing>' );
		$processor->next_tag();
		$processor->next_token();
		$this->assertSame( '#text', $processor->get_token_type() );
		$processor->set_modifiable_text( $set_text );
		$this->assertSame( $set_text, $processor->get_modifiable_text() );
		$this->assertEqualHTML(
			<<<HTML
			<listing>
			{$set_text}<!--x--></listing>
			HTML,
			$processor->get_updated_html(),
			'<body>',
			'Should have preserved the leading newline in the content.'
		);
	}

	/**
	 * Ensures that the special newline is inserted even when seeking to the associated
	 * text node, especially when seeking back to it.
	 *
	 * @ticket 64776
	 */
	public function test_modifiable_text_special_newline_after_reverse_seek() {
		$processor = new WP_HTML_Tag_Processor( '<pre>blah</pre><div><pre class="target">Replace Me!</pre><pre>blah</pre></div><img>' );

		$processor->next_tag( array( 'class_name' => 'target' ) );
		$processor->next_token();
		$processor->set_bookmark( 'text' );

		$processor->next_tag( 'IMG' );
		$processor->seek( 'text' );

		$processor->set_modifiable_text( "\nNewline" );

		$this->assertSame(
			"<pre>blah</pre><div><pre class=\"target\">\n\nNewline</pre><pre>blah</pre></div><img>",
			$processor->get_updated_html(),
			'Should insert a protective newline before the first text node in a PRE element.'
		);
	}

	/**
	 * @ticket 64776
	 */
	public function test_reusing_bookmark_does_not_add_a_newline_outside_pre(): void {
		$processor = new WP_HTML_Tag_Processor( '<pre>a</pre><div>b</div>' );
		$processor->next_tag( 'PRE' );
		$processor->next_token();
		$processor->set_bookmark( 'text' );

		$processor->next_tag( 'DIV' );
		$processor->next_token();
		$processor->set_bookmark( 'text' );

		$processor->next_token();
		$processor->seek( 'text' );
		$processor->set_modifiable_text( "\nx" );

		$this->assertSame( "<pre>a</pre><div>\nx</div>", $processor->get_updated_html() );
	}
}
