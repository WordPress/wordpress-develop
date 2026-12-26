/**
 * External dependencies
 */
import { mkdirSync, renameSync } from 'node:fs';
import { join } from 'node:path';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'Setup configuration file', () => {
	const wpConfig = join( process.cwd(), 'wp-config.php' );
	const wpConfigBackup = `${ wpConfig }.e2e-backup`;

	test.beforeEach( () => {
		mkdirSync(
			join( process.cwd(), process.env.LOCAL_DIR ?? 'src', 'wp-content/uploads' ),
			{ recursive: true }
		);
		renameSync( wpConfig, wpConfigBackup );
	} );

	test.afterEach( () => {
		renameSync( wpConfigBackup, wpConfig );
	} );

	test( 'should not write wp-config.php for a site that was in use', async ( { page } ) => {
		// PHP can briefly serve the removed wp-config.php.
		await expect( async () => {
			await page.goto( '/wp-admin/setup-config.php?step=1' );
			await expect( page.getByLabel( 'Database Name' ) ).toBeVisible( { timeout: 1_000 } );
		} ).toPass( { timeout: 10_000 } );

		// This information matches tools/local-env/scripts/install.js.
		await page.getByLabel( 'Database Name' ).fill( 'wordpress_develop' );
		await page.getByLabel( 'Username' ).fill( 'root' );
		await page.getByLabel( 'Password', { exact: true } ).fill( 'password' );
		await page.getByLabel( 'Database Host' ).fill( 'mysql' );
		await page.getByRole( 'button', { name: 'Submit' } ).click();

		await expect( page.getByText( /appears to have been set up before/ ) ).toBeVisible();
		await expect( page.getByLabel( /Configuration rules for/ ) ).toHaveValue( /wordpress_develop/ );

		// The form is only shown while there is no wp-config.php.
		await page.goto( '/wp-admin/setup-config.php?step=1' );
		await expect( page.getByLabel( 'Database Name' ) ).toBeVisible();
	} );
} );
