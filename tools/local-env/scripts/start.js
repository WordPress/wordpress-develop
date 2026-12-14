/* jshint node:true */

const dotenv       = require( 'dotenv' );
const dotenvExpand = require( 'dotenv-expand' );
const { execSync, spawnSync } = require( 'child_process' );
const local_env_utils = require( './utils' );

local_env_utils.ensure_env_file();

dotenvExpand.expand( dotenv.config() );
process.env.LOCAL_E2E_PORT ||= String( Number( process.env.LOCAL_PORT || 8889 ) + 1 );
const isE2EStartup = process.argv.includes( '--e2e' );
process.env.LOCAL_ENV_E2E_STARTUP = String( isE2EStartup );

// Check if the Docker service is running.
try {
	execSync( 'docker info' );
} catch ( e ) {
	if ( e.message.startsWith( 'Command failed: docker info' ) ) {
		throw new Error( 'Could not retrieve Docker system info. Is the Docker service running?' );
	}

	throw e;
}

// Start the local-env containers.
const containers = local_env_utils.get_startup_containers(
	isE2EStartup,
	process.env.LOCAL_PHP_MEMCACHED === 'true'
);
const forwardedPorts = local_env_utils.get_forwarded_ports(
	isE2EStartup,
	process.env.LOCAL_PORT,
	process.env.LOCAL_E2E_PORT
);
const startupArgs = local_env_utils.get_startup_compose_args(
	isE2EStartup,
	containers
);

if ( isE2EStartup ) {
	// Start shared dependencies detached without replacing containers used by development.
	startContainers( [ 'up', '--quiet-pull', '-d', '--no-recreate', 'cli' ] );
} else {
	startContainers( startupArgs );
}

// If Docker Toolbox is being used, forward the ports required by this startup mode.
if ( process.env.DOCKER_TOOLBOX_INSTALL_PATH ) {
	// VBoxManage is added to the PATH on every platform except Windows.
	const vboxmanage = process.env.VBOX_MSI_INSTALL_PATH ? `${ process.env.VBOX_MSI_INSTALL_PATH }/VBoxManage` : 'VBoxManage';

	// Check if the port forwarding is already configured for this port.
	const vminfoBuffer = spawnSync(
		vboxmanage,
		[
			'showvminfo',
			process.env.DOCKER_MACHINE_NAME,
			'--machinereadable'
		]
	).stdout;
	const vminfo = vminfoBuffer.toString().split( /[\r\n]+/ );

	vminfo.forEach( ( info ) => {
		if ( ! info.startsWith( 'Forwarding' ) ) {
			return;
		}

		// `info` is in the format: Forwarding(1)="tcp-port8889,tcp,127.0.0.1,8889,,8889"
		// Parse it down so `rule` only contains the data inside quotes, split by ','.
		const rule = info.replace( /(^.*?"|"$)/, '' ).split( ',' );

		// Delete rules that are using a port we need.
		if (
			forwardedPorts.includes( rule[ 3 ] ) ||
			forwardedPorts.includes( rule[ 5 ] )
		) {
			spawnSync(
				vboxmanage,
				[
					'controlvm',
					process.env.DOCKER_MACHINE_NAME,
					'natpf1',
					'delete',
					rule[ 0 ]
				],
				{ stdio: 'inherit' }
			);
		}
	} );

	// Add the port forwarding rules required by this startup mode.
	for ( const port of forwardedPorts ) {
		spawnSync(
			vboxmanage,
			[
				'controlvm',
				process.env.DOCKER_MACHINE_NAME,
				'natpf1',
				`tcp-port${ port },tcp,127.0.0.1,${ port },,${ port }`
			],
			{ stdio: 'inherit' }
		);
	}
}

if ( isE2EStartup ) {
	// A signal to attached Compose only stops the E2E services in this command.
	startContainers( startupArgs );
}

if ( ! isE2EStartup ) {
	// `composer update` reaches repo.packagist.org, so it is re-attempted for the same reasons as `up`.
	const composer = local_env_utils.compose_with_retry( [ 'run', '-T', '--rm', 'php', 'composer', 'update', '-W', ...process.argv.slice( 2 ) ], 3 );

	if ( composer.status !== 0 ) {
		console.error( '\nThere was an error while running PHP Composer update.' );
		console.error( 'This is often caused by network issues or Packagist.org downtime.' );
		console.error( 'Please check your internet connection and try again.' );

		process.exit( composer.status ?? 1 );
	}
}

/**
 * Start containers, retrying transient image pulls and reporting startup failures.
 *
 * @param {string[]} args Docker Compose startup arguments.
 */
function startContainers( args ) {
	const up = local_env_utils.compose_with_retry( args, 3 );

	if ( up.status !== 0 ) {
		const reason = up.signal ? `It was terminated by ${ up.signal }.` : up.error?.message ?? '';
		console.error( `Could not start the Docker containers. ${ reason }`.trim() );
		process.exit( up.status ?? 1 );
	}
}
