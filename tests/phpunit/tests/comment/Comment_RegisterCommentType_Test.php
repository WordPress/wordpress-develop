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
		$this->assertTrue( $cobj->public );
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
	 * @covers ::register_comment_type
	 */
	public function test_register_comment_type_show_in_rest_should_default_to_value_of_public(): void {
		register_comment_type( 'public_type', array( 'public' => true ) );
		$this->assertTrue( $this->get_registered_comment_type( 'public_type' )->show_in_rest );

		register_comment_type( 'private_type', array( 'public' => false ) );
		$this->assertFalse( $this->get_registered_comment_type( 'private_type' )->show_in_rest );
	}

	/**
	 * @ticket 66731
	 *
	 * @covers ::register_comment_type
	 */
	public function test_register_comment_type_show_in_rest_should_default_to_false_for_types_excluded_by_default(): void {
		register_comment_type( 'excluded_type', array( 'exclude_by_default' => true ) );
		$this->assertFalse( $this->get_registered_comment_type( 'excluded_type' )->show_in_rest );

		register_comment_type(
			'excluded_in_rest',
			array(
				'exclude_by_default' => true,
				'show_in_rest'       => true,
			)
		);
		$this->assertTrue( $this->get_registered_comment_type( 'excluded_in_rest' )->show_in_rest );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::register_comment_type
	 */
	public function test_register_comment_type_show_in_rest_can_be_overridden(): void {
		register_comment_type(
			'private_but_in_rest',
			array(
				'public'       => false,
				'show_in_rest' => true,
			)
		);

		$this->assertTrue( $this->get_registered_comment_type( 'private_but_in_rest' )->show_in_rest );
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
	public function test_built_in_note_type_is_excluded_by_default_and_non_public(): void {
		$note = $this->get_registered_comment_type( 'note' );

		$this->assertTrue( $note->exclude_by_default );
		$this->assertFalse( $note->public );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::create_initial_comment_types
	 */
	public function test_built_in_reaction_type_is_excluded_by_default_and_non_public(): void {
		$reaction = $this->get_registered_comment_type( 'reaction' );

		$this->assertTrue( $reaction->exclude_by_default );
		$this->assertFalse( $reaction->public );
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
	 * @ticket 66731
	 *
	 * @covers ::get_comment_types
	 */
	public function test_get_comment_types_filtered_by_public(): void {
		register_comment_type( 'foo', array( 'public' => false ) );

		$public = get_comment_types( array( 'public' => true ) );

		$this->assertContains( 'comment', $public );
		$this->assertNotContains( 'foo', $public );
		$this->assertNotContains( 'note', $public );
		$this->assertNotContains( 'reaction', $public );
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
