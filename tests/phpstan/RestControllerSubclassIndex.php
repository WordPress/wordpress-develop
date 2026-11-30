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
	 * @var array{ classes: array<string, string>, anonymous: array<string, true> }|null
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
	 * @return array{ classes: array<string, string>, anonymous: array<string, true> }
	 *     The named classes, mapped to the parent written, and the parents of anonymous
	 *     classes, all as lowercased fully qualified names.
	 */
	private function getDeclarations(): array {
		if ( null !== $this->declarations ) {
			return $this->declarations;
		}

		$classes   = array();
		$anonymous = array();
		$files     = $this->findFiles();

		foreach ( $files as $file ) {
			$contents = @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $contents || false === stripos( $contents, 'extends' ) ) {
				continue;
			}

			$namespace = 1 === preg_match( self::NAMESPACE_PATTERN, $contents, $matches ) ? $matches[1] . '\\' : '';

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

		$this->declarations = array(
			'classes'   => $classes,
			'anonymous' => $anonymous,
		);

		return $this->declarations;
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
