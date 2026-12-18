<?php

/**
 * @group admin
 */
class Tests_Admin_wpCommentsListTable extends WP_UnitTestCase {

	/**
	 * @var WP_Comments_List_Table
	 */
	protected $table;

	public function set_up() {
		parent::set_up();
		$this->table = _get_list_table( 'WP_Comments_List_Table', array( 'screen' => 'edit-comments' ) );
	}

	/**
	 * @ticket 40188
	 *
	 * @covers WP_Comments_List_Table::extra_tablenav
	 */
	public function test_filter_button_should_not_be_shown_if_there_are_no_comments() {
		ob_start();
		$this->table->extra_tablenav( 'top' );
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'id="post-query-submit"', $output );
	}

	/**
	 * @ticket 40188
	 *
	 * @covers WP_Comments_List_Table::extra_tablenav
	 */
	public function test_filter_button_should_be_shown_if_there_are_comments() {
		$post_id    = self::factory()->post->create();
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => '1',
			)
		);

		$this->table->prepare_items();

		ob_start();
		$this->table->extra_tablenav( 'top' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'id="post-query-submit"', $output );
	}

	/**
	 * @ticket 40188
	 *
	 * @covers WP_Comments_List_Table::extra_tablenav
	 */
	public function test_filter_comment_type_dropdown_should_be_shown_if_there_are_comments() {
		$post_id    = self::factory()->post->create();
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => '1',
			)
		);

		$this->table->prepare_items();

		ob_start();
		$this->table->extra_tablenav( 'top' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'id="filter-by-comment-type"', $output );
		$this->assertStringContainsString( "<option value='comment'>", $output );
	}

	/**
	 * @ticket 38341
	 *
	 * @covers WP_Comments_List_Table::extra_tablenav
	 */
	public function test_empty_trash_button_should_not_be_shown_if_there_are_no_comments() {
		ob_start();
		$this->table->extra_tablenav( 'top' );
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'id="delete_all"', $output );
	}

	/**
	 * @ticket 19278
	 *
	 * @covers WP_Comments_List_Table::bulk_actions
	 */
	public function test_bulk_action_menu_supports_options_and_optgroups() {
		add_filter(
			'bulk_actions-edit-comments',
			static function () {
				return array(
					'delete'       => 'Delete',
					'Change State' => array(
						'feature' => 'Featured',
						'sale'    => 'On Sale',
					),
				);
			}
		);

		ob_start();
		$this->table->bulk_actions();
		$output = ob_get_clean();

		$expected = <<<'OPTIONS'
<option value="delete">Delete</option>
	<optgroup label="Change State">
		<option value="feature">Featured</option>
		<option value="sale">On Sale</option>
	</optgroup>
OPTIONS;
		$expected = str_replace( "\r\n", "\n", $expected );

		$this->assertStringContainsString( $expected, $output );
	}

	/**
	 * @ticket 45089
	 *
	 * @covers WP_Comments_List_Table::print_column_headers
	 */
	public function test_sortable_columns() {
		$override_sortable_columns = array(
			'author'   => array( 'comment_author', true ),
			'response' => 'comment_post_ID',
			'date'     => array( 'comment_date', 'dEsC' ), // The ordering support should be case-insensitive.
		);

		// Stub the get_sortable_columns() method.
		$object = $this->getMockBuilder( 'WP_Comments_List_Table' )
			->setConstructorArgs( array( array( 'screen' => 'edit-comments' ) ) )
			->setMethods( array( 'get_sortable_columns' ) )
			->getMock();

		// Change the null return value of the stubbed get_sortable_columns() method.
		$object->method( 'get_sortable_columns' )
			->willReturn( $override_sortable_columns );

		$output = get_echo( array( $object, 'print_column_headers' ) );

		$this->assertStringContainsString( '?orderby=comment_author&#038;order=desc', $output, 'Mismatch of the default link ordering for comment author column. Should be desc.' );
		$this->assertStringContainsString( 'column-author sortable asc', $output, 'Mismatch of CSS classes for the comment author column.' );

		$this->assertStringContainsString( '?orderby=comment_post_ID&#038;order=asc', $output, 'Mismatch of the default link ordering for comment response column. Should be asc.' );
		$this->assertStringContainsString( 'column-response sortable desc', $output, 'Mismatch of CSS classes for the comment post ID column.' );

		$this->assertStringContainsString( '?orderby=comment_date&#038;order=desc', $output, 'Mismatch of the default link ordering for comment date column. Should be asc.' );
		$this->assertStringContainsString( 'column-date sortable asc', $output, 'Mismatch of CSS classes for the comment date column.' );
	}

	/**
	 * @ticket 45089
	 *
	 * @covers WP_Comments_List_Table::print_column_headers
	 */
	public function test_sortable_columns_with_current_ordering() {
		$override_sortable_columns = array(
			'author'   => array( 'comment_author', false ),
			'response' => 'comment_post_ID',
			'date'     => array( 'comment_date', 'asc' ), // We will override this with current ordering.
		);

		// Current ordering.
		$_GET['orderby'] = 'comment_date';
		$_GET['order']   = 'desc';

		// Stub the get_sortable_columns() method.
		$object = $this->getMockBuilder( 'WP_Comments_List_Table' )
			->setConstructorArgs( array( array( 'screen' => 'edit-comments' ) ) )
			->setMethods( array( 'get_sortable_columns' ) )
			->getMock();

		// Change the null return value of the stubbed get_sortable_columns() method.
		$object->method( 'get_sortable_columns' )
			->willReturn( $override_sortable_columns );

		$output = get_echo( array( $object, 'print_column_headers' ) );

		$this->assertStringContainsString( '?orderby=comment_author&#038;order=asc', $output, 'Mismatch of the default link ordering for comment author column. Should be asc.' );
		$this->assertStringContainsString( 'column-author sortable desc', $output, 'Mismatch of CSS classes for the comment author column.' );

		$this->assertStringContainsString( '?orderby=comment_post_ID&#038;order=asc', $output, 'Mismatch of the default link ordering for comment response column. Should be asc.' );
		$this->assertStringContainsString( 'column-response sortable desc', $output, 'Mismatch of CSS classes for the comment post ID column.' );

		$this->assertStringContainsString( '?orderby=comment_date&#038;order=asc', $output, 'Mismatch of the current link ordering for comment date column. Should be asc.' );
		$this->assertStringContainsString( 'column-date sorted desc', $output, 'Mismatch of CSS classes for the comment date column.' );
	}

	/**
	 * @ticket 42066
	 *
	 * @covers WP_Comments_List_Table::get_views
	 */
	public function test_get_views_should_return_views_by_default() {
		$this->table->prepare_items();

		$expected = array(
			'all'       => '<a href="http://' . WP_TESTS_DOMAIN . '/wp-admin/edit-comments.php?comment_status=all" class="current" aria-current="page">All <span class="count">(<span class="all-count">0</span>)</span></a>',
			'mine'      => '<a href="http://' . WP_TESTS_DOMAIN . '/wp-admin/edit-comments.php?comment_status=mine&#038;user_id=0">Mine <span class="count">(<span class="mine-count">0</span>)</span></a>',
			'moderated' => '<a href="http://' . WP_TESTS_DOMAIN . '/wp-admin/edit-comments.php?comment_status=moderated">Pending <span class="count">(<span class="pending-count">0</span>)</span></a>',
			'approved'  => '<a href="http://' . WP_TESTS_DOMAIN . '/wp-admin/edit-comments.php?comment_status=approved">Approved <span class="count">(<span class="approved-count">0</span>)</span></a>',
			'spam'      => '<a href="http://' . WP_TESTS_DOMAIN . '/wp-admin/edit-comments.php?comment_status=spam">Spam <span class="count">(<span class="spam-count">0</span>)</span></a>',
			'trash'     => '<a href="http://' . WP_TESTS_DOMAIN . '/wp-admin/edit-comments.php?comment_status=trash">Trash <span class="count">(<span class="trash-count">0</span>)</span></a>',
		);
		$this->assertSame( $expected, $this->table->get_views() );
	}

	/**
	 * Verify that the comments table never shows internal comment types.
	 *
	 * @ticket 64198
	 * @ticket 64474
	 * @ticket 64638
	 *
	 * @dataProvider data_comment_type
	 *
	 * @param string $comment_type The comment_type parameter value to test.
	 */
	public function test_comments_list_table_does_not_show_internal_comment_types( string $comment_type ) {
		$post_id = self::factory()->post->create();
		foreach ( array( 'note', 'reaction' ) as $internal_type ) {
			self::factory()->comment->create(
				array(
					'comment_post_ID'  => $post_id,
					'comment_content'  => 'This is a ' . $internal_type . '.',
					'comment_type'     => $internal_type,
					'comment_approved' => '1',
					'comment_date'     => '2024-01-01 10:00:00',
					'comment_date_gmt' => '2024-01-01 10:00:00',
				)
			);
		}
		$regular_comment_id       = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_content'  => 'This is a regular comment.',
				'comment_type'     => '',
				'comment_approved' => '1',
				'comment_date'     => '2024-01-01 11:00:00',
				'comment_date_gmt' => '2024-01-01 11:00:00',
			)
		);
		$pingback_comment_id      = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_content'  => 'This is a pingback comment.',
				'comment_type'     => '',
				'comment_approved' => '1',
				'comment_date'     => '2024-01-01 12:00:00',
				'comment_date_gmt' => '2024-01-01 12:00:00',
			)
		);
		$_REQUEST['comment_type'] = $comment_type;
		$this->table->prepare_items();
		$items = $this->table->items;
		$this->assertCount( 2, $items );
		$this->assertSame( (string) $pingback_comment_id, $items[0]->comment_ID );
		$this->assertSame( (string) $regular_comment_id, $items[1]->comment_ID );
	}

	/**
	 * Data provider for test_comments_list_table_does_not_show_internal_comment_types().
	 *
	 * @return array<string, string[]>
	 */
	public static function data_comment_type(): array {
		return array(
			'note type explicitly requested'     => array( 'note' ),
			'reaction type explicitly requested' => array( 'reaction' ),
			'note type in another case'          => array( 'Note' ),
			'note type with a trailing space'    => array( 'note ' ),
			'note type with an accent'           => array( 'nóte' ),
			'reaction type with an accent'       => array( 'réaction' ),
			'all type requested'                 => array( 'all' ),
		);
	}

	/**
	 * A type added to the default-excluded set is not listed unless it is requested.
	 *
	 * The list table forces the default exclusions through 'type__not_in', so an
	 * excluded type stays hidden even for a 'type=all' request.
	 *
	 * @ticket 65537
	 *
	 * @dataProvider data_unrequested_comment_type
	 *
	 * @param string $comment_type The comment_type request value to test.
	 */
	public function test_comments_list_table_hides_filtered_excluded_comment_type( string $comment_type ): void {
		$post_id = self::factory()->post->create();

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'private',
				'comment_approved' => '1',
			)
		);

		$regular_comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => '',
				'comment_approved' => '1',
			)
		);

		add_filter( 'default_excluded_comment_types', array( $this, 'filter_add_private_comment_type' ) );

		$_REQUEST['comment_type'] = $comment_type;
		$this->table->prepare_items();

		$this->assertSameSets(
			array( $regular_comment_id ),
			wp_parse_id_list( wp_list_pluck( $this->table->items, 'comment_ID' ) )
		);
	}

	/**
	 * Data provider for test_comments_list_table_hides_filtered_excluded_comment_type().
	 *
	 * @return array<string, string[]>
	 */
	public function data_unrequested_comment_type(): array {
		return array(
			'no type requested'  => array( '' ),
			'all type requested' => array( 'all' ),
		);
	}

	/**
	 * A type added to the default-excluded set is listed when explicitly requested.
	 *
	 * A plugin can surface its own excluded type through the
	 * 'admin_comment_types_dropdown' filter, so selecting it has to return results.
	 *
	 * @ticket 65537
	 */
	public function test_comments_list_table_shows_explicitly_requested_excluded_comment_type(): void {
		$post_id = self::factory()->post->create();

		$private_comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'private',
				'comment_approved' => '1',
			)
		);

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => '',
				'comment_approved' => '1',
			)
		);

		add_filter( 'default_excluded_comment_types', array( $this, 'filter_add_private_comment_type' ) );

		$_REQUEST['comment_type'] = 'private';
		$this->table->prepare_items();

		$this->assertSameSets(
			array( $private_comment_id ),
			wp_parse_id_list( wp_list_pluck( $this->table->items, 'comment_ID' ) )
		);
	}

	/**
	 * Emptying the excluded set surfaces notes in the untyped views, but the table
	 * still cannot be filtered to notes: the request for that type is dropped
	 * separately from the exclusions, because notes have their own visibility rules.
	 *
	 * @ticket 65537
	 */
	public function test_comments_list_table_note_request_is_dropped_with_an_empty_excluded_set(): void {
		$post_id = self::factory()->post->create();

		$note_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'note',
				'comment_approved' => '1',
			)
		);

		$regular_comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => '',
				'comment_approved' => '1',
			)
		);

		add_filter( 'default_excluded_comment_types', '__return_empty_array' );

		$_REQUEST['comment_type'] = '';
		$this->table->prepare_items();

		$this->assertSameSets(
			array( $note_id, $regular_comment_id ),
			wp_parse_id_list( wp_list_pluck( $this->table->items, 'comment_ID' ) ),
			'An empty excluded set should surface notes in the untyped view.'
		);

		// The database matches the type in any case and accent, and ignores trailing spaces.
		foreach ( array( 'note', 'Note', 'note ', 'nóte', 'NÓTE' ) as $requested_type ) {
			$_REQUEST['comment_type'] = $requested_type;
			$this->table->prepare_items();

			$this->assertSameSets(
				array( $note_id, $regular_comment_id ),
				wp_parse_id_list( wp_list_pluck( $this->table->items, 'comment_ID' ) ),
				"A request for '$requested_type' should be dropped rather than filter the table."
			);
		}
	}

	/**
	 * A non-string 'comment_type' request is ignored rather than raising a warning.
	 *
	 * The requested type is subtracted from the default-excluded set with
	 * array_diff(), which casts its arguments to strings. An array request such as
	 * comment_type[]=private would otherwise raise an "Array to string conversion"
	 * warning and could skip the exclusion it names.
	 *
	 * @ticket 65537
	 */
	public function test_comments_list_table_ignores_a_non_string_comment_type_request(): void {
		$post_id = self::factory()->post->create();

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'private',
				'comment_approved' => '1',
			)
		);

		$regular_comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => '',
				'comment_approved' => '1',
			)
		);

		add_filter( 'default_excluded_comment_types', array( $this, 'filter_add_private_comment_type' ) );

		$_REQUEST['comment_type'] = array( 'private' );
		$this->table->prepare_items();

		$this->assertSameSets(
			array( $regular_comment_id ),
			wp_parse_id_list( wp_list_pluck( $this->table->items, 'comment_ID' ) ),
			'An array request should be treated as no type filter and keep the excluded type hidden.'
		);
	}

	/**
	 * A comment type containing a capital letter can still be filtered to.
	 *
	 * @ticket 65537
	 */
	public function test_comments_list_table_filters_to_a_capitalized_comment_type(): void {
		$post_id = self::factory()->post->create();

		$review_comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'Review',
				'comment_approved' => '1',
			)
		);

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => '',
				'comment_approved' => '1',
			)
		);

		$_REQUEST['comment_type'] = 'Review';
		$this->table->prepare_items();

		$this->assertSameSets(
			array( $review_comment_id ),
			wp_parse_id_list( wp_list_pluck( $this->table->items, 'comment_ID' ) )
		);
	}

	/**
	 * The Empty Trash form carries the listed comment type in its own field.
	 *
	 * The type drop-down has no option for a type that is not registered with it,
	 * or that has no approved or pending comments, so it submits an empty value.
	 *
	 * @ticket 65537
	 *
	 * @covers WP_Comments_List_Table::extra_tablenav
	 */
	public function test_empty_trash_form_submits_the_listed_comment_type(): void {
		$post_id = self::factory()->post->create();

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => 'private',
				'comment_approved' => 'trash',
			)
		);

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_type'     => '',
				'comment_approved' => 'trash',
			)
		);

		add_filter( 'default_excluded_comment_types', array( $this, 'filter_add_private_comment_type' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$_REQUEST['comment_status'] = 'trash';
		$_REQUEST['comment_type']   = 'private';
		$this->table->prepare_items();

		ob_start();
		$this->table->extra_tablenav( 'top' );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="delete_all"', $output, 'The Empty Trash button should be shown.' );
		$this->assertStringNotContainsString( "<option value='private'", $output, 'The type drop-down should have no option for the listed type.' );
		$this->assertStringContainsString(
			'<input type="hidden" name="listed_comment_type" value="private" />',
			$output,
			'The listed comment type should be submitted in its own field.'
		);
	}

	/**
	 * Adds the 'private' comment type to the default-excluded set.
	 *
	 * @param string[] $excluded_types Comment types excluded by default.
	 * @return string[] Filtered comment types.
	 */
	public function filter_add_private_comment_type( array $excluded_types ): array {
		$excluded_types[] = 'private';

		return $excluded_types;
	}
}
