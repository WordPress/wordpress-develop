<?php

/**
 * Tests that saving a post keeps blocks the user did not change.
 *
 * A user without the `unfiltered_html` capability updates a post that a
 * more trusted user wrote. Content filters still run on everything the
 * user changed, but blocks that match the stored post byte for byte keep
 * their markup.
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
class Tests_Post_WpPreserveUnchangedBlocks extends WP_UnitTestCase {

	const HTML_BLOCK = '<!-- wp:html --><script>console.log("approved");</script><!-- /wp:html -->';

	const PARAGRAPH = '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->';

	const PARAGRAPH_EDITED = '<!-- wp:paragraph --><p>Hello there</p><!-- /wp:paragraph -->';

	const CSS_PARAGRAPH = '<!-- wp:paragraph {"style":{"css":"color: red;"}} --><p>Styled</p><!-- /wp:paragraph -->';

	/**
	 * Author user ID.
	 *
	 * @var int
	 */
	private static $author_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$author_id = $factory->user->create( array( 'role' => 'author' ) );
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
	 * @return int Post ID.
	 */
	private function create_trusted_post( $content ) {
		kses_remove_filters();
		wp_custom_css_remove_filters();

		return self::factory()->post->create(
			array(
				'post_author'  => self::$author_id,
				'post_content' => $content,
			)
		);
	}

	/**
	 * Updates the post as an author, who does not have `unfiltered_html`.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data    Fields to update, unslashed.
	 * @return string Saved post content.
	 */
	private function update_as_author( $post_id, $data ) {
		wp_set_current_user( self::$author_id );
		$this->assertFalse( current_user_can( 'unfiltered_html' ), 'The author should not have unfiltered_html.' );

		wp_update_post( wp_slash( array_merge( array( 'ID' => $post_id ), $data ) ) );

		return get_post( $post_id )->post_content;
	}

	public function test_keeps_unchanged_block_when_another_block_changes() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );

		$updated = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	public function test_filters_changed_block() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );

		$changed = '<!-- wp:html --><script>console.log("changed");</script><!-- /wp:html -->';
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $changed . "\n\n" . self::PARAGRAPH ) );

		$this->assertStringNotContainsString( '<script>', $saved );
		$this->assertStringContainsString( self::PARAGRAPH, $saved );
	}

	public function test_filters_new_block() {
		$post_id = $this->create_trusted_post( self::PARAGRAPH );

		$saved = $this->update_as_author( $post_id, array( 'post_content' => self::PARAGRAPH . "\n\n" . self::HTML_BLOCK ) );

		$this->assertStringNotContainsString( '<script>', $saved );
	}

	public function test_keeps_only_one_copy_of_a_duplicated_block() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );

		$updated = self::HTML_BLOCK . "\n\n" . self::HTML_BLOCK . "\n\n" . self::PARAGRAPH;
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( 1, substr_count( $saved, '<script>' ) );
	}

	public function test_keeps_moved_block() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );

		$updated = self::PARAGRAPH_EDITED . "\n\n" . self::HTML_BLOCK;
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	public function test_keeps_unchanged_inner_block_when_parent_changes() {
		$post_id = $this->create_trusted_post(
			'<!-- wp:group --><div class="wp-block-group">' . self::HTML_BLOCK . self::PARAGRAPH . '</div><!-- /wp:group -->'
		);

		$updated = '<!-- wp:group --><div class="wp-block-group" onclick="alert(1)">' . self::HTML_BLOCK . self::PARAGRAPH_EDITED . '</div><!-- /wp:group -->';
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$this->assertStringContainsString( self::HTML_BLOCK, $saved, 'The unchanged inner block should be kept.' );
		$this->assertStringContainsString( self::PARAGRAPH_EDITED, $saved, 'The edited inner block should be saved.' );
		$this->assertStringNotContainsString( 'onclick', $saved, 'The changed parent block should be filtered.' );
	}

	public function test_keeps_custom_css_of_unchanged_block() {
		$post_id = $this->create_trusted_post( self::CSS_PARAGRAPH . "\n\n" . self::PARAGRAPH );

		$updated = self::CSS_PARAGRAPH . "\n\n" . self::PARAGRAPH_EDITED;
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$this->assertSame( $updated, $saved );
	}

	public function test_strips_custom_css_from_changed_block() {
		$post_id = $this->create_trusted_post( self::CSS_PARAGRAPH );

		$changed = str_replace( 'Styled', 'Restyled', self::CSS_PARAGRAPH );
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $changed ) );

		$this->assertStringNotContainsString( '"css"', $saved );
		$this->assertStringContainsString( 'Restyled', $saved );
	}

	public function test_filters_freeform_html_between_blocks() {
		$freeform = '<script>console.log("freeform");</script>';
		$post_id  = $this->create_trusted_post( $freeform . "\n\n" . self::PARAGRAPH );

		$saved = $this->update_as_author( $post_id, array( 'post_content' => $freeform . "\n\n" . self::PARAGRAPH_EDITED ) );

		$this->assertStringNotContainsString( '<script>', $saved );
	}

	public function test_filters_content_without_blocks() {
		$post_id = $this->create_trusted_post( '<p>Hello</p><script>console.log("classic");</script>' );

		$saved = $this->update_as_author( $post_id, array( 'post_content' => '<p>Hello there</p><script>console.log("classic");</script>' ) );

		$this->assertStringNotContainsString( '<script>', $saved );
	}

	public function test_filters_new_post() {
		wp_set_current_user( self::$author_id );

		$post_id = self::factory()->post->create( array( 'post_content' => self::HTML_BLOCK ) );

		$this->assertStringNotContainsString( '<script>', get_post( $post_id )->post_content );
	}

	public function test_keeps_blocks_when_only_other_fields_change() {
		$stored  = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH;
		$post_id = $this->create_trusted_post( $stored );

		$saved = $this->update_as_author( $post_id, array( 'post_title' => 'New title' ) );

		$this->assertSame( $stored, $saved );
	}

	/**
	 * A block that ends inside a script element would turn the user's next
	 * content into script, so it is filtered even when unchanged.
	 */
	public function test_filters_unchanged_block_with_unclosed_script() {
		$unclosed = '<!-- wp:html --><script>console.log("unclosed");<!-- /wp:html -->';
		$post_id  = $this->create_trusted_post( $unclosed . "\n\n" . self::PARAGRAPH );

		$saved = $this->update_as_author( $post_id, array( 'post_content' => $unclosed . "\n\n" . '<!-- wp:paragraph --><p>alert(1)</p><!-- /wp:paragraph -->' ) );

		$this->assertStringNotContainsString( '<script>', $saved );
	}

	/**
	 * An unchanged block moved into an attribute value could break out of it.
	 */
	public function test_filters_unchanged_block_moved_into_attribute() {
		$text_block = '<!-- wp:paragraph --><p>x" onmouseover="alert(1)</p><!-- /wp:paragraph -->';
		$post_id    = $this->create_trusted_post( $text_block );

		$updated = '<!-- wp:paragraph --><p><a href="https://example.com" title="' . $text_block . '">link</a></p><!-- /wp:paragraph -->';
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$this->assertStringNotContainsString( 'onmouseover', $saved );
	}

	/**
	 * An unchanged block moved into a TEXTAREA element would be read as text.
	 */
	public function test_filters_unchanged_block_moved_into_textarea() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK );

		$updated = '<!-- wp:paragraph --><p><textarea>' . self::HTML_BLOCK . '</textarea></p><!-- /wp:paragraph -->';
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$this->assertStringNotContainsString( '<script>', $saved );
	}

	/**
	 * KSES escapes the placeholder inside attribute values, but another filter
	 * could leave it there. The block must not be put back in that case.
	 */
	public function test_filters_unchanged_block_when_placeholder_is_not_a_comment() {
		$text_block = '<!-- wp:paragraph --><p>x" onmouseover="alert(1)</p><!-- /wp:paragraph -->';
		$post_id    = $this->create_trusted_post( $text_block );

		add_filter(
			'content_save_pre',
			static function ( $content ) {
				return str_replace( array( '&lt;!--', '--&gt;' ), array( '<!--', '-->' ), $content );
			},
			11
		);

		$updated = '<!-- wp:paragraph --><p><a href="https://example.com" title="' . $text_block . '">link</a></p><!-- /wp:paragraph -->';
		$saved   = $this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$this->assertStringNotContainsString( 'x" onmouseover', $saved );
	}

	/**
	 * @group restapi
	 */
	public function test_rest_api_update_keeps_unchanged_blocks() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );
		wp_set_current_user( self::$author_id );

		$updated = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED;
		$request = new WP_REST_Request( 'PUT', "/wp/v2/posts/{$post_id}" );
		$request->set_body_params( array( 'content' => $updated ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $updated, get_post( $post_id )->post_content );
	}

	/**
	 * @group restapi
	 */
	public function test_rest_api_autosave_keeps_unchanged_blocks() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );
		wp_set_current_user( self::$author_id );

		$updated = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED;
		$request = new WP_REST_Request( 'POST', "/wp/v2/posts/{$post_id}/autosaves" );
		$request->set_body_params( array( 'content' => $updated ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		$autosave = wp_get_post_autosave( $post_id, self::$author_id );
		$this->assertInstanceOf( WP_Post::class, $autosave, 'An autosave should be saved.' );
		$this->assertSame( $updated, $autosave->post_content );
	}

	public function test_revision_keeps_unchanged_blocks() {
		$post_id = $this->create_trusted_post( self::HTML_BLOCK . "\n\n" . self::PARAGRAPH );

		$updated = self::HTML_BLOCK . "\n\n" . self::PARAGRAPH_EDITED;
		$this->update_as_author( $post_id, array( 'post_content' => $updated ) );

		$revisions = wp_get_post_revisions( $post_id );
		$latest    = reset( $revisions );

		$this->assertInstanceOf( WP_Post::class, $latest, 'A revision should be saved.' );
		$this->assertSame( $updated, $latest->post_content );
	}
}
