/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Authorize application', () => {
	test( 'should mark the approve button as disabled until the redirect is confirmed', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'authorize-application.php',
			new URLSearchParams( {
				app_name: 'Test Application',
				success_url: 'https://example.org/',
			} ).toString()
		);

		const approveButton = page.getByRole( 'button', {
			name: 'Yes, I approve of this connection',
		} );
		const confirmation = page.getByRole( 'checkbox', {
			name: /^I understand that my username/,
		} );

		await expect( approveButton ).toBeDisabled();

		await confirmation.check();
		await expect( approveButton ).toBeEnabled();

		await confirmation.uncheck();
		await expect( approveButton ).toBeDisabled();
	} );
} );
