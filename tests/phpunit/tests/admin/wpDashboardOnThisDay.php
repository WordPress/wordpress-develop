<?php
/**
 * Tests for the On This Day dashboard widget.
 *
 * @group admin
 * @group dashboard
 *
 * @covers ::wp_dashboard_on_this_day
 */
class Tests_Admin_wpDashboardOnThisDay extends WP_UnitTestCase {

	/**
	 * Author viewing the widget.
	 *
	 * @var int
	 */
	protected static $user_id;

	/**
	 * A second author.
	 *
	 * @var int
	 */
	protected static $other_user_id;

	/**
	 * A subscriber.
	 *
	 * @var int
	 */
	protected static $subscriber_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		require_once ABSPATH . 'wp-admin/includes/dashboard-on-this-day.php';

		self::$user_id       = $factory->user->create(
			array(
				'display_name' => 'Current Writer',
				'role'         => 'author',
			)
		);
		self::$other_user_id = $factory->user->create(
			array(
				'display_name' => 'Guest Writer',
				'role'         => 'author',
			)
		);
		self::$subscriber_id = $factory->user->create( array( 'role' => 'subscriber' ) );
	}

	public function set_up() {
		parent::set_up();

		set_current_screen( 'dashboard' );
		wp_set_current_user( self::$user_id );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_meta_boxes'] );
		remove_filter( 'postbox_classes_dashboard_dashboard_on_this_day', 'wp_dashboard_on_this_day_postbox_closed' );

		parent::tear_down();
	}

	/**
	 * Creates a post on today's month and day in a previous year.
	 *
	 * @param int   $author_id Author ID.
	 * @param int   $years_ago Number of years before today.
	 * @param array $post_args Additional post arguments.
	 * @return int Post ID.
	 */
	private function create_matching_post( $author_id, $years_ago = 1, $post_args = array() ) {
		$post_date = current_datetime()->modify( '-' . $years_ago . ' years' )->format( 'Y-m-d' ) . ' 12:00:00';

		return self::factory()->post->create(
			array_merge(
				array(
					'post_author'   => $author_id,
					'post_date'     => $post_date,
					'post_date_gmt' => get_gmt_from_date( $post_date ),
					'post_status'   => 'publish',
					'post_title'    => 'A memory',
				),
				$post_args
			)
		);
	}

	/**
	 * Creates a post from a different month and day than today.
	 *
	 * @param int $author_id Author ID.
	 * @return int Post ID.
	 */
	private function create_post_on_another_day( $author_id ) {
		$post_date = current_datetime()->modify( '-1 year -2 days' )->format( 'Y-m-d' ) . ' 12:00:00';

		return self::factory()->post->create(
			array(
				'post_author'   => $author_id,
				'post_date'     => $post_date,
				'post_date_gmt' => get_gmt_from_date( $post_date ),
				'post_status'   => 'publish',
			)
		);
	}

	/**
	 * Returns the widget's rendered markup.
	 *
	 * @return string
	 */
	private function render() {
		ob_start();
		wp_dashboard_on_this_day();
		return ob_get_clean();
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_get_posts
	 */
	public function test_get_posts_returns_posts_from_this_day_in_previous_years_newest_first() {
		$older = $this->create_matching_post( self::$user_id, 5 );
		$newer = $this->create_matching_post( self::$user_id, 1 );

		// Not matching: another day, this year, a draft, and a page.
		$other_day = current_datetime()->modify( '-1 year -2 days' )->format( 'Y-m-d 12:00:00' );
		self::factory()->post->create(
			array(
				'post_author' => self::$user_id,
				'post_date'   => $other_day,
			)
		);
		self::factory()->post->create(
			array(
				'post_author' => self::$user_id,
				'post_date'   => current_datetime()->format( 'Y-m-d H:i:s' ),
			)
		);
		$this->create_matching_post( self::$user_id, 2, array( 'post_status' => 'draft' ) );
		$this->create_matching_post( self::$user_id, 2, array( 'post_type' => 'page' ) );

		$this->assertSame( array( $newer, $older ), wp_list_pluck( wp_dashboard_on_this_day_get_posts( 'mine' ), 'ID' ) );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_get_posts
	 * @covers ::wp_dashboard_on_this_day_get_scope
	 */
	public function test_scope_defaults_to_the_current_users_posts() {
		$mine = $this->create_matching_post( self::$user_id );
		$this->create_matching_post( self::$other_user_id );

		$this->assertSame( 'mine', wp_dashboard_on_this_day_get_scope() );
		$this->assertSame( array( $mine ), wp_list_pluck( wp_dashboard_on_this_day_get_posts(), 'ID' ) );
		$this->assertCount( 2, wp_dashboard_on_this_day_get_posts( 'all' ) );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_set_scope
	 */
	public function test_set_scope_is_per_user_and_rejects_unknown_values() {
		$this->assertFalse( wp_dashboard_on_this_day_set_scope( 'nobody' ) );
		$this->assertTrue( wp_dashboard_on_this_day_set_scope( 'all' ) );
		$this->assertSame( 'all', wp_dashboard_on_this_day_get_scope() );

		wp_set_current_user( self::$other_user_id );
		$this->assertSame( 'mine', wp_dashboard_on_this_day_get_scope() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_hide_post
	 * @covers ::wp_dashboard_on_this_day_restore_posts
	 */
	public function test_hiding_a_post_is_per_user_and_can_be_undone() {
		$post_id = $this->create_matching_post( self::$user_id );

		$this->assertTrue( wp_dashboard_on_this_day_hide_post( $post_id ) );
		$this->assertSame( array(), wp_dashboard_on_this_day_get_posts( 'all' ) );

		wp_set_current_user( self::$other_user_id );
		$this->assertCount( 1, wp_dashboard_on_this_day_get_posts( 'all' ), 'Hiding a post should not affect other users.' );

		wp_set_current_user( self::$user_id );
		$this->assertTrue( wp_dashboard_on_this_day_restore_posts( $post_id ) );
		$this->assertCount( 1, wp_dashboard_on_this_day_get_posts( 'all' ) );
		$this->assertSame( array(), wp_dashboard_on_this_day_get_hidden_posts() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_restore_posts
	 */
	public function test_restore_without_an_id_restores_only_this_days_hidden_posts() {
		$other_day = $this->create_post_on_another_day( self::$user_id );

		wp_dashboard_on_this_day_hide_post( $this->create_matching_post( self::$user_id, 1 ) );
		wp_dashboard_on_this_day_hide_post( $this->create_matching_post( self::$user_id, 2 ) );
		wp_dashboard_on_this_day_hide_post( $other_day );

		$this->assertCount( 3, wp_dashboard_on_this_day_get_hidden_posts() );
		$this->assertTrue( wp_dashboard_on_this_day_restore_posts() );
		$this->assertSame( array( $other_day ), wp_dashboard_on_this_day_get_hidden_posts(), 'Posts hidden from other days should stay hidden.' );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day
	 */
	public function test_restore_link_carries_the_number_of_posts_hidden_today() {
		wp_dashboard_on_this_day_hide_post( $this->create_matching_post( self::$user_id, 1 ) );
		wp_dashboard_on_this_day_hide_post( $this->create_matching_post( self::$user_id, 2 ) );
		wp_dashboard_on_this_day_hide_post( $this->create_post_on_another_day( self::$user_id ) );

		$this->assertStringContainsString( 'data-count="2"', $this->render() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day
	 */
	public function test_restore_link_is_not_shown_for_posts_hidden_on_other_days() {
		$this->create_matching_post( self::$user_id );
		wp_dashboard_on_this_day_hide_post( $this->create_post_on_another_day( self::$user_id ) );

		$this->assertStringNotContainsString( 'on_this_day_restore', $this->render() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_hide_post
	 */
	public function test_hide_post_rejects_posts_that_cannot_be_listed() {
		$published = $this->create_matching_post( self::$user_id );
		$draft     = $this->create_matching_post( self::$other_user_id, 1, array( 'post_status' => 'draft' ) );
		$page      = $this->create_matching_post( self::$user_id, 1, array( 'post_type' => 'page' ) );

		$this->assertFalse( wp_dashboard_on_this_day_hide_post( 0 ), 'Zero should be rejected.' );
		$this->assertFalse( wp_dashboard_on_this_day_hide_post( -$published ), 'A negative ID should be rejected.' );
		$this->assertFalse( wp_dashboard_on_this_day_hide_post( PHP_INT_MAX ), 'An unknown ID should be rejected.' );
		$this->assertFalse( wp_dashboard_on_this_day_hide_post( $draft ), 'A draft should be rejected.' );
		$this->assertFalse( wp_dashboard_on_this_day_hide_post( $page ), 'A page should be rejected.' );
		$this->assertSame( array(), wp_dashboard_on_this_day_get_hidden_posts() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_should_show_scope_switch
	 */
	public function test_scope_switch_is_hidden_when_only_the_current_user_published() {
		$this->create_matching_post( self::$user_id );

		$this->assertFalse( wp_dashboard_on_this_day_should_show_scope_switch() );
		$this->assertStringNotContainsString( 'on-this-day-scope', $this->render() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_should_show_scope_switch
	 */
	public function test_scope_switch_is_shown_when_someone_else_published() {
		$this->create_matching_post( self::$user_id );
		$this->create_matching_post( self::$other_user_id );

		$this->assertTrue( wp_dashboard_on_this_day_should_show_scope_switch() );
		$this->assertStringContainsString( 'on-this-day-scope', $this->render() );
	}

	/**
	 * A user with no posts on the day sees everyone's posts instead, with a
	 * note and without the switch, whichever view they last chose.
	 *
	 * @covers ::wp_dashboard_on_this_day_has_content
	 * @covers ::wp_dashboard_on_this_day_shows_others_instead
	 */
	public function test_widget_shows_others_posts_when_the_user_has_none() {
		$this->create_matching_post( self::$other_user_id );
		$this->create_matching_post( self::$other_user_id, 2 );

		$this->assertTrue( wp_dashboard_on_this_day_has_content() );
		$this->assertSame( 'mine', wp_dashboard_on_this_day_get_scope() );
		$this->assertTrue( wp_dashboard_on_this_day_shows_others_instead() );
		$this->assertFalse( wp_dashboard_on_this_day_should_show_scope_switch() );

		$output = $this->render();

		$this->assertSame( 2, substr_count( $output, 'class="on-this-day-post"' ), "Others' posts should be listed." );
		$this->assertStringContainsString( 'so here are posts by others.', $output );
		$this->assertStringContainsString( 'Guest Writer', $output, 'Author names should be shown.' );
		$this->assertStringNotContainsString( 'on-this-day-scope', $output );
		$this->assertSame( 'mine', wp_dashboard_on_this_day_get_scope(), 'The stored view should not change.' );
	}

	/**
	 * A post the user hid still counts as theirs, so the switch stays.
	 *
	 * @covers ::wp_dashboard_on_this_day_shows_others_instead
	 */
	public function test_hidden_own_posts_keep_the_switch() {
		wp_dashboard_on_this_day_hide_post( $this->create_matching_post( self::$user_id ) );
		$this->create_matching_post( self::$other_user_id );

		$this->assertFalse( wp_dashboard_on_this_day_shows_others_instead() );
		$this->assertTrue( wp_dashboard_on_this_day_should_show_scope_switch() );

		$output = $this->render();

		$this->assertStringContainsString( 'You have hidden all posts from this day.', $output );
		$this->assertStringNotContainsString( 'on-this-day-note', $output );
	}

	/**
	 * Hiding every post by others shows the hidden message, not the note.
	 *
	 * @covers ::wp_dashboard_on_this_day_shows_others_instead
	 */
	public function test_note_is_not_shown_when_others_posts_are_all_hidden() {
		wp_dashboard_on_this_day_hide_post( $this->create_matching_post( self::$other_user_id ) );

		$output = $this->render();

		$this->assertStringContainsString( 'You have hidden all posts from this day.', $output );
		$this->assertStringNotContainsString( 'on-this-day-note', $output );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_has_content
	 */
	public function test_widget_has_no_content_on_an_empty_day() {
		$this->assertFalse( wp_dashboard_on_this_day_has_content() );
	}

	/**
	 * Hiding the last post of the day must keep the restore link reachable.
	 *
	 * @covers ::wp_dashboard_on_this_day_has_content
	 */
	public function test_widget_keeps_restore_link_after_hiding_every_post() {
		wp_dashboard_on_this_day_hide_post( $this->create_matching_post( self::$user_id ) );

		$this->assertTrue( wp_dashboard_on_this_day_has_content() );

		$output = $this->render();

		$this->assertStringContainsString( 'You have hidden all posts from this day.', $output );
		$this->assertStringContainsString( 'on_this_day_restore=1', $output );
	}

	public function test_widget_groups_posts_by_year_and_links_to_the_front_end() {
		$post_id = $this->create_matching_post( self::$user_id, 3, array( 'post_title' => 'Three <em>years</em>' ) );
		$year    = (int) current_datetime()->format( 'Y' ) - 3;

		$output = $this->render();

		$this->assertStringContainsString( '3 years ago <span class="on-this-day-year-number">' . $year . '</span>', $output );
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $post_id ) ) . '"', $output );
		$this->assertStringNotContainsString( 'post.php', $output );
		$this->assertStringContainsString( 'data-post-id="' . $post_id . '"', $output );
		$this->assertStringContainsString( '>Hide</button>', $output );
		$this->assertStringNotContainsString( '<em>', $output, 'Titles should be escaped.' );
	}

	public function test_widget_shows_authors_only_for_everyone() {
		$this->create_matching_post( self::$user_id );
		$this->create_matching_post( self::$other_user_id );

		$output = $this->render();

		$this->assertStringNotContainsString( 'Current Writer', $output, 'My posts should not show the author name.' );
		$this->assertStringNotContainsString( 'Guest Writer', $output, 'My posts should not show other authors.' );

		wp_dashboard_on_this_day_set_scope( 'all' );

		$output = $this->render();

		$this->assertStringContainsString( 'Current Writer', $output, 'Everyone should name the current user on their posts.' );
		$this->assertStringContainsString( 'Guest Writer', $output, 'Everyone should name other authors.' );
	}

	/**
	 * Only the selected scope's posts are loaded in full. Other checks fetch at
	 * most one post ID.
	 *
	 * @covers ::wp_dashboard_on_this_day_setup
	 * @covers ::wp_dashboard_on_this_day
	 */
	public function test_only_the_selected_scopes_posts_are_loaded() {
		$this->create_matching_post( self::$user_id );
		$this->create_matching_post( self::$other_user_id );
		$this->create_matching_post( self::$other_user_id, 2 );

		$queries = array();
		$capture = static function ( $query ) use ( &$queries ) {
			$queries[] = $query->query_vars;
		};

		add_action( 'pre_get_posts', $capture );
		wp_dashboard_on_this_day_setup();
		$output = $this->render();
		remove_action( 'pre_get_posts', $capture );

		$full = array_filter(
			$queries,
			static function ( $query_vars ) {
				return 'ids' !== $query_vars['fields'];
			}
		);

		$this->assertCount( 1, $full, 'Only one query should load posts in full.' );
		$full = reset( $full );
		$this->assertSame( self::$user_id, (int) $full['author'], 'The full query should be for the selected scope.' );
		$this->assertFalse( $full['update_post_meta_cache'], 'Post meta should not be primed.' );
		$this->assertFalse( $full['update_post_term_cache'], 'Terms should not be primed.' );

		foreach ( $queries as $query_vars ) {
			if ( 'ids' === $query_vars['fields'] ) {
				$this->assertSame( 1, $query_vars['posts_per_page'], 'Checks should fetch at most one ID.' );
			}
		}

		$this->assertSame( 1, substr_count( $output, 'class="on-this-day-post"' ) );
		$this->assertStringContainsString( 'on-this-day-scope', $output );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_get_posts
	 */
	public function test_terms_are_primed_when_permalinks_use_categories() {
		$this->set_permalink_structure( '/%category%/%postname%/' );
		$this->create_matching_post( self::$user_id );

		$term_cache = null;
		$capture    = static function ( $query ) use ( &$term_cache ) {
			$term_cache = $query->query_vars['update_post_term_cache'];
		};

		add_action( 'pre_get_posts', $capture );
		wp_dashboard_on_this_day_get_posts( 'mine' );
		remove_action( 'pre_get_posts', $capture );

		$this->assertTrue( $term_cache );
	}

	public function test_widget_shows_no_authors_when_only_the_current_user_published() {
		$this->create_matching_post( self::$user_id );
		wp_dashboard_on_this_day_set_scope( 'all' );

		$this->assertStringNotContainsString( 'on-this-day-post-author', $this->render() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_get_query_args
	 */
	public function test_number_of_posts_filter() {
		$this->create_matching_post( self::$user_id, 1 );
		$this->create_matching_post( self::$user_id, 2 );
		$this->create_matching_post( self::$user_id, 3 );

		$this->assertCount( 3, wp_dashboard_on_this_day_get_posts( 'mine' ), 'All posts should be shown by default.' );

		add_filter(
			'wp_dashboard_on_this_day_number_of_posts',
			static function () {
				return 2;
			}
		);

		$this->assertCount( 2, wp_dashboard_on_this_day_get_posts( 'mine' ) );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_widget_is_registered_on_an_empty_day() {
		wp_dashboard_on_this_day_setup();

		$this->assertTrue( isset( $GLOBALS['wp_meta_boxes']['dashboard']['normal']['core']['dashboard_on_this_day'] ) );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_widget_is_not_registered_when_disabled() {
		add_filter( 'wp_dashboard_on_this_day_enabled', '__return_false' );

		wp_dashboard_on_this_day_setup();

		$this->assertFalse( isset( $GLOBALS['wp_meta_boxes']['dashboard']['normal']['core']['dashboard_on_this_day'] ) );
	}

	/**
	 * Fakes the site's published post count.
	 *
	 * @param int $count Number of published posts.
	 */
	private function set_published_post_count( $count ) {
		add_filter(
			'wp_count_posts',
			static function ( $counts, $type ) use ( $count ) {
				if ( 'post' === $type ) {
					$counts          = clone $counts;
					$counts->publish = $count;
				}

				return $counts;
			},
			10,
			2
		);
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_is_enabled
	 */
	public function test_widget_is_enabled_up_to_100000_published_posts() {
		$this->set_published_post_count( 100000 );

		$this->assertTrue( wp_dashboard_on_this_day_is_enabled() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_is_enabled
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_widget_is_turned_off_above_100000_published_posts() {
		$this->set_published_post_count( 100001 );

		wp_dashboard_on_this_day_setup();

		$this->assertFalse( wp_dashboard_on_this_day_is_enabled() );
		$this->assertFalse( isset( $GLOBALS['wp_meta_boxes']['dashboard']['normal']['core']['dashboard_on_this_day'] ), 'The widget should not be registered.' );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_is_enabled
	 */
	public function test_enabled_filter_can_turn_the_widget_on_for_large_sites() {
		$this->set_published_post_count( 100001 );
		add_filter( 'wp_dashboard_on_this_day_enabled', '__return_true' );

		$this->assertTrue( wp_dashboard_on_this_day_is_enabled() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_widget_is_registered_for_subscribers() {
		wp_set_current_user( self::$subscriber_id );

		wp_dashboard_on_this_day_setup();

		$this->assertTrue( isset( $GLOBALS['wp_meta_boxes']['dashboard']['normal']['core']['dashboard_on_this_day'] ) );
	}

	/**
	 * Users who cannot write posts always see everyone's posts, without the switch.
	 *
	 * @covers ::wp_dashboard_on_this_day_get_scope
	 * @covers ::wp_dashboard_on_this_day_should_show_scope_switch
	 */
	public function test_subscribers_see_everyones_posts_without_the_switch() {
		$this->create_matching_post( self::$user_id );
		$this->create_matching_post( self::$other_user_id );

		wp_set_current_user( self::$subscriber_id );
		wp_dashboard_on_this_day_set_scope( 'mine' );

		$this->assertSame( 'all', wp_dashboard_on_this_day_get_scope() );
		$this->assertFalse( wp_dashboard_on_this_day_should_show_scope_switch() );

		$output = $this->render();

		$this->assertSame( 2, substr_count( $output, 'class="on-this-day-post"' ) );
		$this->assertStringNotContainsString( 'on-this-day-scope', $output );
		$this->assertStringNotContainsString( 'on-this-day-note', $output, 'Subscribers should not get the note.' );
	}

	/**
	 * Returns the widget's postbox classes for the current user.
	 *
	 * @return string[]
	 */
	private function get_postbox_classes() {
		return explode( ' ', postbox_classes( 'dashboard_on_this_day', 'dashboard' ) );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_widget_is_collapsed_by_default_on_an_empty_day() {
		wp_dashboard_on_this_day_setup();

		$this->assertContains( 'closed', $this->get_postbox_classes() );
		$this->assertSame( '1', (string) get_user_option( 'dashboard_on_this_day_auto_closed' ) );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_widget_is_expanded_by_default_on_a_day_with_posts() {
		$this->create_matching_post( self::$user_id );

		wp_dashboard_on_this_day_setup();

		$this->assertNotContains( 'closed', $this->get_postbox_classes() );
	}

	/**
	 * A collapse applied on an empty day, and saved by postbox.js when another
	 * widget was toggled, is undone on the next day with posts.
	 *
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_automatic_collapse_is_undone_on_a_day_with_posts() {
		update_user_option( self::$user_id, 'closedpostboxes_dashboard', array( 'dashboard_on_this_day' ), true );
		update_user_option( self::$user_id, 'dashboard_on_this_day_auto_closed', 1 );
		$this->create_matching_post( self::$user_id );

		wp_dashboard_on_this_day_setup();

		$this->assertNotContains( 'closed', $this->get_postbox_classes() );
		$this->assertFalse( get_user_option( 'dashboard_on_this_day_auto_closed' ) );
	}

	/**
	 * Undoing an automatic collapse also clears the state postbox.js saved,
	 * so the widget does not look collapsed by the user on later loads.
	 *
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_automatic_collapse_stays_undone_on_later_loads() {
		update_user_option( self::$user_id, 'closedpostboxes_dashboard', array( 'dashboard_activity', 'dashboard_on_this_day' ), true );
		update_user_option( self::$user_id, 'dashboard_on_this_day_auto_closed', 1 );
		$this->create_matching_post( self::$user_id );

		wp_dashboard_on_this_day_setup();

		$this->assertSame( array( 'dashboard_activity' ), get_user_option( 'closedpostboxes_dashboard' ), 'Only the automatic collapse should be cleared.' );

		unset( $GLOBALS['wp_meta_boxes'] );
		wp_dashboard_on_this_day_setup();

		$this->assertNotContains( 'closed', $this->get_postbox_classes() );
		$this->assertFalse( $this->get_widget_args()['deferred'], 'The widget should render in place on later loads.' );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_user_collapse_is_kept_on_a_day_with_posts() {
		update_user_option( self::$user_id, 'closedpostboxes_dashboard', array( 'dashboard_on_this_day' ), true );
		$this->create_matching_post( self::$user_id );

		wp_dashboard_on_this_day_setup();

		$this->assertContains( 'closed', $this->get_postbox_classes() );
	}

	/**
	 * Returns the arguments the widget was registered with.
	 *
	 * @return array
	 */
	private function get_widget_args() {
		return $GLOBALS['wp_meta_boxes']['dashboard']['normal']['core']['dashboard_on_this_day']['args'];
	}

	/**
	 * Counts the On This Day queries run while a callback runs.
	 *
	 * @param callable $callback Callback.
	 * @return int Number of queries.
	 */
	private function count_queries( $callback ) {
		$count  = 0;
		$filter = static function ( $args ) use ( &$count ) {
			++$count;
			return $args;
		};

		add_filter( 'wp_dashboard_on_this_day_query_args', $filter );
		$callback();
		remove_filter( 'wp_dashboard_on_this_day_query_args', $filter );

		return $count;
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 * @covers ::wp_dashboard_on_this_day
	 */
	public function test_widget_turned_off_in_screen_options_runs_no_queries() {
		update_user_option( self::$user_id, 'metaboxhidden_dashboard', array( 'dashboard_on_this_day' ), true );
		$this->create_matching_post( self::$user_id );

		$queries = $this->count_queries(
			function () {
				wp_dashboard_on_this_day_setup();
				postbox_classes( 'dashboard_on_this_day', 'dashboard' );
				ob_start();
				wp_dashboard_on_this_day( '', array( 'args' => $this->get_widget_args() ) );
				$this->assertStringContainsString( 'widget-loading', ob_get_clean() );
			}
		);

		$this->assertTrue( $this->get_widget_args()['deferred'] );
		$this->assertSame( 0, $queries );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_widget_collapsed_by_the_user_runs_no_queries() {
		update_user_option( self::$user_id, 'closedpostboxes_dashboard', array( 'dashboard_on_this_day' ), true );
		$this->create_matching_post( self::$user_id );

		$queries = $this->count_queries( 'wp_dashboard_on_this_day_setup' );

		$this->assertTrue( $this->get_widget_args()['deferred'] );
		$this->assertSame( 0, $queries );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_setup
	 */
	public function test_widget_is_rendered_in_place_when_shown() {
		$this->create_matching_post( self::$user_id );

		wp_dashboard_on_this_day_setup();

		$this->assertFalse( $this->get_widget_args()['deferred'] );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_render_empty_state
	 */
	public function test_widget_shows_a_message_on_an_empty_day() {
		$this->assertStringContainsString( 'No posts were published on this day in previous years.', $this->render() );
	}

	/**
	 * @covers ::wp_dashboard_on_this_day_years_ago_label
	 */
	public function test_years_ago_label() {
		$year = (int) current_datetime()->format( 'Y' );

		$this->assertSame( '1 year ago', wp_dashboard_on_this_day_years_ago_label( $year - 1 ) );
		$this->assertSame( '10 years ago', wp_dashboard_on_this_day_years_ago_label( $year - 10 ) );
	}
}
