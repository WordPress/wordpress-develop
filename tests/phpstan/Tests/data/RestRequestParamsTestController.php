<?php
/**
 * Fixture for RestRequestParamExpressionTypeResolverExtension: a REST controller
 * whose handlers read the parameters of their requests.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan\Tests\data;

use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Server;
use function PHPStan\Testing\assertType;

/**
 * Registers routes from its item schema and collection params.
 */
class RestRequestParamsTestController extends WP_REST_Controller {

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		register_rest_route(
			'test/v1',
			'/items',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => $this->get_collection_params(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			'test/v1',
			'/items/(?P<id>[\d]+)',
			array(
				'args'   => array(
					'id' => array(
						'type' => 'integer',
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'context' => $this->get_context_param( array( 'default' => 'view' ) ),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			'test/v1',
			sprintf( '/%s/(?P<id>%s)/revisions(?:/(?P<revision>[\d]+))?', $this->rest_base, '[\d]+' ),
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_revision' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'       => array( 'type' => 'integer' ),
					'revision' => array( 'type' => 'integer' ),
					'note'     => array( 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			'test/v1',
			'/items/me',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_current_item' ),
				'permission_callback' => '__return_true',
				'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
			)
		);
	}

	/**
	 * Retrieves the item schema.
	 *
	 * @return array
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'item',
			'type'       => 'object',
			'properties' => array(
				'id'       => array(
					'description' => __( 'Unique identifier.' ),
					'type'        => 'integer',
					'context'     => array( 'view', 'edit', 'embed' ),
					'readonly'    => true,
				),
				'parent'   => array(
					'description' => __( 'Parent.' ),
					'type'        => 'integer',
					'minimum'     => 0,
					'default'     => 0,
					'context'     => array( 'view', 'edit' ),
				),
				'count'    => array(
					'type'             => 'integer',
					'minimum'          => 0,
					'exclusiveMinimum' => true,
					'maximum'          => 100,
					'context'          => array( 'view' ),
				),
				'ratio'    => array(
					'type'    => 'number',
					'context' => array( 'view' ),
				),
				'enabled'  => array(
					'type'    => 'boolean',
					'context' => array( 'view' ),
				),
				'name'     => array(
					'type'     => 'string',
					'context'  => array( 'view' ),
					'required' => true,
				),
				'status'   => array(
					'type'    => 'string',
					'enum'    => array( 'draft', 'publish' ),
					'context' => array( 'view' ),
				),
				'tags'     => array(
					'type'    => 'array',
					'items'   => array( 'type' => 'integer' ),
					'context' => array( 'view' ),
				),
				'meta'     => array(
					'type'    => 'object',
					'context' => array( 'view' ),
				),
				'nullable' => array(
					'type'    => array( 'string', 'null' ),
					'context' => array( 'view' ),
				),
				'code'     => array(
					'type'      => 'string',
					'minLength' => 1,
					'context'   => array( 'view' ),
				),
				'label'    => array(
					'type'      => 'string',
					'format'    => 'text-field',
					'minLength' => 1,
					'context'   => array( 'view' ),
				),
				'entries'  => array(
					'type'    => 'array',
					'default' => array(),
					'items'   => array(
						'type'       => 'object',
						'properties' => array(
							'name'  => array(
								'type'      => 'string',
								'minLength' => 1,
								'required'  => true,
							),
							'width' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'mime'  => array(
								'type'    => 'string',
								'pattern' => '^image/.*',
							),
						),
					),
					'context' => array( 'view' ),
				),
				'point'    => array(
					'type'                 => 'object',
					'properties'           => array(
						'x' => array( 'type' => 'number' ),
						'y' => array( 'type' => 'number' ),
					),
					'required'             => array( 'x' ),
					'additionalProperties' => false,
					'context'              => array( 'view' ),
				),
				'sizes'    => array(
					'type'      => array( 'string', 'array' ),
					'items'     => array(
						'type'      => 'string',
						'minLength' => 1,
					),
					'minItems'  => 1,
					'minLength' => 1,
					'required'  => true,
					'context'   => array( 'view' ),
				),
				'slug'     => array(
					'type'        => 'string',
					'context'     => array( 'view' ),
					'arg_options' => array(
						'sanitize_callback' => array( $this, 'sanitize_slug' ),
					),
				),
				'state'    => array(
					'type'        => 'string',
					'enum'        => array( 'on', 'off' ),
					'context'     => array( 'view' ),
					'arg_options' => array(
						'validate_callback' => array( $this, 'validate_state' ),
					),
				),
				'level'    => array(
					'type'        => array( 'integer', 'string' ),
					'minimum'     => 1,
					'context'     => array( 'view' ),
					'arg_options' => array(
						'validate_callback' => null,
					),
				),
				'email'    => array(
					'type'        => 'string',
					'context'     => array( 'view' ),
					'arg_options' => array(
						'sanitize_callback' => array( $this, 'sanitize_email_value' ),
					),
				),
				'raw'      => array(
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'arg_options' => array(
						'sanitize_callback' => null,
					),
				),
			),
		);

		$schema['properties']['tier'] = array(
			'type'    => 'string',
			'enum'    => array( 'basic' ),
			'context' => array( 'view' ),
		);
		// Passed by reference, so its enum is no longer known.
		array_push( $schema['properties']['tier']['enum'], 'premium' );

		if ( function_exists( 'wp_is_mobile' ) ) {
			$schema['properties']['sometimes'] = array(
				'type'    => 'integer',
				'context' => array( 'view' ),
			);
		}

		if ( function_exists( 'wp_is_mobile' ) ) {
			$schema['properties']['either'] = array(
				'type'    => 'integer',
				'context' => array( 'view' ),
			);
		} else {
			$schema['properties']['either'] = array(
				'type'    => 'string',
				'context' => array( 'view' ),
			);
		}

		if ( function_exists( 'wp_is_mobile' ) ) {
			$schema['properties']['parent']['minimum'] = 1;
		}

		foreach ( array( 'a', 'b' ) as $support ) {
			switch ( $support ) {
				case 'a':
					$schema['properties']['looped'] = array(
						'type'    => 'boolean',
						'context' => array( 'view' ),
					);
					break;
				case 'b':
					$schema['properties']['ratio']['type'] = 'integer';
					break;
			}
		}

		// Assumed to add properties, not to replace one.
		foreach ( get_taxonomies() as $taxonomy ) {
			$schema['properties'][ $taxonomy ] = array(
				'type'    => 'string',
				'context' => array( 'view' ),
			);
		}

		$this->schema = $schema;

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Adds an arg for creating an item, as WP_REST_Attachments_Controller does.
	 *
	 * @param string $method HTTP method of the request.
	 * @return array Endpoint arguments.
	 */
	public function get_endpoint_args_for_item_schema( $method = WP_REST_Server::CREATABLE ) {
		$args = parent::get_endpoint_args_for_item_schema( $method );

		if ( WP_REST_Server::CREATABLE !== $method ) {
			return $args;
		}

		$args['generate'] = array(
			'type'    => 'boolean',
			'default' => true,
		);

		return $args;
	}

	/**
	 * Retrieves the collection params.
	 *
	 * @return array
	 */
	public function get_collection_params() {
		$query_params = parent::get_collection_params();

		$query_params['orderby'] = array(
			'type'    => 'string',
			'enum'    => array( 'id', 'name' ),
			'default' => 'id',
		);

		$query_params['include'] = array(
			'type'    => 'array',
			'items'   => array( 'type' => 'integer' ),
			'default' => array(),
		);

		/** This filter is documented elsewhere. */
		return apply_filters( 'rest_test_collection_params', $query_params );
	}

	/**
	 * Sanitizes a slug.
	 *
	 * @param mixed $value Value.
	 * @return non-empty-string Slug.
	 */
	public function sanitize_slug( $value ): string {
		return 'slug';
	}

	/**
	 * Validates a state, though not against its schema.
	 *
	 * @param mixed $value Value.
	 * @return bool Whether it is valid.
	 */
	public function validate_state( $value ): bool {
		return true;
	}

	/**
	 * Sanitizes an email, or refuses it.
	 *
	 * @param mixed $value Value.
	 * @return string|\WP_Error Email, or an error that refuses the request.
	 */
	public function sanitize_email_value( $value ) {
		return 'email@example.com';
	}

	/**
	 * Lists items.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_items( $request ) {
		assertType( "'id'|'name'", $request['orderby'] );
		assertType( 'list<int>', $request['include'] );
		assertType( 'int<1, 100>', $request['per_page'] );
		assertType( 'int<1, max>', $request['page'] );
		assertType( 'string|null', $request['search'] );
		// get_collection_params() gives the context param no default.
		assertType( "'edit'|'embed'|'view'|null", $request['context'] );
		// Not an arg of this handler, so neither validated nor sanitized.
		assertType( 'mixed', $request['parent'] );
		return null;
	}

	/**
	 * Checks whether items can be listed.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_items_permissions_check( $request ) {
		// The create handler of the same route has no orderby arg, so this can be anything.
		assertType( 'mixed', $request['orderby'] );
		return true;
	}

	/**
	 * Creates an item.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_item( $request ) {
		assertType( 'int<0, max>', $request['parent'] );
		assertType( 'int<0, max>', $request->get_param( 'parent' ) );
		assertType( 'int<1, 100>|null', $request['count'] );
		// Its type is changed in a loop, which may not run.
		assertType( 'float|int|null', $request['ratio'] );
		// Registered in a loop, which may not run.
		assertType( 'mixed', $request['looped'] );
		assertType( 'bool|null', $request['enabled'] );
		assertType( 'string', $request['name'] );
		assertType( "'draft'|'publish'|null", $request['status'] );
		assertType( 'list<int>|null', $request['tags'] );
		// rest_sanitize_object() keeps whatever keys were sent, which may be integers.
		assertType( 'array|null', $request['meta'] );
		// Properties not sent are optional, and properties not declared are kept.
		assertType( 'list<array{name: non-empty-string, width?: int<1, max>, mime?: non-empty-string, ...<int|string, mixed>}>', $request['entries'] );
		// A draft 4 list of required properties, and no others allowed.
		assertType( 'array{x: float, y?: float}|null', $request['point'] );
		assertType( 'string|null', $request['nullable'] );
		// Validated to have a minLength and minItems of 1.
		assertType( 'non-empty-string|null', $request['code'] );
		// sanitize_text_field() can empty a string that validated, as it does "<br>".
		assertType( 'string|null', $request['label'] );
		assertType( 'non-empty-list<non-empty-string>|non-empty-string', $request['sizes'] );
		assertType( 'non-empty-string|null', $request['slug'] );
		// A WP_Error from the sanitize callback refuses the request.
		assertType( 'string|null', $request['email'] );
		// An enum changed by reference is not known, so only the type is.
		assertType( 'string|null', $request['tier'] );
		// Not validated against the schema, so only cast to its type, and not in its enum or above its minimum.
		assertType( 'string|null', $request['state'] );
		assertType( 'int|string|null', $request['level'] );
		// Validated, but left unsanitized.
		assertType( 'mixed', $request['raw'] );
		// Read-only, so not an arg.
		assertType( 'mixed', $request['id'] );
		// Registered only sometimes.
		assertType( 'mixed', $request['sometimes'] );
		// Registered either way, with a different type.
		assertType( 'int|string|null', $request['either'] );
		// Added by the override of get_endpoint_args_for_item_schema() for CREATABLE only.
		assertType( 'bool', $request['generate'] );

		$this->prepare_for_create( $request );
		$this->prepare_shared( null, $request );
		$this->used_as_callback( $request );
		array_map(
			function () use ( $request ) {
				return $this->called_in_closure( $request );
			},
			array( 1 )
		);
		return null;
	}

	/**
	 * A helper called only from create_item().
	 *
	 * @param WP_REST_Request $request Request.
	 */
	protected function prepare_for_create( $request ) {
		assertType( 'int<0, max>', $request['parent'] );
		$this->chained( $request );
		return null;
	}

	/**
	 * A helper called only from another helper.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function chained( $request ) {
		assertType( 'int<0, max>', $request['parent'] );
		return null;
	}

	/**
	 * A helper called from create_item() and update_item(), with the request second.
	 *
	 * @param mixed           $item    Item.
	 * @param WP_REST_Request $request Request.
	 */
	protected function prepare_shared( $item, $request ) {
		assertType( 'int<0, max>|null', $request['parent'] );
		// update_item() is also passed the request of update_current_item(), whose route has no id.
		assertType( 'mixed', $request['id'] );
		return null;
	}

	/**
	 * A helper named in a string, so it may be a callback, such as a sanitize_callback.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	protected function used_as_callback( $request ) {
		assertType( 'mixed', $request['parent'] );
		return null;
	}

	/**
	 * A helper called from a closure.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	protected function called_in_closure( $request ) {
		assertType( 'mixed', $request['parent'] );
		return null;
	}

	/**
	 * A helper called from a method that changes the request first.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	protected function called_after_change( $request ) {
		// Set by the caller, so not known.
		assertType( 'mixed', $request['note'] );
		// Not set by the caller, so known.
		assertType( 'int', $request['id'] );
		return null;
	}

	/**
	 * A helper called from a public method that is not a handler.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	protected function called_from_public( $request ) {
		assertType( 'mixed', $request['parent'] );
		return null;
	}

	/**
	 * Not a handler, and public, so it may be called with any request.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function public_helper( $request ) {
		$callback = array( $this, 'used_as_callback' );
		return $this->called_from_public( $request );
	}

	/**
	 * Checks whether an item can be created.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_item_permissions_check( $request ) {
		// The list handler of the same route has no parent arg.
		assertType( 'mixed', $request['parent'] );
		return true;
	}

	/**
	 * Gets an item.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_item( $request ) {
		// A named group of the route pattern, so always set.
		assertType( 'int', $request['id'] );
		// Set by a method the request is passed to, so not known.
		assertType( 'mixed', $request['context'] );
		$this->use_edit_context( $request );
		return null;
	}

	/**
	 * Sets the context of a request.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function use_edit_context( $request ) {
		$request->set_param( 'context', 'edit' );
	}

	/**
	 * Checks whether an item can be read.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_item_permissions_check( $request ) {
		// A permission callback may be called with a request that was never validated, as for OPTIONS.
		assertType( 'mixed', $request['id'] );
		assertType( 'mixed', $request['context'] );
		return true;
	}

	/**
	 * Updates an item.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_item( $request ) {
		// No defaults for an EDITABLE endpoint.
		assertType( 'int<0, max>|null', $request['parent'] );
		// Not required for an EDITABLE endpoint.
		assertType( 'string|null', $request['name'] );
		// Not added by the override for an EDITABLE endpoint.
		assertType( 'mixed', $request['generate'] );
		// update_current_item() passes on a request for a route with no id.
		assertType( 'mixed', $request['id'] );

		if ( isset( $request['parent'] ) ) {
			assertType( 'int<0, max>', $request['parent'] );
		}

		$parent = $request['parent'] ?? 0;
		assertType( 'int<0, max>', $parent );

		$this->prepare_shared( null, $request );

		return null;
	}

	/**
	 * Updates the current item.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_current_item( $request ) {
		assertType( 'int<0, max>|null', $request['parent'] );
		return $this->update_item( $request );
	}

	/**
	 * Checks whether an item can be updated.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_item_permissions_check( $request ) {
		// A permission callback may be called with a request that was never validated.
		assertType( 'mixed', $request['parent'] );
		assertType( 'mixed', $request['name'] );
		return true;
	}

	/**
	 * Gets a revision, or all of them, after changing the request.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_revision( $request ) {
		assertType( 'int', $request['id'] );
		// Within an optional group, so not always set.
		assertType( 'int|null', $request['revision'] );
		$request->set_param( 'note', 'changed' );
		// Set here, so not known.
		assertType( 'mixed', $request['note'] );
		$this->called_after_change( $request );
		return null;
	}

	/**
	 * Not a handler.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function prepare_item_for_database( $request ) {
		assertType( 'mixed', $request['parent'] );
		return null;
	}

	/**
	 * Not a handler, declaring an anonymous class, whose node in this file has no name.
	 *
	 * @return WP_REST_Controller
	 */
	public function get_anonymous_controller() {
		return new class() extends WP_REST_Controller {

			/**
			 * Creates an item, though no route is registered for it.
			 *
			 * @param WP_REST_Request $request Request.
			 */
			public function create_item( $request ) {
				assertType( 'mixed', $request['parent'] );
				return null;
			}
		};
	}
}
