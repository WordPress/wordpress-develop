<?php

/**
 * Tests that admin controls do not rely on inline event handlers.
 *
 * Inline event handlers cannot carry a nonce, so they are blocked by a Content
 * Security Policy that does not allow `'unsafe-inline'`.
 *
 * @group admin
 */
class Tests_Admin_InlineEventHandlers extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	private static $admin_id;

	/**
	 * @var WP_Post
	 */
	private static $post;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$post     = $factory->post->create_and_get( array( 'post_author' => self::$admin_id ) );

		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$admin_id );
	}

	/**
	 * Asserts that no element in the markup has an `on*` attribute.
	 *
	 * @param string $html Markup to check.
	 */
	private function assert_no_inline_event_handlers( $html ) {
		$processor = new WP_HTML_Tag_Processor( $html );
		$tags      = 0;

		while ( $processor->next_tag() ) {
			++$tags;
			$this->assertSame(
				array(),
				$processor->get_attribute_names_with_prefix( 'on' ),
				'A ' . $processor->get_tag() . ' element has an inline event handler.'
			);
		}

		$this->assertGreaterThan( 0, $tags, 'The markup should not be empty.' );
	}

	/**
	 * @ticket 51407
	 *
	 * @covers ::_wp_dashboard_recent_comments_row
	 */
	public function test_dashboard_reply_button_uses_data_attributes() {
		$comment = self::factory()->comment->create_and_get( array( 'comment_post_ID' => self::$post->ID ) );

		$GLOBALS['comment'] = $comment;
		$html               = get_echo( '_wp_dashboard_recent_comments_row', array( &$comment ) );

		$this->assert_no_inline_event_handlers( $html );

		$processor = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag( array( 'class_name' => 'comment-inline' ) ) );
		$this->assertSame( (string) $comment->comment_ID, $processor->get_attribute( 'data-comment-id' ) );
		$this->assertSame( (string) self::$post->ID, $processor->get_attribute( 'data-post-id' ) );
	}

	/**
	 * @ticket 51407
	 *
	 * @covers ::meta_form
	 */
	public function test_custom_fields_form_has_no_inline_event_handlers() {
		add_post_meta( self::$post->ID, 'a_public_key', 'value' );

		$html = get_echo( 'meta_form', array( self::$post ) );

		$this->assertStringContainsString( 'id="newmeta-button"', $html );
		$this->assert_no_inline_event_handlers( $html );
	}

	/**
	 * @ticket 51407
	 *
	 * @covers ::link_submit_meta_box
	 */
	public function test_link_delete_confirmation_is_an_escaped_attribute() {
		$name = 'O\'Brien "quoted" <b>';
		$link = (object) array(
			'link_id'      => 1,
			'link_url'     => 'http://example.org/',
			'link_name'    => $name,
			'link_visible' => 'Y',
		);

		$_GET['action'] = 'edit';
		add_filter( 'map_meta_cap', array( $this, 'allow_manage_links' ), 10, 2 );
		$html = get_echo( 'link_submit_meta_box', array( $link ) );
		unset( $_GET['action'] );

		$this->assert_no_inline_event_handlers( $html );

		$processor = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag( array( 'class_name' => 'submitdelete' ) ) );
		$this->assertStringContainsString( "'$name'", $processor->get_attribute( 'data-confirm' ) );
	}

	/**
	 * Maps `manage_links` to a capability that administrators have.
	 *
	 * @param string[] $caps Primitive capabilities required.
	 * @param string   $cap  Capability being checked.
	 * @return string[] Primitive capabilities required.
	 */
	public function allow_manage_links( $caps, $cap ) {
		return 'manage_links' === $cap ? array( 'manage_options' ) : $caps;
	}
}
