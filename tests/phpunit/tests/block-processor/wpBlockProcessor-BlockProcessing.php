<?php

/**
 * Unit tests covering WP_Block_Processor functionality.
 *
 * @package WordPress
 * @subpackage HTML-API
 *
 * @since 6.9.0
 *
 * @group block-processor
 *
 * @coversDefaultClass WP_Block_Processor
 */
class Tests_Blocks_BlockProcessor_BlockProcessing extends WP_UnitTestCase {
	public function test_get_breadcrumbs() {
		$processor = new WP_Block_Processor( '<!-- wp:top --><!-- wp:inside /--><!-- /wp:top -->' );

		$this->assertTrue(
			$processor->next_delimiter(),
			'Should have found the opening "top" delimiter but found nothing.'
		);

		$this->assertSame(
			array( 'core/top' ),
			$processor->get_breadcrumbs(),
			'Should have found only the single opening delimiter.'
		);

		$processor->next_delimiter();
		$this->assertSame(
			array( 'core/top', 'core/inside' ),
			$processor->get_breadcrumbs(),
			'Should have detected the nesting structure of the blocks.'
		);
	}

	public function test_get_depth() {
		// Create a deeply-nested stack of blocks.
		$html      = '';
		$max_depth = 10;

		for ( $i = 0; $i < $max_depth; $i++ ) {
			$html .= "<!-- wp:ladder {\"level\":{$i}} -->";
		}

		for ( $i = 0; $i < $max_depth; $i++ ) {
			$html .= '<!-- /wp:ladder -->';
		}

		$processor = new WP_Block_Processor( $html );

		for ( $i = 0; $i < $max_depth; $i++ ) {
			$nth = $i + 1;

			$this->assertTrue(
				$processor->next_delimiter(),
				"Should have found opening delimiter #{$nth}: check test setup."
			);

			$this->assertSame(
				$i + 1,
				$processor->get_depth(),
				"Should have identified the proper depth of opening delimiter #{$nth}."
			);
		}

		for ( $i = 0; $i < $max_depth; $i++ ) {
			$nth = $i + 1;

			$this->assertTrue(
				$processor->next_delimiter(),
				"Should have found closing delimiter #{$nth}: check test setup."
			);

			$this->assertSame(
				$max_depth - $i - 1,
				$processor->get_depth(),
				"Should have identified the proper depth of closing delimiter #{$nth}."
			);
		}
	}

	/**
	 * @dataProvider data_block_content
	 */
	public function test_builds_block( $block_content ) {
		$processor = new WP_Block_Processor( $block_content );

		$extracted = array();
		while ( $processor->next_block( '*' ) ) {
			$extracted[] = $processor->extract_full_block_and_advance();
		}

		$this->assertSame(
			parse_blocks( $block_content ),
			$extracted,
			'Should have extracted a block matching the input group block.'
		);
	}

	/**
	 * Verifies that plain extraction returns exactly what the parser
	 * returns and carries no `span` key at any depth.
	 *
	 * @dataProvider data_well_formed_documents
	 *
	 * @param string $content Well-formed block document.
	 */
	public function test_plain_extraction_matches_parser_tree_and_carries_no_span( $content ) {
		$extracted = $this->extract_top_level_blocks( $content, false );

		$this->assertSame(
			parse_blocks( $content ),
			$extracted,
			'Plain extraction should match the parser tree exactly.'
		);

		foreach ( $extracted as $block ) {
			$this->assert_no_span_key_recursively( $block );
		}
	}

	/**
	 * Verifies that span-annotated extraction strips to exactly the plain
	 * and parser trees, and that every node at every depth carries a span.
	 *
	 * @dataProvider data_well_formed_documents
	 *
	 * @param string $content Well-formed block document.
	 */
	public function test_span_extraction_strips_to_parser_tree_and_annotates_every_node( $content ) {
		$extracted = $this->extract_top_level_blocks( $content, true );

		foreach ( $extracted as $block ) {
			$this->assert_every_node_has_span( $block );
		}

		foreach ( $extracted as $index => $block ) {
			$extracted[ $index ] = $this->strip_spans_recursively( $block );
		}

		$this->assertSame(
			parse_blocks( $content ),
			$extracted,
			'Span-annotated extraction stripped of spans should match the parser tree exactly.'
		);

		$this->assertSame(
			$this->extract_top_level_blocks( $content, false ),
			$extracted,
			'Span-annotated extraction stripped of spans should match plain extraction exactly.'
		);
	}

	/**
	 * Verifies that every span covers the full serialized form of its
	 * block at every depth: freeform HTML at both document edges, the
	 * outer container, a paragraph and a void separator inside it, a
	 * nested group, and a block two levels deep inside that group.
	 */
	public function test_span_values_cover_full_serialized_forms_at_every_depth() {
		$segments = self::segmented_document();
		$content  = $segments['content'];

		$blocks = $this->extract_top_level_blocks( $content, true );

		$this->assertCount( 3, $blocks, 'Should have extracted the leading freeform, the outer group, and the trailing freeform.' );
		$this->assert_span_covers( $content, $blocks[0], $segments['intro'] );
		$this->assert_span_covers( $content, $blocks[1], $segments['outer'] );
		$this->assert_span_covers( $content, $blocks[2], $segments['trailing'] );

		$inner = $blocks[1]['innerBlocks'];
		$this->assertCount( 3, $inner, 'Should have found three blocks inside the outer group.' );
		$this->assert_span_covers( $content, $inner[0], $segments['paragraph'] );
		$this->assert_span_covers( $content, $inner[1], $segments['separator'] );
		$this->assert_span_covers( $content, $inner[2], $segments['inner_group'] );

		$this->assertCount( 1, $inner[2]['innerBlocks'], 'Should have found one block inside the inner group.' );
		$this->assert_span_covers( $content, $inner[2]['innerBlocks'][0], $segments['image'] );
	}

	/**
	 * Verifies that the span of an unclosed block ends after the last
	 * consumed token when the document simply ends, rather than after a
	 * closing delimiter that was never seen.
	 */
	public function test_span_of_unclosed_block_ends_at_last_consumed_token() {
		$content   = '<!-- wp:group --><div>text';
		$processor = new WP_Block_Processor( $content );

		$this->assertTrue(
			$processor->next_block( 'core/group' ),
			'Should have found the group block: check test setup.'
		);

		$block = $processor->extract_full_block_and_advance_with_span();

		$this->assertIsArray( $block, 'Should have extracted the unclosed group block.' );
		$this->assert_span_covers( $content, $block, $content );
		$this->assertNull(
			$processor->get_last_error(),
			'Reaching the end of the document inside an unclosed block should not report incomplete input.'
		);
	}

	/**
	 * Verifies that extraction returns null on an empty document, for both
	 * the plain and span-annotated variants, instead of fabricating a block.
	 */
	public function test_extract_returns_null_on_empty_document() {
		$processor = new WP_Block_Processor( '' );

		$this->assertNull(
			$processor->extract_full_block_and_advance(),
			'Plain extraction should return null when no token has been matched.'
		);
		$this->assertNull(
			$processor->extract_full_block_and_advance_with_span(),
			'Span extraction should return null when no token has been matched.'
		);
	}

	/**
	 * Verifies that extraction returns null before any token has been
	 * matched, for both variants.
	 */
	public function test_extract_returns_null_before_any_token_is_matched() {
		$processor = new WP_Block_Processor( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );

		$this->assertNull(
			$processor->get_delimiter_type(),
			'Should not have matched any delimiter yet: check test setup.'
		);
		$this->assertNull(
			$processor->extract_full_block_and_advance(),
			'Plain extraction should return null before any token is matched.'
		);
		$this->assertNull(
			$processor->extract_full_block_and_advance_with_span(),
			'Span extraction should return null before any token is matched.'
		);
	}

	/**
	 * Verifies that extraction returns null when paused on a closing
	 * delimiter, for both variants.
	 */
	public function test_extract_returns_null_on_closer_token() {
		$processor = new WP_Block_Processor( '<!-- /wp:paragraph -->' );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found the closing delimiter: check test setup.'
		);
		$this->assertSame(
			WP_Block_Processor::CLOSER,
			$processor->get_delimiter_type(),
			'Should be paused on a closing delimiter: check test setup.'
		);
		$this->assertNull(
			$processor->extract_full_block_and_advance(),
			'Plain extraction should return null on a closing delimiter.'
		);
		$this->assertNull(
			$processor->extract_full_block_and_advance_with_span(),
			'Span extraction should return null on a closing delimiter.'
		);
	}

	/**
	 * Verifies that extraction returns null after a walk has completed,
	 * for both the plain and span-annotated variants.
	 */
	public function test_extract_returns_null_after_walk_completes() {
		$processor = new WP_Block_Processor( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );

		while ( $processor->next_token() ) {
			continue;
		}

		$this->assertNull(
			$processor->get_delimiter_type(),
			'Should have finished the walk: check test setup.'
		);
		$this->assertNull(
			$processor->extract_full_block_and_advance(),
			'Plain extraction should return null after the walk completes.'
		);
		$this->assertNull(
			$processor->extract_full_block_and_advance_with_span(),
			'Span extraction should return null after the walk completes.'
		);
	}

	/**
	 * Verifies that a block terminated by a mismatched closer has a span
	 * ending after that closer, which was consumed as its terminator.
	 */
	public function test_span_of_block_ended_by_mismatched_closer_ends_after_that_closer() {
		$content   = '<!-- wp:group --><div><!-- wp:paragraph --><p>x</p><!-- /wp:group --><!-- /wp:paragraph --></div>';
		$processor = new WP_Block_Processor( $content );

		$this->assertTrue(
			$processor->next_block( 'core/group' ),
			'Should have found the group block: check test setup.'
		);
		$this->assertTrue(
			$processor->next_block( 'core/paragraph' ),
			'Should have found the paragraph block: check test setup.'
		);

		$inner = $processor->extract_full_block_and_advance_with_span();

		$this->assertIsArray( $inner, 'Should have extracted the inner paragraph block.' );
		$this->assert_span_covers(
			$content,
			$inner,
			'<!-- wp:paragraph --><p>x</p><!-- /wp:group -->'
		);
	}

	/**
	 * Verifies that a void delimiter carrying the closing flag is treated
	 * as a void block — no unexpected-closer signal — and that its span
	 * is the delimiter itself.
	 */
	public function test_void_delimiter_with_closer_flag_extracts_as_void_with_no_error() {
		$content   = '<!-- /wp:separator /-->';
		$processor = new WP_Block_Processor( $content );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found the void delimiter: check test setup.'
		);
		$this->assertSame(
			WP_Block_Processor::VOID,
			$processor->get_delimiter_type(),
			'Should have treated the flagged delimiter as a void delimiter.'
		);
		$this->assertNull(
			$processor->get_last_error(),
			'Should not have recorded an unexpected closer for a void delimiter.'
		);

		$block = $processor->extract_full_block_and_advance_with_span();

		$this->assertIsArray( $block, 'Should have extracted the void block.' );
		$this->assertSame(
			'core/separator',
			$block['blockName'],
			'Should have extracted the separator block.'
		);
		$this->assert_span_covers( $content, $block, $content );
	}

	/**
	 * Verifies that serialize_block() ignores the extra span entries, so
	 * an annotated tree serializes exactly like its plain counterpart.
	 */
	public function test_serialize_block_ignores_span_entries() {
		$content = self::segmented_document()['content'];

		$plain_serialized = array_map( 'serialize_block', $this->extract_top_level_blocks( $content, false ) );
		$span_serialized  = array_map( 'serialize_block', $this->extract_top_level_blocks( $content, true ) );

		$this->assertCount( 3, $span_serialized, 'Should have serialized each of the three top-level blocks.' );
		foreach ( $span_serialized as $serialized ) {
			$this->assertNotEmpty( $serialized, 'Each top-level block should serialize to a non-empty string.' );
		}
		$this->assertSame(
			$plain_serialized,
			$span_serialized,
		'Serialize_block should ignore span entries and serialize annotated trees like plain trees.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_well_formed_documents() {
		$paragraph = '<!-- wp:paragraph --><p>Edge</p><!-- /wp:paragraph -->';

		return array(
			'nested container with void at depth' => array( self::segmented_document()['outer'] ),
			'freeform edges'                      => array( "Before the blocks.\n" . $paragraph . "\n<!-- wp:separator /-->\nAfter the blocks." ),
			'whitespace separators'               => array( $paragraph . "\n\n" . $paragraph . "\n" ),
		);
	}

	/**
	 * One segmented document whose pieces are also the expected span
	 * subjects: substrings of the document at the span offsets must equal
	 * these literals exactly.
	 *
	 * @return array<string, string> Segment literals keyed by role, plus the joined document under `content`.
	 */
	private static function segmented_document() {
		$intro     = "Before.\n";
		$paragraph = '<!-- wp:paragraph {"align":"center"} --><p>Alpha</p><!-- /wp:paragraph -->';
		$separator = '<!-- wp:separator /-->';
		$image     = '<!-- wp:image {"id":42} --><figure><img src="bond.jpg" alt="Bond" /></figure><!-- /wp:image -->';

		$inner_group = '<!-- wp:group --><div>' . $image . '</div><!-- /wp:group -->';
		$outer       = '<!-- wp:group {"tagName":"main"} --><main>' . $paragraph . "\n" . $separator . "\n" . $inner_group . '</main><!-- /wp:group -->';
		$trailing    = "\nAfter.";

		return array(
			'content'     => $intro . $outer . $trailing,
			'intro'       => $intro,
			'paragraph'   => $paragraph,
			'separator'   => $separator,
			'image'       => $image,
			'inner_group' => $inner_group,
			'outer'       => $outer,
			'trailing'    => $trailing,
		);
	}

	/**
	 * Extracts every top-level block of a document with one processor.
	 *
	 * @param string $content   Serialized block document.
	 * @param bool   $with_span Whether to use the span-annotated extraction.
	 * @return array<int, array<string, mixed>|null> Extracted top-level blocks in document order.
	 */
	private function extract_top_level_blocks( $content, $with_span ) {
		$processor = new WP_Block_Processor( $content );
		$blocks    = array();

		while ( $processor->next_block( '*' ) ) {
			$blocks[] = $with_span
				? $processor->extract_full_block_and_advance_with_span()
				: $processor->extract_full_block_and_advance();
		}

		return $blocks;
	}

	/**
	 * Asserts one block node carries a span covering exactly the expected
	 * serialized text.
	 *
	 * @param string               $content             The document the block was extracted from.
	 * @param array<string, mixed> $block               One extracted block node.
	 * @param string               $expected_serialized Expected full serialized form of the block.
	 */
	private function assert_span_covers( $content, $block, $expected_serialized ) {
		$this->assertArrayHasKey( 'span', $block, 'Should have annotated the block with a span.' );
		$this->assertInstanceOf( WP_HTML_Span::class, $block['span'], 'Should have annotated the block with a WP_HTML_Span.' );
		$this->assertSame(
			$expected_serialized,
			substr( $content, $block['span']->start, $block['span']->length ),
			'Span should cover the full serialized form of the block.'
		);
	}

	/**
	 * Asserts no `span` key exists on a block node or any nested inner block.
	 *
	 * @param array<string, mixed> $block One extracted block node.
	 */
	private function assert_no_span_key_recursively( $block ) {
		$this->assertArrayNotHasKey( 'span', $block, 'Plain extraction should not have added a span key.' );

		foreach ( $block['innerBlocks'] as $inner ) {
			$this->assert_no_span_key_recursively( $inner );
		}
	}

	/**
	 * Asserts every node in a span-annotated tree carries a `WP_HTML_Span`.
	 *
	 * @param array<string, mixed> $block One extracted block node.
	 */
	private function assert_every_node_has_span( $block ) {
		$this->assertArrayHasKey( 'span', $block, 'Span-annotated extraction should have annotated every node.' );
		$this->assertInstanceOf( WP_HTML_Span::class, $block['span'], 'Span-annotated extraction should have annotated every node with a WP_HTML_Span.' );

		foreach ( $block['innerBlocks'] as $inner ) {
			$this->assert_every_node_has_span( $inner );
		}
	}

	/**
	 * Removes every `span` entry recursively, leaving the plain tree shape.
	 *
	 * @param array<string, mixed> $block One extracted block node.
	 * @return array<string, mixed> The node without spans at any depth.
	 */
	private function strip_spans_recursively( $block ) {
		unset( $block['span'] );

		foreach ( $block['innerBlocks'] as $index => $inner ) {
			$block['innerBlocks'][ $index ] = $this->strip_spans_recursively( $inner );
		}

		return $block;
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_block_content() {
		$contents = array(
			'no blocks, just freeform HTML',
			'<!-- wp:void /-->',
			'<!-- wp:paragraph --><p>Inner HTML</p><!-- /wp:paragraph -->',
			<<<HTML
<!-- wp:cover -->
<img>
<!-- /wp:cover -->

<!-- wp:group -->
<!-- wp:heading {"level":2} -->
<h2>Testing works!</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Who knew?</p>
<!-- /wp:paragraph -->
<!-- /wp:group -->
HTML
			,
		);

		return array_map(
			function ( $content ) {
				return array( $content );
			},
			$contents
		);
	}
}
