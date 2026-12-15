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
	 * Tests that `the_attachment_link()` forwards `thumbnail` size and `false` permalink by default.
	 *
	 * @ticket 66757
	 */
	public function test_should_forward_default_thumbnail_size_and_permalink_false() {
		$captured = null;

		add_filter(
			'wp_get_attachment_link',
			static function ( $link_html, $post, $size, $permalink ) use ( &$captured ) {
				$captured = array(
					'post'      => $post,
					'size'      => $size,
					'permalink' => $permalink,
				);
				return $link_html;
			},
			10,
			4
		);

		$output = get_echo( 'the_attachment_link', array( self::$attachment_id ) );

		$this->assertNotEmpty( $output );
		$this->assertSame(
			array(
				'post'      => self::$attachment_id,
				'size'      => 'thumbnail',
				'permalink' => false,
			),
			$captured
		);
	}

	/**
	 * Tests that `the_attachment_link()` forwards `full` size when `$fullsize` is true.
	 *
	 * @ticket 66757
	 */
	public function test_should_forward_full_size_when_fullsize_is_true() {
		$captured = null;

		add_filter(
			'wp_get_attachment_link',
			static function ( $link_html, $post, $size, $permalink ) use ( &$captured ) {
				$captured = array(
					'post'      => $post,
					'size'      => $size,
					'permalink' => $permalink,
				);
				return $link_html;
			},
			10,
			4
		);

		get_echo( 'the_attachment_link', array( self::$attachment_id, true ) );

		$this->assertSame(
			array(
				'post'      => self::$attachment_id,
				'size'      => 'full',
				'permalink' => false,
			),
			$captured
		);
	}

	/**
	 * Tests that `the_attachment_link()` forwards `true` permalink when `$permalink` is true.
	 *
	 * @ticket 66757
	 */
	public function test_should_forward_permalink_true_when_permalink_is_true() {
		$captured = null;

		add_filter(
			'wp_get_attachment_link',
			static function ( $link_html, $post, $size, $permalink ) use ( &$captured ) {
				$captured = array(
					'post'      => $post,
					'size'      => $size,
					'permalink' => $permalink,
				);
				return $link_html;
			},
			10,
			4
		);

		get_echo( 'the_attachment_link', array( self::$attachment_id, false, false, true ) );

		$this->assertSame(
			array(
				'post'      => self::$attachment_id,
				'size'      => 'thumbnail',
				'permalink' => true,
			),
			$captured
		);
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
