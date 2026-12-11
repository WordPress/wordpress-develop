/**
 * External dependencies
 */
import fs from 'fs';
import path from 'path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import {
	TEST_IMAGE_PATH,
	TEST_SVG_PATH,
	trackUploads,
} from '../utils/media-pipeline';

test( 'Test dismissing failed upload works correctly', async ({ page, admin }) => {
	await admin.visitAdminPage( '/media-new.php' );

	// It takes a moment for the multi-file uploader to become available.
	const input = page.locator( '#plupload-upload-ui input[type="file"]' );
	await expect( input ).toBeAttached( { timeout: 10_000 } );

	// Upload a file that will fail.
	await input.setInputFiles( TEST_SVG_PATH );

	// Ensure the error message is visible.
	await expect(
		page.getByText('“sample.svg” has failed to upload.')
	).toBeVisible();

	// Ensure the error message is dismissed.
	await page.getByRole('button', { name: 'Dismiss' }).click();
	await expect(
		page.getByText('“sample.svg” has failed to upload.')
	).not.toBeVisible();
} );

test( 'uploads a JPEG and shows the completed attachment', async ( {
	page,
	admin,
	attachments,
} ) => {
	trackUploads( page, attachments );
	await admin.visitAdminPage( '/media-new.php' );
	const fileChooserPromise = page.waitForEvent( 'filechooser' );
	await page
		.getByRole( 'button', { name: 'Select Files', exact: true } )
		.click();
	const fileChooser = await fileChooserPromise;
	const uploadResponsePromise = page.waitForResponse( ( response ) => {
		if ( response.request().method() !== 'POST' ) {
			return false;
		}

		const url = new URL( response.url() );

		// Client-side processing creates attachments through the REST API.
		if (
			url.pathname.endsWith( '/wp/v2/media' ) ||
			url.searchParams.get( 'rest_route' ) === '/wp/v2/media'
		) {
			return true;
		}

		// Ignore the separate request that fetches completed attachment markup.
		return (
			url.pathname.endsWith( '/async-upload.php' ) &&
			response
				.request()
				.headers()
				[ 'content-type' ]?.startsWith( 'multipart/form-data' )
		);
	} );
	await fileChooser.setFiles(
		path.join( __dirname, '../../phpunit/data/images/test-image.jpg' )
	);
	const uploadResponse = await uploadResponsePromise;
	let attachmentId = Number(
		uploadResponse.headers()[ 'x-wp-upload-attachment-id' ]
	);
	if ( ! attachmentId ) {
		attachmentId = Number(
			uploadResponse.headers()[ 'content-type' ]?.includes(
				'application/json'
			)
				? ( await uploadResponse.json() ).id
				: await uploadResponse.text()
		);
	}
	expect( uploadResponse.ok() ).toBe( true );
	expect( attachmentId ).toBeGreaterThan( 0 );
	attachments.track( attachmentId );

	await expect(
		page.getByText( 'test-image', { exact: true } )
	).toBeVisible();
	const editLink = page.getByRole( 'link', {
		name: 'Edit',
		exact: true,
	} );
	await expect( editLink ).toBeVisible();
	await expect( editLink ).toHaveAttribute(
		'href',
		new RegExp( `[?&]post=${ attachmentId }&` )
	);
} );

// A file name with an apostrophe, as in the report: some hosts' firewalls
// reject an upload with such a name with an HTTP 403.
const APOSTROPHE_IMAGE = {
	name: "test'image.jpg",
	mimeType: 'image/jpeg',
	buffer: fs.readFileSync( TEST_IMAGE_PATH ),
};

/**
 * Answers every classic upload with an HTTP error instead of running it.
 *
 * @param {import('@playwright/test').Page} page
 * @param {number}                          status The HTTP status to answer with.
 */
async function failClassicUploads( page, status ) {
	await page.route( '**/wp-admin/async-upload.php', ( route ) =>
		route.fulfill( {
			status,
			contentType: 'text/plain',
			body: `Simulated HTTP ${ status } for testing`,
		} )
	);
}

/**
 * Uploads a file from the Media Library grid and finds the message of the
 * error the grid shows for it.
 *
 * @param {import('@playwright/test').Page}                    page
 * @param {{ name: string, mimeType: string, buffer: Buffer }} file The file to upload.
 * @return {Promise<import('@playwright/test').Locator>} The error message.
 */
async function uploadFromGrid( page, file ) {
	// The plupload HTML5 runtime creates this hidden file input over the
	// "Add Media File" browse button; setting files on it triggers FilesAdded.
	const fileInput = page
		.locator( '.moxie-shim-html5 input[type="file"]' )
		.first();
	await expect( fileInput ).toBeAttached( { timeout: 30_000 } );
	await fileInput.setInputFiles( file );

	return page
		.locator( '.upload-error' )
		.filter( { hasText: file.name } )
		.locator( '.upload-error-message' );
}

test.describe( 'Media Library grid upload errors', () => {
	test.beforeEach( async ( { page } ) => {
		// Without the Document-Isolation-Policy header the page is not
		// cross-origin isolated, so the grid uploads through classic plupload
		// and words its errors with wp.Uploader.errorMap.
		await page.route(
			( url ) => url.pathname.endsWith( '/wp-admin/upload.php' ),
			async ( route ) => {
				const response = await route.fetch();
				const headers = { ...response.headers() };
				delete headers[ 'document-isolation-policy' ];
				await route.fulfill( { response, headers } );
			}
		);
	} );

	test( 'shows the generic HTTP error when the server rejects an image', async ( {
		page,
		admin,
	} ) => {
		await failClassicUploads( page, 403 );
		await admin.visitAdminPage( 'upload.php', 'mode=grid' );

		const message = await uploadFromGrid( page, APOSTROPHE_IMAGE );

		await expect( message ).toContainText(
			'Unexpected response from the server.'
		);
		await expect( message ).not.toContainText(
			'The server cannot process the image.'
		);
	} );

	test( 'keeps the image processing error when the server fails', async ( {
		page,
		admin,
	} ) => {
		await failClassicUploads( page, 500 );
		await admin.visitAdminPage( 'upload.php', 'mode=grid' );

		const message = await uploadFromGrid( page, APOSTROPHE_IMAGE );

		await expect( message ).toContainText(
			'The server cannot process the image.'
		);
	} );
} );
