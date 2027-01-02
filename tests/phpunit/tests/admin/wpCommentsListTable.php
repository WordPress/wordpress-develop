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
			'all type requested'                 => array( 'all' ),
		);
	}

	/**
	 * The untyped and 'all' views leave out the filtered set, and a type in it is
	 * listed when requested by name. A note request is dropped whatever the set is,
	 * because notes have their own visibility rules.
	 *
	 * @ticket 65537
	 *
	 * @dataProvider data_filtered_excluded_comment_types
	 *
	 * @param string[] $excluded_types Comment types returned by the filter.
	 * @param string   $comment_type   The comment_type request value to test.
	 * @param string[] $expected_types Comment types expected in the list.
	 */
	public function test_comments_list_table_follows_filtered_excluded_comment_types( array $excluded_types, string $comment_type, array $expected_types ): void {
		$post_id = self::factory()->post->create();

		foreach ( array( 'comment', 'note', 'private' ) as $type ) {
			self::factory()->comment->create(
				array(
					'comment_post_ID'  => $post_id,
					'comment_type'     => $type,
					'comment_approved' => '1',
				)
			);
		}

		add_filter(
			'default_excluded_comment_types',
			static function () use ( $excluded_types ): array {
				return $excluded_types;
			}
		);

		$_REQUEST['comment_type'] = $comment_type;
		$this->table->prepare_items();

		$this->assertSameSets( $expected_types, wp_list_pluck( $this->table->items, 'comment_type' ) );
	}

	/**
	 * Data provider for test_comments_list_table_follows_filtered_excluded_comment_types().
	 *
	 * @return array<string, array{string[], string, string[]}>
	 */
	public function data_filtered_excluded_comment_types(): array {
		$with_private = array( 'note', 'reaction', 'private' );

		return array(
			'an added type is hidden with no type requested' => array( $with_private, '', array( 'comment' ) ),
			'an added type is hidden from the all view'   => array( $with_private, 'all', array( 'comment' ) ),
			'an added type is listed when requested'      => array( $with_private, 'private', array( 'private' ) ),
			'an empty set surfaces notes'                 => array( array(), '', array( 'comment', 'note', 'private' ) ),
			'a note request is dropped with an empty set' => array( array(), 'note', array( 'comment', 'note', 'private' ) ),
		);
	}

	/**
	 * The Empty Trash form carries the listed comment type in its own field.
	 *
	 * The type drop-down has no option for a type that is not registered with it,
	 * or that has no approved or pending comments, so it submits an empty value.
	 *
	 * @ticket 67133
	 *
	 * @covers WP_Comments_List_Table::extra_tablenav
	 *
	 * @dataProvider data_listed_comment_types
	 *
	 * @param string $comment_type Listed comment type.
	 */
	public function test_empty_trash_form_submits_the_listed_comment_type( string $comment_type ): void {
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create(),
				'comment_type'     => $comment_type,
				'comment_approved' => 'trash',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$_REQUEST['comment_status'] = 'trash';
		$_REQUEST['comment_type']   = wp_slash( $comment_type );
		$this->table->prepare_items();

		ob_start();
		$this->table->extra_tablenav( 'top' );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="delete_all"', $output, 'The Empty Trash button should be shown.' );
		$this->assertStringNotContainsString( "<option value='" . htmlspecialchars( $comment_type, ENT_QUOTES ) . "'", $output, 'The type drop-down should have no option for the listed type.' );
		$this->assertStringContainsString(
			'<input type="hidden" name="listed_comment_type" value="' . htmlspecialchars( $comment_type, ENT_QUOTES ) . '" />',
			$output,
			'The listed comment type should be submitted in its own field.'
		);
	}

	/**
	 * Data provider for test_empty_trash_form_submits_the_listed_comment_type().
	 *
	 * @return array<string, array{string}>
	 */
	public function data_listed_comment_types(): array {
		return array(
			'a type'                     => array( 'private' ),
			'a type with an HTML entity' => array( 'acme&amp;review' ),
		);
	}

	/**
	 * The Empty Spam form carries the listed search term in its own field.
	 *
	 * The search box can be edited without searching again, so it may not hold
	 * the term that produced the list.
	 *
	 * @ticket 67133
	 *
	 * @covers WP_Comments_List_Table::extra_tablenav
	 *
	 * @dataProvider data_listed_search_terms
	 *
	 * @param string $search Search term.
	 */
	public function test_empty_spam_form_submits_the_listed_search( string $search ): void {
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create(),
				'comment_approved' => 'spam',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Show the comment whatever the term, as the button needs a listed comment.
		add_filter(
			'comments_list_table_query_args',
			static function ( array $args ): array {
				$args['search'] = '';
				return $args;
			}
		);

		$_REQUEST['comment_status'] = 'spam';
		$_REQUEST['s']              = wp_slash( $search );
		$this->table->prepare_items();

		ob_start();
		$this->table->display();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="delete_all"', $output, 'The Empty Spam button should be shown.' );
		$this->assertStringContainsString(
			'<input type="hidden" name="listed_search" value="' . htmlspecialchars( $search, ENT_QUOTES ) . '" />',
			$output,
			'The listed search term should be submitted unslashed in its own field.'
		);
	}

	/**
	 * Data provider for test_empty_spam_form_submits_the_listed_search().
	 *
	 * @return array<string, array{string}>
	 */
	public function data_listed_search_terms(): array {
		return array(
			'a term'                  => array( 'widgets' ),
			'no search'               => array( '' ),
			'a quote and a backslash' => array( 'O\'Br\\ien "x"' ),
			'an HTML entity'          => array( '&amp;' ),
		);
	}

	/**
	 * The Empty Trash form carries the listed author filter in its own field.
	 *
	 * @ticket 67133
	 *
	 * @covers WP_Comments_List_Table::extra_tablenav
	 *
	 * @dataProvider data_listed_users
	 *
	 * @param string|string[]|null $user_id  Requested user ID, or null for no filter.
	 * @param string[]             $expected Expected hidden fields.
	 */
	public function test_empty_trash_form_submits_the_listed_users( $user_id, array $expected ): void {
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create(),
				'comment_approved' => 'trash',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Show the comment whatever the author, as the button needs a listed comment.
		add_filter(
			'comments_list_table_query_args',
			static function ( array $args ): array {
				$args['user_id'] = '';
				return $args;
			}
		);

		$_REQUEST['comment_status'] = 'trash';
		if ( null !== $user_id ) {
			$_REQUEST['user_id'] = $user_id;
		}
		$this->table->prepare_items();

		ob_start();
		$this->table->__call( 'extra_tablenav', array( 'top' ) );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="delete_all"', $output, 'The Empty Trash button should be shown.' );

		preg_match_all( '/<input type="hidden" name="listed_user_id[^>]*>/', $output, $matches );
		$this->assertSame( $expected, $matches[0], 'The listed author filter should be submitted in its own fields.' );
	}

	/**
	 * Data provider for test_empty_trash_form_submits_the_listed_users().
	 *
	 * @return array<string, array{string|string[]|null, string[]}>
	 */
	public function data_listed_users(): array {
		return array(
			'no filter'         => array( null, array() ),
			'an empty filter'   => array( '', array() ),
			'one user'          => array( '5', array( '<input type="hidden" name="listed_user_id" value="5" />' ) ),
			'logged-out users'  => array( '0', array( '<input type="hidden" name="listed_user_id" value="0" />' ) ),
			'an array of users' => array(
				array( '5', '7' ),
				array(
					'<input type="hidden" name="listed_user_id[]" value="5" />',
					'<input type="hidden" name="listed_user_id[]" value="7" />',
				),
			),
		);
	}
}
