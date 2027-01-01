<?php

/**
 * Tests for the WP_Comment_Type class.
 *
 * @group comment
 *
 * @coversDefaultClass WP_Comment_Type
 */
class Comment_WpCommentType_Test extends WP_UnitTestCase {

	/**
	 * @ticket 35214
	 *
	 * @covers ::__construct
	 * @covers ::set_props
	 */
	public function test_instance_defaults(): void {
		$comment_type = new WP_Comment_Type( 'foo' );

		$this->assertSame( 'foo', $comment_type->name );
		$this->assertFalse( $comment_type->exclude_by_default );
		$this->assertFalse( $comment_type->_builtin );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_set_props_overrides_defaults(): void {
		$comment_type = new WP_Comment_Type(
			'foo',
			array(
				'exclude_by_default' => true,
				'description'        => 'A test comment type.',
			)
		);

		$this->assertTrue( $comment_type->exclude_by_default );
		$this->assertSame( 'A test comment type.', $comment_type->description );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_register_comment_type_args_filter(): void {
		$filter = static function ( array $args ): array {
			$args['exclude_by_default'] = true;
			return $args;
		};

		add_filter( 'register_comment_type_args', $filter );
		$comment_type = new WP_Comment_Type( 'foo' );
		remove_filter( 'register_comment_type_args', $filter );

		$this->assertTrue( $comment_type->exclude_by_default );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_register_specific_comment_type_args_filter(): void {
		$filter = static function ( array $args ): array {
			$args['description'] = 'Filtered description.';
			return $args;
		};

		add_filter( 'register_foo_comment_type_args', $filter );
		$comment_type = new WP_Comment_Type( 'foo' );
		$other_type   = new WP_Comment_Type( 'bar' );
		remove_filter( 'register_foo_comment_type_args', $filter );

		$this->assertSame( 'Filtered description.', $comment_type->description );
		$this->assertSame( '', $other_type->description );
	}

	/**
	 * The properties are typed, so filtered arguments of the wrong type must not cause a TypeError.
	 *
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_set_props_normalizes_filtered_arguments_of_the_wrong_type(): void {
		$filter = static function ( array $args ): array {
			$args['label']              = array( 'Not a string' );
			$args['labels']             = 'Not an array';
			$args['description']        = null;
			$args['exclude_by_default'] = '1';
			return $args;
		};

		add_filter( 'register_comment_type_args', $filter );
		$comment_type = new WP_Comment_Type( 'foo' );
		remove_filter( 'register_comment_type_args', $filter );

		$this->assertSame( 'Comments', $comment_type->label );
		$this->assertSame( 'Comment', $comment_type->labels->singular_name );
		$this->assertSame( '', $comment_type->description );
		$this->assertTrue( $comment_type->exclude_by_default );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 *
	 * @dataProvider data_invalid_labels
	 *
	 * @param mixed $label Filtered label value.
	 */
	public function test_set_props_falls_back_to_default_label_for_invalid_filtered_label( $label ): void {
		$filter = static function ( array $args ) use ( $label ): array {
			$args['label'] = $label;
			return $args;
		};

		add_filter( 'register_comment_type_args', $filter );
		$comment_type = new WP_Comment_Type( 'foo' );
		remove_filter( 'register_comment_type_args', $filter );

		$this->assertSame( 'Comments', $comment_type->label );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ mixed }>
	 */
	public function data_invalid_labels(): array {
		return array(
			'null'    => array( null ),
			'integer' => array( 123 ),
			'array'   => array( array( 'Not a string' ) ),
			'false'   => array( false ),
		);
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_default_labels
	 * @covers ::reset_default_labels
	 */
	public function test_get_default_labels_returns_expected_defaults(): void {
		WP_Comment_Type::reset_default_labels();

		$labels = WP_Comment_Type::get_default_labels();

		$this->assertSame( 'Comments', $labels['name'] );
		$this->assertSame( 'Comment', $labels['singular_name'] );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::get_default_labels
	 * @covers ::reset_default_labels
	 */
	public function test_reset_default_labels_clears_cache(): void {
		// Poison the static cache so a stale value is observable.
		$property = new ReflectionProperty( WP_Comment_Type::class, 'default_labels' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, array( 'name' => 'Poisoned' ) );

		$labels = WP_Comment_Type::get_default_labels();
		$this->assertSame( 'Poisoned', $labels['name'], 'The poisoned cache should be served as-is.' );

		WP_Comment_Type::reset_default_labels();

		// A fresh call rebuilds the defaults from translation functions.
		$labels = WP_Comment_Type::get_default_labels();
		$this->assertSame( 'Comments', $labels['name'], 'Resetting should rebuild the default labels.' );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_default_capability_type_and_cap_object(): void {
		$comment_type = new WP_Comment_Type( 'foo' );

		$this->assertSame( 'comment', $comment_type->capability_type );
		$this->assertIsObject( $comment_type->cap );
		$this->assertSame( 'edit_comment', $comment_type->cap->edit_comment );
		$this->assertSame( 'moderate_comments', $comment_type->cap->moderate_comments );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_custom_capability_type_builds_cap_object(): void {
		$comment_type = new WP_Comment_Type( 'foo', array( 'capability_type' => 'review' ) );

		$this->assertSame( 'review', $comment_type->capability_type );
		$this->assertSame( 'edit_review', $comment_type->cap->edit_comment );
		$this->assertSame( 'edit_reviews', $comment_type->cap->edit_comments );
		$this->assertSame( 'moderate_reviews', $comment_type->cap->moderate_comments );
	}

	/**
	 * An array capability type allows an explicit plural and is collapsed to its singular base.
	 *
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_array_capability_type_uses_explicit_plural(): void {
		$comment_type = new WP_Comment_Type( 'foo', array( 'capability_type' => array( 'story', 'stories' ) ) );

		$this->assertSame( 'story', $comment_type->capability_type );
		$this->assertSame( 'edit_story', $comment_type->cap->edit_comment );
		$this->assertSame( 'edit_stories', $comment_type->cap->edit_comments );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_capabilities_argument_overrides_generated_caps(): void {
		$comment_type = new WP_Comment_Type(
			'foo',
			array(
				'capability_type' => 'review',
				'capabilities'    => array(
					'moderate_comments' => 'manage_reviews',
				),
			)
		);

		$this->assertSame( 'manage_reviews', $comment_type->cap->moderate_comments );
		// Non-overridden caps are still generated from the capability type.
		$this->assertSame( 'edit_reviews', $comment_type->cap->edit_comments );
	}

	/**
	 * The input `capabilities` array is consumed and not kept as a public property.
	 *
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_capabilities_input_is_not_retained_as_property(): void {
		$comment_type = new WP_Comment_Type( 'foo', array( 'capabilities' => array( 'edit_comments' => 'x' ) ) );

		$this->assertObjectNotHasProperty( 'capabilities', $comment_type );
	}

	/**
	 * The capability properties are typed like the rest of the class.
	 *
	 * @ticket 35214
	 *
	 * @coversNothing
	 */
	public function test_capability_properties_are_typed(): void {
		$capability_type = ( new ReflectionProperty( WP_Comment_Type::class, 'capability_type' ) )->getType();
		$cap             = ( new ReflectionProperty( WP_Comment_Type::class, 'cap' ) )->getType();

		$this->assertInstanceOf( ReflectionNamedType::class, $capability_type );
		$this->assertInstanceOf( ReflectionNamedType::class, $cap );
		$this->assertSame( 'string', $capability_type->getName() );
		$this->assertSame( 'stdClass', $cap->getName() );
	}

	/**
	 * A `cap` argument cannot replace the capabilities object built from the other arguments.
	 *
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_cap_argument_does_not_overwrite_built_cap_object(): void {
		$comment_type = new WP_Comment_Type(
			'foo',
			array(
				'capability_type' => 'review',
				'cap'             => (object) array( 'edit_comment' => 'read' ),
			)
		);

		$this->assertSame( 'edit_review', $comment_type->cap->edit_comment );
	}

	/**
	 * A filter cannot replace the capabilities object with a `cap` argument either.
	 *
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_cap_argument_from_filter_does_not_overwrite_built_cap_object(): void {
		$filter = static function ( array $args ): array {
			$args['cap'] = 'not an object';
			return $args;
		};
		add_filter( 'register_comment_type_args', $filter );

		$comment_type = new WP_Comment_Type( 'foo' );

		remove_filter( 'register_comment_type_args', $filter );

		$this->assertInstanceOf( stdClass::class, $comment_type->cap );
		$this->assertSame( 'edit_comment', $comment_type->cap->edit_comment );
	}

	/**
	 * @ticket 66734
	 */
	public function test_requires_edit_post_defaults_to_false_and_is_cast_to_bool(): void {
		$default = new WP_Comment_Type( 'foo' );
		$this->assertFalse( $default->requires_edit_post );

		add_filter(
			'register_comment_type_args',
			static function ( array $args ): array {
				$args['requires_edit_post'] = '1';
				return $args;
			}
		);

		$filtered = new WP_Comment_Type( 'foo' );
		$this->assertTrue( $filtered->requires_edit_post );
	}
}
