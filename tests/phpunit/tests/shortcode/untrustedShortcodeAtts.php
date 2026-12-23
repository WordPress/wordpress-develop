<?php

/**
 * Tests that shortcodes saved by users without `unfiltered_html` can't add HTML attributes.
 *
 * @ticket 67185
 *
 * @group shortcode
 * @group kses
 *
 * @covers ::do_shortcode_tag
 * @covers ::_wp_encode_untrusted_shortcode_atts
 * @covers ::_wp_is_shortcode_text_untrusted
 * @covers ::_wp_start_shortcode_text
 * @covers ::_wp_end_shortcode_text
 * @covers ::_wp_mark_shortcodes_for_outer_text
 */
class Tests_Shortcode_UntrustedShortcodeAtts extends WP_UnitTestCase {

	const ATTACK = '[unescaped a=\'" marker=1 "\']';

	/**
	 * Attributes the test shortcode received, one entry per call.
	 *
	 * @var array[]
	 */
	private $calls = array();

	/**
	 * User IDs by role.
	 *
	 * @var int[]
	 */
	private static $users;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( array( 'administrator', 'contributor' ) as $role ) {
			self::$users[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}
		if ( is_multisite() ) {
			grant_super_admin( self::$users['administrator'] );
		}
	}

	public function set_up() {
		parent::set_up();
		add_shortcode( 'unescaped', array( $this, 'shortcode_unescaped' ) );
	}

	public function tear_down() {
		foreach ( array( 'unescaped', 'late', '+late', 'wrap', 'snippet' ) as $tag ) {
			remove_shortcode( $tag );
		}
		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'tests/other' ) ) {
			unregister_block_type( 'tests/other' );
		}
		parent::tear_down();
	}

	/**
	 * A shortcode that forgets to escape and prints two attributes into one.
	 */
	public function shortcode_unescaped( $atts ) {
		$this->calls[] = $atts;
		$output        = '';
		foreach ( array( $atts, array_reverse( $atts ) ) as $values ) {
			$values  = implode( ' ', $values );
			$output .= "<i data-a=\"$values\"></i><i data-b='$values'></i>";
		}
		return $output;
	}

	private function save_as( $role, $content, $args = array() ) {
		wp_set_current_user( self::$users[ $role ] );
		$args['post_content'] = $content;
		return wp_insert_post(
			wp_slash(
				$args + array(
					'post_title'  => 'Test',
					'post_status' => 'publish',
				)
			)
		);
	}

	private function render( $post_id ) {
		wp_set_current_user( 0 );
		$this->calls     = array();
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );
		return apply_filters( 'the_content', get_the_content() );
	}

	private function has_marker( $html ) {
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			foreach ( array( 'marker', '@marker' ) as $name ) {
				if ( is_string( $processor->get_attribute( $name ) ) && '' !== $processor->get_attribute( $name ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Registers a block that shows text of somebody else in a page.
	 */
	private function register_other_text( $render_callback ) {
		register_block_type( 'tests/other', array( 'render_callback' => $render_callback ) );
	}

	/**
	 * @dataProvider data_attacks
	 */
	public function test_untrusted_shortcode_does_not_add_attributes( $content ) {
		$post_id = $this->save_as( 'contributor', $content );
		foreach ( array( 'late', '+late' ) as $tag ) {
			add_shortcode( $tag, array( $this, 'shortcode_unescaped' ) );
		}
		$html = $this->render( $post_id );

		$this->assertNotEmpty( $this->calls, 'The shortcode did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	public static function data_attacks() {
		$atts = 'a=\'" marker=1 "\'';
		return array(
			'double quote'                              => array( "[unescaped $atts]" ),
			'single quote'                              => array( '[unescaped a="\' marker=1 \'"]' ),
			'quote and name in two attributes'          => array( '[unescaped a=\'"\' b=\' marker=1 \']' ),
			'attributes without names'                  => array( '[unescaped \'"\' \' marker=1 \']' ),
			'empty embed before the name'               => array( "[[embed][/embed]unescaped $atts]" ),
			'closed embed before the name'              => array( "[[embed /]unescaped $atts]" ),
			'empty embed in the name'                   => array( "[un[embed][/embed]escaped $atts]" ),
			'empty embed in the value'                  => array( '[unescaped a=\'" mar[embed][/embed]ker=1 "\']' ),
			'empty embed in a paragraph block'          => array( "<!-- wp:paragraph -->\n<p>[[embed][/embed]unescaped $atts]</p>\n<!-- /wp:paragraph -->" ),
			'comment and a name registered later'       => array( '[late a=\'<!-- c --> " marker=1 "\']' ),
			'unusual name registered later'             => array( "[+late $atts]" ),
			'escaped tag, hexadecimal'                  => array( '[unescaped a=\'"\' b=\'\x3cb marker=1 \x3e\']' ),
			'escaped tag, octal'                        => array( '[unescaped a=\'"\' b=\'\74b marker=1 \76\']' ),
			'at sign in the name'                       => array( '[unescaped a=\'"\' b=\' @marker=1 \']' ),
			'at sign in a tag'                          => array( '[unescaped a=\'<b title=" @marker=1 ">b</b>\']' ),
			'tag after a name registered later'         => array( '<pre>[late<b> a=\'" marker=1 \']</pre>' ),
			'equals sign after a name registered later' => array( '<pre>[late=1 a=\'" marker=1 \']</pre>' ),
			'escaped equals sign'                       => array( '[unescaped a=\'" marker\x3d1 "\']' ),
		);
	}

	/**
	 * @dataProvider data_pattern_heads
	 */
	public function test_shortcode_joined_from_a_synced_pattern( $head, $tail ) {
		$pattern = $this->save_as( 'contributor', $head, array( 'post_type' => 'wp_block' ) );
		$html    = $this->render( $this->save_as( 'contributor', "<!-- wp:block {\"ref\":$pattern} /-->$tail" ) );

		$this->assertNotEmpty( $this->calls, 'The shortcode did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	public static function data_pattern_heads() {
		return array(
			'bracket'          => array( '[', substr( self::ATTACK, 1 ) ),
			'half of the name' => array( '[un', substr( self::ATTACK, 3 ) ),
		);
	}

	/**
	 * The editor turns character references back into quotes, and KSES doesn't run for administrators.
	 */
	public function test_post_stays_untrusted_when_an_administrator_edits_it() {
		$post_id = $this->save_as( 'contributor', self::ATTACK );
		wp_set_current_user( self::$users['administrator'] );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => self::ATTACK . ' More text.',
					'post_author'  => self::$users['administrator'],
				)
			)
		);

		$this->assertFalse( $this->has_marker( $this->render( $post_id ) ) );
	}

	public function test_restored_revision_of_an_untrusted_user() {
		$post_id  = $this->save_as( 'administrator', 'Text' );
		$revision = $this->save_as(
			'contributor',
			self::ATTACK,
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $post_id,
				'post_name'   => "$post_id-revision-v1",
			)
		);
		$this->assertSame( '', get_post_meta( $post_id, '_wp_kses_filtered', true ), 'A revision should not change the post.' );

		wp_set_current_user( self::$users['administrator'] );
		wp_restore_post_revision( $revision );

		$this->assertFalse( $this->has_marker( $this->render( $post_id ) ) );
	}

	/**
	 * wptexturize() runs again on a block template, and would change the quote after a tag.
	 *
	 * @covers ::get_the_block_template_html
	 */
	public function test_tag_in_an_attribute_in_a_block_template() {
		global $_wp_current_template_id, $_wp_current_template_content;

		$post_id = $this->save_as( 'contributor', '[unescaped a="<br>"]<pre>\' marker=1 "</pre>' );
		$this->go_to( get_permalink( $post_id ) );
		$_wp_current_template_id      = get_stylesheet() . '//single';
		$_wp_current_template_content = '<!-- wp:post-content /-->';
		$html                         = get_the_block_template_html();
		$_wp_current_template_id      = null;
		$_wp_current_template_content = null;

		$this->assertStringContainsString( 'data-b', $html );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	/**
	 * @dataProvider data_places
	 */
	public function test_text_of_others_in_a_trusted_place( $place ) {
		$other   = $this->save_as( 'contributor', '[' . self::ATTACK . ']', array( 'post_title' => self::ATTACK ) );
		$comment = self::factory()->comment->create(
			array(
				'comment_post_ID' => $other,
				'comment_content' => self::ATTACK,
			)
		);
		$this->register_other_text(
			static function () use ( $other, $comment ) {
				$post            = $GLOBALS['post'] ?? null;
				$GLOBALS['post'] = get_post( $other );
				$content         = apply_filters( 'the_content', get_post( $other )->post_content );
				$GLOBALS['post'] = $post;
				return get_the_title( $other ) . get_comment_text( $comment ) . $content;
			}
		);
		add_shortcode(
			'wrap',
			static function ( $atts, $content ) {
				return do_shortcode( trim( $content ) );
			}
		);

		$html = $this->render_place( $place, '[wrap]<!-- wp:tests/other /-->[/wrap]<!-- wp:tests/other /-->' );

		$this->assertGreaterThanOrEqual( 6, count( $this->calls ), 'The shortcodes did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	public static function data_places() {
		return array(
			'post'         => array( 'post' ),
			'block widget' => array( 'widget' ),
		);
	}

	/**
	 * Some themes and plugins process shortcodes in titles, comments and biographies.
	 *
	 * @dataProvider data_text_filters
	 */
	public function test_other_texts_on_the_page_of_a_trusted_post( $filter ) {
		$post_id = $this->save_as(
			'contributor',
			'Text',
			array(
				'post_title'   => self::ATTACK,
				'post_excerpt' => self::ATTACK,
			)
		);
		$comment = self::factory()->comment->create_and_get(
			array(
				'comment_post_ID' => $post_id,
				'comment_content' => self::ATTACK,
				'comment_author'  => self::ATTACK,
			)
		);
		wp_update_user(
			wp_slash(
				array(
					'ID'           => self::$users['contributor'],
					'description'  => self::ATTACK,
					'display_name' => self::ATTACK,
				)
			)
		);
		$GLOBALS['post'] = get_post( $this->save_as( 'administrator', 'Text' ) );
		add_filter( $filter, 'do_shortcode' );

		$html = '';
		switch ( $filter ) {
			case 'the_title':
				$html = get_the_title( $post_id );
				break;
			case 'get_the_excerpt':
				$html = get_the_excerpt( $post_id );
				break;
			case 'comment_text':
				$html = get_echo( 'comment_text', array( $comment ) );
				break;
			case 'get_comment_text':
				$html = get_comment_text( $comment );
				break;
			case 'get_comment_excerpt':
				$html = get_comment_excerpt( $comment );
				break;
			case 'get_comment_author':
				$html = get_comment_author( $comment );
				break;
			default:
				$html = get_the_author_meta( str_replace( 'get_the_author_', '', $filter ), self::$users['contributor'] );
		}

		$this->assertCount( 1, $this->calls, 'The shortcode did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	public static function data_text_filters() {
		return array(
			array( 'the_title' ),
			array( 'get_the_excerpt' ),
			array( 'comment_text' ),
			array( 'get_comment_text' ),
			array( 'get_comment_excerpt' ),
			array( 'get_comment_author' ),
			array( 'get_the_author_display_name' ),
			array( 'get_the_author_description' ),
		);
	}

	/**
	 * @dataProvider data_do_shortcode_priorities
	 */
	public function test_do_shortcode_removed_and_added_again( $priority ) {
		$other = $this->save_as( 'contributor', 'Text', array( 'post_title' => self::ATTACK ) );
		$this->register_other_text(
			static function () use ( $other ) {
				return get_the_title( $other );
			}
		);
		remove_filter( 'the_content', 'do_shortcode', 11 );
		add_filter( 'the_content', 'do_shortcode', $priority );

		$html = $this->render( $this->save_as( 'administrator', '<!-- wp:tests/other /-->' ) );

		$this->assertCount( 1, $this->calls, 'The shortcode did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
		$this->assertFalse( $this->has_marker( $this->render( $this->save_as( 'contributor', self::ATTACK ) ) ) );
	}

	public static function data_do_shortcode_priorities() {
		return array( array( 11 ), array( 12 ), array( 99 ) );
	}

	/**
	 * A title that differs from the page's own shortcode only in its quotes.
	 */
	public function test_text_that_looks_like_the_text_of_the_page() {
		$other = $this->save_as( 'contributor', 'Text', array( 'post_title' => '[unescaped a="Don\' b=\'marker=1"]' ) );
		$this->register_other_text(
			static function () use ( $other ) {
				return get_the_title( $other );
			}
		);

		$this->render( $this->save_as( 'administrator', '[unescaped a="Don\'t" b="marker=1"]<!-- wp:tests/other /-->' ) );

		$this->assertCount( 2, $this->calls, 'The page and the title have one shortcode each.' );
		$this->assertSame( "Don't", $this->calls[0]['a'], 'The shortcode of the page should stay.' );
		$this->assertStringNotContainsString( "'", $this->calls[1]['a'] );
	}

	public function test_pattern_of_an_untrusted_user_in_a_trusted_post() {
		$pattern = $this->save_as( 'contributor', self::ATTACK . '[' . self::ATTACK . ']', array( 'post_type' => 'wp_block' ) );

		$html = $this->render( $this->save_as( 'administrator', "<!-- wp:block {\"ref\":$pattern} /-->[unescaped a=\"x='y'\"]" ) );

		$this->assertCount( 2, $this->calls, 'The pattern and the page have one shortcode each.' );
		$this->assertSame( array( 'a' => "x='y'" ), end( $this->calls ), 'The shortcode of the page should stay.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	/**
	 * @covers ::_wp_apply_block_content_filters
	 */
	public function test_untrusted_post_shown_in_full_by_the_latest_posts_block() {
		$pattern = $this->save_as( 'contributor', self::ATTACK, array( 'post_type' => 'wp_block' ) );
		$other   = $this->save_as( 'contributor', self::ATTACK . '[' . self::ATTACK . "]<!-- wp:block {\"ref\":$pattern} /-->" );
		$page    = $this->save_as(
			'administrator',
			'<!-- wp:latest-posts {"displayPostContent":true,"displayPostContentRadio":"full_post"} /-->',
			array( 'post_type' => 'page' )
		);

		$html = $this->render( $page );

		$this->assertNotSame( $page, $other );
		$this->assertCount( 3, $this->calls, 'The shortcodes did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	/**
	 * The shortcodes of a page and of the patterns in it are processed together.
	 *
	 * @dataProvider data_shortcodes_around_a_pattern
	 */
	public function test_shortcodes_around_an_untrusted_pattern( $before, $pattern, $after, $expected ) {
		add_shortcode(
			'wrap',
			static function ( $atts, $content ) {
				return '<ul>' . do_shortcode( $content ) . '</ul>';
			}
		);
		add_shortcode(
			'snippet',
			static function ( $atts ) {
				return "<li>{$atts['a']}</li>";
			}
		);
		$ref = $this->save_as( 'contributor', $pattern, array( 'post_type' => 'wp_block' ) );

		$html = $this->render( $this->save_as( 'administrator', "$before<!-- wp:block {\"ref\":$ref} /-->$after" ) );

		$this->assertSame( $expected, preg_replace( '/\s+/', '', $html ) );
	}

	public static function data_shortcodes_around_a_pattern() {
		return array(
			'around the pattern'                  => array( '[wrap][snippet a="1"]', '[snippet a="2"]', '[/wrap]', '<ul><li>1</li><li>2</li></ul>' ),
			'opened in the pattern'               => array( '', '[wrap][snippet a="1"]', '[snippet a="2"][/wrap]', '<ul><li>1</li><li>2</li></ul>' ),
			'escaped shortcode, without a change' => array( '', '[[snippet]]', '', '[snippet&#8203;&#8203;&#8203;]' ),
		);
	}

	/**
	 * After a name that is used on the page, do_shortcode() accepts any character that can't be part of a name.
	 *
	 * @dataProvider data_characters_after_the_name
	 */
	public function test_character_after_the_name( $character ) {
		$other = $this->save_as( 'contributor', 'Text', array( 'post_title' => "<code>[unescaped$character a='\" marker=1 \"']</code>" ) );
		$this->register_other_text(
			static function () use ( $other ) {
				return get_the_title( $other );
			}
		);

		$html = $this->render( $this->save_as( 'administrator', '[unescaped a="1"]<!-- wp:tests/other /-->' ) );

		$this->assertCount( 2, $this->calls, 'The shortcodes did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	public static function data_characters_after_the_name() {
		return array(
			'no-break space' => array( "\u{00A0}" ),
			'comma'          => array( ',' ),
			'quotes'         => array( '""' ),
		);
	}

	/**
	 * Plugins rewrite the page before its shortcodes are processed.
	 *
	 * @dataProvider data_functions_that_rewrite_the_page
	 */
	public function test_untrusted_title_on_a_page_that_a_plugin_rewrites( $rewrite ) {
		$other = $this->save_as( 'contributor', 'Text', array( 'post_title' => '<code>' . self::ATTACK . '</code>' ) );
		$this->register_other_text(
			static function () use ( $other ) {
				return get_the_title( $other );
			}
		);
		add_filter( 'the_content', $rewrite );

		$html = $this->render( $this->save_as( 'administrator', '[unescaped a="x=\'y\'"]<!-- wp:tests/other /-->' ) );

		$this->assertCount( 2, $this->calls, 'The shortcodes did not run.' );
		$this->assertStringNotContainsString( '&quot;', $this->calls[0]['a'], 'The shortcode of the page should stay.' );
		$this->assertStringNotContainsString( '"', substr( $this->calls[1]['a'], 0, -1 ), $html );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	public static function data_functions_that_rewrite_the_page() {
		$dom = static function ( $before ) {
			return static function ( $content ) use ( $before ) {
				$document = new DOMDocument();
				$document->loadHTML( $before . '<div>' . $content . '</div>', LIBXML_NOERROR );
				return $document->saveHTML( $document->getElementsByTagName( 'div' )->item( 0 ) );
			};
		};
		return array(
			'DOMDocument'                     => array( $dom( '' ) ),
			'DOMDocument with UTF-8'          => array( $dom( '<?xml encoding="utf-8"?>' ) ),
			'references to characters'        => array(
				static function ( $content ) {
					return html_entity_decode( $content, ENT_NOQUOTES, 'UTF-8' );
				},
			),
			'wp_kses_post()'                  => array( 'wp_kses_post' ),
			'white space of a minifier'       => array(
				static function ( $content ) {
					return preg_replace( '/\s+/u', ' ', $content );
				},
			),
			'only ASCII'                      => array(
				static function ( $content ) {
					return preg_replace( '/[^\x20-\x7E]/', '', $content );
				},
			),
			'an attribute added to each name' => array(
				static function ( $content ) {
					return str_replace( '[unescaped', '[unescaped b="1"', $content );
				},
			),
		);
	}

	/**
	 * A shortcode can change the current post in the middle of a text.
	 *
	 * @dataProvider data_shortcodes_that_change_the_post
	 */
	public function test_shortcode_that_changes_the_current_post( $content ) {
		$page = null;
		add_shortcode(
			'snippet',
			static function () use ( &$page ) {
				$GLOBALS['post'] = $page;
				return 'List';
			}
		);
		add_shortcode(
			'wrap',
			static function ( $atts, $content ) use ( &$page ) {
				$post            = $GLOBALS['post'];
				$GLOBALS['post'] = $page;
				$content         = do_shortcode( $content );
				$GLOBALS['post'] = $post;
				return $content;
			}
		);

		$post_id = $this->save_as( 'contributor', $content );
		$pages   = array(
			$post_id,
			$this->save_as( 'administrator', '<!-- wp:latest-posts {"postsToShow":1,"displayPostContent":true,"displayPostContentRadio":"full_post"} /-->', array( 'post_type' => 'page' ) ),
		);
		$page    = get_post( $pages[1] );

		foreach ( $pages as $id ) {
			$html = $this->render( $id );

			$this->assertCount( 1, $this->calls, 'The shortcode did not run.' );
			$this->assertFalse( $this->has_marker( $html ), $html );
		}
	}

	public static function data_shortcodes_that_change_the_post() {
		return array(
			'before the shortcode' => array( '[snippet]' . self::ATTACK ),
			'around the shortcode' => array( '[wrap]' . self::ATTACK . '[/wrap]' ),
		);
	}

	/**
	 * @dataProvider data_blocks_of_a_post
	 *
	 * @covers ::_wp_mark_shortcodes_in_block
	 */
	public function test_blocks_that_show_other_texts_of_an_untrusted_post( $block ) {
		$other = $this->save_as( 'contributor', 'Text' );
		wp_set_post_terms( $other, array( self::ATTACK ), 'post_tag' );
		update_post_meta(
			$other,
			'footnotes',
			wp_slash(
				wp_json_encode(
					array(
						array(
							'id'      => 'a',
							'content' => self::ATTACK,
						),
					)
				)
			)
		);
		$query = '<!-- wp:query {"queryId":1,"query":{"perPage":1,"postType":"post","order":"desc","orderBy":"date","inherit":false}} --><!-- wp:post-template -->' . $block . '<!-- /wp:post-template --><!-- /wp:query -->';

		$html = $this->render( $this->save_as( 'administrator', $query, array( 'post_type' => 'page' ) ) );

		$this->assertNotEmpty( $this->calls, 'The shortcode did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	public static function data_blocks_of_a_post() {
		return array(
			'footnotes' => array( '<!-- wp:footnotes /-->' ),
			'tags'      => array( '<!-- wp:post-terms {"term":"post_tag"} /-->' ),
		);
	}

	/**
	 * A footer or sidebar looks the same on the page of an untrusted post.
	 *
	 * @dataProvider data_values
	 */
	public function test_site_text_on_the_page_of_an_untrusted_post( $atts ) {
		$shortcode = self::build_shortcode( $atts );
		$this->go_to( get_permalink( $this->save_as( 'contributor', self::ATTACK ) ) );

		do_shortcode( $shortcode );
		$this->assertSame( array( $atts ), $this->calls, 'Header.' );

		add_filter( 'widget_text', 'do_shortcode' );
		while ( have_posts() ) {
			the_post();
			$this->calls = array();
			do_shortcode( get_the_content() );
			$this->assertNotSame( '" marker=1 "', $this->calls[0]['a'], 'The post itself.' );

			$this->calls = array();
			get_echo( 'the_widget', array( 'WP_Widget_Text', array( 'text' => $shortcode ) ) );
			$this->assertSame( array( $atts ), $this->calls, 'Text widget in the loop.' );
		}

		$this->calls = array();
		do_shortcode( $shortcode );
		$this->assertSame( array( $atts ), $this->calls, 'Footer.' );
	}

	/**
	 * Page builders print widgets inside a post.
	 */
	public function test_widget_inside_an_untrusted_post() {
		add_shortcode(
			'wrap',
			static function () {
				return get_echo(
					'the_widget',
					array(
						'WP_Widget_Text',
						array(
							'text'   => self::ATTACK,
							'filter' => true,
							'visual' => true,
						),
					)
				);
			}
		);

		$html = $this->render( $this->save_as( 'contributor', '[wrap]' ) );

		$this->assertCount( 1, $this->calls, 'The shortcode did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	/**
	 * @group ms-required
	 */
	public function test_shortcode_that_switches_to_another_site() {
		$blog = self::factory()->blog->create();
		add_shortcode(
			'wrap',
			static function ( $atts, $content ) use ( $blog ) {
				switch_to_blog( $blog );
				$content = do_shortcode( $content );
				restore_current_blog();
				return $content;
			}
		);

		$html = $this->render( $this->save_as( 'contributor', '[wrap]' . self::ATTACK . '[/wrap]' . self::ATTACK ) );

		$this->assertCount( 2, $this->calls, 'The shortcodes did not run.' );
		$this->assertFalse( $this->has_marker( $html ), $html );
	}

	public function test_revision_and_preview_of_an_untrusted_user() {
		$post_id  = $this->save_as( 'administrator', 'Text', array( 'post_status' => 'draft' ) );
		$autosave = $this->save_as(
			'contributor',
			self::ATTACK,
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $post_id,
				'post_name'   => "$post_id-autosave-v1",
			)
		);
		$this->assertFalse( $this->has_marker( $this->render( $autosave ) ), 'Revision.' );

		$this->render( $post_id );
		$post                            = _set_preview( $GLOBALS['post'] );
		$GLOBALS['wp_query']->is_preview = true;
		$html                            = apply_filters( 'the_content', $post->post_content );

		$this->assertCount( 1, $this->calls, 'The shortcode did not run.' );
		$this->assertFalse( $this->has_marker( $html ), 'Preview.' );
	}

	/**
	 * Nothing changes where core doesn't know that somebody without the capability wrote the text.
	 *
	 * @dataProvider data_values
	 */
	public function test_text_of_unknown_origin_stays( $atts ) {
		$shortcode = self::build_shortcode( $atts );
		$other     = $this->save_as( 'administrator', $shortcode );
		$foreign   = $this->save_as( 'contributor', 'Text', array( 'post_title' => self::ATTACK ) );
		$this->register_other_text(
			static function () use ( $foreign ) {
				return get_the_title( $foreign );
			}
		);
		add_shortcode(
			'snippet',
			static function () use ( $other ) {
				return apply_filters( 'the_content', get_post( $other )->post_content );
			}
		);
		$append = static function ( $content ) use ( $shortcode ) {
			return $content . $shortcode;
		};

		foreach ( array( '', '<!-- wp:tests/other /-->' ) as $beside ) {
			$page = $this->save_as( 'administrator', 'Text ' . $beside );

			$this->render( $page );
			apply_filters( 'the_content', $shortcode );
			$this->assertContains( $atts, $this->calls, "Text that is not a post, $beside." );

			add_filter( 'the_content', $append, 1 );
			$this->render( $page );
			remove_filter( 'the_content', $append, 1 );
			$this->assertContains( $atts, $this->calls, "Text added to the page, $beside." );

			$this->render( $this->save_as( 'administrator', '[snippet]' . $beside ) );
			$this->assertContains( $atts, $this->calls, "Text of another post, $beside." );
		}

		add_filter( 'comment_text', 'do_shortcode', 11 );
		$comment     = self::factory()->comment->create_and_get(
			array(
				'user_id'         => self::$users['administrator'],
				'comment_content' => 'Text',
			)
		);
		$this->calls = array();
		apply_filters( 'comment_text', $shortcode, $comment, array() );
		$this->assertSame( array( $atts ), $this->calls, 'Comment of an administrator.' );
	}

	/**
	 * Core corrects the spelling and the address of links before shortcodes run.
	 */
	public function test_page_that_core_corrects_stays() {
		$this->render( $this->save_as( 'administrator', '[unescaped a="Learn WordPress <b>now</b>"]' ) );

		$this->assertSame( array( array( 'a' => 'Learn WordPress <b>now</b>' ) ), $this->calls );
	}

	private function render_place( $place, $content ) {
		if ( 'post' === $place ) {
			return $this->render( $this->save_as( 'administrator', $content ) );
		}
		$this->calls = array();
		return get_echo( 'the_widget', array( 'WP_Widget_Block', array( 'content' => $content ) ) );
	}

	/**
	 * Characters without an effect, and everything that didn't have to pass KSES.
	 *
	 * @dataProvider data_values
	 */
	public function test_values_that_stay( $atts, $harmless ) {
		$shortcode = self::build_shortcode( $atts );

		$this->render( $this->save_as( 'contributor', $shortcode ) );
		if ( $harmless ) {
			$this->assertSame( array( $atts ), $this->calls, 'Post of a contributor.' );
		} else {
			$this->assertNotSame( array( $atts ), $this->calls, 'Post of a contributor.' );
		}

		$pattern = $this->save_as( 'administrator', $shortcode, array( 'post_type' => 'wp_block' ) );
		$this->register_other_text(
			static function () {
				return '[someone else]';
			}
		);
		$places = array(
			'content'         => $shortcode,
			'paragraph block' => "<!-- wp:paragraph -->\n<p>$shortcode</p>\n<!-- /wp:paragraph -->",
			'shortcode block' => "<!-- wp:shortcode -->\n$shortcode\n<!-- /wp:shortcode -->",
			'synced pattern'  => "<!-- wp:block {\"ref\":$pattern} /-->",
		);
		foreach ( $places as $place => $content ) {
			foreach ( array( '', '<!-- wp:tests/other /-->' ) as $other ) {
				$this->render( $this->save_as( 'administrator', $content . $other ) );
				$this->assertSame( array( $atts ), $this->calls, "Post of an administrator, $place $other." );
			}
		}

		// Text of the site on the page of an untrusted post.
		$GLOBALS['post'] = get_post( $this->save_as( 'contributor', 'Text' ) );
		$widgets         = array(
			array( 'WP_Widget_Block', array( 'content' => "<p>$shortcode</p><!-- wp:tests/other /-->" ) ),
			array( 'WP_Widget_Text', array( 'text' => $shortcode ) ),
			array(
				'WP_Widget_Text',
				array(
					'text'   => $shortcode,
					'filter' => true,
					'visual' => true,
				),
			),
		);
		foreach ( $widgets as $i => $widget ) {
			$this->calls = array();
			get_echo( 'the_widget', $widget );
			$this->assertSame( array( $atts ), $this->calls, "Widget $i." );
		}
		$this->calls = array();
		_wp_apply_block_content_filters( $shortcode, 'template_part_header' );
		$this->assertSame( array( $atts ), $this->calls, 'Template part.' );

		// Text a plugin brings along.
		add_shortcode(
			'snippet',
			static function () use ( $shortcode ) {
				return do_shortcode( $shortcode );
			}
		);
		$this->render( $this->save_as( 'administrator', 'Text [snippet]' ) );
		$this->assertSame( array( $atts ), $this->calls, 'Snippet.' );
		$GLOBALS['post'] = null;
		$this->calls     = array();
		do_shortcode( $shortcode );
		$this->assertSame( array( $atts ), $this->calls, 'No post.' );
	}

	private static function build_shortcode( $atts ) {
		$shortcode = '[unescaped';
		foreach ( $atts as $name => $value ) {
			$quote      = str_contains( $value, '"' ) ? "'" : '"';
			$shortcode .= " $name=$quote$value$quote";
		}
		return $shortcode . ']';
	}

	public static function data_values() {
		return array(
			'words'                     => array( array( 'a' => 'Read more' ), true ),
			'apostrophe'                => array( array( 'a' => "Don't miss it" ), true ),
			'quoted word'               => array( array( 'a' => 'The "best" one' ), true ),
			'JSON'                      => array( array( 'a' => '{"a":{"b":1}}' ), true ),
			'address'                   => array( array( 'a' => 'https://example.org/?a=1' ), true ),
			'address and words'         => array(
				array(
					'a' => 'https://example.org/?a=1',
					'b' => 'Read more',
				),
				true,
			),
			'query with one condition'  => array( array( 'a' => "name = 'x'" ), true ),
			'query with two conditions' => array( array( 'a' => "a = 'x' AND b = 'y'" ), false ),
			'HTML attributes'           => array( array( 'a' => 'rel="a" target="b"' ), false ),
			'HTML'                      => array( array( 'a' => '<span class="b">' ), false ),
			'JSON next to an address'   => array(
				array(
					'a' => '{"a":1}',
					'b' => 'https://example.org/?a=1',
				),
				false,
			),
		);
	}

	public function test_posts_saved_before_stay() {
		$post_id = $this->save_as( 'contributor', self::ATTACK );
		delete_post_meta( $post_id, '_wp_kses_filtered' );

		$this->render( $post_id );

		$this->assertSame( array( array( 'a' => '" marker=1 "' ) ), $this->calls );
	}

	/**
	 * @covers ::wp_insert_post
	 */
	public function test_flag_is_set_when_an_untrusted_user_changes_the_text() {
		$post_id = $this->save_as( 'administrator', 'Text' );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_wp_kses_filtered' ), 'Saved by an administrator.' );

		wp_set_current_user( self::$users['contributor'] );
		wp_update_post(
			array(
				'ID'         => $post_id,
				'menu_order' => 5,
			)
		);
		$this->assertFalse( metadata_exists( 'post', $post_id, '_wp_kses_filtered' ), 'The text is the same.' );

		foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
			delete_post_meta( $post_id, '_wp_kses_filtered' );
			wp_update_post(
				array(
					'ID'   => $post_id,
					$field => 'Changed',
				)
			);
			$this->assertTrue( metadata_exists( 'post', $post_id, '_wp_kses_filtered' ), $field );
		}
	}

	/**
	 * @covers ::wp_insert_post
	 */
	public function test_flag_is_not_set_when_a_scheduled_task_updates_a_post() {
		$post_id = $this->save_as( 'administrator', 'Text' );
		wp_set_current_user( 0 );
		add_filter( 'wp_doing_cron', '__return_true' );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => 'Changed',
			)
		);
		$this->assertFalse( metadata_exists( 'post', $post_id, '_wp_kses_filtered' ), 'Update.' );

		$post_id = wp_insert_post( array( 'post_title' => 'New' ) );
		$this->assertTrue( metadata_exists( 'post', $post_id, '_wp_kses_filtered' ), 'New post.' );
	}

	public function test_untrusted_user_cannot_change_the_flag() {
		$post_id = $this->save_as( 'contributor', 'Text', array( 'post_status' => 'draft' ) );

		$this->assertTrue( current_user_can( 'edit_post', $post_id ) );
		foreach ( array( 'add_post_meta', 'edit_post_meta', 'delete_post_meta' ) as $capability ) {
			$this->assertFalse( current_user_can( $capability, $post_id, '_wp_kses_filtered' ), $capability );
		}
	}

	public function test_filter_keeps_the_attributes() {
		$filter = static function ( $encode, $tag ) {
			return 'unescaped' === $tag ? false : $encode;
		};
		add_filter( 'encode_untrusted_shortcode_atts', $filter, 10, 2 );

		$this->render( $this->save_as( 'contributor', self::ATTACK ) );

		$this->assertSame( array( array( 'a' => '" marker=1 "' ) ), $this->calls );
	}
}
