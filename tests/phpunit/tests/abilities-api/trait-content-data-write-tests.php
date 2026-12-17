<?php

declare( strict_types=1 );

/**
 * Tests shared by the abilities that write `data`: core/content-create and core/content-update.
 *
 * The test class says which post a role writes, builds the input, and checks the written post.
 *
 * @package WordPress
 * @subpackage Abilities API
 */
trait WP_Abilities_Content_Data_Write_Tests {

	/**
	 * Returns the ID of the post that a role writes in the shared tests.
	 *
	 * @param string $role The role, as a fixture name.
	 * @return int|null The post ID, or null when the call creates a post.
	 */
	abstract protected function get_write_post_id( string $role ): ?int;

	/**
	 * Builds the input that writes the given data to a post.
	 *
	 * @param int|null             $post_id The post ID, or null when the call creates a post.
	 * @param array<string, mixed> $data    The data, without the type.
	 * @param list<string>|null    $fields  Optional. The fields, or null for the default. Default null.
	 * @param string               $type    Optional. The post type of a post that the call creates.
	 *                                      Default 'post'.
	 * @return array<string, mixed> The input.
	 */
	abstract protected function build_write_input( ?int $post_id, array $data, ?array $fields = null, string $type = 'post' ): array;

	/**
	 * Asserts that a result is the post item of a successful write and returns the stored post.
	 *
	 * @param mixed    $result  The ability result.
	 * @param int|null $post_id The post ID, or null when the call created a post.
	 * @return WP_Post The stored post.
	 */
	abstract protected function assert_data_written( $result, ?int $post_id ): WP_Post;

	/**
	 * Creates the users and posts that both test classes read: a `page_writer` who may write
	 * pages but not read the drafts of other users, a `publisher` who may publish posts but
	 * not edit published posts, and a draft page of the editor.
	 *
	 * @param WP_UnitTest_Factory $factory The unit test factory.
	 */
	protected static function create_data_write_fixtures( WP_UnitTest_Factory $factory ): void {
		self::$user_ids['page_writer'] = $factory->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( self::$user_ids['page_writer'] )->add_cap( 'edit_pages' );

		self::$user_ids['publisher'] = $factory->user->create( array( 'role' => 'contributor' ) );
		get_userdata( self::$user_ids['publisher'] )->add_cap( 'publish_posts' );

		self::$post_ids['editor_draft_page'] = $factory->post->create(
			array(
				'post_author' => self::$user_ids['editor'],
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
	}

	/**
	 * Registers custom statuses of every visibility, before the abilities are registered.
	 */
	protected function register_custom_statuses(): void {
		register_post_status(
			'cw_public',
			array(
				'label'  => 'Public',
				'public' => true,
			)
		);
		register_post_status(
			'cw_private',
			array(
				'label'   => 'Private',
				'private' => true,
			)
		);
		register_post_status(
			'cw_viewable',
			array(
				'label'              => 'Viewable',
				'internal'           => false,
				'public'             => false,
				'publicly_queryable' => true,
			)
		);
		register_post_status(
			'cw_hidden',
			array(
				'label'     => 'Hidden',
				'protected' => true,
			)
		);

		$this->assertTrue( is_post_status_viewable( 'cw_viewable' ), 'Precondition: the viewable status should be publicly viewable.' );
		$this->assertFalse( get_post_status_object( 'cw_viewable' )->internal, 'Precondition: the viewable status should not be internal.' );
		$this->assertFalse( get_post_status_object( 'cw_hidden' )->internal, 'Precondition: the hidden status should not be internal.' );
		$this->assertFalse( is_post_status_viewable( 'cw_hidden' ), 'Precondition: the hidden status should not be publicly viewable.' );
	}

	/**
	 * Returns statuses that can never be set.
	 *
	 * @return array<string, array{0: string}> The statuses.
	 */
	public static function data_statuses_that_can_never_be_set(): array {
		return array(
			'trash'             => array( 'trash' ),
			'auto-draft'        => array( 'auto-draft' ),
			'inherit'           => array( 'inherit' ),
			'unregistered'      => array( 'cw_unregistered' ),
			'request-pending'   => array( 'request-pending' ),
			'request-confirmed' => array( 'request-confirmed' ),
			'upper case'        => array( 'PUBLISH' ),
			'trailing space'    => array( 'publish ' ),
			'empty string'      => array( '' ),
			'comma-joined list' => array( 'draft,publish' ),
		);
	}

	/**
	 * Called directly, an internal or unregistered status is an invalid attribute.
	 *
	 * @ticket 66706
	 * @dataProvider data_statuses_that_can_never_be_set
	 *
	 * @param string $status The status.
	 */
	public function test_direct_call_rejects_a_status_that_can_never_be_set( string $status ): void {
		$post_id = $this->get_write_post_id( 'administrator' );

		$this->login_as( 'administrator' );
		$result = $this->execute_callback_that_writes_nothing(
			$this->build_write_input(
				$post_id,
				array(
					'title'  => 'Unusable status',
					'status' => $status,
				)
			),
			$post_id
		);

		$this->assert_invalid_attribute( $result, 'status', 'A direct call with a status that can never be set', 'The status must be a registered post status that is not internal.' );
	}

	/**
	 * Returns `date` values that cannot be read as a date.
	 *
	 * @return array<string, array{0: array<string, mixed>}> The dates.
	 */
	public static function data_dates_that_cannot_be_read(): array {
		return array(
			'site that is not a date'    => array( array( 'site' => 'not a date' ) ),
			'gmt that is not a date'     => array( array( 'gmt' => 'not a date' ) ),
			'site that is not a string'  => array( array( 'site' => 20161212 ) ),
			'unreadable site, valid gmt' => array(
				array(
					'site' => 'not a date',
					'gmt'  => '2016-12-12T19:00:00',
				),
			),
			'neither site nor gmt'       => array( array() ),
		);
	}

	/**
	 * Called directly, a `date` that cannot be read is an invalid attribute.
	 *
	 * @ticket 66706
	 * @dataProvider data_dates_that_cannot_be_read
	 *
	 * @param array<string, mixed> $date The `date`.
	 */
	public function test_direct_call_rejects_a_date_that_cannot_be_read( array $date ): void {
		$post_id = $this->get_write_post_id( 'administrator' );

		$this->login_as( 'administrator' );
		$result = $this->execute_callback_that_writes_nothing(
			$this->build_write_input(
				$post_id,
				array(
					'title' => 'Unreadable date',
					'date'  => $date,
				)
			),
			$post_id
		);

		$this->assert_invalid_attribute( $result, 'date', 'A direct call with a date that cannot be read', 'The date must be a valid date in ISO 8601 format.' );
	}

	/**
	 * Returns `data` values with a `status` or an `author` of the wrong type.
	 *
	 * @return array<string, array{0: array<string, mixed>}> The data, without the type.
	 */
	public static function data_malformed_status_or_author(): array {
		return array(
			'status that is a list' => array( array( 'status' => array( 'draft' ) ) ),
			'author that is a word' => array( array( 'author' => 'admin' ) ),
		);
	}

	/**
	 * The permission callback returns false for a `status` or an `author` of the wrong type,
	 * which only a direct call can send.
	 *
	 * @ticket 66706
	 * @dataProvider data_malformed_status_or_author
	 *
	 * @param array<string, mixed> $data The data, without the type.
	 */
	public function test_permission_callback_returns_false_for_a_malformed_status_or_author( array $data ): void {
		$this->login_as( 'administrator' );

		$permission = $this->get_ability_callbacks()['permission_callback'];
		$input      = $this->build_write_input( $this->get_write_post_id( 'administrator' ), $data );

		$this->assertFalse( $permission( $input ), 'The permission callback should return false.' );
	}

	/**
	 * Returns dates that change the stored status: the requested status, the requested GMT date,
	 * and the stored status.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The cases.
	 */
	public static function data_statuses_reported_as_stored(): array {
		return array(
			'publish with a future date' => array( 'publish', self::FUTURE_GMT, 'future' ),
			'future with a past date'    => array( 'future', '2016-12-12T19:00:00', 'publish' ),
		);
	}

	/**
	 * The regular save rules decide the stored status, and the output reports it.
	 *
	 * @ticket 66706
	 * @dataProvider data_statuses_reported_as_stored
	 *
	 * @param string $status   The requested status.
	 * @param string $gmt      The requested GMT date.
	 * @param string $expected The stored status.
	 */
	public function test_output_reports_the_stored_status( string $status, string $gmt, string $expected ): void {
		$post_id = $this->get_write_post_id( 'editor' );

		$this->login_as( 'editor' );

		$input  = $this->build_write_input(
			$post_id,
			array(
				'title'  => 'Scheduled',
				'status' => $status,
				'date'   => array( 'gmt' => $gmt ),
			),
			array( 'status' )
		);
		$result = $this->run_ability( $input );

		$this->assertSame( $expected, $this->assert_data_written( $result, $post_id )->post_status, 'The post should be stored in the expected status.' );
		$this->assertSame( $expected, $result['status'], 'The output should report the stored status.' );
	}

	/**
	 * Returns data that passes the attribute rules and that the save refuses: the data, the
	 * input path the error is about, and the message of the save error.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> The cases.
	 */
	public static function data_posts_refused_by_the_save(): array {
		return array(
			'post without title, content, and excerpt' => array(
				array(
					'title'   => '',
					'content' => '',
					'excerpt' => '',
				),
				'data',
				'Content, title, and excerpt are empty.',
			),
			'date in the year 0'                       => array(
				array(
					'title' => 'Year zero',
					'date'  => array( 'gmt' => '0000-06-15T12:00:00' ),
				),
				'data[date]',
				'Invalid date.',
			),
		);
	}

	/**
	 * An empty post and a date that is not a calendar date, both refused by the save, are
	 * invalid attributes: the error has the message of the save error and the input path.
	 *
	 * @ticket 66706
	 * @dataProvider data_posts_refused_by_the_save
	 *
	 * @param array<string, mixed> $data    The data, without the type.
	 * @param string               $param   The input path the error is about.
	 * @param string               $message The message of the save error.
	 */
	public function test_post_refused_by_the_save_is_an_invalid_attribute( array $data, string $param, string $message ): void {
		$post_id = $this->get_write_post_id( 'administrator' );

		$this->login_as( 'administrator' );

		$result = $this->run_ability_that_writes_nothing( $this->build_write_input( $post_id, $data ), $post_id );

		$this->assert_error( $result, 'content_invalid_attribute', 400, 'A post that the save refuses' );
		$this->assertSame( $message, $result->get_error_message(), 'The message should be the message of the save error.' );
		$this->assertSame( array( $param => $message ), $result->get_error_data()['params'] ?? array(), 'The params should hold only the input path, with the message.' );
	}

	/**
	 * A database error during the save keeps its own code and message, with status 500.
	 *
	 * @ticket 66706
	 */
	public function test_database_error_is_the_save_error(): void {
		global $wpdb;

		$post_id = $this->get_write_post_id( 'administrator' );

		// A create inserts the row of the post, and an update updates it.
		list( $verb, $code, $message ) = null === $post_id
			? array( 'INSERT', 'db_insert_error', 'Could not insert post into the database.' )
			: array( 'UPDATE', 'db_update_error', 'Could not update post in the database.' );

		$this->login_as( 'administrator' );

		$before = self::snapshot( $post_id );

		$suppress = $wpdb->suppress_errors();
		add_filter(
			'query',
			static function ( $query ) use ( $verb ) {
				return str_starts_with( $query, $verb ) ? '],' : $query;
			}
		);

		$result = $this->run_ability( $this->build_write_input( $post_id, array( 'title' => 'Database error' ) ) );

		$wpdb->suppress_errors( $suppress );

		$this->assert_error( $result, $code, 500, 'A database error' );
		$this->assertSame( $message, $result->get_error_message(), 'The message should be the message of the save error.' );
		$this->assertSame( $before, self::snapshot( $post_id ), 'Nothing should be written after a database error.' );
	}

	/**
	 * Returns attributes that are invalid for the user or after sanitization: the role, the data,
	 * the invalid attribute, and the expected error message.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: string}> The cases.
	 */
	public static function data_invalid_attributes(): array {
		return array(
			'missing author named with edit_others_posts' => array(
				'editor',
				array(
					'title'  => 'Nobody',
					'author' => REST_TESTS_IMPOSSIBLY_HIGH_NUMBER,
				),
				'author',
				'The author must be an existing user of this site.',
			),
			'slug that sanitizes to nothing'              => array(
				'administrator',
				array(
					'title' => 'Slug',
					'slug'  => '!!!',
				),
				'slug',
				'The slug must contain characters that are valid in a slug.',
			),
		);
	}

	/**
	 * A missing author named by a user with `edit_others_posts` and a slug that sanitizes to
	 * nothing are invalid attributes.
	 *
	 * @ticket 66706
	 * @dataProvider data_invalid_attributes
	 *
	 * @param string               $role      The role to write as.
	 * @param array<string, mixed> $data      The data, without the type.
	 * @param string               $attribute The invalid attribute.
	 * @param string               $message   The expected error message.
	 */
	public function test_invalid_attribute_is_rejected( string $role, array $data, string $attribute, string $message ): void {
		$post_id = $this->get_write_post_id( $role );

		$this->login_as( $role );

		$result = $this->run_ability_that_writes_nothing( $this->build_write_input( $post_id, $data ), $post_id );

		$this->assert_invalid_attribute( $result, $attribute, "An invalid {$attribute}", $message );
	}

	/**
	 * Quotes, backslashes, and non-ASCII text survive a round trip unchanged.
	 *
	 * @ticket 66706
	 */
	public function test_quotes_backslashes_and_non_ascii_text_survive_a_round_trip(): void {
		$text    = 'He said "it\'s done" \\ C:\\path\\to\\file \\\\server – café, naïve, 日本語, emoji ✓';
		$post_id = $this->get_write_post_id( 'editor' );

		$this->login_as( 'editor' );

		$input  = $this->build_write_input(
			$post_id,
			array(
				'title'   => $text,
				'content' => $text,
				'excerpt' => $text,
			),
			array( 'title.raw', 'content.raw', 'excerpt.raw' )
		);
		$result = $this->run_ability( $input );

		$post = $this->assert_data_written( $result, $post_id );

		$this->assertSame( $text, $post->post_title, 'The stored title should be unchanged.' );
		$this->assertSame( $text, $post->post_content, 'The stored content should be unchanged.' );
		$this->assertSame( $text, $post->post_excerpt, 'The stored excerpt should be unchanged.' );
		$this->assertSame( $text, $result['title']['raw'], 'The returned title should be unchanged.' );
		$this->assertSame( $text, $result['content']['raw'], 'The returned content should be unchanged.' );
		$this->assertSame( $text, $result['excerpt']['raw'], 'The returned excerpt should be unchanged.' );
	}

	/**
	 * Returns markup and the values it is stored and rendered as for a user without
	 * `unfiltered_html`: the role, the sent markup, the stored and the rendered title, and the
	 * stored and the rendered content and excerpt.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}> The cases.
	 */
	public static function data_filtered_markup(): array {
		$script = array(
			'<div>div</div> <strong>strong</strong> <script>oh noes</script>',
			'div <strong>strong</strong> ',
			'div <strong>strong</strong>',
			'<div>div</div> <strong>strong</strong> ',
			"<div>div</div>\n<p> <strong>strong</strong> </p>",
		);

		return array(
			'backslashes and non-ASCII text' => array(
				'author',
				'\o/ ¯\_(ツ)_/¯',
				'\o/ ¯\_(ツ)_/¯',
				'\o/ ¯\_(ツ)_/¯',
				'\o/ ¯\_(ツ)_/¯',
				'<p>\o/ ¯\_(ツ)_/¯</p>',
			),
			'entities'                       => array(
				'author',
				'\\\&\\\ &amp; &invalid; < &lt; &amp;lt;',
				'\\\&amp;\\\ &amp; &amp;invalid; &lt; &lt; &amp;lt;',
				'\\\&amp;\\\ &amp; &amp;invalid; &lt; &lt; &amp;lt;',
				'\\\&amp;\\\ &amp; &amp;invalid; &lt; &lt; &amp;lt;',
				'<p>\\\&amp;\\\ &amp; &amp;invalid; &lt; &lt; &amp;lt;</p>',
			),
			'a script'                       => array_merge( array( 'author' ), $script ),
			'a script of a contributor'      => array_merge( array( 'contributor' ), $script ),
			'a link with extra attributes'   => array(
				'author',
				'<a href="#" target="_blank" unfiltered=true>link</a>',
				'<a href="#">link</a>',
				'<a href="#">link</a>',
				'<a href="#" target="_blank">link</a>',
				'<p><a href="#" target="_blank">link</a></p>',
			),
		);
	}

	/**
	 * Writes the same markup to the title, content, and excerpt as the current user, and returns
	 * the raw and rendered values.
	 *
	 * @param int|null $post_id The post ID, or null when the call creates a post.
	 * @param string   $markup  The markup.
	 * @return array<string, mixed> The ability result.
	 */
	private function write_markup( ?int $post_id, string $markup ): array {
		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title'   => $markup,
					'content' => $markup,
					'excerpt' => $markup,
				),
				array( 'title', 'content.raw', 'content.rendered', 'excerpt.raw', 'excerpt.rendered' )
			)
		);

		$this->assert_data_written( $result, $post_id );

		return $result;
	}

	/**
	 * The markup of an author or a contributor, who lack `unfiltered_html`, is filtered as on any
	 * other save.
	 *
	 * @ticket 66706
	 * @dataProvider data_filtered_markup
	 *
	 * @param string $role           The role to write as.
	 * @param string $input          The sent markup.
	 * @param string $title_raw      The stored title.
	 * @param string $title_rendered The rendered title, trimmed.
	 * @param string $text_raw       The stored content and excerpt.
	 * @param string $text_rendered  The rendered content and excerpt, trimmed.
	 */
	public function test_markup_of_a_user_without_unfiltered_html_is_filtered( string $role, string $input, string $title_raw, string $title_rendered, string $text_raw, string $text_rendered ): void {
		$this->login_as( $role );

		$this->assertFalse( current_user_can( 'unfiltered_html' ), 'Precondition: the user should not have unfiltered_html.' );

		$result = $this->write_markup( $this->get_write_post_id( $role ), $input );

		$this->assertSame( $title_raw, $result['title']['raw'], 'The stored title should be filtered.' );
		$this->assertSame( $title_rendered, trim( $result['title']['rendered'] ), 'The rendered title should be filtered.' );
		$this->assertSame( $text_raw, $result['content']['raw'], 'The stored content should be filtered.' );
		$this->assertSame( $text_rendered, trim( $result['content']['rendered'] ), 'The rendered content should be filtered.' );
		$this->assertSame( $text_raw, $result['excerpt']['raw'], 'The stored excerpt should be filtered.' );
		$this->assertSame( $text_rendered, trim( $result['excerpt']['rendered'] ), 'The rendered excerpt should be filtered.' );
	}

	/**
	 * Asserts that the markup of the current user is stored unchanged.
	 */
	private function assert_markup_is_stored_unchanged(): void {
		$this->assertTrue( current_user_can( 'unfiltered_html' ), 'Precondition: the user should have unfiltered_html.' );

		$markup = '<div>div</div> <strong>strong</strong> <script>oh noes</script>';
		$result = $this->write_markup( $this->get_write_post_id( 'administrator' ), $markup );

		$this->assertSame( $markup, $result['title']['raw'], 'The stored title should not be filtered.' );
		$this->assertSame( $markup, $result['content']['raw'], 'The stored content should not be filtered.' );
		$this->assertSame( $markup, $result['excerpt']['raw'], 'The stored excerpt should not be filtered.' );
	}

	/**
	 * The markup of an administrator with `unfiltered_html` is stored unchanged.
	 *
	 * @group ms-excluded
	 *
	 * @ticket 66706
	 */
	public function test_markup_of_an_administrator_is_not_filtered(): void {
		$this->login_as( 'administrator' );

		$this->assert_markup_is_stored_unchanged();
	}

	/**
	 * On multisite, the markup of a super admin is stored unchanged.
	 *
	 * @group ms-required
	 *
	 * @ticket 66706
	 */
	public function test_markup_of_a_super_admin_is_not_filtered(): void {
		$super_admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $super_admin );
		wp_set_current_user( $super_admin );

		$this->assert_markup_is_stored_unchanged();
	}

	/**
	 * The `fields` input is the same list as the fields of the query, and the output is one post
	 * item, the same object as an item of the query.
	 *
	 * @ticket 66706
	 */
	public function test_fields_and_output_schema_are_those_of_the_query(): void {
		$ability = $this->get_registered_ability();

		$this->assertTrue( wp_has_ability( 'core/content-query' ), 'The query ability should be registered next to the ability.' );

		$query  = wp_get_ability( 'core/content-query' );
		$schema = $ability->get_output_schema();
		$item   = $query->get_output_schema()['properties']['items']['items'];

		$this->assertSame( $this->strip_descriptions( $query->get_input_schema()['properties']['fields'] ), $this->strip_descriptions( $ability->get_input_schema()['properties']['fields'] ), 'The fields should be the same list as the fields of the query.' );
		$this->assertSame( array( 'id' ), $schema['required'], 'The output should always hold the ID.' );
		$this->assertSame( $this->strip_descriptions( $item ), $this->strip_descriptions( $schema ), 'The output should be the same object as a query item.' );
	}

	/**
	 * The `wp_after_insert_post` action fires once for the written post, as in any regular save.
	 *
	 * A save that stores a revision also fires the action for the revision, so only the fires
	 * for the written post are counted.
	 *
	 * @ticket 66706
	 */
	public function test_wp_after_insert_post_fires_once(): void {
		$post_id = $this->get_write_post_id( 'administrator' );
		$fires   = array();
		add_action(
			'wp_after_insert_post',
			static function ( $id ) use ( &$fires ): void {
				$fires[] = (int) $id;
			}
		);

		$this->login_as( 'administrator' );

		$post = $this->assert_data_written( $this->run_ability( $this->build_write_input( $post_id, array( 'title' => 'Hooks' ) ) ), $post_id );

		$this->assertCount( 1, array_keys( $fires, $post->ID, true ), 'wp_after_insert_post should fire once for the written post.' );
	}

	/**
	 * Returns authors that a user without `edit_others_posts` may not name.
	 *
	 * @return array<string, array{0: string}> The authors, as fixture names.
	 */
	public static function data_authors_named_without_edit_others_posts(): array {
		return array(
			'existing user' => array( 'editor' ),
			'missing user'  => array( 'missing' ),
		);
	}

	/**
	 * The permission callback refuses a user without `edit_others_posts` who names another
	 * author, existing or not, so the refusal never tells whether a user exists.
	 *
	 * @ticket 66706
	 * @dataProvider data_authors_named_without_edit_others_posts
	 *
	 * @param string $author The author, as a fixture name.
	 */
	public function test_naming_another_author_without_edit_others_posts_is_refused( string $author ): void {
		$post_id = $this->get_write_post_id( 'author' );

		$this->login_as( 'author' );

		$input  = $this->build_write_input(
			$post_id,
			array(
				'title'  => 'Ghost written',
				'author' => self::$user_ids[ $author ] ?? REST_TESTS_IMPOSSIBLY_HIGH_NUMBER,
			)
		);
		$result = $this->run_ability_that_writes_nothing( $input, $post_id );

		$this->assert_refused( $result, 'Naming another author' );
	}

	/**
	 * On multisite, a user who is not a member of the site cannot be the author.
	 *
	 * @group ms-required
	 *
	 * @ticket 66706
	 */
	public function test_naming_an_author_who_is_not_a_member_of_the_site_is_an_invalid_author(): void {
		$non_member = self::factory()->user->create( array( 'role' => 'author' ) );
		remove_user_from_blog( $non_member, get_current_blog_id() );

		$this->assertFalse( is_user_member_of_blog( $non_member ), 'Precondition: the user should not be a member of the site.' );

		$post_id = $this->get_write_post_id( 'editor' );

		$this->login_as( 'editor' );

		$input  = $this->build_write_input(
			$post_id,
			array(
				'title'  => 'Not a member',
				'author' => $non_member,
			)
		);
		$result = $this->run_ability_that_writes_nothing( $input, $post_id );

		$this->assert_invalid_attribute( $result, 'author', 'An author who is not a member of the site', 'The author must be an existing user of this site.' );
	}

	/**
	 * Returns parents that a page may not have.
	 *
	 * @return array<string, array{0: string}> The parents, as fixture names.
	 */
	public static function data_parents_refused_by_the_permission_callback(): array {
		return array(
			'missing post'               => array( 'missing' ),
			'page the user may not read' => array( 'editor_draft_page' ),
			'revision'                   => array( 'revision' ),
		);
	}

	/**
	 * A missing parent, a parent the user may not read, and a revision, whose type is not exposed
	 * to abilities, are refused by the permission callback, so the refusal never tells whether a
	 * post exists.
	 *
	 * @ticket 66706
	 * @dataProvider data_parents_refused_by_the_permission_callback
	 *
	 * @param string $parent_key The parent, as a fixture name.
	 */
	public function test_parent_that_is_missing_unreadable_or_not_exposed_is_refused( string $parent_key ): void {
		$post_id = $this->get_write_post_id( 'page_writer' );

		$this->login_as( 'page_writer' );

		$this->assertFalse( current_user_can( 'read_post', self::$post_ids['editor_draft_page'] ), 'Precondition: the user should not be able to read the draft page of the editor.' );

		$input  = $this->build_write_input(
			$post_id,
			array(
				'title'  => 'Child',
				'parent' => self::$post_ids[ $parent_key ] ?? REST_TESTS_IMPOSSIBLY_HIGH_NUMBER,
			),
			null,
			'page'
		);
		$result = $this->run_ability_that_writes_nothing( $input, $post_id );

		$this->assert_refused( $result, 'A missing, unreadable, or unexposed parent' );
	}

	/**
	 * A readable parent of another type is an invalid parent.
	 *
	 * @ticket 66706
	 */
	public function test_parent_of_another_type_is_an_invalid_parent(): void {
		$post_id   = $this->get_write_post_id( 'page_writer' );
		$parent_id = self::$post_ids['admin_post'];

		$this->login_as( 'page_writer' );

		$this->assertTrue( current_user_can( 'read_post', $parent_id ), 'Precondition: the user should be able to read the parent.' );

		$input  = $this->build_write_input(
			$post_id,
			array(
				'title'  => 'Child',
				'parent' => $parent_id,
			),
			null,
			'page'
		);
		$result = $this->run_ability_that_writes_nothing( $input, $post_id );

		$this->assert_invalid_attribute( $result, 'parent', 'A parent of another type', 'The parent must be 0, or a post of the same post type that is neither the post itself nor one of its descendants.' );
	}

	/**
	 * An empty title and an empty excerpt are stored next to other content.
	 *
	 * @ticket 66706
	 */
	public function test_empty_title_and_excerpt_are_stored(): void {
		$post_id = $this->get_write_post_id( 'administrator' );
		if ( null !== $post_id ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_title'   => 'Title to clear',
					'post_excerpt' => 'Excerpt to clear.',
				)
			);
		}

		$this->login_as( 'administrator' );

		$input = $this->build_write_input(
			$post_id,
			array(
				'title'   => '',
				'excerpt' => '',
				'content' => 'Only content.',
			)
		);
		$post  = $this->assert_data_written( $this->run_ability( $input ), $post_id );

		$this->assertSame( '', $post->post_title, 'The empty title should be stored.' );
		$this->assertSame( '', $post->post_excerpt, 'The empty excerpt should be stored.' );
		$this->assertSame( 'Only content.', $post->post_content, 'The content should be stored.' );
	}

	/**
	 * A user who may not publish posts cannot set the slug of a post that becomes pending.
	 *
	 * Intentionally strict: the save would drop the slug, so the call is refused instead of the
	 * slug being dropped without notice.
	 *
	 * @ticket 66706
	 */
	public function test_slug_of_a_pending_post_is_refused_without_publish_posts(): void {
		$post_id = $this->get_write_post_id( 'contributor' );

		$this->login_as( 'contributor' );

		$input  = $this->build_write_input(
			$post_id,
			array(
				'title'  => 'Pending slug',
				'status' => 'pending',
				'slug'   => 'pending-slug',
			)
		);
		$result = $this->run_ability_that_writes_nothing( $input, $post_id, 'Nothing should be written for a slug that cannot be stored.' );

		$this->assert_refused( $result, 'A slug on a pending post without publish_posts' );
	}

	/**
	 * A user who may publish posts sets the slug of a post that becomes pending.
	 *
	 * @ticket 66706
	 */
	public function test_slug_of_a_pending_post_is_stored_with_publish_posts(): void {
		$post_id = $this->get_write_post_id( 'publisher' );

		$this->login_as( 'publisher' );

		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title'  => 'Pending slug',
					'status' => 'pending',
					'slug'   => 'pending-slug',
				),
				array( 'status', 'slug' )
			)
		);

		$post = $this->assert_data_written( $result, $post_id );

		$this->assertSame( 'pending', $post->post_status, 'The post should be pending.' );
		$this->assertSame( 'pending-slug', $post->post_name, 'The slug of the pending post should be stored.' );
		$this->assertSame( 'pending', $result['status'], 'The pending status should be returned.' );
		$this->assertSame( 'pending-slug', $result['slug'], 'The slug of the pending post should be returned.' );
	}

	/**
	 * Raw fields are left out when the writer cannot edit the post after the write.
	 *
	 * The user may publish posts but not edit published posts.
	 *
	 * @ticket 66706
	 */
	public function test_raw_fields_are_left_out_when_the_writer_cannot_edit_the_written_post(): void {
		$post_id = $this->get_write_post_id( 'publisher' );

		$this->login_as( 'publisher' );

		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title'   => 'Published once',
					'content' => 'Body.',
					'status'  => 'publish',
				),
				array( 'title', 'content.raw', 'content.rendered' )
			)
		);

		$post = $this->assert_data_written( $result, $post_id );

		$this->assertSame( 'publish', $post->post_status, 'The post should be published.' );
		$this->assertFalse( current_user_can( 'edit_post', $post->ID ), 'The user should not be able to edit the published post.' );
		$this->assertSame( array( 'rendered' => 'Published once' ), $result['title'], 'The title should be returned without its raw value.' );
		$this->assertSame( array( 'rendered' => "<p>Body.</p>\n" ), $result['content'], 'The content should be returned without its raw value.' );
	}

	/**
	 * Registers a flat taxonomy for posts, exposed to abilities, whose terms need the
	 * `manage_categories` capability to be assigned, and returns a term of it.
	 *
	 * Editors have the capability, authors do not.
	 *
	 * @return int The term ID.
	 */
	protected function register_restricted_taxonomy(): int {
		register_taxonomy(
			'cw_restricted',
			'post',
			array(
				'show_in_abilities' => true,
				'capabilities'      => array( 'assign_terms' => 'manage_categories' ),
			)
		);

		return self::factory()->term->create( array( 'taxonomy' => 'cw_restricted' ) );
	}

	/**
	 * Returns the IDs of a post's terms in a taxonomy, sorted.
	 *
	 * @param int    $post_id  The post ID.
	 * @param string $taxonomy The taxonomy name.
	 * @return list<int> The sorted term IDs.
	 */
	protected function get_stored_term_ids( int $post_id, string $taxonomy ): array {
		$term_ids = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		sort( $term_ids );

		return $term_ids;
	}

	/**
	 * The terms of each taxonomy sent are stored and returned.
	 *
	 * @ticket 66904
	 */
	public function test_terms_are_stored_and_returned(): void {
		$categories = self::factory()->category->create_many( 2 );
		$tag        = self::factory()->tag->create();
		$post_id    = $this->get_write_post_id( 'editor' );

		sort( $categories );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title' => 'Tagged',
					'terms' => array(
						'category' => $categories,
						'post_tag' => array( $tag ),
					),
				),
				array( 'terms' )
			)
		);

		$post = $this->assert_data_written( $result, $post_id );

		$this->assertSame( $categories, $this->get_stored_term_ids( $post->ID, 'category' ), 'The categories should be stored.' );
		$this->assertSame( array( $tag ), $this->get_stored_term_ids( $post->ID, 'post_tag' ), 'The tag should be stored.' );
		$this->assertSame( array( 'category', 'post_tag' ), array_keys( $result['terms'] ), 'The output should hold the terms of each taxonomy of the post type.' );
		$this->assertEqualsCanonicalizing( $categories, $result['terms']['category'], 'The output should hold the categories.' );
		$this->assertSame( array( $tag ), $result['terms']['post_tag'], 'The output should hold the tag.' );
	}

	/**
	 * The terms of a taxonomy that the post type does not use are an invalid attribute, also
	 * when the taxonomy is exposed for another post type.
	 *
	 * @ticket 66904
	 */
	public function test_terms_of_a_taxonomy_the_post_type_does_not_use_are_an_invalid_attribute(): void {
		register_taxonomy( 'cw_genre', 'page', array( 'show_in_abilities' => true ) );
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'cw_genre' ) );
		$post_id = $this->get_write_post_id( 'administrator' );

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$before = $this->snapshot( $post_id );
		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title' => 'Wrong taxonomy',
					'terms' => array( 'cw_genre' => array( $term_id ) ),
				)
			)
		);

		$this->assert_invalid_attribute( $result, 'terms.cw_genre', 'Terms of a taxonomy the post type does not use', 'The cw_genre taxonomy is not used by the post type.' );
		$this->assertSame( $before, $this->snapshot( $post_id ), 'Nothing should be written.' );
	}

	/**
	 * Returns term IDs that name no term of the `post_tag` taxonomy.
	 *
	 * @return array<string, array{0: string}> The cases, as `missing` or a taxonomy whose term is sent.
	 */
	public static function data_term_ids_that_name_no_tag(): array {
		return array(
			'missing term'     => array( 'missing' ),
			'term of category' => array( 'category' ),
		);
	}

	/**
	 * A term ID that names no term of the taxonomy is an invalid attribute.
	 *
	 * @ticket 66904
	 * @dataProvider data_term_ids_that_name_no_tag
	 *
	 * @param string $term `missing`, or the taxonomy of the term to send.
	 */
	public function test_term_id_that_names_no_term_of_the_taxonomy_is_an_invalid_attribute( string $term ): void {
		$term_id = 'missing' === $term ? REST_TESTS_IMPOSSIBLY_HIGH_NUMBER : self::factory()->term->create( array( 'taxonomy' => $term ) );
		$post_id = $this->get_write_post_id( 'administrator' );

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$before = $this->snapshot( $post_id );
		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title' => 'Unknown tag',
					'terms' => array( 'post_tag' => array( self::factory()->tag->create(), $term_id ) ),
				)
			)
		);

		$this->assert_invalid_attribute( $result, 'terms.post_tag', 'A term ID that names no tag', 'The post_tag terms must be IDs of existing terms of that taxonomy.' );
		$this->assertSame( $before, $this->snapshot( $post_id ), 'Nothing should be written.' );
	}

	/**
	 * The permission callback refuses terms of a taxonomy whose terms the user may not assign.
	 *
	 * @ticket 66904
	 */
	public function test_terms_the_user_may_not_assign_are_refused(): void {
		$term_id = $this->register_restricted_taxonomy();
		$post_id = $this->get_write_post_id( 'author' );

		$this->login_as( 'author' );
		$this->register_abilities();

		$before = $this->snapshot( $post_id );
		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title' => 'Restricted',
					'terms' => array( 'cw_restricted' => array( $term_id ) ),
				)
			)
		);

		$this->assert_refused( $result, 'Terms the user may not assign' );
		$this->assertSame( $before, $this->snapshot( $post_id ), 'Nothing should be written.' );
	}

	/**
	 * The permission callback refuses a term whose `assign_term` capability the user lacks,
	 * although the user may assign the other terms of the taxonomy.
	 *
	 * @ticket 66904
	 */
	public function test_term_the_user_may_not_assign_is_refused(): void {
		$allowed = self::factory()->tag->create();
		$denied  = self::factory()->tag->create();
		$post_id = $this->get_write_post_id( 'editor' );

		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $denied ) {
				return 'assign_term' === $cap && isset( $args[0] ) && $args[0] === $denied ? array( 'do_not_allow' ) : $caps;
			},
			10,
			4
		);

		$this->login_as( 'editor' );
		$this->register_abilities();

		$this->assertTrue( current_user_can( 'assign_term', $allowed ), 'Precondition: the user should be able to assign the other tag.' );

		$before = $this->snapshot( $post_id );
		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title' => 'One tag denied',
					'terms' => array( 'post_tag' => array( $allowed, $denied ) ),
				)
			)
		);

		$this->assert_refused( $result, 'A term the user may not assign' );
		$this->assertSame( $before, $this->snapshot( $post_id ), 'Nothing should be written.' );
	}

	/**
	 * Terms of a taxonomy that needs a capability the user has are stored.
	 *
	 * @ticket 66904
	 */
	public function test_terms_the_user_may_assign_are_stored(): void {
		$term_id = $this->register_restricted_taxonomy();
		$post_id = $this->get_write_post_id( 'editor' );

		$this->login_as( 'editor' );
		$this->register_abilities();

		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title' => 'Restricted',
					'terms' => array( 'cw_restricted' => array( $term_id ) ),
				),
				array( 'terms.cw_restricted' )
			)
		);

		$post = $this->assert_data_written( $result, $post_id );

		$this->assertSame( array( $term_id ), $this->get_stored_term_ids( $post->ID, 'cw_restricted' ), 'The term should be stored.' );
		$this->assertSame( array( 'cw_restricted' => array( $term_id ) ), $result['terms'], 'The output should hold only the requested taxonomy.' );
	}

	/**
	 * An empty list removes the terms of a taxonomy that has a default term, which the save
	 * assigns to a post without terms in it.
	 *
	 * @ticket 66904
	 */
	public function test_empty_terms_of_a_taxonomy_with_a_default_term_are_removed(): void {
		register_taxonomy(
			'cw_default',
			'post',
			array(
				'show_in_abilities' => true,
				'default_term'      => array( 'name' => 'Default genre' ),
			)
		);
		$post_id = $this->get_write_post_id( 'administrator' );
		if ( null !== $post_id ) {
			wp_set_object_terms( $post_id, array( self::factory()->term->create( array( 'taxonomy' => 'cw_default' ) ) ), 'cw_default' );
		}

		$this->login_as( 'administrator' );
		$this->register_abilities();

		$this->assertNotEmpty( get_option( 'default_term_cw_default' ), 'Precondition: the taxonomy should have a default term.' );

		$result = $this->run_ability(
			$this->build_write_input(
				$post_id,
				array(
					'title' => 'No genre',
					'terms' => array( 'cw_default' => array() ),
				),
				array( 'terms.cw_default' )
			)
		);

		$post = $this->assert_data_written( $result, $post_id );

		$this->assertSame( array(), $this->get_stored_term_ids( $post->ID, 'cw_default' ), 'The terms should be removed.' );
		$this->assertSame( array( 'cw_default' => array() ), $result['terms'], 'The output should hold no term.' );
	}
}
