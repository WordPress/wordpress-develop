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
	test( 'Saves custom category and tag bases and uses category base in archive URLs', async ( {
		admin,
		page,
		requestUtils,
		siteOptions,
		baseURL,
	} ) => {
		const original = await siteOptions.remember( [
			'permalink_structure',
			'category_base',
			'tag_base',
		] );

		// Pretty permalinks are required for custom bases to matter.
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

	test( 'Switches to a custom structure when a tag is removed', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-permalink.php' );

		const structure = page.locator( '#permalink_structure' );
		const customStructure = page.locator( '#custom_selection' );
		const yearTag = page.getByRole( 'button', { name: /^year \(/ } );
		const postIdTag = page.getByRole( 'button', { name: /^post_id \(/ } );
		const yearLabel =
			'year (The year of the post, four digits, for example 2004.)';

		await page.getByRole( 'radio', { name: 'Day and name' } ).check();
		await expect( structure ).toHaveValue(
			'/%year%/%monthnum%/%day%/%postname%/'
		);
		// Another preset with the same tag must not change what the button is reset to.
		await page.getByRole( 'radio', { name: 'Month and name' } ).check();
		await expect( yearTag ).toHaveAccessibleName(
			'year (already used in permalink structure)'
		);
		await expect( yearTag ).toHaveAttribute( 'aria-pressed', 'true' );

		await yearTag.click();
		await expect( structure ).toHaveValue( '/%monthnum%/%postname%/' );
		await expect( customStructure ).toBeChecked();
		await expect( yearTag ).toHaveAccessibleName( yearLabel );
		await expect( yearTag ).toHaveAttribute( 'aria-pressed', 'false' );

		// The tag in this structure has no trailing slash.
		await page.getByRole( 'radio', { name: 'Numeric' } ).check();
		await expect( structure ).toHaveValue( '/archives/%post_id%' );

		await postIdTag.click();
		await expect( structure ).toHaveValue( '/archives/' );
		await expect( customStructure ).toBeChecked();
		await expect( page.locator( '#custom_selection_updated' ) ).toHaveText(
			'post_id removed from permalink structure'
		);
		await expect( postIdTag ).toHaveAttribute( 'aria-pressed', 'false' );
	} );
} );
