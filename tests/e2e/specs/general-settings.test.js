import { test, expect } from '../fixtures';
import { GENERAL_SETTINGS } from '../utils/locks';

test.describe( 'Settings -> General', { lock: GENERAL_SETTINGS }, () => {
	test( 'Saving General Settings preserves the active theme options', async ( {
		admin,
		page,
		siteSettings,
	} ) => {
		await admin.visitAdminPage( 'options.php' );
		const stylesheet = await page.locator( '#stylesheet' ).inputValue();
		const template = await page.locator( '#template' ).inputValue();
		expect( stylesheet ).not.toBe( '' );
		expect( template ).not.toBe( '' );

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

	test( 'Submitting General Settings more than once shows a single language install spinner', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-general.php' );
		await page.evaluate( () => {
			const languageSelect = document.querySelector( '#WPLANG' );
			if ( languageSelect ) {
				languageSelect.add( new Option( 'Test', 'xx_XX', true, true ) );
			}
			document
				.querySelector( '#submit' )
				.form.addEventListener( 'submit', ( event ) =>
					event.preventDefault()
				);
		} );

		const saveButton = page.getByRole( 'button', { name: 'Save Changes' } );
		await saveButton.click();
		await saveButton.click();
		await saveButton.click();

		await expect( page.locator( '.language-install-spinner' ) ).toHaveCount(
			1
		);
	} );
} );
