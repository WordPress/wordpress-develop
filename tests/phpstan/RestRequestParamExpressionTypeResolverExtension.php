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
 * - The method is the `callback` of a handler that the class itself registers in
 *   its register_routes(), or a helper that is not public, every call to which
 *   passes the request of a method that is typed. A `permission_callback` is not
 *   typed, since it may be called with a request that was never validated.
 *   See RestRouteArgsResolver for how the args are read, and for when a method
 *   is not typed.
 *
 * Like the extension for apply_filters(), this assumes that filters honor what
 * they filter: that `rest_endpoints` and the schema and collection params filters
 * do not change the type of an arg, and that register_rest_field() does not
 * replace a field of the controller.
 *
 * A method is typed for what every class that can run it passes it: the class
 * declaring it and each of its subclasses within the paths analyzed, with their
 * own routes, schemas, and calls, including through `parent::`. Subclasses outside
 * the paths analyzed, such as in plugins, are not seen. Nor is another object
 * calling a handler, which is public, with a request of its own, as
 * WP_REST_Autosaves_Controller does with the permission callbacks of the
 * controller of its parent post type.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\DependencyTracker;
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

		/*
		 * What the method is passed depends on its subclasses, which the analysis of
		 * this file does not otherwise depend on: on their routes and calls, which are
		 * in their files, and on which subclasses there are.
		 */
		if ( $scope instanceof DependencyTracker ) {
			$scope->trackValueDependency( RestControllerSubclassIndexValueExtension::class, RestControllerSubclassIndexValueExtension::KEY );
			foreach ( $this->resolver->getDependencyClasses( $class, $function->getName() ) as $dependency ) {
				$file = $dependency->getFileName();
				if ( null !== $file ) {
					$scope->trackFileDependency( $file );
				}
			}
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
		if ( null === $node || null === $node->stmts ) {
			return null;
		}

		// The first parameter of a handler, or the one a helper's callers pass their request to.
		$variable = $this->resolver->getRequestParamName( $class, $method );
		if ( null === $variable ) {
			return null;
		}

		/*
		 * A request that may be replaced, such as by assigning to its variable, is not
		 * known, and neither is a parameter that the method, or a method it passes the
		 * request to, writes.
		 */
		$written = $this->resolver->getEffectiveWrites( $class, $node, $variable );
		if ( null === $written ) {
			return null;
		}

		$this->methods[ $key ] = array(
			'variable' => $variable,
			'written'  => $written,
		);

		return $this->methods[ $key ];
	}
}
