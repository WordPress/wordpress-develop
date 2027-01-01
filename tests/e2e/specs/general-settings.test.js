import { test, expect } from '../fixtures';
import { GENERAL_SETTINGS } from '../utils/locks';

test.describe( 'Settings -> General', { lock: GENERAL_SETTINGS }, () => {
	test( 'Saving General Settings preserves the active theme options', async ( {
		admin,
		page,
		siteSettings,
	} ) => {
		await admin.visitAdminPage( 'options.php' );
		const stylesheetInput = page.locator( '#stylesheet' );
		const templateInput = page.locator( '#template' );
		await expect( stylesheetInput ).not.toHaveValue( '' );
		await expect( templateInput ).not.toHaveValue( '' );
		const stylesheet = await stylesheetInput.inputValue();
		const template = await templateInput.inputValue();

		await admin.visitAdminPage( 'options-general.php' );
		const tagline = page.getByLabel( 'Tagline', { exact: true } );
		const originalTagline = await tagline.inputValue();
		const updatedTagline = (
			originalTagline + ' Updated in General Settings.'
		).trimStart();

		await siteSettings.remember( [ 'description' ] );
		await tagline.fill( updatedTagline );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect(
			page.locator( '#setting-error-settings_updated' )
		).toContainText( 'Settings saved.' );
		await expect( tagline ).toHaveValue( updatedTagline );

		await admin.visitAdminPage( 'options.php' );
		await expect( page.locator( '#stylesheet' ) ).toHaveValue( stylesheet );
		await expect( page.locator( '#template' ) ).toHaveValue( template );
	} );
} );

