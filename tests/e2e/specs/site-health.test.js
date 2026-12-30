/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test( 'Site Health lists a result with a description', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'site-health.php' );

	await page.getByRole( 'button', { name: 'Passed tests' } ).click();
	await page
		.getByRole( 'button', { name: 'PHP default timezone is valid' } )
		.click();

	await expect(
		page.getByText( 'PHP default timezone was configured by WordPress' )
	).toBeVisible();
} );
