<?php

/**
 * Test wp_get_inline_style_tag() and wp_print_inline_style_tag().
 *
 * @group dependencies
 * @group styles
 * @covers ::wp_get_inline_style_tag
 * @covers ::wp_print_inline_style_tag
 */
class Tests_Dependencies_wpInlineStyleTag extends WP_UnitTestCase {

	/**
	 * @ticket 51325
	 */
	public function test_get_inline_style_tag_with_attributes() {
		$expected = <<<'HTML'
			<style id="test-inline-css" nonce="test-nonce">
			body { color: #123456; }
			</style>

			HTML;

		$this->assertEqualHTML(
			$expected,
			wp_get_inline_style_tag(
				$this->get_test_css(),
				array(
					'id'    => 'test-inline-css',
					'nonce' => 'test-nonce',
				)
			)
		);
	}

	/**
	 * @ticket 51325
	 */
	public function test_print_inline_style_tag_prints_get_inline_style_tag() {
		$attributes = array( 'id' => 'test-inline-css' );

		$this->assertSame(
			wp_get_inline_style_tag( $this->get_test_css(), $attributes ),
			get_echo(
				'wp_print_inline_style_tag',
				array( $this->get_test_css(), $attributes )
			)
		);
	}

	/**
	 * @ticket 51325
	 */
	public function test_inline_style_attributes_filter() {
		add_filter(
			'wp_inline_style_attributes',
			static function ( array $attributes ) {
				$attributes['nonce'] = 'test-nonce';
				return $attributes;
			}
		);

		$filter = new MockAction();
		add_filter( 'wp_inline_style_attributes', array( $filter, 'filter' ), 20, 2 );

		$expected = <<<'HTML'
			<style nonce="test-nonce">
			body { color: #123456; }
			</style>

			HTML;

		$this->assertEqualHTML( $expected, wp_get_inline_style_tag( $this->get_test_css() ) );
		$this->assertSame(
			array(
				array(
					array( 'nonce' => 'test-nonce' ),
					"\n{$this->get_test_css()}\n",
				),
			),
			$filter->get_args()
		);
	}

	/**
	 * Data provider for {@see self::test_inline_style_attributes_filter_cannot_change_id()}.
	 *
	 * @return array<string, array{array<string, string>, array<string, string>}>
	 */
	public static function data_inline_style_attributes_filter_changing_id(): array {
		$original = array( 'id' => 'test-inline-css' );
		$changed  = array( 'id' => 'changed-inline-css' );

		return array(
			'changed'            => array( $original, $changed ),
			'removed'            => array( $original, array() ),
			'lexical variation'  => array( $original, array( 'ID' => 'changed-inline-css' ) ),
			'uppercase changed'  => array( array( 'ID' => 'test-inline-css' ), $changed ),
			'mixed case removed' => array( array( 'Id' => 'test-inline-css' ), array() ),
		);
	}

	/**
	 * Tests that the attributes filter cannot change or remove the supplied ID.
	 *
	 * @ticket 51325
	 *
	 * @dataProvider data_inline_style_attributes_filter_changing_id
	 *
	 * @param array<string, string> $attributes          Caller-supplied attributes.
	 * @param array<string, string> $filtered_attributes Attributes returned by the filter.
	 */
	public function test_inline_style_attributes_filter_cannot_change_id( array $attributes, array $filtered_attributes ): void {
		$this->setExpectedIncorrectUsage( 'wp_get_inline_style_tag' );

		add_filter(
			'wp_inline_style_attributes',
			static function () use ( $filtered_attributes ): array {
				return $filtered_attributes;
			}
		);

		$expected = <<<'HTML'
			<style id="test-inline-css">
			body { color: #123456; }
			</style>

			HTML;

		$this->assertEqualHTML(
			$expected,
			wp_get_inline_style_tag( $this->get_test_css(), $attributes )
		);
	}

	/**
	 * Tests that the attributes filter can add an ID when none is supplied.
	 *
	 * @ticket 51325
	 */
	public function test_inline_style_attributes_filter_can_add_id() {
		add_filter(
			'wp_inline_style_attributes',
			static function ( array $attributes ): array {
				$attributes['id'] = 'added-inline-css';
				return $attributes;
			}
		);

		$expected = <<<'HTML'
			<style id="added-inline-css">
			body { color: #123456; }
			</style>

			HTML;

		$this->assertEqualHTML( $expected, wp_get_inline_style_tag( $this->get_test_css() ) );
	}

	/**
	 * Tests that the attributes filter receives the CSS as parsed by the browser after escaping and newline normalization.
	 *
	 * This allows a filter to compute a CSP hash which matches the printed STYLE contents.
	 *
	 * @ticket 51325
	 */
	public function test_inline_style_attributes_filter_receives_escaped_data() {
		$filter = new MockAction();
		add_filter( 'wp_inline_style_attributes', array( $filter, 'filter' ), 10, 2 );

		$processor = new WP_HTML_Tag_Processor( wp_get_inline_style_tag( "a::after {\r\ncontent: \"</style>\"; }" ) );

		$this->assertSame( 1, $filter->get_call_count(), 'Expected the filter to be called once.' );
		$filtered_data = $filter->get_args()[0][1];
		$this->assertIsString( $filtered_data, 'Expected the filtered data to be a string.' );
		$this->assertTrue( $processor->next_tag( 'STYLE' ), 'Expected a STYLE tag.' );
		$this->assertStringNotContainsString( "\r", $filtered_data, 'Expected line endings to be normalized.' );
		$this->assertStringNotContainsString( '</style>', $filtered_data, 'Expected the filtered data to be escaped.' );
		$this->assertSame( $processor->get_modifiable_text(), $filtered_data );
	}

	/**
	 * Test the behavior of generated style tag attributes passed different values and types of values.
	 *
	 * @ticket 51325
	 */
	public function test_inline_style_tag_attribute_value_types() {
		$expected = <<<'HTML'
			<style
				true
				null
				empty-string=""
				0-string="0"
				1-string="1"
				0-numeric="0"
				1-numeric="1"
			>
			body { color: #123456; }
			</style>

			HTML;

		$this->assertEqualHTML(
			$expected,
			wp_get_inline_style_tag(
				$this->get_test_css(),
				array( // @phpstan-ignore argument.type (Test how null and integer values outside the documented attribute types are handled.)
					'true'         => true,
					'false'        => false,
					'null'         => null,
					'empty-string' => '',
					'0-string'     => '0',
					'1-string'     => '1',
					'0-numeric'    => 0,
					'1-numeric'    => 1,
				)
			)
		);
	}

	/**
	 * Test the behavior of generated style tag repeated attributes.
	 *
	 * HTML will ignore case-insensitive repeated attributes. Ensure that the handling of input
	 * attributes aligns with expectations.
	 *
	 * @ticket 51325
	 */
	public function test_inline_style_tag_repeat_attributes() {
		$expected = <<<'HTML'
			<style id="first" test="test-a">
			body { color: #123456; }
			</style>

			HTML;

		$this->assertEqualHTML(
			$expected,
			wp_get_inline_style_tag(
				$this->get_test_css(),
				array(
					'ID'   => 'first',
					'id'   => 'second',
					'test' => 'test-a',
					'tesT' => 'tesT-b',
					'teST' => 'teST-c',
					'tEST' => 'tEST-d',
					'TEST' => 'TEST-e',
				)
			)
		);
	}

	/**
	 * Data provider for {@see self::test_inline_style_tag_normalizes_whitespace()}.
	 *
	 * @return array<non-falsy-string, array{ 0: string|null, 1: non-empty-string }>
	 */
	public static function data_inline_style_tag_whitespace(): array {
		return array(
			'no whitespace'            => array( 'a{}', "\na{}\n" ),
			'newlines'                 => array( "\n\na{}\n\n", "\na{}\n" ),
			'all CSS whitespace'       => array( " \t\f\r\na{}\n\r\f\t ", "\na{}\n" ),
			'inner whitespace kept'    => array( "\ta{}\n\n\tb{}\t", "\na{}\n\n\tb{}\n" ),
			'only whitespace'          => array( " \t\f\r\n", "\n\n" ),
			'empty string'             => array( '', "\n\n" ),
			'null from a filter'       => array( null, "\n\n" ),
			'non-whitespace preserved' => array( "\u{00A0}a{}\u{00A0}", "\n\u{00A0}a{}\u{00A0}\n" ),
		);
	}

	/**
	 * Tests that leading and trailing CSS whitespace is replaced by a single newline.
	 *
	 * @ticket 51325
	 *
	 * @dataProvider data_inline_style_tag_whitespace
	 *
	 * @param string|null      $data     CSS passed to the function.
	 * @param non-empty-string $expected Expected contents of the STYLE element.
	 */
	public function test_inline_style_tag_normalizes_whitespace( ?string $data, string $expected ): void {
		$processor = new WP_HTML_Tag_Processor( wp_get_inline_style_tag( $data ) ); // @phpstan-ignore argument.type (A filter may return null instead of a CSS string.)

		$this->assertTrue( $processor->next_tag( 'STYLE' ), 'Expected a STYLE tag.' );
		$this->assertSame( $expected, $processor->get_modifiable_text() );
	}

	/**
	 * Gets test CSS code.
	 *
	 * @return non-falsy-string
	 */
	private function get_test_css(): string {
		return 'body { color: #123456; }';
	}
}
