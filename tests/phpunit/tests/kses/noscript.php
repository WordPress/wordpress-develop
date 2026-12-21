<?php
/**
 * Tests how wp_kses() handles NOSCRIPT elements in untrusted content.
 *
 * @group kses
 *
 * @covers ::wp_kses
 * @covers ::wp_sanitize_html_kses
 */
class Tests_Kses_Noscript extends WP_UnitTestCase {

	/**
	 * Tests that a NOSCRIPT element is removed with its contents and the content after it is kept.
	 *
	 * @ticket 66674
	 *
	 * @dataProvider data_noscript_elements_that_end_at_the_same_place
	 *
	 * @param string $content  Content to sanitize.
	 * @param string $expected Expected sanitized content.
	 */
	public function test_removes_noscript_and_keeps_following_content( $content, $expected ) {
		$this->assertEqualHTML( $expected, wp_kses_post( $content ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_noscript_elements_that_end_at_the_same_place() {
		return array(
			'Image fallback'                        => array(
				'<p>Before</p><noscript><img src="a.jpg"></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Text only'                             => array(
				'<p>Before</p><noscript>Enable JavaScript.</noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Empty'                                 => array(
				'<p>Before</p><noscript></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Upper and mixed case tag names'        => array(
				'<p>Before</p><NOSCRIPT><img src="a.jpg"></NoScript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Whitespace before the closing bracket' => array(
				"<p>Before</p><noscript><img src=\"a.jpg\"></noscript\n><p>After</p>",
				'<p>Before</p><p>After</p>',
			),
			'Solidus after the closing tag name'    => array(
				'<p>Before</p><noscript><img src="a.jpg"></noscript/><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Two elements'                          => array(
				'<p>One</p><noscript>a</noscript><p>Two</p><noscript>b</noscript><p>Three</p>',
				'<p>One</p><p>Two</p><p>Three</p>',
			),
			'Similar closing tag inside'            => array(
				'<p>Before</p><noscript><!-- </noscriptx> --></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Squarespace lazy-loaded image'         => array(
				'<p>Intro paragraph.</p><noscript><img src="https://images.squarespace-cdn.com/content/v1/abc/photo.jpg" alt="" /></noscript><img class="thumb-image" src="https://images.squarespace-cdn.com/content/v1/abc/photo.jpg" alt="" /><p>Rest of the post.</p>',
				'<p>Intro paragraph.</p><img class="thumb-image" src="https://images.squarespace-cdn.com/content/v1/abc/photo.jpg" alt=""><p>Rest of the post.</p>',
			),
			'Disqus embed code'                     => array(
				'<div id="disqus_thread"></div><noscript>Please enable JavaScript to view the <a href="https://disqus.com/?ref_noscript" rel="nofollow">comments powered by Disqus.</a></noscript><p>After</p>',
				'<div id="disqus_thread"></div><p>After</p>',
			),
			'Meta Pixel embed code'                 => array(
				'<p>Before</p><noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=1234567890&ev=PageView&noscript=1"/></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Crowdsignal embed code'                => array(
				'<p>Before</p><noscript><a href="https://polldaddy.com/poll/123456/">What is your favourite color?</a></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'IFRAME fallback'                       => array(
				'<p>Before</p><noscript><iframe src="https://example.com/embed" height="0" width="0"></iframe></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'STYLE element and comment'             => array(
				'<p>Before</p><noscript><!-- fallback --><style>.lazy { display: none; }</style></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'A elements inside'                     => array(
				'<p>Before</p><noscript><a href="a">One<a href="b">Two</a></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
		);
	}

	/**
	 * Tests that the contents of a NOSCRIPT element are read as plain text up to the first
	 * `</noscript`, as a browser with scripting enabled reads them, and that sanitizing
	 * resumes right after that closing tag.
	 *
	 * The element never reaches the output, so a browser cannot read the output differently
	 * whether scripting is enabled or not.
	 *
	 * @ticket 66674
	 *
	 * @dataProvider data_noscript_contents_read_as_text
	 *
	 * @param string $content  Content to sanitize.
	 * @param string $expected Expected sanitized content.
	 */
	public function test_resumes_after_first_noscript_closing_tag( $content, $expected ) {
		$this->assertEqualHTML( $expected, wp_kses_post( $content ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_noscript_contents_read_as_text() {
		return array(
			'Unclosed P element inside'             => array(
				'<noscript><p>1</noscript><p>2</p>',
				'<p>2</p>',
			),
			'Closing tag inside a STYLE comment'    => array(
				'<noscript><style><!--</noscript>after',
				'after',
			),
			'Closing tag inside an attribute value' => array(
				'<noscript><div class="</noscript>">after',
				'"&gt;after',
			),
			'Closing tag inside a SCRIPT element'   => array(
				'a<noscript>b<script>c</noscript>d</script>e<h1>site</h1>',
				'ade<h1>site</h1>',
			),
			'Closing tag inside a comment'          => array(
				'<p>Before</p><noscript><!--</noscript><p>Inside</p>--></noscript><p>After</p>',
				'<p>Before</p><p>Inside</p>--&gt;<p>After</p>',
			),
			'Closing tag inside an IMG attribute'   => array(
				'<p>Before</p><noscript><img alt="</noscript><p>Inside</p>"></noscript><p>After</p>',
				'<p>Before</p><p>Inside</p>"&gt;<p>After</p>',
			),
			'Closing tag inside a TEXTAREA element' => array(
				'<p>Before</p><noscript><textarea></noscript><p>Inside</p></textarea></noscript><p>After</p>',
				'<p>Before</p><p>Inside</p></textarea><p>After</p>',
			),
			'Nested NOSCRIPT element'               => array(
				'<p>Before</p><noscript><noscript></noscript><p>Inside</p></noscript><p>After</p>',
				'<p>Before</p><p>Inside</p><p>After</p>',
			),
			'Unclosed DIV element inside'           => array(
				'<p>Before</p><noscript><div></noscript><p>Inside</p></div></noscript><p>After</p>',
				'<p>Before</p><p>Inside</p></div><p>After</p>',
			),
			'Unmatched closing tag inside'          => array(
				'<p>Before</p><noscript></span></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Closing tag for an element outside'    => array(
				'<div><p>Before</p><noscript></div><p>Inside</p></noscript><p>After</p></div>',
				'<div><p>Before</p><p>After</p></div>',
			),
			'SVG element inside'                    => array(
				'<p>Before</p><noscript><svg><![CDATA[ > </noscript> ]]></svg></noscript><p>After</p>',
				'<p>Before</p> ]]&gt;<p>After</p>',
			),
			'PLAINTEXT element inside'              => array(
				'<p>Before</p><noscript><plaintext></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Elements of any kind inside'           => array(
				'<p>Before</p><noscript><p>Enable <b>JavaScript</b>.</p><div><span>Thanks</span></div></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Unclosed B element inside'             => array(
				'<p>Before</p><noscript><b>Inside</noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'Unclosed A element inside'             => array(
				'<p>Before</p><noscript><a href="a">Inside</noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
			'A closing tag without an opener'       => array(
				'<p><a href="a">Before<noscript></a></noscript>After</a></p>',
				'<p><a href="a">BeforeAfter</a></p>',
			),
			'Whole page inside'                     => array(
				'<p>Before</p><noscript><html><head><title>Embed</title></head><body><p>Fallback</p></body></html></noscript><p>After</p>',
				'<p>Before</p><p>After</p>',
			),
		);
	}

	/**
	 * Tests that sanitizing stops at a NOSCRIPT element with no closing tag, or with block
	 * delimiters inside, since removing those would leave the blocks unbalanced.
	 *
	 * @ticket 66674
	 *
	 * @dataProvider data_noscript_elements_that_stop_sanitizing
	 *
	 * @param string $content  Content to sanitize.
	 * @param string $expected Expected sanitized content.
	 */
	public function test_stops_at_noscript_without_end_or_with_block_delimiters( $content, $expected ) {
		$this->assertEqualHTML( $expected, wp_kses_post( $content ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_noscript_elements_that_stop_sanitizing() {
		return array(
			'Unclosed NOSCRIPT element' => array(
				'<p>Before</p><noscript><p>Inside</p>',
				'<p>Before</p>',
			),
			'Similar closing tag only'  => array(
				'<p>Before</p><noscript>Inside</noscriptx><p>After</p>',
				'<p>Before</p>',
			),
			'Block opener inside'       => array(
				'<p>Before</p><noscript><!-- wp:paragraph --></noscript><p>After</p>',
				'<p>Before</p>',
			),
			'Block closer inside'       => array(
				'<p>Before</p><noscript><!-- /wp:paragraph --></noscript><p>After</p>',
				'<p>Before</p>',
			),
			'Void block inside'         => array(
				'<p>Before</p><noscript><!-- wp:separator /--></noscript><p>After</p>',
				'<p>Before</p>',
			),
		);
	}

	/**
	 * Tests that the content after every NOSCRIPT element is kept in a document with more
	 * NOSCRIPT elements than the Tag Processor allows seeks.
	 *
	 * @ticket 66674
	 */
	public function test_keeps_content_after_many_noscript_elements() {
		$count  = WP_HTML_Tag_Processor::MAX_SEEK_OPS + 5;
		$output = wp_kses_post( str_repeat( '<noscript>x</noscript><p>k</p>', $count ) );

		$this->assertSame( str_repeat( '<p>k</p>', $count ), $output );
	}

	/**
	 * Tests that the content after a NOSCRIPT element is kept when a user without
	 * the unfiltered_html capability saves a post.
	 *
	 * @ticket 66674
	 *
	 * @covers ::wp_insert_post
	 */
	public function test_post_content_after_noscript_is_saved() {
		kses_init_filters();

		try {
			$post_id = self::factory()->post->create(
				array(
					'post_content' => '<p>Before</p><noscript><img src="a.jpg"></noscript><p>After</p>',
				)
			);
		} finally {
			kses_remove_filters();
		}

		$this->assertEqualHTML( '<p>Before</p><p>After</p>', get_post( $post_id )->post_content );
	}
}
