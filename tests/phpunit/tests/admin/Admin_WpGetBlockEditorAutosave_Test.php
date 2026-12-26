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
	 * Sets deterministic modified timestamps directly in the posts table.
	 *
	 * `wp_update_post()` always overwrites `post_modified` and `post_modified_gmt`
	 * with the current time on updates, so tests that verify timestamp ordering
	 * must persist explicit timestamps after updating.
	 *
	 * @param int    $post_id       Post or revision ID.
	 * @param string $modified_gmt  GMT datetime string (`Y-m-d H:i:s`).
	 */
	private function set_post_modified_gmt( int $post_id, string $modified_gmt ): void {
		global $wpdb;

		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => $modified_gmt,
				'post_modified_gmt' => $modified_gmt,
			),
			array( 'ID' => $post_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		clean_post_cache( $post_id );
	}

	/**
	 * Sets deterministic `post_date_gmt` on a revision directly in the posts table.
	 *
	 * @param int    $revision_id Revision ID.
	 * @param string $date_gmt    GMT datetime string (`Y-m-d H:i:s`).
	 */
	private function set_revision_date_gmt( int $revision_id, string $date_gmt ): void {
		global $wpdb;

		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => $date_gmt,
				'post_date_gmt' => $date_gmt,
			),
			array( 'ID' => $revision_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		clean_post_cache( $revision_id );
	}

	/**
	 * Tests that an older autosave with differing content is preserved and offered after another user saves the post.
	 *
	 * @ticket 67101
	 */
	public function test_should_preserve_older_differing_autosave_after_takeover_save() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => self::$author_id,
				'post_status'  => 'draft',
				'post_title'   => 'Original Title',
				'post_content' => '<p>Initial paragraph.</p>',
				'post_excerpt' => '',
			)
		);
		$this->set_post_modified_gmt( $post_id, '2026-01-01 10:00:00' );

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
		$this->set_post_modified_gmt( $autosave_id, '2026-01-01 10:05:00' );

		// Simulate the editor taking over and saving a newer version of the draft.
		wp_set_current_user( self::$editor_id );
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<p>Initial paragraph.</p><p>Editor saved line.</p>',
			)
		);
		$this->set_post_modified_gmt( $post_id, '2026-01-01 10:10:00' );

		$post     = get_post( $post_id );
		$autosave = get_post( $autosave_id );
		$this->assertLessThan( $post->post_modified_gmt, $autosave->post_modified_gmt );

		// Editor opening the post should not touch the author's autosave.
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
				'post_author'  => self::$author_id,
				'post_status'  => 'draft',
				'post_title'   => 'Same Title',
				'post_content' => '<p>Saved content.</p>',
				'post_excerpt' => '',
			)
		);
		$this->set_post_modified_gmt( $post_id, '2026-01-01 10:10:00' );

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
		$this->set_post_modified_gmt( $autosave_id, '2026-01-01 10:05:00' );

		$post     = get_post( $post_id );
		$autosave = get_post( $autosave_id );
		$this->assertLessThan( $post->post_modified_gmt, $autosave->post_modified_gmt );

		$this->assertNull( wp_get_block_editor_autosave( $post ) );
		$this->assertNull( get_post( $autosave_id ) );
	}

	/**
	 * Tests that an older differing autosave is deleted after the same user manually saves the post.
	 *
	 * @ticket 67101
	 */
	public function test_should_delete_older_autosave_after_same_user_save() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => self::$author_id,
				'post_status'  => 'publish',
				'post_title'   => 'Post Title',
				'post_content' => '<p>Initial paragraph.</p>',
				'post_excerpt' => '',
			)
		);
		$this->set_post_modified_gmt( $post_id, '2026-01-01 10:00:00' );

		wp_set_current_user( self::$author_id );

		$autosave_id = wp_create_post_autosave(
			array(
				'post_ID'     => $post_id,
				'post_type'   => 'post',
				'post_author' => self::$author_id,
				'post_title'  => 'Post Title',
				'content'     => '<p>Initial paragraph.</p><p>Half-written',
			)
		);
		$this->assertIsInt( $autosave_id );
		$this->set_post_modified_gmt( $autosave_id, '2026-01-01 10:05:00' );

		// Same user finishes the paragraph and manually saves the post.
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<p>Initial paragraph.</p><p>Half-written sentence completed.</p>',
			)
		);
		$this->set_post_modified_gmt( $post_id, '2026-01-01 10:10:00' );

		$revisions = wp_get_post_revisions(
			$post_id,
			array(
				'name'        => $post_id . '-revision-v1',
				'numberposts' => 1,
			)
		);
		$revision  = reset( $revisions );
		$this->assertInstanceOf( WP_Post::class, $revision );
		$this->set_revision_date_gmt( $revision->ID, '2026-01-01 10:10:00' );

		$post     = get_post( $post_id );
		$autosave = get_post( $autosave_id );
		$this->assertLessThan( $post->post_modified_gmt, $autosave->post_modified_gmt );

		$this->assertNull( wp_get_block_editor_autosave( $post ) );
		$this->assertNull( get_post( $autosave_id ) );
	}

	/**
	 * Tests that a differing autosave with an equal timestamp is preserved when chronological order is ambiguous.
	 *
	 * @ticket 67101
	 */
	public function test_should_preserve_differing_autosave_with_equal_timestamp() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => self::$author_id,
				'post_status'  => 'publish',
				'post_title'   => 'Equal Time Title',
				'post_content' => '<p>Initial.</p>',
				'post_excerpt' => '',
			)
		);

		wp_set_current_user( self::$author_id );

		$autosave_id = wp_create_post_autosave(
			array(
				'post_ID'     => $post_id,
				'post_type'   => 'post',
				'post_author' => self::$author_id,
				'post_title'  => 'Equal Time Title',
				'content'     => '<p>Autosaved draft.</p>',
			)
		);
		$this->assertIsInt( $autosave_id );
		$this->set_post_modified_gmt( $autosave_id, '2026-01-01 10:10:00' );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<p>Final saved content.</p>',
			)
		);
		$this->set_post_modified_gmt( $post_id, '2026-01-01 10:10:00' );

		$revisions = wp_get_post_revisions(
			$post_id,
			array(
				'name'        => $post_id . '-revision-v1',
				'numberposts' => 1,
			)
		);
		$revision  = reset( $revisions );
		$this->assertInstanceOf( WP_Post::class, $revision );
		$this->assertSame( self::$author_id, (int) $revision->post_author );
		$this->set_revision_date_gmt( $revision->ID, '2026-01-01 10:10:00' );

		$post     = get_post( $post_id );
		$autosave = get_post( $autosave_id );
		$this->assertSame( $post->post_modified_gmt, $autosave->post_modified_gmt );

		$setting = wp_get_block_editor_autosave( $post );
		$this->assertIsArray( $setting );
		$this->assertSame( get_edit_post_link( $autosave_id ), $setting['editLink'] );
		$this->assertNotNull( get_post( $autosave_id ) );
	}

	/**
	 * Tests that an older autosave is deleted after a normal REST API save by the same user.
	 *
	 * @ticket 67101
	 */
	public function test_should_delete_older_autosave_after_normal_rest_api_save() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => self::$author_id,
				'post_status'  => 'publish',
				'post_title'   => 'REST Title',
				'post_content' => '<p>Initial.</p>',
				'post_excerpt' => '',
			)
		);
		$this->set_post_modified_gmt( $post_id, '2026-01-01 10:00:00' );

		wp_set_current_user( self::$author_id );

		$autosave_id = wp_create_post_autosave(
			array(
				'post_ID'     => $post_id,
				'post_type'   => 'post',
				'post_author' => self::$author_id,
				'post_title'  => 'REST Title',
				'content'     => '<p>Half-written via REST</p>',
			)
		);
		$this->assertIsInt( $autosave_id );
		$this->set_post_modified_gmt( $autosave_id, '2026-01-01 10:05:00' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'content', '<p>Completed via REST API.</p>' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->set_post_modified_gmt( $post_id, '2026-01-01 10:10:00' );

		$revisions = wp_get_post_revisions(
			$post_id,
			array(
				'name'        => $post_id . '-revision-v1',
				'numberposts' => 1,
			)
		);
		$revision  = reset( $revisions );
		$this->assertInstanceOf( WP_Post::class, $revision );
		$this->assertSame( self::$author_id, (int) $revision->post_author );
		$this->set_revision_date_gmt( $revision->ID, '2026-01-01 10:10:00' );

		$post     = get_post( $post_id );
		$autosave = get_post( $autosave_id );
		$this->assertLessThan( $post->post_modified_gmt, $autosave->post_modified_gmt );

		$this->assertNull( wp_get_block_editor_autosave( $post ) );
		$this->assertNull( get_post( $autosave_id ) );
	}

	/**
	 * Tests that a newer autosave with only revision-enabled post meta changes is preserved and offered.
	 *
	 * @ticket 67101
	 */
	public function test_should_preserve_newer_autosave_with_only_revisioned_meta_changes() {
		$meta_key = 'test_revisioned_meta';

		register_post_meta(
			'post',
			$meta_key,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'revisions_enabled' => true,
			)
		);

		try {
			$post_id = self::factory()->post->create(
				array(
					'post_author'  => self::$author_id,
					'post_status'  => 'draft',
					'post_title'   => 'Meta Title',
					'post_content' => '<p>Unchanged content.</p>',
					'post_excerpt' => '',
				)
			);
			$this->set_post_modified_gmt( $post_id, '2026-01-01 10:00:00' );
			update_post_meta( $post_id, $meta_key, 'original value' );

			wp_set_current_user( self::$author_id );

			$autosave_id = wp_create_post_autosave(
				array(
					'post_ID'     => $post_id,
					'post_type'   => 'post',
					'post_author' => self::$author_id,
					'post_title'  => 'Meta Title',
					'content'     => '<p>Unchanged content.</p>',
				)
			);
			$this->assertIsInt( $autosave_id );
			$this->set_post_modified_gmt( $autosave_id, '2026-01-01 10:05:00' );
			update_metadata( 'post', $autosave_id, $meta_key, 'autosaved value' );

			$post     = get_post( $post_id );
			$autosave = get_post( $autosave_id );
			$this->assertGreaterThan( $post->post_modified_gmt, $autosave->post_modified_gmt );

			$setting = wp_get_block_editor_autosave( $post );

			$this->assertIsArray( $setting );
			$this->assertSame( get_edit_post_link( $autosave_id ), $setting['editLink'] );
			$this->assertNotNull( get_post( $autosave_id ) );
		} finally {
			unregister_post_meta( 'post', $meta_key );
		}
	}

	/**
	 * Tests that an older autosave with only revision-enabled post meta changes is preserved after a takeover save.
	 *
	 * @ticket 67101
	 */
	public function test_should_preserve_older_autosave_with_revisioned_meta_after_takeover_save() {
		$meta_key = 'test_revisioned_meta_takeover';

		register_post_meta(
			'post',
			$meta_key,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'revisions_enabled' => true,
			)
		);

		try {
			$post_id = self::factory()->post->create(
				array(
					'post_author'  => self::$author_id,
					'post_status'  => 'draft',
					'post_title'   => 'Meta Title',
					'post_content' => '<p>Unchanged content.</p>',
					'post_excerpt' => '',
				)
			);
			$this->set_post_modified_gmt( $post_id, '2026-01-01 10:00:00' );
			update_post_meta( $post_id, $meta_key, 'original value' );

			wp_set_current_user( self::$author_id );

			$autosave_id = wp_create_post_autosave(
				array(
					'post_ID'     => $post_id,
					'post_type'   => 'post',
					'post_author' => self::$author_id,
					'post_title'  => 'Meta Title',
					'content'     => '<p>Unchanged content.</p>',
				)
			);
			$this->assertIsInt( $autosave_id );
			$this->set_post_modified_gmt( $autosave_id, '2026-01-01 10:05:00' );
			update_metadata( 'post', $autosave_id, $meta_key, 'author unsaved meta' );

			// Simulate the editor taking over and saving a newer version.
			wp_set_current_user( self::$editor_id );
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_title'   => 'Meta Title',
					'post_content' => '<p>Unchanged content.</p>',
				)
			);
			$this->set_post_modified_gmt( $post_id, '2026-01-01 10:10:00' );
			update_post_meta( $post_id, $meta_key, 'editor saved meta' );

			$post     = get_post( $post_id );
			$autosave = get_post( $autosave_id );
			$this->assertLessThan( $post->post_modified_gmt, $autosave->post_modified_gmt );

			wp_set_current_user( self::$author_id );
			$setting = wp_get_block_editor_autosave( $post );

			$this->assertIsArray( $setting );
			$this->assertSame( get_edit_post_link( $autosave_id ), $setting['editLink'] );
			$this->assertNotNull( get_post( $autosave_id ) );
		} finally {
			unregister_post_meta( 'post', $meta_key );
		}
	}

	/**
	 * Tests that an older differing autosave is preserved when revisions are disabled and `_edit_last` is missing or stale.
	 *
	 * @ticket 67101
	 */
	public function test_should_preserve_older_differing_autosave_when_revisions_disabled_and_edit_last_unreliable() {
		add_filter( 'wp_revisions_to_keep', '__return_zero' );

		try {
			$post_id = self::factory()->post->create(
				array(
					'post_author'  => self::$author_id,
					'post_status'  => 'draft',
					'post_title'   => 'No Revisions Title',
					'post_content' => '<p>Initial.</p>',
					'post_excerpt' => '',
				)
			);
			$this->set_post_modified_gmt( $post_id, '2026-01-01 10:00:00' );

			// Stale `_edit_last` pointing to the author (as happens when a subsequent REST takeover save runs).
			update_post_meta( $post_id, '_edit_last', self::$author_id );

			wp_set_current_user( self::$author_id );

			$autosave_id = wp_create_post_autosave(
				array(
					'post_ID'     => $post_id,
					'post_type'   => 'post',
					'post_author' => self::$author_id,
					'post_title'  => 'No Revisions Title',
					'content'     => '<p>Author unsaved text.</p>',
				)
			);
			$this->assertIsInt( $autosave_id );
			$this->set_post_modified_gmt( $autosave_id, '2026-01-01 10:05:00' );

			// Editor takes over via REST API; revisions are disabled and `_edit_last` remains stale.
			wp_set_current_user( self::$editor_id );
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
			$request->set_param( 'content', '<p>Editor saved via REST.</p>' );
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$this->set_post_modified_gmt( $post_id, '2026-01-01 10:10:00' );

			$post     = get_post( $post_id );
			$autosave = get_post( $autosave_id );
			$this->assertLessThan( $post->post_modified_gmt, $autosave->post_modified_gmt );

			wp_set_current_user( self::$author_id );
			$setting = wp_get_block_editor_autosave( $post );
			$this->assertIsArray( $setting );
			$this->assertSame( get_edit_post_link( $autosave_id ), $setting['editLink'] );
			$this->assertNotNull( get_post( $autosave_id ) );

			// Also verify when `_edit_last` is completely missing.
			delete_post_meta( $post_id, '_edit_last' );
			$setting_without_meta = wp_get_block_editor_autosave( $post );
			$this->assertIsArray( $setting_without_meta );
			$this->assertNotNull( get_post( $autosave_id ) );
		} finally {
			remove_filter( 'wp_revisions_to_keep', '__return_zero' );
		}
	}
}
