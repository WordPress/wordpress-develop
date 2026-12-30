/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Site Health', () => {
	test.beforeEach( async ( { page } ) => {
		// Some asynchronous checks request api.wordpress.org. The script ignores an empty result.
		await page.route(
			( url ) =>
				decodeURIComponent( url.href ).includes(
					'/wp-site-health/v1/tests/'
				),
			( route ) => route.fulfill( { json: {} } )
		);
	} );

	test( 'switches between Status and Info', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'site-health.php' );

		await page.getByRole( 'link', { name: 'Info', exact: true } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Site Health Info' } )
		).toBeVisible();

		await page.getByRole( 'link', { name: 'Status', exact: true } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Passed tests' } )
		).toBeVisible();
	} );

	test( 'toggles passed tests and result details', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'site-health.php' );
		// Late results move the buttons.
		await expect(
			page.getByText( 'Results are still loading' )
		).toBeHidden();

		const passedTests = page.getByRole( 'button', {
			name: 'Passed tests',
		} );
		const result = page.getByRole( 'button', {
			name: 'PHP default timezone is valid',
		} );
		const description = page.getByText(
			'PHP default timezone was configured by WordPress'
		);

		await expect( result ).toBeHidden();
		await passedTests.click();
		await expect( result ).toBeVisible();
		await expect( description ).toBeHidden();

		await result.click();
		await expect( description ).toBeVisible();

		await result.click();
		await expect( description ).toBeHidden();

		await passedTests.click();
		await expect( result ).toBeHidden();
	} );

	test( 'toggles Info sections independently', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'site-health.php', 'tab=debug' );

		const server = page.getByRole( 'button', {
			name: 'Server',
			exact: true,
		} );
		const database = page.getByRole( 'button', {
			name: 'Database',
			exact: true,
		} );
		const phpVersion = page.getByText( 'PHP version', { exact: true } );
		const databaseHost = page.getByText( 'Database host', { exact: true } );

		await server.click();
		await expect( phpVersion ).toBeVisible();
		await expect( databaseHost ).toBeHidden();

		await database.click();
		await expect( databaseHost ).toBeVisible();
		await expect( phpVersion ).toBeVisible();

		await server.click();
		await expect( phpVersion ).toBeHidden();
		await expect( databaseHost ).toBeVisible();
	} );
} );
