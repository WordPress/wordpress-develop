/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { readdirSync, rmSync } from 'node:fs';
import { mkdir, rename, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * WordPress dependencies
 */
import { expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { wpCli } from '../utils/wp-cli';
import database from '../config/database.js';

const { assertE2EWritablePath, getE2EDocumentRoot } = database;

/**
 * Writes options, then reads options, through WP-CLI.
 *
 * @param {string}   baseURL The URL of the site.
 * @param {string[]} names   The names of the options to read.
 * @param {Object}   values  The option values to write. A value of `false` deletes the option.
 * @return {Object} The stored values of the options in `names`.
 */
function syncOptions( baseURL, names, values = {} ) {
	const input = Buffer.from( JSON.stringify( { names, values } ) ).toString(
		'base64'
	);

	return JSON.parse(
		wpCli( [
			`--url=${ baseURL }`,
			'eval',
			`
				// Read and restore the stored offset, not the value calculated for a named timezone.
				remove_filter( 'pre_option_gmt_offset', 'wp_timezone_override_offset' );
				$input = json_decode( base64_decode( '${ input }' ), true );
				foreach ( $input['values'] as $option => $value ) {
					// get_option() returns false for an option that does not exist.
					false === $value ? delete_option( $option ) : update_option( $option, $value );
				}
				$stored = array();
				foreach ( $input['names'] as $option ) {
					$stored[ $option ] = get_option( $option );
				}
				echo wp_json_encode( (object) $stored );
			`,
		] )
	);
}

/**
 * Waits for all restores to finish, so that one failure does not stop the others.
 *
 * @param {Promise[]} restores The restores in progress.
 * @throws {AggregateError} If a restore failed.
 */
async function settleRestores( restores ) {
	const errors = ( await Promise.allSettled( restores ) )
		.filter( ( { status } ) => status === 'rejected' )
		.map( ( { reason } ) => reason );

	if ( errors.length > 0 ) {
		throw new AggregateError(
			errors,
			errors.map( ( { message } ) => message ).join( '\n' )
		);
	}
}

/**
 * Reads and changes site settings through REST. Teardown restores the keys passed to `remember` or `set`.
 *
 * @param {Object}   root0              Fixture arguments.
 * @param {Object}   root0.requestUtils REST request utility.
 * @param {Function} use                Playwright fixture callback.
 */
export const siteSettings = async ( { requestUtils }, use ) => {
	const originals = {};
	const get = () => requestUtils.rest( { path: '/wp/v2/settings' } );
	const post = ( data ) =>
		requestUtils.rest( { method: 'POST', path: '/wp/v2/settings', data } );
	const remember = async ( keys ) => {
		const current = await get();
		for ( const key of keys ) {
			if ( ! Object.hasOwn( current, key ) ) {
				throw new Error( `Unknown setting: ${ key }` );
			}
			if ( ! Object.hasOwn( originals, key ) ) {
				originals[ key ] = current[ key ];
			}
		}
		return Object.fromEntries(
			keys.map( ( key ) => [ key, current[ key ] ] )
		);
	};

	await use( {
		get,
		remember,
		set: async ( patch ) => {
			await remember( Object.keys( patch ) );
			await post( patch );
		},
	} );

	await settleRestores(
		Object.entries( originals ).map( async ( [ key, value ] ) => {
			const original = { [ key ]: value };
			expect( await post( original ) ).toMatchObject( original );
		} )
	);
};

const NUMERIC_SITE_OPTIONS = new Set( [
	'page_on_front',
	'page_for_posts',
	'posts_per_page',
	'posts_per_rss',
	'rss_use_excerpt',
	'blog_public',
	'default_category',
	'default_link_category',
	'mailserver_port',
] );

/**
 * Normalizes integer values for known numeric site options when comparing
 * captured and restored settings, since `get_option()` can return either a
 * numeric string from the database or an integer from the object cache.
 * Includes Reading and Writing settings used by the Settings E2E specs.
 *
 * @param {Object} options Option name-value map.
 * @return {Object} Normalized option name-value map.
 */
function normalizeOptionsForComparison( options ) {
	return Object.fromEntries(
		Object.entries( options ).map( ( [ name, value ] ) => {
			if (
				NUMERIC_SITE_OPTIONS.has( name ) &&
				typeof value === 'number'
			) {
				return [ name, String( value ) ];
			}
			return [ name, value ];
		} )
	);
}

/**
 * Reads and changes site options through WP-CLI. Teardown restores the keys passed to `remember` or `set`.
 *
 * @param {Object}   root0         Fixture arguments.
 * @param {string}   root0.baseURL E2E site URL.
 * @param {Function} use           Playwright fixture callback.
 */
export const siteOptions = async ( { baseURL }, use ) => {
	let originals = {};
	const remember = async ( names ) => {
		const current = syncOptions( baseURL, names );
		originals = { ...current, ...originals };
		return current;
	};

	await use( {
		get: async ( names ) => syncOptions( baseURL, names ),
		remember,
		set: async ( values ) => {
			await remember( Object.keys( values ) );
			syncOptions( baseURL, [], values );
		},
	} );

	const names = Object.keys( originals );
	if ( names.length > 0 ) {
		expect(
			normalizeOptionsForComparison(
				syncOptions( baseURL, names, originals )
			)
		).toEqual( normalizeOptionsForComparison( originals ) );
	}
};

const muPluginDirectory = join(
	getE2EDocumentRoot(),
	'wp-content/mu-plugins'
);
const MU_PLUGIN_PREFIX = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}-/;

/**
 * Deletes the must-use plugins that `muPlugin` wrote. Global setup calls this, while no
 * test runs.
 */
export async function removeMuPlugins() {
	await assertE2EWritablePath( muPluginDirectory );
	let names;
	try {
		names = readdirSync( muPluginDirectory );
	} catch {
		return;
	}
	for ( const name of names ) {
		if ( MU_PLUGIN_PREFIX.test( name ) ) {
			rmSync( join( muPluginDirectory, name ), { force: true } );
		}
	}
}

/**
 * Writes must-use plugins. Each file name gets a unique prefix, so that tests in other workers
 * cannot overwrite it.
 *
 * The files stay until the next run's global setup deletes them. A request from another worker
 * can list a file and then include it, so deleting the file between the two makes that request
 * fail. Each plugin must therefore not change requests from other tests.
 *
 * @param {Object}   root0 Fixture arguments.
 * @param {Function} use   Playwright fixture callback.
 */
export const muPlugin = async ( {}, use ) => {
	await use( {
		write: async ( fileName, php ) => {
			const file = join(
				muPluginDirectory,
				`${ randomUUID() }-${ fileName }`
			);
			await assertE2EWritablePath( muPluginDirectory );
			await mkdir( muPluginDirectory, { recursive: true } );
			// WordPress loads only `*.php` files, so it never includes a half-written file.
			const temporary = `${ file }.tmp`;
			try {
				await writeFile( temporary, php );
				await rename( temporary, file );
			} finally {
				await rm( temporary, { force: true } );
			}
			return file;
		},
	} );
};
