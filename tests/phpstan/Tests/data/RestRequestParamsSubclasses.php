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

/**
 * A controller of posts, which an autosave controller also passes its requests to.
 */
class RestRequestParamsPostsLikeController extends WP_REST_Controller {

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		register_rest_route(
			'test/v1',
			'/posts/(?P<id>[\d]+)',
			array(
				'args' => array(
					'id' => array( 'type' => 'integer' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
				),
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
				'author' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);
	}

	/**
	 * Checks whether an item can be updated, which the autosave controller also calls.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_item_permissions_check( $request ) {
		// A permission callback may be called with a request that was never validated.
		assertType( 'mixed', $request['author'] );
		assertType( 'mixed', $request['id'] );
		return true;
	}

	/**
	 * Updates an item.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_item( $request ) {
		assertType( 'int<1, max>|string|null', $request['author'] );
		assertType( 'int', $request['id'] );
		$this->prepare_item_for_database( $request );
		return null;
	}

	/**
	 * Prepares an item, which the autosave controller also calls, though it is protected.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	protected function prepare_item_for_database( $request ) {
		assertType( 'int<1, max>|string|null', $request['author'] );
		// The autosave route has no id.
		assertType( 'mixed', $request['id'] );
		return null;
	}
}

/**
 * A controller of posts registered as the controller of a post type, with a schema of its own.
 */
class RestRequestParamsOtherPostsLikeController extends RestRequestParamsPostsLikeController {

	/**
	 * Retrieves the item schema.
	 *
	 * @return array
	 */
	public function get_item_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'author' => array( 'type' => 'string' ),
			),
		);
	}
}

/**
 * A controller of autosaves, which passes its requests to the controller of the post type.
 */
class RestRequestParamsAutosaveLikeController extends WP_REST_Controller {

	/**
	 * Controller of the post type.
	 *
	 * @var WP_REST_Controller
	 */
	private $parent_controller;

	/**
	 * Constructor.
	 *
	 * @param string $post_type Post type.
	 */
	public function __construct( $post_type ) {
		$post_type_object  = get_post_type_object( $post_type );
		$parent_controller = $post_type_object->get_rest_controller();
		if ( ! $parent_controller ) {
			$parent_controller = new RestRequestParamsPostsLikeController();
		}
		$this->parent_controller = $parent_controller;
	}

	/**
	 * Registers a post type with the other controller.
	 */
	public static function register_post_type() {
		register_post_type( 'other', array( 'rest_controller_class' => RestRequestParamsOtherPostsLikeController::class ) );
	}

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		register_rest_route(
			'test/v1',
			'/posts/(?P<parent>[\d]+)/autosaves',
			array(
				'args' => array(
					'parent' => array( 'type' => 'integer' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => $this->parent_controller->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
				),
			)
		);
	}

	/**
	 * Checks whether an autosave can be created, as the controller of the post type would an update.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_item_permissions_check( $request ) {
		return $this->parent_controller->update_item_permissions_check( $request );
	}

	/**
	 * Creates an autosave.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_item( $request ) {
		// The args are those of whichever controller the post type has.
		assertType( 'int<1, max>|string|null', $request['author'] );
		assertType( 'int', $request['parent'] );
		$this->parent_controller->prepare_item_for_database( $request );
		return null;
	}
}

/**
 * A controller whose handlers give their request variable other values.
 */
class RestRequestParamsReplacingController extends WP_REST_Controller {

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		$args = array(
			'count' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);

		// The callbacks are named in literals, since a callback named otherwise leaves every method untyped.
		register_rest_route(
			'test/v1',
			'/replacing/iterating',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'iterating' ),
				'permission_callback' => '__return_true',
				'args'                => $args,
			)
		);
		register_rest_route(
			'test/v1',
			'/replacing/destructuring',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'destructuring' ),
				'permission_callback' => '__return_true',
				'args'                => $args,
			)
		);
		register_rest_route(
			'test/v1',
			'/replacing/declaring',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'declaring' ),
				'permission_callback' => '__return_true',
				'args'                => $args,
			)
		);
		register_rest_route(
			'test/v1',
			'/replacing/unsetting',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'unsetting' ),
				'permission_callback' => '__return_true',
				'args'                => $args,
			)
		);
		register_rest_route(
			'test/v1',
			'/replacing/keeping',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'keeping' ),
				'permission_callback' => '__return_true',
				'args'                => $args,
			)
		);
	}

	/**
	 * Iterates into the request variable.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function iterating( $request ) {
		assertType( 'mixed', $request['count'] );
		foreach ( array( new WP_REST_Request() ) as $request ) {
			assertType( 'mixed', $request['count'] );
		}
		return null;
	}

	/**
	 * Destructures into the request variable.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function destructuring( $request ) {
		assertType( 'mixed', $request['count'] );
		list( $request ) = array( new WP_REST_Request() );
		return null;
	}

	/**
	 * Declares the request variable static.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function declaring( $request ) {
		assertType( 'mixed', $request['count'] );
		static $request;
		return null;
	}

	/**
	 * Unsets the request variable.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function unsetting( $request ) {
		assertType( 'mixed', $request['count'] );
		unset( $request );
		return null;
	}

	/**
	 * Keeps the request variable.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function keeping( $request ) {
		assertType( 'int', $request['count'] );
		return null;
	}
}
