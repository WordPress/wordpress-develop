<?php
/**
 * Unit tests covering WP_HTML_Style_Attribute_Processor memory use.
 *
 * @package WordPress
 * @subpackage HTML-API
 */

/**
 * Peak memory is measured with memory_reset_peak_usage(), which PHP 8.2 added.
 *
 * @group html-api
 * @group style-processor-memory
 *
 * @requires function memory_reset_peak_usage
 *
 * @coversDefaultClass WP_HTML_Style_Attribute_Processor
 */
class Tests_HtmlApi_WpHtmlStyleAttributeProcessor_Memory extends WP_UnitTestCase {
	/**
	 * Most bytes of peak memory allowed per byte of style text.
	 *
	 * The style string itself is not counted. The budget applies to
	 * constructing the processor and running the operation on it.
	 *
	 * @var int
	 */
	const BYTES_PER_INPUT_BYTE = 16;

	/**
	 * Constructing a processor for a large style and running an operation on
	 * it stays within the memory budget and returns the expected result.
	 *
	 * Each case runs in its own process, since memory_reset_peak_usage()
	 * resets the peak of the whole process.
	 *
	 * @covers ::next_declaration
	 * @covers ::set_value
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_large_styles
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string     $style     Style attribute value.
	 * @param string     $operation `count` walks every declaration and returns how many it found.
	 *                              `set_value` sets the value of the first `color` declaration to
	 *                              `blue` and returns the updated style, or false on failure.
	 * @param int|string $expected  Result the operation should return.
	 */
	public function test_large_style_stays_within_the_memory_budget( string $style, string $operation, $expected ): void {
		$result = null;

		$peak = self::get_peak_memory(
			static function () use ( $style, $operation, &$result ) {
				$processor = new WP_HTML_Style_Attribute_Processor( $style );

				switch ( $operation ) {
					case 'count':
						$result = 0;
						while ( $processor->next_declaration() ) {
							++$result;
						}
						break;

					case 'set_value':
						$processor->next_declaration( 'color' );
						$result = $processor->set_value( 'blue' ) ? $processor->get_updated_style() : false;
						break;

					default:
						throw new InvalidArgumentException( "Unknown operation: {$operation}" );
				}
			}
		);

		$this->assertSame( $expected, $result, 'Returned the wrong result.' );
		$this->assert_within_memory_budget( $peak, strlen( $style ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: 'count'|'set_value', 2: int|string}>
	 */
	public static function data_large_styles(): array {
		$filler = str_repeat( 'width: 1px; ', 25000 );

		return array(
			// 300 KB of `a `: one long run of tokens that forms no declaration.
			'300 KB of tokens and no declarations'       => array( str_repeat( 'a ', 150000 ), 'count', 0 ),
			// One declaration whose value opens 100,000 nested blocks that end at the end of the style.
			'one declaration with 100,000 unclosed ( blocks' => array( 'max-width:' . str_repeat( '(', 100000 ), 'count', 1 ),
			// 300 KB of `a:;`: 100,000 declarations of 3 bytes, the shortest a declaration can be.
			'100,000 empty declarations'                 => array( str_repeat( 'a:;', 100000 ), 'count', 100000 ),
			// 300 KB: `color: red; ` and 25,000 `width: 1px; `; setting `blue` changes only the first declaration.
			'set the first value of 25,001 declarations' => array( 'color: red; ' . $filler, 'set_value', 'color: blue; ' . $filler ),
		);
	}

	/**
	 * Runs a callback and returns the peak memory it used.
	 *
	 * Memory allocated before the call, including the style string, is not
	 * counted.
	 *
	 * @param callable $callback Function to measure.
	 * @return int Bytes of peak memory above the usage before the call.
	 */
	private static function get_peak_memory( callable $callback ): int {
		gc_collect_cycles();
		$baseline = memory_get_usage();
		memory_reset_peak_usage();
		$callback();
		return memory_get_peak_usage() - $baseline;
	}

	/**
	 * Asserts that a peak memory measurement is within the budget for a style
	 * of the given length.
	 *
	 * @param int $peak         Bytes of peak memory.
	 * @param int $style_length Bytes of style text.
	 */
	private function assert_within_memory_budget( int $peak, int $style_length ): void {
		$budget = self::BYTES_PER_INPUT_BYTE * $style_length;
		$this->assertLessThanOrEqual(
			$budget,
			$peak,
			sprintf(
				'Peak memory of %d bytes (%.2f bytes per input byte) exceeds the budget of %d bytes (%d bytes per input byte).',
				$peak,
				$peak / $style_length,
				$budget,
				self::BYTES_PER_INPUT_BYTE
			)
		);
	}
}
