/**
 * External dependencies
 */
import { rmSync } from 'node:fs';
import { join } from 'node:path';
import { request } from '@playwright/test';

/**
 * WordPress dependencies
 */
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { removeMuPlugins } from '../fixtures/site';
import database from './database.js';

const {
	assertE2EWritablePath,
	getE2EDocumentRoot,
	restoreE2EDatabase,
	setupE2EDatabase,
} = database;

/**
 * Set up the E2E environment.
 *
 * @param {import('@playwright/test').FullConfig} config Playwright configuration.
 * @return {Promise<void>} Promise that resolves when setup is complete.
 */
async function globalSetup( config ) {
	const { storageState, baseURL } = config.projects[ 0 ].use;
	const storageStatePath =
		typeof storageState === 'string' ? storageState : undefined;

	let shouldRestoreDatabase = false;
	let requestContext;

	try {
		shouldRestoreDatabase = await setupE2EDatabase( baseURL );

		// An interrupted run can leave this behind, and it breaks the whole site.
		const documentRoot = getE2EDocumentRoot();
		await assertE2EWritablePath( join( documentRoot, '.maintenance' ) );
		rmSync( join( documentRoot, '.maintenance' ), { force: true } );
		await removeMuPlugins();

		requestContext = await request.newContext( {
			baseURL,
		} );

		const requestUtils = new RequestUtils( requestContext, {
			storageStatePath,
		} );

		// Authenticate and save the storageState to disk.
		await requestUtils.setupRest();

		/*
		 * Switch the theme before the other resets. switch_theme() updates the `template`
		 * and `stylesheet` options one at a time, so a request that loads between the two
		 * sees a mismatched theme pair and can fail with a PHP error.
		 */
		await requestUtils.activateTheme( 'twentytwentyone' );

		// Reset the test environment before running the tests.
		await Promise.all( [
			requestUtils.deleteAllPosts(),
			requestUtils.deleteAllBlocks(),
			requestUtils.resetPreferences(),
		] );
	} catch ( error ) {
		if ( shouldRestoreDatabase ) {
			try {
				await restoreE2EDatabase();
			} catch ( restoreError ) {
				error.message += ` Configuration restore also failed: ${ restoreError.message }`;
			}
		}

		throw error;
	} finally {
		await requestContext?.dispose();
	}
}

export default globalSetup;
