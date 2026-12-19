<?php
/**
 * Block Renderer REST API: WP_REST_Block_Renderer_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 5.0.0
 */

/**
 * Controller which provides REST endpoint for rendering a block.
 *
 * @since 5.0.0
 *
 * @see WP_REST_Controller
 */
class WP_REST_Block_Renderer_Controller extends WP_REST_Controller {

	/**
	 * Constructs the controller.
	 *
	 * @since 5.0.0
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'block-renderer';
	}

	/**
	 * Registers the necessary REST API routes, one for each dynamic block.
	 *
	 * @since 5.0.0
	 * @since 7.3.0 Added the `block_context` parameter.
	 *
	 * @see register_rest_route()
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<name>[a-z0-9-]+/[a-z0-9-]+)',
			array(
				'args'   => array(
					'name' => array(
						'description' => __( 'Unique registered name for the block.' ),
						'type'        => 'string',
					),
				),
				array(
					'methods'             => array( WP_REST_Server::READABLE, WP_REST_Server::CREATABLE ),
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'context'       => $this->get_context_param( array( 'default' => 'view' ) ),
						'attributes'    => array(
							'description'       => __( 'Attributes for the block.' ),
							'type'              => 'object',
							'default'           => array(),
							'validate_callback' => static function ( $value, $request ) {
								$block = WP_Block_Type_Registry::get_instance()->get_registered( $request['name'] );

								if ( ! $block ) {
									// This will get rejected in ::get_item().
									return true;
								}

								$schema = array(
									'type'                 => 'object',
									'properties'           => $block->get_attributes(),
									'additionalProperties' => false,
								);

								return rest_validate_value_from_schema( $value, $schema );
							},
							'sanitize_callback' => static function ( $value, $request ) {
								$block = WP_Block_Type_Registry::get_instance()->get_registered( $request['name'] );

								if ( ! $block ) {
									// This will get rejected in ::get_item().
									return true;
								}

								$schema = array(
									'type'                 => 'object',
									'properties'           => $block->get_attributes(),
									'additionalProperties' => false,
								);

								return rest_sanitize_value_from_schema( $value, $schema );
							},
						),
						'block_context' => array(
							'description'       => __( 'Block context values for the block, keyed by context name, as an object or a JSON-encoded object. Only the context the block uses is kept.' ),
							'type'              => array( 'object', 'string' ),
							'default'           => array(),
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => array( $this, 'sanitize_block_context' ),
						),
						'post_id'       => array(
							'description' => __( 'ID of the post context.' ),
							'type'        => 'integer',
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Sanitizes the block context, keeping only the context the block uses.
	 *
	 * Accepts a JSON-encoded object, which keeps the types of the values. The
	 * query string of a GET request would turn them into strings.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed>|string $value   The block context values, or a JSON-encoded object of them.
	 * @param WP_REST_Request             $request Request.
	 * @return array<string, mixed> The block context the block uses.
	 */
	public function sanitize_block_context( $value, $request ) {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $request['name'] );

		if ( ! $block_type || ! is_array( $value ) ) {
			return array();
		}

		$context = array_intersect_key( $value, array_flip( $block_type->get_uses_context() ) );

		foreach ( array( 'postId', 'commentId' ) as $id_name ) {
			if ( ! isset( $context[ $id_name ] ) ) {
				continue;
			}

			$id = is_numeric( $context[ $id_name ] ) ? (int) $context[ $id_name ] : 0;

			// The editor uses negative IDs for placeholders, which have no content to render.
			if ( $id > 0 ) {
				$context[ $id_name ] = $id;
			} else {
				unset( $context[ $id_name ] );
			}
		}

		return $context;
	}

	/**
	 * Checks if a given request has access to read blocks.
	 *
	 * @since 5.0.0
	 * @since 7.3.0 Checks that the user can read the post and the comment of the block context.
	 *
	 * @global WP_Post $post Global post object.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error True if the request has read access, WP_Error object otherwise.
	 */
	public function get_item_permissions_check( $request ) {
		global $post;

		$post_id = isset( $request['post_id'] ) ? (int) $request['post_id'] : 0;

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );

			if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
				return new WP_Error(
					'block_cannot_read',
					__( 'Sorry, you are not allowed to read blocks of this post.' ),
					array(
						'status' => rest_authorization_required_code(),
					)
				);
			}
		} else {
			if ( ! current_user_can( 'edit_posts' ) ) {
				return new WP_Error(
					'block_cannot_read',
					__( 'Sorry, you are not allowed to read blocks as this user.' ),
					array(
						'status' => rest_authorization_required_code(),
					)
				);
			}
		}

		// Render callbacks trust their block context, so check the content it refers to.
		$block_context = $request['block_context'];

		if ( isset( $block_context['postId'] ) && ! current_user_can( 'read_post', $block_context['postId'] ) ) {
			return new WP_Error(
				'block_cannot_read',
				__( 'Sorry, you are not allowed to read the post of this block context.' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( isset( $block_context['commentId'] ) && ! $this->can_read_comment( $block_context['commentId'] ) ) {
			return new WP_Error(
				'block_cannot_read',
				__( 'Sorry, you are not allowed to read the comment of this block context.' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		return true;
	}

	/**
	 * Checks if the current user can read a comment.
	 *
	 * @since 7.3.0
	 *
	 * @param int $comment_id Comment ID.
	 * @return bool Whether the current user can read the comment.
	 */
	protected function can_read_comment( $comment_id ) {
		$comment = get_comment( $comment_id );

		if ( ! $comment ) {
			return false;
		}

		if ( current_user_can( 'edit_comment', $comment->comment_ID ) ) {
			return true;
		}

		return '1' === $comment->comment_approved && current_user_can( 'read_post', $comment->comment_post_ID );
	}

	/**
	 * Returns block output from block's registered render_callback.
	 *
	 * @since 5.0.0
	 * @since 7.3.0 Renders the block with the `block_context` of the request.
	 *
	 * @global WP_Post $post Global post object.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function get_item( $request ) {
		global $post;

		$post_id = isset( $request['post_id'] ) ? (int) $request['post_id'] : 0;

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );

			// Set up postdata since this will be needed if post_id was set.
			setup_postdata( $post );
		}

		$registry   = WP_Block_Type_Registry::get_instance();
		$registered = $registry->get_registered( $request['name'] );

		if ( null === $registered || ! $registered->is_dynamic() ) {
			return new WP_Error(
				'block_invalid',
				__( 'Invalid block.' ),
				array(
					'status' => 404,
				)
			);
		}

		$attributes = $request->get_param( 'attributes' );

		// Create an array representation simulating the output of parse_blocks.
		$block = array(
			'blockName'    => $request['name'],
			'attrs'        => $attributes,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);

		$block_context = $request['block_context'];

		/*
		 * Only the requested block gets the context, not its inner blocks, which
		 * inherit the context it provides.
		 */
		$add_block_context = static function ( $context, $parsed_block, $parent_block ) use ( $block_context, $block ) {
			if ( null !== $parent_block || $block['blockName'] !== $parsed_block['blockName'] ) {
				return $context;
			}

			return array_merge( $context, $block_context );
		};

		if ( ! empty( $block_context ) ) {
			add_filter( 'render_block_context', $add_block_context, 10, 3 );
		}

		// Render using render_block to ensure all relevant filters are used.
		$data = array(
			'rendered' => render_block( $block ),
		);

		remove_filter( 'render_block_context', $add_block_context );

		return rest_ensure_response( $data );
	}

	/**
	 * Retrieves block's output schema, conforming to JSON Schema.
	 *
	 * @since 5.0.0
	 *
	 * @return array Item schema data.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->schema;
		}

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/schema#',
			'title'      => 'rendered-block',
			'type'       => 'object',
			'properties' => array(
				'rendered' => array(
					'description' => __( 'The rendered block.' ),
					'type'        => 'string',
					'required'    => true,
					'context'     => array( 'edit' ),
				),
			),
		);

		return $this->schema;
	}
}
