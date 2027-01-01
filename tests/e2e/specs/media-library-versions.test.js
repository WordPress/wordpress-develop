/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import path from 'node:path';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const IMAGE = path.resolve( 'tests/phpunit/data/images/canola.jpg' );

test.describe( 'Media library image versions', () => {
	let latest;
	let media;
	let posts;
	let title;

	test.beforeEach( async ( { requestUtils } ) => {
		media = [];
		posts = [];
		title = `e2e-versions-${ randomUUID() }`;

		const original = await requestUtils.uploadMedia( IMAGE );
		media.push( original.id );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/media/${ original.id }`,
			data: { title },
		} );

		// Two edits, the second one made from the first.
		latest = original;
		for ( const width of [ 60, 40 ] ) {
			latest = await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/media/${ latest.id }/edit`,
				data: {
					src: latest.source_url,
					modifiers: [
						{
							type: 'crop',
							args: { left: 0, top: 0, width, height: 50 },
						},
					],
				},
			} );
			media.push( latest.id );
		}
	} );

	test.afterEach( async ( { requestUtils } ) => {
		for ( const id of posts ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/posts/${ id }`,
				params: { force: true },
			} );
		}
		if ( ! media.length ) {
			return;
		}
		// A test may have deleted some of them.
		const remaining = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: { include: media, per_page: media.length },
		} );
		for ( const { id } of remaining ) {
			await requestUtils.deleteMedia( id );
		}
	} );

	test( 'changes the current version in the grid without changing posts', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			title: 'Uses the second edit',
			status: 'publish',
			content: `<!-- wp:image {"id":${ latest.id }} --><figure class="wp-block-image"><img src="${ latest.source_url }" alt="Canola" class="wp-image-${ latest.id }"/></figure><!-- /wp:image -->`,
		} );
		posts.push( post.id );

		await admin.visitAdminPage( 'upload.php', 'mode=grid' );

		const items = page.getByRole( 'checkbox', { name: title } );
		await expect( items ).toHaveCount( 1 );
		await expect( items ).toHaveAccessibleDescription( '2 edits' );

		await items.click();
		const details = page.getByRole( 'dialog' );
		await expect(
			details.getByRole( 'button', { name: /^Edit 2 Current/ } )
		).toHaveAttribute( 'aria-current', 'true' );

		const original = details.getByRole( 'button', { name: /^Original/ } );
		await original.click();
		await expect( original ).toHaveAttribute( 'aria-current', 'true' );
		await expect( original ).toBeFocused();

		await details
			.getByRole( 'button', { name: 'Set as current version' } )
			.click();
		await expect(
			details.getByRole( 'button', { name: /^Original Current/ } )
		).toBeFocused();

		await admin.visitAdminPage( 'upload.php', 'mode=grid' );
		await items.click();
		await expect(
			details.getByRole( 'button', { name: /^Original Current/ } )
		).toBeVisible();

		await page.goto( post.link );
		await expect(
			page.getByRole( 'img', { name: 'Canola' } )
		).toHaveAttribute( 'src', latest.source_url );
	} );

	test( 'lists the version before a deleted one in the grid', async ( {
		admin,
		page,
	} ) => {
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		await admin.visitAdminPage( 'upload.php', 'mode=grid' );

		const items = page.getByRole( 'checkbox', { name: title } );
		await items.click();
		await page
			.getByRole( 'button', { name: 'Delete this version permanently' } )
			.click();

		await expect( page.getByRole( 'dialog' ) ).toBeHidden();
		await expect( items ).toHaveCount( 1 );
		await expect( items ).toHaveAccessibleDescription( '1 edit' );
	} );

	test( 'changes the current version in the list and on the Edit Media screen', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'upload.php', `mode=list&s=${ title }` );

		const toggle = page.getByRole( 'button', { name: '2 edits' } );
		await expect( toggle ).toHaveCount( 1 );
		await toggle.click();
		await expect( toggle ).toHaveAttribute( 'aria-expanded', 'true' );

		await page
			.getByRole( 'link', { name: 'Set as current version: Original' } )
			.click();
		await expect( page.getByText( 'Media file updated.' ) ).toBeVisible();

		await toggle.click();
		await expect(
			page.getByRole( 'link', { name: /^Original Current/ } )
		).toBeVisible();

		await page.getByRole( 'link', { name: /^Edit 1/ } ).click();
		await expect(
			page.getByRole( 'link', { name: /^Edit 1/ } )
		).toHaveAttribute( 'aria-current', 'page' );
		await page
			.getByRole( 'link', { name: 'Set as current version: Edit 1' } )
			.click();
		await expect( page.getByText( 'Media file updated.' ) ).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: /^Edit 1 Current/ } )
		).toBeVisible();
	} );
} );
