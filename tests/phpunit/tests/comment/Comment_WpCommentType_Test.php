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
		$this->assertNull( $comment_type->render_callback );
	}

	/**
	 * @ticket 35214
	 *
	 * @covers ::set_props
	 */
	public function test_render_callback_is_stored(): void {
		$callback     = static function () {};
		$comment_type = new WP_Comment_Type( 'foo', array( 'render_callback' => $callback ) );

		$this->assertSame( $callback, $comment_type->render_callback );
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

		$this->assertSame( 'Comments', $labels['name'][0] );
		$this->assertSame( 'Comment', $labels['singular_name'][0] );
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
		$property->setValue( null, array( 'name' => array( 'Poisoned', null ) ) );

		$labels = WP_Comment_Type::get_default_labels();
		$this->assertSame( 'Poisoned', $labels['name'][0], 'The poisoned cache should be served as-is.' );

		WP_Comment_Type::reset_default_labels();

		// A fresh call rebuilds the defaults from translation functions.
		$labels = WP_Comment_Type::get_default_labels();
		$this->assertSame( 'Comments', $labels['name'][0], 'Resetting should rebuild the default labels.' );
	}
}
