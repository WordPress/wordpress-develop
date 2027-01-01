<?php

/**
 * @group comment
 *
 * @covers ::wp_list_comments
 */
class Tests_Comment_Walker extends WP_UnitTestCase {

	/**
	 * Comment post ID.
	 *
	 * @var int
	 */
	private $post_id;

	public function set_up() {
		parent::set_up();

		$this->post_id = self::factory()->post->create();
	}

	/**
	 * @ticket 14041
	 */
	public function test_has_children() {
		$comment_parent = self::factory()->comment->create( array( 'comment_post_ID' => $this->post_id ) );
		$comment_child  = self::factory()->comment->create(
			array(
				'comment_post_ID' => $this->post_id,
				'comment_parent'  => $comment_parent,
			)
		);
		$comment_parent = get_comment( $comment_parent );
		$comment_child  = get_comment( $comment_child );

		$comment_walker   = new Walker_Comment();
		$comment_callback = new Comment_Callback_Test_Helper( $this, $comment_walker );

		wp_list_comments(
			array(
				'callback' => array( $comment_callback, 'comment' ),
				'walker'   => $comment_walker,
				'echo'     => false,
			),
			array( $comment_parent, $comment_child )
		);
		wp_list_comments(
			array(
				'callback' => array( $comment_callback, 'comment' ),
				'walker'   => $comment_walker,
				'echo'     => false,
			),
			array( $comment_child, $comment_parent )
		);
	}

	/**
	 * Renders the comments on the test post and returns the markup.
	 *
	 * @param array<WP_Comment|null> $comments Comments to render, as returned by get_comment().
	 * @param array                  $args     Optional. Arguments merged into the wp_list_comments() defaults.
	 *                                         Default empty array.
	 * @return string Rendered markup.
	 *
	 * @phpstan-param array{ style?: string, callback?: callable } $args
	 */
	private function render_comments( array $comments, array $args = array() ): string {
		$this->assertContainsOnlyInstancesOf( WP_Comment::class, $comments );

		return (string) wp_list_comments(
			array_merge(
				array(
					'echo'   => false,
					'walker' => new Walker_Comment(),
				),
				$args
			),
			$comments
		);
	}

	/**
	 * A registered comment type's render_callback is used to render its comments.
	 *
	 * @ticket 35214
	 */
	public function test_render_callback_renders_registered_comment_type(): void {
		register_comment_type(
			'review',
			array(
				// Like a wp_list_comments() callback, only the element opening is output.
				'render_callback' => static function ( WP_Comment $comment ): void {
					echo '<li class="review">' . esc_html( $comment->comment_content );
				},
			)
		);

		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'review',
				'comment_content'  => 'Rendered by callback',
				'comment_approved' => '1',
			)
		);

		$output = $this->render_comments( array( get_comment( $comment_id ) ) );

		// Walker_Comment::end_el() closes the element the callback opened.
		$this->assertStringContainsString( '<li class="review">Rendered by callback</li><!-- #comment-## -->', $output );
	}

	/**
	 * A render_callback can open a `<div>` that end_el() closes under the 'div' style.
	 *
	 * @ticket 35214
	 */
	public function test_render_callback_pairs_with_the_div_style(): void {
		register_comment_type(
			'review',
			array(
				'render_callback' => static function ( WP_Comment $comment, array $args ): void {
					$tag = ( 'div' === $args['style'] ) ? 'div' : 'li';

					echo '<' . $tag . ' class="review">' . esc_html( $comment->comment_content );
				},
			)
		);

		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'review',
				'comment_content'  => 'Rendered by callback',
				'comment_approved' => '1',
			)
		);

		$output = $this->render_comments( array( get_comment( $comment_id ) ), array( 'style' => 'div' ) );

		$this->assertStringContainsString(
			'<div class="review">Rendered by callback</div><!-- #comment-## -->',
			$output
		);
	}

	/**
	 * The register_comment_type_args filter can add a render_callback to a built-in type.
	 *
	 * @ticket 35214
	 */
	public function test_render_callback_can_be_added_to_a_built_in_type_by_filter(): void {
		add_filter(
			'register_comment_type_args',
			static function ( array $args, string $comment_type ): array {
				if ( 'comment' === $comment_type ) {
					$args['render_callback'] = static function () {
						echo '<li class="from-filter">';
					};
				}

				return $args;
			},
			10,
			2
		);

		// Rebuild the built-ins so the filter applies to them.
		create_initial_comment_types();

		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'comment',
				'comment_approved' => '1',
			)
		);

		$output = $this->render_comments( array( get_comment( $comment_id ) ) );

		$this->assertStringContainsString( '<li class="from-filter">', $output );
	}

	/**
	 * A render_callback on the 'comment' type also renders comments with an empty or missing type.
	 *
	 * @ticket 35214
	 *
	 * @dataProvider data_empty_comment_types
	 *
	 * @param string|null $comment_type Empty comment type.
	 */
	public function test_comment_render_callback_renders_empty_type( ?string $comment_type ): void {
		add_filter(
			'register_comment_comment_type_args',
			static function ( array $args ): array {
				$args['render_callback'] = static function (): void {
					echo '<li class="from-filter">';
				};

				return $args;
			}
		);

		// Rebuild the built-ins so the filter applies to them.
		create_initial_comment_types();

		$comment = self::factory()->comment->create_and_get( array( 'comment_post_ID' => $this->post_id ) );
		$this->assertInstanceOf( WP_Comment::class, $comment );

		// wp_insert_comment() would store an empty type as 'comment'.
		$fields                 = $comment->to_array();
		$fields['comment_type'] = $comment_type;

		$output = $this->render_comments( array( new WP_Comment( (object) $fields ) ) );

		$this->assertStringContainsString( '<li class="from-filter">', $output );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{ 0: string|null }>
	 */
	public static function data_empty_comment_types(): array {
		return array(
			'empty string' => array( '' ),
			'null'         => array( null ),
		);
	}

	/**
	 * An explicit wp_list_comments() callback takes precedence over a type's render_callback.
	 *
	 * @ticket 35214
	 */
	public function test_explicit_callback_takes_precedence_over_render_callback(): void {
		register_comment_type(
			'review',
			array(
				'render_callback' => static function () {
					echo 'FROM_TYPE_CALLBACK';
				},
			)
		);

		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'review',
				'comment_approved' => '1',
			)
		);

		$output = $this->render_comments(
			array( get_comment( $comment_id ) ),
			array(
				'callback' => static function () {
					echo 'FROM_LIST_CALLBACK';
				},
			)
		);

		$this->assertStringContainsString( 'FROM_LIST_CALLBACK', $output );
		$this->assertStringNotContainsString( 'FROM_TYPE_CALLBACK', $output );
	}

	/**
	 * Built-in comment types without a render_callback render normally.
	 *
	 * @ticket 35214
	 */
	public function test_comment_type_without_render_callback_renders_normally(): void {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'comment',
				'comment_content'  => 'A normal comment',
				'comment_approved' => '1',
			)
		);

		$output = $this->render_comments( array( get_comment( $comment_id ) ) );

		$this->assertStringContainsString( 'A normal comment', $output );
	}

	/**
	 * The render_callback receives the comment, the arguments array, and the depth,
	 * matching the wp_list_comments() `callback` contract.
	 *
	 * @ticket 35214
	 */
	public function test_render_callback_receives_comment_args_and_depth(): void {
		$received = array();

		register_comment_type(
			'review',
			array(
				'render_callback' => static function ( $comment, $args, $depth ) use ( &$received ) {
					$received = array(
						'comment' => $comment,
						'args'    => $args,
						'depth'   => $depth,
					);
					echo '<li>';
				},
			)
		);

		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'review',
				'comment_approved' => '1',
			)
		);

		$this->render_comments( array( get_comment( $comment_id ) ) );

		$this->assertInstanceOf( 'WP_Comment', $received['comment'], 'The callback should receive the comment object.' );
		$this->assertSame( (string) $comment_id, (string) $received['comment']->comment_ID, 'The callback should receive the rendered comment.' );
		$this->assertIsArray( $received['args'], 'The callback should receive the arguments array.' );
		$this->assertSame( 1, $received['depth'], 'A top-level comment should be rendered at depth 1.' );
	}

	/**
	 * A child comment renders inside the element opened by its parent's render_callback.
	 *
	 * @ticket 35214
	 */
	public function test_child_comment_renders_within_render_callback_parent_element(): void {
		register_comment_type(
			'review',
			array(
				'render_callback' => static function ( WP_Comment $comment ): void {
					echo '<li class="review">' . esc_html( $comment->comment_content );
				},
			)
		);

		$parent_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'review',
				'comment_content'  => 'Parent review',
				'comment_approved' => '1',
			)
		);
		$child_id  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'review',
				'comment_content'  => 'Child review',
				'comment_approved' => '1',
				'comment_parent'   => $parent_id,
			)
		);

		$output = $this->render_comments( array( get_comment( $parent_id ), get_comment( $child_id ) ) );

		$parent_pos   = strpos( $output, 'Parent review' );
		$children_pos = strpos( $output, '<ul class="children">' );
		$child_pos    = strpos( $output, 'Child review' );

		$this->assertNotFalse( $children_pos, 'A children list should be rendered.' );
		$this->assertGreaterThan( $parent_pos, $children_pos, 'The children list should open after the parent content.' );
		$this->assertGreaterThan( $children_pos, $child_pos, 'The child should render inside the children list.' );
		$this->assertSame( 2, substr_count( $output, '</li><!-- #comment-## -->' ), 'Each element should be closed exactly once by end_el().' );
	}

	/**
	 * A comment stored with the legacy empty string type renders the default markup.
	 *
	 * @ticket 35214
	 */
	public function test_legacy_empty_type_renders_default_markup(): void {
		$comment = self::factory()->comment->create_and_get(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_content'  => 'Legacy comment',
				'comment_approved' => '1',
			)
		);
		$this->assertInstanceOf( WP_Comment::class, $comment );

		// wp_insert_comment() would store an empty type as 'comment'.
		$comment->comment_type = '';

		$output = $this->render_comments( array( $comment ) );

		$this->assertStringContainsString( 'Legacy comment', $output );
		$this->assertStringContainsString( '</li><!-- #comment-## -->', $output );
	}

	/**
	 * A render_callback that is not callable is ignored and the comment renders normally.
	 *
	 * @ticket 35214
	 */
	public function test_non_callable_render_callback_is_ignored(): void {
		register_comment_type(
			'review',
			array( // @phpstan-ignore argument.type (Intentionally passing a callback that is not callable.)
				'render_callback' => 'this_is_not_a_callable_function',
			)
		);

		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'review',
				'comment_content'  => 'Falls back to normal rendering',
				'comment_approved' => '1',
			)
		);

		$output = $this->render_comments( array( get_comment( $comment_id ) ) );

		$this->assertStringContainsString( 'Falls back to normal rendering', $output );
	}

	/**
	 * A string returned by a render_callback is discarded.
	 *
	 * @ticket 35214
	 */
	public function test_render_callback_return_value_is_discarded(): void {
		register_comment_type(
			'review',
			array(
				'render_callback' => static function () {
					return '<li>RETURNED_MARKER';
				},
			)
		);

		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_type'     => 'review',
				'comment_content'  => 'Return value test',
				'comment_approved' => '1',
			)
		);

		$output = $this->render_comments( array( get_comment( $comment_id ) ) );

		$this->assertStringNotContainsString( 'RETURNED_MARKER', $output );
	}
}

class Comment_Callback_Test_Helper {
	private $test_walker;
	private $walker;

	public function __construct( Tests_Comment_Walker $test_walker, Walker_Comment $walker ) {
		$this->test_walker = $test_walker;
		$this->walker      = $walker;
	}

	public function comment( $comment, $args, $depth ) {
		if ( 1 === $depth ) {
			$this->test_walker->assertTrue( $this->walker->has_children );
			$this->test_walker->assertTrue( $args['has_children'] );  // Back compat.
		} elseif ( 2 === $depth ) {
			$this->test_walker->assertFalse( $this->walker->has_children );
			$this->test_walker->assertFalse( $args['has_children'] ); // Back compat.
		}
	}
}
