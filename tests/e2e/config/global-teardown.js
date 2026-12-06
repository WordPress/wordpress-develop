/**
 * Internal dependencies
 */
import database from './database.js';

const { isDefaultEnvironment, restoreE2EDatabase } = database;

/**
 * Remove the disposable E2E environment after the suite completes.
 *
 * @param {import('@playwright/test').FullConfig} config Playwright configuration.
 * @return {Promise<void>}
 */
async function globalTeardown( config ) {
	const { baseURL } = config.projects[ 0 ].use;
	if ( isDefaultEnvironment( baseURL ) ) {
		await restoreE2EDatabase();
	}
}

export default globalTeardown;
