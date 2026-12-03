/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { READING_SETTINGS, WRITING_SETTINGS } from '../utils/locks';

test.describe(
	'Settings -> Writing',
	{ lock: [ WRITING_SETTINGS, READING_SETTINGS ] },
	() => {
		test.beforeEach( async ( { siteOptions } ) => {
			await siteOptions.remember( [
				'default_category',
				'default_link_category',
				'default_post_format',
				'mailserver_url',
				'mailserver_port',
				'mailserver_login',
				'ping_sites',
			] );
		} );

		test( 'Saves default post format and post via email server settings', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'options-writing.php' );

			const defaultPostFormat = page.getByLabel( 'Default Post Format', {
				exact: true,
			} );
			const mailserverUrl = page.getByLabel( 'Mail Server', {
				exact: true,
			} );
			const mailserverPort = page.getByLabel( 'Port', { exact: true } );
			const mailserverLogin = page.getByLabel( 'Login Name', {
				exact: true,
			} );

			await defaultPostFormat.selectOption( 'aside' );
			await mailserverUrl.fill( 'smtp.e2e-test.example' );
			await mailserverPort.fill( '995' );
			await mailserverLogin.fill( 'e2e-writing-mailuser' );

			await page.getByRole( 'button', { name: 'Save Changes' } ).click();

			await expect(
				page.locator( '#setting-error-settings_updated' )
			).toContainText( 'Settings saved.' );
			await expect( defaultPostFormat ).toHaveValue( 'aside' );
			await expect( mailserverUrl ).toHaveValue( 'smtp.e2e-test.example' );
			await expect( mailserverPort ).toHaveValue( '995' );
			await expect( mailserverLogin ).toHaveValue( 'e2e-writing-mailuser' );
		} );

		test( 'Default post category is applied to newly created posts', async ( {
			admin,
			page,
			requestUtils,
			siteOptions,
		} ) => {
			const originalOptions = await siteOptions.get( [ 'default_category' ] );
			const suffix = randomUUID().slice( 0, 8 );
			const category = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/categories',
				data: {
					name: `e2e-writing-default-${ suffix }`,
					slug: `e2e-writing-default-${ suffix }`,
				},
			} );

			let post;

			try {
				await admin.visitAdminPage( 'options-writing.php' );

				const defaultCategory = page.getByLabel(
					'Default Post Category',
					{ exact: true }
				);
				await defaultCategory.selectOption( String( category.id ) );

				await page.getByRole( 'button', { name: 'Save Changes' } ).click();

				await expect(
					page.locator( '#setting-error-settings_updated' )
				).toContainText( 'Settings saved.' );
				await expect( defaultCategory ).toHaveValue( String( category.id ) );

				post = await requestUtils.createPost( {
					title: `Writing Settings default category ${ suffix }`,
					status: 'publish',
					content:
						'Created to verify the Writing Settings default category.',
				} );

				const saved = await requestUtils.rest( {
					path: `/wp/v2/posts/${ post.id }`,
					params: { context: 'edit' },
				} );
				expect( saved.categories ).toEqual( [ category.id ] );
			} finally {
				if ( post?.id ) {
					await requestUtils.rest( {
						method: 'DELETE',
						path: `/wp/v2/posts/${ post.id }`,
						params: { force: true },
					} );
				}

				// Restore before deleting: WordPress forbids deleting the active default category.
				await siteOptions.set( {
					default_category: String( originalOptions.default_category ),
				} );

				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/categories/${ category.id }`,
					params: { force: true },
				} );
			}
		} );
	}
);
