<?php
/**
 * Resolves the arguments a REST controller registers for the handlers of its routes,
 * and from them the type each request parameter has once the REST server has
 * validated and sanitized it.
 *
 * The REST server validates and sanitizes the parameters of a request against the
 * `args` its handler was registered with before it calls the handler's
 * `permission_callback` and `callback`. When those args come from a JSON Schema,
 * the type of a parameter is therefore known from the schema: an argument of
 * `'type' => 'integer', 'minimum' => 0` is an `int<0, max>` by the time the
 * handler reads it, or `null` when the request did not send it and there is no
 * default.
 *
 * The args are read from the source of the controller, by evaluating the methods
 * that build them (`register_routes()`, `get_item_schema()`,
 * `get_collection_params()`, and whatever those call on `$this` or `parent`) with
 * a small abstract interpreter. Its values are PHPStan types: an array literal
 * evaluates to a constant array type, a scalar to a constant scalar type, and
 * anything it cannot follow to `mixed`. A statement it cannot follow, such as a
 * conditional assignment, turns what that statement assigns into `mixed`, rather
 * than guessing, so an argument registered only sometimes is not typed at all.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Reflection\InitializerExprTypeResolver;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerRangeType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;

/**
 * Evaluates the route registrations of REST controllers.
 *
 * @phpstan-type Env array<string, Type>
 * @phpstan-type Dim Type|null
 * @phpstan-type Route array{ options: Type, strings: list<string>, url_params: array<string, true> }
 * @phpstan-type ArgSet array{ args: Type, url_params: array<string, true>, unknown: array<string, true> }
 * @phpstan-type ContextResult array{ sets: array<string, list<ArgSet>|null>, params: array<string, string> }
 * @phpstan-type MethodResult array{ sets: list<ArgSet>|null, param: string|null, classes: list<ClassReflection> }
 * @phpstan-type Call array{ caller: string, callee: string, variables: array<int, string|null>, in_closure: bool }
 * @phpstan-type Context array{ this: ClassReflection, lookup: ClassReflection, collecting: bool }
 */
final class RestRouteArgsResolver {

	/**
	 * The methods of WP_REST_Server whose values the `methods` of a handler use.
	 */
	private const CREATABLE = 'POST';

	/**
	 * An assignment that certainly runs.
	 */
	private const ASSIGN_SET = 'set';

	/**
	 * An assignment that may or may not run, within a loop or a switch.
	 */
	private const ASSIGN_MAYBE = 'maybe';

	/**
	 * Schema keywords that rest_get_endpoint_args_for_schema() copies into an arg.
	 *
	 * This is rest_get_allowed_schema_keywords() without `default` and `required`,
	 * which are only copied for a CREATABLE endpoint.
	 */
	private const SCHEMA_KEYWORDS = array(
		'title',
		'description',
		'default',
		'type',
		'format',
		'enum',
		'items',
		'properties',
		'additionalProperties',
		'patternProperties',
		'minProperties',
		'maxProperties',
		'minimum',
		'maximum',
		'exclusiveMinimum',
		'exclusiveMaximum',
		'multipleOf',
		'minLength',
		'maxLength',
		'pattern',
		'minItems',
		'maxItems',
		'uniqueItems',
		'anyOf',
		'oneOf',
	);

	/**
	 * The sanitize callbacks that sanitize from the schema, which is also what the
	 * REST server does for an arg with a `type` and no `sanitize_callback`.
	 */
	private const SCHEMA_SANITIZE_CALLBACKS = array( 'rest_sanitize_request_arg', 'rest_parse_request_arg' );

	/**
	 * Parser.
	 *
	 * @var Parser
	 */
	private Parser $parser;

	/**
	 * Reflection provider.
	 *
	 * @var ReflectionProvider
	 */
	private ReflectionProvider $reflectionProvider;

	/**
	 * Evaluator of constant expressions.
	 *
	 * @var InitializerExprTypeResolver
	 */
	private InitializerExprTypeResolver $initializerExprTypeResolver;

	/**
	 * Node finder.
	 *
	 * @var NodeFinder
	 */
	private NodeFinder $nodeFinder;

	/**
	 * Parsed files, keyed by path.
	 *
	 * @var array<string, Stmt[]>
	 */
	private array $files = array();

	/**
	 * Return values of the evaluated methods, keyed by `$this` class, declaring class, and method.
	 *
	 * @var array<string, Type>
	 */
	private array $methodValues = array();

	/**
	 * Routes registered by the register_routes() being evaluated.
	 *
	 * @var list<Route>
	 */
	private array $routes = array();

	/**
	 * Methods being evaluated, to cut off recursion.
	 *
	 * @var array<string, true>
	 */
	private array $evaluating = array();

	/**
	 * Index of the subclasses of the code analyzed.
	 *
	 * @var RestControllerSubclassIndex
	 */
	private RestControllerSubclassIndex $subclassIndex;

	/**
	 * The handlers each class registers, keyed by lowercased class name.
	 *
	 * @var array<string, array{ sets: array<string, list<ArgSet>|null>, names: array<string, true> }>
	 */
	private array $routeSets = array();

	/**
	 * What each class passes the methods it can run, keyed by lowercased class name.
	 *
	 * @var array<string, ContextResult>
	 */
	private array $contexts = array();

	/**
	 * What each method can be passed, across the classes that can run it, keyed by method key.
	 *
	 * @var array<string, MethodResult>
	 */
	private array $methodResults = array();

	/**
	 * Constructor.
	 *
	 * @param Parser                      $parser                         Parser that keeps function bodies.
	 * @param ReflectionProvider          $reflection_provider            Reflection provider.
	 * @param InitializerExprTypeResolver $initializer_expr_type_resolver Evaluator of constant expressions.
	 * @param RestControllerSubclassIndex $subclass_index                 Index of subclasses.
	 */
	public function __construct( Parser $parser, ReflectionProvider $reflection_provider, InitializerExprTypeResolver $initializer_expr_type_resolver, RestControllerSubclassIndex $subclass_index ) {
		$this->parser                      = $parser;
		$this->reflectionProvider          = $reflection_provider;
		$this->initializerExprTypeResolver = $initializer_expr_type_resolver;
		$this->subclassIndex               = $subclass_index;
		$this->nodeFinder                  = new NodeFinder();
	}

	/**
	 * Gets the type a request parameter has in a handler of a REST controller.
	 *
	 * @param ClassReflection $class  Class declaring the method.
	 * @param string          $method Method the request is a parameter of.
	 * @param string          $param  Name of the request parameter.
	 * @return Type|null The type, or null when it is not known.
	 */
	public function getParamType( ClassReflection $class, string $method, string $param ): ?Type {
		$arg_sets = $this->getMethodResult( $class, $method )['sets'];
		if ( null === $arg_sets ) {
			return null;
		}

		$types = array();
		foreach ( $arg_sets as $arg_set ) {
			$type = $this->getParamTypeFromArgs( $class, $arg_set, $param );
			if ( null === $type ) {
				return null;
			}
			$types[] = $type;
		}

		return array() === $types ? null : TypeCombinator::union( ...$types );
	}

	/**
	 * Finds the node of a method as declared in its class.
	 *
	 * @param ClassReflection $class  Class declaring the method.
	 * @param string          $method Method name.
	 * @return ClassMethod|null The method node, or null when it is not found.
	 */
	public function findMethodNode( ClassReflection $class, string $method ): ?ClassMethod {
		$class_node = $this->findClassNode( $class );
		return null === $class_node ? null : $class_node->getMethod( $method );
	}

	/**
	 * Finds the node of a class.
	 *
	 * @param ClassReflection $class Class.
	 * @return ClassLike|null The class node, or null when it is not found.
	 */
	private function findClassNode( ClassReflection $class ): ?ClassLike {
		$file = $class->getFileName();
		if ( null === $file || $class->isAnonymous() ) {
			return null;
		}

		$class_name = strtolower( $class->getName() );
		foreach ( $this->nodeFinder->findInstanceOf( $this->parse( $file ), ClassLike::class ) as $class_like ) {
			// An anonymous class has no name, and never sets the property.
			if ( isset( $class_like->namespacedName ) && strtolower( $class_like->namespacedName->toString() ) === $class_name ) {
				return $class_like;
			}
		}

		return null;
	}

	/**
	 * Gets the classes whose analysis a method's types depend on.
	 *
	 * They are the classes that can run the method: its own and its subclasses.
	 * The analysis of the method's class has to be repeated when any of them changes.
	 *
	 * @param ClassReflection $class  Class declaring the method.
	 * @param string          $method Method name.
	 * @return list<ClassReflection>
	 */
	public function getDependencyClasses( ClassReflection $class, string $method ): array {
		return $this->getMethodResult( $class, $method )['classes'];
	}

	/**
	 * Gets what a method can be passed, across every class that can run it.
	 *
	 * A method a class declares can run in an instance of the class or of any of
	 * its subclasses, each with its own routes, schema, and calls. Its request is
	 * typed for the union of what each of them passes it, and only when each of
	 * them is known: a class in which the method may be called with a request that
	 * is not followed leaves it untyped. A public method is typed only when it is a
	 * handler in one of them, since anything could call a public method that is not.
	 *
	 * @phpstan-return MethodResult
	 *
	 * @param ClassReflection $class  Class declaring the method.
	 * @param string          $method Method name.
	 * @return array The arg sets, the request variable, and the classes that can run the method.
	 */
	private function getMethodResult( ClassReflection $class, string $method ): array {
		$key = self::getMethodKey( $class, $method );
		if ( isset( $this->methodResults[ $key ] ) ) {
			return $this->methodResults[ $key ];
		}

		$untyped = array(
			'sets'    => null,
			'param'   => null,
			'classes' => array(),
		);

		$this->methodResults[ $key ] = $untyped;

		$classes = $this->subclassIndex->getConcreteClasses( $class );
		if ( null === $classes ) {
			return $untyped;
		}
		$untyped['classes'] = $classes;

		$node = $this->findMethodNode( $class, $method );
		if ( null === $node ) {
			return $this->methodResults[ $key ] = $untyped;
		}

		$sets       = array();
		$param      = null;
		$is_handler = false;
		foreach ( $classes as $context_class ) {
			$context = $this->getContext( $context_class );
			if ( ! array_key_exists( $key, $context['sets'] ) ) {
				// Never passed a request in this class.
				continue;
			}
			if ( null === $context['sets'][ $key ] || ( null !== $param && $param !== $context['params'][ $key ] ) ) {
				return $this->methodResults[ $key ] = $untyped;
			}
			$param = $context['params'][ $key ];
			foreach ( $context['sets'][ $key ] as $arg_set ) {
				if ( ! in_array( $arg_set, $sets, true ) ) {
					$sets[] = $arg_set;
				}
			}
			$is_handler = $is_handler || isset( $this->getRouteSets( $context_class )['sets'][ $key ] );
		}

		if ( array() === $sets || null === $param || ( $node->isPublic() && ! $is_handler ) ) {
			return $this->methodResults[ $key ] = $untyped;
		}

		return $this->methodResults[ $key ] = array(
			'sets'    => $sets,
			'param'   => $param,
			'classes' => $classes,
		);
	}

	/**
	 * Gets the key of a method, by the class that declares it.
	 *
	 * @param ClassReflection $class  Class declaring the method.
	 * @param string          $method Method name.
	 * @return string
	 */
	private static function getMethodKey( ClassReflection $class, string $method ): string {
		return strtolower( $class->getName() . '::' . $method );
	}

	/**
	 * Resolves a method called on a class to its key, as PHP looks it up.
	 *
	 * @param ClassReflection $class  Class the method is looked up from.
	 * @param string          $method Method name.
	 * @return string|null The key, or null when the class has no such method.
	 */
	private static function resolveMethodKey( ClassReflection $class, string $method ): ?string {
		return $class->hasNativeMethod( $method ) ? self::getMethodKey( $class->getNativeMethod( $method )->getDeclaringClass(), $method ) : null;
	}

	/**
	 * Gets the arg sets of the handlers a class registers.
	 *
	 * A method that is the `callback` of a handler is called with a request validated
	 * against the args of that handler. A method that is the `permission_callback` of
	 * a handler is called with a request validated against the args of any handler of
	 * the same route, because rest_send_allow_header() calls the permission callback of
	 * every handler of the route that was matched, to list the methods allowed.
	 *
	 * @param ClassReflection $class Class whose register_routes() runs.
	 * @return array{ sets: array<string, list<ArgSet>|null>, names: array<string, true> }
	 *     The arg sets, keyed by method key, and the lowercased names of methods that a
	 *     route which cannot be read may register.
	 */
	private function getRouteSets( ClassReflection $class ): array {
		$class_key = strtolower( $class->getName() );
		if ( ! isset( $this->routeSets[ $class_key ] ) ) {
			$this->routeSets[ $class_key ] = $this->computeRouteSets( $class );
		}
		return $this->routeSets[ $class_key ];
	}

	/**
	 * Gets what a class passes the methods it can run.
	 *
	 * @phpstan-return ContextResult
	 *
	 * @param ClassReflection $class Concrete class.
	 * @return array
	 */
	private function getContext( ClassReflection $class ): array {
		$class_key = strtolower( $class->getName() );
		if ( ! isset( $this->contexts[ $class_key ] ) ) {
			// Cut off recursion through the handlers of other classes.
			$this->contexts[ $class_key ] = array(
				'sets'   => array(),
				'params' => array(),
			);
			$this->contexts[ $class_key ] = $this->applyInternalCalls( $class, $this->getRouteSets( $class ) );
		}
		return $this->contexts[ $class_key ];
	}

	/**
	 * Computes the arg sets of the handlers a class registers.
	 *
	 * @param ClassReflection $class Class whose register_routes() runs.
	 * @return array{ sets: array<string, list<ArgSet>|null>, names: array<string, true> }
	 */
	private function computeRouteSets( ClassReflection $class ): array {
		if ( ! $class->hasNativeMethod( 'register_routes' ) ) {
			return array(
				'sets'  => array(),
				'names' => array(),
			);
		}

		$this->routes = array();
		$context      = array(
			'this'       => $class,
			'lookup'     => $class,
			'collecting' => true,
		);
		$this->evaluateMethodWithContext( $context, 'register_routes' );
		$routes       = $this->routes;
		$this->routes = array();

		/** @var array<string, list<ArgSet>|null> $sets */
		$sets     = array();
		$poisoned = array();

		foreach ( $routes as $route ) {
			$handled = $this->getRouteHandlers( $class, $route['options'] );
			if ( null === $handled ) {
				// A route that cannot be read could register any of the methods it names.
				foreach ( $route['strings'] as $string ) {
					$poisoned[ strtolower( $string ) ] = true;
				}
				continue;
			}

			$all_arg_sets = array();
			foreach ( $handled as $handler ) {
				$all_arg_sets[] = array(
					'args'       => $handler['args'],
					'url_params' => $route['url_params'],
					'unknown'    => array(),
				);
			}

			foreach ( $handled as $i => $handler ) {
				foreach ( array( 'callback', 'permission_callback' ) as $callback ) {
					$name = $handler[ $callback ];
					$key  = null === $name ? null : self::resolveMethodKey( $class, $name );
					if ( null === $key || ( array_key_exists( $key, $sets ) && null === $sets[ $key ] ) ) {
						continue;
					}
					$arg_sets = 'callback' === $callback ? array( $all_arg_sets[ $i ] ) : $all_arg_sets;
					foreach ( $arg_sets as $arg_set ) {
						$sets[ $key ][] = $arg_set;
					}
				}
			}
		}

		return array(
			'sets'  => $sets,
			'names' => $poisoned,
		);
	}

	/**
	 * Gets the name of the parameter of a method that receives a request it can type.
	 *
	 * That is the first parameter of a handler, or the parameter of a helper that its
	 * callers pass their request to.
	 *
	 * @param ClassReflection $class  Class declaring the method.
	 * @param string          $method Method name.
	 * @return string|null The variable name, without `$`, or null when the method has none.
	 */
	public function getRequestParamName( ClassReflection $class, string $method ): ?string {
		return $this->getMethodResult( $class, $method )['param'];
	}

	/**
	 * Gets what a method writes to a request it receives.
	 *
	 * @param ClassMethod $node     The method.
	 * @param string      $variable The variable holding the request, without `$`.
	 * @return array<string, true>|null The keys written, or null when the request may be
	 *                                  replaced or written in a way that is not followed.
	 */
	public function getRequestWrites( ClassMethod $node, string $variable ): ?array {
		$written = array();

		foreach ( $this->nodeFinder->find( (array) $node->stmts, static fn ( Node $node ): bool => $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef ) as $assign ) {
			/** @var Assign|AssignOp|AssignRef $assign */
			$target = $assign->var;
			if ( $target instanceof Variable && $target->name === $variable ) {
				return null;
			}
			if ( $target instanceof ArrayDimFetch && $target->var instanceof Variable && $target->var->name === $variable ) {
				if ( ! $target->dim instanceof Node\Scalar\String_ ) {
					return null;
				}
				$written[ $target->dim->value ] = true;
			}
		}

		foreach ( $this->nodeFinder->findInstanceOf( (array) $node->stmts, Unset_::class ) as $unset ) {
			foreach ( $unset->vars as $var ) {
				if ( $var instanceof ArrayDimFetch && $var->var instanceof Variable && $var->var->name === $variable ) {
					if ( ! $var->dim instanceof Node\Scalar\String_ ) {
						return null;
					}
					$written[ $var->dim->value ] = true;
				}
			}
		}

		foreach ( $this->nodeFinder->findInstanceOf( (array) $node->stmts, MethodCall::class ) as $call ) {
			if ( ! $call->var instanceof Variable || $call->var->name !== $variable || ! $call->name instanceof Identifier ) {
				continue;
			}
			$name = $call->name->toLowerString();
			if ( in_array( $name, array( 'set_param', 'offsetset', 'offsetunset' ), true ) ) {
				$args = $call->getArgs();
				if ( ! isset( $args[0] ) || ! $args[0]->value instanceof Node\Scalar\String_ ) {
					return null;
				}
				$written[ $args[0]->value->value ] = true;
			} elseif ( 0 === strpos( $name, 'set_' ) || 'remove_header' === $name ) {
				// Such as set_query_params() or set_body_params(), which replace any parameter.
				return null;
			}
		}

		return $written;
	}

	/**
	 * Adds the arg sets that the methods an instance of a class runs get from the methods that call them with their request.
	 *
	 * The methods are those the class declares and those it inherits, as well as
	 * those it overrides, which it can still call through `parent::`. Each is keyed by
	 * the class declaring it, and a call is resolved as PHP resolves it: on `$this`
	 * or `static` from this class, on `self` from the class whose code makes the
	 * call, and on `parent` from that class's parent.
	 *
	 * A handler can pass its request on to another handler: WP_REST_Users_Controller::update_current_item()
	 * does so to update_item(), which then also sees the args of the route for the
	 * current user, which lacks the `id` of the route update_item() is registered on.
	 * A subclass can do so to the handler of its parent, as WP_REST_Font_Faces_Controller
	 * does with parent::create_item().
	 *
	 * A handler can also pass its request on to a helper, such as prepare_item_for_database().
	 * A helper is typed for the requests of its callers, but only when every call to
	 * it is known: it must not be named in a string in the class or its ancestors,
	 * which may make it a callback, such as a `sanitize_callback` called with a request
	 * not yet sanitized. A public method is followed only when it is a handler in
	 * some class, since any code could call one that is not. Each call must pass the
	 * caller's request at the same position, and not from within a closure. A
	 * parameter the caller writes to the request, anywhere in the caller, is not known
	 * to the callee, and a caller that may replace the request leaves the callee untyped.
	 *
	 * @phpstan-return ContextResult
	 *
	 * @param ClassReflection                                                          $class  Concrete class.
	 * @param array{ sets: array<string, list<ArgSet>|null>, names: array<string, true> } $routes The handlers the class registers.
	 * @return array The arg sets of the handlers and helpers, and their request variables, keyed by method key.
	 */
	private function applyInternalCalls( ClassReflection $class, array $routes ): array {
		$sets = $routes['sets'];

		// Every method an instance of the class can run, keyed by method key.
		$methods       = array();
		$method_class  = array();
		$classes       = array_merge( array( $class ), $class->getParents() );
		$class_nodes   = array();
		foreach ( $classes as $declaring ) {
			$class_node = $this->findClassNode( $declaring );
			if ( null === $class_node ) {
				continue;
			}
			$class_nodes[] = $class_node;
			foreach ( $class_node->getMethods() as $method ) {
				$key                  = self::getMethodKey( $declaring, $method->name->toString() );
				$methods[ $key ]      = $method;
				$method_class[ $key ] = $declaring;
			}
		}

		// The methods known to receive a request, by the name of its variable. A handler receives it first.
		$request_vars = array();
		foreach ( array_keys( $sets ) as $handler ) {
			$param = isset( $methods[ $handler ] ) ? ( $methods[ $handler ]->params[0] ?? null ) : null;
			if ( null !== $param && $param->var instanceof Variable && is_string( $param->var->name ) && ! $param->byRef && ! $param->variadic ) {
				$request_vars[ $handler ] = $param->var->name;
			} else {
				$sets[ $handler ] = null;
			}
		}

		$calls      = $this->findInternalCalls( $class, $methods, $method_class );
		$poisoned   = $this->findUntrackableMethods( $class_nodes, $methods, $routes['names'] );
		$candidates = array();
		foreach ( $methods as $key => $method ) {
			if ( array_key_exists( $key, $sets ) || isset( $poisoned[ $key ] ) ) {
				continue;
			}
			if ( $method->isPublic() && ! $this->isHandlerAnywhere( $method_class[ $key ], $method->name->toString() ) ) {
				continue;
			}
			$candidates[ $key ] = true;
		}
		foreach ( array_keys( $poisoned ) as $key ) {
			if ( array_key_exists( $key, $sets ) ) {
				$sets[ $key ] = null;
			}
		}

		// Find the helpers every call to which passes a request at the same position, until no more are found.
		$positions = array();
		do {
			$changed = false;
			foreach ( array_keys( $candidates ) as $helper ) {
				$position = $this->getRequestPosition( $helper, $calls, $request_vars, $candidates );
				if ( false === $position ) {
					// Never typed.
					unset( $candidates[ $helper ] );
					$changed = true;
					continue;
				}
				if ( null === $position ) {
					// Not known until a caller is.
					continue;
				}
				$param = $methods[ $helper ]->params[ $position ] ?? null;
				unset( $candidates[ $helper ] );
				$changed = true;
				if ( null === $param || ! $param->var instanceof Variable || ! is_string( $param->var->name ) || $param->byRef || $param->variadic ) {
					continue;
				}
				$request_vars[ $helper ] = $param->var->name;
				$positions[ $helper ]    = $position;
				$sets[ $helper ]         = array();
			}
		} while ( $changed );

		// A call to a handler must pass the caller's request first, as the REST server does.
		foreach ( $calls as $call ) {
			if ( array_key_exists( $call['callee'], $sets ) && ! isset( $positions[ $call['callee'] ] ) ) {
				$positions[ $call['callee'] ] = 0;
			}
		}

		// Propagate the arg sets from each caller to each callee, until nothing changes.
		$writes = array();
		do {
			$changed = false;
			foreach ( $calls as $call ) {
				$caller = $call['caller'];
				$callee = $call['callee'];
				if ( ! array_key_exists( $callee, $sets ) || null === $sets[ $callee ] ) {
					continue;
				}

				if ( ! array_key_exists( $caller, $writes ) ) {
					$writes[ $caller ] = isset( $request_vars[ $caller ] ) ? $this->getRequestWrites( $methods[ $caller ], $request_vars[ $caller ] ) : null;
				}

				$passes_request = ! $call['in_closure']
					&& isset( $request_vars[ $caller ], $positions[ $callee ] )
					&& $request_vars[ $caller ] === ( $call['variables'][ $positions[ $callee ] ] ?? null );

				// A request the caller may have replaced, or one it did not receive, is not known.
				if ( ! $passes_request || null === $writes[ $caller ] || ! array_key_exists( $caller, $sets ) || null === $sets[ $caller ] ) {
					$sets[ $callee ] = null;
					$changed         = true;
					continue;
				}

				// The parameters the caller writes before passing the request on are not known to the callee.
				foreach ( $sets[ $caller ] as $arg_set ) {
					$arg_set['unknown'] += $writes[ $caller ];
					ksort( $arg_set['unknown'] );
					if ( ! in_array( $arg_set, $sets[ $callee ], true ) ) {
						$sets[ $callee ][] = $arg_set;
						$changed           = true;
					}
				}
			}
		} while ( $changed );

		$params = array();
		foreach ( $request_vars as $method => $variable ) {
			if ( isset( $sets[ $method ] ) && array() !== $sets[ $method ] ) {
				$params[ $method ] = $variable;
			} else {
				$sets[ $method ] = null;
			}
		}

		return array(
			'sets'   => $sets,
			'params' => $params,
		);
	}

	/**
	 * Determines whether a method is a handler in any class that can run it.
	 *
	 * @param ClassReflection $class  Class declaring the method.
	 * @param string          $method Method name.
	 * @return bool
	 */
	private function isHandlerAnywhere( ClassReflection $class, string $method ): bool {
		$classes = $this->subclassIndex->getConcreteClasses( $class );
		$key     = self::getMethodKey( $class, $method );
		foreach ( $classes ?? array() as $context_class ) {
			if ( isset( $this->getRouteSets( $context_class )['sets'][ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Finds the calls that the methods an instance of a class runs make to each other.
	 *
	 * @param ClassReflection                $class        Concrete class.
	 * @param array<string, ClassMethod>     $methods      Methods, keyed by method key.
	 * @param array<string, ClassReflection> $method_class Classes declaring the methods, keyed by method key.
	 * @return list<Call> The calls, with the name of the variable passed at each position, if one is.
	 */
	private function findInternalCalls( ClassReflection $class, array $methods, array $method_class ): array {
		$calls = array();
		foreach ( $methods as $caller => $method ) {
			$in_closure = array();
			foreach ( $this->nodeFinder->find( (array) $method->stmts, static fn ( Node $node ): bool => $node instanceof Closure || $node instanceof Expr\ArrowFunction ) as $closure ) {
				foreach ( $this->nodeFinder->findInstanceOf( array( $closure ), Expr\CallLike::class ) as $call ) {
					$in_closure[ spl_object_id( $call ) ] = true;
				}
			}

			foreach ( $this->nodeFinder->find( (array) $method->stmts, static fn ( Node $node ): bool => $node instanceof MethodCall || $node instanceof StaticCall ) as $call ) {
				/** @var MethodCall|StaticCall $call */
				if ( ! $call->name instanceof Identifier ) {
					continue;
				}
				if ( $call instanceof MethodCall ) {
					if ( ! $call->var instanceof Variable || 'this' !== $call->var->name ) {
						continue;
					}
					$lookup = $class;
				} else {
					$scope = $call->class instanceof Name ? $call->class->toLowerString() : '';
					if ( 'static' === $scope ) {
						$lookup = $class;
					} elseif ( 'self' === $scope ) {
						$lookup = $method_class[ $caller ];
					} elseif ( 'parent' === $scope ) {
						$lookup = $method_class[ $caller ]->getParentClass();
					} else {
						continue;
					}
					if ( null === $lookup ) {
						continue;
					}
				}
				$callee = self::resolveMethodKey( $lookup, $call->name->toString() );
				if ( null === $callee || $callee === $caller || ! isset( $methods[ $callee ] ) ) {
					continue;
				}

				$variables = array();
				foreach ( array_values( $call->getArgs() ) as $i => $arg ) {
					if ( null !== $arg->name || $arg->unpack ) {
						// The positions are not known.
						$variables = array( -1 => null );
						break;
					}
					$variables[ $i ] = $arg->value instanceof Variable && is_string( $arg->value->name ) ? $arg->value->name : null;
				}

				$calls[] = array(
					'caller'     => $caller,
					'callee'     => $callee,
					'variables'  => $variables,
					'in_closure' => isset( $in_closure[ spl_object_id( $call ) ] ),
				);
			}
		}
		return $calls;
	}

	/**
	 * Finds the methods an instance of a class runs that may be called in ways that are not followed.
	 *
	 * Those are the methods named in a string anywhere in the class or its ancestors,
	 * as a callback is, other than in a register_routes(), where naming a handler is
	 * what registers it, and the methods a route that cannot be read may register.
	 * When the class or an ancestor calls a method by a name that is not a literal,
	 * as `$this->$name()` or a callback of `array( $this, $name )` does, that is all of them.
	 *
	 * @param list<ClassLike>            $class_nodes Nodes of the class and its ancestors.
	 * @param array<string, ClassMethod> $methods     Methods, keyed by method key.
	 * @param array<string, true>        $names       Lowercased names of methods a route that cannot be read may register.
	 * @return array<string, true> Method keys.
	 */
	private function findUntrackableMethods( array $class_nodes, array $methods, array $names ): array {
		$all = array_fill_keys( array_keys( $methods ), true );

		$in_routes = array();
		$anywhere  = array();
		foreach ( $class_nodes as $class_node ) {
			foreach ( $this->nodeFinder->findInstanceOf( array( $class_node ), Node\Scalar\String_::class ) as $string ) {
				$name              = strtolower( $string->value );
				$anywhere[ $name ] = ( $anywhere[ $name ] ?? 0 ) + 1;
			}

			$register_routes = $class_node->getMethod( 'register_routes' );
			if ( null !== $register_routes ) {
				foreach ( $this->nodeFinder->findInstanceOf( (array) $register_routes->stmts, Node\Scalar\String_::class ) as $string ) {
					$name               = strtolower( $string->value );
					$in_routes[ $name ] = ( $in_routes[ $name ] ?? 0 ) + 1;
				}
			}

			foreach ( $this->nodeFinder->findInstanceOf( array( $class_node ), Array_::class ) as $array ) {
				// A callback such as array( $this, $method ), whose name is not known.
				$items = $array->items;
				if (
					2 === count( $items )
					&& $items[0]->value instanceof Variable && 'this' === $items[0]->value->name
					&& ! $items[1]->value instanceof Node\Scalar\String_
				) {
					return $all;
				}
			}

			foreach ( $this->nodeFinder->find( array( $class_node ), static fn ( Node $node ): bool => $node instanceof MethodCall || $node instanceof StaticCall ) as $call ) {
				/** @var MethodCall|StaticCall $call */
				if ( ! $call->name instanceof Identifier && ( $call instanceof StaticCall || ( $call->var instanceof Variable && 'this' === $call->var->name ) ) ) {
					// A dynamic call on `$this`, or a static one, may call any method.
					return $all;
				}
			}
		}

		$untrackable = array();
		foreach ( $methods as $key => $method ) {
			$name = $method->name->toLowerString();
			if ( isset( $names[ $name ] ) || ( $anywhere[ $name ] ?? 0 ) > ( $in_routes[ $name ] ?? 0 ) ) {
				$untrackable[ $key ] = true;
			}
		}

		return $untrackable;
	}

	/**
	 * Gets the position at which every call to a helper passes the caller's request.
	 *
	 * @param string                                                                                          $helper       Lowercased name of the helper.
	 * @param list<array{ caller: string, callee: string, variables: array<int, string|null>, in_closure: bool }> $calls        Calls within the class.
	 * @param array<string, string>                                                                           $request_vars Request variables of the methods known to receive one.
	 * @param array<string, true>                                                                             $candidates   Helpers not decided yet.
	 * @return int|false|null The position, false when the helper is never typed, or null
	 *                        when that depends on a caller not decided yet.
	 */
	private function getRequestPosition( string $helper, array $calls, array $request_vars, array $candidates ) {
		$position = null;
		$pending  = false;
		$found    = false;

		foreach ( $calls as $call ) {
			if ( $call['callee'] !== $helper ) {
				continue;
			}
			$found  = true;
			$caller = $call['caller'];
			if ( $call['in_closure'] ) {
				return false;
			}
			if ( ! isset( $request_vars[ $caller ] ) ) {
				if ( isset( $candidates[ $caller ] ) ) {
					$pending = true;
					continue;
				}
				return false;
			}

			$at = array_keys( $call['variables'], $request_vars[ $caller ], true );
			if ( 1 !== count( $at ) || ( null !== $position && $position !== $at[0] ) ) {
				return false;
			}
			$position = $at[0];
		}

		if ( ! $found ) {
			return false;
		}
		return $pending ? null : $position;
	}

	/**
	 * Reads the handlers of a route.
	 *
	 * @param ClassReflection $class   Class registering the route.
	 * @param Type            $options The third argument of register_rest_route().
	 * @return list<array{ callback: string|null, permission_callback: string|null, args: Type }>|null
	 *     The handlers, with their callbacks as lowercased method names of the class, or
	 *     null when the route cannot be read.
	 */
	private function getRouteHandlers( ClassReflection $class, Type $options ): ?array {
		$options = self::getConstantArray( $options );
		if ( null === $options ) {
			return null;
		}

		$common_args = self::getOffset( $options, 'args' ) ?? new ConstantArrayType( array(), array() );

		// A route with a single handler can pass the handler itself rather than a list of them.
		$handlers = array();
		if ( null !== self::getOffset( $options, 'callback' ) ) {
			$handlers[] = $options;
		} else {
			foreach ( $options->getKeyTypes() as $i => $key ) {
				if ( ! $key->isInteger()->yes() ) {
					continue;
				}
				$handler = self::getConstantArray( $options->getValueTypes()[ $i ] );
				if ( null === $handler ) {
					return null;
				}
				$handlers[] = $handler;
			}
		}

		$result = array();
		foreach ( $handlers as $handler ) {
			$args = self::mergeArrays( $common_args, self::getOffset( $handler, 'args' ) ?? new ConstantArrayType( array(), array() ) );

			$result[] = array(
				'callback'            => $this->getCallbackMethod( $class, self::getOffset( $handler, 'callback' ) ),
				'permission_callback' => $this->getCallbackMethod( $class, self::getOffset( $handler, 'permission_callback' ) ),
				'args'                => $args,
			);
		}

		return $result;
	}

	/**
	 * Gets the method a callback of a handler calls on the controller.
	 *
	 * @param ClassReflection $class    Class registering the route.
	 * @param Type|null       $callback The callback.
	 * @return string|null Lowercased method name, or null when the callback is not a method of the controller.
	 */
	private function getCallbackMethod( ClassReflection $class, ?Type $callback ): ?string {
		$callback = null === $callback ? null : self::getConstantArray( $callback );
		if ( null === $callback ) {
			return null;
		}

		$object = self::getOffset( $callback, 0 );
		$method = self::getOffset( $callback, 1 );
		if ( null === $object || null === $method || ! ( new ObjectType( $class->getName() ) )->isSuperTypeOf( $object )->yes() ) {
			return null;
		}

		$names = $method->getConstantStrings();
		return 1 === count( $names ) ? strtolower( $names[0]->getValue() ) : null;
	}

	/**
	 * Gets the type of a parameter from the args of one handler.
	 *
	 * @phpstan-param ArgSet $arg_set
	 *
	 * @param ClassReflection $class   Class registering the handler.
	 * @param array           $arg_set Args of the handler, and the URL parameters its route always sets.
	 * @param string          $param   Parameter name.
	 * @return Type|null The type, or null when it is not known.
	 */
	private function getParamTypeFromArgs( ClassReflection $class, array $arg_set, string $param ): ?Type {
		$args = self::getConstantArray( $arg_set['args'] );
		if ( null === $args || isset( $arg_set['unknown'][ $param ] ) ) {
			return null;
		}

		// A parameter without an arg is neither validated nor sanitized.
		$arg = self::getOffset( $args, $param );
		$arg = null === $arg ? null : self::getConstantArray( $arg );
		if ( null === $arg || self::hasUncertainKeywords( $arg ) ) {
			return null;
		}

		$type = $this->getSanitizedType( $class, $arg );
		if ( null === $type ) {
			return null;
		}

		// WP_REST_Server::match_request_to_handler() only sets a default that isset().
		$default  = self::getOffset( $arg, 'default' );
		$required = self::getOffset( $arg, 'required' );
		$is_set   = ( null !== $default && $default->isNull()->no() )
			|| ( null !== $required && $required->isTrue()->yes() )
			|| isset( $arg_set['url_params'][ $param ] );

		return $is_set ? $type : TypeCombinator::addNull( $type );
	}

	/**
	 * Gets the type of a parameter once its arg has validated and sanitized it.
	 *
	 * @param ClassReflection   $class Class registering the handler.
	 * @param ConstantArrayType $arg   The arg.
	 * @return Type|null The type, or null when it is not known.
	 */
	private function getSanitizedType( ClassReflection $class, ConstantArrayType $arg ): ?Type {
		$sanitize_callback = self::getOffset( $arg, 'sanitize_callback' );

		if ( null === $sanitize_callback ) {
			// WP_REST_Request::sanitize_params() falls back to rest_parse_request_arg() for an arg with a type.
			return null === self::getOffset( $arg, 'type' ) ? null : $this->getSchemaType( $arg );
		}

		$names = $sanitize_callback->getConstantStrings();
		if ( 1 === count( $names ) ) {
			$name = $names[0]->getValue();
			if ( in_array( $name, self::SCHEMA_SANITIZE_CALLBACKS, true ) ) {
				return $this->getSchemaType( $arg );
			}

			// absint() leaves a value that validated as a non-negative integer as it was, cast to int.
			if ( 'absint' === $name && $this->isValidatedAgainstSchema( $arg ) ) {
				$schema_type = $this->getSchemaType( $arg );
				if ( null !== $schema_type && $schema_type->isInteger()->yes() ) {
					return TypeCombinator::intersect( $schema_type, IntegerRangeType::fromInterval( 0, null ) );
				}
			}

			// sanitize_key() leaves a value that validated against an enum of keys as it was.
			if ( 'sanitize_key' === $name && $this->isValidatedAgainstSchema( $arg ) ) {
				$enum = $this->getEnumType( $arg, static fn ( $value ): bool => is_string( $value ) && 1 === preg_match( '/^[a-z0-9_\-]*$/', $value ) );
				if ( null !== $enum ) {
					return $enum;
				}
			}

			if ( $this->reflectionProvider->hasFunction( new Name( $name ), null ) ) {
				$function = $this->reflectionProvider->getFunction( new Name( $name ), null );
				return ParametersAcceptorSelector::combineAcceptors( $function->getVariants() )->getReturnType();
			}

			return null;
		}

		// A method of the controller, as array( $this, 'method' ).
		$method = $this->getCallbackMethod( $class, $sanitize_callback );
		if ( null !== $method && $class->hasNativeMethod( $method ) ) {
			return ParametersAcceptorSelector::combineAcceptors( $class->getNativeMethod( $method )->getVariants() )->getReturnType();
		}

		// Including a sanitize_callback of null, which leaves the value unsanitized.
		return null;
	}

	/**
	 * Determines whether an arg is validated against its schema.
	 *
	 * @param ConstantArrayType $arg The arg.
	 * @return bool
	 */
	private function isValidatedAgainstSchema( ConstantArrayType $arg ): bool {
		$validate_callback = self::getOffset( $arg, 'validate_callback' );
		if ( null === $validate_callback ) {
			return false;
		}
		$names = $validate_callback->getConstantStrings();
		return 1 === count( $names ) && 'rest_validate_request_arg' === $names[0]->getValue();
	}

	/**
	 * Gets the type rest_sanitize_value_from_schema() returns for a value that validated.
	 *
	 * @param ConstantArrayType $schema The schema.
	 * @return Type|null The type, or null when it is not known.
	 */
	private function getSchemaType( ConstantArrayType $schema ): ?Type {
		foreach ( array( 'anyOf', 'oneOf' ) as $keyword ) {
			$sub_schemas = self::getOffset( $schema, $keyword );
			if ( null === $sub_schemas ) {
				continue;
			}
			$sub_schemas = self::getConstantArray( $sub_schemas );
			if ( null === $sub_schemas ) {
				return null;
			}
			$types = array();
			foreach ( $sub_schemas->getValueTypes() as $sub_schema ) {
				$sub_schema = self::getConstantArray( $sub_schema );
				$type       = null === $sub_schema ? null : $this->getSchemaType( $sub_schema );
				if ( null === $type ) {
					return null;
				}
				$types[] = $type;
			}
			return TypeCombinator::union( ...$types );
		}

		$enum = $this->getEnumType( $schema, static fn ( $value ): bool => is_scalar( $value ) || null === $value );
		if ( null !== $enum ) {
			return $enum;
		}

		$type_names = self::getOffset( $schema, 'type' );
		if ( null === $type_names ) {
			return null;
		}

		$names = array();
		foreach ( $type_names->getConstantStrings() as $name ) {
			$names[] = $name->getValue();
		}
		$list = self::getConstantArray( $type_names );
		if ( null !== $list ) {
			foreach ( $list->getValueTypes() as $value ) {
				foreach ( $value->getConstantStrings() as $name ) {
					$names[] = $name->getValue();
				}
			}
		}
		if ( array() === $names ) {
			return null;
		}

		$types = array();
		foreach ( $names as $name ) {
			$type = $this->getSchemaTypeForTypeName( $schema, $name );
			if ( null === $type ) {
				return null;
			}
			$types[] = $type;
		}

		return TypeCombinator::union( ...$types );
	}

	/**
	 * Gets the type rest_sanitize_value_from_schema() returns for one `type` of a schema.
	 *
	 * @param ConstantArrayType $schema The schema.
	 * @param string            $name   The type name.
	 * @return Type|null The type, or null when it is not known.
	 */
	private function getSchemaTypeForTypeName( ConstantArrayType $schema, string $name ): ?Type {
		switch ( $name ) {
			case 'null':
				return new NullType();

			case 'boolean':
				return new BooleanType();

			case 'number':
				return new FloatType();

			case 'string':
				return new StringType();

			case 'integer':
				return $this->getIntegerType( $schema );

			case 'array':
				$items = self::getOffset( $schema, 'items' );
				$items = null === $items ? null : self::getConstantArray( $items );
				$item  = null === $items ? new MixedType() : ( $this->getSchemaType( $items ) ?? new MixedType() );
				// rest_sanitize_array() normalizes the keys with array_values().
				return TypeCombinator::intersect( new ArrayType( new IntegerType(), $item ), new AccessoryArrayListType() );

			case 'object':
				// rest_sanitize_object() turns an object into an array.
				return new ArrayType( new StringType(), new MixedType() );
		}

		return null;
	}

	/**
	 * Gets the type of an integer, narrowed to its minimum and maximum.
	 *
	 * @param ConstantArrayType $schema The schema.
	 * @return Type
	 */
	private function getIntegerType( ConstantArrayType $schema ): Type {
		// A bound that may have several values, from the branches of a conditional, takes the loosest.
		$bounds = array();
		foreach ( array( 'minimum', 'maximum' ) as $keyword ) {
			$bounds[ $keyword ] = null;
			$value              = self::getOffset( $schema, $keyword );
			if ( null === $value || ! $value->isInteger()->yes() ) {
				continue;
			}
			/** @var list<int> $values */
			$values = $value->getConstantScalarValues();
			if ( array() !== $values ) {
				$bounds[ $keyword ] = 'minimum' === $keyword ? min( $values ) : max( $values );
			}
		}

		$min = $bounds['minimum'];
		$max = $bounds['maximum'];

		$exclusive_minimum = self::getOffset( $schema, 'exclusiveMinimum' );
		if ( null !== $min && null !== $exclusive_minimum && $exclusive_minimum->isTrue()->yes() ) {
			++$min;
		}
		$exclusive_maximum = self::getOffset( $schema, 'exclusiveMaximum' );
		if ( null !== $max && null !== $exclusive_maximum && $exclusive_maximum->isTrue()->yes() ) {
			--$max;
		}

		return null === $min && null === $max ? new IntegerType() : IntegerRangeType::fromInterval( $min, $max );
	}

	/**
	 * Gets the union of the values an enum allows.
	 *
	 * @param ConstantArrayType       $schema The schema.
	 * @param callable(mixed): bool   $accept Whether a value of the enum can be typed as itself.
	 * @return Type|null The union, or null when there is no enum or a value is not accepted.
	 */
	private function getEnumType( ConstantArrayType $schema, callable $accept ): ?Type {
		$enum = self::getOffset( $schema, 'enum' );
		$enum = null === $enum ? null : self::getConstantArray( $enum );
		if ( null === $enum || array() === $enum->getValueTypes() ) {
			return null;
		}

		$types = array();
		foreach ( $enum->getValueTypes() as $value ) {
			$scalars = $value->getConstantScalarValues();
			if ( 1 !== count( $scalars ) || ! $accept( $scalars[0] ) ) {
				return null;
			}
			$types[] = $value;
		}

		return TypeCombinator::union( ...$types );
	}

	/**
	 * Builds the args WP_REST_Controller::get_endpoint_args_for_item_schema() returns.
	 *
	 * This mirrors rest_get_endpoint_args_for_schema().
	 *
	 * @param Type   $schema The item schema.
	 * @param string $method The HTTP method(s) of the endpoint.
	 * @return Type The args.
	 */
	private function getEndpointArgsForSchema( Type $schema, string $method ): Type {
		$schema     = self::getConstantArray( $schema );
		$properties = null === $schema ? null : self::getOffset( $schema, 'properties' );
		$properties = null === $properties ? null : self::getConstantArray( $properties );
		if ( null === $properties ) {
			return new MixedType();
		}

		$is_creatable = self::CREATABLE === $method;
		$builder      = ConstantArrayTypeBuilder::createEmpty();

		foreach ( $properties->getKeyTypes() as $i => $key ) {
			$property = self::getConstantArray( $properties->getValueTypes()[ $i ] );
			if ( null === $property || $properties->isOptionalKey( $i ) || self::hasUncertainKeywords( $property ) ) {
				// What the arg is, or even whether there is one, is not known.
				$builder->setOffsetValueType( $key, new MixedType() );
				continue;
			}

			$readonly = self::getOffset( $property, 'readonly' );
			if ( null !== $readonly && $readonly->isTrue()->yes() ) {
				continue;
			}
			if ( null !== $readonly && ! $readonly->isFalse()->yes() ) {
				$builder->setOffsetValueType( $key, new MixedType() );
				continue;
			}

			$arg = ConstantArrayTypeBuilder::createEmpty();
			$arg->setOffsetValueType( new ConstantStringType( 'validate_callback' ), new ConstantStringType( 'rest_validate_request_arg' ) );
			$arg->setOffsetValueType( new ConstantStringType( 'sanitize_callback' ), new ConstantStringType( 'rest_sanitize_request_arg' ) );

			foreach ( $property->getKeyTypes() as $j => $keyword ) {
				$keyword_names = $keyword->getConstantStrings();
				$keyword_name  = 1 === count( $keyword_names ) ? $keyword_names[0]->getValue() : null;
				if ( null === $keyword_name ) {
					continue;
				}
				if ( 'default' === $keyword_name || 'required' === $keyword_name ) {
					if ( $is_creatable ) {
						$arg->setOffsetValueType( $keyword, $property->getValueTypes()[ $j ] );
					}
				} elseif ( in_array( $keyword_name, self::SCHEMA_KEYWORDS, true ) ) {
					$arg->setOffsetValueType( $keyword, $property->getValueTypes()[ $j ] );
				}
			}

			$arg_options = self::getOffset( $property, 'arg_options' );
			if ( null !== $arg_options ) {
				$arg_options = self::getConstantArray( $arg_options );
				if ( null === $arg_options ) {
					$builder->setOffsetValueType( $key, new MixedType() );
					continue;
				}
				foreach ( $arg_options->getKeyTypes() as $j => $option ) {
					$option_names = $option->getConstantStrings();
					$option_name  = 1 === count( $option_names ) ? $option_names[0]->getValue() : null;
					// Only use required / default from arg_options on CREATABLE endpoints.
					if ( ! $is_creatable && in_array( $option_name, array( 'required', 'default' ), true ) ) {
						continue;
					}
					$arg->setOffsetValueType( $option, $arg_options->getValueTypes()[ $j ] );
				}
			}

			$builder->setOffsetValueType( $key, $arg->getArray() );
		}

		return $builder->getArray();
	}

	/**
	 * Builds the args WP_REST_Controller::get_context_param() returns.
	 *
	 * @param Type $schema The item schema.
	 * @param Type $args   The args passed in.
	 * @return Type The context param.
	 */
	private function getContextParam( Type $schema, Type $args ): Type {
		$param = ConstantArrayTypeBuilder::createEmpty();
		$param->setOffsetValueType( new ConstantStringType( 'type' ), new ConstantStringType( 'string' ) );
		$param->setOffsetValueType( new ConstantStringType( 'sanitize_callback' ), new ConstantStringType( 'sanitize_key' ) );
		$param->setOffsetValueType( new ConstantStringType( 'validate_callback' ), new ConstantStringType( 'rest_validate_request_arg' ) );

		$schema     = self::getConstantArray( $schema );
		$properties = null === $schema ? null : self::getOffset( $schema, 'properties' );
		$properties = null === $properties ? null : self::getConstantArray( $properties );
		if ( null === $properties ) {
			return new MixedType();
		}

		// A property that is only maybe registered still adds its contexts, which only widens the enum.
		$contexts = array();
		foreach ( $properties->getValueTypes() as $property ) {
			$property = self::getConstantArray( $property );
			if ( null === $property ) {
				// The enum cannot be known, so it is left out, which only widens the type.
				$contexts = null;
				break;
			}

			$context_key = new ConstantStringType( 'context' );
			if ( $property->hasOffsetValueType( $context_key )->no() ) {
				// get_context_param() skips a property with no context.
				continue;
			}

			$context = self::getConstantArray( $property->getOffsetValueType( $context_key ) );
			if ( null === $context ) {
				$contexts = null;
				break;
			}
			foreach ( $context->getValueTypes() as $value ) {
				foreach ( $value->getConstantStrings() as $string ) {
					$contexts[ $string->getValue() ] = $value;
				}
			}
		}

		if ( null !== $contexts && array() !== $contexts ) {
			$enum = ConstantArrayTypeBuilder::createEmpty();
			foreach ( $contexts as $value ) {
				$enum->setOffsetValueType( null, $value );
			}
			$param->setOffsetValueType( new ConstantStringType( 'enum' ), $enum->getArray() );
		}

		return self::mergeArrays( $param->getArray(), $args );
	}

	/**
	 * Evaluates what a method returns, called on an instance of a class.
	 *
	 * @param ClassReflection $this_class Class of `$this`.
	 * @param ClassReflection $lookup     Class to look the method up from.
	 * @param string          $method     Method name.
	 * @return Type
	 */
	private function evaluateMethod( ClassReflection $this_class, ClassReflection $lookup, string $method ): Type {
		$context = array(
			'this'   => $this_class,
			'lookup' => $lookup,
			'collecting' => false,
		);
		return $this->evaluateMethodWithContext( $context, $method );
	}

	/**
	 * Evaluates what a method returns, in a context.
	 *
	 * When the context is collecting, the routes the method registers are added to `$routes`.
	 *
	 * @phpstan-impure
	 * @phpstan-param Context $context
	 *
	 * @param array           $context The context, whose `lookup` is the class to look the method up from.
	 * @param string          $method  Method name.
	 * @param list<Type>|null $args    The arguments, or null when they cannot be matched to the parameters.
	 * @return Type
	 */
	private function evaluateMethodWithContext( array $context, string $method, ?array $args = array() ): Type {
		$lookup = $context['lookup'];
		if ( ! $lookup->hasNativeMethod( $method ) ) {
			return new MixedType();
		}

		$declaring = $lookup->getNativeMethod( $method )->getDeclaringClass();

		$builtin = $this->evaluateBuiltinMethod( $context['this'], $declaring, $method, $args );
		if ( null !== $builtin ) {
			return $builtin;
		}

		$node = $this->findMethodNode( $declaring, $method );
		if ( null === $node || null === $node->stmts ) {
			return new MixedType();
		}

		$key = $context['this']->getName() . '|' . $declaring->getName() . '|' . strtolower( $method );
		if ( null === $args ) {
			$key .= '|?';
		} else {
			foreach ( $args as $arg ) {
				$key .= '|' . $arg->describe( VerbosityLevel::cache() );
			}
		}
		if ( ! $context['collecting'] && isset( $this->methodValues[ $key ] ) ) {
			return $this->methodValues[ $key ];
		}
		if ( isset( $this->evaluating[ $key ] ) ) {
			return new MixedType();
		}

		$this->evaluating[ $key ] = true;
		$context['lookup']        = $declaring;
		$env                      = $this->bindParams( $node, $args, $context );
		$value                    = $this->evaluateBlock( $node->stmts, $env, $context ) ?? new MixedType();
		unset( $this->evaluating[ $key ] );

		if ( ! $context['collecting'] ) {
			$this->methodValues[ $key ] = $value;
		}

		return $value;
	}

	/**
	 * Binds the arguments of a call to the parameters of the method called.
	 *
	 * A parameter that is not passed takes its default value. One that is variadic,
	 * by reference, or passed alongside named or unpacked arguments is not known.
	 *
	 * @phpstan-param Context $context
	 * @phpstan-return Env
	 *
	 * @param ClassMethod     $node    The method.
	 * @param list<Type>|null $args    The arguments, or null when they cannot be matched to the parameters.
	 * @param array           $context The context, whose `lookup` declares the method.
	 * @return array The variables of the method body.
	 */
	private function bindParams( ClassMethod $node, ?array $args, array &$context ): array {
		$env = array();
		foreach ( $node->params as $i => $param ) {
			if ( ! $param->var instanceof Variable || ! is_string( $param->var->name ) ) {
				continue;
			}
			$name = '$' . $param->var->name;
			if ( null === $args || $param->variadic || $param->byRef ) {
				$env[ $name ] = new MixedType();
			} elseif ( isset( $args[ $i ] ) ) {
				$env[ $name ] = $args[ $i ];
			} elseif ( null !== $param->default ) {
				$env[ $name ] = $this->evaluateExpr( $param->default, array(), $context );
			} else {
				$env[ $name ] = new MixedType();
			}
		}
		return $env;
	}

	/**
	 * Evaluates the arguments of a call.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param Expr\CallLike $call    The call.
	 * @param array         $env     Variables.
	 * @param array         $context The context.
	 * @return list<Type>|null The arguments, or null when any is named or unpacked.
	 */
	private function evaluateArgs( Expr\CallLike $call, array $env, array &$context ): ?array {
		$args = array();
		foreach ( $call->getArgs() as $arg ) {
			if ( null !== $arg->name || $arg->unpack ) {
				return null;
			}
			$args[] = $this->evaluateExpr( $arg->value, $env, $context );
		}
		return $args;
	}

	/**
	 * Evaluates a method of WP_REST_Controller that is modeled rather than interpreted.
	 *
	 * These read state the interpreter does not follow: the fields registered with
	 * register_rest_field(), and the contexts collected from the schema in a loop.
	 * They apply wherever the method is reached from, whether `$this->` or `parent::`.
	 *
	 * @param ClassReflection $this_class Class of `$this`.
	 * @param ClassReflection $declaring  Class declaring the method called.
	 * @param string          $method     Method name.
	 * @param list<Type>|null $args       The arguments, or null when they are not known.
	 * @return Type|null The value, or null when the method is not modeled.
	 */
	private function evaluateBuiltinMethod( ClassReflection $this_class, ClassReflection $declaring, string $method, ?array $args ): ?Type {
		if ( 'WP_REST_Controller' !== $declaring->getName() ) {
			return null;
		}

		switch ( strtolower( $method ) ) {
			case 'get_context_param':
				if ( null === $args ) {
					return new MixedType();
				}
				return $this->getContextParam( $this->evaluateMethod( $this_class, $this_class, 'get_item_schema' ), $args[0] ?? new ConstantArrayType( array(), array() ) );

			case 'add_additional_fields_schema':
				// Fields registered with register_rest_field() are assumed not to replace those of the controller.
				return $args[0] ?? new MixedType();
		}

		return null;
	}

	/**
	 * Evaluates a block of statements.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param Stmt[] $stmts   Statements.
	 * @param array  $env     Variables, updated with what the block assigns.
	 * @param array  $context The context.
	 * @return Type|null The value the block returns, mixed when it may return something not known,
	 *                   or null when it does not return.
	 */
	private function evaluateBlock( array $stmts, array &$env, array &$context ): ?Type {
		foreach ( $stmts as $stmt ) {
			if ( $stmt instanceof Return_ ) {
				return null === $stmt->expr ? new NullType() : $this->evaluateExpr( $stmt->expr, $env, $context );
			}

			// A conditional whose branch is known, such as on a `$method` bound to a constant, runs only that branch.
			if ( $stmt instanceof If_ ) {
				$branch = $this->getTakenBranch( $stmt, $env, $context );
				if ( null !== $branch ) {
					$returned = $this->evaluateBlock( $branch, $env, $context );
					if ( null !== $returned ) {
						return $returned;
					}
					continue;
				}
			}

			// Otherwise a conditional is followed down each branch, and what the branches assign is joined.
			if ( $stmt instanceof If_ && ! $this->containsReturn( $stmt ) ) {
				$this->forgetAssignments( $stmt->cond, $env, $context );

				$branches = array( $stmt->stmts );
				foreach ( $stmt->elseifs as $elseif ) {
					$this->forgetAssignments( $elseif->cond, $env, $context );
					$branches[] = $elseif->stmts;
				}

				$envs = null === $stmt->else ? array( $env ) : array();
				if ( null !== $stmt->else ) {
					$branches[] = $stmt->else->stmts;
				}

				foreach ( $branches as $branch ) {
					$branch_env = $env;
					$this->evaluateBlock( $branch, $branch_env, $context );
					$envs[] = $branch_env;
				}

				$env = self::joinEnvs( $envs );
				continue;
			}

			if ( $stmt instanceof Expression && $stmt->expr instanceof Assign ) {
				$this->assign( $stmt->expr->var, $this->evaluateExpr( $stmt->expr->expr, $env, $context ), $env, $context );
				continue;
			}

			if ( $stmt instanceof Expression && $stmt->expr instanceof FuncCall && self::isFunction( $stmt->expr, 'register_rest_route' ) ) {
				$this->recordRoute( $stmt->expr, $env, $context );
				continue;
			}

			if ( $stmt instanceof Expression && ( $stmt->expr instanceof StaticCall || $stmt->expr instanceof MethodCall ) && $context['collecting'] ) {
				// Such as parent::register_routes(), which registers routes of its own.
				$this->evaluateExpr( $stmt->expr, $env, $context );
				continue;
			}

			if ( $stmt instanceof Unset_ ) {
				foreach ( $stmt->vars as $var ) {
					$this->assign( $var, null, $env, $context );
				}
				continue;
			}

			if ( self::isSchemaCacheCheck( $stmt ) ) {
				continue;
			}

			// Anything else: routes registered inside it still count, but what it assigns is not known.
			if ( $context['collecting'] ) {
				foreach ( $this->nodeFinder->find( array( $stmt ), static fn ( Node $node ): bool => $node instanceof FuncCall && self::isFunction( $node, 'register_rest_route' ) ) as $call ) {
					/** @var FuncCall $call */
					$this->recordRoute( $call, $env, $context );
				}
			}

			if ( $this->containsReturn( $stmt ) ) {
				return new MixedType();
			}

			$this->forgetAssignments( $stmt, $env, $context );
		}

		return null;
	}

	/**
	 * Gets the branch of a conditional that is known to run.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param If_   $stmt    The conditional.
	 * @param array $env     Variables.
	 * @param array $context The context.
	 * @return Stmt[]|null The statements of the branch, which are none when no branch runs,
	 *                     or null when which one runs is not known.
	 */
	private function getTakenBranch( If_ $stmt, array $env, array &$context ): ?array {
		$branches = array( array( $stmt->cond, $stmt->stmts ) );
		foreach ( $stmt->elseifs as $elseif ) {
			$branches[] = array( $elseif->cond, $elseif->stmts );
		}

		foreach ( $branches as list( $cond, $stmts ) ) {
			// A condition that assigns has an effect that is not followed here.
			if ( array() !== $this->nodeFinder->find( array( $cond ), static fn ( Node $node ): bool => $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef || $node instanceof Expr\CallLike ) ) {
				return null;
			}
			$value = $this->evaluateCondition( $cond, $env, $context );
			if ( null === $value ) {
				return null;
			}
			if ( $value ) {
				return $stmts;
			}
		}

		return null === $stmt->else ? array() : $stmt->else->stmts;
	}

	/**
	 * Evaluates a condition to a boolean, when it is known.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param Expr  $cond    The condition.
	 * @param array $env     Variables.
	 * @param array $context The context.
	 * @return bool|null The value, or null when it is not known.
	 */
	private function evaluateCondition( Expr $cond, array $env, array &$context ): ?bool {
		if ( $cond instanceof BooleanNot ) {
			$value = $this->evaluateCondition( $cond->expr, $env, $context );
			return null === $value ? null : ! $value;
		}

		if ( $cond instanceof Expr\BinaryOp\BooleanAnd || $cond instanceof Expr\BinaryOp\LogicalAnd ) {
			$left  = $this->evaluateCondition( $cond->left, $env, $context );
			$right = $this->evaluateCondition( $cond->right, $env, $context );
			if ( false === $left || false === $right ) {
				return false;
			}
			return true === $left && true === $right ? true : null;
		}

		if ( $cond instanceof Expr\BinaryOp\BooleanOr || $cond instanceof Expr\BinaryOp\LogicalOr ) {
			$left  = $this->evaluateCondition( $cond->left, $env, $context );
			$right = $this->evaluateCondition( $cond->right, $env, $context );
			if ( true === $left || true === $right ) {
				return true;
			}
			return false === $left && false === $right ? false : null;
		}

		if ( $cond instanceof Expr\BinaryOp\Identical || $cond instanceof Expr\BinaryOp\NotIdentical ) {
			$left  = $this->evaluateExpr( $cond->left, $env, $context );
			$right = $this->evaluateExpr( $cond->right, $env, $context );
			if ( ! $left->isConstantScalarValue()->yes() || ! $right->isConstantScalarValue()->yes() ) {
				return null;
			}
			$left_values  = $left->getConstantScalarValues();
			$right_values = $right->getConstantScalarValues();
			if ( 1 !== count( $left_values ) || 1 !== count( $right_values ) ) {
				return null;
			}
			$identical = $left_values[0] === $right_values[0];
			return $cond instanceof Expr\BinaryOp\Identical ? $identical : ! $identical;
		}

		$boolean = $this->evaluateExpr( $cond, $env, $context )->toBoolean();
		if ( $boolean->isTrue()->yes() ) {
			return true;
		}
		return $boolean->isFalse()->yes() ? false : null;
	}

	/**
	 * Determines whether a statement can return from the method, other than from a closure within it.
	 *
	 * @param Node $node Statement.
	 * @return bool
	 */
	private function containsReturn( Node $node ): bool {
		$returns = count( $this->nodeFinder->findInstanceOf( array( $node ), Return_::class ) );
		if ( 0 === $returns ) {
			return false;
		}
		foreach ( $this->nodeFinder->findInstanceOf( array( $node ), Closure::class ) as $closure ) {
			$returns -= count( $this->nodeFinder->findInstanceOf( $closure->stmts, Return_::class ) );
		}
		return $returns > 0;
	}

	/**
	 * Joins the variables of the branches of a conditional.
	 *
	 * @phpstan-param non-empty-list<Env> $envs
	 * @phpstan-return Env
	 *
	 * @param array[] $envs Variables of each branch.
	 * @return array Variables after the conditional.
	 */
	private static function joinEnvs( array $envs ): array {
		$joined = array_shift( $envs );
		foreach ( $envs as $env ) {
			foreach ( array_keys( $joined + $env ) as $key ) {
				// A variable assigned in only some branches may be undefined.
				$joined[ $key ] = isset( $joined[ $key ], $env[ $key ] ) ? self::join( $joined[ $key ], $env[ $key ] ) : new MixedType();
			}
		}
		return $joined;
	}

	/**
	 * Joins two values that a variable or an offset may have.
	 *
	 * Two constant arrays are joined key by key, and a key that only one of them has
	 * becomes optional. Anything that reads the joined array treats an optional key
	 * as possibly absent, so an arg registered in only one branch is not typed.
	 *
	 * @param Type $a A value.
	 * @param Type $b Another value.
	 * @return Type
	 */
	private static function join( Type $a, Type $b ): Type {
		if ( $a->equals( $b ) ) {
			return $a;
		}

		$array_a = self::getConstantArray( $a );
		$array_b = self::getConstantArray( $b );
		if ( null === $array_a || null === $array_b ) {
			return TypeCombinator::union( $a, $b );
		}

		$builder = ConstantArrayTypeBuilder::createEmpty();
		foreach ( array( array( $array_a, $array_b ), array( $array_b, $array_a ) ) as list( $this_array, $other_array ) ) {
			foreach ( $this_array->getKeyTypes() as $i => $key ) {
				$has = $other_array->hasOffsetValueType( $key );
				if ( $this_array === $array_b && ! $has->no() ) {
					// Already joined from the other side.
					continue;
				}
				$value    = $this_array->getValueTypes()[ $i ];
				$optional = $this_array->isOptionalKey( $i ) || ! $has->yes();
				if ( ! $has->no() ) {
					$value = self::join( $value, $other_array->getOffsetValueType( $key ) );
				}
				$builder->setOffsetValueType( $key, $value, $optional );
			}
		}

		return $builder->getArray();
	}

	/**
	 * Determines whether a statement is the check for a schema already built, such as
	 * `if ( $this->schema ) { return $this->add_additional_fields_schema( $this->schema ); }`.
	 *
	 * Its return gives the same value as the rest of the method, so it is skipped.
	 *
	 * @param Stmt $stmt Statement.
	 * @return bool
	 */
	private static function isSchemaCacheCheck( Stmt $stmt ): bool {
		if ( ! $stmt instanceof If_ || array() !== $stmt->elseifs || null !== $stmt->else || 1 !== count( $stmt->stmts ) || ! $stmt->stmts[0] instanceof Return_ ) {
			return false;
		}

		$cond = $stmt->cond;
		if ( $cond instanceof Expr\Isset_ && 1 === count( $cond->vars ) ) {
			$cond = $cond->vars[0];
		}
		if ( $cond instanceof BooleanNot && $cond->expr instanceof Expr\Empty_ ) {
			$cond = $cond->expr->expr;
		}

		return $cond instanceof PropertyFetch
			&& $cond->var instanceof Variable
			&& 'this' === $cond->var->name
			&& $cond->name instanceof Identifier
			&& 'schema' === $cond->name->toString();
	}

	/**
	 * Records a route registered with register_rest_route().
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param FuncCall $call    The call.
	 * @param array    $env     Variables.
	 * @param array    $context The context.
	 */
	private function recordRoute( FuncCall $call, array $env, array &$context ): void {
		if ( ! $context['collecting'] ) {
			return;
		}

		$args    = $call->getArgs();
		$options = isset( $args[2] ) ? $this->evaluateExpr( $args[2]->value, $env, $context ) : new MixedType();

		$strings = array();
		if ( isset( $args[2] ) ) {
			foreach ( $this->nodeFinder->findInstanceOf( array( $args[2]->value ), Node\Scalar\String_::class ) as $string ) {
				$strings[] = $string->value;
			}
		}

		$url_params = isset( $args[1] ) ? self::getRequiredUrlParams( $this->flattenPattern( $args[1]->value, $env, $context ) ) : array();

		$this->routes[] = array(
			'options'    => $options,
			'strings'    => $strings,
			'url_params' => $url_params,
		);
	}

	/**
	 * Flattens the route pattern passed to register_rest_route() into a string.
	 *
	 * What cannot be evaluated, such as `$this->rest_base`, becomes a placeholder
	 * without parentheses, so that the groups around it can still be matched.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param Expr  $expr    The route pattern.
	 * @param array $env     Variables.
	 * @param array $context The context.
	 * @return string
	 */
	private function flattenPattern( Expr $expr, array $env, array &$context ): string {
		if ( $expr instanceof Expr\BinaryOp\Concat ) {
			return $this->flattenPattern( $expr->left, $env, $context ) . $this->flattenPattern( $expr->right, $env, $context );
		}
		if ( $expr instanceof Node\Scalar\InterpolatedString ) {
			$pattern = '';
			foreach ( $expr->parts as $part ) {
				$pattern .= $part instanceof Node\InterpolatedStringPart ? $part->value : $this->flattenPattern( $part, $env, $context );
			}
			return $pattern;
		}
		if ( $expr instanceof FuncCall && self::isFunction( $expr, 'sprintf' ) && array() !== $expr->getArgs() ) {
			$args   = $expr->getArgs();
			$format = $this->flattenPattern( array_shift( $args )->value, $env, $context );
			return (string) preg_replace_callback(
				'/%(%|s)|%[^%s]*[a-zA-Z]/',
				function ( array $matches ) use ( &$args, $env, &$context ): string {
					if ( '%' === ( $matches[1] ?? '' ) ) {
						return '%';
					}
					$arg = array_shift( $args );
					return 's' === ( $matches[1] ?? '' ) && null !== $arg ? $this->flattenPattern( $arg->value, $env, $context ) : 'X';
				},
				$format
			);
		}

		$strings = $this->evaluateExpr( $expr, $env, $context )->getConstantStrings();
		return 1 === count( $strings ) ? $strings[0]->getValue() : 'X';
	}

	/**
	 * Gets the named groups of a route pattern that are set whenever the route matches.
	 *
	 * WP_REST_Server::match_request_to_handler() sets each named group as a URL
	 * parameter, so one that is not optional is always set. A group within an
	 * optional group, or a pattern with an alternation, is not relied on.
	 *
	 * @param string $pattern Route pattern.
	 * @return array<string, true> Names of the groups.
	 */
	private static function getRequiredUrlParams( string $pattern ): array {
		$groups   = array();
		$stack    = array();
		$in_class = false;
		$length   = strlen( $pattern );

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $pattern[ $i ];
			if ( '\\' === $char ) {
				++$i;
				continue;
			}
			if ( $in_class ) {
				$in_class = ']' !== $char;
				continue;
			}
			if ( '[' === $char ) {
				$in_class = true;
			} elseif ( '|' === $char ) {
				return array();
			} elseif ( '(' === $char ) {
				$name    = 1 === preg_match( '/\G\(\?P?<([A-Za-z_]\w*)>/', $pattern, $matches, 0, $i ) ? $matches[1] : null;
				$stack[] = array(
					'start' => $i,
					'name'  => $name,
				);
			} elseif ( ')' === $char && array() !== $stack ) {
				$group             = array_pop( $stack );
				$group['end']      = $i;
				$group['optional'] = $i + 1 < $length && in_array( $pattern[ $i + 1 ], array( '?', '*' ), true );
				$groups[]          = $group;
			}
		}

		$params = array();
		foreach ( $groups as $group ) {
			if ( null === $group['name'] || $group['optional'] ) {
				continue;
			}
			foreach ( $groups as $outer ) {
				if ( $outer['optional'] && $outer['start'] < $group['start'] && $outer['end'] > $group['end'] ) {
					continue 2;
				}
			}
			$params[ $group['name'] ] = true;
		}

		return $params;
	}

	/**
	 * Weakens the variables by what a statement the interpreter does not follow may assign.
	 *
	 * Such a statement is a loop, a switch, or anything else that may run any of its
	 * assignments any number of times, in any order. A plain assignment to a constant
	 * path, such as `$schema['properties']['title'] = array( ... )`, joins the value
	 * assigned with the value there before, so the key becomes optional when it was
	 * not set. The value assigned is evaluated with everything the statement assigns
	 * unknown, since it may read what an earlier run of the statement assigned. Any
	 * other change makes what it changes unknown.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param Node  $stmt    Statement or expression.
	 * @param array $env     Variables.
	 * @param array $context The context.
	 */
	private function forgetAssignments( Node $stmt, array &$env, array &$context ): void {
		$assigns = array();
		$unknown = array();
		foreach ( $this->nodeFinder->find( array( $stmt ), static fn ( Node $node ): bool => $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef ) as $assign ) {
			/** @var Assign|AssignOp|AssignRef $assign */
			if ( $assign instanceof Assign && ! $assign->var instanceof Expr\List_ && ! $assign->var instanceof Array_ ) {
				$assigns[] = $assign;
			}
			$unknown[] = $assign->var;
		}
		foreach ( $this->nodeFinder->findInstanceOf( array( $stmt ), Unset_::class ) as $unset ) {
			foreach ( $unset->vars as $var ) {
				$unknown[] = $var;
			}
		}
		foreach ( $this->nodeFinder->findInstanceOf( array( $stmt ), Foreach_::class ) as $foreach ) {
			$unknown[] = $foreach->valueVar;
			if ( null !== $foreach->keyVar ) {
				$unknown[] = $foreach->keyVar;
			}
			// Iterating by reference can change the array iterated.
			if ( $foreach->byRef ) {
				$unknown[] = $foreach->expr;
			}
		}

		// What the statement may have assigned by the time it assigns a value.
		$inner_env = $env;
		foreach ( $unknown as $target ) {
			$this->assign( $target, new MixedType(), $inner_env, $context, self::ASSIGN_SET );
		}

		// Assignments to a path are joined below; anything else the statement changes becomes unknown.
		$joined = array();
		foreach ( $assigns as $assign ) {
			if ( $assign->var instanceof ArrayDimFetch ) {
				$joined[ spl_object_id( $assign->var ) ] = $assign;
			}
		}
		foreach ( $unknown as $target ) {
			if ( ! isset( $joined[ spl_object_id( $target ) ] ) ) {
				$this->assign( $target, new MixedType(), $env, $context, self::ASSIGN_SET );
			}
		}
		foreach ( $joined as $assign ) {
			$this->assign( $assign->var, $this->evaluateExpr( $assign->expr, $inner_env, $context ), $env, $context, self::ASSIGN_MAYBE );
		}
	}

	/**
	 * Assigns a value to a variable, a property of `$this`, or an offset within one.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @phpstan-param self::ASSIGN_* $mode
	 *
	 * @param Expr      $target  What is assigned to.
	 * @param Type|null $value   The value, or null to unset it.
	 * @param array     $env     Variables.
	 * @param array     $context The context.
	 * @param string    $mode    Whether the value is certainly assigned, or maybe.
	 */
	private function assign( Expr $target, ?Type $value, array &$env, array &$context, string $mode = self::ASSIGN_SET ): void {
		if ( $target instanceof Expr\List_ || $target instanceof Array_ ) {
			// Destructuring assigns each of the variables listed.
			foreach ( $target->items as $item ) {
				if ( null !== $item ) {
					$this->assign( $item->value, new MixedType(), $env, $context );
				}
			}
			return;
		}

		$dims = array();
		while ( $target instanceof ArrayDimFetch ) {
			if ( null === $target->dim ) {
				$dims[] = null;
			} else {
				$dim     = $this->evaluateExpr( $target->dim, $env, $context );
				$dims[] = 1 === count( $dim->getConstantScalarTypes() ) ? $dim : new MixedType();
			}
			$target = $target->var;
		}
		$dims = array_reverse( $dims );

		$root = self::getEnvKey( $target );
		if ( null === $root ) {
			return;
		}

		if ( array() === $dims ) {
			$value        = $value ?? new MixedType();
			$env[ $root ] = self::ASSIGN_MAYBE === $mode && isset( $env[ $root ] ) ? self::join( $env[ $root ], $value ) : $value;
			return;
		}

		$env[ $root ] = self::setPath( $env[ $root ] ?? new MixedType(), $dims, $value, $mode );
	}

	/**
	 * Sets or unsets the value at a path of offsets within an array.
	 *
	 * A value set at an offset that is not constant is assumed to be set at a key
	 * that the array does not have yet, so the array is left as it was. That is how
	 * core adds the properties of a schema for each taxonomy, for example, guarded
	 * by array_key_exists() so as not to replace one.
	 *
	 * @phpstan-param self::ASSIGN_* $mode
	 *
	 * @param Type             $array The array.
	 * @param list<Type|null>  $dims  The offsets, with null for an append.
	 * @param Type|null        $value The value, or null to unset it.
	 * @param string           $mode  Whether the value is certainly assigned, or maybe.
	 * @return Type The array changed, or mixed when it cannot be followed.
	 */
	private static function setPath( Type $array, array $dims, ?Type $value, string $mode ): Type {
		$constant = self::getConstantArray( $array );
		$dim      = array_shift( $dims );
		if ( null === $constant ) {
			return new MixedType();
		}
		if ( null !== $dim && 1 !== count( $dim->getConstantScalarTypes() ) ) {
			return null === $value ? new MixedType() : $array;
		}

		$maybe = self::ASSIGN_MAYBE === $mode;

		if ( array() === $dims ) {
			if ( null === $dim ) {
				// How many times an append may run is not known.
				return $maybe || null === $value ? new MixedType() : $constant->setOffsetValueType( null, $value );
			}
			$has = $constant->hasOffsetValueType( $dim );
			if ( null === $value ) {
				if ( ! $maybe ) {
					return $constant->unsetOffset( $dim );
				}
				$value = $has->no() ? null : $constant->getOffsetValueType( $dim );
				if ( null === $value ) {
					return $constant;
				}
				$builder = ConstantArrayTypeBuilder::createFromConstantArray( $constant );
				$builder->setOffsetValueType( $dim, $value, true );
				return $builder->getArray();
			}
			$builder = ConstantArrayTypeBuilder::createFromConstantArray( $constant );
			if ( $maybe ) {
				$builder->setOffsetValueType( $dim, $has->no() ? $value : self::join( $constant->getOffsetValueType( $dim ), $value ), ! $has->yes() );
			} else {
				$builder->setOffsetValueType( $dim, $value );
			}
			return $builder->getArray();
		}

		if ( null === $dim ) {
			return new MixedType();
		}

		// PHP creates an array at an offset that is not set, so the path is followed from an empty one.
		$has   = $constant->hasOffsetValueType( $dim );
		$empty = new ConstantArrayType( array(), array() );
		if ( $has->yes() ) {
			$child = self::setPath( $constant->getOffsetValueType( $dim ), $dims, $value, $mode );
		} elseif ( $has->no() ) {
			$child = self::setPath( $empty, $dims, $value, $mode );
		} else {
			$child = self::join( self::setPath( $constant->getOffsetValueType( $dim ), $dims, $value, $mode ), self::setPath( $empty, $dims, $value, $mode ) );
		}

		$builder = ConstantArrayTypeBuilder::createFromConstantArray( $constant );
		// Assigning maybe leaves the key unset when it was, and the assignment did not run.
		$builder->setOffsetValueType( $dim, $child, $maybe && ! $has->yes() );
		return $builder->getArray();
	}

	/**
	 * Gets the key under which a variable or a property of `$this` is kept.
	 *
	 * @param Expr $expr Expression.
	 * @return string|null The key, or null when the expression is neither.
	 */
	private static function getEnvKey( Expr $expr ): ?string {
		if ( $expr instanceof Variable && is_string( $expr->name ) ) {
			return '$' . $expr->name;
		}
		if ( $expr instanceof PropertyFetch && $expr->var instanceof Variable && 'this' === $expr->var->name && $expr->name instanceof Identifier ) {
			return '$this->' . $expr->name->toString();
		}
		return null;
	}

	/**
	 * Evaluates an expression.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param Expr  $expr    Expression.
	 * @param array $env     Variables.
	 * @param array $context The context.
	 * @return Type
	 */
	private function evaluateExpr( Expr $expr, array $env, array &$context ): Type {
		if ( $expr instanceof Array_ ) {
			$builder = ConstantArrayTypeBuilder::createEmpty();
			foreach ( $expr->items as $item ) {
				if ( $item->byRef || $item->unpack ) {
					return new MixedType();
				}
				$value = $this->evaluateExpr( $item->value, $env, $context );
				if ( null === $item->key ) {
					$builder->setOffsetValueType( null, $value );
					continue;
				}
				$key = $this->evaluateExpr( $item->key, $env, $context );
				if ( 1 !== count( $key->getConstantScalarTypes() ) ) {
					return new MixedType();
				}
				$builder->setOffsetValueType( $key, $value );
			}
			return $builder->getArray();
		}

		if ( $expr instanceof Variable && 'this' === $expr->name ) {
			return new ObjectType( $context['this']->getName() );
		}

		$env_key = self::getEnvKey( $expr );
		if ( null !== $env_key ) {
			return $env[ $env_key ] ?? new MixedType();
		}

		if ( $expr instanceof ArrayDimFetch && null !== $expr->dim ) {
			$array = $this->evaluateExpr( $expr->var, $env, $context );
			$dim   = $this->evaluateExpr( $expr->dim, $env, $context );
			$array = self::getConstantArray( $array );
			if ( null === $array || ! $array->hasOffsetValueType( $dim )->yes() ) {
				return new MixedType();
			}
			return $array->getOffsetValueType( $dim );
		}

		if ( $expr instanceof StaticCall && $expr->class instanceof Name && $expr->name instanceof Identifier && 'parent' === $expr->class->toLowerString() ) {
			$parent = $context['lookup']->getParentClass();
			if ( null === $parent ) {
				return new MixedType();
			}
			$parent_context           = $context;
			$parent_context['lookup'] = $parent;
			return $this->evaluateMethodWithContext( $parent_context, $expr->name->toString(), $this->evaluateArgs( $expr, $env, $context ) );
		}

		if ( $expr instanceof MethodCall && $expr->var instanceof Variable && 'this' === $expr->var->name && $expr->name instanceof Identifier ) {
			return $this->evaluateThisMethodCall( $expr, $expr->name->toString(), $env, $context );
		}

		if ( $expr instanceof FuncCall && $expr->name instanceof Name ) {
			$args = $expr->getArgs();
			if ( self::isFunction( $expr, 'apply_filters' ) && isset( $args[1] ) ) {
				// Filters are assumed to keep the type of the value they filter.
				return $this->evaluateExpr( $args[1]->value, $env, $context );
			}
			if ( self::isFunction( $expr, 'rest_get_endpoint_args_for_schema' ) && isset( $args[0] ) ) {
				$http_method = isset( $args[1] ) ? $this->evaluateExpr( $args[1]->value, $env, $context )->getConstantStrings() : array( new ConstantStringType( self::CREATABLE ) );
				if ( 1 !== count( $http_method ) || null !== $args[0]->name || $args[0]->unpack ) {
					return new MixedType();
				}
				return $this->getEndpointArgsForSchema( $this->evaluateExpr( $args[0]->value, $env, $context ), $http_method[0]->getValue() );
			}
			if ( self::isFunction( $expr, 'array_merge' ) && array() !== $args ) {
				$merged = $this->evaluateExpr( $args[0]->value, $env, $context );
				foreach ( array_slice( $args, 1 ) as $arg ) {
					$merged = self::mergeArrays( $merged, $this->evaluateExpr( $arg->value, $env, $context ) );
				}
				return $merged;
			}
			return new MixedType();
		}

		return $this->initializerExprTypeResolver->getType( $expr, InitializerExprContext::fromClassReflection( $context['lookup'] ) );
	}

	/**
	 * Evaluates a call of a method on `$this`.
	 *
	 * @phpstan-param Env     $env
	 * @phpstan-param Context $context
	 *
	 * @param MethodCall $call    The call.
	 * @param string     $method  Method name.
	 * @param array      $env     Variables.
	 * @param array      $context The context.
	 * @return Type
	 */
	private function evaluateThisMethodCall( MethodCall $call, string $method, array $env, array &$context ): Type {
		// The method is looked up from the class of `$this`, as PHP does, rather than from where the call is.
		$method_context           = $context;
		$method_context['lookup'] = $context['this'];
		return $this->evaluateMethodWithContext( $method_context, $method, $this->evaluateArgs( $call, $env, $context ) );
	}

	/**
	 * Merges two arrays as array_merge() does, when both are constant.
	 *
	 * @param Type $first  First array.
	 * @param Type $second Second array.
	 * @return Type The merged array, or mixed when either is not constant.
	 */
	private static function mergeArrays( Type $first, Type $second ): Type {
		$first  = self::getConstantArray( $first );
		$second = self::getConstantArray( $second );
		if ( null === $first || null === $second ) {
			return new MixedType();
		}

		$builder = ConstantArrayTypeBuilder::createEmpty();
		foreach ( array( $first, $second ) as $array ) {
			foreach ( $array->getKeyTypes() as $i => $key ) {
				$value = $array->getValueTypes()[ $i ];
				if ( $key->isInteger()->yes() ) {
					if ( $array->isOptionalKey( $i ) ) {
						// Which position it would be renumbered to is not known.
						return new MixedType();
					}
					// array_merge() renumbers integer keys.
					$builder->setOffsetValueType( null, $value );
					continue;
				}

				$merged   = $builder->getArray();
				$existing = self::getConstantArray( $merged );
				if ( $array->isOptionalKey( $i ) && null !== $existing && ! $existing->hasOffsetValueType( $key )->no() ) {
					// The key may override the earlier value, or leave it.
					$builder->setOffsetValueType( $key, self::join( $existing->getOffsetValueType( $key ), $value ), ! $existing->hasOffsetValueType( $key )->yes() );
					continue;
				}
				$builder->setOffsetValueType( $key, $value, $array->isOptionalKey( $i ) );
			}
		}

		return $builder->getArray();
	}

	/**
	 * Determines whether an arg or a schema property has a keyword that may or may not be set.
	 *
	 * Such a keyword comes from joining the branches of a conditional. Whether a
	 * `default` or `required` is set only decides whether the parameter can be null,
	 * and both are read as unset unless they certainly are, so they are allowed. Any
	 * other keyword, such as `type`, `readonly`, or `sanitize_callback`, can change the
	 * type in ways that are not followed.
	 *
	 * @param ConstantArrayType $array Arg or schema property.
	 * @return bool
	 */
	private static function hasUncertainKeywords( ConstantArrayType $array ): bool {
		foreach ( $array->getKeyTypes() as $i => $key ) {
			if ( ! $array->isOptionalKey( $i ) ) {
				continue;
			}
			$names = $key->getConstantStrings();
			if ( 1 !== count( $names ) || ! in_array( $names[0]->getValue(), array( 'default', 'required', 'description', 'title', 'context' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Gets a type as a single constant array.
	 *
	 * @param Type $type Type.
	 * @return ConstantArrayType|null The constant array, or null when the type is not exactly one.
	 */
	private static function getConstantArray( Type $type ): ?ConstantArrayType {
		$arrays = $type->getConstantArrays();
		return 1 === count( $arrays ) && $type->isConstantArray()->yes() ? $arrays[0] : null;
	}

	/**
	 * Gets the value of a key that a constant array certainly has.
	 *
	 * @param ConstantArrayType $array Array.
	 * @param string|int        $key   Key.
	 * @return Type|null The value, or null when the key is absent or optional.
	 */
	private static function getOffset( ConstantArrayType $array, $key ): ?Type {
		$key_type = is_int( $key ) ? new ConstantIntegerType( $key ) : new ConstantStringType( $key );
		return $array->hasOffsetValueType( $key_type )->yes() ? $array->getOffsetValueType( $key_type ) : null;
	}

	/**
	 * Determines whether a call is of a given function.
	 *
	 * @param FuncCall $call     The call.
	 * @param string   $function Function name.
	 * @return bool
	 */
	private static function isFunction( FuncCall $call, string $function ): bool {
		return $call->name instanceof Name && strtolower( $call->name->toString() ) === $function;
	}

	/**
	 * Parses a file, keeping function bodies.
	 *
	 * @param string $file Path.
	 * @return Stmt[]
	 */
	private function parse( string $file ): array {
		if ( ! isset( $this->files[ $file ] ) ) {
			try {
				$this->files[ $file ] = $this->parser->parseFile( $file );
			} catch ( ParserErrorsException $e ) {
				$this->files[ $file ] = array();
			}
		}
		return $this->files[ $file ];
	}
}
