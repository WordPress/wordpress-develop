<?php

/**
 * Tests for the comment type registration API.
 *
 * @group comment
 */
class Comment_RegisterCommentType_Test extends WP_UnitTestCase {

	/**
	 * Gets a registered comment type object, failing the test if it is missing.
	 *
	 * @param string $comment_type Comment type key.
	 * @return WP_Comment_Type The registered comment type object.
	 */
	private function get_registered_comment_type( string $comment_type ): WP_Comment_Type {
		$comment_type_object = get_comment_type_object( $comment_type );
		$this->assertInstanceOf( WP_Comment_Type::class, $comment_type_object, "The {$comment_type} comment type should be registered." );
		return $comment_type_object;
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 * @covers ::get_comment_type_object
	 */
	public function test_register_comment_type(): void {
		$before = get_comment_type_object( 'foo' );
		$this->assertNull( $before );

		register_comment_type( 'foo' );

		$cobj = get_comment_type_object( 'foo' );
		$this->assertInstanceOf( 'WP_Comment_Type', $cobj );
		$this->assertSame( 'foo', $cobj->name );

		// Test some defaults.
		$this->assertFalse( $cobj->exclude_by_default );
		$this->assertFalse( $cobj->_builtin );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 * @covers ::get_comment_type_labels
	 */
	public function test_register_comment_type_without_labels_uses_default_labels(): void {
		register_comment_type( 'foo' );

		$cobj = $this->get_registered_comment_type( 'foo' );

		$this->assertSame( 'Comments', $cobj->label );
		$this->assertSame( 'Comments', $cobj->labels->name );
		$this->assertSame( 'Comment', $cobj->labels->singular_name );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 */
	public function test_register_comment_type_return_value(): void {
		$this->assertInstanceOf( 'WP_Comment_Type', register_comment_type( 'foo' ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_register_comment_type_with_too_long_name(): void {
		$this->assertInstanceOf( 'WP_Error', register_comment_type( 'comment_type_with_a_too_long_name' ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_register_comment_type_with_empty_name(): void {
		$this->assertInstanceOf( 'WP_Error', register_comment_type( '' ) );
	}

	/**
	 * wp_insert_comment() stores an empty() type as 'comment', so '0' cannot be registered.
	 *
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_register_comment_type_with_zero_name_is_rejected(): void {
		$result = register_comment_type( '0' );

		$this->assertWPError( $result );
		$this->assertSame( 'comment_type_name_invalid', $result->get_error_code() );
		$this->assertFalse( comment_type_exists( '0' ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 */
	public function test_built_in_comment_types_are_registered(): void {
		$this->assertTrue( comment_type_exists( 'comment' ) );
		$this->assertTrue( comment_type_exists( 'pingback' ) );
		$this->assertTrue( comment_type_exists( 'trackback' ) );
		$this->assertTrue( comment_type_exists( 'note' ) );
		$this->assertTrue( comment_type_exists( 'reaction' ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 */
	public function test_built_in_note_type_is_excluded_by_default(): void {
		$note = $this->get_registered_comment_type( 'note' );

		$this->assertTrue( $note->exclude_by_default );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 */
	public function test_built_in_reaction_type_is_excluded_by_default(): void {
		$reaction = $this->get_registered_comment_type( 'reaction' );

		$this->assertTrue( $reaction->exclude_by_default );
		$this->assertTrue( $reaction->_builtin );
		$this->assertSame( 'Reactions', $reaction->label );
		$this->assertSame( 'Reaction', $reaction->labels->singular_name );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::comment_type_exists
	 */
	public function test_comment_type_exists(): void {
		$this->assertFalse( comment_type_exists( 'foo' ) );

		register_comment_type( 'foo' );

		$this->assertTrue( comment_type_exists( 'foo' ) );
	}

	/**
	 * Non-string values are not registered types and must not throw.
	 *
	 * @ticket 35214
	 *
	 * @covers ::comment_type_exists
	 * @covers ::get_comment_type_object
	 */
	public function test_lookups_handle_non_string_types(): void {
		$this->assertNull( get_comment_type_object( null ) );
		$this->assertNull( get_comment_type_object( array( 'comment' ) ) );
		$this->assertNull( get_comment_type_object( 1 ) );
		$this->assertFalse( comment_type_exists( null ) );
		$this->assertFalse( comment_type_exists( array( 'comment' ) ) );
		$this->assertFalse( comment_type_exists( 1 ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_types
	 */
	public function test_get_comment_types_names(): void {
		register_comment_type( 'foo' );

		$types = get_comment_types();

		$this->assertContains( 'comment', $types );
		$this->assertContains( 'foo', $types );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_types
	 */
	public function test_get_comment_types_objects(): void {
		register_comment_type( 'foo' );

		$types = get_comment_types( array(), 'objects' );

		$this->assertInstanceOf( 'WP_Comment_Type', $types['foo'] );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_types
	 */
	public function test_get_comment_types_filtered_by_property(): void {
		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );
		register_comment_type( 'bar' );

		$excluded = get_comment_types( array( 'exclude_by_default' => true ) );

		$this->assertContains( 'foo', $excluded );
		$this->assertContains( 'note', $excluded );
		$this->assertContains( 'reaction', $excluded );
		$this->assertNotContains( 'bar', $excluded );
		$this->assertNotContains( 'comment', $excluded );
	}

	/**
	 * Registering a type with `exclude_by_default` is enough to exclude it.
	 *
	 * @ticket 35214
	 * @ticket 65537
	 *
	 * @covers ::wp_get_default_excluded_comment_types
	 */
	public function test_registered_comment_types_supply_the_default_excluded_types(): void {
		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );
		register_comment_type( 'bar' );

		$this->assertSame(
			array( 'note', 'reaction', 'foo' ),
			wp_get_default_excluded_comment_types(),
			'Only the types registered with exclude_by_default should be excluded.'
		);
	}

	/**
	 * Plugins filtering the excluded types see the registered ones and have the last word.
	 *
	 * @ticket 35214
	 * @ticket 65537
	 *
	 * @covers ::wp_get_default_excluded_comment_types
	 */
	public function test_default_excluded_comment_types_filter_receives_the_registered_types(): void {
		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );

		$received = null;
		add_filter(
			'default_excluded_comment_types',
			static function ( array $excluded_types ) use ( &$received ): array {
				$received = $excluded_types;
				return array( 'note' );
			}
		);

		$this->assertSame( array( 'note' ), wp_get_default_excluded_comment_types() );
		$this->assertSame( array( 'note', 'reaction', 'foo' ), $received );
	}

	/**
	 * The registry is the only source of the excluded types, so a built-in type can be included.
	 *
	 * @ticket 35214
	 *
	 * @covers ::wp_get_default_excluded_comment_types
	 */
	public function test_args_filter_can_include_a_built_in_comment_type_by_default(): void {
		add_filter(
			'register_reaction_comment_type_args',
			static function ( array $args ): array {
				$args['exclude_by_default'] = false;
				return $args;
			}
		);

		create_initial_comment_types();

		$this->assertSame( array( 'note' ), wp_get_default_excluded_comment_types() );
	}

	/**
	 * An args filter callback that forgets to return must not expose notes in default results.
	 *
	 * @ticket 35214
	 *
	 * @covers WP_Comment_Type::set_props
	 */
	public function test_args_filter_without_a_return_value_keeps_the_original_args(): void {
		add_filter( 'register_comment_type_args', '__return_null' );

		create_initial_comment_types();

		$this->assertSame( array( 'note', 'reaction' ), wp_get_default_excluded_comment_types() );
		$this->assertSame( 'Notes', $this->get_registered_comment_type( 'note' )->label );
	}

	/**
	 * Gets the IDs of a post's comments, as a comment query returns them.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $args    Optional. Extra comment query arguments.
	 * @return int[] Comment IDs.
	 */
	private function get_post_comment_ids( int $post_id, array $args = array() ): array {
		$comment_ids = get_comments(
			array_merge(
				array(
					'post_id' => $post_id,
					'fields'  => 'ids',
				),
				$args
			)
		);

		$this->assertIsArray( $comment_ids );

		return wp_parse_id_list( $comment_ids );
	}

	/**
	 * Comments of an excluded type are left out of default queries, and returned when
	 * the type, or every type, is asked for.
	 *
	 * @ticket 35214
	 * @ticket 65537
	 *
	 * @covers ::register_comment_type
	 * @covers ::wp_get_default_excluded_comment_types
	 */
	public function test_comment_type_excluded_by_default_is_left_out_of_default_queries(): void {
		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );
		register_comment_type( 'bar' );

		$post_id    = self::factory()->post->create();
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		$foo_id     = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'foo',
			)
		);
		$bar_id     = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'bar',
			)
		);

		$this->assertSameSets(
			array( $comment_id, $bar_id ),
			$this->get_post_comment_ids( $post_id ),
			'A default query should leave out the excluded type and keep the other registered type.'
		);
		$this->assertSameSets(
			array( $foo_id ),
			$this->get_post_comment_ids( $post_id, array( 'type' => 'foo' ) ),
			'A query for the excluded type should return it.'
		);
		$this->assertSameSets(
			array( $foo_id, $bar_id ),
			$this->get_post_comment_ids( $post_id, array( 'type__in' => array( 'foo', 'bar' ) ) ),
			'A query naming the excluded type in type__in should return it.'
		);
		$this->assertSameSets(
			array( $comment_id, $foo_id, $bar_id ),
			$this->get_post_comment_ids( $post_id, array( 'type' => 'all' ) ),
			'A query for all types should return the excluded type.'
		);
	}

	/**
	 * Comments of an excluded type are left out of the stored post comment count.
	 *
	 * @ticket 35214
	 * @ticket 65537
	 *
	 * @covers ::register_comment_type
	 * @covers ::wp_get_default_excluded_comment_types
	 */
	public function test_comment_type_excluded_by_default_is_left_out_of_the_post_comment_count(): void {
		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );
		register_comment_type( 'bar' );

		$post_id = self::factory()->post->create();

		self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'foo',
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'bar',
			)
		);

		$this->assertSame( 2, (int) get_comments_number( $post_id ) );
	}

	/**
	 * Unregistering an excluded type stops excluding it: its comments are stored either
	 * way, and behave like any other unregistered type again.
	 *
	 * @ticket 35214
	 * @ticket 65537
	 *
	 * @covers ::unregister_comment_type
	 * @covers ::wp_get_default_excluded_comment_types
	 */
	public function test_unregistering_a_comment_type_stops_excluding_it(): void {
		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );

		$post_id = self::factory()->post->create();
		$foo_id  = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'foo',
			)
		);

		$this->assertSame( array(), $this->get_post_comment_ids( $post_id ), 'The type should be excluded while it is registered.' );
		$this->assertSame( 0, (int) get_comments_number( $post_id ) );

		unregister_comment_type( 'foo' );

		$this->assertSame( array( $foo_id ), $this->get_post_comment_ids( $post_id ), 'The type should be returned once it is unregistered.' );

		// The stored count only follows after a recount.
		wp_update_comment_count_now( $post_id );

		$this->assertSame( 1, (int) get_comments_number( $post_id ) );
	}

	/**
	 * The args filters can exclude a built-in type by default, which leaves it out of
	 * default results like any other excluded type.
	 *
	 * @ticket 35214
	 * @ticket 65537
	 *
	 * @covers WP_Comment_Type::set_props
	 * @covers ::wp_get_default_excluded_comment_types
	 */
	public function test_args_filter_can_exclude_a_built_in_comment_type_by_default(): void {
		add_filter(
			'register_pingback_comment_type_args',
			static function ( array $args ): array {
				$args['exclude_by_default'] = true;
				return $args;
			}
		);

		create_initial_comment_types();

		$this->assertTrue( $this->get_registered_comment_type( 'pingback' )->exclude_by_default );
		$this->assertTrue( $this->get_registered_comment_type( 'pingback' )->_builtin, 'The type should still be built-in.' );

		$post_id      = self::factory()->post->create();
		$comment_id   = self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		$pingback_id  = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'pingback',
			)
		);
		$trackback_id = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'trackback',
			)
		);

		$this->assertSameSets(
			array( $comment_id, $trackback_id ),
			$this->get_post_comment_ids( $post_id ),
			'A default query should leave out pingbacks.'
		);
		$this->assertSameSets(
			array( $pingback_id ),
			$this->get_post_comment_ids( $post_id, array( 'type' => 'pingback' ) ),
			'A query for pingbacks should return them.'
		);
		$this->assertSameSets(
			array( $pingback_id, $trackback_id ),
			$this->get_post_comment_ids( $post_id, array( 'type' => 'pings' ) ),
			'A query for pings should return pingbacks.'
		);
		$this->assertSame( 2, (int) get_comments_number( $post_id ), 'The post comment count should leave out pingbacks.' );
	}

	/**
	 * The built-in types are registered early on 'init', like the initial post types,
	 * and again whenever the locale changes.
	 *
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 */
	public function test_create_initial_comment_types_is_hooked_on_init_and_locale_change(): void {
		$this->assertSame( 0, has_action( 'init', 'create_initial_comment_types' ) );
		$this->assertSame( 10, has_action( 'change_locale', 'create_initial_comment_types' ) );
	}

	/**
	 * Switching locale rebuilds the built-in labels through the locale switcher.
	 *
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 */
	public function test_built_in_labels_are_rebuilt_by_switch_to_locale(): void {
		add_filter(
			'gettext',
			static function ( $translation, $text ) {
				return 'Comments' === $text ? 'Kommentare' : $translation;
			},
			10,
			2
		);

		$this->assertSame( 'Comments', $this->get_registered_comment_type( 'comment' )->label, 'The label should not be rebuilt before the locale changes.' );

		$this->assertTrue( switch_to_locale( 'de_DE' ), 'The locale should be switched.' );

		try {
			$this->assertSame( 'Kommentare', $this->get_registered_comment_type( 'comment' )->label );
		} finally {
			restore_previous_locale();
		}
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::unregister_comment_type
	 */
	public function test_unregister_comment_type(): void {
		register_comment_type( 'foo' );

		$this->assertTrue( unregister_comment_type( 'foo' ) );
		$this->assertNull( get_comment_type_object( 'foo' ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::unregister_comment_type
	 */
	public function test_unregister_comment_type_unknown_returns_error(): void {
		$this->assertWPError( unregister_comment_type( 'does_not_exist' ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::unregister_comment_type
	 */
	public function test_unregister_comment_type_twice_returns_error(): void {
		register_comment_type( 'foo' );

		$this->assertTrue( unregister_comment_type( 'foo' ) );
		$this->assertWPError( unregister_comment_type( 'foo' ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::unregister_comment_type
	 *
	 * @dataProvider data_built_in_comment_types
	 */
	public function test_unregister_built_in_comment_type_is_not_allowed( string $comment_type ): void {
		$this->assertWPError( unregister_comment_type( $comment_type ) );
		$this->assertTrue( comment_type_exists( $comment_type ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<int, array{0: string}>
	 */
	public function data_built_in_comment_types(): array {
		return array(
			array( 'comment' ),
			array( 'pingback' ),
			array( 'trackback' ),
			array( 'note' ),
			array( 'reaction' ),
		);
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 *
	 * @expectedIncorrectUsage register_comment_type
	 *
	 * @dataProvider data_built_in_comment_types
	 */
	public function test_register_built_in_comment_type_is_rejected( string $comment_type ): void {
		$original_label = $this->get_registered_comment_type( $comment_type )->label;

		$result = register_comment_type( $comment_type, array( 'label' => 'Hijacked' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'comment_type_builtin', $result->get_error_code() );
		$this->assertSame( $original_label, $this->get_registered_comment_type( $comment_type )->label );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 */
	public function test_register_comment_type_twice_overwrites_previous_registration(): void {
		register_comment_type( 'foo', array( 'label' => 'First' ) );
		register_comment_type( 'foo', array( 'label' => 'Second' ) );

		$this->assertSame( 'Second', $this->get_registered_comment_type( 'foo' )->label );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 * @covers ::unregister_comment_type
	 */
	public function test_register_after_unregister_succeeds(): void {
		register_comment_type( 'foo' );
		unregister_comment_type( 'foo' );

		$this->assertInstanceOf( 'WP_Comment_Type', register_comment_type( 'foo' ) );
		$this->assertTrue( comment_type_exists( 'foo' ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 */
	public function test_registered_comment_type_actions_fire(): void {
		$action         = new MockAction();
		$action_for_foo = new MockAction();

		add_action( 'registered_comment_type', array( $action, 'action' ) );
		add_action( 'registered_comment_type_foo', array( $action_for_foo, 'action' ) );

		register_comment_type( 'foo' );

		$this->assertSame( 1, $action->get_call_count() );
		$this->assertSame( 1, $action_for_foo->get_call_count() );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::unregister_comment_type
	 */
	public function test_unregistered_comment_type_action_fires(): void {
		register_comment_type( 'foo' );

		$action = new MockAction();
		add_action( 'unregistered_comment_type', array( $action, 'action' ) );

		unregister_comment_type( 'foo' );

		$this->assertSame( 1, $action->get_call_count() );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 */
	public function test_register_comment_type_with_20_character_name_succeeds(): void {
		$comment_type = str_repeat( 'a', 20 );

		$this->assertInstanceOf( 'WP_Comment_Type', register_comment_type( $comment_type ) );
		$this->assertTrue( comment_type_exists( $comment_type ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 *
	 * @expectedIncorrectUsage register_comment_type
	 *
	 * @dataProvider data_comment_type_names_changed_by_sanitize_key
	 */
	public function test_register_comment_type_name_that_sanitize_key_would_change_is_rejected( string $comment_type ): void {
		$result = register_comment_type( $comment_type );

		$this->assertWPError( $result );
		$this->assertSame( 'comment_type_name_invalid', $result->get_error_code() );
		$this->assertFalse( comment_type_exists( $comment_type ) );
		$this->assertFalse( comment_type_exists( sanitize_key( $comment_type ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_comment_type_names_changed_by_sanitize_key(): array {
		return array(
			'uppercase'          => array( 'Review' ),
			'spaces and symbols' => array( 'Foo Bar!' ),
		);
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_types
	 */
	public function test_get_comment_types_with_or_operator(): void {
		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );
		register_comment_type( 'bar' );

		$types = get_comment_types(
			array(
				'_builtin'           => true,
				'exclude_by_default' => true,
			),
			'names',
			'or'
		);

		// 'comment' matches on _builtin, 'foo' matches on exclude_by_default.
		$this->assertContains( 'comment', $types );
		$this->assertContains( 'foo', $types );
		$this->assertNotContains( 'bar', $types );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_types
	 */
	public function test_get_comment_types_with_not_operator(): void {
		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );

		$types = get_comment_types( array( 'exclude_by_default' => true ), 'names', 'not' );

		$this->assertContains( 'comment', $types );
		$this->assertNotContains( 'note', $types );
		$this->assertNotContains( 'foo', $types );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_types
	 */
	public function test_get_comment_types_names_output_is_keyed_by_type_name(): void {
		register_comment_type( 'foo' );

		$types = get_comment_types();

		$this->assertSame( 'foo', $types['foo'] );
		$this->assertSame( 'comment', $types['comment'] );
	}

	/**
	 * Registering the built-in types again, as 'init' and 'change_locale' do, must not leave
	 * a gap in which a query run from a registration filter returns notes or reactions.
	 *
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 *
	 * @dataProvider data_registration_filters
	 *
	 * @param string $hook_name Filter that runs while a built-in type is being registered.
	 */
	public function test_excluded_types_stay_excluded_while_registered_again( string $hook_name ): void {
		$post_id = self::factory()->post->create();

		foreach ( array( 'note', 'reaction' ) as $comment_type ) {
			self::factory()->comment->create(
				array(
					'comment_post_ID' => $post_id,
					'comment_type'    => $comment_type,
				)
			);
		}

		$excluded_types = array();
		$comment_ids    = array();

		add_filter(
			$hook_name,
			function ( $value ) use ( $post_id, &$excluded_types, &$comment_ids ) {
				$excluded_types[] = wp_get_default_excluded_comment_types();
				$comment_ids[]    = $this->get_post_comment_ids( $post_id );
				return $value;
			}
		);

		create_initial_comment_types();

		$this->assertSame( array( array( 'note', 'reaction' ) ), $excluded_types, 'Both types should stay in the excluded list.' );
		$this->assertSame( array( array() ), $comment_ids, 'A default query should not return notes or reactions.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_registration_filters(): array {
		return array(
			'note args'       => array( 'register_note_comment_type_args' ),
			'note labels'     => array( 'comment_type_labels_note' ),
			'reaction args'   => array( 'register_reaction_comment_type_args' ),
			'reaction labels' => array( 'comment_type_labels_reaction' ),
		);
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 */
	public function test_create_initial_comment_types_is_idempotent(): void {
		create_initial_comment_types();
		create_initial_comment_types();

		$this->assertCount( 5, get_comment_types( array( '_builtin' => true ) ) );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_labels
	 */
	public function test_labels_are_built_from_args(): void {
		register_comment_type(
			'foo',
			array(
				'label'  => 'Foos',
				'labels' => array(
					'singular_name' => 'Foo',
				),
			)
		);

		$cobj = $this->get_registered_comment_type( 'foo' );

		$this->assertSame( 'Foos', $cobj->label );
		$this->assertSame( 'Foos', $cobj->labels->name );
		$this->assertSame( 'Foo', $cobj->labels->singular_name );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_labels
	 */
	public function test_comment_type_labels_filter(): void {
		add_filter(
			'comment_type_labels_foo',
			static function ( stdClass $labels ): stdClass {
				$labels->singular_name = 'Filtered Foo';
				return $labels;
			}
		);

		register_comment_type( 'foo' );

		$this->assertSame( 'Filtered Foo', $this->get_registered_comment_type( 'foo' )->labels->singular_name );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_labels
	 */
	public function test_label_only_registration_populates_label_fallback_chain(): void {
		register_comment_type( 'foo', array( 'label' => 'Foos' ) );

		$labels = $this->get_registered_comment_type( 'foo' )->labels;

		$this->assertSame( 'Foos', $labels->name );
		$this->assertSame( 'Foos', $labels->singular_name );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_labels
	 */
	public function test_labels_do_not_include_post_type_only_labels(): void {
		register_comment_type( 'foo', array( 'label' => 'Foos' ) );

		$labels = $this->get_registered_comment_type( 'foo' )->labels;

		$this->assertObjectNotHasProperty( 'menu_name', $labels );
		$this->assertObjectNotHasProperty( 'name_admin_bar', $labels );
		$this->assertObjectNotHasProperty( 'all_items', $labels );
		$this->assertObjectNotHasProperty( 'archives', $labels );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_labels
	 */
	public function test_get_comment_type_labels_does_not_modify_a_registered_type(): void {
		register_comment_type( 'foo', array( 'label' => 'Foos' ) );

		$comment_type_object = $this->get_registered_comment_type( 'foo' );
		$registered_labels   = get_object_vars( $comment_type_object->labels );

		$first  = get_comment_type_labels( $comment_type_object );
		$second = get_comment_type_labels( $comment_type_object );

		$this->assertSame( $registered_labels, get_object_vars( $comment_type_object->labels ), 'The registered labels should not change.' );
		$this->assertEquals( $first, $second, 'Repeated calls should return the same labels.' );
		$this->assertObjectNotHasProperty( 'archives', $second, 'Post-type-only labels should not appear on repeated calls.' );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_labels
	 */
	public function test_comment_type_labels_filter_missing_name_is_backfilled(): void {
		add_filter(
			'comment_type_labels_foo',
			static function ( stdClass $labels ): stdClass {
				unset( $labels->name );
				return $labels;
			}
		);

		register_comment_type( 'foo', array( 'label' => 'Foos' ) );

		$this->assertSame( 'Foos', $this->get_registered_comment_type( 'foo' )->labels->name );
	}

	/**
	 * A non-string label falls back to its default instead of failing the typed `$label` property.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_labels
	 * @covers WP_Comment_Type::set_props
	 *
	 * @dataProvider data_non_string_label_names
	 *
	 * @param mixed $name Value passed as the `name` label.
	 */
	public function test_non_string_label_name_falls_back_to_default( $name ): void {
		register_comment_type( 'foo', array( 'labels' => array( 'name' => $name ) ) );

		$comment_type = $this->get_registered_comment_type( 'foo' );

		$this->assertSame( 'Comments', $comment_type->label );
		$this->assertSame( 'Comments', $comment_type->labels->name );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_labels
	 * @covers WP_Comment_Type::set_props
	 *
	 * @dataProvider data_non_string_label_names
	 *
	 * @param mixed $name Value the labels filter sets as the `name` label.
	 */
	public function test_comment_type_labels_filter_non_string_name_falls_back( $name ): void {
		add_filter(
			'comment_type_labels_foo',
			static function ( stdClass $labels ) use ( $name ): stdClass {
				$labels->name = $name;
				return $labels;
			}
		);

		register_comment_type( 'foo', array( 'label' => 'Foos' ) );

		$comment_type = $this->get_registered_comment_type( 'foo' );

		$this->assertSame( 'Foos', $comment_type->label );
		$this->assertSame( 'Foos', $comment_type->labels->name );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ mixed }>
	 */
	public function data_non_string_label_names(): array {
		return array(
			'null'  => array( null ),
			'array' => array( array( 'Foos' ) ),
			'int'   => array( 5 ),
		);
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 */
	public function test_registered_comment_type_action_receives_type_and_object(): void {
		$action = new MockAction();

		add_action( 'registered_comment_type', array( $action, 'action' ), 10, 2 );

		register_comment_type( 'foo' );

		$args = $action->get_args();

		$this->assertSame( 'foo', $args[0][0] );
		$this->assertInstanceOf( 'WP_Comment_Type', $args[0][1] );
		$this->assertSame( 'foo', $args[0][1]->name );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 */
	public function test_registered_comment_type_exposes_cap_object(): void {
		register_comment_type( 'foo', array( 'capability_type' => 'review' ) );

		$cobj = $this->get_registered_comment_type( 'foo' );

		$this->assertSame( 'edit_reviews', $cobj->cap->edit_comments );
		$this->assertSame( 'moderate_reviews', $cobj->cap->moderate_comments );
	}

	/**
	 * The built-in comment type's capabilities match the existing core comment capabilities.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_built_in_comment_type_capabilities_are_backward_compatible(): void {
		$cobj = $this->get_registered_comment_type( 'comment' );

		$this->assertSame( 'edit_comment', $cobj->cap->edit_comment );
		$this->assertSame( 'moderate_comments', $cobj->cap->moderate_comments );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_from_string(): void {
		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => array(),
			)
		);

		$this->assertSame( 'edit_review', $caps->edit_comment );
		$this->assertSame( 'edit_reviews', $caps->edit_comments );
		$this->assertSame( 'edit_others_reviews', $caps->edit_others_comments );
		$this->assertSame( 'delete_review', $caps->delete_comment );
		$this->assertSame( 'moderate_reviews', $caps->moderate_comments );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_honors_capabilities_override(): void {
		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'comment',
				'capabilities'    => array(
					'edit_comments' => 'manage_stuff',
				),
			)
		);

		$this->assertSame( 'manage_stuff', $caps->edit_comments );
	}

	/**
	 * The full set of meta and primitive capabilities is generated from the base.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_generates_full_set(): void {
		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => array(),
			)
		);

		$expected = array(
			// Meta capabilities.
			'edit_comment'           => 'edit_review',
			'delete_comment'         => 'delete_review',
			'moderate_comment'       => 'moderate_review',
			// Primitive capabilities.
			'edit_comments'          => 'edit_reviews',
			'edit_others_comments'   => 'edit_others_reviews',
			'delete_comments'        => 'delete_reviews',
			'delete_others_comments' => 'delete_others_reviews',
			'moderate_comments'      => 'moderate_reviews',
		);

		$this->assertSame( $expected, (array) $caps );
	}

	/**
	 * An array capability type supplies an explicit plural base for primitive caps.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_from_array(): void {
		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => array( 'story', 'stories' ),
				'capabilities'    => array(),
			)
		);

		// Singular base drives the meta capabilities.
		$this->assertSame( 'edit_story', $caps->edit_comment );
		$this->assertSame( 'delete_story', $caps->delete_comment );
		// Explicit plural base drives the primitive capabilities.
		$this->assertSame( 'edit_stories', $caps->edit_comments );
		$this->assertSame( 'delete_stories', $caps->delete_comments );
		$this->assertSame( 'delete_others_stories', $caps->delete_others_comments );
		$this->assertSame( 'moderate_stories', $caps->moderate_comments );
	}

	/**
	 * No 'read_comment' meta capability is generated, as core defines no semantics
	 * for reading a single comment.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_omits_read_comment(): void {
		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => array(),
			)
		);

		$this->assertObjectNotHasProperty( 'read_comment', $caps );
		$this->assertObjectNotHasProperty( 'read_comment', $this->get_registered_comment_type( 'comment' )->cap );
	}

	/**
	 * The built-in types register without a capability type, so they share one cap set.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 *
	 * @dataProvider data_built_in_comment_types
	 *
	 * @param string $comment_type Built-in comment type name.
	 */
	public function test_built_in_comment_types_share_the_comment_capabilities( string $comment_type ): void {
		$this->assertEquals(
			$this->get_registered_comment_type( 'comment' )->cap,
			$this->get_registered_comment_type( $comment_type )->cap
		);
	}

	/**
	 * An override applies to meta capabilities as well as primitives, so a type can point a
	 * meta capability at a name that map_meta_cap() already resolves.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_honors_a_meta_capability_override(): void {
		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => array(
					'edit_comment' => 'edit_review_item',
				),
			)
		);

		$this->assertSame( 'edit_review_item', $caps->edit_comment, 'The override should win.' );
		$this->assertSame( 'delete_review', $caps->delete_comment, 'The rest should still derive from the base.' );
	}

	/**
	 * An invalid capability type falls back to the default base instead of building junk names.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 *
	 * @dataProvider data_invalid_capability_types
	 *
	 * @param mixed $capability_type Invalid capability type.
	 */
	public function test_get_comment_type_capabilities_falls_back_for_invalid_capability_type( $capability_type ): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		$args = (object) array(
			'capability_type' => $capability_type,
			'capabilities'    => array(),
		);
		$caps = get_comment_type_capabilities( $args );

		$this->assertSame( 'edit_comment', $caps->edit_comment, 'The meta capabilities should use the default base.' );
		$this->assertSame( 'edit_comments', $caps->edit_comments, 'The primitive capabilities should use the default base.' );
		$this->assertSame( $capability_type, $args->capability_type, 'The arguments should not be modified.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ mixed }>
	 */
	public function data_invalid_capability_types(): array {
		return array(
			'null'                   => array( null ),
			'empty string'           => array( '' ),
			'integer'                => array( 5 ),
			'object'                 => array( new stdClass() ),
			'uppercase'              => array( 'Review' ),
			'invalid characters'     => array( 'review item' ),
			'single item array'      => array( array( 'story' ) ),
			'three item array'       => array( array( 'story', 'stories', 'tales' ) ),
			'associative array'      => array(
				array(
					'singular' => 'story',
					'plural'   => 'stories',
				),
			),
			'array with empty base'  => array( array( 'story', '' ) ),
			'array with array base'  => array( array( 'story', array( 'stories' ) ) ),
			'array with invalid key' => array( array( 'story', 'Stories' ) ),
		);
	}

	/**
	 * A `capabilities` argument that is not an array is ignored instead of causing a fatal error.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 *
	 * @dataProvider data_invalid_capabilities_arguments
	 *
	 * @param mixed $capabilities Invalid capabilities argument.
	 */
	public function test_get_comment_type_capabilities_ignores_invalid_capabilities_argument( $capabilities ): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => $capabilities,
			)
		);

		$this->assertSame( 'edit_review', $caps->edit_comment );
		$this->assertSame( 'edit_reviews', $caps->edit_comments );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ mixed }>
	 */
	public function data_invalid_capabilities_arguments(): array {
		return array(
			'null'    => array( null ),
			'string'  => array( 'edit_reviews' ),
			'integer' => array( 5 ),
			'object'  => array( (object) array( 'edit_comments' => 'edit_reviews' ) ),
		);
	}

	/**
	 * Unknown keys, and values that are not non-empty strings, are dropped from the overrides.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_drops_invalid_overrides(): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => array(
					'edit_comment'      => array( 'edit_review' ),
					'read_comment'      => 'read',
					0                   => 'edit_posts',
					'delete_comments'   => '',
					'moderate_comments' => 'manage_reviews',
				),
			)
		);

		$expected = array(
			'edit_comment'           => 'edit_review',
			'delete_comment'         => 'delete_review',
			'moderate_comment'       => 'moderate_review',
			'edit_comments'          => 'edit_reviews',
			'edit_others_comments'   => 'edit_others_reviews',
			'delete_comments'        => 'delete_reviews',
			'delete_others_comments' => 'delete_others_reviews',
			'moderate_comments'      => 'manage_reviews',
		);

		$this->assertSame( $expected, (array) $caps );
	}

	/**
	 * A base whose meta capabilities core already maps falls back to the default base.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 * @covers ::_is_reserved_comment_type_meta_cap
	 *
	 * @dataProvider data_colliding_capability_types
	 *
	 * @param string|string[] $capability_type Capability type whose meta capabilities collide.
	 */
	public function test_get_comment_type_capabilities_falls_back_for_colliding_capability_type( $capability_type ): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		$args = (object) array(
			'capability_type' => $capability_type,
			'capabilities'    => array(),
		);
		$caps = get_comment_type_capabilities( $args );

		$this->assertSame( 'edit_comment', $caps->edit_comment );
		$this->assertSame( 'delete_comment', $caps->delete_comment );
		$this->assertSame( 'edit_comments', $caps->edit_comments, 'The plural base should fall back too.' );
		$this->assertSame( $capability_type, $args->capability_type, 'The arguments should not be modified.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ string|string[] }>
	 */
	public function data_colliding_capability_types(): array {
		return array(
			'post'           => array( 'post' ),
			'page'           => array( 'page' ),
			'user'           => array( 'user' ),
			'term'           => array( 'term' ),
			'site'           => array( 'site' ),
			'app_password'   => array( 'app_password' ),
			'post_meta'      => array( 'post_meta' ),
			'comment_meta'   => array( 'comment_meta' ),
			'block_binding'  => array( 'block_binding' ),
			'post as array'  => array( array( 'post', 'stories' ) ),
			'post plural'    => array( array( 'review', 'post' ) ),
			'comment plural' => array( array( 'review', 'comment' ) ),
			'theme'          => array( 'theme' ),
			'others_blocks'  => array( array( 'review', 'others_blocks' ) ),
		);
	}

	/**
	 * Registering a type with a colliding base stores the default base.
	 *
	 * @ticket 35214
	 *
	 * @covers WP_Comment_Type::set_props
	 */
	public function test_register_comment_type_with_colliding_capability_type_uses_default(): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		$comment_type = register_comment_type( 'foo', array( 'capability_type' => 'user' ) );

		$this->assertInstanceOf( 'WP_Comment_Type', $comment_type );
		$this->assertSame( 'comment', $comment_type->capability_type );
		$this->assertSame( 'edit_comment', $comment_type->cap->edit_comment );
	}

	/**
	 * A comment type registered after a post type cannot reuse the post type's meta capabilities.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 * @covers ::_is_reserved_comment_type_meta_cap
	 */
	public function test_get_comment_type_capabilities_falls_back_for_post_type_meta_caps(): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		register_post_type(
			'sec_widget',
			array(
				'capability_type' => 'sec_widget',
				'map_meta_cap'    => true,
			)
		);

		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'sec_widget',
				'capabilities'    => array(),
			)
		);

		unregister_post_type( 'sec_widget' );

		$this->assertSame( 'edit_comment', $caps->edit_comment );
		$this->assertSame( 'edit_comments', $caps->edit_comments );
	}

	/**
	 * A meta capability override that core or a post type already maps is ignored.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 * @covers ::_is_reserved_comment_type_meta_cap
	 *
	 * @dataProvider data_colliding_meta_capability_overrides
	 *
	 * @param string $key        Generic meta capability key.
	 * @param string $capability Colliding capability name.
	 */
	public function test_get_comment_type_capabilities_ignores_colliding_meta_capability_override( string $key, string $capability ): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => array( $key => $capability ),
			)
		);

		$this->assertSame( str_replace( 'comment', 'review', $key ), $caps->$key );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ string, string }>
	 */
	public function data_colliding_meta_capability_overrides(): array {
		return array(
			'edit_post'         => array( 'edit_comment', 'edit_post' ),
			'delete_user'       => array( 'delete_comment', 'delete_user' ),
			'edit_term'         => array( 'moderate_comment', 'edit_term' ),
			'read_post'         => array( 'edit_comment', 'read_post' ),
			'edit_comment_meta' => array( 'edit_comment', 'edit_comment_meta' ),
			'edit_page'         => array( 'edit_comment', 'edit_page' ),
			'edit_blocks'       => array( 'edit_comment', 'edit_blocks' ),
		);
	}

	/**
	 * The comment meta capabilities themselves stay available as overrides.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_allows_comment_meta_capability_overrides(): void {
		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => array(
					'edit_comment'     => 'edit_comment',
					'delete_comment'   => 'delete_comment',
					'moderate_comment' => 'moderate_comment',
				),
			)
		);

		$this->assertSame( 'edit_comment', $caps->edit_comment );
		$this->assertSame( 'delete_comment', $caps->delete_comment );
		$this->assertSame( 'moderate_comment', $caps->moderate_comment );
	}

	/**
	 * Primitive capabilities may be shared with a post type or with core, by design.
	 *
	 * A plural name shared with a post type grants both to the same roles. The singular
	 * names are reported, as a post type without `map_meta_cap` checks them as primitives.
	 *
	 * @ticket 35214
	 *
	 * @expectedIncorrectUsage register_comment_type
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_allows_shared_primitive_capabilities(): void {
		register_post_type(
			'sec_widget',
			array(
				'capability_type' => 'sec_widget',
				'map_meta_cap'    => false,
			)
		);

		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'sec_widget',
				'capabilities'    => array(
					'moderate_comments' => 'edit_others_posts',
				),
			)
		);

		unregister_post_type( 'sec_widget' );

		$this->assertSame( 'edit_comment', $caps->edit_comment, 'A name the post type checks as a primitive should not be advertised as a meta capability.' );
		$this->assertSame( 'edit_sec_widgets', $caps->edit_comments, 'A primitive shared with a post type should be kept.' );
		$this->assertSame( 'edit_others_posts', $caps->moderate_comments, 'A core primitive should be kept.' );
	}

	/**
	 * A registered comment type object can be passed back in without a TypeError.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_accepts_a_registered_comment_type_object(): void {
		$comment_type = $this->get_registered_comment_type( 'comment' );

		$caps = get_comment_type_capabilities( $comment_type );

		$this->assertEquals( $comment_type->cap, $caps );
		$this->assertSame( 'comment', $comment_type->capability_type, 'The passed object should not be modified.' );
	}

	/**
	 * A registered type's plural base and overrides survive passing the object back in.
	 *
	 * @ticket 66734
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_returns_the_stored_capabilities_of_a_registered_type(): void {
		register_comment_type(
			'story',
			array(
				'capability_type' => array( 'story', 'stories' ),
				'capabilities'    => array( 'moderate_comments' => 'manage_stories' ),
			)
		);

		$comment_type = $this->get_registered_comment_type( 'story' );
		$caps         = get_comment_type_capabilities( $comment_type );

		$this->assertSame( 'edit_stories', $caps->edit_comments );
		$this->assertSame( 'manage_stories', $caps->moderate_comments );
		$this->assertEquals( $comment_type->cap, $caps );
		$this->assertNotSame( $comment_type->cap, $caps, 'Changing the result should not change the registered type.' );
	}

	/**
	 * The arguments object is not modified.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 */
	public function test_get_comment_type_capabilities_does_not_modify_args(): void {
		$args = (object) array(
			'capability_type' => 'review',
			'capabilities'    => array(),
		);

		get_comment_type_capabilities( $args );

		$this->assertSame( 'review', $args->capability_type );
	}

	/**
	 * A primitive capability override that core or a post type maps as a meta capability is ignored.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 * @covers ::_is_reserved_comment_type_meta_cap
	 *
	 * @dataProvider data_colliding_primitive_capability_overrides
	 *
	 * @param string $key        Generic primitive capability key.
	 * @param string $capability Colliding capability name.
	 */
	public function test_get_comment_type_capabilities_ignores_colliding_primitive_capability_override( string $key, string $capability ): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'review',
				'capabilities'    => array( $key => $capability ),
			)
		);

		$this->assertSame( str_replace( 'comment', 'review', $key ), $caps->$key );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ string, string }>
	 */
	public function data_colliding_primitive_capability_overrides(): array {
		return array(
			'edit_post'    => array( 'edit_comments', 'edit_post' ),
			'edit_comment' => array( 'edit_comments', 'edit_comment' ),
			'delete_post'  => array( 'delete_others_comments', 'delete_post' ),
			'edit_user'    => array( 'moderate_comments', 'edit_user' ),
			'edit_term'    => array( 'edit_others_comments', 'edit_term' ),
			'read_page'    => array( 'delete_comments', 'read_page' ),
		);
	}

	/**
	 * A post type with the 'comment' base does not reserve the comment meta capabilities.
	 *
	 * Such a post type maps `edit_comment` and `delete_comment`; without the exemption
	 * every comment type with the default base would raise a notice, including the
	 * built-ins re-registered on a locale change.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_type_capabilities
	 * @covers ::_is_reserved_comment_type_meta_cap
	 * @covers ::create_initial_comment_types
	 */
	public function test_post_type_with_comment_base_does_not_reserve_comment_meta_caps(): void {
		global $post_type_meta_caps;

		$original_meta_caps = $post_type_meta_caps;

		register_post_type(
			'sec_comment_cpt',
			array(
				'capability_type' => 'comment',
				'map_meta_cap'    => true,
			)
		);

		$reserved = array(
			_is_reserved_comment_type_meta_cap( 'edit_comment' ),
			_is_reserved_comment_type_meta_cap( 'delete_comment' ),
			_is_reserved_comment_type_meta_cap( 'moderate_comment' ),
		);

		$caps = get_comment_type_capabilities(
			(object) array(
				'capability_type' => 'comment',
				'capabilities'    => array( 'delete_comment' => 'delete_comment' ),
			)
		);

		register_comment_type( 'sec_review', array( 'label' => 'Reviews' ) );

		/** This action is documented in wp-includes/class-wp-locale-switcher.php */
		do_action( 'change_locale', 'en_US' );

		unregister_comment_type( 'sec_review' );
		unregister_post_type( 'sec_comment_cpt' );
		$post_type_meta_caps = $original_meta_caps;

		$this->assertSame( array( false, false, false ), $reserved, 'The comment meta capabilities should not be reserved.' );
		$this->assertSame( 'edit_comment', $caps->edit_comment );
		$this->assertSame( 'delete_comment', $caps->delete_comment );
		$this->assertSame( 'edit_comment', $this->get_registered_comment_type( 'comment' )->cap->edit_comment );
	}

	/**
	 * Every meta capability map_meta_cap() handles, other than the comment ones, is reserved.
	 *
	 * @ticket 35214
	 *
	 * @covers ::_is_reserved_comment_type_meta_cap
	 */
	public function test_reserved_meta_caps_cover_map_meta_cap(): void {
		$function = new ReflectionFunction( 'map_meta_cap' );
		$file     = $function->getFileName();
		$this->assertIsString( $file, 'The file that declares map_meta_cap() should be known.' );

		$lines = file( $file );
		$this->assertIsArray( $lines, 'The file that declares map_meta_cap() should be readable.' );

		$source = implode(
			'',
			array_slice(
				$lines,
				$function->getStartLine() - 1,
				$function->getEndLine() - $function->getStartLine() + 1
			)
		);

		preg_match_all( "/^\s*case '([a-z_]+)':/m", $source, $matches );

		$cases = array_diff( $matches[1], array( 'edit_comment', 'delete_comment', 'moderate_comment' ) );
		$this->assertNotEmpty( $cases, 'The map_meta_cap() cases should be found.' );

		$missing = array_filter(
			$cases,
			static function ( string $capability ): bool {
				return ! _is_reserved_comment_type_meta_cap( $capability );
			}
		);

		$this->assertSame( array(), array_values( $missing ), 'Every map_meta_cap() case should be reserved.' );

		// Block capabilities are mapped from a list instead of a case.
		preg_match_all( "/^\s*'([a-z_]+_blocks)',$/m", $source, $matches );
		$this->assertNotEmpty( $matches[1], 'The block capabilities should be found.' );

		foreach ( $matches[1] as $capability ) {
			$this->assertTrue( _is_reserved_comment_type_meta_cap( $capability ), "The {$capability} capability should be reserved." );
		}

		$this->assertFalse( _is_reserved_comment_type_meta_cap( 'edit_comment' ), 'The comment meta capabilities should not be reserved.' );
	}

	/**
	 * A filter returning malformed capability arguments does not break registration.
	 *
	 * @ticket 35214
	 *
	 * @covers WP_Comment_Type::set_props
	 */
	public function test_register_comment_type_survives_malformed_capability_arguments_from_filter(): void {
		$this->setExpectedIncorrectUsage( 'register_comment_type' );

		add_filter(
			'register_foo_comment_type_args',
			static function ( array $args ): array {
				$args['capability_type'] = new stdClass();
				$args['capabilities']    = null;
				return $args;
			}
		);

		$comment_type = register_comment_type( 'foo', array( 'capability_type' => 'review' ) );

		$this->assertInstanceOf( 'WP_Comment_Type', $comment_type );
		$this->assertSame( 'comment', $comment_type->capability_type );
		$this->assertSame( 'edit_comment', $comment_type->cap->edit_comment );
	}

	/**
	 * Comment types are never hierarchical, so a 'hierarchical' argument has no effect
	 * on the labels.
	 *
	 * @ticket 35214
	 *
	 * @covers WP_Comment_Type::set_props
	 */
	public function test_register_comment_type_ignores_hierarchical_argument(): void {
		register_comment_type( 'foo', array( 'hierarchical' => true ) );

		$cobj = $this->get_registered_comment_type( 'foo' );

		$this->assertSame( 'Comments', $cobj->label, 'The default label should survive the argument.' );
		$this->assertSame( 'Comments', $cobj->labels->name );
		$this->assertSame( 'Comment', $cobj->labels->singular_name );
	}

	/**
	 * The names WP_Comment_Query reads as query tokens cannot be registered, since a type
	 * stored under one of them could never be queried for on its own.
	 *
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 *
	 * @dataProvider data_reserved_comment_type_names
	 *
	 * @expectedIncorrectUsage register_comment_type
	 *
	 * @param string $comment_type Reserved comment type name.
	 */
	public function test_register_reserved_comment_type_is_rejected( string $comment_type ): void {
		$result = register_comment_type( $comment_type );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'comment_type_reserved', $result->get_error_code() );
		$this->assertNull( get_comment_type_object( $comment_type ) );
	}

	/**
	 * Data provider for test_register_reserved_comment_type_is_rejected().
	 *
	 * @return array<string, string[]>
	 */
	public function data_reserved_comment_type_names(): array {
		return array(
			'all type token'   => array( 'all' ),
			'comments alias'   => array( 'comments' ),
			'pings bucket key' => array( 'pings' ),
		);
	}

	/**
	 * Passing '_builtin' does not get around the built-in guard.
	 *
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_register_comment_type_builtin_argument_does_not_bypass_the_built_in_guard(): void {
		$result = register_comment_type(
			'note',
			array(
				'_builtin'           => true,
				'label'              => 'Hijacked',
				'exclude_by_default' => false,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'comment_type_builtin', $result->get_error_code() );

		$note = $this->get_registered_comment_type( 'note' );

		$this->assertNotSame( 'Hijacked', $note->label );
		$this->assertTrue( $note->exclude_by_default );
	}

	/**
	 * The args filters cannot remove built-in status from a core type.
	 *
	 * @ticket 35214
	 *
	 * @covers WP_Comment_Type::set_props
	 */
	public function test_args_filter_cannot_remove_built_in_status(): void {
		add_filter(
			'register_comment_comment_type_args',
			static function ( array $args ): array {
				$args['_builtin'] = false;
				return $args;
			}
		);

		create_initial_comment_types();

		$this->assertTrue( $this->get_registered_comment_type( 'comment' )->_builtin );
		$this->assertWPError( unregister_comment_type( 'comment' ) );
	}

	/**
	 * The args filters cannot lock a custom type by marking it built-in.
	 *
	 * @ticket 35214
	 *
	 * @covers WP_Comment_Type::set_props
	 */
	public function test_args_filter_cannot_add_built_in_status(): void {
		add_filter(
			'register_comment_type_args',
			static function ( array $args ): array {
				$args['_builtin'] = true;
				return $args;
			}
		);

		register_comment_type( 'foo' );

		$this->assertFalse( $this->get_registered_comment_type( 'foo' )->_builtin );
		$this->assertTrue( unregister_comment_type( 'foo' ) );
	}

	/**
	 * Passing '_builtin' on a custom type makes it behave like a built-in for everyone
	 * else: it can no longer be re-registered or unregistered.
	 *
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 * @covers ::unregister_comment_type
	 *
	 * @expectedIncorrectUsage register_comment_type
	 */
	public function test_register_comment_type_builtin_argument_locks_a_custom_type(): void {
		register_comment_type( 'foo', array( '_builtin' => true ) );

		$this->assertInstanceOf( 'WP_Error', register_comment_type( 'foo' ) );
		$this->assertInstanceOf( 'WP_Error', unregister_comment_type( 'foo' ) );
	}

	/**
	 * Built-in labels are rebuilt on a locale change rather than served from the static
	 * default-labels cache.
	 *
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 */
	public function test_built_in_labels_are_rebuilt_on_locale_change(): void {
		$original = $this->get_registered_comment_type( 'comment' )->label;

		add_filter(
			'gettext',
			static function ( $translation, $text ) {
				return 'Comments' === $text ? 'Kommentare' : $translation;
			},
			10,
			2
		);

		/** This action is documented in wp-includes/class-wp-locale-switcher.php */
		do_action( 'change_locale', 'de_DE' );

		$this->assertSame(
			'Kommentare',
			$this->get_registered_comment_type( 'comment' )->label,
			'A locale change should rebuild the built-in labels.'
		);
		$this->assertNotSame( $original, $this->get_registered_comment_type( 'comment' )->label );
	}

	/**
	 * A generic args callback that forgets to return must not break the type-specific filter.
	 *
	 * @ticket 35214
	 *
	 * @covers WP_Comment_Type::set_props
	 */
	public function test_type_specific_args_filter_receives_valid_args_after_a_broken_callback(): void {
		add_filter( 'register_comment_type_args', '__return_null' );

		$received = null;
		add_filter(
			'register_foo_comment_type_args',
			static function ( $args ) use ( &$received ): array {
				$received = $args;
				return (array) $args;
			}
		);

		register_comment_type( 'foo', array( 'exclude_by_default' => true ) );

		$this->assertSame( array( 'exclude_by_default' => true ), $received );
		$this->assertTrue( $this->get_registered_comment_type( 'foo' )->exclude_by_default );
	}

	/**
	 * A type-specific args callback that forgets to return must not undo the generic filter.
	 *
	 * @ticket 35214
	 *
	 * @covers WP_Comment_Type::set_props
	 */
	public function test_broken_type_specific_args_callback_keeps_changes_from_the_generic_filter(): void {
		add_filter(
			'register_comment_type_args',
			static function ( array $args ): array {
				$args['exclude_by_default'] = true;
				return $args;
			}
		);
		add_filter( 'register_foo_comment_type_args', '__return_null' );

		register_comment_type( 'foo' );

		$this->assertTrue( $this->get_registered_comment_type( 'foo' )->exclude_by_default );
	}

	/**
	 * Before wp-settings.php registers the built-ins, the registry global does not exist.
	 * Both accessors have to cope with that rather than warn.
	 *
	 * @ticket 35214
	 *
	 * @covers ::get_comment_types
	 * @covers ::get_comment_type_object
	 */
	public function test_accessors_handle_an_unset_registry(): void {
		$registry = $GLOBALS['wp_comment_types'];
		unset( $GLOBALS['wp_comment_types'] );

		try {
			$this->assertSame( array(), get_comment_types() );
			$this->assertNull( get_comment_type_object( 'comment' ) );
		} finally {
			$GLOBALS['wp_comment_types'] = $registry;
		}
	}

	/**
	 * The registry is a per-process global, so it is not scoped to a site. This matches
	 * post types, and is worth pinning because comment counts and query exclusions are
	 * per-site data.
	 *
	 * @ticket 35214
	 *
	 * @group ms-required
	 *
	 * @covers ::register_comment_type
	 */
	public function test_registry_is_not_scoped_to_a_site(): void {
		register_comment_type( 'foo' );

		$blog_id = self::factory()->blog->create();

		switch_to_blog( $blog_id );

		$registered_after_switch = comment_type_exists( 'foo' );

		restore_current_blog();

		$this->assertTrue(
			$registered_after_switch,
			'A registered comment type should still be registered after switch_to_blog().'
		);
	}
}
