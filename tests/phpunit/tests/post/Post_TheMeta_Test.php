<?php

/**
 * Tests for the `the_meta()` function.
 *
 * @group post
 *
 * @covers ::the_meta
 */
class Post_TheMeta_Test extends WP_UnitTestCase {

	/**
	 * The ID of a post for testing.
	 *
	 * @var int
	 */
	private static $post_id;

	/**
	 * Creates a post for testing before any tests run.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$post_id = $factory->post->create();
	}

	/**
	 * Sets up the global post before each test.
	 */
	public function set_up() {
		parent::set_up();
		$this->go_to( get_permalink( self::$post_id ) );
		setup_postdata( get_post( self::$post_id ) );
	}

	/**
	 * Tests that `the_meta()` renders public custom fields, escapes HTML, and skips protected meta.
	 *
	 * @ticket 66757
	 *
	 * @expectedDeprecated the_meta
	 */
	public function test_should_display_public_meta_and_skip_protected_meta() {
		add_post_meta( self::$post_id, 'color', 'blue' );
		add_post_meta( self::$post_id, 'color', 'red' );
		add_post_meta( self::$post_id, 'note', '<b>bold</b>' );
		add_post_meta( self::$post_id, '_secret', 'hidden' );

		$output = get_echo( 'the_meta' );

		$expected = "<ul class='post-meta'>\n"
			. "<li><span class='post-meta-key'>color:</span> blue, red</li>\n"
			. "<li><span class='post-meta-key'>note:</span> &lt;b&gt;bold&lt;/b&gt;</li>\n"
			. "</ul>\n";

		$this->assertSame( $expected, $output );
	}

	/**
	 * Tests that `the_meta()` applies the `the_meta_key` filter with the expected arguments.
	 *
	 * @ticket 66757
	 *
	 * @expectedDeprecated the_meta
	 */
	public function test_should_apply_the_meta_key_filter() {
		add_post_meta( self::$post_id, 'mood', 'happy' );

		$captured = null;
		add_filter(
			'the_meta_key',
			static function ( $html, $key, $value ) use ( &$captured ) {
				$captured = array(
					'html'  => $html,
					'key'   => $key,
					'value' => $value,
				);
				return "<li class='custom'>filtered</li>\n";
			},
			10,
			3
		);

		$output = get_echo( 'the_meta' );

		$this->assertSame(
			array(
				'html'  => "<li><span class='post-meta-key'>mood:</span> happy</li>\n",
				'key'   => 'mood',
				'value' => 'happy',
			),
			$captured
		);
		$this->assertSame( "<ul class='post-meta'>\n<li class='custom'>filtered</li>\n</ul>\n", $output );
	}

	/**
	 * Tests that `the_meta()` outputs nothing when a post only has protected meta.
	 *
	 * @ticket 66757
	 *
	 * @expectedDeprecated the_meta
	 */
	public function test_should_output_nothing_when_only_protected_meta_exists() {
		add_post_meta( self::$post_id, '_internal', '1' );

		$this->assertSame( '', get_echo( 'the_meta' ) );
	}
}
