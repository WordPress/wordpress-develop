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
class Tests_Blocks_BlockProcessor extends WP_UnitTestCase {
	/**
	 * Verifies that no block delimiters are found in an empty string.
	 *
	 * @ticket 61401
	 */
	public function test_finds_no_block_delimiters_for_empty_string() {
		$processor = new WP_Block_Processor( '' );

		$this->assertFalse(
			$processor->next_token(),
			'Should not have found any delimiters.'
		);
	}

	/**
	 * Verifies that freeform delimiters are found when requested for
	 * posts with no block content.
	 *
	 * @ticket 61401
	 */
	public function test_finds_freeform_delimiters_in_post_without_blocks() {
		$processor = new WP_Block_Processor( 'This is <em>non-block</em> content.' );

		$this->assertTrue(
			$processor->next_delimiter( '*' ),
			'Should have found the start of a freeform block but found nothing.'
		);

		$this->assertSame(
			WP_Block_Processor::VOID,
			$processor->get_delimiter_type(),
			'Should have found an opening block delimiter.'
		);

		$this->assertNull(
			$processor->get_block_type(),
			'Should have found the start of a freeform block.'
		);

		$this->assertSame(
			'core/freeform',
			$processor->get_printable_block_type(),
			'Should have reported the top-level freeform content as the fallback block type.'
		);

		$this->assertFalse(
			$processor->next_delimiter( '*' ),
			'Should not have found any more delimiters since the input is exactly one HTML span.'
		);
	}

	/**
	 * Verifies that a post containing a single void block finds the block and nothing else.
	 *
	 * @ticket 61401
	 */
	public function test_finds_post_of_void_block() {
		$processor = new WP_Block_Processor( '<!-- wp:recent-posts /-->' );

		$this->assertTrue(
			$processor->next_delimiter(),
			'Should have found a block delimiter but found nothing.'
		);

		$this->assertSame(
			WP_Block_Processor::VOID,
			$processor->get_delimiter_type(),
			'Should have found a void block delimiter.'
		);

		$this->assertSame(
			'core/recent-posts',
			$processor->get_block_type(),
			'Should have found a core/recent-posts void block.'
		);
	}

	/**
	 * Verifies that a post containing a single basic block finds the block opener and closer.
	 *
	 * @ticket 61401
	 */
	public function test_finds_open_and_inner_html_and_close_of_post_with_basic_block() {
		$processor = new WP_Block_Processor( '<!-- wp:paragraph --><p>Content</p><!-- /wp:paragraph -->' );

		$this->assertTrue(
			$processor->next_delimiter(),
			'Should have found an opening block delimiter but found nothing.'
		);

		$this->assertTrue(
			$processor->opens_block( 'core/paragraph' ),
			'Should have found an opening core/paragraph delimiter.'
		);

		$this->assertSame(
			WP_Block_Processor::OPENER,
			$processor->get_delimiter_type(),
			'Should have found an opening block delimiter.'
		);

		$this->assertTrue(
			$processor->next_token(),
			'Should have found the inner HTML inside the paragraph block.'
		);

		$this->assertTrue(
			$processor->is_html(),
			'Should have identified the inner HTML as an HTML span.'
		);

		$this->assertNull(
			$processor->get_block_type(),
			'Should have found no block type for the inner HTML.'
		);

		$this->assertSame(
			'#innerHTML',
			$processor->get_printable_block_type(),
			'Should have identified the HTML span as inner HTML.'
		);

		$this->assertSame(
			'<p>Content</p>',
			$processor->get_html_content(),
			'Failed to extract the block’s inner HTML.'
		);

		$this->assertTrue(
			$processor->next_delimiter(),
			'Should have found a closing block delimiter but found nothing.'
		);

		$this->assertSame(
			'core/paragraph',
			$processor->get_block_type(),
			'Should have found a closing paragraph delimiter.'
		);

		$this->assertSame(
			WP_Block_Processor::CLOSER,
			$processor->get_delimiter_type(),
			'Should have found a closing block delimiter.'
		);
	}

	/**
	 * Verifies that the parser refuses to parse the end of a document
	 * which partially contains what could be a block delimiter.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_partial_delimiter_endings
	 *
	 * @param string $html Input ending in a partial block delimiter.
	 */
	public function test_rejects_on_incomplete_inputs( $html ) {
		$processor = new WP_Block_Processor( "<!-- wp:test/canary /-->{$html}" );

		$processor->next_delimiter();
		$this->assertTrue(
			$processor->opens_block( 'test/canary' ),
			'Should have found the test/canary block: check test code setup.'
		);

		$this->assertFalse(
			$processor->next_delimiter(),
			'Should have failed to find any blocks after the test canary.'
		);

		$this->assertSame(
			WP_Block_Processor::INCOMPLETE_INPUT,
			$processor->get_last_error(),
			'Should have bailed because the input was incomplete.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_partial_delimiter_endings() {
		$tests = array();

		$delimiters = array(
			'opener' => '<!-- wp:core/paragraph {} -->',
			'void'   => '<!-- wp:my-plugin/mark /-->',
			'closer' => '<!-- /wp:group -->',
		);

		foreach ( $delimiters as $kind => $delimiter ) {
			for ( $i = strlen( $delimiter ) - 1; $i > 0; $i-- ) {
				$partial                        = substr( $delimiter, 0, $i );
				$tests[ "{$kind}: {$partial}" ] = array( $partial );
			}
		}

		return $tests;
	}

	/**
	 * Verifies that it’s not possible to proceed after reaching an error.
	 *
	 * @ticket 61401
	 */
	public function test_rejects_once_errored_out() {
		$processor = new WP_Block_Processor( '<!-- wp:incomplete' );

		$this->assertFalse(
			$processor->next_delimiter(),
			"Shouldn’t have found any delimiters but found a '{$processor->get_block_type()}'."
		);

		$this->assertSame(
			WP_Block_Processor::INCOMPLETE_INPUT,
			$processor->get_last_error(),
			'Should have reported incomplete input.'
		);

		$this->assertFalse(
			$processor->next_delimiter(),
			'Should have failed to proceed after encountering an error.'
		);
	}

	/**
	 * Verifies that corrupted block delimiters are not matched as delimiters.
	 *
	 * @ticket 61401
	 * @ticket 66138
	 *
	 * @dataProvider data_invalid_block_delimiters_as_html_comments
	 *
	 * @param string $html Input containing an invalid block delimiter.
	 */
	public function test_rejects_invalid_block_comment_delimiters_as_html_comments( $html ) {
		$processor = new WP_Block_Processor( "<!-- wp:tests/before /-->{$html}<!-- wp:tests/after /-->" );

		$processor->next_delimiter();
		$this->assertTrue(
			$processor->opens_block( 'tests/before' ),
			"Should have found the 'tests/before' block before the invalid block delimiter but found a '{$processor->get_block_type()}' instead."
		);

		$processor->next_token();
		$this->assertTrue(
			$processor->opens_block( 'freeform' ),
			"Should have found the malform block delimiter as an HTML comment, but found a '{$processor->get_block_type()}' instead."
		);

		$this->assertSame(
			$html,
			$processor->get_html_content(),
			'Failed to extract the proper HTML span.'
		);

		$processor->next_delimiter();
		$this->assertTrue(
			$processor->opens_block( 'tests/after' ),
			"Should have found the 'tests/after' block after the invalid block delimiter but found a '{$processor->get_block_type()}' instead."
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_invalid_block_delimiters_as_html_comments() {
		return array(
			'Shortest HTML comment'         => array( '<!-->' ),
			'Span-of-dashes'                => array( '<!------>' ),
			'Empty HTML comment'            => array( '<!-- -->' ),
			'HTML comment with exclamation' => array( '<!-- --! is not the end -->' ),
			'No spaces, minimal info'       => array( '<!--wp:block-->' ),
			'No spaces, minimal info, void' => array( '<!--wp:block/-->' ),
			'No spaces, empty JSON'         => array( '<!--wp:block{}-->' ),
			'No spaces, empty JSON, void'   => array( '<!--wp:block{}/-->' ),
			'No space before wp:'           => array( '<!--wp:block -->' ),
			'No space after name'           => array( '<!-- wp:block-->' ),
			'No space before JSON'          => array( '<!-- wp:block{} -->' ),
			'No space after JSON'           => array( '<!-- wp:block {}-->' ),
			'Missing wp:'                   => array( '<!-- core/paragraph -->' ),
			'Malformed wp:'                 => array( '<!-- wordpress:core/paragraph -->' ),
			'Malformed block namespace'     => array( '<!-- wp:3more/block -->' ),
			'Malformed block name'          => array( '<!-- wp:core/paragraph/variation -->' ),
			'Invalid block name characters' => array( '<!-- wp:core/32-block -->' ),
			'Dash run'                      => array( '<!--x-----y-->' ),
			'Dash run then bang'            => array( '<!--x---!y-->' ),
			'Bang then dashes'              => array( '<!--x--!-y-->' ),
			'Dash run then bang closer'     => array( '<!--x---!>' ),
			'Bang then dash then closer'    => array( '<!--x--!-->' ),
			'Long dash run'                 => array( '<!--x' . str_repeat( '-', 50000 ) . 'y-->' ),
		);
	}

	/**
	 * Verifies that HTML comments which end a document but which are not block
	 * delimiters are incorporated into the final HTML span.
	 *
	 * @ticket 66138
	 *
	 * @dataProvider data_terminal_non_delimiter_comments
	 *
	 * @param string $html Input ending in a non-delimiter HTML comment.
	 */
	public function test_preserves_terminal_non_delimiter_comments_as_html( string $html ): void {
		$processor = new WP_Block_Processor( $html );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found a single HTML span but found nothing: check test setup.'
		);

		$this->assertTrue(
			$processor->is_html(),
			'Should have matched an HTML span.'
		);

		$this->assertSame(
			$html,
			$processor->get_html_content(),
			'Should have preserved the complete terminal HTML span.'
		);

		$this->assertFalse(
			$processor->next_token(),
			'Should have only found one token, an HTML comment, but found more: check test setup.'
		);

		$this->assertNull(
			$processor->get_last_error(),
			'Should have finished without error.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function data_terminal_non_delimiter_comments(): array {
		return array(
			'Ordinary comment'           => array( 'content<!-- x -->' ),
			'Abrupt empty comment'       => array( 'content<!-->' ),
			'Rejected JSON attributes'   => array( 'content<!-- wp:a {x -->' ),
			'Exclamation comment ending' => array( 'content<!-- wp:a --!>' ),
		);
	}

	/**
	 * Verifies that incomplete HTML comments which could not produce delimiters
	 * are not considered incomplete input by the processor.
	 *
	 * Note that the block parsing operates first on block comment delimiters and
	 * then on HTML semantics. It’s technically possible for blocks to delimit
	 * invalid or non-well-formed HTML, so there’s no need to try and preserve
	 * other HTML boundaries in the parser the way the HTML API does.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_incomplete_html_comments_that_are_not_delimiters
	 *
	 * @param string $html Input containing an HTML comment that is both incomplete and
	 *                     cannot represent an incomplete block comment delimiter.
	 */
	public function test_unclosed_html_comment_non_delimiter_is_not_incomplete_input( $html ) {
		$processor = new WP_Block_Processor( "<!-- wp:group -->{$html}" );

		$this->assertTrue(
			$processor->next_delimiter(),
			'Should have found setup group block but found nothing: check test setup.'
		);

		$this->assertSame(
			'core/group',
			$processor->get_block_type(),
			"Should have found setup 'group' block: check test setup."
		);

		$this->assertFalse(
			$processor->next_delimiter(),
			"Should have found no other delimiters given the incomplete HTML comment, but found a '{$processor->get_block_type()}' instead."
		);

		$this->assertNull(
			$processor->get_last_error(),
			'Should have completed without reporting an error.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_incomplete_html_comments_that_are_not_delimiters() {
		return array(
			'Opening and non-whitespace' => array( '<!--[' ),
			'Non wp: token'              => array( '<!-- this is not a block' ),
			'Non-: after wp'             => array( '<!-- wpm' ),
			'Invalid namespace'          => array( '<!-- wp:)' ),
			'Invalid name'               => array( '<!-- wp:core//test' ),
			'Invalid full name'          => array( '<!-- wp:core/test/variation' ),
			'Missing final ->'           => array( '<!-- -' ),
			'Missing final > (has !)'    => array( '<!-- --!' ),
			'Missing final >'            => array( '<!-- --' ),
		);
	}

	/**
	 * Verifies that trailing bytes which could start a block comment delimiter
	 * are not reported as a delimiter.
	 *
	 * @ticket 66138
	 *
	 * @dataProvider data_documents_ending_in_a_partial_delimiter
	 *
	 * @covers ::next_token()
	 *
	 * @param string      $html        Input document.
	 * @param string[]    $block_types Printable block type of every delimiter in the document, in order.
	 * @param string|null $last_error  Expected error after scanning the entire document.
	 */
	public function test_reports_no_delimiter_for_partial_delimiter_at_end_of_document( $html, $block_types, $last_error ): void {
		$processor = new WP_Block_Processor( $html );

		$found = array();
		while ( $processor->next_delimiter() ) {
			$found[] = $processor->get_printable_block_type();
		}

		$this->assertSame(
			$block_types,
			$found,
			'Should have found only the delimiters which are in the document.'
		);

		$this->assertSame(
			$last_error,
			$processor->get_last_error(),
			'Should have reported the expected error after reaching the end of the document.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string[], 2: string|null}>
	 */
	public static function data_documents_ending_in_a_partial_delimiter(): array {
		return array(
			// Documents ending in a partial delimiter with no earlier delimiter.
			'Ends in <'                   => array( 'text<', array(), WP_Block_Processor::INCOMPLETE_INPUT ),
			'Ends in <!'                  => array( 'text<!', array(), WP_Block_Processor::INCOMPLETE_INPUT ),
			'Ends in <!-'                 => array( 'text<!-', array(), WP_Block_Processor::INCOMPLETE_INPUT ),

			// Documents ending in a partial delimiter after an earlier delimiter.
			'Opener, then ends in <'      => array( '<!-- wp:a -->text<', array( 'core/a' ), WP_Block_Processor::INCOMPLETE_INPUT ),
			'Opener, then ends in <!'     => array( '<!-- wp:a -->text<!', array( 'core/a' ), WP_Block_Processor::INCOMPLETE_INPUT ),
			'Opener, then ends in <!-'    => array( '<!-- wp:a -->text<!-', array( 'core/a' ), WP_Block_Processor::INCOMPLETE_INPUT ),
			'Void, then ends in <!-'      => array( '<!-- wp:a /-->text<!-', array( 'core/a' ), WP_Block_Processor::INCOMPLETE_INPUT ),
			'Closer, then ends in <'      => array( '<!-- /wp:a -->text<', array( 'core/a' ), WP_Block_Processor::INCOMPLETE_INPUT ),

			// Documents which do not end in a partial delimiter.
			'Contains < but ends in text' => array( 'a<b', array(), null ),
			'Opener and trailing text'    => array( '<!-- wp:a -->text', array( 'core/a' ), null ),
		);
	}

	/**
	 * Verifies that block delimiters are matched even with malformed
	 * JSON attributes as long as they start and end with curly brackets.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_invalid_block_json
	 *
	 * @param string $invalid_block_json Improperly-encoded JSON object.
	 */
	public function test_matches_block_with_invalid_json( $invalid_block_json ) {
		$processor = new WP_Block_Processor( "<!-- wp:block {$invalid_block_json} -->" );

		$processor->next_delimiter();
		$this->assertTrue(
			$processor->opens_block( 'core/block' ),
			'Should have found the test block but found nothing instead.'
		);

		$parsed_data          = $processor->allocate_and_return_parsed_attributes();
		$exported_parsed_data = var_export( $parsed_data, true );
		$exported_parsed_data = self::unhide_whitespace( $exported_parsed_data );
		$this->assertNull(
			$parsed_data,
			"Should have failed to parse JSON attributes, but found '{$exported_parsed_data}' instead."
		);

		$this->assertNotNull(
			$processor->get_last_json_error(),
			'Should have reported an error when attempting to parse JSON attributes.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_invalid_block_json() {
		return array(
			'Extra opening {' => array( '{{}' ),
			'Extra closing }' => array( '{}}' ),
			'Unquoted string' => array( '{"name": block}' ),
			'Invalid number'  => array( '{"level": 14e6e7-3}' ),
		);
	}

	/**
	 * Verifies that when there appears to be non-JSON-object content between the block name
	 * and the end, that the parser treats the span as a normal HTML comment.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_unrecognizable_block_json
	 *
	 * @param string $non_json_content Something which might appear in the place of the JSON
	 *                                 attributes but which is missing the starting and ending
	 *                                 curly brackets.
	 */
	public function test_does_not_match_block_with_unterminated_json( $non_json_content ) {
		$processor = new WP_Block_Processor( "<!-- wp:block {$non_json_content} -->" );

		$this->assertFalse(
			$processor->next_delimiter(),
			"Should have failed to find block delimiter but found '{$processor->get_block_type()}' instead."
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_unrecognizable_block_json() {
		return array(
			'Empty list'         => array( '[]' ),
			'Non-empty list'     => array( '[1, 2, 3]' ),
			'Nested list'        => array( '[{"type": "broken"}]' ),
			'True'               => array( 'true' ),
			'False'              => array( 'false' ),
			'null'               => array( 'null' ),
			'Number (36)'        => array( '36' ),
			'Number (3.141e0)'   => array( '3.141e0' ),
			'Letters'            => array( 'not_even_json' ),
			'Parentheses'        => array( '()' ),
			'Emoji'              => array( '🥳' ),
			'Canadian Syllabics' => array( 'ᐸint32ᐳ' ),
		);
	}

	/**
	 * Verifies that a delimiter with content after the JSON attributes is not treated as a delimiter.
	 *
	 * @ticket 61401
	 */
	public function test_does_not_match_block_with_content_after_json() {
		$processor = new WP_Block_Processor( '<!-- wp:block {"has_stuff": true} --><!-- wp:block {"has_stuff": true} "not allowed" -->' );

		$this->assertTrue(
			$processor->next_delimiter(),
			'Should have found the first valid delimiter but didn’t: check test setup.'
		);

		$this->assertFalse(
			$processor->next_delimiter(),
			"Should have failed to find block delimiter but found '{$processor->get_block_type()}' instead."
		);
	}

	/**
	 * Verifies that a delimiter does not span the end of the comment it started in.
	 *
	 * An HTML comment ends at its first `-->` or `--!>`. The scan looked only for
	 * `-->`, so a comment ended by `--!>` was stepped over and a later `-->` was
	 * taken as the end of the delimiter, producing a delimiter which spanned two
	 * comments.
	 *
	 * @ticket 66138
	 *
	 * @dataProvider data_delimiters_and_comment_endings
	 *
	 * @param string   $html        Document to scan.
	 * @param string[] $block_types Printable block type of every delimiter in the document, in order.
	 */
	public function test_delimiter_does_not_span_a_comment_ending( string $html, array $block_types ): void {
		$processor = new WP_Block_Processor( $html );

		$found = array();
		while ( $processor->next_delimiter() ) {
			$found[] = $processor->get_printable_block_type();
		}

		$this->assertSame(
			$block_types,
			$found,
			'Should have found only the delimiters which are in the document.'
		);
	}

	/**
	 * Verifies that a comment ended by `--!>` at the end of the document is not
	 * reported as incomplete input: the comment is closed, so no delimiter could
	 * be completed by further input.
	 *
	 * @ticket 66138
	 */
	public function test_exclamation_ending_at_end_of_document_is_not_incomplete_input(): void {
		$processor = new WP_Block_Processor( '<!-- wp:a {"k":"x --!>' );

		$this->assertFalse(
			$processor->next_delimiter(),
			"Should have found no delimiter but found a '{$processor->get_block_type()}' instead."
		);

		$this->assertNull(
			$processor->get_last_error(),
			'Should have completed without reporting an error.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	public static function data_delimiters_and_comment_endings(): array {
		return array(
			// The comment ended at `--!>`, so the later `-->` is not the delimiter's end.
			'Spans an exclamation ending'      => array( '<!-- wp:a {"k":"x --!><!-- y"} -->', array() ),
			'Spans two exclamation endings'    => array( '<!-- wp:a {"k":"x --!><!-- y --!><!-- z"} -->', array() ),
			'Exclamation ending at the end'    => array( '<!-- wp:a {"k":"x --!>', array() ),
			'Repeated exclamation endings'     => array( str_repeat( '<!-- wp:a {"k":" --!>', 100 ) . '"} -->', array() ),

			// Rejected for other reasons, asserted so the comment ending is not what rescues them.
			'Exclamation ending, no JSON'      => array( '<!-- wp:a --!><!-- "} -->', array() ),
			'Opening inside a dashed comment'  => array( '<!---<!-- wp:a {"k":1} -->', array() ),

			// Delimiters which stay inside one comment are unaffected.
			'Plain delimiter'                  => array( '<!-- wp:a -->', array( 'core/a' ) ),
			'Delimiter with attributes'        => array( '<!-- wp:a {"k":1} -->', array( 'core/a' ) ),
			'Void delimiter'                   => array( '<!-- wp:a {"k":1} /-->', array( 'core/a' ) ),
			'Hyphens inside the attributes'    => array( '<!-- wp:a {"k":"x--y"} -->', array( 'core/a' ) ),
			'Dash run inside the attributes'   => array( '<!-- wp:a {"k":"x-----y"} -->', array( 'core/a' ) ),
			'Dash run then bang'               => array( '<!-- wp:a {"k":"x---!y"} -->', array( 'core/a' ) ),
			'Bang then dashes'                 => array( '<!-- wp:a {"k":"x--!-y"} -->', array( 'core/a' ) ),
			'Dashes before the closer'         => array( '<!-- wp:a {"k":"x--"} -->', array( 'core/a' ) ),
			'Dash run before a space closer'   => array( '<!-- wp:a {"k":"x"} --- -->', array() ),
			'Delimiter after a closed comment' => array( '<!-- x --!><!-- wp:a {"k":1} -->', array( 'core/a' ) ),
		);
	}

	/**
	 * Verifies that a comment whose JSON attributes are rejected is skipped whole.
	 *
	 * A block delimiter is a single HTML comment. When the content after the JSON
	 * attributes rules out a delimiter, the scan resumes after that comment, not one
	 * byte later, so a `<!--` inside the comment's text is not treated as the start
	 * of another delimiter.
	 *
	 * @ticket 66138
	 *
	 * @dataProvider data_comments_with_rejected_json_attributes
	 *
	 * @param string   $html        Document to scan.
	 * @param string[] $block_types Printable block type of every delimiter in the document, in order.
	 */
	public function test_skips_the_whole_comment_when_the_json_attributes_are_rejected( string $html, array $block_types ): void {
		$processor = new WP_Block_Processor( $html );

		$found = array();
		while ( $processor->next_delimiter() ) {
			$found[] = $processor->get_printable_block_type();
		}

		$this->assertSame(
			$block_types,
			$found,
			'Should have found only the delimiters which are in the document.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	public static function data_comments_with_rejected_json_attributes(): array {
		return array(
			// A `<!--` inside the comment's text does not start a delimiter.
			'Opening inside the comment'      => array( '<!-- wp:a {x <!-- wp:b -->', array() ),
			'Void opening inside the comment' => array( '<!-- wp:a {x <!-- wp:b /-->', array() ),
			'Closer inside the comment'       => array( '<!-- wp:a {x <!-- /wp:b -->', array() ),

			// A delimiter in a later comment is still found.
			'Delimiter in the next comment'   => array( '<!-- wp:a {x --><!-- wp:b -->', array( 'core/b' ) ),
			'Content after the JSON'          => array( '<!-- wp:a {"k":1} x --><!-- wp:b -->', array( 'core/b' ) ),
			'Valid delimiter first'           => array( '<!-- wp:a {"k":1} --><!-- wp:b {y -->', array( 'core/a' ) ),
		);
	}

	/**
	 * Verifies that the appropriate block delimiter type is reported for a matched delimiter.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_delimiters_and_their_types
	 *
	 * @param string   $html                 Contains a single block delimiter.
	 * @param string   $delimiter_type       Expected type of delimiter.
	 * @param int|null $skip_delimiter_count Optional. Skip this many delimiters before testing.
	 *                                       Default is to skip none; start at the first one.
	 */
	public function test_reports_proper_delimiter_type( $html, $delimiter_type, $skip_delimiter_count = 0 ) {
		$processor = new WP_Block_Processor( $html );

		while ( $skip_delimiter_count-- > 0 ) {
			$processor->next_token();
		}

		$this->assertTrue(
			$processor->next_token(),
			'Should have found test block delimiter but found nothing instead.'
		);

		$this->assertSame(
			$delimiter_type,
			$processor->get_delimiter_type(),
			'Failed to match the expected delimiter type (opener/closer/void)'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_delimiters_and_their_types() {
		return array(
			'Void'                         => array( '<!-- wp:void /-->', WP_Block_Processor::VOID ),
			'Void, full name'              => array( '<!-- wp:core/void /-->', WP_Block_Processor::VOID ),
			'Opener'                       => array( '<!-- wp:paragraph -->', WP_Block_Processor::OPENER ),
			'Opener, full name'            => array( '<!-- wp:core/list -->', WP_Block_Processor::OPENER ),
			'Unexpected Closer'            => array( '<!-- /wp:paragraph -->', WP_Block_Processor::CLOSER ),
			'Unexpected Closer, full name' => array( '<!-- /wp:core/list -->', WP_Block_Processor::CLOSER ),
			'Closer'                       => array( '<!-- wp:paragraph --><!-- /wp:paragraph -->', WP_Block_Processor::CLOSER, 1 ),
			'Closer, full name'            => array( '<!-- wp:core/list --><!-- /wp:core/list -->', WP_Block_Processor::CLOSER, 1 ),
		);
	}

	/**
	 * Verifies that `get_delimiter_type()` returns `null` before finding any delimiters.
	 *
	 * @ticket 61401
	 */
	public function test_reports_no_delimiter_type_before_scanning() {
		$processor = new WP_Block_Processor( '<!-- wp:any/content -->' );

		$this->assertNull(
			$processor->get_delimiter_type(),
			'Should not have returned a delimiter type before matching any delimiters.'
		);
	}

	/**
	 * Verifies that `get_delimiter_type()` returns `null` after scanning the last delimiter.
	 *
	 * @ticket 61401
	 */
	public function test_reports_no_delimiter_type_after_scanning() {
		$processor = new WP_Block_Processor( '<!-- wp:any/content -->' );

		while ( $processor->next_token() ) {
			continue;
		}

		$this->assertNull(
			$processor->get_delimiter_type(),
			'Should not have returned a delimiter type before matching any delimiters.'
		);
	}

	/**
	 * Verifies that `get_delimiter_type()` returns `null` after encountering an error.
	 *
	 * @ticket 61401
	 */
	public function test_reports_no_delimiter_type_after_an_error() {
		$processor = new WP_Block_Processor( '<!-- wp:incomplete/blo' );

		while ( $processor->next_token() ) {
			continue;
		}

		$this->assertSame(
			WP_Block_Processor::INCOMPLETE_INPUT,
			$processor->get_last_error(),
			'Should have found incomplete input but found a token: check test setup.'
		);

		$this->assertNull(
			$processor->get_delimiter_type(),
			'Should not have returned a delimiter type before matching any delimiters.'
		);
	}

	/**
	 * Verifies that the appropriate block type is reported for a matched delimiter.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_delimiters_and_their_block_types
	 */
	public function test_reports_proper_block_type( $html, $block_type ) {
		$processor = new WP_Block_Processor( $html );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found test block delimiter but found nothing instead.'
		);

		$this->assertSame(
			$block_type,
			$processor->get_block_type() ?? 'core/freeform',
			'Should have found the expected block type.'
		);

		$this->assertSame(
			$block_type,
			$processor->get_printable_block_type() ?? 'core/freeform',
			'Should have found the expected printable block type.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_delimiters_and_their_block_types() {
		return array(
			'Opener, core/group' => array( '<!-- wp:core/group -->', 'core/group' ),
			'Void, core/group'   => array( '<!-- wp:core/group /-->', 'core/group' ),
			'Closer, core/group' => array( '<!-- /wp:core/group -->', 'core/group' ),
			'Opener, group'      => array( '<!-- wp:group -->', 'core/group' ),
			'Void, group'        => array( '<!-- wp:group /-->', 'core/group' ),
			'Closer, group'      => array( '<!-- /wp:group -->', 'core/group' ),
			'Opener, my/group'   => array( '<!-- wp:my/group -->', 'my/group' ),
			'Void, thy/group'    => array( '<!-- wp:thy/group /-->', 'thy/group' ),
			'Closer, the5/group' => array( '<!-- /wp:the-5/group -->', 'the-5/group' ),
			'Freeform content'   => array( 'Not a block, but at the top level.', 'core/freeform' ),
		);
	}

	/**
	 * Verifies that the presence of the void flag is properly reported
	 * regardless of a conflict with a closing black.
	 *
	 * When block delimiters contain both the void flag and the closing flag,
	 * it shall be interpreted as a void block to match the behavior of
	 * the spec parser, but the block processor exposes the closing flag to
	 * allow for user-space code to make its own determination.
	 *
	 * @ticket 61401
	 */
	public function test_reports_presence_of_void_flag() {
		$html      = '<!-- wp:void-and-closed --><!-- wp:void /--><!-- /wp:void-and-closed /-->';
		$processor = new WP_Block_Processor( $html );

		// Test the opening delimiter.

		$this->assertTrue(
			$processor->next_delimiter(),
			"Should have found opening 'void-and-closed' block delimiter but found nothing: check test setup."
		);

		$this->assertSame(
			'core/void-and-closed',
			$processor->get_block_type(),
			"Should have found opening 'void-and-closed' block delimiter: check test setup."
		);

		$this->assertSame(
			WP_Block_Processor::OPENER,
			$processor->get_delimiter_type(),
			'Should have found an opening delimiter: check test setup.'
		);

		$this->assertFalse(
			$processor->has_closing_flag(),
			'Should not have indicated the presence of the closing flag on an opening block.'
		);

		// Test the void delimiter.

		$this->assertTrue(
			$processor->next_delimiter(),
			"Should have found the void 'void' block delimiter but found nothing: check test setup."
		);

		$this->assertSame(
			'core/void',
			$processor->get_block_type(),
			"Should have found opening 'void-and-closed' block delimiter: check test setup."
		);

		$this->assertSame(
			WP_Block_Processor::VOID,
			$processor->get_delimiter_type(),
			'Should have found a void delimiter: check test setup.'
		);

		$this->assertFalse(
			$processor->has_closing_flag(),
			'Should not have indicated the presence of the closing flag on the pure void block.'
		);

		// Test the void/closing delimiter.

		$this->assertTrue(
			$processor->next_delimiter(),
			"Should have found closing 'void-and-closed' block delimiter but found nothing: check test setup."
		);

		$this->assertSame(
			'core/void-and-closed',
			$processor->get_block_type(),
			"Should have found closing 'void-and-closed' block delimiter: check test setup."
		);

		$this->assertSame(
			WP_Block_Processor::VOID,
			$processor->get_delimiter_type(),
			'Should have found a closing delimiter: check test setup.'
		);

		$this->assertTrue(
			$processor->has_closing_flag(),
			'Should have indicated the presence of the closing flag on a block with both the closing and void flags.'
		);
	}

	/**
	 * Verifies that the processor indicates if the currently-matched delimiter
	 * is of a given block type.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_delimiters_and_their_block_types
	 *
	 * @param string $html       Contains a single delimiter.
	 * @param string $block_type Fully-qualified block type.
	 */
	public function test_reports_if_block_is_of_type( $html, $block_type ) {
		$processor = new WP_Block_Processor( $html );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found test block delimiter but found nothing instead: check test setup.'
		);

		$this->assertTrue(
			$processor->is_block_type( $block_type ),
			"Should have found the block to be of type '{$block_type}', detected type is '{$processor->get_block_type()}'."
		);

		if ( str_starts_with( $block_type, 'core/' ) ) {
			// Prune off core namespace and detect implicit namespace.
			$block_name = substr( $block_type, strlen( 'core/' ) );

			$this->assertTrue(
				$processor->is_block_type( $block_name ),
				"Should have found the block to be of core type '{$block_name}', detected type is '{$processor->get_block_type()}'."
			);
		}
	}

	/**
	 * Verifies that innerHTML only matches as a block type when checking with the wildcard '*'.
	 *
	 * @ticket 64485
	 *
	 * @covers ::is_block_type()
	 */
	public function test_inner_html_is_only_a_block_type_match_with_the_wildcard() {
		$processor = new WP_Block_Processor( '0<!-- wp:b1 -->1<!-- wp:b2 -->' );

		$processor->next_token();
		$this->assertTrue(
			$processor->is_block_type( 'freeform' ),
			'Failed to detect top-level freeform HTML as freeform block: check test setup.'
		);

		$processor->next_token();
		$this->assertTrue(
			$processor->is_block_type( 'b1' ),
			'Failed to detect opening delimiter as b1 block type: check test setup.'
		);

		$processor->next_token();
		$this->assertFalse(
			(
				$processor->is_block_type( 'freeform' ) ||
				$processor->is_block_type( 'b1' ) ||
				$processor->is_block_type( 'core/freeform' ) ||
				$processor->is_block_type( 'core/b1' ) ||
				$processor->is_block_type( '' )
			),
			'Failed to reject innerHTML as a matched block type.'
		);

		$this->assertTrue(
			$processor->is_block_type( '*' ),
			'Failed to accept innerHTML as a wildcard block-type match.'
		);
	}

	/**
	 * Verifies that the processor indicates if the currently-matched delimiter
	 * opens a block of a given block type. This is true for openers and void delimiters.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_delimiters_and_their_block_types
	 *
	 * @param string $html       Contains a single delimiter.
	 * @param string $block_type Fully-qualified block type.
	 */
	public function test_reports_if_block_opens_type( $html, $block_type ) {
		$processor = new WP_Block_Processor( $html );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found test block delimiter but found nothing instead: check test setup.'
		);

		if ( WP_Block_Processor::CLOSER === $processor->get_delimiter_type() ) {
			$this->assertFalse(
				$processor->opens_block( $block_type ),
				'Should not have indicated that a closing delimiter opens a block.'
			);
			return;
		}

		$this->assertTrue(
			$processor->opens_block( $block_type ),
			"Should have indicating opening of type '{$block_type}', detected type is '{$processor->get_block_type()}'."
		);

		if ( str_starts_with( $block_type, 'core/' ) ) {
			// Prune off core namespace and detect implicit namespace.
			$block_name = substr( $block_type, strlen( 'core/' ) );

			$this->assertTrue(
				$processor->opens_block( $block_name ),
				"Should have indicated opening of core type '{$block_name}', detected type is '{$processor->get_block_type()}'."
			);
		}
	}

	/**
	 * Verifies that asking if a delimiter opens a block ignores the block type
	 * if none are provided in the explicit limiting list.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_delimiters_and_their_block_types
	 *
	 * @param string $html       Contains a single delimiter.
	 * @param string $block_type Fully-qualified block type (ignored but present due to shared data provider).
	 */
	public function test_opens_block_with_no_explicit_types_ignores_block_type( $html, $block_type ) {
		$processor = new WP_Block_Processor( $html );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found test block delimiter but found nothing instead: check test setup.'
		);

		if ( WP_Block_Processor::CLOSER === $processor->get_delimiter_type() ) {
			$this->assertFalse(
				$processor->opens_block(),
				'Should not have indicated that a closing delimiter opens a block.'
			);
		} else {
			$this->assertTrue(
				$processor->opens_block(),
				"Should have indicated that a '{$processor->get_delimiter_type()}' delimiter opens a block."
			);
		}
	}

	/**
	 * Verifies that when given multiple potential block types, that `opens_block()` properly
	 * indicates if the currently-matched block is an opening for at least one of them.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_delimiters_and_sets_of_block_types
	 *
	 * @param string   $html        Contains a single block delimiter.
	 * @param string[] $block_types Contains one or more block types, fully qualified or not.
	 * @param bool     $is_a_match  Indicates if the provided HTML contains a block of the type in the given set.
	 */
	public function test_opens_block_checks_against_multiple_provided_block_types( $html, $block_types, $is_a_match ) {
		$processor = new WP_Block_Processor( $html );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found test setup block but found none: check test setup.'
		);

		$joined_types = implode( ', ', $block_types );

		if ( $is_a_match ) {
			$this->assertTrue(
				$processor->opens_block( ...$block_types ),
				"Should have found that delimiter (type {$processor->get_block_type()}) opens one of the following block types: {$joined_types}."
			);
		} else {
			$this->assertFalse(
				$processor->opens_block( ...$block_types ),
				"Should not have found that delimiter (type {$processor->get_block_type()}) opens one of the following block types: {$joined_types}."
			);
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_delimiters_and_sets_of_block_types() {
		return array(
			// Positive matches.
			'type "test", first in set'                    => array( '<!-- wp:test -->', array( 'test', 'tossed', 'tess' ), true ),
			'type "core/test", first in set'               => array( '<!-- wp:core/test -->', array( 'test', 'tossed', 'tess' ), true ),
			'type "test", middle of set'                   => array( '<!-- wp:test -->', array( 'tust', 'test', 'tossed', 'tess' ), true ),
			'type "core/test", middle of set'              => array( '<!-- wp:core/test -->', array( 'tust', 'test', 'tossed', 'tess' ), true ),
			'type "test", last in set'                     => array( '<!-- wp:test -->', array( 'tust', 'tossed', 'tess', 'test' ), true ),
			'type "core/test", last in set'                => array( '<!-- wp:core/test -->', array( 'tust', 'tossed', 'tess', 'core/test' ), true ),
			'type "test", core/test first in set'          => array( '<!-- wp:test -->', array( 'core/test', 'tossed', 'tess' ), true ),
			'type "core/test", core/test first in set'     => array( '<!-- wp:core/test -->', array( 'core/test', 'tossed', 'tess' ), true ),
			'type "test", core/test in middle of set'      => array( '<!-- wp:test -->', array( 'tust', 'core/test', 'tossed', 'tess' ), true ),
			'type "core/test", core/test in middle of set' => array( '<!-- wp:core/test -->', array( 'tust', 'core/test', 'tossed', 'tess' ), true ),
			'type "test", core/test last in set'           => array( '<!-- wp:test -->', array( 'tust', 'tossed', 'tess', 'core/test' ), true ),
			'type "core/test", core/test last in set'      => array( '<!-- wp:core/test -->', array( 'tust', 'tossed', 'tess', 'core/test' ), true ),
			'non-core, fully-qualified'                    => array( '<!-- wp:test/block -->', array( 'test/ship', 'test/block', 'test/wheel' ), true ),

			// Negative matches.
			'type "test", not in set'                      => array( '<!-- wp:test -->', array( 'text', 'core/text', 'my/test' ), false ),
			'type "core/test", not in set'                 => array( '<!-- wp:core/test -->', array( 'text', 'core/text', 'my/test' ), false ),
			'type "next-dev/code", not in set'             => array( '<!-- wp:next-dev/code -->', array( 'code', 'new/code', 'dev/code' ), false ),

			// Top-level freeform HTML content.
			'Freeform content'                             => array( 'Just some HTML', array( '*', 'core/freeform', 'freeform' ), true ),
		);
	}

	/**
	 * Verifies that when scanning and visiting freeform blocks, that they
	 * return the appropriate information.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_freeform_blocks_and_delimiter_indices
	 *
	 * @param string $html        Contains a freeform block after zero or more delimiters.
	 * @param int    $freeform_at Freeform is located after this many other delimiters.
	 */
	public function test_indicates_if_matched_delimiter_is_freeform( $html, $freeform_at ) {
		$processor = new WP_Block_Processor( $html );

		for ( $i = 0; $i < $freeform_at; $i++ ) {
			$processor->next_token();
			$this->assertFalse(
				$processor->is_block_type( 'freeform' ),
				"Improperly detected {$processor->get_printable_block_type()} as freeform HTML."
			);
		}

		// Opening delimiter.

		$this->assertTrue(
			$processor->next_token(),
			'Should have found the freeform content but didn’t: check test setup.'
		);

		$this->assertNull(
			$processor->get_block_type(),
			'Should have found a freeform block.'
		);

		$this->assertTrue(
			$processor->is_html(),
			'Should have identified the delimiter as freeform.'
		);

		$this->assertSame(
			WP_Block_Processor::VOID,
			$processor->get_delimiter_type(),
			'Should have stopped first on a freeform block.'
		);

		$this->assertTrue(
			$processor->opens_block( 'freeform' ),
			'Should indicate that this (implicit) delimiter opens a freeform block (without the Core namespace).'
		);

		$this->assertTrue(
			$processor->is_block_type( 'freeform' ),
			'Should indicate that this (implicit) delimiter is freeform (without the Core namespace).'
		);

		$this->assertTrue(
			$processor->opens_block( 'core/freeform' ),
			'Should indicate that this (implicit) delimiter opens a freeform block (fully-qualified).'
		);

		$this->assertTrue(
			$processor->is_block_type( 'core/freeform' ),
			'Should indicate that this (implicit) delimiter is freeform (fully-qualified).'
		);

		$this->assertNull(
			$processor->allocate_and_return_parsed_attributes(),
			'Should not find any attributes on any freeform content.'
		);

		if ( $processor->next_token() ) {
			$this->assertFalse(
				$processor->is_html(),
				'Should have found an explicit token delimiter after the freeform content.'
			);
		} else {
			$this->assertFalse(
				$processor->next_token(),
				"Should have terminated after finding the trailing freeform content but found a '{$processor->get_printable_block_type()}' instead."
			);
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_freeform_blocks_and_delimiter_indices() {
		return array(
			'Only non-block content (one freeform)'     => array( 'this is not inside a block', 0 ),
			'Freeform before a block'                   => array( 'before the block<!-- wp:suffix /-->', 0 ),
			'Freeform after a block'                    => array( '<!-- wp:prefix /-->after the block', 1 ),
			'Freeform between blocks'                   => array( '<!-- wp:prefix /-->after the block<!-- wp:suffix /-->', 1 ),
			'Visits only freeform HTML, not inner HTML' => array( '<!-- wp:block -->this is innerHTML<!-- /wp:block -->this is freeform', 3 ),
		);
	}

	/**
	 * Verifies that the freeform functions do not report freeform content
	 * when explicit delimiters are matched.
	 *
	 * @ticket 61401
	 */
	public function test_actual_delimiters_are_not_freeform() {
		$processor = new WP_Block_Processor( "<!-- wp:group --> \f\t\r\n <!-- /wp:group -->" );

		// Opening block.

		$this->assertTrue(
			$processor->next_token(),
			"Should have found opening 'group' test block: check test setup."
		);

		$this->assertFalse(
			$processor->is_html(),
			"Should not have reported the opening 'group' block as freeform."
		);

		$this->assertFalse(
			$processor->is_non_whitespace_html(),
			"Should not have reported the opening 'group' block as non-whitespace freeform."
		);

		// Freeform block (implicit) opener.

		$this->assertTrue(
			$processor->next_token(),
			'Should have found (implicit) freeform test block: check test setup.'
		);

		$this->assertTrue(
			$processor->is_html(),
			'Should have reported the (implicit) opening freeform delimiter.'
		);

		$this->assertFalse(
			$processor->is_non_whitespace_html(),
			'Should have reported the (implicit) opening freeform delimiter as whitespace-only.'
		);

		// Closing block.

		$this->assertTrue(
			$processor->next_token(),
			"Should have found closing 'group' test block: check test setup."
		);

		$this->assertFalse(
			$processor->is_html(),
			"Should not have reported the closing 'group' block as freeform."
		);

		$this->assertFalse(
			$processor->is_non_whitespace_html(),
			"Should not have reported the closing 'group' block as non-whitespace freeform."
		);
	}

	/**
	 * Verifies that whitespace-only freeform content is properly indicated.
	 *
	 * This is used to skip over whitespace-only freeform content which is
	 * usually produced by {@see \serialize_blocks()} for clearer formatting.
	 *
	 * @ticket 61401
	 */
	public function test_indicates_if_freeform_content_is_only_whitespace() {
		$processor = new WP_Block_Processor(
			<<<HTML
this is freeform but between the next two blocks is
another freeform block whose content is a newline
<!-- wp:separator /-->
<!-- wp:ladder /-->
HTML
		);

		$this->assertTrue(
			$processor->next_delimiter( '*' ),
			'Should have found the first freeform block: check test setup.'
		);

		$this->assertNull(
			$processor->get_block_type(),
			'Should have identified the first (implicit) delimiter as freeform.'
		);

		$this->assertTrue(
			$processor->is_html(),
			'Should have identified the first delimiter as (implicit) freeform.'
		);

		$this->assertTrue(
			$processor->is_non_whitespace_html(),
			'Should have identified that the freeform block contains non-whitespace content.'
		);

		$this->assertTrue(
			$processor->next_delimiter(),
			"Should have found the first explicit 'separator' delimiter: check test setup."
		);

		$this->assertSame(
			'core/separator',
			$processor->get_block_type(),
			"Should have found the 'separator' delimiter: check test setup."
		);

		$this->assertTrue(
			$processor->next_delimiter( '*' ),
			'Should have found the second implicit freeform delimiter.'
		);

		$this->assertTrue(
			$processor->is_html(),
			'Should have identified the second (implicit) freeform opening delimiter.'
		);

		$this->assertFalse(
			$processor->is_non_whitespace_html(),
			'Should have identified that the second freeform block contains only whitespace content.'
		);

		$this->assertTrue(
			$processor->next_delimiter(),
			"Should have found the final 'ladder' delimiter."
		);

		$this->assertSame(
			'core/ladder',
			$processor->get_block_type(),
			"Should have identified the final delimiter as a 'core/ladder' type: check test setup."
		);
	}

	/**
	 * Verifies that `get_attributes()` throws because it’s unsupported at the moment.
	 *
	 * This test should be changed if and when lazy attribute parsing is added.
	 *
	 * @ticket 61401
	 */
	public function test_get_attributes_currently_throws() {
		$processor = new WP_Block_Processor( '<!-- wp:test {"not": "yet supported"} -->' );

		$this->assertTrue(
			$processor->next_delimiter(),
			'Should have found the "test" setup delimiter but found nothing: check test setup.'
		);

		$this->assertSame(
			array( 'not' => 'yet supported' ),
			$processor->allocate_and_return_parsed_attributes(),
			'Should have read eagerly-parsed block attributes: check test setup.'
		);

		$this->expectExceptionMessage( 'Lazy attribute parsing not yet supported' );
		$processor->get_attributes();
	}

	/**
	 * Verifies that the processor reports the appropriate string indices for each delimiter.
	 *
	 * @ticket 61401
	 *
	 * @dataProvider data_content_and_delimiter_spans
	 *
	 * @param string $html Contains one or more block delimiters,
	 *                     including implicit freeform delimiters.
	 * @param int[] $spans For each delimiter in `$html`, a [ start, length ]
	 *                     pair representing the textual span of the delimiter.
	 */
	public function test_returns_appropriate_span_for_delimiters( $html, ...$spans ) {
		$processor = new WP_Block_Processor( $html );

		if ( 0 === count( $spans ) ) {
			$this->assertNull(
				$processor->get_span(),
				'Should not have returned any span when not matched on a delimiter.'
			);
			return;
		}

		foreach ( $spans as $i => $span ) {
			$this->assertTrue(
				$processor->next_token(),
				"Should have found delimiter in position {$i} but found nothing: check test setup."
			);

			$reported = $processor->get_span();
			$this->assertSame(
				$span,
				array( $reported->start, $reported->length ),
				'Should have reported the proper span of text covered by the delimiter.'
			);
		}

		$this->assertFalse(
			$processor->next_token(),
			'Should not have found any additional delimiters: check test setup.'
		);

		$this->assertNull(
			$processor->get_span(),
			'Should not have returned any span after finishing the scan of a document.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_content_and_delimiter_spans() {
		return array(
			'Before matching' => array( 'Blocks <!-- wp:will/not --> advance yet' ),
			'Only freeform'   => array( 'Have a lovely day.', array( 0, 18 ) ),
			'Only void'       => array( '<!-- wp:into/abyss /-->', array( 0, 23 ) ),
			'Mixed'           => array( '<!-- wp:pw --><><!-- /wp:pw -->', array( 0, 14 ), array( 14, 2 ), array( 16, 15 ) ),
		);
	}

	/**
	 * Verifies that next_block( $block_type ) scans directly to the appropriate tokens.
	 *
	 * @ticket 64485
	 *
	 * @dataProvider data_markup_with_block_of_given_type
	 *
	 * @param string $html       Contains block markup, including the tested block type.
	 * @param string $block_type Jump to this block type.
	 */
	public function test_scans_directly_to_requested_block_type( string $html, string $block_type ) {
		$processor = new WP_Block_Processor( $html );

		$this->assertTrue(
			$processor->next_block( $block_type ),
			'Failed to find block of requested type.'
		);

		$full_block_type = WP_Block_Processor::normalize_block_type( $block_type );

		if ( 'core/freeform' === $full_block_type ) {
			$this->assertTrue(
				$processor->is_html(),
				'Failed to match on HTML token when looking for freeform content.'
			);

			$this->assertSame(
				0,
				$processor->get_depth(),
				'Failed to scan to top-level freeform content when searching for freeform.'
			);
		} else {
			$this->assertFalse(
				$processor->is_html(),
				'Matched on HTML token when looking for block delimiter.'
			);
		}

		$this->assertSame(
			$full_block_type,
			$processor->get_printable_block_type(),
			'Scanned to token of wrong block type.'
		);
	}

	/**
	 * Ensures that block extraction matches the behavior of the default block parser.
	 *
	 * @ticket 64537
	 *
	 * @dataProvider data_various_block_posts
	 *
	 * @param string $test_document An HTML document to parse as blocks.
	 */
	public function test_extracts_equivalent_parses_as_parse_blocks( string $test_document ) {
		$processor = new WP_Block_Processor( $test_document );
		$blocks    = array();

		while ( $processor->next_block( '*' ) ) {
			$blocks[] = $processor->extract_full_block_and_advance();
		}

		$this->assertSame(
			parse_blocks( $test_document ),
			$blocks,
			'Failed to properly parse the block structure.'
		);
	}

	/**
	 * Ensures that block extraction stops on the closing delimiter of a block with inner
	 * content, on freeform HTML, or on the token following a void block.
	 *
	 * @ticket 66138
	 *
	 * @dataProvider data_extraction_stop_tokens
	 *
	 * @param string      $test_document An HTML document containing blocks.
	 * @param string      $block_type    Block type at which to start extraction.
	 * @param string|null $stop_token    Token on which extraction should stop, or null if
	 *                                   extraction should reach the end of the document.
	 */
	public function test_extraction_stops_on_expected_token( string $test_document, string $block_type, ?string $stop_token ): void {
		$processor = new WP_Block_Processor( $test_document );
		$this->assertTrue(
			$processor->next_block( $block_type ),
			"Failed to find a block of type '{$block_type}'."
		);

		$processor->extract_full_block_and_advance();
		$span = $processor->get_span();

		$this->assertSame(
			$stop_token,
			isset( $span ) ? substr( $test_document, $span->start, $span->length ) : null,
			'Stopped on the wrong token after extracting a block.'
		);
	}

	/**
	 * Ensures that inner HTML at the end of incomplete input appears only in the block containing it.
	 *
	 * @ticket 66138
	 */
	public function test_extraction_does_not_copy_incomplete_inner_html_into_parent_block(): void {
		$processor = new WP_Block_Processor( '<!-- wp:g --><!-- wp:p -->y<' );
		$this->assertTrue( $processor->next_block( 'g' ), "Failed to find a block of type 'g'." );
		$group = $processor->extract_full_block_and_advance();
		$this->assertIsArray( $group );
		$this->assertGreaterThan( 0, count( $group['innerBlocks'] ) );
		$this->assertIsArray( $group['innerBlocks'][0] );

		$this->assertSame( array( null ), $group['innerContent'], 'Copied inner HTML into the parent block.' );
		$this->assertSame( array( 'y' ), $group['innerBlocks'][0]['innerContent'], 'Failed to extract inner HTML of the inner block.' );
		$this->assertSame( WP_Block_Processor::INCOMPLETE_INPUT, $processor->get_last_error(), 'Failed to report incomplete input.' );
		$this->assertSame( 'y', $processor->get_html_content(), 'Stopped on the wrong token after extracting a block from incomplete input.' );
	}

	/**
	 * Verifies that a closer on an empty stack records the
	 * unexpected-closer signal, that the walk continues to the next
	 * token, and that the signal persists on advance.
	 */
	public function test_unexpected_closer_on_empty_stack_is_non_fatal_and_persists_on_advance() {
		$processor = new WP_Block_Processor( '<!-- /wp:paragraph --><!-- wp:paragraph --><p>After</p><!-- /wp:paragraph -->' );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found the stray closer token but found nothing: check test setup.'
		);
		$this->assertSame(
			WP_Block_Processor::CLOSER,
			$processor->get_delimiter_type(),
			'Should have found a closing delimiter.'
		);
		$this->assertSame(
			'unexpected-closer',
			WP_Block_Processor::UNEXPECTED_CLOSER,
			'The unexpected-closer constant should carry the unexpected-closer error value.'
		);
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'Should have recorded an unexpected closer for a closer on an empty stack.'
		);
		$this->assertSame(
			0,
			$processor->get_depth(),
			'Should have remained at the top level after a stray closer.'
		);

		$this->assertTrue(
			$processor->next_token(),
			'The walk must continue past an unexpected closer.'
		);
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must persist after the walk advances past the closer.'
		);
		$this->assertSame(
			WP_Block_Processor::OPENER,
			$processor->get_delimiter_type(),
			'Should have advanced to the following paragraph opener.'
		);
		$this->assertTrue(
			$processor->is_block_type( 'core/paragraph' ),
			'Should have found the following paragraph block.'
		);
	}

	/**
	 * Verifies that a closer which pops a differently-named block
	 * records the unexpected-closer signal, still pops the block, and
	 * persists on advance.
	 */
	public function test_unexpected_closer_on_type_mismatch_is_non_fatal_and_persists_on_advance() {
		$processor = new WP_Block_Processor( '<!-- wp:group --><!-- /wp:paragraph --><!-- wp:paragraph --><p>After</p><!-- /wp:paragraph -->' );

		$this->assertTrue(
			$processor->next_token(),
			'Should have found the group opener: check test setup.'
		);
		$this->assertTrue(
			$processor->is_block_type( 'core/group' ),
			'Should have found the group block: check test setup.'
		);
		$this->assertNull(
			$processor->get_last_error(),
			'Should not have reported an error for the group opener.'
		);

		$this->assertTrue(
			$processor->next_token(),
			'Should have found the mismatched closer token but found nothing: check test setup.'
		);
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'Should have recorded an unexpected closer for a type-mismatched closer.'
		);
		$this->assertSame(
			0,
			$processor->get_depth(),
			'The mismatched closer must still pop the open block.'
		);

		$this->assertTrue(
			$processor->next_token(),
			'The walk must continue past a mismatched closer.'
		);
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must persist after the walk advances past the closer.'
		);
		$this->assertTrue(
			$processor->is_block_type( 'core/paragraph' ),
			'Should have found the following paragraph block.'
		);
	}

	/**
	 * Verifies that the mismatched closer reached after an HTML span
	 * records the signal at the deferred pop as well, and persists on
	 * advance.
	 */
	public function test_unexpected_closer_after_html_span_is_non_fatal_and_persists_on_advance() {
		$processor = new WP_Block_Processor( '<!-- wp:group --><div><!-- /wp:paragraph --><!-- wp:paragraph --><p>After</p><!-- /wp:paragraph -->' );

		$this->assertTrue( $processor->next_token(), 'Should have found the group opener: check test setup.' );
		$this->assertTrue( $processor->next_token(), 'Should have found the HTML span: check test setup.' );
		$this->assertTrue(
			$processor->is_html(),
			'Should have matched the HTML span inside the group: check test setup.'
		);
		$this->assertNull(
			$processor->get_last_error(),
			'No signal may fire before the closer token itself is visited.'
		);

		$this->assertTrue(
			$processor->next_token(),
			'Should have found the mismatched closer token but found nothing: check test setup.'
		);
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'Should have recorded an unexpected closer for a type-mismatched closer.'
		);
		$this->assertSame(
			0,
			$processor->get_depth(),
			'The mismatched closer must still pop the open block.'
		);

		$this->assertTrue(
			$processor->next_token(),
			'The walk must continue past a mismatched closer.'
		);
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must persist after the walk advances past the closer.'
		);
		$this->assertTrue(
			$processor->is_block_type( 'core/paragraph' ),
			'Should have found the following paragraph block.'
		);
	}

	/**
	 * Verifies that a mismatched closer reached by a nested extraction
	 * leaves the unexpected-closer signal visible after the extraction
	 * returns.
	 */
	public function test_unexpected_closer_from_nested_mismatch_remains_visible_after_extraction_returns() {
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

		$inner = $processor->extract_full_block_and_advance();

		$this->assertIsArray( $inner, 'Should have extracted the inner paragraph block.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must remain visible after the nested extraction returns.'
		);
		$this->assertSame(
			1,
			$processor->get_depth(),
			'Should still be inside the outer group block after the nested extraction.'
		);
	}

	/**
	 * Verifies that an unexpected closer recorded before a
	 * next_block( '*' ) extraction loop remains visible through the loop
	 * and after it ends.
	 */
	public function test_unexpected_closer_visible_through_next_block_loop_and_after_it_ends() {
		$processor = new WP_Block_Processor( '<!-- /wp:group --><!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );
		$extracted = array();

		while ( $processor->next_block( '*' ) ) {
			$extracted[] = $processor->extract_full_block_and_advance();
		}

		$this->assertCount( 1, $extracted, 'Should have extracted the paragraph after the stray closer.' );
		$this->assertSame(
			'core/paragraph',
			$extracted[0]['blockName'],
			'Should have extracted the paragraph after the stray closer.'
		);
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must remain visible after the extraction loop ends.'
		);
	}

	/**
	 * Verifies that an unexpected-closer signal persists across
	 * subsequent valid tokens and remains recorded after the walk ends.
	 */
	public function test_unexpected_closer_persists_across_valid_tokens_and_after_walk_ends() {
		$processor = new WP_Block_Processor( '<!-- /wp:group --><!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );

		$this->assertTrue( $processor->next_token(), 'Should have found the stray closer: check test setup.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'Should have recorded an unexpected closer for the stray closer.'
		);

		$this->assertTrue( $processor->next_token(), 'Should have found the paragraph opener.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must persist across the following valid opener token.'
		);

		$this->assertTrue( $processor->next_token(), 'Should have found the inner HTML token.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must persist across the following valid HTML token.'
		);

		$this->assertTrue( $processor->next_token(), 'Should have found the paragraph closer.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must persist across the following valid closer token.'
		);

		$this->assertFalse( $processor->next_token(), 'Should have reached the end of the document.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'The signal must remain recorded after the walk ends.'
		);
	}

	/**
	 * Verifies that an unexpected-closer signal is superseded when a
	 * later incomplete-input stop records its own error.
	 */
	public function test_unexpected_closer_superseded_by_later_incomplete_input() {
		$processor = new WP_Block_Processor( '<!-- /wp:group --><!-- wp:paragraph --><p>x</p><!-- /wp:paragraph --><!-- wp:par' );

		$this->assertTrue( $processor->next_token(), 'Should have found the stray closer: check test setup.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'Should have recorded an unexpected closer for the stray closer.'
		);

		while ( $processor->next_token() ) {
			continue;
		}

		$this->assertSame(
			WP_Block_Processor::INCOMPLETE_INPUT,
			$processor->get_last_error(),
			'The later incomplete-input error should supersede the unexpected-closer signal.'
		);
	}

	/**
	 * Verifies that a closer naming the same block with and without the
	 * core namespace records no unexpected-closer signal, in both
	 * directions.
	 *
	 * @dataProvider data_namespace_equivalent_closers
	 *
	 * @param string $html Document whose closer matches its opener.
	 */
	public function test_no_unexpected_closer_for_namespace_equivalent_closers( $html ) {
		$processor = new WP_Block_Processor( $html );
		$seen      = 0;

		while ( $processor->next_token() ) {
			++$seen;
			$this->assertNull(
				$processor->get_last_error(),
				'Should not have recorded an error for a namespace-equivalent closer.'
			);
		}

		$this->assertSame( 2, $seen, 'Should have walked the opener and the namespace-equivalent closer.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_namespace_equivalent_closers() {
		return array(
			'Full opener, short closer' => array( '<!-- wp:core/group --><!-- /wp:group -->' ),
			'Short opener, full closer' => array( '<!-- wp:group --><!-- /wp:core/group -->' ),
		);
	}

	/**
	 * Verifies that a closing delimiter carrying JSON attributes and
	 * matching the open block records no unexpected-closer signal.
	 */
	public function test_closer_with_json_attributes_matching_open_block_records_no_error() {
		$processor = new WP_Block_Processor( '<!-- wp:paragraph --><!-- /wp:paragraph {"align":"left"} -->' );

		$this->assertTrue( $processor->next_token(), 'Should have found the paragraph opener: check test setup.' );
		$this->assertTrue( $processor->next_token(), 'Should have found the closing delimiter with JSON attributes.' );
		$this->assertSame(
			WP_Block_Processor::CLOSER,
			$processor->get_delimiter_type(),
			'Should have matched the JSON-carrying delimiter as a closer.'
		);
		$this->assertNull(
			$processor->get_last_error(),
			'Should not have recorded an unexpected closer for a matching JSON-carrying closer.'
		);
		$this->assertSame( 0, $processor->get_depth(), 'Should have closed the paragraph block.' );
	}

	/**
	 * Verifies that a closing delimiter carrying JSON attributes whose
	 * type differs from the open block records the unexpected-closer
	 * signal.
	 */
	public function test_closer_with_json_attributes_mismatching_open_block_records_unexpected_closer() {
		$processor = new WP_Block_Processor( '<!-- wp:group --><!-- /wp:paragraph {"x":1} -->' );

		$this->assertTrue( $processor->next_token(), 'Should have found the group opener: check test setup.' );
		$this->assertTrue( $processor->next_token(), 'Should have found the closing delimiter with JSON attributes.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'Should have recorded an unexpected closer for a mismatching JSON-carrying closer.'
		);
		$this->assertSame( 0, $processor->get_depth(), 'Should have popped the group block.' );
	}

	/**
	 * Verifies that a mismatched closer at depth greater than one pops
	 * only the innermost block, leaving the outer block open.
	 */
	public function test_mismatched_closer_at_depth_leaves_outer_block_open() {
		$processor = new WP_Block_Processor( '<!-- wp:group --><!-- wp:paragraph --><!-- /wp:group --><!-- /wp:paragraph -->' );

		$this->assertTrue( $processor->next_token(), 'Should have found the group opener: check test setup.' );
		$this->assertTrue( $processor->next_token(), 'Should have found the paragraph opener: check test setup.' );
		$this->assertSame( 2, $processor->get_depth(), 'Should be nested inside the paragraph block: check test setup.' );

		$this->assertTrue( $processor->next_token(), 'Should have found the mismatched closer.' );
		$this->assertSame(
			WP_Block_Processor::UNEXPECTED_CLOSER,
			$processor->get_last_error(),
			'Should have recorded an unexpected closer for the mismatched closer.'
		);
		$this->assertSame(
			1,
			$processor->get_depth(),
			'The mismatched closer should pop only the innermost block, leaving the outer group open.'
		);

		$this->assertTrue( $processor->next_token(), 'Should have found the following closer.' );
		$this->assertSame(
			'core/paragraph',
			$processor->get_block_type(),
			'Should have matched the following paragraph closer token.'
		);
		$this->assertSame( 0, $processor->get_depth(), 'Should have popped the remaining outer block.' );
	}

	/**
	 * Data provider for {@see self::test_extraction_stops_on_expected_token()}.
	 *
	 * @return array<truthy-string, array{ 0: string, 1: lowercase-string&truthy-string, 2: non-empty-string|null }>
	 */
	public static function data_extraction_stop_tokens(): array {
		return array(
			'Block with inner content'                  => array( '<!-- wp:a -->x<!-- /wp:a -->y', 'a', '<!-- /wp:a -->' ),
			'Block ending in void inner block'          => array( '<!-- wp:g --><!-- wp:v /--><!-- /wp:g -->x', 'g', '<!-- /wp:g -->' ),
			'Void block'                                => array( '<!-- wp:a /--><!-- wp:b /-->', 'a', '<!-- wp:a /-->' ),
			'Void block before freeform HTML'           => array( '<!-- wp:a /-->x', 'a', '<!-- wp:a /-->' ),
			'Void block at end of document'             => array( '<!-- wp:a /-->', 'a', '<!-- wp:a /-->' ),
			'Inner void block'                          => array( '<!-- wp:g --><!-- wp:v /--><!-- wp:w /--><!-- /wp:g -->', 'v', '<!-- wp:v /-->' ),
			'Freeform HTML'                             => array( 'x<!-- wp:a /-->', 'freeform', 'x' ),
			'Unclosed block'                            => array( '<!-- wp:a -->x', 'a', null ),
			'Unclosed block ending in void inner block' => array( '<!-- wp:g --><!-- wp:v /-->', 'g', null ),
			'Incomplete input after void inner block'   => array( '<!-- wp:g --><!-- wp:v /-->x<', 'g', 'x' ),
		);
	}

	/**
	 * Data provider.
	 *
	 * @return Generator
	 */
	public static function data_various_block_posts() {
		yield 'Empty post' => array( '' );

		yield 'Void block' => array( '<!-- wp:void /-->' );

		yield 'Empty block' => array( '<!-- wp:empty --><!-- /wp:empty -->' );

		yield 'Paragraph block' => array( '<!-- wp:paragraph --><p>Test</p><!-- /wp:paragraph -->' );

		yield 'Paragraph block with attributes' => array(
			'<!-- wp:paragraph {"dropCaps": true} --><p>Test</p><!-- /wp:paragraph -->',
		);

		yield 'Group with void inner' => array(
			'<!-- wp:group --><!-- wp:void /--><!-- /wp:group -->',
		);

		yield 'Void block after group ending in void inner' => array(
			'<!-- wp:g --><!-- wp:v /--><!-- /wp:g --><!-- wp:b /-->',
		);

		yield 'Adjacent void inner blocks' => array(
			'<!-- wp:g --><!-- wp:v /--><!-- wp:w /--><!-- /wp:g -->',
		);

		yield 'Inner block directly after void inner block' => array(
			'<!-- wp:g --><!-- wp:v /--><!-- wp:p -->y<!-- /wp:p --><!-- /wp:g -->',
		);

		yield 'Empty columns' => array(
			<<<HTML
			<!-- wp:columns -->
			<!-- wp:column -->
			<!-- /wp:column -->
			<!-- /wp:columns -->
HTML
			,
		);

		yield 'Contentful columns' => array(
			<<<HTML
			<!-- wp:columns -->
			<ul>
			<!-- wp:column -->
			<li>A good point.</li>
			<!-- wp:column /-->
			</ul>
			<!-- /wp:columns -->
HTML
			,
		);

		yield 'Group with mixed content' => array(
			<<<HTML
			<!-- wp:group -->
			<div>
			<!-- wp:paragraph --><p>Test</p><!-- /wp:paragraph -->
			This is freeform.
			<!-- wp:void /-->
			End
			<!-- wp:footer -->
			<footer>That&rsquo;s it!</footer>
			<!-- /wp:footer -->
			<!-- wp:another-void /-->
			</div>
			<!-- /wp:group -->
HTML
			,
		);

		yield 'Nested blocks' => array(
			<<<HTML
			<!-- wp:a -->
			<div>
			<!-- wp:b -->
			<span><!-- wp:c /--></span>
			<!-- /wp:b -->
			</div>
			<!-- /wp:a -->
HTML
			,
		);

		yield 'Attributes on nested blocks' => array(
			<<<HTML
			<!-- wp:b1 -->
			<!-- wp:b2 {} -->
			<!-- wp:b3 {"id":"going"} -->
			<!-- wp:b4 {"id":"down"} -->
			<!-- /wp:b4 -->
			<!-- /wp:b3 -->
			<!-- /wp:b2 -->
			<!-- /wp:b1 -->
HTML
			,
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_markup_with_block_of_given_type() {
		return array(
			'At start of HTML'    => array( '<!-- wp:target -->', 'target' ),
			'After freeform text' => array( 'prefix<!-- wp:target -->', 'target' ),
			'After outer block'   => array( 'prefix<!-- wp:group --><!-- wp:target -->', 'target' ),
			'After innerHTML'     => array( 'prefix<!-- wp:group -->inner<!-- wp:target -->', 'target' ),
		);
	}

	//
	// Test helpers.
	//

	/**
	 * Replaces whitespace in a string with visual indicators for easier debugging.
	 *
	 * The definition of “whitespace” here is loose and intended for debugging tests.
	 * It’s okay to expand for more complete replacement, for example to replace all
	 * graphemes considered whitespace by Unicode, but not required unless it’s
	 * essential for tests.
	 *
	 * Concerning HTML and the block parser only the HTML whitespace is relevant.
	 *
	 * @param string $text Any input, potentially containing whitespace characters.
	 * @return string The input with whitespace replaced by visual placeholders.
	 */
	private static function unhide_whitespace( $text ) {
		return str_replace(
			array( ' ', "\t", "\r", "\f", "\n" ),
			array( '␠', '␉', '␍', '␌', '␤' ),
			$text
		);
	}
}
