/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Image editor crop', () => {
	let id;

	test.beforeEach( async ( { admin, attachments, page } ) => {
		// The 640px wide image is shown at 600px, so preview and full size pixels differ.
		( { id } = await attachments.upload(
			join( process.cwd(), 'tests/e2e/assets/test-image.jpg' )
		) );
		await admin.visitAdminPage( '/post.php', `post=${ id }&action=edit` );
		await page.getByRole( 'button', { name: 'Edit Image' } ).click();
		await expect( page.locator( `#image-preview-${ id }` ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Crop', exact: true } ).click();
		await page.getByRole( 'button', { name: 'Clear Crop' } ).click();
	} );

	/**
	 * Drags a new selection on the preview image.
	 *
	 * @param {import('@playwright/test').Page} page The page.
	 * @param {number[]}                        from Start point in preview pixels.
	 * @param {number[]}                        to   End point in preview pixels.
	 */
	async function dragSelection( page, from, to ) {
		const image = page.locator( `#image-preview-${ id }` );
		await image.scrollIntoViewIfNeeded();
		const box = await image.boundingBox();
		await page.mouse.move( box.x + from[ 0 ], box.y + from[ 1 ] );
		await page.mouse.down();
		await page.mouse.move( box.x + to[ 0 ], box.y + to[ 1 ], {
			steps: 10,
		} );
		await page.mouse.up();
	}

	/**
	 * Returns the stored crop selection, in full size pixels.
	 *
	 * @param {import('@playwright/test').Page} page The page.
	 * @return {Promise<Object>} The selection.
	 */
	async function getStoredSelection( page ) {
		return JSON.parse(
			await page.locator( `#imgedit-selection-${ id }` ).inputValue()
		);
	}

	test( 'shows the position of a dragged selection and keeps it when a size is typed', async ( {
		page,
	} ) => {
		await dragSelection( page, [ 150, 105 ], [ 300, 255 ] );

		const selection = await getStoredSelection( page );
		expect( selection.x ).toBeGreaterThan( 100 );
		expect( selection.y ).toBeGreaterThan( 50 );

		await expect(
			page.getByRole( 'spinbutton', { name: 'horizontal start position' } )
		).toHaveValue( String( selection.x ) );
		await expect(
			page.getByRole( 'spinbutton', { name: 'vertical start position' } )
		).toHaveValue( String( selection.y ) );

		// Typing a size keeps the position of the selection.
		await page
			.getByRole( 'spinbutton', { name: 'selection width' } )
			.fill( '100' );
		await page.keyboard.press( 'Tab' );

		await expect
			.poll( () => getStoredSelection( page ) )
			.toMatchObject( { x: selection.x, y: selection.y, w: '100' } );

		// The crop is applied at that position.
		await page.getByRole( 'button', { name: 'Apply Crop' } ).click();

		await expect
			.poll( async () =>
				JSON.parse(
					await page.locator( `#imgedit-history-${ id }` ).inputValue()
				).pop()
			)
			.toMatchObject( { c: { x: selection.x, y: selection.y } } );
	} );

	test( 'moves the selection to the edge when a typed size does not fit', async ( {
		page,
	} ) => {
		const startX = page.getByRole( 'spinbutton', {
			name: 'horizontal start position',
		} );

		await dragSelection( page, [ 150, 105 ], [ 300, 255 ] );

		// The full image width does not fit at the dragged position.
		await page
			.getByRole( 'spinbutton', { name: 'selection width' } )
			.fill( '640' );
		await page.keyboard.press( 'Tab' );

		await expect( startX ).toHaveValue( '0' );

		// Typing another size keeps the selection at the edge.
		await page
			.getByRole( 'spinbutton', { name: 'selection height' } )
			.fill( '100' );
		await page.keyboard.press( 'Tab' );

		await expect
			.poll( () => getStoredSelection( page ) )
			.toMatchObject( { x: 0, w: '640', h: '100' } );
		expect(
			await page.evaluate( () => window.imageEdit.iasapi.getSelection().x1 )
		).toBe( 0 );
	} );

	test( 'restores the selection when the crop tool is opened again', async ( {
		page,
	} ) => {
		const crop = page.getByRole( 'button', { name: 'Crop', exact: true } );
		const getSelection = () =>
			page.evaluate( () => window.imageEdit.iasapi.getSelection() );

		await dragSelection( page, [ 150, 105 ], [ 300, 255 ] );
		const selection = await getSelection();

		await crop.click();
		await crop.click();

		const restored = await getSelection();
		for ( const edge of [ 'x1', 'y1', 'x2', 'y2' ] ) {
			// Converting to full size pixels and back can be one pixel off.
			expect(
				Math.abs( restored[ edge ] - selection[ edge ] ),
				edge
			).toBeLessThanOrEqual( 1 );
		}
	} );

	test( 'restores a selection that starts at the top left corner', async ( {
		page,
	} ) => {
		const crop = page.getByRole( 'button', { name: 'Crop', exact: true } );
		const getSelection = () =>
			page.evaluate( () => window.imageEdit.iasapi.getSelection() );

		await dragSelection( page, [ 0, 0 ], [ 150, 150 ] );
		const selection = await getSelection();
		expect( selection ).toMatchObject( { x1: 0, y1: 0 } );

		await crop.click();
		await crop.click();

		const restored = await getSelection();
		for ( const edge of [ 'x1', 'y1', 'x2', 'y2' ] ) {
			// Converting to full size pixels and back can be one pixel off.
			expect(
				Math.abs( restored[ edge ] - selection[ edge ] ),
				edge
			).toBeLessThanOrEqual( 1 );
		}
	} );
} );
