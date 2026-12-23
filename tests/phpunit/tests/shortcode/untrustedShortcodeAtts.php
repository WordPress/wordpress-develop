<?php

/**
 * Tests the encoding of attributes in shortcodes by users without `unfiltered_html`.
 *
 * @ticket 67185
 *
 * @group shortcode
 * @group kses
 *
 * @covers ::do_shortcode_tag
 * @covers ::_wp_encode_untrusted_shortcode_atts
 * @covers ::_wp_is_shortcode_text_untrusted
 * @covers ::_wp_mark_untrusted_shortcodes
 */
class Tests_Shortcode_UntrustedShortcodeAtts extends WP_UnitTestCase {

	const TYPED   = '[test a=\'" b="1\']';
	const RAW     = array( 'a' => '" b="1' );
	const ENCODED = array( 'a' => '&quot; b="1' );

	private static $admin;
	private static $author;

	/**
	 * Attributes the test shortcode received, one entry per call.
	 */
	private $calls = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$author = $factory->user->create( array( 'role' => 'author' ) );
		if ( is_multisite() ) {
			grant_super_admin( self::$admin );
		}
	}

	public function set_up() {
		parent::set_up();
		add_shortcode(
			'test',
			function ( $atts ) {
				$this->calls[] = $atts;
			}
		);
	}

	public function tear_down() {
		remove_shortcode( 'test' );
		remove_shortcode( 'loop' );
		parent::tear_down();
	}

	private function save( $user_id, $content, $args = array() ) {
		wp_set_current_user( $user_id );
		$args += array(
			'post_title'   => 'Title',
			'post_content' => $content,
			'post_status'  => 'publish',
		);
		return wp_insert_post( wp_slash( $args ) );
	}

	/**
	 * Returns the attributes that shortcodes receive when a post is shown.
	 */
	private function show( $post_id ) {
		$this->go_to( get_permalink( $post_id ) );
		$this->calls = array();
		while ( have_posts() ) {
			the_post();
			get_echo( 'the_content' );
		}
		return $this->calls;
	}

	/**
	 * @dataProvider data_attributes
	 */
	public function test_attributes( $typed, $raw, $encoded ) {
		$this->assertSame( array( $raw ), $this->show( $this->save( self::$admin, "[test $typed]" ) ), 'Saved by an administrator.' );
		$this->assertSame( array( $encoded ), $this->show( $this->save( self::$author, "[test $typed]" ) ), 'Saved by an author.' );

		$pattern = $this->save( self::$admin, "[test $typed]", array( 'post_type' => 'wp_block' ) );
		$this->assertSame( array( $raw ), $this->show( $this->save( self::$admin, "<!-- wp:block {\"ref\":$pattern} /-->" ) ), 'In a pattern by an administrator.' );
	}

	public static function data_attributes() {
		$apostrophe = array( 'a' => "Don't" );
		$json       = array( 'a' => '{"b":1}' );
		return array(
			'apostrophe'             => array( 'a="Don\'t"', $apostrophe, $apostrophe ),
			'JSON'                   => array( 'a=\'{"b":1}\'', $json, $json ),
			'equals sign after it'   => array( 'a=\'" b="1\'', self::RAW, self::ENCODED ),
			'equals sign in another' => array( '"\'" "c=1"', array( "'", 'c=1' ), array( '&#039;', 'c=1' ) ),
			'tag'                    => array( 'a="<b>c</b>"', array( 'a' => '<b>c</b>' ), array( 'a' => '&lt;b&gt;c&lt;/b&gt;' ) ),
		);
	}

	/**
	 * @dataProvider data_contents
	 */
	public function test_content_of_an_untrusted_post( $content ) {
		$page = $this->save( self::$admin, '<!-- wp:latest-posts {"displayPostContent":true,"displayPostContentRadio":"full_post"} /-->', array( 'post_type' => 'page' ) );
		add_shortcode(
			'loop',
			static function ( $atts, $content ) use ( $page ) {
				$GLOBALS['post'] = get_post( $page );
				return _wp_apply_block_content_filters( 'Text' ) . do_shortcode( $content );
			}
		);
		$post_id = $this->save( self::$author, $content );

		$this->assertSame( array( self::ENCODED ), $this->show( $post_id ), 'On its own page.' );
		$this->assertSame( array( self::ENCODED ), $this->show( $page ), 'In the Latest Posts block.' );
	}

	public static function data_contents() {
		return array(
			'joined after an empty embed'     => array( '[[embed][/embed]' . substr( self::TYPED, 1 ) ),
			'inside a shortcode with a loop'  => array( '[loop]' . self::TYPED . '[/loop]' ),
			'after a shortcode with no reset' => array( '[loop][/loop]' . self::TYPED ),
		);
	}

	/**
	 * @dataProvider data_blocks
	 */
	public function test_untrusted_text_in_a_trusted_post( $block, $filter = null ) {
		$pattern = $this->save( self::$author, self::TYPED, array( 'post_type' => 'wp_block' ) );
		$post_id = $this->save( self::$author, '[' . self::TYPED . ']', array( 'post_title' => "<code>[test\u{00A0}a='\" b=\"1']</code>" ) );
		wp_set_post_terms( $post_id, array( self::TYPED ) );
		update_post_meta( $post_id, 'footnotes', wp_slash( '[{"id":"a","content":"<code>&#91;test a=\'\u0022 b=\u00221\']</code>"}]' ) );
		if ( $filter ) {
			add_filter( 'the_content', $filter );
		}

		$block = str_replace( 'PATTERN', $pattern, $block );
		$query = '<!-- wp:query {"query":{"postType":"post"}} --><!-- wp:post-template -->' . $block . '<!-- /wp:post-template --><!-- /wp:query -->';
		$page  = $this->save( self::$admin, self::TYPED . $query, array( 'post_type' => 'page' ) );

		$this->assertSame( array( self::RAW, self::ENCODED ), $this->show( $page ) );
	}

	public static function data_blocks() {
		return array(
			'title'              => array( '<!-- wp:post-title /-->' ),
			'title, decoded'     => array( '<!-- wp:post-title /-->', 'html_entity_decode' ),
			'content'            => array( '<!-- wp:post-content /-->' ),
			'terms'              => array( '<!-- wp:post-terms {"term":"post_tag"} /-->' ),
			'footnotes, decoded' => array( '<!-- wp:footnotes /-->', 'html_entity_decode' ),
			'synced pattern'     => array( '<!-- wp:block {"ref":PATTERN} /-->' ),
		);
	}

	/**
	 * Plugins process shortcodes in these texts, also on the page of another post.
	 *
	 * @dataProvider data_filters
	 */
	public function test_text_counts_by_its_author( $hook, $type ) {
		$sources = array();
		foreach ( array( self::$admin, self::$author ) as $user_id ) {
			$sources[] = array(
				'post'    => $this->save( $user_id, 'Text' ),
				'comment' => self::factory()->comment->create( array( 'user_id' => self::$admin === $user_id ? $user_id : 0 ) ),
				'user'    => $user_id,
			)[ $type ];
		}
		wp_set_current_user( self::$admin );
		add_filter( $hook, 'html_entity_decode', 1 );
		add_filter( $hook, 'do_shortcode' );

		apply_filters( $hook, self::TYPED, $sources[0] );
		apply_filters( $hook, self::TYPED, $sources[1] );
		apply_filters( $hook, '&#91;' . substr( self::TYPED, 1 ), $sources[1] );
		$this->assertSame( array( self::RAW, self::ENCODED, self::ENCODED ), $this->calls );

		wp_cache_flush();
		apply_filters( $hook, 'Text' );
		$queries = get_num_queries();
		apply_filters( $hook, 'Text', $sources[1] );
		_wp_mark_untrusted_shortcodes_in_block( 'Text', array( 'attrs' => array( 'ref' => $sources[1] ) ), null );
		$this->assertSame( $queries, get_num_queries(), 'Text without a shortcode should cost no query.' );
	}

	public static function data_filters() {
		return array(
			array( 'the_title', 'post' ),
			array( 'get_the_excerpt', 'post' ),
			array( 'comment_text', 'comment' ),
			array( 'get_comment_text', 'comment' ),
			array( 'get_comment_excerpt', 'comment' ),
			array( 'get_comment_author', 'comment' ),
			array( 'get_the_author_display_name', 'user' ),
			array( 'get_the_author_description', 'user' ),
			array( 'get_the_author_user_description', 'user' ),
		);
	}

	public function test_site_text_on_the_page_of_an_untrusted_post() {
		add_filter( 'widget_text', 'do_shortcode' );
		$post_id = $this->save( self::$author, self::TYPED, array( 'post_title' => '[test]' ) );

		$this->show( $post_id );
		do_shortcode( self::TYPED );
		apply_filters( 'widget_text', self::TYPED );
		$this->assertSame( array( self::ENCODED, self::RAW, self::RAW ), $this->calls, 'The post, a footer and a widget.' );

		$this->go_to( get_permalink( $post_id ) );
		the_post();
		$this->calls = array();
		do_shortcode( get_the_content() );
		apply_filters( 'the_content', get_the_content(), 'context' );
		_wp_apply_block_content_filters( self::TYPED, 'template_part_header' );
		$this->assertSame( array( self::ENCODED, self::ENCODED, self::RAW ), $this->calls, 'The post twice and a template part.' );
		$this->assertSame( '[test]', get_the_title(), 'Only shortcodes inside another text are marked.' );
	}

	/**
	 * @covers ::wp_insert_post
	 * @covers ::wp_restore_post_revision
	 */
	public function test_when_a_post_becomes_untrusted() {
		$post_id = $this->save( self::$admin, self::TYPED );
		$update  = static function ( $user_id, $args ) use ( $post_id ) {
			wp_set_current_user( $user_id );
			wp_update_post( wp_slash( array( 'ID' => $post_id ) + $args ) );
		};

		$update( self::$author, array( 'menu_order' => 1 ) );
		$this->assertSame( array( self::RAW ), $this->show( $post_id ), 'The text is the same.' );

		add_filter( 'wp_doing_cron', '__return_true' );
		$update( 0, array( 'post_title' => 'Cron' ) );
		remove_filter( 'wp_doing_cron', '__return_true' );
		$this->assertSame( array( self::RAW ), $this->show( $post_id ), 'Updated by a scheduled task.' );

		foreach ( array( 'post_title', 'post_excerpt', 'post_content' ) as $field ) {
			delete_post_meta( $post_id, '_wp_kses_filtered' );
			$update( self::$author, array( $field => self::TYPED . 'Changed' ) );
			$this->assertSame( array( self::ENCODED ), $this->show( $post_id ), "Changed $field." );
		}

		$update( self::$admin, array( 'post_content' => self::TYPED ) );
		$this->assertSame( array( self::ENCODED ), $this->show( $post_id ), 'Edited by an administrator afterwards.' );
	}

	public function test_revisions_of_an_untrusted_user() {
		$post_id  = $this->save( self::$admin, 'Text' );
		$args     = array(
			'post_type'   => 'revision',
			'post_status' => 'inherit',
			'post_parent' => $post_id,
			'post_name'   => "$post_id-autosave-v1",
		);
		$revision = $this->save( self::$author, self::TYPED, $args );

		$this->go_to( get_permalink( $post_id ) );
		$GLOBALS['post'] = get_post( $revision );
		apply_filters( 'the_content', self::TYPED );

		$GLOBALS['post'] = get_post( $post_id );
		apply_filters( 'the_content', self::TYPED );
		$GLOBALS['wp_query']->is_preview = true;
		apply_filters( 'the_content', self::TYPED );

		$this->assertSame( array( self::ENCODED, self::RAW, self::ENCODED ), $this->calls, 'The revision, the post and its preview.' );

		wp_set_current_user( self::$admin );
		wp_restore_post_revision( $revision );
		$this->assertSame( array( self::ENCODED ), $this->show( $post_id ), 'Restored by an administrator.' );
	}

	public function test_filter_turns_it_off_for_a_shortcode() {
		add_filter(
			'encode_untrusted_shortcode_atts',
			static function ( $encode, $tag ) {
				return 'test' !== $tag;
			},
			10,
			2
		);

		$this->assertSame( array( self::RAW ), $this->show( $this->save( self::$author, self::TYPED ) ) );
	}
}
