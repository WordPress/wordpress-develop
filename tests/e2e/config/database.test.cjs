const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const childProcess = require( 'node:child_process' );
const {
	mkdtemp,
	lstat,
	mkdir,
	readFile,
	rm,
	symlink,
	unlink,
	writeFile,
} = require( 'node:fs/promises' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const localEnvUtils = require( path.join(
	process.cwd(),
	'tools/local-env/scripts/utils.js'
) );
const databasePath = require.resolve( './database.js' );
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

test( 'starts E2E with a non-mutating local environment command', async () => {
	const packageJson = JSON.parse(
		await readFile( path.join( process.cwd(), 'package.json' ), 'utf8' )
	);
	assert.equal(
		packageJson.scripts[ 'env:e2e:start' ],
		'node ./tools/local-env/scripts/start.js --e2e'
	);
	assert.match(
		await readFile( path.join( process.cwd(), 'tests/e2e/playwright.config.js' ), 'utf8' ),
		/webServer: undefined/
	);
	const startScript = await readFile(
		path.join( process.cwd(), 'tools/local-env/scripts/start.js' ),
		'utf8'
	);
	assert.match( startScript, /process\.argv\.includes\( '--e2e' \)/ );
	assert.match( startScript, /get_startup_containers\(\s*isE2EStartup/ );
	assert.match( startScript, /get_forwarded_ports\(\s*isE2EStartup/ );
	assert.match(
		startScript,
		/startContainers\( \[ 'up', '--quiet-pull', '-d', \.\.\.containers \] \)/
	);
	assert.ok(
		startScript.indexOf( 'if ( ! isE2EStartup ) {' ) <
			startScript.indexOf( "'composer', 'update'" )
	);
} );

test( 'E2E startup does not reuse a stopped development PHP service', async () => {
	const compose = await readFile( path.join( process.cwd(), 'docker-compose.yml' ), 'utf8' );
	const e2eWeb = compose.split( '\n  wordpress-develop-e2e:' )[ 1 ].split( '\n  php:' )[ 0 ];
	const e2ePhp = compose.split( '\n  php-e2e:' )[ 1 ].split( '\n  mysql:' )[ 0 ];
	const e2eCli = compose.split( '\n  cli-e2e:' )[ 1 ].split( '\n  memcached:' )[ 0 ];

	assert.match( e2eWeb, /LOCAL_PHP_HOST: php-e2e/ );
	assert.match( e2eWeb, /envsubst .+\$\$LOCAL_PHP_HOST/ );
	assert.match( e2eWeb, /depends_on:\s+php-e2e:/ );
	assert.match( e2ePhp, /command: php-fpm/ );
	assert.match( e2eCli, /depends_on:\s+mysql-e2e:\s+condition: service_healthy/ );
	assert.match( e2eWeb, /mysql-e2e:/ );
	assert.match( compose.split( '\n  mysql-e2e:' )[ 1 ].split( '\n  cli:' )[ 0 ], /tmpfs:/ );
	assert.doesNotMatch( e2eCli, /\n\s+php:/ );
	assert.match(
		await readFile( path.join( process.cwd(), 'tools/local-env/default.template' ), 'utf8' ),
		/fastcgi_pass \$\{LOCAL_PHP_HOST\}:9000;/
	);
} );

test( 'stops only the checkout E2E services independently of development', async () => {
	const { scripts } = JSON.parse(
		await readFile( path.join( process.cwd(), 'package.json' ), 'utf8' )
	);
	const services = [
		'wordpress-develop-e2e',
		'php-e2e',
		'cli-e2e',
		'memcached-e2e',
		'mysql-e2e',
	];
	assert.equal(
		scripts[ 'env:e2e:stop' ],
		`node ./tools/local-env/scripts/docker.js stop ${ services.join( ' ' ) }`
	);
	assert.equal( scripts[ 'env:stop' ], 'node ./tools/local-env/scripts/docker.js down' );
} );

test( 'attaches only E2E services and forwards only the selected port', () => {
	assert.deepEqual(
		localEnvUtils.get_startup_containers( false, false ),
		[ 'wordpress-develop', 'cli' ]
	);
	assert.deepEqual(
		localEnvUtils.get_startup_containers( false, true ),
		[ 'wordpress-develop', 'cli', 'memcached' ]
	);
	assert.deepEqual(
		localEnvUtils.get_startup_containers( true, false ),
		[ 'wordpress-develop-e2e', 'php-e2e', 'cli-e2e' ]
	);
	assert.deepEqual(
		localEnvUtils.get_startup_containers( true, true ),
		[ 'wordpress-develop-e2e', 'php-e2e', 'cli-e2e', 'memcached-e2e' ]
	);
	assert.deepEqual(
		localEnvUtils.get_startup_compose_args(
			false,
			localEnvUtils.get_startup_containers( false, false )
		),
		[ 'up', '--quiet-pull', '-d', 'wordpress-develop', 'cli' ]
	);
	assert.deepEqual(
		localEnvUtils.get_startup_compose_args(
			true,
			localEnvUtils.get_startup_containers( true, true )
		),
		[ 'up', '--quiet-pull', '-d', 'wordpress-develop-e2e', 'php-e2e', 'cli-e2e', 'memcached-e2e' ]
	);
	assert.deepEqual(
		localEnvUtils.get_forwarded_ports( false, '8889', '8890' ),
		[ '8889' ]
	);
	assert.deepEqual(
		localEnvUtils.get_forwarded_ports( true, '8889', '8890' ),
		[ '8890' ]
	);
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
		text: async () => JSON.stringify( isolation ),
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
	await mkdir( path.join( testRoot, 'tests/phpunit/includes' ), { recursive: true } );
	await mkdir( path.join( testRoot, 'build/wp-content' ), { recursive: true } );
	await writeFile(
		path.join( testRoot, 'build/wp-content/object-cache.php' ),
		'<?php // development object-cache.php'
	);
	await writeFile(
		path.join( testRoot, 'tests/phpunit/includes/object-cache.php' ),
		'<?php // E2E cache drop-in'
	);
	await writeFile(
		path.join( testRoot, 'wp-config.php' ),
		"<?php\ndefine( 'DB_NAME', 'root_config_should_not_be_used' );\n$table_prefix = 'root_';\n"
	);
	const developmentConfig = [
		'<?php',
		'declare(strict_types=1);',
		"define( 'DB_NAME', 'wordpress_develop' );",
		"define( 'DB_USER', 'root' );",
		"define( 'DB_PASSWORD', 'dev-secret' );",
		"define( 'DB_HOST', 'mysql' );",
		"define( 'DB_CHARSET', 'utf8mb4' );",
		"define( 'DB_COLLATE', '' );",
		"define( 'ABSPATH', '/var/www/build/' );",
		"define( 'WP_CONTENT_DIR', '/var/www/build/wp-content' );",
		"define( 'WP_PLUGIN_DIR', '/var/www/build/wp-content/plugins' );",
		"define( 'WPMU_PLUGIN_DIR', '/var/www/build/wp-content/mu-plugins' );",
		"define( 'WP_HOME', 'http://localhost:8899' );",
		"define( 'WP_SITEURL', 'http://localhost:8899' );",
		"define( 'WP_CONTENT_URL', 'http://localhost:8899/wp-content' );",
		"define( 'WP_PLUGIN_URL', 'http://localhost:8899/wp-content/plugins' );",
		"define( 'WPMU_PLUGIN_URL', 'http://localhost:8899/wp-content/mu-plugins' );",
		"define( 'WP_LANG_DIR', '/var/www/build/wp-content/languages' );",
		"define( 'WP_DEBUG_LOG', '/var/www/build/wp-content/debug.log' );",
		"define( 'WP_CACHE_KEY_SALT', 'development-salt-' );",
		"define( 'MULTISITE', true );",
		"define( 'SUBDOMAIN_INSTALL', true );",
		"define( 'CUSTOM_USER_TABLE', 'dev_users' );",
		"define( 'CUSTOM_USER_META_TABLE', 'dev_usermeta' );",
		"$table_prefix = 'dev_';",
	].join( '\n' ) + '\n';
	await writeFile( path.join( testRoot, 'build/index.php' ), '<?php // isolated source' );
	await writeFile( path.join( testRoot, 'development-config.php' ), developmentConfig );
	let sourceConfigIsSymlink = false;
	try {
		await symlink(
			'../development-config.php',
			path.join( testRoot, 'build/wp-config.php' ),
			'file'
		);
		sourceConfigIsSymlink = true;
	} catch ( error ) {
		if ( process.platform !== 'win32' || error.code !== 'EPERM' ) {
			throw error;
		}
		await writeFile( path.join( testRoot, 'build/wp-config.php' ), developmentConfig );
	}
	process.chdir( testRoot );
	process.env.LOCAL_DIR = 'build';
	process.env.LOCAL_PORT = '8899';
	process.env.LOCAL_E2E_PORT = '8900';
	process.env.LOCAL_PHP_MEMCACHED = 'true';
	delete process.env.WP_BASE_URL;

	const commands = [];
	let developmentContentDirectory = '/var/www/build/wp-content';
	t.mock.method( childProcess, 'spawnSync', ( _command, args ) => {
		commands.push( args );
		if ( args.includes( 'get' ) && args.includes( 'SCRIPT_DEBUG' ) ) {
			return { status: 0, stdout: 'true', stderr: '' };
		}
		const developmentDatabaseConstants = {
			DB_USER: 'root',
			DB_PASSWORD: 'dev-secret',
			DB_HOST: 'mysql',
			DB_CHARSET: 'utf8mb4',
			DB_COLLATE: '',
		};
		const databaseConstant = Object.keys( developmentDatabaseConstants ).find( ( name ) =>
			args.includes( name )
		);
		if ( args.includes( 'get' ) && databaseConstant ) {
			return {
				status: 0,
				stdout: developmentDatabaseConstants[ databaseConstant ],
				stderr: '',
			};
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
		if ( args.includes( 'get' ) && args.includes( 'WP_CONTENT_DIR' ) ) {
			return { status: 0, stdout: developmentContentDirectory, stderr: '' };
		}
		if (
			args.includes( 'get' ) &&
			args.includes( 'UPLOADS' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		) {
			return { status: 0, stdout: 'wp-content/uploads-e2e', stderr: '' };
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
			return {
				status: 0,
				stdout: 'array( array( memcached-e2e, 11211 ) )',
				stderr: '',
			};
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
			text: async () => JSON.stringify( {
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
		commands.some(
			( args ) =>
				args.includes( 'rewrite' ) &&
				args.includes( 'structure' ) &&
				args.includes( '/%year%/%monthnum%/%postname%/' ) &&
				args.includes( '--path=/var/www/build-e2e' )
		),
		true
	);
	assert.equal(
		await readFile( path.join( testRoot, 'wp-config.php' ), 'utf8' ),
		"<?php\ndefine( 'DB_NAME', 'root_config_should_not_be_used' );\n$table_prefix = 'root_';\n"
	);
	if ( sourceConfigIsSymlink ) {
		assert.equal(
			( await lstat( path.join( testRoot, 'build/wp-config.php' ) ) ).isSymbolicLink(),
			true
		);
	} else {
		assert.equal(
			await readFile( path.join( testRoot, 'build/wp-config.php' ), 'utf8' ),
			developmentConfig
		);
	}
	assert.equal(
		await readFile( path.join( testRoot, 'development-config.php' ), 'utf8' ),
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
	assert.match( e2eConfig, /define\( 'DB_HOST', 'mysql-e2e' \);/ );
	assert.match( e2eConfig, /define\( 'SCRIPT_DEBUG', true \);/ );
	assert.match( e2eConfig, /define\( 'FS_METHOD', 'direct' \);/ );
	assert.match( e2eConfig, /define\( 'UPLOADS', 'wp-content\/uploads-e2e' \);/ );
	assert.match( e2eConfig, /define\( 'WP_HOME', 'http:\/\/localhost:8900' \);/ );
	assert.match( e2eConfig, /define\( 'WP_SITEURL', 'http:\/\/localhost:8900' \);/ );
	assert.match( e2eConfig, /define\( 'WP_ENVIRONMENT_TYPE', 'local' \);/ );
	assert.match( e2eConfig, /define\( 'WP_CACHE_KEY_SALT', 'e2e-[0-9a-f-]+-' \);/ );
	assert.doesNotMatch( e2eConfig, /define\(\s*['"]ABSPATH['"]/ );
	assert.match(
		e2eConfig,
		/\$memcached_servers = array\( array\( 'memcached-e2e', 11211 \) \);/
	);
	assert.match( e2eConfig, /\$table_prefix = 'wp_';/ );
	assert.doesNotMatch(
		e2eConfig,
		/declare\(strict_types=1\)|WP_LANG_DIR|WP_DEBUG_LOG|MULTISITE|SUBDOMAIN_INSTALL|CUSTOM_USER_TABLE|CUSTOM_USER_META_TABLE/
	);
	assert.equal(
		( await lstat( path.join( testRoot, 'build-e2e/wp-config.php' ) ) ).isSymbolicLink(),
		false
	);
	assert.equal(
		await readFile( path.join( testRoot, 'build-e2e/wp-content/object-cache.php' ), 'utf8' ),
		'<?php // E2E cache drop-in'
	);
	assert.equal(
		await readFile( path.join( testRoot, 'build/wp-content/object-cache.php' ), 'utf8' ),
		'<?php // development object-cache.php'
	);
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
	assert.ok( commands.some( ( args ) => args.includes( 'start.js' ) || args.some( ( arg ) => arg.endsWith( 'start.js' ) ) ) );
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'mysql-e2e' ) && args.includes( 'sh' ) &&
			args.some( ( arg ) => arg.includes( 'DROP DATABASE IF EXISTS wordpress_develop_e2e' ) )
		)
	);
	assert.equal( commands.some( ( args ) => args.includes( 'eval' ) ), false );
	assert.equal(
		commands.some( ( args ) => args.includes( 'db' ) ),
		false
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'DB_NAME' ) &&
			args.includes( 'get' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
		)
	);
	assert.ok(
		commands.some( ( args ) =>
			args.includes( 'table_prefix' ) &&
			args.includes( 'get' ) &&
			args.includes( 'WP_CONFIG_PATH=/var/www/build-e2e/wp-config.php' )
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
	developmentContentDirectory = '/var/www/development-content';
	commandCount = commands.length;
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/custom WP_CONTENT_DIR/
	);
	assert.equal(
		commands.slice( commandCount ).some( ( args ) =>
			args.some( ( arg ) => arg.includes( 'DROP DATABASE IF EXISTS wordpress_develop_e2e' ) )
		),
		false
	);
	developmentContentDirectory = '/var/www/build/wp-content';

	const developmentDatabaseDropIn = path.join(
		testRoot,
		'build/wp-content/db.php'
	);
	await writeFile( developmentDatabaseDropIn, '<?php // custom database drop-in' );
	commandCount = commands.length;
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/development site has a wp-content\/db\.php database drop-in/
	);
	assert.equal( commands.length, commandCount );
	await unlink( developmentDatabaseDropIn );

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

	const developmentTheme = path.join( testRoot, 'development-theme' );
	const sourceThemes = path.join( testRoot, 'build/wp-content/themes' );
	const nestedThemeLink = path.join( sourceThemes, 'twentytwentyfive/linked' );
	const developmentThemeFile = path.join( developmentTheme, 'style.css' );
	await mkdir( sourceThemes, { recursive: true } );
	await mkdir( path.dirname( nestedThemeLink ), { recursive: true } );
	await mkdir( developmentTheme );
	await writeFile( developmentThemeFile, 'keep development theme' );
	await symlink(
		developmentTheme,
		nestedThemeLink,
		process.platform === 'win32' ? 'junction' : 'dir'
	);
	commandCount = commands.length;
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/E2E writable path is symlinked in the development tree/
	);
	assert.equal( await readFile( developmentThemeFile, 'utf8' ), 'keep development theme' );
	assert.equal(
		commands.slice( commandCount ).some( ( args ) =>
			args.some( ( arg ) => arg.includes( 'DROP DATABASE IF EXISTS wordpress_develop_e2e' ) )
		),
		false
	);
	await unlink( nestedThemeLink );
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
	const recoveryLockPath = path.join( e2eDirectory, `.database-lock.recovery-${ interruptedLockId }` );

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
	t.mock.method( childProcess, 'spawnSync', ( _command, args ) => {
		const developmentDatabaseConstants = {
			DB_USER: 'root',
			DB_PASSWORD: 'password',
			DB_HOST: 'mysql',
			DB_CHARSET: 'utf8mb4',
			DB_COLLATE: '',
		};
		const databaseConstant = Object.keys( developmentDatabaseConstants ).find( ( name ) =>
			args.includes( name )
		);
		if ( args.includes( 'get' ) && databaseConstant ) {
			return {
				status: 0,
				stdout: developmentDatabaseConstants[ databaseConstant ],
				stderr: '',
			};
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
		if ( args.includes( 'get' ) && args.includes( 'WP_CONTENT_DIR' ) ) {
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
			text: async () => JSON.stringify( {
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

	await writeFile( recoveryLockPath, JSON.stringify( {
		pid: 999999998,
		id: '22222222-2222-4222-8222-222222222222',
	} ) );
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/E2E recovery is already locked/
	);
	assert.equal( JSON.parse( await readFile( recoveryLockPath, 'utf8' ) ).pid, 999999998 );
	await unlink( recoveryLockPath );
	process.env.LOCAL_DIR = 'build-e2e';
	await assert.rejects(
		database.setupE2EDatabase( 'http://localhost:8900' ),
		/overlaps another site/
	);
	assert.equal( await readFile( path.join( previousE2EDocumentRoot, 'stale.txt' ), 'utf8' ), 'stale E2E tree' );
	process.env.LOCAL_DIR = 'src';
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
