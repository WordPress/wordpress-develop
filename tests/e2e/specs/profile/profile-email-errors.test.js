/**
 * Internal dependencies
 */
import { test, expect } from '../../fixtures';
import { signIn } from '../../fixtures/user';
import { adminNotice } from '../../utils/admin';

test.describe( 'Profile email address errors', () => {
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

	/**
	 * Submits the profile form with a new email address.
	 *
	 * @param {import('@playwright/test').Page} page  The profile page.
	 * @param {string}                          email The email address to submit.
	 */
	async function submitEmail( page, email ) {
		await page.getByLabel( 'Email (required)' ).fill( email );
		await page.getByRole( 'button', { name: 'Update Profile' } ).click();
	}

	test( 'shows an error for an invalid email address', async ( { page } ) => {
		await submitEmail( page, 'not-an-email' );

		await expect(
			page.locator( '.notice.error' ).filter( {
				hasText: 'Error: The email address is not correct.',
			} )
		).toBeVisible();
		await expect( adminNotice( page ) ).toHaveCount( 0 );
	} );

	test( 'shows an error for an email address used by another user', async ( {
		page,
		userFactory,
	} ) => {
		const { username: otherUsername } = await userFactory.create( {
			roles: [ 'subscriber' ],
		} );

		// The user factory gives each user the email address `<username>@example.org`.
		await submitEmail( page, `${ otherUsername }@example.org` );

		await expect(
			page.locator( '.notice.error' ).filter( {
				hasText: 'Error: The email address is already used.',
			} )
		).toBeVisible();
		await expect( adminNotice( page ) ).toHaveCount( 0 );
	} );
} );
