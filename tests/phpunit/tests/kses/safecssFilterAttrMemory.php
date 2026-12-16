<?php
/**
 * Tests the peak memory of the parser-based implementation of safecss_filter_attr().
 *
 * Each case runs in a separate process because memory_reset_peak_usage(),
 * added in PHP 8.2, resets the peak for the entire process.
 *
 * @group kses
 * @group style-processor-memory
 *
 * @requires function memory_reset_peak_usage
 *
 * @covers ::safecss_filter_attr
 * @covers ::_safecss_filter_attr_declarations
 * @covers ::_safecss_filter_attr_check_value
 */
class Tests_Kses_SafecssFilterAttrMemory extends WP_UnitTestCase {
	/**
	 * Most bytes of peak memory allowed per byte of style text.
	 *
	 * The style string itself is not counted; the filtered string is.
	 *
	 * @var int
	 */
	const BYTES_PER_INPUT_BYTE = 10;

	/**
	 * Filtering a large style stays within the memory budget and returns the
	 * filtered style.
	 *
	 * @ticket 65738
	 *
	 * @dataProvider data_large_styles
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $prefix       Text at the start of the style.
	 * @param string $repeated     Text repeated after the prefix.
	 * @param int    $repeat_count Number of times to repeat the text.
	 * @param string $expected     Filtered style.
	 */
	public function test_filtering_a_large_style_stays_within_the_memory_budget( string $prefix, string $repeated, int $repeat_count, string $expected ) {
		$style = $prefix . str_repeat( $repeated, $repeat_count );
		$peak  = $this->assert_filtered_style_and_get_peak_memory( $style, $expected );

		$this->assert_within_memory_budget( $peak, strlen( $style ) );
	}

	/**
	 * Writing the second declaration should not require another copy of either value.
	 *
	 * @ticket 65738
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_peak_memory_when_filtering_two_large_quoted_values(): void {
		$style = '--a: "' . str_repeat( 'a', 300000 ) . '"; --b: "' . str_repeat( 'b', 300000 ) . '";';
		$peak  = $this->assert_filtered_style_and_get_peak_memory( $style, $style );

		// Allow the output, two copies of one value and 128 KiB for other allocations.
		$this->assertLessThanOrEqual( 2 * strlen( $style ) + 131072, $peak );
	}

	/**
	 * An extra argument invalidates a quoted url() before the URL needs decoding.
	 *
	 * @ticket 65738
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_peak_memory_when_rejecting_a_quoted_url_with_an_extra_argument(): void {
		$url   = str_repeat( 'a', 300000 );
		$style = 'color: red; background: url("' . $url . '"' . str_repeat( ' /**/', 10000 ) . ' "b"); width: 1px';
		$peak  = $this->assert_filtered_style_and_get_peak_memory( $style, 'color: red; width: 1px;' );

		$this->assertLessThan( strlen( $url ), $peak );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_large_styles(): array {
		return array(
			// 300 KB of `a `: one long run of tokens that forms no declaration, so nothing is kept.
			'300 KB of tokens and no declarations' => array( '', 'a ', 150000, '' ),
			// The processor stops at the 10,001st open block and the filter rejects the whole style.
			'one declaration with 100,000 unclosed ( blocks' => array( 'max-width:', '(', 100000, '' ),
			// 300 KB of `a:b; `: 60,000 short declarations of a property that is not allowed, so all are dropped.
			'60,000 short declarations'            => array( '', 'a:b; ', 60000, '' ),
			// 300 KB in one `color` declaration of 150,000 `a `: kept, without the trailing space.
			'one declaration with a 300 KB value'  => array( 'color: ', 'a ', 150000, 'color: ' . rtrim( str_repeat( 'a ', 150000 ) ) . ';' ),
		);
	}

	/**
	 * Checks the filtered style and returns the peak memory used by the filter.
	 *
	 * @param string $style    Style attribute value.
	 * @param string $expected Expected filtered style.
	 * @return int Bytes of peak memory above the usage before filtering.
	 */
	private function assert_filtered_style_and_get_peak_memory( string $style, string $expected ): int {
		gc_collect_cycles();
		$baseline = memory_get_usage();
		memory_reset_peak_usage();
		$filtered = safecss_filter_attr( $style );
		$peak     = memory_get_peak_usage() - $baseline;

		$this->assertSame( $expected, $filtered, 'Returned the wrong filtered style.' );
		return $peak;
	}

	/**
	 * Asserts that a peak memory measurement is within the budget for a style
	 * of the given length.
	 *
	 * @param int $peak         Bytes of peak memory.
	 * @param int $style_length Bytes of style text.
	 */
	private function assert_within_memory_budget( int $peak, int $style_length ) {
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
