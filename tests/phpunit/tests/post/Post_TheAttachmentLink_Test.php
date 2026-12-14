<?php

/**
 * Tests for the `the_attachment_link()` function.
 *
 * @group post
 * @group media
 *
 * @covers ::the_attachment_link
 */
class Post_TheAttachmentLink_Test extends WP_UnitTestCase {

	/**
	 * The ID of an attachment for testing.
	 *
	 * @var int
	 */
	private static $attachment_id;

	/**
	 * Creates an attachment for testing before any tests run.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		global $wpdb;

		self::$attachment_id = $factory->attachment->create();
		$wpdb->update(
			$wpdb->posts,
			array( 'guid' => home_url( '/?attachment_id=' . self::$attachment_id ) ),
			array( 'ID' => self::$attachment_id )
		);
		clean_post_cache( self::$attachment_id );
	}

	/**
	 * Tests that `the_attachment_link()` outputs the thumbnail attachment link by default.
	 *
	 * @ticket 66757
	 */
	public function test_should_output_thumbnail_link_by_default() {
		$expected = wp_get_attachment_link( self::$attachment_id, 'thumbnail', false );
		$actual   = get_echo( 'the_attachment_link', array( self::$attachment_id ) );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Tests that `the_attachment_link()` outputs the full-size attachment link when `$fullsize` is true.
	 *
	 * @ticket 66757
	 */
	public function test_should_output_fullsize_link_when_fullsize_is_true() {
		$expected = wp_get_attachment_link( self::$attachment_id, 'full', false );
		$actual   = get_echo( 'the_attachment_link', array( self::$attachment_id, true ) );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Tests that `the_attachment_link()` uses the permalink when `$permalink` is true.
	 *
	 * @ticket 66757
	 */
	public function test_should_include_permalink_when_permalink_is_true() {
		$expected = wp_get_attachment_link( self::$attachment_id, 'thumbnail', true );
		$actual   = get_echo( 'the_attachment_link', array( self::$attachment_id, false, false, true ) );

		$this->assertSame( $expected, $actual );
		$this->assertStringContainsString( get_permalink( self::$attachment_id ), $actual );
	}

	/**
	 * Tests that `the_attachment_link()` triggers a deprecated argument notice when `$deprecated` is non-empty.
	 *
	 * @ticket 66757
	 *
	 * @expectedDeprecated the_attachment_link
	 */
	public function test_should_trigger_deprecated_argument_when_deprecated_is_used() {
		$expected = wp_get_attachment_link( self::$attachment_id, 'thumbnail', false );
		$actual   = get_echo( 'the_attachment_link', array( self::$attachment_id, false, true ) );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Tests that `the_attachment_link()` outputs 'Missing Attachment' for an invalid post ID.
	 *
	 * @ticket 66757
	 */
	public function test_should_output_missing_attachment_for_invalid_post() {
		$actual = get_echo( 'the_attachment_link', array( 0 ) );

		$this->assertSame( 'Missing Attachment', $actual );
	}
}
