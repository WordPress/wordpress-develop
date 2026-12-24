<?php

/**
 * @group admin
 */
class Tests_Admin_IncludesPost extends WP_UnitTestCase {
	protected static $contributor_id;
	protected static $author_ids;
	protected static $editor_id;
	protected static $admin_id;
	protected static $post_id;

	protected static $user_ids = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user_ids   = $factory->user->create_many( 2, array( 'role' => 'author' ) );
		self::$author_ids = self::$user_ids;

		self::$contributor_id = $factory->user->create( array( 'role' => 'contributor' ) );
		self::$user_ids[]     = self::$contributor_id;
		self::$editor_id      = $factory->user->create( array( 'role' => 'editor' ) );
		self::$user_ids[]     = self::$editor_id;
		self::$admin_id       = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$user_ids[]     = self::$admin_id;

		self::$post_id = $factory->post->create();
	}

	public function test__wp_translate_postdata_cap_checks_contributor() {
		wp_set_current_user( self::$contributor_id );

		// Create new draft post.
		$_post_data                = array();
		$_post_data['post_author'] = self::$contributor_id;
		$_post_data['post_type']   = 'post';
		$_post_data['saveasdraft'] = true;

		$_results = _wp_translate_postdata( false, $_post_data );
		$this->assertNotWPError( $_results );
		$this->assertSame( $_post_data['post_author'], $_results['post_author'] );
		$this->assertSame( 'draft', $_results['post_status'] );

		// Submit post for approval.
		$_post_data                = array();
		$_post_data['post_author'] = self::$contributor_id;
		$_post_data['post_type']   = 'post';
		$_post_data['publish']     = true;

		$_results = _wp_translate_postdata( false, $_post_data );
		$this->assertNotWPError( $_results );
		$this->assertSame( $_post_data['post_author'], $_results['post_author'] );
		$this->assertSame( 'pending', $_results['post_status'] );

		// Create new draft post for another user.
		$_post_data                = array();
		$_post_data['post_author'] = self::$editor_id;
		$_post_data['post_type']   = 'post';
		$_post_data['saveasdraft'] = true;

		$_results = _wp_translate_postdata( false, $_post_data );
		$this->assertWPError( $_results );
		$this->assertSame( 'edit_others_posts', $_results->get_error_code() );
		$this->assertSame( 'Sorry, you are not allowed to create posts as this user.', $_results->get_error_message() );

		// Edit draft post for another user.
		$_post_data                = array();
		$_post_data['post_ID']     = self::factory()->post->create( array( 'post_author' => self::$editor_id ) );
		$_post_data['post_author'] = self::$editor_id;
		$_post_data['post_type']   = 'post';
		$_post_data['post_status'] = 'draft';
		$_post_data['saveasdraft'] = true;

		$_results = _wp_translate_postdata( true, $_post_data );
		$this->assertWPError( $_results );
		$this->assertSame( 'edit_others_posts', $_results->get_error_code() );
		$this->assertSame( 'Sorry, you are not allowed to edit posts as this user.', $_results->get_error_message() );
	}

	public function test__wp_translate_postdata_cap_checks_editor() {
		wp_set_current_user( self::$editor_id );

		// Create new draft post.
		$_post_data                = array();
		$_post_data['post_author'] = self::$editor_id;
		$_post_data['post_type']   = 'post';
		$_post_data['saveasdraft'] = true;

		$_results = _wp_translate_postdata( false, $_post_data );
		$this->assertNotWPError( $_results );
		$this->assertSame( $_post_data['post_author'], $_results['post_author'] );
		$this->assertSame( 'draft', $_results['post_status'] );

		// Publish post.
		$_post_data                = array();
		$_post_data['post_author'] = self::$editor_id;
		$_post_data['post_type']   = 'post';
		$_post_data['publish']     = true;

		$_results = _wp_translate_postdata( false, $_post_data );
		$this->assertNotWPError( $_results );
		$this->assertSame( $_post_data['post_author'], $_results['post_author'] );
		$this->assertSame( 'publish', $_results['post_status'] );

		// Create new draft post for another user.
		$_post_data                = array();
		$_post_data['post_author'] = self::$contributor_id;
		$_post_data['post_type']   = 'post';
		$_post_data['saveasdraft'] = true;

		$_results = _wp_translate_postdata( false, $_post_data );
		$this->assertNotWPError( $_results );
		$this->assertSame( $_post_data['post_author'], $_results['post_author'] );
		$this->assertSame( 'draft', $_results['post_status'] );

		// Edit draft post for another user.
		$_post_data                = array();
		$_post_data['post_ID']     = self::factory()->post->create( array( 'post_author' => self::$contributor_id ) );
		$_post_data['post_author'] = self::$contributor_id;
		$_post_data['post_type']   = 'post';
		$_post_data['post_status'] = 'draft';
		$_post_data['saveasdraft'] = true;

		$_results = _wp_translate_postdata( true, $_post_data );
		$this->assertNotWPError( $_results );
		$this->assertSame( $_post_data['post_author'], $_results['post_author'] );
		$this->assertSame( 'draft', $_results['post_status'] );
	}

	/**
	 * _wp_translate_postdata() should reject out-of-range time values.
	 *
	 * @dataProvider data_invalid_time_values
	 *
	 * @param string $unit  Time field to override: 'hh', 'mn' or 'ss'.
	 * @param string $value Invalid value.
	 */
	public function test__wp_translate_postdata_rejects_invalid_time( $unit, $value ) {
		wp_set_current_user( self::$editor_id );

		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_date'   => '2020-01-02 03:04:05',
			)
		);

		$_post_data = array(
			'post_ID'     => $post_id,
			'post_type'   => 'post',
			'post_status' => 'publish',
			'edit_date'   => '1',
			'aa'          => '2020',
			'mm'          => '01',
			'jj'          => '02',
			'hh'          => '03',
			'mn'          => '04',
			'ss'          => '05',
		);

		$_post_data[ $unit ] = $value;

		$result = _wp_translate_postdata( true, $_post_data );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_time', $result->get_error_code() );
		$this->assertSame( 'Invalid time.', $result->get_error_message() );
		$this->assertSame( '2020-01-02 03:04:05', get_post_field( 'post_date', $post_id ) );
		$this->assertSame( 'publish', get_post_field( 'post_status', $post_id ) );
	}

	/**
	 * _wp_translate_postdata() should still accept valid boundary time values.
	 */
	public function test__wp_translate_postdata_accepts_boundary_times() {
		wp_set_current_user( self::$editor_id );

		$post_id = self::factory()->post->create( array( 'post_date' => '2020-01-02 03:04:05' ) );

		foreach ( array( '00:00:00', '23:59:59', '7:8:9' ) as $time ) {
			list( $hh, $mn, $ss ) = explode( ':', $time );

			$result = _wp_translate_postdata(
				true,
				array(
					'post_ID'   => $post_id,
					'post_type' => 'post',
					'edit_date' => '1',
					'aa'        => '2021',
					'mm'        => '02',
					'jj'        => '03',
					'hh'        => $hh,
					'mn'        => $mn,
					'ss'        => $ss,
				)
			);

			$this->assertNotWPError( $result, "Time $time should be valid." );
			$this->assertSame( sprintf( '2021-02-03 %02d:%02d:%02d', $hh, $mn, $ss ), $result['post_date'] );
		}
	}

	/**
	 * Invalid time values should be rejected for custom post types too.
	 */
	public function test__wp_translate_postdata_rejects_invalid_time_for_custom_post_type() {
		register_post_type( 'wptests_cpt', array( 'public' => true ) );
		wp_set_current_user( self::$editor_id );

		$post_id = self::factory()->post->create(
			array(
				'post_type' => 'wptests_cpt',
				'post_date' => '2020-01-02 03:04:05',
			)
		);

		$result = _wp_translate_postdata(
			true,
			array(
				'post_ID'   => $post_id,
				'post_type' => 'wptests_cpt',
				'edit_date' => '1',
				'aa'        => '2020',
				'mm'        => '01',
				'jj'        => '02',
				'hh'        => '99',
				'mn'        => '04',
				'ss'        => '05',
			)
		);

		unregister_post_type( 'wptests_cpt' );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_time', $result->get_error_code() );
	}

	/**
	 * Invalid time should also be caught when the change is detected via the
	 * `hidden_*` fields, as sent by the classic editor, without `edit_date`.
	 */
	public function test__wp_translate_postdata_rejects_invalid_time_from_hidden_field_change() {
		wp_set_current_user( self::$editor_id );

		$post_id = self::factory()->post->create( array( 'post_date' => '2020-01-02 03:04:05' ) );

		$result = _wp_translate_postdata(
			true,
			array(
				'post_ID'   => $post_id,
				'post_type' => 'post',
				'aa'        => '2020',
				'mm'        => '01',
				'jj'        => '02',
				'hh'        => '99',
				'mn'        => '04',
				'ss'        => '05',
				'hidden_hh' => '03',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_time', $result->get_error_code() );
	}

	/**
	 * An invalid calendar date should keep returning `invalid_date`, not `invalid_time`.
	 */
	public function test__wp_translate_postdata_invalid_calendar_date_still_returns_invalid_date() {
		wp_set_current_user( self::$editor_id );

		$result = _wp_translate_postdata(
			true,
			array(
				'post_ID'   => self::$post_id,
				'post_type' => 'post',
				'edit_date' => '1',
				'aa'        => '2021',
				'mm'        => '02',
				'jj'        => '30',
				'hh'        => '10',
				'mn'        => '00',
				'ss'        => '00',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_date', $result->get_error_code() );
	}

	/**
	 * Empty time fields keep their legacy behavior of being treated as zero.
	 */
	public function test__wp_translate_postdata_treats_empty_time_fields_as_zero() {
		wp_set_current_user( self::$editor_id );

		$result = _wp_translate_postdata(
			true,
			array(
				'post_ID'   => self::$post_id,
				'post_type' => 'post',
				'edit_date' => '1',
				'aa'        => '2021',
				'mm'        => '02',
				'jj'        => '03',
				'hh'        => '',
				'mn'        => '',
				'ss'        => '',
			)
		);

		$this->assertNotWPError( $result );
		$this->assertSame( '2021-02-03 00:00:00', $result['post_date'] );
	}

	/**
	 * Saving without touching the date must not validate or modify the date.
	 */
	public function test__wp_translate_postdata_without_edit_date_ignores_time_fields() {
		wp_set_current_user( self::$editor_id );

		$result = _wp_translate_postdata(
			true,
			array(
				'post_ID'   => self::$post_id,
				'post_type' => 'post',
				'hh'        => '99',
			)
		);

		$this->assertNotWPError( $result );
		$this->assertArrayNotHasKey( 'post_date', $result );
	}

	/**
	 * Bulk edit sends no time fields and must keep working and keep existing dates.
	 */
	public function test_bulk_edit_posts_keeps_post_dates() {
		wp_set_current_user( self::$editor_id );

		$post_id = self::factory()->post->create( array( 'post_date' => '2020-01-02 03:04:05' ) );

		$result = bulk_edit_posts(
			array(
				'post'        => array( $post_id ),
				'post_status' => 'draft',
				'_status'     => '-1',
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( array( $post_id ), $result['updated'] );
		$this->assertSame( '2020-01-02 03:04:05', get_post_field( 'post_date', $post_id ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_invalid_time_values() {
		return array(
			'hour 99'        => array( 'hh', '99' ),
			'hour 24'        => array( 'hh', '24' ),
			'negative hour'  => array( 'hh', '-1' ),
			'minute 99'      => array( 'mn', '99' ),
			'minute 60'      => array( 'mn', '60' ),
			'second 99'      => array( 'ss', '99' ),
			'non-numeric hh' => array( 'hh', 'ab' ),
			'decimal hour'   => array( 'hh', '1.5' ),
			'exponent hour'  => array( 'hh', '1e1' ),
			'negative min'   => array( 'mn', '-5' ),
			'negative sec'   => array( 'ss', '-1' ),
		);
	}

	/**
	 * edit_post() should convert an existing auto-draft to a draft.
	 *
	 * @ticket 25272
	 */
	public function test_edit_post_auto_draft() {
		wp_set_current_user( self::$editor_id );
		$post = self::factory()->post->create_and_get( array( 'post_status' => 'auto-draft' ) );
		$this->assertSame( 'auto-draft', $post->post_status );
		$post_data = array(
			'post_title' => 'Post title',
			'content'    => 'Post content',
			'post_type'  => 'post',
			'post_ID'    => $post->ID,
		);
		edit_post( $post_data );
		$this->assertSame( 'draft', get_post( $post->ID )->post_status );
	}

	/**
	 * @ticket 30615
	 */
	public function test_edit_post_should_parse_tax_input_by_name_rather_than_slug_for_nonhierarchical_taxonomies() {
		wp_set_current_user( self::$editor_id );

		register_taxonomy( 'wptests_tax', array( 'post' ) );
		$t1 = self::factory()->term->create(
			array(
				'taxonomy' => 'wptests_tax',
				'name'     => 'foo',
				'slug'     => 'bar',
			)
		);
		$t2 = self::factory()->term->create(
			array(
				'taxonomy' => 'wptests_tax',
				'name'     => 'bar',
				'slug'     => 'foo',
			)
		);

		$post_data = array(
			'post_ID'   => self::$post_id,
			'tax_input' => array(
				'wptests_tax' => 'foo,baz',
			),
		);

		edit_post( $post_data );

		$found = wp_get_post_terms( self::$post_id, 'wptests_tax' );

		// Should contain the term with the name 'foo', not the slug.
		$this->assertContains( $t1, wp_list_pluck( $found, 'term_id' ) );

		// The 'baz' tag should have been created.
		$this->assertContains( 'baz', wp_list_pluck( $found, 'name' ) );
	}

	/**
	 * @ticket 30615
	 */
	public function test_edit_post_should_not_create_terms_for_an_empty_tag_input_field() {
		wp_set_current_user( self::$editor_id );

		register_taxonomy( 'wptests_tax', array( 'post' ) );
		self::factory()->term->create(
			array(
				'taxonomy' => 'wptests_tax',
				'name'     => 'foo',
				'slug'     => 'bar',
			)
		);

		$post_data = array(
			'post_ID'   => self::$post_id,
			'tax_input' => array(
				'wptests_tax' => ' ',
			),
		);

		edit_post( $post_data );

		$found = wp_get_post_terms( self::$post_id, 'wptests_tax' );

		$this->assertEmpty( $found );
	}

	/**
	 * @ticket 27792
	 */
	public function test_bulk_edit_posts_stomping() {
		wp_set_current_user( self::$admin_id );

		$post1 = self::factory()->post->create(
			array(
				'post_author'    => self::$author_ids[0],
				'comment_status' => 'open',
				'ping_status'    => 'open',
				'post_status'    => 'publish',
			)
		);

		$post2 = self::factory()->post->create(
			array(
				'post_author'    => self::$author_ids[1],
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'post_status'    => 'draft',
			)
		);

		$request = array(
			'post_type'      => 'post',
			'post_author'    => '-1',
			'ping_status'    => '-1',
			'comment_status' => '-1',
			'_status'        => '-1',
			'post'           => array( $post1, $post2 ),
		);

		bulk_edit_posts( $request );

		$post = get_post( $post2 );

		// Check that the first post's values don't stomp the second post.
		$this->assertSame( 'draft', $post->post_status );
		$this->assertSame( (string) self::$author_ids[1], $post->post_author );
		$this->assertSame( 'closed', $post->comment_status );
		$this->assertSame( 'closed', $post->ping_status );
	}

	/**
	 * The bulk_edit_posts() function should preserve the post format
	 * when it's unchanged.
	 *
	 * @ticket 44914
	 */
	public function test_bulk_edit_posts_should_preserve_post_format_when_unchanged() {
		wp_set_current_user( self::$admin_id );

		$post_ids = self::factory()->post->create_many( 3 );

		set_post_format( $post_ids[0], 'image' );
		set_post_format( $post_ids[1], 'aside' );

		$request = array(
			'post_format' => '-1', // Don't change the post format.
			'_status'     => '-1',
			'post'        => $post_ids,
		);

		bulk_edit_posts( $request );

		$terms1 = get_the_terms( $post_ids[0], 'post_format' );
		$terms2 = get_the_terms( $post_ids[1], 'post_format' );
		$terms3 = get_the_terms( $post_ids[2], 'post_format' );

		$this->assertSame( 'post-format-image', $terms1[0]->slug );
		$this->assertSame( 'post-format-aside', $terms2[0]->slug );
		$this->assertFalse( $terms3 );

		$this->assertSame( 'image', get_post_format( $post_ids[0] ) );
		$this->assertSame( 'aside', get_post_format( $post_ids[1] ) );
		$this->assertFalse( get_post_format( $post_ids[2] ) );
	}

	/**
	 * @ticket 31635
	 */
	public function test_bulk_edit_posts_should_publish_scheduled_post() {
		wp_set_current_user( self::$admin_id );

		$post = self::factory()->post->create(
			array(
				'post_author'    => self::$author_ids[0],
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'post_status'    => 'future',
				'post_date'      => gmdate( 'Y-m-d H:i:s', strtotime( '+1 month' ) ),
			)
		);

		$request = array(
			'post_type'      => 'post',
			'post_author'    => -1,
			'ping_status'    => -1,
			'comment_status' => -1,
			'_status'        => 'publish',
			'post'           => array( $post ),
		);

		bulk_edit_posts( $request );

		$this->assertSame( 'publish', get_post_status( $post ) );
		$this->assertLessThanOrEqual( gmdate( 'Y-m-d H:i:s' ), get_post_time( 'Y-m-d H:i:s', false, $post ) );
	}
	/**
	 * @ticket 31635
	 */
	public function test_bulk_edit_posts_should_publish_draft_immediately() {
		wp_set_current_user( self::$admin_id );

		// Create draft last edited a month ago
		$post = self::factory()->post->create(
			array(
				'post_author'    => self::$author_ids[0],
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'post_status'    => 'draft',
				'post_date'      => gmdate( 'Y-m-d H:i:s', strtotime( '-1 month' ) ),
			)
		);

		$request = array(
			'post_type'      => 'post',
			'post_author'    => -1,
			'ping_status'    => -1,
			'comment_status' => -1,
			'_status'        => 'publish',
			'post'           => array( $post ),
		);

		bulk_edit_posts( $request );

		$this->assertSame( 'publish', get_post_status( $post ) );

		// Expect to be published within the last minute (to consider slow testing environment).
		$minute_before = gmdate( 'Y-m-d H:i:s', strtotime( '-1 minute' ) );
		$this->assertGreaterThanOrEqual( $minute_before, get_post_time( 'Y-m-d H:i:s', false, $post ) );
		$this->assertLessThanOrEqual( gmdate( 'Y-m-d H:i:s' ), get_post_time( 'Y-m-d H:i:s', false, $post ) );
	}

	/**
	 * @ticket 41396
	 */
	public function test_bulk_edit_posts_should_set_post_format_before_wp_update_post_runs() {
		wp_set_current_user( self::$admin_id );

		$request = array(
			'post_format' => 'aside',
			'_status'     => '-1',
			'post'        => array( self::$post_id ),
		);

		add_action( 'save_post', array( $this, 'check_post_format' ) );

		bulk_edit_posts( $request );

		remove_action( 'save_post', array( $this, 'check_post_format' ) );
	}

	public function check_post_format( $post_id ) {
		if ( self::$post_id === $post_id ) {
			$this->assertSame( 'aside', get_post_format( $post_id ) );
		}
	}

	/**
	 * @ticket 11302
	 */
	public function test_bulk_edit_if_categories_unchanged() {
		wp_set_current_user( self::$admin_id );

		$post_ids = self::factory()->post->create_many( 3 );

		wp_set_post_categories( $post_ids[0], array( 'test1', 'test2' ) );
		wp_set_post_categories( $post_ids[1], array( 'test2', 'test3' ) );
		wp_set_post_categories( $post_ids[2], array( 'test1', 'test3' ) );

		$terms1 = wp_get_post_categories( $post_ids[0] );
		$terms2 = wp_get_post_categories( $post_ids[1] );
		$terms3 = wp_get_post_categories( $post_ids[2] );

		$indeterminate_categories = array_merge( $terms1, $terms2, $terms3 );

		$request = array(
			'_status'                     => -1,
			'post'                        => $post_ids,
			'indeterminate_post_category' => $indeterminate_categories,
		);

		bulk_edit_posts( $request );

		$updated_terms1 = wp_get_post_categories( $post_ids[0] );
		$updated_terms2 = wp_get_post_categories( $post_ids[1] );
		$updated_terms3 = wp_get_post_categories( $post_ids[2] );

		$this->assertSame( $terms1, $updated_terms1, 'Post 1 should have terms 1 and 2.' );
		$this->assertSame( $terms2, $updated_terms2, 'Post 2 should have terms 2 and 3.' );
		$this->assertSame( $terms3, $updated_terms3, 'Post 3 should have terms 1 and 3.' );
	}

	/**
	 * @ticket 11302
	 */
	public function test_bulk_edit_if_some_categories_added() {
		wp_set_current_user( self::$admin_id );

		$post_ids = self::factory()->post->create_many( 3 );
		$term1    = wp_create_category( 'test1' );
		$term2    = wp_create_category( 'test2' );
		$term3    = wp_create_category( 'test3' );
		$term4    = wp_create_category( 'test4' );

		wp_set_post_categories( $post_ids[0], array( $term1, $term2 ) );
		wp_set_post_categories( $post_ids[1], array( $term2, $term3 ) );
		wp_set_post_categories( $post_ids[2], array( $term1, $term3 ) );

		$terms1 = wp_get_post_categories( $post_ids[0], array( 'fields' => 'ids' ) );
		$terms2 = wp_get_post_categories( $post_ids[1], array( 'fields' => 'ids' ) );
		$terms3 = wp_get_post_categories( $post_ids[2], array( 'fields' => 'ids' ) );
		// All existing categories are indeterminate.
		$indeterminate = array_unique( array_merge( $terms1, $terms2, $terms3 ) );
		// Add new category.
		$categories[] = $term4;

		$request = array(
			'_status'                     => -1,
			'post'                        => $post_ids,
			'post_category'               => $categories,
			'indeterminate_post_category' => $indeterminate,
		);

		bulk_edit_posts( $request );

		$updated_terms1 = wp_get_post_categories( $post_ids[0], array( 'fields' => 'ids' ) );
		$updated_terms2 = wp_get_post_categories( $post_ids[1], array( 'fields' => 'ids' ) );
		$updated_terms3 = wp_get_post_categories( $post_ids[2], array( 'fields' => 'ids' ) );

		// Each post should have the same categories as before and add term 4.
		$this->assertSame( array( $term1, $term2, $term4 ), $updated_terms1, 'Post should have terms 1, 2, and 4.' );
		$this->assertSame( array( $term2, $term3, $term4 ), $updated_terms2, 'Post should have terms 2, 3, and 4.' );
		$this->assertSame( array( $term1, $term3, $term4 ), $updated_terms3, 'Post should have terms 1, 3, and 4.' );
	}

	/**
	 * @ticket 11302
	 */
	public function test_bulk_edit_if_some_categories_removed() {
		wp_set_current_user( self::$admin_id );

		$post_ids = self::factory()->post->create_many( 3 );
		$term1    = wp_create_category( 'test1' );
		$term2    = wp_create_category( 'test2' );
		$term3    = wp_create_category( 'test3' );

		wp_set_post_categories( $post_ids[0], array( $term1, $term2 ) );
		wp_set_post_categories( $post_ids[1], array( $term2, $term3 ) );
		wp_set_post_categories( $post_ids[2], array( $term1, $term3 ) );

		$terms1 = wp_get_post_categories( $post_ids[0], array( 'fields' => 'ids' ) );
		$terms2 = wp_get_post_categories( $post_ids[1], array( 'fields' => 'ids' ) );
		$terms3 = wp_get_post_categories( $post_ids[2], array( 'fields' => 'ids' ) );

		// Terms 2 and 3 are in indeterminate state.
		$indeterminate = array( $term2, $term3 );
		// Remove term 1 from selected categories.
		$categories = array_unique( array_merge( $terms1, $terms2, $terms3 ) );
		$remove_key = array_search( $term1, $categories, true );
		unset( $categories[ $remove_key ] );

		$request = array(
			'_status'                     => -1,
			'post'                        => $post_ids,
			'post_category'               => $categories,
			'indeterminate_post_category' => $indeterminate,
		);

		bulk_edit_posts( $request );

		$updated_terms1 = wp_get_post_categories( $post_ids[0], array( 'fields' => 'ids' ) );
		$updated_terms2 = wp_get_post_categories( $post_ids[1], array( 'fields' => 'ids' ) );
		$updated_terms3 = wp_get_post_categories( $post_ids[2], array( 'fields' => 'ids' ) );

		// Post 1 should only have term 2.
		$this->assertSame( $updated_terms1, array( $term2 ), 'Post 1 should only have term 2.' );
		// Post 2 should be unchanged.
		$this->assertSame( $terms2, $updated_terms2, 'Post 2 should be unchanged.' );
		// Post 3 should only have term 3.
		$this->assertSame( $updated_terms3, array( $term3 ), 'Post 3 should only have term 3.' );
	}

	/**
	 * Tests that `bulk_edit_posts()` fires the 'bulk_edit_posts' action.
	 *
	 * @ticket 28112
	 *
	 * @covers ::bulk_edit_posts
	 */
	public function test_bulk_edit_posts_should_fire_bulk_edit_posts_action() {
		wp_set_current_user( self::$admin_id );

		$action = new MockAction();
		add_action( 'bulk_edit_posts', array( $action, 'action' ) );

		bulk_edit_posts(
			array(
				'post'      => self::$post_id,
				'post_type' => 'post',
				'_status'   => 1,

			)
		);

		$this->assertSame( 1, $action->get_call_count() );
	}

	/**
	 * Tests that get_default_post_to_edit() calls wp_die() if wp_insert_post() returns a WP_Error.
	 *
	 * @ticket 37441
	 *
	 * @covers ::get_default_post_to_edit
	 */
	public function test_get_default_post_to_edit_with_wp_insert_post_error() {
		add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$this->expectException( 'WPDieException' );
		get_default_post_to_edit( 'post', true );
	}

	/**
	 * Tests that default post title is present when a CPT has title support, and is empty otherwise.
	 *
	 * @ticket 45516
	 *
	 * @covers ::get_default_post_to_edit
	 */
	public function test_get_default_post_to_edit_with_and_without_title_support() {
		register_post_type(
			'yes_title',
			array(
				'supports' => array( 'title', 'editor' ),
			)
		);
		register_post_type(
			'no_title',
			array(
				'supports' => array( 'editor' ),
			)
		);

		/*
		 * The ID is obtained because get_default_post_to_edit() will force the post_title
		 * to be overridden on the returned WP_Post object.
		 */
		$default_yes_title_post_id = get_default_post_to_edit( 'yes_title', true )->ID;
		$default_no_title_post_id  = get_default_post_to_edit( 'no_title', true )->ID;

		$this->assertSame( __( 'Auto Draft' ), get_post( $default_yes_title_post_id )->post_title, 'Expected post_title to be the default title.' );
		$this->assertSame( '', get_post( $default_no_title_post_id )->post_title, 'Expected post_title to be an empty string.' );
	}

	/**
	 * @ticket 38293
	 */
	public function test_user_cant_delete_protected_meta() {
		$protected_meta_key = '_test_meta_data_that_is_protected';

		// Add some protected meta data.
		$post_id = self::$post_id;
		$meta_id = add_post_meta( $post_id, $protected_meta_key, 'protected' );

		// User editing the post should not effect outcome.
		$expected = get_post_meta( $post_id, $protected_meta_key );

		// Attempt to edit the post.
		wp_set_current_user( self::$admin_id );

		$post_data = array(
			'post_ID' => $post_id,
			'meta'    => array(
				$meta_id => array(
					'key'   => 'unprotected_meta_key',
					'value' => 'protected',
				),
			),
		);
		edit_post( $post_data );

		$actual = get_post_meta( $post_id, $protected_meta_key );
		$this->assertSame( $expected, $actual );

		// Tidy up.
		delete_metadata_by_mid( 'post', $meta_id );
	}

	/**
	 * @ticket 30910
	 */
	public function test_get_sample_permalink_should_return_pretty_permalink_for_posts_with_post_status_future() {
		$permalink_structure = '%postname%';
		$this->set_permalink_structure( "/$permalink_structure/" );

		$future_date = gmdate( 'Y-m-d H:i:s', time() + 100 );
		$p           = self::factory()->post->create(
			array(
				'post_status' => 'future',
				'post_name'   => 'foo',
				'post_date'   => $future_date,
			)
		);

		$found    = get_sample_permalink( $p );
		$expected = trailingslashit( home_url( $permalink_structure ) );

		$this->assertSame( $expected, $found[0] );
	}

	/**
	 * @ticket 30910
	 * @ticket 18306
	 */
	public function test_get_sample_permalink_html_should_use_default_permalink_for_view_post_link_when_pretty_permalinks_are_disabled() {
		$this->set_permalink_structure( '' );

		wp_set_current_user( self::$admin_id );

		$future_date = gmdate( 'Y-m-d H:i:s', time() + 100 );
		$p           = self::factory()->post->create(
			array(
				'post_status' => 'future',
				'post_name'   => 'foo',
				'post_date'   => $future_date,
			)
		);

		$found = get_sample_permalink_html( $p );
		$this->assertStringContainsString( 'href="' . get_option( 'home' ) . '/?p=' . $p . '"', $found );
		$this->assertStringContainsString( '>' . get_option( 'home' ) . '/?p=' . $p . '<', $found );
	}

	/**
	 * @ticket 30910
	 * @ticket 18306
	 */
	public function test_get_sample_permalink_html_should_use_pretty_permalink_for_view_post_link_when_pretty_permalinks_are_enabled() {
		$this->set_permalink_structure( '/%postname%/' );

		wp_set_current_user( self::$admin_id );

		$future_date = gmdate( 'Y-m-d H:i:s', time() + 100 );
		$p           = self::factory()->post->create(
			array(
				'post_status' => 'future',
				'post_name'   => 'foo-صورة',
				'post_date'   => $future_date,
			)
		);

		$found = get_sample_permalink_html( $p );
		$post  = get_post( $p );
		$this->assertStringContainsString( 'href="' . get_option( 'home' ) . '/' . $post->post_name . '/"', $found );
		$this->assertStringContainsString( '>' . urldecode( $post->post_name ) . '<', $found );
	}

	/**
	 * @ticket 35980
	 */
	public function test_get_sample_permalink_html_should_use_pretty_permalink_for_view_attachment_link_when_pretty_permalinks_are_enabled() {
		$this->set_permalink_structure( '/%postname%/' );

		wp_set_current_user( self::$admin_id );

		$p = self::factory()->attachment->create_object(
			'صورة.jpg',
			0,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_type'      => 'attachment',
				'post_title'     => 'صورة',
				'post_status'    => 'inherit',
			)
		);

		$found = get_sample_permalink_html( $p );
		$post  = get_post( $p );
		$this->assertStringContainsString( 'href="' . get_option( 'home' ) . '/' . $post->post_name . '/"', $found );
		$this->assertStringContainsString( '>' . urldecode( get_permalink( $post ) ) . '<', $found );
	}

	/**
	 * @ticket 32954
	 * @ticket 18306
	 */
	public function test_get_sample_permalink_html_should_use_correct_permalink_for_view_post_link_when_changing_slug() {
		$this->set_permalink_structure( '/%postname%/' );

		wp_set_current_user( self::$admin_id );

		// Published posts should use published permalink.
		$p = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_name'   => 'foo-صورة',
			)
		);

		$found   = get_sample_permalink_html( $p, null, 'new_slug-صورة' );
		$post    = get_post( $p );
		$message = 'Published post';
		$this->assertStringContainsString( 'href="' . get_option( 'home' ) . '/' . $post->post_name . '/"', $found, $message );
		$this->assertStringContainsString( '>new_slug-صورة<', $found, $message );

		// Scheduled posts should use published permalink.
		$future_date = gmdate( 'Y-m-d H:i:s', time() + 100 );
		$p           = self::factory()->post->create(
			array(
				'post_status' => 'future',
				'post_name'   => 'bar-صورة',
				'post_date'   => $future_date,
			)
		);

		$found   = get_sample_permalink_html( $p, null, 'new_slug-صورة' );
		$post    = get_post( $p );
		$message = 'Scheduled post';
		$this->assertStringContainsString( 'href="' . get_option( 'home' ) . '/' . $post->post_name . '/"', $found, $message );
		$this->assertStringContainsString( '>new_slug-صورة<', $found, $message );

		// Draft posts should use preview link.
		$p = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_name'   => 'baz-صورة',
			)
		);

		$found   = get_sample_permalink_html( $p, null, 'new_slug-صورة' );
		$post    = get_post( $p );
		$message = 'Draft post';

		$preview_link = get_permalink( $post->ID );
		$preview_link = add_query_arg( 'preview', 'true', $preview_link );

		$this->assertStringContainsString( 'href="' . esc_url( $preview_link ) . '"', $found, $message );
		$this->assertStringContainsString( '>new_slug-صورة<', $found, $message );
	}

	/**
	 * @ticket 30910
	 * @ticket 18306
	 */
	public function test_get_sample_permalink_html_should_use_preview_links_for_draft_and_pending_posts_with_no_post_name() {
		wp_set_current_user( self::$admin_id );

		$future_date = gmdate( 'Y-m-d H:i:s', time() + 100 );
		$p           = self::factory()->post->create(
			array(
				'post_status' => 'pending',
				'post_name'   => '',
				'post_date'   => $future_date,
			)
		);

		$found = get_sample_permalink_html( $p );
		$post  = get_post( $p );
		$this->assertStringContainsString( 'href="' . esc_url( get_preview_post_link( $post ) ), $found );
	}

	/**
	 * @ticket 5305
	 */
	public function test_get_sample_permalink_should_avoid_slugs_that_would_create_clashes_with_year_archives() {
		$this->set_permalink_structure( '/%postname%/' );

		$p = self::factory()->post->create(
			array(
				'post_name' => '2015',
			)
		);

		$found = get_sample_permalink( $p );
		$this->assertSame( '2015-2', $found[1] );
	}

	/**
	 * @ticket 5305
	 */
	public function test_get_sample_permalink_should_allow_yearlike_slugs_if_permastruct_does_not_cause_an_archive_conflict() {
		$this->set_permalink_structure( '/%year%/%postname%/' );

		$p = self::factory()->post->create(
			array(
				'post_name' => '2015',
			)
		);

		$found = get_sample_permalink( $p );
		$this->assertSame( '2015', $found[1] );
	}

	/**
	 * @ticket 5305
	 */
	public function test_get_sample_permalink_should_avoid_slugs_that_would_create_clashes_with_month_archives() {
		$this->set_permalink_structure( '/%year%/%postname%/' );

		$p = self::factory()->post->create(
			array(
				'post_name' => '11',
			)
		);

		$found = get_sample_permalink( $p );
		$this->assertSame( '11-2', $found[1] );
	}

	/**
	 * @ticket 5305
	 */
	public function test_get_sample_permalink_should_ignore_potential_month_conflicts_for_invalid_monthnum() {
		$this->set_permalink_structure( '/%year%/%postname%/' );

		$p = self::factory()->post->create(
			array(
				'post_name' => '13',
			)
		);

		$found = get_sample_permalink( $p );
		$this->assertSame( '13', $found[1] );
	}

	/**
	 * @ticket 5305
	 */
	public function test_get_sample_permalink_should_avoid_slugs_that_would_create_clashes_with_day_archives() {
		$this->set_permalink_structure( '/%year%/%monthnum%/%postname%/' );

		$p = self::factory()->post->create(
			array(
				'post_name' => '30',
			)
		);

		$found = get_sample_permalink( $p );
		$this->assertSame( '30-2', $found[1] );
	}

	/**
	 * @ticket 5305
	 */
	public function test_get_sample_permalink_should_iterate_slug_suffix_when_a_date_conflict_is_found() {
		$this->set_permalink_structure( '/%year%/%monthnum%/%postname%/' );

		self::factory()->post->create(
			array(
				'post_name' => '30-2',
			)
		);

		$p = self::factory()->post->create(
			array(
				'post_name' => '30',
			)
		);

		$found = get_sample_permalink( $p );
		$this->assertSame( '30-3', $found[1] );
	}

	/**
	 * @ticket 5305
	 */
	public function test_get_sample_permalink_should_ignore_potential_day_conflicts_for_invalid_day() {
		$this->set_permalink_structure( '/%year%/%monthnum%/%postname%/' );

		$p = self::factory()->post->create(
			array(
				'post_name' => '32',
			)
		);

		$found = get_sample_permalink( $p );
		$this->assertSame( '32', $found[1] );
	}

	/**
	 * @ticket 5305
	 */
	public function test_get_sample_permalink_should_allow_daylike_slugs_if_permastruct_does_not_cause_an_archive_conflict() {
		$p = self::factory()->post->create(
			array(
				'post_name' => '30',
			)
		);

		$found = get_sample_permalink( $p );
		$this->assertSame( '30', $found[1] );
	}

	/**
	 * @ticket 35368
	 */
	public function test_get_sample_permalink_should_respect_hierarchy_of_draft_pages() {
		$parent = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Parent Page',
			)
		);

		$child = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Child Page',
				'post_parent' => $parent,
				'post_status' => 'draft',
			)
		);

		$actual = get_sample_permalink( $child );
		$this->assertSame( home_url() . '/parent-page/%pagename%/', $actual[0] );
		$this->assertSame( 'child-page', $actual[1] );
	}

	/**
	 * Tests that get_sample_permalink() preserves the original WP_Post properties.
	 *
	 * @ticket 54736
	 *
	 * @covers ::get_sample_permalink
	 */
	public function test_get_sample_permalink_should_preserve_the_original_post_properties() {
		$post = self::factory()->post->create_and_get(
			array(
				'post_status' => 'draft',
			)
		);

		$post_original = clone $post;

		add_filter(
			'get_sample_permalink',
			function ( $permalink, $post_id, $title, $name, $post ) use ( $post_original ) {
				// Keep assertEquals() because the objects are intentionally compared by value.
				$this->assertEquals( $post_original, $post, 'Modified post object passed to get_sample_permalink filter.' );
				return $permalink;
			},
			10,
			5
		);

		get_sample_permalink( $post );
		// Keep assertEquals() because the objects are intentionally compared by value.
		$this->assertEquals( $post_original, $post, 'get_sample_permalink() modifies the post object.' );
	}

	/**
	 * @ticket 59283
	 */
	public function test_get_sample_permalink_should_return_pretty_permalink_for_posts_with_post_status_auto_draft() {
		$permalink_structure = '%postname%';
		$this->set_permalink_structure( "/$permalink_structure/" );

		$future_date = gmdate( 'Y-m-d H:i:s', time() + 100 );
		$p           = self::factory()->post->create(
			array(
				'post_status' => 'auto-draft',
				'post_name'   => 'foo',
				'post_date'   => $future_date,
			)
		);

		$found    = get_sample_permalink( $p );
		$expected = trailingslashit( home_url( $permalink_structure ) );

		$this->assertSame( $expected, $found[0] );
	}

	public function test_post_exists_should_match_title() {
		$p = self::factory()->post->create(
			array(
				'post_title' => 'Foo Bar',
			)
		);

		$this->assertSame( $p, post_exists( 'Foo Bar' ) );
	}

	public function test_post_exists_should_not_match_nonexistent_title() {
		$p = self::factory()->post->create(
			array(
				'post_title' => 'Foo Bar',
			)
		);

		$this->assertSame( 0, post_exists( 'Foo Bar Baz' ) );
	}

	public function test_post_exists_should_match_nonempty_content() {
		$title   = 'Foo Bar';
		$content = 'Foo Bar Baz';
		$p       = self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => $content,
			)
		);

		$this->assertSame( $p, post_exists( $title, $content ) );
	}

	/**
	 * @ticket 35246
	 */
	public function test_post_exists_should_match_content_with_no_title() {
		$title   = '';
		$content = 'Foo Bar Baz';
		$p       = self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => $content,
			)
		);

		$this->assertSame( $p, post_exists( $title, $content ) );
	}

	public function test_post_exists_should_not_match_when_nonempty_content_doesnt_match() {
		$title   = 'Foo Bar';
		$content = 'Foo Bar Baz';
		$p       = self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => $content . ' Quz',
			)
		);

		$this->assertSame( 0, post_exists( $title, $content ) );
	}

	public function test_post_exists_should_match_nonempty_date() {
		$title = 'Foo Bar';
		$date  = '2014-05-08 12:00:00';
		$p     = self::factory()->post->create(
			array(
				'post_title' => $title,
				'post_date'  => $date,
			)
		);

		$this->assertSame( $p, post_exists( $title, '', $date ) );
	}

	public function test_post_exists_should_not_match_when_nonempty_date_doesnt_match() {
		$title = 'Foo Bar';
		$date  = '2014-05-08 12:00:00';
		$p     = self::factory()->post->create(
			array(
				'post_title' => $title,
				'post_date'  => '2015-10-10 00:00:00',
			)
		);

		$this->assertSame( 0, post_exists( $title, '', $date ) );
	}

	public function test_post_exists_should_match_nonempty_title_content_and_date() {
		$title   = 'Foo Bar';
		$content = 'Foo Bar Baz';
		$date    = '2014-05-08 12:00:00';
		$p       = self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => $content,
				'post_date'    => $date,
			)
		);

		$this->assertSame( $p, post_exists( $title, $content, $date ) );
	}

	public function test_get_block_editor_server_block_settings() {
		$name     = 'core/test';
		$settings = array(
			'icon'            => 'text',
			'category'        => 'common',
			'render_callback' => 'foo',
			'ancestor'        => array( 'core/test-ancestor' ),
			'selectors'       => array( 'root' => '.wp-block-test' ),
			'block_hooks'     => array( 'core/post-content' => 'before' ),
		);

		register_block_type( $name, $settings );

		$blocks = get_block_editor_server_block_settings();

		unregister_block_type( $name );

		$this->assertArrayHasKey( $name, $blocks );
		$this->assertSame(
			array(
				'apiVersion'  => 1,
				'title'       => '',
				'description' => '',
				'icon'        => 'text',
				'attributes'  => array(
					'lock'     => array( 'type' => 'object' ),
					'metadata' => array( 'type' => 'object' ),
				),
				'usesContext' => array(),
				'blockHooks'  => array( 'core/post-content' => 'before' ),
				'selectors'   => array( 'root' => '.wp-block-test' ),
				'category'    => 'common',
				'styles'      => array(),
				'ancestor'    => array( 'core/test-ancestor' ),
				'keywords'    => array(),
				'variations'  => array(),
			),
			$blocks[ $name ]
		);
	}

	/**
	 * @ticket 43559
	 *
	 * @covers ::add_meta
	 */
	public function test_add_meta_allows_empty_values() {
		$p = self::factory()->post->create();

		$_POST = array(
			'metakeyinput' => 'testkey',
			'metavalue'    => '',
		);

		wp_set_current_user( self::$admin_id );

		$this->assertNotFalse( add_meta( $p ) );
		$this->assertSame( '', get_post_meta( $p, 'testkey', true ) );
	}

	/**
	 * Test the post type support in post_exists().
	 *
	 * @ticket 37406
	 */
	public function test_post_exists_should_support_post_type() {
		if ( PHP_VERSION_ID >= 80100 ) {
			/*
			 * For the time being, ignoring PHP 8.1 "null to non-nullable" deprecations coming in
			 * via hooked in filter functions until a more structural solution to the
			 * "missing input validation" conundrum has been architected and implemented.
			 */
			$this->expectDeprecation();
			$this->expectDeprecationMessageMatches( '`Passing null to parameter \#[0-9]+ \(\$[^\)]+\) of type [^ ]+ is deprecated`' );
		}

		$title     = 'Foo Bar';
		$post_type = 'page';
		$post_id   = self::factory()->post->create(
			array(
				'post_title' => $title,
				'post_type'  => $post_type,
			)
		);
		$this->assertSame( $post_id, post_exists( $title, null, null, $post_type ) );
	}

	/**
	 * Test that post_exists() doesn't find an existing page as a post.
	 *
	 * @ticket 37406
	 */
	public function test_post_exists_should_not_match_a_page_for_post() {
		if ( PHP_VERSION_ID >= 80100 ) {
			/*
			 * For the time being, ignoring PHP 8.1 "null to non-nullable" deprecations coming in
			 * via hooked in filter functions until a more structural solution to the
			 * "missing input validation" conundrum has been architected and implemented.
			 */
			$this->expectDeprecation();
			$this->expectDeprecationMessageMatches( '`Passing null to parameter \#[0-9]+ \(\$[^\)]+\) of type [^ ]+ is deprecated`' );
		}

		$title     = 'Foo Bar';
		$post_type = 'page';
		$post_id   = self::factory()->post->create(
			array(
				'post_title' => $title,
				'post_type'  => $post_type,
			)
		);
		$this->assertSame( 0, post_exists( $title, null, null, 'post' ) );
	}

	/**
	 * Test the status support in post_exists()
	 *
	 * @ticket 34012
	 */
	public function test_post_exists_should_support_post_status() {
		if ( PHP_VERSION_ID >= 80100 ) {
			/*
			 * For the time being, ignoring PHP 8.1 "null to non-nullable" deprecations coming in
			 * via hooked in filter functions until a more structural solution to the
			 * "missing input validation" conundrum has been architected and implemented.
			 */
			$this->expectDeprecation();
			$this->expectDeprecationMessageMatches( '`Passing null to parameter \#[0-9]+ \(\$[^\)]+\) of type [^ ]+ is deprecated`' );
		}

		$title       = 'Foo Bar';
		$post_type   = 'post';
		$post_status = 'publish';
		$post_id     = self::factory()->post->create(
			array(
				'post_title'  => $title,
				'post_type'   => $post_type,
				'post_status' => $post_status,
			)
		);
		$this->assertSame( $post_id, post_exists( $title, null, null, null, $post_status ) );
	}


	/**
	 * Test the type and status query in post_exists()
	 *
	 * @ticket 34012
	 */
	public function test_post_exists_should_support_post_type_status_combined() {
		if ( PHP_VERSION_ID >= 80100 ) {
			/*
			 * For the time being, ignoring PHP 8.1 "null to non-nullable" deprecations coming in
			 * via hooked in filter functions until a more structural solution to the
			 * "missing input validation" conundrum has been architected and implemented.
			 */
			$this->expectDeprecation();
			$this->expectDeprecationMessageMatches( '`Passing null to parameter \#[0-9]+ \(\$[^\)]+\) of type [^ ]+ is deprecated`' );
		}

		$title       = 'Foo Bar';
		$post_type   = 'post';
		$post_status = 'publish';
		$post_id     = self::factory()->post->create(
			array(
				'post_title'  => $title,
				'post_type'   => $post_type,
				'post_status' => $post_status,
			)
		);
		$this->assertSame( $post_id, post_exists( $title, null, null, $post_type, $post_status ) );
	}

	/**
	 * Test that post_exists() doesn't find an existing draft post when looking for publish
	 *
	 * @ticket 34012
	 */
	public function test_post_exists_should_only_match_correct_post_status() {
		if ( PHP_VERSION_ID >= 80100 ) {
			/*
			 * For the time being, ignoring PHP 8.1 "null to non-nullable" deprecations coming in
			 * via hooked in filter functions until a more structural solution to the
			 * "missing input validation" conundrum has been architected and implemented.
			 */
			$this->expectDeprecation();
			$this->expectDeprecationMessageMatches( '`Passing null to parameter \#[0-9]+ \(\$[^\)]+\) of type [^ ]+ is deprecated`' );
		}

		$title       = 'Foo Bar';
		$post_type   = 'post';
		$post_status = 'draft';
		$post_id     = self::factory()->post->create(
			array(
				'post_title'  => $title,
				'post_type'   => $post_type,
				'post_status' => $post_status,
			)
		);
		$this->assertSame( 0, post_exists( $title, null, null, null, 'publish' ) );
	}

	/**
	 * Test the status support in post_exists()
	 *
	 * @ticket 34012
	 */
	public function test_post_exists_should_not_match_invalid_post_type_and_status_combined() {
		if ( PHP_VERSION_ID >= 80100 ) {
			/*
			 * For the time being, ignoring PHP 8.1 "null to non-nullable" deprecations coming in
			 * via hooked in filter functions until a more structural solution to the
			 * "missing input validation" conundrum has been architected and implemented.
			 */
			$this->expectDeprecation();
			$this->expectDeprecationMessageMatches( '`Passing null to parameter \#[0-9]+ \(\$[^\)]+\) of type [^ ]+ is deprecated`' );
		}

		$title       = 'Foo Bar';
		$post_type   = 'post';
		$post_status = 'publish';
		$post_id     = self::factory()->post->create(
			array(
				'post_title'  => $title,
				'post_type'   => $post_type,
				'post_status' => $post_status,
			)
		);

		$this->assertSame( 0, post_exists( $title, null, null, $post_type, 'draft' ) );
		$this->assertSame( 0, post_exists( $title, null, null, 'wp_tests', $post_status ) );
	}

	/**
	 * Test refreshed nonce for metabox loader.
	 */
	public function test_user_get_refreshed_metabox_nonce() {

		// Create a post by the current user.
		wp_set_current_user( self::$editor_id );

		$post_data = array(
			'post_content' => 'Test post content',
			'post_title'   => 'Test post title',
			'post_excerpt' => 'Test post excerpt',
			'post_author'  => self::$editor_id,
			'post_status'  => 'draft',
		);
		$post_id   = wp_insert_post( $post_data );

		// Simulate the $_POST data from the heartbeat.
		$data = array(
			'wp-refresh-metabox-loader-nonces' => array(
				'post_id' => (string) $post_id,
			),
			'wp-refresh-post-lock'             => array(
				'lock'    => '1658203298:1',
				'post_id' => (string) $post_id,
			),
		);

		// Call the function we're testing.
		$response = wp_refresh_metabox_loader_nonces( array(), $data );

		// Ensure that both nonces were created.
		$this->assertNotEmpty( $response['wp-refresh-metabox-loader-nonces']['replace']['_wpnonce'] );
		$this->assertNotEmpty( $response['wp-refresh-metabox-loader-nonces']['replace']['metabox_loader_nonce'] );
	}
}
