/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../../fixtures';
import { signIn } from '../../fixtures/user';
import { adminNotice } from '../../utils/admin';

test.describe( 'Profile email address change', () => {
	test.use( {
		storageState: { cookies: [], origins: [] },
	} );

	test.beforeEach( async ( { page, userFactory } ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'subscriber' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\/profile\.php/ );
	} );

	test( 'requests confirmation for an email address with an apostrophe', async ( {
		page,
	} ) => {
		const email = `o'neil-${ randomUUID() }@example.org`;

		await page.getByLabel( 'Email (required)' ).fill( email );
		await page.getByRole( 'button', { name: 'Update Profile' } ).click();

		await expect( adminNotice( page ) ).toContainText( 'Profile updated.' );
		await expect(
			page.getByText(
				`Your email address has not been updated yet. Please check your inbox at ${ email } for a confirmation email.`
			)
		).toBeVisible();
	} );
} );
