/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import path from 'node:path';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	adminNotice,
	bulkActionApply,
	bulkActionSelect,
	postRow,
} from '../utils/admin';

test.describe( 'Media library', () => {
	let ids;
	let prefix;
	let userId;

	test.beforeEach( async () => {
		ids = [];
		prefix = `e2e-media-${ randomUUID() }`;
		userId = undefined;
	} );

	test.afterEach( async ( { requestUtils } ) => {
		if ( ! ids.length ) {
			return;
		}
		const remaining = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: {
				include: ids,
				per_page: ids.length,
				status: [ 'inherit', 'private', 'trash' ],
			},
		} );
		for ( const item of remaining ) {
			await requestUtils.deleteMedia( item.id );
		}
	} );

	test.afterEach( async ( { requestUtils } ) => {
		if ( userId ) {
			const adminUser = await requestUtils.rest( {
				path: '/wp/v2/users/me',
			} );
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/users/${ userId }`,
				params: { force: true, reassign: adminUser.id },
			} );
		}
	} );

	async function upload(
		requestUtils,
		suffix,
		file = 'images/test-image.jpg'
	) {
		const item = await requestUtils.uploadMedia(
			path.resolve( 'tests/phpunit/data', file )
		);
		ids.push( item.id );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/media/${ item.id }`,
			data: { title: `${ prefix }-${ suffix }` },
		} );
		return item.id;
	}

	async function confirmDelete( page, button ) {
		await Promise.all( [
			page.waitForEvent( 'dialog' ).then( async ( dialog ) => {
				await dialog.accept();
				expect( dialog.type() ).toBe( 'confirm' );
			} ),
			button.click(),
		] );
	}

	test( 'permanently deletes one attachment', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const id = await upload( requestUtils, 'delete' );
		await admin.visitAdminPage( '/upload.php', `mode=list&s=${ prefix }` );
		const row = postRow( page, id );
		await expect( row ).toBeVisible();
		await row.hover();
		await confirmDelete(
			page,
			row.getByRole( 'button', {
				name: `Delete “${ prefix }-delete” permanently`,
				exact: true,
			} )
		);
		await expect( adminNotice( page ) ).toContainText(
			'Media file permanently deleted.'
		);
		await expect( row ).toBeHidden();
		const remaining = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: {
				include: [ id ],
				status: [ 'inherit', 'private', 'trash' ],
			},
		} );
		expect( remaining ).toEqual( [] );
	} );

	test( 'bulk deletes selected attachments and keeps the unselected attachment', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const first = await upload( requestUtils, 'first' );
		const second = await upload( requestUtils, 'second' );
		const control = await upload( requestUtils, 'control' );
		await admin.visitAdminPage( '/upload.php', `mode=list&s=${ prefix }` );
		const firstRow = postRow( page, first );
		const secondRow = postRow( page, second );
		const controlRow = postRow( page, control );
		await firstRow.getByRole( 'checkbox' ).check();
		await secondRow.getByRole( 'checkbox' ).check();
		await bulkActionSelect( page ).selectOption( 'delete' );
		await confirmDelete( page, bulkActionApply( page ) );
		await expect( adminNotice( page ) ).toContainText(
			'2 media files permanently deleted.'
		);
		await expect( firstRow ).toBeHidden();
		await expect( secondRow ).toBeHidden();
		await expect( controlRow ).toBeVisible();
		const remaining = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: {
				include: [ first, second, control ],
				status: [ 'inherit', 'private', 'trash' ],
			},
		} );
		expect( remaining.map( ( item ) => item.id ) ).toEqual( [ control ] );
	} );

	test( 'filters the grid by media type', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await upload( requestUtils, 'image' );
		await upload( requestUtils, 'audio', 'uploads/small-audio.mp3' );
		await admin.visitAdminPage( '/upload.php', 'mode=grid' );
		await page
			.getByRole( 'searchbox', { name: 'Search media', exact: true } )
			.fill( prefix );
		const imageTile = page.getByRole( 'checkbox', {
			name: `${ prefix }-image`,
			exact: true,
		} );
		const audioTile = page.getByRole( 'checkbox', {
			name: `${ prefix }-audio`,
			exact: true,
		} );
		await expect( imageTile ).toBeVisible();
		await expect( audioTile ).toBeVisible();
		await page
			.getByRole( 'combobox', { name: 'Filter by type', exact: true } )
			.selectOption( 'audio' );
		await expect( audioTile ).toBeVisible();
		await expect( imageTile ).toBeHidden();
		await page
			.getByRole( 'combobox', { name: 'Filter by type', exact: true } )
			.selectOption( 'image' );
		await expect( imageTile ).toBeVisible();
		await expect( audioTile ).toBeHidden();
	} );

	for ( const filters of [ 'type', 'date', 'type and date' ] ) {
		test( `preserves ${ filters } filters after returning from attachment editing`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const image = await upload( requestUtils, 'filtered-image' );
			const audio = await upload(
				requestUtils,
				'filtered-audio',
				'uploads/small-audio.mp3'
			);
			const otherMonth = await upload( requestUtils, 'other-month' );
			for ( const id of [ image, audio ] ) {
				await requestUtils.rest( {
					method: 'POST',
					path: `/wp/v2/media/${ id }`,
					data: { date: '2024-06-15T12:00:00' },
				} );
			}
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/media/${ otherMonth }`,
				data: { date: '2024-07-15T12:00:00' },
			} );
			// Media view mode is a user option, shared by otherwise isolated contexts.
			const password = randomUUID();
			const user = await requestUtils.createUser( {
				username: prefix,
				email: `${ prefix }@example.org`,
				password,
				roles: [ 'administrator' ],
			} );
			userId = user.id;
			await page.request.post( 'wp-login.php', {
				form: { log: prefix, pwd: password },
			} );
			await admin.visitAdminPage( '/upload.php', 'mode=grid' );
			await page.waitForFunction(
				() => window.Backbone?.History.started
			);
			const typeFilter = page.getByRole( 'combobox', {
				name: 'Filter by type',
				exact: true,
			} );
			const dateFilter = page.getByRole( 'combobox', {
				name: 'Filter by date',
				exact: true,
			} );
			if ( filters.includes( 'type' ) ) {
				await typeFilter.selectOption( 'image' );
			}
			if ( filters.includes( 'date' ) ) {
				await dateFilter.selectOption( { label: 'June 2024' } );
			}
			const imageTile = page.locator(
				`.attachment[data-id="${ image }"]`
			);
			const audioTile = page.locator(
				`.attachment[data-id="${ audio }"]`
			);
			const otherMonthTile = page.locator(
				`.attachment[data-id="${ otherMonth }"]`
			);
			await expect( imageTile ).toBeVisible();
			if ( filters.includes( 'type' ) ) {
				await expect( audioTile ).toBeHidden();
			}
			if ( filters.includes( 'date' ) ) {
				await expect( otherMonthTile ).toBeHidden();
			}
			await imageTile.click();
			await expect( page ).toHaveURL( new RegExp( `item=${ image }$` ) );
			await page
				.getByRole( 'link', { name: 'Edit more details' } )
				.click();
			await expect( page.getByLabel( 'Add title' ) ).toBeVisible();
			await page.goBack();
			await page
				.getByRole( 'button', { name: 'Close', exact: true } )
				.click();
			await expect( imageTile ).toBeVisible();
			if ( filters.includes( 'type' ) ) {
				await expect( typeFilter ).toHaveValue( 'image' );
				await expect( audioTile ).toBeHidden();
			} else {
				await expect( audioTile ).toBeVisible();
			}
			if ( filters.includes( 'date' ) ) {
				await expect(
					dateFilter.locator( 'option:checked' )
				).toHaveText( 'June 2024' );
				await expect( otherMonthTile ).toBeHidden();
			} else {
				await expect( otherMonthTile ).toBeVisible();
			}
			await typeFilter.selectOption( 'all' );
			await dateFilter.selectOption( 'all' );
			await expect( audioTile ).toBeVisible();
			await expect( otherMonthTile ).toBeVisible();
		} );
	}

	test( 'restores the unattached filter and search from the URL', async ( {
		admin,
		page,
	} ) => {
		const search = `${ prefix } a&b+c`;
		const filter = page.getByRole( 'combobox', {
			name: 'Filter by type',
			exact: true,
		} );
		const searchInput = page.locator( '#media-search-input' );

		await admin.visitAdminPage( '/upload.php', 'mode=grid' );
		await page.waitForFunction( () => window.Backbone?.History.started );
		await filter.selectOption( 'unattached' );
		await searchInput.fill( search );
		await expect
			.poll( () => new URL( page.url() ).searchParams.get( 'search' ) )
			.toBe( search );

		// Searching drops the mode, which other tests can change for this user.
		await page.goto( `${ page.url() }&mode=grid` );
		await expect( filter ).toHaveValue( 'unattached' );
		await expect( searchInput ).toHaveValue( search );
	} );

	test( 'searches for an existing image', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const id = await upload( requestUtils, 'search' );
		const title = `${ prefix }-search`;

		await admin.visitAdminPage(
			'/upload.php',
			`mode=list&s=${ encodeURIComponent( title ) }`
		);
		const row = postRow( page, id );
		await expect( row ).toBeVisible();
		await expect(
			row.getByRole( 'link', { name: title, exact: true } )
		).toBeVisible();
	} );

	test( 'shows an empty result when searching for missing media', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Ensure the library is not empty so ignoring search cannot vacuously pass.
		await upload( requestUtils, 'present' );
		const missing = `${ prefix }-missing-${ randomUUID() }`;

		await admin.visitAdminPage(
			'/upload.php',
			`mode=list&s=${ encodeURIComponent( missing ) }`
		);
		await expect(
			page.getByRole( 'cell', {
				name: 'No media files found.',
				exact: true,
			} )
		).toBeVisible();
	} );

	test( 'edits attachment title, alternative text, and description', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const id = await upload( requestUtils, 'details' );
		const title = `${ prefix }-updated-title`;
		const altText = `${ prefix }-alt`;
		const description = `${ prefix }-description`;

		await admin.visitAdminPage( '/post.php', `post=${ id }&action=edit` );

		await page.getByLabel( 'Add title' ).fill( title );
		await page.getByLabel( 'Alternative Text' ).fill( altText );
		await page.getByLabel( 'Description' ).fill( description );
		await page
			.getByRole( 'button', { name: 'Update', exact: true } )
			.click();

		await expect( adminNotice( page ) ).toContainText(
			'Media file updated.'
		);
		await expect( page.getByLabel( 'Add title' ) ).toHaveValue( title );
		await expect( page.getByLabel( 'Alternative Text' ) ).toHaveValue(
			altText
		);
		await expect( page.getByLabel( 'Description' ) ).toHaveValue(
			description
		);

		const updated = await requestUtils.rest( {
			path: `/wp/v2/media/${ id }`,
			params: { context: 'edit' },
		} );
		expect( updated.title.raw ).toBe( title );
		expect( updated.alt_text ).toBe( altText );
		expect( updated.description.raw ).toBe( description );
	} );
} );
