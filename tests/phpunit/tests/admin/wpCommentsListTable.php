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
	 * Renders a row and returns the action links passed to the 'comment_row_actions' filter.
	 *
	 * @param int $comment_id Comment ID.
	 * @return string[] Action names.
	 */
	protected function get_row_action_names( $comment_id ) {
		$actions = array();

		add_filter(
			'comment_row_actions',
			static function ( $row_actions ) use ( &$actions ) {
				$actions = $row_actions;
				return $row_actions;
			}
		);

		ob_start();
		$this->table->single_row( get_comment( $comment_id ) );
		ob_end_clean();

		return array_keys( $actions );
	}

	/**
	 * Denies the given meta capabilities via the 'map_meta_cap' filter.
	 *
	 * @param string[] $denied_caps Capabilities to deny.
	 */
	protected function deny_caps( array $denied_caps ) {
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) use ( $denied_caps ) {
				return in_array( $cap, $denied_caps, true ) ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array[] {
	 *     @type string[] $denied_caps     Capabilities to deny.
	 *     @type string[] $missing_actions Row actions that should not be shown.
	 * }
	 */
	public static function data_row_actions_respect_moderation_caps() {
		return array(
			'approve_comment'   => array( array( 'approve_comment' ), array( 'approve' ) ),
			'unapprove_comment' => array( array( 'unapprove_comment' ), array( 'unapprove' ) ),
			'spam_comment'      => array( array( 'spam_comment' ), array( 'spam' ) ),
			'delete_comment'    => array( array( 'delete_comment' ), array( 'trash' ) ),
		);
	}

	/**
	 * @ticket 39084
	 *
	 * @covers WP_Comments_List_Table::handle_row_actions
	 *
	 * @dataProvider data_row_actions_respect_moderation_caps
	 *
	 * @param string[] $denied_caps     Capabilities to deny.
	 * @param string[] $missing_actions Row actions that should not be shown.
	 */
	public function test_row_actions_respect_moderation_caps( $denied_caps, $missing_actions ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		$all_actions = $this->get_row_action_names( $comment_id );

		$this->deny_caps( $denied_caps );
		$actions = $this->get_row_action_names( $comment_id );

		$this->assertSame( array_values( array_diff( $all_actions, $missing_actions ) ), $actions );
		foreach ( $missing_actions as $missing_action ) {
			$this->assertContains( $missing_action, $all_actions, "The {$missing_action} action should be shown by default." );
		}
	}

	/**
	 * @ticket 39084
	 *
	 * @covers WP_Comments_List_Table::handle_row_actions
	 */
	public function test_unspam_and_delete_row_actions_respect_moderation_caps() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create(),
				'comment_approved' => 'spam',
			)
		);

		$this->assertContains( 'unspam', $this->get_row_action_names( $comment_id ) );
		$this->assertContains( 'delete', $this->get_row_action_names( $comment_id ) );

		$this->deny_caps( array( 'unspam_comment', 'delete_comment' ) );
		$actions = $this->get_row_action_names( $comment_id );

		$this->assertNotContains( 'unspam', $actions );
		$this->assertNotContains( 'delete', $actions );
	}

	/**
	 * A user granted a single moderation capability sees only that action.
	 *
	 * @ticket 39084
	 *
	 * @covers WP_Comments_List_Table::handle_row_actions
	 */
	public function test_row_actions_for_user_with_only_spam_capability() {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $editor_id ) );

		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );

		wp_set_current_user( $author_id );

		$this->assertSame( array(), $this->get_row_action_names( $comment_id ), 'An author should not see actions on a comment on another user\'s post.' );

		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return ( 'spam_comment' === $cap ) ? array( 'read' ) : $caps;
			},
			10,
			2
		);

		$this->assertSame( array( 'spam' ), $this->get_row_action_names( $comment_id ) );
	}
}
