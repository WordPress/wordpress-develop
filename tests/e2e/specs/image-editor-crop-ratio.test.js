/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Image editor crop aspect ratio', () => {
	let id;

	test.beforeEach( async ( { admin, attachments, page } ) => {
		// The 640x480 image is shown at 600x450, so preview and full size pixels differ.
		( { id } = await attachments.upload(
			join( process.cwd(), 'tests/e2e/assets/test-image.jpg' )
		) );
		await admin.visitAdminPage( '/post.php', `post=${ id }&action=edit` );
		await page.getByRole( 'button', { name: 'Edit Image' } ).click();
		await expect( page.locator( `#image-preview-${ id }` ) ).toBeVisible();

		// Opening the crop tool selects the whole image.
		await page.getByRole( 'button', { name: 'Crop', exact: true } ).click();
		await expect(
			page.locator( '.imgareaselect-selection' )
		).toBeVisible();
	} );

	/**
	 * Types an aspect ratio one key at a time, replacing the previous one.
	 *
	 * @param {import('@playwright/test').Page} page   The page.
	 * @param {string}                          width  The ratio width.
	 * @param {string}                          height The ratio height.
	 */
	async function typeRatio( page, width, height ) {
		for ( const [ name, value ] of [
			[ 'crop ratio width', width ],
			[ 'crop ratio height', height ],
		] ) {
			const field = page.getByRole( 'spinbutton', { name } );
			await field.selectText();
			await field.pressSequentially( value );
			await field.blur();
		}
	}

	/**
	 * Returns the crop selection that will be sent to the server, in full size pixels.
	 *
	 * @param {import('@playwright/test').Page} page The page.
	 * @return {Promise<Object>} The selection.
	 */
	async function getStoredSelection( page ) {
		const value = await page
			.locator( `#imgedit-selection-${ id }` )
			.inputValue();
		const { x, y, w, h } = JSON.parse( value || '{}' );
		return { x, y, w: Number( w ), h: Number( h ) };
	}

	test( 'shrinks the selection when the ratio does not fit in the image', async ( {
		page,
	} ) => {
		await typeRatio( page, '1', '1' );

		await expect(
			page.locator( `#imgedit-crop-${ id } .notice-error` )
		).toHaveCount( 0 );
		await expect(
			page.getByRole( 'spinbutton', { name: 'crop ratio height' } )
		).toHaveValue( '1' );

		// The visible selection, the size fields and the stored selection all agree.
		const selection = page.locator( '.imgareaselect-selection' );
		await expect( selection ).toHaveCSS( 'width', '450px' );
		await expect( selection ).toHaveCSS( 'height', '450px' );
		await expect(
			page.getByRole( 'spinbutton', { name: 'selection width' } )
		).toHaveValue( '480' );
		await expect(
			page.getByRole( 'spinbutton', { name: 'selection height' } )
		).toHaveValue( '480' );
		expect( await getStoredSelection( page ) ).toEqual( {
			x: 0,
			y: 0,
			w: 480,
			h: 480,
		} );

		await page.getByRole( 'button', { name: 'Apply Crop' } ).click();
		await expect
			.poll( () =>
				page
					.locator( `#image-preview-${ id }` )
					.evaluate( ( img ) => [
						img.naturalWidth,
						img.naturalHeight,
					] )
			)
			.toEqual( [ 480, 480 ] );
	} );

	test( 'keeps the position of a selection near the bottom edge', async ( {
		page,
	} ) => {
		await page.getByRole( 'button', { name: 'Clear Crop' } ).click();

		const image = page.locator( `#image-preview-${ id }` );
		await image.scrollIntoViewIfNeeded();
		const box = await image.boundingBox();
		await page.mouse.move( box.x + 150, box.y + 300 );
		await page.mouse.down();
		await page.mouse.move( box.x + 450, box.y + 400, { steps: 10 } );
		await page.mouse.up();

		const before = await getStoredSelection( page );
		await typeRatio( page, '1', '1' );
		const after = await getStoredSelection( page );

		expect( after.x ).toBe( before.x );
		expect( after.y ).toBe( before.y );
		expect( after.w ).toBe( after.h );
		expect( after.h ).toBeGreaterThan( before.h );
		expect( after.y + after.h ).toBeLessThanOrEqual( 480 );
	} );

	test( 'does not keep shrinking the selection while a ratio is typed', async ( {
		page,
	} ) => {
		await typeRatio( page, '16', '9' );
		const wide = await getStoredSelection( page );
		expect( wide.w ).toBe( 640 );
		// The selection is set in preview pixels, so allow for rounding.
		expect( Math.abs( wide.h - 360 ) ).toBeLessThanOrEqual( 1 );

		// The fields hold 4:9 on the way to 4:3, which only fits a narrow selection.
		await typeRatio( page, '4', '3' );
		expect( await getStoredSelection( page ) ).toMatchObject( {
			w: 640,
			h: 480,
		} );
	} );
} );
