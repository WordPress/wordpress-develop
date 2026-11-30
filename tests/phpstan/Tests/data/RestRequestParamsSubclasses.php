<?php
/**
 * Fixture for RestRequestParamExpressionTypeResolverExtension: REST controllers
 * whose methods also run in subclasses, with routes and calls of their own.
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
 * Registers a route for creating items from its item schema.
 */
class RestRequestParamsBaseController extends WP_REST_Controller {

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		register_rest_route(
			'test/v1',
			'/base',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => '__return_true',
				'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE ),
			)
		);
	}

	/**
	 * Retrieves the item schema.
	 *
	 * @return array
	 */
	public function get_item_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'parent' => array(
					'type'    => 'integer',
					'minimum' => 0,
					'default' => 0,
				),
				'name'   => array(
					'type'     => 'string',
					'required' => true,
				),
				'count'  => array(
					'type'    => 'integer',
					'default' => 1,
				),
			),
		);
	}

	/**
	 * Creates an item, also in each subclass.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_item( $request ) {
		// RestRequestParamsRetypedController registers this with a string parent.
		assertType( 'int<0, max>|string', $request['parent'] );
		// RestRequestParamsOverridingController sets the name before calling this through parent::.
		assertType( 'mixed', $request['name'] );
		// Neither changes the count.
		assertType( 'int', $request['count'] );

		$this->prepare( $request );
		return null;
	}

	/**
	 * A helper of create_item(), in each subclass too.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	protected function prepare( $request ) {
		assertType( 'int<0, max>|string', $request['parent'] );
		return null;
	}
}

/**
 * Registers the inherited create_item() on a route of its own, with other args.
 */
class RestRequestParamsRetypedController extends RestRequestParamsBaseController {

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		register_rest_route(
			'test/v1',
			'/retyped',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'parent' => array(
						'type'     => 'string',
						'required' => true,
					),
					'name'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'count'  => array(
						'type'    => 'integer',
						'default' => 2,
					),
				),
			)
		);
	}
}

/**
 * Overrides create_item(), registered by the inherited register_routes(), and calls the parent's.
 */
class RestRequestParamsOverridingController extends RestRequestParamsBaseController {

	/**
	 * Creates an item, after changing its name.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_item( $request ) {
		assertType( 'int<0, max>', $request['parent'] );
		$request->set_param( 'name', 'changed' );
		return parent::create_item( $request );
	}
}

/**
 * Registers create_item() with no args at all, but is never instantiated.
 */
abstract class RestRequestParamsAbstractController extends RestRequestParamsBaseController {

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		register_rest_route(
			'test/v1',
			'/abstract',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => '__return_true',
			)
		);
	}
}

/**
 * A controller with an anonymous subclass, which is not analyzed.
 */
class RestRequestParamsAnonymouslyExtendedController extends WP_REST_Controller {

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		register_rest_route(
			'test/v1',
			'/anonymously-extended',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'parent' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Creates an item.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_item( $request ) {
		// The anonymous subclass below may register this with any args.
		assertType( 'mixed', $request['parent'] );
		return null;
	}

	/**
	 * Gets an anonymous subclass.
	 *
	 * @return WP_REST_Controller
	 */
	public static function get_subclass() {
		return new class() extends RestRequestParamsAnonymouslyExtendedController {};
	}
}
