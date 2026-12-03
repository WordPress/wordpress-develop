<?php
/**
 * Some simple test cases for KSES post content filtering
 *
 * @group formatting
 * @group kses
 */
class Tests_Kses extends WP_UnitTestCase {

	/**
	 * @dataProvider data_wp_filter_post_kses_address
	 * @ticket 20210
	 *
	 * @param string $content  Test string for kses.
	 * @param string $expected Expected result after passing through kses.
	 */
	public function test_wp_filter_post_kses_address( $content, $expected ) {
		global $allowedposttags;

		$this->assertEqualHTML( $expected, wp_kses( $content, $allowedposttags ) );
	}

	/**
	 * Data provider for test_wp_filter_post_kses_address.
	 *
	 * @return array[] Arguments {
	 *     @type string $content  Test string for kses.
	 *     @type string $expected Expected result after passing through kses.
	 * }
	 */
	public static function data_wp_filter_post_kses_address() {
		$attributes = array(
			'class' => 'classname',
			'id'    => 'id',
			'style' => array(
				'color: red;',
				'color: red',
				'color: red; text-align:center',
				'color: red; text-align:center;',
			),
			'title' => 'title',
		);

		$data = array();

		foreach ( $attributes as $name => $values ) {
			foreach ( (array) $values as $value ) {
				$content  = "<address $name='$value'>1 WordPress Avenue, The Internet.</address>";
				$expected = "<address $name='" . str_replace( '; ', ';', trim( $value, ';' ) ) . "'>1 WordPress Avenue, The Internet.</address>";

				$data[] = array( $content, $expected );
			}
		}

		return $data;
	}

	/**
	 * @dataProvider data_wp_filter_post_kses_a
	 * @ticket 20210
	 *
	 * @param string $content  Test string for kses.
	 * @param string $expected Expected result after passing through kses.
	 */
	public function test_wp_filter_post_kses_a( $content, $expected ) {
		global $allowedposttags;

		$this->assertEqualHTML( $expected, wp_kses( $content, $allowedposttags ) );
	}

	/**
	 * Data provider for test_wp_filter_post_kses_a.
	 *
	 * @return array[] Arguments {
	 *     @type string $content  Test string for kses.
	 *     @type string $expected Expected result after passing through kses.
	 * }
	 */
	public static function data_wp_filter_post_kses_a() {
		$attributes = array(
			'class'    => 'classname',
			'id'       => 'id',
			'style'    => 'color: red;',
			'title'    => 'title',
			'href'     => 'http://example.com',
			'rel'      => 'related',
			'rev'      => 'revision',
			'name'     => 'name',
			'target'   => '_blank',
			'download' => '',
		);

		$data = array();

		foreach ( $attributes as $name => $value ) {
			if ( $value ) {
				$attr          = "$name='$value'";
				$expected_attr = "$name='" . trim( $value, ';' ) . "'";
			} else {
				$attr          = $name;
				$expected_attr = $name;
			}
			$content  = "<a $attr>I link this</a>";
			$expected = "<a $expected_attr>I link this</a>";
			$data[]   = array( $content, $expected );
		}

		return $data;
	}

	/**
	 * Ensures that repeated runs return the same result.
	 *
	 * @ticket 65984
	 *
	 * @dataProvider data_wp_kses_idempotent_inputs
	 *
	 * @param string $input                 Process this HTML.
	 * @param array|null $allowed_html      Optional. If provided, will be passed into `wp_kses()`.
	 *                                      Default is to rely on the WordPress defaults.
	 * @param array|null $allowed_protocols Optional. If provided, will be passed into `wp_kses()`.
	 *                                      Default is to rely on the WordPress defaults.
	 * @return void
	 */
	public function test_wp_kses_is_idempotent( string $input, ?array $allowed_html = null, ?array $allowed_protocols = null ): void {
		$output = wp_kses( $input, $allowed_html, $allowed_protocols );

		$this->assertSame(
			$output,
			wp_kses( $output, $allowed_html, $allowed_protocols ),
			'Should have produced the same output after running the given input back through `wp_kses()`'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_wp_kses_idempotent_inputs(): array {
		return array(
			array(
				'<div>a < b</div>',
			),
			array(
				'<div id="a < b">',
				array(
					'div' => array(
						'id' => true,
					),
				),
			),
		);
	}

	/**
	 * Test video tag.
	 *
	 * @ticket 50167
	 * @ticket 29826
	 * @dataProvider data_wp_kses_video
	 *
	 * @param string $source   Source HTML.
	 * @param string $context  Context to use for parsing source.
	 * @param string $expected Expected output following KSES parsing.
	 */
	public function test_wp_kses_video( $source, $context, $expected ) {
		$this->assertEqualHTML( $expected, wp_kses( $source, $context ) );
	}

	/**
	 * Data provider for test_wp_kses_video
	 *
	 * @return array[] Array containing test data {
	 *     @type string $source   Source HTML.
	 *     @type string $context  Context to use for parsing source.
	 *     @type string $expected Expected output following KSES parsing.
	 * }
	 */
	public static function data_wp_kses_video() {
		return array(
			// Set 0: Valid post object params in post context.
			array(
				'<video src="movie.mov" autoplay controls height=9 loop muted poster="still.gif" playsinline preload width=16 />',
				'post',
				'<video src="movie.mov" autoplay controls height="9" loop muted poster="still.gif" playsinline preload width="16" />',
			),
			// Set 1: Valid post object params in data context.
			array(
				'<video src="movie.mov" autoplay controls height=9 loop muted poster="still.gif" playsinline preload width=16 />',
				'data',
				'',
			),
			// Set 2: Disallowed urls in post context.
			array(
				'<video src="bad://w.org/movie.mov" poster="bad://w.org/movie.jpg" />',
				'post',
				'<video src="//w.org/movie.mov" poster="//w.org/movie.jpg" />',
			),
			// Set 3: Disallowed attributes in post context.
			array(
				'<video onload="alert(1);" src="https://videos.files.wordpress.com/DZEMDKxc/video-0f9c363010.mp4" />',
				'post',
				'<video src="https://videos.files.wordpress.com/DZEMDKxc/video-0f9c363010.mp4" />',
			),
		);
	}

	/**
	 * @dataProvider data_wp_filter_post_kses_abbr
	 * @ticket 20210
	 *
	 * @param string $content  Test string for kses.
	 * @param string $expected Expected result after passing through kses.
	 */
	public function test_wp_filter_post_kses_abbr( $content, $expected ) {
		global $allowedposttags;

		$this->assertEqualHTML( $expected, wp_kses( $content, $allowedposttags ) );
	}

	/**
	 * Data provider for data_wp_filter_post_kses_abbr.
	 *
	 * @return array[] Arguments {
	 *     @type string $content  Test string for kses.
	 *     @type string $expected Expected result after passing through kses.
	 * }
	 */
	public static function data_wp_filter_post_kses_abbr() {
		$attributes = array(
			'class' => 'classname',
			'id'    => 'id',
			'style' => 'color: red;',
			'title' => 'title',
		);

		$data = array();

		foreach ( $attributes as $name => $value ) {
			$content  = "<abbr $name='$value'>WP</abbr>";
			$expected = "<abbr $name='" . trim( $value, ';' ) . "'>WP</abbr>";
			$data[]   = array( $content, $expected );
		}

		return $data;
	}

	public function test_feed_links() {
		global $allowedposttags;

		$content = <<<EOF
<a href="feed:javascript:alert(1)">CLICK ME</a>
<a href="feed:javascript:feed:alert(1)">CLICK ME</a>
<a href="feed:feed:javascript:alert(1)">CLICK ME</a>
<a href="javascript:feed:alert(1)">CLICK ME</a>
<a href="javascript:feed:javascript:alert(1)">CLICK ME</a>
<a href="feed:feed:feed:javascript:alert(1)">CLICK ME</a>
<a href="feed:feed:feed:feed:javascript:alert(1)">CLICK ME</a>
<a href="feed:feed:feed:feed:feed:javascript:alert(1)">CLICK ME</a>
<a href="feed:javascript:feed:javascript:feed:javascript:alert(1)">CLICK ME</a>
<a href="feed:javascript:feed:javascript:feed:javascript:feed:javascript:feed:javascript:alert(1)">CLICK ME</a>
<a href="feed:feed:feed:http:alert(1)">CLICK ME</a>
EOF;

		$expected = <<<EOF
<a href="feed:alert(1)">CLICK ME</a>
<a href="feed:feed:alert(1)">CLICK ME</a>
<a href="feed:feed:alert(1)">CLICK ME</a>
<a href="feed:alert(1)">CLICK ME</a>
<a href="feed:alert(1)">CLICK ME</a>
<a href="">CLICK ME</a>
<a href="">CLICK ME</a>
<a href="">CLICK ME</a>
<a href="">CLICK ME</a>
<a href="">CLICK ME</a>
<a href="">CLICK ME</a>
EOF;

		$this->assertEqualHTML( $expected, wp_kses( $content, $allowedposttags ) );
	}

	public function test_wp_kses_bad_protocol() {
		$bad = array(
			'dummy:alert(1)',
			'javascript:alert(1)',
			'JaVaScRiPt:alert(1)',
			'javascript:alert(1);',
			'javascript&#58;alert(1);',
			'javascript&#0058;alert(1);',
			'javascript&#0000058alert(1);',
			'javascript&#x3A;alert(1);',
			'javascript&#X3A;alert(1);',
			'javascript&#X3a;alert(1);',
			'javascript&#x3a;alert(1);',
			'javascript&#x003a;alert(1);',
			'&#x6A&#x61&#x76&#x61&#x73&#x63&#x72&#x69&#x70&#x74&#x3A&#x61&#x6C&#x65&#x72&#x74&#x28&#x27&#x58&#x53&#x53&#x27&#x29',
			'jav	ascript:alert(1);',
			'jav&#x09;ascript:alert(1);',
			'jav&#x0A;ascript:alert(1);',
			'jav&#x0D;ascript:alert(1);',
			' &#14;  javascript:alert(1);',
			'javascript:javascript:alert(1);',
			'javascript&#58;javascript:alert(1);',
			'javascript&#0000058javascript:alert(1);',
			'javascript:javascript&#58;alert(1);',
			'javascript:javascript&#0000058alert(1);',
			'javascript&#0000058alert(1)//?:',
			'feed:javascript:alert(1)',
			'feed:javascript:feed:javascript:feed:javascript:alert(1)',
			'javascript&#58alert(1)',
			'javascript&#x3ax=1;alert(1)',
		);
		foreach ( $bad as $k => $x ) {
			$result = wp_kses_bad_protocol( wp_kses_normalize_entities( $x ), wp_allowed_protocols() );
			if ( ! empty( $result ) && 'alert(1);' !== $result && 'alert(1)' !== $result ) {
				switch ( $k ) {
					case 6:
						$this->assertSame( 'javascript&amp;#0000058alert(1);', $result );
						break;
					case 12:
						$this->assertSame( str_replace( '&', '&amp;', $x ), $result );
						break;
					case 22:
						$this->assertSame( 'javascript&amp;#0000058alert(1);', $result );
						break;
					case 23:
						$this->assertSame( 'javascript&amp;#0000058alert(1)//?:', $result );
						break;
					case 24:
						$this->assertSame( 'feed:alert(1)', $result );
						break;
					case 26:
						$this->assertSame( 'javascript&amp;#58alert(1)', $result );
						break;
					case 27:
						$this->assertSame( 'javascript&amp;#x3ax=1;alert(1)', $result );
						break;
					default:
						$this->fail( "wp_kses_bad_protocol failed on $k, $x. Result: $result" );
				}
			}
		}

		$bad_not_normalized = array(
			'dummy&colon;alert(1)',
			'javascript&colon;alert(1)',
			'javascript&CoLon;alert(1)',
			'javascript&COLON;alert(1);',
			'javascript&#58;alert(1);',
			'javascript&#0058;alert(1);',
			'javascript&#0000058alert(1);',
			'jav	ascript&COLON;alert(1);',
			'javascript&#58;javascript&colon;alert(1);',
			'javascript&#58;javascript&colon;alert(1);',
			'javascript&#0000058javascript&colon;alert(1);',
			'javascript&#58;javascript&#0000058alert(1);',
			'javascript&#58alert(1)',
		);
		foreach ( $bad_not_normalized as $k => $x ) {
			$result = wp_kses_bad_protocol( $x, wp_allowed_protocols() );
			if ( ! empty( $result ) && 'alert(1);' !== $result && 'alert(1)' !== $result ) {
				$this->fail( "wp_kses_bad_protocol failed on $k, $x. Result: $result" );
			}
		}

		$safe = array(
			'dummy:alert(1)',
			'HTTP://example.org/',
			'http://example.org/',
			'http&#58;//example.org/',
			'http&#x3A;//example.org/',
			'https://example.org',
			'http://example.org/wp-admin/post.php?post=2&amp;action=edit',
			'http://example.org/index.php?test=&#039;blah&#039;',
		);
		foreach ( $safe as $x ) {
			$result = wp_kses_bad_protocol( wp_kses_normalize_entities( $x ), array( 'http', 'https', 'dummy' ) );
			if ( $result !== $x && 'http://example.org/' !== $result ) {
				$this->fail( "wp_kses_bad_protocol incorrectly blocked $x" );
			}
		}
	}

	public function test_hackers_attacks() {
		$xss = simplexml_load_file( DIR_TESTDATA . '/formatting/xssAttacks.xml' );
		foreach ( $xss->attack as $attack ) {
			if ( in_array( (string) $attack->name, array( 'IMG Embedded commands 2', 'US-ASCII encoding', 'OBJECT w/Flash 2', 'Character Encoding Example' ), true ) ) {
				continue;
			}

			$code = (string) $attack->code;

			if ( 'See Below' === $code ) {
				continue;
			}

			if ( substr( $code, 0, 4 ) === 'perl' ) {
				$pos  = strpos( $code, '"' ) + 1;
				$code = substr( $code, $pos, strrpos( $code, '"' ) - $pos );
				$code = str_replace( '\0', "\0", $code );
			}

			$result = trim( wp_kses_data( $code ) );

			if ( in_array( $result, array( '', 'XSS', 'alert("XSS");', "alert('XSS');" ), true ) ) {
				continue;
			}

			switch ( $attack->name ) {
				case 'XSS Locator':
					$this->assertEqualHTML( '\';alert(String.fromCharCode(88,83,83))//\\\';alert(String.fromCharCode(88,83,83))//";alert(String.fromCharCode(88,83,83))//\\";alert(String.fromCharCode(88,83,83))//--&gt;"&gt;\'&gt;=&amp;{}', $result );
					break;
				case 'XSS Quick Test':
					$this->assertEqualHTML( '\'\';!--"=&amp;{()}', $result );
					break;
				case 'SCRIPT w/Alert()':
					$this->assertEqualHTML( "alert('XSS')", $result );
					break;
				case 'SCRIPT w/Char Code':
					$this->assertEqualHTML( 'alert(String.fromCharCode(88,83,83))', $result );
					break;
				case 'IMG STYLE w/expression':
					$this->assertEqualHTML( 'exp/*', $result );
					break;
				case 'List-style-image':
					$this->assertEqualHTML( 'li {list-style-image: url("javascript:alert(\'XSS\')");}XSS', $result );
					break;
				case 'STYLE':
					$this->assertEqualHTML( "alert('XSS');", $result );
					break;
				case 'STYLE w/background-image':
					$this->assertEqualHTML( '<A></A>', $result );
					break;
				case 'STYLE w/background':
					$this->assertEqualHTML( 'BODY{background:url("javascript:alert(\'XSS\')")}', $result );
					break;
				case 'Remote Stylesheet 2':
					$this->assertEqualHTML( "@import'http://ha.ckers.org/xss.css';", $result );
					break;
				case 'Remote Stylesheet 3':
					$this->assertEqualHTML( '&lt;META HTTP-EQUIV=&quot;Link&quot; Content=&quot;; REL=stylesheet"&gt;', $result );
					break;
				case 'Remote Stylesheet 4':
					$this->assertEqualHTML( 'BODY{-moz-binding:url("http://ha.ckers.org/xssmoz.xml#xss")}', $result );
					break;
				case 'XML data island w/CDATA':
					$this->assertEqualHTML( ']]>', $result );
					break;
				case 'XML data island w/comment':
					$this->assertEqualHTML( '<I><B></B></I>', $result );
					break;
				case 'XML HTML+TIME':
					$this->assertEqualHTML( '', $result );
					break;
				case 'Commented-out Block':
					$this->assertEqualHTML( "<!--[if gte IE 4]>\n&lt;SCRIPT>alert('XSS');&lt;/SCRIPT>\n&lt;![endif]-->", $result );
					break;
				case 'Cookie Manipulation':
					$this->assertEqualHTML( '&lt;META HTTP-EQUIV=&quot;Set-Cookie&quot; Content=&quot;USERID=alert(\'XSS\')"&gt;', $result );
					break;
				case 'SSI':
					$this->assertEqualHTML( '<!--#exec cmd="/bin/echo \'&lt;SCRIPT SRC\'"--><!--#exec cmd="/bin/echo \'=http://ha.ckers.org/xss.js>&lt;/SCRIPT>\'"-->', $result );
					break;
				case 'PHP':
					$this->assertEqualHTML( 'alert("XSS")\'); ?&gt;', $result );
					break;
				case 'UTF-7 Encoding':
					$this->assertEqualHTML( '+ADw-SCRIPT+AD4-alert(\'XSS\');+ADw-/SCRIPT+AD4-', $result );
					break;
				case 'Escaping JavaScript escapes':
					$this->assertEqualHTML( '\";alert(\'XSS\');//', $result );
					break;
				case 'STYLE w/broken up JavaScript':
					$this->assertEqualHTML( '@im\port\'\ja\vasc\ript:alert("XSS")\';', $result );
					break;
				case 'Null Chars 2':
					$this->assertEqualHTML( '&amp;alert("XSS")', $result );
					break;
				case 'No Closing Script Tag':
					$this->assertEqualHTML( '&lt;SCRIPT SRC=http://ha.ckers.org/xss.js', $result );
					break;
				case 'Half-Open HTML/JavaScript':
					$this->assertEqualHTML( '&lt;IMG SRC=&quot;javascript:alert(&#039;XSS&#039;)&quot;', $result );
					break;
				case 'Double open angle brackets':
					$this->assertEqualHTML( '&lt;IFRAME SRC=http://ha.ckers.org/scriptlet.html &lt;', $result );
					break;
				case 'Extraneous Open Brackets':
					$this->assertSame( '&lt;', $result );
					break;
				case 'Malformed IMG Tags':
					$this->assertEqualHTML( '">', $result );
					break;
				case 'No Quotes/Semicolons':
					$this->assertEqualHTML( "a=/XSS/\nalert(a.source)", $result );
					break;
				case 'Evade Regex Filter 1':
					$this->assertEqualHTML( '" SRC="http://ha.ckers.org/xss.js"&gt;', $result );
					break;
				case 'Evade Regex Filter 4':
					$this->assertEqualHTML( '\'" SRC="http://ha.ckers.org/xss.js"&gt;', $result );
					break;
				case 'Evade Regex Filter 5':
					$this->assertEqualHTML( '` SRC="http://ha.ckers.org/xss.js"&gt;', $result );
					break;
				case 'Filter Evasion 1':
					$this->assertEqualHTML( 'PT SRC="http://ha.ckers.org/xss.js"&gt;', $result );
					break;
				case 'Filter Evasion 2':
					$this->assertEqualHTML( '\'&gt;" SRC="http://ha.ckers.org/xss.js"&gt;', $result );
					break;
				default:
					$this->fail( 'KSES failed on ' . $attack->name . ': ' . $result );
			}
		}
	}

	public function wp_kses_allowed_html_filter( $html, $context ) {
		if ( 'post' === $context ) {
			return array( 'a' => array( 'href' => true ) );
		} else {
			return array( 'a' => array( 'href' => false ) );
		}
	}

	/**
	 * @ticket 20210
	 */
	public function test_wp_kses_allowed_html() {
		global $allowedposttags, $allowedtags, $allowedentitynames;

		$this->assertSame( $allowedposttags, wp_kses_allowed_html( 'post' ) );

		$tags = wp_kses_allowed_html( 'post' );

		$this->assertNotEmpty( $tags );

		foreach ( $tags as $tag ) {
			$this->assertTrue( $tag['class'] );
			$this->assertTrue( $tag['dir'] );
			$this->assertTrue( $tag['id'] );
			$this->assertTrue( $tag['lang'] );
			$this->assertTrue( $tag['style'] );
			$this->assertTrue( $tag['tabindex'] );
			$this->assertTrue( $tag['title'] );
			$this->assertTrue( $tag['xml:lang'] );
		}

		$this->assertSame( $allowedtags, wp_kses_allowed_html( 'data' ) );
		$this->assertSame( $allowedtags, wp_kses_allowed_html( '' ) );
		$this->assertSame( $allowedtags, wp_kses_allowed_html() );

		$tags = wp_kses_allowed_html( 'user_description' );
		$this->assertTrue( $tags['a']['rel'] );

		$tags = wp_kses_allowed_html();
		$this->assertArrayNotHasKey( 'rel', $tags['a'] );

		$this->assertSame( array(), wp_kses_allowed_html( 'strip' ) );

		$custom_tags = array(
			'a' => array(
				'href'   => true,
				'rel'    => true,
				'rev'    => true,
				'name'   => true,
				'target' => true,
			),
		);

		$this->assertSame( $custom_tags, wp_kses_allowed_html( $custom_tags ) );

		add_filter( 'wp_kses_allowed_html', array( $this, 'wp_kses_allowed_html_filter' ), 10, 2 );

		$this->assertSame( array( 'a' => array( 'href' => true ) ), wp_kses_allowed_html( 'post' ) );
		$this->assertSame( array( 'a' => array( 'href' => false ) ), wp_kses_allowed_html( 'data' ) );

		remove_filter( 'wp_kses_allowed_html', array( $this, 'wp_kses_allowed_html_filter' ) );
		$this->assertSame( $allowedposttags, wp_kses_allowed_html( 'post' ) );
		$this->assertSame( $allowedtags, wp_kses_allowed_html( 'data' ) );
	}

	/**
	 * Tests that the comment content context allows only the mention span beyond the defaults.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_allow_note_mention_span
	 */
	public function test_wp_kses_allowed_html_pre_comment_content_allows_only_the_mention_span() {
		global $allowedtags;

		$allowed = wp_kses_allowed_html( 'pre_comment_content' );

		$this->assertSame(
			array( 'class' => true ),
			$allowed['span'],
			'The mention span should be allowed in comment content.'
		);

		unset( $allowed['span'] );
		$this->assertSame(
			$allowedtags,
			$allowed,
			'Nothing beyond the mention span should be allowed on top of the default comment tags.'
		);
	}

	/**
	 * Tests that a note mention survives content sanitization of a `note` comment.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_allow_note_mention_span
	 * @covers ::_wp_kses_sanitize_note_mention_classes
	 */
	public function test_note_mention_markup_survives_note_content_sanitization() {
		add_filter( 'pre_comment_content', 'wp_filter_kses' );

		$content  = 'Hello <span class="wp-note-mention user-2">@admin</span>!';
		$filtered = wp_filter_comment( wp_slash( $this->get_mention_commentdata( 'note', $content ) ) );

		remove_filter( 'pre_comment_content', 'wp_filter_kses' );

		$this->assertSame( $content, wp_unslash( $filtered['comment_content'] ) );
	}

	/**
	 * Tests that the mention markup also survives in regular comment content.
	 *
	 * The allowance is always on rather than scoped per comment type: the
	 * mention markup is inert, so uniform sanitization avoids stateful
	 * arming and disarming of kses filters around each note write.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_allow_note_mention_span
	 * @covers ::_wp_kses_sanitize_note_mention_classes
	 */
	public function test_note_mention_markup_survives_regular_comment_content_sanitization() {
		add_filter( 'pre_comment_content', 'wp_filter_kses' );
		$content  = 'Hello <span class="wp-note-mention user-2">@admin</span>!';
		$filtered = wp_filter_comment( wp_slash( $this->get_mention_commentdata( 'comment', $content ) ) );

		$this->assertSame( $content, wp_unslash( $filtered['comment_content'] ) );
	}

	/**
	 * Tests that span classes are reduced to the two mention tokens.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_sanitize_note_mention_classes
	 */
	public function test_note_mention_span_classes_are_reduced_to_the_mention_tokens() {
		add_filter( 'pre_comment_content', 'wp_filter_kses' );
		$content  = 'Hello <span class="wp-note-mention user-2 is-destructive components-button">@admin</span>!';
		$filtered = wp_filter_comment( wp_slash( $this->get_mention_commentdata( 'note', $content ) ) );

		$this->assertSame(
			'Hello <span class="wp-note-mention user-2">@admin</span>!',
			wp_unslash( $filtered['comment_content'] ),
			'Class tokens beyond `wp-note-mention` and `user-N` should be stripped from spans.'
		);
	}

	/**
	 * Tests that class tokens are reduced on spans regardless of tag-name casing.
	 *
	 * kses preserves tag-name casing, so the class reduction must match `SPAN`
	 * case-insensitively rather than bail on a `<span` substring check.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_sanitize_note_mention_classes
	 */
	public function test_note_mention_class_tokens_are_reduced_on_uppercase_span_tags() {
		add_filter( 'pre_comment_content', 'wp_filter_kses' );
		$content  = 'Hello <SPAN class="wp-note-mention user-2 is-destructive">@admin</SPAN>!';
		$filtered = wp_filter_comment( wp_slash( $this->get_mention_commentdata( 'note', $content ) ) );

		$this->assertEqualHTML(
			'Hello <span class="wp-note-mention user-2">@admin</span>!',
			wp_unslash( $filtered['comment_content'] ),
			'<body>',
			'Class tokens should be reduced on spans regardless of tag-name casing.'
		);
	}

	/**
	 * Tests that the class attribute is removed when no mention tokens remain.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_sanitize_note_mention_classes
	 */
	public function test_note_mention_class_attribute_removed_when_no_tokens_remain() {
		add_filter( 'pre_comment_content', 'wp_filter_kses' );
		$content  = 'Hello <span class="is-destructive user-0 user-x wp-note-mention-foo">there</span>!';
		$filtered = wp_filter_comment( wp_slash( $this->get_mention_commentdata( 'comment', $content ) ) );

		// Markup-equivalence assertion: the HTML API's whitespace handling
		// when removing the final attribute is not part of its contract.
		$this->assertEqualHTML(
			'Hello <span>there</span>!',
			wp_unslash( $filtered['comment_content'] ),
			'<body>',
			'A span with no valid mention tokens should lose its class attribute entirely.'
		);
	}

	/**
	 * Tests that only the `class` attribute is allowed on mention spans.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_allow_note_mention_span
	 */
	public function test_note_mention_allows_only_class_on_mention_spans() {
		add_filter( 'pre_comment_content', 'wp_filter_kses' );
		$content  = 'Hello <span class="wp-note-mention user-2" data-user-id="2" onclick="alert(1)" style="color:red" id="mention">@admin</span>!';
		$filtered = wp_filter_comment( wp_slash( $this->get_mention_commentdata( 'note', $content ) ) );

		$this->assertSame(
			'Hello <span class="wp-note-mention user-2">@admin</span>!',
			wp_unslash( $filtered['comment_content'] ),
			'Attributes beyond `class` should be stripped from spans.'
		);
	}

	/**
	 * Tests that `class` is still stripped from links in comment content.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_allow_note_mention_span
	 */
	public function test_class_is_still_stripped_from_links_in_comment_content() {
		add_filter( 'pre_comment_content', 'wp_filter_kses' );

		/*
		 * The href is external to the test site so that wp_rel_ugc() - which
		 * applies to notes like any other comment - deterministically appends
		 * `rel="nofollow ugc"`.
		 */
		$content  = 'Hello <a class="wp-note-mention user-2" href="https://example.com/author/admin/">@admin</a>!';
		$filtered = wp_filter_comment( wp_slash( $this->get_mention_commentdata( 'note', $content ) ) );

		$this->assertSame(
			'Hello <a href="https://example.com/author/admin/" rel="nofollow ugc">@admin</a>!',
			wp_unslash( $filtered['comment_content'] ),
			'The class allowance is scoped to spans; links keep the default sanitization.'
		);
	}

	/**
	 * Tests that the class reduction is skipped while the restrictive comment kses is inactive.
	 *
	 * Users with `unfiltered_html` are filtered through `wp_filter_post_kses`
	 * (or not at all), where arbitrary classes are permitted; the mention
	 * class reduction must not narrow what they can post.
	 *
	 * @ticket 65622
	 *
	 * @covers ::_wp_kses_sanitize_note_mention_classes
	 */
	public function test_note_mention_class_reduction_skipped_when_restrictive_kses_is_inactive() {
		// kses_init() hooks wp_filter_kses by default in the test
		// environment, so detach it to simulate the unfiltered_html setup.
		// The test framework restores filters after each test.
		remove_filter( 'pre_comment_content', 'wp_filter_kses' );

		$content = 'Hello <span class="components-button is-destructive">there</span>!';

		$this->assertSame(
			wp_slash( $content ),
			_wp_kses_sanitize_note_mention_classes( wp_slash( $content ) ),
			'Span classes should be left untouched when wp_filter_kses is not active.'
		);
	}

	/**
	 * Builds a complete commentdata array for wp_filter_comment().
	 *
	 * @param 'note'|'comment' $comment_type The comment type.
	 * @param string           $content      The comment content.
	 * @return array{
	 *     comment_content: string,
	 *     ...
	 * }
	 */
	private function get_mention_commentdata( string $comment_type, string $content ): array {
		return array(
			'comment_content'      => $content,
			'comment_type'         => $comment_type,
			'comment_author'       => 'admin',
			'comment_author_IP'    => '127.0.0.1',
			'comment_author_url'   => 'http://example.org',
			'comment_author_email' => 'admin@example.org',
			'comment_agent'        => '',
		);
	}

	public function test_hyphenated_tag() {
		$content     = '<hyphenated-tag attribute="value" otherattribute="value2">Alot of hyphens.</hyphenated-tag>';
		$custom_tags = array(
			'hyphenated-tag' => array(
				'attribute' => true,
			),
		);

		$expect_stripped_content = 'Alot of hyphens.';
		$expect_valid_content    = '<hyphenated-tag attribute="value">Alot of hyphens.</hyphenated-tag>';

		$this->assertEqualHTML( $expect_stripped_content, wp_kses_post( $content ) );
		$this->assertEqualHTML( $expect_valid_content, wp_kses( $content, $custom_tags ) );
	}

	/**
	 * Data provider.
	 */
	public static function data_normalize_entities(): array {
		return array(
			/**
			 * These examples are from the wp_kses_normalize_entities function description.
			 */
			'AT&T'                               => array( 'AT&T', 'AT&amp;T' ),
			'&#00058;'                           => array( '&#00058;', '&#058;' ),
			'&#XYZZY;'                           => array( '&#XYZZY;', '&amp;#XYZZY;' ),

			'Named ref &amp;'                    => array( '&spades;', '&spades;' ),
			'Named ref &AMP;'                    => array( '&spades;', '&spades;' ),
			'Named ref &spades;'                 => array( '&spades;', '&spades;' ),
			'Named ref &sup1;'                   => array( '&sup1;', '&sup1;' ),
			'Named ref &sup2;'                   => array( '&sup2;', '&sup2;' ),
			'Named ref &sup3;'                   => array( '&sup3;', '&sup3;' ),
			'Named ref &frac14;'                 => array( '&frac14;', '&frac14;' ),
			'Named ref &frac12;'                 => array( '&frac12;', '&frac12;' ),
			'Named ref &frac34;'                 => array( '&frac34;', '&frac34;' ),
			'Named ref &there4;'                 => array( '&there4;', '&there4;' ),

			'Decimal ref &#9; ( )'               => array( '&#9;', '&#009;' ),
			'Decimal ref &#34; (")'              => array( '&#34;', '&#034;' ),
			'Decimal ref &#0034; (")'            => array( '&#0034;', '&#034;' ),
			'Decimal ref &#38; (&)'              => array( '&#38;', '&#038;' ),
			"Decimal ref &#39; (')"              => array( '&#39;', '&#039;' ),
			'Decimal ref &#128525; (😍)'          => array( '&#128525;', '&#128525;' ),
			'Decimal ref &#00128525; (😍)'        => array( '&#00128525;', '&#128525;' ),

			'Hex ref &#x9; ( )'                  => array( '&#x9;', '&#x9;' ),
			'Hex ref &#x22; (")'                 => array( '&#x22;', '&#x22;' ),
			'Hex ref &#x0022; (")'               => array( '&#x0022;', '&#x22;' ),
			'Hex ref &#x26; (&)'                 => array( '&#x26;', '&#x26;' ),
			"Hex ref &#x27; (')"                 => array( '&#x27;', '&#x27;' ),
			'Hex ref &#x1f60d; (😍)'              => array( '&#x1f60d;', '&#x1f60d;' ),
			'Hex ref &#x001f60d; (😍)'            => array( '&#x001f60d;', '&#x1f60d;' ),

			'HEX REF &#X22; (")'                 => array( '&#X22;', '&#x22;' ),
			'HEX REF &#X26; (&)'                 => array( '&#X26;', '&#x26;' ),
			"HEX REF &#X27; (')"                 => array( '&#X27;', '&#x27;' ),
			'HEX REF &#X1F60D; (😍)'              => array( '&#X1F60D;', '&#x1F60D;' ),

			'Encoded named ref &amp;amp;'        => array( '&amp;amp;', '&amp;amp;' ),
			'Encoded named ref &#38;amp;'        => array( '&#38;amp;', '&#038;amp;' ),
			'Encoded named ref &#x26;amp;'       => array( '&#x26;amp;', '&#x26;amp;' ),
			'Encoded numeric ref &amp;#39;'      => array( '&amp;#39;', '&amp;#39;' ),
			'Encoded numeric ref &#38;#39;'      => array( '&#38;#39;', '&#038;#39;' ),
			'Encoded numeric ref &#x26;#39;'     => array( '&#x26;#39;', '&#x26;#39;' ),
			'Encoded hex ref &amp;#x27;'         => array( '&amp;#x27;', '&amp;#x27;' ),
			'Encoded hex ref &#38;#x27;'         => array( '&#38;#x27;', '&#038;#x27;' ),
			'Encoded hex ref &#x26;#x27;'        => array( '&#x26;#x27;', '&#x26;#x27;' ),

			/*
			 * The codepoint value here is outside of the valid unicode range whose
			 * maximum is 0x10FFFF or 1114111.
			 */
			'Invalid decimal unicode &#1114112;' => array( '&#1114112;', '&amp;#1114112;' ),
			'Invalid hex unicode &#x110000;'     => array( '&#x110000;', '&amp;#x110000;' ),
		);
	}

	/**
	 * @ticket 26290
	 * @ticket 63630
	 *
	 * @dataProvider data_normalize_entities
	 */
	public function test_wp_kses_normalize_entities( string $input, string $expected ) {
		$this->assertEqualHTML( $expected, wp_kses_normalize_entities( $input ) );
	}

	/**
	 * Test removal of invalid binary data for HTML.
	 *
	 * @ticket 28506
	 * @dataProvider data_ctrl_removal
	 */
	public function test_ctrl_removal( $content, $expected ) {
		global $allowedposttags;

		// It also must explicitly escape the C0 control characters.
		$this->assertSame( $expected, wp_kses( $content, $allowedposttags ) );
	}

	public static function data_ctrl_removal() {
		return array(
			array(
				"\x00\x01\x02\x03\x04\x05\x06\x07\x08\x0B\x0C\x0E\x0F\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\X1C\x1D\x1E\x1F",
				'',
			),
			array(
				"\x00h\x01e\x02l\x03l\x04o\x05 \x06w\x07o\x08r\x0Bl\x0Cd\x0E.\x0F \x10W\x11O\x12R\x13D\x14P\x15R\x16E\x17S\x18S\x19 \x1AK\x1BS\X1CE\x1DS\x1E.\x1F/",
				'hello world. WORDPRESS KSES./',
			),
			array(
				"\x1F\x1E\x1D\x1C\x1B\x1A\x19\x18\x17\x16\x15\x14\x13\x12\x11\x10\x0F\x0E\x0C\x0B\x08\x07\x06\x05\x04\X03\x02\x01\x00",
				'',
			),
			array(
				"\x1Fh\x1Ee\x1Dl\x1Cl\x1Bo\x1A \x19w\x18o\x17r\x16l\x15d\x14.\x13 \x12W\x11O\x10R\x0FD\x0EP\x0CR\x0BE\x08S\x07S\x06 \x05K\x04S\X03E\x02S\x01.\x00/",
				'hello world. WORDPRESS KSES./',
			),
			/*
			 * When decoding HTML, all "\r\n" grapheme clusters are converted into "\n" and
			 * then any remaining "\r" characters are also converted into "\n". This is why
			 * the two yield different outputs after normalization depending on the order in
			 * which they appear together.
			 */
			array(
				"\t\r\n word \n\r\t",
				"\t\n word \n\n\t",
			),
		);
	}

	/**
	 * Test removal of '\0' strings.
	 *
	 * @ticket 28699
	 * @dataProvider data_slash_zero_removal
	 */
	public function test_slash_zero_removal( $content, $expected ) {
		global $allowedposttags;

		$with_style = array_merge(
			$allowedposttags,
			array(
				'style' => array(
					'type' => true,
				),
			)
		);

		return $this->assertEqualHTML( $expected, wp_kses( $content, $with_style ) );
	}

	public static function data_slash_zero_removal() {
		return array(
			array(
				'This \\0 should be no big deal.',
				'This \\0 should be no big deal.',
			),
			array(
				'<div>This \\0 should be no big deal.</div>',
				'<div>This \\0 should be no big deal.</div>',
			),
			array(
				'<div align="\\0left">This should be no big deal.</div>',
				'<div align="\\0left">This should be no big deal.</div>',
			),
			array(
				'This <div style="float:\\0left"> is more of a concern.',
				'This <div style="float:left"> is more of a concern.',
			),
			array(
				'This <div style="float:\\0\\0left"> is more of a concern.',
				'This <div style="float:left"> is more of a concern.',
			),
			array(
				'This <div style="float:\\\\00left"> is more of a concern.',
				'This <div style="float:left"> is more of a concern.',
			),
			array(
				'This <div style="float:\\\\\\\\0000left"> is more of a concern.',
				'This <div style="float:left"> is more of a concern.',
			),
			array(
				'This <div style="float:\\0000left"> is more of a concern.',
				'This <div style="float:left"> is more of a concern.',
			),
			array(
				'<style type="text/css">div {background-image:\\0}</style>',
				'<style type="text/css">div {background-image:\\0}</style>',
			),
		);
	}

	/**
	 * Test new function wp_kses_hair_parse().
	 *
	 * @dataProvider data_hair_parse
	 */
	public function test_hair_parse( $input, $output ) {
		return $this->assertSame( $output, wp_kses_hair_parse( $input ) );
	}

	public static function data_hair_parse() {
		return array(
			array(
				'title="hello" href="#" id="my_id" ',
				array( 'title="hello" ', 'href="#" ', 'id="my_id" ' ),
			),
			array(
				'[shortcode attr="value"] href="http://www.google.com/"title="moo"disabled',
				array( '[shortcode attr="value"] ', 'href="http://www.google.com/"', 'title="moo"', 'disabled' ),
			),
			array(
				'',
				array(),
			),
			array(
				'a',
				array( 'a' ),
			),
			array(
				'title="hello"disabled href=# id=\'my_id\'',
				array( 'title="hello"', 'disabled ', 'href=# ', "id='my_id'" ),
			),
			array(
				'     ', // Calling function is expected to strip leading whitespace.
				false,
			),
			array(
				'abcd=abcd"abcd"',
				false,
			),
			array(
				"array[1]='z'z'z'z",
				false,
			),
			// Using a digit in attribute name should work.
			array(
				'href="https://example.com/[shortcode attr=\'value\']" data-op3-timer-seconds="0"',
				array( 'href="https://example.com/[shortcode attr=\'value\']" ', 'data-op3-timer-seconds="0"' ),
			),
			// Using an underscore in attribute name should work.
			array(
				'href="https://example.com/[shortcode attr=\'value\']" data-op_timer-seconds="0"',
				array( 'href="https://example.com/[shortcode attr=\'value\']" ', 'data-op_timer-seconds="0"' ),
			),
			// Using a period in attribute name should work.
			array(
				'href="https://example.com/[shortcode attr=\'value\']" data-op.timer-seconds="0"',
				array( 'href="https://example.com/[shortcode attr=\'value\']" ', 'data-op.timer-seconds="0"' ),
			),
			// Using a digit at the beginning of attribute name should return false.
			array(
				'href="https://example.com/[shortcode attr=\'value\']" 3data-op-timer-seconds="0"',
				false,
			),
		);
	}

	/**
	 * Test new function wp_kses_attr_parse().
	 *
	 * @dataProvider data_attr_parse
	 */
	public function test_attr_parse( $input, $output ) {
		return $this->assertSame( $output, wp_kses_attr_parse( $input ) );
	}

	public static function data_attr_parse() {
		return array(
			array(
				'<a title="hello" href="#" id="my_id" >',
				array( '<a ', 'title="hello" ', 'href="#" ', 'id="my_id" ', '>' ),
			),
			array(
				'<a [shortcode attr="value"] href="http://www.google.com/"title="moo"disabled>',
				array( '<a ', '[shortcode attr="value"] ', 'href="http://www.google.com/"', 'title="moo"', 'disabled', '>' ),
			),
			array(
				'',
				false,
			),
			array(
				'a',
				false,
			),
			array(
				'<a>',
				array( '<a', '>' ),
			),
			array(
				'<a%%&&**>',
				false,
			),
			array(
				'<a title="hello"disabled href=# id=\'my_id\'>',
				array( '<a ', 'title="hello"', 'disabled ', 'href=# ', "id='my_id'", '>' ),
			),
			array(
				'<a     >',
				array( '<a     ', '>' ),
			),
			array(
				'<a abcd=abcd"abcd">',
				false,
			),
			array(
				"<a array[1]='z'z'z'z>",
				false,
			),
			array(
				'<img title="hello" src="#" id="my_id" />',
				array( '<img ', 'title="hello" ', 'src="#" ', 'id="my_id"', ' />' ),
			),
		);
	}

	/**
	 * Test new function wp_kses_one_attr().
	 *
	 * @dataProvider data_one_attr
	 */
	public function test_one_attr( $element, $input, $output ) {
		return $this->assertSame( $output, wp_kses_one_attr( $input, $element ) );
	}

	public static function data_one_attr() {
		return array(
			array(
				'a',
				' title="hello" ',
				' title="hello" ',
			),
			array(
				'a',
				'title  =  "hello"',
				'title="hello"',
			),
			array(
				'a',
				"title='hello'",
				"title='hello'",
			),
			array(
				'a',
				'title=hello',
				'title="hello"',
			),
			array(
				'a',
				'href="javascript:alert(1)"',
				'href="alert(1)"',
			),
			array(
				'a',
				'style ="style "',
				'style="style"',
			),
			array(
				'a',
				'style="style "',
				'style="style"',
			),
			array(
				'a',
				'style ="style ="',
				'',
			),
			array(
				'img',
				'src="mypic.jpg"',
				'src="mypic.jpg"',
			),
			array(
				'img',
				'loading="lazy"',
				'loading="lazy"',
			),
			array(
				'img',
				'onerror=alert(1)',
				'',
			),
			array(
				'img',
				'title=>',
				'title="&gt;"',
			),
			array(
				'img',
				'title="&garbage";"',
				'title="&amp;garbage&quot;;"',
			),
		);
	}

	/**
	 * @ticket 34063
	 */
	public function test_bdo_tag_allowed() {
		global $allowedposttags;

		$content = '<p>This is <bdo dir="rtl">a BDO tag</bdo>. Weird, <bdo dir="ltr">right?</bdo></p>';

		$this->assertEqualHTML( $content, wp_kses( $content, $allowedposttags ) );
	}

	/**
	 * @ticket 54698
	 */
	public function test_ruby_tag_allowed() {
		global $allowedposttags;

		$content = '<ruby>✶<rp>: </rp><rt>Star</rt><rp>, </rp><rt lang="fr">Étoile</rt><rp>.</rp></ruby>';

		$this->assertEqualHTML( $content, wp_kses( $content, $allowedposttags ) );
	}

	/**
	 * @ticket 35079
	 */
	public function test_ol_reversed_attribute_allowed() {
		global $allowedposttags;

		$content = '<ol reversed="reversed"><li>Item 1</li><li>Item 2</li><li>Item 3</li></ol>';

		$this->assertEqualHTML( $content, wp_kses( $content, $allowedposttags ) );
	}

	/**
	 * @ticket 40680
	 */
	public function test_wp_kses_attr_no_attributes_allowed_with_empty_array() {
		$element   = 'foo';
		$attribute = 'title="foo" class="bar"';

		$this->assertEqualHTML( "<{$element}>", wp_kses_attr( $element, $attribute, array( 'foo' => array() ), array() ) );
	}

	/**
	 * @ticket 40680
	 */
	public function test_wp_kses_attr_no_attributes_allowed_with_true() {
		$element   = 'foo';
		$attribute = 'title="foo" class="bar"';

		$this->assertEqualHTML( "<{$element}>", wp_kses_attr( $element, $attribute, array( 'foo' => true ), array() ) );
	}

	/**
	 * @ticket 40680
	 */
	public function test_wp_kses_attr_single_attribute_is_allowed() {
		$element   = 'foo';
		$attribute = 'title="foo" class="bar"';

		$this->assertEqualHTML( "<{$element} title=\"foo\">", wp_kses_attr( $element, $attribute, array( 'foo' => array( 'title' => true ) ), array() ) );
	}

	/**
	 * @ticket 43312
	 */
	public function test_wp_kses_attr_no_attributes_allowed_with_false() {
		$element   = 'foo';
		$attribute = 'title="foo" class="bar"';

		$this->assertEqualHTML( "<{$element}>", wp_kses_attr( $element, $attribute, array( 'foo' => false ), array() ) );
	}

	/**
	 * Testing the safecss_filter_attr() function.
	 *
	 * @ticket 37248
	 * @ticket 42729
	 * @ticket 48376
	 * @ticket 55966
	 * @ticket 56122
	 * @ticket 58551
	 * @ticket 60132
	 * @ticket 64414
	 * @ticket 65457
	 * @ticket 64974
	 * @ticket 65832
	 * @ticket 64972
	 *
	 * @dataProvider data_safecss_filter_attr
	 *
	 * @param string $css      A string of CSS rules.
	 * @param string $expected Expected string of CSS rules.
	 */
	public function test_safecss_filter_attr( $css, $expected ) {
		$this->assertSame( $expected, safecss_filter_attr( $css ) );
	}

	/**
	 * Data provider for test_safecss_filter_attr().
	 *
	 * @return array {
	 *     @type array {
	 *         @type string $css      A string of CSS rules.
	 *         @type string $expected Expected string of CSS rules.
	 *     }
	 * }
	 */
	public static function data_safecss_filter_attr() {
		return array(
			// Empty input, empty output.
			array(
				'css'      => '',
				'expected' => '',
			),
			// An arbitrary attribute name isn't allowed.
			array(
				'css'      => 'foo:bar',
				'expected' => '',
			),
			// A single attribute name, with a single value.
			array(
				'css'      => 'margin-top: 2px',
				'expected' => 'margin-top: 2px',
			),
			// Backslash \ isn't supported.
			array(
				'css'      => 'margin-top: \2px',
				'expected' => '',
			),
			// Curly bracket } isn't supported.
			array(
				'css'      => 'margin-bottom: 2px}',
				'expected' => '',
			),
			// A single attribute name, with a single text value.
			array(
				'css'      => 'text-transform: uppercase',
				'expected' => 'text-transform: uppercase',
			),
			// Only lowercase attribute names are supported.
			array(
				'css'      => 'Text-transform: capitalize',
				'expected' => '',
			),
			// Uppercase attribute values goes through.
			array(
				'css'      => 'text-transform: None',
				'expected' => 'text-transform: None',
			),
			// A single attribute, with multiple values.
			array(
				'css'      => 'font: bold 15px arial, sans-serif',
				'expected' => 'font: bold 15px arial, sans-serif',
			),
			// Multiple attributes, with single values.
			array(
				'css'      => 'font-weight: bold;font-size: 15px',
				'expected' => 'font-weight: bold;font-size: 15px',
			),
			// Multiple attributes, separated by a space.
			array(
				'css'      => 'font-weight: bold; font-size: 15px',
				'expected' => 'font-weight: bold;font-size: 15px',
			),
			// Multiple attributes, with multiple values.
			array(
				'css'      => 'margin: 10px 20px;padding: 5px 10px',
				'expected' => 'margin: 10px 20px;padding: 5px 10px',
			),
			// Parenthesis ( is supported for some attributes.
			array(
				'css'      => 'background: green url("foo.jpg") no-repeat fixed center',
				'expected' => 'background: green url("foo.jpg") no-repeat fixed center',
			),
			// Additional background attributes introduced in 5.3.
			array(
				'css'      => 'background-size: cover;background-size: 200px 100px;background-attachment: local, scroll;background-blend-mode: hard-light',
				'expected' => 'background-size: cover;background-size: 200px 100px;background-attachment: local, scroll;background-blend-mode: hard-light',
			),
			// `border-radius` attribute introduced in 5.3.
			array(
				'css'      => 'border-radius: 10% 30% 50% 70%;border-radius: 30px',
				'expected' => 'border-radius: 10% 30% 50% 70%;border-radius: 30px',
			),
			// `flex` and related attributes introduced in 5.3.
			array(
				'css'      => 'flex: 0 1 auto;flex-basis: 75%;flex-direction: row-reverse;flex-flow: row-reverse nowrap;flex-grow: 2;flex-shrink: 1;flex-wrap: nowrap',
				'expected' => 'flex: 0 1 auto;flex-basis: 75%;flex-direction: row-reverse;flex-flow: row-reverse nowrap;flex-grow: 2;flex-shrink: 1;flex-wrap: nowrap',
			),
			// `grid` and related attributes introduced in 5.3.
			array(
				'css'      => 'grid-template-columns: 1fr 60px;grid-auto-columns: min-content;grid-column-start: span 2;grid-column-end: -1;grid-column-gap: 10%;grid-gap: 10px 20px',
				'expected' => 'grid-template-columns: 1fr 60px;grid-auto-columns: min-content;grid-column-start: span 2;grid-column-end: -1;grid-column-gap: 10%;grid-gap: 10px 20px',
			),
			array(
				'css'      => 'grid-template-rows: 40px 4em 40px;grid-auto-rows: min-content;grid-row-start: -1;grid-row-end: 3;grid-row-gap: 1em',
				'expected' => 'grid-template-rows: 40px 4em 40px;grid-auto-rows: min-content;grid-row-start: -1;grid-row-end: 3;grid-row-gap: 1em',
			),
			// `grid` does not yet support `\`.
			array(
				'css'      => 'grid-template: 1em / 20% 20px 1fr',
				'expected' => '',
			),
			// `flex` and `grid` alignments introduced in 5.3.
			array(
				'css'      => 'align-content: space-between;align-items: start;align-self: center;justify-items: center;justify-content: space-between;justify-self: end',
				'expected' => 'align-content: space-between;align-items: start;align-self: center;justify-items: center;justify-content: space-between;justify-self: end',
			),
			// `columns` and related attributes introduced in 5.3.
			array(
				'css'      => 'columns: 6rem auto;column-count: 4;column-fill: balance;column-gap: 9px;column-rule: thick inset blue;column-span: none;column-width: 120px',
				'expected' => 'columns: 6rem auto;column-count: 4;column-fill: balance;column-gap: 9px;column-rule: thick inset blue;column-span: none;column-width: 120px',
			),
			// Gradients introduced in 5.3.
			array(
				'css'      => 'background: linear-gradient(135deg,rgba(6,147,227,1) 0%,rgb(155,81,224) 100%)',
				'expected' => 'background: linear-gradient(135deg,rgba(6,147,227,1) 0%,rgb(155,81,224) 100%)',
			),
			array(
				'css'      => 'background: linear-gradient(135deg,rgba(6,147,227,1) ) (0%,rgb(155,81,224) 100%)',
				'expected' => '',
			),
			array(
				'css'      => 'background-image: linear-gradient(red,yellow);',
				'expected' => 'background-image: linear-gradient(red,yellow)',
			),
			array(
				'css'      => 'color: linear-gradient(red,yellow);',
				'expected' => '',
			),
			array(
				'css'      => 'background-image: linear-gradient(red,yellow); background: prop( red,yellow); width: 100px;',
				'expected' => 'background-image: linear-gradient(red,yellow);width: 100px',
			),
			array(
				'css'      => 'background: unknown-gradient(135deg,rgba(6,147,227,1) 0%,rgb(155,81,224) 100%)',
				'expected' => '',
			),
			array(
				'css'      => 'background: repeating-linear-gradient(135deg,rgba(6,147,227,1) 0%,rgb(155,81,224) 100%)',
				'expected' => 'background: repeating-linear-gradient(135deg,rgba(6,147,227,1) 0%,rgb(155,81,224) 100%)',
			),
			array(
				'css'      => 'width: 100px; height: 100px; background: linear-gradient(135deg,rgba(0,208,132,1) 0%,rgba(6,147,227,1) 100%);',
				'expected' => 'width: 100px;height: 100px;background: linear-gradient(135deg,rgba(0,208,132,1) 0%,rgba(6,147,227,1) 100%)',
			),
			array(
				'css'      => 'background: radial-gradient(#ff0, red, yellow, green, rgba(6,147,227,1), rgb(155,81,224) 90%);',
				'expected' => 'background: radial-gradient(#ff0, red, yellow, green, rgba(6,147,227,1), rgb(155,81,224) 90%)',
			),
			array(
				'css'      => 'background: radial-gradient(#ff0, red, yellow, green, rgba(6,147,227,1), rgb(155,81,224) 90%);',
				'expected' => 'background: radial-gradient(#ff0, red, yellow, green, rgba(6,147,227,1), rgb(155,81,224) 90%)',
			),
			array(
				'css'      => 'background: conic-gradient(at 0% 30%, red 10%, yellow 30%, #1e90ff 50%)',
				'expected' => 'background: conic-gradient(at 0% 30%, red 10%, yellow 30%, #1e90ff 50%)',
			),
			/*
			 * Background gradient support, introduced in 7.1 (ticket 64974).
			 * A gradient combined with a url() image is allowed, in either order.
			 */
			array(
				'css'      => "background-image: linear-gradient(135deg, rgb(255,0,0) 0%, rgb(0,0,255) 100%), url('https://example.com/image.jpg')",
				'expected' => "background-image: linear-gradient(135deg, rgb(255,0,0) 0%, rgb(0,0,255) 100%), url('https://example.com/image.jpg')",
			),
			array(
				'css'      => "background-image: url('https://example.com/image.jpg'), linear-gradient(135deg, rgb(255,0,0) 0%, rgb(0,0,255) 100%)",
				'expected' => "background-image: url('https://example.com/image.jpg'), linear-gradient(135deg, rgb(255,0,0) 0%, rgb(0,0,255) 100%)",
			),
			// A gradient using modern color functions is allowed.
			array(
				'css'      => 'background-image: linear-gradient(135deg, hsl(0,100%,50%) 0%, hsl(240,100%,50%) 100%)',
				'expected' => 'background-image: linear-gradient(135deg, hsl(0,100%,50%) 0%, hsl(240,100%,50%) 100%)',
			),
			// Nesting beyond one level inside a gradient is not supported (unchanged from before).
			array(
				'css'      => 'background-image: linear-gradient(red 0%, blue calc(50% + var(--x)))',
				'expected' => '',
			),
			/*
			 * As of 7.1 (ticket 64974) any single-level nested function is permitted inside a
			 * gradient, widening the previous rgb()/rgba()-only allowance. This includes the
			 * legacy expression() form, which is inert in all supported browsers and remains
			 * escaped when output as an attribute value.
			 */
			array(
				'css'      => 'background-image: linear-gradient(red, expression(alert))',
				'expected' => 'background-image: linear-gradient(red, expression(alert))',
			),
			// `object-position` introduced in 5.7.1.
			array(
				'css'      => 'object-position: right top',
				'expected' => 'object-position: right top',
			),
			// `object-fit` introduced in 6.1.
			array(
				'css'      => 'object-fit: cover',
				'expected' => 'object-fit: cover',
			),
			// `white-space` introduced in 6.9.0.
			array(
				'css'      => 'white-space: nowrap',
				'expected' => 'white-space: nowrap',
			),
			array(
				'css'      => 'white-space: pre',
				'expected' => 'white-space: pre',
			),
			array(
				'css'      => 'white-space: pre-wrap',
				'expected' => 'white-space: pre-wrap',
			),
			array(
				'css'      => 'white-space: pre-line',
				'expected' => 'white-space: pre-line',
			),
			// `text-shadow` introduced in 7.2.0.
			array(
				'css'      => 'text-shadow: none',
				'expected' => 'text-shadow: none',
			),
			array(
				'css'      => 'text-shadow: 1px 1px 2px #000000',
				'expected' => 'text-shadow: 1px 1px 2px #000000',
			),
			array(
				'css'      => 'text-shadow: 1px 1px 2px #000000, 0 0 1em #ff0000',
				'expected' => 'text-shadow: 1px 1px 2px #000000, 0 0 1em #ff0000',
			),
			array(
				'css'      => 'text-shadow: var(--wp--preset--text-shadow--soft)',
				'expected' => 'text-shadow: var(--wp--preset--text-shadow--soft)',
			),
			// Expressions are not allowed.
			array(
				'css'      => 'height: expression( body.scrollTop + 50 + "px" )',
				'expected' => '',
			),
			// RGB color values are not allowed.
			array(
				'css'      => 'color: rgb( 100, 100, 100 )',
				'expected' => '',
			),
			// RGBA color values are not allowed.
			array(
				'css'      => 'color: rgb( 100, 100, 100, .4 )',
				'expected' => '',
			),
			// Allow min().
			array(
				'css'      => 'width: min(50%, 400px)',
				'expected' => 'width: min(50%, 400px)',
			),
			// Allow max().
			array(
				'css'      => 'width: max(50%, 40rem)',
				'expected' => 'width: max(50%, 40rem)',
			),
			// Allow minmax().
			array(
				'css'      => 'width: minmax(100px, 50%)',
				'expected' => 'width: minmax(100px, 50%)',
			),
			// Allow clamp().
			array(
				'css'      => 'width: clamp(100px, 50%, 100vw)',
				'expected' => 'width: clamp(100px, 50%, 100vw)',
			),
			// Allow two functions in the same CSS.
			array(
				'css'      => 'width: clamp(min(100px, 350px), 50%, 500px), 600px)',
				'expected' => 'width: clamp(min(100px, 350px), 50%, 500px), 600px)',
			),
			// Allow gradient() function.
			array(
				'css'      => 'background: linear-gradient(90deg, rgba(2,0,36,1) 0%, rgba(9,9,121,1) 35%, rgba(0,212,255,1) 100%)',
				'expected' => 'background: linear-gradient(90deg, rgba(2,0,36,1) 0%, rgba(9,9,121,1) 35%, rgba(0,212,255,1) 100%)',
			),
			// Combined CSS function names.
			array(
				'css'      => 'width: calcmax(100px + 50%)',
				'expected' => '',
			),
			// Allow calc().
			array(
				'css'      => 'width: calc(2em + 3px)',
				'expected' => 'width: calc(2em + 3px)',
			),
			// Allow calc() with nested brackets.
			array(
				'css'      => 'width: calc(3em + (10px * 2))',
				'expected' => 'width: calc(3em + (10px * 2))',
			),
			// Allow var().
			array(
				'css'      => 'padding: var(--wp-var1) var(--wp-var2)',
				'expected' => 'padding: var(--wp-var1) var(--wp-var2)',
			),
			// Allow var() with fallback (commas).
			array(
				'css'      => 'padding: var(--wp-var1, 10px)',
				'expected' => 'padding: var(--wp-var1, 10px)',
			),
			// Allow var() with fallback (percentage).
			array(
				'css'      => 'padding: var(--wp-var1, 50%)',
				'expected' => 'padding: var(--wp-var1, 50%)',
			),
			// Allow var() with fallback var().
			array(
				'css'      => 'background-color: var(--wp-var, var(--wp-var-fallback, pink))',
				'expected' => 'background-color: var(--wp-var, var(--wp-var-fallback, pink))',
			),
			// Allow var() with square brackets.
			array(
				'css'      => 'background-color: var(--wp-var, [pink])',
				'expected' => 'background-color: var(--wp-var, [pink])',
			),
			// Allow calc() with var().
			array(
				'css'      => 'margin-top: calc(var(--wp-var1) * 3 + 2em)',
				'expected' => 'margin-top: calc(var(--wp-var1) * 3 + 2em)',
			),
			// Malformed min, no closing `)`.
			array(
				'css'      => 'width: min(3em + 10px',
				'expected' => '',
			),
			// Malformed max, no closing `)`.
			array(
				'css'      => 'width: max(3em + 10px',
				'expected' => '',
			),
			// Malformed minmax, no closing `)`.
			array(
				'css'      => 'width: minmax(3em + 10px',
				'expected' => '',
			),
			// Malformed calc, no closing `)`.
			array(
				'css'      => 'width: calc(3em + 10px',
				'expected' => '',
			),
			// Malformed var, no closing `)`.
			array(
				'css'      => 'width: var(--wp-var1',
				'expected' => '',
			),
			// Malformed calc, mismatching brackets.
			array(
				'css'      => 'width: calc(3em + (10px * 2)',
				'expected' => '',
			),
			// Malformed var, mismatching brackets.
			array(
				'css'      => 'background-color: var(--wp-var, var(--wp-var-fallback, pink)',
				'expected' => '',
			),
			// Don't allow expressions outside of a calc().
			array(
				'css'      => 'width: (3em + (10px * 2))',
				'expected' => '',
			),
			// Gap introduced in 6.1.
			array(
				'css'      => 'gap: 10px;column-gap: 5px;row-gap: 20px',
				'expected' => 'gap: 10px;column-gap: 5px;row-gap: 20px',
			),
			// Margin and padding logical properties introduced in 6.1.
			array(
				'css'      => 'margin-block-start: 1px;margin-block-end: 2px;margin-inline-start: 3px;margin-inline-end: 4px;',
				'expected' => 'margin-block-start: 1px;margin-block-end: 2px;margin-inline-start: 3px;margin-inline-end: 4px',
			),
			array(
				'css'      => 'padding-block-start: 1px;padding-block-end: 2px;padding-inline-start: 3px;padding-inline-end: 4px;',
				'expected' => 'padding-block-start: 1px;padding-block-end: 2px;padding-inline-start: 3px;padding-inline-end: 4px',
			),
			// Assigning values to CSS variables introduced in 6.1.
			array(
				'css'      => '--wp--medium-width: 100px; --var_with_underscores: #cccccc;',
				'expected' => '--wp--medium-width: 100px;--var_with_underscores: #cccccc',
			),
			array(
				'css'      => '--miXeD-CAse: red; --with-numbers-3_56: red; --with-url-value: url("foo.jpg");',
				'expected' => '--miXeD-CAse: red;--with-numbers-3_56: red;--with-url-value: url("foo.jpg")',
			),
			array(
				'css'      => '--with-gradient: repeating-linear-gradient(135deg,rgba(6,147,227,1) 0%,rgb(155,81,224) 100%);',
				'expected' => '--with-gradient: repeating-linear-gradient(135deg,rgba(6,147,227,1) 0%,rgb(155,81,224) 100%)',
			),
			array(
				'css'      => '--?><.%-not-allowed: red;',
				'expected' => '',
			),
			// Position properties introduced in 6.2.
			array(
				'css'      => 'position: sticky;top: 0;left: 0;right: 0;bottom: 0;z-index: 10;',
				'expected' => 'position: sticky;top: 0;left: 0;right: 0;bottom: 0;z-index: 10',
			),
			// `aspect-ratio` introduced in 6.2.
			array(
				'css'      => 'aspect-ratio: auto;',
				'expected' => 'aspect-ratio: auto',
			),
			array(
				'css'      => 'aspect-ratio: 0.5;',
				'expected' => 'aspect-ratio: 0.5',
			),
			array(
				'css'      => 'aspect-ratio: 1;',
				'expected' => 'aspect-ratio: 1',
			),
			array(
				'css'      => 'aspect-ratio: 16 / 9;',
				'expected' => 'aspect-ratio: 16 / 9',
			),
			array(
				'css'      => 'aspect-ratio: expression( 16 / 9 );',
				'expected' => '',
			),
			array(
				'css'      => 'aspect-ratio: calc( 16 / 9;',
				'expected' => '',
			),
			array(
				'css'      => 'aspect-ratio: calc( 16 / 9 );',
				'expected' => 'aspect-ratio: calc( 16 / 9 )',
			),
			array(
				'css'      => 'aspect-ratio: url( https://wordpress.org/wp-content/uploads/aspect-ratio.jpg );',
				'expected' => '',
			),
			// URL support for `filter` introduced in 6.3.
			array(
				'css'      => 'filter: url( my-file.svg#svg-blur );',
				'expected' => 'filter: url( my-file.svg#svg-blur )',
			),
			// Support for `repeat` function.
			array(
				'css'      => 'grid-template-columns: repeat(4, minmax(0, 1fr))',
				'expected' => 'grid-template-columns: repeat(4, minmax(0, 1fr))',
			),
			array(
				'css'      => 'grid-template-columns: repeat(auto-fill, minmax(min(12rem, 100%), 1fr))',
				'expected' => 'grid-template-columns: repeat(auto-fill, minmax(min(12rem, 100%), 1fr))',
			),
			// Malformed repeat, no closing `)`.
			array(
				'css'      => 'grid-template-columns: repeat(4, minmax(0, 1fr)',
				'expected' => '',
			),
			// Malformed repeat, contains unsupported function.
			array(
				'css'      => 'grid-template-columns: repeat(4, unsupported(0, 1fr)',
				'expected' => '',
			),
			// `writing-mode` introduced in 6.4.
			array(
				'css'      => 'writing-mode: vertical-rl',
				'expected' => 'writing-mode: vertical-rl',
			),
			// `background-repeat` introduced in 6.5.
			array(
				'css'      => 'background-repeat: no-repeat',
				'expected' => 'background-repeat: no-repeat',
			),
			// `opacity` introduced in 6.7.
			array(
				'css'      => 'opacity: 10',
				'expected' => 'opacity: 10',
			),
			// `display` introduced in 7.0.0.
			array(
				'css'      => 'display: none',
				'expected' => 'display: none',
			),
			array(
				'css'      => 'display: block',
				'expected' => 'display: block',
			),
			array(
				'css'      => 'display: inline',
				'expected' => 'display: inline',
			),
			array(
				'css'      => 'display: inline-block',
				'expected' => 'display: inline-block',
			),
			array(
				'css'      => 'display: inline-flex',
				'expected' => 'display: inline-flex',
			),
			array(
				'css'      => 'display: inline-grid',
				'expected' => 'display: inline-grid',
			),
			array(
				'css'      => 'display: table',
				'expected' => 'display: table',
			),
			array(
				'css'      => 'display: flex',
				'expected' => 'display: flex',
			),
			array(
				'css'      => 'display: grid',
				'expected' => 'display: grid',
			),
			// SVG presentation attributes introduced in 7.1.0.
			array(
				'css'      => 'fill: none',
				'expected' => 'fill: none',
			),
			array(
				'css'      => 'fill-rule: evenodd',
				'expected' => 'fill-rule: evenodd',
			),
			array(
				'css'      => 'stroke: red',
				'expected' => 'stroke: red',
			),
			array(
				'css'      => 'stroke-width: 2',
				'expected' => 'stroke-width: 2',
			),
			array(
				'css'      => 'stroke-linecap: round',
				'expected' => 'stroke-linecap: round',
			),
			array(
				'css'      => 'paint-order: stroke',
				'expected' => 'paint-order: stroke',
			),
			array(
				'css'      => 'vector-effect: non-scaling-stroke',
				'expected' => 'vector-effect: non-scaling-stroke',
			),
			array(
				'css'      => 'clip-rule: evenodd',
				'expected' => 'clip-rule: evenodd',
			),
			array(
				'css'      => 'text-anchor: middle',
				'expected' => 'text-anchor: middle',
			),
			// SVG transform functions (ticket #65832).
			array(
				'css'      => 'transform: rotate(45deg)',
				'expected' => 'transform: rotate(45deg)',
			),
			array(
				'css'      => 'transform: translate(10px, 20px)',
				'expected' => 'transform: translate(10px, 20px)',
			),
			array(
				'css'      => 'transform: scale(1.5)',
				'expected' => 'transform: scale(1.5)',
			),
			array(
				'css'      => 'transform: matrix(1, 0, 0, 1, 10, 20)',
				'expected' => 'transform: matrix(1, 0, 0, 1, 10, 20)',
			),
			array(
				'css'      => 'transform: skewX(30deg)',
				'expected' => 'transform: skewX(30deg)',
			),
			array(
				'css'      => 'transform: skewY(30deg)',
				'expected' => 'transform: skewY(30deg)',
			),
			// Multiple transform functions chained.
			array(
				'css'      => 'transform: rotate(45deg) scale(1.5)',
				'expected' => 'transform: rotate(45deg) scale(1.5)',
			),
			// transform: none is unchanged (regression control).
			array(
				'css'      => 'transform: none',
				'expected' => 'transform: none',
			),
			// SVG clip-path shape functions (ticket #65832).
			array(
				'css'      => 'clip-path: inset(10px)',
				'expected' => 'clip-path: inset(10px)',
			),
			array(
				'css'      => 'clip-path: circle(50%)',
				'expected' => 'clip-path: circle(50%)',
			),
			array(
				'css'      => 'clip-path: ellipse(25% 40% at 50% 50%)',
				'expected' => 'clip-path: ellipse(25% 40% at 50% 50%)',
			),
			array(
				'css'      => 'clip-path: polygon(50% 0%, 100% 100%, 0% 100%)',
				'expected' => 'clip-path: polygon(50% 0%, 100% 100%, 0% 100%)',
			),
			array(
				'css'      => "clip-path: path('M 0 0 L 100 0 L 50 100 Z')",
				'expected' => "clip-path: path('M 0 0 L 100 0 L 50 100 Z')",
			),
			array(
				'css'      => 'clip-path: rect(0 100% 100% 0)',
				'expected' => 'clip-path: rect(0 100% 100% 0)',
			),
			array(
				'css'      => 'clip-path: xywh(0 0 100% 100% round 10px)',
				'expected' => 'clip-path: xywh(0 0 100% 100% round 10px)',
			),
			array(
				'css'      => 'clip-path: shape(from 0 0, line to 100% 0, line to 50% 100%, close)',
				'expected' => 'clip-path: shape(from 0 0, line to 100% 0, line to 50% 100%, close)',
			),
			// Nested functions within a basic shape are allowed.
			array(
				'css'      => 'clip-path: inset(calc(10px + 1em) round var(--radius))',
				'expected' => 'clip-path: inset(calc(10px + 1em) round var(--radius))',
			),
			// SVG url() references for allowlisted properties (ticket #65832).
			array(
				'css'      => 'clip-path: url(#myClipper)',
				'expected' => 'clip-path: url(#myClipper)',
			),
			array(
				'css'      => 'fill: url(#gradient1)',
				'expected' => 'fill: url(#gradient1)',
			),
			array(
				'css'      => 'mask: url(#myMask)',
				'expected' => 'mask: url(#myMask)',
			),
			array(
				'css'      => 'marker-start: url(#arrowStart)',
				'expected' => 'marker-start: url(#arrowStart)',
			),
			array(
				'css'      => 'marker-end: url(#arrowEnd)',
				'expected' => 'marker-end: url(#arrowEnd)',
			),
			array(
				'css'      => 'marker-mid: url(#arrowMid)',
				'expected' => 'marker-mid: url(#arrowMid)',
			),
			array(
				'css'      => 'marker: url(#marker1)',
				'expected' => 'marker: url(#marker1)',
			),
			array(
				'css'      => 'stroke: url(#strokeGradient)',
				'expected' => 'stroke: url(#strokeGradient)',
			),
			// Disallow javascript: URLs in SVG url() references (security regression).
			array(
				'css'      => 'fill: url(javascript:alert(1))',
				'expected' => '',
			),
			array(
				'css'      => 'clip-path: url(javascript:alert(1))',
				'expected' => '',
			),
			// CSS anchor positioning properties introduced in 7.2.
			array(
				'css'      => 'anchor-name: --tooltip;anchor-scope: all;position-anchor: --tooltip;position-area: top;position-try: flip-block;position-try-fallbacks: --fallback;position-try-order: most-height;position-visibility: anchors-visible',
				'expected' => 'anchor-name: --tooltip;anchor-scope: all;position-anchor: --tooltip;position-area: top;position-try: flip-block;position-try-fallbacks: --fallback;position-try-order: most-height;position-visibility: anchors-visible',
			),
		);
	}

	/**
	 * Data attributes are globally accepted.
	 *
	 * @ticket 33121
	 */
	public function test_wp_kses_attr_data_attribute_is_allowed() {
		$test     = '<div data-foo="foo" data-bar="bar" datainvalid="gone" data-two-hyphens="remains">Pens and pencils</div>';
		$expected = '<div data-foo="foo" data-bar="bar" data-two-hyphens="remains">Pens and pencils</div>';

		$this->assertEqualHTML( $expected, wp_kses_post( $test ) );
	}

	/**
	 * Data attributes with leading, trailing, and double "-" are globally accepted.
	 *
	 * @ticket 61052
	 */
	public function test_wp_kses_attr_data_attribute_hypens_allowed() {
		$test     = '<div data--leading="remains" data-trailing-="remains" data-middle--double="remains">Pens and pencils</div>';
		$expected = '<div data--leading="remains" data-trailing-="remains" data-middle--double="remains">Pens and pencils</div>';

		$this->assertEqualHTML( $expected, wp_kses_post( $test ) );
	}

	/**
	 * Ensure wildcard attributes block unprefixed wildcard uses.
	 *
	 * @ticket 33121
	 */
	public function test_wildcard_requires_hyphen_after_prefix() {
		$allowed_html = array(
			'div' => array(
				'data-*' => true,
				'on-*'   => true,
			),
		);

		$content  = '<div datamelformed-prefix="gone" data="gone" data-="gone" onclick="alert(1)">Malformed attributes</div>';
		$expected = '<div>Malformed attributes</div>';

		$actual = wp_kses( $content, $allowed_html );

		$this->assertEqualHTML( $expected, $actual );
	}

	/**
	 * Ensure wildcard allows two hyphen.
	 *
	 * @ticket 33121
	 */
	public function test_wildcard_allows_two_hyphens() {
		$allowed_html = array(
			'div' => array(
				'data-*' => true,
			),
		);

		$content  = '<div data-foo-id="pens-and-pencils">Well formed attribute</div>';
		$expected = '<div data-foo-id="pens-and-pencils">Well formed attribute</div>';

		$actual = wp_kses( $content, $allowed_html );

		$this->assertEqualHTML( $expected, $actual );
	}

	/**
	 * Ensure wildcard attributes only support valid prefixes.
	 *
	 * @dataProvider data_wildcard_attribute_prefixes
	 *
	 * @ticket 33121
	 */
	public function test_wildcard_attribute_prefixes( $wildcard_attribute, $expected ) {
		$allowed_html = array(
			'div' => array(
				$wildcard_attribute => true,
			),
		);

		$name  = str_replace( '*', strtolower( __FUNCTION__ ), $wildcard_attribute );
		$value = __FUNCTION__;
		$whole = "{$name}=\"{$value}\"";

		$actual = wp_kses_attr_check( $name, $value, $whole, 'n', 'div', $allowed_html );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * @return array Array of arguments for wildcard testing
	 *               [0] The prefix being tested.
	 *               [1] The outcome of `wp_kses_attr_check` for the prefix.
	 */
	public static function data_wildcard_attribute_prefixes() {
		return array(
			// Ends correctly.
			array( 'data-*', true ),

			// Does not end with trialing `-`.
			array( 'data*', false ),

			// Multiple wildcards.
			array( 'd*ta-*', false ),
			array( 'data**', false ),
		);
	}

	/**
	 * Tests that style attribute values are decoded before CSS filtering.
	 *
	 * @ticket 65270
	 *
	 * @dataProvider data_wp_kses_style_attr_decodes_entities_before_css_filtering
	 *
	 * @param string $content  A string of HTML to test.
	 * @param string $expected Expected result after passing through KSES.
	 */
	public function test_wp_kses_style_attr_decodes_entities_before_css_filtering( $content, $expected ) {
		$allowed_html = array(
			'div' => array(
				'style' => true,
			),
		);

		$this->assertEqualHTML( $expected, wp_kses( $content, $allowed_html ) );
	}

	/**
	 * Data provider for test_wp_kses_style_attr_decodes_entities_before_css_filtering().
	 *
	 * @return array[]
	 */
	public static function data_wp_kses_style_attr_decodes_entities_before_css_filtering() {
		return array(
			'background image URL with single quotes' => array(
				'<div style="background-image: url(\'https://localhost/image.jpg\');"></div>',
				'<div style="background-image: url(&#039;https://localhost/image.jpg&#039;)"></div>',
			),
			'background image URL with entity-encoded double quotes' => array(
				'<div style="background-image: url(&quot;https://localhost/image.jpg&quot;);"></div>',
				'<div style="background-image: url(&quot;https://localhost/image.jpg&quot;)"></div>',
			),
			'background image URL with query string ampersand' => array(
				'<div style="background-image: url(https://localhost/image.jpg?a=1&b=2);"></div>',
				'<div style="background-image: url(https://localhost/image.jpg?a=1&amp;b=2)"></div>',
			),
			'background image URL followed by another declaration' => array(
				'<div style="background-image:url(\'https://localhost/image.jpg\');background-size:cover;"></div>',
				'<div style="background-image:url(&#039;https://localhost/image.jpg&#039;);background-size:cover"></div>',
			),
		);
	}

	/**
	 * Test URL sanitization in the style tag.
	 *
	 * @dataProvider data_kses_style_attr_with_url
	 *
	 * @ticket 45067
	 * @ticket 46197
	 * @ticket 46498
	 *
	 * @param string $input    The style attribute saved in the editor.
	 * @param string $expected The sanitized style attribute.
	 */
	public function test_kses_style_attr_with_url( $input, $expected ) {
		$actual = safecss_filter_attr( $input );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Data provider testing style attribute sanitization.
	 *
	 * @return array Nested array of input, expected pairs.
	 */
	public static function data_kses_style_attr_with_url() {
		return array(
			/*
			 * Valid use cases.
			 */

			// Double quotes.
			array(
				'background-image: url( "http://example.com/valid.gif" );',
				'background-image: url( "http://example.com/valid.gif" )',
			),

			// Single quotes.
			array(
				"background-image: url( 'http://example.com/valid.gif' );",
				"background-image: url( 'http://example.com/valid.gif' )",
			),

			// No quotes.
			array(
				'background-image: url( http://example.com/valid.gif );',
				'background-image: url( http://example.com/valid.gif )',
			),

			// Single quotes, extra spaces.
			array(
				"background-image: url( '  http://example.com/valid.gif ' );",
				"background-image: url( '  http://example.com/valid.gif ' )",
			),

			// Line breaks, single quotes.
			array(
				"background-image: url(\n'http://example.com/valid.gif' );",
				"background-image: url('http://example.com/valid.gif' )",
			),

			// Tabs not spaces, single quotes.
			array(
				"background-image: url(\t'http://example.com/valid.gif'\t\t);",
				"background-image: url('http://example.com/valid.gif')",
			),

			// Single quotes, absolute path.
			array(
				"background: url('/valid.gif');",
				"background: url('/valid.gif')",
			),

			// Single quotes, relative path.
			array(
				"background: url('../wp-content/uploads/2018/10/valid.gif');",
				"background: url('../wp-content/uploads/2018/10/valid.gif')",
			),

			// Error check: valid property not containing a URL.
			array(
				'background: red',
				'background: red',
			),

			/*
			 * Invalid use cases.
			 */

			// Attribute doesn't support URL properties.
			array(
				'color: url( "http://example.com/invalid.gif" );',
				'',
			),

			// Mismatched quotes.
			array(
				'background-image: url( "http://example.com/valid.gif\' );',
				'',
			),

			// Bad protocol, double quotes.
			array(
				'background-image: url( "bad://example.com/invalid.gif" );',
				'',
			),

			// Bad protocol, single quotes.
			array(
				"background-image: url( 'bad://example.com/invalid.gif' );",
				'',
			),

			// Bad protocol, single quotes.
			array(
				"background-image: url( 'bad://example.com/invalid.gif' );",
				'',
			),

			// Bad protocol, single quotes, strange spacing.
			array(
				"background-image: url( '  \tbad://example.com/invalid.gif ' );",
				'',
			),

			// Bad protocol, no quotes.
			array(
				'background-image: url( bad://example.com/invalid.gif );',
				'',
			),

			// No URL inside url().
			array(
				'background-image: url();',
				'',
			),

			// Malformed, no closing `)`.
			array(
				'background-image: url( "http://example.com" ;',
				'',
			),

			// Malformed, no closing `"`.
			array(
				'background-image: url( "http://example.com );',
				'',
			),
		);
	}

	/**
	 * Testing the safecss_filter_attr() function with the safecss_filter_attr_allow_css filter.
	 *
	 * @ticket 37134
	 *
	 * @dataProvider data_safecss_filter_attr_filtered
	 *
	 * @param string $css      A string of CSS rules.
	 * @param string $expected Expected string of CSS rules.
	 */
	public function test_safecss_filter_attr_filtered( $css, $expected ) {
		add_filter( 'safecss_filter_attr_allow_css', '__return_true' );
		$this->assertSame( $expected, safecss_filter_attr( $css ) );
		remove_filter( 'safecss_filter_attr_allow_css', '__return_true' );
	}

	/**
	 * Data provider for test_safecss_filter_attr_filtered().
	 *
	 * @return array {
	 *     @type array {
	 *         @type string $css      A string of CSS rules.
	 *         @type string $expected Expected string of CSS rules.
	 *     }
	 * }
	 */
	public static function data_safecss_filter_attr_filtered() {
		return array(

			// A single attribute name, with a single value.
			array(
				'css'      => 'margin-top: 2px',
				'expected' => 'margin-top: 2px',
			),
			// Backslash \ can be allowed with the 'safecss_filter_attr_allow_css' filter.
			array(
				'css'      => 'margin-top: \2px',
				'expected' => 'margin-top: \2px',
			),
			// Curly bracket } can be allowed with the 'safecss_filter_attr_allow_css' filter.
			array(
				'css'      => 'margin-bottom: 2px}',
				'expected' => 'margin-bottom: 2px}',
			),
			// Parenthesis ) can be allowed with the 'safecss_filter_attr_allow_css' filter.
			array(
				'css'      => 'margin-bottom: 2px)',
				'expected' => 'margin-bottom: 2px)',
			),
			// Ampersand & can be allowed with the 'safecss_filter_attr_allow_css' filter.
			array(
				'css'      => 'margin-bottom: 2px&',
				'expected' => 'margin-bottom: 2px&',
			),
			// Expressions can be allowed with the 'safecss_filter_attr_allow_css' filter.
			array(
				'css'      => 'height: expression( body.scrollTop + 50 + "px" )',
				'expected' => 'height: expression( body.scrollTop + 50 + "px" )',
			),
			// RGB color values can be allowed with the 'safecss_filter_attr_allow_css' filter.
			array(
				'css'      => 'color: rgb( 100, 100, 100 )',
				'expected' => 'color: rgb( 100, 100, 100 )',
			),
			// RGBA color values can be allowed with the 'safecss_filter_attr_allow_css' filter.
			array(
				'css'      => 'color: rgb( 100, 100, 100, .4 )',
				'expected' => 'color: rgb( 100, 100, 100, .4 )',
			),
		);
	}

	/**
	 * Test filtering a standard img tag.
	 *
	 * @ticket 50731
	 */
	public function test_wp_kses_img_tag_standard_attributes() {
		$html = array(
			'<img',
			'loading="lazy"',
			'src="https://example.com/img.jpg"',
			'width="1000"',
			'height="1000"',
			'alt=""',
			'class="wp-image-1000"',
			'/>',
		);

		$html = implode( ' ', $html );

		$this->assertEqualHTML( $html, wp_kses_post( $html ) );
	}

	/**
	 * Test filtering a standard main tag.
	 *
	 * @ticket 53156
	 */
	public function test_wp_kses_main_tag_standard_attributes() {
		$test = array(
			'<main',
			'class="wp-group-block"',
			'style="padding:10px"',
			'/>',
		);

		$html = implode( ' ', $test );

		$this->assertEqualHTML( $html, wp_kses_post( $html ) );
	}

	/**
	 * Tests that the autofocus attribute is allowed on dialog elements and removed from other focusable elements.
	 *
	 * @ticket 65491
	 */
	public function test_wp_kses_dialog_autofocus_attribute() {
		$html     = '<dialog open autofocus>Content</dialog><button type="button" autofocus>Button</button><textarea autofocus>Some content</textarea><div tabindex="0" autofocus>Some content</div>';
		$expected = '<dialog open autofocus>Content</dialog><button type="button">Button</button><textarea>Some content</textarea><div tabindex="0">Some content</div>';

		$this->assertEqualHTML( $expected, wp_kses_post( $html ) );
	}

	/**
	 * Test that Invoker Commands API attributes are preserved on buttons in post content.
	 *
	 * @ticket 64576
	 */
	public function test_wp_kses_button_invoker_command_attributes() {
		$html = '<button type="button" commandfor="my-popover" command="toggle-popover">Toggle</button><div id="my-popover" popover>Content</div>';

		$this->assertEqualHTML( $html, wp_kses_post( $html ) );
	}

	/**
	 * Test that object tags are allowed under limited circumstances.
	 *
	 * @ticket 54261
	 *
	 * @dataProvider data_wp_kses_object_tag_allowed
	 *
	 * @param string $html     A string of HTML to test.
	 * @param string $expected The expected result from KSES.
	 */
	public function test_wp_kses_object_tag_allowed( $html, $expected ) {
		$this->assertEqualHTML( $expected, wp_kses_post( $html ) );
	}

	/**
	 * Data provider for test_wp_kses_object_tag_allowed().
	 */
	public static function data_wp_kses_object_tag_allowed() {
		return array(
			'valid value for type'                    => array(
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
			),
			'invalid value for type'                  => array(
				'<object type="application/exe" data="https://' . WP_TESTS_DOMAIN . '/foo.exe" />',
				'<object>',
			),
			'multiple type attributes, last invalid'  => array(
				'<object type="application/pdf" type="application/exe" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
			),
			'multiple type attributes, first uppercase, last invalid' => array(
				'<object TYPE="application/pdf" type="application/exe" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object TYPE="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
			),
			'multiple type attributes, last upper case and invalid' => array(
				'<object type="application/pdf" TYPE="application/exe" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
			),
			'multiple type attributes, first invalid' => array(
				'<object type="application/exe" type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'multiple type attributes, first upper case and invalid' => array(
				'<object TYPE="application/exe" type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'multiple type attributes, first invalid, last uppercase' => array(
				'<object type="application/exe" TYPE="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'multiple object tags, last invalid'      => array(
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" /><object type="application/exe" data="https://' . WP_TESTS_DOMAIN . '/foo.exe" />',
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" /><object>',
			),
			'multiple object tags, first invalid'     => array(
				'<object type="application/exe" data="https://' . WP_TESTS_DOMAIN . '/foo.exe" /><object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object><object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
			),
			'type attribute with partially incorrect value' => array(
				'<object type="application/pdfa" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'type attribute with empty value'         => array(
				'<object type="" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'type attribute with no value'            => array(
				'<object type data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'no type attribute'                       => array(
				'<object data="https://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'different protocol in url'               => array(
				'<object type="application/pdf" data="http://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object type="application/pdf" data="http://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
			),
			'query string on url'                     => array(
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf?lol=.pdf" />',
				'<object>',
			),
			'fragment on url'                         => array(
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.pdf#lol.pdf" />',
				'<object>',
			),
			'wrong extension'                         => array(
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/foo.php" />',
				'<object>',
			),
			'protocol-relative url'                   => array(
				'<object type="application/pdf" data="//' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'unsupported protocol'                    => array(
				'<object type="application/pdf" data="ftp://' . WP_TESTS_DOMAIN . '/foo.pdf" />',
				'<object>',
			),
			'relative url'                            => array(
				'<object type="application/pdf" data="/cat/foo.pdf" />',
				'<object>',
			),
			'url with port number-like path'          => array(
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/cat:8888/foo.pdf" />',
				'<object type="application/pdf" data="https://' . WP_TESTS_DOMAIN . '/cat:8888/foo.pdf" />',
			),
		);
	}

	/**
	 * Test that object tags are allowed when there is a port number in the URL.
	 *
	 * @ticket 54261
	 *
	 * @dataProvider data_wp_kses_object_data_url_with_port_number_allowed
	 *
	 * @param string $html     A string of HTML to test.
	 * @param string $expected The expected result from KSES.
	 */
	public function test_wp_kses_object_data_url_with_port_number_allowed( $html, $expected ) {
		add_filter( 'upload_dir', array( $this, 'wp_kses_upload_dir_filter' ), 10, 2 );
		$this->assertEqualHTML( $expected, wp_kses_post( $html ) );
	}

	/**
	 * Data provider for test_wp_kses_object_data_url_with_port_number_allowed().
	 */
	public static function data_wp_kses_object_data_url_with_port_number_allowed() {
		return array(
			'url with port number'                   => array(
				'<object type="application/pdf" data="https://example.org:8888/cat/foo.pdf" />',
				'<object type="application/pdf" data="https://example.org:8888/cat/foo.pdf" />',
			),
			'url with port number and http protocol' => array(
				'<object type="application/pdf" data="http://example.org:8888/cat/foo.pdf" />',
				'<object type="application/pdf" data="http://example.org:8888/cat/foo.pdf" />',
			),
			'url with wrong port number'             => array(
				'<object type="application/pdf" data="http://example.org:3333/cat/foo.pdf" />',
				'<object>',
			),
			'url without port number'                => array(
				'<object type="application/pdf" data="http://example.org/cat/foo.pdf" />',
				'<object>',
			),
		);
	}

	/**
	 * Filter upload directory for tests using port number.
	 *
	 * @param  array $param See wp_upload_dir()
	 * @return array Upload directory data with a modified `url`.
	 */
	public function wp_kses_upload_dir_filter( $param ) {
		// Take care to replace the entire domain, including cases where it already has a port number.
		$parsed         = parse_url( $param['url'] );
		$replace_domain = $parsed['host'];
		if ( isset( $parsed['port'] ) ) {
			$replace_domain .= ':' . $parsed['port'];
		}

		$url_with_port_number = is_string( $param['url'] ) ? str_replace( $replace_domain, 'example.org:8888', $param['url'] ) : $param['url'];
		$param['url']         = $url_with_port_number;
		return $param;
	}

	/**
	 * Test that object tags will continue to function if they've been added using the
	 * 'wp_kses_allowed_html' filter.
	 *
	 * @ticket 54261
	 */
	public function test_wp_kses_object_added_in_html_filter() {
		$html = <<<HTML
<object type="application/pdf" data="https://wordpress.org/foo.pdf" />
<object type="application/x-shockwave-flash" data="https://wordpress.org/foo.swf">
	<param name="foo" value="bar" />
</object>
HTML;

		add_filter( 'wp_kses_allowed_html', array( $this, 'filter_wp_kses_object_added_in_html_filter' ), 10, 2 );

		$filtered_html = wp_kses_post( $html );

		remove_filter( 'wp_kses_allowed_html', array( $this, 'filter_wp_kses_object_added_in_html_filter' ) );

		$this->assertEqualHTML( $html, $filtered_html );
	}

	public function filter_wp_kses_object_added_in_html_filter( $tags, $context ) {
		if ( 'post' === $context ) {
			$tags['object'] = array(
				'type' => true,
				'data' => true,
			);

			$tags['param'] = array(
				'name'  => true,
				'value' => true,
			);
		}

		return $tags;
	}

	/**
	 * Ensures that `wp_kses()` preserves various kinds of HTML comments;
	 * specifically well-formed comments and “funky comments.”
	 *
	 * @ticket 61009
	 *
	 * @dataProvider data_html_containing_various_kinds_of_html_comments
	 *
	 * @param string $html_comment    HTML containing a comment; must not be a valid comment
	 *                                but must be syntax which a browser interprets as a comment.
	 * @param string $expected_output How `wp_kses()` ought to transform the comment.
	 */
	public function test_wp_kses_preserves_html_comments( $html_comment, $expected_output ) {
		$this->assertEqualHTML(
			$expected_output,
			wp_kses( $html_comment, array() ),
			'<body>',
			'Failed to properly preserve HTML comment.'
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[].
	 */
	public static function data_html_containing_various_kinds_of_html_comments() {
		return array(
			'Normative HTML comment'            => array( 'before<!-- this is a comment -->after', 'before<!-- this is a comment -->after' ),
			'Closing tag with invalid tag name' => array( 'before<//not a tag>after', 'before<//not a tag>after' ),
			'Incorrectly opened comment (Markup declaration)' => array( 'before<!also not a tag>after', 'beforeafter' ),
		);
	}

	/**
	 * Test that attributes with a list of allowed values are filtered correctly.
	 *
	 * @ticket 54261
	 *
	 * @dataProvider data_wp_kses_allowed_values_list
	 *
	 * @param string $content      A string of HTML to test.
	 * @param string $expected     The expected result from KSES.
	 * @param array  $allowed_html The allowed HTML to pass to KSES.
	 */
	public function test_wp_kses_allowed_values_list( $content, $expected, $allowed_html ) {
		$this->assertEqualHTML( $expected, wp_kses( $content, $allowed_html ) );
	}

	/**
	 * Data provider for test_wp_kses_allowed_values_list().
	 */
	public static function data_wp_kses_allowed_values_list() {
		$data = array(
			'valid dir attribute value'             => array(
				'<p dir="ltr">foo</p>',
				'<p dir="ltr">foo</p>',
			),
			'valid dir attribute value, upper case' => array(
				'<p DIR="RTL">foo</p>',
				'<p DIR="RTL">foo</p>',
			),
			'invalid dir attribute value'           => array(
				'<p dir="up">foo</p>',
				'<p>foo</p>',
			),
			'dir attribute with empty value'        => array(
				'<p dir="">foo</p>',
				'<p>foo</p>',
			),
			'dir attribute with no value'           => array(
				'<p dir>foo</p>',
				'<p>foo</p>',
			),
		);

		return array_map(
			static function ( $datum ) {
				$datum[] = array(
					'p' => array(
						'dir' => array(
							'values' => array( 'ltr', 'rtl' ),
						),
					),
				);

				return $datum;
			},
			$data
		);
	}

	/**
	 * Test that attributes with the required flag are handled correctly.
	 *
	 * @ticket 54261
	 *
	 * @dataProvider data_wp_kses_required_attribute
	 *
	 * @param string $content      A string of HTML to test.
	 * @param string $expected     The expected result from KSES.
	 * @param array  $allowed_html The allowed HTML to pass to KSES.
	 */
	public function test_wp_kses_required_attribute( $content, $expected, $allowed_html ) {
		$this->assertEqualHTML( $expected, wp_kses( $content, $allowed_html ) );
	}

	/**
	 * Data provider for test_wp_kses_required_attribute().
	 */
	public static function data_wp_kses_required_attribute() {
		$data = array(
			'valid dir attribute value'             => array(
				'<p dir="ltr">foo</p>', // Test HTML.
				'<p dir="ltr">foo</p>', // Expected result when dir is not required.
				'<p dir="ltr">foo</p>', // Expected result when dir is required.
				'<p dir="ltr">foo</p>', // Expected result when dir is required, but has no value filter.
			),
			'valid dir attribute value, upper case' => array(
				'<p DIR="RTL">foo</p>',
				'<p DIR="RTL">foo</p>',
				'<p DIR="RTL">foo</p>',
				'<p DIR="RTL">foo</p>',
			),
			'invalid dir attribute value'           => array(
				'<p dir="up">foo</p>',
				'<p>foo</p>',
				'<p>foo</p>',
				'<p dir="up">foo</p>',
			),
			'dir attribute with empty value'        => array(
				'<p dir="">foo</p>',
				'<p>foo</p>',
				'<p>foo</p>',
				'<p dir="">foo</p>',
			),
			'dir attribute with no value'           => array(
				'<p dir>foo</p>',
				'<p>foo</p>',
				'<p>foo</p>',
				'<p dir>foo</p>',
			),
			'dir attribute not set'                 => array(
				'<p>foo</p>',
				'<p>foo</p>',
				'<p>foo</p>',
				'<p>foo</p>',
			),
		);

		$return_data = array();

		foreach ( $data as $description => $datum ) {
			// Test that the required flag defaults to false.
			$return_data[ "$description - required flag not set" ] = array(
				$datum[0],
				$datum[1],
				array(
					'p' => array(
						'dir' => array(
							'values' => array( 'ltr', 'rtl' ),
						),
					),
				),
			);

			// Test when the attribute is not required, but has allowed values.
			$return_data[ "$description - required flag set to false" ] = array(
				$datum[0],
				$datum[1],
				array(
					'p' => array(
						'dir' => array(
							'required' => false,
							'values'   => array( 'ltr', 'rtl' ),
						),
					),
				),
			);

			// Test when the attribute is required, but has allowed values.
			$return_data[ "$description - required flag set to true" ] = array(
				$datum[0],
				$datum[2],
				array(
					'p' => array(
						'dir' => array(
							'required' => true,
							'values'   => array( 'ltr', 'rtl' ),
						),
					),
				),
			);

			// Test when the attribute is required, but has no allowed values.
			$return_data[ "$description - required flag set to true, no allowed values specified" ] = array(
				$datum[0],
				$datum[3],
				array(
					'p' => array(
						'dir' => array(
							'required' => true,
						),
					),
				),
			);
		}

		return $return_data;
	}

	/**
	 * Test that XML named entities are encoded correctly.
	 *
	 * @dataProvider data_wp_kses_xml_named_entities
	 *
	 * @ticket 54060
	 * @covers ::wp_kses_xml_named_entities
	 *
	 * @param array  $input    The input to wp_kses_xml_named_entities().
	 * @param string $expected The expected output.
	 */
	public function test_wp_kses_xml_named_entities( $input, $expected ) {
		$this->assertSame( $expected, wp_kses_xml_named_entities( $input ) );
	}

	/**
	 * Data provider for test_wp_kses_xml_named_entities().
	 *
	 * @return array Nested array of input, expected pairs.
	 */
	public static function data_wp_kses_xml_named_entities() {
		return array(
			// Empty string value testing.
			'empty string'       => array(
				'input'    => '',
				'expected' => '',
			),

			// Empty string array value testing.
			'empty string array' => array(
				'input'    => array( '', '' ),
				'expected' => '',
			),

			// $allowedxmlentitynames values testing.
			'amp'                => array(
				'input'    => array( '', 'amp' ),
				'expected' => '&amp;',
			),
			'lt'                 => array(
				'input'    => array( '', 'lt' ),
				'expected' => '&lt;',
			),
			'gt'                 => array(
				'input'    => array( '', 'gt' ),
				'expected' => '&gt;',
			),

			// $allowedentitynames values testing.
			'nbsp'               => array(
				'input'    => array( '', 'nbsp' ),
				'expected' => "\u{00A0}",
			),
			'iexcl'              => array(
				'input'    => array( '', 'iexcl' ),
				'expected' => '¡',
			),
			'cent'               => array(
				'input'    => array( '', 'cent' ),
				'expected' => '¢',
			),

			// Some other value testing.
			'test'               => array(
				'input'    => array( '', 'test' ),
				'expected' => '&amp;test;',
			),

		);
	}

	/**
	 * Test that KSES globals are defined.
	 *
	 * @dataProvider data_kses_globals_are_defined
	 *
	 * @ticket 54060
	 *
	 * @param string $global_name The name of the global variable.
	 */
	public function test_kses_globals_are_defined( $global_name ) {
		$this->assertArrayHasKey( $global_name, $GLOBALS );
	}

	/**
	 * Data provider for test_kses_globals_are_defined().
	 *
	 * @return array
	 */
	public static function data_kses_globals_are_defined() {
		$required_kses_globals = array(
			'allowedposttags',
			'allowedtags',
			'allowedentitynames',
			'allowedxmlentitynames',
		);

		return self::text_array_to_dataprovider( $required_kses_globals );
	}

	/**
	 * Tests that the target attribute is preserved in various contexts.
	 *
	 * @dataProvider data_target_attribute_preserved_in_descriptions
	 *
	 * @ticket 12056
	 *
	 * @param string $context  The context to test ('user_description' or 'pre_term_description').
	 * @param string $input    The input HTML string.
	 * @param string $expected The expected output HTML string.
	 */
	public function test_target_attribute_preserved_in_context( $context, $input, $expected ) {
		$allowed = wp_kses_allowed_html( $context );
		$this->assertTrue( isset( $allowed['a']['target'] ), "Target attribute not allowed in {$context}" );
		$this->assertEqualHTML( $expected, wp_kses( $input, $context ) );
	}

	/**
	 * Data provider for test_target_attribute_preserved_in_context.
	 *
	 * @return array
	 */
	public static function data_target_attribute_preserved_in_descriptions() {
		return array(
			array(
				'user_description',
				'<a href="https://example.com" target="_blank">Example</a>',
				'<a href="https://example.com" target="_blank">Example</a>',
			),
			array(
				'pre_term_description',
				'<a href="https://example.com" target="_blank">Example</a>',
				'<a href="https://example.com" target="_blank">Example</a>',
			),
		);
	}

	/**
	 * Tests that specific attributes are preserved in various contexts.
	 *
	 * @dataProvider data_allowed_attributes_in_descriptions
	 *
	 * @ticket 12056
	 *
	 * @param string $context    The context to test ('user_description' or 'pre_term_description').
	 * @param array  $attributes List of attributes to check for.
	 */
	public function test_specific_attributes_preserved_in_context( $context, $attributes ) {
		$allowed = wp_kses_allowed_html( $context );
		foreach ( $attributes as $attribute ) {
			$this->assertTrue( isset( $allowed['a'][ $attribute ] ), "{$attribute} attribute not allowed in {$context}" );
		}
	}

	/**
	 * Data provider for test_specific_attributes_preserved_in_context.
	 *
	 * @return array
	 */
	public static function data_allowed_attributes_in_descriptions() {
		return array(
			array(
				'user_description',
				array( 'target', 'href', 'rel' ),
			),
			array(
				'pre_term_description',
				array( 'target', 'href', 'rel' ),
			),
		);
	}

	/**
	 * Tests that the pre_kses filter receives its documented context arguments.
	 *
	 * @ticket 65819
	 * @covers ::wp_kses_hook
	 */
	public function test_pre_kses_filter_receives_context_arguments() {
		$received = null;
		$filter   = static function ( $content, $allowed_html, $allowed_protocols ) use ( &$received ) {
			$received = array( $content, $allowed_html, $allowed_protocols );
			return $content;
		};

		// Run before the default priority-10 filters so the probe sees these exact inputs.
		add_filter( 'pre_kses', $filter, 9, 3 );
		try {
			wp_kses_hook( 'content', 'data', array( 'http', 'https' ) );
		} finally {
			remove_filter( 'pre_kses', $filter, 9 );
		}

		$this->assertSame(
			array( 'content', 'data', array( 'http', 'https' ) ),
			$received
		);
	}

	/**
	 * Data provider for running a test against both implementations of wp_kses().
	 *
	 * @return array<string, array{ use_legacy_parser: bool }>
	 */
	public static function data_kses_parsers(): array {
		return array(
			'legacy parser'   => array( 'use_legacy_parser' => true ),
			'HTML API parser' => array( 'use_legacy_parser' => false ),
		);
	}

	/**
	 * Data provider for Interactivity API directives, crossed with both implementations of wp_kses().
	 *
	 * @return array<string, array{ use_legacy_parser: bool, directive: string }>
	 */
	public static function data_interactivity_directives(): array {
		$directives = array(
			'data-wp-interactive'            => 'data-wp-interactive="myPlugin"',
			'data-wp-on--click'              => 'data-wp-on--click="actions.go"',
			'data-wp-bind--href'             => 'data-wp-bind--href="context.url"',
			'data-wp-bind--style'            => 'data-wp-bind--style="context.css"',
			'data-wp-style--color'           => 'data-wp-style--color="context.color"',
			'data-wp-context'                => 'data-wp-context=\'{"url":"data:text/html,hi"}\'',
			'uppercase DATA-WP-ON--CLICK'    => 'DATA-WP-ON--CLICK="actions.go"',
			'mixed case Data-Wp-Bind--Style' => 'Data-Wp-Bind--Style="context.css"',
		);

		$data = array();
		foreach ( self::data_kses_parsers() as $parser_label => $parser ) {
			foreach ( $directives as $directive_label => $directive ) {
				$data[ "{$directive_label} ({$parser_label})" ] = array(
					'use_legacy_parser' => $parser['use_legacy_parser'],
					'directive'         => $directive,
				);
			}
		}

		return $data;
	}

	/**
	 * Selects the implementation of wp_kses() for the current test.
	 *
	 * @param bool $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 */
	private function use_kses_parser( bool $use_legacy_parser ): void {
		add_filter( 'wp_kses_force_legacy_parser', $use_legacy_parser ? '__return_true' : '__return_false' );
	}

	/**
	 * Logs in a user who cannot post unfiltered HTML.
	 *
	 * Setting the current user runs kses_init(), which adds the KSES save filters.
	 */
	private function log_in_user_without_unfiltered_html(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertFalse( current_user_can( 'unfiltered_html' ), 'The author should not be able to post unfiltered HTML.' );
	}

	/**
	 * Logs in a user who can post unfiltered HTML.
	 */
	private function log_in_user_with_unfiltered_html(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}
		wp_set_current_user( $user_id );
		$this->assertTrue( current_user_can( 'unfiltered_html' ), 'The administrator should be able to post unfiltered HTML.' );
	}

	/**
	 * Saves a post through wp_insert_post() and returns it.
	 *
	 * @param string $markup Markup to save as the content, excerpt, and filtered content.
	 * @return WP_Post The saved post.
	 */
	private function save_post_with_markup( string $markup ): WP_Post {
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_title'            => 'Directives',
					'post_status'           => 'draft',
					'post_content'          => $markup,
					'post_excerpt'          => $markup,
					'post_content_filtered' => $markup,
				)
			)
		);

		$this->assertIsInt( $post_id, 'The post should have been saved.' );

		return get_post( $post_id );
	}

	/**
	 * Asserts that the content, excerpt, and filtered content of a post match the expected markup.
	 *
	 * @param string  $expected Expected markup.
	 * @param WP_Post $post     The saved post.
	 */
	private function assert_saved_post_fields( string $expected, WP_Post $post ): void {
		$this->assertEqualHTML( $expected, $post->post_content, '<body>', 'The post content does not match.' );
		$this->assertEqualHTML( $expected, $post->post_excerpt, '<body>', 'The post excerpt does not match.' );
		$this->assertEqualHTML( $expected, $post->post_content_filtered, '<body>', 'The filtered post content does not match.' );
	}

	/**
	 * Tests that Interactivity API directives are removed from content saved by a user
	 * who cannot post unfiltered HTML, while other `data-*` attributes are kept.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_interactivity_directives
	 *
	 * @covers ::wp_filter_post_kses
	 * @covers ::_wp_kses_post_for_save
	 * @covers ::_wp_kses_removes_interactivity_directive
	 *
	 * @param bool   $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 * @param string $directive         The directive attribute markup.
	 */
	public function test_interactivity_directives_are_removed_on_save_by_user_without_unfiltered_html( bool $use_legacy_parser, string $directive ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();

		$post = $this->save_post_with_markup( "<a href=\"https://example.org/\" data-foo=\"kept\" {$directive}>Link</a>" );

		$this->assert_saved_post_fields( '<a href="https://example.org/" data-foo="kept">Link</a>', $post );
	}

	/**
	 * Tests that Interactivity API directives are kept in content saved by a user who can
	 * post unfiltered HTML.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_interactivity_directives
	 *
	 * @covers ::wp_filter_post_kses
	 *
	 * @param bool   $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 * @param string $directive         The directive attribute markup.
	 */
	public function test_interactivity_directives_are_kept_on_save_by_user_with_unfiltered_html( bool $use_legacy_parser, string $directive ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_with_unfiltered_html();

		$markup = "<a href=\"https://example.org/\" data-foo=\"kept\" {$directive}>Link</a>";
		$post   = $this->save_post_with_markup( $markup );

		$this->assert_saved_post_fields( $markup, $post );
	}

	/**
	 * Tests that wp_kses_post() keeps Interactivity API directives when it is used outside
	 * of the save path, for example to escape output, even after a post was saved.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_interactivity_directives
	 *
	 * @covers ::wp_kses_post
	 * @covers ::_wp_kses_removes_interactivity_directive
	 *
	 * @param bool   $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 * @param string $directive         The directive attribute markup.
	 */
	public function test_interactivity_directives_are_kept_by_wp_kses_post_outside_of_save( bool $use_legacy_parser, string $directive ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();

		$markup = "<a href=\"https://example.org/\" data-foo=\"kept\" {$directive}>Link</a>";

		// Saving first ensures that the save path does not leave its state behind.
		$this->save_post_with_markup( $markup );

		$this->assertEqualHTML( $markup, wp_kses_post( $markup ) );
	}

	/**
	 * Tests that wp_filter_post_kses() keeps Interactivity API directives in comments by
	 * users who can post unfiltered HTML, which kses_init_filters() filters with it.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_kses_parsers
	 *
	 * @covers ::wp_filter_post_kses
	 *
	 * @param bool $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 */
	public function test_interactivity_directives_are_kept_in_comment_content_filtered_by_wp_filter_post_kses( bool $use_legacy_parser ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_with_unfiltered_html();
		kses_init_filters();

		$this->assertSame( 10, has_filter( 'pre_comment_content', 'wp_filter_post_kses' ), 'wp_filter_post_kses() should filter comments by this user.' );

		$markup   = '<a href="https://example.org/" data-wp-interactive="myPlugin" data-wp-bind--href="context.url" data-wp-on--click="actions.go">Link</a>';
		$filtered = wp_unslash( apply_filters( 'pre_comment_content', wp_slash( $markup ) ) );

		$this->assertStringContainsString( 'data-wp-interactive="myPlugin"', $filtered, 'The data-wp-interactive directive should be kept.' );
		$this->assertStringContainsString( 'data-wp-bind--href="context.url"', $filtered, 'The data-wp-bind--href directive should be kept.' );
		$this->assertStringContainsString( 'data-wp-on--click="actions.go"', $filtered, 'The data-wp-on--click directive should be kept.' );
	}

	/**
	 * Tests that `data-*` attributes which only look like Interactivity API directives are kept.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_kses_parsers
	 *
	 * @covers ::_wp_kses_removes_interactivity_directive
	 *
	 * @param bool $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 */
	public function test_data_attributes_resembling_interactivity_directives_are_kept_on_save( bool $use_legacy_parser ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();

		$markup = '<div data-wpx="1" data-w-p="2" data-wp="3" data-wordpress="4" data-foo-wp-bar="5" data-wp_on="6">Text</div>';

		$this->assert_saved_post_fields( $markup, $this->save_post_with_markup( $markup ) );
	}

	/**
	 * Tests that Interactivity API directives listed by name in the allowed HTML are kept.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_kses_parsers
	 *
	 * @covers ::_wp_kses_removes_interactivity_directive
	 *
	 * @param bool $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 */
	public function test_explicitly_allowed_interactivity_directives_are_kept_on_save( bool $use_legacy_parser ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();

		add_filter(
			'wp_kses_allowed_html',
			static function ( $tags, $context ) {
				if ( 'post' === $context ) {
					$tags['div']['data-wp-interactive'] = true;
					$tags['div']['data-wp-text']        = true;
				}
				return $tags;
			},
			10,
			2
		);

		$post = $this->save_post_with_markup( '<div data-wp-interactive="myPlugin" data-wp-text="state.label" data-wp-on--click="actions.go">Text</div>' );

		$this->assert_saved_post_fields( '<div data-wp-interactive="myPlugin" data-wp-text="state.label">Text</div>', $post );
	}

	/**
	 * Tests that the {@see 'wp_kses_allow_interactivity_directives'} filter can keep directives,
	 * and that it receives the element and attribute names in lowercase.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_kses_parsers
	 *
	 * @covers ::_wp_kses_removes_interactivity_directive
	 *
	 * @param bool $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 */
	public function test_wp_kses_allow_interactivity_directives_filter_keeps_directives_on_save( bool $use_legacy_parser ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();

		$received = array();
		add_filter(
			'wp_kses_allow_interactivity_directives',
			static function ( $allow, $element, $attribute_name ) use ( &$received ) {
				$received[] = array( $allow, $element, $attribute_name );
				return true;
			},
			10,
			3
		);

		$markup = '<a href="https://example.org/" data-wp-bind--href="context.url" DATA-WP-ON--CLICK="actions.go">Link</a>';
		$post   = $this->save_post_with_markup( $markup );

		$this->assert_saved_post_fields( $markup, $post );
		$this->assertContains( array( false, 'a', 'data-wp-bind--href' ), $received, 'The filter should receive the default, element, and attribute name.' );
		$this->assertContains( array( false, 'a', 'data-wp-on--click' ), $received, 'The filter should receive the attribute name in lowercase.' );
	}

	/**
	 * Tests that Interactivity API directives are removed from HTML in block attributes
	 * saved by a user who cannot post unfiltered HTML.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_kses_parsers
	 *
	 * @covers ::wp_filter_post_kses
	 * @covers ::_wp_kses_post_for_save
	 *
	 * @param bool $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 */
	public function test_interactivity_directives_are_removed_from_block_attributes_on_save( bool $use_legacy_parser ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();

		$content = serialize_block(
			array(
				'blockName'    => 'core/navigation-link',
				'attrs'        => array(
					'label' => '<span data-foo="kept" data-wp-text="state.label" data-wp-on--click="actions.go">Home</span>',
					'url'   => 'https://example.org/',
				),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);

		$this->assertStringContainsString( 'data-wp-text', $content, 'The directive should be in the block attributes before saving.' );

		$post   = $this->save_post_with_markup( $content );
		$blocks = parse_blocks( $post->post_content );

		$this->assertSame( 'core/navigation-link', $blocks[0]['blockName'], 'The block should have been kept.' );
		$this->assertEqualHTML( '<span data-foo="kept">Home</span>', $blocks[0]['attrs']['label'] );
	}

	/**
	 * Data provider for widgets which filter content saved by a user who cannot post
	 * unfiltered HTML, crossed with both implementations of wp_kses().
	 *
	 * @return array<string, array{ use_legacy_parser: bool, widget_class: class-string<WP_Widget>, field: string }>
	 */
	public static function data_widgets_filtering_saved_content(): array {
		$widgets = array(
			'Text widget'        => array( 'WP_Widget_Text', 'text' ),
			'Custom HTML widget' => array( 'WP_Widget_Custom_HTML', 'content' ),
			'Block widget'       => array( 'WP_Widget_Block', 'content' ),
		);

		$data = array();
		foreach ( self::data_kses_parsers() as $parser_label => $parser ) {
			foreach ( $widgets as $widget_label => list( $widget_class, $field ) ) {
				$data[ "{$widget_label} ({$parser_label})" ] = array(
					'use_legacy_parser' => $parser['use_legacy_parser'],
					'widget_class'      => $widget_class,
					'field'             => $field,
				);
			}
		}

		return $data;
	}

	/**
	 * Tests that widgets remove Interactivity API directives from content saved by a user
	 * who cannot post unfiltered HTML.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_widgets_filtering_saved_content
	 *
	 * @covers WP_Widget_Text::update
	 * @covers WP_Widget_Custom_HTML::update
	 * @covers WP_Widget_Block::update
	 *
	 * @param bool   $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 * @param string $widget_class      The widget class.
	 * @param string $field             The instance field holding the content.
	 */
	public function test_interactivity_directives_are_removed_on_widget_save( bool $use_legacy_parser, string $widget_class, string $field ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();

		$widget   = new $widget_class();
		$instance = $widget->update(
			array(
				'title' => '',
				$field  => '<p data-foo="kept" data-wp-interactive="myPlugin" data-wp-on--click="actions.go">Text</p>',
			),
			array()
		);

		$this->assertEqualHTML( '<p data-foo="kept">Text</p>', $instance[ $field ] );
	}

	/**
	 * Tests that the Customizer removes Interactivity API directives from Block widget content
	 * saved by a user who cannot post unfiltered HTML.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_kses_parsers
	 *
	 * @covers WP_Customize_Widgets::sanitize_widget_instance
	 *
	 * @param bool $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 */
	public function test_interactivity_directives_are_removed_on_customizer_block_widget_save( bool $use_legacy_parser ) {
		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';

		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();
		add_filter( 'use_widgets_block_editor', '__return_true' );

		$manager  = new WP_Customize_Manager();
		$instance = $manager->widgets->sanitize_widget_instance(
			array(
				'raw_instance' => array(
					'content' => '<p data-foo="kept" data-wp-interactive="myPlugin" data-wp-on--click="actions.go">Text</p>',
				),
			),
			'block'
		);

		$this->assertEqualHTML( '<p data-foo="kept">Text</p>', $instance['content'] );
	}

	/**
	 * Tests that Interactivity API directives are removed from footnotes saved by a user
	 * who cannot post unfiltered HTML.
	 *
	 * @ticket 66870
	 *
	 * @dataProvider data_kses_parsers
	 *
	 * @covers ::_wp_filter_post_meta_footnotes
	 *
	 * @param bool $use_legacy_parser Whether to use the legacy parser instead of the HTML API.
	 */
	public function test_interactivity_directives_are_removed_on_footnotes_save( bool $use_legacy_parser ) {
		$this->use_kses_parser( $use_legacy_parser );
		$this->log_in_user_without_unfiltered_html();

		$post_id   = self::factory()->post->create();
		$footnotes = wp_json_encode(
			array(
				array(
					'id'      => 'footnote-1',
					'content' => '<em data-foo="kept" data-wp-interactive="myPlugin" data-wp-on--click="actions.go">Note</em>',
				),
			)
		);

		update_post_meta( $post_id, 'footnotes', wp_slash( $footnotes ) );

		$saved = json_decode( get_post_meta( $post_id, 'footnotes', true ), true );

		$this->assertSame( 'footnote-1', $saved[0]['id'], 'The footnote should have been kept.' );
		$this->assertEqualHTML( '<em data-foo="kept">Note</em>', $saved[0]['content'] );
	}
}
