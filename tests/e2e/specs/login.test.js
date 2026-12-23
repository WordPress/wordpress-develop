/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { GENERAL_SETTINGS } from '../utils/locks';

/**
 * Gets the URL of a form on the login screen.
 *
 * `loggedOutPage` doesn't resolve a relative URL against a `baseURL` with a subdirectory.
 *
 * @param {string} baseURL Site URL.
 * @param {string} action  The action of the form.
 * @return {string} The URL of the form.
 */
function getLoginURL( baseURL, action ) {
	return new URL(
		`wp-login.php?action=${ action }`,
		baseURL.endsWith( '/' ) ? baseURL : `${ baseURL }/`
	).href;
}

test.describe( 'Login screen forms', () => {
	test( 'describes the lost password field with the error', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await page.goto( getLoginURL( baseURL, 'lostpassword' ) );

		const userLogin = page.getByRole( 'textbox', {
			name: 'Username or Email Address',
		} );
		await expect( userLogin ).not.toHaveAttribute( 'aria-describedby' );

		await userLogin.fill( `missing-${ randomUUID() }` );
		await page.getByRole( 'button', { name: 'Get New Password' } ).click();

		await expect( userLogin ).toHaveAccessibleDescription(
			'Error: There is no account with that username or email address.'
		);
	} );

	test.describe( 'Registration', { lock: GENERAL_SETTINGS }, () => {
		test( 'describes the registration fields with the errors', async ( {
			loggedOutPage: page,
			siteOptions,
			baseURL,
		} ) => {
			await siteOptions.set( { users_can_register: 1 } );
			await page.goto( getLoginURL( baseURL, 'register' ) );

			const userLogin = page.getByRole( 'textbox', { name: 'Username' } );
			const userEmail = page.getByRole( 'textbox', { name: 'Email' } );
			await expect( userLogin ).not.toHaveAttribute( 'aria-describedby' );
			await expect( userEmail ).not.toHaveAttribute( 'aria-describedby' );

			// The form has `novalidate`, so it can be submitted empty.
			await page.getByRole( 'button', { name: 'Register' } ).click();

			const errors =
				'Error: Please enter a username. Error: Please type your email address.';
			await expect( userLogin ).toHaveAccessibleDescription( errors );
			await expect( userEmail ).toHaveAccessibleDescription( errors );
		} );
	} );
} );
