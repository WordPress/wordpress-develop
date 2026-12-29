/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Image editor undo', () => {
	let id;

	test.beforeEach( async ( { admin, attachments, page } ) => {
		// A 640 × 480 image.
		( { id } = await attachments.upload(
			join( process.cwd(), 'tests/e2e/assets/test-image.jpg' )
		) );
		await admin.visitAdminPage( '/post.php', `post=${ id }&action=edit` );
		await page.getByRole( 'button', { name: 'Edit Image' } ).click();
		await expect( page.locator( `#image-preview-${ id }` ) ).toBeVisible();
	} );

	/**
	 * Clicks a button in the image editor and waits for the new preview.
	 *
	 * @param {import('@playwright/test').Page}    page   The page.
	 * @param {import('@playwright/test').Locator} button The button.
	 */
	async function editAndWait( page, button ) {
		await Promise.all( [
			page.waitForResponse( ( response ) =>
				response.url().includes( 'action=imgedit-preview' )
			),
			button.click(),
		] );
		await expect( page.locator( `#imgedit-wait-${ id }` ) ).toBeHidden();
	}

	/**
	 * Rotates the image to the right twice.
	 *
	 * @param {import('@playwright/test').Page} page The page.
	 */
	async function rotateTwice( page ) {
		const rotation = page.getByRole( 'button', { name: 'Image Rotation' } );

		for ( let i = 0; i < 2; i++ ) {
			await rotation.click();
			await editAndWait(
				page,
				page.getByRole( 'button', { name: 'Rotate 90° right' } )
			);
		}
	}

	test( 'saves the edits that are left after undoing one of them', async ( {
		page,
		requestUtils,
	} ) => {
		const saveEdits = page.getByRole( 'button', { name: 'Save Edits' } );

		await rotateTwice( page );
		await expect( saveEdits ).toBeEnabled();

		await editAndWait( page, page.getByRole( 'button', { name: 'Undo' } ) );
		await expect( saveEdits ).toBeEnabled();

		await saveEdits.click();

		// Only the first rotation is saved. Saving both, or none, keeps 640 × 480.
		await expect( page.locator( `#media-dims-${ id }` ) ).toHaveText(
			'480 × 640'
		);
		const media = await requestUtils.rest( {
			path: `/wp/v2/media/${ id }`,
			params: { context: 'edit' },
		} );
		expect( media.media_details ).toMatchObject( {
			width: 480,
			height: 640,
		} );
	} );

	test( 'does not allow saving after undoing all edits', async ( {
		page,
	} ) => {
		const saveEdits = page.getByRole( 'button', { name: 'Save Edits' } );
		const undo = page.getByRole( 'button', { name: 'Undo' } );

		await rotateTwice( page );
		await editAndWait( page, undo );
		await editAndWait( page, undo );

		await expect( saveEdits ).toBeDisabled();

		// Redoing an edit allows saving again.
		await editAndWait( page, page.getByRole( 'button', { name: 'Redo' } ) );

		await expect( saveEdits ).toBeEnabled();
	} );
} );
