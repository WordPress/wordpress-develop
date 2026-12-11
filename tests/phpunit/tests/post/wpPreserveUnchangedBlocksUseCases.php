<?php

/**
 * Use cases from the reports linked in #67035.
 *
 * Each test rebuilds one reported case with realistic markup: a trusted
 * user saved the post first, then a user without `unfiltered_html` saved
 * it again without touching that part. Most tests use an Author, who has
 * no `unfiltered_html` on single site either. The multisite tests use the
 * site administrator role from the reports.
 *
 * @group post
 * @group kses
 * @group formatting
 *
 * @ticket 67035
 *
 * @covers ::wp_preserve_unchanged_blocks
 * @covers ::wp_insert_post
 */
class Tests_Post_WpPreserveUnchangedBlocksUseCases extends WP_UnitTestCase {

	const PARAGRAPH = '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->';

	const PARAGRAPH_EDITED = '<!-- wp:paragraph --><p>Hello, with a typo fixed</p><!-- /wp:paragraph -->';

	const HEADING = '<!-- wp:heading --><h2 class="wp-block-heading">New heading</h2><!-- /wp:heading -->';

	/**
	 * User IDs by role.
	 *
	 * @var int[]
	 */
	private static $users = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( array( 'administrator', 'editor', 'author', 'contributor' ) as $role ) {
			self::$users[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		kses_remove_filters();
		wp_custom_css_remove_filters();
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
	 * Updates the post through the REST API as a user without `unfiltered_html`.
	 *
	 * @param string $role    Role name.
	 * @param int    $post_id Post ID.
	 * @param array  $params  Request body.
	 * @return string Saved post content.
	 */
	private function rest_update_as( $role, $post_id, $params ) {
		$this->act_as( $role );

		$request = new WP_REST_Request( 'PUT', "/wp/v2/posts/{$post_id}" );
		$request->set_body_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), 'The REST API update should succeed.' );

		return get_post( $post_id )->post_content;
	}

	/**
	 * A super admin added a sign-up form in a custom block. A site admin
	 * then added a heading, and the form fields were removed.
	 *
	 * @ticket 48865
	 */
	public function test_48865_keeps_form_fields_in_a_custom_block() {
		$form    = '<!-- wp:acme/signup --><form action="https://example.com/subscribe" method="post"><label>Email <input type="email" name="email"></label><select name="list"><option value="news">News</option></select><button type="submit">Join</button></form><!-- /wp:acme/signup -->';
		$post_id = $this->create_trusted_post( $form );

		$updated = self::HEADING . "\n\n" . $form;
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * The same form in a Classic block is freeform HTML, which the proposal
	 * leaves out. This documents that it is still filtered.
	 *
	 * @ticket 48865
	 */
	public function test_48865_still_filters_form_fields_in_a_classic_block() {
		$form    = '<form action="https://example.com/subscribe" method="post"><input type="email" name="email"></form>';
		$post_id = $this->create_trusted_post( $form . "\n\n" . self::PARAGRAPH );

		$saved = $this->update_as( 'author', $post_id, array( 'post_content' => $form . "\n\n" . self::PARAGRAPH_EDITED ) );

		$this->assertStringNotContainsString( '<input', $saved );
	}

	/**
	 * A map or meetup iframe in a Custom HTML block disappeared when
	 * someone other than a super admin updated the page.
	 *
	 * @ticket 43338
	 */
	public function test_43338_keeps_iframe_in_custom_html_block() {
		$iframe  = '<!-- wp:html --><iframe src="https://www.google.com/maps/embed?pb=example" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy"></iframe><!-- /wp:html -->';
		$post_id = $this->create_trusted_post( $iframe . "\n\n" . self::PARAGRAPH );

		$updated = $iframe . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * The same case with the role from the reports: a site administrator
	 * on multisite, who doesn't have `unfiltered_html`.
	 *
	 * @ticket 43338
	 * @group ms-required
	 */
	public function test_43338_keeps_iframe_when_site_administrator_edits() {
		$iframe  = '<!-- wp:html --><iframe src="https://www.meetup.com/example/events/embed" width="600" height="400"></iframe><!-- /wp:html -->';
		$post_id = $this->create_trusted_post( $iframe . "\n\n" . self::PARAGRAPH );

		$updated = $iframe . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as( 'administrator', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * An Editor on multisite lost iframes, inline styles and scripts on save.
	 *
	 * @ticket 29378
	 */
	public function test_29378_keeps_inline_styles_and_scripts() {
		$html    = '<!-- wp:html --><div class="promo" style="mix-blend-mode: multiply; transition: opacity 0.3s;">Sale</div><script>document.querySelector( ".promo" ).classList.add( "is-ready" );</script><!-- /wp:html -->';
		$post_id = $this->create_trusted_post( self::PARAGRAPH . "\n\n" . $html );

		$updated = self::PARAGRAPH_EDITED . "\n\n" . $html;
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * A super admin embedded a video, and it was lost when an administrator
	 * saved the draft without touching it.
	 *
	 * @ticket 13894
	 */
	public function test_13894_keeps_video_embed_when_draft_is_saved_again() {
		$embed   = '<!-- wp:html --><object width="640" height="385"><param name="movie" value="https://www.youtube.com/v/example"></param><param name="allowFullScreen" value="true"></param><embed src="https://www.youtube.com/v/example" type="application/x-shockwave-flash" allowfullscreen="true" width="640" height="385"></embed></object><!-- /wp:html -->';
		$content = self::PARAGRAPH . "\n\n" . $embed;
		$post_id = $this->create_trusted_post( $content, array( 'post_status' => 'draft' ) );

		$saved = $this->update_as(
			'author',
			$post_id,
			array(
				'post_content' => $content,
				'post_status'  => 'draft',
			)
		);

		$this->assertSame( $content, $saved );
	}

	/**
	 * A third party layout block keeps a STYLE element in its markup, and a
	 * form plugin adds a SCRIPT. Both broke when anyone except a super admin
	 * edited the post.
	 *
	 * @link https://github.com/WordPress/gutenberg/issues/15137
	 */
	public function test_gutenberg_15137_keeps_third_party_block_markup() {
		$layout  = '<!-- wp:acme/row {"uniqueID":"_1a2b3c"} --><div class="acme-row acme-row-_1a2b3c"><style>.acme-row-_1a2b3c { transition: all 0.3s; }</style><!-- wp:acme/column --><div class="acme-column">Column</div><!-- /wp:acme/column --></div><!-- /wp:acme/row -->';
		$form    = '<!-- wp:acme/form-embed --><div data-tf-widget="abc123"></div><script src="https://embed.example.com/embed.js"></script><!-- /wp:acme/form-embed -->';
		$post_id = $this->create_trusted_post( $layout . "\n\n" . $form . "\n\n" . self::PARAGRAPH );

		$updated = $layout . "\n\n" . $form . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * Editing text inside the layout block changes the parent block too.
	 * Its own STYLE element did not change, so it is kept.
	 *
	 * @link https://github.com/WordPress/gutenberg/issues/15137
	 */
	public function test_gutenberg_15137_keeps_parent_markup_when_inner_block_is_edited() {
		$before  = '<!-- wp:acme/row {"uniqueID":"_1a2b3c"} --><div class="acme-row acme-row-_1a2b3c"><style>.acme-row-_1a2b3c { transition: all 0.3s; }</style><!-- wp:acme/column --><div class="acme-column">Column</div><!-- /wp:acme/column --></div><!-- /wp:acme/row -->';
		$post_id = $this->create_trusted_post( $before );

		$updated = str_replace( '>Column<', '>Column, edited<', $before );
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertStringContainsString( '<style>.acme-row-_1a2b3c', $saved, 'The unchanged STYLE element of the parent block should be kept.' );
		$this->assertStringContainsString( 'Column, edited', $saved );
	}

	/**
	 * The steps from the report: a Group with nested CSS in Additional CSS,
	 * and an Author edits the Paragraph inside it.
	 *
	 * @ticket 64771
	 * @link https://github.com/WordPress/gutenberg/issues/76472
	 */
	public function test_64771_keeps_group_css_when_inner_paragraph_is_edited() {
		$group   = '<!-- wp:group {"style":{"css":"color: blue; \u0026 p { color: red; }"},"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$post_id = $this->create_trusted_post( $group );

		$updated = str_replace( '<p>Hello</p>', '<p>Hello <em>world</em></p>', $group );
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * Nested CSS on a block that the Author didn't touch at all.
	 *
	 * @ticket 64771
	 */
	public function test_64771_keeps_nested_css_on_an_untouched_block() {
		$group   = '<!-- wp:group {"style":{"css":"color: blue; \u0026 p { color: red; }"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Styled</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$post_id = $this->create_trusted_post( $group . "\n\n" . self::PARAGRAPH );

		$updated = $group . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * A network admin added Additional CSS, and a site admin's save cleared it.
	 *
	 * @ticket 65603
	 * @group ms-required
	 */
	public function test_65603_keeps_custom_css_when_site_administrator_edits() {
		$styled  = '<!-- wp:paragraph {"style":{"css":"letter-spacing: 0.1em;"}} --><p>Styled</p><!-- /wp:paragraph -->';
		$post_id = $this->create_trusted_post( $styled . "\n\n" . self::PARAGRAPH );

		$this->act_as( 'administrator' );
		$this->assertFalse( current_user_can( 'edit_css' ), 'A site administrator on multisite should not have edit_css.' );

		$updated = $styled . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as( 'administrator', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * KSES on trunk drops everything after a NOSCRIPT element. A tracking
	 * snippet that nobody touched should not take the rest of the post with it.
	 *
	 * @ticket 66674
	 */
	public function test_66674_keeps_content_after_unchanged_noscript() {
		$pixel   = '<!-- wp:html --><script>window.trackPageView && window.trackPageView();</script><noscript><img height="1" width="1" style="display:none" src="https://tracker.example.com/pixel?id=123&amp;noscript=1"></noscript><!-- /wp:html -->';
		$post_id = $this->create_trusted_post( $pixel . "\n\n" . self::PARAGRAPH );

		$updated = $pixel . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * CSS and JavaScript from the tabs of the Custom HTML block.
	 *
	 * @ticket 64771
	 * @link https://github.com/WordPress/gutenberg/issues/73106
	 */
	public function test_64771_keeps_custom_html_block_css_and_js_tabs() {
		$html    = "<!-- wp:html -->\n<style data-wp-block-html=\"css\">\n.promo > a { color: red; }\n</style>\n\n<script data-wp-block-html=\"js\">\ndocument.querySelector( '.promo' ).hidden = false;\n</script>\n\n<div class=\"promo\" hidden><a href=\"/sale\">Sale</a></div>\n<!-- /wp:html -->";
		$post_id = $this->create_trusted_post( $html . "\n\n" . self::PARAGRAPH );

		$updated = $html . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * Cases from @glendaviesnz's table on gutenberg#76650: reorder blocks.
	 *
	 * @link https://github.com/WordPress/gutenberg/pull/76650#issuecomment-4114389108
	 */
	public function test_keeps_custom_css_when_blocks_are_reordered() {
		$first   = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>First</p><!-- /wp:paragraph -->';
		$second  = '<!-- wp:paragraph {"style":{"css":"color: blue;"}} --><p>Second</p><!-- /wp:paragraph -->';
		$post_id = $this->create_trusted_post( $first . "\n\n" . $second );

		$updated = $second . "\n\n" . $first;
		$saved   = $this->update_as( 'author', $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	/**
	 * Glen's table: delete one block with CSS. The CSS on the other blocks stays.
	 *
	 * @link https://github.com/WordPress/gutenberg/pull/76650#issuecomment-4114389108
	 */
	public function test_keeps_custom_css_when_another_styled_block_is_deleted() {
		$first   = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>First</p><!-- /wp:paragraph -->';
		$second  = '<!-- wp:paragraph {"style":{"css":"color: blue;"}} --><p>Second</p><!-- /wp:paragraph -->';
		$post_id = $this->create_trusted_post( $first . "\n\n" . $second );

		$saved = $this->update_as( 'author', $post_id, array( 'post_content' => $second ) );

		$this->assertSame( $second, $saved );
	}

	/**
	 * Glen's table: duplicate a block with CSS. One copy keeps it.
	 *
	 * @link https://github.com/WordPress/gutenberg/pull/76650#issuecomment-4114389108
	 */
	public function test_keeps_custom_css_on_one_copy_of_a_duplicated_block() {
		$styled  = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>Styled</p><!-- /wp:paragraph -->';
		$post_id = $this->create_trusted_post( $styled );

		$saved = $this->update_as( 'author', $post_id, array( 'post_content' => $styled . "\n\n" . $styled ) );

		$this->assertSame( 1, substr_count( $saved, '"css"' ) );
	}

	/**
	 * Glen's table: paste a block with CSS from another post. It is new here.
	 *
	 * @link https://github.com/WordPress/gutenberg/pull/76650#issuecomment-4114389108
	 */
	public function test_strips_custom_css_pasted_from_another_post() {
		$styled = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>Styled</p><!-- /wp:paragraph -->';
		$this->create_trusted_post( $styled );
		$post_id = $this->create_trusted_post( self::PARAGRAPH );

		$saved = $this->update_as( 'author', $post_id, array( 'post_content' => self::PARAGRAPH . "\n\n" . $styled ) );

		$this->assertStringNotContainsString( '"css"', $saved );
	}

	/**
	 * @dmsnell's concern on gutenberg#76650: CSS moved from one block to
	 * another must not be kept.
	 *
	 * @link https://github.com/WordPress/gutenberg/pull/76650#issuecomment-4114715912
	 */
	public function test_strips_custom_css_moved_to_another_block() {
		$styled  = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>Styled</p><!-- /wp:paragraph -->';
		$post_id = $this->create_trusted_post( $styled . "\n\n" . self::PARAGRAPH );

		$moved = '<!-- wp:paragraph --><p>Styled</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>Hello</p><!-- /wp:paragraph -->';
		$saved = $this->update_as( 'author', $post_id, array( 'post_content' => $moved ) );

		$this->assertStringNotContainsString( '"css"', $saved );
	}

	/**
	 * Real-time collaboration: an Admin's HTML block stays untouched while a
	 * Contributor adds their own. The Contributor saves.
	 *
	 * @link https://github.com/WordPress/gutenberg/issues/75726#issuecomment-4012250774
	 */
	public function test_keeps_untouched_blocks_and_filters_new_ones_in_one_save() {
		$admin   = '<!-- wp:html --><script>console.log( "from the admin" );</script><!-- /wp:html -->';
		$post_id = $this->create_trusted_post( $admin . "\n\n" . self::PARAGRAPH, array( 'post_status' => 'draft' ) );

		$contributor = '<!-- wp:html --><script>console.log( "from the contributor" );</script><!-- /wp:html -->';
		$saved       = $this->update_as( 'contributor', $post_id, array( 'post_content' => $admin . "\n\n" . self::PARAGRAPH_EDITED . "\n\n" . $contributor ) );

		$this->assertStringContainsString( $admin, $saved, 'The untouched block should be kept.' );
		$this->assertStringNotContainsString( 'from the contributor" );</script>', $saved, 'The new block should be filtered.' );
	}

	/**
	 * Scheduled posts lost iframes when kses ran without a logged in user.
	 * Updates that run without a user, like cron jobs, should keep blocks too.
	 *
	 * @ticket 22944
	 */
	public function test_22944_keeps_blocks_when_status_changes_without_a_user() {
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

		$this->assertSame( $iframe, get_post( $post_id )->post_content );
	}

	/**
	 * Like #57745 for meta: a REST API update that doesn't send the content
	 * should not change it.
	 *
	 * @ticket 57745
	 * @group restapi
	 */
	public function test_57745_rest_api_update_without_content_keeps_blocks() {
		$html    = '<!-- wp:html --><iframe src="https://www.youtube.com/embed/example"></iframe><!-- /wp:html -->';
		$post_id = $this->create_trusted_post( $html );

		$saved = $this->rest_update_as( 'author', $post_id, array( 'title' => 'New title' ) );

		$this->assertSame( $html, $saved );
	}

	/**
	 * An AI agent works through an Author account and changes one paragraph
	 * on a page an admin built with per-block CSS and a Custom HTML block.
	 *
	 * @ticket 64771
	 * @group restapi
	 */
	public function test_64771_rest_api_agent_edit_keeps_design() {
		$hero    = '<!-- wp:group {"style":{"css":"background: linear-gradient(90deg, #fff, #eee); \u0026 h2 { letter-spacing: 0.05em; }"}} --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Welcome</h2><!-- /wp:heading --></div><!-- /wp:group -->';
		$embed   = '<!-- wp:html --><iframe src="https://calendar.example.com/embed" width="800" height="600"></iframe><!-- /wp:html -->';
		$post_id = $this->create_trusted_post( $hero . "\n\n" . self::PARAGRAPH . "\n\n" . $embed );

		$updated = $hero . "\n\n" . self::PARAGRAPH_EDITED . "\n\n" . $embed;
		$saved   = $this->rest_update_as( 'author', $post_id, array( 'content' => $updated ) );

		$this->assertSame( $updated, $saved );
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
	public function test_rest_api_keeps_css_stored_with_another_json_encoding() {
		$group   = '<!-- wp:group {"style":{"css":"color: blue; & p { color: red; }"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Styled</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$post_id = $this->create_trusted_post( $group . "\n\n" . self::PARAGRAPH );

		$saved = $this->rest_update_as( 'author', $post_id, array( 'content' => $group . "\n\n" . self::PARAGRAPH_EDITED ) );

		$this->assertStringContainsString( 'color: blue;', $saved );
	}
}
