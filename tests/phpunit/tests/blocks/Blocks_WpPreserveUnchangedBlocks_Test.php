<?php
/**
 * Tests for wp_preserve_unchanged_blocks().
 *
 * A user without the `unfiltered_html` capability updates a post that a more
 * trusted user wrote. The save filters still run on everything the user
 * changed, but markup the user did not change is kept. Many cases rebuild
 * reports linked from #67035.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 * @group post
 * @group kses
 *
 * @ticket 67035
 *
 * @covers ::wp_preserve_unchanged_blocks
 * @covers ::wp_get_top_level_blocks
 * @covers ::wp_normalize_block_delimiter
 * @covers ::wp_get_offsets_in_plain_html
 */
class Blocks_WpPreserveUnchangedBlocks_Test extends WP_UnitTestCase {

	const PARAGRAPH = '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->';

	const PARAGRAPH_EDITED = '<!-- wp:paragraph --><p>Hello there</p><!-- /wp:paragraph -->';

	const HTML_BLOCK = '<!-- wp:html --><script>console.log("approved");</script><!-- /wp:html -->';

	const CSS_PARAGRAPH = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>Styled</p><!-- /wp:paragraph -->';

	const CSS_GROUP = '<!-- wp:group {"style":{"css":"color: blue; \u0026 p { color: red; }"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph --></div><!-- /wp:group -->';

	const LAYOUT_BLOCK = '<!-- wp:acme/row {"uniqueID":"_1a2b3c"} --><div class="acme-row acme-row-_1a2b3c"><style>.acme-row-_1a2b3c { transition: all 0.3s; }</style><!-- wp:acme/column --><div class="acme-column">Column</div><!-- /wp:acme/column --></div><!-- /wp:acme/row -->';

	/**
	 * User IDs by role.
	 *
	 * @var int[]
	 */
	private static $users = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( array( 'administrator', 'author', 'contributor' ) as $role ) {
			self::$users[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}
	}

	/**
	 * Unregisters the block type that the tests register.
	 */
	public function tear_down() {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'acme/greeting' ) ) {
			unregister_block_type( 'acme/greeting' );
		}

		parent::tear_down();
	}

	/**
	 * Creates a post as a user whose content is not filtered.
	 *
	 * @param string $content Post content.
	 * @param array  $args    Optional. Other post fields.
	 * @return int Post ID.
	 */
	private function create_trusted_post( $content, $args = array() ) {
		kses_remove_filters();
		wp_custom_css_remove_filters();

		// wp_insert_post() expects slashed data, like the editor sends.
		return self::factory()->post->create(
			wp_slash(
				array_merge(
					array(
						'post_author'  => self::$users['author'],
						'post_content' => $content,
					),
					$args
				)
			)
		);
	}

	/**
	 * Switches to a user without `unfiltered_html`.
	 *
	 * @param string $role Role name.
	 */
	private function act_as( $role ) {
		wp_set_current_user( self::$users[ $role ] );
		$this->assertFalse( current_user_can( 'unfiltered_html' ), "The {$role} should not have unfiltered_html." );
	}

	/**
	 * Updates the post as a user without `unfiltered_html`.
	 *
	 * @param string $role    Role name.
	 * @param int    $post_id Post ID.
	 * @param array  $data    Fields to update, unslashed.
	 * @return string Saved post content.
	 */
	private function update_as( $role, $post_id, $data ) {
		$this->act_as( $role );

		wp_update_post( wp_slash( array_merge( array( 'ID' => $post_id ), $data ) ) );

		return get_post( $post_id )->post_content;
	}

	/**
	 * Saves new content over a post that a trusted user wrote.
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the user without `unfiltered_html`.
	 * @param string $role    Optional. Role of the user who saves. Default 'author'.
	 * @return string Saved post content.
	 */
	private function save_over( $stored, $updated, $role = 'author' ) {
		$post_id = $this->create_trusted_post( $stored );

		return $this->update_as( $role, $post_id, array( 'post_content' => $updated ) );
	}

	/**
	 * Lists the tags that browsers create from the content.
	 *
	 * @param string $content Post content.
	 * @return string[] Tag names.
	 */
	private function get_tags( $content ) {
		$processor = WP_HTML_Processor::create_fragment( $content );
		$tags      = array();
		while ( $processor->next_tag() ) {
			$tags[] = $processor->get_tag();
		}

		$this->assertNull( $processor->get_last_error(), 'The HTML Processor should read the content.' );

		return $tags;
	}

	/**
	 * Sends a REST API request as an Author.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  REST API route.
	 * @param array  $params Request body.
	 * @return WP_REST_Response Response.
	 */
	private function rest_request_as_author( $method, $route, $params ) {
		$this->act_as( 'author' );

		$request = new WP_REST_Request( $method, $route );
		$request->set_body_params( $params );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * @dataProvider data_should_keep_unchanged_block_when_another_block_is_edited
	 *
	 * @ticket 29378
	 * @ticket 43338
	 * @ticket 48865
	 * @ticket 64771
	 * @ticket 66674
	 *
	 * @param string $block Block markup that the save filters would change.
	 */
	public function test_should_keep_unchanged_block_when_another_block_is_edited( $block ) {
		$updated = $block . "\n\n" . self::PARAGRAPH_EDITED;

		$this->assertSame( $updated, $this->save_over( $block . "\n\n" . self::PARAGRAPH, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_keep_unchanged_block_when_another_block_is_edited() {
		return array(
			'script in a Custom HTML block'               => array( self::HTML_BLOCK ),
			'custom CSS'                                  => array( self::CSS_PARAGRAPH ),
			'nested custom CSS on a Group'                => array( self::CSS_GROUP ),
			'form fields in a Custom HTML block (#48865)' => array( '<!-- wp:html --><form action="https://example.com/subscribe" method="post"><label>Email <input type="email" name="email"></label><select name="list"><option value="news">News</option></select><button type="submit">Join</button></form><!-- /wp:html -->' ),
			'map iframe (#43338)'                         => array( '<!-- wp:html --><iframe src="https://www.google.com/maps/embed?pb=example" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy"></iframe><!-- /wp:html -->' ),
			'inline styles and a script (#29378)'         => array( '<!-- wp:html --><div class="promo" style="mix-blend-mode: multiply; transition: opacity 0.3s;">Sale</div><script>document.querySelector( ".promo" ).classList.add( "is-ready" );</script><!-- /wp:html -->' ),
			'form embed with a SCRIPT'                    => array( '<!-- wp:html --><div data-tf-widget="abc123"></div><script src="https://embed.example.com/embed.js"></script><!-- /wp:html -->' ),
			'tracking snippet with NOSCRIPT (#66674)'     => array( '<!-- wp:html --><script>window.trackPageView && window.trackPageView();</script><noscript><img height="1" width="1" style="display:none" src="https://tracker.example.com/pixel?id=123&amp;noscript=1"></noscript><!-- /wp:html -->' ),
			'CSS and JS tabs of the Custom HTML block'    => array( "<!-- wp:html -->\n<style data-wp-block-html=\"css\">\n.promo > a { color: red; }\n</style>\n\n<script data-wp-block-html=\"js\">\ndocument.querySelector( '.promo' ).hidden = false;\n</script>\n\n<div class=\"promo\" hidden><a href=\"/sale\">Sale</a></div>\n<!-- /wp:html -->" ),
		);
	}

	/**
	 * @dataProvider data_should_keep_unchanged_markup
	 *
	 * @ticket 13894
	 * @ticket 64771
	 * @link https://github.com/WordPress/gutenberg/issues/76472
	 * @link https://github.com/WordPress/gutenberg/pull/76650#issuecomment-4114389108
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_keep_unchanged_markup( $stored, $updated ) {
		$this->assertSame( $updated, $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_keep_unchanged_markup() {
		$embed  = self::PARAGRAPH . "\n\n" . '<!-- wp:html --><object width="640" height="385"><param name="movie" value="https://www.youtube.com/v/example"></param><param name="allowFullScreen" value="true"></param><embed src="https://www.youtube.com/v/example" type="application/x-shockwave-flash" allowfullscreen="true" width="640" height="385"></embed></object><!-- /wp:html -->';
		$form   = '<!-- wp:group --><form action="https://example.com/subscribe" class="wp-block-group"><!-- wp:html --><input type="email" name="email"><!-- /wp:html -->' . self::PARAGRAPH . '</form><!-- /wp:group -->';
		$table  = '<!-- wp:html --><table><tr><td>Cell</td></tr></table><!-- /wp:html -->';
		$hooked = '<!-- wp:paragraph {"metadata":{"ignoredHookedBlocks":["acme/note"]}} --><p>Hello</p><!-- /wp:paragraph -->';
		$code   = '<!-- wp:code --><pre class="wp-block-code"><code>if ( a &lt; b ) {}</code></pre><!-- /wp:code -->';
		$loop   = '<!-- wp:html --><script>for ( let i = 0; i < 3; i++ ) {}</script><!-- /wp:html -->';

		// Common core blocks.
		$common = implode(
			"\n\n",
			array(
				'<!-- wp:heading --><h2 class="wp-block-heading">Title</h2><!-- /wp:heading -->',
				'<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>One</li><!-- /wp:list-item --></ul><!-- /wp:list -->',
				'<!-- wp:quote --><blockquote class="wp-block-quote">' . self::PARAGRAPH . '</blockquote><!-- /wp:quote -->',
				'<!-- wp:pullquote --><figure class="wp-block-pullquote"><blockquote><p>Quote</p></blockquote></figure><!-- /wp:pullquote -->',
				'<!-- wp:code --><pre class="wp-block-code"><code>let a = 1;</code></pre><!-- /wp:code -->',
				'<!-- wp:preformatted --><pre class="wp-block-preformatted">Text</pre><!-- /wp:preformatted -->',
				'<!-- wp:verse --><pre class="wp-block-verse">Line</pre><!-- /wp:verse -->',
				'<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>Cell</td></tr></tbody></table></figure><!-- /wp:table -->',
				'<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator -->',
				'<!-- wp:spacer --><div style="height:20px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->',
				'<!-- wp:group --><div class="wp-block-group"><!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">' . self::PARAGRAPH . '</div><!-- /wp:column --></div><!-- /wp:columns --></div><!-- /wp:group -->',
				'<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.com/">Go</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
				'<!-- wp:image --><figure class="wp-block-image"><img src="https://example.com/a.jpg" alt=""/></figure><!-- /wp:image -->',
				'<!-- wp:media-text --><div class="wp-block-media-text"><figure class="wp-block-media-text__media"></figure><div class="wp-block-media-text__content"></div></div><!-- /wp:media-text -->',
				'<!-- wp:file --><div class="wp-block-file"><a href="https://example.com/a.pdf">a.pdf</a></div><!-- /wp:file -->',
				'<!-- wp:video --><figure class="wp-block-video"><video controls src="https://example.com/a.mp4"></video></figure><!-- /wp:video -->',
				'<!-- wp:audio --><figure class="wp-block-audio"><audio controls src="https://example.com/a.mp3"></audio></figure><!-- /wp:audio -->',
				'<!-- wp:details --><details class="wp-block-details"><summary>More</summary>' . self::PARAGRAPH . '</details><!-- /wp:details -->',
			)
		);

		return array(
			'moved block'                                  => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::PARAGRAPH_EDITED . "\n\n" . self::HTML_BLOCK ),
			'block with custom CSS after another is deleted' => array( self::CSS_PARAGRAPH . "\n\n" . self::CSS_GROUP, self::CSS_GROUP ),
			'block when the Author deletes a paragraph'    => array( self::PARAGRAPH . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ),
			'block when the Author moves a paragraph'      => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH . "\n\n" . self::CSS_PARAGRAPH, self::PARAGRAPH_EDITED . "\n\n" . self::HTML_BLOCK . "\n\n" . self::CSS_PARAGRAPH ),
			'content saved again without changes (#13894)' => array( $embed, $embed ),
			'whole block with a FORM around its inner blocks' => array( $form . "\n\n" . self::PARAGRAPH, $form . "\n\n" . self::PARAGRAPH_EDITED ),
			'block in a post with a TABLE'                 => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH . "\n\n" . $table, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED . "\n\n" . $table ),
			'block in a post with common core blocks'      => array( $common . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, $common . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ),
			'block without HTML'                           => array( '<!-- wp:spacer {"style":{"css":"color: red;"}} /-->' . "\n\n" . self::PARAGRAPH, '<!-- wp:spacer {"style":{"css":"color: red;"}} /-->' . "\n\n" . self::PARAGRAPH_EDITED ),
			'square brackets in block attributes'          => array( self::HTML_BLOCK . "\n\n" . $hooked, self::HTML_BLOCK . "\n\n" . str_replace( 'Hello', 'Hello there', $hooked ) ),
			'two copies of a block'                        => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH . "\n\n" . self::HTML_BLOCK, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED . "\n\n" . self::HTML_BLOCK ),
			'block in a post with an escaped < in text'    => array( $code . "\n\n" . $loop . "\n\n" . self::PARAGRAPH, $code . "\n\n" . $loop . "\n\n" . self::PARAGRAPH_EDITED ),
		);
	}

	/**
	 * @dataProvider data_should_filter_changed_markup
	 *
	 * @ticket 48865
	 * @link https://github.com/WordPress/gutenberg/pull/76650#issuecomment-4114715912
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 * @param string $removed Markup that the save filters should remove.
	 */
	public function test_should_filter_changed_markup( $stored, $updated, $removed ) {
		$this->assertStringNotContainsString( $removed, $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_changed_markup() {
		$text_block = '<!-- wp:paragraph --><p>x" onmouseover="alert(1)</p><!-- /wp:paragraph -->';
		$unclosed   = '<!-- wp:html --><script>console.log("unclosed");<!-- /wp:html -->';
		$group      = '<!-- wp:group --><div class="wp-block-group">' . self::HTML_BLOCK . self::PARAGRAPH . '</div><!-- /wp:group -->';
		$wrapped    = '<!-- wp:group --><div class="wp-block-group">' . self::HTML_BLOCK . '</div><!-- /wp:group -->';
		$other      = '<!-- wp:html --><script>console.log("other");</script><!-- /wp:html -->';
		$module     = '<!-- wp:html --><script type="module">import "https://cdn.example.com/lib.js";</script><!-- /wp:html -->';
		$css_first  = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>First</p><!-- /wp:paragraph -->';
		$css_second = '<!-- wp:paragraph {"style":{"css":"color: blue;"}} --><p>Second</p><!-- /wp:paragraph -->';

		return array(
			'changed block'                               => array(
				self::HTML_BLOCK . "\n\n" . self::PARAGRAPH,
				'<!-- wp:html --><script>console.log("changed");</script><!-- /wp:html -->' . "\n\n" . self::PARAGRAPH,
				'<script>',
			),
			'new block'                                   => array( self::PARAGRAPH, self::PARAGRAPH . "\n\n" . self::HTML_BLOCK, '<script>' ),
			// The block that moved before the other one is filtered like a new block.
			'block with custom CSS that the Author moved' => array( $css_first . "\n\n" . $css_second, $css_second . "\n\n" . $css_first, 'color: red' ),
			'scripts that the Author swapped'             => array( self::HTML_BLOCK . "\n\n" . $other . "\n\n" . self::PARAGRAPH, $other . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED, '<script>' ),
			'script next to one that the Author changed'  => array( self::HTML_BLOCK . "\n\n" . $other, self::HTML_BLOCK . "\n\n" . str_replace( 'other', 'changed', $other ), '<script>' ),
			'block moved out of a Group that the Author deleted' => array( $wrapped . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED, '<script>' ),
			// A later import map can no longer change where the module loads from.
			'module after an import map that the Author removed' => array(
				'<!-- wp:html --><script type="importmap">{"imports":{"https://cdn.example.com/lib.js":"/lib.js"}}</script><!-- /wp:html -->' . "\n\n" . $module . "\n\n" . self::PARAGRAPH,
				$module . "\n\n" . self::PARAGRAPH_EDITED,
				'<script',
			),
			// Browsers add the attributes of a later BODY tag that the BODY doesn't have yet.
			'BODY tag after one that the Author removed'  => array(
				'<!-- wp:html --><body onload="void 0"><!-- /wp:html -->' . "\n\n" . '<!-- wp:html --><body onload="console.log(1)"><!-- /wp:html -->' . "\n\n" . self::PARAGRAPH,
				'<!-- wp:html --><body onload="console.log(1)"><!-- /wp:html -->' . "\n\n" . self::PARAGRAPH_EDITED,
				'onload',
			),
			'freeform HTML between blocks'                => array(
				'<script>console.log("freeform");</script>' . "\n\n" . self::PARAGRAPH,
				'<script>console.log("freeform");</script>' . "\n\n" . self::PARAGRAPH_EDITED,
				'<script>',
			),
			'content without blocks'                      => array(
				'<p>Hello</p><script>console.log("classic");</script>',
				'<p>Hello there</p><script>console.log("classic");</script>',
				'<script>',
			),
			'form fields in a Classic block (#48865)'     => array(
				'<form action="https://example.com/subscribe" method="post"><input type="email" name="email"></form>' . "\n\n" . self::PARAGRAPH,
				'<form action="https://example.com/subscribe" method="post"><input type="email" name="email"></form>' . "\n\n" . self::PARAGRAPH_EDITED,
				'<input',
			),
			'custom CSS on a changed block'               => array( self::CSS_PARAGRAPH, str_replace( 'Styled', 'Restyled', self::CSS_PARAGRAPH ), '"css"' ),
			'custom CSS pasted from another post'         => array( self::PARAGRAPH, self::PARAGRAPH . "\n\n" . self::CSS_PARAGRAPH, '"css"' ),
			'custom CSS moved to another block'           => array(
				self::CSS_PARAGRAPH . "\n\n" . self::PARAGRAPH,
				'<!-- wp:paragraph --><p>Styled</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>Hello</p><!-- /wp:paragraph -->',
				'"css"',
			),
			'custom CSS with another value in another encoding' => array(
				self::CSS_PARAGRAPH,
				'<!-- wp:paragraph {"style":{"css":"color: red; \u0026 a { color: blue; }"}} --><p>Styled</p><!-- /wp:paragraph -->',
				'"css"',
			),
			'Group whose own HTML changed'                => array(
				self::CSS_GROUP,
				str_replace( array( 'class="wp-block-group"', '<p>Hello</p>' ), array( 'class="wp-block-group is-new"', '<p>Hello there</p>' ), self::CSS_GROUP ),
				'"css"',
			),
			'Group whose attributes changed'              => array(
				self::CSS_GROUP,
				str_replace( array( 'color: blue;', '<p>Hello</p>' ), array( 'color: green;', '<p>Hello there</p>' ), self::CSS_GROUP ),
				'"css"',
			),
			'unchanged block with an unclosed SCRIPT'     => array(
				$unclosed . "\n\n" . self::PARAGRAPH,
				$unclosed . "\n\n" . '<!-- wp:paragraph --><p>alert(1)</p><!-- /wp:paragraph -->',
				'<script>',
			),
			'Group whose inner block is edited'           => array(
				self::CSS_GROUP,
				str_replace( '<p>Hello</p>', '<p>Hello <em>world</em></p>', self::CSS_GROUP ),
				'"css"',
			),
			'own STYLE of a layout block whose inner block is edited' => array(
				self::LAYOUT_BLOCK,
				str_replace( '>Column<', '>Column, edited<', self::LAYOUT_BLOCK ),
				'<style>',
			),
			'unchanged inner block of an edited Group'    => array( $group, str_replace( self::PARAGRAPH, self::PARAGRAPH_EDITED, $group ), '<script>' ),
			'unchanged block moved into an attribute value' => array(
				$text_block,
				'<!-- wp:paragraph --><p><a href="https://example.com" title="' . $text_block . '">link</a></p><!-- /wp:paragraph -->',
				'onmouseover',
			),
			'unchanged block moved into a TEXTAREA'       => array(
				self::HTML_BLOCK,
				'<!-- wp:paragraph --><p><textarea>' . self::HTML_BLOCK . '</textarea></p><!-- /wp:paragraph -->',
				'<script>',
			),
		);
	}

	/**
	 * Each stored block is used once, so a block can't be copied to new places.
	 *
	 * @dataProvider data_should_keep_stored_markup_only_once
	 *
	 * @link https://github.com/WordPress/gutenberg/pull/76650#issuecomment-4114389108
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 * @param string $needle  Markup that should be kept once.
	 */
	public function test_should_keep_stored_markup_only_once( $stored, $updated, $needle ) {
		$this->assertSame( 1, substr_count( $this->save_over( $stored, $updated ), $needle ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_keep_stored_markup_only_once() {
		$group = '<!-- wp:group --><div class="wp-block-group">' . self::CSS_PARAGRAPH . '</div><!-- /wp:group -->';

		// Another Group with the same element around the inner block.
		$box = '<!-- wp:group {"className":"box"} --><div class="wp-block-group">' . self::CSS_PARAGRAPH . '</div><!-- /wp:group -->';

		return array(
			'Custom HTML block'                     => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, '<script>' ),
			'block with custom CSS'                 => array( self::CSS_PARAGRAPH, self::CSS_PARAGRAPH . "\n\n" . self::CSS_PARAGRAPH, '"css"' ),
			'Group'                                 => array( self::CSS_GROUP, self::CSS_GROUP . "\n\n" . self::CSS_GROUP, '"css"' ),
			'inner block of a parent kept whole'    => array( $group, $group . "\n\n" . $box, '"css"' ),
			'parent of an inner block kept whole'   => array( $group, $box . "\n\n" . $group, '"css"' ),
			// Only the copy after the stored Custom HTML block can be kept.
			'block with copies moved after another' => array( self::CSS_PARAGRAPH . "\n\n" . self::CSS_PARAGRAPH . "\n\n" . self::HTML_BLOCK . "\n\n" . self::CSS_PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::CSS_PARAGRAPH . "\n\n" . self::CSS_PARAGRAPH . "\n\n" . self::CSS_PARAGRAPH, '"css"' ),
		);
	}

	/**
	 * A site administrator on multisite has neither `unfiltered_html` nor `edit_css`.
	 *
	 * @dataProvider data_should_keep_unchanged_block_when_site_administrator_edits
	 *
	 * @ticket 43338
	 * @ticket 65603
	 * @group ms-required
	 *
	 * @param string $block Block markup that the save filters would change.
	 */
	public function test_should_keep_unchanged_block_when_site_administrator_edits( $block ) {
		$updated = $block . "\n\n" . self::PARAGRAPH_EDITED;

		$this->assertSame( $updated, $this->save_over( $block . "\n\n" . self::PARAGRAPH, $updated, 'administrator' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_keep_unchanged_block_when_site_administrator_edits() {
		return array(
			'iframe (#43338)'     => array( '<!-- wp:html --><iframe src="https://www.meetup.com/example/events/embed" width="600" height="400"></iframe><!-- /wp:html -->' ),
			'custom CSS (#65603)' => array( '<!-- wp:paragraph {"style":{"css":"letter-spacing: 0.1em;"}} --><p>Styled</p><!-- /wp:paragraph -->' ),
		);
	}

	/**
	 * The editor and the REST API serialize blocks again on save. A block
	 * stored with other bytes still counts as unchanged, and the stored
	 * bytes are put back, not the submitted ones.
	 */
	public function test_should_put_back_stored_bytes_of_block_serialized_differently() {
		$stored    = '<!-- wp:paragraph {"style":{"css":"color: red; & a { color: blue; }"}} --><p>Styled</p><!-- /wp:paragraph -->';
		$submitted = '<!-- wp:core/paragraph {"style":{"css":"color: red; \u0026 a { color: blue; }"}}   --><p>Styled</p><!-- /wp:core/paragraph -->';

		$saved = $this->save_over( $stored . "\n\n" . self::PARAGRAPH, $submitted . "\n\n" . self::PARAGRAPH_EDITED );

		$this->assertSame( $stored . "\n\n" . self::PARAGRAPH_EDITED, $saved );
	}

	/**
	 * Real-time collaboration: an Admin's HTML block stays untouched while a
	 * Contributor adds their own. The Contributor saves.
	 *
	 * @link https://github.com/WordPress/gutenberg/issues/75726#issuecomment-4012250774
	 */
	public function test_should_keep_untouched_blocks_and_filter_new_ones_in_one_save() {
		$admin       = '<!-- wp:html --><script>console.log( "from the admin" );</script><!-- /wp:html -->';
		$contributor = '<!-- wp:html --><script>console.log( "from the contributor" );</script><!-- /wp:html -->';
		$post_id     = $this->create_trusted_post( $admin . "\n\n" . self::PARAGRAPH, array( 'post_status' => 'draft' ) );

		$saved = $this->update_as( 'contributor', $post_id, array( 'post_content' => $admin . "\n\n" . self::PARAGRAPH_EDITED . "\n\n" . $contributor ) );

		$this->assertStringContainsString( $admin, $saved, 'The untouched block should be kept.' );
		$this->assertStringNotContainsString( 'from the contributor" );</script>', $saved, 'The new block should be filtered.' );
	}

	/**
	 * A site can turn this off, for example after defining `DISALLOW_UNFILTERED_HTML`.
	 */
	public function test_should_filter_stored_markup_when_turned_off() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );
		$calls   = array();
		add_filter(
			'wp_should_preserve_unchanged_blocks',
			static function ( $preserve, $id ) use ( &$calls ) {
				$calls[] = array( $preserve, $id );
				return false;
			},
			10,
			2
		);

		$saved = $this->update_as( 'author', $post_id, array( 'post_content' => self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ) );

		$this->assertSame( array( true, $post_id ), $calls[0] ?? null, 'The filter should get the default value and the post ID.' );
		$this->assertStringNotContainsString( '<script>', $saved, 'The stored markup should be filtered.' );
	}

	/**
	 * A kept block is put back as stored. It went through the save filters when it
	 * was stored, so callbacks that a plugin or theme adds don't change it on later
	 * saves. They still change everything else.
	 *
	 * @dataProvider data_should_run_other_save_callbacks_on_whole_content
	 *
	 * @param string $hook_name Filter hook.
	 * @param int    $priority  Priority of the callback.
	 */
	public function test_should_keep_unchanged_blocks_as_stored_with_other_save_callbacks( $hook_name, $priority ) {
		$label   = '<!-- wp:paragraph --><p>Old label</p><!-- /wp:paragraph -->';
		$post_id = $this->create_trusted_post( $label . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );
		add_filter(
			$hook_name,
			static function ( $content ) {
				return str_replace( array( 'Old label', 'Hello there' ), array( 'Current label', 'Hello again' ), $content );
			},
			$priority
		);

		$saved = $this->update_as( 'author', $post_id, array( 'post_content' => $label . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ) );

		$this->assertStringContainsString( 'Old label', $saved, 'The unchanged block should be kept as stored.' );
		$this->assertStringContainsString( '<script>', $saved, 'The unchanged block should be kept.' );
		$this->assertStringContainsString( 'Hello again', $saved, 'The callback should change the edited block.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_run_other_save_callbacks_on_whole_content() {
		return array(
			'before KSES'      => array( 'content_save_pre', 9 ),
			'after KSES'       => array( 'content_save_pre', 11 ),
			'pre_post_content' => array( 'pre_post_content', 10 ),
		);
	}

	public function test_should_filter_new_post() {
		$this->act_as( 'author' );

		$post_id = self::factory()->post->create( array( 'post_content' => self::HTML_BLOCK ) );

		$this->assertStringNotContainsString( '<script>', get_post( $post_id )->post_content );
	}

	public function test_should_keep_blocks_when_only_other_fields_change() {
		$stored  = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH;
		$post_id = $this->create_trusted_post( $stored );

		$this->assertSame( $stored, $this->update_as( 'author', $post_id, array( 'post_title' => 'New title' ) ) );
	}

	/**
	 * Scheduled posts lost iframes when KSES ran without a logged in user.
	 * Updates that run without a user, like cron jobs, should keep blocks too.
	 *
	 * @ticket 22944
	 */
	public function test_should_keep_blocks_when_status_changes_without_a_user() {
		$iframe  = '<!-- wp:html --><iframe src="https://www.youtube.com/embed/example" width="560" height="315"></iframe><!-- /wp:html -->';
		$post_id = $this->create_trusted_post( $iframe, array( 'post_status' => 'draft' ) );

		wp_set_current_user( 0 );
		kses_init();
		$this->assertTrue( (bool) has_filter( 'content_save_pre', 'wp_filter_post_kses' ), 'KSES should run without a user.' );

		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);

		$this->assertSame( $iframe, get_post( $post_id )->post_content, 'The iframe should be kept.' );
	}

	/**
	 * The block parser reads everything after a closer without an opener as HTML,
	 * so the custom CSS of the last block was never used.
	 */
	public function test_should_filter_block_that_block_parser_reads_as_html() {
		$stored = self::PARAGRAPH . "\n\n<!-- /wp:group -->\n\n" . self::CSS_PARAGRAPH;
		$saved  = $this->save_over( $stored, self::PARAGRAPH_EDITED . "\n\n" . self::CSS_PARAGRAPH );

		$this->assertStringNotContainsString( 'color: red', $saved );
	}

	/**
	 * Markup that browsers did not run in the stored post should not run after the save.
	 *
	 * @dataProvider data_should_filter_block_that_browsers_did_not_run
	 *
	 * @param string $before HTML that the trusted user put before the block.
	 * @param string $after  HTML that the trusted user put after the block.
	 */
	public function test_should_filter_block_that_browsers_did_not_run( $before, $after ) {
		$stored = "<!-- wp:html -->{$before}<!-- /wp:html -->\n\n" . self::HTML_BLOCK . "\n\n<!-- wp:html -->{$after}<!-- /wp:html -->";

		$this->assertStringNotContainsString( '<script>', $this->save_over( $stored, self::HTML_BLOCK ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_block_that_browsers_did_not_run() {
		return array(
			'inside TEXTAREA'                         => array( '<textarea>', '</textarea>' ),
			'inside an attribute'                     => array( "<div title='", "'></div>" ),
			'inside TEMPLATE'                         => array( '<template>', '</template>' ),
			'inside NOSCRIPT'                         => array( '<noscript>', '</noscript>' ),
			'inside MathML'                           => array( '<math>', '</math>' ),
			'after PLAINTEXT'                         => array( '<plaintext>', '' ),
			// Browsers read NOSCRIPT as text up to its closer, even past the DIV closer.
			'inside NOSCRIPT that ends late'          => array( '<div><noscript></div>', '</noscript>' ),
			// Browsers end NOSCRIPT inside the attribute, so the TEXTAREA is real.
			'after a NOSCRIPT closer in an attribute' => array( '<noscript><p title="</noscript><textarea>"></noscript>', '</textarea>' ),
			'after a NOSCRIPT closer in an attribute, with the TEXTAREA left open' => array( '<noscript><p title="</noscript><textarea>"></noscript>', '' ),
			'after a NOSCRIPT closer in an IMG'       => array( '<noscript><img alt="</noscript><textarea>"></noscript>', '</textarea>' ),
			// Inside SVG, STYLE holds markup, and the B tag leaves SVG.
			'after a NOSCRIPT closer in an attribute, after SVG STYLE' => array( '<svg><style><b><noscript><img alt="</noscript><textarea>"></noscript></b></style></svg>', '</textarea>' ),
		);
	}

	/**
	 * Inside SVG, a STYLE element holds markup instead of CSS. So a kept block
	 * must not leave SVG open for the blocks after it.
	 */
	public function test_should_filter_block_that_leaves_svg_open() {
		$style = '<!-- wp:html --><style>p::after { content: "<img src=x onerror=alert(1)>"; }</style><!-- /wp:html -->';
		$svg   = '<!-- wp:html --><svg><!-- /wp:html -->';
		$saved = $this->save_over( $style . "\n\n" . $svg, $svg . "\n\n" . $style );

		$this->assertNotContains( 'IMG', $this->get_tags( $saved ) );
	}

	/**
	 * Markup around SVG and MathML can change where these elements end, and then
	 * what the markup inside them means. So blocks with SVG or MathML are not kept.
	 *
	 * @dataProvider data_should_filter_block_with_svg_or_mathml
	 *
	 * @param string $markup SVG or MathML markup.
	 */
	public function test_should_filter_block_with_svg_or_mathml( $markup ) {
		$block = "<!-- wp:html -->{$markup}<script>console.log(\"approved\");</script><!-- /wp:html -->";

		$this->assertStringNotContainsString( '<script>', $this->save_over( $block . "\n\n" . self::PARAGRAPH, $block . "\n\n" . self::PARAGRAPH_EDITED ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_block_with_svg_or_mathml() {
		return array(
			'SVG'    => array( '<svg viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"></circle></svg>' ),
			'MathML' => array( '<math><mi>x</mi></math>' ),
		);
	}

	/**
	 * A block is kept only where it starts and ends outside of any element in the
	 * stored post. Then the markup around it can't change what it does, like a
	 * disabled FIELDSET that disables its fields, or a FORM that its fields belong to.
	 *
	 * @dataProvider data_should_filter_block_that_starts_inside_an_element_in_stored_post
	 *
	 * @param string $stored Content saved by the trusted user.
	 */
	public function test_should_filter_block_that_starts_inside_an_element_in_stored_post( $stored ) {
		$stored .= "\n\n" . self::PARAGRAPH;
		$saved   = $this->save_over( $stored, str_replace( self::PARAGRAPH, self::PARAGRAPH_EDITED, $stored ) );

		$this->assertStringNotContainsString( '<script>', $saved );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_block_that_starts_inside_an_element_in_stored_post() {
		$around = static function ( $before, $after ) {
			return "<!-- wp:html -->{$before}<!-- /wp:html -->\n\n" . self::HTML_BLOCK . "\n\n<!-- wp:html -->{$after}<!-- /wp:html -->";
		};

		$data = array(
			'block inside HTML outside of blocks'          => array( '<div class="note">' . "\n\n" . self::HTML_BLOCK . "\n\n" . '</div>' ),
			'block inside an element another block opens'  => array( $around( '<div class="note">', '</div>' ) ),
			'block inside a FORM another block opens'      => array( $around( '<form action="https://example.com/a">', '</form>' ) ),
			// A FORM stays open after the DIV closes it, so the fields after it still belong to the form.
			'block after a FORM that stays open'           => array( $around( '<div><form action="https://example.com/a"></div>', '</form>' ) ),
			'block inside a disabled FIELDSET'             => array( $around( '<fieldset disabled>', '</fieldset>' ) ),
			// A FORM closer inside TEMPLATE doesn't close the open FORM.
			'block after a FORM closer inside TEMPLATE'    => array( $around( '<div><form action="https://example.com/a"><template></form></template></div>', '</form>' ) ),
			// Browsers read the DIV as text, but the HTML Processor reads it as markup that closes the paragraph.
			'paragraph that only seems closed in NOSCRIPT' => array( $around( '<p hidden><noscript><div></div></noscript>', '</p>' ) ),
			'block right after a lone <'                   => array( '<!-- wp:html -->1 <<!-- /wp:html -->' . self::HTML_BLOCK ),
			'block that ends with a lone <'                => array( '<!-- wp:html --><script>console.log("approved");</script><<!-- /wp:html -->' ),
		);

		// A TABLE needs the HTML tree, which finds the open elements another way.
		$table = '<!-- wp:html --><table><tr><td>Cell</td></tr></table><!-- /wp:html -->';
		foreach ( $data as $name => list( $stored ) ) {
			$data[ "{$name}, in a post with a TABLE" ] = array( $table . "\n\n" . $stored );
		}

		return $data;
	}

	/**
	 * A block is kept only where it starts and ends outside of any element after
	 * the save too. Otherwise markup that never ran in the stored post could run.
	 *
	 * @dataProvider data_should_filter_block_that_ends_up_inside_an_element
	 *
	 * @param string $before HTML that the Author puts in a block before the unchanged block.
	 * @param string $after  HTML that the Author puts in a block after the unchanged block.
	 * @param string $last   Block that the Author edits or adds at the end.
	 */
	public function test_should_filter_block_that_ends_up_inside_an_element( $before, $after, $last ) {
		// Authors can't add a FORM by default, but a site can allow it.
		add_filter(
			'wp_kses_allowed_html',
			static function ( $tags, $context ) {
				if ( 'post' === $context ) {
					$tags['form'] = array( 'action' => true );
				}
				return $tags;
			},
			10,
			2
		);

		$stored  = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH;
		$updated = "<!-- wp:html -->{$before}<!-- /wp:html -->\n\n" . self::HTML_BLOCK . "\n\n<!-- wp:html -->{$after}<!-- /wp:html -->\n\n" . $last;

		$this->assertStringNotContainsString( '<script>', $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_block_that_ends_up_inside_an_element() {
		$data = array(
			'element'                   => array( '<div class="note">', '</div>', self::PARAGRAPH_EDITED ),
			'MathML'                    => array( '<math>', '</math>', self::PARAGRAPH_EDITED ),
			'FORM that stays open'      => array( '<div><form action="https://example.com/b"></div>', '</form>', self::PARAGRAPH_EDITED ),
			'FORM with its own element' => array( '<form action="https://example.com/b">', '</form>', self::PARAGRAPH_EDITED ),
		);

		// A TABLE needs the HTML tree, which finds the open elements another way.
		foreach ( $data as $name => list( $before, $after ) ) {
			$data[ "{$name}, in a post with a TABLE" ] = array( $before, $after, '<!-- wp:html --><table><tr><td>Cell</td></tr></table><!-- /wp:html -->' );
		}

		return $data;
	}

	/**
	 * Block delimiters are not in the page that browsers get, and a block can render
	 * without some of its markup, like an Image block without an empty caption. So a
	 * `<` in text could turn the start of the next block into a tag. The editor saves
	 * it as `&lt;`, and nothing is kept when the text of either post has one.
	 *
	 * @dataProvider data_should_filter_blocks_in_post_with_less_than_sign_in_text
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_filter_blocks_in_post_with_less_than_sign_in_text( $stored, $updated ) {
		// The save filters escape a `<` in text. This one leaves it at the end of a Custom HTML block.
		add_filter(
			'content_save_pre',
			static function ( $content ) {
				return str_replace( '&lt;<!-- /wp:html -->', '<<!-- /wp:html -->', $content );
			},
			11
		);

		$saved = $this->save_over( $stored, $updated );

		$this->assertNotContains( 'SCRIPT', $this->get_tags( do_blocks( $saved ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_blocks_in_post_with_less_than_sign_in_text() {
		$text  = '<!-- wp:html -->script>console.log("approved")</script><!-- /wp:html -->';
		$image = '<!-- wp:image --><img src="https://example.com/a.jpg" alt=""><<figcaption></figcaption><!-- /wp:image -->';

		return array(
			'block right after a lone < that the Author added' => array( $text . "\n\n" . self::PARAGRAPH, '<!-- wp:html -->1 &lt;<!-- /wp:html -->' . $text . "\n\n" . self::PARAGRAPH_EDITED ),
			'block after an Image without its empty caption' => array( $image . "\n\n" . self::PARAGRAPH . "\n\n" . $text, $image . $text ),
			'block in a post with < in text' => array( '<!-- wp:html --><p>1 < 2</p><!-- /wp:html -->' . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, '<!-- wp:html --><p>1 < 2</p><!-- /wp:html -->' . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ),
		);
	}

	/**
	 * KSES filters could change the blocks around a kept block, so that it ends up
	 * inside another block. The other block could then change how it renders.
	 */
	public function test_should_filter_block_that_ends_up_inside_another_block() {
		add_filter(
			'pre_kses',
			static function ( $content ) {
				return preg_replace( '#<!-- /wp:group -->(<!-- wp:wp-unchanged-[^>]+-->)<!-- wp:group -->#', '$1', $content );
			}
		);

		$box   = '<!-- wp:group --> <!-- /wp:group -->';
		$saved = $this->save_over( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, $box . self::HTML_BLOCK . $box . "\n\n" . self::PARAGRAPH_EDITED );

		$this->assertStringContainsString( '<!-- wp:group --> ', $saved, 'The filter should have joined the boxes.' );
		$this->assertStringNotContainsString( '<script>', $saved );
	}

	/**
	 * Browsers find an element by its ID in the whole page, and use the first one.
	 * The Author could add an element with the same ID before the block.
	 *
	 * @dataProvider data_should_filter_block_with_attribute_pointing_to_another_element
	 *
	 * @param string $markup Markup with an attribute that points to an element by its ID.
	 */
	public function test_should_filter_block_with_attribute_pointing_to_another_element( $markup ) {
		$block = "<!-- wp:html -->{$markup}<script>console.log(\"approved\");</script><!-- /wp:html -->";

		$this->assertStringNotContainsString( '<script>', $this->save_over( $block . "\n\n" . self::PARAGRAPH, $block . "\n\n" . self::PARAGRAPH_EDITED ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_block_with_attribute_pointing_to_another_element() {
		return array(
			'commandfor'    => array( '<button commandfor="dialog" command="show-modal">Open</button>' ),
			'for'           => array( '<label for="email">Email</label>' ),
			'form'          => array( '<button form="signup">Join</button>' ),
			'headers'       => array( '<table><tr><td headers="name">Ann</td></tr></table>' ),
			'interestfor'   => array( '<a href="/help" interestfor="tip">Help</a>' ),
			'itemref'       => array( '<div itemscope itemref="author"></div>' ),
			'list'          => array( '<input list="sizes">' ),
			'popovertarget' => array( '<button popovertarget="menu">Menu</button>' ),
			'usemap'        => array( '<img src="map.png" usemap="#areas" alt="Map">' ),
		);
	}

	/**
	 * Shortcodes, the More tag, and page breaks change the content as text when it
	 * renders, without regard to blocks and HTML. Any square bracket in either post
	 * could be part of a shortcode.
	 *
	 * @dataProvider data_should_filter_blocks_that_text_changes_could_cut
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_filter_blocks_that_text_changes_could_cut( $stored, $updated ) {
		$this->assertStringNotContainsString( '<script>', $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_blocks_that_text_changes_could_cut() {
		$script = static function ( $code ) {
			return "<!-- wp:html --><script>{$code}</script><!-- /wp:html -->";
		};
		$edited = static function ( $block ) {
			return array( $block . "\n\n" . self::PARAGRAPH, $block . "\n\n" . self::PARAGRAPH_EDITED );
		};
		$html   = static function ( $text ) {
			return "<!-- wp:html -->{$text}<!-- /wp:html -->";
		};
		$hidden = '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} --><p>Hidden</p><!-- /wp:paragraph -->';
		$note   = static function ( $text ) {
			return '<!-- wp:paragraph {"note":"' . $text . '"} --><p>Note</p><!-- /wp:paragraph -->';
		};

		return array(
			'block with an opening square bracket' => $edited( $script( 'var a = "[";' ) ),
			'block with a closing square bracket'  => $edited( $script( 'var a = "]";' ) ),
			'square brackets in tags and comments' => $edited( '<!-- wp:html --><div data-config="[1, 2]"></div><!--[if IE]><p>Old browser</p><![endif]--><script>console.log("approved");</script><!-- /wp:html -->' ),
			'shortcode that the Author added'      => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, '<!-- wp:paragraph --><p>[gallery ids="</p><!-- /wp:paragraph -->' . "\n\n" . self::HTML_BLOCK ),
			'square bracket that the Author added' => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . '<!-- wp:paragraph --><p>See [1]</p><!-- /wp:paragraph -->' ),
			'More tag that the Author added'       => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, '<!-- wp:html --><!--more--><!-- /wp:html -->' . "\n\n" . self::HTML_BLOCK ),
			'page break that the Author added'     => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, '<!-- wp:html --><!--nextpage--><!-- /wp:html -->' . "\n\n" . self::HTML_BLOCK ),
			// The gallery shortcode doesn't render what it encloses.
			'shortcode that the Author removed'    => array( '<!-- wp:html -->[gallery]<!-- /wp:html -->' . "\n\n" . self::HTML_BLOCK . "\n\n" . '<!-- wp:html -->[/gallery]<!-- /wp:html -->', self::HTML_BLOCK ),
			'shortcode split by block delimiters'  => array( $html( '[gal' ) . $html( 'lery]' ) . "\n\n" . self::HTML_BLOCK . "\n\n" . $html( '[/gal' ) . $html( 'lery]' ), self::HTML_BLOCK ),
			'shortcode split by a hidden block'    => array( $html( '[gal' ) . $hidden . $html( 'lery]' ) . "\n\n" . self::HTML_BLOCK . "\n\n" . $html( '[/gal' ) . $hidden . $html( 'lery]' ), self::HTML_BLOCK ),
			'shortcode in a tag that was removed'  => array( $html( '<a href="#" title=[gallery]>Link</a>' ) . "\n\n" . self::HTML_BLOCK, self::HTML_BLOCK ),
			// A plugin can add a shortcode only when the page renders.
			'shortcode that is not registered yet' => array( $html( '[acme_private]' ) . "\n\n" . self::HTML_BLOCK . "\n\n" . $html( '[/acme_private]' ), self::HTML_BLOCK ),
			'More tag that the Author removed'     => array( '<!-- wp:html --><!--more--><!-- /wp:html -->' . "\n\n" . self::HTML_BLOCK, self::HTML_BLOCK ),
			'page break that the Author removed'   => array( '<!-- wp:html --><!--nextpage--><!-- /wp:html -->' . "\n\n" . self::HTML_BLOCK, self::HTML_BLOCK ),
			// The More tag and page breaks split the content before blocks render.
			'More tag in block attributes'         => array( $note( '<!--more' ) . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ),
		);
	}

	/**
	 * The save filters escape the More tag in block attributes. Nothing is kept with
	 * a filter that leaves one in the saved content.
	 */
	public function test_should_filter_blocks_when_saved_block_attributes_have_more_tag() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );

		add_filter(
			'content_save_pre',
			static function ( $content ) {
				return $content . wp_slash( "\n\n" . '<!-- wp:paragraph {"note":"<!--more"} --><p>Note</p><!-- /wp:paragraph -->' );
			},
			11
		);

		$saved = $this->update_as( 'author', $post_id, array( 'post_content' => self::HTML_BLOCK . "\n\n" . self::PARAGRAPH . "\n\n" . self::PARAGRAPH_EDITED ) );

		$this->assertStringContainsString( '{"note":"<!--more"}', $saved, 'The filter should have added the More tag.' );
		$this->assertStringNotContainsString( '<script>', $saved );
	}

	/**
	 * The first BASE element sets the base URL for every link and script on the page.
	 * When the Author removes or moves one, a kept script could load from another host.
	 *
	 * @dataProvider data_should_filter_blocks_in_post_with_base_element
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_filter_blocks_in_post_with_base_element( $stored, $updated ) {
		$this->assertStringNotContainsString( '<script', $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_blocks_in_post_with_base_element() {
		$first  = '<!-- wp:html --><BASE HREF="https://example.com/"><!-- /wp:html -->';
		$second = '<!-- wp:html --><base href="https://example.org/"><!-- /wp:html -->';
		$script = '<!-- wp:html --><script src="widget.js"></script><!-- /wp:html -->';

		return array(
			'BASE element that the Author removed' => array( $first . "\n\n" . $second . "\n\n" . $script . "\n\n" . self::PARAGRAPH, $second . "\n\n" . $script . "\n\n" . self::PARAGRAPH_EDITED ),
			'BASE element that the Author moved'   => array( $script . "\n\n" . $first . "\n\n" . self::PARAGRAPH, $first . "\n\n" . $script . "\n\n" . self::PARAGRAPH_EDITED ),
		);
	}

	/**
	 * Blocks are kept only in posts made entirely of blocks. Otherwise the whole post
	 * is filtered like before, also when the HTML outside of blocks is the same.
	 *
	 * @dataProvider data_should_filter_blocks_in_post_with_html_outside_of_blocks
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_filter_blocks_in_post_with_html_outside_of_blocks( $stored, $updated ) {
		$this->assertStringNotContainsString( '<script>', $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_blocks_in_post_with_html_outside_of_blocks() {
		$blocks  = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH;
		$edited  = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED;
		$classic = '<p>Classic</p>';

		return array(
			'Classic HTML before the blocks'           => array( "{$classic}\n\n{$blocks}", "{$classic}\n\n{$edited}" ),
			'Classic HTML between the blocks'          => array( self::HTML_BLOCK . "\n\n{$classic}\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n{$classic}\n\n" . self::PARAGRAPH_EDITED ),
			'Classic HTML after the blocks'            => array( "{$blocks}\n\n{$classic}", "{$edited}\n\n{$classic}" ),
			'Classic HTML that the Author added'       => array( $blocks, "{$edited}\n\n{$classic}" ),
			'Classic HTML that the Author removed'     => array( "{$classic}\n\n{$blocks}", $edited ),
			'block name that the parser reads as HTML' => array( "<!-- wp:core/4-invalid /-->\n\n{$blocks}", "<!-- wp:core/4-invalid /-->\n\n{$edited}" ),
			'block without a closer'                   => array( "{$blocks}\n\n<!-- wp:paragraph --><p>Open</p>", "{$edited}\n\n<!-- wp:paragraph --><p>Open</p>" ),
			'block opener at the end'                  => array( "{$blocks}\n\n<!-- wp:group -->", "{$edited}\n\n<!-- wp:group -->" ),
		);
	}

	/**
	 * Only top-level blocks are kept, and only when they were top-level blocks in the
	 * stored post. A parent block can change how its inner blocks render, or not
	 * render them at all.
	 *
	 * @dataProvider data_should_filter_only_block_moved_out_of_its_parent
	 *
	 * @param string $opener Opening delimiter of the parent block, with its own HTML.
	 * @param string $closer Own HTML and closing delimiter of the parent block.
	 */
	public function test_should_filter_only_block_copied_out_of_its_parent( $opener, $closer ) {
		$parent = $opener . self::HTML_BLOCK . $closer;
		$saved  = $this->save_over(
			$parent . "\n\n" . self::CSS_PARAGRAPH,
			$parent . "\n\n" . self::HTML_BLOCK . "\n\n" . self::CSS_PARAGRAPH
		);

		$this->assertSame( 1, substr_count( $saved, '<script>' ), 'Only the unchanged parent should keep its script.' );
		$this->assertStringContainsString( '"css"', $saved, 'The other unchanged block should be kept.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_only_block_moved_out_of_its_parent() {
		return array(
			'Group'        => array( '<!-- wp:group --><div class="wp-block-group">', '</div><!-- /wp:group -->' ),
			'hidden Group' => array( '<!-- wp:group {"metadata":{"blockVisibility":false}} --><div class="wp-block-group">', '</div><!-- /wp:group -->' ),
		);
	}

	/**
	 * A block can render other HTML than it has, like a dynamic block, or nothing, like
	 * a hidden block. So every block in both posts must close what it opens. Otherwise
	 * a block that browsers didn't run in the stored post could run after a save.
	 *
	 * @dataProvider data_should_filter_blocks_in_post_with_block_that_does_not_close_what_it_opens
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_filter_blocks_in_post_with_block_that_does_not_close_what_it_opens( $stored, $updated ) {
		$this->assertStringNotContainsString( '<script>', $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_blocks_in_post_with_block_that_does_not_close_what_it_opens() {
		$json   = '<!-- wp:html --><script type="application/json"><!-- /wp:html -->';
		$closer = '</script><!-- /wp:html -->';
		$hidden = '<!-- wp:html {"metadata":{"blockVisibility":false}} -->';

		$data = array(
			'block after a block that renders nothing' => array( $json . "\n\n<!-- wp:button --><a></a></script><!-- /wp:button -->\n\n" . self::HTML_BLOCK, self::HTML_BLOCK ),
			'block after a hidden block'               => array( $json . "\n\n{$hidden}{$closer}\n\n" . self::HTML_BLOCK, self::HTML_BLOCK ),
			'block after a Group with a hidden block'  => array( '<!-- wp:group --><div class="wp-block-group">' . $json . $hidden . $closer . '</div><!-- /wp:group -->' . "\n\n" . self::HTML_BLOCK, self::HTML_BLOCK ),
			'block before a block that leaves an element open' => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . '<!-- wp:html --><div class="note"><!-- /wp:html -->' ),
			'block after an element that a hidden block closes' => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, '<!-- wp:html --><div class="note"><!-- /wp:html -->' . "\n\n{$hidden}</div><!-- /wp:html -->\n\n" . self::HTML_BLOCK ),
			'block after a FORM that a hidden block closes' => array( '<!-- wp:html --><div><form action="https://example.com/a"></div><!-- /wp:html -->' . "\n\n{$hidden}</form><!-- /wp:html -->\n\n" . self::HTML_BLOCK, self::HTML_BLOCK ),
			'block before a block that leaves a FORM open after SVG' => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH . "\n\n" . '<!-- wp:html --><svg></svg><div><form action="https://example.com/a"></div><!-- /wp:html -->', self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED . "\n\n" . '<!-- wp:html --><svg></svg><div><form action="https://example.com/a"></div><!-- /wp:html -->' ),
		);

		// A TABLE needs the HTML tree, which finds the open elements another way.
		$table = '<!-- wp:html --><table><tr><td>Cell</td></tr></table><!-- /wp:html -->' . "\n\n";
		foreach ( $data as $name => list( $stored, $updated ) ) {
			$data[ "{$name}, in a post with a TABLE" ] = array( $table . $stored, $table . $updated );
		}

		return $data;
	}

	/**
	 * Before a FORM tag, a TEMPLATE, SVG, or MathML closer could close another of these
	 * elements, so it is not known which FORM is open after it.
	 */
	public function test_should_filter_block_after_form_closer_inside_template_with_other_closers() {
		$form  = '<!-- wp:html --><form onsubmit="alert(1)"><button>Go</button></form><!-- /wp:html -->';
		$saved = $this->save_over( '<!-- wp:html --><div><form><template></svg></form></template></div><!-- /wp:html -->' . "\n\n" . $form, $form );

		$this->assertStringNotContainsString( 'onsubmit', $saved );
	}

	/**
	 * Blocks that render on the server, like Post Title or a synced pattern, add HTML
	 * that is treated as a sanitized black box. So they don't stop other blocks from
	 * being kept, whether the trusted user or the Author added them. The same goes for
	 * blocks from plugins, block types that are not registered, embeds, and bindings.
	 *
	 * @dataProvider data_should_keep_blocks_in_post_with_block_that_renders_on_server
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_keep_blocks_in_post_with_block_that_renders_on_server( $stored, $updated ) {
		register_block_type(
			'acme/greeting',
			array(
				'render_callback' => static function () {
					return '<p>Hello</p>';
				},
			)
		);

		$this->assertStringContainsString( '<script>', $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_keep_blocks_in_post_with_block_that_renders_on_server() {
		$blocks = array(
			'Post Title'                        => '<!-- wp:post-title /-->',
			'synced pattern'                    => '<!-- wp:block {"ref":123} /-->',
			'pattern'                           => '<!-- wp:pattern {"slug":"acme/hero"} /-->',
			'Post Content'                      => '<!-- wp:query --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-content /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			'block from a plugin'               => '<!-- wp:acme/greeting /-->',
			'block type that is not registered' => '<!-- wp:acme/unknown --><div class="acme-unknown">Note</div><!-- /wp:acme/unknown -->',
			'Cover'                             => '<!-- wp:cover --><div class="wp-block-cover"><div class="wp-block-cover__inner-container">' . self::PARAGRAPH . '</div></div><!-- /wp:cover -->',
			'Embed'                             => '<!-- wp:embed {"url":"https://example.com/video"} --><figure class="wp-block-embed"><div class="wp-block-embed__wrapper">' . "\nhttps://example.com/video\n" . '</div></figure><!-- /wp:embed -->',
			'URL that becomes an embed'         => '<!-- wp:paragraph --><p>https://example.com/post</p><!-- /wp:paragraph -->',
			'block with bindings'               => '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"note"}}}}} --><p></p><!-- /wp:paragraph -->',
		);

		$data = array();
		foreach ( $blocks as $name => $block ) {
			$data[ "{$name} in the stored post" ]    = array( $block . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, $block . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED );
			$data[ "{$name} that the Author added" ] = array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED . "\n\n" . $block );
		}

		return $data;
	}

	/**
	 * A KSES filter could copy the placeholder. The block must not be put back then.
	 */
	public function test_should_filter_unchanged_block_when_placeholder_comes_through_twice() {
		add_filter(
			'pre_kses',
			static function ( $content ) {
				return preg_replace( '#<!-- wp:wp-unchanged-[^>]+-->#', '$0$0', $content );
			}
		);

		$this->assertStringNotContainsString( '<script>', $this->save_over( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ) );
	}

	/**
	 * A KSES filter could remove or change the placeholder. The block must not be lost then.
	 *
	 * @dataProvider data_should_filter_unchanged_block_when_placeholder_is_lost
	 *
	 * @param string $replacement Replacement for the placeholder.
	 */
	public function test_should_filter_unchanged_block_when_placeholder_is_lost( $replacement ) {
		add_filter(
			'pre_kses',
			static function ( $content ) use ( $replacement ) {
				return preg_replace( '#(<!-- wp:wp-unchanged-[^>]+/b)0 /-->#', $replacement, $content );
			}
		);

		$saved = $this->save_over( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED );

		$this->assertSame( '<!-- wp:html --><!-- /wp:html -->' . "\n\n" . self::PARAGRAPH_EDITED, $saved );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_unchanged_block_when_placeholder_is_lost() {
		return array(
			'removed'             => array( '' ),
			'with another number' => array( '${1}7 /-->' ),
		);
	}

	/**
	 * The open elements are found from tags alone where that gives the same result
	 * as browsers, and from the HTML tree otherwise.
	 *
	 * @dataProvider data_should_find_places_outside_of_elements
	 *
	 * @covers ::wp_get_offsets_in_plain_html
	 *
	 * @param string $html     HTML with `|` at the place to check.
	 * @param bool   $expected Whether the place is outside of any element.
	 */
	public function test_should_find_places_outside_of_elements( $html, $expected ) {
		$offset = strpos( $html, '|' );
		$plain  = wp_get_offsets_in_plain_html( str_replace( '|', '', $html ), array( $offset ) );

		$this->assertSame( $expected, $plain[ $offset ][1] ?? null );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_find_places_outside_of_elements() {
		return array(
			'after closed elements'                      => array( '<div><p>Text</p></div>|', true ),
			'inside an element'                          => array( '<div>|</div>', false ),
			'right after a lone <'                       => array( 'a <|b', null ),
			'after a < in text'                          => array( '<p>1 < 2</p>|', null ),
			'after an escaped < in text'                 => array( '<p>1 &lt; 2</p>|', true ),
			'after a < in a script'                      => array( '<script>1 < 2</script>|', true ),
			'after a < in an attribute'                  => array( '<p title="1 < 2">Text</p>|', true ),
			'after a < in a comment'                     => array( '<!-- 1 < 2 -->|', true ),
			'paragraph closed by a DIV'                  => array( '<p hidden><div></div>|', true ),
			'heading closed by another heading'          => array( '<h2>A<h3>B</h3>|', true ),
			'list item closed by another'                => array( '<li>A<li>B</li>|', true ),
			'description closed by a term'               => array( '<dd>A<dt>B</dt>|', true ),
			'link closed by another link'                => array( '<a href="/a">A<a href="/b">B</a>|', true ),
			'button closed by another button'            => array( '<button>A<button>B</button>|', true ),
			'option closed by another option'            => array( '<option>A<option>B</option>|', true ),
			'element closed by the closer of an element around it' => array( '<div><span></div>|', true ),
			'FORM that browsers ignore'                  => array( '<form action="/a"><form action="/b"></form>|', true ),
			'FORM that stays open'                       => array( '<div><form action="/a"></div>|', false ),
			'FORM closer after TEMPLATE and SVG closers' => array( '<div><form action="/a"><template></svg></form></template></div>|', false ),
			'image inside NOSCRIPT'                      => array( '<noscript><img src="pixel.gif" alt=""></noscript>|', true ),
			'markup inside NOSCRIPT'                     => array( '<noscript><p></noscript>|', null ),
			// The B element would open again around the next text.
			'formatting element left in the list'        => array( '<p><b>A</p>|<p>B</p>', null ),
			'TABLE'                                      => array( '<table><tr><td>Cell</td></tr></table>|', true ),
			'inside a TABLE'                             => array( '<table><tr><td>|</td></tr></table>', false ),
		);
	}

	/**
	 * Each place keeps a hash of the open elements, not the whole list, so deeply
	 * nested blocks don't use memory for a long list at every place.
	 */
	public function test_should_describe_open_elements_with_fixed_size() {
		$html   = str_repeat( '<div>', 500 ) . '|' . str_repeat( '</div>', 500 );
		$offset = strpos( $html, '|' );
		$plain  = wp_get_offsets_in_plain_html( str_replace( '|', '', $html ), array( $offset ) );

		$this->assertSame( 32, strlen( $plain[ $offset ][2] ) );
	}

	/**
	 * KSES escapes the placeholder inside attribute values, and nothing is kept
	 * with a filter that leaves it there.
	 */
	public function test_should_filter_unchanged_block_when_placeholder_is_not_a_comment() {
		$text_block = '<!-- wp:paragraph --><p>x" onmouseover="alert(1)</p><!-- /wp:paragraph -->';

		add_filter(
			'content_save_pre',
			static function ( $content ) {
				return str_replace( array( '&lt;!--', '--&gt;' ), array( '<!--', '-->' ), $content );
			},
			11
		);

		$saved = $this->save_over(
			$text_block,
			'<!-- wp:paragraph --><p><a href="https://example.com" title="' . $text_block . '">link</a></p><!-- /wp:paragraph -->'
		);

		$this->assertStringNotContainsString( 'x" onmouseover', $saved );
	}

	/**
	 * @dataProvider data_should_keep_unchanged_blocks_in_rest_api_update
	 *
	 * @ticket 64771
	 * @group restapi
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content sent by the Author.
	 */
	public function test_should_keep_unchanged_blocks_in_rest_api_update( $stored, $updated ) {
		$post_id  = $this->create_trusted_post( $stored );
		$response = $this->rest_request_as_author( 'PUT', "/wp/v2/posts/{$post_id}", array( 'content' => $updated ) );

		$this->assertSame( 200, $response->get_status(), 'The update should succeed.' );
		$this->assertSame( $updated, get_post( $post_id )->post_content, 'The unchanged blocks should be kept.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_keep_unchanged_blocks_in_rest_api_update() {
		$hero  = '<!-- wp:group {"style":{"css":"background: linear-gradient(90deg, #fff, #eee); \u0026 h2 { letter-spacing: 0.05em; }"}} --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Welcome</h2><!-- /wp:heading --></div><!-- /wp:group -->';
		$embed = '<!-- wp:html --><iframe src="https://calendar.example.com/embed" width="800" height="600"></iframe><!-- /wp:html -->';

		return array(
			'Custom HTML block' => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ),
			'page designed by an admin, edited by an agent' => array( $hero . "\n\n" . self::PARAGRAPH . "\n\n" . $embed, $hero . "\n\n" . self::PARAGRAPH_EDITED . "\n\n" . $embed ),
		);
	}

	/**
	 * Content saved by PHP code, WP-CLI, or an import can encode block
	 * attributes differently than the editor does. The REST API serializes
	 * the blocks again for Block Hooks, so the bytes differ even when the
	 * Author sends the stored block back unchanged.
	 *
	 * @ticket 64771
	 * @group restapi
	 */
	public function test_should_keep_block_stored_with_another_json_encoding_in_rest_api_update() {
		$group    = '<!-- wp:group {"style":{"css":"color: blue; & p { color: red; }"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Styled</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$post_id  = $this->create_trusted_post( $group . "\n\n" . self::PARAGRAPH );
		$response = $this->rest_request_as_author( 'PUT', "/wp/v2/posts/{$post_id}", array( 'content' => $group . "\n\n" . self::PARAGRAPH_EDITED ) );

		$this->assertSame( 200, $response->get_status(), 'The update should succeed.' );
		$this->assertStringContainsString( 'color: blue;', get_post( $post_id )->post_content, 'The custom CSS should be kept.' );
	}

	/**
	 * Like unchanged meta in #57745, content that isn't sent should not change.
	 *
	 * @ticket 57745
	 * @group restapi
	 */
	public function test_should_keep_blocks_in_rest_api_update_without_content() {
		$html     = '<!-- wp:html --><iframe src="https://www.youtube.com/embed/example"></iframe><!-- /wp:html -->';
		$post_id  = $this->create_trusted_post( $html );
		$response = $this->rest_request_as_author( 'PUT', "/wp/v2/posts/{$post_id}", array( 'title' => 'New title' ) );

		$this->assertSame( 200, $response->get_status(), 'The update should succeed.' );
		$this->assertSame( $html, get_post( $post_id )->post_content, 'The content should not change.' );
	}

	/**
	 * @group restapi
	 */
	public function test_should_keep_unchanged_blocks_in_rest_api_autosave() {
		$post_id  = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );
		$updated  = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED;
		$response = $this->rest_request_as_author( 'POST', "/wp/v2/posts/{$post_id}/autosaves", array( 'content' => $updated ) );

		$this->assertSame( 200, $response->get_status(), 'The autosave should succeed.' );

		$autosave = wp_get_post_autosave( $post_id, self::$users['author'] );
		$this->assertInstanceOf( WP_Post::class, $autosave, 'An autosave should be saved.' );
		$this->assertSame( $updated, $autosave->post_content, 'The unchanged blocks should be kept.' );
	}

	/**
	 * The filter gets the ID of the post that the autosave belongs to.
	 *
	 * @group restapi
	 */
	public function test_should_pass_id_of_post_to_filter_for_autosave() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );
		$ids     = array();
		add_filter(
			'wp_should_preserve_unchanged_blocks',
			static function ( $preserve, $id ) use ( &$ids ) {
				$ids[] = $id;
				return $preserve;
			},
			10,
			2
		);

		$this->rest_request_as_author( 'POST', "/wp/v2/posts/{$post_id}/autosaves", array( 'content' => self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED ) );

		$this->assertSame( array( $post_id ), array_unique( $ids ) );
	}

	public function test_should_keep_unchanged_blocks_in_revision() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );
		$updated = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED;

		$this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$revisions = wp_get_post_revisions( $post_id );
		$latest    = reset( $revisions );

		$this->assertInstanceOf( WP_Post::class, $latest, 'A revision should be saved.' );
		$this->assertSame( $updated, $latest->post_content, 'The unchanged blocks should be kept.' );
	}

	/**
	 * A revision is compared with the post it belongs to, so it must not keep
	 * that markup once it becomes another kind of post.
	 */
	public function test_should_filter_markup_of_revision_turned_into_post() {
		$post_id     = $this->create_trusted_post( self::HTML_BLOCK, array( 'post_author' => self::$users['administrator'] ) );
		$revision_id = _wp_put_post_revision( get_post( $post_id ) );

		$saved = $this->update_as(
			'author',
			$revision_id,
			array(
				'post_type'    => 'post',
				'post_parent'  => 0,
				'post_author'  => self::$users['author'],
				'post_content' => self::HTML_BLOCK,
			)
		);

		$this->assertSame( 'post', get_post_type( $revision_id ), 'The revision should be a post now.' );
		$this->assertStringNotContainsString( '<script>', $saved, 'The markup should be filtered.' );
	}
}
