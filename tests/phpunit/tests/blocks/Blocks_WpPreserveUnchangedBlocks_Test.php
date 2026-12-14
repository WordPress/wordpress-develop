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
 * @covers ::wp_get_comparable_blocks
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
	 * @link https://github.com/WordPress/gutenberg/issues/15137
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
			'script in a Custom HTML block'            => array( self::HTML_BLOCK ),
			'custom CSS'                               => array( self::CSS_PARAGRAPH ),
			'nested custom CSS on a Group'             => array( self::CSS_GROUP ),
			'form fields in a custom block (#48865)'   => array( '<!-- wp:acme/signup --><form action="https://example.com/subscribe" method="post"><label>Email <input type="email" name="email"></label><select name="list"><option value="news">News</option></select><button type="submit">Join</button></form><!-- /wp:acme/signup -->' ),
			'map iframe (#43338)'                      => array( '<!-- wp:html --><iframe src="https://www.google.com/maps/embed?pb=example" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy"></iframe><!-- /wp:html -->' ),
			'inline styles and a script (#29378)'      => array( '<!-- wp:html --><div class="promo" style="mix-blend-mode: multiply; transition: opacity 0.3s;">Sale</div><script>document.querySelector( ".promo" ).classList.add( "is-ready" );</script><!-- /wp:html -->' ),
			'layout block with its own STYLE'          => array( self::LAYOUT_BLOCK ),
			'form embed with a SCRIPT'                 => array( '<!-- wp:acme/form-embed --><div data-tf-widget="abc123"></div><script src="https://embed.example.com/embed.js"></script><!-- /wp:acme/form-embed -->' ),
			'tracking snippet with NOSCRIPT (#66674)'  => array( '<!-- wp:html --><script>window.trackPageView && window.trackPageView();</script><noscript><img height="1" width="1" style="display:none" src="https://tracker.example.com/pixel?id=123&amp;noscript=1"></noscript><!-- /wp:html -->' ),
			'CSS and JS tabs of the Custom HTML block' => array( "<!-- wp:html -->\n<style data-wp-block-html=\"css\">\n.promo > a { color: red; }\n</style>\n\n<script data-wp-block-html=\"js\">\ndocument.querySelector( '.promo' ).hidden = false;\n</script>\n\n<div class=\"promo\" hidden><a href=\"/sale\">Sale</a></div>\n<!-- /wp:html -->" ),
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
		$first  = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>First</p><!-- /wp:paragraph -->';
		$second = '<!-- wp:paragraph {"style":{"css":"color: blue;"}} --><p>Second</p><!-- /wp:paragraph -->';
		$embed  = self::PARAGRAPH . "\n\n" . '<!-- wp:html --><object width="640" height="385"><param name="movie" value="https://www.youtube.com/v/example"></param><param name="allowFullScreen" value="true"></param><embed src="https://www.youtube.com/v/example" type="application/x-shockwave-flash" allowfullscreen="true" width="640" height="385"></embed></object><!-- /wp:html -->';
		$group  = '<!-- wp:group {"style":{"css":"color: blue; \u0026 p { color: red; }"},"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$form   = '<!-- wp:acme/form --><form action="https://example.com/subscribe"><!-- wp:html --><input type="email" name="email"><!-- /wp:html -->' . self::PARAGRAPH . '</form><!-- /wp:acme/form -->';
		$note   = '<!-- wp:acme/box --><div class="note">' . self::HTML_BLOCK . self::PARAGRAPH . '</div><!-- /wp:acme/box -->';

		return array(
			'moved block'                                  => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::PARAGRAPH_EDITED . "\n\n" . self::HTML_BLOCK ),
			'reordered blocks with custom CSS'             => array( $first . "\n\n" . $second, $second . "\n\n" . $first ),
			'block with custom CSS after another is deleted' => array( $first . "\n\n" . $second, $second ),
			'content saved again without changes (#13894)' => array( $embed, $embed ),
			'Group CSS when its inner block is edited'     => array( $group, str_replace( '<p>Hello</p>', '<p>Hello <em>world</em></p>', $group ) ),
			'own STYLE of a layout block when its inner block is edited' => array( self::LAYOUT_BLOCK, str_replace( '>Column<', '>Column, edited<', self::LAYOUT_BLOCK ) ),
			'field in a form around its block'             => array( $form, str_replace( self::PARAGRAPH, self::PARAGRAPH_EDITED, $form ) ),
			'block inside HTML of its parent block'        => array( $note, str_replace( self::PARAGRAPH, self::PARAGRAPH_EDITED, $note ) ),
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
		$wrapper    = '<!-- wp:acme/wrapper --><div><script>var template = "' . self::PARAGRAPH . '";</script></div><!-- /wp:acme/wrapper -->';

		return array(
			'changed block'                           => array(
				self::HTML_BLOCK . "\n\n" . self::PARAGRAPH,
				'<!-- wp:html --><script>console.log("changed");</script><!-- /wp:html -->' . "\n\n" . self::PARAGRAPH,
				'<script>',
			),
			'new block'                               => array( self::PARAGRAPH, self::PARAGRAPH . "\n\n" . self::HTML_BLOCK, '<script>' ),
			'freeform HTML between blocks'            => array(
				'<script>console.log("freeform");</script>' . "\n\n" . self::PARAGRAPH,
				'<script>console.log("freeform");</script>' . "\n\n" . self::PARAGRAPH_EDITED,
				'<script>',
			),
			'content without blocks'                  => array(
				'<p>Hello</p><script>console.log("classic");</script>',
				'<p>Hello there</p><script>console.log("classic");</script>',
				'<script>',
			),
			'form fields in a Classic block (#48865)' => array(
				'<form action="https://example.com/subscribe" method="post"><input type="email" name="email"></form>' . "\n\n" . self::PARAGRAPH,
				'<form action="https://example.com/subscribe" method="post"><input type="email" name="email"></form>' . "\n\n" . self::PARAGRAPH_EDITED,
				'<input',
			),
			'custom CSS on a changed block'           => array( self::CSS_PARAGRAPH, str_replace( 'Styled', 'Restyled', self::CSS_PARAGRAPH ), '"css"' ),
			'custom CSS pasted from another post'     => array( self::PARAGRAPH, self::PARAGRAPH . "\n\n" . self::CSS_PARAGRAPH, '"css"' ),
			'custom CSS moved to another block'       => array(
				self::CSS_PARAGRAPH . "\n\n" . self::PARAGRAPH,
				'<!-- wp:paragraph --><p>Styled</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>Hello</p><!-- /wp:paragraph -->',
				'"css"',
			),
			'custom CSS with another value in another encoding' => array(
				self::CSS_PARAGRAPH,
				'<!-- wp:paragraph {"style":{"css":"color: red; \u0026 a { color: blue; }"}} --><p>Styled</p><!-- /wp:paragraph -->',
				'"css"',
			),
			'Group whose own HTML changed'            => array(
				self::CSS_GROUP,
				str_replace( array( 'class="wp-block-group"', '<p>Hello</p>' ), array( 'class="wp-block-group is-new"', '<p>Hello there</p>' ), self::CSS_GROUP ),
				'"css"',
			),
			'Group whose attributes changed'          => array(
				self::CSS_GROUP,
				str_replace( array( 'color: blue;', '<p>Hello</p>' ), array( 'color: green;', '<p>Hello there</p>' ), self::CSS_GROUP ),
				'"css"',
			),
			'unchanged block with an unclosed SCRIPT' => array(
				$unclosed . "\n\n" . self::PARAGRAPH,
				$unclosed . "\n\n" . '<!-- wp:paragraph --><p>alert(1)</p><!-- /wp:paragraph -->',
				'<script>',
			),
			'own markup of a parent that ends inside a SCRIPT' => array(
				$wrapper,
				str_replace( self::PARAGRAPH, '<!-- wp:paragraph --><p>"; alert(1); "</p><!-- /wp:paragraph -->', $wrapper ),
				'<script>',
			),
			'unchanged block moved into an attribute value' => array(
				$text_block,
				'<!-- wp:paragraph --><p><a href="https://example.com" title="' . $text_block . '">link</a></p><!-- /wp:paragraph -->',
				'onmouseover',
			),
			'unchanged block moved into a TEXTAREA'   => array(
				self::HTML_BLOCK,
				'<!-- wp:paragraph --><p><textarea>' . self::HTML_BLOCK . '</textarea></p><!-- /wp:paragraph -->',
				'<script>',
			),
			'Group whose inner block ends inside an attribute value' => array(
				self::CSS_GROUP,
				str_replace( '<p>Hello</p>', '<p>Hello <a href="https://example.com" title="</p>', self::CSS_GROUP ),
				'"css"',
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
		$first  = str_replace( '<p>Hello</p>', '<p>First</p>', self::CSS_GROUP );
		$second = str_replace( '<p>Hello</p>', '<p>Second</p>', self::CSS_GROUP );
		$group  = '<!-- wp:group --><div class="wp-block-group">' . self::CSS_PARAGRAPH . '</div><!-- /wp:group -->';

		// Another block with the same element around the inner block.
		$box = '<!-- wp:acme/box --><div class="wp-block-group">' . self::CSS_PARAGRAPH . '</div><!-- /wp:acme/box -->';

		return array(
			'Custom HTML block'                     => array( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, self::HTML_BLOCK . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH, '<script>' ),
			'block with custom CSS'                 => array( self::CSS_PARAGRAPH, self::CSS_PARAGRAPH . "\n\n" . self::CSS_PARAGRAPH, '"css"' ),
			'parent with edited inner blocks'       => array( self::CSS_GROUP, $first . "\n\n" . $second, '"css"' ),
			'parent kept in parts, then kept whole' => array( self::CSS_GROUP, $first . "\n\n" . self::CSS_GROUP, '"css"' ),
			'parent kept whole, then kept in parts' => array( self::CSS_GROUP, self::CSS_GROUP . "\n\n" . $first, '"css"' ),
			'inner block of a parent kept whole'    => array( $group, $group . "\n\n" . $box, '"css"' ),
			'parent of an inner block kept whole'   => array( $group, $box . "\n\n" . $group, '"css"' ),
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

	public function test_should_keep_unchanged_inner_block_when_parent_changes() {
		$saved = $this->save_over(
			'<!-- wp:group --><div class="wp-block-group">' . self::HTML_BLOCK . self::PARAGRAPH . '</div><!-- /wp:group -->',
			'<!-- wp:group --><div class="wp-block-group" onclick="alert(1)">' . self::HTML_BLOCK . self::PARAGRAPH_EDITED . '</div><!-- /wp:group -->'
		);

		$this->assertStringContainsString( self::HTML_BLOCK, $saved, 'The unchanged inner block should be kept.' );
		$this->assertStringContainsString( self::PARAGRAPH_EDITED, $saved, 'The edited inner block should be saved.' );
		$this->assertStringNotContainsString( 'onclick', $saved, 'The changed parent block should be filtered.' );
	}

	public function test_should_filter_new_inner_block_of_kept_parent() {
		$new_html = '<!-- wp:html --><script>console.log("new");</script><!-- /wp:html -->';
		$saved    = $this->save_over( self::CSS_GROUP, str_replace( self::PARAGRAPH, $new_html, self::CSS_GROUP ) );

		$this->assertStringContainsString( '"css"', $saved, 'The unchanged parent markup should be kept.' );
		$this->assertStringNotContainsString( '<script>', $saved, 'The new inner block should be filtered.' );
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
	 * Inside MathML, a STYLE element holds markup instead of CSS. So a block
	 * must not be kept where the user saving put it inside MathML.
	 */
	public function test_should_filter_unchanged_block_moved_into_mathml() {
		$style = '<!-- wp:html --><style>p::after { content: "<img src=x onerror=alert(1)>"; }</style><!-- /wp:html -->';

		$this->assertNotContains( 'IMG', $this->get_tags( $this->save_over( $style, "<!-- wp:acme/box --><math>{$style}</math><!-- /wp:acme/box -->" ) ) );
	}

	/**
	 * A closer like DD can end MathML early when the user saving puts the block
	 * inside a DD element. Then the CDATA section is not text anymore.
	 */
	public function test_should_filter_unchanged_block_with_mathml() {
		$math = '<!-- wp:html --><math></dd><![CDATA[><img src=x onerror=alert(1)>]]></math><!-- /wp:html -->';

		$this->assertNotContains( 'IMG', $this->get_tags( $this->save_over( $math, "<!-- wp:acme/box --><dl><dd>{$math}</dd></dl><!-- /wp:acme/box -->" ) ) );
	}

	/**
	 * Browsers ignore a FORM inside another FORM, and a button outside of a FORM
	 * submits nothing. So a block must not be kept where it starts with another
	 * FORM open, or none, than in the stored post.
	 *
	 * @dataProvider data_should_filter_unchanged_block_with_another_form_open
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 * @param string $removed Markup that the save filters should remove.
	 */
	public function test_should_filter_unchanged_block_with_another_form_open( $stored, $updated, $removed ) {
		$this->assertStringNotContainsString( $removed, $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_unchanged_block_with_another_form_open() {
		$field  = '<!-- wp:html --><input type="password" name="pwd"><!-- /wp:html -->';
		$nested = '<!-- wp:html --><form onsubmit="alert(1)"><button>Go</button><!-- /wp:html -->';
		$button = '<!-- wp:html --><p><button formaction="javascript:alert(1)">Go</button></p><!-- /wp:html -->';

		// A block with a FORM around its inner blocks.
		$form = static function ( $inner, $action = 'a' ) {
			return '<!-- wp:acme/form --><form action="https://example.com/' . $action . '">' . $inner . '</form><!-- /wp:acme/form -->';
		};

		// A field after the DIV belongs to the form, even though the form is closed with the DIV.
		$form_in_div = static function ( $inner, $action = 'a' ) {
			return '<!-- wp:acme/form --><div><form action="https://example.com/' . $action . '"></div>' . $inner . '</form><!-- /wp:acme/form -->';
		};

		// Browsers ignore the second FORM, because the first one is still open.
		$ignored = '<!-- wp:acme/form --><div><form action="https://example.com/a"></div><div><form action="https://example.com/b"></div>' . $field . self::PARAGRAPH . '</form><!-- /wp:acme/form -->';

		// A FORM closer inside TEMPLATE doesn't close the open FORM, so browsers also ignore a FORM after it.
		$in_template = '<!-- wp:acme/form --><div><form action="https://example.com/a"><template></form></template></div>%s</form><!-- /wp:acme/form -->';
		$after       = '<!-- wp:acme/form --><div><form action="https://example.com/a"><template></form></template></div><div><form action="https://example.com/b"></div>%s</form><!-- /wp:acme/form -->';

		return array(
			'FORM that was inside another FORM' => array( $form( $nested . self::PARAGRAPH ), $nested . "\n\n" . $form( self::PARAGRAPH ), 'onsubmit' ),
			'button moved into a FORM'          => array( $form( self::PARAGRAPH ) . $button, $form( $button . self::PARAGRAPH ), 'formaction' ),
			'field moved to another FORM'       => array( $form( $field . self::PARAGRAPH ) . $form( self::PARAGRAPH, 'b' ), $form( self::PARAGRAPH ) . $form( $field . self::PARAGRAPH, 'b' ), '<input' ),
			'field moved to another FORM that is not around it' => array( $form_in_div( $field . self::PARAGRAPH ) . $form_in_div( self::PARAGRAPH, 'b' ), $form_in_div( self::PARAGRAPH ) . $form_in_div( $field . self::PARAGRAPH, 'b' ), '<input' ),
			'field moved to a FORM like one that browsers ignored' => array( $ignored . $form_in_div( self::PARAGRAPH, 'b' ), str_replace( $field, '', $ignored ) . $form_in_div( $field . self::PARAGRAPH, 'b' ), '<input' ),
			'field where it is not known which FORM is open' => array( sprintf( $in_template, $field . self::PARAGRAPH ), sprintf( $in_template, $field . self::PARAGRAPH_EDITED ), '<input' ),
			'FORM where it is not known which FORM is open' => array( sprintf( $in_template, $nested . self::PARAGRAPH ), sprintf( $in_template, $nested . self::PARAGRAPH_EDITED ), 'onsubmit' ),
			'field moved to a FORM like one that browsers ignored after TEMPLATE' => array( sprintf( $after, $field . self::PARAGRAPH ) . $form_in_div( self::PARAGRAPH, 'b' ), sprintf( $after, self::PARAGRAPH ) . $form_in_div( $field . self::PARAGRAPH, 'b' ), '<input' ),
		);
	}

	/**
	 * Elements around a block can change what it does. A field inside a disabled
	 * FIELDSET, a closed DETAILS, or a hidden element can't take the focus.
	 *
	 * @dataProvider data_should_filter_unchanged_block_inside_changed_elements
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_filter_unchanged_block_inside_changed_elements( $stored, $updated ) {
		$this->assertStringNotContainsString( 'onfocus', $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_unchanged_block_inside_changed_elements() {
		$field = '<!-- wp:html --><input autofocus onfocus="alert(1)"><!-- /wp:html -->';
		$group = '<!-- wp:group --><div class="wp-block-group" style="display:none">' . $field . '</div><!-- /wp:group -->';

		// The Author changes the block, so the save filters remove what the Author can't add.
		$named = static function ( $content ) {
			return str_replace( '<!-- wp:acme/box -->', '<!-- wp:acme/box {"metadata":{"name":"Box"}} -->', $content );
		};

		$fieldset   = '<!-- wp:acme/box --><fieldset disabled>' . $field . self::PARAGRAPH . '</fieldset><!-- /wp:acme/box -->';
		$details    = '<!-- wp:acme/box --><details><summary>More</summary>' . $field . '</details><!-- /wp:acme/box -->';
		$two_levels = '<!-- wp:acme/box --><fieldset disabled><!-- wp:group --><div class="wp-block-group">' . $field . self::PARAGRAPH . '</div><!-- /wp:group --></fieldset><!-- /wp:acme/box -->';

		$data = array(
			'FIELDSET that is no longer disabled' => array( $fieldset, $named( $fieldset ) ),
			'DETAILS that the Author opened'      => array( $details, str_replace( '<details>', '<details open>', $details ) ),
			'Group that the Author showed'        => array( $group, str_replace( 'display:none', 'display:block', $group ) ),
			'FIELDSET two blocks up that is no longer disabled' => array( $two_levels, $named( str_replace( self::PARAGRAPH, self::PARAGRAPH_EDITED, $two_levels ) ) ),
		);

		// A TABLE needs the HTML tree, which finds the open elements another way.
		$table = "\n\n" . '<!-- wp:html --><table><tr><td>Cell</td></tr></table><!-- /wp:html -->';
		foreach ( $data as $name => list( $stored, $updated ) ) {
			$data[ "{$name}, in a post with a TABLE" ] = array( $stored . $table, $updated . $table );
		}

		return $data;
	}

	/**
	 * Some tags close elements on their own, so new markup can close an element
	 * that was around an unchanged block in the stored post.
	 *
	 * @dataProvider data_should_filter_unchanged_block_when_element_around_it_closes
	 *
	 * @param string $stored  Content saved by the trusted user.
	 * @param string $updated Content saved by the Author.
	 */
	public function test_should_filter_unchanged_block_when_element_around_it_closes( $stored, $updated ) {
		$this->assertStringNotContainsString( 'onfocus', $this->save_over( $stored, $updated ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_unchanged_block_when_element_around_it_closes() {
		$field  = '<!-- wp:html --><input autofocus onfocus="alert(1)"><!-- /wp:html -->';
		$closed = static function ( $around, $after, $closer ) use ( $field ) {
			return array(
				"<!-- wp:acme/box -->{$around}{$field}{$after}<!-- /wp:acme/box -->",
				"<!-- wp:acme/box -->{$around}<!-- wp:html -->{$closer}<!-- /wp:html -->{$field}{$after}<!-- /wp:acme/box -->",
			);
		};

		// Browsers read the DIV as text, but the HTML Processor reads it as markup that closes the paragraph.
		$noscript = '<!-- wp:html --><p hidden><noscript><div></div></noscript><!-- /wp:html -->';
		$table    = '<!-- wp:html --><table><tr><td>Cell</td></tr></table><!-- /wp:html -->';

		return array(
			'paragraph closed by a DIV'                    => $closed( '<p hidden>', '</p>', '<div></div>' ),
			'heading closed by another heading'            => $closed( '<h2 hidden>', '</h2>', '<h3>Title</h3>' ),
			'list item closed by another'                  => $closed( '<ul><li hidden>', '</li></ul>', '<li>Item</li>' ),
			'description closed by a term'                 => $closed( '<dl><dd hidden>', '</dd></dl>', '<dt>Term</dt>' ),
			'link closed by another link'                  => $closed( '<a href="/a" hidden>', '</a>', '<a href="/b">Link</a>' ),
			'button closed by another button'              => $closed( '<button hidden>', '</button>', '<button>Go</button>' ),
			'paragraph closed by a TABLE'                  => $closed( '<p hidden>', '</p>', '<table><tr><td>Cell</td></tr></table>' ),
			'element closed by the closer of an element around it' => $closed( '<div hidden><span>', '</span></div>', '</div>' ),
			'paragraph that only seems closed in NOSCRIPT' => array( $noscript . $field . $table, $field . $noscript . $table ),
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
		);
	}

	/**
	 * Blocks are kept only when the HTML of the stored post follows its blocks.
	 * Otherwise HTML in one block, or outside of blocks, can be around other blocks.
	 *
	 * @dataProvider data_should_filter_blocks_when_stored_html_does_not_follow_blocks
	 *
	 * @param string $stored Content saved by the trusted user.
	 */
	public function test_should_filter_blocks_when_stored_html_does_not_follow_blocks( $stored ) {
		$stored .= "\n\n" . self::PARAGRAPH;
		$saved   = $this->save_over( $stored, str_replace( self::PARAGRAPH, self::PARAGRAPH_EDITED, $stored ) );

		$this->assertStringNotContainsString( '<script>', $saved );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_filter_blocks_when_stored_html_does_not_follow_blocks() {
		$data = array(
			'block inside HTML outside of blocks'         => array( '<div class="note">' . "\n\n" . self::HTML_BLOCK . "\n\n" . '</div>' ),
			'block inside an element another block opens' => array( '<!-- wp:html --><div class="note"><!-- /wp:html -->' . self::HTML_BLOCK . '<!-- wp:html --></div><!-- /wp:html -->' ),
			'block inside a FORM another block opens'     => array( '<!-- wp:html --><form action="https://example.com/a"><!-- /wp:html -->' . self::HTML_BLOCK . '<!-- wp:html --></form><!-- /wp:html -->' ),
			'inner block that leaves a FORM open'         => array( '<!-- wp:acme/box --><!-- wp:html --><div><form action="https://example.com/a"></div><!-- /wp:html -->' . self::HTML_BLOCK . '</form><!-- /wp:acme/box -->' ),
			'inner block that closes an element of its parent' => array( '<!-- wp:acme/box --><div class="note"><!-- wp:html --></div><!-- /wp:html -->' . self::HTML_BLOCK . '<!-- /wp:acme/box -->' ),
			'block before blocks inside a TEXTAREA'       => array( self::HTML_BLOCK . "\n\n" . '<!-- wp:html --><textarea><!-- /wp:html -->' ),
		);

		// A TABLE needs the HTML tree, which finds the open elements another way.
		$table = "\n\n" . '<!-- wp:html --><table><tr><td>Cell</td></tr></table><!-- /wp:html -->';
		foreach ( $data as $name => list( $stored ) ) {
			$data[ "{$name}, in a post with a TABLE" ] = array( $table . "\n\n" . $stored );
		}

		return $data;
	}

	public function test_should_filter_only_block_moved_out_of_its_parent() {
		$group = '<!-- wp:group --><div class="wp-block-group">' . self::HTML_BLOCK . '</div><!-- /wp:group -->';
		$saved = $this->save_over(
			$group . "\n\n" . self::CSS_PARAGRAPH,
			self::HTML_BLOCK . "\n\n" . '<!-- wp:group --><div class="wp-block-group"></div><!-- /wp:group -->' . "\n\n" . self::CSS_PARAGRAPH
		);

		$this->assertStringNotContainsString( '<script>', $saved, 'The moved block should be filtered.' );
		$this->assertStringContainsString( '"css"', $saved, 'The other unchanged block should be kept.' );
	}

	/**
	 * KSES escapes the placeholder inside attribute values, but another filter
	 * could leave it there. The block must not be put back in that case.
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
