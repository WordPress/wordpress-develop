<?php
/**
 * @group author
 * @group user
 * @covers ::wp_list_authors
 */
class User_WpListAuthors_Test extends WP_UnitTestCase {
	public static $user_ids = array();
	public static $fred_id;
	public static $posts     = array();
	public static $user_urls = array();

	/*
	 * Defaults:
	 * 'orderby'       => 'name',
	 * 'order'         => 'ASC',
	 * 'number'        => null,
	 * 'optioncount'   => false,
	 * 'exclude_admin' => true,
	 * 'show_fullname' => false,
	 * 'hide_empty'    => true,
	 * 'echo'          => true,
	 * 'feed'          => [empty string],
	 * 'feed_image'    => [empty string],
	 * 'feed_type'     => [empty string],
	 * 'style'         => 'list',
	 * 'html'          => true,
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user_ids[] = $factory->user->create(
			array(
				'user_login'   => 'zack',
				'display_name' => 'zack',
				'role'         => 'author',
				'first_name'   => 'zack',
				'last_name'    => 'moon',
			)
		);
		self::$user_ids[] = $factory->user->create(
			array(
				'user_login'   => 'bob',
				'display_name' => 'bob',
				'role'         => 'author',
				'first_name'   => 'bob',
				'last_name'    => 'reno',
			)
		);
		self::$user_ids[] = $factory->user->create(
			array(
				'user_login'   => 'paul',
				'display_name' => 'paul',
				'role'         => 'author',
				'first_name'   => 'paul',
				'last_name'    => 'norris',
			)
		);
		self::$fred_id    = $factory->user->create(
			array(
				'user_login' => 'fred',
				'role'       => 'author',
			)
		);

		$count = 0;
		foreach ( self::$user_ids as $userid ) {
			$count = $count + 1;
			for ( $i = 0; $i < $count; $i++ ) {
				self::$posts[] = $factory->post->create(
					array(
						'post_type'   => 'post',
						'post_author' => $userid,
					)
				);
			}

			self::$user_urls[] = get_author_posts_url( $userid );
		}
	}

	public function test_wp_list_authors_default() {
		$expected['default'] =
			'<li><a href="' . self::$user_urls[1] . '">bob</a></li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a></li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a></li>';

		$this->assertSame( $expected['default'], wp_list_authors( array( 'echo' => false ) ) );
	}

	public function test_wp_list_authors_orderby() {
		$expected['post_count'] =
			'<li><a href="' . self::$user_urls[0] . '">zack</a></li>' .
			'<li><a href="' . self::$user_urls[1] . '">bob</a></li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a></li>';

		$this->assertSame(
			$expected['post_count'],
			wp_list_authors(
				array(
					'echo'    => false,
					'orderby' => 'post_count',
				)
			)
		);
	}

	public function test_wp_list_authors_order() {
		$expected['id'] =
			'<li><a href="' . self::$user_urls[2] . '">paul</a></li>' .
			'<li><a href="' . self::$user_urls[1] . '">bob</a></li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a></li>';

		$this->assertSame(
			$expected['id'],
			wp_list_authors(
				array(
					'echo'    => false,
					'orderby' => 'id',
					'order'   => 'DESC',
				)
			)
		);
	}

	public function test_wp_list_authors_optioncount() {
		$expected['optioncount'] =
			'<li><a href="' . self::$user_urls[1] . '">bob</a> (2)</li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a> (3)</li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a> (1)</li>';

		$this->assertSame(
			$expected['optioncount'],
			wp_list_authors(
				array(
					'echo'        => false,
					'optioncount' => 1,
				)
			)
		);
	}

	/**
	 * Ensures the 'optioncount' parameter does not throw an error when there are authors without posts.
	 *
	 * @ticket 57011
	 */
	public function test_wp_list_authors_optioncount_should_not_error_for_empty_authors() {
		/*
		 * The main purpose of this test is to ensure that the error below is not thrown:
		 *
		 * Error: Object of class stdClass could not be converted to string
		 *
		 * In place of direct testing we ensure `wp_list_authors()` returns a list of authors
		 * at least one of which is empty.
		 */
		$actual = wp_list_authors(
			array(
				'optioncount'   => true,
				'hide_empty'    => false,
				'exclude_admin' => false,
				'echo'          => false,
			)
		);
		$this->assertStringContainsString( '(0)', $actual );
	}

	/**
	 * Ensures the post count is formatted for the locale.
	 *
	 * @ticket 67299
	 *
	 * @dataProvider data_wp_list_authors_optioncount_locales
	 *
	 * @param string $locale   Locale to switch to.
	 * @param string $expected Expected post count.
	 */
	public function test_wp_list_authors_optioncount_is_formatted_for_the_locale( string $locale, string $expected ) {
		// Report a large count without creating that many posts.
		add_filter(
			'pre_wp_list_authors_post_counts_query',
			static function () {
				return array( self::$user_ids[1] => 1234 );
			}
		);

		switch_to_locale( $locale );

		$actual = wp_list_authors(
			array(
				'echo'        => false,
				'optioncount' => true,
			)
		);

		restore_previous_locale();

		$this->assertSame( '<li><a href="' . self::$user_urls[1] . '">bob</a> (' . $expected . ')</li>', $actual );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string, 1: string }>
	 */
	public static function data_wp_list_authors_optioncount_locales(): array {
		return array(
			'en_US' => array( 'en_US', '1,234' ),
			'de_DE' => array( 'de_DE', '1.234' ),
		);
	}

	public function test_wp_list_authors_exclude_admin() {
		self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_author' => 1,
			)
		);

		$expected['exclude_admin'] =
			'<li><a href="' . get_author_posts_url( 1 ) . '">admin</a></li>' .
			'<li><a href="' . self::$user_urls[1] . '">bob</a></li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a></li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a></li>';

		$this->assertSame(
			$expected['exclude_admin'],
			wp_list_authors(
				array(
					'echo'          => false,
					'exclude_admin' => 0,
				)
			)
		);
	}

	public function test_wp_list_authors_show_fullname() {
		$expected['show_fullname'] =
			'<li><a href="' . self::$user_urls[1] . '">bob reno</a></li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul norris</a></li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack moon</a></li>';

		$this->assertSame(
			$expected['show_fullname'],
			wp_list_authors(
				array(
					'echo'          => false,
					'show_fullname' => 1,
				)
			)
		);
	}

	public function test_wp_list_authors_hide_empty() {
		$fred_id = self::$fred_id;

		$expected['hide_empty'] =
			'<li><a href="' . self::$user_urls[1] . '">bob</a></li>' .
			'<li><a href="' . get_author_posts_url( $fred_id ) . '">fred</a></li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a></li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a></li>';

		$this->assertSame(
			$expected['hide_empty'],
			wp_list_authors(
				array(
					'echo'       => false,
					'hide_empty' => 0,
				)
			)
		);
	}

	public function test_wp_list_authors_echo() {
		$expected['echo'] =
			'<li><a href="' . self::$user_urls[1] . '">bob</a></li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a></li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a></li>';

		$this->expectOutputString( $expected['echo'] );
		wp_list_authors( array( 'echo' => true ) );
	}

	public function test_wp_list_authors_feed() {
		$url0 = get_author_feed_link( self::$user_ids[0] );
		$url1 = get_author_feed_link( self::$user_ids[1] );
		$url2 = get_author_feed_link( self::$user_ids[2] );

		$expected['feed'] =
			'<li><a href="' . self::$user_urls[1] . '">bob</a> (<a href="' . $url1 . '">link to feed</a>)</li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a> (<a href="' . $url2 . '">link to feed</a>)</li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a> (<a href="' . $url0 . '">link to feed</a>)</li>';

		$this->assertSame(
			$expected['feed'],
			wp_list_authors(
				array(
					'echo' => false,
					'feed' => 'link to feed',
				)
			)
		);
	}

	public function test_wp_list_authors_feed_image() {
		$url0 = get_author_feed_link( self::$user_ids[0] );
		$url1 = get_author_feed_link( self::$user_ids[1] );
		$url2 = get_author_feed_link( self::$user_ids[2] );

		$expected['feed_image'] =
			'<li><a href="' . self::$user_urls[1] . '">bob</a> <a href="' . $url1 . '"><img src="http://' . WP_TESTS_DOMAIN . '/path/to/a/graphic.png" style="border: none;" /></a></li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a> <a href="' . $url2 . '"><img src="http://' . WP_TESTS_DOMAIN . '/path/to/a/graphic.png" style="border: none;" /></a></li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a> <a href="' . $url0 . '"><img src="http://' . WP_TESTS_DOMAIN . '/path/to/a/graphic.png" style="border: none;" /></a></li>';

		$this->assertSame(
			$expected['feed_image'],
			wp_list_authors(
				array(
					'echo'       => false,
					'feed_image' => 'http://' . WP_TESTS_DOMAIN . '/path/to/a/graphic.png',
				)
			)
		);
	}

	/**
	 * @ticket 26538
	 */
	public function test_wp_list_authors_feed_type() {
		$url0 = get_author_feed_link( self::$user_ids[0], 'atom' );
		$url1 = get_author_feed_link( self::$user_ids[1], 'atom' );
		$url2 = get_author_feed_link( self::$user_ids[2], 'atom' );

		$expected['feed_type'] =
			'<li><a href="' . self::$user_urls[1] . '">bob</a> (<a href="' . $url1 . '">link to feed</a>)</li>' .
			'<li><a href="' . self::$user_urls[2] . '">paul</a> (<a href="' . $url2 . '">link to feed</a>)</li>' .
			'<li><a href="' . self::$user_urls[0] . '">zack</a> (<a href="' . $url0 . '">link to feed</a>)</li>';

		$this->assertSame(
			$expected['feed_type'],
			wp_list_authors(
				array(
					'echo'      => false,
					'feed'      => 'link to feed',
					'feed_type' => 'atom',
				)
			)
		);
	}

	public function test_wp_list_authors_style() {
		$expected['style'] =
			'<a href="' . self::$user_urls[1] . '">bob</a>, ' .
			'<a href="' . self::$user_urls[2] . '">paul</a>, ' .
			'<a href="' . self::$user_urls[0] . '">zack</a>';

		$this->assertSame(
			$expected['style'],
			wp_list_authors(
				array(
					'echo'  => false,
					'style' => 'none',
				)
			)
		);
	}

	public function test_wp_list_authors_html() {
		$expected['html'] = 'bob, paul, zack';

		$this->assertSame(
			$expected['html'],
			wp_list_authors(
				array(
					'echo' => false,
					'html' => 0,
				)
			)
		);
	}
}
