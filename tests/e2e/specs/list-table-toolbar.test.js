/**
 * External dependencies
 */
import { resolve } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'List table toolbar', () => {
	test( 'hides bulk actions when the table has no items', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php', 's=no-post-matches-this' );

		await expect(
			page.locator( '.tablenav.top .bulkactions' )
		).toBeHidden();
	} );

	test( 'wraps the Media filter bar on a narrow screen', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await requestUtils.uploadMedia(
			resolve( 'tests/e2e/assets/test-image.jpg' )
		);
		await page.setViewportSize( { width: 375, height: 800 } );
		await admin.visitAdminPage( 'upload.php', 'mode=list' );

		// A plugin can add its own filter through restrict_manage_posts.
		await page.evaluate( () => {
			const actions = document.querySelector( '.wp-filter .actions' );
			const select = document.createElement( 'select' );
			select.innerHTML =
				'<option>All media categories from a plugin</option>';
			actions.insertBefore(
				select,
				actions.querySelector( 'input[type="submit"]' )
			);
		} );

		const overflows = await page.evaluate(
			() =>
				document.documentElement.scrollWidth >
				document.documentElement.clientWidth
		);
		await requestUtils.deleteMedia( media.id );

		expect( overflows ).toBe( false );
	} );

	test( 'keeps the bulk actions layout after adding the first tag', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const tags = await requestUtils.rest( {
			path: 'wp/v2/tags',
			params: { per_page: 100, hide_empty: false },
		} );
		for ( const tag of tags ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `wp/v2/tags/${ tag.id }`,
				params: { force: true },
			} );
		}

		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=post_tag' );
		await page.locator( '#tag-name' ).fill( 'First tag' );
		await page.locator( '#submit' ).click();
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 1 );

		await expect( page.locator( '.tablenav.top .bulkactions' ) ).toHaveCSS(
			'display',
			'flex'
		);

		const [ added ] = await requestUtils.rest( {
			path: 'wp/v2/tags',
			params: { search: 'First tag' },
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `wp/v2/tags/${ added.id }`,
			params: { force: true },
		} );
	} );
} );
