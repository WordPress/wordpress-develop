/**
 * External dependencies
 */
const { randomUUID } = require( 'node:crypto' );
const { spawnSync } = require( 'node:child_process' );
const { existsSync, lstatSync } = require( 'node:fs' );
const {
	cp,
	copyFile,
	link,
	lstat,
	mkdir,
	readdir,
	readFile,
	realpath,
	rm,
	rename,
	stat,
	writeFile,
} = require( 'node:fs/promises' );
const path = require( 'node:path' );
const dotenv = require( 'dotenv' );
const dotenvExpand = require( 'dotenv-expand' );

dotenvExpand.expand(
	dotenv.config( { path: path.join( process.cwd(), '.env' ) } )
);

const E2E_DB_NAME = 'wordpress_develop_e2e';
const E2E_UPLOADS = 'wp-content/uploads-e2e';
const E2E_LOCAL_DIR = 'build-e2e';
const E2E_OWNER_FILE = '.e2e-document-root-owner';
const E2E_WRITABLE_PATHS = [
	'wp-content',
	'wp-content/cache',
	'wp-content/languages',
	'wp-content/mu-plugins',
	'wp-content/object-cache.php',
	'wp-content/plugins',
	'wp-content/themes',
	'wp-content/upgrade',
	E2E_UPLOADS,
];
const E2E_CONFIG_FILE = `${ E2E_LOCAL_DIR }/wp-config.php`;
const ROOT_CONFIG_FILE = 'wp-config.php';
const LEGACY_E2E_CONFIG_FILE = 'wp-config-e2e.php';
const E2E_MEMCACHED_HOST = 'memcached-e2e';
const E2E_DIRECTORY = path.join( process.cwd(), 'tests/e2e' );
const statePath = path.join( E2E_DIRECTORY, '.database-state.json' );
const lockPath = path.join( E2E_DIRECTORY, '.database-lock' );
const rootConfigPath = path.join( process.cwd(), ROOT_CONFIG_FILE );
const e2eDocumentRoot = path.join( process.cwd(), E2E_LOCAL_DIR );
const e2eConfigPath = path.join( e2eDocumentRoot, 'wp-config.php' );
const legacyE2EConfigPath = path.join( process.cwd(), LEGACY_E2E_CONFIG_FILE );
const E2E_CONFIG_ROUTER_START = '/* BEGIN WP Core E2E config routing. */';
const E2E_CONFIG_ROUTER_END = '/* END WP Core E2E config routing. */';

let lockId;

/**
 * Get the local environment's WordPress document root.
 *
 * @param {string} [localDir] Document root configured in the local environment.
 * @return {string} The document root directory.
 */
function getLocalDir( localDir = process.env.LOCAL_DIR || 'src' ) {
	if ( ! /^[A-Za-z0-9_-]+$/.test( localDir ) ) {
		throw new Error( 'LOCAL_DIR is not a safe WordPress document root.' );
	}

	return localDir;
}

/**
 * Get the disposable E2E document root.
 *
 * @return {string} The E2E document root directory.
 */
function getE2EDocumentRoot() {
	return e2eDocumentRoot;
}

/**
 * Check whether a path is the same as or nested within another path.
 *
 * @param {string} parent Parent directory.
 * @param {string} child  Candidate path.
 * @return {boolean} Whether the candidate is within the parent.
 */
function isPathWithin( parent, child ) {
	const relativePath = path.relative( parent, child );
	return (
		! path.isAbsolute( relativePath ) &&
		relativePath !== '..' &&
		! relativePath.startsWith( `..${ path.sep }` )
	);
}

/**
 * Resolve an existing path or its nearest existing parent for a future write.
 *
 * @param {string} filePath Path to resolve.
 * @return {Promise<string>} Resolved path.
 */
async function resolvePathForWrite( filePath ) {
	const absolutePath = path.resolve( filePath );
	try {
		return await realpath( absolutePath );
	} catch ( error ) {
		if ( error.code !== 'ENOENT' ) {
			throw error;
		}

		try {
			if ( ( await lstat( absolutePath ) ).isSymbolicLink() ) {
				throw new Error( `E2E write path is a broken symlink: ${ absolutePath }` );
			}
		} catch ( statError ) {
			if ( statError.code !== 'ENOENT' ) {
				throw statError;
			}
		}

		const parent = path.dirname( absolutePath );
		if ( parent === absolutePath ) {
			throw error;
		}
		return path.join(
			await resolvePathForWrite( parent ),
			path.basename( absolutePath )
		);
	}
}

/**
 * Ensure an E2E write will stay inside its disposable document root.
 *
 * @param {string} filePath Destination to check.
 * @return {Promise<void>}
 */
async function assertE2EWritablePath( filePath ) {
	const root = await realpath( e2eDocumentRoot );
	const destination = await resolvePathForWrite( filePath );
	if ( ! isPathWithin( root, destination ) ) {
		throw new Error(
			`E2E write path resolves outside the disposable document root: ${ filePath }`
		);
	}
}

/**
 * Get the configuration file that the development site's document root loads.
 *
 * @param {string} localDir WordPress document root.
 * @return {string} Configuration path relative to `/var/www`.
 */
function getDevelopmentConfigFile( localDir ) {
	const documentRootConfig = path.join(
		process.cwd(),
		getLocalDir( localDir ),
		ROOT_CONFIG_FILE
	);
	return existsSync( documentRootConfig )
		? `${ getLocalDir( localDir ) }/${ ROOT_CONFIG_FILE }`
		: ROOT_CONFIG_FILE;
}

/**
 * Remove the disposable E2E document root after verifying its path.
 *
 * @param {string} localDir The development document root.
 * @param {string} ownerId  Owner identifier recorded in the E2E document root.
 * @param {string} [name]   Document root or staging directory name.
 * @return {Promise<void>}
 */
async function removeE2EDocumentRoot( localDir, ownerId, name = E2E_LOCAL_DIR ) {
	if ( name !== E2E_LOCAL_DIR && name !== `${ E2E_LOCAL_DIR }-stage-${ ownerId }` ) {
		throw new Error( 'Invalid E2E document root name.' );
	}
	const workspace = path.resolve( process.cwd() );
	const source = path.resolve( workspace, getLocalDir( localDir ) );
	const target = path.resolve( workspace, name );
	if (
		target === workspace ||
		! isPathWithin( workspace, target ) ||
		isPathWithin( source, target ) ||
		isPathWithin( target, source )
	) {
		throw new Error(
			'Cannot safely remove the E2E document root because it overlaps the development document root.'
		);
	}
	let targetStats;
	try {
		targetStats = await lstat( target );
	} catch ( error ) {
		if ( error.code === 'ENOENT' ) {
			return false;
		}
		throw error;
	}
	if ( ! targetStats.isDirectory() || targetStats.isSymbolicLink() ) {
		return false;
	}

	const ownerPath = path.join( target, E2E_OWNER_FILE );
	let savedOwnerId;
	try {
		if ( ( await lstat( ownerPath ) ).isSymbolicLink() ) {
			return false;
		}
		savedOwnerId = await readFile( ownerPath, 'utf8' );
	} catch ( error ) {
		if ( error.code === 'ENOENT' ) {
			return false;
		}
		throw error;
	}
	if ( savedOwnerId !== ownerId ) {
		return false;
	}

	const resolvedWorkspace = await realpath( workspace );
	let resolvedSource;
	try {
		resolvedSource = await realpath( source );
	} catch ( error ) {
		if ( error.code !== 'ENOENT' ) {
			throw error;
		}

		try {
			const sourceStats = await lstat( source );
			if ( sourceStats.isSymbolicLink() ) {
				throw new Error(
					'Cannot safely remove the E2E document root because its resolved path overlaps another site.'
				);
			}
			resolvedSource = await realpath( source );
		} catch ( sourceError ) {
			if ( sourceError.code !== 'ENOENT' ) {
				throw sourceError;
			}
		}
	}
	const resolvedTarget = await realpath( target );
	const currentSource = await resolvePathForWrite( path.join( workspace, getLocalDir() ) );
	if (
		! isPathWithin( resolvedWorkspace, resolvedTarget ) ||
		isPathWithin( currentSource, resolvedTarget ) ||
		isPathWithin( resolvedTarget, currentSource ) ||
		( resolvedSource &&
			( isPathWithin( resolvedSource, resolvedTarget ) ||
				isPathWithin( resolvedTarget, resolvedSource ) ) )
	) {
		throw new Error(
			'Cannot safely remove the E2E document root because its resolved path overlaps another site.'
		);
	}

	await rm( target, { recursive: true, force: true } );
	return true;
}

/**
 * Check whether a development file is intentionally omitted from the E2E copy.
 *
 * @param {string} relativePath Path relative to the development document root.
 * @return {boolean} Whether the path should be copied.
 */
function shouldCopyE2EPath( relativePath ) {
	if ( ! relativePath ) {
		return true;
	}

	const parts = relativePath.split( path.sep );
	if ( parts.includes( 'node_modules' ) || parts[ 0 ] === '.git' ) {
		return false;
	}
	if (
		parts[ 0 ] === '.maintenance' ||
		( parts.length === 1 && [ 'wp-config.php', E2E_OWNER_FILE ].includes( parts[ 0 ] ) )
	) {
		return false;
	}
	if (
		parts[ 0 ] === 'wp-content' &&
		( [ 'uploads', 'uploads-e2e', 'upgrade', 'cache' ].includes( parts[ 1 ] ) ||
			( parts.length === 2 && parts[ 1 ] === 'db.php' ) )
	) {
		return false;
	}
	return true;
}

/**
 * Reject symlinks in files that will be copied into the disposable site.
 *
 * @param {string} sourceRoot Development document root.
 * @param {string} directory  Current directory to inspect.
 * @return {Promise<void>}
 */
async function assertNoCopiedSourceSymlinks( sourceRoot, directory = sourceRoot ) {
	const directoryStats = await lstat( directory );
	if ( directoryStats.isSymbolicLink() ) {
		throw new Error(
			`E2E writable path is symlinked in the development tree: ${ directory }`
		);
	}
	if ( ! directoryStats.isDirectory() ) {
		return;
	}

	for ( const entry of await readdir( directory ) ) {
		const candidate = path.join( directory, entry );
		const relativePath = path.relative( sourceRoot, candidate );
		if ( ! shouldCopyE2EPath( relativePath ) ) {
			continue;
		}

		const entryStats = await lstat( candidate );
		if ( entryStats.isSymbolicLink() ) {
			throw new Error(
				`E2E writable path is symlinked in the development tree: ${ candidate }`
			);
		}
		if ( entryStats.isDirectory() ) {
			await assertNoCopiedSourceSymlinks( sourceRoot, candidate );
		}
	}
}

/**
 * Create the E2E document root as an independent copy of the configured site.
 *
 * @param {string} localDir The development document root to copy.
 * @param {string} ownerId  Owner identifier for this E2E run.
 * @return {Promise<void>}
 */
async function createE2EDocumentRoot( localDir, ownerId ) {
	const source = path.resolve( process.cwd(), getLocalDir( localDir ) );
	await assertNoCopiedSourceSymlinks( source );
	try {
		await lstat( e2eDocumentRoot );
		throw new Error( 'build-e2e already exists; refusing to overwrite the E2E document root.' );
	} catch ( error ) {
		if ( error.code !== 'ENOENT' ) {
			throw error;
		}
	}
	const stagingRoot = `${ e2eDocumentRoot }-stage-${ ownerId }`;
	await mkdir( stagingRoot );
	await writeFile( path.join( stagingRoot, E2E_OWNER_FILE ), ownerId, {
		flag: 'wx',
	} );
	await cp( source, stagingRoot, {
		recursive: true,
		filter: ( filePath ) => {
			const relativePath = path.relative( source, filePath );
			if ( ! shouldCopyE2EPath( relativePath ) ) {
				return false;
			}
			if ( lstatSync( filePath ).isSymbolicLink() ) {
				throw new Error(
					`E2E writable path is symlinked in the development tree: ${ filePath }`
				);
			}
			return true;
		},
	} );
	// Publish the fully marked tree only after copying succeeds.
	try {
		await lstat( e2eDocumentRoot );
		throw new Error( 'build-e2e already exists; refusing to overwrite the E2E document root.' );
	} catch ( error ) {
		if ( error.code !== 'ENOENT' ) {
			throw error;
		}
	}
	await rename( stagingRoot, e2eDocumentRoot );
	const loopbackShim = path.join(
		process.cwd(),
		'tools/local-env/mu-plugins/fix-docker-loopback.php'
	);
	if ( existsSync( loopbackShim ) ) {
		const e2eMuPluginDirectory = path.join(
			e2eDocumentRoot,
			'wp-content/mu-plugins'
		);
		await mkdir( e2eMuPluginDirectory, { recursive: true } );
		const e2eLoopbackShim = path.join(
			e2eMuPluginDirectory,
			'fix-docker-loopback.php'
		);
		await assertE2EWritablePath( e2eLoopbackShim );
		await copyFile( loopbackShim, e2eLoopbackShim );
	}
	for ( const relativePath of E2E_WRITABLE_PATHS ) {
		await assertE2EWritablePath( path.join( e2eDocumentRoot, relativePath ) );
	}

	if ( process.env.LOCAL_PHP_MEMCACHED === 'true' ) {
		await assertE2EWritablePath(
			path.join( e2eDocumentRoot, 'wp-content/object-cache.php' )
		);
		await copyFile(
			path.join( process.cwd(), 'tests/phpunit/includes/object-cache.php' ),
			path.join( e2eDocumentRoot, 'wp-content/object-cache.php' )
		);
	}
}

/**
 * Get the test URL for the configured local environment or custom target.
 *
 * @return {string} Test environment URL.
 */
function getBaseURL() {
	const localPort = process.env.LOCAL_PORT || '8889';
	const e2ePort = getE2EPort();
	const baseURL = new URL(
		process.env.WP_BASE_URL || `http://localhost:${ e2ePort }`
	);
	const port =
		baseURL.port || ( baseURL.protocol === 'https:' ? '443' : '80' );

	if (
		[ 'localhost', '127.0.0.1' ].includes( baseURL.hostname ) &&
		port === localPort
	) {
		baseURL.port = e2ePort;
	}

	return baseURL.href;
}

/**
 * Set the base URL used by both Playwright and the E2E test utilities.
 *
 * @return {string} Test environment URL.
 */
function setTestBaseURL() {
	const baseURL = getBaseURL();
	process.env.WP_BASE_URL = baseURL;
	return baseURL;
}

/**
 * Get the local E2E site's port, one above the development site's port by default.
 *
 * @return {string} E2E site port.
 */
function getE2EPort() {
	const localPort = Number( process.env.LOCAL_PORT || '8889' );
	const e2ePort = Number( process.env.LOCAL_E2E_PORT || localPort + 1 );
	if (
		! Number.isInteger( localPort ) ||
		localPort < 1 ||
		localPort > 65535 ||
		! Number.isInteger( e2ePort ) ||
		e2ePort < 1 ||
		e2ePort > 65535 ||
		localPort === e2ePort
	) {
		throw new Error(
			'LOCAL_PORT and LOCAL_E2E_PORT must be distinct valid TCP ports.'
		);
	}
	return String( e2ePort );
}

/**
 * Run a WP-CLI command in the local development environment.
 *
 * @param {string[]} args       WP-CLI arguments.
 * @param {string}   localDir   WordPress document root.
 * @param {string}   configFile Path to the configuration file in `/var/www`.
 * @return {{ status: number, stdout: string, stderr: string }} WP-CLI command result.
 */
function runWpCli(
	args,
	localDir = getLocalDir(),
	configFile = ROOT_CONFIG_FILE
) {
	if (
		! configFile
			.split( /[\\/]/ )
			.every(
				( segment ) =>
					segment !== '.' &&
					segment !== '..' &&
					/^[A-Za-z0-9_.-]+$/.test( segment )
			)
	) {
		throw new Error( 'The WordPress configuration path is not safe.' );
	}

	const result = spawnSync(
		process.execPath,
		[
			path.join( process.cwd(), 'tools/local-env/scripts/docker.js' ),
			'run',
			'--rm',
			'--no-deps',
			'--env',
			`WP_CONFIG_PATH=/var/www/${ configFile.replace( /\\/g, '/' ) }`,
			'cli-e2e',
			'wp',
			...args,
			`--path=/var/www/${ getLocalDir( localDir ) }`,
		],
		{
			cwd: process.cwd(),
			encoding: 'utf8',
		}
	);

	if ( result.error ) {
		throw result.error;
	}

	return {
		status: result.status ?? 1,
		stdout: result.stdout || '',
		stderr: result.stderr || '',
	};
}

/**
 * Run WP-CLI and throw if it fails.
 *
 * @param {string[]} args       WP-CLI arguments.
 * @param {string}   localDir   WordPress document root.
 * @param {string}   configFile Path to the configuration file in `/var/www`.
 * @return {string} Command output.
 */
function wpCli(
	args,
	localDir = getLocalDir(),
	configFile = ROOT_CONFIG_FILE
) {
	const result = runWpCli( args, localDir, configFile );

	if ( result.status !== 0 ) {
		throw new Error(
			result.stderr.trim() ||
				`WP-CLI command failed: ${ args.join( ' ' ) }`
		);
	}

	return result.stdout.trim();
}

/**
 * Get a wp-config.php constant, returning null when it is not defined.
 *
 * @param {string} name       Constant name.
 * @param {string} localDir   WordPress document root.
 * @param {string} configFile Path to the configuration file in `/var/www`.
 * @return {?string} Constant value, or null if undefined.
 */
function getConfigConstant( name, localDir, configFile = ROOT_CONFIG_FILE ) {
	const result = runWpCli(
		[ 'config', 'get', name, '--type=constant' ],
		localDir,
		configFile
	);

	if ( result.status === 0 ) {
		return result.stdout.trim();
	}

	if ( /not defined/i.test( result.stderr ) ) {
		return null;
	}

	throw new Error(
		result.stderr.trim() || `Unable to read the ${ name } setting.`
	);
}

/**
 * Get a wp-config.php variable, returning null when it is not defined.
 *
 * @param {string} name       Variable name.
 * @param {string} localDir   WordPress document root.
 * @param {string} configFile Path to the configuration file in `/var/www`.
 * @return {?string} The configured variable value.
 */
function getConfigVariable( name, localDir, configFile = ROOT_CONFIG_FILE ) {
	const result = runWpCli(
		[ 'config', 'get', name, '--type=variable' ],
		localDir,
		configFile
	);

	if ( result.status === 0 ) {
		return result.stdout.trim();
	}

	if ( /not defined/i.test( result.stderr ) ) {
		return null;
	}

	throw new Error(
		result.stderr.trim() || `Unable to read the ${ name } setting.`
	);
}

/**
 * Atomically replace a local configuration file.
 *
 * @param {string} filePath File to replace.
 * @param {string} contents New file contents.
 * @return {Promise<void>}
 */
async function replaceFileAtomically( filePath, contents ) {
	const temporaryPath = `${ filePath }.${ randomUUID() }.tmp`;
	try {
		const originalFile = await stat( filePath );
		await writeFile( temporaryPath, contents, {
			encoding: 'utf8',
			mode: originalFile.mode & 0o777,
		} );
		await rename( temporaryPath, filePath );
	} finally {
		await rm( temporaryPath, { force: true } );
	}
}

/**
 * Remove a router left by an older E2E setup after an interrupted run.
 *
 * @return {Promise<void>}
 */
async function removeE2EConfigRouter() {
	const config = await readFile( rootConfigPath, 'utf8' );
	const start = config.indexOf( E2E_CONFIG_ROUTER_START );
	const end = config.indexOf( E2E_CONFIG_ROUTER_END );
	if ( start === -1 && end === -1 ) {
		return;
	}
	if ( start === -1 || end < start ) {
		throw new Error( 'The E2E configuration router is incomplete.' );
	}

	let endAfterBlock = end + E2E_CONFIG_ROUTER_END.length;
	if ( config.slice( endAfterBlock, endAfterBlock + 2 ) === '\r\n' ) {
		endAfterBlock += 2;
	} else if ( config[ endAfterBlock ] === '\n' ) {
		endAfterBlock++;
	}

	await replaceFileAtomically(
		rootConfigPath,
		`${ config.slice( 0, start ) }${ config.slice( endAfterBlock ) }`
	);
}

/**
 * Create a standalone configuration for the E2E site.
 *
 * @param {string} localDir              Development document root.
 * @param {string} developmentConfigFile Path to the development config in `/var/www`.
 * @param {string} baseURL               E2E site URL.
 * @return {Promise<void>}
 */
async function createE2EConfig( localDir, developmentConfigFile, baseURL ) {
	const scriptDebug = getConfigConstant( 'SCRIPT_DEBUG', localDir, developmentConfigFile );
	if ( ! [ null, '', '0', '1', 'false', 'true' ].includes( scriptDebug ) ) {
		throw new Error( 'The development SCRIPT_DEBUG setting must be a boolean.' );
	}

	const e2eOrigin = new URL( baseURL ).origin;
	const phpString = ( value ) =>
		`'${ String( value ).replace( /\\/g, '\\\\' ).replace( /'/g, "\\'" )}'`;
	const config = [
		'<?php',
		`define( 'DB_NAME', ${ phpString( E2E_DB_NAME ) } );`,
		"define( 'DB_USER', 'root' );",
		"define( 'DB_PASSWORD', 'password' );",
		"define( 'DB_HOST', 'mysql-e2e' );",
		"define( 'DB_CHARSET', 'utf8mb4' );",
		"define( 'DB_COLLATE', '' );",
		"define( 'FS_METHOD', 'direct' );",
		`define( 'SCRIPT_DEBUG', ${ [ '1', 'true' ].includes( scriptDebug ) ? 'true' : 'false' } );`,
		`define( 'UPLOADS', ${ phpString( E2E_UPLOADS ) } );`,
		`define( 'WP_HOME', ${ phpString( e2eOrigin ) } );`,
		`define( 'WP_SITEURL', ${ phpString( e2eOrigin ) } );`,
		"define( 'WP_ENVIRONMENT_TYPE', 'local' );",
		`define( 'WP_CACHE_KEY_SALT', ${ phpString( `e2e-${ randomUUID() }-` ) } );`,
		...[
			'AUTH_KEY',
			'SECURE_AUTH_KEY',
			'LOGGED_IN_KEY',
			'NONCE_KEY',
			'AUTH_SALT',
			'SECURE_AUTH_SALT',
			'LOGGED_IN_SALT',
			'NONCE_SALT',
		].map( ( name ) => `define( '${ name }', ${ phpString( randomUUID() ) } );` ),
		"$table_prefix = 'wp_';",
		...( process.env.LOCAL_PHP_MEMCACHED === 'true'
			? [
				`$memcached_servers = array( array( ${ phpString( E2E_MEMCACHED_HOST ) }, 11211 ) );`,
			]
			: [] ),
		"require_once ABSPATH . 'wp-settings.php';",
		'',
	].join( '\n' );

	// Do not copy development settings or follow a copied config symlink.
	await rm( e2eConfigPath, { force: true } );
	await writeFile( e2eConfigPath, config, { encoding: 'utf8', flag: 'wx' } );

	for ( const [ name, expectedValue ] of [
		[ 'DB_NAME', E2E_DB_NAME ],
		[ 'UPLOADS', E2E_UPLOADS ],
		[ 'WP_HOME', e2eOrigin ],
		[ 'WP_SITEURL', e2eOrigin ],
	] ) {
		if (
			wpCli(
				[ 'config', 'get', name, '--type=constant' ],
				E2E_LOCAL_DIR,
				E2E_CONFIG_FILE
			) !== expectedValue
		) {
			throw new Error(
				`The E2E configuration did not isolate ${ name }.`
			);
		}
	}
	if (
		wpCli(
			[ 'config', 'get', 'table_prefix', '--type=variable' ],
			E2E_LOCAL_DIR,
			E2E_CONFIG_FILE
		) !== 'wp_'
	) {
		throw new Error(
			'The E2E configuration did not use the standard WordPress table prefix.'
		);
	}
	if ( process.env.LOCAL_PHP_MEMCACHED === 'true' ) {
		const e2eCacheServers = wpCli(
			[ 'config', 'get', 'memcached_servers', '--type=variable' ],
			E2E_LOCAL_DIR,
			E2E_CONFIG_FILE
		);
		if ( ! e2eCacheServers.includes( E2E_MEMCACHED_HOST ) ) {
			throw new Error( 'The E2E configuration did not isolate Memcached.' );
		}
	}

	if ( process.env.LOCAL_PHP_MEMCACHED !== 'true' ) {
		await rm( path.join( e2eDocumentRoot, 'wp-content/object-cache.php' ), {
			force: true,
		} );
	}

}

/**
 * Write a one-run endpoint that reports which document root and database answered HTTP.
 *
 * @param {Object} state Saved E2E run state.
 * @return {Promise<void>}
 */
async function createE2EIsolationProbe( state ) {
	const probePath = path.join( e2eDocumentRoot, state.isolationProbeFile );
	const contents = `<?php
require __DIR__ . '/wp-load.php';
header( 'Content-Type: application/json' );
echo wp_json_encode( array(
	'token' => '${ state.isolationProbeToken }',
	'database' => DB_NAME,
	'documentRootIsolated' => realpath( ABSPATH ) === realpath( __DIR__ ),
	'contentDirectoryIsolated' => realpath( WP_CONTENT_DIR ) === realpath( __DIR__ . '/wp-content' ),
	'home' => home_url(),
	'site' => site_url(),
) );
`;
	await writeFile( probePath, contents, 'utf8' );
}

/**
 * Verify HTTP serves the disposable E2E document root and database before cleanup.
 *
 * @param {string} baseURL Test environment URL.
 * @param {Object} state   Saved E2E run state.
 * @return {Promise<void>}
 */
async function verifyE2EHTTP( baseURL, state ) {
	let response;
	try {
		response = await fetch(
			new URL( state.isolationProbeFile, baseURL ),
			{ redirect: 'manual', signal: AbortSignal.timeout( 10_000 ) }
		);
	} catch ( error ) {
		throw new Error(
			`Unable to verify the isolated E2E HTTP target: ${ error.message }`
		);
	}

	let result;
	let responseBody;
	try {
		responseBody = await response.text();
		result = JSON.parse( responseBody );
	} catch {
		throw new Error(
			`Unable to verify the isolated E2E HTTP target; the E2E port returned HTTP ${ response.status } instead of the isolation probe. Response: ${ ( responseBody || '' ).slice( 0, 200 ) }`
		);
	}

	const expectedOrigin = new URL( baseURL ).origin;
	if (
		response.status !== 200 ||
		result.token !== state.isolationProbeToken ||
		result.database !== E2E_DB_NAME ||
		result.documentRootIsolated !== true ||
		result.contentDirectoryIsolated !== true ||
		new URL( result.home ).origin !== expectedOrigin ||
		new URL( result.site ).origin !== expectedOrigin
	) {
		throw new Error(
			'HTTP target is not the isolated E2E document tree and database; setup stopped before clearing site data.'
		);
	}
}

/**
 * Check whether the URL points to the E2E port in Core's local environment.
 *
 * @param {string} baseURL Test environment URL.
 * @return {boolean} Whether the URL points to the configured local environment.
 */
function isDefaultEnvironment( baseURL ) {
	const url = new URL( baseURL );
	const port =
		url.port || ( url.protocol === 'https:' ? '443' : '80' );
	const e2ePort = getE2EPort();

	return (
		[ 'localhost', '127.0.0.1' ].includes( url.hostname ) &&
		url.protocol === 'http:' &&
		port === e2ePort
	);
}

/**
 * Check whether a process is still running.
 *
 * @param {number} pid Process ID.
 * @return {boolean} Whether the process is running or its state cannot be verified.
 */
function isProcessRunning( pid ) {
	try {
		process.kill( pid, 0 );
		return true;
	} catch ( error ) {
		return error.code !== 'ESRCH';
	}
}

/**
 * Read the current run lock.
 *
 * @param {string} [lockFilePath] Lock file path.
 * @return {Promise<?{ pid: number, id: string }>} Current lock owner.
 */
async function readLock( lockFilePath = lockPath ) {
	try {
		const owner = JSON.parse( await readFile( lockFilePath, 'utf8' ) );
		if (
			! Number.isInteger( owner.pid ) || owner.pid <= 0 ||
			typeof owner.id !== 'string' ||
			! /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test( owner.id )
		) {
			throw new Error( 'Invalid E2E database lock.' );
		}

		return owner;
	} catch ( error ) {
		if ( error.code === 'ENOENT' ) {
			return null;
		}

		throw new Error( `Cannot safely read ${ lockFilePath }. ${ error.message }` );
	}
}

/**
 * Create a lock file with complete owner data using an atomic hard link.
 *
 * @param {{ pid: number, id: string }} owner          Lock owner.
 * @param {string}                      [lockFilePath] Lock file path.
 * @return {Promise<void>}
 */
async function createLock( owner, lockFilePath = lockPath ) {
	const temporaryPath = `${ lockFilePath }.${ owner.id }.tmp`;
	await writeFile( temporaryPath, JSON.stringify( owner ), { flag: 'wx' } );
	try {
		await link( temporaryPath, lockFilePath );
	} finally {
		await rm( temporaryPath, { force: true } );
	}
}

/**
 * Acquire the checkout-wide lock before preparing the disposable E2E site.
 *
 * @return {Promise<void>}
 */
async function acquireLock() {
	await mkdir( E2E_DIRECTORY, { recursive: true } );
	const owner = { pid: process.pid, id: randomUUID() };

	try {
		await createLock( owner );
		lockId = owner.id;
		return;
	} catch ( error ) {
		if ( error.code !== 'EEXIST' ) {
			throw error;
		}
	}

	const existingOwner = await readLock();
	if ( ! existingOwner ) {
		return acquireLock();
	}
	if ( isProcessRunning( existingOwner.pid ) ) {
		throw new Error(
			'Another E2E run is using this checkout. Wait for it to finish before starting another run.'
		);
	}

	// Elect one recovery process for this particular lock generation. Never
	// remove another recovery process's lock based on a previous read.
	const recoveryLockPath = `${ lockPath }.recovery-${ existingOwner.id }`;
	const recoveryOwner = { pid: process.pid, id: randomUUID() };
	try {
		await createLock( recoveryOwner, recoveryLockPath );
	} catch ( error ) {
		if ( error.code === 'EEXIST' ) {
			throw new Error(
				`E2E recovery is already locked at ${ recoveryLockPath }. Check its owner before removing a stale recovery lock.`
			);
		}
		throw error;
	}

	try {
		const currentOwner = await readLock();
		if ( ! currentOwner || currentOwner.id !== existingOwner.id ) {
			return await acquireLock();
		}
		if ( isProcessRunning( currentOwner.pid ) ) {
			throw new Error(
				'Another E2E run is using this checkout. Wait for it to finish before starting another run.'
			);
		}

		await rm( lockPath, { force: true } );
		try {
			await createLock( owner );
			lockId = owner.id;
		} catch ( error ) {
			if ( error.code !== 'EEXIST' ) {
				throw error;
			}
			return acquireLock();
		}
	} finally {
		const currentRecoveryOwner = await readLock( recoveryLockPath );
		if ( currentRecoveryOwner?.id === recoveryOwner.id ) {
			await rm( recoveryLockPath, { force: true } );
		}
	}
}

/**
 * Release the lock if this process still owns it.
 *
 * @return {Promise<void>}
 */
async function releaseLock() {
	if ( ! lockId ) {
		return;
	}

	const owner = await readLock();
	if ( owner?.id === lockId ) {
		await rm( lockPath, { force: true } );
	}
	lockId = undefined;
}

/**
 * Run a local environment script and report failures to the test runner.
 *
 * @param {string}   script Script name in tools/local-env/scripts.
 * @param {string[]} args   Script arguments.
 */
function runEnvironmentScript( script, args ) {
	const result = spawnSync(
		process.execPath,
		[ path.join( process.cwd(), 'tools/local-env/scripts', script ), ...args ],
		{ encoding: 'utf8', maxBuffer: 16 * 1024 * 1024 }
	);
	if ( result.error || result.status !== 0 ) {
		throw new Error( result.error?.message || result.stderr || result.stdout || `${ script } failed.` );
	}
}

/**
 * Restore a saved configuration, including after a run was interrupted.
 *
 * @return {Promise<boolean>} Whether a saved configuration was restored.
 */
async function restoreSavedConfiguration() {
	let state;
	try {
		state = JSON.parse( await readFile( statePath, 'utf8' ) );
	} catch ( error ) {
		if ( error.code === 'ENOENT' ) {
			return false;
		}

		throw error;
	}

	if (
		typeof state.lockId !== 'string' ||
		! /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(
			state.lockId
		) ||
		typeof state.localDir !== 'string'
	) {
		throw new Error(
			'Invalid saved database configuration; refusing to restore it.'
		);
	}
	const legacyConfiguration = ! [ 'separate', 'document-tree' ].includes(
		state.configurationMode
	);
	if (
		legacyConfiguration &&
		( typeof state.originalDbName !== 'string' ||
			! /^[A-Za-z0-9_-]+$/.test( state.originalDbName ) )
	) {
		throw new Error(
			'Invalid saved database name; refusing to restore it.'
		);
	}
	if (
		state.originalTablePrefix !== undefined &&
		( typeof state.originalTablePrefix !== 'string' ||
			! /^[A-Za-z0-9_]+$/.test( state.originalTablePrefix ) )
	) {
		throw new Error(
			'Invalid saved table prefix; refusing to restore it.'
		);
	}
	if (
		legacyConfiguration &&
		state.originalUploads !== null &&
		typeof state.originalUploads !== 'string'
	) {
		throw new Error(
			'Invalid saved uploads configuration; refusing to restore it.'
		);
	}
	if (
		legacyConfiguration &&
		state.originalCacheKeySalt !== null &&
		typeof state.originalCacheKeySalt !== 'string'
	) {
		throw new Error(
			'Invalid saved object-cache configuration; refusing to restore it.'
		);
	}

	const localDir = getLocalDir( state.localDir );

	if ( legacyConfiguration ) {
		wpCli(
			[ 'config', 'set', 'DB_NAME', state.originalDbName, '--type=constant' ],
			localDir
		);
		wpCli(
			[
				'config',
				'set',
				'table_prefix',
				state.originalTablePrefix || 'wp_',
				'--type=variable',
			],
			localDir
		);

		if ( state.originalUploads === null ) {
			wpCli( [ 'config', 'delete', 'UPLOADS', '--type=constant' ], localDir );
		} else {
			wpCli(
				[
					'config',
					'set',
					'UPLOADS',
					state.originalUploads,
					'--type=constant',
				],
				localDir
			);
		}

		if ( state.originalCacheKeySalt === null ) {
			wpCli(
				[ 'config', 'delete', 'WP_CACHE_KEY_SALT', '--type=constant' ],
				localDir
			);
		} else {
			wpCli(
				[
					'config',
					'set',
					'WP_CACHE_KEY_SALT',
					state.originalCacheKeySalt,
					'--type=constant',
				],
				localDir
			);
		}
	}

	if ( state.configurationMode === 'separate' ) {
		await removeE2EConfigRouter();
		await rm( legacyE2EConfigPath, { force: true } );
	}
	if ( state.configurationMode === 'document-tree' ) {
		if ( state.e2eLocalDir !== E2E_LOCAL_DIR ) {
			throw new Error(
				'Invalid saved E2E document root; refusing to remove it.'
			);
		}
		if ( state.servicesStarted ) {
			runEnvironmentScript( 'docker.js', [
				'stop', 'wordpress-develop-e2e', 'php-e2e', 'cli-e2e', 'memcached-e2e', 'mysql-e2e',
			] );
		}
		await removeE2EDocumentRoot( localDir, state.lockId );
		await removeE2EDocumentRoot( localDir, state.lockId, `${ E2E_LOCAL_DIR }-stage-${ state.lockId }` );
	}
	await rm(
		path.join( process.cwd(), `wp-config-e2e.${ state.lockId }.tmp.php` ),
		{ force: true }
	);
	await rm( statePath, { force: true } );
	return true;
}

/**
 * Set up the E2E suite with an isolated document tree, database and cache namespace.
 *
 * @param {string} baseURL Test environment URL.
 * @return {Promise<boolean>} Whether the local E2E site was prepared.
 */
async function setupE2EDatabase( baseURL ) {
	if ( ! isDefaultEnvironment( baseURL ) ) {
		throw new Error(
			'Core E2E tests require the local isolated E2E URL. Custom external WP_BASE_URL targets are not supported because the suite uses local WP-CLI and filesystem operations.'
		);
	}

	await acquireLock();
	let configurationMayBeMutated = false;

	try {
		// Recover configuration left behind if a previous run was interrupted.
		try {
			await readFile( statePath, 'utf8' );
			configurationMayBeMutated = true;
		} catch ( error ) {
			if ( error.code !== 'ENOENT' ) {
				throw error;
			}
		}
		if ( configurationMayBeMutated ) {
			await restoreSavedConfiguration();
			configurationMayBeMutated = false;
		}

		const localDir = getLocalDir();
		if ( localDir === E2E_LOCAL_DIR ) {
			throw new Error(
				'LOCAL_DIR cannot be the disposable E2E document root.'
			);
		}
		const developmentConfigFile = getDevelopmentConfigFile( localDir );
		try {
			await lstat(
				path.join( process.cwd(), localDir, 'wp-content/db.php' )
			);
			throw new Error(
				'The development site has a wp-content/db.php database drop-in; E2E setup does not support this configuration.'
			);
		} catch ( error ) {
			if ( error.code !== 'ENOENT' ) {
				throw error;
			}
		}
		const developmentContentDirectory = getConfigConstant(
			'WP_CONTENT_DIR',
			localDir,
			developmentConfigFile
		);
		if (
			developmentContentDirectory !== null &&
			path.posix.normalize( developmentContentDirectory.replace( /\\/g, '/' ) ) !==
				`/var/www/${ localDir }/wp-content`
		) {
			throw new Error(
				'The development config uses a custom WP_CONTENT_DIR; E2E setup requires the document-root content directory.'
			);
		}
		const originalDbName = wpCli(
			[ 'config', 'get', 'DB_NAME', '--type=constant' ],
			localDir,
			developmentConfigFile
		);
		if ( ! /^[A-Za-z0-9_-]+$/.test( originalDbName ) ) {
			throw new Error(
				'The development database name is not safe to change for E2E tests.'
			);
		}

		if ( originalDbName === E2E_DB_NAME ) {
			throw new Error(
				`The development environment already uses the E2E database (${ E2E_DB_NAME }). Refusing to reset it.`
			);
		}

		const originalUploads = getConfigConstant(
			'UPLOADS',
			localDir,
			developmentConfigFile
		);
		const originalCacheKeySalt = getConfigConstant(
			'WP_CACHE_KEY_SALT',
			localDir,
			developmentConfigFile
		);
		const originalTablePrefix = getConfigVariable(
			'table_prefix',
			localDir,
			developmentConfigFile
		);
		if ( ! originalTablePrefix || ! /^[A-Za-z0-9_]+$/.test( originalTablePrefix ) ) {
			throw new Error(
				'The development table prefix is not safe to copy to the E2E configuration.'
			);
		}

		const state = {
			lockId,
			localDir,
			e2eLocalDir: E2E_LOCAL_DIR,
			configurationMode: 'document-tree',
			servicesStarted: true,
			developmentConfigFile,
			originalDbName,
			originalTablePrefix,
			originalUploads,
			originalCacheKeySalt,
			isolationProbeFile: `wp-core-e2e-isolation-${ lockId }.php`,
			isolationProbeToken: randomUUID(),
		};

		const temporaryStatePath = `${ statePath }.${ lockId }.tmp`;
		await writeFile( temporaryStatePath, JSON.stringify( state ), 'utf8' );
		await rename( temporaryStatePath, statePath );
		configurationMayBeMutated = true;
		await createE2EDocumentRoot( localDir, state.lockId );
		await createE2EConfig( localDir, developmentConfigFile, baseURL );
		await createE2EIsolationProbe( state );

		// Start Compose only after acquiring the lock. Reset the database on the
		// dedicated E2E server without loading the development WordPress site.
		runEnvironmentScript( 'start.js', [ '--e2e' ] );
		runEnvironmentScript( 'docker.js', [
			'exec', 'mysql-e2e', 'sh', '-c',
			'if command -v mariadb >/dev/null 2>&1; then exec mariadb "$@"; else exec mysql "$@"; fi',
			'--', '-uroot', '-ppassword', '-e',
			`DROP DATABASE IF EXISTS ${ E2E_DB_NAME }; CREATE DATABASE ${ E2E_DB_NAME };`,
		] );

		wpCli(
			[
				'core',
				'install',
				`--url=${ new URL( baseURL ).origin }`,
				'--title=WordPress E2E Tests',
				`--admin_user=${ process.env.WP_USERNAME || 'admin' }`,
				`--admin_password=${ process.env.WP_PASSWORD || 'password' }`,
				'--admin_email=admin@example.com',
				'--skip-email',
			],
			E2E_LOCAL_DIR,
			E2E_CONFIG_FILE
		);
		wpCli(
			[ 'rewrite', 'structure', '/%year%/%monthnum%/%postname%/' ],
			E2E_LOCAL_DIR,
			E2E_CONFIG_FILE
		);
		await verifyE2EHTTP( baseURL, state );
	} catch ( error ) {
		if ( configurationMayBeMutated ) {
			try {
				await restoreSavedConfiguration();
				configurationMayBeMutated = false;
			} catch ( restoreError ) {
				error.message += ` Configuration restore also failed: ${ restoreError.message }`;
			}
		}

		await releaseLock();
		throw error;
	}

	return true;
}

/**
 * Discard the isolated E2E document tree and its saved setup state.
 *
 * @return {Promise<void>}
 */
async function restoreE2EDatabase() {
	// A failed setup or a rejected concurrent run must never tear down another run.
	if ( ! lockId ) {
		return;
	}
	let state;
	try {
		state = JSON.parse( await readFile( statePath, 'utf8' ) );
	} catch ( error ) {
		if ( error.code === 'ENOENT' ) {
			await releaseLock();
			return;
		}

		throw error;
	}
	if ( ! state || typeof state.lockId !== 'string' ) {
		throw new Error( 'Invalid saved E2E database lock; refusing to restore it.' );
	}

	const owner = await readLock();
	if ( ! owner || owner.id !== state.lockId ) {
		throw new Error(
			'Cannot restore E2E configuration because this process does not own the database lock.'
		);
	}

	if ( owner.pid !== process.pid ) {
		throw new Error(
			'Cannot restore E2E configuration from a process that does not own the database lock.'
		);
	}

	try {
		await restoreSavedConfiguration();
	} finally {
		await releaseLock();
	}
}

module.exports = {
	E2E_CONFIG_FILE,
	E2E_LOCAL_DIR,
	getBaseURL,
	getE2EDocumentRoot,
	assertE2EWritablePath,
	isDefaultEnvironment,
	restoreE2EDatabase,
	setTestBaseURL,
	setupE2EDatabase,
	verifyE2EHTTP,
};
