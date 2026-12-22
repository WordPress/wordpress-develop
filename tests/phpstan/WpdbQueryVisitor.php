<?php
/**
 * PHPStan parser node visitor that reconstructs the SQL passed to the `wpdb`
 * query methods, for `WpdbQueryDynamicMethodReturnTypeExtension`.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitorAbstract;

/**
 * Attaches the text of the SQL query passed to `wpdb::get_var()`, `get_row()`,
 * `get_col()`, `get_results()`, and `query()` to the method call node.
 *
 * The type of a query is rarely a constant string, since it almost always
 * interpolates a table name like `$wpdb->posts`, so the query text cannot be
 * read from its type. And a query is often built up in a variable before the
 * call, which a type extension cannot see the statements of. So this visitor
 * reconstructs the text from the syntax tree instead, before analysis:
 *
 * - String literals, interpolation, and concatenation are joined.
 * - A table property on `$wpdb`, like `$wpdb->posts`, becomes the placeholder
 *   `{wpdb:posts}`, so that the query parser knows which table it names.
 * - `$wpdb->get_blog_prefix()` becomes `{wpdb:prefix}`, as `$wpdb->prefix`
 *   does, since the tables of every site have the same columns, so that
 *   `{$wpdb->get_blog_prefix( $blog_id )}posts` is the `posts` table.
 * - `$wpdb->prepare( $query, ... )` is replaced by its query, with the
 *   placeholder `{value}` for each of its placeholders, like `%d` or `%i`, and
 *   `%` for each `%%`. A placeholder `prepare()` leaves unquoted, or which may
 *   be filled with an argument that was not escaped for it, is `{?}` instead.
 * - `sprintf( $format, ... )` is replaced by its format, with the placeholder
 *   `{?}` for each of its conversions, like `%s`, since the text inserted is
 *   neither quoted nor known, and `%` for each `%%`.
 * - In the `wpdb` class itself, `$this` is taken as `$wpdb`, so that its own
 *   queries, like those of `wpdb::update()`, are read too.
 * - A variable is replaced by the value assigned to it by the nearest preceding
 *   `$var = ...;` statement, followed by any `$var .= ...;` statements after it.
 *   The search walks back through the preceding statements, out through the
 *   enclosing blocks, and stops at the enclosing function.
 * - Anything else is replaced by the placeholder `{?}`, for a part whose text
 *   is unknown.
 *
 * The search for a variable's value gives up, making the whole value unknown,
 * when the variable is written in a way that may not be straight-line: by a
 * statement nested in a preceding block, or by an enclosing loop or other block
 * (other than an `if`) which the call is in. A nested statement which only
 * appends to the variable is the exception: since text it appends can only
 * follow what came before, it is taken as an unknown suffix, and the start of
 * the query, which holds its select list, stays known. It is not followed at
 * all where its scope binds it by reference, or declares it `global`, since it
 * may then be written through another variable after its assignment.
 *
 * The text is only used to read the select list and the tables in the query,
 * or the statement it begins with, so an unknown part elsewhere, like in the
 * `WHERE` clause, does no harm. The exception is a clause which may change the
 * columns of the result, like a `UNION`: where the strings of an expression
 * that is not followed, like a ternary, a call, or the arguments of a
 * conversion, or of a statement that a variable is not followed past, hold
 * one, that part is `{!}` instead, and the result is not read.
 *
 * Registered as `phpstan.parser.richParserNodeVisitor` in `base.neon`.
 */
final class WpdbQueryVisitor extends NodeVisitorAbstract {

	/**
	 * Name of the attribute holding the reconstructed query on a method call node.
	 */
	public const ATTRIBUTE = 'wordpressWpdbQuery';

	/**
	 * Placeholder for a part of the query whose text is unknown.
	 */
	public const UNKNOWN = '{?}';

	/**
	 * Placeholder for a part of the query whose text is unknown, but which is seen to hold a clause that may change the
	 * columns of the result, like a `UNION` appended in a branch.
	 */
	public const UNKNOWN_RESULT = '{!}';

	/**
	 * Pattern for a clause which may change the columns of a query's result, when it follows the `FROM` clause: a
	 * `UNION`, `EXCEPT`, or `INTERSECT`, a `WITH ROLLUP`, or an executable comment, which may hold either.
	 */
	private const RESULT_CLAUSE_PATTERN = '/\b(?:UNION|EXCEPT|INTERSECT|ROLLUP)\b|\/\*M?!/i';

	/**
	 * Placeholder for a single value or identifier whose text is unknown, from a placeholder in a prepared query.
	 */
	public const VALUE = '{value}';

	/**
	 * Methods of `wpdb` whose first parameter is a query to reconstruct.
	 */
	public const METHODS = array( 'get_var', 'get_row', 'get_col', 'get_results', 'query' );

	/**
	 * PHP functions with a by-reference parameter which may be given a string, which may replace it.
	 */
	private const BY_REFERENCE_FUNCTIONS = array( 'mb_parse_str', 'parse_str', 'preg_match', 'preg_match_all', 'settype', 'sscanf' );

	/**
	 * Maximum number of variables followed in reconstructing one query.
	 */
	private const MAX_DEPTH = 10;

	/**
	 * Finder for writes to variables.
	 *
	 * @var NodeFinder
	 */
	private NodeFinder $node_finder;

	/**
	 * Names of the parameters of the arrow functions being walked, which shadow the variables outside them.
	 *
	 * @var array<string, true>
	 */
	private array $shadowed = array();

	/**
	 * Function whose scope the node being walked is in, other than an arrow function, or null at the top level.
	 *
	 * @var FunctionLike|null
	 */
	private ?FunctionLike $function = null;

	/**
	 * Whether the node being walked is in the `wpdb` class, in which `$this` is `wpdb`.
	 *
	 * @var bool
	 */
	private bool $in_wpdb = false;

	/**
	 * Whether the node being walked is in a namespace other than the global one.
	 *
	 * @var bool
	 */
	private bool $in_namespace = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->node_finder = new NodeFinder();
	}

	/**
	 * Annotates the query method calls in the file before it is traversed.
	 *
	 * The whole file is walked here rather than node by node, since resolving a
	 * variable needs the statements preceding the call, which a visitor's
	 * `enterNode()` does not have.
	 *
	 * @param array<int, Node> $nodes Top-level nodes about to be traversed.
	 * @return array<int, Node>|null Null, since the nodes are not replaced.
	 */
	public function beforeTraverse( array $nodes ): ?array {
		$this->walk_statements( array_values( $nodes ), array() );
		return null;
	}

	/**
	 * Walks a list of statements.
	 *
	 * @param list<Node>                          $stmts  Statements.
	 * @param list<array{ 0: list<Node>, 1: int }> $frames Positions of the statements enclosing the list, outermost
	 *                                                     first. Each is a statement list and the index in it.
	 */
	private function walk_statements( array $stmts, array $frames ): void {
		foreach ( $stmts as $index => $stmt ) {
			$position   = $frames;
			$position[] = array( $stmts, $index );
			$this->walk_node( $stmt, $position );
		}
	}

	/**
	 * Walks a node, annotating the query method calls in it.
	 *
	 * @param Node                                 $node     Node.
	 * @param list<array{ 0: list<Node>, 1: int }> $position Position of the statement the node is in.
	 */
	private function walk_node( Node $node, array $position ): void {
		$shadowed     = $this->shadowed;
		$in_wpdb      = $this->in_wpdb;
		$in_namespace = $this->in_namespace;
		$function     = $this->function;
		if ( $node instanceof Stmt\Namespace_ ) {
			$this->in_namespace = null !== $node->name;
		}
		if ( $node instanceof ClassLike ) {
			/*
			 * Only `wpdb` itself, in the global namespace, since a subclass, like one in a `db.php` drop-in, may override
			 * its methods. The namespace is tracked here since names are resolved after this has walked the file.
			 */
			$this->in_wpdb = ! $this->in_namespace && $node instanceof Class_ && null !== $node->name && 'wpdb' === $node->name->toLowerString();
		}
		if ( $node instanceof FunctionLike ) {
			/*
			 * An arrow function has no statements of its own, so the variables in it are followed outside it, except
			 * its parameters. Another function starts a new scope, whose variables are followed in it alone.
			 */
			if ( $node instanceof ArrowFunction ) {
				foreach ( $node->getParams() as $param ) {
					if ( $param->var instanceof Variable && is_string( $param->var->name ) ) {
						$this->shadowed[ $param->var->name ] = true;
					}
				}
			} else {
				$this->shadowed = array();
				$this->function = $node;
			}
		}

		foreach ( $node->getSubNodeNames() as $name ) {
			$sub_node = $node->$name;
			if ( is_array( $sub_node ) ) {
				if ( 'stmts' === $name ) {
					// A function's body starts a new scope, so the variables outside it are not followed.
					$stmts = array_values( array_filter( $sub_node, static fn ( $stmt ): bool => $stmt instanceof Node ) );
					$this->walk_statements( $stmts, $node instanceof FunctionLike ? array() : $position );
				} else {
					foreach ( $sub_node as $item ) {
						if ( $item instanceof Node ) {
							$this->walk_node( $item, $position );
						}
					}
				}
			} elseif ( $sub_node instanceof Node ) {
				$this->walk_node( $sub_node, $position );
			}
		}
		$this->shadowed     = $shadowed;
		$this->in_wpdb      = $in_wpdb;
		$this->in_namespace = $in_namespace;
		$this->function     = $function;

		if (
			$node instanceof MethodCall
			&& $node->name instanceof Identifier
			&& in_array( $node->name->toLowerString(), self::METHODS, true )
			&& isset( $node->args[0] )
			&& $node->args[0] instanceof Arg
		) {
			$query = $this->evaluate( $node->args[0]->value, $position, 0 );
			if ( self::UNKNOWN !== $query ) {
				$node->setAttribute( self::ATTRIBUTE, $query );
			}
		}
	}

	/**
	 * Reconstructs the text of a string expression.
	 *
	 * @param Expr                                 $expr     Expression.
	 * @param list<array{ 0: list<Node>, 1: int }> $position Position of the statement the expression is in.
	 * @param int                                  $depth    Number of variables followed so far.
	 * @return string Text, with `{wpdb:<table>}` for a table and `{?}` for each unknown part.
	 */
	private function evaluate( Expr $expr, array $position, int $depth ): string {
		if ( $expr instanceof String_ ) {
			return $expr->value;
		}

		if ( $expr instanceof InterpolatedString ) {
			$text = '';
			foreach ( $expr->parts as $part ) {
				$text .= $part instanceof InterpolatedStringPart ? $part->value : $this->evaluate( $part, $position, $depth );
			}
			return $text;
		}

		if ( $expr instanceof Concat ) {
			return $this->evaluate( $expr->left, $position, $depth ) . $this->evaluate( $expr->right, $position, $depth );
		}

		if ( $expr instanceof PropertyFetch && $this->is_wpdb( $expr->var ) && $expr->name instanceof Identifier ) {
			return '{wpdb:' . $expr->name->toString() . '}';
		}

		// The prefix of a site's tables, which have the same columns whichever site it is.
		if (
			$expr instanceof MethodCall
			&& $this->is_wpdb( $expr->var )
			&& $expr->name instanceof Identifier
			&& 'get_blog_prefix' === $expr->name->toLowerString()
		) {
			return '{wpdb:prefix}';
		}

		if (
			$expr instanceof MethodCall
			&& $this->is_wpdb( $expr->var )
			&& $expr->name instanceof Identifier
			&& 'prepare' === $expr->name->toLowerString()
			&& isset( $expr->args[0] )
			&& $expr->args[0] instanceof Arg
		) {
			/*
			 * Each placeholder is a value, or for `%i` an identifier, which is not known. But a string placeholder that
			 * is numbered or formatted, like `%1$s` or `%5s`, or that follows a `%`, like the `%s` in `%%%s`, is left
			 * unquoted for backward compatibility, so it is text which may be any number of values.
			 *
			 * So is one right after another placeholder, like the `%s` of `%d%s`, other than a number. `prepare()`
			 * finds each placeholder with the character before it, which the one before has already taken, so it
			 * leaves the second in the query for `vsprintf()` to fill in as is. The one after that is found again.
			 *
			 * Before either, `prepare()` strips the quotes around a `'%s'` or `"%s"`, quoting it again itself, so these
			 * are read without them, as in `%d'%s'`, where the `%s` is right after the `%d`.
			 */
			$query    = str_replace( array( "'%s'", '"%s"' ), '%s', $this->evaluate( $expr->args[0]->value, $position, $depth ) );
			$unknown  = $this->get_unknown( array_slice( $expr->args, 1 ) );
			$last_end = -1;
			$skipped  = false;
			return (string) preg_replace_callback(
				// The format is the `$allowed_format` of `prepare()`.
				'/%(?:%|((?:[1-9][0-9]*[$])?[-+0-9]*(?: |0|\'.)?[-+0-9]*(?:\.[0-9]+)?)([dfFsi]))/',
				static function ( array $matches ) use ( $query, $unknown, &$last_end, &$skipped ): string {
					// The format and the type, which a `%%` has neither of.
					if ( ! isset( $matches[1], $matches[2] ) ) {
						return '%';
					}
					$start     = $matches[0][1];
					$is_number = in_array( $matches[2][0], array( 'd', 'f', 'F' ), true );

					/*
					 * After a placeholder that `prepare()` does not find, it escapes and quotes the arguments of those
					 * after it by their order among the ones it found, while `vsprintf()` fills them in by position, so
					 * any but a number may be an argument that is not escaped as it is placed.
					 */
					if ( $start === $last_end || $skipped ) {
						$skipped = $skipped || $start === $last_end;
						return $is_number ? self::VALUE : $unknown;
					}
					$last_end = $start + strlen( $matches[0][0] );

					$is_string = ! $is_number && 'i' !== $matches[2][0];
					if ( $is_string && ( '' !== $matches[1][0] || ( $start > 0 && '%' === $query[ $start - 1 ] ) ) ) {
						return $unknown;
					}
					return self::VALUE;
				},
				$query,
				-1,
				$count,
				PREG_OFFSET_CAPTURE
			);
		}

		if (
			$expr instanceof FuncCall
			&& $expr->name instanceof Name
			&& 'sprintf' === $expr->name->toLowerString()
			&& isset( $expr->args[0] )
			&& $expr->args[0] instanceof Arg
		) {
			/*
			 * Each conversion is text which is not known. Unlike a placeholder of `prepare()`, it is not quoted,
			 * so it may be any number of values, like the list in `IN (%s)`.
			 */
			$unknown = $this->get_unknown( array_slice( $expr->args, 1 ) );
			return (string) preg_replace_callback(
				'/%(?:%|(?:\d+\$)?[-+ 0]*(?:\'.)?[-+ 0]*\d*(?:\.\d+)?[bcdeEfFgGhHosuxX])/',
				static fn ( array $matches ): string => '%%' === $matches[0] ? '%' : $unknown,
				$this->evaluate( $expr->args[0]->value, $position, $depth )
			);
		}

		if (
			$expr instanceof Variable
			&& is_string( $expr->name )
			&& $depth < self::MAX_DEPTH
			// A parameter of an arrow function the call is in, whose value is not assigned by a statement.
			&& ! ( 0 === $depth && isset( $this->shadowed[ $expr->name ] ) )
		) {
			return $this->resolve_variable( $expr->name, $position, $depth + 1 );
		}

		return $this->get_unknown( $expr );
	}

	/**
	 * Reconstructs the value of a variable at a position from the statements preceding it.
	 *
	 * @param string                               $name     Variable name.
	 * @param list<array{ 0: list<Node>, 1: int }> $position Position of the statement reading the variable.
	 * @param int                                  $depth    Number of variables followed so far, including this one.
	 * @return string Text, with `{wpdb:<table>}` for a table and `{?}` for each unknown part.
	 */
	private function resolve_variable( string $name, array $position, int $depth ): string {
		/*
		 * A reference made before the assignment lets the variable be written through another one after it, as in
		 * `$alias = &$query; $query = '...'; $alias = '...';`, so it is not followed where its scope has one at all.
		 */
		if ( isset( $position[0] ) && $this->is_referenced( $position[0][0], $name ) ) {
			return self::UNKNOWN;
		}

		// Text appended to the variable between its assignment and the position.
		$appended = '';

		for ( $level = count( $position ) - 1; $level >= 0; $level-- ) {
			list( $stmts, $index ) = $position[ $level ];

			$enclosing = $stmts[ $index ] ?? null;
			if ( null !== $enclosing && $this->may_write_before( $enclosing, $name, count( $position ) - 1 === $level ) ) {
				return $this->get_unknown( $enclosing );
			}

			for ( $i = $index - 1; $i >= 0; $i-- ) {
				$stmt = $stmts[ $i ];

				$stmt_position   = array_slice( $position, 0, $level );
				$stmt_position[] = array( $stmts, $i );

				if ( $stmt instanceof Stmt\Expression && $this->is_variable( $stmt->expr instanceof Assign ? $stmt->expr->var : null, $name ) ) {
					/** @var Assign $assign */
					$assign = $stmt->expr;
					return $this->evaluate( $assign->expr, $stmt_position, $depth ) . $appended;
				}

				if ( $stmt instanceof Stmt\Expression && $stmt->expr instanceof AssignOp\Concat && $this->is_variable( $stmt->expr->var, $name ) ) {
					$appended = $this->evaluate( $stmt->expr->expr, $stmt_position, $depth ) . $appended;
					continue;
				}

				if ( $this->writes_variable( $stmt, $name, true ) ) {
					// Something other than an append, which may replace the value.
					return $this->get_unknown( $stmt );
				}

				if ( $this->writes_variable( $stmt, $name, false ) ) {
					// A nested append, which may or may not have run.
					$appended = $this->get_unknown( $stmt ) . $appended;
				}
			}
		}

		// The variable is not assigned in the function, so it is a parameter, global or the like.
		return self::UNKNOWN;
	}

	/**
	 * Gets the placeholder for text which is not followed: the value of a variable through a statement that writes to
	 * it, an expression like a ternary or a call, or the arguments filling a conversion of `sprintf()`.
	 *
	 * Unknown text after the `FROM` clause is taken not to change the columns of the result, since it is nearly always a
	 * condition, or an order or limit. But where the strings in the nodes hold a clause which may, like the `UNION` of
	 * `if ( $all ) { $query .= " UNION SELECT ..."; }` or of `$all ? " UNION SELECT ..." : ''`, that has been seen,
	 * and the result is unknown instead.
	 *
	 * @param Node|Node[] $nodes Statement which writes to the variable, expression, or arguments.
	 * @return string `{!}` if the strings of the nodes hold a clause which may change the columns of the result, or
	 *                else `{?}`.
	 */
	private function get_unknown( $nodes ): string {
		$found = $this->node_finder->findFirst(
			$nodes,
			static function ( Node $node ): bool {
				return ( $node instanceof String_ || $node instanceof InterpolatedStringPart ) && 1 === preg_match( self::RESULT_CLAUSE_PATTERN, $node->value );
			}
		);
		return null !== $found ? self::UNKNOWN_RESULT : self::UNKNOWN;
	}

	/**
	 * Determines whether a statement the position is in may write to a variable before the position.
	 *
	 * A statement at an outer level is a block the position is in. A write to the variable anywhere in a loop may have
	 * run before the position, in an earlier iteration, and likewise in the try block for a position in a catch block,
	 * and so on. The exception is an `if`: of its branches, only the one the position is in has run, after the
	 * conditions.
	 *
	 * The innermost statement is the one the position is in directly. Any write to the variable in it is taken to
	 * have run before the position, since the order in which the parts of a statement run is not followed here, and a
	 * loop's body may have run in an earlier iteration. The exceptions are the branches of an `if`, which run after
	 * its conditions, and an assignment to the variable, which is made after the value being assigned.
	 *
	 * @param Node   $stmt      Statement.
	 * @param string $name      Variable name.
	 * @param bool   $innermost Whether the statement is the innermost one.
	 * @return bool
	 */
	private function may_write_before( Node $stmt, string $name, bool $innermost ): bool {
		if ( $stmt instanceof Stmt\If_ ) {
			$conditions = array( $stmt->cond );
			foreach ( $stmt->elseifs as $elseif ) {
				$conditions[] = $elseif->cond;
			}
			foreach ( $conditions as $condition ) {
				if ( $this->writes_variable( $condition, $name, false ) ) {
					return true;
				}
			}
			return false;
		}

		$is_loop = $stmt instanceof Stmt\While_ || $stmt instanceof Stmt\Do_ || $stmt instanceof Stmt\For_ || $stmt instanceof Stmt\Foreach_;
		if (
			$innermost
			&& ! $is_loop
			&& $stmt instanceof Stmt\Expression
			&& ( $stmt->expr instanceof Assign || $stmt->expr instanceof AssignOp )
			&& $this->is_variable( $stmt->expr->var, $name )
		) {
			// An assignment to the variable is made after its value, which the position is in, is evaluated.
			return $this->writes_variable( $stmt->expr->expr, $name, false );
		}
		return $this->writes_variable( $stmt, $name, false );
	}

	/**
	 * Determines whether a node may write to a variable.
	 *
	 * Besides assignments, a write may be made through a reference to the variable, a variable variable, `extract()`,
	 * `eval()`, an included file, or a by-reference argument of one of `BY_REFERENCE_FUNCTIONS`. A by-reference
	 * argument of any other function is not detected, since which parameters are by reference is not known before
	 * analysis.
	 *
	 * @param Node   $node            Node to search.
	 * @param string $name            Variable name.
	 * @param bool   $ignore_appends  Whether to ignore writes with `.=`.
	 * @return bool
	 */
	private function writes_variable( Node $node, string $name, bool $ignore_appends ): bool {
		$found = $this->node_finder->findFirst(
			$node,
			function ( Node $node ) use ( $name, $ignore_appends ): bool {
				if ( $node instanceof Assign ) {
					return $this->contains_variable( $node->var, $name );
				}
				// A reference to the variable, on either side, lets it be written through the other.
				if ( $node instanceof AssignRef ) {
					return $this->contains_variable( $node->var, $name ) || $this->contains_variable( $node->expr, $name );
				}
				if ( $node instanceof ClosureUse ) {
					return $node->byRef && $this->is_variable( $node->var, $name );
				}
				// A variable variable, an included file, or evaluated code may write to any variable.
				if ( ( $node instanceof Variable && ! is_string( $node->name ) ) || $node instanceof Include_ || $node instanceof Eval_ ) {
					return true;
				}
				if ( $node instanceof FuncCall && $node->name instanceof Name ) {
					$function = $node->name->toLowerString();
					if ( 'extract' === $function ) {
						return true;
					}
					if ( in_array( $function, self::BY_REFERENCE_FUNCTIONS, true ) ) {
						foreach ( $node->getArgs() as $arg ) {
							if ( $this->is_variable( $arg->value, $name ) ) {
								return true;
							}
						}
					}
				}
				if ( $node instanceof AssignOp ) {
					return ! ( $ignore_appends && $node instanceof AssignOp\Concat ) && $this->contains_variable( $node->var, $name );
				}
				if ( $node instanceof Stmt\Foreach_ ) {
					return $this->contains_variable( $node->valueVar, $name ) || ( null !== $node->keyVar && $this->contains_variable( $node->keyVar, $name ) );
				}
				if ( $node instanceof Stmt\Global_ || $node instanceof Stmt\Unset_ ) {
					return $this->contains_variable( $node, $name );
				}
				if ( $node instanceof Node\StaticVar ) {
					return $this->is_variable( $node->var, $name );
				}
				return false;
			}
		);
		return null !== $found;
	}

	/**
	 * Determines whether a scope binds a variable by reference, so that it may be written through another variable.
	 *
	 * That is a reference to it made in the scope's statements, a by-reference parameter or `use` of the function
	 * whose scope it is, or a `global` statement, after which it may be written through `$GLOBALS`, or by any function
	 * that is called. A variable variable bound by reference could be any variable.
	 *
	 * @param list<Node> $stmts Statements of the scope, which is a function body or the top level of the file.
	 * @param string     $name  Variable name.
	 * @return bool
	 */
	private function is_referenced( array $stmts, string $name ): bool {
		if ( null !== $this->function ) {
			foreach ( $this->function->getParams() as $param ) {
				if ( $param->byRef && $this->is_variable( $param->var, $name ) ) {
					return true;
				}
			}
			if ( $this->function instanceof Closure ) {
				foreach ( $this->function->uses as $use ) {
					if ( $use->byRef && $this->is_variable( $use->var, $name ) ) {
						return true;
					}
				}
			}
		}

		$found = $this->node_finder->findFirst(
			$stmts,
			function ( Node $node ) use ( $name ): bool {
				if ( $node instanceof AssignRef ) {
					return $this->may_contain_variable( $node->var, $name ) || $this->may_contain_variable( $node->expr, $name );
				}
				if ( $node instanceof ClosureUse ) {
					return $node->byRef && $this->is_variable( $node->var, $name );
				}
				if ( $node instanceof Stmt\Foreach_ ) {
					return $node->byRef && $this->may_contain_variable( $node->valueVar, $name );
				}
				if ( $node instanceof ArrayItem ) {
					return $node->byRef && $this->may_contain_variable( $node->value, $name );
				}
				if ( $node instanceof Stmt\Global_ ) {
					return $this->may_contain_variable( $node, $name );
				}
				return false;
			}
		);
		return null !== $found;
	}

	/**
	 * Determines whether a node is or contains a variable, or a variable variable, which may be any variable.
	 *
	 * @param Node   $node Node.
	 * @param string $name Variable name.
	 * @return bool
	 */
	private function may_contain_variable( Node $node, string $name ): bool {
		return null !== $this->node_finder->findFirst(
			$node,
			function ( Node $node ) use ( $name ): bool {
				return $this->is_variable( $node, $name ) || ( $node instanceof Variable && ! is_string( $node->name ) );
			}
		);
	}

	/**
	 * Determines whether a node is or contains a variable, like a `list()` being assigned to.
	 *
	 * @param Node   $node Node.
	 * @param string $name Variable name.
	 * @return bool
	 */
	private function contains_variable( Node $node, string $name ): bool {
		return null !== $this->node_finder->findFirst(
			$node,
			function ( Node $node ) use ( $name ): bool {
				return $this->is_variable( $node, $name );
			}
		);
	}

	/**
	 * Determines whether a node is a variable.
	 *
	 * @param Node|null $node Node.
	 * @param string    $name Variable name.
	 * @return bool
	 */
	private function is_variable( ?Node $node, string $name ): bool {
		return $node instanceof Variable && $node->name === $name;
	}

	/**
	 * Determines whether an expression is the `$wpdb` global, or `$this` in the `wpdb` class.
	 *
	 * @param Expr $expr Expression.
	 * @return bool
	 */
	private function is_wpdb( Expr $expr ): bool {
		return $this->is_variable( $expr, 'wpdb' ) || ( $this->in_wpdb && $this->is_variable( $expr, 'this' ) );
	}
}
