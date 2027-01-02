<?php
/**
 * @group media
 * @covers ::wp_playlist_shortcode
 */
class Media_WpPlaylistShortcode_Test extends WP_UnitTestCase {
	public function tear_down() {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * @ticket 63583
	 */
	public function test_should_load_scripts_exactly_once_when_first_playlist_is_invalid() {
		global $wp_scripts;

		$attachment_id = self::factory()->attachment->create_upload_object(
			DIR_TESTDATA . '/uploads/small-audio.mp3'
		);

		wp_playlist_shortcode( array( 'ids' => '999999' ) );
		wp_playlist_shortcode( array( 'ids' => (string) $attachment_id ) );
		wp_playlist_shortcode( array( 'ids' => (string) $attachment_id ) );

		$queue_count = array_count_values( $wp_scripts->queue );

		$this->assertArrayHasKey( 'wp-playlist', $queue_count, 'wp-playlist handle should be in the queue.' );
		$this->assertSame( 1, $queue_count['wp-playlist'], 'The wp-playlist script handle should appear exactly once in the queue.' );
	}

	/**
	 * Tests that a playlist of a post's attached files is shown to visitors who can see the post.
	 *
	 * @ticket 67277
	 *
	 * @dataProvider data_should_show_attached_files_of_a_public_post
	 *
	 * @param string $role User role, or an empty string for a logged-out visitor.
	 * @param array  $atts Shortcode attributes, without the post ID.
	 */
	public function test_should_show_attached_files_of_a_public_post( $role, $atts ) {
		$post_id = self::factory()->post->create();
		$this->create_audio_attachment( $post_id );

		if ( $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		}

		$output = wp_playlist_shortcode( array_merge( $atts, array( 'id' => $post_id ) ) );

		$this->assertStringContainsString( '"title":"Song"', $output );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_show_attached_files_of_a_public_post() {
		return array(
			'logged-out visitor'              => array( '', array() ),
			'logged-out visitor, exclude set' => array( '', array( 'exclude' => '999999' ) ),
			'subscriber'                      => array( 'subscriber', array() ),
		);
	}

	/**
	 * Tests that a playlist of a post's attached files is not shown to visitors who cannot see the post.
	 *
	 * @ticket 67277
	 *
	 * @dataProvider data_should_not_show_attached_files_of_a_hidden_post
	 *
	 * @param array $post_args Arguments for the parent post.
	 */
	public function test_should_not_show_attached_files_of_a_hidden_post( $post_args ) {
		$post_id = self::factory()->post->create( $post_args );
		$this->create_audio_attachment( $post_id );

		$this->assertSame( '', wp_playlist_shortcode( array( 'id' => $post_id ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_should_not_show_attached_files_of_a_hidden_post() {
		return array(
			'private post'            => array( array( 'post_status' => 'private' ) ),
			'draft'                   => array( array( 'post_status' => 'draft' ) ),
			'password-protected post' => array( array( 'post_password' => 'secret' ) ),
		);
	}

	/**
	 * Creates an audio file attached to a post.
	 *
	 * @param int $post_id Parent post ID.
	 */
	private function create_audio_attachment( $post_id ) {
		self::factory()->attachment->create_object(
			'song.mp3',
			$post_id,
			array(
				'post_mime_type' => 'audio/mpeg',
				'post_title'     => 'Song',
			)
		);
	}
}
