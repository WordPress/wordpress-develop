<?php

/**
 * Tests for sanitize_comment_cookies().
 *
 * @group comment
 *
 * @covers ::sanitize_comment_cookies
 */
class Comment_SanitizeCommentCookies_Test extends WP_UnitTestCase {

	/**
	 * Original $_COOKIE values.
	 *
	 * @var array
	 */
	private $orig_cookie;

	public function set_up() {
		parent::set_up();

		$this->orig_cookie = $_COOKIE;
	}

	public function tear_down() {
		$_COOKIE = $this->orig_cookie;

		parent::tear_down();
	}

	/**
	 * Tests that string cookies are sanitized.
	 *
	 * @ticket 66983
	 */
	public function test_sanitizes_string_cookies() {
		$_COOKIE[ 'comment_author_' . COOKIEHASH ]       = ' Author "Name" ';
		$_COOKIE[ 'comment_author_email_' . COOKIEHASH ] = ' author@example.com ';
		$_COOKIE[ 'comment_author_url_' . COOKIEHASH ]   = 'example.com';

		sanitize_comment_cookies();

		$this->assertSame( 'Author &quot;Name&quot;', $_COOKIE[ 'comment_author_' . COOKIEHASH ] );
		$this->assertSame( 'author@example.com', $_COOKIE[ 'comment_author_email_' . COOKIEHASH ] );
		$this->assertSame( 'http://example.com', $_COOKIE[ 'comment_author_url_' . COOKIEHASH ] );
	}

	/**
	 * Tests that a comment author email cookie sent as an array is ignored.
	 *
	 * @ticket 66983
	 *
	 * @covers ::wp_get_current_commenter
	 */
	public function test_ignores_non_string_email_cookie() {
		$_COOKIE[ 'comment_author_email_' . COOKIEHASH ] = array( 'author@example.com' );

		sanitize_comment_cookies();

		$commenter = wp_get_current_commenter();

		$this->assertSame( '', $commenter['comment_author_email'] );
	}
}
