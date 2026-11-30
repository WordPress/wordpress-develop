<?php
/**
 * PHPStan expression type resolver extension that types the parameters a REST
 * controller's handler reads from its request, from the args the handler was
 * registered with.
 *
 * For example, given a controller whose item schema has:
 *
 *     'post' => array(
 *         'type'    => 'integer',
 *         'minimum' => 0,
 *         'default' => 0,
 *     ),
 *
 * and whose create route passes `$this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE )`
 * as its args, PHPStan infers `$request['post']` and `$request->get_param( 'post' )`
 * in create_item() to be `int<0, max>` rather than `mixed`. In update_item(),
 * registered with the EDITABLE args, which have no defaults, it is `int<0, max>|null`.
 *
 * A read is typed only when:
 *
 * - The request is a parameter of the method it is read in, which is never
 *   assigned to and whose parameters are never set, and the key is a literal.
 * - The method is the `callback` or `permission_callback` of a handler that the
 *   class itself registers in its register_routes(). See RestRouteArgsResolver for
 *   how the args are read, and for when a method is not typed.
 *
 * Like the extension for apply_filters(), this assumes that filters honor what
 * they filter: that `rest_endpoints` and the schema and collection params filters
 * do not change the type of an arg, and that register_rest_field() does not
 * replace a field of the controller.
 *
 * What it does not see is a subclass that inherits a handler but registers it on
 * routes of its own, or calls it with its own request through `parent::`. The
 * handler is typed from the args of the class that declares it.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Types the parameters of a REST request from the args of the handler it is passed to.
 */
final class RestRequestParamExpressionTypeResolverExtension implements ExpressionTypeResolverExtension {

	/**
	 * Resolver of the args of handlers.
	 *
	 * @var RestRouteArgsResolver
	 */
	private RestRouteArgsResolver $resolver;

	/**
	 * For each method, keyed by class and method, the request parameter that can be
	 * typed and the keys written to it, or null when none can be typed.
	 *
	 * @var array<string, array{ variable: string, written: array<string, true> }|null>
	 */
	private array $methods = array();

	/**
	 * Expressions whose narrowed type is being read from the scope, keyed by object ID.
	 *
	 * @var array<int, true>
	 */
	private array $resolving = array();

	/**
	 * Constructor.
	 *
	 * @param RestRouteArgsResolver $resolver Resolver of the args of handlers.
	 */
	public function __construct( RestRouteArgsResolver $resolver ) {
		$this->resolver = $resolver;
	}

	/**
	 * Resolves the type of a read of a request parameter.
	 *
	 * @param Expr  $expr  Expression.
	 * @param Scope $scope Scope.
	 * @return Type|null The type, or null to leave it to PHPStan.
	 */
	public function getType( Expr $expr, Scope $scope ): ?Type {
		if ( $expr instanceof ArrayDimFetch ) {
			if ( ! $expr->dim instanceof String_ ) {
				return null;
			}
			$param = $expr->dim->value;
		} elseif ( $expr instanceof MethodCall ) {
			if ( ! $expr->name instanceof Identifier || 'get_param' !== $expr->name->toLowerString() ) {
				return null;
			}
			$args = $expr->getArgs();
			if ( 1 !== count( $args ) || ! $args[0]->value instanceof String_ ) {
				return null;
			}
			$param = $args[0]->value->value;
		} else {
			return null;
		}

		$variable = $expr->var;
		if ( ! $variable instanceof Variable || ! is_string( $variable->name ) ) {
			return null;
		}

		$class    = $scope->getClassReflection();
		$function = $scope->getFunction();
		if ( null === $class || ! $function instanceof MethodReflection || $scope->isInAnonymousFunction() ) {
			return null;
		}

		$expr_id = spl_object_id( $expr );
		if ( isset( $this->resolving[ $expr_id ] ) ) {
			return null;
		}

		if ( ! ( new ObjectType( 'WP_REST_Request' ) )->isSuperTypeOf( $scope->getType( $variable ) )->yes() ) {
			return null;
		}

		$method = $this->getMethod( $class, $function->getName() );
		if ( null === $method || $method['variable'] !== $variable->name || isset( $method['written'][ $param ] ) ) {
			return null;
		}

		$type = $this->resolver->getParamType( $class, $function->getName(), $param );
		if ( null === $type || ! $scope->hasExpressionType( $expr )->yes() ) {
			return $type;
		}

		/*
		 * The scope has narrowed the expression, such as by isset(). It narrowed the
		 * `mixed` that WP_REST_Request::offsetGet() declares, though, not this type,
		 * so the narrowed type is read, with this extension stepping aside to let
		 * the scope answer, and intersected with this type.
		 */
		$this->resolving[ $expr_id ] = true;
		try {
			$narrowed = $scope->getType( $expr );
		} finally {
			unset( $this->resolving[ $expr_id ] );
		}

		return TypeCombinator::intersect( $type, $narrowed );
	}

	/**
	 * Gets which request parameter of a method can be typed.
	 *
	 * @param ClassReflection $class  Class declaring the method.
	 * @param string          $method Method name.
	 * @return array{ variable: string, written: array<string, true> }|null
	 */
	private function getMethod( ClassReflection $class, string $method ): ?array {
		$key = $class->getName() . '::' . strtolower( $method );
		if ( array_key_exists( $key, $this->methods ) ) {
			return $this->methods[ $key ];
		}

		$this->methods[ $key ] = null;

		$node = $this->resolver->findMethodNode( $class, $method );
		if ( null === $node || null === $node->stmts || array() === $node->params ) {
			return null;
		}

		// The handlers are called with the request as their only argument.
		$first = $node->params[0]->var;
		if ( ! $first instanceof Variable || ! is_string( $first->name ) ) {
			return null;
		}
		$variable = $first->name;

		$finder  = new NodeFinder();
		$written = array();

		foreach ( $finder->find( $node->stmts, static fn ( Node $node ): bool => $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef ) as $assign ) {
			/** @var Assign|AssignOp|AssignRef $assign */
			$target = $assign->var;
			if ( $target instanceof Variable && $target->name === $variable ) {
				// The request is replaced, so nothing is known about it.
				return null;
			}
			if ( $target instanceof ArrayDimFetch && $target->var instanceof Variable && $target->var->name === $variable ) {
				if ( ! $target->dim instanceof String_ ) {
					return null;
				}
				$written[ $target->dim->value ] = true;
			}
		}

		foreach ( $finder->findInstanceOf( $node->stmts, MethodCall::class ) as $call ) {
			if ( ! $call->var instanceof Variable || $call->var->name !== $variable || ! $call->name instanceof Identifier ) {
				continue;
			}
			$name = $call->name->toLowerString();
			if ( in_array( $name, array( 'set_param', 'offsetset', 'offsetunset' ), true ) ) {
				$args = $call->getArgs();
				if ( ! isset( $args[0] ) || ! $args[0]->value instanceof String_ ) {
					return null;
				}
				$written[ $args[0]->value->value ] = true;
			} elseif ( in_array( $name, array( 'set_query_params', 'set_body_params', 'set_json_params', 'set_url_params', 'set_default_params', 'set_attributes', 'set_file_params', 'set_body' ), true ) ) {
				return null;
			}
		}

		$this->methods[ $key ] = array(
			'variable' => $variable,
			'written'  => $written,
		);

		return $this->methods[ $key ];
	}
}
