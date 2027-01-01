<?php

/**
 * Tests for build_visual_html_tree().
 *
 * @package WordPress
 *
 * @group testsuite
 */
class Tests_Build_Equivalent_HTML_Semantic_Tree extends WP_UnitTestCase {
	public static function data_build_equivalent_html_semantic_tree() {
		$block_markup = <<<'HTML'
<!-- wp:separator {"className":"is-style-default has-custom-classname","style":{"spacing":{"margin":{"top":"50px","bottom":"50px"}}},"backgroundColor":"accent-1"} -->
  <hr class="wp-block-separator is-style-default has-custom-classname" style="margin-top: 50px; margin-bottom: 50px" />
<!-- /wp:separator -->
HTML;

		$tree_structure = <<<'TREE'
BLOCK["core/separator"]
  {
    "backgroundColor": "accent-1",
    "className": "has-custom-classname is-style-default",
    "style": {
      "spacing": {
        "margin": {
          "top": "50px",
          "bottom": "50px"
        }
      }
    }
  }
  "
  "
  <hr>
    class="has-custom-classname is-style-default wp-block-separator"
    style=[
      margin-top: 50px;
      margin-bottom: 50px;
    ]
  "
"

TREE;

		yield 'Block delimiter' => array( $block_markup, $tree_structure );

		$markup = <<<'HTML'
<div style="WIDTH: calc(100%  - 1px); --Gap:1px/* a */2px; color: red ! IMPORTANT"><p style="color: red; }"></p><p style=" ; "></p></div>
HTML;

		$tree_structure = <<<'TREE'
<div>
  style=[
    width: calc(100% - 1px);
    --Gap: 1px/**/2px;
    color: red !important;
  ]
  <p>
    style="color: red; }"
  <p>
    style=""

TREE;

		yield 'Style attributes' => array( $markup, $tree_structure );

		$block_markup = <<<'HTML'
<!-- wp:example/block -->
	One
	<!-- wp:example/nested-void /-->
	Two
	<!-- wp:example/nested -->
		Three
	<!-- /wp:example/nested -->
	Four
<!-- /wp:example/block -->
HTML;

		$tree_structure = <<<'TREE'
BLOCK["example/block"]
  "
	One
	"
  BLOCK["example/nested-void"]
  "
	Two
	"
  BLOCK["example/nested"]
    "
		Three
	"
  "
	Four
"

TREE;

		yield 'Text nodes in blocks' => array( $block_markup, $tree_structure );

		yield 'Processing instruction' => array(
			'<div>before<?target arbitrary="data & things" >after',
			<<<'TREE'
			<div>
			  "before"
			  <?target arbitrary="data & things" ?>
			  "after"

			TREE,
		);
	}

	/**
	 * @ticket 65582
	 * @ticket 63527
	 * @ticket 64531
	 *
	 * @covers ::build_visual_html_tree
	 *
	 * @dataProvider data_build_equivalent_html_semantic_tree
	 */
	public function test_build_equivalent_html_semantic_tree( $markup, $expected ) {
		$actual = build_visual_html_tree( $markup, '<body>' );
		$this->assertSame( $expected, $actual );
	}

	public static function data_build_equivalent_html_semantic_tree_with_equivalent_html() {
		return array(
			'Different attribute order'                => array(
				'<img src="wp.png" alt="The WordPress logo">',
				'<img alt="The WordPress logo" src="wp.png">',
			),
			'Different class name order'               => array(
				'<hr class="wp-block-separator is-style-default">',
				'<hr class="is-style-default wp-block-separator">',
			),
			'Differences in style attribute whitespace and trailing semicolon' => array(
				'<hr style="margin-top: 50px; margin-bottom: 50px;">',
				'<hr style="margin-top:50px;margin-bottom: 50px">',
			),
			'Differences in style value whitespace length, comment text and escapes' => array(
				'<hr style="margin: 1px  2px/* a */; padding: 1px/* b */2px; font-family: \'a\'">',
				'<hr style="margin:1px 2px;padding:1px/**/2px;font-family:&quot;\61&quot;">',
			),
			'Different block attribute order'          => array(
				'<!-- wp:separator {"className":"is-style-default","backgroundColor":"accent-1"} -->',
				'<!-- wp:separator {"backgroundColor":"accent-1","className":"is-style-default"} -->',
			),
			'Different block class name order'         => array(
				'<!-- wp:separator {"className":"is-style-default has-custom-classname"} -->',
				'<!-- wp:separator {"className":"has-custom-classname is-style-default"} -->',
			),
			'Different whitespace in block class name' => array(
				'<!-- wp:separator {"className":"wp-block-separator is-style-default"} -->',
				'<!-- wp:separator {"className":"wp-block-separator   is-style-default "} -->',
			),
			'Duplicated block class names'             => array(
				'<!-- wp:separator {"className":"wp-block-separator is-style-default"} -->',
				'<!-- wp:separator {"className":"wp-block-separator is-style-default wp-block-separator"} -->',
			),
			'Different Capitalization of tag'          => array(
				'<IMG src="wp.png" alt="The WordPress logo">',
				'<img src="wp.png" alt="The WordPress logo">',
			),
		);
	}

	/**
	 * @ticket 63527
	 *
	 * @covers ::build_visual_html_tree
	 *
	 * @dataProvider data_build_equivalent_html_semantic_tree_with_equivalent_html
	 */
	public function test_build_equivalent_html_semantic_tree_with_equivalent_html( $expected, $actual ) {
		$tree_expected = build_visual_html_tree( $expected, '<body>' );
		$tree_actual   = build_visual_html_tree( $actual, '<body>' );

		$this->assertSame( $tree_expected, $tree_actual );
	}

	public static function data_build_equivalent_html_semantic_tree_with_non_equivalent_html() {
		return array(
			'Different attributes'                     => array(
				'<img src="wp.png" alt="The WordPress logo">',
				'<img alt="The WordPress logo" src="wp.png" title="WordPress">',
			),
			'Different class names'                    => array(
				'<hr class="wp-block-separator is-style-default">',
				'<hr class="is-style-default wp-block-hairline">',
			),
			'Different styles'                         => array(
				'<hr style="margin-top: 50px; margin-bottom: 50px;">',
				'<hr style="margin-top: 50px; margin-bottom: 100px">',
			),
			'Different comments'                       => array(
				'<!-- abc -->',
				'<!-- xyz -->',
			),
			'Semantically relevant whitespace'         => array(
				'<div style="color: rgb(50 139 31)">Test</div>',
				'<div style="color:rgb(5013931)">Test</div>',
			),
			'Whitespace around an operator in a style' => array(
				'<div style="width: calc(100% - 1px)">Test</div>',
				'<div style="width: calc(100%- 1px)">Test</div>',
			),
			'Different style declaration order'        => array(
				'<div style="margin: 0; margin-top: 1px">Test</div>',
				'<div style="margin-top: 1px; margin: 0">Test</div>',
			),
			'Different URLs in styles'                 => array(
				'<div style="background-image: url(https://example.com/a.png)">Test</div>',
				'<div style="background-image: url(https://example.com/b.png)">Test</div>',
			),
			'Style text that is not a declaration'     => array(
				'<div style="color: red; }">Test</div>',
				'<div style="color: red">Test</div>',
			),
		);
	}

	/**
	 * @ticket 63527
	 *
	 * @covers ::build_visual_html_tree
	 *
	 * @dataProvider data_build_equivalent_html_semantic_tree_with_non_equivalent_html
	 */
	public function test_build_equivalent_html_semantic_tree_with_non_equivalent_html( $expected, $actual ) {
		$tree_expected = build_visual_html_tree( $expected, '<body>' );
		$tree_actual   = build_visual_html_tree( $actual, '<body>' );

		$this->assertNotSame( $tree_expected, $tree_actual );
	}

	/**
	 * @ticket 64531
	 *
	 * @covers ::build_visual_html_tree
	 */
	public function test_spacing() {
		$html = <<<'HTML'
<p> space-surrounded&#x20;</p>
<p>&nbsp;nbsp-surrounded&#xA0;</p>
<p>
newline-surrounded&#xA;</p>
<p>&#x9;tab-surrounded	</p>
<p>ok</p>
HTML;

		$expected = <<<TREE
<p>
  " space-surrounded "
"\n"
<p>
  "\u{00A0}nbsp-surrounded\u{00A0}"
"\n"
<p>
  "\nnewline-surrounded\n"
"\n"
<p>
  "\ttab-surrounded\t"
"\n"
<p>
  "ok"

TREE;

		$tree_result = build_visual_html_tree( $html, '<body>' );
		$this->assertSame( $expected, $tree_result );
	}
}
