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
	const BYTES_PER_INPUT_BYTE = 3;

	/**
	 * Most bytes the peak may grow when the input grows from N to 4N declarations.
	 *
	 * @var int
	 */
	const GROWTH_ALLOWANCE = 4096;

	/**
	 * Most bytes of peak memory allowed above the length of the output.
	 *
	 * @var int
	 */
	const OUTPUT_ALLOWANCE = 16384;

	/**
	 * Most bytes of peak memory allowed per open block.
	 *
	 * Each open block keeps one closing character. An updated style also
	 * writes one closing character per block, and returning it copies it.
	 *
	 * @var int
	 */
	const BYTES_PER_NESTING_LEVEL = 4;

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
	 * @covers ::get_value_tokens
	 * @covers ::get_value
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
	 *                              `count_value_tokens` reads every token of the first declaration's
	 *                              value with get_value_tokens() and returns how many it read.
	 *                              `get_value` returns the first declaration's value from get_value().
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

					case 'count_value_tokens':
						$processor->next_declaration();
						$result = 0;
						foreach ( $processor->get_value_tokens() as $token ) {
							++$result;
						}
						break;

					case 'get_value':
						$processor->next_declaration();
						$result = $processor->get_value();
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
	 * @return array<string, array{0: string, 1: 'count'|'set_value'|'count_value_tokens'|'get_value', 2: int|string}>
	 */
	public static function data_large_styles(): array {
		$filler = str_repeat( 'width: 1px; ', 25000 );
		$value  = str_repeat( 'a ', 150000 );

		return array(
			// 300 KB of `a `: one long run of tokens that forms no declaration.
			'300 KB of tokens and no declarations'       => array( str_repeat( 'a ', 150000 ), 'count', 0 ),
			// One declaration whose value opens 10,000 nested blocks, the most the processor reads, that end at the end of the style.
			'one declaration with 10,000 unclosed ( blocks' => array( 'max-width:' . str_repeat( '(', 10000 ), 'count', 1 ),
			// 100,000 nested blocks: the processor stops at the 10,001st and reads no declaration.
			'one declaration with 100,000 unclosed ( blocks' => array( 'max-width:' . str_repeat( '(', 100000 ), 'count', 0 ),
			// 300 KB of `a:;`: 100,000 declarations of 3 bytes, the shortest a declaration can be.
			'100,000 empty declarations'                 => array( str_repeat( 'a:;', 100000 ), 'count', 100000 ),
			// 300 KB: `color: red; ` and 25,000 `width: 1px; `; setting `blue` changes only the first declaration.
			'set the first value of 25,001 declarations' => array( 'color: red; ' . $filler, 'set_value', 'color: blue; ' . rtrim( $filler ) ),
			// One declaration, `color: ` and 150,000 `a `: 150,000 idents and the 149,999 whitespace tokens between them.
			'read the tokens of a 300 KB value'          => array( 'color: ' . $value, 'count_value_tokens', 299999 ),
			// One declaration, `color: ` and 150,000 `a `: the value without its trailing space.
			'get a 300 KB value'                         => array( 'color: ' . $value, 'get_value', rtrim( $value ) ),
		);
	}

	/**
	 * The peak memory of reading, removing every declaration or returning the
	 * unedited style does not grow with the number of declarations.
	 *
	 * @ticket 65738
	 *
	 * @covers ::next_declaration
	 * @covers ::remove_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_operations_without_output
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $declaration Declaration the style repeats.
	 * @param string $operation   Operation, see run_operation().
	 */
	public function test_peak_memory_does_not_grow_with_the_declaration_count( string $declaration, string $operation ): void {
		list( $peak_n, $result_n )   = self::measure_operation( str_repeat( $declaration, 25000 ), $operation );
		list( $peak_4n, $result_4n ) = self::measure_operation( str_repeat( $declaration, 100000 ), $operation );

		$this->assertSame( array( 25000, 100000 ), array( $result_n, $result_4n ), 'Returned the wrong result.' );
		$this->assertLessThanOrEqual(
			self::GROWTH_ALLOWANCE,
			$peak_4n - $peak_n,
			"Peak memory grew from {$peak_n} bytes at 25,000 declarations to {$peak_4n} bytes at 100,000."
		);
	}

	/**
	 * Data provider.
	 *
	 * `a:;` is the shortest declaration the processor reads, and `top:0;`
	 * the shortest one a style filter keeps.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_operations_without_output(): array {
		$rows = array();
		foreach ( array( 'a:;', 'top:0;' ) as $declaration ) {
			foreach ( array( 'count', 'remove_all', 'unedited' ) as $operation ) {
				$rows[ "{$operation} on {$declaration}" ] = array( $declaration, $operation );
			}
		}

		return $rows;
	}

	/**
	 * After an edit, the peak memory is the output and a fixed amount more.
	 *
	 * @ticket 65738
	 *
	 * @covers ::next_declaration
	 * @covers ::set_value
	 * @covers ::append_declaration
	 * @covers ::get_updated_style
	 *
	 * @dataProvider data_operations_with_output
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $declaration Declaration the style repeats.
	 * @param string $operation   Operation, see run_operation().
	 */
	public function test_peak_memory_of_an_edit_is_the_output( string $declaration, string $operation ): void {
		foreach ( array( 25000, 100000 ) as $count ) {
			list( $peak, $output_length ) = self::measure_operation( str_repeat( $declaration, $count ), $operation );

			$this->assertLessThanOrEqual(
				self::OUTPUT_ALLOWANCE,
				$peak - $output_length,
				"Peak memory of {$peak} bytes at {$count} declarations is more than the {$output_length}-byte output."
			);
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_operations_with_output(): array {
		$rows = array();
		foreach ( array( 'a:;', 'top:0;' ) as $declaration ) {
			foreach ( array( 'set_first', 'set_first_and_read_all', 'append' ) as $operation ) {
				$rows[ "{$operation} on {$declaration}" ] = array( $declaration, $operation );
			}
		}

		return $rows;
	}

	/**
	 * The peak memory grows by a few bytes per open block.
	 *
	 * @ticket 65738
	 *
	 * @covers ::next_declaration
	 * @covers ::append_declaration
	 *
	 * @dataProvider data_nesting_operations
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $operation Operation, see run_operation().
	 */
	public function test_peak_memory_grows_by_bytes_per_nesting_level( string $operation ): void {
		list( $peak_n )  = self::measure_operation( 'max-width:' . str_repeat( '(', 2000 ), $operation );
		list( $peak_4n ) = self::measure_operation( 'max-width:' . str_repeat( '(', 8000 ), $operation );

		$this->assertLessThanOrEqual(
			self::BYTES_PER_NESTING_LEVEL * 6000,
			$peak_4n - $peak_n,
			"Peak memory grew from {$peak_n} bytes at 2,000 open blocks to {$peak_4n} bytes at 8,000."
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_nesting_operations(): array {
		return array(
			'count'  => array( 'count' ),
			'append' => array( 'append' ),
		);
	}

	/**
	 * Runs an operation on a new processor and measures its peak memory.
	 *
	 * @param string $style     Style attribute value.
	 * @param string $operation `count` walks every declaration and returns how many it found.
	 *                          `remove_all` removes every declaration and returns how many it removed.
	 *                          `unedited` walks every declaration and returns how many it found.
	 *                          `set_first` sets the first value and returns the output length.
	 *                          `set_first_and_read_all` also walks the rest first.
	 *                          `append` appends a declaration and returns the output length.
	 * @return array{int, int} Peak memory in bytes, and the result.
	 */
	private static function measure_operation( string $style, string $operation ): array {
		$result = null;
		$peak   = self::get_peak_memory(
			static function () use ( $style, $operation, &$result ) {
				$processor = new WP_HTML_Style_Attribute_Processor( $style );
				$result    = 0;

				switch ( $operation ) {
					case 'count':
						while ( $processor->next_declaration() ) {
							++$result;
						}
						break;

					case 'remove_all':
						while ( $processor->next_declaration() ) {
							$processor->remove_declaration();
							++$result;
						}
						if ( '' !== $processor->get_updated_style() ) {
							$result = -1;
						}
						break;

					case 'unedited':
						while ( $processor->next_declaration() ) {
							++$result;
						}
						if ( $style !== $processor->get_updated_style() ) {
							$result = -1;
						}
						break;

					case 'set_first':
						$processor->next_declaration();
						$processor->set_value( 'b' );
						$result = strlen( $processor->get_updated_style() );
						break;

					case 'set_first_and_read_all':
						$processor->next_declaration();
						$processor->set_value( 'b' );
						while ( $processor->next_declaration() ) {
							continue;
						}
						$result = strlen( $processor->get_updated_style() );
						break;

					case 'append':
						$processor->append_declaration( 'e', 'f' );
						$result = strlen( $processor->get_updated_style() );
						break;

					default:
						throw new InvalidArgumentException( "Unknown operation: {$operation}" );
				}
			}
		);

		return array( $peak, $result );
	}

	/**
	 * Runs a callback and returns the peak memory it used.
	 *
	 * Memory allocated before the call, including the style string, is not
	 * counted.
	 *
	 * The callback runs once before the measured run. PHP allocates memory for
	 * a function on its first call, in 64 KB blocks that functions share, so a
	 * first run can include a whole block.
	 *
	 * @param callable $callback Function to measure.
	 * @return int Bytes of peak memory above the usage before the call.
	 */
	private static function get_peak_memory( callable $callback ): int {
		$callback();
		gc_collect_cycles();
		gc_mem_caches();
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
