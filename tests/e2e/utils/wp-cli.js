/**
 * External dependencies
 */
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import database from '../config/database.js';

const {
	E2E_CONFIG_FILE,
	E2E_LOCAL_DIR,
	getBaseURL,
	isDefaultEnvironment,
} = database;

/**
 * Runs a WP-CLI command in the local environment's `cli-e2e` container.
 *
 * The local E2E server uses a disposable copy of `LOCAL_DIR`, so WP-CLI targets
 * that same document tree and its E2E configuration.
 *
 * @param {string[]} args    WP-CLI arguments, without the leading `wp`.
 * @param {Object}   options Options for `execFileSync()`.
 * @return {string|null} The command's standard output, or `null` if `options.stdio` does not pipe it.
 */
export function wpCli( args, options = {} ) {
	const baseURL = getBaseURL();
	if ( ! isDefaultEnvironment( baseURL ) ) {
		throw new Error(
			'Core E2E WP-CLI commands require the isolated local E2E site.'
		);
	}
	const configArgs = [
		'--env',
		`WP_CONFIG_PATH=/var/www/${ E2E_CONFIG_FILE }`,
	];
	const urlArgs = args.some( ( argument ) => argument.startsWith( '--url=' ) )
		? []
		: [ `--url=${ baseURL }` ];

	return execFileSync(
		process.execPath,
		[
			join( process.cwd(), 'tools/local-env/scripts/docker.js' ),
			'exec',
			...configArgs,
			'--user',
			'wp_php',
			'cli-e2e',
			'wp',
			`--path=/var/www/${ E2E_LOCAL_DIR }`,
			...urlArgs,
			...args,
		],
		{
			encoding: 'utf-8',
			...options,
			env: { ...process.env, ...options.env, DOTENV_CONFIG_QUIET: 'true' },
		}
	);
}
