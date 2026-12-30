/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test( 'Plugin details keeps keyboard focus in the active panel', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'plugins.php' );
	await page.route( '**/wp-plugin-details-test*', ( route ) =>
		route.fulfill( {
			contentType: 'text/html',
			body: `
				<div id="plugin-information-tabs"><a href="#faq">FAQ</a></div>
				<a id="first" href="#description">Description link</a>
				<a id="last" href="#answer" hidden>Answer link</a>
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
	await page.getByText( 'Sample plugin details' ).click();

	const frame = page.frameLocator( '#TB_iframeContent' );
	const close = page.locator( '#TB_closeWindowButton' );
	await expect( close ).toBeFocused();
	const tab = frame.getByRole( 'link', { name: 'FAQ' } );

	// The child can register its tab handler after the parent's load handler.
	await tab.evaluate( ( link ) => {
		link.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			link.ownerDocument.getElementById( 'first' ).hidden = true;
			link.ownerDocument.getElementById( 'last' ).hidden = false;
		} );
	} );
	await tab.click();
	const answer = frame.getByRole( 'link', { name: 'Answer link' } );
	await expect( answer ).toBeVisible();
	await close.press( 'Shift+Tab' );
	await expect( answer ).toBeFocused();
	await answer.press( 'Tab' );
	await expect( close ).toBeFocused();
} );
