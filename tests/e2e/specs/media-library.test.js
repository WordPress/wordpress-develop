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

	test.beforeEach( async () => {
		ids = [];
		prefix = `e2e-media-${ randomUUID() }`;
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

	async function openCrop( admin, page, requestUtils, rotation ) {
		const id = await upload( requestUtils, 'rotate', 'images/canola.jpg' );
		await admin.visitAdminPage( '/post.php', `post=${ id }&action=edit` );
		await page.locator( `#imgedit-open-btn-${ id }` ).click();
		const preview = page.locator( `#image-preview-${ id }` );
		await expect( preview ).toBeVisible();
		await expect
			.poll( () =>
				preview.evaluate(
					( image ) => image.complete && image.naturalWidth > 0
				)
			)
			.toBe( true );
		const previousSrc = await preview.getAttribute( 'src' );

		await page.getByRole( 'button', { name: 'Image Rotation' } ).click();
		await page.getByRole( 'button', { name: rotation } ).press( 'Enter' );
		await expect( preview ).not.toHaveAttribute( 'src', previousSrc );
		await expect( page.locator( `#imgedit-wait-${ id }` ) ).toBeHidden();

		await page.getByRole( 'button', { name: 'Crop', exact: true } ).click();
		return id;
	}

	// The 640 × 480 fixture only changes dimensions on quarter turns.
	for ( const { rotation, width, height } of [
		{ rotation: 'Rotate 90° left', width: '480', height: '640' },
		{ rotation: 'Rotate 90° right', width: '480', height: '640' },
		{ rotation: 'Rotate 180°', width: '640', height: '480' },
	] ) {
		test( `limits the crop to the image dimensions after ${ rotation }`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await openCrop( admin, page, requestUtils, rotation );

			const cropWidth = page.getByLabel( 'selection width' );
			const cropHeight = page.getByLabel( 'selection height' );
			await cropWidth.fill( '700' );
			await cropHeight.fill( '700' );
			await cropHeight.press( 'Tab' );
			await expect( cropWidth ).toHaveValue( width );
			await expect( cropHeight ).toHaveValue( height );
		} );
	}

	test( 'keeps a crop near the right edge in place after a 180° rotation', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const id = await openCrop( admin, page, requestUtils, 'Rotate 180°' );

		await page.getByLabel( 'horizontal start position' ).fill( '384' );
		await page.getByLabel( 'vertical start position' ).fill( '96' );
		await page.getByLabel( 'selection width' ).fill( '243' );
		const height = page.getByLabel( 'selection height' );
		await height.fill( '240' );
		await height.press( 'Tab' );

		// Apply Crop reads the stored selection, which can differ from the inputs.
		const selection = page.locator( `#imgedit-selection-${ id }` );
		expect( JSON.parse( await selection.inputValue() ) ).toMatchObject( {
			x: 384,
			y: 96,
		} );
	} );
} );
