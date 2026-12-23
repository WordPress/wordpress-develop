/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Insert/edit link dialog', () => {
	test( 'keeps the typed URL and link text when an arrow key is pressed in their fields', async ( {
		admin,
		page,
		postFactory,
		requestUtils,
	} ) => {
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'Link target' ),
			status: 'publish',
		} );
		const comment = await requestUtils.createComment( {
			post: post.id,
			content: 'A comment.',
		} );

		// The dialog is also part of the Edit Comment screen, which needs no plugin.
		await admin.visitAdminPage(
			'comment.php',
			`action=editcomment&c=${ comment.id }`
		);
		await page.getByRole( 'button', { name: 'Insert link' } ).click();

		// On this screen the dialog is inside an element with `aria-hidden`, so its fields can't be found by role.
		const url = page.locator( '#wp-link-url' );
		const linkText = page.locator( '#wp-link-text' );
		const results = page.locator( '#most-recent-results li' );
		const selected = page.locator( '#most-recent-results li.selected' );

		// The arrow keys select a result, so wait for the results.
		await expect( results.first() ).toBeVisible();

		await url.fill( 'https://example.org/' );
		await url.press( 'ArrowDown' );
		await expect( selected ).toHaveCount( 0 );
		await expect( url ).toHaveValue( 'https://example.org/' );

		await linkText.fill( 'Example' );
		await linkText.press( 'ArrowDown' );
		await expect( selected ).toHaveCount( 0 );
		await expect( url ).toHaveValue( 'https://example.org/' );
		await expect( linkText ).toHaveValue( 'Example' );

		// They still select a result from the search field.
		await page.locator( '#wp-link-search' ).press( 'ArrowDown' );
		await expect( selected ).toHaveCount( 1 );
		await expect( url ).not.toHaveValue( 'https://example.org/' );
	} );
} );
