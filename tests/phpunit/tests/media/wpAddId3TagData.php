<?php
/**
 * Tests for the `wp_add_id3_tag_data()` function.
 *
 * @group media
 * @covers ::wp_add_id3_tag_data
 */
class Tests_Media_WpAddId3TagData extends WP_UnitTestCase {

	/**
	 * Performs cleanup after each test.
	 */
	public function tear_down() {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Test that wp_add_id3_tag_data handles non-string data without fatal error.
	 *
	 * @ticket 63529
	 */
	public function test_wp_add_id3_tag_data_handles_non_string_data() {
		$metadata = array();

		// Simulate ID3 data with array values that cause wp_kses_post to fail
		$data = array(
			'id3v2' => array(
				'comments' => array(
					'artist'          => 'The Northern Lights Ensemble',
					'album'           => 'Horizons and Beyond',
					'title'           => 'Aurora Rising',
					'involved_people' => array(
						array(
							'role' => 'Mastered by Lead Audio Engineer',
							'name' => 'Emma Clarke',
						),
						array(
							'role' => 'Mixed by Senior Sound Designer',
							'name' => 'Daniel Perez',
						),
					),
				),
			),
		);

		// This should not cause a fatal error when wp_kses_post receives array values
		wp_add_id3_tag_data( $metadata, $data );

		// Verify the function handled the array data gracefully
		$this->assertIsArray( $metadata );
		$this->assertArrayHasKey( 'artist', $metadata );
		$this->assertArrayHasKey( 'album', $metadata );
		$this->assertArrayHasKey( 'title', $metadata );
		$this->assertArrayHasKey( 'involved_people', $metadata );
	}

	/**
	 * Tests that the UTF-8 converted tags from getID3 are preferred over the raw ID3v1 comments.
	 *
	 * @ticket 64842
	 */
	public function test_wp_add_id3_tag_data_prefers_utf8_converted_tags() {
		$metadata = array();
		$data     = array(
			'id3v1' => array(
				'comments' => array(
					'title'  => array( "Tr\xE4ume" ),
					'artist' => array( "J\xFCrgen" ),
				),
			),
			'tags'  => array(
				'id3v1' => array(
					'title'  => array( 'Träume' ),
					'artist' => array( 'Jürgen' ),
				),
			),
		);

		wp_add_id3_tag_data( $metadata, $data );

		$this->assertSame( 'Träume', $metadata['title'] );
		$this->assertSame( 'Jürgen', $metadata['artist'] );
	}

	/**
	 * Tests that the raw comments are used when getID3 provided no converted tags.
	 *
	 * @ticket 64842
	 */
	public function test_wp_add_id3_tag_data_falls_back_to_raw_comments_without_tags() {
		$metadata = array();
		$data     = array(
			'id3v2' => array(
				'comments' => array(
					'title' => array( 'Aurora Rising' ),
				),
			),
		);

		wp_add_id3_tag_data( $metadata, $data );

		$this->assertSame( 'Aurora Rising', $metadata['title'] );
	}

	/**
	 * Tests that a Latin-1 encoded ID3v1 tag is read as valid UTF-8.
	 *
	 * @ticket 64842
	 *
	 * @covers ::wp_read_audio_metadata
	 */
	public function test_wp_read_audio_metadata_converts_id3v1_latin1_tags_to_utf8() {
		$id3v1_tag = 'TAG'
			. str_pad( "Tr\xE4ume \xE4\xF6\xFC\xDF", 30, "\0" )
			. str_pad( "J\xFCrgen M\xFCller", 30, "\0" )
			. str_pad( "Gr\xFC\xDFe aus K\xF6ln", 30, "\0" )
			. '2020'
			. str_pad( '', 30, "\0" )
			. "\xFF";

		$file = wp_tempnam( 'id3v1' );
		file_put_contents( $file, file_get_contents( DIR_TESTDATA . '/uploads/small-audio.mp3' ) . $id3v1_tag );

		$metadata = wp_read_audio_metadata( $file );
		unlink( $file );

		$this->assertSame( 'Träume äöüß', $metadata['title'] );
		$this->assertSame( 'Jürgen Müller', $metadata['artist'] );
		$this->assertSame( 'Grüße aus Köln', $metadata['album'] );
		$this->assertSame( $metadata['title'], wp_check_invalid_utf8( $metadata['title'] ) );
	}
}
