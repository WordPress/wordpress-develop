const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const childProcess = require( 'node:child_process' );
const {
	mkdtemp,
	mkdir,
	readFile,
	rm,
	symlink,
	unlink,
	utimes,
	writeFile,
} = require( 'node:fs/promises' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const databasePath = require.resolve( './database.js' );
const E2E_CONTENT_CONSTANTS = [
	'WP_CONTENT_DIR',
	'WP_PLUGIN_DIR',
	'WPMU_PLUGIN_DIR',
	'WP_CONTENT_URL',
	'WP_PLUGIN_URL',
	'WPMU_PLUGIN_URL',
];
const DEVELOPMENT_CONTENT_VALUES = {
	WP_CONTENT_DIR: '/var/www/build/wp-content',
	WP_PLUGIN_DIR: '/var/www/build/wp-content/plugins',
	WPMU_PLUGIN_DIR: '/var/www/build/wp-content/mu-plugins',
	WP_CONTENT_URL: 'http://localhost:8899/wp-content',
	WP_PLUGIN_URL: 'http://localhost:8899/wp-content/plugins',
	WPMU_PLUGIN_URL: 'http://localhost:8899/wp-content/mu-plugins',
};

/**
 * Load the database module without reusing its cached environment configuration.
 *
 * @return {Object} Database configuration API.
 */
function loadDatabase() {
	delete require.cache[ databasePath ];
	return require( databasePath );
}

test( 'passes the request host, including its port, to PHP', async () => {
	const nginxConfig = await readFile(
		path.join( process.cwd(), 'tools/local-env/default.template' ),
		'utf8'
	);
	assert.match( nginxConfig, /fastcgi_param HTTP_HOST \$http_host;/ );
} );

test( 'uses a separate local E2E port and classifies local URLs', ( t ) => {
	const { getBaseURL, isDefaultEnvironment, setTestBaseURL } = loadDatabase();
	const originalPort = process.env.LOCAL_PORT;
	const originalE2EPort = process.env.LOCAL_E2E_PORT;
	const originalBaseURL = process.env.WP_BASE_URL;
	t.after( () => {
		if ( originalPort === undefined ) {
			delete process.env.LOCAL_PORT;
		} else {
			process.env.LOCAL_PORT = originalPort;
		}
		if ( originalE2EPort === undefined ) {
			delete process.env.LOCAL_E2E_PORT;
		} else {
			process.env.LOCAL_E2E_PORT = originalE2EPort;
		}
		if ( originalBaseURL === undefined ) {
			delete process.env.WP_BASE_URL;
		} else {
			process.env.WP_BASE_URL = originalBaseURL;
		}
	} );

	process.env.LOCAL_PORT = '8899';
	delete process.env.LOCAL_E2E_PORT;
	delete process.env.WP_BASE_URL;
	assert.equal( getBaseURL(), 'http://localhost:8900/' );
	assert.equal( setTestBaseURL(), 'http://localhost:8900/' );
	assert.equal( process.env.WP_BASE_URL, 'http://localhost:8900/' );
	assert.equal( isDefaultEnvironment( 'http://localhost:8900' ), true );
	assert.equal( isDefaultEnvironment( 'http://127.0.0.1:8900' ), true );
	assert.equal( isDefaultEnvironment( 'http://localhost:8899' ), false );
	assert.equal( isDefaultEnvironment( 'http://localhost:8889' ), false );
	assert.equal( isDefaultEnvironment( 'https://localhost:8900' ), false );
	process.env.WP_BASE_URL = 'http://localhost:8899';
	assert.equal( getBaseURL(), 'http://localhost:8900/' );
	assert.equal( setTestBaseURL(), 'http://localhost:8900/' );
	assert.equal( isDefaultEnvironment( getBaseURL() ), true );
	process.env.LOCAL_E2E_PORT = '8899';
	assert.throws( () => getBaseURL(), /distinct valid TCP ports/ );
} );

test( 'rejects custom test sites before local CLI or filesystem changes', async ( t ) => {
	const { setupE2EDatabase } = loadDatabase();
	const originalIsolation = process.env.WP_E2E_ISOLATED;
	t.after( () => {
		if ( originalIsolation === undefined ) {
			delete process.env.WP_E2E_ISOLATED;
		} else {
			process.env.WP_E2E_ISOLATED = originalIsolation;
		}
	} );

	process.env.WP_E2E_ISOLATED = 'true';
	await assert.rejects(
		setupE2EDatabase( 'https://wordpress.example.test' ),
		/Custom external WP_BASE_URL targets are not supported/i
	);
} );

test( 'rejects HTTP responses that do not prove the E2E tree and database', async ( t ) => {
	const { verifyE2EHTTP } = loadDatabase();
	let isolation = {
		token: 'expected-token',
		database: 'wordpress_develop_e2e',
		documentRootIsolated: false,
		contentDirectoryIsolated: true,
		home: 'http://localhost:8900/',
		site: 'http://localhost:8900/',
	};
	t.mock.method( globalThis, 'fetch', async () => ( {
		status: 200,
		json: async () => isolation,
	} ) );

	for ( const property of [
		'documentRootIsolated',
		'contentDirectoryIsolated',
	] ) {
		isolation = {
			...isolation,
			documentRootIsolated: true,
			contentDirectoryIsolated: true,
			[ property ]: false,
		};
		await assert.rejects(
			verifyE2EHTTP( 'http://localhost:8900', {
				isolationProbeFile: 'wp-core-e2e-isolation-test.php',
				isolationProbeToken: 'expected-token',
			} ),
			/HTTP target is not the isolated E2E document tree and database/
		);
	}
} );

test( 'isolates database setup and rejects another run in the same checkout', async ( t ) => {
	const originalCwd = process.cwd();
	const originalEnvironment = {
		LOCAL_DIR: process.env.LOCAL_DIR,
		LOCAL_PORT: process.env.LOCAL_PORT,
		LOCAL_E2E_PORT: process.env.LOCAL_E2E_PORT,
		LOCAL_PHP_MEMCACHED: process.env.LOCAL_PHP_MEMCACHED,
		WP_BASE_URL: process.env.WP_BASE_URL,
	};
	const testRoot = await mkdtemp( path.join( os.tmpdir(), 'wp-e2e-database-' ) );
	await mkdir( path.join( testRoot, 'tests/e2e' ), { recursive: true } );
	await mkdir( path.join( testRoot, 'build/wp-content' ), { recursive: true } );
	await writeFile(
		path.join( testRoot, 'wp-config.php' ),
		"<?php\ndefine( 'DB_NAME', 'root_config_should_not_be_used' );\n$table_prefix = 'root_';\n"
	);
	const developmentConfig =
		"<?php\ndeclare(strict_types=1);\ndefine( 'DB_NAME', 'wordpress_develop' );\ndefine( 'ABSPATH', '/var/www/build/' );\ndefine( 'WP_CONTENT_DIR', '/var/www/build/wp-content' );\ndefine( 'WP_PLUGIN_DIR', '/var/www/build/wp-content/plugins' );\ndefine( 'WPMU_PLUGIN_DIR', '/var/www/build/wp-content/mu-plugins' );\ndefine( 'WP_HOME', 'http://localhost:8899' );\ndefine( 'WP_SITEURL', 'http://localhost:8899' );\ndefine( 'WP_CONTENT_URL', 'http://localhost:8899/wp-content' );\ndefine( 'WP_PLUGIN_URL', 'http://localhost:8899/wp-content/plugins' );\ndefine( 'WPMU_PLUGIN_URL', 'http://localhost:8899/wp-content/mu-plugins' );\ndefine( 'CUSTOM_USER_TABLE', 'dev_users' );\ndefine( 'CUSTOM_USER_META_TABLE', 'dev_usermeta' );\n$table_prefix = 'dev_';\n";
	await writeFile( path.join( testRoot, 'build/index.php' ), '<?php // isolated source' );
	await writeFile(
		path.join( testRoot, 'build/wp-config.php' ),
		developmentConfig
	);
	process.chdir( testRoot );
	process.env.LOCAL_DIR = 'build';
	process.env.LOCAL_PORT = '8899';
	process.env.LOCAL_E2E_PORT = '8900';
	process.env.LOCAL_PHP_MEMCACHED = 'false';
	delete process.env.WP_BASE_URL;

	const commands = [];
	const deletedConfigConstants = new Set();
	t.mock.method( childProcess, 'spawnSync', ( _command, args ) => {
		commands.push( args );
		if (
			args.includes( 'delete' ) &&
			[ 'CUSTOM_USER_TABLE', 'CUSTOM_USER_META_TABLE', ...E2E_CONTENT_CONSTANTS ].some( ( name ) =>
				args.includes( name )
			)
		) {
			deletedConfigConstants.add(
				[ 'CUSTOM_USER_TABLE', 'CUSTOM_USER_META_TABLE', ...E2E_CONTENT_CONSTANTS ].find(
					( name ) => args.includes( name )
				)
			);
			return { status: 0, stdout: '', stderr: '' };
		}
		if ( args.includes( 'get' ) && args.includes( 'DB_NAME' ) ) {
			return {
				status: 0,
				stdout: args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
					? 'wordpress_develop_e2e'
					: 'wordpress_develop',
				stderr: '',
			};
		}
		if (
			args.includes( 'get' ) &&
			args.includes( 'UPLOADS' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		) {
			return { status: 0, stdout: 'wp-content/uploads-e2e', stderr: '' };
		}
		const contentConstant = E2E_CONTENT_CONSTANTS.find( ( name ) =>
			args.includes( name )
		);
		if ( args.includes( 'get' ) && contentConstant ) {
			if ( deletedConfigConstants.has( contentConstant ) ) {
				return {
					status: 1,
					stdout: '',
					stderr: 'The constant is not defined.',
				};
			}
			return {
				status: 0,
				stdout: DEVELOPMENT_CONTENT_VALUES[ contentConstant ],
				stderr: '',
			};
		}
		if (
			args.includes( 'get' ) &&
			( args.includes( 'UPLOADS' ) ||
				args.includes( 'WP_CACHE_KEY_SALT' ) )
		) {
			return {
				status: 1,
				stdout: '',
				stderr: 'The constant is not defined.',
			};
		}
		if ( args.includes( 'get' ) && args.includes( 'table_prefix' ) ) {
			return {
				status: 0,
				stdout: args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
					? 'wp_'
					: 'dev_',
				stderr: '',
			};
		}
		if ( args.includes( 'get' ) && args.includes( 'WP_HOME' ) ) {
			return { status: 0, stdout: 'http://localhost:8900', stderr: '' };
		}
		if ( args.includes( 'get' ) && args.includes( 'WP_SITEURL' ) ) {
			return { status: 0, stdout: 'http://localhost:8900', stderr: '' };
		}
		if ( args.includes( 'get' ) && args.includes( 'memcached_servers' ) ) {
			return { status: 0, stdout: 'array( array( memcached-e2e, 11211 ) )', stderr: '' };
		}
		if ( args.includes( 'get' ) && args.includes( 'CUSTOM_USER_TABLE' ) ) {
			if ( deletedConfigConstants.has( 'CUSTOM_USER_TABLE' ) ) {
				return { status: 1, stdout: '', stderr: 'The constant is not defined.' };
			}
			return { status: 0, stdout: 'dev_users', stderr: '' };
		}
		if ( args.includes( 'get' ) && args.includes( 'CUSTOM_USER_META_TABLE' ) ) {
			if ( deletedConfigConstants.has( 'CUSTOM_USER_META_TABLE' ) ) {
				return { status: 1, stdout: '', stderr: 'The constant is not defined.' };
			}
			return { status: 0, stdout: 'dev_usermeta', stderr: '' };
		}
		return { status: 0, stdout: '', stderr: '' };
	} );
	t.mock.method( globalThis, 'fetch', async ( url ) => {
		const state = JSON.parse(
			await readFile(
				path.join( testRoot, 'tests/e2e/.database-state.json' ),
				'utf8'
			)
		);
		assert.equal( new URL( url ).origin, 'http://localhost:8900' );
		assert.equal(
			path.basename( new URL( url ).pathname ),
			state.isolationProbeFile
		);
		return {
			status: 200,
			json: async () => ( {
				token: state.isolationProbeToken,
				database: 'wordpress_develop_e2e',
				documentRootIsolated: true,
				contentDirectoryIsolated: true,
				home: 'http://localhost:8900/',
				site: 'http://localhost:8900/',
			} ),
		};
	} );

	const database = loadDatabase();
	t.after( async () => {
		process.chdir( originalCwd );
		for ( const [ key, value ] of Object.entries( originalEnvironment ) ) {
			if ( value === undefined ) {
				delete process.env[ key ];
			} else {
				process.env[ key ] = value;
			}
		}
		const resolvedTestRoot = path.resolve( testRoot );
		assert.ok( resolvedTestRoot.startsWith( `${ path.resolve( os.tmpdir() ) }${ path.sep }` ) );
		await rm( resolvedTestRoot, { recursive: true, force: true } );
	} );

	assert.equal(
		await database.setupE2EDatabase( 'http://localhost:8900' ),
		true
	);
	assert.equal(
		await readFile( path.join( testRoot, 'wp-config.php' ), 'utf8' ),
		"<?php\ndefine( 'DB_NAME', 'root_config_should_not_be_used' );\n$table_prefix = 'root_';\n"
	);
	assert.equal(
		await readFile( path.join( testRoot, 'build/wp-config.php' ), 'utf8' ),
		developmentConfig
	);
	assert.equal(
		await readFile( path.join( testRoot, 'build-e2e/index.php' ), 'utf8' ),
		'<?php // isolated source'
	);
	const e2eConfig = await readFile(
		path.join( testRoot, 'build-e2e/wp-config.php' ),
		'utf8'
	);
	assert.match( e2eConfig, /declare\(strict_types=1\);/ );
	assert.match( e2eConfig, /\$table_prefix = 'dev_';/ );
	const firstRunCommandCount = commands.length;
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/Another E2E run is using this checkout/
	);
	assert.equal( commands.length, firstRunCommandCount );
	assert.ok( commands.some( ( args ) => args.includes( '--path=/var/www/build' ) ) );
	assert.ok(
		commands.some( ( args ) =>
			args.includes( '--path=/var/www/build-e2e' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'eval' ) &&
			args.includes( '--url=http://localhost:8899' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build/wp-config.php' ) &&
			args.some(
				( arg ) =>
					arg.includes(
						'DROP DATABASE IF EXISTS wordpress_develop_e2e'
					) &&
					arg.includes(
						'CREATE DATABASE wordpress_develop_e2e'
					)
			)
		)
	);
	assert.equal(
		commands.some( ( args ) => args.includes( 'db' ) ),
		false
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'WP_CACHE_KEY_SALT' ) &&
			args.includes( 'set' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'DB_NAME' ) &&
			args.includes( 'wordpress_develop_e2e' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'set' ) &&
			args.includes( 'ABSPATH' ) &&
			args.includes( '/var/www/build-e2e/' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		),
		'Expected ABSPATH to target the isolated E2E document root.'
	);
	for ( const name of E2E_CONTENT_CONSTANTS ) {
		assert.ok(
			commands.some( ( args ) =>
				args.includes( name ) &&
				args.includes( 'delete' ) &&
				args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
			),
			`Expected ${ name } to be removed from the copied E2E config.`
		);
	}
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'memcached_servers' ) &&
			args.some( ( arg ) => arg.includes( 'memcached-e2e' ) )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'table_prefix' ) &&
			args.includes( 'wp_' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'WP_HOME' ) &&
			args.includes( 'http://localhost:8900' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'WP_SITEURL' ) &&
			args.includes( 'http://localhost:8900' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'CUSTOM_USER_TABLE' ) &&
			args.includes( 'delete' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'CUSTOM_USER_META_TABLE' ) &&
			args.includes( 'delete' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'install' ) &&
			args.includes( '--url=http://localhost:8900' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' ) &&
			args.includes( '--path=/var/www/build-e2e' )
		)
	);
	const savedState = JSON.parse(
		await readFile(
			path.join( testRoot, 'tests/e2e/.database-state.json' ),
			'utf8'
		)
	);
	assert.match(
		await readFile(
			path.join( testRoot, 'build-e2e', savedState.isolationProbeFile ),
			'utf8'
		),
		new RegExp( savedState.isolationProbeToken )
	);

	await database.restoreE2EDatabase();
	assert.doesNotMatch(
		await readFile( path.join( testRoot, 'wp-config.php' ), 'utf8' ),
		/BEGIN WP Core E2E config routing/
	);
	await assert.rejects(
		readFile( path.join( testRoot, 'build-e2e' ) ),
		{ code: 'ENOENT' }
	);

	const existingDocumentRoot = path.join( testRoot, 'build-e2e' );
	const existingFile = path.join( existingDocumentRoot, 'keep.txt' );
	await mkdir( existingDocumentRoot );
	await writeFile( existingFile, 'keep this file' );
	let commandCount = commands.length;
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/build-e2e already exists; refusing to overwrite/
	);
	assert.equal( await readFile( existingFile, 'utf8' ), 'keep this file' );
	assert.equal(
		commands.slice( commandCount ).some( ( args ) =>
			args.some( ( arg ) => arg.includes( 'DROP DATABASE IF EXISTS wordpress_develop_e2e' ) )
		),
		false
	);

	const staleState = {
		lockId: '11111111-1111-4111-8111-111111111111',
		localDir: 'build',
		e2eLocalDir: 'build-e2e',
		configurationMode: 'document-tree',
		originalDbName: 'wordpress_develop',
		originalTablePrefix: 'dev_',
		originalUploads: null,
		originalCacheKeySalt: null,
	};
	await writeFile(
		path.join( testRoot, 'tests/e2e/.database-state.json' ),
		JSON.stringify( staleState )
	);
	commandCount = commands.length;
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/build-e2e already exists; refusing to overwrite/
	);
	assert.equal( await readFile( existingFile, 'utf8' ), 'keep this file' );
	assert.equal(
		commands.slice( commandCount ).some( ( args ) =>
			args.some( ( arg ) => arg.includes( 'DROP DATABASE IF EXISTS wordpress_develop_e2e' ) )
		),
		false
	);

	await rm( existingDocumentRoot, { recursive: true } );
	const developmentMuPlugins = path.join( testRoot, 'development-mu-plugins' );
	const sourceMuPlugins = path.join( testRoot, 'build/wp-content/mu-plugins' );
	const developmentPlugin = path.join( developmentMuPlugins, 'keep.php' );
	await mkdir( developmentMuPlugins );
	await writeFile( developmentPlugin, '<?php // development plugin' );
	await symlink(
		developmentMuPlugins,
		sourceMuPlugins,
		process.platform === 'win32' ? 'junction' : 'dir'
	);
	commandCount = commands.length;
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/E2E writable path is symlinked in the development tree/
	);
	assert.equal(
		await readFile( developmentPlugin, 'utf8' ),
		'<?php // development plugin'
	);
	assert.equal(
		commands.slice( commandCount ).some( ( args ) =>
			args.some( ( arg ) => arg.includes( 'DROP DATABASE IF EXISTS wordpress_develop_e2e' ) )
		),
		false
	);
	await unlink( sourceMuPlugins );
} );

test( 'recovers a stale setup marker after its source is removed', async ( t ) => {
	const originalCwd = process.cwd();
	const originalEnvironment = {
		LOCAL_DIR: process.env.LOCAL_DIR,
		LOCAL_PORT: process.env.LOCAL_PORT,
		LOCAL_E2E_PORT: process.env.LOCAL_E2E_PORT,
		LOCAL_PHP_MEMCACHED: process.env.LOCAL_PHP_MEMCACHED,
		WP_BASE_URL: process.env.WP_BASE_URL,
	};
	const testRoot = await mkdtemp( path.join( os.tmpdir(), 'wp-e2e-recovery-' ) );
	const e2eDirectory = path.join( testRoot, 'tests/e2e' );
	const interruptedLockId = '11111111-1111-4111-8111-111111111111';
	await mkdir( e2eDirectory, { recursive: true } );
	await mkdir( path.join( testRoot, 'build/wp-content' ), { recursive: true } );
	await writeFile( path.join( testRoot, 'build/index.php' ), '<?php // source' );
	await mkdir( path.join( testRoot, 'src/wp-content' ), { recursive: true } );
	await writeFile( path.join( testRoot, 'src/index.php' ), '<?php // current source' );
	await writeFile(
		path.join( testRoot, 'src/wp-config.php' ),
		"<?php\ndefine( 'DB_NAME', 'wordpress_develop' );\n$table_prefix = 'wp_';\n"
	);
	await writeFile(
		path.join( testRoot, 'wp-config.php' ),
		"<?php\ndefine( 'DB_NAME', 'wordpress_develop' );\n$table_prefix = 'wp_';\n"
	);
	const previousE2EDocumentRoot = path.join( testRoot, 'build-e2e' );
	await mkdir( previousE2EDocumentRoot );
	await writeFile(
		path.join( previousE2EDocumentRoot, '.e2e-document-root-owner' ),
		interruptedLockId
	);
	await writeFile( path.join( previousE2EDocumentRoot, 'stale.txt' ), 'stale E2E tree' );
	await writeFile(
		path.join( e2eDirectory, '.database-state.json' ),
		JSON.stringify( {
			lockId: interruptedLockId,
			localDir: 'build',
			e2eLocalDir: 'build-e2e',
			configurationMode: 'document-tree',
			originalDbName: 'wordpress_develop',
			originalTablePrefix: 'wp_',
			originalUploads: null,
			originalCacheKeySalt: null,
		} )
	);
	await writeFile(
		path.join( testRoot, `wp-config-e2e.${ interruptedLockId }.tmp.php` ),
		'<?php // interrupted temporary config'
	);
	await writeFile(
		path.join( e2eDirectory, '.database-lock' ),
		JSON.stringify( {
			pid: 999999999,
			id: interruptedLockId,
		} )
	);
	const recoveryLockPath = path.join( e2eDirectory, '.database-lock.recovery' );
	await writeFile( recoveryLockPath, '' );
	const oldTime = new Date( Date.now() - 60_000 );
	await utimes( recoveryLockPath, oldTime, oldTime );

	process.chdir( testRoot );
	process.env.LOCAL_DIR = 'src';
	process.env.LOCAL_PORT = '8899';
	process.env.LOCAL_E2E_PORT = '8900';
	process.env.LOCAL_PHP_MEMCACHED = 'false';
	delete process.env.WP_BASE_URL;
	await rm( path.join( testRoot, 'build' ), { recursive: true } );
	t.mock.method( process, 'kill', ( pid ) => {
		if ( pid !== process.pid ) {
			const error = new Error( 'Process not found.' );
			error.code = 'ESRCH';
			throw error;
		}
	} );
	const deletedE2EConfigConstants = new Set();
	t.mock.method( childProcess, 'spawnSync', ( _command, args ) => {
		if (
			args.includes( 'delete' ) &&
			E2E_CONTENT_CONSTANTS.some( ( name ) => args.includes( name ) )
		) {
			deletedE2EConfigConstants.add(
				E2E_CONTENT_CONSTANTS.find( ( name ) => args.includes( name ) )
			);
			return { status: 0, stdout: '', stderr: '' };
		}
		if ( args.includes( 'get' ) && args.includes( 'DB_NAME' ) ) {
			return {
				status: 0,
				stdout: args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
					? 'wordpress_develop_e2e'
					: 'wordpress_develop',
				stderr: '',
			};
		}
		if ( args.includes( 'get' ) && args.includes( 'table_prefix' ) ) {
			return { status: 0, stdout: 'wp_', stderr: '' };
		}
		if ( args.includes( 'get' ) && args.includes( 'UPLOADS' ) ) {
			return args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
				? { status: 0, stdout: 'wp-content/uploads-e2e', stderr: '' }
				: { status: 1, stdout: '', stderr: 'The constant is not defined.' };
		}
		if ( args.includes( 'get' ) && args.includes( 'WP_HOME' ) ) {
			return { status: 0, stdout: 'http://localhost:8900', stderr: '' };
		}
		if ( args.includes( 'get' ) && args.includes( 'WP_SITEURL' ) ) {
			return { status: 0, stdout: 'http://localhost:8900', stderr: '' };
		}
		const contentConstant = E2E_CONTENT_CONSTANTS.find( ( name ) =>
			args.includes( name )
		);
		if ( args.includes( 'get' ) && contentConstant ) {
			if ( deletedE2EConfigConstants.has( contentConstant ) ) {
				return {
					status: 1,
					stdout: '',
					stderr: 'The constant is not defined.',
				};
			}
			return {
				status: 0,
				stdout: DEVELOPMENT_CONTENT_VALUES[ contentConstant ],
				stderr: '',
			};
		}
		if ( args.includes( 'get' ) && args.includes( 'memcached_servers' ) ) {
			return { status: 0, stdout: 'array( array( memcached-e2e, 11211 ) )', stderr: '' };
		}
		if (
			args.includes( 'get' ) &&
			( args.includes( 'UPLOADS' ) ||
				args.includes( 'WP_CACHE_KEY_SALT' ) )
		) {
			return {
				status: 1,
				stdout: '',
				stderr: 'The constant is not defined.',
			};
		}
		if (
			args.includes( 'get' ) &&
			[ 'CUSTOM_USER_TABLE', 'CUSTOM_USER_META_TABLE' ].some( ( name ) =>
				args.includes( name )
			)
		) {
			return { status: 1, stdout: '', stderr: 'The constant is not defined.' };
		}
		return { status: 0, stdout: '', stderr: '' };
	} );
	t.mock.method( globalThis, 'fetch', async () => {
		const state = JSON.parse(
			await readFile(
				path.join( testRoot, 'tests/e2e/.database-state.json' ),
				'utf8'
			)
		);
		return {
			status: 200,
			json: async () => ( {
				token: state.isolationProbeToken,
				database: 'wordpress_develop_e2e',
				documentRootIsolated: true,
				contentDirectoryIsolated: true,
				home: 'http://localhost:8900/',
				site: 'http://localhost:8900/',
			} ),
		};
	} );

	const database = loadDatabase();
	t.after( async () => {
		process.chdir( originalCwd );
		for ( const [ key, value ] of Object.entries( originalEnvironment ) ) {
			if ( value === undefined ) {
				delete process.env[ key ];
			} else {
				process.env[ key ] = value;
			}
		}
		const resolvedTestRoot = path.resolve( testRoot );
		assert.ok( resolvedTestRoot.startsWith( `${ path.resolve( os.tmpdir() ) }${ path.sep }` ) );
		await rm( resolvedTestRoot, { recursive: true, force: true } );
	} );

	assert.equal(
		await database.setupE2EDatabase( 'http://localhost:8900' ),
		true
	);
	const recoveredState = JSON.parse(
		await readFile(
			path.join( e2eDirectory, '.database-state.json' ),
			'utf8'
		)
	);
	assert.equal( recoveredState.localDir, 'src' );
	assert.notEqual( recoveredState.lockId, interruptedLockId );
	assert.equal(
		JSON.parse(
			await readFile( path.join( e2eDirectory, '.database-lock' ), 'utf8' )
		).id,
		recoveredState.lockId
	);
	await assert.rejects(
		readFile( recoveryLockPath ),
		{ code: 'ENOENT' }
	);
	assert.equal(
		await readFile(
			path.join( testRoot, 'build-e2e/.e2e-document-root-owner' ),
			'utf8'
		),
		recoveredState.lockId
	);
	assert.equal(
		await readFile( path.join( testRoot, 'build-e2e/index.php' ), 'utf8' ),
		'<?php // current source'
	);
	await assert.rejects(
		readFile( path.join( testRoot, 'build-e2e/stale.txt' ) ),
		{ code: 'ENOENT' }
	);
	await assert.rejects(
		readFile( path.join( testRoot, 'build/index.php' ) ),
		{ code: 'ENOENT' }
	);
	assert.match(
		await readFile( path.join( testRoot, 'build-e2e/wp-config.php' ), 'utf8' ),
		/\$table_prefix = 'wp_';/
	);
	assert.doesNotMatch(
		await readFile( path.join( testRoot, 'build-e2e/wp-config.php' ), 'utf8' ),
		/wp_e2e_/
	);
	await assert.rejects(
		readFile( path.join( testRoot, `wp-config-e2e.${ interruptedLockId }.tmp.php` ) ),
		{ code: 'ENOENT' }
	);
	await database.restoreE2EDatabase();
} );
