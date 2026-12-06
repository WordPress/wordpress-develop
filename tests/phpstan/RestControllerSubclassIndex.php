<?php
/**
 * Index of the subclasses declared in the code analyzed, which PHPStan's
 * reflection cannot list, since a class only names its parent.
 *
 * RestRouteArgsResolver needs them because a method a REST controller declares
 * can run in a subclass too, with the routes, the schema, and the calls of the
 * subclass. Its parameters are only typed for what every class that can run it
 * passes it.
 *
 * The files of the configured paths are scanned for class declarations with a
 * regular expression, which is cheap, and the parents of each class found are
 * then read from reflection, which resolves the names correctly.
 *
 * @package WordPress
 */

declare(strict_types=1);

namespace WordPress\PHPStan;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * Lists the subclasses of a class within the code analyzed.
 */
final class RestControllerSubclassIndex {

	/**
	 * Pattern for a named class declaration that extends another.
	 */
	private const CLASS_PATTERN = '/^\s*(?:(?:abstract|final|readonly)\s+)*class\s+(\w+)\s+extends\s+([\\\\\w]+)/mi';

	/**
	 * Pattern for an anonymous class that extends another.
	 */
	private const ANONYMOUS_CLASS_PATTERN = '/\bnew\s+class\b[^{;]*?\bextends\s+([\\\\\w]+)/i';

	/**
	 * Pattern for the namespace of a file.
	 */
	private const NAMESPACE_PATTERN = '/^\s*namespace\s+([\\\\\w]+)\s*[;{]/mi';

	/**
	 * Pattern for a controller class setting of a post type or taxonomy, with its value.
	 */
	private const CONTROLLER_SETTING_PATTERN = '/[\'"]((?:revisions_|autosave_)?rest_controller_class)[\'"]\s*=>\s*([^,\n)]+)/i';

	/**
	 * Paths excluded from both analysis and scanning.
	 *
	 * @var list<string>
	 */
	private array $excludePaths;

	/**
	 * Reflection provider.
	 *
	 * @var ReflectionProvider
	 */
	private ReflectionProvider $reflectionProvider;

	/**
	 * The paths to scan.
	 *
	 * @var list<string>
	 */
	private array $paths;

	/**
	 * Declarations found, once scanned.
	 *
	 * @var array{ classes: array<string, string>, anonymous: array<string, true>, controllers: array<string, array<string, true>|null>, registrations: list<array<string, string|null>> }|null
	 */
	private ?array $declarations = null;

	/**
	 * Subclasses of each class, keyed by lowercased class name, once resolved.
	 *
	 * @var array<string, list<ClassReflection>>|null
	 */
	private ?array $descendants = null;

	/**
	 * Constructor.
	 *
	 * @param ReflectionProvider $reflection_provider Reflection provider.
	 * @param list<string>       $paths               The paths to scan, which are the paths analyzed.
	 * @param array<mixed>       $exclude_paths       The paths excluded, as configured: a list, or one
	 *                                                for each of `analyse` and `analyseAndScan`. Only
	 *                                                those excluded from scanning are skipped.
	 */
	public function __construct( ReflectionProvider $reflection_provider, array $paths, array $exclude_paths ) {
		$this->reflectionProvider = $reflection_provider;
		$this->paths              = $paths;
		// A plain list excludes from both, as the older form of the setting does.
		$excluded = $exclude_paths;
		if ( array_key_exists( 'analyseAndScan', $exclude_paths ) || array_key_exists( 'analyse', $exclude_paths ) ) {
			$excluded = $exclude_paths['analyseAndScan'] ?? array();
		}

		$this->excludePaths = array();
		foreach ( is_array( $excluded ) ? $excluded : array() as $exclude_path ) {
			if ( is_string( $exclude_path ) ) {
				$this->excludePaths[] = $exclude_path;
			}
		}
	}

	/**
	 * Gets the classes that can run the methods a class declares.
	 *
	 * Those are the class itself and its subclasses, leaving out the abstract ones,
	 * which are never instantiated.
	 *
	 * @param ClassReflection $class The class.
	 * @return list<ClassReflection>|null The classes, or null when one of them cannot be
	 *                                    analyzed, such as an anonymous class.
	 */
	public function getConcreteClasses( ClassReflection $class ): ?array {
		$declarations = $this->getDeclarations();
		$descendants  = $this->getDescendants();

		$classes = array_merge( array( $class ), $descendants[ strtolower( $class->getName() ) ] ?? array() );
		$concrete = array();
		foreach ( $classes as $candidate ) {
			// An anonymous subclass of any of these could run the methods, with routes not seen.
			if ( isset( $declarations['anonymous'][ strtolower( $candidate->getName() ) ] ) ) {
				return null;
			}
			if ( ! $candidate->isAbstract() && ! $candidate->isInterface() && ! $candidate->isTrait() ) {
				$concrete[] = $candidate;
			}
		}

		return $concrete;
	}

	/**
	 * Gets a hash of the declarations scanned, which changes when a class is added,
	 * removed, or given another parent.
	 *
	 * @return string
	 */
	public function getHash(): string {
		return sha1( (string) json_encode( $this->getDeclarations() ) );
	}

	/**
	 * Resolves the subclasses of every class with one.
	 *
	 * @return array<string, list<ClassReflection>>
	 */
	private function getDescendants(): array {
		if ( null !== $this->descendants ) {
			return $this->descendants;
		}

		$this->descendants = array();
		foreach ( array_keys( $this->getDeclarations()['classes'] ) as $name ) {
			if ( ! $this->reflectionProvider->hasClass( $name ) ) {
				continue;
			}
			$class = $this->reflectionProvider->getClass( $name );
			foreach ( $class->getParents() as $parent ) {
				$this->descendants[ strtolower( $parent->getName() ) ][] = $class;
			}
		}

		return $this->descendants;
	}

	/**
	 * Scans the paths for the classes declared in them that extend another.
	 *
	 * @return array{ classes: array<string, string>, anonymous: array<string, true>, controllers: array<string, array<string, true>|null>, registrations: list<array<string, string|null>> }
	 *     The named classes, mapped to the parent written, the parents of anonymous
	 *     classes, all as lowercased fully qualified names, and the controller classes
	 *     that post types and taxonomies are registered with.
	 */
	private function getDeclarations(): array {
		if ( null !== $this->declarations ) {
			return $this->declarations;
		}

		$classes       = array();
		$anonymous     = array();
		$controllers   = array();
		$registrations = array();
		$files         = $this->findFiles();

		foreach ( $files as $file ) {
			$contents = @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $contents ) {
				continue;
			}

			$namespace = 1 === preg_match( self::NAMESPACE_PATTERN, $contents, $matches ) ? $matches[1] . '\\' : '';

			if ( false !== strpos( $contents, '_controller_class' ) ) {
				self::scanControllerSettings( $contents, $namespace, $controllers, $registrations, $file );
			}

			if ( false === stripos( $contents, 'extends' ) ) {
				continue;
			}

			if ( preg_match_all( self::CLASS_PATTERN, $contents, $matches, PREG_SET_ORDER ) > 0 ) {
				foreach ( $matches as $match ) {
					$classes[ strtolower( $namespace . $match[1] ) ] = strtolower( self::qualify( $match[2], $namespace ) );
				}
			}
			if ( preg_match_all( self::ANONYMOUS_CLASS_PATTERN, $contents, $matches ) > 0 ) {
				foreach ( $matches[1] as $parent ) {
					$anonymous[ strtolower( self::qualify( $parent, $namespace ) ) ] = true;
				}
			}
		}

		// An anonymous class extending a class extends its ancestors too.
		foreach ( array_keys( $anonymous ) as $parent ) {
			if ( ! $this->reflectionProvider->hasClass( $parent ) ) {
				continue;
			}
			foreach ( $this->reflectionProvider->getClass( $parent )->getParents() as $ancestor ) {
				$anonymous[ strtolower( $ancestor->getName() ) ] = true;
			}
		}

		ksort( $classes );
		ksort( $anonymous );
		ksort( $controllers );
		foreach ( $controllers as &$names ) {
			if ( null !== $names ) {
				ksort( $names );
			}
		}
		unset( $names );

		ksort( $registrations );

		$this->declarations = array(
			'classes'       => $classes,
			'anonymous'     => $anonymous,
			'controllers'   => $controllers,
			'registrations' => array_values( $registrations ),
		);

		return $this->declarations;
	}

	/**
	 * Scans a file for the controller classes that post types and taxonomies are registered with.
	 *
	 * Each value is filed under the kind of object it is registered for: the post
	 * type or taxonomy of the nearest preceding register_post_type() or
	 * register_taxonomy() call, or both when there is none. A value that is not a
	 * literal class name makes every class possible for that setting.
	 *
	 * The settings of each register_post_type() call are also grouped together, so
	 * that the controller classes of one post type can be related to each other.
	 *
	 * @param string                                       $contents      Contents of the file.
	 * @param string                                       $namespace     Namespace of the file, with a trailing backslash, or empty.
	 * @param array<string, array<string, true>|null>      $controllers   Class names keyed by kind and setting, such as
	 *                                                                    `post_type:rest_controller_class`, with null for unknown.
	 * @param array<string, array<string, string|null>>    $registrations Settings of each post type registration, keyed by
	 *                                                                    its position, mapped to the lowercased class, or to
	 *                                                                    null when it is not known.
	 * @param string                                       $file          Path of the file.
	 */
	private static function scanControllerSettings( string $contents, string $namespace, array &$controllers, array &$registrations, string $file ): void {
		if ( preg_match_all( self::CONTROLLER_SETTING_PATTERN, $contents, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) < 1 ) {
			return;
		}

		foreach ( $matches as $match ) {
			$setting = strtolower( $match[1][0] );
			$value   = trim( $match[2][0] );
			$before  = substr( $contents, 0, $match[0][1] );

			$post_type = strrpos( $before, 'register_post_type' );
			$taxonomy  = strrpos( $before, 'register_taxonomy' );
			if ( false === $post_type && false === $taxonomy ) {
				$kinds = array( 'post_type', 'taxonomy' );
			} else {
				$kinds = array( (int) $post_type > (int) $taxonomy ? 'post_type' : 'taxonomy' );
			}

			$class = null;
			if ( 1 === preg_match( '/^([\'"])\\\\?([\\\\\w]+)\1$/', $value, $literal ) ) {
				$class = str_replace( '\\\\', '\\', $literal[2] );
			} elseif ( 1 === preg_match( '/^([\\\\\w]+)::class$/i', $value, $literal ) ) {
				$class = self::qualify( $literal[1], $namespace );
			} elseif ( in_array( strtolower( $value ), array( 'false', 'null', "''" ), true ) ) {
				// The default class.
				continue;
			}

			if ( array( 'post_type' ) === $kinds && false !== $post_type ) {
				$registrations[ $file . '#' . $post_type ][ $setting ] = null === $class ? null : strtolower( $class );
			}

			foreach ( $kinds as $kind ) {
				$key = $kind . ':' . $setting;
				if ( null === $class ) {
					$controllers[ $key ] = null;
				} elseif ( ! array_key_exists( $key, $controllers ) || null !== $controllers[ $key ] ) {
					$controllers[ $key ][ strtolower( $class ) ] = true;
				}
			}
		}
	}

	/**
	 * Gets the classes a post type or taxonomy may be registered with for a controller setting.
	 *
	 * The default class of the setting is not included.
	 *
	 * @param string $kind    Either `post_type` or `taxonomy`.
	 * @param string $setting Setting, such as `rest_controller_class`.
	 * @return list<string>|null Lowercased class names, or null when any class is possible.
	 */
	public function getControllerClasses( string $kind, string $setting ): ?array {
		$controllers = $this->getDeclarations()['controllers'];
		$key         = $kind . ':' . $setting;
		if ( ! array_key_exists( $key, $controllers ) ) {
			return array();
		}
		return null === $controllers[ $key ] ? null : array_keys( $controllers[ $key ] );
	}

	/**
	 * Gets the controller classes of the post types whose autosave or revisions controller is a class.
	 *
	 * An autosave or revisions controller is made by WP_Post_Type::get_autosave_rest_controller()
	 * or get_revisions_rest_controller() for a post type, so the controller of its post
	 * type, which it gets in turn, is one of the post types registered with it. A setting
	 * that is not given is its default class.
	 *
	 * @param string $setting  Either `autosave_rest_controller_class` or `revisions_rest_controller_class`.
	 * @param string $class    Lowercased class of the autosave or revisions controller.
	 * @param string $default  Lowercased default class of the setting.
	 * @param string $fallback Lowercased default controller class of a post type.
	 * @return list<string>|null Lowercased class names, which are none when no post type is
	 *                           registered with the class, or null when one may be but is not known.
	 */
	public function getPostTypeControllers( string $setting, string $class, string $default, string $fallback ): ?array {
		// A post type registered with no controller settings, which are not scanned, has the defaults of all.
		$controllers = $class === $default ? array( $fallback ) : array();
		foreach ( $this->getDeclarations()['registrations'] as $registration ) {
			if ( ! array_key_exists( $setting, $registration ) ) {
				$registered = $default;
			} elseif ( null === $registration[ $setting ] ) {
				return null;
			} else {
				$registered = $registration[ $setting ];
			}
			if ( $registered !== $class ) {
				continue;
			}
			if ( ! array_key_exists( 'rest_controller_class', $registration ) ) {
				$controllers[] = $fallback;
			} elseif ( null === $registration['rest_controller_class'] ) {
				return null;
			} else {
				$controllers[] = $registration['rest_controller_class'];
			}
		}
		return array_values( array_unique( $controllers ) );
	}

	/**
	 * Gets the classes of a hierarchy: the topmost ancestor of a class, and all its subclasses.
	 *
	 * Only these can call a protected method declared in the hierarchy, on any instance of it.
	 *
	 * @param ClassReflection $class A class of the hierarchy.
	 * @return list<ClassReflection>
	 */
	public function getHierarchyClasses( ClassReflection $class ): array {
		$parents = $class->getParents();
		$top     = array() === $parents ? $class : $parents[ count( $parents ) - 1 ];
		return array_merge( array( $top ), $this->getDescendants()[ strtolower( $top->getName() ) ] ?? array() );
	}

	/**
	 * Finds the PHP files of the paths, leaving out those excluded from both analysis and scanning.
	 *
	 * Files excluded only from analysis are kept, since they can still declare a
	 * subclass that PHPStan reflects. Files excluded from scanning too cannot be
	 * reflected, so a class in one would be dropped anyway.
	 *
	 * @return list<string> Sorted file paths.
	 */
	private function findFiles(): array {
		$files = array();
		foreach ( $this->paths as $path ) {
			if ( is_file( $path ) ) {
				if ( ! $this->isExcluded( $path ) ) {
					$files[] = $path;
				}
				continue;
			}
			if ( ! is_dir( $path ) || $this->isExcluded( $path ) ) {
				continue;
			}

			$directories = new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ),
				fn ( \SplFileInfo $file ): bool => ! $this->isExcluded( $file->getPathname() ) && ( $file->isDir() || 'php' === $file->getExtension() )
			);
			foreach ( new \RecursiveIteratorIterator( $directories ) as $file ) {
				/** @var \SplFileInfo $file */
				$files[] = $file->getPathname();
			}
		}

		$files = array_values( array_unique( $files ) );
		sort( $files );
		return $files;
	}

	/**
	 * Determines whether a path is excluded from both analysis and scanning.
	 *
	 * A pattern with a wildcard is matched as fnmatch() does, as PHPStan matches
	 * it, and any other as a path the excluded one is within.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private function isExcluded( string $path ): bool {
		foreach ( $this->excludePaths as $exclude ) {
			if ( false !== strpbrk( $exclude, '*?[' ) ) {
				if ( fnmatch( $exclude, $path ) ) {
					return true;
				}
			} elseif ( $path === $exclude || 0 === strpos( $path, rtrim( $exclude, '/' ) . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Qualifies a class name written in a file with the namespace of the file.
	 *
	 * Names imported with `use` are not resolved, which only matters for an anonymous
	 * class, since the parents of a named class are read from reflection.
	 *
	 * @param string $name      Class name as written.
	 * @param string $namespace Namespace of the file, with a trailing backslash, or empty.
	 * @return string
	 */
	private static function qualify( string $name, string $namespace ): string {
		return '\\' === $name[0] ? substr( $name, 1 ) : $namespace . $name;
	}
}
