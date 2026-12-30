/**
 * External dependencies
 */
import { test, expect } from '@playwright/test';

test.describe( 'Auto-discovered embed links', () => {
	test.beforeEach( async ( { page } ) => {
		await page.route( 'https://provider.example/embed/', ( route ) =>
			route.fulfill( {
				contentType: 'text/html',
				body: `
					<a href="/article/">Same-host</a>
					<a href="https://external.example/">Third-party HTTPS</a>
					<a href="http://external.example/">Third-party HTTP</a>
					<a href="about:blank#blocked">Other protocol</a>
					<script>
						document.addEventListener( 'click', ( event ) => {
							event.preventDefault();
							const secret = new URLSearchParams( location.hash.slice( 1 ) ).get( 'secret' );
							parent.postMessage( { message: 'link', value: event.target.href, secret }, '*' );
							parent.postMessage( { message: 'height', value: 300, secret }, '*' );
						} );
					</script>`,
			} )
		);
		await page.setContent( `
			<iframe sandbox="allow-scripts" data-secret="abcdefghij"
				src="https://provider.example/embed/#?secret=abcdefghij"></iframe>
		` );
		await page.addScriptTag( { path: 'src/js/_enqueues/wp/embed.js' } );
	} );

	for ( const [ name, url ] of [
		[ 'Same-host', 'https://provider.example/article/' ],
		[ 'Third-party HTTPS', 'https://external.example/' ],
		[ 'Third-party HTTP', 'http://external.example/' ],
	] ) {
		test( `${ name } links navigate the parent page`, async ( { page } ) => {
			await page.route( url, ( route ) => route.fulfill( { body: 'Destination' } ) );
			await page.frameLocator( 'iframe' ).getByRole( 'link', {
				name,
				exact: true,
			} ).click();
			await expect( page ).toHaveURL( url );
		} );
	}

	test( 'Ignores links using other protocols', async ( { page } ) => {
		await page.frameLocator( 'iframe' ).getByRole( 'link', { name: 'Other protocol' } ).click();

		// The resize message follows the link message, so both have been handled.
		await expect( page.locator( 'iframe' ) ).toHaveAttribute( 'height', '300' );
		await expect( page ).toHaveURL( 'about:blank' );
	} );
} );
