/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { wpCli } from '../utils/wp-cli';
import { PERMALINK_SETTINGS } from '../utils/locks';

/**
 * Restores permalink options and flushes rewrite rules.
 *
 * Permalink form saves rewrite state, so option restore alone can leave stale rules.
 *
 * @param {Object} siteOptions Site options fixture.
 * @param {string} baseURL     Site URL.
 * @param {Object} values      Option values to restore.
 */
async function restorePermalinkOptions( siteOptions, baseURL, values ) {
	await siteOptions.set( values );
	wpCli( [ `--url=${ baseURL }`, 'rewrite', 'flush', '--hard' ] );
}

test.describe( 'Settings -> Permalinks', { lock: PERMALINK_SETTINGS }, () => {
	test.beforeEach( async ( { siteOptions } ) => {
		await siteOptions.remember( [
			'permalink_structure',
			'category_base',
			'tag_base',
		] );
	} );

	test( 'Saves custom category and tag bases', async ( {
		admin,
		page,
		siteOptions,
		baseURL,
	} ) => {
		const original = await siteOptions.get( [
			'permalink_structure',
			'category_base',
			'tag_base',
		] );

		// Pretty permalinks are required for custom bases to matter.
		expect( original.permalink_structure ).not.toBe( '' );

		try {
			await admin.visitAdminPage( 'options-permalink.php' );

			const categoryBase = page.getByLabel( 'Category base', {
				exact: true,
			} );
			const tagBase = page.getByLabel( 'Tag base', { exact: true } );

			// Non-default values so persistence is verified on a fresh site.
			await categoryBase.fill( 'e2e-topics' );
			await tagBase.fill( 'e2e-labels' );

			await page.getByRole( 'button', { name: 'Save Changes' } ).click();

			await expect(
				page.locator( '#setting-error-settings_updated' )
			).toContainText( 'Permalink structure updated.' );
			// Displayed values are slash-trimmed by `_wp_filter_taxonomy_base()`.
			await expect( categoryBase ).toHaveValue( 'e2e-topics' );
			await expect( tagBase ).toHaveValue( 'e2e-labels' );
		} finally {
			await restorePermalinkOptions( siteOptions, baseURL, original );
		}
	} );

	test( 'Category base is used for category archive URLs', async ( {
		admin,
		page,
		requestUtils,
		siteOptions,
		baseURL,
	} ) => {
		const original = await siteOptions.get( [
			'permalink_structure',
			'category_base',
			'tag_base',
		] );
		expect( original.permalink_structure ).not.toBe( '' );

		const suffix = randomUUID().slice( 0, 8 );
		const category = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: {
				name: `e2e-permalink-cat-${ suffix }`,
				slug: `e2e-permalink-cat-${ suffix }`,
			},
		} );

		try {
			await admin.visitAdminPage( 'options-permalink.php' );

			const categoryBase = page.getByLabel( 'Category base', {
				exact: true,
			} );
			await categoryBase.fill( 'e2e-topics' );
			await page.getByRole( 'button', { name: 'Save Changes' } ).click();

			await expect(
				page.locator( '#setting-error-settings_updated' )
			).toContainText( 'Permalink structure updated.' );
			// Displayed values are slash-trimmed by `_wp_filter_taxonomy_base()`.
			await expect( categoryBase ).toHaveValue( 'e2e-topics' );

			await page.goto( `/e2e-topics/${ category.slug }/` );
			// Body class verifies resolution without depending on archive heading content.
			await expect( page.locator( 'body' ) ).toHaveClass(
				new RegExp( `\\bcategory-${ category.slug }\\b` )
			);
		} finally {
			try {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/categories/${ category.id }`,
					params: { force: true },
				} );
			} finally {
				await restorePermalinkOptions( siteOptions, baseURL, original );
			}
		}
	} );
} );
