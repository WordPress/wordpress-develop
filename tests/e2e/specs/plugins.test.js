/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { PLUGINS, UPGRADER } from '../utils/locks';

const plugin = 'e2e-test-plugin/e2e-test-plugin';
const pluginName = 'E2E Test Plugin';

function pluginRow( page ) {
	return page.getByRole( 'row' ).filter( {
		has: page.getByRole( 'checkbox', {
			name: `Select ${ pluginName }`,
			exact: true,
		} ),
	} );
}

async function uploadPlugin( admin, page, version ) {
	await admin.visitAdminPage( 'plugin-install.php' );
	await page
		.getByRole( 'button', { name: 'Upload Plugin', exact: true } )
		.click();
	await page
		.locator( '#pluginzip' )
		.setInputFiles(
			`tests/e2e/assets/e2e-test-plugin-${ version }.zip`
		);
	await page
		.getByRole( 'button', { name: 'Install Now', exact: true } )
		.click();
}

async function deletePlugin( requestUtils ) {
	const plugins = await requestUtils.rest( { path: '/wp/v2/plugins' } );
	const installed = plugins.find( ( item ) => item.plugin === plugin );
	if ( ! installed ) {
		return;
	}
	if ( installed.status !== 'inactive' ) {
		await requestUtils.rest( {
			method: 'PUT',
			path: `/wp/v2/plugins/${ plugin }`,
			data: { status: 'inactive' },
		} );
	}
	await requestUtils.rest( {
		method: 'DELETE',
		path: `/wp/v2/plugins/${ plugin }`,
	} );
}

test.describe( 'Plugin management', { lock: [ PLUGINS, UPGRADER ] }, () => {
	test.beforeEach( async ( { requestUtils } ) => {
		// The fixture slug requires an environment not shared with another test run.
		// An interrupted run can leave the fixture plugin installed.
		await deletePlugin( requestUtils );
		const plugins = await requestUtils.rest( { path: '/wp/v2/plugins' } );
		expect( plugins.map( ( item ) => item.plugin ) ).not.toContain(
			plugin
		);
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deletePlugin( requestUtils );
	} );

	test( 'uploads, activates and deactivates a plugin', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await uploadPlugin( admin, page, '1.0' );
		await expect(
			page.getByText( 'Plugin installed successfully.', { exact: true } )
		).toBeVisible();
		await admin.visitAdminPage( 'plugins.php' );
		const row = pluginRow( page );
		await expect( row ).toContainText( 'Version 1.0' );
		await row
			.getByRole( 'link', {
				name: `Activate ${ pluginName }`,
				exact: true,
			} )
			.click();
		await expect(
			row.getByRole( 'link', {
				name: `Deactivate ${ pluginName }`,
				exact: true,
			} )
		).toBeVisible();
		expect(
			(
				await requestUtils.rest( {
					path: `/wp/v2/plugins/${ plugin }`,
				} )
			).status
		).toBe( 'active' );
		await row
			.getByRole( 'link', {
				name: `Deactivate ${ pluginName }`,
				exact: true,
			} )
			.click();
		await expect(
			row.getByRole( 'link', {
				name: `Activate ${ pluginName }`,
				exact: true,
			} )
		).toBeVisible();
		expect(
			(
				await requestUtils.rest( {
					path: `/wp/v2/plugins/${ plugin }`,
				} )
			).status
		).toBe( 'inactive' );
	} );

	test( 'replaces an installed plugin with an uploaded version', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await uploadPlugin( admin, page, '1.0' );
		await expect(
			page.getByText( 'Plugin installed successfully.', { exact: true } )
		).toBeVisible();
		expect(
			(
				await requestUtils.rest( {
					path: `/wp/v2/plugins/${ plugin }`,
				} )
			).version
		).toBe( '1.0' );
		await uploadPlugin( admin, page, '2.0' );
		await page
			.getByRole( 'link', {
				name: 'Replace current with uploaded',
				exact: true,
			} )
			.click();
		await expect(
			page.getByText( 'Plugin updated successfully.', { exact: true } )
		).toBeVisible();
		await admin.visitAdminPage( 'plugins.php' );
		await expect( pluginRow( page ) ).toContainText( 'Version 2.0' );
		expect(
			(
				await requestUtils.rest( {
					path: `/wp/v2/plugins/${ plugin }`,
				} )
			).version
		).toBe( '2.0' );
	} );

	test( 'deletes an inactive plugin after confirmation', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await uploadPlugin( admin, page, '1.0' );
		await expect(
			page.getByText( 'Plugin installed successfully.', { exact: true } )
		).toBeVisible();
		await admin.visitAdminPage( 'plugins.php' );
		const row = pluginRow( page );
		await Promise.all( [
			page.waitForEvent( 'dialog' ).then( async ( dialog ) => {
				expect( dialog.type() ).toBe( 'confirm' );
				await dialog.accept();
			} ),
			row
				.getByRole( 'link', {
					name: `Delete ${ pluginName }`,
					exact: true,
				} )
				.click(),
		] );
		await expect(
			page.getByRole( 'row' ).filter( {
				hasText: `${ pluginName } was successfully deleted.`,
			} )
		).toBeVisible();
		await page.reload();
		await expect( row ).toHaveCount( 0 );
		const plugins = await requestUtils.rest( { path: '/wp/v2/plugins' } );
		expect( plugins.map( ( item ) => item.plugin ) ).not.toContain(
			plugin
		);
	} );

	test( 'lists all plugins again when a live search is cleared', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'plugins.php' );
		const rows = page.locator(
			'#the-list tr[data-plugin]:not( .plugin-update-tr )'
		);
		const search = page.getByRole( 'searchbox', {
			name: 'Search installed plugins',
		} );
		const total = await rows.count();
		expect( total ).toBeGreaterThan( 0 );
		await search.fill( 'zq' );
		await expect(
			page.getByText( 'No plugins found for: zq.' )
		).toBeVisible();
		await search.fill( '' );
		await expect( rows ).toHaveCount( total );

		// Some browsers don't clear a search field on Escape themselves.
		await search.evaluate( ( input ) =>
			input.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Escape' ) {
					event.preventDefault();
				}
			} )
		);
		await search.fill( 'zqzq' );
		await expect(
			page.getByText( 'No plugins found for: zqzq.' )
		).toBeVisible();
		await search.press( 'Escape' );
		await expect( rows ).toHaveCount( total );
		await expect( search ).toHaveValue( '' );
	} );

	test( 'lists all plugins again when the search from the URL is cleared', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'plugins.php' );
		const rows = page.locator(
			'#the-list tr[data-plugin]:not( .plugin-update-tr )'
		);
		const total = await rows.count();
		expect( total ).toBeGreaterThan( 0 );
		await admin.visitAdminPage( 'plugins.php', 's=zqzq' );
		await expect( rows ).toHaveCount( 0 );
		await page
			.getByRole( 'searchbox', { name: 'Search installed plugins' } )
			.fill( '' );
		await expect( rows ).toHaveCount( total );
	} );
} );
