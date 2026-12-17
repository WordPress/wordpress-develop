<?php
/**
 * Tests for parse_blocks().
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 *
 * @group blocks
 *
 * @covers ::parse_blocks
 */
class Tests_Blocks_ParseBlocks extends WP_UnitTestCase {

	/**
	 * Tests that the 'parse_blocks' filter receives the parsed blocks and the original content.
	 *
	 * @ticket 49442
	 *
	 * @dataProvider data_content
	 *
	 * @param string $content Content to parse.
	 */
	public function test_parse_blocks_filter_receives_parsed_blocks_and_content( $content ) {
		$expected = ( new WP_Block_Parser() )->parse( $content );

		$filter = new MockAction();
		add_filter( 'parse_blocks', array( $filter, 'filter' ), 10, 2 );

		$actual = parse_blocks( $content );

		$this->assertSame( 1, $filter->get_call_count(), 'The filter should run once for each call to parse_blocks().' );
		$this->assertSame(
			array( $expected, $content ),
			$filter->get_args()[0],
			'The filter should receive the parsed blocks and the original content.'
		);
		$this->assertSame( $expected, $actual, 'The blocks should be unchanged when the filter returns them as is.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_content() {
		return array(
			'empty content'             => array( '' ),
			'content without any block' => array( '<p>Not a block.</p>' ),
			'top-level blocks'          => array( "<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->\n\n<!-- wp:paragraph --><p>Two</p><!-- /wp:paragraph -->" ),
			'nested blocks'             => array( '<!-- wp:group --><div><!-- wp:group --><div><!-- wp:paragraph --><p>Nested</p><!-- /wp:paragraph --></div><!-- /wp:group --></div><!-- /wp:group -->' ),
		);
	}

	/**
	 * Tests that parse_blocks() returns the value returned by the 'parse_blocks' filter.
	 *
	 * @ticket 49442
	 */
	public function test_parse_blocks_filter_can_modify_blocks() {
		add_filter(
			'parse_blocks',
			static function ( $blocks ) {
				$blocks[0]['attrs']['align'] = 'left';

				return $blocks;
			}
		);

		$blocks = parse_blocks( '<!-- wp:paragraph {"align":"center","fontSize":"large"} --><p>Test</p><!-- /wp:paragraph -->' );

		$this->assertSame(
			array(
				'align'    => 'left',
				'fontSize' => 'large',
			),
			$blocks[0]['attrs'],
			'Only the attribute changed by the filter should differ.'
		);
	}

	/**
	 * Tests that the 'parse_blocks' filter runs on the output of a custom parser.
	 *
	 * @ticket 49442
	 */
	public function test_parse_blocks_filter_runs_after_custom_parser() {
		$custom_parser = new class() {
			public function parse( $content ) {
				return array(
					array(
						'blockName'    => 'tests/custom-parser',
						'attrs'        => array(),
						'innerBlocks'  => array(),
						'innerHTML'    => $content,
						'innerContent' => array( $content ),
					),
				);
			}
		};

		add_filter(
			'block_parser_class',
			static function () use ( $custom_parser ) {
				return get_class( $custom_parser );
			}
		);

		$filter = new MockAction();
		add_filter( 'parse_blocks', array( $filter, 'filter' ), 10, 2 );

		parse_blocks( 'Test' );

		$this->assertSame( 1, $filter->get_call_count(), 'The filter should run once.' );
		$this->assertSame(
			'tests/custom-parser',
			$filter->get_args()[0][0][0]['blockName'],
			'The filter should receive the blocks returned by the custom parser.'
		);
	}

	/**
	 * Tests that changes made to top-level and nested blocks are reflected in the rendered content.
	 *
	 * @ticket 49442
	 *
	 * @covers ::do_blocks
	 */
	public function test_parse_blocks_filter_changes_are_rendered() {
		$replace_text = static function ( $blocks ) use ( &$replace_text ) {
			foreach ( $blocks as $index => $block ) {
				if ( 'tests/text' === $block['blockName'] ) {
					$blocks[ $index ]['innerContent'] = array( 'changed' );
				}

				$blocks[ $index ]['innerBlocks'] = $replace_text( $block['innerBlocks'] );
			}

			return $blocks;
		};

		$content = '<!-- wp:tests/text -->top<!-- /wp:tests/text -->|<!-- wp:tests/wrapper -->[<!-- wp:tests/text -->nested<!-- /wp:tests/text -->]<!-- /wp:tests/wrapper -->';

		$this->assertSame( 'top|[nested]', do_blocks( $content ), 'The content should be rendered as is without the filter.' );

		add_filter( 'parse_blocks', $replace_text );

		$this->assertSame( 'changed|[changed]', do_blocks( $content ), 'The rendered content should reflect the filtered blocks.' );
	}
}
