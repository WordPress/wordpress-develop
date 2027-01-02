/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test( 'Plugin details wraps keyboard focus in the active panel', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'plugins.php' );
	await page.route( '**/wp-plugin-details-test*', ( route ) =>
		route.fulfill( {
			contentType: 'text/html',
			body: `
				<div id="plugin-information-tabs">
					<a href="#description">Description</a>
					<a href="#faq">FAQ</a>
				</div>
				<div id="description"><a href="#details">Details link</a></div>
				<div id="faq" hidden><a href="#answer">Answer link</a></div>
				<button disabled>Installed</button>
			`,
		} )
	);

	await page.evaluate( () => {
		const link = document.createElement( 'a' );
		link.href = '/wp-plugin-details-test?TB_iframe=true';
		link.className = 'thickbox open-plugin-details-modal';
		link.textContent = 'Sample plugin details';
		document.querySelector( '.wrap' ).appendChild( link );
	} );
	const opener = page.getByRole( 'link', { name: 'Sample plugin details' } );
	await opener.click();

	const frame = page.frameLocator( '#TB_iframeContent' );
	const close = page.locator( '#TB_closeWindowButton' );
	const details = frame.getByRole( 'link', { name: 'Details link' } );
	const answer = frame.getByRole( 'link', { name: 'Answer link' } );

	await expect( details ).toBeVisible();
	await expect( page.locator( '#TB_window' ) ).not.toHaveClass(
		/thickbox-loading/
	);
	await expect( close ).toBeFocused();
	await page.keyboard.press( 'Shift+Tab' );
	await expect( details ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await expect( close ).toBeFocused();

	// Register the child handlers after the parent has set up the focus trap.
	await frame
		.locator( '#plugin-information-tabs a' )
		.evaluateAll( ( tabs ) => {
			for ( const tab of tabs ) {
				tab.addEventListener( 'click', ( event ) => {
					event.preventDefault();
					const doc = tab.ownerDocument;
					doc.getElementById( 'description' ).hidden =
						tab.hash !== '#description';
					doc.getElementById( 'faq' ).hidden = tab.hash !== '#faq';
				} );
			}
		} );

	await frame.getByRole( 'link', { name: 'FAQ' } ).press( 'Enter' );
	await expect( details ).toBeHidden();
	await expect( answer ).toBeVisible();
	await close.press( 'Shift+Tab' );
	await expect( answer ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await expect( close ).toBeFocused();

	await frame.getByRole( 'link', { name: 'Description' } ).click();
	await expect( answer ).toBeHidden();
	await expect( details ).toBeVisible();
	await close.press( 'Shift+Tab' );
	await expect( details ).toBeFocused();
	await page.keyboard.press( 'Escape' );
	await expect( opener ).toBeFocused();
} );
