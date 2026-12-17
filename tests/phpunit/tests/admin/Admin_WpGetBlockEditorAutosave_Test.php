<?php

/**
 * Tests for `wp_get_block_editor_autosave()`.
 *
 * @group admin
 * @group post
 *
 * @covers ::wp_get_block_editor_autosave
 */
class Admin_WpGetBlockEditorAutosave_Test extends WP_UnitTestCase {

	/**
	 * Author user ID.
	 *
	 * @var int
	 */
	protected static $author_id;

	/**
	 * Editor user ID.
	 *
	 * @var int
	 */
	protected static $editor_id;

	/**
	 * Loads admin post helpers and creates test users once per class.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/post.php';

		self::$author_id = $factory->user->create( array( 'role' => 'author' ) );
		self::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );
	}

	/**
	 * Tests that an older autosave with differing content is preserved and offered after another user saves the post.
	 *
	 * @ticket 67101
	 */
	public function test_should_preserve_older_differing_autosave_after_takeover_save() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'       => self::$author_id,
				'post_status'       => 'draft',
				'post_title'        => 'Original Title',
				'post_content'      => '<p>Initial paragraph.</p>',
				'post_excerpt'      => '',
				'post_modified'     => '2026-01-01 10:00:00',
				'post_modified_gmt' => '2026-01-01 10:00:00',
			)
		);

		wp_set_current_user( self::$author_id );

		$autosave_id = wp_create_post_autosave(
			array(
				'post_ID'     => $post_id,
				'post_type'   => 'post',
				'post_author' => self::$author_id,
				'post_title'  => 'Original Title',
				'content'     => '<p>Initial paragraph.</p><p>Author unsaved sentence.</p>',
			)
		);
		$this->assertIsInt( $autosave_id );
		$this->assertStringContainsString( 'Author unsaved sentence', get_post( $autosave_id )->post_content );

		wp_update_post(
			array(
				'ID'                => $autosave_id,
				'post_modified'     => '2026-01-01 10:05:00',
				'post_modified_gmt' => '2026-01-01 10:05:00',
			)
		);

		// Simulate the editor taking over and saving a newer version of the draft.
		wp_update_post(
			array(
				'ID'                => $post_id,
				'post_content'      => '<p>Initial paragraph.</p><p>Editor saved line.</p>',
				'post_modified'     => '2026-01-01 10:10:00',
				'post_modified_gmt' => '2026-01-01 10:10:00',
			)
		);

		$post = get_post( $post_id );

		// Editor opening the post should not touch the author's autosave.
		wp_set_current_user( self::$editor_id );
		$this->assertNull( wp_get_block_editor_autosave( $post ) );
		$this->assertNotNull( get_post( $autosave_id ) );

		// Author returning to the post should be offered their preserved autosave.
		wp_set_current_user( self::$author_id );
		$setting = wp_get_block_editor_autosave( $post );

		$this->assertIsArray( $setting );
		$this->assertSame( get_edit_post_link( $autosave_id ), $setting['editLink'] );
		$this->assertNotNull( get_post( $autosave_id ) );
	}

	/**
	 * Tests that an older autosave whose content matches the post is deleted and not offered.
	 *
	 * @ticket 67101
	 */
	public function test_should_delete_autosave_when_content_matches_post() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'       => self::$author_id,
				'post_status'       => 'draft',
				'post_title'        => 'Same Title',
				'post_content'      => '<p>Saved content.</p>',
				'post_excerpt'      => '',
				'post_modified'     => '2026-01-01 10:10:00',
				'post_modified_gmt' => '2026-01-01 10:10:00',
			)
		);

		wp_set_current_user( self::$author_id );

		$autosave_id = wp_create_post_autosave(
			array(
				'post_ID'     => $post_id,
				'post_type'   => 'post',
				'post_author' => self::$author_id,
				'post_title'  => 'Same Title',
				'content'     => '<p>Saved content.</p>',
			)
		);
		$this->assertIsInt( $autosave_id );

		wp_update_post(
			array(
				'ID'                => $autosave_id,
				'post_modified'     => '2026-01-01 10:05:00',
				'post_modified_gmt' => '2026-01-01 10:05:00',
			)
		);

		wp_set_current_user( self::$author_id );
		$this->assertNull( wp_get_block_editor_autosave( get_post( $post_id ) ) );
		$this->assertNull( get_post( $autosave_id ) );
	}
}
