/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'Site Health Status', () => {
	test( 'Copies the status results once all tests have finished', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'site-health.php' );

		const copyButton = page.getByRole( 'button', {
			name: 'Copy site status to clipboard',
		} );

		await expect( copyButton ).toBeVisible();

		// The button is enabled once the asynchronous tests have completed.
		await expect( copyButton ).toBeEnabled( { timeout: 60000 } );

		const clipboardText = await copyButton.getAttribute(
			'data-clipboard-text'
		);

		expect( clipboardText ).toMatch( /^### Site Health Status ###\n/ );
		expect( clipboardText ).toMatch(
			/\n### \d+ items? with no issues detected ###\n/
		);

		// HTML from the test descriptions must not leak into the plain text report.
		expect( clipboardText ).not.toMatch( /<\/?[a-z][^>]*>/i );

		await copyButton.click();

		await expect(
			page.locator( '.site-health-copy-status .success' )
		).toBeVisible();
	} );
} );
