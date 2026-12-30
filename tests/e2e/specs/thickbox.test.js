/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

for ( const modal of [ false, true ] ) {
	test( `ThickBox finishes loading without inline handlers (modal=${ modal })`, async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'plugins.php' );
		await page.route( '**/wp-thickbox-test*', ( route ) =>
			route.fulfill( {
				contentType: 'text/html',
				body: '<p>Frame loaded</p>',
			} )
		);

		await page.evaluate( ( isModal ) => {
			const meta = document.createElement( 'meta' );
			meta.httpEquiv = 'Content-Security-Policy';
			meta.content = "script-src-attr 'none'";
			document.head.appendChild( meta );

			return new Promise( ( resolve ) => {
				window.jQuery( () => {
					window.tb_show(
						'Example',
						'/wp-thickbox-test?TB_iframe=true' +
							( isModal ? '&modal=true' : '' )
					);
					resolve();
				} );
			} );
		}, modal );

		const frame = page.frameLocator( '#TB_iframeContent' );
		await expect( frame.getByText( 'Frame loaded' ) ).toBeVisible();
		await expect( page.locator( '#TB_window' ) ).not.toHaveClass(
			/thickbox-loading/
		);
	} );
}
