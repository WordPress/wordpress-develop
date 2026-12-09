/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Reset password', () => {
	// See https://core.trac.wordpress.org/ticket/34697.
	for ( const loginPath of [ 'wp-login.php', 'wp-login.php/' ] ) {
		test( `should reset the password from a link to ${ loginPath }`, async ( {
			loggedOutPage,
			muPlugin,
			userFactory,
			baseURL,
		} ) => {
			const { username } = await userFactory.create( {
				roles: [ 'subscriber' ],
			} );
			const trigger = randomUUID();
			await muPlugin.write(
				'reset-password-key.php',
				`<?php
				add_action(
					'init',
					function () {
						if ( isset( $_GET['${ trigger }'] ) ) {
							echo get_password_reset_key( get_user_by( 'login', '${ username }' ) );
							exit;
						}
					}
				);`
			);

			const base = baseURL.endsWith( '/' ) ? baseURL : `${ baseURL }/`;
			const keyResponse = await loggedOutPage.request.get(
				`${ base }?${ trigger }`
			);
			const key = ( await keyResponse.text() ).trim();

			await loggedOutPage.goto(
				new URL(
					`${ loginPath }?action=rp&key=${ key }&login=${ username }`,
					base
				).href
			);
			await loggedOutPage
				.getByLabel( 'New password', { exact: true } )
				.fill( `${ randomUUID() }-Aa1!` );
			await loggedOutPage
				.getByRole( 'button', { name: 'Save Password' } )
				.click();

			await expect(
				loggedOutPage.getByText( 'Your password has been reset.' )
			).toBeVisible();
		} );
	}
} );
